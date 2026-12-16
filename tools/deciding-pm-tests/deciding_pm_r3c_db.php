<?php
// tools/deciding-pm-tests/deciding_pm_r3c_db.php — ticket #2035 release 3c on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r3c_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The CEO's item 0 (2026-12-16 18:59 and 19:17 UTC): the deciding PM owns Confirmation for EVERY ticket. A ticket at Confirmation whose
// release is Live and byte-checked and whose verifier record passes is closed to Done (DecidingPm::confirmOne), on the record's own event
// (QueueDispatch::record → TaskCall::onRecord) and on the drain (DecidingPm::resume) as its backstop; a verify that waits on an event is a
// condition, never a stall (TeamRunner::stallFor); the Undo (queue.py pm <id> unconfirm) reopens it, and the same record never closes it again.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r3c_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm3c_test'); $pdo->exec('CREATE DATABASE dpm3c_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm3c_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_by INT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '')");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$verifier = fn (int $id, string $body) => QueueDispatch::record($pdo, $id, 'Verifier (session_01CXLi5kYMWLhGCVVeBgeo8t)', 'result', $body, 'verifier');
$byte = fn (int $id, int $rid) => QueueDispatch::record($pdo, $id, 'system · ReleaseWatch', 'outcome', 'Release #' . $rid . ' synced and byte-checked by the site (https://github.com/x/y/commit/abc): this task can close.', 'release-watch');
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok($t2035 === 2035 && DecidingPm::on($pdo) && !TaskCall::on($pdo), 'the deciding PM is on, the stage dispatch off');
$conf = ['stage' => 'confirmation', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 86400 * 2), 'done_when' => 'the Runs line reads right', 'priority' => 3];

// ---- pure: the verifier's words
$ok(DecidingPm::verifyVerdict('Verify: pass. Release #604 (runs-line-2029.zip) Live')[0] === 'pass', 'verifyVerdict: "Verify: pass." (move 13977)');
$ok(DecidingPm::verifyVerdict('Verify: fails: release #603 is live, but…')[0] === 'fail', 'verifyVerdict: "Verify: fails: …" (move 13979)');
$w = DecidingPm::verifyVerdict('Verify: waits on: a real usage hold (verified so far). Release #607 (batch-lane-2032.zip) Live');
$ok($w === ['wait', 'a real usage hold'], 'verifyVerdict: "Verify: waits on: a real usage hold (verified so far). …" → the event (move 13991)');
$w = DecidingPm::verifyVerdict('Verify: waits on: a live batch of 10+ jobs sharing files (verified so far). Release #606');
$ok($w === ['wait', 'a live batch of 10+ jobs sharing files'], 'verifyVerdict: #2034\'s event read whole (move 13992)');
$ok(DecidingPm::verifyVerdict('Release #604 is live')[0] === '' && DecidingPm::verifyVerdict('Verify: maybe')[0] === '', 'verifyVerdict: anything else is no verdict');

// ---- happy path: #2029 (a session shipped it; its verifier session passed it): closed on the verifier record's own event
$pdo->exec("INSERT INTO site_releases (id, state, zip_name) VALUES (604, 'live', 'runs-line-2029.zip'), (605, 'staged', 'later-2035.zip'), (606, 'live', 'unchecked-2035.zip')");
$a = $mk('Runs line names the one scheduler call', $conf + ['rel' => 'runs-line-2029.zip']);
$byte($a, 604);
$ok($task($a)['cleared_at'] === null, 'a byte check alone, with no verifier record: still open (Confirmation waits for its verify)');
$verifier($a, 'Verify: pass. Release #604 (runs-line-2029.zip) Live 15:36:37 UTC; app/admin/job-line.php byte-identical on the live mirror.');
$t = $task($a);
$ok($t['cleared_at'] !== null && str_contains((string) $t['done_how'], 'runs-line-2029.zip is live and byte-checked, and its verifier passed') && str_contains((string) $t['done_how'], 'deciding PM'), 'happy path: the verifier\'s pass closes it to Done on its own event (' . $t['done_how'] . ')');
$ok($recs($a, DecidingPm::CONFIRM . 'closed:%queue.py pm ' . $a . ' unconfirm%') === 1, 'its Done is said on the ticket with its Undo');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_queue_apply WHERE plan = 'confirm-2035-$a' AND act = 'confirm' AND undone_at IS NULL")->fetchColumn() === 1, 'the Undo\'s record is kept (control_queue_apply confirm-2035-' . $a . ')');
$ok(DecidingPm::measures($pdo)['done'] === 0, 'a ticket the PM didn\'t deliver isn\'t counted in the trial\'s delivered measures');

