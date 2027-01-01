<?php
// #2263 Release A2 (Jason, 2026-12-23 ~16:50 UTC; decisions/0184 §5's note): true task states, the stop rule, the clock raises priority never tier.
//  (c) no task shows Running before its start is confirmed (a sent session call is Queued; the run's own first step, support_move.py started,
//      makes it Running; with the queue paused a task says Queued and the pause's reason);
//  (d) a twice-failed task becomes ONE question to a named owner, through the one applier, with no new task but, for the Project Manager's question,
//      its one runner, the decide task (sm-stopped-question-runner, move 3454; no_dead_ends.php §13);
//  (e) the clock never changes tier (it raises priority; a person's Escalate still raises the tier, with its reason).
// Also: rows written before A2 (Open, Working, Blocked) move once to Queued and No-go, safe twice. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php task_states.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 700)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$S = 'SupportQueue'; $R = 'SupportRun';
if ($R::paused() !== '') { echo "SKIP the site's copy is paused (app/data/support-paused.json): run on a copy without it\n"; exit(2); }

// ---- the move from the old states: a table as live has it (VARCHAR(8), DEFAULT 'Open', no tries), rows in Open, Working and Blocked --------
$pdo->exec("CREATE TABLE support_tasks (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ticket_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL, task VARCHAR(400) NOT NULL, action VARCHAR(20) NOT NULL DEFAULT '', agent VARCHAR(80) NOT NULL DEFAULT '', status VARCHAR(8) NOT NULL DEFAULT 'Open', done_at DATETIME NULL, evidence TEXT NULL, KEY ticket (ticket_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (1, UTC_TIMESTAMP(), 'old open', 'plan', 'PM', 'Open'), (1, UTC_TIMESTAMP(), 'old working', 'plan', 'PM', 'Working'), (1, UTC_TIMESTAMP(), 'old blocked', 'plan', 'PM', 'Blocked'), (1, UTC_TIMESTAMP(), 'old done', 'plan', 'PM', 'Done')");
SupportQueue::reset(); $S::ensure($pdo);
$old = $pdo->query("SELECT task, status FROM support_tasks WHERE task LIKE 'old %' ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
$ok('rows written before A2 move once: Open and Working are Queued (a Working start was never confirmed), Blocked is No-go, Done stays', $old === ['old open' => 'Queued', 'old working' => 'Queued', 'old blocked' => 'No-go', 'old done' => 'Done'], $old);
$def = $pdo->query("SELECT COLUMN_DEFAULT, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tasks' AND COLUMN_NAME = 'status'")->fetch(PDO::FETCH_NUM);
$ok('the column takes the new states: VARCHAR(12), its default Queued; tries is added', trim((string) $def[0], "'") === 'Queued' && (int) $def[1] === 12 && (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tasks' AND COLUMN_NAME = 'tries'")->fetchColumn() === 1, $def);
SupportQueue::reset(); $S::ensure($pdo); SupportQueue::reset(); $S::ensure($pdo);
$ok('safe twice: nothing moves again', $pdo->query("SELECT task, status FROM support_tasks WHERE task LIKE 'old %' ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR) === $old);
$ok('the states are Queued, Running, Done, No-go, Withdrawn', SupportQueue::TASK_STATUSES === ['Queued', 'Running', 'Done', 'No-go', 'Withdrawn']);
$pdo->exec("DELETE FROM support_tasks");

$calls = []; $R::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
// #2525: a Customer ticket is private, and a private ticket's task is held from the public job (22519); this test's tickets are staff ones
$mk = fn (string $subj, int $pri = 3, int $tier = 2) => $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => $pri, 'tier' => $tier], 'test');
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$move = function (array $m) use ($pdo) { static $k = 7000; $m['n'] = ++$k; return SupportRun::fromGit($pdo, json_encode(['moves' => [$m]])); };
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");

// ---- (c) never Running before its start is confirmed --------------------------------------------------------------------------------------
$a = $mk('States'); $calls = [];
$ta = $S::addTask($pdo, $a, 'Plan the fix', 'plan', 'Project Manager', 'test');
$t = $task($ta); $call = (string) $t['call_id'];
$ok('(c) a task sent to its session is Queued with its call and its reason, never Running', $t['status'] === 'Queued' && $call !== '' && count($calls) === 1 && strpos((string) $t['next_step'], 'Queued: sent to its session (call ' . $call . ')') === 0, $t);
$ok('(c) its Agent line says Queued with the reason', $R::agentLine($t) === 'Project Manager · Queued: sent to its session (call ' . $call . '): Running once the run confirms its start', $R::agentLine($t));
$ok('(c) the thread says it was sent, not that it runs', $lines($a, 'Queued: Plan the fix sent to Project Manager\'s session (call ' . $call . ')%') === 1 && $lines($a, 'Running:%') === 0);
$ok('(c) a sent task does not pick an Incoming ticket up (nothing is under way yet)', (string) $S::ticket($pdo, $a)['status'] === 'Incoming', $S::ticket($pdo, $a)['status']);
$out = $move(['task' => $ta, 'ticket' => $a, 'event' => 'started', 'call' => 'st-' . $ta . '-000000000000', 'run' => '1', 'evidence' => 'run 1 started', 'session' => 'st-old']);
$ok('(c) a start for another call is refused (and alerted), the task stays Queued', strpos($out[0], 'refused:') !== false && $task($ta)['status'] === 'Queued', $out);
$out = $move(['task' => $ta, 'ticket' => $a, 'event' => 'started', 'call' => $call, 'run' => '42', 'evidence' => 'run 42 started', 'session' => $call]);
$t = $task($ta);
$ok('(c) the run\'s own start (support_move.py started) makes it Running, said on the thread', strpos($out[0], 'applied: task #' . $ta . ' Running') !== false && $t['status'] === 'Running' && $lines($a, 'Running: Plan the fix (Project Manager, call ' . $call . ', run 42): its start is confirmed.') === 1, [$out, $t]);
$ok('(c) Running shows as Running with its call', $R::agentLine($t) === 'Project Manager · Running (call ' . $call . ')', $R::agentLine($t));
$ok('(c) a task under way picks the ticket up', (string) $S::ticket($pdo, $a)['status'] !== 'Incoming', $S::ticket($pdo, $a)['status']);
$out = $move(['task' => $ta, 'ticket' => $a, 'event' => 'started', 'call' => $call, 'run' => '42', 'evidence' => 'run 42 started', 'session' => $call]);
$ok('(c) the same start twice changes nothing', strpos($out[0], 'already Running') !== false && $lines($a, 'Running: Plan the fix%') === 1, $out);
$out = $move(['task' => $ta, 'ticket' => $a, 'event' => 'result', 'outcome' => 'done', 'evidence' => 'the plan names app/lib/X.php and its test', 'session' => $call]);
$ok('(c) Running → Done by its result', $task($ta)['status'] === 'Done', $out);
// with the queue paused: Queued and the pause's reason
$pf = $app . '/data/support-paused.json'; $had = is_file($pf);
if (!$had) {
    file_put_contents($pf, json_encode(['why' => 'all task activity stops (test)']));
    $tp = $S::addTask($pdo, $a, 'Paused one', 'plan', 'Project Manager', 'test');
    $p = $task($tp);
    $ok('(c) paused: a new task is Queued with the pause\'s reason, nothing sent', $p['status'] === 'Queued' && (string) $p['call_id'] === '' && strpos((string) $p['next_step'], 'Queued: the support queue is paused: all task activity stops (test)') === 0, $p);
    $ok('(c) paused: its Agent line says Queued and the pause\'s reason', $R::agentLine($p) === 'Project Manager · Queued: the support queue is paused: all task activity stops (test). No ticket has a turn; a ticket\'s tasks run once a release names it or ends the pause.', $R::agentLine($p));
    $ok('(c) paused: a task sent before the pause shows Queued and the pause\'s reason too', strpos($R::agentLine(['agent' => 'CEO', 'status' => 'Queued', 'next_step' => 'Queued: sent to its session (call st-1-1)', 'call_id' => 'st-1-1']), 'CEO · Queued: the support queue is paused') === 0);
    unlink($pf);
    $R::sweep($pdo);
    $ok('(c) resumed: the sweep sends it, still Queued until its start is confirmed', $task($tp)['status'] === 'Queued' && (string) $task($tp)['call_id'] !== '', $task($tp));
}
// the Batch lane: the Batch API's accepted job is its confirmed start (the job, not GitHub's 204); a failed submit is never Running
$ok('(c) nowhere is a task set Running at dispatch except on the Batch API\'s acceptance (code check)', (function () use ($app) {
    $src = (string) file_get_contents($app . '/lib/SupportRun.php');
    preg_match_all("/SET status = 'Running'[^\\n]*/", $src, $m);
    // sm-batch-no-place (#574): the fourth is lostSends, a build job's call the Batch ledger shows the service took (sent or done: its batch id)
    return count($m[0]) === 4 && count(array_filter($m[0], fn ($l) => strpos($l, 'Batch') !== false || strpos($l, 'its session started') !== false)) === 4;
})());

// ---- (d) a twice-failed task becomes ONE question, with no new task ------------------------------------------------------------------------
$b = $mk('Fails twice'); $calls = [];
$R::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return 'HTTP 502'; };   // the session call never starts
$n0 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn();
$tb = $S::addTask($pdo, $b, 'Write the plan', 'plan', 'Project Manager', 'test');
$t = $task($tb);
$mine = function (int $id) use (&$calls) { return count(array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === $id)); };   // its own calls (its decide task's are its own)
$ok('(d) it was tried twice (the first run and its one retry), then stopped', $mine($tb) === 2 && $t['status'] === 'No-go' && (int) $t['tries'] === 1 && $lines($b, 'Retry 1 of 1: task #' . $tb . ' runs once more%') === 1, [count($calls), $t]);
$ok('(d) it is ONE question to a named owner, its why kept', strpos((string) $t['next_step'], 'No-go: the call to Project Manager\'s session did not start (HTTP 502)') === 0 && substr_count((string) $t['next_step'], 'Question to ') === 1 && strpos((string) $t['next_step'], ' · Question to Project Manager: task #' . $tb . ' (Write the plan, Project Manager) stopped: run it again with what it needs, change it, or withdraw it?') !== false, $t);
$ok('(d) through the one applier: an Applied question line, once', $lines($b, 'Applied (code, the system): question: task #' . $tb . ' stops:%') === 1);
$ok('(d) no new task: only the task itself and its one decide task were added, no "Resolve task" chain', (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n0 + 2 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE task LIKE '" . SupportRun::DECIDE_STOP_PREFIX . $tb . ":%'")->fetchColumn() === 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE task LIKE 'Resolve task #%'")->fetchColumn() === 0);
$R::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
$calls = []; $R::watchdog($pdo); $R::sweep($pdo);
$ok('(d) nothing re-hands it: the watchdog and the sweep leave a No-go that asked its question for its owner', $task($tb)['status'] === 'No-go' && !$mine($tb) && $lines($b, 'Applied (code, the system): question: task #' . $tb . '%') === 1, [$task($tb), $calls]);
// a result's nogo, twice: the same rule
$c = $mk('Nogo twice'); $tc = $S::addTask($pdo, $c, 'Find the cause', 'task', 'Support agent', 'test'); $n1 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn();
$move(['task' => $tc, 'ticket' => $c, 'event' => 'result', 'outcome' => 'nogo', 'evidence' => 'the log it names is not in the packet', 'session' => 'st-c1']);
$ok('(d) a result\'s nogo runs it once more', $task($tc)['status'] === 'Queued' && (int) $task($tc)['tries'] === 1, $task($tc));
$move(['task' => $tc, 'ticket' => $c, 'event' => 'result', 'outcome' => 'nogo', 'evidence' => 'still not in the packet', 'session' => 'st-c2']);
$ok('(d) a second nogo: one question, no new task', $task($tc)['status'] === 'No-go' && strpos((string) $task($tc)['next_step'], ' · Question to Project Manager: ') !== false && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n1 + 1, $task($tc));
// a result's question: one question to its named owner, no task
$tq = $S::addTask($pdo, $c, 'Reply to the requester', 'task', 'Support agent', 'test'); $n2 = (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn();
$move(['task' => $tq, 'ticket' => $c, 'event' => 'result', 'outcome' => 'question', 'evidence' => 'two pages fit the request', 'to' => 'Customer Support Lead', 'question' => 'Which page is meant?', 'session' => 'st-q']);
$ok('(d) a question from a runner: No-go with ONE question to its named owner, no task made', $task($tq)['status'] === 'No-go' && strpos((string) $task($tq)['next_step'], 'Question to Customer Support Lead: Which page is meant?') === 0 && (int) $pdo->query('SELECT COUNT(*) FROM support_tasks')->fetchColumn() === $n2, $task($tq));
// the owner's answer is its Run: it runs again with a fresh retry
$calls = []; $R::rerun($pdo, $tb, $b);
$ok('(d) the owner\'s Run sends it again with its one retry afresh', $task($tb)['status'] === 'Queued' && (int) $task($tb)['tries'] === 0 && count($calls) === 1, $task($tb));
// a timeout: a sent call whose start is never confirmed
$pdo->prepare('UPDATE support_tasks SET call_id = ? WHERE id = ?')->execute(['st-' . $tb . '-' . gmdate('ymdHis', time() - 3 * 3600), $tb]); $calls = [];
$R::lostCalls($pdo);
$ok('(d) a call whose start is never confirmed times out: once more', $task($tb)['status'] === 'Queued' && (int) $task($tb)['tries'] === 1 && count($calls) === 1, $task($tb));
$pdo->prepare('UPDATE support_tasks SET call_id = ? WHERE id = ?')->execute(['st-' . $tb . '-' . gmdate('ymdHis', time() - 3 * 3600), $tb]); $calls = [];
$R::lostCalls($pdo);
$ok('(d) timed out twice: one question, nothing sent, no task', $task($tb)['status'] === 'No-go' && !$calls && strpos((string) $task($tb)['next_step'], 'its run never confirmed its start') !== false && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE task LIKE 'Resolve task #%'")->fetchColumn() === 0, $task($tb));

// ---- (e) the clock never changes tier ------------------------------------------------------------------------------------------------------
$back = function (int $id, int $min) use ($pdo) { $at = gmdate('Y-m-d H:i:s', time() - $min * 60); $pdo->exec("UPDATE support_tickets SET status_at = '$at' WHERE id = $id"); $pdo->exec("UPDATE support_thread SET at = '$at' WHERE ticket_id = $id"); $pdo->exec("UPDATE support_tasks SET at = '$at', done_at = IF(done_at IS NULL, NULL, '$at') WHERE ticket_id = $id"); };
$to = function (int $id, string $st) use ($S, $pdo) { $S::apply($pdo, $id, 'picked_up', ['owner' => 'Walker', 'reason' => 'step'], 'Walker'); };
$idle = function (int $id) use ($pdo) { $pdo->exec("UPDATE support_tasks SET status = 'No-go', call_id = '', next_step = 'Question to CEO: test (it waits for its answer)' WHERE ticket_id = $id AND status IN ('Queued', 'Running')"); };   // #2385: waiting on a person, no call under way (a sent call is work: SupportQueue::working)
$e = $mk('Urgent, late', 2, 2); $to($e, 'Diagnosing'); $back($e, 61); $idle($e);
$S::tick($pdo); $k = $S::ticket($pdo, $e);
$ok('(e) past its time allowed: Escalated, priority Urgent → Critical, the tier stays II', (string) $k['status'] === 'Escalated' && (int) $k['priority'] === 1 && (int) $k['tier'] === 2, $k);
$ok('(e) the thread says the tier stays', $lines($e, 'Time allowed passed: %(now Critical; the tier stays II)%') === 1);
for ($i = 0; $i < 4; $i++) { $back($e, 2000); $idle($e); $S::tick($pdo); }
$k = $S::ticket($pdo, $e);
$ok('(e) time passing again and again never changes the tier (it stops at Critical)', (int) $k['tier'] === 2 && (int) $k['priority'] === 1, $k);
$ok('(e) the clock never wrote a tier change', $lines($e, '%now tier%') === 0);
$f = $mk('Routine at Tier V', 4, 5); $to($f, 'Diagnosing'); $back($f, 1500); $idle($f);
$S::tick($pdo); $k = $S::ticket($pdo, $f);
$ok('(e) a Tier V ticket: the clock raises its priority, the tier stays V', (int) $k['tier'] === 5 && (int) $k['priority'] === 3, $k);
$g = $mk('A person escalates', 3, 2); $to($g, 'Diagnosing');
$S::escalate($pdo, $g, 'needs the executive', 'a person');
$ok('(e) a person\'s Escalate, with its reason, still raises the tier (who and why on the thread)', (int) $S::ticket($pdo, $g)['tier'] === 3 && (int) $S::ticket($pdo, $g)['priority'] === 3, $S::ticket($pdo, $g));
$ok('(e) the code: time_exceeded sets no tier', (function () use ($app) { $src = (string) file_get_contents($app . '/lib/SupportQueue.php'); $i = strpos($src, "case 'time_exceeded':"); $j = strpos($src, 'break;', (int) $i); return $i !== false && strpos(substr($src, $i, $j - $i), "'tier'") === false; })());

echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
