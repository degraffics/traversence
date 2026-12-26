<?php
// #2263 Release A1 (Jason, 2026-12-23 ~16:50 UTC; decisions/0184 §5's note): the task contract. A runner gets the whole packet; it returns
// {task, outcome, evidence, actions}; people, code and agents send the same typed actions through ONE applier (SupportRun::applyActions), each
// applied or refused with a thread line; a move is never lost in silence. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php task_contract.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 600)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms', 'control_gauge_tasks'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("CREATE TABLE control_gauge_tasks (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, done_when TEXT NULL)");
SupportQueue::reset(); $S = 'SupportQueue'; $R = 'SupportRun';
// #2379: the live site is paused (ticket 2 only runs), and send.py runs this on a copy of it: the copy's pause is set aside for the test and put back after
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);
register_shutdown_function(function () use ($pf, $kept) { if ($kept !== null) file_put_contents($pf, $kept); });
$calls = []; $R::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
$R::$docsReader = fn (string $p) => $p === 'handoffs/plan-x.md' ? "# Plan X\nChange app/lib/Nothing.php" : null;
$R::$replySender = fn (PDO $p, array $t, string $title, string $body, string $thing) => ['pulse' => 'delivered', 'email' => 'sent', 'detail' => 'System email (test)'];
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$mk = function (string $subj, string $req = 'Please look.') use ($S, $pdo) { $id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => $req, 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test'); if (method_exists('SupportQueue', 'access')) $pdo->exec('UPDATE support_tickets SET visibility = \'staff\' WHERE id = ' . (int) $id); return $id; };   // #2525: a member's ticket is restricted from its first save; this test reads the runners, so it is opened to staff (as the PM would)
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$move = function (array $m) use ($pdo) { static $k = 5000; if (!array_key_exists('n', $m)) $m['n'] = ++$k; return SupportRun::fromGit($pdo, json_encode(['moves' => [$m]])); };
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");