// ---- the Undo, and the same record never closes it again; a newer pass does
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'CEO (session_test)', 'id' => $a, 'deciding_pm' => 'unconfirm:' . $a]]]));
$t = $task($a);
$ok($t['cleared_at'] === null && (string) $t['done_how'] === '' && $t['stage'] === 'confirmation', 'Undo (queue.py pm ' . $a . ' unconfirm): open at Confirmation again');
$ok($recs($a, DecidingPm::CONFIRM . 'undone by CEO (session_test)%') === 1, 'the Undo is said on the ticket, with who');
$ok(DecidingPm::confirm($pdo) === [] && $task($a)['cleared_at'] === null, 'the drain doesn\'t close it again on the same verifier record');
$ok(str_contains(DecidingPm::unconfirm($pdo, $a, 'x'), 'nothing to undo'), 'a second Undo: nothing to undo');
$verifier($a, 'Verify: pass. Checked again after the Undo.');
$ok($task($a)['cleared_at'] !== null, 'a newer verifier pass closes it again');

// ---- no verifier record: nothing; a failing verify: said once, not closed
$b = $mk('Shipped, not verified yet', $conf + ['rel' => 'unchecked-2035.zip']);
$ok(DecidingPm::confirmOne($pdo, $b) === '' && $task($b)['cleared_at'] === null, 'no verifier record: left as it is (its verify comes first)');
$verifier($b, 'Verify: fails: the page still shows the old line.');
$ok($task($b)['cleared_at'] === null && $recs($b, DecidingPm::CONFIRM . 'not closed: its verifier found it failing%') === 1, 'a failing verify: not closed, said once');
DecidingPm::confirm($pdo); DecidingPm::confirm($pdo);
$ok($recs($b, DecidingPm::CONFIRM . 'not closed%') === 1, 'said once, however often the drain looks');

// ---- the release not byte-checked yet, then its byte check is the event
$verifier($b, 'Verify: pass. Release #606 checked by hand.');
$ok($task($b)['cleared_at'] === null && $recs($b, '%it closes on the site\'s byte check%') === 1, 'Live but not byte-checked: open, saying it closes on the byte check');
$pdo->exec("REPLACE INTO site_release_settings (k, v) VALUES ('sw:606', '{\"state\":\"checked\"}')");
$ok(DecidingPm::confirmOne($pdo, $b) !== '' && $task($b)['cleared_at'] !== null, 'ReleaseWatch\'s own byte-check state counts: closed');

// ---- a release not yet live
$c = $mk('Its release still on staging', $conf + ['rel' => 'later-2035.zip']);
$verifier($c, 'Verify: pass. Release #605 looks right on staging.');
$ok($task($c)['cleared_at'] === null && $recs($c, '%no live release of it is on record (later-2035.zip is not Live)%') === 1, 'a release not yet Live: not closed, said');
$pdo->exec("UPDATE site_releases SET state = 'live' WHERE id = 605");
$byte($c, 605);
$ok($task($c)['cleared_at'] !== null, 'its Live and byte check (the outcome record) are the event that closes it');

// ---- a release named only in the verifier's record (the ticket names none)
$d = $mk('A session\'s release, not named on the ticket', $conf);
$byte($d, 604);
$verifier($d, 'Verify: pass. Release #604 (runs-line-2029.zip) Live.');
$ok($task($d)['cleared_at'] !== null, 'the release its verifier\'s pass names, Live and byte-checked: closed');

// ---- a condition, never a stall
$e = $mk('Batch lane during a usage hold', $conf + ['rel' => 'runs-line-2029.zip']);
$verifier($e, 'Verify: waits on: a real usage hold (verified so far). Release #604 Live.');
$t = $task($e);
$ok($t['cleared_at'] === null && $recs($e, DecidingPm::CONDITION . 'a real usage hold.%A condition, not a stall.') === 1, 'a verify waiting on an event: a condition on the ticket, said once');
$ok(DecidingPm::condition($pdo, $t) === 'a real usage hold', 'condition() names its event');
$ok(TeamRunner::stallFor($pdo, $t) === null, 'TeamRunner::stallFor: a ticket on its condition is never stalled');
$g = $mk('Idle at Confirmation, no condition', $conf + ['rel' => 'never-sent-2035.zip']);
$ok(TeamRunner::stallFor($pdo, $task($g)) !== null, 'control: the same idle ticket without a condition is a stall');
DecidingPm::confirm($pdo);
$ok($recs($e, DecidingPm::CONDITION . '%') === 1, 'the condition is said once');
$byte($e, 604);
$verifier($e, 'Verify: pass. The usage hold happened at 21:00 UTC and the lane took the calls.');
$ok($task($e)['cleared_at'] !== null && DecidingPm::condition($pdo, $task($e)) === '', 'the event happened and its verify passed: closed, the condition gone');

