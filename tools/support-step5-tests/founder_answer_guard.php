<?php
// #2481: a Founder answer is accepted only from Jason's own account, matched by its account id, never by a name. The test Founder (on a POST and on a
// read), any other staff login, and a Founder-level session whose account isn't his are refused, with the reason on the ticket's thread; words relayed
// as someone's (no "mine") are kept as live keeps them (the ADR gate's conditions C and D, move 22294; the CTO's Tier 4 on #2445, move 22122).
// Real classes on MariaDB, SAMPLE DATA, the set-up of founder_wait.php. Writes the copy's pause file, so run it on a copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php founder_answer_guard.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php founder_answer_guard.php <site root copy>/app [<out dir>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
foreach (['/admin/widgets.php', '/admin/support-ticket-console.php', '/admin/Access.php', '/lib/SupportQueue.php', '/lib/SupportRun.php', '/lib/SupportIntake.php'] as $f) require_once $app . $f;
$S = 'SupportQueue'; $R = 'SupportRun';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!method_exists($S, 'founderWait')) { echo "FAIL a wait on Jason never passes the turn: SupportQueue::founderWait is missing\n"; exit(1); }
$R::$staging = false; $R::$runnerState = fn (string $f): ?string => 'active';
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
/** Who is signed in: the real Access, given a staff row instead of a session. */
require_once __DIR__ . '/founder_login.php';   // #2481: the Founder signs in on his own account, found by its id
$as = function (string $level) use ($pdo) { foreach (['loaded' => true, 'staff' => ($level === 'founder' ? tv_founder_account($pdo, 900001) : []) + ['status' => 'active', 'level' => $level, 'department' => 'svc', 'email' => '', 'role' => $level]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); } };
if (($argv[2] ?? '') === 'child') { while (microtime(true) < (float) $argv[3]) usleep(200); $S::derive($pdo, (int) $argv[4]); exit(0); }

