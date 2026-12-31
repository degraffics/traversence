<?php
// #2379 (queue moves 20905, 20906; Jason, 2026-12-24: "this is machine issue fixes that must be done"): no silent stalls on a support task.
//  (1) dispatch by reference: support task #200's call was refused by GitHub, 422 "client_payload is too large", because the packet went inline
//      (and its one retry failed the same way). The call carries the task and its call id; the run fetches the packet (SupportRun::packetFor,
//      /api/support-packet.php). GitHub's limit was measured 2026-12-24 on this repository: 65,409 characters taken, 65,508 refused (422);
//      AuditClock::payloadWhy refuses anything over PAYLOAD_BYTES before a request.
//  (2) a role with no runner: a call GitHub refuses for good, or a workflow that is off, is raised at once on the ticket as "no runner for
//      <role>" with its owner (the session manager: machinery, R20); never left Queued. A task raised for a workflow off runs again once it is on.
//  (3) a question already answered: an "Answer the escalation" task whose question a done ruling already answers closes itself as Done,
//      citing the answer (ticket 2: task #200 asked again what task #181 had answered, support move 247), and the watchdog adds no new one.
// Real SupportQueue/SupportRun on MariaDB; GitHub stood in.   MYSQL_TEST_DSN=… php dispatch_ref.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php dispatch_ref.php <site root copy>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 900)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/AuditClock.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);   // put back at the end
SupportQueue::reset(); $S::ensure($pdo);

// GitHub stood in, with its measured limit: a client_payload over 65,450 serialized bytes is refused 422, as GitHub refused task #200's call
$sent = []; $answer = ''; $state = 'active'; $seenCall = [];
if (property_exists('SupportRun', 'capSeam')) SupportRun::$capSeam = 1000;   // #399: this test is about something else that sends more than six at once; the cap's own test is run_cap.php
$R::$sender = function (string $ev, array $p) use (&$sent, &$answer, &$seenCall, $pdo): string {
    if ($ev === 'support-task') $seenCall[] = (string) $pdo->query('SELECT call_id FROM support_tasks WHERE id = ' . (int) $p['task'])->fetchColumn();
    if (strlen((string) json_encode($p)) > 65450) return 'GitHub said 422: client_payload is too large.';
    if ($answer !== '') return $answer;
    $sent[] = [$ev, $p]; return '';
};
$R::$runnerState = function (string $file) use (&$state): ?string { return $state; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$tasksSent = function () use (&$sent) { return array_values(array_filter($sent, fn ($s) => $s[0] === 'support-task')); };
$tk = fn (int $id) => $S::ticket($pdo, $id);
$task = fn (int $id) => $R::task($pdo, $id);
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$mk = function (string $subj, int $tier = 3) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please build it.', 'sender_uid' => 7, 'priority' => 2, 'tier' => $tier], 'test');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'done', call_id = '' WHERE ticket_id = $id");
    $pdo->prepare("UPDATE support_tickets SET status = 'Resolving', done_when = 'the page shows it' WHERE id = ?")->execute([$id]);
    return $id;
};

