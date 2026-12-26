<?php
// #2530 (release 6a of #2487): Create ticket for staff, the server. The 'staff' source at the one door (SupportIntake::fromStaff → receive → open),
// its one-time key, the fields left at Not sure, what code sets, the four privacy fixes (ticket 2530's Done-when (a) to (d)), Look now, the member
// search and the endpoint's guards. Real classes on MariaDB, SAMPLE DATA (never a real member). Run on a copy of the site (site root = app/ and website/).
//   php support-create-ticket-test.php <site root>/app [<repo root>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $repo = rtrim($argv[2] ?? dirname(__DIR__, 2), '/');
if (!is_file($app . '/lib/SupportIntake.php')) { fwrite(STDERR, "usage: php support-create-ticket-test.php <site root>/app [<repo root>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sent = []; SupportRun::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };   // no real call leaves the test
$I = 'SupportIntake'; $S = 'SupportQueue';
$me = ['uid' => 41, 'name' => 'Sample Staff', 'founder' => false, 'test' => false, 'members' => true];
$key = fn (string $s) => substr(hash('sha256', $s), 0, 32);
$form = fn (string $k, array $x = []) => $x + ['key' => $k, 'subject' => 'Sample: the Orders page shows the wrong total', 'request' => 'Sample request. The total on an order is off by the tax.', 'about' => 'no'];

// a child process: the same form sent at the same moment (the double press, two tabs)
if (($argv[3] ?? '') === 'child') {
    while (microtime(true) < (float) $argv[4]) usleep(200);
    $r = $I::fromStaff($pdo, $form($argv[5]), $me);
    echo json_encode(['id' => $r['id'], 'created' => $r['created']]); exit(0);
}

foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'control_log', 'users', 'sq_first_save'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$pdo->exec('CREATE TABLE users (id INT PRIMARY KEY, display_name VARCHAR(120) NOT NULL DEFAULT \'\', email VARCHAR(190) NOT NULL DEFAULT \'\', is_test TINYINT NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO users (id, display_name, email) VALUES (41, 'Sample Staff', 'staff@traversence.com'), (7001, 'Sample Member', 'sample.member@example.com'), (7002, 'Another Sample', 'another@example.com')");
SupportQueue::reset(); SupportQueue::ensure($pdo);
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$refused = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $x) { return $x->getMessage(); } };
$count = fn () => (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn();
$tk = fn (int $id) => $pdo->query('SELECT * FROM support_tickets WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);
$lines = fn (int $id) => $pdo->query('SELECT * FROM support_thread WHERE ticket_id = ' . $id . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$log = fn () => implode("\n", $pdo->query('SELECT what FROM control_log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

// ---- the map --------------------------------------------------------------------------------------------------------------------------------
$mapApp = (string) file_get_contents($app . '/data/support-intake-map.json'); $mapRepo = (string) @file_get_contents($repo . '/releases/support-intake-map.json');
$ok('map: the shipped map is byte-equal to releases/support-intake-map.json', $mapApp === $mapRepo && $mapApp !== '');
$m = json_decode($mapApp, true)['sources']['staff'] ?? null;
$ok('map: the staff source is there, keyed by the form\'s one-time key', is_array($m) && $m['id_field'] === 'key');
foreach ($I::FIELDS as $f) $ok("map: staff $f has rules, each with its why, and an allowed provisional value", !empty($m['fields'][$f]['rules']) && !array_filter($m['fields'][$f]['rules'], fn ($r) => trim((string) ($r['why'] ?? '')) === '') && $I::allowed($f, $m['provisional'][$f]));
$ok('map: no rule of the staff source can reach Tier V or Critical', !array_filter(array_merge($m['fields']['tier']['rules'], $m['fields']['priority']['rules']), fn ($r) => ($r['then'] ?? 0) === 5 || in_array(5, (array) ($r['value'] ?? []), true) || in_array(1, $r['field'] === 'priority' ? (array) ($r['value'] ?? []) : [], true)));
$ok('map: the provisional area is a real section (no blank area; ADR condition 1)', in_array($m['provisional']['area'], $S::areas(), true));

// ---- 1. the one-time key: one ticket per form -----------------------------------------------------------------------------------------------
$k1 = $key('one');
$a = $I::fromStaff($pdo, $form($k1), $me); $b = $I::fromStaff($pdo, $form($k1), $me);
$ok('1: the first send creates its ticket, with its number and link', $a['created'] === true && preg_match('/^TRV-\d{8}-\d{5}$/', $a['ticket_no']) === 1 && str_contains($a['link'], '/admin/dashboard/support/' . $a['id']), $a);
$ok('1: the same form sent again finds it and makes no second ticket', $b['created'] === false && $b['id'] === $a['id'] && $count() === 1, $b);
$c = $I::fromStaff($pdo, $form($key('two')), $me);
$ok('1: a new form (a new key) is a new ticket', $c['created'] === true && $c['id'] !== $a['id'] && $count() === 2);
$k3 = $key('race'); $at = microtime(true) + 1.0; $kids = []; $out = [];
for ($i = 0; $i < 2; $i++) { $pp = []; $kids[] = proc_open([PHP_BINARY, __FILE__, $app, $repo, 'child', (string) $at, $k3], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp); $out[] = $pp; }
$got = []; foreach ($out as $i => $pp) { $got[] = json_decode((string) stream_get_contents($pp[1]), true) ?: stream_get_contents($pp[2]); proc_close($kids[$i]); }
$q = $pdo->prepare("SELECT COUNT(*) FROM support_tickets WHERE intake_key = ?"); $q->execute(['staff:' . $k3]);
$ok('1: the same form sent twice at once (two processes) makes one ticket', (int) $q->fetchColumn() === 1 && count($got) === 2 && count(array_filter($got, fn ($g) => is_array($g) && !empty($g['created']))) === 1, $got);
// after a cut-off answer: the ticket was made, the page never heard; Look now finds it, and a resend makes nothing new
$k4 = $key('cut'); $made = $I::fromStaff($pdo, $form($k4), $me); $before = $count();
$look = $I::madeBy($pdo, $k4, 41); $again = $I::fromStaff($pdo, $form($k4), $me);
$ok('1: after a cut-off answer, Look now finds the ticket the form made', $look !== null && $look['id'] === $made['id'] && $look['ticket_no'] === $made['ticket_no'], $look);
$ok('1: and sending it again makes no second ticket', $again['created'] === false && $again['id'] === $made['id'] && $count() === $before);
$ok('7: Look now answers only the login that made it', $I::madeBy($pdo, $k4, 42) === null && $I::madeBy($pdo, $key('never'), 41) === null && $I::madeBy($pdo, 'x', 41) === null);
// whatever its status (ADR condition 3): Closed, then merged into another
$pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = " . $made['id']);
$cl = $I::fromStaff($pdo, $form($k4), $me);
$ok('1: a Closed ticket is still the one its key made: no second ticket', $cl['created'] === false && $cl['id'] === $made['id'] && $count() === $before);
$pdo->exec('UPDATE support_tickets SET merged_into = ' . $c['id'] . ', merged_at = UTC_TIMESTAMP() WHERE id = ' . $made['id']);
$mg = $I::fromStaff($pdo, $form($k4), $me);
$ok('1: a merged ticket answers with the ticket it joined', $mg['created'] === false && $mg['id'] === $c['id'] && $count() === $before, $mg);
$ok('7: Look now on a merged ticket names the ticket it joined', ($I::madeBy($pdo, $k4, 41)['id'] ?? 0) === $c['id']);

// ---- 2. fields left at Not sure are flagged; chosen ones are not; code sets the rest ---------------------------------------------------------
$t = $tk($a['id']);
$ok('2: every field left at Not sure is flagged "needs mapping"', $a['flags'] === ['category', 'area', 'priority'], $a['flags']);
$ok('2: and holds its provisional value: Request, Routine, dashboard/support, due in 7 days', $t['category'] === 'Request' && (int) $t['priority'] === 4 && $t['area'] === 'dashboard/support' && substr($t['due_at'], 0, 10) === gmdate('Y-m-d', time() + 7 * 86400), $t);
$nm = array_values(array_filter($lines($a['id']), fn ($l) => str_starts_with((string) $l['body'], 'needs mapping:')));
$ok('2: the thread says what needs mapping', count($nm) === 1 && str_contains($nm[0]['body'], 'category, area, priority'));
$ch = $I::fromStaff($pdo, $form($key('chosen'), ['category' => 'Issue', 'area' => 'backoffice/orders', 'priority' => '2']), $me); $tc = $tk($ch['id']);
$ok('2: a chosen category, area and priority are taken and not flagged', $ch['flags'] === [] && $tc['category'] === 'Issue' && $tc['area'] === 'backoffice/orders' && (int) $tc['priority'] === 2, [$ch['flags'], $tc['category'], $tc['area'], $tc['priority']]);
$ok('2: Critical is refused (the Project Manager sets it, on evidence)', str_contains($refused(fn () => $I::fromStaff($pdo, $form($key('crit'), ['priority' => '1']), $me)), 'Critical is set by the Project Manager'));
$ok('8: code sets channel Staff, tier I, status Incoming, sent by the login; never Tier V', $t['channel'] === 'Staff' && (int) $t['tier'] === 1 && $t['status'] === 'Incoming' && $t['sent_by'] === 'Sample Staff');
$fd = $I::fromStaff($pdo, $form($key('founder'), ['channel' => 'Founder', 'founder' => '1', 'tier' => '5', 'priority' => '4']), $me);
$ok('8: the form can\'t set the channel or the tier: Founder and Tier V from the form are ignored', $tk($fd['id'])['channel'] === 'Staff' && (int) $tk($fd['id'])['tier'] === 1);
$fj = $I::fromStaff($pdo, $form($key('jason')), ['founder' => true] + $me);
$ok('8: channel Founder only when code says Jason is signed in (Access::isFounder on the POST)', $tk($fj['id'])['channel'] === 'Founder');
$ok('2: the first tasks come from the category\'s playbook, the needs-mapping ones named', (int) $pdo->query('SELECT COUNT(*) FROM support_tasks WHERE ticket_id = ' . $a['id'])->fetchColumn() >= 1);
$ok('8: the maker is kept as made_by_uid; the requester (sender_uid) is left empty for a staff form', (int) $t['made_by_uid'] === 41 && $t['sender_uid'] === null);

// ---- (a) and (b): about a member --------------------------------------------------------------------------------------------------------------
$pdo->exec('DROP TRIGGER IF EXISTS sq_first_save');
$pdo->exec("CREATE TABLE IF NOT EXISTS sq_first_save (ticket_id INT, visibility VARCHAR(10), about_uid INT NULL)");
$pdo->exec("CREATE TRIGGER sq_first_save AFTER INSERT ON support_tickets FOR EACH ROW INSERT INTO sq_first_save VALUES (NEW.id, NEW.visibility, NEW.about_uid)");
$first = fn (int $id) => $pdo->query('SELECT * FROM sq_first_save WHERE ticket_id = ' . $id)->fetch(PDO::FETCH_ASSOC);
$mb = $I::fromStaff($pdo, $form($key('member'), ['about' => 'member', 'member' => '7001']), $me);
$ok('(a): a ticket about a picked member is restricted from its first save (the row as inserted)', ($first($mb['id'])['visibility'] ?? '') === 'restricted', $first($mb['id']));
$ok('(b): the member\'s account link is kept: about_uid is the account\'s id, from the first save', (int) $tk($mb['id'])['about_uid'] === 7001 && (int) ($first($mb['id'])['about_uid'] ?? 0) === 7001);
$mu = $I::fromStaff($pdo, $form($key('unknown'), ['about' => 'member_unknown']), $me);
$ok('(a): "A member, but I can\'t find them" is restricted from its first save, with no account', ($first($mu['id'])['visibility'] ?? '') === 'restricted' && $tk($mu['id'])['about_uid'] === null);
$ns = $I::fromStaff($pdo, $form($key('unsure'), ['about' => 'unsure']), $me);
$ok('(a): "No" and "Not sure" stay open to staff', ($first($ns['id'])['visibility'] ?? '') === 'staff' && $tk($c['id'])['visibility'] === 'staff');
$ok('2: Not sure flags "whether it\'s about a member" (README); No does not', in_array('about_member', $ns['flags'], true) && !in_array('about_member', $c['flags'], true));
$ok('(b): a typed name is refused, never kept', str_contains($refused(fn () => $I::fromStaff($pdo, $form($key('typed'), ['about' => 'member', 'member' => 'Sample Member']), $me)), 'Pick the member from the accounts list'));
$ok('(b): an account that isn\'t there is refused', str_contains($refused(fn () => $I::fromStaff($pdo, $form($key('gone'), ['about' => 'member', 'member' => '9999']), $me)), 'isn\'t here any more'));
$ok('(b): a login that doesn\'t read members can\'t pick one, and is told to choose "can\'t find them"', str_contains($refused(fn () => $I::fromStaff($pdo, $form($key('nomem'), ['about' => 'member', 'member' => '7001']), ['members' => false] + $me)), 'can\'t find them'));
$ok('10: nothing is sent to the member: no mail or Pulse code was loaded, and no call names the member', !class_exists('Notify', false) && !class_exists('Mailer', false) && !str_contains((string) json_encode($sent), '7001') && !str_contains((string) json_encode($sent), 'sample.member'));

// ---- (c): the first thread line holds only what is needed ------------------------------------------------------------------------------------
$secret = 'Sample request for the member at sample.member@example.com; their order is stuck.';
$sx = $I::fromStaff($pdo, $form($key('sens'), ['about' => 'member', 'member' => '7001', 'subject' => 'Sample: a stuck order', 'request' => $secret]), $me);
$fl = $lines($sx['id'])[0];
$all = $fl['body'] . ' ' . $fl['evidence'];
$ok('(c): the first line says who made it, what code set and what is still to confirm', str_contains($fl['body'], 'Made on the support queue\'s form by Sample Staff') && str_contains($fl['body'], 'Set by code: channel Staff, tier I, status Incoming, private to the people working on it') && str_contains($fl['body'], 'Still to confirm'), $fl['body']);
$ok('(c): the first line and its evidence hold none of the subject, the request, or the member\'s name, id or address', !str_contains($all, 'stuck') && !str_contains($all, 'Sample Member') && !str_contains($all, '7001') && !str_contains($all, 'sample.member') && !str_contains($all, '"_code"') && !str_contains($all, '"request"'), $all);
$ok('(c): its evidence is only the source and the flags', json_decode((string) $fl['evidence'], true) === ['source' => 'staff', 'flags' => ['category', 'area', 'priority', 'sensitive'], 'held' => 'an email address'], $fl['evidence']);
$ok('(c): the words are the ticket\'s subject and request, as written', $tk($sx['id'])['request'] === $secret && $tk($sx['id'])['subject'] === 'Sample: a stuck order');
$ok('(c): no line of the new ticket\'s thread repeats the request', !array_filter($lines($sx['id']), fn ($l) => str_contains((string) $l['body'] . (string) $l['evidence'], 'their order is stuck') || str_contains((string) $l['body'] . (string) $l['evidence'], 'sample.member')));   // the request's words; the live Diagnostic quotes the subject, which isn't 6a's

// ---- step 2: sensitive details and held places are held before anything reads the request ----------------------------------------------------
$ph = $I::fromStaff($pdo, $form($key('phone'), ['request' => 'Sample: call them on 602-555-0142 about the listing.']), $me);
$ok('10: a phone number in the words restricts the ticket from its first save and flags it', ($first($ph['id'])['visibility'] ?? '') === 'restricted' && in_array('sensitive', $ph['flags'], true));
$ok('10: the thread names only its kind, never the words', str_contains($lines($ph['id'])[0]['body'], 'it has a phone number') && !str_contains((string) json_encode($lines($ph['id'])), '555-0142'));
$ad = $I::fromStaff($pdo, $form($key('admin'), ['request' => 'Sample: /admin/backoffice/orders shows the wrong total; see /api/support.php.']), $me);
$ok('10: an admin page named by staff is not held (staff tickets name pages)', $ad['flags'] === ['category', 'area', 'priority'] && $tk($ad['id'])['visibility'] === 'staff', $ad['flags']);

// ---- (d): a restricted ticket is logged by its number only ------------------------------------------------------------------------------------
$L = $log();
$ok('(d): the control log names a restricted ticket by its number, never its subject', str_contains($L, (string) $sx['ticket_no']) && !str_contains($L, 'a stuck order') && !str_contains($L, 'Sample Member'), $L);
$ok('(d): an open ticket\'s log line is as it was', str_contains($L, 'Support ticket ' . $a['ticket_no'] . ' received: Sample: the Orders page'));
$src = (string) file_get_contents($app . '/lib/SupportIntake.php') . (string) @file_get_contents(dirname($app) . '/website/api/support-create.php');
preg_match_all('/error_log\(([^;]*)\);/', $src, $el);
$ok('(d): the new code\'s error lines carry no subject, request or member', !array_filter($el[1], fn ($x) => preg_match('/subject|request|member|\$form|\$in\b/', $x) === 1), $el[1]);

// ---- 8. a test login makes a test ticket -------------------------------------------------------------------------------------------------------
putenv('TV_TEST'); $tt = $I::fromStaff($pdo, $form($key('test')), ['test' => true] + $me); putenv('TV_TEST=1');   // made as on the site: its first task's run is refused at once (22893: is_test is set before addTask)
$ok('8: a test login makes a test ticket (is_test = 1), and the thread says so', (int) $tk($tt['id'])['is_test'] === 1 && str_contains($lines($tt['id'])[0]['body'], 'a test ticket'));
$ok('8: a real login\'s ticket is not a test', (int) $tk($a['id'])['is_test'] === 0);
// the privacy guard's item 9 (move 22519): the maker's view shows the subject as it was sent, never a later edit
$pdo->exec("UPDATE support_tickets SET subject = 'Sample: renamed later by the Project Manager' WHERE id = " . $sx['id']);
$ok('(9): the subject as sent is kept apart from the ticket\'s subject (made_subject), so a later edit never shows through', $tk($sx['id'])['made_subject'] === 'Sample: a stuck order' && $tk($sx['id'])['subject'] !== $tk($sx['id'])['made_subject']);
$ok('(9): a resend of the same form changes neither', $I::fromStaff($pdo, $form($key('sens'), ['subject' => 'Sample: another subject']), $me)['created'] === false && $tk($sx['id'])['made_subject'] === 'Sample: a stuck order');
// item 10: a staff form records no sender address (its sender is the staff login, made_by_uid); an outside address in its words restricts it (step 2)
$ok('(10): a staff form keeps no sender address and no requester account', $tk($a['id'])['sender_uid'] === null && !preg_match('/@/', (string) $tk($a['id'])['sent_by']));
$I::ensureStaff($pdo); $I::ensureStaff($pdo);
$ok('8: is_test is added once, safe twice', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'is_test'")->fetchColumn() === 1);
// the PM's condition 6 (14:55 UTC): on live a test ticket never takes the queue's turn, never starts an agent run, and its maker can close it
$pdo->exec("UPDATE support_tickets SET priority = 1 WHERE id = " . $tt['id']);   // the most urgent ticket in the queue, so only is_test can keep it back
$nx = $S::nextInOrder($pdo);
$ok('8: a test ticket never takes the queue\'s turn, even as the most urgent', $nx !== null && (int) $nx['id'] !== $tt['id'], $nx['id'] ?? null);
$tq = (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = " . $tt['id'] . " AND status = 'Queued' ORDER BY id LIMIT 1")->fetchColumn();
putenv('TV_TEST'); $sent = []; $why = SupportRun::onTask($pdo, $tq); putenv('TV_TEST=1');
$ok('8: on the site a test ticket starts no agent run, and its task says why', $why === 'a test ticket' && $sent === [] && str_contains((string) $pdo->query('SELECT next_step FROM support_tasks WHERE id = ' . $tq)->fetchColumn(), 'a test ticket'), [$why, $sent]);
$ok('8: a real ticket is not held by that rule', SupportRun::onTask($pdo, (int) $pdo->query("SELECT id FROM support_tasks WHERE ticket_id = " . $a['id'] . " ORDER BY id LIMIT 1")->fetchColumn()) !== 'a test ticket');
$ok('8: only its maker closes a test ticket', str_contains($refused(fn () => $I::closeTest($pdo, $tt['id'], 42, 'Another Staff')), 'Only the login that made'));
$ok('8: a real ticket never closes this way', str_contains($refused(fn () => $I::closeTest($pdo, $a['id'], 41, 'Sample Staff')), 'Only a test ticket'));
$said = $I::closeTest($pdo, $tt['id'], 41, 'Sample Staff');
$ok('8: its maker closes it: Closed with its reason, its open tasks withdrawn, the thread says so', str_starts_with($said, 'Closed: ') && $tk($tt['id'])['status'] === 'Closed' && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = " . $tt['id'] . " AND status IN ('Queued', 'No-go')")->fetchColumn() === 0 && str_contains((string) array_slice($lines($tt["id"]), -1)[0]["body"], "closed by its maker"), $said);
$ok('8: closing it again changes nothing', $I::closeTest($pdo, $tt['id'], 41, 'Sample Staff') === 'It is already closed.');

// ---- 9. failures change nothing ----------------------------------------------------------------------------------------------------------------
$before = $count();
foreach (['no subject' => [$form($key('f1'), ['subject' => ' ']), 'Say what it is about'], 'no request' => [$form($key('f2'), ['request' => '']), 'Say what you need'],
          'a subject over 255' => [$form($key('f3'), ['subject' => str_repeat('a', 256)]), '255 at most'], 'an area not on the list' => [$form($key('f4'), ['area' => 'nowhere/at-all']), 'Only a page from the list'],
          'a category not on the list' => [$form($key('f5'), ['category' => 'Gossip']), 'Choose a category'], 'no key' => [$form(''), 'no key'], 'a bad key' => [$form('short'), 'no key'],
          'an unknown member choice' => [$form($key('f6'), ['about' => 'maybe']), 'whether it is about a member']] as $what => [$f, $say])
    $ok("9: $what is refused with its reason", str_contains($refused(fn () => $I::fromStaff($pdo, $f, $me)), $say));
$ok('9: a refused login changes nothing', str_contains($refused(fn () => $I::fromStaff($pdo, $form($key('f7')), ['uid' => 0] + $me)), 'Sign in'));
$ok('9: and none of the refusals made a ticket', $count() === $before);

// ---- 10. the member search -------------------------------------------------------------------------------------------------------------------
$found = $I::members($pdo, 'sample');
$ok('10: the member search answers id, name and a masked email, 8 at most', $found && count($found) <= 8 && $found[0] === ['id' => 7001, 'name' => 'Sample Member', 'hint' => 's***@example.com'] || in_array(['id' => 7001, 'name' => 'Sample Member', 'hint' => 's***@example.com'], $found, true), $found);
$ok('10: one character finds nothing', $I::members($pdo, 's') === []);
$ok('10: a % or _ in the words is a letter, not a wildcard', $I::members($pdo, '%%') === [] && $I::members($pdo, '__') === []);

// ---- the endpoint's guards (ADR condition 8), read from the file ------------------------------------------------------------------------------
$ep = (string) @file_get_contents(dirname($app) . '/website/api/support-create.php');
$pos = fn (string $s) => ($p = strpos($ep, $s)) === false ? PHP_INT_MAX : $p;
$ok('endpoint: sign-in, POST and CSRF come before anything is read', $ep !== '' && $pos('Auth::currentUser()') < $pos('Response::jsonBody()') && $pos('Response::requireMethod(\'POST\')') < $pos('Response::jsonBody()') && $pos('Response::requireCsrf()') < $pos('Response::jsonBody()'));
$ok('endpoint: who may create is Access::can(\'support.create\'), default every active staff login (the lowest level)', str_contains($ep, "Access::can('support.create', ['min' => 'staff', 'depts' => []])") && $pos("Access::can('support.create'") < $pos('Response::jsonBody()'));
$ok('endpoint: the member search is only for logins that read members', str_contains($ep, "\$readsMembers = Access::canOpen('backoffice')") && $pos("if (!\$readsMembers) Response::error") < $pos('SupportIntake::members('));
$ok('endpoint: the channel, test and member reading come from code, never the form', str_contains($ep, "'founder' => Access::isFounder(), 'test' => Workspaces::isTestLogin(\$staff), 'members' => \$readsMembers"));
// #2549 (CTO 22847/22848): tv_support_private_page fails closed, the private line and no PHP fatal, when SupportQueue::access() is missing
$con = (string) @file_get_contents($app . '/admin/support-ticket-console.php'); preg_match('/function tv_support_private_page.*?\n}\n/s', $con, $pp);
$probe = tempnam(sys_get_temp_dir(), 'spp'); file_put_contents($probe, "<?php\nclass SupportQueue { const MAKER_LINE = 'm'; }\nfunction tv_w_e(\$s) { return htmlspecialchars((string) \$s); }\n" . ($pp[0] ?? '') . "\necho tv_support_private_page(new PDO('sqlite::memory:'), ['id' => 1, 'ticket_no' => 'TRV-1', 'subject' => 'held words', 'status' => 'Incoming', 'assigned' => '', 'request' => 'x']);\n");
$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe) . ' 2>&1'); @unlink($probe);
$ok('private page: without SupportQueue::access() it shows the private line, never a fatal or the subject (#2549)', ($pp[0] ?? '') !== '' && str_contains($out, 'data-private="private"') && str_contains($out, 'This ticket is private') && !str_contains($out, 'held words') && !str_contains($out, 'Fatal'), mb_substr($out, 0, 200));
echo "\n" . ($n - $fails) . ' of ' . $n . " pass\n";
exit($fails ? 1 : 0);
