<?php
// #2543 (support queue release 1b): the Details line for who can see a ticket and its ✎ (narrow or widen, with a reason and Undo), the person's
// per-item check of a private ticket in Verifying, and Billing → Finance with the CFO's conditions 1 (a typed card number masked before it is stored)
// and 3 (every full read of a private Billing ticket logged, seen by the CFO and the Founder) (22517). Real classes on MariaDB, SAMPLE DATA (no live data).
// Optional third argument: a folder for the page's HTML at 1280 and 390 (the build's screenshots). PHP 8.0 (R37).
//   php test_support_visibility_details.php <site root copy>/app [<site root copy>/website] [<html out>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? dirname($app) . '/website', '/'); $out = (string) ($argv[3] ?? '');
if (!is_file($app . '/lib/SupportQueue.php') || !is_file($web . '/admin/support-ticket.php')) { fwrite(STDERR, "usage: php test_support_visibility_details.php <site root copy>/app [<site root copy>/website] [<html out>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; if (!$c) $fails++; };
if (!is_file($app . '/admin/support-ticket-visibility.php')) { echo "FAIL release 1b: app/admin/support-ticket-visibility.php is missing\n"; exit(1); }
foreach (['/admin/widgets.php', '/admin/Access.php', '/admin/support-ticket-visibility.php', '/lib/SupportQueue.php', '/lib/SupportRun.php', '/lib/SupportIntake.php'] as $f) require_once $app . $f;
$S = 'SupportQueue'; $R = 'SupportRun';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$R::$staging = false; $R::$runnerState = fn (string $f): ?string => 'active'; $R::$sender = fn (string $ev, array $p) => '';
$ok('the page calls the 1b page', strpos((string) file_get_contents($web . '/admin/support-ticket.php'), 'tv_support_ticket_page_1b(') !== false);

$LOGINS = [
    'inside'  => ['user_id' => 701, 'status' => 'active', 'level' => 'staff', 'department' => 'ops', 'role' => 'Support agent', 'title' => '', 'name' => 'Sample inside', 'email' => ''],
    'outside' => ['user_id' => 702, 'status' => 'active', 'level' => 'executive', 'department' => 'con', 'role' => 'Content editor', 'title' => '', 'name' => 'Sample outside', 'email' => ''],
    'pm'      => ['user_id' => 704, 'status' => 'active', 'level' => 'manager', 'department' => 'ops', 'role' => 'Project Manager', 'title' => '', 'name' => 'Sample PM', 'email' => ''],
    'finance' => ['user_id' => 705, 'status' => 'active', 'level' => 'staff', 'department' => 'fin', 'role' => 'Bookkeeper', 'title' => '', 'name' => 'Sample finance', 'email' => ''],
    'cfo'     => ['user_id' => 707, 'status' => 'active', 'level' => 'executive', 'department' => 'fin', 'role' => 'CFO', 'title' => 'Chief Financial Officer', 'name' => 'Sample CFO', 'email' => ''],
    'sales'   => ['user_id' => 708, 'status' => 'active', 'level' => 'executive', 'department' => 'sal', 'role' => 'Sales lead', 'title' => '', 'name' => 'Sample sales', 'email' => ''],
];
$as = function (?string $who) use ($LOGINS) {
    foreach (['loaded' => true, 'staff' => $who === null ? null : $LOGINS[$who]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); }
};
$text = fn (string $h) => trim(html_entity_decode(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', preg_replace('~<(style|script)\b.*?</\1>~s', '', $h))), ENT_QUOTES | ENT_HTML5));
$reads = fn (int $id) => (SupportQueue::ensureReads($pdo) ?? 0) + (int) $pdo->query('SELECT COUNT(*) FROM support_reads WHERE ticket_id = ' . $id)->fetchColumn();

try {
    foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_reads', 'support_mask_backup', 'control_log', 'admin_permissions'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
    $S::reset(); $S::ensure($pdo); $S::$follow = false;

    // ---- the CFO's condition 1: no card number is stored ---------------------------------------------------------------------------------------
    $ok('(1) a card number (Luhn) is masked to its last four; spaces and dashes too', $S::maskCards('card 4111 1111 1111 1111 was charged') === 'card [card ending 1111, masked] was charged' && $S::maskCards('5500-0000-0000-0004.') === '[card ending 0004, masked].' && $S::maskCards('378282246310005') === '[card ending 0005, masked]');
    $ok('(1) other long numbers are left as typed (a failed Luhn check, a phone, an order number, a date)', $S::maskCards('order 4111111111111112, call 555-123-4567 on 2026-12-25') === 'order 4111111111111112, call 555-123-4567 on 2026-12-25');
    $open = fn (array $in) => $S::open($pdo, $in + ['area' => 'dashboard/support', 'sent_by' => 'Sample', 'priority' => 3], 'Code');
    $B = $open(['channel' => 'Customer', 'category' => 'Billing', 'subject' => 'Charged twice on 4111 1111 1111 1111', 'request' => "My card 4111-1111-1111-1111 was charged twice\nDone when: one charge is refunded as a request\nDone when: the member is told"]);
    $row = $pdo->query("SELECT subject, request, visibility FROM support_tickets WHERE id = $B")->fetch(PDO::FETCH_ASSOC);
    $ok('(1) a new ticket\'s subject and request are stored masked, and it is private', strpos($row['subject'] . $row['request'], '4111') === false || (substr_count($row['subject'] . $row['request'], '4111') === 0), $row);
    $ok('(1) ... with the last four kept for whoever answers it', strpos($row['subject'], '[card ending 1111, masked]') !== false && strpos($row['request'], '[card ending 1111, masked]') !== false && $row['visibility'] === 'restricted', $row);
    $S::line($pdo, $B, 'action', 'Support agent', 'The member repeated 5500 0000 0000 0004', '', '', '', null, '', 'evidence: 5500000000000004');
    $th = implode(' ', array_map(fn ($r) => $r['body'] . ' ' . $r['evidence'], $S::thread($pdo, $B)));
    $ok('(1) a thread line and its evidence are stored masked', strpos($th, '5500') === false && substr_count($th, '[card ending 0004, masked]') === 2, $th);
    $as('pm'); $S::save($pdo, $B, ['subject' => 'Refund 378282246310005', 'reason' => 'card 378282246310005'], 'Sample PM');
    $th = implode(' ', array_column($S::thread($pdo, $B), 'body'));
    $ok('(1) a changed subject and its reason are stored masked', strpos((string) $S::ticket($pdo, $B)['subject'], '3782') === false && strpos($th, '378282246310005') === false, [$S::ticket($pdo, $B)['subject'], $th]);
    // the CTO's 22892/22933: 6a's made_subject (the subject as its maker sent it) is masked as it is written; the ADR manager's 22918 (b): so is a task's evidence
    $SI = 'SupportIntake'; $SI::ensureStaff($pdo);
    $mk = $SI::receive('staff', ['key' => 'sample-1b-made', 'login' => 'Sample PM', 'subject' => 'Paid with 4111 1111 1111 1111', 'request' => 'my card 4111 1111 1111 1111 was charged', 'category' => 'Billing', 'area' => 'dashboard/support', 'priority' => 3,
        '_code' => ['made_by_uid' => 7, 'about_uid' => null, 'about_member' => false, 'sensitive' => '', 'is_test' => 0, 'made_subject' => 'Paid with 4111 1111 1111 1111', 'flags' => []]], $pdo, 'Sample PM');
    $ms = (string) $pdo->query('SELECT CONCAT_WS(" ", subject, request, made_subject) FROM support_tickets WHERE id = ' . (int) $mk['id'])->fetchColumn();
    $ok('(1, 22892) a staff ticket\'s made_subject is stored masked, as its subject and request are', strpos($ms, '4111') === false && substr_count($ms, '[card ending 1111, masked]') === 3, $ms);
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), 'Check the charge', 'task', 'Support agent', 'Queued')")->execute([$B]);
    $tk = (int) $pdo->lastInsertId(); $S::taskDone($pdo, $tk, 'Checked the charge on 5500 0000 0000 0004: one refund requested', 'Support agent');
    $te = (string) $pdo->query("SELECT evidence FROM support_tasks WHERE id = $tk")->fetchColumn();
    $ok('(1, 22918 b) a task done with a card number in its evidence stores it masked', strpos($te, '5500') === false && strpos($te, '[card ending 0004, masked]') !== false, $te);
    $pdo->exec("DELETE FROM support_tasks WHERE id = $tk"); $pdo->exec('DELETE FROM support_thread WHERE ticket_id = ' . (int) $mk['id']); $pdo->exec('DELETE FROM support_tasks WHERE ticket_id = ' . (int) $mk['id']); $pdo->exec('DELETE FROM support_tickets WHERE id = ' . (int) $mk['id']);
    $all = $pdo->query('SELECT CONCAT_WS(" ", t.subject, t.request, h.body, h.evidence) FROM support_tickets t JOIN support_thread h ON h.ticket_id = t.id')->fetchAll(PDO::FETCH_COLUMN);
    // the CTO's Tier 4 (22826): card numbers stored before 1b are masked once, a backup row first (its sha256, never the number), safe twice
    $pdo->exec("INSERT INTO support_tickets (ticket_no, at, channel, category, area, subject, request, status, status_at, due_at, visibility) VALUES ('TRV-OLD-00009', NOW(), 'Customer', 'Billing', 'dashboard/support', 'Old 4111 1111 1111 1111', 'paid with 5500-0000-0000-0004, order 4111111111111112', 'Incoming', NOW(), NOW(), 'restricted')");
    $old = (int) $pdo->lastInsertId(); $pdo->exec("UPDATE support_tickets SET made_subject = 'Old 4111 1111 1111 1111' WHERE id = $old");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, evidence) VALUES (?, NOW(), 'Old task', 'task', 'x', 'Done', 'saw 6011 0009 9013 9424')")->execute([$old]);
    $pdo->prepare("INSERT INTO support_thread (ticket_id, at, kind, agent, body, evidence) VALUES (?, NOW(), 'action', 'x', 'card 378282246310005', '')")->execute([$old]);
    $pdo->exec("DELETE FROM support_mask_backup");
    $c1 = $S::maskStored($pdo); $c2 = $S::maskStored($pdo);
    $o = $pdo->query("SELECT subject, request, made_subject FROM support_tickets WHERE id = $old")->fetch(PDO::FETCH_ASSOC); $oe = (string) $pdo->query("SELECT evidence FROM support_tasks WHERE ticket_id = $old")->fetchColumn();
    $bk = $pdo->query("SELECT tbl, col, old_sha256 FROM support_mask_backup WHERE tbl <> '_done' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $ok('(1, 22826) the one-time pass masks card numbers stored before (5 in 3 rows: subject, request, made_subject, a thread line, a task\'s evidence); an order number is kept; run twice it does nothing', $c1 === 5 && $c2 === 0 && $o['subject'] === 'Old [card ending 1111, masked]' && $o['made_subject'] === 'Old [card ending 1111, masked]' && $oe === 'saw [card ending 9424, masked]' && $o['request'] === 'paid with [card ending 0004, masked], order 4111111111111112' && strpos(implode(' ', array_column($S::thread($pdo, $old), 'body')), '378282') === false, [$c1, $c2, $o, $oe]);
    $ok('(1, 22826) its backup comes first and keeps each old value\'s sha256, never the card number; the count is in the Control log', count($bk) === 5 && in_array('task', array_column($bk, 'tbl'), true) && in_array('made_subject', array_column($bk, 'col'), true) && !preg_grep('/4111|5500|3782/', array_column($bk, 'old_sha256')) && $bk[0]['old_sha256'] === hash('sha256', 'Old 4111 1111 1111 1111') && strpos((string) $pdo->query("SELECT GROUP_CONCAT(what) FROM control_log")->fetchColumn(), '5 card numbers stored before masking were masked in 3 rows') !== false, $bk);
    $pdo->exec("DELETE FROM support_thread WHERE ticket_id = $old"); $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $old"); $pdo->exec("DELETE FROM support_tickets WHERE id = $old");
    $ok('(1) no card number anywhere in the ticket\'s rows', !preg_grep('/4111[ -]?1111|5500[ -]?0000|3782822/', $all), $all);

    // ---- Billing → Finance, and the CFO's condition 3: every full read logged ------------------------------------------------------------------
    $pdo->exec("UPDATE support_tickets SET assigned = 'Support agent', status = 'Resolving' WHERE id = $B");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), 'Answer the member', 'task', 'Support agent', 'Queued')")->execute([$B]);
    $acc = function (int $id, string $who) use ($S, $pdo, $as) { $as($who); return $S::access($pdo, $S::ticket($pdo, $id)); };
    $ok('Billing → Finance: Finance reads a private Billing ticket in full; Sales (an Executive) and Content do not', $acc($B, 'finance') === 'full' && $acc($B, 'sales') === 'outside' && $acc($B, 'outside') === 'outside');
    $ok('Permissions shows Billing → Finance as the default', ($S::permRows()[array_search('support.read.Billing', array_column($S::permRows(), 0))][2]['depts'] ?? []) === ['fin']);
    $page = function (int $id, ?string $who) use ($pdo, $as, $S) { $as($who); return tv_support_ticket_page_1b($pdo, $S::ticket($pdo, $id)); };
    $r0 = $reads($B);
    $as('pm'); $h = tv_support_ticket_page_1b($pdo, $S::ticket($pdo, $B), '', '');
    $ok('fails closed (22847): with no access check, not even the PM gets the ticket: a way back, no words, no read logged', strpos($h, 'its privacy check isn') !== false && strpos($h, 'Back to the support queue') !== false && strpos($h, 'Charged twice') === false && strpos($h, 'Who can see it') === false && $reads($B) === $r0);
    $h = $page($B, 'outside'); $ok('(3) outside staff: the private view, no read logged, no Details line', $reads($B) === $r0 && strpos($h, 'Who can see it') === false && strpos($h, 'Charged twice') === false);
    $h = $page($B, 'finance'); $last = $pdo->query("SELECT who, dept, how FROM support_reads WHERE ticket_id = $B ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $ok('(3) Finance opens it: the read is logged with who, the department and when', $reads($B) === $r0 + 1 && $last === ['who' => 'Sample finance, Bookkeeper', 'dept' => 'fin', 'how' => 'page'], $last);
    $ok('(3) ... and Finance does not see the log (the CFO and the Founder only)', strpos($text($h), 'Full reads') === false);
    $page($B, 'inside'); $page($B, 'pm');
    $h = $page($B, 'cfo'); $tx = $text($h);
    $ok('(3) the CFO sees every full read, its own included, with who and when', $reads($B) === $r0 + 4 && strpos($tx, 'Full reads 4 · logged for the CFO and the Founder') !== false && strpos($tx, 'Sample finance, Bookkeeper (Finance)') !== false && preg_match('/data-tv-time/', $h), $tx);
    $ok('(3) the Founder sees the log; others do not, and a name or title that says CFO is not the role (22826)', $S::readsShown(['founder' => true, 'names' => []]) && !$S::readsShown(['founder' => false, 'names' => ['project manager']]) && !$S::readsShown(['founder' => false, 'names' => ['sample cfo', 'cfo'], 'role' => 'Bookkeeper']) && $S::readsShown(['founder' => false, 'role' => 'CFO']) && $S::readsOf($pdo, $B, ['founder' => false, 'names' => ['bookkeeper']]) === []);
    $P = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'Open staff', 'request' => "x\nDone when: it shows"]);
    $A = $open(['channel' => 'Customer', 'category' => 'Account', 'subject' => 'Member account', 'request' => 'x']);
    $page($P, 'cfo'); $page($A, 'pm');
    $ok('(3) only a private Billing ticket\'s reads are logged (an open ticket, an Account one are not)', $reads($P) === 0 && $reads($A) === 0);

    // ---- the Details line and its ✎ -------------------------------------------------------------------------------------------------------------
    $h = $page($B, 'pm'); $tx = $text($h);
    $ok('Details: "Who can see it" names the people working on it and Billing\'s own reader', strpos($tx, 'Who can see it The people working on it, and Finance (reads Billing)') !== false, mb_substr($tx, 0, 900));
    $ok('Details: the row sits inside the Details table, with ✎ (30px icon, a title)', (bool) preg_match('~id="st-sum".*?<tr><th>Who can see it</th><td class="tr"><span class="tv" id="st-visv">[^<]+</span><button class="st-ic" type="button" data-st="visedit" title="Change who can see it"~s', $h));
    $form = (string) (preg_match('~<div class="st-rf st-vis" id="st-visform" hidden>.*?</div></div>~s', $h, $m) ? $m[0] : '');
    $ok('the PM: every widening choice open (the category\'s reader fixed), a reason, Save and Cancel', $form !== '' && substr_count($form, 'data-vis-dep') === 5 && strpos($form, 'data-vis-dep value="svc"') !== false && !preg_match('/data-vis-dep[^>]*disabled/', $form) && preg_match('/value="staff"(?![^>]*disabled)/', $form) && strpos($form, 'checked disabled>Finance') !== false && strpos($form, 'id="vis-why"') !== false && strpos($form, 'Save who can see it') !== false && strpos($form, 'Cancel') !== false, $form);
    $h = $page($B, 'inside'); $form = (string) (preg_match('~<div class="st-rf st-vis" id="st-visform" hidden>.*?</div></div>~s', $h, $m) ? $m[0] : '');
    $why = 'Only the Project Manager or the Founder lets more people see a ticket';
    $ok('someone else working on it: widening greyed with the reason (R14), narrowing open', substr_count($form, 'disabled title="' . $why . '"') === 5 && substr_count($form, '<small>Only the Project Manager or the Founder adds it</small>') === 5 && preg_match('/value="staff" disabled/', $form) && strpos($form, $why . '.</small>') !== false && preg_match('/value="restricted" checked>/', $form), $form);
    $as('pm'); $r = $R::applyActions($pdo, $B, [['type' => 'set_field', 'field' => 'visibility', 'value' => 'restricted+svc', 'reason' => 'Service answers the account half']], 'Sample PM', 'page')[0];
    $ok('the form\'s value widens through the one applier (the PM), its line kept for Undo', $r['ok'] && (string) $S::ticket($pdo, $B)['visibility_also'] === 'svc', $r);
    $h = $page($B, 'inside'); $form = (string) (preg_match('~<div class="st-rf st-vis" id="st-visform" hidden>.*?</div></div>~s', $h, $m) ? $m[0] : '');
    $ok('the line then names both; the department added can be taken off by someone working on it (narrowing)', strpos($text($h), 'The people working on it, and Finance (reads Billing), and Service') === false && strpos($text($h), 'The people working on it, Finance (reads Billing), and Service') !== false && preg_match('/data-vis-dep value="svc" checked>/', $form), $text($h));
    $as('inside'); $r = $R::applyActions($pdo, $B, [['type' => 'set_field', 'field' => 'visibility', 'value' => 'restricted', 'reason' => 'Service is done']], 'Sample inside', 'page')[0];
    $ok('someone working on it narrows it (Service off)', $r['ok'] && (string) $S::ticket($pdo, $B)['visibility_also'] === '', $r);
    $r = $R::applyActions($pdo, $B, [['type' => 'set_field', 'field' => 'visibility', 'value' => 'staff', 'reason' => 'x']], 'Sample inside', 'page')[0];
    $ok('... and can\'t widen it to all staff (refused with the reason)', !$r['ok'] && strpos($r['line'], $why) !== false && (string) $S::ticket($pdo, $B)['visibility'] === 'restricted', $r);
    $h = $page($P, 'inside');
    $ok('an open ticket: "All staff", and anyone working on it may make it private (no choice greyed)', strpos($text($h), 'Who can see it All staff') !== false && !preg_match('~id="st-visform".*?disabled title="' . preg_quote($why, '~') . '"~s', $h));

    // ---- the person's check of a private ticket in Verifying ------------------------------------------------------------------------------------
    $h = $page($B, 'pm'); $ok('not in Verifying: no check form', strpos($h, 'id="st-check"') === false);
    $pdo->exec("UPDATE support_tickets SET status = 'Verifying' WHERE id IN ($B, $P)");
    $h = $page($B, 'inside'); $tx = $text($h);
    $ok('Verifying, private: "Check each Done-when item", one Go / No-go and evidence per item, before the tasks', strpos($h, 'id="st-check"') !== false && substr_count($h, 'data-vi="') === 2 && substr_count($h, 'data-vi-ev aria-label') === 2 && strpos($tx, '1. one charge is refunded as a request') !== false && strpos($tx, '2. the member is told') !== false  && strpos($h, 'id="st-check"') < strpos($h, 'id="st-tasks"') && strpos($h, 'Record the check') !== false, mb_substr($tx, 0, 600));
    $ok('a Done-when item keeps no "Done when:" prefix (the PM\'s finding), in Done-when now and in the check', $R::doneWhenLines("1. a\nDone when: b\n- done-when: c") === ['a', 'b', 'c'] && substr_count($h, 'Done when: the member is told') === 1 && $R::doneWhenOf($pdo, $S::ticket($pdo, $B))[0] === "one charge is refunded as a request\nthe member is told");   // once: the request as sent
    $ok('Verifying, open to staff: no person\'s form (Verify now, by code)', strpos($page($P, 'inside'), 'id="st-check"') === false);
    $ok('the script posts the same moves the API takes (verify_pass with items; verify_fail with its reason)', strpos($h, 'event:"verify_pass",items:items') !== false && strpos($h, 'event:"verify_fail"') !== false && strpos((string) file_get_contents($web . '/api/support.php'), "\$ev === 'verify_pass' && (string) (\$t['visibility'] ?? 'restricted') !== 'staff'") !== false);
    $items = [['item' => 'one charge is refunded as a request', 'go' => true, 'evidence' => 'thread line 4: a refund request for Jason (0178)'], ['item' => 'the member is told', 'go' => true, 'evidence' => 'reply delivered']];
    $as('inside'); $threw = ''; try { $S::apply($pdo, $B, 'verify_pass', ['items' => $items, 'reason' => 'Checked by a person (a private ticket): every Done-when item Go'], 'Sample inside'); } catch (RuntimeException $x) { $threw = $x->getMessage(); }
    $ok('Record the check, every item Go, no reply delivered: refused in words (the note shows it), nothing moved', strpos($threw, 'reply must be delivered') !== false && (string) $S::ticket($pdo, $B)['status'] === 'Verifying', $threw);
    $S::line($pdo, $B, 'reply', 'Support agent', 'We have asked for the refund.', '', '', '', 1, 'email');
    $threw = ''; try { $S::apply($pdo, $B, 'verify_pass', ['items' => [['item' => 'x', 'go' => true, 'evidence' => '']], 'reason' => 'x'], 'Sample inside'); } catch (RuntimeException $x) { $threw = $x->getMessage(); }
    $ok('an item without evidence is never a Go', $threw !== '' && (string) $S::ticket($pdo, $B)['status'] === 'Verifying', $threw);
    $threw = ''; try { $S::apply($pdo, $B, 'verify_fail', ['reason' => 'Checked by a person (a private ticket): No-go on 2. the member is told: no reply'], 'Sample inside'); } catch (RuntimeException $x) { $threw = $x->getMessage(); }
    $ok('Record the check with a No-go: back to Resolving, its reason on the thread', $threw === '' && (string) $S::ticket($pdo, $B)['status'] === 'Resolving' && strpos(implode(' ', array_column($S::thread($pdo, $B), 'body')), 'No-go on 2. the member is told') !== false, $threw);
    $pdo->exec("UPDATE support_tickets SET status = 'Verifying' WHERE id = $B");
    $threw = ''; try { $S::apply($pdo, $B, 'verify_pass', ['items' => $items, 'reason' => 'Checked by a person (a private ticket): every Done-when item Go'], 'Sample inside'); } catch (RuntimeException $x) { $threw = $x->getMessage(); }
    $ok('Record the check, every item Go: Resolved', $threw === '' && (string) $S::ticket($pdo, $B)['status'] === 'Resolved', $threw);

    // the page's HTML for the build's screenshots (1280 and 390)
    if ($out !== '') {
        @mkdir($out, 0777, true); $pdo->exec("UPDATE support_tickets SET status = 'Verifying' WHERE id = $B");
        foreach (['pm' => 'pm', 'inside' => 'inside', 'cfo' => 'cfo'] as $nm => $w) { $hh = $page($B, $w); file_put_contents($out . '/1b-' . $nm . '.html', '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;background:#E4DCC5;font:15px/1.45 Inter,system-ui,sans-serif}</style></head><body>' . $hh . '<script>document.querySelectorAll("#st-visform").forEach(function(f){f.hidden=false});document.querySelectorAll("#st-reads").forEach(function(d){d.open=true});</script></body></html>'); }
    }
} catch (Throwable $x) { $ok('no exception', false, $x->getMessage() . ' @ ' . basename($x->getFile()) . ':' . $x->getLine()); }
echo $n . ' checks, ' . $fails . " failed\n";
exit($fails ? 1 : 0);