try {
    // ---- (1) by reference ---------------------------------------------------------------------------------------------------------------------
    $a = $mk('Ticket 2 replayed: a long thread');
    for ($i = 0; $i < 90; $i++) $S::line($pdo, $a, 'action', 'the system', str_repeat('A line of the thread that a runner must read in full, with "quotes" and \\ slashes. ', 16));   // ~1,400 bytes each, as ticket 2's
    for ($i = 0; $i < 40; $i++) $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), ?, 'verify', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), ?)")->execute([$a, 'Read Done-when item ' . $i, str_repeat('Evidence: the test ran and the page read "Go" at 1280 and 390. ', 24)]);   // ticket 2's many earlier results (the packet carries each, never shortened)
    $pkFull = $R::packet($pdo, ['id' => 0, 'ticket_id' => $a, 'task' => 'Answer the escalation', 'action' => 'decide', 'agent' => 'Project Manager', 'next_step' => '', 'status' => 'Queued']);
    $inline = ['ticket' => $a, 'task' => 1, 'kind' => 'support-task', 'call' => 'st-1-x', 'as' => 'Project Manager', 'brief' => str_repeat('b', 3000), 'max_turns' => 20, 'minutes' => 20, 'packet' => $R::packetJson($pkFull)];
    $ok('(1) the old inline call is over GitHub\'s limit (as task #200\'s was): payloadWhy refuses it with its size, before any request', strlen((string) json_encode($inline)) > 65450 && strpos(AuditClock::payloadWhy($inline), 'A dispatch payload is at most ' . AuditClock::PAYLOAD_BYTES . ' bytes') === 0, [strlen((string) json_encode($inline)), AuditClock::payloadWhy($inline)]);
    $ok('(1) payloadWhy: eleven properties are refused (GitHub\'s 10), a small payload passes', strpos(AuditClock::payloadWhy(array_fill_keys(range('a', 'k'), 1)), 'at most 10 properties') !== false && AuditClock::payloadWhy(['a' => 1]) === '');
    $ok('(1) askGitHub refuses a payload too large before the seam or the request (nothing reaches GitHub)', (function () use ($inline) { $hit = false; AuditClock::$askFor = function () use (&$hit) { $hit = true; return ''; }; $w = AuditClock::askGitHub('support-task', $inline); AuditClock::$askFor = null; return !$hit && strpos($w, 'bytes') !== false; })());
    $ta = $S::addTask($pdo, $a, 'Answer the escalation: read the ticket\'s open question and decide it', 'decide', 'Project Manager', 'test');
    $call = $tasksSent() ? $tasksSent()[0][1] : [];
    $ok('(1) the call is sent: its payload holds the task and its call, "packet": "fetch", and no packet inline', count($tasksSent()) === 1 && ($call['packet'] ?? '') === SupportRun::PACKET_REF && (int) $call['task'] === $ta && (string) $call['call'] === (string) $task($ta)['call_id'], $call ? array_keys($call) : $sent);
    $ok('(1) the call is small whatever the thread: under ' . AuditClock::PAYLOAD_BYTES . ' bytes, at most 10 properties', $call && strlen((string) json_encode($call)) < 12000 && count($call) <= 10, $call ? strlen((string) json_encode($call)) : 0);
    $ok('(1) the call id is the task\'s before it is sent (its run fetches the packet at once)', ($seenCall[0] ?? '') === (string) $call['call']);
    [$pj, $why] = $R::packetFor($pdo, $ta, (string) $call['call']); $pd = $pj !== null ? json_decode($pj, true) : null;
    $ok('(1) packetFor: the run\'s fetch gets the whole packet, every thread line in full (no GitHub limit applies to it)', $pd && (int) $pd['step']['task'] === $ta && count($pd['ticket']['thread']) === count($S::thread($pdo, $a)) && strlen($pj) > 65450 && mb_strlen($pd['ticket']['thread'][5]['body']) > 1000, [$why, $pd ? count($pd['ticket']['thread']) : 0]);
    $ok('(1) packetFor refuses another call\'s fetch and a task that is done', $R::packetFor($pdo, $ta, 'st-999-1')[0] === null && strpos($R::packetFor($pdo, $ta, 'st-999-1')[1], 'is not on call st-999-1') !== false
        && (function () use ($pdo, $R, $ta, $call) { $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE id = $ta"); $r = $R::packetFor($pdo, $ta, (string) $call['call']); $pdo->exec("UPDATE support_tasks SET status = 'Queued' WHERE id = $ta"); return $r[0] === null && strpos($r[1], 'is Done') !== false; })());
    $yml = (string) @file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/support-task.yml');
    $ok('(1) support-task.yml fetches the packet from /api/support-packet.php by the task and its call, before the session runs', strpos($yml, 'api/support-packet.php?task=${TASK}&call=${CALL}') !== false && strpos($yml, 'PACKET:-}" = "fetch"') !== false && strpos($yml, 'support-packet.php') < strpos($yml, 'claude-code-action'));
    $ep = (string) @file_get_contents(dirname($app) . '/website/api/support-packet.php');
    $ok('(1) /api/support-packet.php is locked by the health token and answers SupportRun::packetFor', strpos($ep, "hash_equals(\$want, \$got)") !== false && strpos($ep, 'SupportRun::packetFor($pdo, $task, $call)') !== false);

    // ---- (2) no runner: raised at once, never Queued ------------------------------------------------------------------------------------------
    $b = $mk('A refused call'); $sent = []; $answer = 'GitHub said 422: client_payload is too large.';
    $tb = $S::addTask($pdo, $b, 'Answer the escalation: decide it', 'decide', 'CEO', 'test'); $rb = $task($tb);
    $ok('(2) GitHub refuses the call for good (422): no retry; the task is No-go at once, "no runner for CEO" with its owner, its one question to the session manager', $rb['status'] === 'No-go' && (int) $rb['tries'] === 0 && strpos((string) $rb['next_step'], 'no runner for CEO (decide): the call to its session was refused: GitHub said 422') !== false && strpos((string) $rb['next_step'], 'Question to session manager: ') !== false && (string) $rb['call_id'] === '', $rb);
    $ok('(2) the ticket\'s thread says it: "No-go: no runner for CEO: …" naming the session manager', $lines($b, 'No-go: no runner for CEO: the call to its session was refused%the session manager%') === 1);
    $answer = 'GitHub said 502.'; $tb2 = $S::addTask($pdo, $b, 'Read the reply', 'task', 'Project Manager', 'test'); $rb2 = $task($tb2);
    $ok('(2) a refusal another try may change (502) runs once more by the stop rule, then its one question (to the Project Manager)', $rb2['status'] === 'No-go' && (int) $rb2['tries'] === 1 && strpos((string) $rb2['next_step'], 'Question to Project Manager') !== false && $lines($b, 'Retry 1 of 1: task #' . $tb2 . '%') === 1, $rb2);
    $answer = '';

    $c = $mk('A workflow off'); $sent = []; $state = 'disabled_manually';
    $tc = $S::addTask($pdo, $c, 'Scope, Done-when, integration map', 'plan', 'Project Manager', 'test'); $rc = $task($tc);
    $nt = fn () => (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn(); $before = $nt();
    $t2 = $S::addTask($pdo, $c, 'Another task', 'task', 'CEO', 'test'); $after = $nt(); $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn' WHERE id = $t2");
    $ok('(2) the cause is one ticket through the intake door, whatever task or role it stops (a second stop on it opens none)', $before === $after && $before > 0 && $task($t2)['status'] === 'Withdrawn', [$before, $after]);
    $ok('(2) support-task.yml off: nothing sent, and the task is not left Queued: No-go "no runner for Project Manager" with its owner', $tasksSent() === [] && $rc['status'] === 'No-go' && strpos((string) $rc['next_step'], 'no runner for Project Manager (plan): (' . SupportRun::RUNNER_WAIT . 'support-task.yml) support-task.yml is disabled manually on GitHub') !== false && strpos((string) $rc['next_step'], 'Question to session manager') !== false && (int) $rc['tries'] === 0, $rc);
    $R::sweep($pdo); $R::watchdog($pdo);
    $ok('(2) while it is off the watchdog sends nothing and asks nothing again', $tasksSent() === [] && $lines($c, 'No-go: no runner for Project Manager%') === 1);
    $state = 'active'; $R::watchdog($pdo); $rc = $task($tc);
    $mine = fn (int $id) => count(array_filter($tasksSent(), fn ($x) => (int) $x[1]['task'] === $id));   // the machinery's own ticket (intake) has tasks of its own
    $ok('(2) once the workflow is active the watchdog runs it again (sent, no try spent), and says so', $mine($tc) === 1 && (string) $rc['call_id'] !== '' && (int) $rc['tries'] === 0 && $rc['status'] === 'Queued' && $lines($c, 'Task #' . $tc . ' runs again: support-task.yml is active.') === 1, $rc);
    $q = (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE status = 'Queued' AND call_id = '' AND next_step NOT LIKE 'waiting for %'")->fetchColumn();
    $ok('(2) no task anywhere is left Queued with no call after its first dispatch', $q === 0, $pdo->query("SELECT id, task, agent, next_step FROM support_tasks WHERE status = 'Queued' AND call_id = ''")->fetchAll(PDO::FETCH_ASSOC));

    // ---- the build's fixes (CTO 1, 3, 4, 5; CIO 3), each by name ---------------------------------------------------------------------------------
    $subj = $pdo->query("SELECT subject FROM support_tickets WHERE subject LIKE 'Support tasks can%' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $ok('CTO 1: the cause\'s ticket through the intake door has its subject, naming the cause, not the first role it stopped', is_string($subj) && preg_match('/^Support tasks can.t be sent: (support-task\.yml is disabled|the call to its session was refused)/', $subj) === 1, $subj);
    $ok('CTO (Build): staging (safe mode) sends nothing and raises nothing: the task waits, said', (function () use ($pdo, $S, $R, $mk, &$answer, $task) { $answer = 'Staging doesn\'t ask GitHub: the live site does.'; $k = $mk('On staging'); $id = $S::addTask($pdo, $k, 'A task on staging', 'task', 'Project Manager', 'test'); $answer = ''; $t = $task($id); return $t['status'] === 'Queued' && strpos((string) $t['next_step'], 'Queued: not sent: staging') === 0 && (int) $t['tries'] === 0; })());
    $h = $mk('A run that starts fast'); $sent = []; $fast = null;
    $R::$sender = function (string $ev, array $p) use (&$sent, &$fast, $pdo): string { $sent[] = [$ev, $p]; if ($ev === 'support-task' && $fast === null) { $fast = SupportRun::onStarted($pdo, ['task' => (int) $p['task'], 'ticket' => (int) $p['ticket'], 'call' => (string) $p['call'], 'run' => '9'], 'support-task (run 9)'); } return ''; };
    $th = $S::addTask($pdo, $h, 'A quick task', 'task', 'Project Manager', 'test');
    $ok('CTO 3: a run that confirms its start before the send returns keeps Running (the "sent" words never overwrite it)', $task($th)['status'] === 'Running' && strpos((string) $task($th)['next_step'], 'Running: its session started') === 0, $task($th));
    $R::$sender = function (string $ev, array $p) use (&$sent, &$answer): string { if (strlen((string) json_encode($p)) > 65450) return 'GitHub said 422: client_payload is too large.'; if ($answer !== '') return $answer; $sent[] = [$ev, $p]; return ''; };
    $i = $mk('Unknown workflow state'); $sent = []; $state = 'disabled_manually';
    $ti = $S::addTask($pdo, $i, 'Wait for the runner', 'task', 'Project Manager', 'test');
    $pdo->exec("UPDATE support_tasks SET tries = 1 WHERE id = $ti");
    $state = null; $R::watchdog($pdo);
    $ok('CTO 4: while GitHub can\'t be read (state unknown) the watchdog does not run it again', $task($ti)['status'] === 'No-go' && $mine($ti) === 0, $task($ti));
    $state = 'active'; $R::watchdog($pdo);
    $ok('CTO 4: on GitHub\'s word that it is active it runs again, its tries kept (no reset)', $mine($ti) === 1 && (int) $task($ti)['tries'] === 1, $task($ti));
    $ok('CTO 5: a rate limit (429, 403 secondary rate limit) or GitHub\'s own fault (5xx, no answer) is tried once more; a 422 or 401 is for good', !$R::refusedForGood('GitHub said 429: too many requests.') && !$R::refusedForGood('GitHub said 403: You have exceeded a secondary rate limit.') && !$R::refusedForGood('GitHub said 503.') && !$R::refusedForGood('GitHub didn\'t answer, twice 5 seconds apart.') && $R::refusedForGood('GitHub said 422: client_payload is too large.') && $R::refusedForGood('GitHub said 401: Bad credentials.'));
    $rn = new ReflectionMethod('SupportRun', 'readNamed'); $rn->setAccessible(true);
    $ok('CIO 3: a packet never carries a person\'s files, logs, backups or secrets (app/storage/, website/uploads/, app/data/backups/, .env)', $rn->invoke(null, 'app/storage/logs/x.txt') === null && $rn->invoke(null, 'website/uploads/a.json') === null && $rn->invoke(null, 'app/data/backups/b.json') === null && $rn->invoke(null, 'app/.env') === null && $rn->invoke(null, 'app/lib/SupportRun.php') !== null);
    $yml2 = (string) @file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/support-task.yml');
    $ok('CIO 1-2, CTO 6: the fetch masks the token, never prints the packet, decodes base64, tries at most twice with no timer, reports a failure at once, and the packet leaves with the run', strpos($yml2, '::add-mask::$HEALTH_TOKEN') !== false && strpos($yml2, 'base64 -d packet.b64 > support-packet.json') !== false && strpos($yml2, 'for try in 1 2; do') !== false && !preg_match('/sleep \$wait|head -c 300 support-packet/', $yml2) && strpos($yml2, 'support_move.py cannot "$TASK"') !== false && strpos($yml2, '--push') !== false && strpos($yml2, 'rm -f support-packet.json packet.b64') !== false && strpos((string) @file_get_contents(dirname(__DIR__, 2) . '/.gitignore'), 'support-packet.json') !== false);
    $ok('CTO 6: /api/support-packet.php answers base64 of the JSON, as plain text', strpos((string) @file_get_contents(dirname($app) . '/website/api/support-packet.php'), 'echo base64_encode($json);') !== false);

    // ---- (3) a question already answered closes itself (CTO fix 2: only an answer that came after the question, by the role at the tier) -------
    // a ruling made the way the queue makes one: added as a task (its "Task added" line on the thread), then done with its evidence
    $ruling = function (int $k, string $words, string $agent, string $evidence) use ($pdo, $S, &$sent) { $keep = $sent; $id = $S::addTask($pdo, $k, $words, 'decide', $agent, 'test'); $sent = $keep;
        $pdo->prepare("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = ? WHERE id = ?")->execute([$evidence, $id]); return $id; };
    $escalated = function (int $k) use ($pdo) { $pdo->prepare("UPDATE support_tickets SET status = 'Escalated' WHERE id = ?")->execute([$k]); };   // as on ticket 2: the answer's own move did not apply
    $d = $mk('Ticket 2: an answered escalation', 1); $sent = [];
    $old = $ruling($d, 'A ruling from before', 'CEO', 'Ruled earlier: an older question, task #1 there.');   // made before the question: never its answer
    $t165 = (int) $pdo->query("SELECT MAX(id) FROM support_tasks")->fetchColumn() + 1;
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, next_step) VALUES (?, UTC_TIMESTAMP(), 'Verify', 'verify', 'Release & QA Engineering Lead', 'No-go', ?)")->execute([$d, 'No-go: it stopped · Question to Project Manager: task #' . $t165 . ' (Verify) stopped: run it again with what it needs, change it, or withdraw it?']);
    $t165 = (int) $pdo->lastInsertId();
    $S::apply($pdo, $d, 'escalate', ['reason' => 'task #' . $t165 . ' stopped and asks its question'], 'the system');
    $ok('(3) set-up: the ticket (Tier I) is Escalated with its question open', (string) $tk($d)['status'] === 'Escalated' && $S::questionOpen($pdo, $tk($d)));
    $ok('(3) negative: a ruling made before the question is not its answer', $R::answerOf($pdo, $d) === null && (int) $old > 0);
    $t181 = $ruling($d, 'Answer the escalation: read the open question', 'CEO', 'The open question was task #' . $t165 . ' (Verify) stopped. Its cause is fixed: run Verify again on the current Done-when.');
    $escalated($d);
    $t200 = $S::addTask($pdo, $d, 'Answer the escalation: read the ticket\'s open question and its thread, decide it', 'decide', 'Project Manager', 'test'); $r200 = $task($t200);
    $ok('(3) the new "Answer the escalation" task closes itself as Done by code, citing the answer (task #' . $t181 . ', the CEO: a higher tier than Tier I\'s); nothing is sent', $r200['status'] === 'Done' && strpos((string) $r200['evidence'], 'Already answered on the thread: task #' . $t181 . ' (CEO, done ') === 0 && strpos((string) $r200['evidence'], 'run Verify again') !== false && $tasksSent() === [], $r200);
    $ok('(3) the answer moves the ticket on (the higher tier acted): no longer Escalated', (string) $tk($d)['status'] !== 'Escalated', $tk($d)['status']);
    $ok('(3) the evidence\'s time is ISO UTC, so the ticket page shows it in the viewer\'s zone', (bool) preg_match('/done \d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\)/', (string) $r200['evidence']));

    $e = $mk('Escalated again, already answered', 3); $sent = [];
    $S::apply($pdo, $e, 'escalate', ['reason' => 'a question for the CEO'], 'the system');
    $pmRule = $ruling($e, 'A ruling by the PM', 'Project Manager', 'Ruled: build it as the plan says.'); $escalated($e);
    $ok('(3) negative: at Tier IV a Project Manager\'s ruling is not the answer (the CEO answers Tiers III-IV)', (int) $tk($e)['tier'] === 4 && $R::answerOf($pdo, $e) === null && (int) $pmRule > 0);
    $ruling($e, 'A ruling by the CEO', 'CEO', 'Ruled: build it as the plan says.'); $escalated($e);
    $before = (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $e")->fetchColumn();
    $R::watchdog($pdo);
    $ok('(3) the watchdog adds no "Answer the escalation" task for a question the CEO already answered, and the work goes on', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $e")->fetchColumn() === $before && (string) $tk($e)['status'] !== 'Escalated' && $tasksSent() === [], [$tk($e)['status'], $pdo->query("SELECT task, status FROM support_tasks WHERE ticket_id = $e")->fetchAll(PDO::FETCH_ASSOC)]);

    $v = $mk('A Founder ruling', 4);   // escalated: Tier V $sent = [];
    $S::apply($pdo, $v, 'escalate', ['reason' => 'the price of the Pro plan'], 'the system');
    $ruling($v, 'A ruling by the CEO', 'CEO', 'Ruled: keep the price.'); $escalated($v);
    $ok('(3) negative: a Tier V question is never closed by a CEO\'s ruling (R20: never in Jason\'s name)', $R::answerOf($pdo, $v) === null);
    $ruling($v, 'Jason\'s ruling', 'Jason (the Founder), as a Decision Brief through the CEO', 'Ruled: keep the price.'); $escalated($v);
    $ok('(3) negative: no task\'s agent text closes a Tier V question, even one naming Jason: only his Decision Brief answers it (CTO Build review, R20)', $R::answerOf($pdo, $v) === null);

    // CTO (Build re-review): the CEO's Tier V task sends the Decision Brief; done, it leaves the question open for Jason, and no second task is made
    $u = $mk('Tier V, the brief sent', 4); $sent = [];
    $S::apply($pdo, $u, 'escalate', ['reason' => 'a Founder ruling: the plan price'], 'the system');
    $R::watchdog($pdo); $au = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $u AND task LIKE 'Answer the escalation%'")->fetchAll(PDO::FETCH_ASSOC);
    $ok('(3) Tier V: the watchdog gives the CEO one "Answer the escalation" task (a Decision Brief to Jason)', count($au) === 1 && $au[0]['agent'] === 'CEO' && strpos($au[0]['task'], 'Decision Brief') !== false, $au);
    $S::taskDone($pdo, (int) $au[0]['id'], 'Decision Brief sent to Jason through the CEO.', 'CEO'); $R::watchdog($pdo);
    $ok('(3) negative (R20): the brief\'s task done leaves its question open (#2445: the ticket waits for him, Pending · Requester reply (Jason), CTO move 21892), and the watchdog adds no second task', (string) $tk($u)['status'] === 'Pending' && (string) $tk($u)['pending_kind'] === 'founder' && $S::questionOpen($pdo, $tk($u)) && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $u AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1, [$tk($u)['status'], $pdo->query("SELECT task, status FROM support_tasks WHERE ticket_id = $u")->fetchAll(PDO::FETCH_ASSOC)]);

    $g = $mk('The escalating task itself', 1); $sent = [];
    $own = $ruling($g, 'Plan the fix', 'Project Manager', 'Planned it; escalated a question to the higher tier.');   // done after it raised the escalation, but made before it
    $S::apply($pdo, $g, 'escalate', ['reason' => 'the plan needs a ruling'], 'the system');
    $ok('(3) negative: the task that raised the escalation is not its answer', $R::answerOf($pdo, $g) === null && (int) $own > 0);

    // CTO (Build review): identical words (the watchdog's template): an older task with the same words made before the question is still not its answer
    $w = $mk('Two tasks, the same words', 1); $sent = [];
    $same = 'Answer the escalation: read the ticket\'s open question and decide it';
    $first = $ruling($w, $same, 'Project Manager', 'Ruled on an earlier question.');
    $S::apply($pdo, $w, 'escalate', ['reason' => 'a second question'], 'the system');
    $keep = $sent; $second = $S::addTask($pdo, $w, $same, 'decide', 'Project Manager', 'test'); $sent = $keep;   // the new one, same words, not done
    $ok('(3) negative: an older ruling with the same words as the new task is not the answer (each task\'s own "Task added" line)', $R::answerOf($pdo, $w, $second) === null && $task($second)['status'] !== 'Done', [$first, $task($second)]);
    // the stopped-task path (a decide task that is not an escalation's): only a ruling made after that task stopped with its question
    $x = $mk('A stopped task\'s ruling', 1); $sent = [];
    $old2 = $ruling($x, 'An old ruling', 'Project Manager', 'Ruled on task #999 long ago.');
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), 'Verify', 'verify', 'Release & QA Engineering Lead', 'Queued')")->execute([$x]); $ts = (int) $pdo->lastInsertId();
    $pdo->prepare("UPDATE support_tasks SET next_step = REPLACE(next_step, '#999', '#$ts'), evidence = REPLACE(evidence, '#999', '#$ts') WHERE id = ?")->execute([$old2]);   // the old ruling names it, but came before it stopped
    $R::handOff($pdo, $task($ts), $tk($x), 'it stopped');
    $ok('(3) negative (stopped-task path): a ruling that names the stopped task but came before it stopped is not the answer', $R::answerOf($pdo, $x, 0, 'Rule on task #' . $ts, false) === null);
    $new2 = $ruling($x, 'Rule on task #' . $ts, 'Project Manager', 'Ruled on task #' . $ts . ': run it again.');
    $ok('(3) the stopped-task path: a ruling made after it stopped, naming it, is the answer', ($ans2 = $R::answerOf($pdo, $x, 0, 'Rule on task #' . $ts, false)) !== null && (int) $ans2['id'] === $new2);

    $f = $mk('Escalated, not answered'); $sent = [];
    $S::apply($pdo, $f, 'escalate', ['reason' => 'a question nobody answered'], 'the system');
    $R::watchdog($pdo); $af = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $f AND task LIKE 'Answer the escalation%'")->fetchAll(PDO::FETCH_ASSOC);
    $ok('(3) an open question nobody answered still gets its one "Answer the escalation" task, sent to the role at its tier', count($af) === 1 && $af[0]['agent'] === 'CEO' && $mine((int) $af[0]['id']) === 1, $af);
    $ok('(3) a decide task with no answer on the thread is not closed', $af && $af[0]['status'] !== 'Done');
} finally {
    if ($kept !== null) file_put_contents($pf, $kept);
}
echo $n . ' checks, ' . $fails . ' failed' . "\n";
exit($fails ? 1 : 0);
