<?php
// tools/preflight-tests/preflight-stall.php: a pre-flight run that stopped is continued by the system (Preflight::recover,
// from the 15-minute tick), a line that stops it twice is passed over and becomes one Work-queue ticket, a run passing over
// three lines is cancelled. On a real MariaDB: php preflight-stall.php <live app/lib> <the build's app/lib/Preflight.php>
declare(strict_types=1);
[$lib, $pf] = [$argv[1] ?? '', $argv[2] ?? ''];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php preflight-stall.php <live app/lib> <build Preflight.php>', ['live app/lib' => [$lib, 'ControlLog.php']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($lib . '/ControlLog.php') || !is_file($pf)) { fwrite(STDERR, "usage: php preflight-stall.php <live app/lib> <build Preflight.php>\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/pfs-' . getmypid(); @mkdir($tmp);
exec('cp -r ' . escapeshellarg($lib) . '/. ' . escapeshellarg($tmp));   // a copy of the live lib (a symlink's __DIR__ would be the live folder)
@unlink($tmp . '/Preflight.php'); copy($pf, $tmp . '/Preflight.php');
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS pfs'); $root->exec('CREATE DATABASE pfs CHARACTER SET utf8mb4'); $root->exec('USE pfs'); $pdo = $root;
foreach (['Database', 'ControlLog', 'SearchIndex', 'GaugeTasks', 'Preflight'] as $c) require_once $tmp . '/' . $c . '.php';
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$set = function (array $l) use ($pdo) { $m = new ReflectionMethod('Preflight', 'store'); $m->setAccessible(true); $m->invoke(null, $pdo, Preflight::LIVE, $l); };
$real = 'site:php';   // a real, cheap line: the one that "stops" the run
$ids = ['x:a', 'x:b', $real, 'x:c', 'x:d', 'x:e', 'x:f'];   // x: no such line: the run passes them without a test
$base = ['state' => 'running', 'by' => 'Jason', 'start' => strtotime('2026-11-29 09:00:00'), 'beat' => time() - 4 * 86400, 'i' => 0, 'total' => count($ids), 'ids' => $ids, 'group' => '', 'current' => 'x:a', 'waiting' => [], 'round' => 0, 'continued' => 0, 'note' => '', 'log' => 0];

// 1. The Nov 29 case: running, its beat days old, at 0 of N
$set($base);
$l = Preflight::live($pdo);
$t('a run whose beat is days old reads as stopped', ($l['state'] ?? '') === 'interrupted');
$t('its note says the system continues it, not "waiting for Continue or Cancel"', str_contains($l['note'], 'the system continues it within 15 minutes') && !str_contains($l['note'], 'waiting for'));
$items = Preflight::pulseItems($pdo);
$t('its Pulse case is an update, not an alert', ($items[0][1] ?? '') === 'update');
$why = Preflight::tick($pdo);
$l = Preflight::live($pdo);
$t('the tick continues it by itself and it finishes: ' . $why, $why === 'a stopped run, continued' && $l['state'] === 'done' && (int) $l['i'] === count($ids));
$t('no ticket for a run that only needed continuing', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:preflight'")->fetchColumn() === 0);

// 2. A line that stops the run twice: passed over, marked not ready, one ticket owned by the IT Manager
$set(['i' => 2, 'current' => $real, 'auto_at' => 2, 'auto' => 1] + $base);
$why = Preflight::tick($pdo);
$l = Preflight::live($pdo); $r = Preflight::result($pdo, $real);
$t('stopped at the same line again: passed over, and the run finishes', $l['state'] === 'done' && in_array($real, (array) ($l['skipped'] ?? []), true));
$t('that line reads not ready, saying it stopped the run', ($r['s'] ?? '') === 'bad' && str_contains((string) $r['said'], 'stopped the pre-flight run twice'));
$tk = $pdo->query("SELECT * FROM control_gauge_tasks WHERE gauge = 'area:preflight'")->fetchAll(PDO::FETCH_ASSOC);
$t('one Work-queue ticket, owned by the IT Manager, naming the line', count($tk) === 1 && $tk[0]['owner'] === Preflight::STALL_OWNER && str_contains($tk[0]['why'], $real));

// 3. Again: the same open ticket is brought up to date, never a second one
$set(['i' => 2, 'current' => $real, 'auto_at' => 2, 'auto' => 1] + $base);
Preflight::tick($pdo);
$t('a second stall updates the one open ticket', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:preflight'")->fetchColumn() === 1);

// 4. A run that has passed over three lines is cancelled, so the nightly run starts fresh
$set(['i' => 2, 'current' => $real, 'auto_at' => 2, 'auto' => 3, 'skipped' => ['x:a', 'x:b']] + $base);
$why = Preflight::tick($pdo);
$l = Preflight::live($pdo);
$t('a third line passed over cancels the run: ' . $why, $l['state'] === 'cancelled' && str_contains($why, 'cancelled'));
$tk = $pdo->query("SELECT why FROM control_gauge_tasks WHERE gauge = 'area:preflight'")->fetchColumn();
$t('its ticket says it was cancelled', str_contains((string) $tk, 'cancelled at'));

// 5. A run going now (fresh beat) is left alone
$set(['beat' => time()] + $base);
$t('a run that is moving is left alone', Preflight::tick($pdo) === '' && Preflight::live($pdo)['state'] === 'running');

echo "\n$ok passed, $bad failed\n";
$root->exec('DROP DATABASE IF EXISTS pfs');
exit($bad ? 1 : 0);
