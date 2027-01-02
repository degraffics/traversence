<?php
// #2263, ticket 2's stall (2026-12-24; Jason: "unpause only one ticket to see if the system fixes it"): every ticket state has its next step queued
// by code. Move 240's Verify gave items 1-4, 7 and 9 Unread and left no task and no owner; move 243 changed the Done-when and nothing verified it
// again; the "Answer the escalation" call went to support-task.yml 33 seconds before it was enabled and no run started. Checked here:
//  (a) a Done-when change on a ticket past Building queues a Verify: sent at once in Resolving or Verifying; queued (said once) while the ticket
//      is Escalated, or a call is reading the old one, or the reader's workflow is off, and sent on the event that ends the wait;
//  (b) an Unread item becomes ONE task to the role that reads it as a person (#2162: the playbook's verify owner), never a silent wait; the
//      reader's Go for every Unread item finishes the round (Resolved); the next code round ends the tasks it settles;
//  (c) the stop rule: a reader's No-go runs once more, then ONE question to the Project Manager; a Verify that can't start runs once more, then
//      ONE question (and an alert); never a third start;
//  (d) a dispatch is never sent to a workflow that would start no run; the sweep sends it once the workflow is active;
//  (e) the watchdog's catch-up finds a state whose event was missed (as ticket 2's was, before this release), for allowed tickets only.
// Real SupportQueue/SupportRun on MariaDB; GitHub stood in.   MYSQL_TEST_DSN=… php next_step.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php next_step.php <site root copy>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 900)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);   // put back at the end
SupportQueue::reset(); $S::ensure($pdo);

$sent = []; $down = false; $state = 'active';
$R::$sender = function (string $ev, array $p) use (&$sent, &$down): string { if ($down) return 'GitHub said 500.'; $sent[] = [$ev, $p]; return ''; };
$R::$runnerState = function (string $file) use (&$state): ?string { return $state; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$verifies = function () use (&$sent) { return array_values(array_filter($sent, fn ($s) => $s[0] === 'support-verify')); };
$tasksSent = function () use (&$sent) { return array_values(array_filter($sent, fn ($s) => $s[0] === 'support-task' && strpos((string) ($s[1]['brief'] ?? ''), SupportRun::DECIDE_STOP_PREFIX) === false)); };   // sm-stopped-question-runner: a stopped task's decide task is its own run (no_dead_ends.php §13)
if (property_exists('SupportRun', 'capSeam')) SupportRun::$capSeam = 1000;   // those decide tasks' runs, never started here, would hold the six places: this test is about something else (run_cap.php is the cap's)
$tk = fn (int $id) => $S::ticket($pdo, $id);
$tasks = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $id ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$readers = fn (int $id) => array_values(array_filter($tasks($id), fn ($k) => strpos((string) $k['task'], 'Read Done-when item ') === 0));
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$moveN = 9000; $move = function (array $m) use ($pdo, &$moveN) { $m['n'] = ++$moveN; return SupportRun::fromGit($pdo, json_encode(['moves' => [$m]])); };
// a ticket of the Request playbook (its verify owner reads the Unread items), past Building: its tasks done and its release live
$mk = function (string $subj, string $status, string $dw) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please build it.', 'sender_uid' => 7, 'priority' => 2, 'tier' => 1], 'test');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'done', call_id = '' WHERE ticket_id = $id");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Package, release and byte check', 'release', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), 'release #837 live, byte-checked')")->execute([$id]);
    $pdo->prepare('UPDATE support_tickets SET status = ?, done_when = ? WHERE id = ?')->execute([$status, $dw, $id]);
    $S::line($pdo, $id, 'reply', 'Customer Support Specialists', 'Thanks: it is built and live.', '', '', '', 1, 'pulse');   // the reply the engine needs before Resolved, delivered
    return $id;
};
$back = function (int $id, string $call, array $verdicts) use ($move) {   // support_verify.py ticket's result move for the call
    $items = []; foreach ($verdicts as $k => [$item, $v, $ev]) $items[] = ['n' => $k + 1, 'item' => $item, 'verdict' => $v, 'evidence' => $ev];
    return $move(['event' => 'verify_ticket', 'ticket' => $id, 'task' => 0, 'call' => $call, 'run' => 'https://github.com/degraffics/traversence/actions/runs/77', 'items' => $items, 'evidence' => 'per item', 'session' => 'support-live-read (workflow run 77)', 'by' => 'the site']);
};
$lastCall = function () use (&$sent) { $v = array_values(array_filter($sent, fn ($s) => $s[0] === 'support-verify')); $l = end($v); return (string) ($l[1]['call'] ?? ''); };   // the newest Verify's call
$setDw = fn (int $id, string $dw, string $src = 'agent', string $who = 'session_x (as Project Manager)') => $R::applyActions($pdo, $id, [['type' => 'set_field', 'field' => 'done_when', 'value' => $dw, 'cite' => 'the plan', 'reason' => 'each check names its test line']], $who, $src);
$DW = "/admin/config/directupload · #du-ticket shows the ticket number as text (tools/x/page.php: the ticket number is text)\nThe page reads as the Founder · #du-pre lists 5 items\n#du-claims row shows tag bad (tools/x/page.mjs: tag bad)";

