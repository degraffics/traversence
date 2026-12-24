<?php
// Support queue step 5, r5: the truthful mail path (Mailer says "held: test account" / "held: staging" and Notify records exactly that), Respond's Go on
// the inbox row read back plus the email sent or a stated hold, the time-allowed clock (SupportQueue::tick), the Pending reminder and close, the
// held-email retry with a growing wait, and the clock's registration (Scheduler, Dispatcher, its script). Real SupportQueue and Notify on MariaDB.
//   MYSQL_TEST_DSN=… php r5.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php r5.php <site root>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php'; SupportQueue::$follow = false;   // r5t: this test walks one engine move at a time; r5t.php tests the status following the work
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'comms_messages', 'comms_route', 'comms_prefs', 'comms_quiet', 'users'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE comms_messages (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(60), lvl VARCHAR(12), sender_type VARCHAR(12), sender_id INT NULL, sender_name VARCHAR(120), to_user INT, to_entity INT NULL, thing VARCHAR(120), thread VARCHAR(120), title VARCHAR(200), body TEXT, url VARCHAR(255), pulse_ref VARCHAR(120) NULL, times INT NOT NULL DEFAULT 1, read_at DATETIME NULL, created_at DATETIME, updated_at DATETIME, UNIQUE KEY u (to_user, kind, thing))');
$pdo->exec('CREATE TABLE comms_route (id INT AUTO_INCREMENT PRIMARY KEY, message_id INT, via VARCHAR(12), stage VARCHAR(12), detail VARCHAR(255), provider_id VARCHAR(120) NOT NULL DEFAULT \'\', happened_at DATETIME)');
$pdo->exec('CREATE TABLE comms_prefs (user_id INT, kind VARCHAR(60), via VARCHAR(12), is_on TINYINT)');
$pdo->exec('CREATE TABLE comms_quiet (user_id INT, quiet_from INT, quiet_to INT, tz VARCHAR(60))');
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue';
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'maria.member@example.com', 'Maria Member'), (8, 'check@traversence.com', 'Test Member')");
$mk = fn (string $subj, array $o = []) => $S::open($pdo, $o + ['channel' => 'Customer', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => $subj, 'request' => 'What happened', 'sent_by' => 'Maria Member', 'sender_uid' => 7, 'priority' => 3, 'tier' => 1], 'Intake');
$row = fn (int $i) => $S::ticket($pdo, $i);
$status = fn (int $i) => (string) $row($i)['status'];
$tierOf = fn (int $i) => (int) $row($i)['tier'];
$lines = fn (int $i, string $k = '') => array_values(array_filter($S::thread($pdo, $i), fn ($r) => $k === '' || $r['kind'] === $k));
$has = fn (int $i, string $needle) => count(array_filter($S::thread($pdo, $i), fn ($r) => strpos((string) $r['body'], $needle) !== false)) > 0;
$back = function (int $i, int $minutes) use ($pdo) {   // r5t: the clock counts the last activity, so a ticket made old is made old all through
    $at = gmdate('Y-m-d H:i:s', time() - $minutes * 60);
    $pdo->exec("UPDATE support_tickets SET status_at = '$at' WHERE id = $i"); $pdo->exec("UPDATE support_thread SET at = '$at' WHERE ticket_id = $i"); $pdo->exec("UPDATE support_tasks SET done_at = '$at' WHERE ticket_id = $i AND done_at IS NOT NULL");
};
$to = function (int $i, string $st) use ($S, $pdo) {
    $path = ['Diagnosing' => [['picked_up', ['owner' => 'Maria']]], 'Evaluating' => [['picked_up', ['owner' => 'Maria']], ['cause_found', []]]];
    foreach ($path[$st] ?? [] as [$ev, $c]) $S::apply($pdo, $i, $ev, $c + ['reason' => 'step'], 'Walker');
};