// ---- open steps, a later failed verify call, a task call holding it
$h = $mk('Steps to confirm', $conf + ['rel' => 'runs-line-2029.zip']);
GaugeTasks::stepAdd($pdo, $h, 'the Runs line', 'Jason sees the line', 'he says so', 'tester');
$byte($h, 604); $verifier($h, 'Verify: pass.');
$ok($task($h)['cleared_at'] === null && $recs($h, '%once its 1 open step is confirmed%') === 1, 'an open step: not closed, said');
$i = $mk('A verify call held by the PM', $conf + ['rel' => 'runs-line-2029.zip', 'session' => 'PM task call (9-1)', 'session_at' => gmdate('Y-m-d H:i:s')]);
$byte($i, 604); $verifier($i, 'Verify: pass.');
$ok($task($i)['cleared_at'] === null, 'a PM task call holding it: its outcome decides, the PM doesn\'t close it under it');

// ---- #2029's own shape: a session shipped release #607 (its release.json naming the ticket) but never moved the ticket: it sits at Planning
$pdo->exec("INSERT INTO site_releases (id, state, zip_name) VALUES (607, 'live', 'runs-line-2029b.zip'), (608, 'live', 'part-one-2035.zip')");
$k = $mk('Shipped by a session, left at Planning', ['stage' => 'planning', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 3600 * 6), 'session' => 'Session (session_01CXLi5gi5nb5FjcXETqHuxb)', 'session_at' => gmdate('Y-m-d H:i:s', time() - 3600 * 6)]);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:607', (string) $k]);
$byte($k, 607);
$verifier($k, 'Verify: pass. Release #607 (runs-line-2029b.zip) Live 15:36:37 UTC; the line reads right.');
$t = $task($k);
$ok($t['cleared_at'] !== null && $t['stage'] === 'confirmation' && str_contains((string) $t['done_how'], 'runs-line-2029b.zip'), '#2029\'s shape: its own release Live and byte-checked, its verifier\'s pass names it: Done, its stage brought to Confirmation');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_task_moves WHERE task_id = $k AND from_stage = 'planning' AND to_stage = 'confirmation'")->fetchColumn() === 1, 'the stage move is in its History, by the deciding PM');
DecidingPm::unconfirm($pdo, $k, 'CEO (session_test)');
$t = $task($k);
$ok($t['cleared_at'] === null && $t['stage'] === 'planning', 'its Undo puts it back open at Planning, where it stood');
$l = $mk('At Planning, a release not its own', ['stage' => 'planning', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 3600 * 6)]);
$byte($l, 607); $verifier($l, 'Verify: pass. Release #607 (runs-line-2029b.zip) Live.');
$ok($task($l)['cleared_at'] === null, 'off Confirmation, a release that isn\'t the ticket\'s own closes nothing');
$m = $mk('At Building, moved since its verify', ['stage' => 'building', 'stage_at' => gmdate('Y-m-d H:i:s', time() + 60)]);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:604', (string) $m]);
$byte($m, 604); $verifier($m, 'Verify: pass. Release #604 (runs-line-2029.zip) Live.');
$ok($task($m)['cleared_at'] === null, 'moved since its verify (sent back to Building): not closed');
$o = $mk('One part of a multi-release ticket', ['stage' => 'building', 'stage_at' => gmdate('Y-m-d H:i:s', time() - 3600)]);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?), (?, ?)')->execute(['wqticket:608', (string) $o, 'more:608', 'part two: the page']);
$byte($o, 608); $verifier($o, 'Verify: pass. Release #608 (part-one-2035.zip) Live.');
$ok($task($o)['cleared_at'] === null, 'a part with more to come ("more" in its release.json): not closed');

// ---- the drain's backstop (resume): a pass recorded while the PM was off closes on the next drain
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 3, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'undo']]]));
$j = $mk('Verified while the PM was off', $conf + ['rel' => 'runs-line-2029.zip']);
$byte($j, 604); $verifier($j, 'Verify: pass.');
$ok(!DecidingPm::on($pdo) && $task($j)['cleared_at'] === null, 'the PM off: its event closes nothing (the stage dispatch owns it then)');
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 4, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
DecidingPm::resume($pdo);
$ok($task($j)['cleared_at'] !== null, 'back on: the drain (DecidingPm::resume) closes it as the backstop');
$ok($task($g)['cleared_at'] === null && $task($h)['cleared_at'] === null, 'the drain closes nothing without its evidence');

echo $f ? "$f of $n failed\n" : "all $n passed\n";
$pdo->exec('DROP DATABASE dpm3c_test');
exit($f ? 1 : 0);
