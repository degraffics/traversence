<?php
// tools/queue-truth-tests/queue_truth_db.php — ticket #609 on a real MariaDB: the live app with this build's files over it.
//   php queue_truth_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// A new ticket gets the PM's priority; an edit sets a level (Due needs its date); a special request starts Urgent; the queue's
// states (Working only with a live claim, Waiting on… named, on hold) and flags; the counts; a filled scope gap stops showing.
// No email leaves: there is no Founder login on the bench, so FounderMail::critical sends nothing.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/QueueTruth.php")) { fwrite(STDERR, "usage: php queue_truth_db.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qt_test'); $pdo->exec('CREATE DATABASE qt_test CHARACTER SET utf8mb4'); $pdo->exec('USE qt_test');
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
// the migration, twice, on rows made before it (with the old numbers)
$pdo->exec("INSERT INTO control_gauge_tasks (at, gauge, item, kind, what, bucket, value, who, uid, why, source, priority) VALUES (UTC_TIMESTAMP(), 'area:records', 'Old P1', 'fix', 'Old P1', 'task', '', 't', 0, 'old', '', 1), (UTC_TIMESTAMP(), 'area:records', 'Old P3', 'fix', 'Old P3', 'task', '', 't', 0, 'old', '', 3)");
$sql = (string) file_get_contents("$app/migrations/2026-12-10_queue_truth.sql");
$stmts = array_filter(array_map('trim', explode(';', preg_replace('/--[^\n]*/', '', $sql))));
foreach ([1, 2] as $_) foreach ($stmts as $s) $pdo->exec($s);
$old = $pdo->query("SELECT item, level, priority, priority_was FROM control_gauge_tasks WHERE item LIKE 'Old %' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$ok($old[0]['level'] === 'urgent' && (int) $old[0]['priority'] === 2 && (int) $old[0]['priority_was'] === 1 && $old[1]['level'] === 'routine' && (int) $old[1]['priority'] === 4 && (int) $old[1]['priority_was'] === 3, 'the migration, run twice: old 1 → Urgent (2), old 3 → Routine (4), the old numbers kept');

$a = GaugeTasks::add($pdo, 'area:records', 'A new ticket', 'asked', '', 'tester', 1);
$r = GaugeTasks::task($pdo, $a);
$ok($r['level'] === 'routine' && (int) $r['priority'] === 4 && $r['level_at'] !== null, 'a new ticket: the PM sets Routine (no date)');
$ok((bool) array_filter(GaugeTasks::history($pdo, $a), fn ($h) => str_contains((string) $h['what'], 'priority not set → Routine')), 'its History says the PM set it');
$e = ''; try { GaugeTasks::edit($pdo, $a, ['priority' => '3'], 'tester'); } catch (RuntimeException $x) { $e = $x->getMessage(); }
$ok(str_contains($e, 'Due needs its due date'), 'Due without a date is refused, with why');
GaugeTasks::edit($pdo, $a, ['priority' => '3', 'due_on' => '2026-12-01'], 'tester');
$r = GaugeTasks::task($pdo, $a); $ok($r['level'] === 'due' && (int) $r['priority'] === 3, 'Due with its date in the same edit');
$e = ''; try { GaugeTasks::edit($pdo, $a, ['priority' => '9'], 'tester'); } catch (RuntimeException $x) { $e = $x->getMessage(); }
$ok(str_contains($e, 'Critical, Urgent, Due or Routine'), 'a level that isn\'t one is refused');
$b = GaugeTasks::add($pdo, 'area:records', 'A special request', 'asked', '', 'tester', 1);
$say = GaugeTasks::edit($pdo, $b, ['asked_by' => 'the CFO'], 'tester');
$r = GaugeTasks::task($pdo, $b); $ok($r['asked_by'] === 'the CFO' && $r['level'] === 'urgent' && str_contains($say, 'Urgent'), 'a special request is a tag (who asked) and starts Urgent');
$c = GaugeTasks::add($pdo, 'area:records', 'Site down', 'live harm', '', 'tester', 1);
$say = GaugeTasks::edit($pdo, $c, ['priority' => 'critical'], 'tester');
$r = GaugeTasks::task($pdo, $c); $ok($r['level'] === 'critical' && (int) $r['priority'] === 1 && str_starts_with($say, 'Critical:'), 'Critical: set, its next step started at once (' . mb_substr($say, 0, 90) . '…)');

// states and flags
$pdo->prepare("UPDATE control_gauge_tasks SET session = 'Builder (session_x)', session_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$b]);
$pdo->prepare("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 3 DAY, level_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, stage_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, owner = 'system · Project Manager', owner_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE id = ?")->execute([$c]);
$pdo->exec("DELETE FROM control_gauge_task_moves WHERE task_id = $c"); $pdo->exec("DELETE FROM control_ticket_sessions WHERE task_id = $c");
$d = GaugeTasks::add($pdo, 'area:records', 'A ticket with a person on it', 'asked', '', 'tester', 1);
GaugeTasks::assign($pdo, $d, 'Jane Staff', 'tester');
$h = GaugeTasks::add($pdo, 'area:records', 'A parked ticket', 'asked', '', 'tester', 1); GaugeTasks::park($pdo, $h, 'waits for spring', 'tester');
$q = []; foreach (GaugeTasks::queue($pdo) as $t) $q[(int) $t['id']] = $t;
$ok($q[$b]['state'] === 'working', 'a live claim: Working');
$ok($q[$d]['state'] === 'working', 'a person who has it and was active inside its stall time: Working');
$ok($q[$h]['state'] === 'hold' && ($q[$h]['flags']['stalled'] ?? '') === '', 'on hold: its own state, never stalled');
$ok($q[$c]['state'] !== 'working' && ($q[$c]['flags']['stalled'] ?? '') !== '', 'Critical owned by the PM role, quiet 2 hours: not Working, flagged stalled (' . $q[$c]['flags']['stalled'] . ')');
$ok(($q[$a]['flags']['late'] ?? '') !== '' && $q[$a]['state'] !== 'late', 'Due past its date: flagged late, not a "late" state');
$ok(($q[$a]['waiting_on'][0] ?? '') === 'scope' && $q[$a]['state'] === 'waiting', 'its scope missing: Waiting on its scope (' . ($q[$a]['waiting_on'][1] ?? '') . ')');
GaugeTasks::edit($pdo, $a, ['goal' => 'Keep records', 'done_when' => 'the record shows'], 'tester');
GaugeTasks::noDecision($pdo, $a, 'tester');
$q2 = []; foreach (GaugeTasks::queue($pdo) as $t) $q2[(int) $t['id']] = $t;
$ok(($q2[$a]['waiting_on'][0] ?? '') !== 'scope', 'the gap filled: "Waiting on its scope" is gone at once (' . (($q2[$a]['waiting_on'][1] ?? '') ?: $q2[$a]['state']) . ')');
$cn = GaugeTasks::counts(array_values($q));
$ok(!isset($cn['taken']) && $cn['working'] === 2 && $cn['hold'] === 1 && $cn['late'] >= 1 && $cn['stalled'] >= 1, 'counts: working, on hold, late and stalled flags; no "taken"');
$ok(QueueTruth::stallCheck($pdo) === [], 'the stall check sends nothing without a Founder login on the bench (no email leaves)');
$pdo->exec('DROP DATABASE qt_test');
exit($f ? 1 : 0);