$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 900) : '') . "\n"; if (!$c) $fails++; };
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$pause = function (?array $allow) use ($pf) { if ($allow === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode(['why' => 'test: one ticket at a time', 'since' => '2026-12-25T00:00:00Z', 'allow' => $allow])); };
$fresh = function () use ($pdo, $S, &$sent, $pause, $as) { foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t); $S::reset(); $S::ensure($pdo); $sent = []; $pause(null); $as('staff'); $S::$follow = true; };
/** A ticket at rest in $status, no tasks. $esc: the open question that Escalated it. */
$mk = function (string $status, int $tier = 4, string $esc = '', string $resume = '') use ($pdo, $S) {
    $resume = $resume ?: (in_array($status, $S::PHASES, true) ? $status : 'Evaluating');
    $was = $S::$follow; $S::$follow = false;
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => 'dashboard/support', 'subject' => 'Sample', 'request' => "Sample.\nDone when: the page answers", 'sent_by' => 'Sample staff', 'priority' => 2, 'tier' => $tier], 'Code');
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id"); $S::line($pdo, $id, 'status', 'the system', 'Sample move', $resume === 'Diagnosing' ? 'Incoming' : 'Diagnosing', $resume);
    foreach (SupportIntake::stepsFor('Request') as $x) if ($x['part'] !== '' && $x['condition'] === '' && array_search($x['status'], $S::PHASES, true) <= array_search($resume, $S::PHASES, true)) { $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step, evidence, done_at) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, 'Done', '', '', 'Sample evidence', '2026-12-24 00:00:00')")->execute([$id, $x['part'], $x['action'], $x['agent']]); $S::line($pdo, $id, 'action', 'the system', 'Task added: ' . $x['part']); }   // its playbook's steps so far are done
    $pdo->exec("UPDATE support_tickets SET status = '$status', tier = $tier, due_at = '2027-01-10 00:00:00', assigned = 'Project Manager', resume_status = '" . ($status === 'Escalated' ? $resume : '') . "' WHERE id = $id");
    if ($status === 'Escalated') $S::line($pdo, $id, 'status', 'the Project Manager', 'Escalated: ' . $esc . ' (now tier ' . $S::TIERS[$tier] . ')', $resume, 'Escalated', '', null, '', '{"question":"open","to":"x"}');
    $S::$follow = $was; return $id;
};
$task = function (int $id, string $words, string $agent = 'Support agent', string $st = 'Done', string $action = 'task') use ($pdo, $S) {
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step, evidence, done_at) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, '', '', ?, ?)")->execute([$id, $words, $action, $agent, $st, $st === 'Done' ? 'Sample evidence' : '', $st === 'Done' ? gmdate('Y-m-d H:i:s') : null]);
    $t = (int) $pdo->lastInsertId(); $S::line($pdo, $id, 'action', 'the system', 'Task added: ' . $words); return $t;
};
$ask = fn (int $id, int $t, string $q, string $to = 'Jason', string $who = 'CEO') => $R::applyActions($pdo, $id, [['type' => 'question', 'task_id' => $t, 'to' => $to, 'question' => $q]], $who, 'agent');
$act = fn (int $id, array $a, string $who = 'Sample staff', string $src = 'page') => $R::applyActions($pdo, $id, [$a], $who, $src)[0];
$rule = function (int $id, string $text, $brief = null) use ($act, $as) { $as('founder'); $r = $act($id, ['type' => 'ruling', 'mine' => 1, 'text' => $text] + ($brief === null ? [] : ['brief' => $brief]), 'Jason'); $as('staff'); return $r; };
$tk = fn (int $id) => $S::ticket($pdo, $id); $k = fn (int $t) => $R::task($pdo, $t);
$is = fn (int $id) => $tk($id)['status'] . ($tk($id)['pending_kind'] !== '' ? ' · ' . $tk($id)['pending_kind'] : '');
$lines = fn (int $id, string $like = '%') => $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like) . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$count = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
$ANS = 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier IV: decided here, never sent to Jason), record the answer, and the work goes on.';
$ANS5 = 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier V: a Founder ruling, sent to Jason as a Decision Brief)';
$Q = 'Decision (nothing changes on the site yet): approve the draft as the Done-when asks? Yes closes the ticket; or name what to change.';
/** Ticket 5's shape: Escalated at Tier IV by the clock, two briefs asking Jason. [ticket, first brief, the answer task's brief] */
$five = function (int $tier = 4) use ($mk, $task, $ask, $ANS, $Q, $S) { $S::$follow = false; $id = $mk('Escalated', $tier, 'which draft'); $task($id, 'Draft it'); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $b = $task($id, $ANS, 'CEO', 'Running', 'decide'); $ask($id, $a, $Q); $S::$follow = true; $ask($id, $b, 'Decision (nothing changes on the site yet): approve the second draft?', 'Jason (via the CEO, Decision Brief, Tier 5)'); return [$id, $a, $b]; };
$packetOf = fn (int $t) => implode("\n", $R::packet($pdo, $k($t))['ticket']['rulings']);
$out = rtrim($argv[2] ?? '', '/');
$page = function (int $id, string $level) use ($pdo, $as, $tk) { $as($level); $h = tv_support_ticket_page($pdo, $tk($id)); $as('staff'); return $h; };
$js = realpath(dirname($app) . '/website/js');
$save = function (string $name, string $html) use ($out, $js) { if ($out === '') return; @mkdir($out, 0777, true); file_put_contents("$out/$name.html", '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>.tv-ask-lb{--tv-canvas:#E4DCC5;--tv-card-a:#F6F1E4;--tv-card-b:#F6F1E4;--tv-ink:#2A1D14}body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.tv-bleed{margin:0}.wrap{max-width:1240px;margin:0 auto;padding:60px 16px 90px}@media(max-width:767px){.wrap{padding:60px 3px 90px}}</style><script src="file://' . $js . '/tv-time.js"></script><script src="file://' . $js . '/tv-ask.js"></script></head><body><div class="wrap">' . $html . '</div></body></html>'); };
$text = fn (string $h) => html_entity_decode(preg_replace('/\s+/', ' ', strip_tags(preg_replace('~<(style|script)\b.*?</\1>~s', '', $h))), ENT_QUOTES | ENT_HTML5);

