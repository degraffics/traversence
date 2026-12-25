<?php
// #2393 (queue move 21328): the Reply step never blocks Resolved silently. Ticket 2 (TRV-20261218-00002) sat in Verifying with every Verify 5 of 5
// Go (support moves 283-300) while its Reply task ("Delivered reply to the requester") stopped No-go each round ("no reply text is written yet"):
// its question escalated the ticket, the Project Manager's answer brought it back to Verifying, and a fresh Verify ran about every 20 minutes.
// Checked here, on the real SupportQueue/SupportRun with MariaDB, GitHub and the mail stood in:
//  (a) THE SCENARIO: a ticket in Verifying whose Reply task waits (Queued, "waiting for", never a No-go or a question) gets an all-Go Verify:
//      that one result drafts the reply from the ticket's request, Done-when and the Go's evidence, delivers it, and moves it to Resolved;
//  (b) a ticket with no requester account (Founder, as ticket 2): the reply is recorded on the thread instead (said so, never sent), and Resolved;
//  (c) an earlier round's all-Go Verify stands when the ticket comes back to Verifying (an escalation in between, same Done-when, no rework):
//      no Verify is sent again, the catch-up sends none, a held reply is never sent twice, and the clock's retry of it moves it to Resolved;
//      (c2) a direct verifyOnEntry (its lock re-entered through the reply's finish) drafts and resolves it once;
//  (d) a Done-when changed since, a rework (Resolving) since, or a release Live on the ticket since: the earlier Go no longer stands, and the
//      round's Verify is sent;
//  (e) a reply whose items name admin paths: the requester's copy says the count, never the paths (privacy), and the thread keeps every item;
//  (f) a send that fails: escalated (0184 §5), its task stops at once with one question (no resend to the same address), never re-sent by the clock (Tier V too);
//      a reply privacy refuses before sending: nothing sent, its task stops with its question; never Resolved, never a second Verify;
//  (g) outside Verifying, a reply task with no text still stops with its one question (a Question's answer is a person's to write).
//   php tools/support-step5-tests/reply_step.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php reply_step.php <site root>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 900)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'm@example.com', 'Maria')");
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf); register_shutdown_function(function () use ($pf, $kept) { if ($kept !== null && !is_file($pf)) file_put_contents($pf, $kept); });   // put back even if the test dies (a fatal on an older copy)   // put back at the end
SupportQueue::reset(); $S::ensure($pdo);
$pdo->exec('DROP TABLE IF EXISTS site_releases'); $pdo->exec('CREATE TABLE site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT \'\', state VARCHAR(20) NOT NULL DEFAULT \'planned\', live_at DATETIME NULL)');   // the deliveries (releases and direct uploads) a standing Go reads

