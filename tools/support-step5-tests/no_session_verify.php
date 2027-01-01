<?php
// #2377 (queue move 20815, item 3): a ticket whose Done-when items code can read gets no session verify task. Ticket 2's task #191 (the
// playbook's Verifying step, sent to a session through support-task.yml) duplicated Verify by code and could not run the tests (support move
// 249). Checked here, on the real SupportQueue/SupportRun with MariaDB and GitHub stood in:
//  (a) a ticket entering Verifying with a Done-when: no playbook verify task, and this round's Verify by code is sent at once (once);
//  (b) a ticket entering Verifying with no Done-when keeps the playbook's verify task (code has nothing to read);
//  (c) the clock's catch-up (SupportQueue::deriveAll) sends the round's Verify for a Verifying ticket whose entry event was missed, once;
//  (d) a Verify that can't start runs once more from the catch-up, then stops with ONE question to the Project Manager and an alarm, said once;
//  (e) the Reply step that waits on the skipped verify step still loads in Verifying, and the ticket reaches Resolved only by Verify by code's
//      Go with a delivered reply (verify_pass refuses without one: never a dead end);
//  (f) the code's Go (or its readers' Go) comes back before the reply: once the reply is delivered, the round passes by code, with no button
//      and no second Verify (ADR manager, Planning round 2);
//  (g) a Verify whose run never reports (past its wait) is said, sent once more, then ONE question and the alarm (CTO, Build round 1).
//   MYSQL_TEST_DSN=… php tools/support-step5-tests/no_session_verify.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php no_session_verify.php <site root>/app\n"); exit(2); }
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

$sent = []; $down = false;
$R::$sender = function (string $ev, array $p) use (&$sent, &$down): string { if ($down && strpos((string) ($p['brief'] ?? ''), SupportRun::DECIDE_STOP_PREFIX) === false) return 'GitHub said 500.'; $sent[] = [$ev, $p]; return ''; };   // sm-stopped-question-runner: a stop task's decide task is sent (this test is about Verify's stop; what a decide task's own stop does is no_dead_ends.php §13's)
$R::$runnerState = fn (string $file): ?string => 'active';
$R::$replySender = fn ($p, $t, $title, $body, $thing) => ['pulse' => 'delivered', 'email' => 'held', 'detail' => 'quiet hours (test)'];   // #2393: the Reply step's runner drafts it at the Go; held here, so these cases deliver it by hand as before (the drafted reply's own cases: reply_step.php)
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$verifies = function (int $id) use (&$sent) { return count(array_filter($sent, fn ($s) => $s[0] === 'support-verify' && (int) ($s[1]['ticket'] ?? 0) === $id)); };   // by reference: an arrow fn would keep the empty list
$sessionVerify = fn (int $id) => array_values(array_filter($pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $id AND action = 'verify'")->fetchAll(PDO::FETCH_ASSOC), fn ($k) => strpos((string) $k['task'], 'Read Done-when item ') !== 0));
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
// a Request ticket in Resolving with its build and release done (as ticket 2 was), then every task done: the engine moves it to Verifying
$mk = function (string $subj, ?string $dw) use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please build it.', 'sender_uid' => 7, 'priority' => 2, 'tier' => 1], 'test');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'done', call_id = '' WHERE ticket_id = $id");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Package, release and byte check', 'release', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), 'release #837 live, byte-checked')")->execute([$id]);
    $pdo->prepare("UPDATE support_tickets SET status = 'Resolving', done_when = ? WHERE id = ?")->execute([$dw, $id]);
    return $id;   // no reply yet: the playbook's Reply step (request.v2, after request.v1) must still load in Verifying (ADR manager, #2377 round 1)
};
$toVerifying = function (int $id) use ($pdo, $S) { try { $S::apply($pdo, $id, 'all_tasks_done', ['reason' => 'Every task is done'], 'the system (test)'); } catch (RuntimeException $x) { return $x->getMessage(); } return ''; };
$DW = "/admin/config/directupload · #du-ticket shows the ticket number as text (tools/x/page.php: the ticket number is text)\n#du-claims row shows tag bad (tools/x/page.mjs: tag bad)";

