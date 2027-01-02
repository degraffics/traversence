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
// sm-stopped-question-runner (move 3454; 1961 extended, CTO's diagnosis 3451 (3)): its one question now has its one runner, the Project Manager's decide task (§13)
$ok('a second stop is not run again: ONE question to the Project Manager, its why kept, no task made but its one decide task', $task($ta)['status'] === 'No-go' && strpos((string) $task($ta)['next_step'], 'No-go: a test stop') === 0 && strpos((string) $task($ta)['next_step'], ' · Question to Project Manager: ') !== false && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n0 + 1 && $byText('Resolve task #' . $ta . ':%') === null && $byText(SupportRun::DECIDE_STOP_PREFIX . $ta . ':%') !== null && !array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === $ta), [$r, $task($ta)]);
$ok('the question is applied through the one applier, with a thread line', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a AND body LIKE 'Applied (code, the system): question: task #$ta stops:%'")->fetchColumn() === 1);
// 3. the owner's answer is its Run: it runs again with its one retry afresh
// sm-queue-six-tickets (#407 move 4747 §2): a ticket holding its place runs one paid task at a time, so its decide task (tested in §13) is set aside first
$aside = fn (int $k) => $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn', call_id = '', next_step = 'Withdrawn: set aside by no_dead_ends.php (one paid task at a time per ticket)' WHERE ticket_id = $k AND action = 'decide' AND status IN ('Queued', 'Running')");
$aside($a);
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
$aside($c); $calls = []; SupportRun::watchdog($pdo);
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

// 11. #407 r4 sq-decide-407d (decisions/0184 §5's note of 2027-01-01; the CTO's Tier IV Go with six conditions, support move 1961): a Diagnostic's
// No-go question gets its runner, one Project Manager decide task; typed answers only; no re-handing; the clock starts; the backlog's one-time sweep.
SupportQueue::$adrSeam = fn (array $t) => ['answer' => '', 'line' => ''];   // the ADR check gives no answer: "couldn't check", a No-go
$P = SupportRun::DECIDE_PREFIX;
$decides = function (int $k) use ($pdo, $P) { $q = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND action = 'decide' AND task LIKE ? ORDER BY id"); $q->execute([$k, $P . '%']); return $q->fetchAll(PDO::FETCH_ASSOC); };
$diagStop = function (string $subj, int $cw = 0) use ($mk, $pdo, $S) {   // the playbook's own Diagnostic, as a ticket entering Diagnosing gets it (derive loads its steps)
    $k = $mk($subj); $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing', capacity_wait = $cw WHERE id = $k"); $S::derive($pdo, $k, 'test');
    $d = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $k AND action = 'diagnose' AND task LIKE 'ADR%' ORDER BY id LIMIT 1")->fetchColumn(); return [$k, $d]; };
$result = fn (int $tid, array $acts, string $ev = 'Read the two lines on the thread') => SupportRun::applyResult($pdo, ['task' => $tid, 'outcome' => 'done', 'evidence' => $ev, 'actions' => $acts], 'Project Manager (st-pm)');
// condition 1: one decide task, the question's one runner, at most one per stopped Diagnostic, in line under the run cap
$calls = []; [$h, $th] = $diagStop('Decide one: the map tiles are blank'); $dh = $decides($h);
$ok('r4 (1): a Diagnostic No-go (after its one retry) asks one question and gets ONE Project Manager decide task, sent in its turn', $task($th)['status'] === 'No-go' && strpos((string) $task($th)['next_step'], SupportRun::DIAG_NOGO) !== false && strpos((string) $task($th)['next_step'], 'Question to Project Manager: ') !== false
    && count($dh) === 1 && $dh[0]['agent'] === 'Project Manager' && SupportRun::isDecide($dh[0]) === $th && $dh[0]['status'] === 'Queued' && (string) $dh[0]['call_id'] !== '' && array_filter($calls, fn ($p) => (int) $p['task'] === (int) $dh[0]['id']), [$task($th), $dh]);
$ok('r4 (1): its question\'s thread line names its runner (words stay true), where another stop\'s says no task is made', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $h AND body LIKE 'Applied (code, the system): question: task #$th stops:%Its answer is run by code: the Project Manager%'")->fetchColumn() === 1);
SupportRun::watchdog($pdo); SupportRun::watchdog($pdo); SupportRun::reclaim($pdo);
$ok('r4 (1): the watchdog and reclaim make no second decide task and never rerun the Diagnostic while its decide task is open', count($decides($h)) === 1 && $task($th)['status'] === 'No-go', [$decides($h), $task($th)]);
$ref = new ReflectionMethod('SupportRun', 'handOff'); $ref->invoke(null, $pdo, $task($th), $S::ticket($pdo, $h), SupportRun::DIAG_NOGO . ': asked again', '');
$ok('r4 (1): a hand-off asked again while the decide task is open makes none: one runner per question', count($decides($h)) === 1, $decides($h));
SupportRun::$capSeam = 0; [$h0, $th0] = $diagStop('Decide one: places full'); $d0 = $decides($h0); SupportRun::$capSeam = 1000;
$ok('r4 (1): with every place taken the decide task waits in line (RUN_CAP), Queued and unsent, and starts in the queue\'s order', count($d0) === 1 && $d0[0]['status'] === 'Queued' && (string) $d0[0]['call_id'] === '' && strpos((string) $d0[0]['next_step'], SupportRun::PLACE) === 0, $d0);
// condition 2: typed answers only
// #407 r5: what a refused answer then does (the stop rule at once, its place freed) is §12's; here, which answers are refused
$no = []; foreach ([[['type' => 'task_add', 'task' => 'Something else']], [['type' => 'move', 'event' => 'closed_set', 'reason' => 'set']], [['type' => 'move', 'event' => 'cause_found', 'reason' => 'a'], ['type' => 'move', 'event' => 'escalate', 'reason' => 'b']], [['type' => 'move', 'event' => 'pend', 'reason' => 'c']]] as $bad) $no[] = SupportRun::decideAnswerRefusal(SupportRun::decideCite($bad)) !== '' ? 'refused' : 'applied';
$ok('r4 (2): a decide task\'s result is refused unless it is one typed answer (a task_add, a closed_set with no cite, two moves, a pend)', $no === ['refused', 'refused', 'refused', 'refused'] && $task((int) $dh[0]['id'])['status'] !== 'Done' && $S::ticket($pdo, $h)['status'] === 'Diagnosing', [$no, $task((int) $dh[0]['id'])]);
$calls = []; $w = $result((int) $dh[0]['id'], [], 'Nothing is set for this; run the check again');
$ok('r4 (2): no action: the decide task is Done and the Diagnostic runs again once with that answer', $task((int) $dh[0]['id'])['status'] === 'Done' && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $h AND body LIKE 'The Diagnostic runs once more: the Project Manager%s decision answered so%'")->fetchColumn() === 1, [$w, $task($th)]);
$tierH = (int) $S::ticket($pdo, $h)['tier'];
$ok('r4 (3): its second No-go makes no second hand-off: no second decide task, the ticket escalates by §2\'s table (Escalated, its answerer at its tier)', count($decides($h)) === 1 && $task($th)['status'] === 'No-go' && $S::ticket($pdo, $h)['status'] === 'Escalated' && $S::questionOpen($pdo, $S::ticket($pdo, $h)), [$decides($h), $task($th), $S::ticket($pdo, $h)['status']]);
SupportRun::watchdog($pdo); SupportRun::watchdog($pdo);
$ok('r4 (3): the Escalated watchdog asks the open question once (one "Answer the escalation" task, never a second decide task)', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $h AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1 && count($decides($h)) === 1);
[$i1, $ti1] = $diagStop('Decide two: the guide is already set'); $di1 = $decides($i1)[0];
$result((int) $di1['id'], [['type' => 'move', 'event' => 'closed_set', 'cite' => 'decisions/0164 §2', 'reason' => 'already set by the crawler rules']]);
$ok('r4 (2): closed as already set, with its cite: the ticket is Closed, the decide task Done, the Diagnostic withdrawn by that answer', $S::ticket($pdo, $i1)['status'] === 'Closed' && $task((int) $di1['id'])['status'] === 'Done' && $task($ti1)['status'] === 'Withdrawn', [$S::ticket($pdo, $i1)['status'], $task((int) $di1['id']), $task($ti1)]);
[$i2, $ti2] = $diagStop('Decide three: the cause is the cache'); $di2 = $decides($i2)[0];
$result((int) $di2['id'], [['type' => 'move', 'event' => 'cause_found', 'reason' => 'the cache keeps the old tiles']]);
$ok('r4 (2): cause found: the ticket is in Evaluating and the Diagnostic withdrawn by that answer', $S::ticket($pdo, $i2)['status'] === 'Evaluating' && $task((int) $di2['id'])['status'] === 'Done' && $task($ti2)['status'] === 'Withdrawn', [$S::ticket($pdo, $i2)['status'], $task($ti2)]);
[$i3, $ti3] = $diagStop('Decide four: needs a higher tier'); $di3 = $decides($i3)[0];
$result((int) $di3['id'], [['type' => 'move', 'event' => 'escalate', 'reason' => 'needs the CTO']]);
$ok('r4 (2): escalate at its tier: Escalated, the Diagnostic withdrawn, its question open for the watchdog', $S::ticket($pdo, $i3)['status'] === 'Escalated' && $task($ti3)['status'] === 'Withdrawn' && $S::questionOpen($pdo, $S::ticket($pdo, $i3)), [$S::ticket($pdo, $i3)['status'], $task($ti3)]);
[$i4, $ti4] = $diagStop('Decide five: a refused answer'); $di4 = $decides($i4)[0]; $pdo->exec("UPDATE support_tickets SET category = 'Nope' WHERE id = $i4");
$result((int) $di4['id'], [['type' => 'move', 'event' => 'cause_found', 'reason' => 'x']]);
$ok('r4 (2): an answer the engine refuses is no answer: the decide task is not Done (the stop rule runs it once more) and the Diagnostic is not run', $task((int) $di4['id'])['status'] !== 'Done' && $task($ti4)['status'] === 'No-go', [$task((int) $di4['id']), $task($ti4)]);
// condition 3: the decide task itself stops: no further hand-off, the ticket escalates
[$j, $tj] = $diagStop('Decide six: the decide task cannot'); $dj = $decides($j)[0];
SupportRun::onCannot($pdo, (int) $dj['id'], 'the thread does not say', 'Project Manager (st-pm)'); SupportRun::onCannot($pdo, (int) $dj['id'], 'still cannot say', 'Project Manager (st-pm2)');
SupportRun::watchdog($pdo); SupportRun::watchdog($pdo);
$ok('r4 (3): a decide task that stops (twice) is not re-handed: no second decide task, the ticket Escalated, one "Answer the escalation" task', $task((int) $dj['id'])['status'] === 'No-go' && count($decides($j)) === 1 && $S::ticket($pdo, $j)['status'] === 'Escalated' && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $j AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1, [$task((int) $dj['id']), $S::ticket($pdo, $j)['status']]);
// a decide task whose question was answered another way is done by code, nothing sent
[$m1, $tm1] = $diagStop('Decide seven: answered by hand'); $dm = $decides($m1)[0];
$pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '' WHERE id = " . (int) $dm['id']); $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = $tm1");
$calls = []; SupportRun::onTask($pdo, (int) $dm['id']);
$ok('r4: a decide task whose Diagnostic no longer waits is done by code at its start, nothing sent', $task((int) $dm['id'])['status'] === 'Done' && !array_filter($calls, fn ($p) => (int) $p['task'] === (int) $dm['id']) && strpos((string) $task((int) $dm['id'])['evidence'], 'nothing is left to decide') !== false, $task((int) $dm['id']));
// condition 4: the clock starts on the block path; its tier never changes by time
[$c4, $tc4] = $diagStop('Decide eight: an import waiting for capacity', 1); $k4 = $S::ticket($pdo, $c4);
$ok('r4 (4): an import\'s clock starts when its Diagnostic stops (capacity_wait 0, its line on the thread)', (int) $k4['capacity_wait'] === 0 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $c4 AND body LIKE 'A runner has run on this ticket%'")->fetchColumn() === 1, $k4);
$t4 = (int) $k4['tier']; $p4 = (int) $k4['priority']; $S::apply($pdo, $c4, 'time_exceeded', ['reason' => 'test: past its time allowed'], 'the clock');
$ok('r4 (4): once its clock runs, the time_exceeded the tick sends raises its priority, never its tier (§2)', (int) $S::ticket($pdo, $c4)['tier'] === $t4 && (int) $S::ticket($pdo, $c4)['priority'] === $p4 - 1, $S::ticket($pdo, $c4));
// condition 5: the catch-up for stopped checks (standing since the CTO's No-go, move 2057: a busy ticket is read again on a later pass)
require_once $app . '/lib/SupportSettle.php'; $pdo->exec('DROP TABLE IF EXISTS support_settle_backup');
$old = function (string $subj, int $prio = 3, int $n = 1) use ($mk, $pdo) { $k = $mk($subj); $pdo->exec("UPDATE support_tickets SET status = 'Diagnosing', priority = $prio WHERE id = $k"); $ids = [];
    for ($i = 0; $i < $n; $i++) { $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, tries, next_step) VALUES (?, UTC_TIMESTAMP(), 'ADR and duplicate check', 'diagnose', 'Project Manager', 'No-go', 1, ?)")->execute([$k, 'No-go: the Diagnostic gave No-go: couldn\'t check · Question to Project Manager: task stopped: run it again with what it needs, change it, or withdraw it?']); $ids[] = (int) $pdo->lastInsertId(); }
    return [$k, $ids]; };
[$s1, $sd1] = $old('Sweep one', 3); [$s2, $sd2] = $old('Sweep two: critical', 1); [$s3, $sd3] = $old('Sweep three: two stopped', 3, 2); [$s4, $sd4] = $old('Sweep four: busy', 3);
$pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id) VALUES ($s4, UTC_TIMESTAMP(), 'Plan it', 'plan', 'Project Manager', 'Running', 'c-busy')"); $busy4 = (int) $pdo->lastInsertId();
$cand = array_column(SupportSettle::decideCandidates($pdo), 0);
$ok('r4 (5): the catch-up reads one per stopped ticket, in the queue\'s order (Critical first), never a busy one', array_values(array_intersect($cand, [$s1, $s2, $s3, $s4])) === [$s2, $s1, $s3], $cand);
$calls = []; [$made, $by] = SupportSettle::decideBacklog($pdo);
$sw = fn (int $k) => array_filter($decides($k), fn ($d) => $d['status'] !== 'Withdrawn');
$ok('r4 (5): it makes one decide task per stopped ticket, made only (Queued, unsent: the sweep starts them in order), and reports the count', $made === count($by) && isset($by[$s1], $by[$s2], $by[$s3]) && !isset($by[$s4]) && count($sw($s1)) === 1 && count($sw($s2)) === 1 && count($sw($s3)) === 1 && !$calls && $task($by[$s1])['call_id'] === '' && $task($by[$s1])['status'] === 'Queued', [$made, $by]);
$bk = (int) $pdo->query("SELECT COUNT(*) FROM support_settle_backup WHERE run = '" . SupportSettle::DECIDE_RUN . "' AND rule = 'backlog' AND ticket_id IN ($s1, $s2, $s3)")->fetchColumn();
$cnt = fn () => json_decode((string) $pdo->query("SELECT data FROM support_settle_backup WHERE run = '" . SupportSettle::DECIDE_RUN . "' AND rule = 'count'")->fetchColumn(), true);
$ok('r4 (5): each ticket backed up first, and its count row kept', $bk === 3 && (int) ($cnt()['made'] ?? -1) === $made, [$bk, $cnt()]);
$again = SupportSettle::decideBacklog($pdo);
$ok('r4 (5): safe twice: a second run makes nothing while the busy ticket is still busy', $again === [0, []] && count($sw($s1)) === 1 && count($sw($s3)) === 1 && !$sw($s4), $again);
$pdo->exec("UPDATE support_tasks SET status = 'Done', call_id = '' WHERE id = $busy4");
[$m4, $by4] = SupportSettle::decideBacklog($pdo);
$ok('r4 (5), move 2057: the ticket that was busy on the first pass gets its decide task once it is free (no marker ends the catch-up), made only', $m4 === 1 && isset($by4[$s4]) && count($sw($s4)) === 1 && SupportRun::isDecide($task($by4[$s4])) === $sd4[0] && $task($by4[$s4])['call_id'] === '' && (int) ($cnt()['made'] ?? -1) === $made + 1, [$m4, $by4, $cnt()]);
$ok('r4 (5): its backup is taken once, when its task is made', (int) $pdo->query("SELECT COUNT(*) FROM support_settle_backup WHERE run = '" . SupportSettle::DECIDE_RUN . "' AND rule = 'backlog' AND ticket_id = $s4")->fetchColumn() === 1 && SupportSettle::decideBacklog($pdo) === [0, []]);
$ul = (int) $pdo->query("SELECT id FROM support_thread WHERE ticket_id = $s1 AND body LIKE 'The Project Manager%s decision task was made for the stopped Diagnostic%catch-up for stopped checks. Undo withdraws it.' ORDER BY id DESC LIMIT 1")->fetchColumn();
$u = SupportRun::applyActions($pdo, $s1, [['type' => 'undo', 'line_id' => $ul, 'reason' => 'test: the catch-up\'s Undo']], 'a person', 'page');
$ok('r4 (5): each has its Undo: the decide task is withdrawn and the Diagnostic waits on its question as before', $ul > 0 && $u[0]['ok'] && $task($by[$s1])['status'] === 'Withdrawn' && $task($sd1[0])['status'] === 'No-go', [$u, $task($by[$s1])]);
$q = $pdo->prepare('SELECT * FROM support_thread WHERE id = ?'); $q->execute([(int) ($u[0]['line_id'] ?? 0)]); $undoLn = $q->fetch(PDO::FETCH_ASSOC);
$ok('#407 (CTO move 2170): the Undo\'s line says nothing runs the question now and points to Run on the stopped Diagnostic, or Escalate', $undoLn && SupportRun::nextOf($undoLn) === ['run' => (int) $sd1[0], 'escalate' => 1] && strpos((string) $undoLn['body'], 'Nothing runs the Diagnostic\'s question now. Next: Run the Diagnostic again, or Escalate the ticket.') !== false, $undoLn);
SupportSettle::decideBacklog($pdo); SupportSettle::decideBacklog($pdo);
$ok('r4 (5): an Undo holds: the catch-up never makes that Diagnostic\'s decide task again', !$sw($s1), $decides($s1));
$calls = []; SupportRun::sweep($pdo);
$ok('r4 (5): the clock\'s sweep then starts them, in the queue\'s order', (bool) array_filter($calls, fn ($p) => (int) $p['task'] === $by[$s2]) && (bool) array_filter($calls, fn ($p) => (int) $p['task'] === $by[$s3]) && !array_filter($calls, fn ($p) => (int) $p['task'] === $by[$s1]), array_column($calls, 'task'));
$cur = SupportSettle::cursor($pdo, SupportSettle::DECIDE_RUN); $few = SupportSettle::decideCandidates($pdo, 1, 0, $nx);
$ok('r4 (5): the catch-up reads LIMIT at a time past its cursor, which it keeps', $cur > 0 && count($few) <= 1 && $nx >= 0, [$cur, $few, $nx]);
// move 2057: the alarm's path made real: a decide task that could not be made is made when the watchdog asks again after WAIT_HOURS
SupportQueue::$adrSeam = fn (array $t) => ['answer' => '', 'line' => ''];
$pdo->exec("CREATE TRIGGER nde_no_decide BEFORE INSERT ON support_tasks FOR EACH ROW BEGIN IF NEW.action = 'decide' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test: no decide task today'; END IF; END");
[$a5, $ta5] = $diagStop('Decide nine: its decide task could not be made'); $pdo->exec('DROP TRIGGER nde_no_decide');
$ns5 = (string) $task($ta5)['next_step'];
$ok('r4, move 2057: when its decide task cannot be made, an alarm is raised and the Diagnostic waits with its reason kept', !$decides($a5) && $task($ta5)['status'] === 'No-go' && strpos($ns5, 'Alarm raised ') === 0 && strpos($ns5, SupportRun::DIAG_NOGO) !== false, $task($ta5));
SupportRun::watchdog($pdo);
$ok('r4, move 2057: the watchdog leaves it until WAIT_HOURS have passed', !$decides($a5), $decides($a5));
$pdo->prepare('UPDATE support_tasks SET next_step = ? WHERE id = ?')->execute([preg_replace('/^Alarm raised \d{4}-\d\d-\d\d \d\d:\d\d/', 'Alarm raised ' . gmdate('Y-m-d H:i', time() - (SupportRun::WAIT_HOURS + 1) * 3600), $ns5), $ta5]);
$calls = []; SupportRun::watchdog($pdo); $d5 = $decides($a5);
$ok('r4, move 2057: after WAIT_HOURS the watchdog asks its question again and its decide task is made then (the path the alarm names)', count($d5) === 1 && SupportRun::isDecide($d5[0]) === $ta5 && strpos((string) $task($ta5)['next_step'], 'Question to Project Manager: ') !== false, [$d5, $task($ta5)]);
SupportRun::watchdog($pdo); SupportSettle::decideBacklog($pdo);
$ok('r4, move 2057: and only once (the watchdog and the catch-up make no second one)', count($decides($a5)) === 1, $decides($a5));
// the PM's design move 2078: what staff read
$dw = SupportRun::staffWords((string) $d5[0]['task']);
$ok('r4, move 2078: the decide task reads as plain choices: no code names, no record number', strpos($dw, 'Decide the Diagnostic\'s No-go: ') === 0 && !preg_match('/closed_duplicate|closed_set|cause_found|\(escalate\)|#\d/', $dw) && strpos($dw, 'Close as a duplicate (with its link) · Close, already set (with its source) · Cause found · Escalate') !== false, $dw);
$ok('r4, move 2078: its runner still gets the typed answers\' codes', strpos(SupportRun::decideCodes($d5[0]), 'closed_duplicate') !== false && SupportRun::decideCodes($task($ta5)) === '');
$ql = (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $h AND body LIKE 'Applied (code, the system): question: task #$th stops:%' ORDER BY id LIMIT 1")->fetchColumn(); $qw = SupportRun::staffWords($ql);
$ok('r4, move 2078: the question line leads with one short question, no "?.", no record number; its details stay in the raw line (the ▾)', $qw === 'The Diagnostic stopped: run it again, change it, or withdraw it? Asked of the Project Manager, whose decision task answers it.' && strpos($ql, '?.') === false && strpos($ql, SupportRun::DIAG_NOGO) !== false, [$qw, $ql]);
$tl = (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $s4 AND body LIKE 'The Project Manager%decision task was made%' LIMIT 1")->fetchColumn();
$ok('r4, move 2078: the catch-up\'s line names no release and no record number', $tl !== '' && strpos($tl, 'sq-decide') === false && !preg_match('/#\d/', $tl), $tl);
$src = (string) file_get_contents($app . '/lib/SupportQueue.php'); $tk = substr($src, strpos($src, 'public static function tick('), 4000);
$ok('r4 (5): the clock\'s tick runs the one-time sweep before SupportRun::sweep', strpos($tk, 'SupportSettle::decideBacklog($pdo)') !== false && strpos($tk, 'SupportSettle::decideBacklog($pdo)') < strpos($tk, 'SupportRun::sweep($pdo)'));
// 12. #407 r5 sq-refused-407e (the CTO's diagnosis, support move 2779 (1); no rule change): a refused decide answer was thrown out before its
// stop rule, so the task stayed Running on its call and held a run place for 90 minutes (inFlight 7 of 6 with 3 real runs). Now it is the stop
// rule at once: its place frees, the refusal is on the thread, its one retry is briefed with the exact shape, and a second refusal escalates.
SupportQueue::$adrSeam = fn (array $t) => ['answer' => '', 'line' => ''];
$calls = []; [$q1, $tq1] = $diagStop('Refused one: two answers at once'); $dq = $decides($q1)[0]; $dqid = (int) $dq['id'];
$call0 = (string) $task($dqid)['call_id']; $pdo->prepare("UPDATE support_tasks SET status = 'Running' WHERE id = ?")->execute([$dqid]);   // its start confirmed (onStarted)
$fl0 = SupportRun::inFlight($pdo); $calls = [];
$thrown = ''; try { $w1 = $result($dqid, [['type' => 'move', 'event' => 'cause_found', 'reason' => 'the cache'], ['type' => 'reply', 'text' => 'We found it.']]); } catch (Throwable $x) { $thrown = $x->getMessage(); $w1 = ''; }
$t1 = $task($dqid); $sent1 = array_values(array_filter($calls, fn ($p) => (int) $p['task'] === $dqid));
$ok('r5: a refused decide answer (two actions) is no throw: it is the stop rule at once, its refused run ended and its one retry sent as a new call', $thrown === '' && (int) $t1['tries'] === 1 && $t1['status'] === 'Queued' && (string) $t1['call_id'] !== '' && count($sent1) === 1 && $S::ticket($pdo, $q1)['status'] === 'Diagnosing', [$thrown, $w1, $t1]);
$ok('r5: the busy count stays right: the refused run no longer holds a place (the retry takes one place, never two)', SupportRun::inFlight($pdo) === $fl0, [$fl0, SupportRun::inFlight($pdo)]);
$ok('r5: nothing in its answer was applied (no reply, no move), and the refusal is on the thread in plain words with the raw answer behind it', $S::ticket($pdo, $q1)['status'] === 'Diagnosing' && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $q1 AND body LIKE 'The Project Manager%s decision was refused, so nothing changed: it gave 2 answers, and it gives one. It is asked once more%'")->fetchColumn() === 1
    && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $q1 AND body LIKE '%decision was refused%' AND body NOT LIKE '%cause_found%' AND evidence LIKE '%one action at most%'")->fetchColumn() === 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $q1 AND body LIKE 'Applied%reply%'")->fetchColumn() === 0);
$b1 = (string) ($sent1[0]['brief'] ?? '');
$ok('r5: its retry\'s brief says why it was refused and gives the exact shape, one action only', strpos($b1, 'Your last answer was refused (one action at most (it sent 2))') !== false && strpos($b1, SupportRun::DECIDE_SHAPE) !== false && strpos($b1, 'ONE action only') !== false && strpos($b1, '"cite":"TRV-') !== false, $b1);
$ok('r5: a first brief gives the shape too, with no refusal named', strpos(SupportRun::decideCodes($dq), SupportRun::DECIDE_SHAPE) !== false && strpos(SupportRun::decideCodes($dq), 'refused') === false && SupportRun::decideCodes($task($tq1)) === '');
// the cap: the second refusal is no further hand-off; its place frees and the next in line starts in it
$pdo->prepare("UPDATE support_tasks SET status = 'Running' WHERE id = ?")->execute([$dqid]);
SupportRun::$capSeam = SupportRun::placesHeld($pdo); [$q2, $tq2] = $diagStop('Refused two: waits for a place'); $dw2 = $decides($q2)[0];
$ok('r5: with every place taken, the next decide task waits in line (PLACE)', $dw2['status'] === 'Queued' && (string) $dw2['call_id'] === '' && strpos((string) $dw2['next_step'], SupportRun::PLACE) === 0, $dw2);
$calls = []; $fl1 = SupportRun::inFlight($pdo); $n1 = count($decides($q1));
$thrown = ''; try { $result($dqid, [['type' => 'move', 'event' => 'closed_duplicate', 'reason' => 'the same as the other one']]); } catch (Throwable $x) { $thrown = $x->getMessage(); }
$t2 = $task($dqid); $k2 = $S::ticket($pdo, $q1);
$ok('r5 (cap): a second refusal is not asked again: the decide task is No-go with its call ended, no second decide task, the ticket Escalated (condition 3)', $thrown === '' && $t2['status'] === 'No-go' && (string) $t2['call_id'] === '' && count($decides($q1)) === $n1 && $k2['status'] === 'Escalated' && !array_filter($calls, fn ($p) => (int) $p['task'] === $dqid), [$thrown, $t2, $k2['status']]);
$ok('r5 (cap): its thread says no further hand-off, and the Escalated watchdog asks its open question once', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $q1 AND body LIKE '%it closed the ticket without naming the ticket it duplicates. It was asked once more already, so there is no further hand-off: the ticket is escalated.'")->fetchColumn() === 1 && $S::questionOpen($pdo, $k2)
    && SupportRun::watchdog($pdo) >= 0 && SupportRun::watchdog($pdo) >= 0 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $q1 AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1);
$dw2n = $task((int) $dw2['id']);
$ok('r5 (places): the freed place starts the next in line at once, and the count never passes the cap', (string) $dw2n['call_id'] !== '' && array_filter($calls, fn ($p) => (int) $p['task'] === (int) $dw2['id']) && SupportRun::placesHeld($pdo) <= SupportRun::$capSeam && SupportRun::inFlight($pdo) === $fl1, [$dw2n, SupportRun::inFlight($pdo), $fl1, SupportRun::placesHeld($pdo)]);
SupportRun::$capSeam = 1000;
// move 2779 (1): a reason that names its ticket or decision is its cite; a task's number is not
$dc = SupportRun::decideCite([['type' => 'move', 'event' => 'closed_duplicate', 'reason' => 'same request as TRV-20270101-00012, opened first']]);
$dd = SupportRun::decideCite([['type' => 'move', 'event' => 'closed_set', 'reason' => 'already set by decisions/0164 §2']]);
$dt = SupportRun::decideCite([['type' => 'move', 'event' => 'closed_duplicate', 'reason' => 'task #1873 said so']]);
$ok('r5: a closed_duplicate or closed_set whose reason names its ticket or decision has it as its cite; a task number is not read as one', ($dc[0]['cite'] ?? '') === 'TRV-20270101-00012' && ($dd[0]['cite'] ?? '') === 'decisions/0164 §2' && !isset($dt[0]['cite']) && SupportRun::decideAnswerRefusal($dt) !== '', [$dc, $dd, $dt]);
$dw2r = $task((int) $dw2['id']); $pdo->prepare("UPDATE support_tasks SET status = 'Running' WHERE id = ?")->execute([(int) $dw2['id']]);
$out5 = $move(['task' => (int) $dw2['id'], 'ticket' => $q2, 'event' => 'result', 'outcome' => 'done', 'evidence' => 'The same as the first', 'actions' => [['type' => 'move', 'event' => 'closed_duplicate', 'reason' => 'the same as ' . $S::ticket($pdo, $q1)['ticket_no']]], 'session' => 'st-pm5']);
$ok('r5: so an answer naming its duplicate only in its reason is applied, through fromGit: the ticket Closed, the decide task Done, the Diagnostic withdrawn', $S::ticket($pdo, $q2)['status'] === 'Closed' && $task((int) $dw2['id'])['status'] === 'Done' && $task($tq2)['status'] === 'Withdrawn', [$out5, $S::ticket($pdo, $q2)['status'], $task((int) $dw2['id'])]);
[$q3, $tq3] = $diagStop('Refused three: through the move file'); $d3 = $decides($q3)[0]; $pdo->prepare("UPDATE support_tasks SET status = 'Running' WHERE id = ?")->execute([(int) $d3['id']]);
$out6 = $move(['task' => (int) $d3['id'], 'ticket' => $q3, 'event' => 'result', 'outcome' => 'done', 'evidence' => 'It is a duplicate', 'actions' => [['type' => 'move', 'event' => 'closed_duplicate', 'reason' => 'a duplicate']], 'session' => 'st-pm6']);
$ok('r5: through fromGit a refused answer is applied as the stop rule (never a refused move that leaves it Running), its retry on a new call', $task((int) $d3['id'])['status'] === 'Queued' && (int) $task((int) $d3['id'])['tries'] === 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $q3 AND body LIKE 'Alert: %'")->fetchColumn() === 0, [$out6, $task((int) $d3['id'])]);
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];

$ok('#407 (CTO move 2170): ...and its Run does it: the stopped Diagnostic runs again (the button\'s action, SupportRun::rerun)', ($rr = SupportRun::rerun($pdo, (int) $sd1[0], $s1)) !== '' && strpos($rr, 'Run: ') === 0, [$rr ?? null, $task($sd1[0])]);
// 13. #407 r6 sq-dup-407f (0184 §5's note of 2027-01-01, later; the CTO's Tier IV Go with six conditions, support move 2787): code answers a
// pure-duplicate No-go itself: the merge into the oldest ticket of the same intake family, with its Undo, closing the decide task and the Diagnostic
// in one transaction; a mixed No-go keeps its decide task; a person's or the Founder's ticket is left alone; an Undo stays undone for the pair.
require_once $app . '/lib/SupportSettle.php'; $pdo->exec('DROP TABLE IF EXISTS support_settle_backup');
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$sysN = 0;
$sys = function (string $key, string $channel = 'System', string $subj = 'A Batch release job was not sent (ticket #407)') use ($S, $pdo, &$sysN) {   // a machine alert entering Diagnosing with its Diagnostic, as the intake door and derive make it
    $sysN++;
    $id = $S::open($pdo, ['channel' => $channel, 'category' => 'Alert', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => $subj . ' Detail: call ' . $key . ' run ' . $sysN, 'sent_by' => 'releases', 'priority' => 3, 'tier' => 1, 'first' => ['kind' => 'intake', 'body' => 'Imported from the system record ' . $key . ' as received.']], 'Intake (system)');
    $pdo->prepare("UPDATE support_tickets SET intake_key = ?, visibility = 'staff', status = 'Diagnosing', capacity_wait = 0 WHERE id = ?")->execute(['system:' . $key, $id]);
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id"); return $id; };
$diagOn = function (int $k) use ($S, $pdo) { return $S::addTask($pdo, $k, 'ADR and duplicate check (the Diagnostic)', 'diagnose', 'Project Manager', 'the system'); };
$whyNot = function (int $k) use ($pdo, $decides) { $pdo->exec("UPDATE support_tasks SET call_id = '' WHERE ticket_id = $k AND action = 'decide' AND status = 'Queued'"); return SupportSettle::dupWhyNot($pdo, $decides($k)[0]); };   // the reason code gives, its decide task taken back from its session (as if not sent yet)
$undoLineOn = function (int $k) use ($pdo) { $q = $pdo->prepare("SELECT * FROM support_thread WHERE ticket_id = ? AND undo_data LIKE '%\"rule\":\"family\"%' ORDER BY id DESC LIMIT 1"); $q->execute([$k]); return $q->fetch(PDO::FETCH_ASSOC) ?: null; };
$ok('r6 (2): the family is the map\'s: the call taken out, one per ticket or task; any other id is its own family; no key, none',
    SupportSettle::family('system:release-job-407-rel-st88-270101074100') === ['system', 'release-job-407'] && SupportSettle::family('system:release-job-cannot-407-rel-st88-270101') === ['system', 'release-job-cannot-407']
    && SupportSettle::family('system:build-job-end-rel-st88-270101074100') === ['system', 'build-job-end-rel-st88'] && SupportSettle::family('system:domain-recheck-2027-01-01') === ['system', 'domain-recheck-2027-01-01'] && SupportSettle::family('') === ['', '']);
// the pure duplicate, on the event path: the Diagnostic's No-go (after its one retry) makes the decide task, and code answers it at once
$o1 = $sys('release-job-407-rel-st88-270101070000'); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating' WHERE id = $o1");   // the original, open and older
$calls = []; $d1 = $sys('release-job-407-rel-st91-270101071500'); $g1 = $diagOn($d1); $dk1 = $decides($d1);
$k1 = $S::ticket($pdo, $d1); $ul = $undoLineOn($o1); $ud = $ul ? json_decode((string) $ul['undo_data'], true) : [];
$ok('r6 (1, 4): a pure duplicate (ADR open, only the duplicate check No-go) is merged by code into the older ticket of its family, with no session sent', (int) $k1['merged_into'] === $o1 && count($dk1) === 1 && !array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === (int) $dk1[0]['id']), [$k1['merged_into'], $dk1, $calls]);
$ok('r6 (4): in the same move the decide task is Done with its typed answer (closed_duplicate, its cite), the Diagnostic withdrawn by it', $task((int) $dk1[0]['id'])['status'] === 'Done' && strpos((string) $task((int) $dk1[0]['id'])['evidence'], 'close as a duplicate of ' . $S::ticket($pdo, $o1)['ticket_no']) !== false && $task($g1)['status'] === 'Withdrawn', [$task((int) $dk1[0]['id']), $task($g1)]);
$ok('r6 (4): the Undo line is on the kept ticket, naming the pair and the two tasks', $ul !== null && ($ud['type'] ?? '') === 'settle_merge' && (int) ($ud['old'] ?? 0) === $d1 && (int) ($ud['into'] ?? 0) === $o1 && (int) ($ud['decide'] ?? 0) === (int) $dk1[0]['id'] && (int) ($ud['diag'] ?? 0) === $g1, $ud);
$ok('r6 (6): it is counted', SupportSettle::dupMerged($pdo) === 1);
// a mixed No-go keeps its decide task: the ADR check couldn't check, or found it already set
SupportQueue::$adrSeam = fn (array $t) => ['answer' => '', 'line' => ''];
$calls = []; $d2 = $sys('release-job-407-rel-st92-270101072000'); $g2 = $diagOn($d2); $dk2 = $decides($d2);
$ok('r6 (1): a mixed No-go (the ADR check couldn\'t check) is not merged: its decide task is its runner, sent in its turn', $S::ticket($pdo, $d2)['merged_into'] === null && count($dk2) === 1 && array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === (int) $dk2[0]['id']), [$dk2, $calls]);
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'set', 'line' => 'already set: decisions/0184 §2', 'by' => 'code', 'src' => ['decisions/0184 §2']];
$d3 = $sys('release-job-407-rel-st93-270101072500'); $g3 = $diagOn($d3);
$ok('r6 (1): ...and so is one whose ADR half found it already set (not a pure duplicate)', $S::ticket($pdo, $d3)['merged_into'] === null && count($decides($d3)) === 1 && $whyNot($d3) === 'not a pure duplicate', $whyNot($d3));
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
// condition 2: another family (another ticket's release job) is never merged, though its words match
$relOn = fn (int $k) => (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $k AND kind = 'action' AND body LIKE 'Related (another finding): %' ORDER BY id DESC LIMIT 1")->fetchColumn();
$dupOn = fn (int $k) => (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $k AND body LIKE 'Diagnostic run %: duplicate check%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$d4 = $sys('release-job-412-rel-st94-270101073000'); $g4 = $diagOn($d4);
// sm-dup-cross-family (the CTO's ruling, support move 3508): on the System channel another family's match is Related (another finding), never a No-go
$ok('r6 (2) + 3508 (2): a System ticket of another family (release-job-412 named beside release-job-407 by words) is never merged: its matches are Related (another finding), no decide task', $S::ticket($pdo, $d4)['merged_into'] === null && count($decides($d4)) === 0 && strpos($relOn($d4), $S::ticket($pdo, $o1)['ticket_no']) !== false && strpos($dupOn($d4), 'duplicate check (Go)') !== false && $task($g4)['status'] === 'Done', [$relOn($d4), $dupOn($d4), $task($g4)]);
// condition 2 for the channels 3508 leaves on today's check: an Agent's ticket (no member) that names another family's System tickets keeps its decide task
$d4a = $sys('release-job-412-rel-st94-270101073100', 'Agent'); $g4a = $diagOn($d4a);
$ok('r6 (2) + 3508 (1): an Agent ticket (not System) keeps today\'s duplicate check: No-go, its decide task, no merge across families, no Related line', $S::ticket($pdo, $d4a)['merged_into'] === null && count($decides($d4a)) === 1 && $whyNot($d4a) === 'no open, older ticket of its intake family was named' && $relOn($d4a) === '', [$whyNot($d4a), $relOn($d4a)]);
// R&Q's advisory on r5 (move 2838): a stray '#N' or ticket number in the words is never a cite here: code merges only into a ticket the duplicate
// check named and whose intake family it reads from the records
$o1no = $S::ticket($pdo, $o1)['ticket_no'];
$d9 = $sys('release-job-413-rel-st99-270101073200', 'System', 'A Batch release job was not sent (ticket #407), the same as #' . $o1 . ' and ' . $o1no); $g9 = $diagOn($d9);
$ok('r6 (2): a stray "#N" and the ticket number of a family ticket in the words merge nothing: another family is Related (3508), never merged', $S::ticket($pdo, $d9)['merged_into'] === null && count($decides($d9)) === 0 && $relOn($d9) !== '', [$relOn($d9), $decides($d9)]);
// condition 3: a person's ticket, the Founder's, and a machine's ticket a person wrote on are left alone
$d5 = $sys('release-job-407-rel-st95-270101073500', 'Customer'); $g5 = $diagOn($d5);
$d6 = $sys('release-job-407-rel-st96-270101074000', 'Founder'); $g6 = $diagOn($d6);
$d7 = $sys('release-job-407-rel-st97-270101074500'); $pdo->exec("UPDATE support_tickets SET channel = 'Customer' WHERE id = $d7"); $g7 = $diagOn($d7);   // held while a person writes on it
$S::line($pdo, $d7, 'note', 'Dana (Project Manager)', 'I am looking at this one.'); $pdo->exec("UPDATE support_tickets SET channel = 'System' WHERE id = $d7");
$ok('r6 (3): a member\'s and the Founder\'s ticket are never merged by code, each keeps its decide task', $S::ticket($pdo, $d5)['merged_into'] === null && $S::ticket($pdo, $d6)['merged_into'] === null && count($decides($d5)) === 1 && count($decides($d6)) === 1
    && strpos($whyNot($d5), 'a person\'s ticket') === 0 && strpos($whyNot($d6), 'a person\'s ticket') === 0, [$whyNot($d5), $whyNot($d6)]);
$ok('r6 (3): ...and a System ticket a person wrote on after intake is left alone too, by the sweep as well', SupportSettle::dupSweep($pdo) === 0 && $S::ticket($pdo, $d7)['merged_into'] === null && strpos($whyNot($d7), 'a person wrote on it') === 0, $whyNot($d7));
// condition 3: a busy decide task (sent to its session) is not answered under it
$pdo->exec("UPDATE support_tickets SET channel = 'Customer' WHERE id = $o1");   // hold the event path: made only, then freed for the sweep
$d8 = $sys('release-job-407-rel-st98-270101075000', 'Customer'); $g8 = $diagOn($d8); $dk8 = $decides($d8)[0]; $pdo->exec("UPDATE support_tickets SET channel = 'System' WHERE id IN ($o1, $d8)");
$pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = 'st-busy' WHERE id = ?")->execute([(int) $dk8['id']]);
$ok('r6 (3): a decide task sent to its session is busy: code does not answer under it', SupportSettle::dupSweep($pdo) === 0 && $S::ticket($pdo, $d8)['merged_into'] === null);
// the clock: one left Queued (in line for a place) is answered by the tick, and the tick counts it
$pdo->prepare("UPDATE support_tasks SET call_id = '', next_step = ? WHERE id = ?")->execute([SupportRun::PLACE, (int) $dk8['id']]);
$tk8 = SupportQueue::tick($pdo);
$ok('r6 (6): the tick answers a decide task waiting for a place (code needs none) and reports how many it merged', (int) ($tk8['dup_merged'] ?? -1) === 1 && (int) $S::ticket($pdo, $d8)['merged_into'] === $o1 && $task((int) $dk8['id'])['status'] === 'Done' && $task($g8)['status'] === 'Withdrawn' && SupportSettle::dupMerged($pdo) === 2, [$tk8, $task((int) $dk8['id'])]);
$ok('r6 (4): in a transaction code gives no answer (its own transaction, with its Undo line, or none)', (function () use ($pdo, $decides, $d4a) { $pdo->beginTransaction(); $w = SupportSettle::dupAnswer($pdo, $decides($d4a)[0]); $pdo->rollBack(); return $w === ''; })());
// condition 5: an Undo is final for the pair; the ticket is back in Diagnosing with its decide task Queued (and started in its turn)
$ul8 = null; $q8 = $pdo->prepare("SELECT * FROM support_thread WHERE ticket_id = ? AND undo_data LIKE ? ORDER BY id DESC LIMIT 1"); $q8->execute([$o1, '%"old":' . $d8 . ',%']); $ul8 = $q8->fetch(PDO::FETCH_ASSOC);
$calls = []; $ru = SupportRun::applyActions($pdo, $o1, [['type' => 'undo', 'line_id' => (int) $ul8['id'], 'reason' => 'test: not the same job']], 'Project Manager', 'page');
$k8 = $S::ticket($pdo, $d8); $t8 = $task((int) $dk8['id']);
$ok('r6 (5): Undo brings the ticket back to Diagnosing on its own, its Diagnostic back to its question, its decide task Queued and sent in its turn', !empty($ru[0]['ok']) && $k8['merged_into'] === null && (string) $k8['status'] === 'Diagnosing' && $task($g8)['status'] === 'No-go' && strpos((string) $task($g8)['next_step'], SupportRun::DIAG_NOGO) !== false && $t8['status'] === 'Queued' && (string) $t8['call_id'] !== '' && array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === (int) $dk8['id']), [$ru, $k8['merged_into'], $task($g8), $t8]);
$pdo->prepare("UPDATE support_tasks SET call_id = '', next_step = ? WHERE id = ?")->execute([SupportRun::PLACE, (int) $dk8['id']]);
$ok('r6 (5): the Undo stays undone: neither the sweep, the tick nor the decide task\'s own start merges it again, into that ticket or another of its family', SupportSettle::dupSweep($pdo) === 0 && (int) (SupportQueue::tick($pdo)['dup_merged'] ?? -1) === 0 && SupportRun::onTask($pdo, (int) $dk8['id']) !== '' && $S::ticket($pdo, $d8)['merged_into'] === null && SupportSettle::pairUndone($pdo, $d8, $o1) && $whyNot($d8) === 'a person undid code\'s merge of it: its decision task answers it' && SupportSettle::dupMerged($pdo) === 2, [$S::ticket($pdo, $d8)['merged_into'], $whyNot($d8)]);
$ok('r6 (5): the Undo line says so, and the ticket that came back names its next step', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $o1 AND body LIKE '%code never merges these two again%'")->fetchColumn() >= 2 && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $d8 AND body LIKE 'Back on its own after the merge by code was undone. The Project Manager\\'s decision task decides it in its turn.%'")->fetchColumn() === 1);
$ok('r6: the one other decide task on the pair\'s tickets is untouched (the first merge stands)', (int) $S::ticket($pdo, $d1)['merged_into'] === $o1);

// 13. sm-stopped-question-runner (support move 3454; the CTO's diagnosis, move 3451 (3); move 1961's decide task extended): any other stopped
// task's one question to the Project Manager gets the same one runner, a decide task, once; the same typed answers; no re-handing; code answers
// it first where it can; the ones stopped before it had a runner get theirs from the watchdog's catch-up, once, with an Undo.
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$SP = SupportRun::DECIDE_STOP_PREFIX;
$sdec = function (int $tid) use ($pdo, $SP) { $q = $pdo->prepare("SELECT * FROM support_tasks WHERE action = 'decide' AND task LIKE ? ORDER BY id"); $q->execute([$SP . $tid . ':%']); return $q->fetchAll(PDO::FETCH_ASSOC); };
$inStatus = function (string $subj, string $st) use ($mk, $pdo) { $k = $mk($subj); $pdo->prepare('UPDATE support_tickets SET status = ?, capacity_wait = 0 WHERE id = ?')->execute([$st, $k]); return $k; };
$old = function (int $k, string $words, string $action = 'plan', string $q = 'Question to Project Manager: task #%d (Old, Project Manager) stopped: run it again with what it needs, change it, or withdraw it?') use ($pdo) {   // a task stopped with its question before this release: No-go, the question asked, no runner
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, tries) VALUES (?, UTC_TIMESTAMP() - INTERVAL 3 HOUR, ?, ?, 'Build & QA Sessions', 'No-go', 1)")->execute([$k, $words, $action]);
    $id = (int) $pdo->lastInsertId(); $ns = 'No-go: an old stop · ' . sprintf($q, $id);
    $pdo->prepare('UPDATE support_tasks SET next_step = ? WHERE id = ?')->execute([$ns, $id]);
    $pdo->prepare("INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body) VALUES (?, UTC_TIMESTAMP() - INTERVAL 3 HOUR, 'UTC', 'action', 'the system', ?)")->execute([$k, 'Applied (code, the system): question: task #' . $id . ' stops: ' . $ns]);
    return $id; };
// the event path: a non-Diagnostic No-go with a question to the Project Manager gets exactly one decide task
$s1 = $inStatus('Stopped plan', 'Resolving'); $ts1 = $S::addTask($pdo, $s1, 'Write the release plan', 'plan', 'Build & QA Sessions', 'test');
$stop($ts1); $calls = []; $stop($ts1); $sd1 = $sdec($ts1);
$ok('q1: a non-Diagnostic task stopped twice asks its one question and gets exactly ONE Project Manager decide task, sent in its turn', $task($ts1)['status'] === 'No-go' && strpos((string) $task($ts1)['next_step'], 'Question to Project Manager: ') !== false
    && count($sd1) === 1 && $sd1[0]['agent'] === 'Project Manager' && SupportRun::isStopDecide($sd1[0]) === $ts1 && SupportRun::isDecide($sd1[0]) === 0 && $sd1[0]['status'] === 'Queued' && array_filter($calls, fn ($p) => (int) $p['task'] === (int) $sd1[0]['id']), [$task($ts1), $sd1]);
$ok('q1: its question\'s thread line names its runner; the decide task offers only the moves its ticket takes (Resolving: Escalate), in plain words', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $s1 AND body LIKE 'Applied (code, the system): question: task #$ts1 stops:%Its answer is run by code: the Project Manager%'")->fetchColumn() === 1
    && strpos((string) $sd1[0]['task'], 'choose one: Escalate. With no choice, the stopped task runs again once.') !== false && strpos((string) $sd1[0]['task'], 'Close as a duplicate') === false, $sd1[0]['task']);
$bq = array_values(array_filter($calls, fn ($p) => (int) $p['task'] === (int) $sd1[0]['id']))[0]['brief'] ?? '';
$ok('q1: its runner is told the typed answer by its code, only those its ticket takes, and that no action runs the stopped task again once', strpos((string) $bq, 'escalate (event escalate); no action runs the stopped task (#' . $ts1 . ') again once.') !== false && strpos((string) $bq, 'closed_duplicate') === false && strpos((string) $bq, '[{"type":"move","event":"escalate","reason":"…"}], or [] for no action') !== false, $bq);
SupportRun::watchdog($pdo); SupportRun::watchdog($pdo);
$ref13 = new ReflectionMethod('SupportRun', 'handOff'); $ref13->invoke(null, $pdo, $task($ts1), $S::ticket($pdo, $s1), 'asked again', '');
$ok('q2: a second run adds none: the watchdog twice and a hand-off asked again make no second decide task (one runner per question)', count($sdec($ts1)) === 1, $sdec($ts1));
$ok('q1: the staff words leave out its key and name it as the Project Manager\'s decision', SupportRun::staffWords((string) $sd1[0]['task']) === 'Decide the stopped task: ' . substr((string) $sd1[0]['task'], strpos((string) $sd1[0]['task'], ': ') + 2)
    && strpos(SupportRun::staffWords('Applied (code, the system): question: task #' . (int) $sd1[0]['id'] . ' stops: No-go: x · Question to Project Manager: task #' . (int) $sd1[0]['id'] . ' (' . $sd1[0]['task'] . ', Project Manager) stopped: run it again with what it needs, change it, or withdraw it?'), 'The Project Manager\'s decision stopped') === 0);
// not for a Diagnostic's own No-go (it has its own), a decide task's own stop (condition 3), or a question to another owner
$ok('q3: a Diagnostic\'s No-go keeps its own decide task only, and no stopped-task one', !$sdec($th) && count($decides($h)) === 1);
$ok('q3: a decide task is never given one (its stop escalates), and a question to the session manager or the CEO gets none', !SupportRun::wantsStopDecide(['action' => 'decide', 'task' => 'Answer the escalation: x'], 'Project Manager') && !SupportRun::wantsStopDecide(['action' => 'plan', 'task' => 'x'], SupportRun::MACHINERY_OWNER) && !SupportRun::wantsStopDecide(['action' => 'task', 'task' => 'x'], 'CEO') && SupportRun::wantsStopDecide(['action' => 'task', 'task' => 'x'], 'Project Manager'));
// typed answers: none runs the stopped task again once; its second stop escalates, no second decide task
$calls = []; $w13 = $result((int) $sd1[0]['id'], [], 'Nothing new: run the plan again');
$ok('q4: no action: the decide task is Done and the stopped task runs again once with that answer (its retry spent)', $task((int) $sd1[0]['id'])['status'] === 'Done' && (int) $task($ts1)['tries'] === SupportRun::RETRIES && array_filter($calls, fn ($p) => (int) $p['task'] === $ts1)
    && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $s1 AND body LIKE 'The stopped task runs once more: the Project Manager%s decision answered so; a second stop escalates%'")->fetchColumn() === 1, [$w13, $task($ts1)]);
$stop($ts1);
$ok('q4: its second stop makes no second hand-off: no second decide task, the ticket escalates by §2\'s table', count($sdec($ts1)) === 1 && $task($ts1)['status'] === 'No-go' && $S::ticket($pdo, $s1)['status'] === 'Escalated', [$sdec($ts1), $task($ts1), $S::ticket($pdo, $s1)['status']]);
// a move answer withdraws the stopped task; a refused one changes nothing
$s2 = $inStatus('Stopped verify', 'Verifying'); $ts2 = $S::addTask($pdo, $s2, 'Verify each Done-when item', 'task', 'Build & QA Sessions', 'test'); $stop($ts2); $stop($ts2); $sd2 = $sdec($ts2);
$no13 = SupportRun::decideAnswerRefusal(SupportRun::decideCite([['type' => 'task_add', 'task' => 'x']]), 'the stopped task');
$ok('q5: an answer that is not one typed action is refused, naming the stopped task', strpos($no13, 'or no action to run the stopped task again once') !== false, $no13);
$cf13 = [['type' => 'move', 'event' => 'cause_found', 'reason' => 'x']];
$ok('q5: a stopped task\'s refusal names only its ticket\'s moves (Verifying: escalate), in the check and in the words staff read; the Diagnostic\'s stay whole', SupportRun::decideAnswerRefusal($cf13, 'the stopped task', SupportRun::stopMoves('Verifying')) === 'a move with one of escalate, or no action to run the stopped task again once'
    && SupportRun::decideRefusalWords($cf13, 'the stopped task', SupportRun::stopMoves('Verifying')) === 'it was not one of its choices (escalate, or run the stopped task again).' && SupportRun::decideAnswerRefusal($cf13) === ''
    && SupportRun::decideRefusalWords([['type' => 'task_add']], 'the stopped task', []) === 'it was not one of its choices (its one choice is to run the stopped task again).' && strpos(SupportRun::decideRefusalWords([['type' => 'task_add']]), 'close as a duplicate, close as already set, cause found, escalate, or run the Diagnostic again') !== false);
$w13 = $result((int) $sd2[0]['id'], [['type' => 'move', 'event' => 'escalate', 'reason' => 'needs its tier']]);
$ok('q5: an escalate answer moves the ticket and withdraws the stopped task by it', count($sd2) === 1 && $task((int) $sd2[0]['id'])['status'] === 'Done' && $S::ticket($pdo, $s2)['status'] === 'Escalated' && $task($ts2)['status'] === 'Withdrawn'
    && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $s2 AND body LIKE 'The stopped task is withdrawn: the Project Manager%'")->fetchColumn() === 1, [$w13, $task($ts2), $S::ticket($pdo, $s2)['status']]);
// code answers it first where it can: the stopped task was run again by its owner before the decide task's turn
$s3 = $inStatus('Stopped reply', 'Resolving'); $ts3 = $S::addTask($pdo, $s3, 'Draft the answer', 'task', 'Build & QA Sessions', 'test');
SupportRun::$capSeam = 0; $pdo->exec("UPDATE support_tickets SET run_place = NULL WHERE id = $s3"); $stop($ts3); $stop($ts3); SupportRun::$capSeam = 1000; $sd3 = $sdec($ts3);   // sm-queue-six-tickets: no place free and none held by it, so its decide task waits in line
$pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn by its owner' WHERE id = ?")->execute([$ts3]);
$calls = []; $w13 = SupportRun::onTask($pdo, (int) $sd3[0]['id']);
$ok('q6: a decide task whose stopped task no longer waits is answered by code at $0: Done, nothing sent', count($sd3) === 1 && $task((int) $sd3[0]['id'])['status'] === 'Done' && strpos((string) $task((int) $sd3[0]['id'])['evidence'], 'Checked by code: the stopped task no longer waits on this question') === 0 && !array_filter($calls, fn ($p) => (int) $p['task'] === (int) $sd3[0]['id']), [$w13, $task((int) $sd3[0]['id'])]);
// a runner's own question to the Project Manager gets its decide task on the event
$s4 = $inStatus('Runner asks', 'Resolving'); $ts4 = $S::addTask($pdo, $s4, 'Check the ticket', 'task', 'Build & QA Sessions', 'test');
$w13 = SupportRun::applyResult($pdo, ['task' => $ts4, 'outcome' => 'question', 'evidence' => 'Read the thread', 'to' => 'Project Manager', 'question' => 'Which of the two pages is meant?'], 'Build & QA (st-b)');
$ok('q7: a runner\'s own question to the Project Manager (the return contract\'s question) gets exactly one decide task on its event', $task($ts4)['status'] === 'No-go' && count($sdec($ts4)) === 1, [$w13, $task($ts4)]);
$s5 = $inStatus('Runner asks the CEO', 'Resolving'); $ts5 = $S::addTask($pdo, $s5, 'Check the price', 'task', 'Build & QA Sessions', 'test');
SupportRun::applyResult($pdo, ['task' => $ts5, 'outcome' => 'question', 'evidence' => 'Read the thread', 'to' => 'CEO', 'question' => 'Which plan?'], 'Build & QA (st-b)');
$ok('q7: ...and a question to another owner gets none', $task($ts5)['status'] === 'No-go' && !$sdec($ts5));
// the catch-up: the ones stopped before this release get theirs from the watchdog, once, with an Undo, counted
$s6 = $inStatus('Old stop A', 'Resolving'); $to6 = $old($s6, 'Build the fix', 'build');
$s7 = $inStatus('Old stop B', 'Evaluating'); $to7 = $old($s7, 'Plan the fix');
$s8 = $inStatus('Old stop, answered', 'Resolving'); $to8 = $old($s8, 'Send the release', 'release');
$pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Rule on it', 'decide', 'Project Manager', 'Done', UTC_TIMESTAMP(), ?)")->execute([$s8, 'Ruled: task #' . $to8 . ' is not needed; withdraw it']);
$pdo->prepare("INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body) VALUES (?, UTC_TIMESTAMP(), 'UTC', 'action', 'test', 'Task added: Rule on it')")->execute([$s8]);
$s9 = $inStatus('Old stop, machinery', 'Resolving'); $to9 = $old($s9, 'Send it', 'task', 'Question to session manager: task #%d (Send it) stopped: run it again?');
$s10 = $inStatus('Old stop, closed', 'Resolving'); $to10 = $old($s10, 'Plan it'); $pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = $s10");
$calls = []; $n13 = SupportRun::stopDecideBacklog($pdo);
$ok('q8: the catch-up gives each task stopped with its question before it had a runner exactly one decide task (in line, sent in its turn)', $n13 === 2 && count($sdec($to6)) === 1 && count($sdec($to7)) === 1 && array_filter($calls, fn ($p) => (int) $p['task'] === (int) $sdec($to6)[0]['id']), [$n13, $sdec($to6), $sdec($to7)]);
$ok('q8: its words offer the moves of each ticket\'s own status (Evaluating: Escalate)', strpos((string) $sdec($to7)[0]['task'], 'choose one: Escalate.') !== false, $sdec($to7));
$ok('q9: one already answered on the thread adds none, nor one asked of the session manager, nor one on a closed ticket', !$sdec($to8) && !$sdec($to9) && !$sdec($to10));
$ok('q10: a second run adds none (the watchdog\'s own catch-up too)', SupportRun::stopDecideBacklog($pdo) === 0 && SupportRun::watchdog($pdo) >= 0 && count($sdec($to6)) === 1 && count($sdec($to7)) === 1 && !$sdec($to8));
$ul13 = $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $s7 AND undo_data LIKE '%\"type\":\"" . SupportRun::STOP_DECIDE_UNDO . "\"%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$ok('q11: each made by the catch-up has its Undo line, naming it and its stopped task', $ul13 && strpos((string) $ul13['body'], SupportRun::STOP_DECIDE_NAME) !== false && (int) (json_decode((string) $ul13['undo_data'], true)['stopped'] ?? 0) === $to7, $ul13);
$pdo->exec("UPDATE support_tasks SET call_id = '' WHERE id = " . (int) $sdec($to7)[0]['id']);   // back from its session, unsent
$ru13 = SupportRun::applyActions($pdo, $s7, [['type' => 'undo', 'line_id' => (int) $ul13['id'], 'reason' => 'test: not needed']], 'Project Manager', 'page');
$nx13 = $pdo->query("SELECT evidence, body FROM support_thread WHERE ticket_id = $s7 ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$ok('q11: Undo withdraws it, its line gives the next step (Run the stopped task, or Escalate), and the catch-up never makes it again', !empty($ru13[0]['ok']) && $task((int) $sdec($to7)[0]['id'])['status'] === 'Withdrawn' && (SupportRun::nextOf($nx13)['run'] ?? 0) === $to7
    && strpos((string) $nx13['body'], 'Nothing runs the stopped task') !== false && SupportRun::stopDecideBacklog($pdo) === 0 && count($sdec($to7)) === 1, [$ru13, $nx13]);
// a private ticket's task goes to no run (#2525, PRIVATE_HOLD): its question is answered on its page by a person who can see it, so no decide task is made for it
$s11 = $inStatus('Private stop', 'Resolving'); $pdo->exec("UPDATE support_tickets SET visibility = 'restricted' WHERE id = $s11"); $ts11 = $S::addTask($pdo, $s11, 'Write the plan', 'plan', 'Build & QA Sessions', 'test');
$to11 = $old($s11, 'Plan it too');
$ok('q13: a private ticket\'s stopped task gets no decide task, by its event or the catch-up, and the ticket is not escalated by one', $task($ts11)['status'] === 'No-go' && strpos((string) $task($ts11)['next_step'], SupportRun::PRIVATE_HOLD) !== false && !$sdec($ts11) && SupportRun::stopDecideBacklog($pdo) === 0 && !$sdec($to11) && $S::ticket($pdo, $s11)['status'] === 'Resolving', [$task($ts11), $sdec($ts11), $S::ticket($pdo, $s11)['status']]);
// a decide task whose run the machinery could not send is the machinery's to run again, never an escalation
$s12 = $inStatus('Machinery stop', 'Resolving'); $ts12 = $S::addTask($pdo, $s12, 'Plan the copy', 'plan', 'Build & QA Sessions', 'test'); $stop($ts12); $stop($ts12); $sd12 = $sdec($ts12)[0];
$pdo->exec("UPDATE support_tasks SET status = 'No-go', call_id = '' WHERE id = " . (int) $sd12['id']);
$w12 = $ref13->invoke(null, $pdo, $task((int) $sd12['id']), $S::ticket($pdo, $s12), 'no runner for Project Manager (decide): support-task.yml is disabled', '', SupportRun::MACHINERY_OWNER);
$ok('q14: a decide task stopped by the machinery (its question to the session manager) does not escalate the ticket and makes no task', $S::ticket($pdo, $s12)['status'] === 'Resolving' && count($sdec($ts12)) === 1 && strpos((string) $task((int) $sd12['id'])['next_step'], 'Question to session manager') !== false, [$w12, $S::ticket($pdo, $s12)['status'], $task((int) $sd12['id'])]);
$s13 = $inStatus('Stopped while escalated', 'Escalated'); $to13 = $old($s13, 'Check the copy');
$ok('q15: a task stopped on an Escalated ticket gets none (its "Answer the escalation" task is the ticket\'s runner)', SupportRun::stopDecideBacklog($pdo) === 0 && !$sdec($to13));
// q16 (the CTO's No-go, move 3500): the catch-up never starves. 31 and more Diagnostic No-gos (their own decide task's kind) and 31 and more stops
// already answered on the thread (skipped in PHP) are older than the stops it is for; each of those still gets its decide task within a bounded
// number of runs, and one that starts waiting behind the cursor is reached when it wraps.
if ($pdo->query("SHOW TABLES LIKE 'support_settle_backup'")->fetchColumn()) $pdo->prepare("DELETE FROM support_settle_backup WHERE rule = 'cursor' AND run = ?")->execute([SupportRun::STOP_DECIDE_RUN]);   // this test's own cursor, from its start
$diag16 = []; for ($i = 0; $i < 33; $i++) { $k = $inStatus('Old Diagnostic No-go ' . $i, 'Diagnosing'); $diag16[] = $old($k, 'ADR check: is this set already?', 'diagnose', 'the Diagnostic gave No-go · Question to Project Manager: task #%d (ADR check, Project Manager) stopped: run it again with what it needs, change it, or withdraw it?'); }
$ans16 = []; for ($i = 0; $i < 32; $i++) { $k = $inStatus('Old stop, answered ' . $i, 'Resolving'); $t = $old($k, 'Send it ' . $i, 'release'); $ans16[] = $t;
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Rule on it', 'decide', 'Project Manager', 'Done', UTC_TIMESTAMP(), ?)")->execute([$k, 'Ruled: task #' . $t . ' is not needed; withdraw it']);
    $pdo->prepare("INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body) VALUES (?, UTC_TIMESTAMP(), 'UTC', 'action', 'test', 'Task added: Rule on it')")->execute([$k]); }
$late16 = $inStatus('Stop behind the cursor', 'Resolving'); $tl16 = $S::addTask($pdo, $late16, 'Plan the late one', 'plan', 'Build & QA Sessions', 'test');
$pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'x-16' WHERE id = $tl16");   // not stopped yet when the catch-up first reads past it
$tgt16 = []; foreach (['Resolving', 'Evaluating', 'Verifying', 'Resolving'] as $i => $st) $tgt16[] = $old($inStatus('Old stop, no runner ' . $i, $st), 'Fix part ' . $i, 'build');
$ref16 = new ReflectionMethod('SupportRun', 'stopDecideCandidates');
$sql16 = $ref16->invoke(null, $pdo, 200, 0); $ids16 = array_map(fn ($r) => (int) $r['id'], $sql16);
$ok('q16: the catch-up\'s SQL leaves out every Diagnostic No-go (the LIMIT never reads them)', !array_intersect($ids16, $diag16) && !array_diff($tgt16, $ids16), [count($ids16)]);
$runs16 = 0; do { $runs16++; SupportRun::stopDecideBacklog($pdo); } while ($runs16 < 6 && array_filter($tgt16, fn ($t) => !$sdec($t)));
$ok('q16: with 33 older Diagnostic No-gos and 32 older answered stops, every stop it is for gets its decide task within 3 runs of 30 (the cursor moves past what it read)', $runs16 <= 3 && !array_filter($tgt16, fn ($t) => count($sdec($t)) !== 1), [$runs16, array_map(fn ($t) => count($sdec($t)), $tgt16)]);
$ok('q16: none for the Diagnostic No-gos or the answered stops', !array_filter($diag16, fn ($t) => $sdec($t)) && !array_filter($ans16, fn ($t) => $sdec($t)));
$pdo->prepare("UPDATE support_tasks SET status = 'No-go', call_id = '', next_step = ? WHERE id = ?")->execute([sprintf('No-go: a late stop · Question to Project Manager: task #%d (Plan the late one, Project Manager) stopped: run it again with what it needs, change it, or withdraw it?', $tl16), $tl16]);
$runs16b = 0; do { $runs16b++; SupportRun::stopDecideBacklog($pdo); } while ($runs16b < 6 && !$sdec($tl16));
$ok('q16: a stop behind the cursor (read before it stopped) is reached when the cursor wraps, within 3 runs, and gets exactly one', $runs16b <= 3 && count($sdec($tl16)) === 1 && !array_filter($tgt16, fn ($t) => count($sdec($t)) !== 1), [$runs16b, $sdec($tl16)]);
$ok('q16: the cursor is kept (support_settle_backup, rule cursor, its run)', (int) $pdo->query("SELECT COUNT(*) FROM support_settle_backup WHERE rule = 'cursor' AND run = " . $pdo->quote(SupportRun::STOP_DECIDE_RUN))->fetchColumn() === 1);
$ok('q12: the catch-up runs inside the watchdog, after its No-go loop (so a question asked now is made once, by its event)', strpos($wd = substr((string) file_get_contents($app . '/lib/SupportRun.php'), strpos((string) file_get_contents($app . '/lib/SupportRun.php'), 'public static function watchdog('), 4000), 'self::stopDecideBacklog($pdo') > strpos($wd, 'self::handOff($pdo, $t, $ticket'));
// sm-dup-answer-live (support move 3453, #565): the shapes read on live (live-read runs 53131839171, 53134776701, 53135167384, 53133350313): 1420 of
// 3329 ADR lines are "ADR check (Go: open, for the ADR manager at Planning)" with evidence answer "ask" (an answer code can't settle goes on as
// open), which pureDup read as not open, so code answered none; System keys are the rekeyed family (#516: release-job-cannot-<ticket>, no
// call) beside an older per-call one; the duplicate check names other tickets' build-job ends by their words.
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'ask', 'line' => 'for the ADR manager: Tier 4, it touches the releases', 'by' => 'code', 'src' => ['decisions/0184 §5'], 'why' => 'Tier 4, it touches the releases'];
$lvS = 'A Batch release job needs more to build (ticket #2334)'; $ASK = 'Go: open, for the ADR manager at Planning';   // live's words (SupportSettle::ADR_OPEN_ASK)
$lo = $sys('release-job-cannot-2334', 'System', $lvS); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating' WHERE id = $lo");   // the kept one, rekeyed by #516
$calls = []; $ld = $sys('release-job-cannot-2334-rel-st120-270101101500', 'System', $lvS); $lg = $diagOn($ld); $ldk = $decides($ld);
$lAdr = (string) $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $ld AND body LIKE 'Diagnostic run %: ADR check%' ORDER BY id DESC LIMIT 1")->fetchColumn();
$ok('live shape: the Diagnostic writes live\'s ADR mark for an answer code can\'t settle (Go: open, for the ADR manager at Planning; answer ask)', strpos($lAdr, ': ADR check (' . $ASK . '): ') !== false && (!defined('SupportSettle::ADR_OPEN_ASK') || SupportSettle::ADR_OPEN_ASK === $ASK), $lAdr);
$ok('live shape (1, 2, 4): that ADR half is open, so a pure duplicate of the same family (rekeyed release-job-cannot-2334 and a per-call one) is merged by code, its decide task Done, its Diagnostic withdrawn, no session sent',
    (int) $S::ticket($pdo, $ld)['merged_into'] === $lo && count($ldk) === 1 && $task((int) $ldk[0]['id'])['status'] === 'Done' && $task($lg)['status'] === 'Withdrawn' && !array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === (int) $ldk[0]['id']) && SupportSettle::dupMerged($pdo) === 3,
    [$S::ticket($pdo, $ld)['merged_into'], $ldk, $task($lg), SupportSettle::dupMerged($pdo)]);
$ok('live shape (2): the rekeyed family key and its per-call form are one family', SupportSettle::family('system:release-job-cannot-2334') === SupportSettle::family('system:release-job-cannot-2334-rel-st120-270101101500') && SupportSettle::family('system:release-job-2334') === ['system', 'release-job-2334'] && SupportSettle::family('system:build-job-end-725') === ['system', 'build-job-end-725']);
// live's most named pair: other tickets' build-job ends, named by words, are other findings (condition 2 holds them)
$bS = fn (int $n) => 'A build job\'s end could not be told to its task (#' . $n . ')';
$bo = $sys('build-job-end-725', 'System', $bS(725)); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating' WHERE id = $bo");
$calls = []; $bd = $sys('build-job-end-2056', 'System', $bS(2056)); $bg = $diagOn($bd);
$bRel = $relOn($bd);
$ok('live shape (2) + 3508: build-job-end-2056, named beside build-job-end-725 by its words, is another finding: Related, never merged, no decide task', strpos($bRel, $S::ticket($pdo, $bo)['ticket_no']) !== false && $S::ticket($pdo, $bd)['merged_into'] === null && count($decides($bd)) === 0 && strpos($dupOn($bd), 'duplicate check (Go)') !== false, [$bRel, $dupOn($bd)]);
// condition 1 stays strict: each ADR mark only with its own answer, and "already set" under the ask mark is never open
$pl = function (string $adrBody, string $ans) use ($S, $pdo) {
    $id = $S::open($pdo, ['channel' => 'System', 'category' => 'Alert', 'area' => SupportQueue::areas()[0], 'subject' => 'pureDup shape ' . mt_rand(), 'request' => 'x', 'sent_by' => 'releases', 'priority' => 3, 'tier' => 1], 'Intake (system)');
    $S::line($pdo, $id, 'action', 'the system', 'Diagnostic run 7: ADR check (' . $adrBody . '): nothing set', '', '', '', null, '', (string) json_encode(['answer' => $ans]));
    $S::line($pdo, $id, 'action', 'the system', 'Diagnostic run 7: duplicate check (No-go: possible duplicate of TRV-20270101-00028): merge it', '', '', '', null, '', (string) json_encode(['found' => [['ticket' => 'TRV-20270101-00028', 'status' => 'Evaluating']]]));
    return SupportSettle::pureDup($pdo, $id); };
$ok('live shape (1): pureDup reads both open marks with their own answer only (Go/open, Planning mark/ask); a crossed pair, set or couldn\'t check is not a pure duplicate',
    $pl('Go', 'open') === ['TRV-20270101-00028'] && $pl($ASK, 'ask') === ['TRV-20270101-00028'] && $pl('Go', 'ask') === null && $pl($ASK, 'open') === null && $pl('Go', 'set') === null && $pl('couldn\'t check', '') === null);
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];

// sm-dup-cross-family (#571; the CTO's Tier IV ruling, support move 3508; 0184 §5's note of 2027-01-01, later still): on the System channel only, a
// duplicate check's match of another intake family (SupportSettle::family) is written "Related (another finding): TRV-…", not a No-go; same-family
// matches keep #953/#962's path; every other channel, and a System ticket with no key, keep today's check. Counted; Undo is reverting the release.
if (!method_exists('SupportSettle', 'crossFamily') || !method_exists('SupportSettle', 'relatedCount')) $ok('3508: SupportSettle::crossFamily and relatedCount are there', false); else {
$xS = 'A cross-family finding, the same words (#571)'; $rel0 = SupportSettle::relatedCount($pdo);
$xa = $sys('build-job-end-rel-st300-270101120000', 'System', $xS); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating' WHERE id = $xa");   // family build-job-end-rel-st300
$xb = $sys('release-job-cannot-571', 'System', $xS); $pdo->exec("UPDATE support_tickets SET status = 'Evaluating' WHERE id = $xb");                // family release-job-cannot-571
$xaNo = $S::ticket($pdo, $xa)['ticket_no']; $xbNo = $S::ticket($pdo, $xb)['ticket_no'];
$ok('3508 (1): the split reads both families by SupportSettle::family: System with a key is split; another channel or no key keeps every match',
    SupportSettle::crossFamily($S::ticket($pdo, $xa), [$S::ticket($pdo, $xb)]) === [[], [$S::ticket($pdo, $xb)]] && SupportSettle::crossFamily(['channel' => 'Agent', 'intake_key' => 'system:x'], [['intake_key' => 'system:y']]) === [[['intake_key' => 'system:y']], []]
    && SupportSettle::crossFamily(['channel' => 'System', 'intake_key' => ''], [['intake_key' => 'system:y']]) === [[['intake_key' => 'system:y']], []]
    && SupportSettle::crossFamily(['channel' => 'System', 'intake_key' => 'system:release-job-cannot-9-rel-st1-2701'], [['intake_key' => 'system:release-job-cannot-9'], ['intake_key' => '']]) === [[['intake_key' => 'system:release-job-cannot-9']], [['intake_key' => '']]]);
// a cross-family System match: Related, Go, no decide task, the ticket moves on
$calls = []; $xc = $sys('release-job-cannot-572-rel-st301-270101120500', 'System', $xS); $gc = $diagOn($xc);
$xcK = $S::ticket($pdo, $xc); $xcRel = $relOn($xc); $xcEv = json_decode((string) $pdo->query("SELECT evidence FROM support_thread WHERE ticket_id = $xc AND body LIKE 'Related (another finding): %' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
$ok('3508 (2): a System ticket whose duplicate check names only other families\' tickets writes them as Related (another finding), each named, on its own line', strpos($xcRel, 'Related (another finding): ') === 0 && strpos($xcRel, $xaNo) !== false && strpos($xcRel, $xbNo) !== false && ($xcEv['family'] ?? '') === 'system:release-job-cannot-572' && (int) ($xcEv['count'] ?? 0) === 2, [$xcRel, $xcEv]);
$xcNext = $pdo->query("SELECT task, status FROM support_tasks WHERE ticket_id = $xc AND task NOT LIKE 'ADR %' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);   // the next Diagnosing step (Read what raised the alert)
$xcDiag = (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $xc AND task LIKE 'ADR %' AND status <> 'Done'")->fetchColumn();
$ok('3508 (2): ...its duplicate half is Go, so the Diagnostic is Done by code, no decide task is made, nothing merged, and the ticket moves on to its next Diagnosing step',
    strpos($dupOn($xc), 'duplicate check (Go)') !== false && $task($gc)['status'] === 'Done' && $xcDiag === 0 && count($decides($xc)) === 0 && $xcK['merged_into'] === null && $xcNext && !array_filter($xcNext, fn ($r) => stripos((string) $r['task'], 'Decide the Diagnostic') === 0), [$dupOn($xc), $task($gc), $xcNext]);
$ok('3508 (2): pureDup still reads only the Diagnostic\'s two lines (the Related line is not one): a Go run is no duplicate', SupportSettle::pureDup($pdo, $xc) === null);
// a same-family match beside a cross-family one: the No-go names only the same family, the rest is Related, and #953/#962's merge path answers it
$calls = []; $xd = $sys('build-job-end-rel-st300-270101121000', 'System', $xS); $gd = $diagOn($xd); $dkd = $decides($xd);
$ok('3508 (3): a same-family match is today\'s No-go (naming only its family), the other family\'s Related, and code merges it into the older ticket of its family (#953, #962), its decide task Done, no session',
    strpos($dupOn($xd), 'duplicate check (No-go: possible duplicate of ' . $xaNo . ')') !== false && strpos($relOn($xd), $xbNo) !== false && strpos($relOn($xd), $xaNo) === false
    && (int) $S::ticket($pdo, $xd)['merged_into'] === $xa && count($dkd) === 1 && $task((int) $dkd[0]['id'])['status'] === 'Done' && $task($gd)['status'] === 'Withdrawn' && !array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === (int) $dkd[0]['id']), [$dupOn($xd), $relOn($xd), $S::ticket($pdo, $xd)['merged_into'], $dkd]);
// non-System channels, and a System ticket with no key, are unchanged: No-go with every match, a decide task, no Related line
$calls = []; $xe = $sys('release-job-cannot-573-rel-st302-270101121500', 'Audit', $xS); $ge = $diagOn($xe);
$xf = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $xS, 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff', status = 'Diagnosing', capacity_wait = 0 WHERE id = $xf"); $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $xf"); $gf = $diagOn($xf);
$xg = $sys('release-job-cannot-574-rel-st303-270101122000', 'System', $xS); $pdo->exec("UPDATE support_tickets SET intake_key = '' WHERE id = $xg"); $pdo->exec("DELETE FROM support_thread WHERE ticket_id = $xg AND kind = 'action'"); $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $xg"); $gg = $diagOn($xg);
$ok('3508 (1): an Audit ticket, a member\'s ticket and a System ticket with no key keep today\'s check: No-go naming the other families\' tickets, a decide task each, no Related line',
    strpos($dupOn($xe), 'duplicate check (No-go: ') !== false && strpos($dupOn($xe), $xbNo) !== false && $relOn($xe) === '' && count($decides($xe)) === 1
    && strpos($dupOn($xf), 'duplicate check (No-go: ') !== false && $relOn($xf) === '' && $task($gf)['status'] !== 'Done'
    && strpos($dupOn($xg), 'duplicate check (No-go: ') !== false && $relOn($xg) === '' && count($decides($xg)) === 1 && $S::ticket($pdo, $xe)['merged_into'] === null && $S::ticket($pdo, $xg)['merged_into'] === null,
    [$dupOn($xe), $relOn($xe), $dupOn($xf), $task($gf), $dupOn($xg), $relOn($xg)]);
// counted: every Related line, and the tick reports it (condition 5)
$relN = fn (int $k) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $k AND body LIKE 'Related (another finding): %'")->fetchColumn();   // one per Diagnostic run
$ok('3508 (5): counted: relatedCount grows by each Related line written (one per Diagnostic run of xc and xd), none for the channels left unchanged', $relN($xc) >= 1 && $relN($xd) >= 1 && $relN($xe) + $relN($xf) + $relN($xg) === 0 && SupportSettle::relatedCount($pdo) === $rel0 + $relN($xc) + $relN($xd), [$rel0, SupportSettle::relatedCount($pdo), $relN($xc), $relN($xd)]);
$tkx = SupportQueue::tick($pdo);
$ok('3508 (5): the tick reports how many duplicate checks it made Related instead of No-go', array_key_exists('dup_related', $tkx) && (int) $tkx['dup_related'] === SupportSettle::relatedCount($pdo), $tkx);
}
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];

if ($keptNde !== null) file_put_contents($pfNde, $keptNde);
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
