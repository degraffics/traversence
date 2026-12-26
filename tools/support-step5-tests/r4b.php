<?php
// Support queue step 5, r4b: Respond (reply through Notify::send, delivered only when Pulse has it and the email was sent; a bounce escalates),
// the privacy check, no Resolved without a delivered reply, and the requester's inbound reply. Real SupportQueue and Notify on MariaDB.
//   MYSQL_TEST_DSN=… php r4b.php <site root>/app [<out dir for r4b.mjs's pages>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php r4b.php <site root>/app [out dir]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; SupportQueue::$follow = false;   // r5t: this test walks one engine move at a time; r5t.php tests the status following the work
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'comms_messages', 'comms_route', 'comms_prefs', 'comms_quiet', 'users'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
// the tables Notify reads and writes (live has them from a migration; the live mirror carries no app/migrations, so the test makes the few columns it uses)
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE comms_messages (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(60), lvl VARCHAR(12), sender_type VARCHAR(12), sender_id INT NULL, sender_name VARCHAR(120), to_user INT, to_entity INT NULL, thing VARCHAR(120), thread VARCHAR(120), title VARCHAR(200), body TEXT, url VARCHAR(255), pulse_ref VARCHAR(120) NULL, times INT NOT NULL DEFAULT 1, read_at DATETIME NULL, created_at DATETIME, updated_at DATETIME, UNIQUE KEY u (to_user, kind, thing))');
$pdo->exec('CREATE TABLE comms_route (id INT AUTO_INCREMENT PRIMARY KEY, message_id INT, via VARCHAR(12), stage VARCHAR(12), detail VARCHAR(255), provider_id VARCHAR(120) NOT NULL DEFAULT \'\', happened_at DATETIME)');
$pdo->exec('CREATE TABLE comms_prefs (user_id INT, kind VARCHAR(60), via VARCHAR(12), is_on TINYINT)');
$pdo->exec('CREATE TABLE comms_quiet (user_id INT, quiet_from INT, quiet_to INT, tz VARCHAR(60))');
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'maria.member@example.com', 'Maria Member'), (8, 'check@traversence.com', 'Test Member'), (9, '', 'No Address')");
$mk = fn (string $subj, array $o = []) => $S::open($pdo, $o + ['channel' => 'Customer', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => $subj, 'request' => 'My listing hours will not save', 'sent_by' => 'Maria Member', 'sender_uid' => 7, 'priority' => 3, 'tier' => 1], 'Intake');
$status = fn (int $i) => (string) $pdo->query("SELECT status FROM support_tickets WHERE id = $i")->fetchColumn();
$tierOf = fn (int $i) => (int) $pdo->query("SELECT tier FROM support_tickets WHERE id = $i")->fetchColumn();
$thread = fn (int $i) => $S::thread($pdo, $i);
$lines = fn (int $i, string $k) => array_values(array_filter($S::thread($pdo, $i), fn ($r) => $r['kind'] === $k));
$refuses = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $x) { return $x->getMessage(); } };
$to = function (int $i, string $st) use ($S, $pdo) {
    $path = ['Diagnosing' => [['picked_up', ['owner' => 'Maria']]], 'Evaluating' => [['picked_up', ['owner' => 'Maria']], ['cause_found', []]]];
    foreach ($path[$st] ?? [] as [$ev, $c]) $S::apply($pdo, $i, $ev, $c + ['reason' => 'step'], 'Walker');
};
$calls = [];
$seam = function (array $route) use (&$calls) { return function (PDO $p, array $t, string $title, string $body, string $thing) use ($route, &$calls) { $calls[] = compact('title', 'body', 'thing') + ['ticket' => $t['ticket_no']]; return $route; }; };
$good = ['pulse' => 'delivered', 'email' => 'sent', 'detail' => 'System email (Bluehost) to m***@example.com'];

