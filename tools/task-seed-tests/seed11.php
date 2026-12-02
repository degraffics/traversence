<?php
// tools/task-seed-tests/seed11.php: task-seed-11 on a real MariaDB (php seed11.php <live app/lib>): the live queue as read for
// task-seed-9, its triage run, then task-seed-11 twice: every piece of work on the queue with who has it, rows added only, owners
// only where nobody has it, each open ticket's decision once.
declare(strict_types=1);
$lib = $argv[1] ?? ''; $D = __DIR__ . '/../../handoffs';
if (!is_file($lib . '/DbUpdates.php')) { fwrite(STDERR, "usage: php seed11.php <live app/lib>\n"); exit(2); }
require_once $lib . '/ControlLog.php'; require_once $lib . '/GaugeTasks.php'; require_once $lib . '/DbUpdates.php';
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$run = function (PDO $pdo, string $f) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$m9 = "$D/task-seed-9/build/app/migrations/2026-12-02_work_queue_triage.sql"; $m11 = "$D/task-seed-11/build/app/migrations/2026-12-02_task_seed_11b.sql";
$root->exec('DROP DATABASE IF EXISTS seed11'); $root->exec('CREATE DATABASE seed11 CHARACTER SET utf8mb4'); $root->exec('USE seed11');
$pdo = $root; GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL, ADD COLUMN measure VARCHAR(255) NULL');
foreach (json_decode((string) file_get_contents("$D/task-seed-9/fixture.json"), true)['rows'] as $x) { $k = array_keys($x);
    $pdo->prepare('INSERT INTO control_gauge_tasks (' . implode(', ', $k) . ', why, source) VALUES (' . implode(', ', array_fill(0, count($k), '?')) . ", 'as read', '')")->execute(array_values($x)); }
$run($pdo, $m9);
$pdo->exec("UPDATE control_gauge_tasks SET owner = 'someone', owner_at = UTC_TIMESTAMP() WHERE id = 152");   // taken since the read
$n = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
$items = json_decode((string) file_get_contents("$D/task-seed-11/items.json"), true)['new'];
$before = $n('SELECT COUNT(*) FROM control_gauge_tasks');
$run($pdo, $m11);
$t(count($items) . ' new tickets, each under its goal with its due date', $n('SELECT COUNT(*) FROM control_gauge_tasks') === $before + count($items) && $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE who = 'task-seed-11 (the Builder)' AND parent_id IS NOT NULL AND due_on IS NOT NULL") === count($items));
$t('each new ticket with who has it as listed (or nobody)', !array_filter($items, fn ($x) => $n('SELECT COUNT(*) FROM control_gauge_tasks WHERE item = ' . $pdo->quote($x['what']) . ' AND owner = ' . $pdo->quote($x['owner'])) !== 1));
$t('the shipped gate 1 fixes carry their release, at Building', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE who = 'task-seed-11 (the Builder)' AND stage = 'building' AND rel LIKE '%.zip'") === 6);
$t('#149 with the release line, being fixed in releases-parallel.zip', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE id = 149 AND owner LIKE 'Release line%' AND rel = 'releases-parallel.zip'") === 1);
$t('#150, #151, #153 with the Builder', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE id IN (150, 151, 153) AND owner LIKE 'Builder (%'") === 3);
$t('a ticket taken since the read keeps who has it', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE id = 152 AND owner = 'someone'") === 1);
$t('23 decisions attached', $n('SELECT COUNT(*) FROM control_gauge_task_adrs') === 23);
$snap = [$n('SELECT COUNT(*) FROM control_gauge_tasks'), $n('SELECT COUNT(*) FROM control_log'), $n('SELECT COUNT(*) FROM control_gauge_task_adrs')];
$run($pdo, $m11);
$t('run twice: nothing more', $snap === [$n('SELECT COUNT(*) FROM control_gauge_tasks'), $n('SELECT COUNT(*) FROM control_log'), $n('SELECT COUNT(*) FROM control_gauge_task_adrs')]);
$q = GaugeTasks::queue($pdo); $c = GaugeTasks::counts($q);
$t('none of the new tickets is late', !array_filter($q, fn ($x) => $x['who'] === 'task-seed-11 (the Builder)' && $x['state'] === 'late'));
echo "\n  queue after: " . json_encode($c) . "\n";
$root->exec('DROP DATABASE seed11');
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
