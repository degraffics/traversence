<?php
// #2525 (support queue release 1 of 7): who can see a ticket. The CTO's Tier IV 22279, 22285 and 22313; design #2487 v5 (x-private, new-made-member,
// list-filter). Four fixes, each tested with a test login inside the ticket and one outside it:
//   (a) the stored setting exists before any member's ticket can be saved; (b) a restricted ticket is logged by its number only; (c) its maker sees
//   what they sent and nothing added later; (d) staff outside it get only its number, status, owner and the sentence, on the page, the list, search,
//   related tickets and the API.
// Plus: narrowing and widening with a reason and Undo (only the PM and the Founder widen or undo), and a restricted ticket's task never sent to the
// public task job. Real classes on MariaDB, SAMPLE DATA (no live data). Lifts the copy's pause file for one call (and puts it back), so run it on a copy
// of the site, never the live folder. PHP 8.0 (R37).
//   php test_support_visibility.php <site root copy>/app [<site root copy>/website]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? dirname($app) . '/website', '/');
if (!is_file($app . '/lib/SupportQueue.php') || !is_file($web . '/api/support.php')) { fwrite(STDERR, "usage: php test_support_visibility.php <site root copy>/app [<site root copy>/website]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$user = getenv('MYSQL_TEST_USER') ?: 'root'; $pass = getenv('MYSQL_TEST_PASS') ?: '';
putenv('TV_TEST=1');
foreach (['/admin/widgets.php', '/admin/support-ticket-console.php', '/admin/Access.php', '/lib/SupportQueue.php', '/lib/SupportRun.php', '/lib/SupportIntake.php'] as $f) require_once $app . $f;
$S = 'SupportQueue'; $R = 'SupportRun';
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 600) : '') . "\n"; if (!$c) $fails++; };
if (!method_exists($S, 'access')) { echo "FAIL who can see a ticket: SupportQueue::access is missing\n"; exit(1); }
$R::$staging = false; $R::$runnerState = fn (string $f): ?string => 'active';
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; };