$sent = []; $mail = []; $mailAs = 'sent';
$R::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };
$R::$runnerState = fn (string $file): ?string => 'active';
$R::$replySender = function ($p, $t, $title, $body, $thing) use (&$mail, &$mailAs) { $mail[] = ['ticket' => (int) $t['id'], 'title' => $title, 'body' => $body]; return $mailAs === 'failed' ? ['pulse' => '', 'email' => 'failed', 'detail' => 'the mail server refused it (test)'] : ['pulse' => 'delivered', 'email' => $mailAs, 'detail' => $mailAs === 'held' ? 'quiet hours (test)' : '', 'mid' => 500 + count($mail)]; };
$emails = []; $emailAs = 'sent';
$R::$emailSender = function ($p, $t, $title, $body, $thing) use (&$emails, &$emailAs) { $emails[] = ['ticket' => (int) $t['id'], 'body' => $body]; return $emailAs === 'failed' ? ['email' => 'failed', 'detail' => 'the mail server refused it (test)'] : ['email' => 'sent', 'detail' => '']; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$verifies = function (int $id) use (&$sent) { return count(array_filter($sent, fn ($s) => $s[0] === 'support-verify' && (int) ($s[1]['ticket'] ?? 0) === $id)); };
$callOf = function (int $id) use (&$sent) { $c = ''; foreach ($sent as $x) if ($x[0] === 'support-verify' && (int) ($x[1]['ticket'] ?? 0) === $id) $c = (string) $x[1]['call']; return $c; };
$lines = fn (int $k, string $like) => (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . $k . ' AND body LIKE ' . $pdo->quote($like))->fetchColumn();
$st = fn (int $id) => (string) $S::ticket($pdo, $id)['status'];
$replyTask = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $id AND action = 'reply' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$mailFor = function (int $id) use (&$mail) { return count(array_filter($mail, fn ($m) => $m['ticket'] === $id)); };
$replies = fn (int $id) => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $id AND kind = 'reply' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$DW = "/admin/config/directupload · #du-ticket shows the ticket number as text (tools/x/page.php: the ticket number is text)\n#du-claims row shows tag bad (tools/x/page.mjs: tag bad)";
$mk = function (string $subj, ?string $dw, int $uid = 7, string $channel = 'Customer') use ($pdo, $S) {
    $id = $S::open($pdo, ['channel' => $channel, 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please build it.', 'sender_uid' => $uid, 'priority' => 2, 'tier' => 1], 'test');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'done', call_id = '' WHERE ticket_id = $id");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Package, release and byte check', 'release', 'Release & QA Engineering Lead', 'Done', UTC_TIMESTAMP(), 'release #900 live, byte-checked')")->execute([$id]);
    $pdo->prepare("UPDATE support_tickets SET status = 'Resolving', done_when = ?, sender_uid = ? WHERE id = ?")->execute([$dw, $uid, $id]);
    try { $pdo->prepare("UPDATE support_tickets SET visibility = 'staff' WHERE id = ?")->execute([$id]); } catch (Throwable $x) { }   // #2525: Verify by code reads tickets open to staff only (a private one is verified on its page, 22519 (4)); this test is the reply step
    return $id;
};
$toVerifying = function (int $id) use ($pdo, $S) { try { $S::apply($pdo, $id, 'all_tasks_done', ['reason' => 'Every task is done'], 'the system (test)'); } catch (RuntimeException $x) { return $x->getMessage(); } return ''; };
$moveN = 0;
$back = function (int $id, string $call, array $vs) use ($pdo, $R, &$moveN) {   // what support_verify.py ticket --record writes, applied as the push's ping does
    $t = SupportQueue::ticket($pdo, $id); $its = [];
    foreach (array_values($R::verifyItems((string) $t['done_when'])) as $k => $it) $its[] = ['n' => $k + 1, 'item' => $it, 'verdict' => $vs[$k] ?? 'Go', 'evidence' => ($vs[$k] ?? 'Go') === 'Go' ? 'PASS read by code (item ' . ($k + 1) . ')' : 'FAIL read by code'];
    $moveN++; return $R::fromGit($pdo, json_encode(['moves' => [['n' => 9100 + $moveN, 'event' => 'verify_ticket', 'ticket' => $id, 'task' => 0, 'call' => $call, 'run' => 'https://github.com/x/actions/runs/1', 'items' => $its, 'evidence' => 'items', 'session' => 'support-live-read (workflow run 1)']]]));
};

try {
    // ---- (a) the scenario: an all-Go Verify plus the drafted reply resolves the ticket in one step --------------------------------------
    $a = $mk('Show the ticket number as text', $DW); $sent = []; $mail = []; $mailAs = 'sent';
    $toVerifying($a);
    $rt = $replyTask($a);
    $ok('(a) in Verifying before the Go, the Reply task waits (Queued, "waiting for" the round\'s Verify): no No-go, no question, still Verifying', ($rt['status'] ?? '') === 'Queued' && strpos((string) $rt['next_step'], 'waiting for this round\'s Verify') === 0 && $st($a) === 'Verifying' && $lines($a, 'No-go:%') === 0 && $lines($a, 'Question to%') === 0, [$rt, $st($a)]);
    $ok('(a) and nothing is sent to the requester before the Go', $mail === [] && $replies($a) === []);
    $res = $back($a, $callOf($a), ['Go', 'Go']);
    $ok('(a) THE SCENARIO: that one all-Go Verify result drafts and delivers the reply and moves the ticket to Resolved', $st($a) === 'Resolved' && count($mail) === 1 && count($replies($a)) === 1 && (int) $replies($a)[0]['delivered'] === 1, [$st($a), $mail, array_slice($S::thread($pdo, $a), -5)]);
    $body = (string) ($mail[0]['body'] ?? '');
    $tn = (string) $S::ticket($pdo, $a)['ticket_no'];
    $ok('(a) the reply is drafted from the ticket: its request, its number, and the count in a visitor\'s words (the call stays on the thread)', strpos($body, 'Your request is done: Show the ticket number as text (' . $tn . ').') === 0 && strpos($body, 'UTC: all 2 checks passed.') !== false && strpos($body, 'sv-') === false, $body);
    $ok('(a) the Reply task is Done with the delivery as its evidence, by the Customer Support Specialists\' code', ($replyTask($a)['status'] ?? '') === 'Done' && strpos((string) $replyTask($a)['evidence'], 'Checked by code') !== false || strpos((string) $replyTask($a)['evidence'], 'A reply was delivered') === 0, $replyTask($a));
    $ok('(a) one Verify only, and the resolve line names it', $verifies($a) === 1 && $lines($a, 'Verified: every item Go%') === 1, [$verifies($a), $lines($a, 'Verified: every item Go%')]);

    // ---- (b) no requester account: recorded on the thread, said so, then Resolved -------------------------------------------------------
    $b = $mk('Founder: a found defect', $DW, 0, 'Founder'); $sent = []; $mail = [];
    $toVerifying($b); $back($b, $callOf($b), ['Go', 'Go']);
    $rb = $replies($b);
    $ok('(b) no requester account (Founder, as ticket 2): the reply is recorded on the thread, never sent', $mail === [] && count($rb) === 1 && (int) $rb[0]['delivered'] === 1 && strpos((string) $rb[0]['delivery'], $S::NO_REQUESTER . ' (it came in as Founder)') === 0 && strpos((string) $rb[0]['evidence'], '"no_requester":1') !== false, $rb);
    $ok('(b) the record carries the items and their evidence (the thread is staff-only)', strpos((string) ($rb[0]['body'] ?? ''), '1. /admin/config/directupload') !== false && strpos((string) ($rb[0]['body'] ?? ''), 'Go · Evidence: PASS read by code (item 2).') !== false, $rb[0]['body'] ?? null);
    $ok('(b) every line says recorded, never delivered: the task-done line and the round-pass line (design gate)', $lines($b, 'Task done: Delivered reply to the requester (recorded on the thread, not sent: nobody to write to)') === 1 && $lines($b, '%and the reply is delivered%') === 0 && $S::replyWord($pdo, $b) === 'recorded on the thread (nobody to write to)', array_column($S::thread($pdo, $b), 'body'));
    $ok('(b) and the ticket is Resolved by that one Verify result', $st($b) === 'Resolved' && $verifies($b) === 1, [$st($b), array_slice($S::thread($pdo, $b), -4)]);
    $refused = ''; try { $S::recordReply($pdo, $a, 'x', 'test'); } catch (RuntimeException $x) { $refused = $x->getMessage(); }
    $ok('(b) a ticket with a requester account can\'t have its reply only recorded', strpos($refused, 'It has a requester account') === 0, $refused);

    // ---- (c) an earlier round's Go stands: not verified again while only the reply is open ----------------------------------------------
    $c = $mk('Held reply, then back', $DW); $sent = []; $mail = []; $mailAs = 'held';
    $toVerifying($c); $back($c, $callOf($c), ['Go', 'Go']);
    $ok('(c) set up: all Go, the email held (in their Pulse, not yet delivered): still Verifying, the Reply task waits for the retry', $st($c) === 'Verifying' && strpos((string) ($replyTask($c)['next_step'] ?? ''), 'waiting for the held email') === 0, [$st($c), $replyTask($c)]);
    $S::apply($pdo, $c, 'escalate', ['reason' => 'a person asks the next tier (test)'], 'Project Manager');
    $S::apply($pdo, $c, 'higher_tier_acted', ['reason' => 'answered (test)'], 'Project Manager');
    $S::deriveAll($pdo, 'the clock'); $R::nextSteps($pdo); $S::deriveAll($pdo, 'the clock');
    $ok('(c) back in Verifying on the same Done-when with no rework: no Verify is sent again (one only), by the entry or the catch-up', $st($c) === 'Verifying' && $verifies($c) === 1, [$st($c), $verifies($c)]);
    $ok('(c) the thread says once why: the earlier Go stands for this round, the reply is the step left', $lines($c, 'Verify is not sent again: Verify by code (call ' . $callOf($c) . '), sent %') === 1);
    $ok('(c) a held reply is sent once: the entry, the catch-up and the clock send it no second time (CTO, Planning 2)', $mailFor($c) === 1 && count($replies($c)) === 1, [$mailFor($c), count($replies($c))]);
    $pdo->exec("UPDATE support_thread SET evidence = REPLACE(evidence, SUBSTRING(evidence, LOCATE('\"next\"', evidence)), '\"next\":\"2000-01-01 00:00:00\"}') WHERE ticket_id = $c AND kind = 'reply'");   // its next try is due
    $S::tick($pdo, null, fn ($p, int $mid) => 'sent');   // the clock's held-email retry: the email goes now
    $ok('(c) the clock\'s retry delivers the held email, and that alone moves it to Resolved: one email, one Verify', $st($c) === 'Resolved' && $verifies($c) === 1 && $mailFor($c) === 1 && (int) $replies($c)[0]['delivered'] === 1, [$st($c), $verifies($c), $mailFor($c), array_slice($S::thread($pdo, $c), -4)]);

    // ---- (c2) GET_LOCK re-entry: verifyOnEntry called directly (outside derive) with a standing Go drafts and passes it once ------------
    $c2 = $mk('Direct look', $DW); $sent = []; $mailAs = 'held';
    $toVerifying($c2); $back($c2, $callOf($c2), ['Go', 'Go']);
    $pdo->exec("DELETE FROM support_thread WHERE ticket_id = $c2 AND kind = 'reply'"); $mailAs = 'sent';   // as if no reply was ever tried (a ticket from before this release)
    $w = $S::verifyOnEntry($pdo, $c2);
    $ok('(c2) a direct verifyOnEntry (its lock taken, then again inside the reply\'s finish) drafts the reply and resolves it, with one Verify', $st($c2) === 'Resolved' && $verifies($c2) === 1 && $mailFor($c2) === 2, [$w, $st($c2), $verifies($c2), $mailFor($c2)]);

    // ---- (d) a newer Done-when or a rework: the earlier Go no longer stands ---------------------------------------------------------
    $d = $mk('Done-when changed', $DW); $sent = []; $mailAs = 'held';
    $toVerifying($d); $back($d, $callOf($d), ['Go', 'Go']);
    $R::applyActions($pdo, $d, [['type' => 'set_field', 'field' => 'done_when', 'value' => $DW . "\n#du-claims row shows tag good (tools/x/page.mjs: tag good)", 'cite' => 'test ruling']], 'Project Manager', 'code');
    $ok('(d) the Done-when changed after the Go: no standing Go, and its Verify is sent for the new words', $R::standingGo($pdo, $S::ticket($pdo, $d)) === null && $verifies($d) === 2, [$verifies($d), array_slice($S::thread($pdo, $d), -3)]);
    $e = $mk('Reworked', $DW); $sent = [];
    $toVerifying($e); $back($e, $callOf($e), ['Go', 'No-go']);
    $ok('(d) a No-go sends it back to Resolving (rework)', $st($e) === 'Resolving');
    $pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP(), evidence = 'fixed', call_id = '' WHERE ticket_id = $e AND status NOT IN ('Done', 'Withdrawn')");
    $toVerifying($e);
    $ok('(d) after a rework the earlier round\'s Go no longer stands: back in Verifying, the round\'s Verify is sent', $st($e) === 'Verifying' && $verifies($e) === 2, [$st($e), $verifies($e)]);

    $h = $mk('Release live since', $DW); $sent = []; $mailAs = 'held';
    $toVerifying($h); $back($h, $callOf($h), ['Go', 'Go']);
    $ok('(d) set up: all Go with the email held, the Go stands', $R::standingGo($pdo, $S::ticket($pdo, $h)) !== null);
    $S::line($pdo, $h, 'action', 'the system', 'Release #900 went live: the ticket was read again at once (R38).', '', '', '', null, '', (string) json_encode(['release_live' => 900]));
    $ok('(d) a release went Live on the ticket since that Verify (#2385\'s line): the Go no longer stands (ADR manager, Planning)', $R::standingGo($pdo, $S::ticket($pdo, $h)) === null);
    $mailAs = 'sent';

    // ---- (e) privacy: the requester's copy has no admin paths; the thread keeps the items ------------------------------------------------
    $body = (string) ($mail[0]['body'] ?? '');
    $ok('(e) the requester\'s copy names no admin path (privacy): the count only', strpos($body, '/admin/') === false && strpos($body, 'all 2 checks passed') !== false, $body);
    $ok('(e) replyText for the thread record lists each item and its evidence', strpos($R::replyText(['subject' => 's', 'ticket_no' => 'TRV-1'], ['by' => 'Verify by code (call sv-1)', 'items' => [['item' => 'Item one', 'evidence' => 'PASS one']]], true, false), "\n1. Item one · Go · Evidence: PASS one.") !== false);

    $pn = ['subject' => 'Plain', 'ticket_no' => 'TRV-9'];
    $gp = ['by' => 'Verify by code (call sv-9)', 'items' => [['item' => 'The list shows the member', 'evidence' => 'PASS row shows Maria Lopez, 14 Elm St']]];
    $sentBody = $R::replyText($pn, $gp); $recBody = $R::replyText($pn, $gp, true, false);
    $ok('(e) Tier 4 (CTO 21377): evidence holding a person\'s name reaches the thread record, never the body sent to the requester', strpos($sentBody, 'Maria Lopez') === false && strpos($sentBody, "\n1. The list shows the member.") !== false && strpos($sentBody, 'The evidence for each check is kept with your request.') !== false && strpos($recBody, 'Maria Lopez') !== false, [$sentBody, $recBody]);

    $many = []; for ($x = 1; $x <= 20; $x++) $many[] = ['item' => 'Check ' . $x . ' ' . str_repeat('words ', 30), 'evidence' => 'PASS'];
    $ov = $R::replyText($pn, ['by' => 'Verify by code (call sv-9)', 'items' => $many]);
    $ok('(e) the requester\'s copy, cut for length, says the rest passed and is kept with their request (never "on the ticket", content editor 21380)', preg_match('/\(and \d+ more checks?, all passed: each is kept with your request\)/', $ov) === 1 && strpos($ov, 'on the ticket') === false && mb_strlen($ov) <= 2000, $ov);
    $dot = $R::replyText($pn, ['by' => 'x', 'items' => [['item' => 'It saves.', 'evidence' => 'e'], ['item' => 'Is it shown?', 'evidence' => 'e'], ['item' => 'It loads', 'evidence' => 'e']]]);
    $ok('(e) an item that already ends in a stop gets no second one', strpos($dot, "1. It saves.\n") !== false && strpos($dot, "2. Is it shown?\n") !== false && strpos($dot, "3. It loads.\n") !== false && strpos($dot, '..') === false, $dot);

    // ---- (f) a failed send: No-go and escalated, never Resolved ----------------------------------------------------------------------
    $f = $mk('Mail refused', $DW); $sent = []; $mailAs = 'failed';
    $toVerifying($f); $back($f, $callOf($f), ['Go', 'Go']);
    $rf = $replyTask($f);
    $ok('(f) a send that fails is not delivered: escalated (a bounce escalates, 0184 §5), never Resolved', $st($f) === 'Escalated' && $replies($f) !== [] && (int) $replies($f)[0]['delivered'] === 0, [$st($f), $replies($f)]);
    $ok('(f) its Reply task takes the stop rule at once: a bounced send is not retried to the same address: its task is withdrawn into the escalation it raised (the one question), naming the way on (CTO, Planning 3; round 2)', ($rf['status'] ?? '') === 'Withdrawn' && $mailFor($f) === 1 && strpos((string) $rf['next_step'], 'Withdrawn into the escalation it raised') === 0 && strpos((string) $rf['next_step'], 'reaches them another way') !== false && $lines($f, 'Question to%') === 0, [$rf, $mailFor($f)]);
    $S::deriveAll($pdo, 'the clock'); $S::verifyOnEntry($pdo, $f); $R::nextSteps($pdo); $S::deriveAll($pdo, 'the clock');
    $ok('(f) and nothing is sent again by the clock or the catch-up: no second email, no second Verify', $verifies($f) === 1 && $mailFor($f) === 1, [$verifies($f), $mailFor($f)]);
    $f5 = $mk('Mail refused at Tier V', $DW); $sent = [];
    $pdo->exec("UPDATE support_tickets SET tier = 5 WHERE id = $f5");
    $toVerifying($f5); $back($f5, $callOf($f5), ['Go', 'Go']);
    for ($i = 0; $i < 3; $i++) { $S::deriveAll($pdo, 'the clock'); $R::nextSteps($pdo); }
    $ok('(f) at Tier V (escalation refused) a failed send is not re-sent on every clock tick', $mailFor($f5) === 1 && $verifies($f5) === 1, [$mailFor($f5), $st($f5)]);
    $fp = $mk('Write to me at someone@example.org', $DW); $sent = []; $mailAs = 'sent';
    $toVerifying($fp); $back($fp, $callOf($fp), ['Go', 'Go']);
    $rp = $replyTask($fp);
    $ok('(f) a reply privacy refuses before sending (an address in the subject): nothing sent, and its task stops with its one question, never a silent wait (CTO, Planning 4)', $mailFor($fp) === 0 && ($rp['status'] ?? '') === 'No-go' && strpos((string) $rp['next_step'], 'the reply could not be drafted') !== false, [$mailFor($fp), $rp]);

    // ---- (g) outside Verifying: a reply with no text still asks its one question ---------------------------------------------------
    $g = $mk('Answer it', $DW); $sent = [];
    $t5 = $S::addTask($pdo, $g, 'Reply: the answer with its source, delivered', 'reply', 'Customer Support Specialists', 'test');
    $r5 = $pdo->query("SELECT * FROM support_tasks WHERE id = " . (int) $t5)->fetch(PDO::FETCH_ASSOC);
    $ok('(g) in Resolving, a reply task with no text is a No-go with its one question (a person writes the answer)', (string) $r5['status'] === 'No-go' && strpos((string) $r5['next_step'], 'No-go: no reply text is written yet') === 0, $r5);

    // ---- (h) the clock gives up on a held email; a bounce, then the answer; a Run while Escalated (CTO, Planning round 2) -------------
    $due = function (int $id) use ($pdo) { $pdo->exec("UPDATE support_thread SET evidence = REPLACE(evidence, SUBSTRING(evidence, LOCATE('\"next\"', evidence)), '\"next\":\"2000-01-01 00:00:00\"}') WHERE ticket_id = $id AND kind = 'reply' AND evidence LIKE '%\"retry\":1%'"); };
    foreach ([1, 5] as $tier) {
        $hg = $mk('Held until it gives up, tier ' . $tier, $DW); $sent = []; $mailAs = 'held';
        $pdo->exec("UPDATE support_tickets SET tier = $tier WHERE id = $hg");
        $toVerifying($hg); $back($hg, $callOf($hg), ['Go', 'Go']);
        for ($i = 0; $i < 8; $i++) { $due($hg); $S::tick($pdo, null, fn ($p, int $mid) => 'held'); }
        $rh = $replyTask($hg); $tierNow = (int) $S::ticket($pdo, $hg)['tier'];
        $ok("(h) tier $tier: the clock's retries give up: the Reply task stops (never a false 'waiting'), and nothing is sent again", in_array($rh['status'] ?? '', ['No-go', 'Withdrawn'], true) && strpos((string) $rh['next_step'], 'waiting for') !== 0 && $mailFor($hg) === 1, [$rh, $mailFor($hg), $tierNow]);
        $ok("(h) tier $tier: " . ($tier < 5 ? 'it is escalated, and that is its one question (the task is withdrawn into it)' : 'with no tier to escalate to, its task asks ONE question'), $tier < 5 ? ($tierNow === $tier + 1 && ($rh['status'] ?? '') === 'Withdrawn' && strpos((string) $rh['next_step'], 'Withdrawn into the escalation it raised') === 0) : (($rh['status'] ?? '') === 'No-go' && strpos((string) $rh['next_step'], 'Question to') !== false), [$tierNow, $rh]);
        $S::deriveAll($pdo, 'the clock'); $R::nextSteps($pdo); $R::watchdog($pdo);
        $ok("(h) tier $tier: the catch-up and the watchdog send nothing to that address", $mailFor($hg) === 1, $mailFor($hg));
    }
    $bo = $mk('Bounce, then the answer', $DW); $sent = []; $mailAs = 'failed';
    $toVerifying($bo); $back($bo, $callOf($bo), ['Go', 'Go']);
    $t0 = (int) $S::ticket($pdo, $bo)['tier'];
    $ok('(h) a bounce asks one question only: the escalation (its task asks none of its own)', $st($bo) === 'Escalated' && $lines($bo, 'Question to%') === 0 && $mailFor($bo) === 1, [$st($bo), $lines($bo, 'Question to%')]);
    $rk = $replyTask($bo); $R::onTask($pdo, (int) $rk['id']);   // a Run (or the watchdog) on it while Escalated
    $ok('(h) a Run while Escalated says what it waits for, never "no reply text is written yet", and sends nothing', $lines($bo, '%no reply text is written yet%') === 0 && $mailFor($bo) === 1, array_slice($S::thread($pdo, $bo), -2));
    $S::apply($pdo, $bo, 'higher_tier_acted', ['reason' => 'answered (test)'], 'Project Manager');
    $S::deriveAll($pdo, 'the clock'); $R::nextSteps($pdo);
    $ok('(h) after the answer: back in Verifying, the address is not written to again, and the tier rises no further', $mailFor($bo) === 1 && (int) $S::ticket($pdo, $bo)['tier'] === $t0, [$mailFor($bo), $S::ticket($pdo, $bo)['tier'], $st($bo)]);
    $ok('(h) and the new Reply task stops with ONE question naming the way on (Pending · Requester reply)', strpos((string) ($replyTask($bo)['next_step'] ?? ''), 'Question to') !== false && strpos((string) ($replyTask($bo)['next_step'] ?? ''), 'reaches them another way') !== false, $replyTask($bo));
    $ok('(h) a Done Reply task keeps no stale "waiting for" (test c)', strpos((string) ($replyTask($c)['next_step'] ?? ''), 'waiting for') !== 0, $replyTask($c));

    // ---- (i) Tier IV (CTO, move 21336): a changing task, a delivery Live, or past WAIT_HOURS: the Go no longer stands ---------------------
    $go = function (string $subj) use ($mk, $toVerifying, $back, $callOf, $DW, &$sent, &$mailAs) { $x = $mk($subj, $DW); $sent = []; $mailAs = 'held'; $toVerifying($x); $back($x, $callOf($x), ['Go', 'Go']); return $x; };
    $i1 = $go('Changing task since');
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, done_at, evidence) VALUES (?, UTC_TIMESTAMP(), 'Correct the rows', 'correct-data', 'Chief Information Officer', 'Done', DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 MINUTE), 'rows fixed')")->execute([$i1]);
    $ok('(i) a changing task (correct-data) done since the Verify: the Go no longer stands', $R::standingGo($pdo, $S::ticket($pdo, $i1)) === null);
    $i2 = $go('Delivery live since');
    $ok('(i) set up: the Go stands', $R::standingGo($pdo, $S::ticket($pdo, $i2)) !== null);
    $pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('direct-upload-x.zip', 'live', DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 MINUTE))");
    $ok('(i) a delivery Live on the site since (a release or a direct upload): the Go no longer stands', $R::standingGo($pdo, $S::ticket($pdo, $i2)) === null);
    $pdo->exec('DELETE FROM site_releases');
    $i3 = $go('Old Go');
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(at, INTERVAL 25 HOUR) WHERE ticket_id = $i3 AND body LIKE 'Verify sent by %'");
    $ok('(i) a Verify sent more than WAIT_HOURS ago: the Go no longer stands', $R::standingGo($pdo, $S::ticket($pdo, $i3)) === null);
    $fa = $mk('Founder with an address', $DW, 0, 'Founder'); $pdo->exec("UPDATE support_tickets SET sent_by = 'Jo <jo@example.org>' WHERE id = $fa"); $sent = []; $emails = []; $emailAs = 'sent';
    $toVerifying($fa); $back($fa, $callOf($fa), ['Go', 'Go']);
    $rf = $replies($fa);
    $ok('(i) a Founder ticket with a contact address is not "no requester" (read from the ticket, never the channel): the reply is emailed to that address, then Resolved (Tier IV 21337)', !$S::noRequester($S::ticket($pdo, $fa)) && count($emails) === 1 && count($rf) === 1 && (int) $rf[0]['delivered'] === 1 && strpos((string) $rf[0]['delivery'], 'Emailed to their address') === 0 && $st($fa) === 'Resolved', [$emails, $rf, $st($fa)]);
    $ok('(i) the emailed reply carries no evidence (Tier 4, CTO 21377)', strpos((string) ($emails[0]['body'] ?? ''), 'PASS read by code') === false && strpos((string) ($emails[0]['body'] ?? ''), 'The evidence for each check is kept with your request.') !== false, $emails);
    $ok('(i) recordReply refuses it, naming the email', (function () use ($S, $pdo, $fa) { try { $S::recordReply($pdo, $fa, 'x', 'test'); return false; } catch (RuntimeException $x) { return strpos($x->getMessage(), 'It has a contact address') === 0; } })());

    // ---- (j) CTO round 3: an address that failed is never written to again, even after the Go lapses; one question at a time -------------
    $j = $mk('Bounce, answer after the Go lapsed', $DW); $sent = []; $mailAs = 'failed';
    $toVerifying($j); $back($j, $callOf($j), ['Go', 'Go']);
    $pdo->exec("UPDATE support_thread SET at = DATE_SUB(at, INTERVAL 25 HOUR) WHERE ticket_id = $j AND body LIKE 'Verify sent by %'");   // the Go lapses (WAIT_HOURS)
    $S::apply($pdo, $j, 'higher_tier_acted', ['reason' => 'answered late (test)'], 'Project Manager');
    $back($j, $callOf($j), ['Go', 'Go']);   // the fresh Verify's Go
    $S::deriveAll($pdo, 'the clock'); $R::watchdog($pdo); $S::deriveAll($pdo, 'the clock');
    $openQ = (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $j AND action = 'reply' AND status = 'No-go' AND next_step LIKE '%Question to %'")->fetchColumn();
    $ok('(j) after a fresh Verify the failed address gets no second email, and the tier rises no further', $mailFor($j) === 1 && (int) $S::ticket($pdo, $j)['tier'] <= 2 && $verifies($j) === 2, [$mailFor($j), $S::ticket($pdo, $j)['tier'], $verifies($j)]);
    $ok('(j) and at most one Reply task asks its question (a later copy is withdrawn, naming the one that stands)', $openQ <= 1, $pdo->query("SELECT id, task, status, next_step FROM support_tasks WHERE ticket_id = $j AND action = 'reply'")->fetchAll(PDO::FETCH_ASSOC));
    $ok('(j) the way on says what the 7-day close means here (no false wait for a reply)', strpos($R::REPLY_NEXT, 'the thread already says the reply was not delivered') !== false && strpos($R::REPLY_NEXT, 'reaches them another way') !== false);
    $pdo->exec("UPDATE support_tickets SET status = 'Pending', pending_kind = 'requester', pending_detail = 'the reply bounced', status_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 DAY) WHERE id = $j");
    $m0 = $mailFor($j); $S::tick($pdo, null, null, function ($p, $t, $title, $body, $thing) use (&$mail) { $mail[] = ['ticket' => (int) $t['id'], 'title' => $title, 'body' => $body]; return ['pulse' => 'delivered', 'email' => 'sent', 'detail' => '']; });
    $ok('(j) the 2-day reminder is not sent to an address a reply failed to, and says so (ADR manager, Planning round 4)', $mailFor($j) === $m0 && $lines($j, 'Reminder not sent (2 days with no reply): the reply of line #%') === 1, [$mailFor($j), array_slice($S::thread($pdo, $j), -2)]);
    $ok('(j) replyWhy tells the truth for a ticket with an address but no account', strpos($S::replyWhy(['merged_into' => null, 'status' => 'Verifying', 'sender_uid' => 0, 'channel' => 'Founder', 'sent_by' => 'jo@example.org']), 'the Reply step emails its reply there') !== false);
    $ok('(c) the standing-Go line names the call and when it was sent (Tier IV 21336)', $lines($c, 'Verify is not sent again: Verify by code (call sv-%), sent 20%UTC, read every item of this Done-when Go%') === 1);
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
}
echo $fails ? "$n checks, $fails failed\n" : "$n checks, 0 failed\n";
exit($fails ? 1 : 0);
