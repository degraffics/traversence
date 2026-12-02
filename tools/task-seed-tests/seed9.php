<?php
// tools/task-seed-tests/seed9.php: task-seed-9, the Work queue back under control (decisions/0181 §2's note of 2026-12-02), on a real
// MariaDB: php seed9.php <live app/lib> <task-seed-9's build dir>. The live queue as read (handoffs/task-seed-9/fixture.json) is loaded,
// the migration run twice the way DbUpdates::autoRun splits it, and the build's GaugeTasks reads the queue after: closed as live,
// merged, claims returned, every open ticket dated, late by its due date, a person's later change left as it is, due dates edited.
declare(strict_types=1);
[$lib, $build] = [$argv[1] ?? '', $argv[2] ?? ''];
$mig = $build . '/app/migrations/2026-12-02_work_queue_triage.sql';
if (!is_file($lib . '/DbUpdates.php') || !is_file($build . '/app/lib/GaugeTasks.php') || !is_file($mig)) { fwrite(STDERR, "usage: php seed9.php <live app/lib> <task-seed-9 build dir>\n"); exit(2); }
// the live lib with the build's GaugeTasks over it
$tmp = sys_get_temp_dir() . '/seed9-lib-' . getmypid(); @mkdir($tmp);
foreach (glob($lib . '/*.php') as $f) @symlink($f, $tmp . '/' . basename($f));
@unlink($tmp . '/GaugeTasks.php'); copy($build . '/app/lib/GaugeTasks.php', $tmp . '/GaugeTasks.php');
require_once $tmp . '/ControlLog.php'; require_once $tmp . '/GaugeTasks.php'; require_once $tmp . '/DbUpdates.php';
$u = getenv('DB_USERNAME') ?: 't'; $pw = getenv('DB_PASSWORD') ?: 't'; $h = getenv('DB_HOST') ?: 'localhost';
$root = new PDO("mysql:host=$h;charset=utf8mb4", $u, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$F = json_decode((string) file_get_contents(__DIR__ . '/../../handoffs/task-seed-9/fixture.json'), true);
$T = json_decode((string) file_get_contents(__DIR__ . '/../../handoffs/task-seed-9/triage.json'), true);
$run = function (PDO $pdo) use ($mig) { foreach (DbUpdates::statements((string) file_get_contents($mig)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$fresh = function (string $db, bool $rows = true) use ($root, $h, $u, $pw, $F): PDO {
    $root->exec("DROP DATABASE IF EXISTS $db"); $root->exec("CREATE DATABASE $db CHARACTER SET utf8mb4");
    $pdo = new PDO("mysql:host=$h;dbname=$db;charset=utf8mb4", $u, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $r = new ReflectionProperty(GaugeTasks::class, 'ready'); $r->setAccessible(true); $r->setValue(null, false); GaugeTasks::ensure($pdo);
    $r = new ReflectionProperty(ControlLog::class, 'ready'); if ($r) { $r->setAccessible(true); $r->setValue(null, false); } ControlLog::ensure($pdo);
    $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL, ADD COLUMN measure VARCHAR(255) NULL');   // task-seed-4's columns, as on live
    if ($rows) foreach ($F['rows'] as $x) { $k = array_keys($x);
        $pdo->prepare('INSERT INTO control_gauge_tasks (' . implode(', ', $k) . ', why, source) VALUES (' . implode(', ', array_fill(0, count($k), '?')) . ', \'as read\', \'\')')->execute(array_values($x)); }
    return $pdo;
};
$n = fn (PDO $pdo, string $sql) => (int) $pdo->query($sql)->fetchColumn();
$open = "kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL";
$sql = (string) file_get_contents($mig);
$t('no DELETE, DROP, TRUNCATE or ALTER: rows changed only through UPDATE (data_reason) and INSERT', !preg_match('/^\s*(DELETE|DROP|TRUNCATE|ALTER)\b/mi', $sql));
$t('no DELIMITER or procedure (R34)', !preg_match('/DELIMITER|CREATE\s+PROCEDURE/i', $sql));

// 1. the live queue as read
$pdo = $fresh('seed9_a');
$before = GaugeTasks::counts(GaugeTasks::queue($pdo));
$t('the queue as read: ' . count($F['rows']) . ' open', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $open") === count($F['rows']));
$ownedIdle = $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $open AND owner <> '' AND rel = '' AND gauge <> 'area:goals'");
$run($pdo);
$after = GaugeTasks::queue($pdo); $c = GaugeTasks::counts($after);
$closed = array_map('intval', array_keys($T['closed_live'])); $merged = array_map('intval', array_keys($T['merged']));
$t(count($closed) . ' closed as live, each with its release named and why', $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks WHERE cleared_at IS NOT NULL AND done_how LIKE \'Done: %.zip (#%) is live: %\' AND id IN (' . implode(',', $closed) . ') AND rel LIKE \'%.zip\'') === count($closed));
$t(count($merged) . ' merged, each withdrawn naming the ticket it joins (the oldest)', $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks WHERE undone_at IS NOT NULL AND done_how LIKE \'Withdrawn: merged into #%\' AND id IN (' . implode(',', $merged) . ')') === count($merged));
foreach ($T['merged'] as $i => [$k]) $t("#$i merged into #$k, which stays open", $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE id = $k AND $open") === 1);
$returned = $n($pdo, "SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #% returned to the queue: %'");
$t("claims idle over 12 hours returned: $returned (every held ticket that isn't a goal and stays open)", $returned === $ownedIdle - $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE id IN (" . implode(',', array_merge($closed, $merged)) . ") AND owner <> '' AND gauge <> 'area:goals'") && $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $open AND owner <> '' AND gauge <> 'area:goals'") === 0);
$t('goals keep their owners (R6: goals live with the roles)', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:goals' AND owner <> ''") === $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:goals'"));
$t('every open ticket has a due date', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $open AND due_on IS NULL") === 0);
$t('A by Dec 5, B by Dec 8, C before the Dec 22 freeze, D after Jan 1', !array_filter($T['due'], fn ($d) => ($d[1] === 'A' && $d[0] > '2026-12-05') || ($d[1] === 'B' && $d[0] > '2026-12-08') || ($d[1] === 'C' && $d[0] > '2026-12-21') || ($d[1] === 'D' && $d[0] <= '2027-01-01')));
$me = $pdo->query("SELECT * FROM control_gauge_tasks WHERE item = 'The Work queue back under control'")->fetchAll(PDO::FETCH_ASSOC);
$t('its own ticket: once, under the records goal, at Implementation with work-queue-triage.zip named', count($me) === 1 && $me[0]['stage'] === 'implementation' && $me[0]['rel'] === 'work-queue-triage.zip' && (int) $me[0]['parent_id'] === 77);
$p1late = count(array_filter($after, fn ($x) => $x['state'] === 'late' && (int) $x['priority'] === 1));
$late = array_values(array_filter($after, fn ($x) => $x['state'] === 'late'));
$t('late after: only what is past its own due date (' . implode(', ', array_map(fn ($x) => '#' . $x['id'], $late)) . ')', !array_filter($late, fn ($x) => (string) $x['due_on'] === '' || $x['due_on'] >= gmdate('Y-m-d')));
$snap = json_encode([$c, $n($pdo, 'SELECT COUNT(*) FROM control_log'), $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $open")]);
$run($pdo); $c2 = GaugeTasks::counts(GaugeTasks::queue($pdo));
$s2 = json_encode([$c2, $n($pdo, "SELECT COUNT(*) FROM control_log"), $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $open")]); if ($s2 !== $snap) echo "  $snap\n  $s2\n";
$t('run twice: nothing more (rows, states, logbook)', $s2 === $snap);
$t('each change is in its ticket\'s History', (bool) array_filter(GaugeTasks::history($pdo, 66), fn ($r) => str_contains($r['what'], 'merged into #3')) && (bool) array_filter(GaugeTasks::history($pdo, 150), fn ($r) => str_contains($r['what'], 'due 2026-12-04')));
echo "\n  open before " . count($F['rows']) . " (late " . $before['late'] . ", taken " . $before['taken'] . ", open " . $before['open'] . ")  →  after " . ($c['open'] + $c['taken'] + $c['late'] + $c['fixing'] + $c['waiting']) . " (late {$c['late']}, taken {$c['taken']}, open {$c['open']}, being fixed {$c['fixing']}); P1 late after: $p1late; returned $returned\n\n";

// 2. a person's move after the read stands: a ticket renamed, a claim taken just now, a date set
$pdo = $fresh('seed9_b');
$pdo->exec("UPDATE control_gauge_tasks SET item = 'renamed by a person', what = 'renamed by a person' WHERE id = 66");
$pdo->exec("UPDATE control_gauge_tasks SET owner_at = UTC_TIMESTAMP() WHERE id = 3");
$pdo->exec("UPDATE control_gauge_tasks SET due_on = '2026-12-31' WHERE id = 150");
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = 83");
$run($pdo);
$t('a ticket renamed since the read is not merged', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE id = 66 AND $open") === 1);
$t('a claim taken in the last 12 hours stays', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE id = 3 AND owner <> ''") === 1);
$t('a due date a person set stays', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE id = 150 AND due_on = '2026-12-31'") === 1);
$t('a ticket closed since is left as it was (no second close, no log line)', $n($pdo, "SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #83 %'") === 0);

// 3. before the goals: its own ticket isn't made; the rest finds nothing
$pdo = $fresh('seed9_c', false); $run($pdo);
$t('before the goals: nothing made, nothing changed', $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks') === 0 && $n($pdo, 'SELECT COUNT(*) FROM control_log') === 0);

// 4. late by the due date; edit the due date
$pdo = $fresh('seed9_d', false);
$id = GaugeTasks::add($pdo, 'area:records', 'A test ticket', 'a test', '', 'tester', 1);
$st = fn () => array_values(array_filter(GaugeTasks::queue($pdo), fn ($x) => (int) $x['id'] === $id))[0]['state'];
$pdo->exec("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 3 DAY WHERE id = $id");
$t('no due date, nobody on it, three days old: late as before', $st() === 'late');
GaugeTasks::edit($pdo, $id, ['due_on' => gmdate('Y-m-d', time() + 86400)], 'tester');
$t('due tomorrow, nobody on it: open', $st() === 'open');
GaugeTasks::edit($pdo, $id, ['due_on' => gmdate('Y-m-d')], 'tester');
$t('due today: not late until the day has passed', $st() === 'open');
GaugeTasks::assign($pdo, $id, 'someone', 'tester'); GaugeTasks::edit($pdo, $id, ['due_on' => gmdate('Y-m-d', time() - 86400)], 'tester');
$t('due yesterday, with someone: late, whoever has it', $st() === 'late');
GaugeTasks::release($pdo, $id, 'x.zip', 'tester');
$t('its release named: being fixed', $st() === 'fixing');
$e = ''; try { GaugeTasks::edit($pdo, $id, ['due_on' => '2026-02-30'], 'tester'); } catch (RuntimeException $x) { $e = $x->getMessage(); }
$t('a day that doesn\'t exist is refused, in words', str_contains($e, 'as a day'));
$t('the due date\'s changes are in its History', count(array_filter(GaugeTasks::history($pdo, $id), fn ($r) => str_contains($r['what'], 'due '))) === 3);
GaugeTasks::edit($pdo, $id, ['due_on' => ''], 'tester');
$t('emptied: no due date', $pdo->query("SELECT due_on FROM control_gauge_tasks WHERE id = $id")->fetchColumn() === null);

foreach (['seed9_a', 'seed9_b', 'seed9_c', 'seed9_d'] as $db) $root->exec("DROP DATABASE IF EXISTS $db");
array_map('unlink', glob($tmp . '/*')); @rmdir($tmp);
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