// ---- 1. the mail path says what happened ----------------------------------------------------------------------------------------------------
$child = function (string $env, string $to) use ($app): string {
    $f = tempnam(sys_get_temp_dir(), 'r5m');
    file_put_contents($f, '<?php putenv("TV_TEST=1"); ' . ($env !== '' ? 'putenv(' . var_export($env, true) . ');' : '') . ' require_once ' . var_export($app . '/lib/Mailer.php', true) . '; echo json_encode(Mailer::send(' . var_export($to, true) . ', "Hi", "Body"));');
    $o = (string) shell_exec('php ' . escapeshellarg($f) . ' 2>/dev/null'); @unlink($f); return trim($o);
};
$ok('Mailer: a test account\'s mail is held and says so ("held: test account"), never "sent"', $child('', 'check@traversence.com') === '"held: test account"', $child('', 'check@traversence.com'));
$ok('Mailer: the staging copy holds mail and says so ("held: staging")', $child('STAGING=1', 'someone@example.com') === '"held: staging"', $child('STAGING=1', 'someone@example.com'));
require_once $app . '/lib/Mailer.php';
$ok('Mailer: the words are constants the route and the thread share', Mailer::HELD_TEST === 'held: test account' && Mailer::HELD_STAGING === 'held: staging' && Mailer::SENT === 'sent' && str_starts_with(Mailer::HELD_TEST, SupportQueue::POLICY_HOLD) && str_starts_with(Mailer::HELD_STAGING, SupportQueue::POLICY_HOLD));

// ---- 2. Notify records exactly that; Respond's Go rests on the inbox row plus the email sent or a stated hold ---------------------------------
require_once $app . '/lib/Notify.php';
$a = $mk('Real path, test member', ['sender_uid' => 8]); $to($a, 'Diagnosing');
$r = $S::reply($pdo, $a, 'Your hours save now.', 'Support agent', 'America/Phoenix');
$mid = (int) $pdo->query("SELECT id FROM comms_messages WHERE kind = 'support.reply' AND to_user = 8")->fetchColumn();
$stages = array_map(fn ($x) => $x['via'] . ':' . $x['stage'] . ($x['via'] === 'email' ? ':' . $x['detail'] : ''), $pdo->query("SELECT via, stage, detail FROM comms_route WHERE message_id = $mid ORDER BY id")->fetchAll(PDO::FETCH_ASSOC));
$ok('Notify to the test member: the email route is "held" with "held: test account", and no row says the email was sent', in_array('email:held:held: test account', $stages, true) && !array_filter($stages, fn ($x) => str_starts_with($x, 'email:sent')), $stages);
$rl = $lines($a, 'reply')[0] ?? [];
$ok('Respond: delivered = 1 on the inbox row plus the stated hold, and the thread says exactly that (In their Pulse; email held: test account)', $r['ok'] && $r['delivered'] && (int) $rl['delivered'] === 1 && $rl['delivery'] === 'In their Pulse; email held: test account (nothing is emailed to it).' && $rl['evidence'] === '', [$r, $rl]);
$ok('the inbox row is really there, unread, with the ticket thread key', (int) $pdo->query("SELECT COUNT(*) FROM comms_messages WHERE id = $mid AND read_at IS NULL AND thread = 'support:" . $row($a)['ticket_no'] . "'")->fetchColumn() === 1);
$ok('Notify::retryEmail on a stated hold changes nothing (no retry makes a test account\'s mail go)', Notify::retryEmail($pdo, $mid) === 'held' && (int) $pdo->query("SELECT COUNT(*) FROM comms_route WHERE message_id = $mid AND via = 'email'")->fetchColumn() === 1);
$ok('Notify::isPolicyHold: only the stated holds', Notify::isPolicyHold('held: staging') && Notify::isPolicyHold('held: test account') && !Notify::isPolicyHold('Paused by message control: email') && !Notify::isPolicyHold('Quiet hours: it goes when they end'));
$ok('a sent email still says the words known: accepted by the mail server, nothing about the inbox', $S::deliveredWords('sent', 'System email (Bluehost) to m***@example.com') === 'In their Pulse; email accepted by the mail server.');
$seamOf = function (array $route) { return function (PDO $p, array $t, string $title, string $body, string $thing) use ($route) { return $route; }; };
$b = $mk('Seam: a stated hold', []); $to($b, 'Diagnosing');
$r = $S::reply($pdo, $b, 'Hi', 'A', '', $seamOf(['pulse' => 'delivered', 'email' => 'held', 'detail' => 'held: staging', 'mid' => 0]));
$ok('a seam returning "held: staging" is delivered on the stated hold; a hold by message control is not', $r['delivered'] === true && (int) $lines($b, 'reply')[0]['delivered'] === 1);
$c = $mk('Seam: message control hold', []); $to($c, 'Diagnosing');
$r = $S::reply($pdo, $c, 'Hi', 'A', '', $seamOf(['pulse' => 'delivered', 'email' => 'held', 'detail' => 'Paused by message control: email', 'mid' => 501]));
$ev = json_decode((string) $lines($c, 'reply')[0]['evidence'], true);
$ok('a hold by message control: not delivered, not escalated, with its retry record (mid, 0 tries, next in 10 minutes)', !$r['delivered'] && $r['ok'] && $status($c) === 'Diagnosing' && $ev['retry'] === 1 && $ev['mid'] === 501 && $ev['tries'] === 0 && abs(strtotime($ev['next'] . ' UTC') - (time() + 600)) < 20, [$r, $ev]);