// ---- Respond is open or greyed with a reason --------------------------------------------------------------------------------------------
$a = $mk('Hours will not save'); $to($a, 'Diagnosing');
$ok('replyWhy: open for a ticket with a requester account', $S::replyWhy($S::ticket($pdo, $a)) === '');
$sys = $mk('A system ticket', ['channel' => 'System', 'sender_uid' => null, 'sent_by' => '']);
$why = $S::replyWhy($S::ticket($pdo, $sys));
$ok('replyWhy: no account to write to is greyed with the reason and what to do instead (R26)', strpos($why, 'no account to write to') !== false && strpos($why, 'add a task') !== false, $why);
$ok('reply: a ticket with no account is refused in words, nothing sent, nothing written', strpos($refuses(fn () => $S::reply($pdo, $sys, 'Hello', 'Maria', '', $seam($good))), 'no account to write to') !== false && count($calls) === 0 && !$lines($sys, 'reply'));
$cl = $mk('Closed one'); $to($cl, 'Diagnosing'); $S::apply($pdo, $cl, 'closed_set', ['reason' => 'r', 'cite' => 'decisions/0184'], 'Maria');
$dup = $mk('Dup'); $S::merge($pdo, $dup, $a, 'Maria', '', 'same');
$ok('replyWhy: a Closed and a merged ticket are greyed with a reason', strpos($S::replyWhy($S::ticket($pdo, $cl)), 'closed') !== false && strpos($S::replyWhy($S::ticket($pdo, $dup)), 'merged into another ticket') !== false);
$ok('reply: an empty reply and one over 2000 characters are refused', $refuses(fn () => $S::reply($pdo, $a, '   ', 'M', '', $seam($good))) === 'Write the reply first.' && strpos($refuses(fn () => $S::reply($pdo, $a, str_repeat('a b ', 600), 'M', '', $seam($good))), '2000') !== false && count($calls) === 0);

// ---- privacy: checked before anything is sent ----------------------------------------------------------------------------------------------
$tn0 = count($thread($a));
$bad = [
    'another person\'s email' => ['Please write to jo.neighbour@gmail.com about it', 'email address'],
    'a phone number' => ['Call them on (480) 555-0142 to sort it out', 'phone number'],
    'a key' => ['Your api key: sk-live-4f9a8c7d6e5b4a3c2d1e0f9a8b7c6d5e', 'password, key or token'],
    'an admin link' => ['We changed it at /admin/dashboard/support/12', 'admin'],
    'a held place (0066)' => ['The photo is of the sacred kiva near the village', 'hold back'],
];
foreach ($bad as $name => [$text, $needle]) {
    $m = $refuses(fn () => $S::reply($pdo, $a, $text, 'Maria', '', $seam($good)));
    $ok("privacy: $name blocks the send and says why", $m !== '' && stripos($m, $needle) !== false, $m);
}
$ok('privacy: nothing was sent, no thread line written, no escalation', count($calls) === 0 && count($thread($a)) === $tn0 && $status($a) === 'Diagnosing' && $tierOf($a) === 1);
$ok('privacy: plain words, a traversence.com address and a ticket number pass', $S::privacy($pdo, 'Fixed: hours now save. Write to support@traversence.com about TRV-20261218-00001 if it comes back.') === '');

// ---- Respond: delivered only when the route says so ---------------------------------------------------------------------------------------
$r = $S::reply($pdo, $a, 'Your hours now save. Thank you for telling us.', 'Support agent', 'America/Phoenix', $seam($good));
$rl = $lines($a, 'reply');
$ok('Respond: a delivered route (Pulse delivered, email sent) stores delivered = 1 and the delivery words', $r['ok'] && $r['delivered'] && count($rl) === 1 && (int) $rl[0]['delivered'] === 1 && strpos($rl[0]['delivery'], 'In their Pulse; email accepted by the mail server') !== false && $rl[0]['agent'] === 'Support agent', $rl);
$ok('Respond: the send got the ticket\'s thing key (ticket number and count), a title naming the subject, and the body as written', count($calls) === 1 && $calls[0]['thing'] === 'support:' . $S::ticket($pdo, $a)['ticket_no'] . ':1' && strpos($calls[0]['title'], 'Hours will not save') !== false && $calls[0]['body'] === 'Your hours now save. Thank you for telling us.', $calls);
$ok('Respond: hasDeliveredReply is now true; the ticket did not move or escalate', $S::hasDeliveredReply($pdo, $a) && $status($a) === 'Diagnosing' && $tierOf($a) === 1);
$S::reply($pdo, $a, 'One more thing: it also works on the phone.', 'Support agent', '', $seam($good));
$ok('Respond: the next reply gets its own thing key (:2)', $calls[1]['thing'] === 'support:' . $S::ticket($pdo, $a)['ticket_no'] . ':2');

