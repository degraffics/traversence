<?php
// tools/task-seed-tests/seed12.php: task-seed-12 on a real MariaDB (php seed12.php <live app/lib>): the live queue as read for
// task-seed-9 and its triage, then task-seed-12 twice: two new tickets under their goal, the pipeline pause with the Builder at
// Building with its release, rows added only, nothing more the second time.
declare(strict_types=1);
$lib = $argv[1] ?? ''; $D = __DIR__ . '/../../handoffs';
if (!is_file($lib . '/DbUpdates.php')) { fwrite(STDERR, "usage: php seed12.php <live app/lib>\n"); exit(2); }
require_once $lib . '/ControlLog.php'; require_once $lib . '/GaugeTasks.php'; require_once $lib . '/DbUpdates.php';
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$run = function (PDO $pdo, string $f) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$m9 = "$D/task-seed-9/build/app/migrations/2026-12-02_work_queue_triage.sql"; $m12 = "$D/pipeline-pause/build/app/migrations/2026-12-02_task_seed_12.sql";
$root->exec('DROP DATABASE IF EXISTS seed12'); $root->exec('CREATE DATABASE seed12 CHARACTER SET utf8mb4'); $root->exec('USE seed12');
$pdo = $root; GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
try { $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL, ADD COLUMN measure VARCHAR(255) NULL'); } catch (Throwable $x) {}
foreach (json_decode((string) file_get_contents("$D/task-seed-9/fixture.json"), true)['rows'] as $x) { $k = array_keys($x);
    $pdo->prepare('INSERT INTO control_gauge_tasks (' . implode(', ', $k) . ', why, source) VALUES (' . implode(', ', array_fill(0, count($k), '?')) . ", 'as read', '')")->execute(array_values($x)); }
$run($pdo, $m9);
$n = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
$items = json_decode((string) file_get_contents("$D/task-seed-12/items.json"), true)['new'];
$before = $n('SELECT COUNT(*) FROM control_gauge_tasks'); $logs = $n('SELECT COUNT(*) FROM control_log');
$run($pdo, $m12);
$W = "who = 'task-seed-12 (the pipeline-pause build)'";
$t('2 new tickets, each under its goal with its due date', $n('SELECT COUNT(*) FROM control_gauge_tasks') === $before + 2 && $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE $W AND parent_id IS NOT NULL AND due_on IS NOT NULL AND ticket = 'work'") === 2);
$t('the pipeline pause: the Builder has it, at Building, with pipeline-pause.zip', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE $W AND item LIKE 'Release pipeline paused%' AND owner LIKE 'Builder (session_%' AND stage = 'building' AND rel = 'pipeline-pause.zip'") === 1);
$t('V12: nobody yet, at Planning', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE $W AND item LIKE 'V12%' AND (owner = '' OR owner IS NULL) AND stage = 'planning'") === 1);
$t('each why whole: in its why, or all of it in its scope', !array_filter($items, fn ($x) => $n('SELECT COUNT(*) FROM control_gauge_tasks WHERE item = ' . $pdo->quote($x['what']) . ' AND (why = ' . $pdo->quote($x['why']) . ' OR in_scope = ' . $pdo->quote($x['why']) . ')') !== 1));
$t('nothing else changed (no log lines, no other rows)', $n('SELECT COUNT(*) FROM control_log') === $logs);
$snap = $n('SELECT COUNT(*) FROM control_gauge_tasks');
$run($pdo, $m12);
$t('run twice: nothing more', $snap === $n('SELECT COUNT(*) FROM control_gauge_tasks'));
$q = GaugeTasks::queue($pdo);
$t('both on the queue, neither late', count(array_filter($q, fn ($x) => ($x['who'] ?? '') === 'task-seed-12 (the pipeline-pause build)' && ($x['state'] ?? '') !== 'late')) === 2);
$root->exec('DROP DATABASE seed12');
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