// ---- 3. a held reply email is tried again with a growing wait, then gives up and escalates --------------------------------------------------
$stageNow = 'held'; $calls = [];
$retry = function (PDO $p, int $mid) use (&$stageNow, &$calls) { $calls[] = $mid; return $stageNow; };
$t0 = time();
$res = $S::tick($pdo, gmdate('Y-m-d H:i:s', $t0 + 5 * 60), $retry);
$ok('too early (5 of 10 minutes): nothing is tried', $res['retried'] === 0 && !$calls, $res);
$res = $S::tick($pdo, gmdate('Y-m-d H:i:s', $t0 + 11 * 60), $retry);
$ev = json_decode((string) $lines($c, 'reply')[0]['evidence'], true);
$ok('at 11 minutes: tried once, still held, the next try is 20 minutes later and the thread says so', $res['retried'] >= 1 && $calls === [501] && $ev['tries'] === 1 && abs(strtotime($ev['next'] . ' UTC') - ($t0 + 11 * 60 + 1200)) < 5 && $has($c, 'still held') && $has($c, 'try 1 of 5'), [$res, $ev]);
$wait = [1 => 20, 2 => 40, 3 => 80];
$clock = $t0 + 11 * 60; $okw = true; $seen = [];
for ($k = 2; $k <= 4; $k++) {
    $clock = strtotime($ev['next'] . ' UTC') + 1;
    $S::tick($pdo, gmdate('Y-m-d H:i:s', $clock), $retry);
    $ev = json_decode((string) $lines($c, 'reply')[0]['evidence'], true);
    $seen[] = [$ev['tries'], (int) round((strtotime($ev['next'] . ' UTC') - $clock) / 60)];
}
$ok('the wait grows: 20, 40, 80, 160 minutes after tries 1, 2, 3, 4', $seen === [[2, 40], [3, 80], [4, 160]], $seen);
$tier0 = $tierOf($c);
$clock = strtotime($ev['next'] . ' UTC') + 1;
$res = $S::tick($pdo, gmdate('Y-m-d H:i:s', $clock), $retry);
$rl = $lines($c, 'reply')[0];
$ok('after the fifth try it gives up: the reply says Not delivered with the reason, the ticket is Escalated (the clock\'s moves never raise its tier: #2328, #2263 A2), and it is never tried again', $res['gave_up'] === 1 && (int) $rl['delivered'] === 0 && strpos($rl['delivery'], 'after 5 tries') !== false && $status($c) === 'Escalated' && $tierOf($c) === $tier0 && json_decode($rl['evidence'], true)['done'] === 'gave_up', [$res, $rl, $status($c)]);
$n0 = count($calls); $S::tick($pdo, gmdate('Y-m-d H:i:s', $clock + 86400), $retry);
$ok('a gave-up reply is not tried again', count($calls) === $n0);
$d = $mk('Seam: held then sent', []); $to($d, 'Diagnosing');
$S::reply($pdo, $d, 'Hi', 'A', '', $seamOf(['pulse' => 'delivered', 'email' => 'held', 'detail' => 'Paused by message control: email', 'mid' => 502]));
$ok('a held reply is not a delivered reply: no Resolved without one', !$S::hasDeliveredReply($pdo, $d));
$stageNow = 'sent';
$res = $S::tick($pdo, gmdate('Y-m-d H:i:s', time() + 11 * 60), $retry);
$rl = $lines($d, 'reply')[0];
$ok('the email goes on a retry: the reply line becomes delivered with "(on try 1)", a line says so, hasDeliveredReply is true, no escalation', $res['delivered'] === 1 && (int) $rl['delivered'] === 1 && strpos($rl['delivery'], 'email accepted by the mail server') !== false && strpos($rl['delivery'], 'on try 1') !== false && $S::hasDeliveredReply($pdo, $d) && $status($d) === 'Diagnosing' && $has($d, 'went on try 1'), [$res, $rl]);
$pdo->exec('DELETE FROM support_thread WHERE 1=0');

