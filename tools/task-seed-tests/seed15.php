<?php
// tools/task-seed-tests/seed15.php: task-seed-15 on a real MariaDB (php seed15.php <live app/lib>): the live queue as read for
// task-seed-9 and its triage, task-seed-12, then task-seed-15 twice: Create new ticket under its goal, the Builder at Building
// with its release and its five decisions, rows added only, nothing more the second time.
declare(strict_types=1);
$lib = $argv[1] ?? ''; $D = __DIR__ . '/../../handoffs';
if (!is_file($lib . '/DbUpdates.php')) { fwrite(STDERR, "usage: php seed15.php <live app/lib>\n"); exit(2); }
require_once $lib . '/ControlLog.php'; require_once $lib . '/GaugeTasks.php'; require_once $lib . '/DbUpdates.php';
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$run = function (PDO $pdo, string $f) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$root->exec('DROP DATABASE IF EXISTS seed15'); $root->exec('CREATE DATABASE seed15 CHARACTER SET utf8mb4'); $root->exec('USE seed15');
$pdo = $root; GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
try { $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL, ADD COLUMN measure VARCHAR(255) NULL'); } catch (Throwable $x) {}
foreach (json_decode((string) file_get_contents("$D/task-seed-9/fixture.json"), true)['rows'] as $x) { $k = array_keys($x);
    $pdo->prepare('INSERT INTO control_gauge_tasks (' . implode(', ', $k) . ', why, source) VALUES (' . implode(', ', array_fill(0, count($k), '?')) . ", 'as read', '')")->execute(array_values($x)); }
$run($pdo, "$D/task-seed-9/build/app/migrations/2026-12-02_work_queue_triage.sql"); $run($pdo, "$D/pipeline-pause/build/app/migrations/2026-12-02_task_seed_12.sql"); $run($pdo, "$D/create-new-ticket/build/app/migrations/2026-12-02_task_seed_13.sql"); $run($pdo, "$D/publish-delay/build/app/migrations/2026-12-02_task_seed_14.sql");
$n = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
$m = "$D/staging-preview/build/app/migrations/2026-12-02_task_seed_15.sql"; $it = json_decode((string) file_get_contents("$D/task-seed-15/items.json"), true)['new'][0];
$before = $n('SELECT COUNT(*) FROM control_gauge_tasks'); $run($pdo, $m);
$W = "who = 'task-seed-15 (the staging-preview build)'";
$t('1 new ticket, under its goal, due, Work', $n('SELECT COUNT(*) FROM control_gauge_tasks') === $before + 1 && $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE $W AND parent_id IS NOT NULL AND due_on = '2026-12-03' AND ticket = 'work'") === 1);
$t('its title is the seeded one (send.py names it)', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE $W AND item = " . $pdo->quote($it['what'])) === 1);
$t('the Builder has it at Building with staging-preview.zip, Priority 1', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE $W AND owner LIKE 'Builder (session_%' AND stage = 'building' AND rel = 'staging-preview.zip' AND priority = 1") === 1);
$t('its goal and Done when are set', $n("SELECT COUNT(*) FROM control_gauge_tasks WHERE $W AND goal <> '' AND done_when LIKE 'Open on staging%'") === 1);
$t('its four decisions attached', $n("SELECT COUNT(*) FROM control_gauge_task_adrs a JOIN control_gauge_tasks t ON t.id = a.task_id WHERE t.$W") === 4);
$snap = $pdo->query('SELECT COUNT(*), MAX(id) FROM control_gauge_tasks')->fetch(PDO::FETCH_NUM); $ad = $n('SELECT COUNT(*) FROM control_gauge_task_adrs');
$run($pdo, $m);
$t('run twice: nothing more', $pdo->query('SELECT COUNT(*), MAX(id) FROM control_gauge_tasks')->fetch(PDO::FETCH_NUM) == $snap && $n('SELECT COUNT(*) FROM control_gauge_task_adrs') === $ad);
$t('rows added only: no UPDATE or DELETE statement', !preg_match('/^\s*(UPDATE|DELETE)\b/mi', (string) file_get_contents($m)));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
