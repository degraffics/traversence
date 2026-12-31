<?php
// Jason, 2026-12-23: "every task requires a response and zero dead-end". Every support task and ticket state has an exit that runs by itself.
// #2263 A2 (0184 §5's note of 2026-12-23, superseding the hand-off chain): a stopped task runs again once at most, then stops with ONE question
// to its named owner (the Project Manager) and no task is made; the owner's answer (Run, a change, a withdrawal) is its exit; a "cannot" is the
// same rule; a lost wait or a No-go that asks nothing or an unanswered escalation is found by the watchdog. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php no_dead_ends.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 500)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
// the live mirror carries the queue's pause (app/data/support-paused.json): this test runs with no pause, as pause_allow.php does, the file put back after (#2380; Release & QA move 21262)
$pfNde = $app . '/data/support-paused.json'; $keptNde = is_file($pfNde) ? (string) file_get_contents($pfNde) : null;
if ($keptNde !== null) { unlink($pfNde); register_shutdown_function(function () use ($pfNde, $keptNde) { if (!is_file($pfNde)) file_put_contents($pfNde, $keptNde); }); }
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
SupportQueue::reset(); $S = 'SupportQueue';
if (property_exists('SupportRun', 'capSeam')) SupportRun::$capSeam = 1000;   // #399: this test is about something else that sends more than six at once; the cap's own test is run_cap.php
$calls = []; SupportRun::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$mk = function (string $subj) use ($S, $pdo) { $id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test'); if (method_exists('SupportQueue', 'access')) $pdo->exec('UPDATE support_tickets SET visibility = \'staff\' WHERE id = ' . (int) $id); return $id; };   // #2525: a member's ticket is restricted from its first save; this test reads the runners, so it is opened to staff (as the PM would)
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$byText = function (string $like) use ($pdo) { $q = $pdo->prepare('SELECT * FROM support_tasks WHERE task LIKE ? ORDER BY id DESC LIMIT 1'); $q->execute([$like]); return $q->fetch(PDO::FETCH_ASSOC) ?: null; };
$move = function (array $m) use ($pdo) { static $k = 1000; $m['n'] = ++$k; return SupportRun::fromGit($pdo, json_encode(['moves' => [$m]])); };
$stop = function (int $id) use ($pdo, $task, $S) { $t = $task($id); $r = new ReflectionMethod('SupportRun', 'block'); $r->setAccessible(true); return $r->invoke(null, $pdo, $t, $S::ticket($pdo, (int) $t['ticket_id']), 'a test stop', 'its next owner rules on it', ''); };

// 0. every state has an exit (a new status fails this until its exit is named here and built)
$exits = ['Queued' => 'onTask on the event, the sweep; a sent call: onStarted, or lostCalls (its timeout); a wait: its event, or the watchdog (its timeout)', 'Running' => 'its result (applyResult, onBatchAnswer, onBuildAnswer), or lostCalls (its timeout)', 'No-go' => 'its one question: the owner\'s Run, a change or a withdrawal; the watchdog asks one that asks nothing', 'Done' => 'terminal', 'Withdrawn' => 'terminal (withdrawn with its reason, #2263 Release A)'];
$ok('every task status has a named exit', array_diff(SupportQueue::TASK_STATUSES, array_keys($exits)) === [] && array_diff(array_keys($exits), SupportQueue::TASK_STATUSES) === [], SupportQueue::TASK_STATUSES);
$tex = ['Incoming' => 'tick', 'Diagnosing' => 'derive/tick', 'Evaluating' => 'derive/tick', 'Resolving' => 'derive/tick', 'Escalated' => 'watchdog: the CEO answers', 'Pending' => 'pending_until/tick', 'Verifying' => 'derive/tick', 'Resolved' => 'three_days', 'Closed' => 'terminal'];
$ok('every ticket status has a named exit', array_diff(SupportQueue::STATUSES, array_keys($tex)) === [], SupportQueue::STATUSES);
// #2445: each kind of Pending has its exit too (a new kind fails this until its exit is named here and built).
$pex = ['requester' => 'the reply; reminder at 2 days, closed at 7', 'ticket' => 'the other ticket closes', 'service' => 'the answer; flagged when it is late', 'date' => 'the date',
    // The dated gap (decisions/0184, note of 2026-12-25 on #2445): this wait has no reminder until #2456, due 2026-12-27 06:38 UTC for ticket 5 and 48 hours after the first release's
    // Live for any other, and no 7-day close until #2460 (queue move 22013), due 2026-12-31 06:38 UTC. Until then: his own ruling, the brief run again or withdrawn, or a task added.
    'founder' => 'his own ruling; the reminder comes with #2456, the close with #2460'];