try {
    // ---- (a) code reads the Done-when: no session verify task, the code's Verify at once ------------------------------------------------
    $a = $mk('Reads by code', $DW); $sent = [];
    $why = $toVerifying($a);
    $ok('(a) the ticket moves to Verifying', $why === '' && (string) $S::ticket($pdo, $a)['status'] === 'Verifying', [$why, $S::ticket($pdo, $a)['status']]);
    $ok('(a) no session verify task is made from the playbook (ticket 2\'s task #191)', $sessionVerify($a) === [], $sessionVerify($a));
    $ok('(a) no support-task call carries a verify', count(array_filter($sent , fn ($s) => $s[0] === 'support-task')) === 0, array_column($sent, 0));
    $ok('(a) this round\'s Verify by code is sent once, at entry', $verifies($a) === 1 && $lines($a, 'Verify sent by code (call sv-%') === 1, array_column($sent, 0));
    $R::nextSteps($pdo); $S::deriveAll($pdo); $S::verifyOnEntry($pdo, $a);
    $ok('(a) the catch-up and a second look send no second Verify while it is under way', $verifies($a) === 1);
    $ok('(a) codeVerifies: true with items, false with none', $S::codeVerifies($pdo, $S::ticket($pdo, $a)) && !$S::codeVerifies($pdo, ['id' => 0, 'done_when' => ''] + $S::ticket($pdo, $a)));

    // ---- (e) the Reply step still loads, and Resolved needs Verify by code's Go and a delivered reply --------------------------------
    $reply = array_values(array_filter($pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $a")->fetchAll(PDO::FETCH_ASSOC), fn ($k) => (string) $k['action'] === 'reply'));
    $ok('(e) the playbook\'s Reply task (it waits on the skipped verify step) is loaded in Verifying', count($reply) === 1 && (string) $reply[0]['task'] === 'Delivered reply to the requester', $reply);
    $items = [['item' => 'Done-when item 1', 'go' => true, 'evidence' => 'PASS the ticket number is text'], ['item' => 'Done-when item 2', 'go' => true, 'evidence' => 'PASS tag bad']];
    $refused = ''; try { $S::apply($pdo, $a, 'verify_pass', ['items' => $items, 'reason' => 'Verify by code: every item Go'], 'Verify by code (call sv-test)'); } catch (RuntimeException $x) { $refused = $x->getMessage(); }
    $ok('(e) without a delivered reply, Verify by code\'s Go is refused with its way forward, and the ticket stays in Verifying', strpos($refused, 'A reply must be delivered first') === 0 && (string) $S::ticket($pdo, $a)['status'] === 'Verifying', [$refused, $S::ticket($pdo, $a)['status']]);
    $ok('(e) phaseWhy names Verify by code as what moves it', strpos($S::phaseWhy($pdo, $S::ticket($pdo, $a)), 'Verify by code moves it') === 0);
    $S::line($pdo, $a, 'reply', 'Customer Support Specialists', 'Thanks: it is built and live.', '', '', '', 1, 'pulse');
    $pdo->prepare("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'reply delivered' WHERE id = ?")->execute([(int) $reply[0]['id']]);
    $refused = ''; try { $S::apply($pdo, $a, 'verify_pass', ['items' => $items, 'reason' => 'Verify by code: every item Go'], 'Verify by code (call sv-test)'); } catch (RuntimeException $x) { $refused = $x->getMessage(); }
    $ok('(e) with the reply delivered, Verify by code\'s Go moves it to Resolved', $refused === '' && (string) $S::ticket($pdo, $a)['status'] === 'Resolved', [$refused, $S::ticket($pdo, $a)['status']]);

    // ---- (f) the Go comes before the reply: the reply's delivery passes the round by code --------------------------------------------
    $moveN = 0;
    $back = function (int $id, string $call, array $vs) use ($pdo, $R, $DW, &$moveN) {   // what support_verify.py ticket --record writes, applied as the push's ping does
        $its = []; foreach (array_values($R::verifyItems($DW)) as $k => $it) $its[] = ['n' => $k + 1, 'item' => $it, 'verdict' => $vs[$k], 'evidence' => $vs[$k] === 'Go' ? 'PASS read by code' : 'not read (the test could not run)'];
        $moveN++; return $R::fromGit($pdo, json_encode(['moves' => [['n' => 9000 + $moveN, 'event' => 'verify_ticket', 'ticket' => $id, 'task' => 0, 'call' => $call, 'run' => 'https://github.com/x/actions/runs/1', 'items' => $its, 'evidence' => 'items', 'session' => 'support-live-read (workflow run 1)']]]));
    };
    $callOf = function (int $id) use (&$sent) { $c = ''; foreach ($sent as $x) if ($x[0] === 'support-verify' && (int) ($x[1]['ticket'] ?? 0) === $id) $c = (string) $x[1]['call']; return $c; };
    $deliver = function (int $id) use ($pdo, $S) {
        $S::line($pdo, $id, 'reply', 'Customer Support Specialists', 'Thanks: it is built and live.', '', '', '', 1, 'pulse');
        foreach ($pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $id AND action = 'reply' AND status <> 'Done'")->fetchAll(PDO::FETCH_COLUMN) as $k) $S::taskDone($pdo, (int) $k, 'reply delivered', 'Customer Support Specialists');   // the real event: the task's done derives the ticket
    };
    $f = $mk('Go before the reply', $DW); $sent = [];
    $toVerifying($f); $back($f, $callOf($f), ['Go', 'Go']);
    $ok('(f) every item Go before the reply is delivered: the ticket waits in Verifying (no Resolved without a reply)', (string) $S::ticket($pdo, $f)['status'] === 'Verifying', [$S::ticket($pdo, $f)['status'], $S::thread($pdo, $f)]);
    $deliver($f);   // the task's done event alone, no clock
    $ok('(f) once the reply is delivered, the round passes by code: Resolved, with no button and no second Verify', (string) $S::ticket($pdo, $f)['status'] === 'Resolved' && $verifies($f) === 1, [$S::ticket($pdo, $f)['status'], $verifies($f), array_slice($S::thread($pdo, $f), -4)]);
    $g = $mk('Read before the reply', $DW); $sent = [];
    $toVerifying($g); $back($g, $callOf($g), ['Go', 'Unread']);
    $rd = $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $g AND task LIKE 'Read Done-when item 2 %' ORDER BY id DESC LIMIT 1")->fetchColumn();
    if ($rd) { $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'read Go: tag bad shows' WHERE id = " . (int) $rd); $R::afterRead($pdo, (int) $rd); }
    $ok('(f) an Unread item read Go before the reply: the ticket still waits in Verifying', $rd && (string) $S::ticket($pdo, $g)['status'] === 'Verifying', [$rd, $S::ticket($pdo, $g)['status']]);
    $deliver($g);
    $ok('(f) and the reply\'s delivery passes it by code too, with no second Verify', (string) $S::ticket($pdo, $g)['status'] === 'Resolved' && $verifies($g) === 1, [$S::ticket($pdo, $g)['status'], $verifies($g), array_slice($S::thread($pdo, $g), -4)]);

    // ---- (g) a call that never reports: said, sent once more, then the question -----------------------------------------------------
    $age = function (int $id) use ($pdo) { $pdo->exec("UPDATE support_thread SET at = DATE_SUB(at, INTERVAL 3 HOUR) WHERE ticket_id = $id AND body LIKE 'Verify sent by %'"); };
    $gq = $mk('Lost call', $DW); $sent = [];
    $toVerifying($gq); $S::deriveAll($pdo, 'the clock');
    $ok('(g) while a Verify is under way (inside its wait), nothing more is sent', $verifies($gq) === 1 && $lines($gq, 'Verify returned no result%') === 0);
    $age($gq); $S::deriveAll($pdo, 'the clock');
    $ok('(g) past its wait with no result: it is said on the thread and sent once more', $lines($gq, 'Verify returned no result (call sv-%') === 1 && $verifies($gq) === 2, [$verifies($gq), array_slice($S::thread($pdo, $gq), -3)]);
    $age($gq); $S::deriveAll($pdo, 'the clock'); $S::deriveAll($pdo, 'the clock');
    $ok('(g) the second lost call stops it: no third Verify, one question to the Project Manager and the alarm', $verifies($gq) === 2 && $lines($gq, 'Question to the Project Manager: Verify by code could not start, or returned no result%') === 1
        && ControlAlarms::openOf($pdo, 'support:verify:' . $gq) !== null, [$verifies($gq), array_slice($S::thread($pdo, $gq), -3)]);

    // ---- (n) the race: Verify now after a stop, its Go arrives before any look in Verifying: Resolved, and the stop task ends with it ----
    $nq = $mk('Stop then Go', $DW); $sent = []; $down = true;
    $toVerifying($nq); $S::deriveAll($pdo, 'the clock'); $S::deriveAll($pdo, 'the clock'); $down = false;
    $S::line($pdo, $nq, 'reply', 'Customer Support Specialists', 'Thanks: it is built and live.', '', '', '', 1, 'pulse');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'reply delivered' WHERE ticket_id = $nq AND action = 'reply'");
    $R::verifyNow($pdo, $nq, 'Jason', 'the cause is fixed'); $back($nq, $callOf($nq), ['Go', 'Go']);
    $sn = $pdo->query("SELECT status, evidence FROM support_tasks WHERE ticket_id = $nq AND task LIKE 'Verify by code stopped:%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $ok('(n) a stop, Verify now, and its Go before any look: Resolved, and the stop task is done with the call that passed it', (string) $S::ticket($pdo, $nq)['status'] === 'Resolved' && ($sn['status'] ?? '') === 'Done' && strpos((string) ($sn['evidence'] ?? ''), 'Verify by code started again (call ' . $callOf($nq) . ')') === 0, [$S::ticket($pdo, $nq)['status'], $sn, $callOf($nq)]);

    // ---- (b) nothing for code to read: the playbook's verify task stays ---------------------------------------------------------------
    $b = $mk('Nothing to read', null); $sent = [];
    $toVerifying($b);
    $ok('(b) a ticket with no Done-when keeps the playbook\'s verify task, and no Verify by code is sent', (string) $S::ticket($pdo, $b)['status'] === 'Verifying' && count($sessionVerify($b)) >= 1 && $verifies($b) === 0, [$S::ticket($pdo, $b)['status'], $sessionVerify($b), array_column($sent, 0)]);

    // ---- (c) the entry event was missed: the catch-up sends it, once -----------------------------------------------------------------
    $c = $mk('Missed entry', $DW); $pdo->exec("UPDATE support_tickets SET status = 'Verifying' WHERE id = $c"); $sent = [];
    $S::deriveAll($pdo, 'the clock');
    $ok('(c) the clock\'s catch-up (deriveAll) sends a Verifying ticket\'s own round of Verify by code', $verifies($c) === 1, array_column($sent, 0));
    $S::deriveAll($pdo, 'the clock'); $R::nextSteps($pdo);
    $ok('(c) and only once', $verifies($c) === 1);

    // ---- (d) the stop rule: a Verify that can't start runs once more, then never again ------------------------------------------------
    $d = $mk('GitHub down', $DW); $sent = []; $down = true;
    $toVerifying($d);
    $first = $lines($d, 'Verify could not start (call sv-%');
    $S::deriveAll($pdo, 'the clock'); $S::deriveAll($pdo, 'the clock'); $S::deriveAll($pdo, 'the clock');
    $all = $lines($d, 'Verify could not start (call sv-%');
    $ok('(d) a Verify that can\'t start at entry is said on the thread, runs once more from the catch-up, then stops', $first === 1 && $all === 1 + SupportRun::RETRIES, [$first, $all]);
    $ok('(d) and still no session verify task is made in its place', $sessionVerify($d) === []);
    $q = $lines($d, 'Question to the Project Manager: Verify by code could not start%');
    $S::deriveAll($pdo, 'the clock');
    $ok('(d) it stops with one question to the Project Manager, said once, and its alarm on the Control board', $q === 1 && $lines($d, 'Question to the Project Manager: Verify by code could not start%') === 1
        && (int) $pdo->query("SELECT COUNT(*) FROM control_alarms WHERE akey = 'support:verify:$d'")->fetchColumn() >= 1, [$q, $pdo->query("SELECT akey FROM control_alarms")->fetchAll(PDO::FETCH_COLUMN)]);
    $down = false;
    $ok('(d) the stop is a ticket event on its own ticket: one task for the Project Manager there, and no new System ticket (0184 §5)',
        (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $d AND agent = 'Project Manager' AND task LIKE 'Verify by code stopped:%'")->fetchColumn() === 1
        && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE channel = 'System' AND subject LIKE 'Verify by code stopped%'")->fetchColumn() === 0,
        $pdo->query("SELECT ticket_id, task, agent, status FROM support_tasks WHERE task LIKE 'Verify by code stopped%'")->fetchAll(PDO::FETCH_ASSOC));
    $R::verifyNow($pdo, $d, 'Jason', 'the cause is fixed'); $S::deriveAll($pdo, 'the clock');
    $ok('(d) once a Verify starts again (Verify now), the stop alarm clears on the next look', ControlAlarms::openOf($pdo, 'support:verify:' . $d) === null && $verifies($d) >= 1, [ControlAlarms::openOf($pdo, 'support:verify:' . $d), $verifies($d)]);
    $stop = fn (int $id) => $pdo->query("SELECT status, evidence FROM support_tasks WHERE ticket_id = $id AND task LIKE 'Verify by code stopped:%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $ok('(d) and the stop task for the Project Manager is done by code, with the call that started (Release & QA, after #844)', ($stop($d)['status'] ?? '') === 'Done' && strpos((string) ($stop($d)['evidence'] ?? ''), 'Verify by code started again (call sv-') === 0, $stop($d));
    $back($d, $callOf($d), ['Go', 'No-go']);
    $ok('(d) a No-go after the stop: back to Resolving, and no stop task left open', (string) $S::ticket($pdo, $d)['status'] === 'Resolving' && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $d AND task LIKE 'Verify by code stopped:%' AND status NOT IN ('Done', 'Withdrawn')")->fetchColumn() === 0, $pdo->query("SELECT task, status FROM support_tasks WHERE ticket_id = $d")->fetchAll(PDO::FETCH_ASSOC));
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'fixed', call_id = '' WHERE ticket_id = $d AND status NOT IN ('Done', 'Withdrawn')");
    $again = $toVerifying($d);
    $ok('(d) and the next round starts: every task done moves it back into Verifying (the stop task never blocks it)', $again === '' && (string) $S::ticket($pdo, $d)['status'] === 'Verifying', [$again, $S::ticket($pdo, $d)['status']]);
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
}
if (!$fails) echo "PASS a ticket whose Done-when items code can read gets no session verify task\n";   // the Done-when's own words (#2377 item 3; Verify by code reads it)
echo $fails ? "$n checks, $fails failed\n" : "$n checks, 0 failed\n";
exit($fails ? 1 : 0);