// ---- (a) the packet: a session task's packet holds its ticket's thread and the files it names ----------------------------------------------
$a = $mk('Packet', "The support page drops a line.\n\nDone when: the page shows every line");
$S::line($pdo, $a, 'action', 'Jason', 'Ruling (Jason): keep the page as it is; see handoffs/plan-x.md and app/lib/SupportQueue.php');
$calls = []; $ta = $S::addTask($pdo, $a, 'Plan the fix in app/lib/SupportRun.php', 'plan', 'Project Manager', 'test');
$p = $R::packet($pdo, $task($ta));
$ok('(a) the packet holds the ticket: request, current Done-when, tier, priority', $p['ok'] && strpos($p['ticket']['request'], 'drops a line') !== false && $p['ticket']['done_when'] === 'the page shows every line' && $p['ticket']['tier'] === 2 && $p['ticket']['priority'] === 3, $p['ticket'] ?? $p);
$ok('(a) the packet holds the full thread (every line) and the ruling', count($p['ticket']['thread']) === (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $a")->fetchColumn() && count($p['ticket']['rulings']) >= 1, [count($p['ticket']['thread']), $p['ticket']['rulings']]);
$ok('(a) the packet holds the files it names: the site\'s from the site, the docs repo\'s from the repo', isset($p['files']['app/lib/SupportRun.php'], $p['files']['handoffs/plan-x.md']) && strpos($p['files']['app/lib/SupportRun.php'], 'final class SupportRun') !== false, array_keys($p['files']));
$ok('(a) the step: action, owner, inputs, output form, size, time allowed, completion test', $p['step']['action'] === 'plan' && $p['step']['owner'] === 'Project Manager' && $p['step']['inputs'] && $p['step']['output'] !== '' && $p['step']['size'] === '20 turns' && $p['step']['minutes'] === 20 && $p['step']['test'] !== '', $p['step']);
$sent = array_values(array_filter($calls, fn ($c) => (int) $c['task'] === $ta));
// #2379 (queue move 20906): the packet goes by reference (GitHub refused task #200's inline packet, 422 too large): the run fetches it by its call
$pj = $sent ? json_decode((string) (SupportRun::packetFor($pdo, $ta, (string) $sent[0]['call'])[0] ?? ''), true) : null;
$ok('(a) the session call names its packet by reference (support-task.yml fetches it into support-packet.json) and the brief names the return contract', $pj && ($sent[0]['packet'] ?? '') === SupportRun::PACKET_REF && isset($pj['files']['app/lib/SupportRun.php']) && count($pj['ticket']['thread']) >= 3 && strpos($sent[0]['brief'], 'support_move.py result ' . $ta) !== false && AuditClock::payloadWhy($sent[0]) === '', $sent ? array_keys($sent[0]) : $calls);
$ok('(a) the call has at most 10 keys (GitHub\'s client_payload limit)', $sent && count($sent[0]) <= 10, $sent ? array_keys($sent[0]) : null);
// a missing input refuses the start with its reason, never a blind run
$b = $mk('Verify with no Done-when'); $calls = [];
$tb = $S::addTask($pdo, $b, 'Verify it', 'verify', 'Verifier', 'test');
$ok('(a) a missing input refuses the start with its reason; nothing is sent', !array_filter($calls, fn ($c) => (int) $c['task'] === $tb) && $task($tb)['status'] === 'No-go' && strpos((string) $task($tb)['next_step'], 'the start was refused: its packet lacks the Done-when') !== false, [$task($tb), $calls]);
// the Work ticket's current Done-when (item 7)
$pdo->exec("INSERT INTO control_gauge_tasks (id, done_when) VALUES (77, 'the current Done-when, edited after intake')");
$c = $mk('From Work', "Old words\n\nDone when: the original words"); $pdo->exec("UPDATE support_tickets SET legacy_task_id = 77 WHERE id = $c");
$ok('(7) with no Done-when of its own, the packet takes the Work ticket\'s current one, not the request\'s', $R::doneWhenOf($pdo, $S::ticket($pdo, $c))[0] === 'the current Done-when, edited after intake');
SupportIntake::takeDoneWhen($pdo, $c, ['id' => 77, 'done_when' => 'the current Done-when, edited after intake'], 'Intake (work_queue)');
$ok('(7) intake keeps the Work ticket\'s current Done-when on the ticket, with a thread line', (string) $S::ticket($pdo, $c)['done_when'] === 'the current Done-when, edited after intake' && $lines($c, 'Done-when taken from Work-queue ticket #77%') === 1);
SupportIntake::takeDoneWhen($pdo, $c, ['id' => 77, 'done_when' => 'the current Done-when, edited after intake'], 'Intake (work_queue)');
$ok('(7) seen again unchanged: no second line', $lines($c, 'Done-when %from Work-queue ticket #77%') === 1);

// ---- (b) each action type is applied or refused, with a thread line ----------------------------------------------------------------------
$d = $mk('Actions'); $SQ = $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $d")->fetchColumn();
$t1 = $S::addTask($pdo, $d, 'One', 'task', 'Support agent', 'test'); $t2 = $S::addTask($pdo, $d, 'Two', 'task', 'Support agent', 'test'); $t3 = $S::addTask($pdo, $d, 'Ask', 'task', 'Support agent', 'test');
$pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '' WHERE ticket_id = $d");   // held at Queued: this part reads the applier, not the runners
$good = [
    ['type' => 'move', 'event' => 'picked_up', 'reason' => 'the owner took it', 'owner' => 'Project Manager'],
    ['type' => 'set_field', 'field' => 'done_when', 'value' => 'every line shows', 'cite' => 'Jason, 2026-12-23'],
    ['type' => 'set_field', 'field' => 'tier', 'value' => 3, 'cite' => 'CEO ruling, task #97'],
    ['type' => 'ruling', 'text' => 'Go on as asked', 'cite' => '0184 §5'],
    ['type' => 'task_add', 'task' => 'Three', 'action' => 'task', 'agent' => 'Support agent'],
    ['type' => 'task_withdraw', 'task_id' => $t2, 'reason' => 'not needed: one covers it'],
    ['type' => 'task_done', 'task_id' => $t1, 'evidence' => 'read the page: every line shows'],
    ['type' => 'reply', 'body' => 'We fixed the page.'],
    ['type' => 'release', 'zip' => 'fix-x.zip'],
    ['type' => 'question', 'task_id' => $t3, 'to' => 'Project Manager', 'question' => 'Which page is meant?'],   // #2263 A2
];
$bad = [
    ['type' => 'set_field', 'field' => 'done_when', 'value' => 'no cite'],
    ['type' => 'set_field', 'field' => 'status', 'value' => 'Closed', 'cite' => 'x'],
    ['type' => 'ruling', 'text' => ''],
    ['type' => 'task_add', 'task' => '  '],
    ['type' => 'task_withdraw', 'task_id' => $t1, 'reason' => 'it is done already'],
    ['type' => 'task_done', 'task_id' => $t1, 'evidence' => ''],
    ['type' => 'move', 'event' => 'confirmed', 'reason' => 'not a move from here'],
    ['type' => 'reply', 'body' => ''],
    ['type' => 'release', 'zip' => 'not a zip'],
    ['type' => 'delete_ticket'],
    ['type' => 'question', 'task_id' => $t1, 'question' => 'no owner named'],
];
$pdo->exec("UPDATE support_tickets SET status = 'Incoming' WHERE id = $d");
$before = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $d AND (body LIKE 'Applied (agent, the Project Manager)%' OR body LIKE 'Refused (agent, the Project Manager)%')")->fetchColumn();   // the actions' own lines (#2263 A2: a sent task no longer picks the ticket up, so the move here pulls the playbook, whose code-done step says its own line)
$rg = $R::applyActions($pdo, $d, $good, 'the Project Manager', 'agent');
$miss = array_values(array_filter($rg, fn ($r) => !$r['ok']));
$types = array_values(array_unique(array_column($rg, 'type'))); sort($types); $want = array_values(array_diff(SupportRun::ACTION_TYPES, ['undo', 'verify'])); sort($want);   // undo (#2263 B1) reverses a line: b1_actions.php tests it; verify (#2263 B2) is code's read only: b2_verify.php tests it
$ok('(b) each of the nine action types is applied (question: #2263 A2)', !$miss && count($rg) === 10 && $types === $want, $miss ?: array_column($rg, 'type'));
$ok('(b) question: the task is No-go with its one question, and no task is made', $task($t3)['status'] === 'No-go' && strpos((string) $task($t3)['next_step'], 'Question to Project Manager: Which page is meant?') === 0 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE task LIKE 'Resolve task #$t3:%'")->fetchColumn() === 0, $task($t3));
$k = $S::ticket($pdo, $d);
$ok('(b) set_field set the Done-when and the tier, each with its cite', (string) $k['done_when'] === 'every line shows' && (int) $k['tier'] === 3 && $lines($d, 'Applied (agent, the Project Manager): set_field: set done_when: every line shows (was: none set on the ticket) (cite: Jason, 2026-12-23)') === 1);
$ok('(b) task_withdraw: Withdrawn with its reason; task_done: Done; task_add: a new task', $task($t2)['status'] === 'Withdrawn' && $task($t1)['status'] === 'Done' && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $d AND task = 'Three'")->fetchColumn() === 1);
$ok('(b) move went through the engine; reply was delivered; release named its zip', (string) $k['status'] === 'Diagnosing' && $S::hasDeliveredReply($pdo, $d) && $lines($d, 'Applied (%): release: fix-x.zip sent%') === 1, $k['status']);
$rb = $R::applyActions($pdo, $d, $bad, 'the Project Manager', 'agent');
$ok('(b) each bad action is refused, none applied', count($rb) === count($bad) && !array_filter($rb, fn ($r) => $r['ok']), array_column($rb, 'line'));
$after = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $d AND (body LIKE 'Applied (agent, the Project Manager)%' OR body LIKE 'Refused (agent, the Project Manager)%')")->fetchColumn();   // the actions' own lines (#2263 A2: a sent task no longer picks the ticket up, so the move here pulls the playbook, whose code-done step says its own line)
$ok('(b) a thread line for every action, applied or refused', $after - $before === count($good) + count($bad), [$before, $after]);
$ok('(b) a refusal says why', $lines($d, 'Refused (agent, the Project Manager): set_field: a field is set with its cite%') === 1 && $lines($d, 'Refused (%): delete_ticket: not an action this applier takes%') === 1);
$ok('(b) a Withdrawn task holds nothing: counts leave it out', $S::taskCounts($pdo, $d)[0] === (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $d AND status <> 'Withdrawn' AND task NOT LIKE 'Resolve task #%'")->fetchColumn() && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $d AND status = 'Withdrawn'")->fetchColumn() === 1, $S::taskCounts($pdo, $d));
$x = $R::applyActions($pdo, 999999, [['type' => 'ruling', 'text' => 'x y z']], 'a', 'agent');
$ok('(b) no ticket: refused, said in the result', !$x[0]['ok'] && strpos($x[0]['line'], 'no ticket') !== false);

// ---- the return contract and the moves: old forms work, nothing is lost in silence ---------------------------------------------------------
$e = $mk('Results'); $te = $S::addTask($pdo, $e, 'Do one', 'task', 'Support agent', 'test'); $tf = $S::addTask($pdo, $e, 'Do two', 'task', 'Support agent', 'test');
$tg = $S::addTask($pdo, $e, 'Do three', 'task', 'Support agent', 'test');
$out = $move(['task' => $te, 'ticket' => $e, 'event' => 'result', 'outcome' => 'done', 'evidence' => 'checked the page', 'session' => 'st-e',
    'actions' => [['type' => 'ruling', 'text' => 'the page is right', 'cite' => '0184 §5'], ['type' => 'task_add', 'task' => 'Follow up', 'agent' => 'Support agent']]]);
$ok('result done: its actions applied, the task Done', $task($te)['status'] === 'Done' && $lines($e, 'Applied (agent, st-e): ruling: the page is right%') === 1 && $lines($e, 'Applied (agent, st-e): task_add: Follow up%') === 1, [$out, $task($te)]);
$out = $move(['task' => $tf, 'ticket' => $e, 'event' => 'result', 'outcome' => 'question', 'evidence' => 'the request names two pages', 'to' => 'Project Manager', 'question' => 'Which page is meant?', 'session' => 'st-f']);
$q1 = $pdo->query("SELECT * FROM support_tasks WHERE task LIKE 'Resolve task #$tf:%'")->fetchAll(PDO::FETCH_ASSOC);
$ok('result question: the task stops with ONE question to its named owner, through the applier, and no task is made (#2263 A2)', $task($tf)['status'] === 'No-go' && strpos((string) $task($tf)['next_step'], 'Question to Project Manager: Which page is meant?') === 0 && count($q1) === 0 && $lines($e, 'Applied (agent, st-f): question: task #' . $tf . ' stops: Question to Project Manager: Which page is meant?%') === 1, [$out, $task($tf), $q1]);
$out = $move(['task' => $tg, 'ticket' => $e, 'event' => 'result', 'outcome' => 'maybe', 'evidence' => 'x', 'session' => 'st-g']);
$ok('a malformed result is refused, and an alert is on its ticket', strpos($out[0], 'refused: the outcome is done, nogo or question') !== false && $lines($e, 'Alert: support move % (task #' . $tg . ') was not applied%') === 1, $out);
$th = $S::addTask($pdo, $e, 'Do four', 'task', 'Support agent', 'test');
$out = $move(['task' => $th, 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'the old form still works', 'session' => 'st-h']);
$ok('(f) the old task_done form is applied through the one applier', $task($th)['status'] === 'Done' && strpos($out[0], 'applied: task #' . $th . ' Done') !== false && $lines($e, 'Applied (agent, st-h): task_done: task #' . $th . ' Done') === 1, $out);
$out = $move(['task' => $th, 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'again', 'session' => 'st-h2']);
$ok('a task_done that changes nothing (already done) is refused with an alert, never counted as applied', strpos($out[0], 'refused:') !== false && $lines($e, 'Alert: support move % (task #' . $th . ') was not applied%') === 1, $out);
$ti = $S::addTask($pdo, $e, 'Do five', 'task', 'Support agent', 'test');
$out = $move(['task' => $ti, 'ticket' => $e, 'event' => 'cannot', 'why' => 'it needs the live site, which this run cannot read', 'session' => 'st-i']);
$ok('(f) the old cannot form is applied: the stop rule runs it once more (#2263 A2)', $task($ti)['status'] === 'Queued' && (int) $task($ti)['tries'] === 1 && strpos($out[0], 'applied:') !== false && $lines($e, 'Retry 1 of 1: task #' . $ti . ' runs once more%') === 1, $out);
$out = $move(['task' => $ti, 'ticket' => $e, 'event' => 'cannot', 'why' => 'it still needs the live site', 'session' => 'st-i2']);
$ok('(f) a second cannot stops it with its why and one question', $task($ti)['status'] === 'No-go' && strpos((string) $task($ti)['next_step'], 'No-go: st-i2 could not do it: it still needs the live site') === 0 && strpos((string) $task($ti)['next_step'], ' · Question to Project Manager: ') !== false, [$out, $task($ti)]);
$tj = $S::addTask($pdo, $e, 'Do six', 'task', 'Support agent', 'test');
$out = SupportRun::fromGit($pdo, json_encode(['moves' => [['task' => $tj, 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'no n', 'session' => 'st-j']]]));
$ok('a move with no n is an alert on its ticket (never dropped in silence)', $lines($e, 'Alert: support move (task #' . $tj . ', no n) was not applied%') === 1);
SupportRun::fromGit($pdo, json_encode(['moves' => [['task' => $tj, 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'no n', 'session' => 'st-j']]]));
$ok('the alert is raised once, not on every ping', $lines($e, 'Alert: support move (task #' . $tj . ', no n)%') === 1);
$tk = $S::addTask($pdo, $e, 'Do seven', 'task', 'Support agent', 'test');
$out = SupportRun::fromGit($pdo, json_encode(['moves' => [['n' => 9001, 'task' => $tj, 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'first', 'session' => 'st-j'], ['n' => 9001, 'task' => $tk, 'ticket' => $e, 'event' => 'task_done', 'evidence' => 'second, same n', 'session' => 'st-k']]]));
$ok('two moves with one n: the second is an alert on its ticket (move 9\'s kind of loss)', $task($tj)['status'] === 'Done' && $task($tk)['status'] !== 'Done' && $lines($e, 'Alert: support move 9001 (task #' . $tk . ')%') === 1, [$out, $task($tk)]);

// ---- support-task.yml writes the packet for the session; support_move.py writes the result -----------------------------------------------
$repo = dirname(__DIR__, 2);
$yml = (string) @file_get_contents($repo . '/.github/workflows/support-task.yml');
$ok('support-task.yml writes the call\'s packet to support-packet.json before the session runs', strpos($yml, 'support-packet.json') !== false && strpos($yml, 'client_payload.packet') !== false && strpos($yml, 'api/support-packet.php') !== false && strpos($yml, 'support-packet.json') < strpos($yml, 'claude-code-action'));
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