$ok('every kind of Pending has a named exit', array_diff(array_keys(SupportQueue::PENDING), array_keys($pex)) === [], array_keys(SupportQueue::PENDING));

// 1. a stop runs the task once more; 2. a second stop asks ONE question to the Project Manager, and no task is made
$a = $mk('A stop'); $ta = $S::addTask($pdo, $a, 'Write the plan', 'plan', 'Project Manager', 'test');
$calls = []; $n0 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn(); $r = $stop($ta);
$ok('a stop runs the task once more at once (a new call), no task made', $task($ta)['status'] === 'Queued' && (int) $task($ta)['tries'] === 1 && count($calls) === 1 && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n0, [$r, $task($ta), count($calls)]);
$calls = []; $r = $stop($ta);
$ok('a second stop is not run again: ONE question to the Project Manager, its why kept, no task made', $task($ta)['status'] === 'No-go' && !$calls && strpos((string) $task($ta)['next_step'], 'No-go: a test stop') === 0 && strpos((string) $task($ta)['next_step'], ' · Question to Project Manager: ') !== false && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n0 && $byText('Resolve task #' . $ta . ':%') === null, [$r, $task($ta)]);
$ok('the question is applied through the one applier, with a thread line', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a AND body LIKE 'Applied (code, the system): question: task #$ta stops:%'")->fetchColumn() === 1);
// 3. the owner's answer is its Run: it runs again with its one retry afresh
$calls = []; SupportRun::rerun($pdo, $ta, $a);
$ok('the owner\'s Run sends it again (Queued until its start is confirmed), its retry afresh', $task($ta)['status'] === 'Queued' && (int) $task($ta)['tries'] === 0 && count($calls) === 1, [$task($ta), $calls]);
SupportRun::watchdog($pdo);
$ok('the watchdog re-hands nothing: a No-go that asked its question waits for its owner', $byText('Resolve task #%') === null);
// 4. a session's "cannot" is the same rule
$b = $mk('A cannot'); $tb = $S::addTask($pdo, $b, 'Fix the cause', 'task', 'Build & QA Sessions', 'test');
$out = $move(['task' => $tb, 'ticket' => $b, 'event' => 'cannot', 'why' => 'a 20-turn session cannot build and send a release', 'session' => 'st-x']);
$ok('a "cannot" is applied: the task runs once more', $task($tb)['status'] === 'Queued' && (int) $task($tb)['tries'] === 1, [$out, $task($tb)]);
$out = $move(['task' => $tb, 'ticket' => $b, 'event' => 'cannot', 'why' => 'still cannot build it', 'session' => 'st-x2']);
$ok('a second "cannot" stops it with one question, no task made', $task($tb)['status'] === 'No-go' && strpos((string) $task($tb)['next_step'], ' · Question to Project Manager: ') !== false && $byText('Resolve task #' . $tb . ':%') === null, [$out, $task($tb)]);
// 5. the watchdog: a No-go task that asks no question (as left before this release, once moved from Blocked)
$c = $mk('Left blocked'); $tc = $S::addTask($pdo, $c, 'Old task', 'plan', 'Project Manager', 'test');
$pdo->exec("UPDATE support_tasks SET status = 'No-go', call_id = '', next_step = 'No-go: old · Next: the Project Manager' WHERE id = $tc");
SupportRun::watchdog($pdo);
$ok('the watchdog has a No-go that asks nothing ask its one question (no task made)', $task($tc)['status'] === 'No-go' && strpos((string) $task($tc)['next_step'], 'Question to Project Manager: ') !== false && $byText('Resolve task #' . $tc . ':%') === null, $task($tc));
// 5b. a chain made before A2: its resolving task's answer still runs the stopped task again
$pdo->exec("UPDATE support_tasks SET next_step = 'No-go: old · " . SupportRun::WAITING . " (Project Manager)' WHERE id = $tc");
$pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), ?, 'decide', 'Project Manager', 'Done', UTC_TIMESTAMP(), 'Run it again with the scope named')")->execute([$c, 'Resolve task #' . $tc . ': Old task stopped']);
$calls = []; SupportRun::watchdog($pdo);
$ok('a resolving task made before A2, done: the stopped task runs again with its answer', $task($tc)['status'] === 'Queued' && count($calls) === 1 && strpos((string) ($calls[0]['brief'] ?? ''), 'after task #') !== false, [$task($tc), $calls]);
// 6. a wait past its limit is a timeout: once more, then one question
$d = $mk('Waiting'); $td = $S::addTask($pdo, $d, 'Release it', 'release', 'Build & QA Sessions', 'test');
$old = gmdate('Y-m-d H:i:s', time() - 30 * 3600); $pdo->exec("UPDATE support_tickets SET status_at = '$old' WHERE id = $d");
$ok('a release task waits Queued for its event', $task($td)['status'] === 'Queued' && strpos((string) $task($td)['next_step'], 'waiting for') === 0, $task($td));
SupportRun::watchdog($pdo);
$ok('a wait with nothing heard in 24 hours is a timeout: it waits once more (its retry)', $task($td)['status'] === 'Queued' && (int) $task($td)['tries'] === 1, $task($td));
$pdo->exec("UPDATE support_tickets SET status_at = '$old' WHERE id = $d"); SupportRun::watchdog($pdo);
$ok('timed out again: one question, no task made', $task($td)['status'] === 'No-go' && strpos((string) $task($td)['next_step'], 'No-go: timed out: nothing was heard in 24 hours') === 0 && $byText('Resolve task #' . $td . ':%') === null, $task($td));
// 7. an escalation with no one asked: the CEO answers it, the work goes on
$e = $mk('Escalated'); $S::addTask($pdo, $e, 'Confirm category and area', 'diagnose', 'Project Manager', 'test');
$S::apply($pdo, $e, 'escalate', ['reason' => 'needs a ruling'], 'a person');
$ok('the ticket is Escalated with its question open', (string) $S::ticket($pdo, $e)['status'] === 'Escalated' && $S::questionOpen($pdo, $S::ticket($pdo, $e)));
SupportRun::watchdog($pdo); $ans = $byText('Answer the escalation%');
$ok('the watchdog gives the CEO a task to answer it (sent: Queued until its start is confirmed)', $ans && (int) $ans['ticket_id'] === $e && $ans['agent'] === 'CEO' && $ans['status'] === 'Queued' && (string) $ans['call_id'] !== '', $ans);
SupportRun::watchdog($pdo);
$ok('it is not asked twice while that task runs', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $e AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1);
$move(['task' => (int) $ans['id'], 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'Decided within Tier IV: go on as asked', 'session' => 'st-ceo2']);
$ok('the CEO\'s answer takes the ticket out of Escalated', (string) $S::ticket($pdo, $e)['status'] !== 'Escalated', $S::ticket($pdo, $e)['status']);
// 8. a build task never goes to a 20-turn session: the site's release job takes it, and a job it can't send stops by the rule
$f = $mk('Build'); $calls = []; $tf = $S::addTask($pdo, $f, 'Fix the cause in app/lib/X.php', 'build', 'Build & QA Sessions', 'test');
$ok('a build task is not sent to a 20-turn session', !array_filter($calls, fn ($p) => (int) $p['task'] === $tf), $calls);
$ok('a build job the site cannot send (no Batch key here): tried once more, then one question, no task made', $task($tf)['status'] === 'No-go' && (int) $task($tf)['tries'] === 1 && strpos((string) $task($tf)['next_step'], ' · Question to Project Manager: ') !== false && $byText('Resolve task #' . $tf . ':%') === null, $task($tf));
$g = $mk('Built'); $tg = $S::addTask($pdo, $g, 'Build it', 'plan', 'Build & QA Sessions', 'test'); $pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'rel-st$tg-1' WHERE id = $tg");
SupportRun::onBuildAnswer($pdo, "rel-st$tg-1", true, 'Release job sent: rel-x.zip is in releases/inbox');
$ok('a build job that was sent marks its task done with the release named', $task($tg)['status'] === 'Done' && strpos((string) $task($tg)['evidence'], 'rel-x.zip') !== false, $task($tg));
// 9. the session brief never says to stop silently
$ok('the session brief asks for a recorded "cannot", never a silent stop', strpos((string) file_get_contents($app . '/lib/SupportRun.php'), 'do not record it') === false && strpos((string) file_get_contents($app . '/lib/SupportRun.php'), 'support_move.py cannot') !== false);
// 10. #2380 (decisions/0184 §5's note; Tier IV move 21006, conditions 21004 and 21005): a ticket that follows its Work ticket's run has an exit
// from every state of that Work ticket: closed, withdrawn (undone), missing, idle past WAIT_HOURS; the watchdog's branch runs before the timeout
foreach (['control_gauge_tasks', 'control_gauge_task_git', 'control_ticket_sessions'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
foreach (['Database.php', 'ControlLog.php'] as $f) if (is_file($app . '/lib/' . $f)) require_once $app . '/lib/' . $f;
require_once $app . '/lib/GaugeTasks.php'; GaugeTasks::ensure($pdo);
$pdo->exec('CREATE TABLE control_ticket_sessions (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL, session VARCHAR(120) NOT NULL DEFAULT \'\', role VARCHAR(80) NOT NULL DEFAULT \'\', kind VARCHAR(12) NOT NULL DEFAULT \'start\', body TEXT NULL, answered_at DATETIME NULL)');
$follower = function (int $w) use ($pdo) {
    $pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, item, kind, what, bucket, why, who, ticket, stage, stage_at) VALUES ($w, UTC_TIMESTAMP(), 'area:records', 'Follow $w', 'fix', 'Follow $w', 'task', 'x', 'Session (t)', 'work', 'planning', UTC_TIMESTAMP())");
    $l = SupportIntake::linkWork($pdo, $w, 'Session (t)');
    $ids = array_map('intval', $pdo->query('SELECT id FROM support_tasks WHERE ticket_id = ' . (int) $l['id'] . " AND status = 'Queued' AND next_step = 'waiting for Work #$w (its run on the Work queue)'")->fetchAll(PDO::FETCH_COLUMN));
    return [(int) $l['id'], $ids];
};
$woke = function (array $ids) use ($task) { foreach ($ids as $i) { $t = $task($i); if (strpos((string) $t['next_step'], 'waiting for Work #') === 0) return false; } return $ids !== []; };
[$k1, $w1] = $follower(9101);
$ok('a follower waits for its Work ticket\'s run: Queued with its reason, never Running, nothing sent', $w1 !== [] && !array_filter($calls, fn ($p) => in_array((int) $p['task'], $w1, true)), $w1);
SupportRun::sweep($pdo);
$ok('the sweep leaves a follower of an open, active Work ticket waiting', !$woke($w1));
$pdo->exec("UPDATE support_tickets SET status_at = UTC_TIMESTAMP() - INTERVAL 30 HOUR WHERE id = $k1"); SupportRun::watchdog($pdo); SupportRun::watchdog($pdo);   // twice: one run alone would only use up the stop rule's one retry (Release & QA move 21093)
$ok('the timeout (21005 (b)) never blocks a follower of an active Work ticket, even with its ticket quiet past WAIT_HOURS: no retry used, no No-go, no timeout line', !$woke($w1) && !array_filter($w1, fn ($i) => $task($i)['status'] !== 'Queued' || (int) $task($i)['tries'] !== 0) && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $k1 AND body LIKE 'No-go: timed out%'")->fetchColumn() === 0, array_map($task, $w1));
// closed: GaugeTasks' close paths send onWork('closed') at once (R38)
$calls = []; GaugeTasks::withdraw($pdo, 9101, 'a test withdrawal', 'test');
$ok('exit: withdrawn (GaugeTasks::withdraw → pmEvent, 21005 (c)) wakes its followers at once into their normal route', $woke($w1) && array_filter($calls, fn ($p) => in_array((int) $p['task'], $w1, true)), array_map($task, $w1));
[$k2, $w2] = $follower(9102); $calls = [];
GaugeTasks::clearFix($pdo, 9102, 'rel-2380.zip');
$ok('exit: closed (GaugeTasks::clearFix) wakes them at once', $woke($w2), array_map($task, $w2));
[$k3, $w3] = $follower(9103);
GaugeTasks::undo($pdo, 9103, 'test');
$ok('exit: undone (GaugeTasks::undo) wakes them at once', $woke($w3), array_map($task, $w3));
[$k4, $w4] = $follower(9104);
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = 9104");   // a close path that sends no event (QueueReview, FlowGuard, …)
$ok('a close with no event leaves them waiting until the watchdog', !$woke($w4));
SupportRun::watchdog($pdo);
$ok('exit: closed with no event: the watchdog wakes them (its backstop)', $woke($w4), array_map($task, $w4));
[$k5, $w5] = $follower(9105);
$pdo->exec("DELETE FROM control_gauge_tasks WHERE id = 9105"); SupportRun::watchdog($pdo);
$ok('exit: missing (the Work ticket is gone): the watchdog wakes them', $woke($w5), array_map($task, $w5));
[$k6, $w6] = $follower(9106);
$pdo->exec("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 30 HOUR, stage_at = UTC_TIMESTAMP() - INTERVAL 30 HOUR WHERE id = 9106");
$pdo->exec("INSERT INTO control_ticket_sessions (task_id, at) VALUES (9106, UTC_TIMESTAMP() - INTERVAL 2 HOUR)");
SupportRun::watchdog($pdo);
$ok('a session record on the Work ticket within WAIT_HOURS keeps it active (21005 (a): stage_at or its newest session row)', !$woke($w6) && SupportRun::followed($pdo, $S::ticket($pdo, $k6)) === 9106);
$pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 30 HOUR WHERE task_id = 9106");
$pdo->exec("UPDATE support_tickets SET status_at = UTC_TIMESTAMP() - INTERVAL 30 HOUR WHERE id = $k6"); $calls = [];
SupportRun::watchdog($pdo);
$ok('exit: idle past WAIT_HOURS: the watchdog\'s branch (before the timeout, 21004) wakes them into their normal route, not a timeout', $woke($w6) && !array_filter($pdo->query("SELECT body FROM support_thread WHERE ticket_id = $k6 AND body LIKE 'No-go: timed out%'")->fetchAll(PDO::FETCH_COLUMN)) && array_filter($calls, fn ($p) => in_array((int) $p['task'], $w6, true)), array_map($task, $w6));
$ok('a woken task is not waited again by onTask (the one follow test agrees): it ran once, by its normal route', !array_filter($w6, fn ($i) => strpos((string) $task($i)['next_step'], 'waiting for Work #') === 0) && SupportRun::followed($pdo, $S::ticket($pdo, $k6)) === 0);
// CTO move 21091: more active followers than the watchdog's limit, ahead of an idle one, never hide it
$act = []; foreach ([9111, 9112, 9113] as $w) $act[] = $follower($w);
[$k7, $w7] = $follower(9117);
$pdo->exec("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 30 HOUR, stage_at = UTC_TIMESTAMP() - INTERVAL 30 HOUR WHERE id = 9117");
$nw = SupportRun::wakeFollowers($pdo, 0, count($w7));   // a limit smaller than the active followers ahead of it
$ok('an idle follower behind more active followers than the limit is still woken (all are read; the limit caps only the woken)', $woke($w7) && $nw === count($w7) && !array_filter($act, fn ($a) => $woke($a[1])), [$nw, array_map($task, $w7)]);
// Release & QA move 21093: a follower on a paused ticket is left to the pause, and woken once the pause lifts
[$k8, $w8] = $follower(9118);
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = 9118");
$pf = $app . '/data/support-paused.json'; $keptPause = is_file($pf) ? (string) file_get_contents($pf) : null;
file_put_contents($pf, json_encode(['why' => 'test: 2380 pause', 'allow' => [999999]]));
SupportRun::watchdog($pdo); $pausedStill = !$woke($w8);
if ($keptPause === null) unlink($pf); else file_put_contents($pf, $keptPause);
SupportRun::watchdog($pdo);
$ok('a follower on a paused ticket is not woken; once the pause lifts, the watchdog wakes it', $pausedStill && ($keptPause !== null || $woke($w8)), array_map($task, $w8));
// Release & QA move 21093: with no control_ticket_sessions table, followed() falls back to the Work ticket's stage_at
[$k9, $w9] = $follower(9119);
$pdo->exec('DROP TABLE IF EXISTS control_ticket_sessions');
$fresh = SupportRun::followed($pdo, $S::ticket($pdo, $k9));
$pdo->exec("UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL 30 HOUR, stage_at = UTC_TIMESTAMP() - INTERVAL 30 HOUR WHERE id = 9119");
$ok('no control_ticket_sessions table: followed() uses stage_at alone (fresh: followed; past WAIT_HOURS: not), and never throws', $fresh === 9119 && SupportRun::followed($pdo, $S::ticket($pdo, $k9)) === 0);
// rules_check FAILURE-IS-A-TICKET: a follow test that cannot read the Work queue is not followed (its tasks run) and the failure is one ticket
$pdo->exec('RENAME TABLE control_gauge_tasks TO control_gauge_tasks_away');
$fb = SupportRun::followed($pdo, $S::ticket($pdo, $k9)); SupportRun::followed($pdo, $S::ticket($pdo, $k9));
$pdo->exec('RENAME TABLE control_gauge_tasks_away TO control_gauge_tasks');
$ok('a follow test that cannot read the Work queue gives 0 (no dead end) and opens one System ticket, never a stream', $fb === 0 && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key = 'system:support-follow-test'")->fetchColumn() === 1);
$src = (string) file_get_contents($app . '/lib/SupportRun.php'); $wd = substr($src, strpos($src, 'public static function watchdog('), 6000);
$ok('the watchdog\'s follower branch runs before the timeout query, which excludes "waiting for Work #%"', strpos($wd, 'self::wakeFollowers($pdo, 0, $limit)') !== false && strpos($wd, 'self::wakeFollowers($pdo, 0, $limit)') < strpos($wd, "t.next_step NOT LIKE 'waiting for Work #%'") && substr_count($src, 'self::followed($pdo, ') === 2);

if ($keptNde !== null) file_put_contents($pfNde, $keptNde);
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