// The test logins (sample staff rows; Access reads them as the signed-in login). "inside" holds a task on the member's ticket; "outside" is an Executive
// in another department, so the Executive bypass of Access::can() is tested too.
$LOGINS = [
    'inside'  => ['user_id' => 601, 'status' => 'active', 'level' => 'staff', 'department' => 'ops', 'role' => 'Support agent', 'title' => '', 'name' => 'Sample inside', 'email' => ''],
    'outside' => ['user_id' => 602, 'status' => 'active', 'level' => 'executive', 'department' => 'con', 'role' => 'Content editor', 'title' => '', 'name' => 'Sample outside', 'email' => ''],
    'maker'   => ['user_id' => 603, 'status' => 'active', 'level' => 'staff', 'department' => 'sal', 'role' => 'Sales rep', 'title' => '', 'name' => 'Sample maker', 'email' => ''],
    'pm'      => ['user_id' => 604, 'status' => 'active', 'level' => 'manager', 'department' => 'ops', 'role' => 'Project Manager', 'title' => '', 'name' => 'Sample PM', 'email' => ''],
    'finance' => ['user_id' => 605, 'status' => 'active', 'level' => 'staff', 'department' => 'fin', 'role' => 'Bookkeeper', 'title' => '', 'name' => 'Sample finance', 'email' => ''],
    'service' => ['user_id' => 606, 'status' => 'active', 'level' => 'staff', 'department' => 'svc', 'role' => 'Service desk', 'title' => '', 'name' => 'Sample service', 'email' => ''],
];
$as = function (?string $who) use ($LOGINS) {
    foreach (['loaded' => true, 'staff' => $who === null ? null : $LOGINS[$who]] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); }
};
$text = fn (string $h) => trim(html_entity_decode(preg_replace('/\s+/', ' ', preg_replace('/<[^>]+>/', ' ', preg_replace('~<(style|script)\b.*?</\1>~s', '', $h))), ENT_QUOTES | ENT_HTML5));
$log = fn () => implode("\n", $pdo->query('SELECT what FROM control_log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
$act = fn (int $id, array $a, string $who) => $R::applyActions($pdo, $id, [$a], $who, 'page')[0];

try {
    // ---- (a) the stored setting exists before any member's ticket can be saved -------------------------------------------------------------------
    foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'control_log', 'admin_permissions'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
    $S::reset(); $S::ensure($pdo);
    // a ticket table from before the setting: one member's ticket, one staff ticket, one with a member's requester account
    $pdo->exec('ALTER TABLE support_tickets DROP COLUMN visibility, DROP COLUMN visibility_also, DROP COLUMN about_uid, DROP COLUMN made_by_uid');
    $ok('(a) without the setting, its check says so', !$S::visibilityReady($pdo));
    $S::$follow = false;
    $threw = ''; try { $S::open($pdo, ['channel' => 'Customer', 'category' => 'Account', 'area' => 'dashboard/support', 'subject' => 'SECRET-EARLY', 'request' => 'x', 'sent_by' => 'A member'], 'Code'); } catch (RuntimeException $x) { $threw = $x->getMessage(); }
    $ok('(a) a member\'s ticket is refused while the setting is missing, nothing saved', $threw !== '' && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject = 'SECRET-EARLY'")->fetchColumn() === 0, $threw);
    $pdo->exec("INSERT INTO support_tickets (ticket_no, at, channel, category, area, subject, request, status, status_at, due_at) VALUES
        ('TRV-OLD-00001', NOW(), 'Customer', 'Account', 'dashboard/support', 'Old member', 'x', 'Incoming', NOW(), NOW()),
        ('TRV-OLD-00002', NOW(), 'Staff', 'Request', 'dashboard/support', 'Old staff', 'x', 'Incoming', NOW(), NOW())");
    $pdo->exec("INSERT INTO support_tickets (ticket_no, at, channel, category, area, subject, request, sender_uid, status, status_at, due_at) VALUES ('TRV-OLD-00003', NOW(), 'Agent', 'Request', 'dashboard/support', 'Old agent', 'x', 77, 'Incoming', NOW(), NOW()), ('TRV-OLD-00004', NOW(), 'Audit', 'Account', 'dashboard/support', 'Old member account', 'x', 0, 'Incoming', NOW(), NOW())");
    $S::reset(); $S::ensure($pdo); $S::reset(); $S::ensure($pdo);   // safe twice
    $v = $pdo->query("SELECT ticket_no, visibility FROM support_tickets WHERE ticket_no LIKE 'TRV-OLD-%' ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
    $ok('(a) the migration adds the setting, safe twice; a member\'s old ticket, one with a requester account (ADR condition 1) and an old Account ticket (22519 (8)) stay restricted, the others open to staff', $S::visibilityReady($pdo) && $v === ['TRV-OLD-00001' => 'restricted', 'TRV-OLD-00002' => 'staff', 'TRV-OLD-00003' => 'restricted', 'TRV-OLD-00004' => 'restricted'], $v);
    $pdo->exec("INSERT INTO support_tickets (ticket_no, at, channel, category, area, subject, request, status, status_at, due_at) VALUES ('TRV-RAW-00001', NOW(), 'Staff', 'Request', 'dashboard/support', 'Raw', 'x', 'Incoming', NOW(), NOW())");
    $ok('(a) a row written without the setting fails closed (restricted)', (string) $pdo->query("SELECT visibility FROM support_tickets WHERE ticket_no = 'TRV-RAW-00001'")->fetchColumn() === 'restricted');
    $pdo->exec("DELETE FROM support_tickets WHERE ticket_no LIKE 'TRV-%-0000_'");

    $open = fn (array $in) => $S::open($pdo, $in + ['area' => 'dashboard/support', 'sent_by' => 'Sample', 'priority' => 3], 'Code');
    $A = $open(['channel' => 'Customer', 'category' => 'Account', 'subject' => 'SECRET-SUBJ-A hours wrong', 'request' => "SECRET-REQ-A the member's hours\nDone when: they show"]);
    $B = $open(['channel' => 'Business', 'category' => 'Billing', 'subject' => 'SECRET-SUBJ-B a charge', 'request' => 'SECRET-REQ-B']);
    $M = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'SECRET-SUBJ-M about a member', 'request' => 'SECRET-REQ-M what I sent', 'about_member' => true, 'made_by_uid' => 603]);
    $U = $open(['channel' => 'Staff', 'category' => 'Account', 'subject' => 'SECRET-SUBJ-U member account', 'request' => 'x', 'about_uid' => 9001]);
    $X = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'SECRET-SUBJ-X held words', 'request' => 'x', 'sensitive' => true]);
    $ok('(a) a ticket whose words the intake check held is restricted too', (string) $pdo->query("SELECT visibility FROM support_tickets WHERE id = $X")->fetchColumn() === 'restricted'); $pdo->exec("DELETE FROM support_tickets WHERE id = $X");
    $P = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'Open staff hours wrong', 'request' => 'Open request']);
    $vis = fn (int $id) => (string) $pdo->query("SELECT visibility FROM support_tickets WHERE id = $id")->fetchColumn();
    $ok('(a) a member\'s ticket is restricted from its first save (Customer, Business, about a member, a member\'s account); a staff ticket is open to staff', $vis($A) === 'restricted' && $vis($B) === 'restricted' && $vis($M) === 'restricted' && $vis($U) === 'restricted' && $vis($P) === 'staff');
    $pdo->exec("UPDATE support_tickets SET assigned = 'Support agent', status = 'Resolving' WHERE id = $A");
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), 'Find why the hours do not show', 'task', 'Support agent', 'Queued')")->execute([$A]);
    $S::line($pdo, $M, 'action', 'Support agent', 'LATER-WORDS the member account details');
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, evidence) VALUES (?, UTC_TIMESTAMP(), 'LATER-TASK look it up', 'task', 'Support agent', 'Done', 'LATER-RESULT')")->execute([$M]);
    $tk = fn (int $id) => $S::ticket($pdo, $id);

    // ---- who reads it -------------------------------------------------------------------------------------------------------------------------
    $acc = function (int $id, ?string $who) use ($S, $pdo, $tk, $as) { $as($who); return $S::access($pdo, $tk($id)); };
    $ok('inside (holds a task) and the PM read A in full; outside staff (an Executive) do not; signed out, nothing', $acc($A, 'inside') === 'full' && $acc($A, 'pm') === 'full' && $acc($A, 'outside') === 'outside' && $acc($A, null) === 'outside');
    $ok('the category\'s department reads it (Account → Service; Billing → Finance since 1b, #2543, with the CFO\'s conditions built); the other department does not', $acc($A, 'service') === 'full' && $acc($B, 'finance') === 'full' && $acc($A, 'finance') === 'outside' && $acc($B, 'service') === 'outside');
    $ok('the maker of M sees it as its maker; a staff ticket is open to everyone', $acc($M, 'maker') === 'maker' && $acc($M, 'outside') === 'outside' && $acc($P, 'outside') === 'full' && $acc($P, null) === 'full');
    $ok('Permissions lists who reads each category and who widens', count(array_filter($S::permRows(), fn ($r) => strpos($r[0], 'support.read.') === 0)) === count($S::CATEGORIES) && in_array('support.visibility', array_column($S::permRows(), 0), true));

    // ---- (d) the page -------------------------------------------------------------------------------------------------------------------------
    $page = function (int $id, ?string $who) use ($pdo, $tk, $as, $text) { $as($who); return $text(tv_support_ticket_page($pdo, $tk($id))); };
    $out = $page($A, 'outside'); $no = (string) $tk($A)['ticket_no'];
    $ok('(d) page, outside: the number, Status, Assigned and the sentence, nothing else', strpos($out, $no) !== false && strpos($out, 'Status Resolving') !== false && strpos($out, 'Assigned Support agent') !== false && strpos($out, $S::PRIVATE_LINE) !== false && strpos($out, 'SECRET') === false && strpos($out, 'Account') === false && strpos($out, 'Customer') === false, $out);
    $in = $page($A, 'inside');
    $ok('(d) page, inside: the whole ticket', strpos($in, 'SECRET-SUBJ-A') !== false && strpos($in, 'SECRET-REQ-A') !== false && strpos($in, $S::PRIVATE_LINE) === false);
    $ok('(d) page, signed out: nothing about the ticket', strpos($page($A, null), 'SECRET') === false);
    // ---- (c) the maker ------------------------------------------------------------------------------------------------------------------------
    $out3 = rtrim($argv[3] ?? '', '/');   // a third argument: the private and maker pages as HTML, for the comparison with the mockup at 1280 and 390
    if ($out3 !== '') { @mkdir($out3, 0777, true); $js = realpath(dirname($app) . '/website/js'); foreach (['x-private' => [$A, 'outside'], 'new-made-member' => [$M, 'maker'], 'list-filter' => [0, 'outside']] as $nm => [$tid, $w]) { $as($w); $hh = $tid ? tv_support_ticket_page($pdo, $tk($tid)) : tv_admin_mod_support($pdo);
        file_put_contents("$out3/$nm.html", '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.wrap{max-width:1240px;margin:0 auto;padding:24px 16px}@media(max-width:767px){.wrap{padding:16px 3px}}</style><script src="file://' . $js . '/tv-ask.js"></script></head><body><div class="wrap">' . $hh . '</div></body></html>'); } }
    $mk = $page($M, 'maker');
    $ok('(c) the maker sees what they sent (subject, request), its number, status and owner, and the sentence', strpos($mk, 'SECRET-SUBJ-M') !== false && strpos($mk, 'SECRET-REQ-M') !== false && strpos($mk, $S::MAKER_LINE) !== false && strpos($mk, 'Status Incoming') !== false, $mk);
    $ok('(c) the maker view has its Next line and Back to the list (new-made-member)', strpos($mk, 'Next: the Project Manager picks it up') !== false && strpos($mk, 'Back to the list') !== false, $mk);
    $ok('(c) and nothing added later: no thread line, task or result', strpos($mk, 'LATER-') === false && strpos($mk, 'Received') === false, $mk);
    $ok('(c) others outside M see only the private view', strpos($page($M, 'outside'), 'SECRET') === false);
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), 'Sales follow-up', 'task', 'Sales rep', 'Queued')")->execute([$M]);
    $ok('(c) a maker who holds one of its tasks reads it as a working role', $acc($M, 'maker') === 'full' && strpos($page($M, 'maker'), 'LATER-WORDS') !== false);
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $M AND agent = 'Sales rep'");

    // ---- (d) the list, search, filters and sort -------------------------------------------------------------------------------------------------
    $list = function (?string $who, array $f = []) use ($pdo, $S, $as) { $as($who); return $S::listPage($pdo, $f + ['status' => 'open'], 50, 0); };
    $L = $list('outside'); $row = array_values(array_filter($L['rows'], fn ($r) => (int) $r['id'] === $A))[0] ?? [];
    $ok('(d) list, outside: A\'s row has its number, status and owner, marked private, nothing else', ($row['ticket_no'] ?? '') === $no && $row['status'] === 'Resolving' && $row['assigned'] === 'Support agent' && !empty($row['private']) && $row['subject'] === '' && (string) $row['request'] === '' && $row['category'] === '' && $row['last'] === null, $row);
    $ok('(d) list, outside: private rows sit last, either way a column sorts, and are counted', (function () use ($list) { foreach (['asc', 'desc'] as $d) foreach (['subject', 'badge', 'ticket'] as $s) { $p = array_map(fn ($r) => (int) !empty($r['private']), $list('outside', ['sort' => $s, 'dir' => $d])['rows']); if ($p !== array_values(array_merge(array_filter($p, fn ($x) => !$x), array_filter($p, fn ($x) => $x)))) return false; } return true; })() && $L['private'] === 4, $L['private']);
    $ok('(d) search, outside: hidden words never match (subject "SECRET"; category Account, Billing; priority; date)', $list('outside', ['subject' => 'SECRET'])['total'] === 0 && $list('outside', ['category' => 'Billing'])['total'] === 0 && count(array_filter($list('outside', ['category' => 'Account'])['rows'], fn ($r) => !empty($r['private']))) === 0 && $list('outside', ['priority' => 3])['rows'] && count(array_filter($list('outside', ['priority' => 3])['rows'], fn ($r) => !empty($r['private']))) === 0 && $list('outside', ['date' => gmdate('Y-m-d')])['total'] === 1);
    $ok('(d) search, outside: a private ticket is found by its number', $list('outside', ['ticket' => substr($no, -5)])['total'] === 1);
    $ok('(d) search, inside: the tickets they work (A, and M by its task) are found by their words, the others stay private', $list('inside', ['subject' => 'SECRET'])['total'] === 2 && empty($list('inside')['rows'][0]['private']));
    $as('outside'); $html = $text(tv_admin_mod_support($pdo));
    $ok('(d) the list page, outside: no hidden word, the sentence in place, "N private" in the status splits, 4 in all', strpos($html, 'SECRET') === false && strpos($html, $S::PRIVATE_LINE) !== false && array_sum(array_map('intval', preg_match_all('/(\d+) private/', $html, $pm) ? $pm[1] : [])) === 4, mb_substr($html, 0, 600));   // #2526: counted in each status's split ("Incoming 4: 3 private"), 4 in all
    $as('pm'); $ok('(d) the list page, PM: everything', strpos($text(tv_admin_mod_support($pdo)), 'SECRET-SUBJ-A') !== false);

    // ---- (d) related tickets and likely duplicates ----------------------------------------------------------------------------------------------
    $S::link($pdo, $P, [$A], 'group', 'Sample', '', 'the same hours');
    $as('outside'); $rel = $S::related($pdo, $P); $ln = $rel['Linked'][0] ?? [];
    $ok('(d) related, outside: a linked private ticket shows by its number only; Same Area / Category never list it', ($ln['ticket_no'] ?? '') === $no && !empty($ln['private']) && $ln['subject'] === '' && !in_array($A, array_map(fn ($r) => (int) $r['id'], array_merge($rel['Same Area'] ?? [], $rel['Same Category'] ?? [])), true), $rel);
    $relPage = $page($P, 'outside');
    $ok('(d) the related panel on an open ticket, outside: no hidden word', strpos($relPage, 'SECRET') === false);
    $as('inside'); $rel = $S::related($pdo, $P);
    $ok('(d) related, inside: the linked ticket in full', ($rel['Linked'][0]['subject'] ?? '') === 'SECRET-SUBJ-A hours wrong');
    $ok('(d) a ticket open to staff is never matched as a duplicate of a private one', !in_array($A, array_map(fn ($r) => (int) $r['id'], $S::duplicates($pdo, $P)), true));
    $as('pm'); $S::diagnose($pdo, $P, 'Sample', '', fn () => ['answer' => 'open', 'line' => 'x']);
    $ok('(d) the Diagnostic\'s lines and evidence on an open ticket carry no private words', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $P AND (body LIKE '%SECRET%' OR evidence LIKE '%SECRET%')")->fetchColumn() === 0);

    // ---- (b) the logs -------------------------------------------------------------------------------------------------------------------------
    $as('pm'); $S::save($pdo, $A, ['category' => 'Billing', 'priority' => 2, 'subject' => 'SECRET-NEW-A', 'reason' => 'SECRET-WHY'], 'Sample');
    SupportIntake::record($pdo, $A, ['kind' => 'decision', 'role' => 'Support agent', 'session' => 'sample', 'note' => 'SECRET-NOTE about the member']);
    $as('outside'); $S::askToSee($pdo, $tk($A), 'Sample outside');
    $L = $log();
    $ok('(b) the Control log names restricted tickets by number only: received, fields changed, a record, an ask', strpos($L, 'SECRET') === false && strpos($L, 'Support ticket ' . $no . ' received') !== false && strpos($L, $no . ' fields changed') !== false && strpos($L, 'Sample outside asked the Project Manager') !== false, $L);
    $ok('(b) a ticket open to staff keeps its subject in the log, as before', strpos($L, 'received: Open staff hours wrong') !== false);
    $as('pm'); $S::reset();
    $ok('(b) changing the category recomputes it: never wider (A stays restricted)', $vis($A) === 'restricted');

    // ---- narrow and widen, with a reason and Undo (22285) -------------------------------------------------------------------------------------
    $as('inside'); $r = $act($P, ['type' => 'set_field', 'field' => 'visibility', 'value' => 'restricted', 'reason' => 'it is about a member after all'], 'Sample inside');
    $ok('a role working an open ticket narrows it, with its reason on the thread', $r['ok'] && $vis($P) === 'restricted' && strpos($r['line'], 'Who can see it: "all staff" to "the people working on it"') !== false, $r);
    $r = $act($A, ['type' => 'set_field', 'field' => 'visibility', 'value' => 'staff', 'reason' => 'why not'], 'Sample inside');
    $ok('a working role can\'t widen: refused with the reason the button greys with', !$r['ok'] && strpos($r['line'], 'Only the Project Manager or the Founder') !== false && $vis($A) === 'restricted', $r);
    $as('outside'); $ok('an Executive who isn\'t the PM or the Founder can\'t widen either', $R::visibilityWhy() !== '');
    $as('pm'); $ok('the PM may widen', $R::visibilityWhy() === '');
    $r = $act($A, ['type' => 'set_field', 'field' => 'visibility', 'value' => 'restricted+fin', 'reason' => 'the member also asked about a charge'], 'Sample PM');
    $ok('the PM widens A to Finance, the line says so', $r['ok'] && (string) $tk($A)['visibility_also'] === 'fin' && strpos($r['line'], '"the people working on it, and Finance"') !== false, $r);
    $as('finance'); $ok('Finance now reads A (widened to it)', $S::access($pdo, $tk($A)) === 'full');
    $as('inside'); $u = $act($A, ['type' => 'undo', 'line_id' => (int) $r['line_id'], 'reason' => 'no'], 'Sample inside');
    $ok('Undo of who can see it: refused for a working role', !$u['ok'] && (string) $tk($A)['visibility_also'] === 'fin', $u);
    $as('pm'); $u = $act($A, ['type' => 'undo', 'line_id' => (int) $r['line_id'], 'reason' => 'Finance no longer needed'], 'Sample PM');
    $ok('Undo by the PM narrows it back, its own line', $u['ok'] && (string) $tk($A)['visibility_also'] === '' && $vis($A) === 'restricted', $u);
    $as('outside'); $ok('Details reads "the people working on it" again, with Billing\'s own reader named (1b, #2543)', $S::seeLine($tk($A)) === 'the people working on it, and Finance (reads Billing)', $S::seeLine($tk($A)));
    $as('finance'); $ok('Finance still reads A: by its category, Billing (1b), not by the widening', $S::access($pdo, $tk($A)) === 'full' && (string) $tk($A)['visibility_also'] === '');
    $r = $R::applyActions($pdo, $A, [['type' => 'set_field', 'field' => 'visibility', 'value' => 'staff', 'reason' => 'an agent', 'cite' => 'x']], 'Support agent', 'agent')[0];
    $r2 = $R::applyActions($pdo, $P, [['type' => 'set_field', 'field' => 'tier', 'value' => 3, 'reason' => 'an agent, no cite']], 'Support agent', 'agent')[0];
    $ok('an agent still sets a tier only with its cite (only a person on the page sets it with a reason)', !$r2['ok'], $r2);
    $ok('an agent or code never widens', !$r['ok'] && $vis($A) === 'restricted', $r);

    // ---- a restricted ticket's task never goes to the public task job ---------------------------------------------------------------------------
    $pdo->exec('UPDATE support_tickets SET capacity_wait = 0'); $sent = [];
    $tid = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $A AND status = 'Queued' ORDER BY id LIMIT 1")->fetchColumn();
    $pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null; @unlink($pf);   // the copy's pause would hold every task
    try { $said = $R::onTask($pdo, $tid); } finally { if ($kept !== null) file_put_contents($pf, $kept); }
    $ok('a restricted ticket\'s task is not sent to the task job; its thread says why', $sent === [] && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $A AND body LIKE " . $pdo->quote('%' . $R::PRIVATE_HOLD . '%'))->fetchColumn() >= 1, [$said, $sent]);

    // ---- the privacy guard's conditions (22519) ------------------------------------------------------------------------------------------------
    // (2) a merge carries restricted into the kept ticket, and the kept ticket's thread doesn't quote the merged one's subject
    $as('pm'); $Q = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'Open keeper', 'request' => 'x']);
    $R2 = $open(['channel' => 'Customer', 'category' => 'Request', 'subject' => 'SECRET-SUBJ-R2 same thing', 'request' => 'SECRET-REQ-R2']);
    $S::merge($pdo, $R2, $Q, 'Sample PM', '', 'the same request');
    $ok('(22519 2) merging a private ticket into an open one makes the kept one private, with its line and Undo', $vis($Q) === 'restricted' && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $Q AND undo_data LIKE '%visibility%'")->fetchColumn() === 1);
    $ok('(22519 2) the kept ticket\'s merge line has the number, never the merged one\'s subject', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $Q AND body LIKE '%SECRET%'")->fetchColumn() === 0);
    $O = $open(['channel' => 'Staff', 'category' => 'Request', 'subject' => 'Open other', 'request' => 'x']);
    $AB = $open(['channel' => 'Staff', 'category' => 'Billing', 'subject' => 'Staff billing', 'request' => 'x']);
    $ok('(22519 8) an Account or Billing ticket is restricted by its category, whoever sent it', $vis($AB) === 'restricted' && $S::visibilityFor(['channel' => 'Agent', 'category' => 'Account']) === 'restricted' && $S::visibilityFor(['channel' => 'Agent', 'category' => 'Request']) === 'staff');
    $pdo->exec("DELETE FROM support_tickets WHERE id = $AB");

    // (6) the public list of private tickets: ids (and session keys) only
    $pl = json_decode((string) $S::$privateTest, true) ?: [];
    $ok('(22519 6) the private list names the private tickets by id only, no open ticket and no word', in_array($A, $pl['tickets'] ?? [], true) && in_array($Q, $pl['tickets'] ?? [], true) && !in_array($O, $pl['tickets'] ?? [], true) && strpos((string) $S::$privateTest, 'SECRET') === false, $pl);
    // (4) Verify by code holds a private ticket (its Done-when would go to a public run); (5) its packet is refused
    $sent = [];
    $ok('(22519 4) Verify now on a private ticket is greyed with the reason, and nothing is sent', $R::verifyWhy($pdo, $tk($A)) === $R::PRIVATE_VERIFY && (function () use ($R, $pdo, $A) { try { $R::verifyNow($pdo, $A, 'Sample PM'); return false; } catch (RuntimeException $x) { return true; } })() && $sent === []);
    $ktid = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = $A ORDER BY id LIMIT 1")->fetchColumn();
    $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = 'st-test-1' WHERE id = $ktid");
    [$pj, $pwhy] = $R::packetFor($pdo, $ktid, 'st-test-1');
    $ok('(22519 5) a private ticket\'s packet is refused, even to its own call', $pj === null && strpos($pwhy, 'private') !== false, $pwhy);
    $pdo->exec("UPDATE support_tasks SET call_id = '' WHERE id = $ktid");
    // (7) what leaves a private ticket for an alarm, a No-go or a system ticket carries its number only
    $before = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM support_tickets')->fetchColumn();
    $am = new ReflectionMethod($R, 'alertMove'); $am->setAccessible(true); $am->invoke(null, $pdo, $A, 'support move 99999 (task #' . $ktid . ')', 'refused: SECRET-WHAT the member\'s words');
    $leak = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE id > $before AND (subject LIKE '%SECRET%' OR request LIKE '%SECRET%')")->fetchColumn();
    $ok('(22519 7) a refused move on a private ticket: the alarm, its system ticket and the log carry its number, never its words', $leak === 0 && strpos($log(), 'SECRET-WHAT') === false && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $A AND body LIKE '%SECRET-WHAT%'")->fetchColumn() === 1);
    $ok('(22519 7) outWords: an open ticket keeps its words; a private one its number and the kind of stop', $S::outWords($tk($O), 'the words', 'a stop') === 'the words' && strpos($S::outWords($tk($A), 'SECRET words', 'a stop'), 'SECRET') === false);
    // (22519 3) a build task on a private ticket never goes to the Batch job (its answer is saved to the public repo)
    $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, UTC_TIMESTAMP(), 'Build the fix', 'build', 'Builder', 'Queued')")->execute([$A]);
    $btid = (int) $pdo->lastInsertId(); $holds0 = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $A AND body LIKE " . $pdo->quote('%' . $R::PRIVATE_HOLD . '%'))->fetchColumn();
    $tbj = new ReflectionMethod($R, 'toBuildJob'); $tbj->setAccessible(true); $bsaid = (string) $tbj->invoke(null, $pdo, $R::task($pdo, $btid), $tk($A), '');
    $ok('(22519 3) a build task on a private ticket is held, not sent to the Batch job; its thread says why', (string) $R::task($pdo, $btid)['call_id'] === '' && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $A AND body LIKE " . $pdo->quote('%' . $R::PRIVATE_HOLD . '%'))->fetchColumn() > $holds0, $bsaid);
} catch (Throwable $x) { $ok('the run finished without an error', false, $x->getMessage() . ' @ ' . basename($x->getFile()) . ':' . $x->getLine()); }

// ---- (d) the API, end to end: the endpoint file in a child PHP, with the site's Auth, Response and Access stood in ----------------------------------
$tmp = sys_get_temp_dir() . '/sq-vis-' . bin2hex(random_bytes(3)); @mkdir($tmp . '/website/api', 0777, true); @mkdir($tmp . '/app/lib', 0777, true); @mkdir($tmp . '/app/admin', 0777, true); @mkdir($tmp . '/app/data', 0777, true);
copy($web . '/api/support.php', $tmp . '/website/api/support.php');
foreach (['SupportQueue.php', 'ControlLog.php', 'SupportRun.php'] as $f) copy($app . '/lib/' . $f, $tmp . '/app/lib/' . $f); if (is_file($app . '/lib/SupportAct.php')) copy($app . '/lib/SupportAct.php', $tmp . '/app/lib/SupportAct.php');   // #2528: the endpoint's one-time keys
copy($app . '/admin/manifests.php', $tmp . '/app/admin/manifests.php'); file_put_contents($tmp . '/app/data/support-paused.json', '{"why":"visibility test: no runner starts"}');
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { return new PDO(' . var_export($dsn, true) . ', ' . var_export($user, true) . ', ' . var_export($pass, true) . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } public static function t(string $t): string { return $t; } }');
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access { public const RANK = ' . var_export(Access::RANK, true) . '; public const DEPT_NAMES = ' . var_export(Access::DEPT_NAMES, true) . ';
  public static function canOpen(string $m): bool { return true; } public static function staff(): ?array { $s = json_decode((string) getenv("T_STAFF"), true); return is_array($s) ? $s : null; }
  public static function isFounder(): bool { return false; } public static function who(): array { $s = self::staff(); return $s ? [$s["level"], $s["department"]] : ["", ""]; }
  public static function rule(string $a, array $d) { return $d; } public static function can(string $a, array $d = []): array { return [self::staff() !== null, "Sign in"]; } }');
file_put_contents($tmp . '/app/lib/Workspaces.php', '<?php final class Workspaces {}');
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php";
final class Auth { public static function currentUser(): ?array { return getenv("T_USER") === "-" ? null : ["id" => 7, "display_name" => getenv("T_USER")]; } }
final class Response { public static function requireMethod(string $m): void {} public static function requireCsrf(): void {}
  public static function jsonBody(): array { return json_decode((string) getenv("T_BODY"), true) ?: []; }
  public static function success($d = []) { echo json_encode(["ok" => true, "data" => $d]); exit; }
  public static function error(string $m, int $c = 400, string $k = "") { echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k], "http" => $c]); exit; } }');
