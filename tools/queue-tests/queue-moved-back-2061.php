<?php
// tools/queue-tests/queue-moved-back-2061.php — ticket #2061 r0 on a real MariaDB: a ticket with several releases stays where its
// current work is. #2035 was moved back to Building with a reason after its release went live (moves 14169, 14229, 14241), and each
// read of the queue (GaugeTasks::advance on that named, live release) took it straight back to Confirmation, so its next release
// could never be claimed. #2033 (reopened) the same. Now move() clears the earlier release on a move back, and advance() never moves
// a ticket on by a release that went live before the ticket was moved back (its pickup can still name it).
//   php queue-moved-back-2061.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php queue-moved-back-2061.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

// pure: the reading of a ticket's latest move into its stage against a release's Live
$o = array_keys(GaugeTasks::stagesOf('work'));
$back = ['at' => '2026-12-17 01:50:00', 'from_stage' => 'confirmation', 'to_stage' => 'building', 'who' => 'Session (s)', 'why' => 'r3g-2b next'];
$ok(GaugeTasks::isBackAfter($o, $back, '2026-12-17 01:39:53') !== '', 'pure: moved back after the release went live: an earlier release');
$ok(GaugeTasks::isBackAfter($o, $back, '2026-12-17 02:10:00') === '', 'pure: a release live after the move back is this work\'s own');
$ok(GaugeTasks::isBackAfter($o, ['from_stage' => 'planning'] + $back, '2026-12-17 01:39:53') === '', 'pure: a forward move never blocks');
$ok(GaugeTasks::isBackAfter($o, $back, '') === '', 'pure: no Live time: nothing blocks');
$ok(GaugeTasks::isBackAfter($o, ['from_stage' => 'hold'] + $back, '2026-12-17 01:39:53') === '', 'pure: from no stage of the order: nothing blocks');

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test_2061'); $pdo->exec('CREATE DATABASE qa_test_2061 CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test_2061');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL, log MEDIUMTEXT NULL)");
$sg = fn (int $id) => (string) GaugeTasks::task($pdo, $id)['stage'];
$rel = fn (int $id) => (string) GaugeTasks::task($pdo, $id)['rel'];
$recs = function (int $id) use ($pdo): int { $s = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?"); $s->execute([$id, GaugeTasks::EARLIER_LIVE . '%']); return (int) $s->fetchColumn(); };
$mk = function (string $what, string $stage, string $zip) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:control-board', $what, 'asked', '', 'tester', 1);
    $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = ?, stage_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, rel = ?, owner = 'system · Builder' WHERE id = ?")->execute([$stage, $zip, $id]);
    return $id;
};

// #2035: its first release live, Confirmation; moved back by a session with a reason for its next release
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('r3g2.zip', 'live', UTC_TIMESTAMP() - INTERVAL 30 MINUTE)");
$a = $mk('The deciding PM (#2035)', 'implementation', 'r3g2.zip');
GaugeTasks::queue($pdo);
$ok($sg($a) === 'confirmation', '#2035: its release live: Confirmation, as before');
$msg = GaugeTasks::move($pdo, $a, 'building', 'Session (session_x)', 'r3g-2b: items 1 and 4 still to build');
$ok(str_starts_with($msg, 'Back to Building'), 'moved back with a reason: ' . $msg);
$ok($sg($a) === 'building' && $rel($a) === '', 'the move back clears the earlier release (it named r3g2.zip)');
$why = (string) $pdo->query("SELECT why FROM control_gauge_task_moves WHERE task_id = $a ORDER BY id DESC LIMIT 1")->fetchColumn();
$ok(str_contains($why, 'r3g2.zip is no longer named'), 'its History says which release it no longer names');
$q = array_column(GaugeTasks::queue($pdo, [$a => ['session' => 'Session (session_x)', 'release' => 'r3g2.zip']]), null, 'id');
$ok($sg($a) === 'building', 'its claim (pickup) still names the live r3g2.zip: it stays at Building (the bounce, moves 14229, 14241)');
$ok($recs($a) === 1, 'the reason is on the ticket once');
GaugeTasks::queue($pdo, [$a => ['session' => 'Session (session_x)', 'release' => 'r3g2.zip']]); GaugeTasks::advanceOne($pdo, $a);
$ok($sg($a) === 'building' && $recs($a) === 1, 'read again and advanced on its own event: still Building, still one record');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_task_moves WHERE task_id = $a AND to_stage = 'confirmation'")->fetchColumn() === 1, 'no second move to Confirmation');
// its next release: named, staged, live: on to Confirmation
GaugeTasks::release($pdo, $a, 'r3g2b.zip', 'Session (session_x)');
$ok($sg($a) === 'implementation', 'its next release named: Implementation');
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('r3g2b.zip', 'live', UTC_TIMESTAMP())");
GaugeTasks::advanceOne($pdo, $a);
$ok($sg($a) === 'confirmation', 'its next release live: Confirmation');