// a bounce
$b = $mk('Bounce me'); $to($b, 'Diagnosing'); $t0 = $tierOf($b);
$r = $S::reply($pdo, $b, 'Hello, we looked into it.', 'Support agent', '', $seam(['pulse' => 'delivered', 'email' => 'failed', 'detail' => 'No email address on the account']));
$rl = $lines($b, 'reply'); $es = array_values(array_filter($thread($b), fn ($x) => $x['kind'] === 'status' && $x['to_status'] === 'Escalated'));
$ok('bounce: delivered = 0 with the reason, the ticket is Escalated and its tier is +1, and the words say so', !$r['ok'] && !$r['delivered'] && count($rl) === 1 && (int) $rl[0]['delivered'] === 0 && strpos($rl[0]['delivery'], 'Not delivered: No email address') !== false && $status($b) === 'Escalated' && $tierOf($b) === $t0 + 1 && count($es) === 1 && strpos($r['message'], 'Escalated') !== false, [$r, $status($b), $tierOf($b)]);
$ok('bounce: the escalation line says why (the reply was not delivered)', strpos(json_encode($thread($b)), 'The reply was not delivered: No email address') !== false);
$ok('bounce: a bounced reply is not a delivered reply', !$S::hasDeliveredReply($pdo, $b));
// the send itself throws
$c = $mk('Throws'); $to($c, 'Diagnosing');
$r = $S::reply($pdo, $c, 'Hi', 'A', '', function () { throw new RuntimeException('SMTP refused the recipient'); });
$ok('a send that throws is a bounce too: Not delivered with its words, escalated', !$r['ok'] && $status($c) === 'Escalated' && strpos($lines($c, 'reply')[0]['delivery'], 'SMTP refused the recipient') !== false);
// Pulse delivered but the email failed is not delivered (both are required)
$d = $mk('Email only failed'); $to($d, 'Diagnosing');
$S::reply($pdo, $d, 'Hi', 'A', '', $seam(['pulse' => 'delivered', 'email' => 'failed', 'detail' => 'x']));
$e = $mk('Pulse missing'); $to($e, 'Diagnosing');
$S::reply($pdo, $e, 'Hi', 'A', '', $seam(['pulse' => '', 'email' => 'sent', 'detail' => '']));
$ok('both Pulse and email are required: either missing is Not delivered', !$S::hasDeliveredReply($pdo, $d) && !$S::hasDeliveredReply($pdo, $e) && $status($d) === 'Escalated' && $status($e) === 'Escalated');
// held by quiet hours or message control: not yet delivered, not a bounce
$h = $mk('Held'); $to($h, 'Diagnosing');
$r = $S::reply($pdo, $h, 'Hi', 'A', '', $seam(['pulse' => 'delivered', 'email' => 'held', 'detail' => 'Paused by message control: email']));
$ok('held email: Not delivered yet (delivered = 0), the ticket is not escalated, and the words say it is held', $r['ok'] && !$r['delivered'] && $status($h) === 'Diagnosing' && $tierOf($h) === 1 && (int) $lines($h, 'reply')[0]['delivered'] === 0 && strpos($lines($h, 'reply')[0]['delivery'], 'Not yet delivered') !== false && strpos($r['message'], 'held') !== false);
// a ticket that can't escalate (Pending) keeps its status and says why
$pn = $mk('Pending bounce'); $to($pn, 'Diagnosing'); $S::apply($pdo, $pn, 'pend', ['kind' => 'service', 'detail' => 'Waiting for the provider'], 'Maria');
$r = $S::reply($pdo, $pn, 'Hi', 'A', '', $seam(['pulse' => 'delivered', 'email' => 'failed', 'detail' => 'refused']));
$ok('bounce on a ticket that can\'t be escalated (Pending): it stays as it is, the reply is Not delivered, and a line says why it was not escalated', !$r['ok'] && $status($pn) === 'Pending' && strpos(json_encode($thread($pn)), 'not escalated') !== false);

// ---- no Resolved without a delivered reply ---------------------------------------------------------------------------------------------
$v = $mk('To verify'); $pdo->prepare('UPDATE support_tickets SET status = ?, assigned = ? WHERE id = ?')->execute(['Verifying', 'Builder', $v]);
$items = [['item' => 'page', 'go' => true, 'evidence' => 'read the page']];
$m1 = $refuses(fn () => $S::apply($pdo, $v, 'verify_pass', ['items' => $items], 'Checker'));
$ok('verify_pass with no reply is refused: "A reply must be delivered first"', strpos($m1, 'A reply must be delivered first') === 0 && $status($v) === 'Verifying', $m1);
$S::reply($pdo, $v, 'Hello', 'Builder', '', $seam(['pulse' => 'delivered', 'email' => 'failed', 'detail' => 'refused']));
$pdo->prepare('UPDATE support_tickets SET status = ? WHERE id = ?')->execute(['Verifying', $v]);   // the bounce escalated it; back to Verifying to test the guard on the bounced reply alone
$ok('verify_pass after a bounced reply is still refused', strpos($refuses(fn () => $S::apply($pdo, $v, 'verify_pass', ['items' => $items], 'Checker')), 'A reply must be delivered first') === 0);
$S::reply($pdo, $v, 'It is fixed: your hours save now.', 'Builder', '', $seam($good));
$S::apply($pdo, $v, 'verify_pass', ['items' => $items], 'Checker');
$ok('verify_pass after a delivered reply reaches Resolved', $status($v) === 'Resolved');