$call = function (array $body, ?string $who) use ($tmp, $LOGINS) {
    $e = ['PATH' => getenv('PATH') ?: '/usr/bin', 'T_USER' => $who === null ? '-' : $LOGINS[$who]['name'], 'T_STAFF' => $who === null ? '-' : json_encode($LOGINS[$who]), 'T_BODY' => json_encode($body)];
    $p = proc_open([PHP_BINARY, $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
    $o = stream_get_contents($pipes[1]); $er = stream_get_contents($pipes[2]); proc_close($p);
    return (json_decode($o, true) ?: ['raw' => $o . $er]) + ['raw' => $o];
};
if (isset($A, $M)) {
    $n0 = (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $A")->fetchColumn();
    $bad = []; foreach ([['act' => 'save', 'id' => $A, 'priority' => 1, 'reason' => 'x'], ['act' => 'actions', 'id' => $A, 'one' => 1, 'actions' => [['type' => 'task_add', 'task' => 'x']]], ['act' => 'reply', 'id' => $A, 'body' => 'hi'], ['act' => 'diagnose', 'id' => $A], ['act' => 'escalate', 'id' => $A, 'reason' => 'x']] as $b) { $r = $call($b, 'outside'); if (($r['ok'] ?? true) || ($r['http'] ?? 0) !== 403 || strpos($r['raw'], 'SECRET') !== false) $bad[] = [$b['act'], $r]; }
    $ok('(d) API, outside: every act on the private ticket is refused (403, the sentence), nothing written, no hidden word', !$bad && (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $A")->fetchColumn() === $n0, $bad);
    $r = $call(['act' => 'save', 'id' => $M, 'subject' => 'x', 'reason' => 'x'], 'maker');
    $ok('(c) API, the maker: reads only, never acts', !($r['ok'] ?? true) && ($r['http'] ?? 0) === 403, $r);
    $r = $call(['act' => 'ask_pm', 'id' => $A], 'outside');
    $ok('(d) API, outside: Ask the Project Manager works, and says so', ($r['ok'] ?? false) && strpos($r['raw'], 'Sent to the Project Manager') !== false && strpos($r['raw'], 'SECRET') === false, $r);
    $r = $call(['act' => 'save', 'id' => $A, 'priority' => 3, 'reason' => 'routine'], 'inside');
    $ok('(d) API, inside: acts as before', ($r['ok'] ?? false), $r);
    if (isset($O)) {
        $bad2 = [];
        foreach ([['act' => 'merge', 'id' => $O, 'others' => [$A], 'reason' => 'x'], ['act' => 'link', 'id' => $O, 'others' => [$A], 'how' => 'group', 'reason' => 'x'], ['act' => 'task_all', 'id' => $O, 'others' => [$O, $A], 'task' => 'x'], ['act' => 'unmerge', 'id' => $O, 'others' => [$A], 'reason' => 'x']] as $b) { $r = $call($b, 'outside'); if (($r['ok'] ?? true) || ($r['http'] ?? 0) !== 403 || strpos($r['raw'], 'SECRET') !== false) $bad2[] = [$b['act'], $r]; }
        $ok('(22519 2) API, outside: merge, unmerge, link and task_all naming a private ticket are refused (403), nothing done', !$bad2 && $S::ticket($pdo, $A)['merged_into'] === null && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $O")->fetchColumn() === 0, $bad2);
    }
    $r = $call(['act' => 'save', 'id' => $A, 'priority' => 1], null);
    $ok('(d) API, signed out: refused, nothing about the ticket', !($r['ok'] ?? true) && strpos($r['raw'], 'SECRET') === false && strpos($r['raw'], (string) ($S::ticket($pdo, $A)['ticket_no'] ?? 'x')) === false, $r);
}
array_map('unlink', glob($tmp . '/{,*/,*/*/}*.*', GLOB_BRACE) ?: []);
echo $n . ' checks, ' . $fails . " failed\n";
exit($fails ? 1 : 0);