// a ticket moved back with its release still on the row (as before this release, or a move made by another path): no pull-back
$b = $mk('Reopened like #2033', 'confirmation', 'r2033.zip');
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('r2033.zip', 'live', UTC_TIMESTAMP() - INTERVAL 1 HOUR)");
$pdo->prepare("INSERT INTO control_gauge_task_moves (task_id, at, tz, from_stage, to_stage, who, why) VALUES (?, UTC_TIMESTAMP(), 'UTC', 'confirmation', 'building', 'CEO', 'reopened: its Done when isn''t met')")->execute([$b]);
$pdo->prepare("UPDATE control_gauge_tasks SET stage = 'building', stage_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$b]);
GaugeTasks::queue($pdo);
$ok($sg($b) === 'building' && $rel($b) === '', '#2033: reopened with its live release still named: stays at Building, the earlier release cleared');
// on hold and back: the move before the hold decides
GaugeTasks::park($pdo, $b, 'waits on an answer', 'CEO'); GaugeTasks::unpark($pdo, $b, 'CEO', 'answered');
GaugeTasks::queue($pdo, [$b => ['session' => '', 'release' => 'r2033.zip']]);
$ok($sg($b) === 'building', 'held and unheld: still Building (the unhold isn\'t a move forward)');

// the normal ways are unchanged: a release live before it's named, with no move back, takes it on at once (the e2e chain)
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('early.zip', 'live', UTC_TIMESTAMP() - INTERVAL 10 MINUTE)");
$c = $mk('Named after its release went live', 'building', '');
GaugeTasks::release($pdo, $c, 'early.zip', 'Session (session_y)');
$ok($sg($c) === 'confirmation', 'named after its release went live (no move back): Confirmation at once');
// a verify's rework (onVerifyFailed's path): back to Building, then its fixed build goes live
$d = $mk('Rework after a failed verify', 'confirmation', 'v1.zip');
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('v1.zip', 'live', UTC_TIMESTAMP() - INTERVAL 20 MINUTE)");
GaugeTasks::move($pdo, $d, 'building', 'system · Project Manager', 'verify call x failed');
GaugeTasks::queue($pdo, [$d => ['session' => '', 'release' => 'v1.zip']]);
$ok($sg($d) === 'building', 'rework: its failed release doesn\'t take it back');
GaugeTasks::release($pdo, $d, 'v1-2.zip', 'system · Builder');
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('v1-2.zip', 'live', UTC_TIMESTAMP() + INTERVAL 1 SECOND)");
GaugeTasks::advanceOne($pdo, $d);
$ok($sg($d) === 'confirmation', 'its fixed build live: Confirmation');
// a release resent under the same name after the move back: its newer Live counts
$e = $mk('Same name resent', 'confirmation', 'same.zip');
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('same.zip', 'live', UTC_TIMESTAMP() - INTERVAL 40 MINUTE)");
GaugeTasks::move($pdo, $e, 'building', 'CEO', 'one more part');
GaugeTasks::queue($pdo, [$e => ['session' => '', 'release' => 'same.zip']]);
$ok($sg($e) === 'building', 'same name, before its resend is live: Building');
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('same.zip', 'live', UTC_TIMESTAMP() + INTERVAL 2 SECOND)");
GaugeTasks::queue($pdo, [$e => ['session' => '', 'release' => 'same.zip']]);
$ok($sg($e) === 'confirmation', 'same name resent and live after the move back: Confirmation');

$pdo->exec('DROP DATABASE qa_test_2061');
echo $f ? "\n$f failed\n" : "\nall passed\n"; exit($f ? 1 : 0);