// ---- the requester's inbound reply -------------------------------------------------------------------------------------------------------
$q = $mk('Needs an answer'); $to($q, 'Evaluating');
$S::apply($pdo, $q, 'pend', ['kind' => 'requester', 'detail' => 'Which listing is it?'], 'Maria');
$ok('setup: the ticket is Pending · Requester reply and remembers Evaluating', $status($q) === 'Pending' && $S::ticket($pdo, $q)['resume_status'] === 'Evaluating');
$say = $S::inbound($pdo, $q, 'It is the Sunrise Cafe listing.', 'Maria Member', 'America/Phoenix');
$in = $lines($q, 'inbound');
$ok('inbound on Pending · Requester reply: the ticket goes back to where it was, the reply is on the thread (kind inbound, the requester as the agent)', $status($q) === 'Evaluating' && count($in) === 1 && $in[0]['agent'] === 'Maria Member' && strpos($in[0]['body'], 'Sunrise Cafe') !== false && strpos($say, 'back in Evaluating') !== false, [$say, $status($q)]);
$ok('inbound: the pending fields are cleared', $S::ticket($pdo, $q)['pending_kind'] === '');
$o = $mk('Other'); $to($o, 'Diagnosing'); $S::apply($pdo, $o, 'pend', ['kind' => 'service', 'detail' => 'Provider'], 'Maria');
$S::inbound($pdo, $o, 'Any news?', 'Maria Member');
$ok('inbound on a ticket waiting on something else: recorded, the status does not change', $status($o) === 'Pending' && count($lines($o, 'inbound')) === 1);
$ok('inbound: empty is refused; a merged ticket says where to record it', $refuses(fn () => $S::inbound($pdo, $q, '  ', 'M')) !== '' && strpos($refuses(fn () => $S::inbound($pdo, $dup, 'hi', 'M')), 'merged into another ticket') !== false);

