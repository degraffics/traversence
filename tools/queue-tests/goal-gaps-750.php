<?php
// tools/queue-tests/goal-gaps-750.php (#750): GaugeTasks::goalGaps on a real MariaDB, with the migration run twice:
// php goal-gaps-750.php <merged app/ folder>   or   <live app/lib> <build GaugeTasks.php> <migration .sql>
declare(strict_types=1);
if (isset($argv[1]) && !isset($argv[2]) && is_dir($argv[1] . '/lib')) { $argv = [$argv[0], $argv[1] . '/lib', $argv[1] . '/lib/GaugeTasks.php', $argv[1] . '/migrations/2026-12-11_goal_fields.sql']; }   // the release check passes the merged app/ folder
[$lib, $gt, $mig] = [$argv[1] ?? '', $argv[2] ?? '', $argv[3] ?? ''];
if (!is_file($lib . '/ControlLog.php') || !is_file($gt) || !is_file($mig)) { fwrite(STDERR, "usage: php goal-gaps-750.php <live app/lib> <GaugeTasks.php> <migration>\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/gg-' . getmypid(); @mkdir($tmp);
foreach (glob($lib . '/*.php') as $f) copy($f, $tmp . '/' . basename($f));
@unlink($tmp . '/GaugeTasks.php'); copy($gt, $tmp . '/GaugeTasks.php');
require_once $tmp . '/ControlLog.php'; require_once $tmp . '/GaugeTasks.php';
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS gg750'); $pdo->exec('CREATE DATABASE gg750 CHARACTER SET utf8mb4'); $pdo->exec('USE gg750');
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
$t('before the migration the gaps still read (no measure column: every goal lacks one)', ($g = GaugeTasks::goalGaps($pdo)) && $g['goal_count'] === 0);
foreach ([1, 2] as $_) foreach (preg_split('/;\s*\n/', (string) file_get_contents($mig)) as $q) { $q = trim(preg_replace('/^--.*$/m', '', $q)); if ($q !== '') $pdo->exec($q); }
$t('the migration ran twice, one goal_measure column', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'gg750' AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'goal_measure'")->fetchColumn() === 1);
$pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN retired_at DATETIME NULL');
$g1 = GaugeTasks::add($pdo, 'area:goals', 'Goal one', 'g', '', 'tester', 1); $g2 = GaugeTasks::add($pdo, 'area:goals', 'Goal two', 'g', '', 'tester', 1);
$a = GaugeTasks::add($pdo, 'area:records', 'Ticket A', 'a', '', 'tester', 1); $b = GaugeTasks::add($pdo, 'area:records', 'Ticket B', 'b', '', 'tester', 1);
$pdo->exec("UPDATE control_gauge_tasks SET parent_id = $g1 WHERE id = $a");
$pdo->exec("UPDATE control_gauge_tasks SET owner = '' WHERE gauge = 'area:goals'");
$g = GaugeTasks::goalGaps($pdo);
$t('both goals miss all four', count($g['goals']) === 2 && count($g['goals'][$g1]) === 4);
$t('A misses only a decision, B a goal and a decision', $g['tickets'][$a] === ['a decision (or "No decision applies")'] && count($g['tickets'][$b]) === 2 && $g['missing'] === 2);
GaugeTasks::edit($pdo, $g1, ['goal_measure' => 'every ticket under it', 'due_on' => '2026-12-31'], 'tester');
$pdo->exec("UPDATE control_gauge_tasks SET owner = 'CEO' WHERE id = $g1"); GaugeTasks::noDecision($pdo, $g1, 'tester'); GaugeTasks::noDecision($pdo, $a, 'tester');
$g = GaugeTasks::goalGaps($pdo);
$t('a goal with all four is not counted', !isset($g['goals'][$g1]) && isset($g['goals'][$g2]));
$t('A with a goal and a decision is not counted; B still is', !isset($g['tickets'][$a]) && isset($g['tickets'][$b]) && $g['missing'] === 1);
$pdo->exec("UPDATE control_gauge_tasks SET parent_id = $g1 WHERE id = $b"); GaugeTasks::noDecision($pdo, $b, 'tester');
$t('zero open tickets missing either', GaugeTasks::goalGaps($pdo)['missing'] === 0);
try { GaugeTasks::edit($pdo, $a, ['due_on' => 'tomorrow'], 'tester'); $t('a bad due date refused', false); } catch (RuntimeException $e) { $t('a bad due date refused', true); }
$pdo->exec('DROP DATABASE gg750'); echo "$ok ok, $bad failed\n"; exit($bad ? 1 : 0);