require_once __DIR__ . '/founder_login.php'; require_once $app . '/lib/StaffLogin.php';
if (!method_exists($R, 'founderAccounts')) { echo "FAIL a Founder answer isn't matched to his own account: SupportRun::founderAccounts is missing\n"; exit(1); }
$own = fn (int $id) => $R::ownRulings($pdo, $id);
$wait1 = function () use ($fresh, $mk, $task, $ask, $is) { $fresh(); $id = $mk('Evaluating', 3); $a = $task($id, 'Decision Brief to Jason: approve the draft', 'CEO', 'Running', 'decide'); $ask($id, $a, 'approve the draft?'); return [$id, $a]; };
$mine = fn (int $id, int $a, string $who, string $why = '') => $act($id, ['type' => 'ruling', 'mine' => 1, 'text' => 'Yes, approve it.', 'brief' => $a] + ($why !== '' ? ['reason' => $why] : []), $who);
$refused = function (int $id, array $r, string $who, string $why) use ($lines) { return !$r['ok'] && strpos($r['line'], 'Refused (page, ' . $who . '): ruling: ' . $why) === 0 && ($l = $lines($id, 'Refused (page, ' . $who . '): ruling: %')) && end($l)['body'] === $r['line']; };
$NO = 'Only Jason\'s own login records his answer, so nothing was recorded as his.';
$TEST = StaffLogin::founderTestWhy('A Founder answer');