// ---- the real Notify path (the tables above): Pulse delivered, and the email's real outcome is read back -------------------------------------
require_once $app . '/lib/Notify.php';
$kind = Notify::KINDS['support.reply'] ?? null;
$ok('Notify has the support.reply kind: for a member, email on and not turned off, alert level (its email isn\'t held by quiet hours)', $kind !== null && $kind[3] === 'member' && $kind[5] === true && $kind[6] === false && $kind[2] === 'alert' && $kind[7] === 'system', $kind);
$ok('the kind passes the promise check (words, level, Pulse)', (function () { $p = array_values(array_filter(Notify::promiseKinds(), fn ($k) => $k['kind'] === 'support.reply'))[0] ?? null; return $p && $p['audience'] === 'member' && in_array('pulse', $p['channels'], true) && in_array('email', $p['channels'], true); })());
$rA = $mk('Real path, test account', ['sender_uid' => 8]); $to($rA, 'Diagnosing');
$r = $S::reply($pdo, $rA, 'Your hours save now.', 'Support agent', '');
$mid = (int) $pdo->query("SELECT id FROM comms_messages WHERE kind = 'support.reply' AND to_user = 8")->fetchColumn();
$route = $pdo->query("SELECT via, stage FROM comms_route WHERE message_id = $mid ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$stages = array_map(fn ($x) => $x['via'] . ':' . $x['stage'], $route);
$ok('real Notify to a test account: Pulse created, addressed, delivered and the email "held: test account" (Mailer sends a test address nothing and says so, never "sent") → delivered on the stated hold', in_array('pulse:delivered', $stages, true) && in_array('email:held', $stages, true) && !in_array('email:sent', $stages, true) && $r['delivered'] === true && strpos($lines($rA, 'reply')[0]['delivery'], 'held: test account') !== false && $S::hasDeliveredReply($pdo, $rA), [$stages, $r]);
$ok('the message is in the member\'s Pulse with the ticket thread key and the dashboard link', (string) $pdo->query("SELECT CONCAT(thread, '|', url, '|', sender_name) FROM comms_messages WHERE id = $mid")->fetchColumn() === 'support:' . $S::ticket($pdo, $rA)['ticket_no'] . '|/user/dashboard.php#pulse|Traversence support');
$rB = $mk('Real path, no address', ['sender_uid' => 9]); $to($rB, 'Diagnosing');
$r = $S::reply($pdo, $rB, 'Your hours save now.', 'Support agent', '');
$ok('real Notify to an account with no email address: the email "failed" ("No email address on the account") → Not delivered, Escalated, tier +1', !$r['delivered'] && $status($rB) === 'Escalated' && $tierOf($rB) === 2 && strpos($lines($rB, 'reply')[0]['delivery'], 'No email address on the account') !== false, [$r, $lines($rB, 'reply')]);
$rC = $mk('Real path, gone account', ['sender_uid' => 4040]); $to($rC, 'Diagnosing');
$r = $S::reply($pdo, $rC, 'Your hours save now.', 'Support agent', '');
$ok('real Notify to an account that is not there: nobody to send to → Not delivered, escalated', !$r['delivered'] && $status($rC) === 'Escalated' && strpos($lines($rC, 'reply')[0]['delivery'], 'nobody to send it to') !== false, $lines($rC, 'reply'));
$pdo->exec('DROP TABLE comms_route'); $pdo->exec('DROP TABLE comms_messages');
// a fresh process (Notify::ready() is cached per request): the same reply with the message tables gone
$child = tempnam(sys_get_temp_dir(), 'r4b'); file_put_contents($child, '<?php putenv("TV_TEST=1"); require_once ' . var_export($app . '/lib/SupportQueue.php', true) . '; $pdo = new PDO(getenv("MYSQL_TEST_DSN"), "root", "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $id = SupportQueue::open($pdo, ["channel" => "Customer", "category" => "Issue", "area" => "backoffice/orders", "subject" => "No tables", "request" => "x", "sender_uid" => 7], "I"); $r = SupportQueue::reply($pdo, $id, "Hi", "A", ""); echo json_encode($r);');
$cout = (string) shell_exec('MYSQL_TEST_DSN=' . escapeshellarg($dsn) . ' php ' . escapeshellarg($child) . ' 2>&1'); @unlink($child);
$cr = json_decode($cout, true);
$ok('with no message tables on the site: Not delivered with that reason, and they are never created here', is_array($cr) && $cr['delivered'] === false && strpos($cr['message'], 'message tables are not on this site') !== false && (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('comms_messages','comms_route')")->fetchColumn() === 0, $cout);
$ok('no PHP 8.1 syntax in the new library code', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', (string) file_get_contents($app . '/lib/SupportQueue.php')));

// ---- pages for r4b.mjs -----------------------------------------------------------------------------------------------------------------------
if (($argv[2] ?? '') !== '') {
    $out = rtrim($argv[2], '/'); @mkdir($out, 0777, true);
    require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
    if (property_exists($S, 'viewerTest')) $S::$viewerTest = ['pm' => true];   // #2525 is live: a member's ticket is restricted, so the page is read as the Project Manager, who reads it in full
    $shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}</style></head><body><main>' . $body . '</main></body></html>';
    $pg = fn (int $i) => $shell(tv_support_ticket_page($pdo, $S::ticket($pdo, $i)));
    $o1 = $mk('Hours will not save', ['priority' => 1, 'tier' => 3]); $to($o1, 'Diagnosing');
    file_put_contents("$out/r4b-open.html", $pg($o1));
    $dl = $mk('Delivered and not delivered lines'); $to($dl, 'Diagnosing');
    $S::reply($pdo, $dl, 'Your hours now save.', 'Support agent', '', $seam($good));
    $S::line($pdo, $dl, 'inbound', 'Maria Member', 'Thank you, I can see it.', '', '', '');
    file_put_contents("$out/r4b-lines.html", $pg($dl));
    $bn = $mk('A bounced one'); $to($bn, 'Diagnosing'); $S::reply($pdo, $bn, 'Hello', 'Support agent', '', $seam(['pulse' => 'delivered', 'email' => 'failed', 'detail' => 'No email address on the account']));
    file_put_contents("$out/r4b-bounce.html", $pg($bn));
    file_put_contents("$out/r4b-noacct.html", $pg($sys));
    file_put_contents("$out/r4b-merged.html", $pg($dup));
}
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