// ---- 4. the time-allowed clock ----------------------------------------------------------------------------------------------------------------
$crit = $mk('Critical in Diagnosing', ['priority' => 1]); $to($crit, 'Diagnosing');
$rout = $mk('Routine in Diagnosing', ['priority' => 4]); $to($rout, 'Diagnosing');
$back($crit, 16); $back($rout, 16);
$res = $S::tick($pdo);
$ok('a Critical ticket 16 minutes in Diagnosing (15 allowed) is Escalated, its tier unchanged (#2328: time never changes a tier), with the thread line "Time allowed passed"', $status($crit) === 'Escalated' && $tierOf($crit) === 1 && (int) $row($crit)['priority'] === 1 && $has($crit, 'Time allowed passed') && $has($crit, '16 minutes in Diagnosing, 15 allowed'), $lines($crit));
$ok('a Routine ticket 16 minutes in (a day allowed) is untouched', $status($rout) === 'Diagnosing' && $tierOf($rout) === 1);
$last = array_values(array_filter($lines($crit, 'status'), fn ($l) => $l['to_status'] === 'Escalated'))[0];
$ok('the move is by the engine: the line is a status line from Diagnosing to Escalated, by "the clock"', $last['from_status'] === 'Diagnosing' && $last['agent'] === 'the clock');
$S::tick($pdo);
$ok('the clock does not escalate it again before another period (status_at moved); the tier never moves', $tierOf($crit) === 1);
$back($crit, 31); $S::tick($pdo);
// Jason, 2026-12-23 (no dead ends) and his ruling on #2328 (time raises priority, never tier): an Escalated ticket gets the CEO's task to answer it
$ans = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $crit AND task LIKE 'Answer the escalation%' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$ok('an Escalated ticket is given the task to answer its question, by the role at its tier (Tier I: the Project Manager; Jason, 2026-12-24, #2263 move 20666) (the watchdog, on the clock)', is_array($ans) && $ans['agent'] === 'Project Manager' && in_array($ans['status'], ['Queued', 'Running', 'No-go'], true), $ans);
$back($crit, 31); $S::tick($pdo); $back($crit, 31); $S::tick($pdo);
$ok('it stays Escalated while its answer is under way (how time moves tier or priority is #2328\'s, Jason\'s ruling of 2026-12-19)', $status($crit) === 'Escalated', $status($crit));
$ok('it is asked once, not on every tick', (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $crit AND task LIKE 'Answer the escalation%'")->fetchColumn() === 1);
$res = $S::tick($pdo);
$inc = $mk('Incoming Critical', ['priority' => 1]); $back($inc, 2);
$S::tick($pdo);
$ok('Incoming has 1 minute for a Critical ticket', $status($inc) === 'Escalated');
$vf = $mk('Verifying Urgent', ['priority' => 2]); $to($vf, 'Diagnosing'); $S::apply($pdo, $vf, 'cause_found', ['reason' => 'x'], 'W'); $S::addTask($pdo, $vf, 'Do it', '', 'A', 'W'); $S::apply($pdo, $vf, 'tasks_set', ['reason' => 'x'], 'W');
$due = $mk('Resolving Due', ['priority' => 3]); $to($due, 'Diagnosing'); $S::apply($pdo, $due, 'cause_found', ['reason' => 'x'], 'W'); $S::addTask($pdo, $due, 'Do it', '', 'A', 'W'); $S::apply($pdo, $due, 'tasks_set', ['reason' => 'x'], 'W');
$back($due, 100000); $S::tick($pdo);
$ok('Resolving for a Due ticket has no time allowed by status (by due date): untouched even after 70 days', $status($due) === 'Resolving');
$pdo->exec("UPDATE support_tasks SET next_step = 'waiting for the requester (test)' WHERE ticket_id = $vf AND status = 'Queued' AND call_id = ''");   // #2385 (0184 §2 note, move 21247): a waiting task, not one the queue's pause holds (that is the system's wait, and holds the clock)
$back($vf, 130); $S::tick($pdo);
$ok('an Urgent ticket past 120 minutes in Resolving escalates', $status($vf) === 'Escalated');
$rs = $mk('Resolved', ['priority' => 4]); $to($rs, 'Diagnosing');
$pdo->exec("UPDATE support_tickets SET status = 'Resolved' WHERE id = $rs");   // the clock's rule only: how it got there is the engine's (tested elsewhere)
$back($rs, 4000); $S::tick($pdo); $ok('Resolved is not closed before three days', $status($rs) === 'Resolved');
$back($rs, 4400); $S::tick($pdo);
$ok('Resolved closes on the third day by the engine\'s three_days, with its thread line', $status($rs) === 'Closed' && $has($rs, 'Three days passed'), $lines($rs));
$mg = $mk('Merged away'); $to($mg, 'Diagnosing'); $pdo->exec("UPDATE support_tickets SET merged_into = $rout WHERE id = $mg"); $back($mg, 99999); $S::tick($pdo);
$ok('a merged ticket is not moved by the clock', $status($mg) === 'Diagnosing');
$clo = $mk('Closed one'); $pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = $clo"); $back($clo, 99999); $nl = count($lines($clo)); $S::tick($pdo);
$ok('a Closed ticket is not touched', $status($clo) === 'Closed' && count($lines($clo)) === $nl);

// ---- 5. Pending rules ------------------------------------------------------------------------------------------------------------------------
$sent = [];
$sendSeam = function (PDO $p, array $t, string $title, string $body, string $thing) use (&$sent) { $sent[] = compact('title', 'body', 'thing'); return ['pulse' => 'delivered', 'email' => 'sent', 'detail' => 'ok', 'mid' => 600 + count($sent)]; };
$pr = $mk('Waiting for the requester'); $to($pr, 'Diagnosing'); $S::apply($pdo, $pr, 'pend', ['kind' => 'requester', 'detail' => 'Which browser?'], 'Maria');
$back($pr, 60 * 24 * 1); $res = $S::tick($pdo, null, null, $sendSeam);
$ok('Pending · Requester reply before 2 days: nothing', $res['reminded'] === 0 && !$sent && $status($pr) === 'Pending');
$back($pr, 60 * 24 * 2 + 5); $res = $S::tick($pdo, null, null, $sendSeam);
$ok('at 2 days: the reminder is sent once through the same truthful send, with a thread line saying what was known', $res['reminded'] === 1 && count($sent) === 1 && $sent[0]['thing'] === 'support:' . $row($pr)['ticket_no'] . ':reminder' && $has($pr, 'Reminder sent (2 days with no reply): In their Pulse; email accepted by the mail server.') && $status($pr) === 'Pending', [$res, $sent, $lines($pr)]);
$S::tick($pdo, null, null, $sendSeam);
$ok('a second pass sends no second reminder', count($sent) === 1);
$back($pr, 60 * 24 * 7 + 5); $res = $S::tick($pdo, null, null, $sendSeam);
$ok('at 7 days it closes with a note (closed_no_reply), the reason on the ticket', $res['closed'] === 1 && $status($pr) === 'Closed' && $has($pr, 'No reply from the requester in 7 days') && strpos((string) $row($pr)['closed_reason'], 'No reply from the requester in 7 days') !== false, $lines($pr));
$pn = $mk('Waiting, no account', ['sender_uid' => null, 'channel' => 'System']); $to($pn, 'Diagnosing'); $S::apply($pdo, $pn, 'pend', ['kind' => 'requester', 'detail' => 'Who?'], 'Maria'); $back($pn, 60 * 24 * 3);
$S::tick($pdo, null, null, $sendSeam); $S::tick($pdo, null, null, $sendSeam);
$ok('a ticket with no account to remind gets one line saying so, once, and no message', $has($pn, 'there is no account to remind') && count(array_filter($lines($pn), fn ($l) => strpos((string) $l['body'], 'Reminder due') !== false)) === 1 && count($sent) === 1);
$pf = $mk('Reminder bounces'); $to($pf, 'Diagnosing'); $S::apply($pdo, $pf, 'pend', ['kind' => 'requester', 'detail' => 'Which?'], 'Maria'); $back($pf, 60 * 24 * 3);
$S::tick($pdo, null, null, $seamOf(['pulse' => 'delivered', 'email' => 'failed', 'detail' => 'No email address on the account']));
$ok('a reminder that failed is said so on the thread (Reminder sent … not delivered), never "delivered"', $has($pf, 'not delivered') && !$has($pf, 'accepted by the mail server'), $lines($pf));
$pd = $mk('Scheduled date'); $to($pd, 'Diagnosing'); $S::apply($pdo, $pd, 'pend', ['kind' => 'date', 'detail' => 'Vendor call', 'until' => gmdate('Y-m-d H:i:s', time() + 3600)], 'Maria');
$S::tick($pdo);
$ok('Pending · Scheduled date before its date: stays', $status($pd) === 'Pending');
$pdo->exec("UPDATE support_tickets SET pending_until = '" . gmdate('Y-m-d H:i:s', time() - 60) . "' WHERE id = $pd");
$res = $S::tick($pdo);
$ok('on its date it resumes where it was (Diagnosing) by itself, with its thread line, pending fields cleared', $status($pd) === 'Diagnosing' && $has($pd, 'The scheduled date came') && $row($pd)['pending_kind'] === '' && $res['resumed'] >= 1, $lines($pd));
$wa = $mk('Waiter'); $to($wa, 'Diagnosing'); $oth = $mk('Waited on'); $to($oth, 'Diagnosing');
$S::link($pdo, $wa, [$oth], 'wait', 'Maria', '', 'waiting for that fix');
$pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = $oth");   // a close that missed the event
$res = $S::tick($pdo);
$ok('Pending · Other ticket: the clock resumes a waiter whose ticket closed without the event reaching it', $status($wa) === 'Diagnosing' && $res['resumed'] >= 1, [$status($wa), $res]);

// ---- 6. registered (R35, R38) ------------------------------------------------------------------------------------------------------------------
require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/Dispatcher.php';
$ok('Scheduler::JOBS lists support_tick on the 5-minute preset with a name and what it does', isset(Scheduler::JOBS['support_tick']) && Scheduler::JOBS['support_tick'][2] === '5min' && strlen(Scheduler::JOBS['support_tick'][1]) > 50);
$ok('it sets itself up in cPanel (AUTO), is Fast in the Dispatcher, never runs on staging, is internal with its event noted (R38)', in_array('support_tick', Scheduler::AUTO, true) && (Dispatcher::CLASS_OF['support_tick'] ?? '') === 'fast' && in_array('support_tick', Scheduler::NOT_ON_STAGING, true) && Scheduler::kind('support_tick') === 'internal' && isset(Scheduler::EVENTS['support_tick']));
$ok('its script exists and runs SupportQueue::tick under Scheduler::run', is_file($app . '/scripts/support_tick.php') && strpos((string) file_get_contents($app . '/scripts/support_tick.php'), "Scheduler::run('support_tick')") !== false && strpos((string) file_get_contents($app . '/scripts/support_tick.php'), 'SupportQueue::tick') !== false);
$ok('PHP 8.0 only (R37): no readonly, enum, or first-class callables in the clock\'s code', !preg_match('/\breadonly\b|\benum\s+\w+\s*\{|\(\.\.\.\)/', (string) file_get_contents($app . '/scripts/support_tick.php')));

echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