try {
    foreach (['staff_accounts', 'users'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);   // sample accounts only: his own and the test Founder's
    // ---- his own account ------------------------------------------------------------------------------------------------------------------
    [$id, $a] = $wait1(); $ok('the ticket waits for Jason', $is($id) === 'Pending · founder', $is($id));
    $as('founder'); $ok('his own account: the door is open', $R::onFounderLogin() && $R::founderRefusal() === '' && tv_support_founder($pdo, $tk($id))['jason'] === true);
    $r = $mine($id, $a, 'Jason'); $as('staff');
    $ok('his own account: his answer is recorded as his, with no reason asked', $r['ok'] && count($own($id)) === 1 && $is($id) !== 'Pending · founder', [$r['line'], $is($id)]);
    $ok('his accounts are read from the database by id: one, his user', array_values($R::founderAccounts($pdo)) === [900001], $R::founderAccounts($pdo));

    // ---- the test Founder, on a POST ------------------------------------------------------------------------------------------------------
    [$id, $a] = $wait1(); $tf = tv_test_founder_login($pdo, $app, 'POST'); tv_sign_in($tf);
    $ok('the test Founder on a POST: refused at the door, with the test Founder\'s reason', !$R::onFounderLogin() && $R::founderRefusal() === $TEST && mb_strlen($TEST) <= 300, $R::founderRefusal());
    $r = $mine($id, $a, 'Test Founder', 'it is fine');
    $ok('the test Founder on a POST: its answer is refused, the reason is on the thread and in the answer', $refused($id, $r, 'Test Founder', $TEST) && $own($id) === [] && $is($id) === 'Pending · founder', $r['line']);
    $r = $mine($id, $a, 'Test Founder');
    $ok('the test Founder without a reason: refused for the login, never let through as his (not "Say why")', $refused($id, $r, 'Test Founder', $TEST) && strpos($r['line'], 'Say why') === false && $own($id) === [], $r['line']);
    $r = $act($id, ['type' => 'ruling', 'text' => 'Yes, approve it.', 'by' => 'Jason', 'said_at' => '2026-12-25 10:00', 'reason' => 'relayed'], 'Test Founder');
    $ok('the test Founder relaying "by Jason" words: kept as live keeps them, never his approval', $r['ok'] && strpos($r['line'], 'it isn\'t Jason\'s approval') !== false && ($R::undoOf($lines($id, 'Applied (page, Test Founder): ruling:%')[0]) ?? [])['own'] === false && empty($R::undoOf($lines($id, 'Applied (page, Test Founder): ruling:%')[0])['login']) && $own($id) === [], $r['line']);

    // ---- the test Founder, on a read ------------------------------------------------------------------------------------------------------
    $tf = tv_test_founder_login($pdo, $app, 'GET'); tv_sign_in($tf);
    $ok('the test Founder on a read: the Founder\'s pages open, but it is not his account', Access::isFounder() && !$R::onFounderLogin() && $R::founderRefusal() === $TEST);
    $f = tv_support_founder($pdo, $tk($id)); $h = tv_support_ticket_page($pdo, $tk($id));
    $ok('the test Founder on a read: his answer form isn\'t offered; the note every other login sees is', $f['jason'] === false && strpos($h, 'id="rl-note"') !== false && strpos($text($h), 'Only Jason\'s own ruling, on his own login, answers this ticket') !== false, $f['jason']);
    $r = $mine($id, $a, 'Test Founder', 'x'); $ok('the test Founder on a read: refused too', $refused($id, $r, 'Test Founder', $TEST) && $own($id) === [], $r['line']);

    // ---- another staff login -------------------------------------------------------------------------------------------------------------
    foreach (['executive', 'staff'] as $lv) { $as($lv); $r = $mine($id, $a, 'Sample ' . $lv, 'x'); $as('staff');
        $ok("another staff login ($lv): refused with the reason and the ticket's link", $refused($id, $r, 'Sample ' . $lv, $NO . ' If he gave you his answer, ask him to record it himself: ' . $R::ticketLink($id)) && $own($id) === [], $r['line']); }

    // ---- a name without his account -------------------------------------------------------------------------------------------------------
    $jason = tv_founder_account($pdo);
    foreach (['no account id' => ['name' => 'Jason'], 'an id that is no account' => ['id' => 999999, 'user_id' => 900001, 'name' => 'Jason'], 'his id with another user' => ['id' => (int) $jason['id'], 'user_id' => 7, 'name' => 'Jason'], 'his user with another id' => ['id' => (int) $jason['id'] + 50, 'user_id' => 900001, 'name' => 'Jason (the Founder)']] as $case => $row) {
        tv_sign_in($row + ['status' => 'active', 'level' => 'founder', 'role' => 'owner', 'department' => '', 'email' => 'jason@sample.test']);
        $r = $mine($id, $a, 'Jason', 'x'); $ok("a Founder-level session named Jason, $case: refused", Access::isFounder() && !$R::onFounderLogin() && $refused($id, $r, 'Jason', $NO) && $own($id) === [], $r['line']);
    }
    $pdo->exec("UPDATE users SET is_test = 1 WHERE id = 900001"); $as('founder');
    $ok('his row marked a test user: not his account (fail closed)', $R::founderAccounts($pdo) === [] && !$R::onFounderLogin());
    $pdo->exec("UPDATE users SET is_test = 0 WHERE id = 900001"); $pdo->exec("UPDATE staff_accounts SET email = 'check+staff-x@traversence.com' WHERE user_id = 900001");
    $ok('his row with a test address: not his account', $R::founderAccounts($pdo) === [] && !$R::onFounderLogin());
    $pdo->exec("UPDATE staff_accounts SET email = 'founder@sample.test', status = 'ended' WHERE user_id = 900001"); $ok('his row ended: not his account', !$R::onFounderLogin());
    $pdo->exec("UPDATE staff_accounts SET status = 'active' WHERE user_id = 900001"); $pdo->exec('RENAME TABLE staff_accounts TO staff_accounts_x');
    $ok('the accounts can\'t be read: refused, never allowed', $R::founderAccounts($pdo) === [] && !$R::onFounderLogin()); $pdo->exec('RENAME TABLE staff_accounts_x TO staff_accounts');
    $ok('his account again: the door is open', $R::onFounderLogin()); $as('staff');
    // ---- the stated assumption: one such row is his (the Project Manager's condition, move 22298) ---------------------------------------
    $many = fn () => $count("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE '%founder-accounts-many%'");
    $ok('one Founder-level row: no system ticket', $many() === 0);
    $pdo->exec("INSERT INTO users (id, email, display_name) VALUES (900003, 'other@sample.test', 'Sample Other')"); $pdo->exec("INSERT INTO staff_accounts (user_id, staff_id, name, email, role, level, department, status) VALUES (900003, 'SF2', 'Sample Other', 'other@sample.test', 'owner', 'founder', '', 'active')");
    $p = new ReflectionProperty($R, 'manyTold'); $p->setAccessible(true); $p->setValue(null, false);
    $as('founder'); $acc = $R::founderAccounts($pdo); $R::founderAccounts($pdo);
    $t = $pdo->query("SELECT * FROM support_tickets WHERE intake_key LIKE '%founder-accounts-many%'")->fetchAll(PDO::FETCH_ASSOC);
    $ok('two Founder-level rows: code opens one system ticket that says so, and his own account still answers', count($t) === 1 && count($acc) === 2 && strpos((string) $t[0]['subject'] . ' ' . (string) $t[0]['request'], 'More than one staff login counts as Jason') !== false && $R::onFounderLogin(), [$t, $acc]);
    $p->setValue(null, false); $R::founderAccounts($pdo); $ok('asked again while that ticket is open: still one', $many() === 1);
    $pdo->exec("UPDATE staff_accounts SET status = 'ended' WHERE user_id = 900003"); $as('staff');
    tv_sign_in(null); $ok('nobody signed in: refused', !$R::onFounderLogin() && $R::founderRefusal() === $NO);

    // ---- words relayed by another login stay as live keeps them (condition C) -----------------------------------------------------------------
    $as('executive'); $r = $act($id, ['type' => 'ruling', 'text' => 'Go on.', 'by' => 'Jason', 'said_at' => '2026-12-25 10:00', 'reason' => 'he said so'], 'Sample executive'); $as('staff');
    $u = $R::undoOf($lines($id, 'Applied (page, Sample executive): ruling:%')[0] ?? []) ?? [];
    $ok('"by Jason" from another login: kept, marked not his approval, no direction', $r['ok'] && strpos($r['line'], 'passed on by Sample executive') !== false && ($u['own'] ?? null) === false && empty($u['direction']) && empty($u['login']), [$r['line'], $u]);
    $fresh(); $id = $mk('Evaluating', 2); $as('founder'); $r = $act($id, ['type' => 'ruling', 'text' => 'Ship the fix today.', 'by' => 'Jason', 'said_at' => '2026-12-25 10:00', 'reason' => 'my direction'], 'Jason'); $as('staff');
    $u = $R::undoOf($lines($id, 'Applied (page, Jason): ruling:%')[0] ?? []) ?? [];
    $ok('his own account, unasked, "by Jason": his direction, as live', $r['ok'] && !empty($u['direction']) && !empty($u['login']), [$r['line'], $u]);
    $tf = tv_test_founder_login($pdo, $app, 'POST'); tv_sign_in($tf); $r = $act($id, ['type' => 'ruling', 'text' => 'Ship the fix today.', 'by' => 'Jason', 'said_at' => '2026-12-25 10:00', 'reason' => 'x'], 'Test Founder'); $as('staff');
    $l = $lines($id, 'Applied (page, Test Founder): ruling:%'); $u = $R::undoOf($l[0] ?? []) ?? [];
    $ok('the test Founder, unasked, "by Jason": never his direction', $r['ok'] && empty($u['direction']) && empty($u['login']), [$r['line'], $u]);
} catch (Throwable $x) { $ok('the test ran to its end', false, get_class($x) . ': ' . $x->getMessage() . ' at ' . basename($x->getFile()) . ':' . $x->getLine()); }
finally { if ($kept !== null) file_put_contents($pf, $kept); else @unlink($pf); }
echo ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n"; exit($fails ? 1 : 0);