try {
    // ---- (b) Unread becomes one task per item, to the reader ---------------------------------------------------------------------------------
    $a = $mk('Ticket 2 replayed', 'Verifying', $DW); $sent = [];
    $R::verifyNow($pdo, $a, 'the site (ReleaseWatch)', 'its release went live'); $c1 = $lastCall();
    $back($a, $c1, [[ 'item one', 'Go', 'test passed'], ['The page reads as the Founder · #du-pre lists 5 items', 'Unread', 'it reads as the Founder; the live read signs in only as the test Executive'], ['#du-claims row shows tag bad', 'Unread', 'page.mjs: not run (playwright is not installed where the check runs)']]);
    $rd = $readers($a);
    $ok('(b) Unread: each Unread item is ONE task (action verify) to the playbook\'s verify owner, its words naming the item, the call and why it was Unread', count($rd) === 2 && $rd[0]['agent'] === 'Operations & Reconciliation Manager' && $rd[0]['action'] === 'verify'
        && strpos($rd[0]['task'], 'Read Done-when item 2 (Verify Unread, call ' . $c1 . '): The page reads as the Founder') === 0 && strpos($rd[0]['task'], 'Unread: it reads as the Founder') !== false && strpos($rd[1]['task'], 'Read Done-when item 3 (Verify Unread, call ' . $c1 . ')') === 0, $rd);
    $one = method_exists($R, 'placesHeld');   // sm-queue-six-tickets (#407 move 4747 §2.5): a ticket holding its place runs one paid task at a time, in id order
    if ($one) $ok('(b) Unread: the first reader\'s task is sent at once (the event, not a timer), the second waits for it on the ticket\'s place, and the status stays Verifying', count($tasksSent()) === 1 && $tasksSent()[0][1]['as'] === 'Operations & Reconciliation Manager' && (string) $tk($a)['status'] === 'Verifying' && (string) $rd[0]['call_id'] !== '' && (string) $rd[1]['call_id'] === '' && strpos((string) $rd[1]['next_step'], 'Queued: waits for its ticket\'s task #' . $rd[0]['id']) === 0, [$tasksSent(), $rd[1]]);
    else $ok('(b) Unread: the tasks are sent to the reader\'s session at once (the event, not a timer), and the status stays Verifying', count($tasksSent()) === 2 && $tasksSent()[0][1]['as'] === 'Operations & Reconciliation Manager' && (string) $tk($a)['status'] === 'Verifying' && (string) $rd[0]['call_id'] !== '', $tasksSent());
    $ok('(b) Unread: the applied line names the tasks and the next owner, never "the status stays" alone', $lines($a, '%1 Go, 0 No-go, 2 Unread; the status stays Verifying; code couldn\'t read item 2, 3: task #' . $rd[0]['id'] . ', #' . $rd[1]['id'] . ' to the Operations & Reconciliation Manager%Next: the Operations & Reconciliation Manager%') === 1);
    $R::watchdog($pdo); $R::unreadTasks($pdo, $a);
    $ok('(b) the catch-up and a second look make no second task for an item that has one', count($readers($a)) === 2);

    // a reader's Go for one item is not yet the round's; both are
    foreach ($one ? [$rd[0]] : $rd as $k) $move(['event' => 'started', 'task' => (int) $k['id'], 'ticket' => $a, 'call' => (string) $k['call_id'], 'run' => 'r', 'evidence' => 'started', 'session' => 'support-task (run 1)']);
    $move(['event' => 'result', 'task' => (int) $rd[0]['id'], 'ticket' => $a, 'outcome' => 'done', 'evidence' => 'Read as the Founder at 1280 and 390: #du-pre lists 5 items, each ok or a named missing', 'session' => 'session_r (as Operations & Reconciliation Manager)']);
    if ($one) {
        $r2 = $readers($a)[1];
        $ok('(b) one reader\'s Go of two: the ticket waits for the other (Verifying), and the first one\'s end sends the second on that event (R38)', (string) $tk($a)['status'] === 'Verifying' && $r2['status'] === 'Queued' && (string) $r2['call_id'] !== '' && count($tasksSent()) === 2 && $tasksSent()[1][1]['as'] === 'Operations & Reconciliation Manager', [$r2, $tasksSent()]);
        $move(['event' => 'started', 'task' => (int) $r2['id'], 'ticket' => $a, 'call' => (string) $r2['call_id'], 'run' => 'r', 'evidence' => 'started', 'session' => 'support-task (run 1)']);
    } else $ok('(b) one reader\'s Go of two: the ticket waits for the other (Verifying, its task still open)', (string) $tk($a)['status'] === 'Verifying' && $readers($a)[1]['status'] === 'Running');
    $move(['event' => 'result', 'task' => (int) $rd[1]['id'], 'ticket' => $a, 'outcome' => 'done', 'evidence' => 'page.mjs run with Chromium: PASS blocked: #du-claims row shows tag bad', 'session' => 'session_r (as Operations & Reconciliation Manager)']);
    $ok('(b) every Unread item read Go by its reader and the rest Go by code: Resolved, the readers\' evidence carried and said', (string) $tk($a)['status'] === 'Resolved' && $lines($a, 'Verify by code (call ' . $c1 . ') and its readers: every Done-when item is Go (the Unread ones by their reader);%Verifying → Resolved%') === 1, array_column($pdo->query("SELECT body FROM support_thread WHERE ticket_id = $a ORDER BY id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC), 'body'));

    // ---- (c) the stop rule: a reader's No-go runs once more, then one question ---------------------------------------------------------------
    $b = $mk('Reader cannot', 'Verifying', "A page\nThe vague item"); $sent = [];
    $R::verifyNow($pdo, $b, 'test'); $cb = $lastCall();
    $back($b, $cb, [['A page', 'Go', 'read'], ['The vague item', 'Unread', 'it names no page, ticket number or test the code can read']]);
    $rb = $readers($b)[0];
    $move(['event' => 'result', 'task' => (int) $rb['id'], 'ticket' => $b, 'outcome' => 'nogo', 'evidence' => 'the item names nothing a person can read either', 'session' => 'session_r (as Operations & Reconciliation Manager)']);
    $r1 = $R::task($pdo, (int) $rb['id']);
    $ok('(c) a reader\'s No-go: it runs once more (retry 1 of 1, a new call)', $r1['status'] === 'Queued' && (int) $r1['tries'] === 1 && count($tasksSent()) === 2, $r1);
    $move(['event' => 'result', 'task' => (int) $rb['id'], 'ticket' => $b, 'outcome' => 'nogo', 'evidence' => 'still nothing to read', 'session' => 'session_r (as Operations & Reconciliation Manager)']);
    $r2 = $R::task($pdo, (int) $rb['id']);
    $ok('(c) its second No-go: ONE question to the Project Manager, no new task, no third run', $r2['status'] === 'No-go' && strpos((string) $r2['next_step'], 'Question to Project Manager:') !== false && count($readers($b)) === 1 && count($tasksSent()) === 2 && (string) $tk($b)['status'] === 'Verifying', [$r2, count($tasksSent())]);

    // ---- (a) a Done-when change past Building queues a Verify ------------------------------------------------------------------------------
    $sent = [];
    $res = $setDw($b, "A page\nThe vague item (tools/x/page.php: the vague item is checked)");
    $ok('(a) a Done-when change in Verifying sends a Verify at once, with the new items, and says so', count($verifies()) === 1 && strpos((string) $verifies()[0][1]['items'], 'the vague item is checked') !== false && strpos((string) ($res[0]['verify'] ?? ''), 'Verify sent') === 0 && $lines($b, 'Verify sent by code (call ' . $lastCall() . ')%') === 1, $res);
    $c2 = $lastCall();
    $back($b, $c2, [['A page', 'Go', 'read'], ['The vague item (tools/x/page.php: the vague item is checked)', 'Go', 'test passed: PASS the vague item is checked']]);
    $ok('(a) its results decide: all Go → Resolved, and the round\'s open reader task (the No-go one) ends with the result', (string) $tk($b)['status'] === 'Resolved' && $R::task($pdo, (int) $rb['id'])['status'] === 'Done', [$tk($b)['status'], $R::task($pdo, (int) $rb['id'])]);

    // ticket 2's own path: a result move's set_field (move 243) on an Escalated ticket: queued, then sent when the higher tier acts
    $c = $mk('Escalated', 'Verifying', "One item\nTwo item"); $sent = [];
    $R::verifyNow($pdo, $c, 'test'); $cc = $lastCall();
    $back($c, $cc, [['One item', 'Go', 'read'], ['Two item', 'Unread', 'not read']]);
    $S::apply($pdo, $c, 'time_exceeded', ['reason' => '120 minutes in Verifying, 120 allowed'], 'the clock');   // as ticket 2: the clock escalated it
    $pm = $S::addTask($pdo, $c, 'Set the Done-when\'s test lines', 'task', 'Project Manager', 'test');
    $pdo->exec("UPDATE support_thread SET at = at - INTERVAL 5 MINUTE WHERE ticket_id = $c AND kind = 'status'");   // the escalation came minutes before the work
    $ok('(a) set up: the ticket is Escalated by the clock, the Project Manager\'s task open', (string) $tk($c)['status'] === 'Escalated', $tk($c)['status']);
    $sent = [];
    $move(['event' => 'result', 'task' => $pm, 'ticket' => $c, 'outcome' => 'done', 'evidence' => 'Done-when test lines updated', 'actions' => [['type' => 'set_field', 'field' => 'done_when', 'value' => "One item\nTwo item (tools/x/page.php: two item)", 'cite' => 'the plan']], 'session' => 'session_x (as Project Manager)']);
    $ok('(a) Escalated when the Done-when changed (move 243\'s case): the Verify was queued, said once, with what it waited for', $lines($c, 'Verify queued: the Done-when changed (line #%); it is sent when the ticket is back in Resolving or Verifying with its build done (it is Escalated now).') === 1);
    $ok('(a) the task done answers the time escalation (back to Verifying) and that move sends the queued Verify, with the new items', (string) $tk($c)['status'] === 'Verifying' && count($verifies()) === 1 && strpos((string) $verifies()[0][1]['items'], 'two item') !== false, [$tk($c)['status'], $verifies()]);
    $R::watchdog($pdo);
    $ok('(a) the catch-up then sends nothing more (one Verify for one change)', count($verifies()) === 1);
    $c3 = $lastCall();
    $back($c, $c3, [['One item', 'Go', 'read'], ['Two item (tools/x/page.php: two item)', 'Go', 'PASS two item']]);
    $ok('(a) and it decides the ticket: Resolved; the earlier round\'s reader task ended with it', (string) $tk($c)['status'] === 'Resolved' && !array_filter($readers($c), fn ($k) => !in_array($k['status'], ['Done', 'Withdrawn'], true)), [$tk($c)['status'], $readers($c)]);

    // a change while a call reads the old Done-when: queued; that call's results are kept as evidence only; the fresh Verify goes out
    $d = $mk('Changed mid-read', 'Verifying', 'Old item'); $sent = [];
    $R::verifyNow($pdo, $d, 'test'); $cd = $lastCall();
    $setDw($d, 'New item (tools/x/page.php: new item)');
    $ok('(a) a change while call ' . 'X reads: no second call at once; the thread says it waits for that call', count($verifies()) === 1 && $lines($d, 'Verify queued: the Done-when changed (line #%) while call ' . $cd . ' was reading the old one; it is sent when that call\'s results come.') === 1);
    $back($d, $cd, [['Old item', 'Go', 'read']]);
    $ok('(a) the old call\'s Go does not resolve the new Done-when; the fresh Verify is sent on its results', (string) $tk($d)['status'] === 'Verifying' && count($verifies()) === 2 && strpos((string) $verifies()[1][1]['items'], 'New item') !== false && $lines($d, '%the Done-when changed after this call was sent, so these results are kept as evidence only; Verify sent%') === 1);

    // not past Building: a Resolving ticket whose build is still open
    $e = $mk('Still building', 'Resolving', 'Item'); $sent = [];
    $R::verifyNow($pdo, $e, 'test'); $back($e, $lastCall(), [['Item', 'No-go', 'the page says nothing']]);
    $pdo->exec("UPDATE support_tickets SET status = 'Resolving' WHERE id = $e");
    $bt = $S::addTask($pdo, $e, 'Build the fix', 'build', 'Build & QA Sessions', 'test'); $sent = [];
    $setDw($e, 'Item (tools/x/page.php: item)');
    $ok('(a) Resolving with its build open: no Verify (it is not past Building); queued with its reason', $verifies() === [] && $lines($e, 'Verify queued:%it is Resolving now%') === 1);

    // ---- (c) a Verify that can't start: once more, then one question ----------------------------------------------------------------------
    $f = $mk('GitHub down', 'Verifying', 'Item A'); $sent = [];
    $R::verifyNow($pdo, $f, 'test'); $back($f, $lastCall(), [['Item A', 'Unread', 'not read']]);
    $down = true;
    $setDw($f, 'Item A (tools/x/page.php: a)');
    $R::watchdog($pdo); $R::watchdog($pdo); $R::watchdog($pdo);
    $ok('(c) a Verify refused by GitHub is tried once more by the catch-up, then stops: ' . (1 + SupportRun::RETRIES) . ' starts, never a third', $lines($f, 'Verify could not start (call %') === 1 + SupportRun::RETRIES, $lines($f, 'Verify could not start (call %'));
    $ok('(c) then ONE question to the Project Manager, said once, with an alert on the ticket', $lines($f, 'Question to the Project Manager: Verify by code could not start 2 times%') === 1 && $lines($f, 'Alert: verify after line #%') === 1);
    $down = false;

    // ---- (d) never a dispatch to a workflow that would start no run ------------------------------------------------------------------------
    $g = $mk('Runner off', 'Resolving', 'Item'); $state = 'disabled_manually'; $sent = [];
    $tg = $S::addTask($pdo, $g, 'Answer the escalation: read the ticket\'s open question', 'task', 'Project Manager', 'the system');
    $t = $R::task($pdo, $tg);
    // #2379 (Done-when 1: never Queued with no runner): a workflow off is raised at once, "no runner for <role>" with its owner; it runs once the workflow is on
    $ok('(d) support-task.yml disabled: no dispatch; the task is raised at once (No-go: no runner for its role, owner the session manager), never left Queued', $tasksSent() === [] && $t['status'] === 'No-go' && (string) $t['call_id'] === '' && strpos((string) $t['next_step'], 'support-task.yml is disabled manually on GitHub') !== false && strpos((string) $t['next_step'], 'no runner for Project Manager') !== false && strpos((string) $t['next_step'], 'Question to session manager') !== false && (int) $t['tries'] === 0, $t);
    $R::sweep($pdo); $R::sweep($pdo);
    $ok('(d) the sweep while it is off sends nothing and says it once', $tasksSent() === [] && $lines($g, 'No-go: no runner for Project Manager: (it runs once its workflow is active: support-task.yml) support-task.yml is disabled manually%') === 1);
    $state = 'active'; $R::sweep($pdo);
    $ok('(d) once the workflow is active the sweep sends it (no try spent)', count(array_filter($tasksSent(), fn ($x) => (int) $x[1]['task'] === $tg)) === 1 && (string) $R::task($pdo, $tg)['call_id'] !== '' && (int) $R::task($pdo, $tg)['tries'] === 0, $R::task($pdo, $tg));
    $state = 'disabled_manually'; $sent = [];
    $err = ''; try { $R::verifyNow($pdo, $g, 'test'); } catch (RuntimeException $x) { $err = $x->getMessage(); }
    $ok('(d) Verify now refuses while support-live-read.yml is off, in plain words, and sends nothing', $verifies() === [] && strpos($err, 'Verify could not start: support-live-read.yml is disabled manually on GitHub') === 0, $err);
    $state = 'active';

    // ---- (e) the catch-up for a change made before this release, for allowed tickets only ---------------------------------------------------
    $h = $mk('Changed before the release', 'Verifying', 'Item H'); $i = $mk('Held by the pause', 'Verifying', 'Item I'); $sent = [];
    foreach ([$h, $i] as $x) { $R::verifyNow($pdo, $x, 'test'); $back($x, $lastCall(), [['Item H', 'Unread', 'not read']]); }
    $pdo->exec("UPDATE support_tasks SET status = 'Withdrawn' WHERE task LIKE 'Read Done-when item %' AND ticket_id IN ($h, $i)");
    foreach ([$h, $i] as $x) { $pdo->prepare('UPDATE support_tickets SET done_when = ? WHERE id = ?')->execute(['Item (tools/x/page.php: item)', $x]); $S::line($pdo, $x, 'action', 'session_x', 'Applied (agent, session_x (as Project Manager)): set_field: set done_when: Item (tools/x/page.php: item) (was: Item)'); }
    file_put_contents($pf, json_encode(['why' => 'test: only one ticket runs', 'allow' => [$h]])); $sent = [];
    $R::sweep($pdo);
    $ok('(e) the watchdog finds the Done-when changed after the last Verify and sends it, for the allowed ticket only', count($verifies()) === 1 && (int) $verifies()[0][1]['ticket'] === $h, array_map(fn ($v) => $v[1]['ticket'], $verifies()));
    @unlink($pf);
    $j = $mk('Unread before the release', 'Verifying', "Item J\nItem K"); $sent = [];
    $R::verifyNow($pdo, $j, 'test'); $cj = $lastCall();
    $S::line($pdo, $j, 'action', 'support-live-read (workflow run 5)', 'Verify item 1 of 2 (call ' . $cj . '): Go: Item J · Evidence: read');
    $S::line($pdo, $j, 'action', 'support-live-read (workflow run 5)', 'Verify item 2 of 2 (call ' . $cj . '): Unread: Item K · Evidence: not read');
    $S::line($pdo, $j, 'action', 'support-live-read (workflow run 5)', 'Verify by code (call ' . $cj . '): 1 Go, 0 No-go, 1 Unread; the status stays Verifying; couldn\'t check item 2.');
    $R::watchdog($pdo);
    $ok('(e) an Unread round applied before this release (no task, no owner) gets its reader task from the catch-up', count($readers($j)) === 1 && strpos($readers($j)[0]['task'], 'Read Done-when item 2 (Verify Unread, call ' . $cj . '): Item K') === 0, $readers($j));
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
}
echo $fails ? "$n checks, $fails failed\n" : "$n checks, 0 failed\n";
exit($fails ? 1 : 0);
