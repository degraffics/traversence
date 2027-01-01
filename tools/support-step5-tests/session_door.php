<?php
// The session and system doors (Jason, 2026-12-24: "I should see a ticket in the support queue and see everything that has been done even though you are
// bypassing the agents and working as sessions"; CLAUDE.md's banner and R0). (a) the conformance map's session and system sources, each field by rule or
// flagged "needs mapping"; (b) the git door: support_move.py new → SupportRun::fromGit → SupportIntake::receive('session', …), keyed so a second move
// finds the open ticket; every new Work-queue ticket opens or links its support ticket (SupportIntake::linkWork from GaugeTasks::add and from a
// queue.py new); the site's own alarms (receive('system', …)) now make one ticket per finding, never a stream; (c) a session's records (start, decision,
// action with its links, end with its cost) on its ticket's thread, by role and session, the TaskCall shape as evidence. Real classes on MariaDB.
//   MYSQL_TEST_DSN=… php session_door.php <site root>/app [<repo root>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $repo = rtrim($argv[2] ?? dirname(__DIR__, 2), '/');
if (!is_file($app . '/lib/SupportIntake.php')) { fwrite(STDERR, "usage: php session_door.php <site root>/app [<repo root>]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; SupportQueue::$follow = false;
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'control_log', 'control_gauge_tasks'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset(); SupportQueue::ensure($pdo);
$sent = []; SupportRun::$sender = function (string $ev, array $p) use (&$sent): string { $sent[] = [$ev, $p]; return ''; };   // no real call leaves the test
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $I = 'SupportIntake'; $R = 'SupportRun';
$count = fn () => (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn();

// ---- (a) the map ---------------------------------------------------------------------------------------------------------------------------
$mapApp = (string) file_get_contents($app . '/data/support-intake-map.json'); $mapRepo = (string) @file_get_contents($repo . '/releases/support-intake-map.json');
$ok('the shipped map is byte-equal to releases/support-intake-map.json', $mapApp === $mapRepo && $mapApp !== '');
$map = json_decode($mapApp, true);
$ok('the map has the session and system sources beside work_queue', isset($map['sources']['session'], $map['sources']['system'], $map['sources']['work_queue']));
$ok('the allowed op is described in rule_ops', isset($map['rule_ops']['allowed']));
foreach (['session', 'system'] as $src) {
    $m = $map['sources'][$src];
    foreach ($I::FIELDS as $f) {
        $ok("$src: $f has rules, each with its why, and an allowed provisional value", !empty($m['fields'][$f]['rules']) && !array_filter($m['fields'][$f]['rules'], fn ($r) => trim((string) ($r['why'] ?? '')) === '') && $I::allowed($f, $m['provisional'][$f] ?? null));
        foreach ($m['fields'][$f]['rules'] as $i => $r) {
            if (isset($r['then'])) $ok("$src.$f rule $i: its value is allowed", $I::allowed($f, $r['then']));
            foreach ((array) ($r['table'] ?? []) as $k => $v) $ok("$src.$f rule $i: table $k → $v is allowed", $I::allowed($f, $v));
        }
    }
    foreach (['subject', 'request', 'sent_by'] as $f) $ok("$src: $f is mapped", isset($m['fields'][$f]));
}

// session: the fields as a session names them
$ses = ['key' => 'k-1', 'subject' => 'Ticket the playbook fix', 'request' => 'Ticket the playbook fix', 'category' => 'process', 'area' => 'config/workflows', 'tier' => 2, 'priority' => 3, 'asked_by' => 'Jason', 'session' => 'session_X', 'role' => 'Session manager', 'done_when' => 'The three items on move 20716 hold'];
$c = $I::conform('session', $ses);
$ok('session: asked by Jason is the Founder channel, by rule', $c['values']['channel'] === 'Founder' && isset($c['rules']['channel']));
$ok('session: "process" is a Request, "machinery" an Issue, an allowed name is itself', $c['values']['category'] === 'Request' && $I::conform('session', ['category' => 'machinery'] + $ses)['values']['category'] === 'Issue' && $I::conform('session', ['category' => 'correction'] + $ses)['values']['category'] === 'Correction');
$ok('session: a named area in manifests.php is taken as named', $c['values']['area'] === 'config/workflows' && $c['rules']['area'] !== '');
$ok('session: tier and priority as given, no flag', $c['values']['tier'] === 2 && $c['values']['priority'] === 3 && $c['flags'] === [], $c);
$c = $I::conform('session', ['area' => 'nowhere/page', 'category' => 'whatever', 'tier' => '', 'priority' => '', 'asked_by' => ''] + $ses);
$ok('session: an unknown area, a category word with no rule and no tier or priority are flagged, their provisional values stored', $c['flags'] === ['category', 'area', 'priority', 'tier'] && $c['values']['area'] === 'config/workflows' && $c['values']['channel'] === 'Agent', $c);
$ok('session: the request joins the request and its Done when; sent by the asker', strpos($c['values']['request'], 'Done when: The three items') !== false && $I::conform('session', $ses)['values']['sent_by'] === 'Jason');

// system: each component the site's own callers send maps to its admin section; one with no section is flagged
$comp = ['support-queue' => 'dashboard/support', 'support-run' => 'dashboard/support', 'releases' => 'config/releases', 'staff-logins' => 'backoffice/logins', 'test-accounts' => 'config/testaccounts'];
foreach ($comp as $k => $want) { $c = $I::conform('system', ['id' => 'x-' . $k, 'what' => 'W', 'detail' => 'D', 'component' => $k]); $ok("system: component $k is $want, System channel, an Alert", $c['values']['area'] === $want && $c['values']['channel'] === 'System' && $c['values']['category'] === 'Alert' && !in_array('area', $c['flags'], true), $c); }
$c = $I::conform('system', ['id' => 'env-skip-1', 'what' => 'The .env file has a line the site skipped', 'detail' => 'd', 'component' => 'database']);
$ok('system: a component with no section (database) is flagged needs mapping: area, never guessed', in_array('area', $c['flags'], true) && $c['values']['area'] === 'config/alarms', $c);
$c = $I::conform('system', ['id' => 'x', 'what' => 'Seen on /admin/config/scheduler', 'detail' => '', 'component' => 'nothing']);
$ok('system: the finding\'s own words naming one admin page decide its area', $c['values']['area'] === 'config/scheduler');
// every receive('system') call in the live code names a component the map knows, or is one flagged on purpose
// #530 (R&Q moves 3074, 3076): every PHP file under app/, website/ and trvgo/, each call read to its own closing parenthesis, a component with "/" too
$calls = []; $site = dirname($app);
foreach (['app' => $app, 'website' => $site . '/website', 'trvgo' => $site . '/trvgo'] as $root => $dir) {
    if (!is_dir($dir)) continue;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $fi) {
        if (substr($fi->getFilename(), -4) !== '.php') continue;
        $src = (string) file_get_contents($fi->getPathname()); $rel = $root . substr($fi->getPathname(), strlen($dir));
        if (!preg_match_all("~receive\\(\\s*'system'~", $src, $hits, PREG_OFFSET_CAPTURE)) continue;
        foreach ($hits[0] as [$h, $at]) {
            $i = $at + strlen('receive'); $d = 0; $len = strlen($src);
            for ($k = $i; $k < $len; $k++) { if ($src[$k] === '(') $d++; elseif ($src[$k] === ')' && --$d === 0) break; }
            if (preg_match("~'component'\\s*=>\\s*'([a-z0-9_/-]+)'~", substr($src, $i, $k - $i + 1), $cm)) $calls[$rel . ':' . $cm[1]] = $cm[1];
        }
    }
}
$known = array_keys((array) $map['sources']['system']['fields']['area']['rules'][0]['table']);
$ok('the site\'s receive(\'system\') callers were found in app/ and website/ (at least six, a module/section component among them)', count($calls) >= 6 && array_filter(array_keys($calls), fn ($k) => strpos($k, 'website/') === 0) && array_filter($calls, fn ($x) => strpos($x, '/') !== false), $calls);
$ok('every caller\'s component maps to an area, except database (flagged, the .env skip)', !array_filter($calls, fn ($x) => !in_array($x, $known, true) && !in_array($x, SupportQueue::areas(), true) && $x !== 'database'), $calls);
$unrouted = []; foreach (array_unique(array_values($calls)) as $x) { if ($x === 'database') continue; $c = $I::conform('system', ['id' => 'x-' . $x, 'what' => 'W', 'detail' => 'D', 'component' => $x]); if (in_array('area', $c['flags'], true) || !in_array($c['values']['area'], SupportQueue::areas(), true)) $unrouted[$x] = $c['values']['area']; }
$ok('every caller\'s component opens in a real manifest section, unflagged (database excepted)', !$unrouted, $unrouted);

// ---- (b) the system door: the site's own alarms make tickets now, one per finding ----------------------------------------------------------
$before = $count();
$r1 = $I::receive('system', ['id' => 'queue-pull-support-20261224', 'what' => 'The site could not apply support moves', 'detail' => 'boom', 'component' => 'support-queue'], $pdo);
$t1 = $S::ticket($pdo, $r1['id']);
$ok('a system alarm makes a ticket now (it used to be skipped)', $r1['created'] && $count() === $before + 1 && $t1['channel'] === 'System' && $t1['category'] === 'Alert' && $t1['area'] === 'dashboard/support', $t1);
$ok('its key is kept on the ticket (system:<id>)', $t1['intake_key'] === 'system:queue-pull-support-20261224');
$r1b = $I::receive('system', ['id' => 'queue-pull-support-20261224', 'what' => 'The site could not apply support moves', 'detail' => 'boom again', 'component' => 'support-queue'], $pdo);
$ok('the same finding again is the same open ticket: one ticket, never a stream', !$r1b['created'] && $r1b['id'] === $r1['id'] && $count() === $before + 1);
$pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE id = " . (int) $r1['id']);
$r1c = $I::receive('system', ['id' => 'queue-pull-support-20261224', 'what' => 'The site could not apply support moves', 'detail' => 'back', 'component' => 'support-queue'], $pdo);
$ok('once its ticket is Closed, the finding seen again is a new ticket', $r1c['created'] && $r1c['id'] !== $r1['id']);
$th = $S::thread($pdo, $r1c['id']);
$ok('its first line names the record and how each field was mapped', $th[0]['kind'] === 'import' && strpos($th[0]['body'], 'the system record queue-pull-support-20261224') !== false && strpos($th[0]['body'], 'area dashboard/support') !== false, $th[0]);
$r2 = $I::receive('system', ['id' => 'runner-X-build', 'what' => 'No runner for X (build)', 'detail' => 'Build one.', 'component' => 'support-run'], $pdo);
$ok('a different finding is its own ticket', $r2['created'] && $r2['id'] !== $r1c['id']);
$src = (string) file_get_contents($app . '/lib/SupportRun.php') . (string) file_get_contents($app . '/lib/SupportIntake.php');
$ok('the guarded callers (isset(sources[\'system\'])) now reach the door: the map has the source', isset($I::map()['sources']['system']) && substr_count($src, "isset((SupportIntake::map()['sources'] ?? [])['system'])") >= 3);

// ---- (b) the git door: support_move.py new, then its records ---------------------------------------------------------------------------------
$before = $count();
$moves = ['moves' => [
    ['n' => 1, 'event' => 'new', 'key' => 'ses-abc', 'subject' => 'Ticket the playbook fix', 'request' => 'Ticket the playbook fix (Jason, 2026-12-24).', 'category' => 'process', 'area' => 'config/workflows',
     'asked_by' => 'Jason', 'done_when' => 'Move 20716\'s three items hold', 'role' => 'Session manager', 'session' => 'session_SM', 'links' => ['https://github.com/degraffics/traversence/pull/2839'], 'evidence' => 'opens'],
    ['n' => 2, 'event' => 'record', 'key' => 'ses-abc', 'kind' => 'action', 'role' => 'Session manager', 'session' => 'session_SM', 'note' => 'Queue move 20716; PR #2839 merged into main', 'links' => ['https://github.com/degraffics/traversence/pull/2839', 'queue move 20716'], 'evidence' => 'x'],
    ['n' => 3, 'event' => 'record', 'key' => 'ses-abc', 'kind' => 'end', 'role' => 'Session manager', 'session' => 'session_SM', 'note' => 'Handed off', 'context_k' => 120, 'cost_usd' => 4.5, 'evidence' => 'x'],
    ['n' => 4, 'event' => 'record', 'key' => 'ses-nope', 'kind' => 'action', 'role' => 'Builder', 'session' => 'session_B', 'note' => 'x', 'evidence' => 'x'],
    ['n' => 5, 'event' => 'record', 'key' => 'ses-abc', 'kind' => 'gossip', 'role' => 'Builder', 'session' => 'session_B', 'note' => 'x', 'evidence' => 'x'],
    ['n' => 6, 'event' => 'new', 'key' => 'ses-abc', 'subject' => 'Ticket the playbook fix', 'request' => 'again', 'category' => 'process', 'area' => 'config/workflows', 'role' => 'Session manager', 'session' => 'session_SM', 'evidence' => 'again'],
    ['n' => 7, 'event' => 'new', 'subject' => 'No key', 'request' => 'r', 'category' => 'process', 'area' => 'config/workflows', 'role' => 'R', 'session' => 'session_SM', 'evidence' => 'x'],
]];
$out = $R::fromGit($pdo, json_encode($moves));
$ok('the new move opens one ticket through the door', strpos($out[0], 'applied: support ticket TRV-') !== false && $count() === $before + 1, $out);
$o = $I::byKey($pdo, 'session:ses-abc'); $t = $S::ticket($pdo, (int) $o['id']); $th = $S::thread($pdo, (int) $o['id']);
$ok('the ticket: Founder channel, Request, config/workflows, its Done when taken from the session\'s record', $t['channel'] === 'Founder' && $t['category'] === 'Request' && $t['area'] === 'config/workflows' && $t['done_when'] === 'Move 20716\'s three items hold', $t);
$ok('its first line is the session\'s record as received, mapped by rule, the move as evidence', $th[0]['kind'] === 'import' && strpos($th[0]['body'], 'the session record ses-abc') !== false && strpos((string) $th[0]['evidence'], 'Ticket the playbook fix') !== false);
$ok('the tier and priority not given are flagged needs mapping on the ticket', strpos($th[0]['body'], 'needs mapping: priority, tier') !== false && count(array_filter($th, fn ($l) => strpos((string) $l['body'], 'needs mapping: priority, tier.') === 0)) === 1);
$rec = array_values(array_filter($th, fn ($l) => strpos((string) $l['agent'], 'Session manager (session_SM)') === 0 && isset(json_decode((string) $l['evidence'], true)['record'])));
$ok('the start, the action and the end are on the thread by "<role> (<session>)"', count($rec) === 3 && strpos($rec[0]['body'], 'Started (Session manager, session session_SM): Opened this ticket') === 0 && strpos($rec[1]['body'], 'Done (Session manager, session session_SM): Queue move 20716') === 0 && strpos($rec[2]['body'], 'Finished') === 0, array_column($rec, 'body'));
$ok('the action\'s links are on its line (the PR, the queue move)', strpos($rec[1]['body'], 'Links: https://github.com/degraffics/traversence/pull/2839 · queue move 20716.') !== false, $rec[1]['body']);
$ev = json_decode((string) $rec[2]['evidence'], true);
$ok('the end carries its context and cost, on the line and as the TaskCall-shaped evidence', strpos($rec[2]['body'], '120k context, $4.50.') !== false && $ev['record'] === 'end' && $ev['role'] === 'Session manager' && $ev['session'] === 'session_SM' && (float) $ev['cost_usd'] === 4.5 && (int) $ev['context_k'] === 120, $ev);
$ok('a record naming no open ticket is refused, said, never lost', strpos($out[3], 'refused: no open support ticket has key ses-nope') !== false, $out[3]);
$ok('a record of an unknown kind is refused', strpos($out[4], 'refused: a record is one of') !== false, $out[4]);
$ok('the same key again is the same ticket, nothing added', strpos($out[5], 'already support ticket') !== false && $count() === $before + 1, $out[5]);
$ok('a new move without its key is refused', strpos($out[6], 'refused: a new support ticket names its key') !== false, $out[6]);
$ok('applied once: the same file again changes nothing', $R::fromGit($pdo, json_encode($moves)) === [] && $count() === $before + 1);
$id = (int) $o['id'];
$ok('record() by id refuses no role, no session, no note', (function () use ($I, $pdo, $id) { $bad = 0; foreach ([['role' => ''], ['session' => ''], ['note' => ' ']] as $x) { try { $I::record($pdo, $id, $x + ['kind' => 'decision', 'role' => 'R', 'session' => 's', 'note' => 'n']); } catch (RuntimeException $e) { $bad++; } } return $bad === 3; })());
$lid = $I::record($pdo, $id, ['kind' => 'decision', 'role' => 'Project Manager', 'session' => 'session_PM', 'note' => 'Add it to the pause allow list: no']);
$ok('record() by id writes one line and a Control log line', $lid > 0 && (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%Project Manager (session_PM) decided%'")->fetchColumn() === 1);
$ok('the session\'s move never moved the status (R0: records only)', $S::ticket($pdo, $id)['status'] === 'Incoming');

// ---- (b) every new Work-queue ticket is its support ticket too ----------------------------------------------------------------------------------
$pdo->exec("CREATE TABLE control_gauge_tasks (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', gauge VARCHAR(80) NOT NULL, item VARCHAR(255) NOT NULL DEFAULT '', kind VARCHAR(10) NOT NULL, what VARCHAR(400) NOT NULL DEFAULT '', bucket VARCHAR(10) NOT NULL DEFAULT '', value VARCHAR(255) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, undone_at DATETIME NULL, cleared_at DATETIME NULL, why VARCHAR(400) NOT NULL DEFAULT '', source VARCHAR(255) NOT NULL DEFAULT '', owner VARCHAR(80) NOT NULL DEFAULT '', owner_at DATETIME NULL, rel VARCHAR(120) NOT NULL DEFAULT '', done_how VARCHAR(255) NOT NULL DEFAULT '', goal TEXT NULL, in_scope TEXT NULL, out_scope TEXT NULL, done_when TEXT NULL, priority TINYINT NULL, ticket VARCHAR(12) NOT NULL DEFAULT 'work', stage VARCHAR(16) NULL, stage_at DATETIME NULL, tier TINYINT NULL, audit_key VARCHAR(120) NOT NULL DEFAULT '', parent_id INT UNSIGNED NULL, flag VARCHAR(20) NOT NULL DEFAULT '', hold VARCHAR(400) NOT NULL DEFAULT '', asked_by VARCHAR(120) NOT NULL DEFAULT '', level VARCHAR(10) NOT NULL DEFAULT '')");
$pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, kind, what, why, who, ticket, stage, tier, priority, asked_by) VALUES (8101, UTC_TIMESTAMP(), 'area:issues', 'fix', 'A new Work ticket', 'Seen on /admin/dashboard/support', 'Session (q)', 'work', 'planning', 2, 2, 'Jason')");
$before = $count();
$l1 = $I::linkWork($pdo, 8101, 'Session (q)');
$ok('linkWork opens the Work ticket\'s support ticket through the door (work_queue, legacy id)', $l1 && $l1['created'] && $count() === $before + 1 && (int) $S::ticket($pdo, $l1['id'])['legacy_task_id'] === 8101, $l1);
$pdo->exec("UPDATE control_gauge_tasks SET done_when = 'The page answers' WHERE id = 8101");
$l2 = $I::linkWork($pdo, 8101, 'Session (q)');
$ok('linked again (queue.py new after its Done when is set): the same ticket, its Done when taken', $l2 && !$l2['created'] && $l2['id'] === $l1['id'] && $S::ticket($pdo, $l1['id'])['done_when'] === 'The page answers' && $count() === $before + 1);
$ok('a Work ticket that does not exist links nothing and throws nothing', $I::linkWork($pdo, 99999) === null);
$pdo->beginTransaction(); $l3 = $I::linkWork($pdo, 8101); $pdo->rollBack();
$ok('inside a caller\'s transaction the door is not opened (its tables would commit it): null, and the No-go is said', $l3 === null);
// a session's request about a Work ticket is that Work ticket's support ticket: linked, never a second; and the Work ticket linked later finds it
$pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, kind, what, why, who, ticket, stage, asked_by) VALUES (8102, UTC_TIMESTAMP(), 'area:records', 'fix', 'Playbook fix', 'x', 'Session (sm)', 'work', 'planning', 'Jason'), (8103, UTC_TIMESTAMP(), 'area:records', 'fix', 'Has one', 'x', 'Session (sm)', 'work', 'planning', 'Jason')");
$before = $count();
$o1 = $R::fromGit($pdo, json_encode(['moves' => [['n' => 20, 'event' => 'new', 'key' => 'ses-w1', 'work' => 8102, 'subject' => 'Ticket the playbook fix', 'request' => 'r', 'category' => 'process', 'area' => 'config/workflows', 'role' => 'Session manager', 'session' => 'session_SM', 'evidence' => 'x']]]));
$w1 = $I::byKey($pdo, 'session:ses-w1');
$ok('new --work: the ticket carries the Work ticket as its legacy id', $w1 && (int) $S::ticket($pdo, (int) $w1['id'])['legacy_task_id'] === 8102 && $count() === $before + 1, $o1);
$lw = $I::linkWork($pdo, 8102);
$ok('the Work ticket linked afterwards finds that same ticket (one ticket, never two)', $lw && !$lw['created'] && $lw['id'] === (int) $w1['id'] && $count() === $before + 1);
$l8103 = $I::linkWork($pdo, 8103); $before = $count();
$o2 = $R::fromGit($pdo, json_encode(['moves' => [['n' => 21, 'event' => 'new', 'key' => 'ses-w2', 'work' => 8103, 'subject' => 'About it', 'request' => 'r', 'category' => 'process', 'area' => 'config/workflows', 'role' => 'Builder', 'session' => 'session_B', 'evidence' => 'x']]]));
$ok('new --work on a Work ticket that already has its support ticket: linked to it, nothing added, its key now finds it', strpos($o2[0], 'already support ticket ' . $l8103['ticket_no']) !== false && $count() === $before && (int) ($I::byKey($pdo, 'session:ses-w2')['id'] ?? 0) === $l8103['id'], $o2);
$ok('the link is said on that ticket\'s thread', (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = " . (int) $l8103['id'] . " AND body LIKE 'Linked: the session record ses-w2 is about Work-queue ticket #8103%'")->fetchColumn() === 1);
$g = (string) file_get_contents($app . '/lib/GaugeTasks.php');
$addFn = substr($g, strpos($g, 'public static function add('), 6000); $addFn = substr($addFn, 0, strpos($addFn, 'private static function regate('));
$ok('GaugeTasks::add links every new Work ticket to its support ticket', strpos($addFn, 'SupportIntake::linkWork($pdo, $id, $who)') !== false);
$newBranch = substr($g, strpos($g, "if (is_array(\$m['new'] ?? null)) {   // new work is a ticket first"), 6000);
$ok('GaugeTasks::fromGit\'s new branch (queue.py new) links it again with its Done when, and says so on the move', strpos($newBranch, 'SupportIntake::linkWork($pdo, (int) $id, $who)') !== false && strpos($newBranch, "'support ticket '") !== false);
$ok('nothing else opens a support ticket but the door: no INSERT INTO support_tickets outside SupportQueue::open', (function () use ($app) { foreach (glob($app . '/lib/*.php') as $f) if (basename($f) !== 'SupportQueue.php' && stripos((string) file_get_contents($f), 'INSERT INTO support_tickets') !== false) return false; return true; })());

// ---- the schema: the key column is added once, safe twice --------------------------------------------------------------------------------------
SupportQueue::reset(); SupportQueue::ensure($pdo); SupportQueue::reset(); SupportQueue::ensure($pdo);
$ok('intake_key is one column with one index, added safe twice', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'intake_key'")->fetchColumn() === 1
    && (int) $pdo->query("SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND INDEX_NAME = 'intake_key'")->fetchColumn() === 1);

// ---- #2380: follow-ups from #2374's reviews (handoffs/2380-plan.md; moves 21004, 21005, 21006) ------------------------------------------------
// 1. only a Work ticket the move made is linked (an old one found by the open-title or duplicate check waits for #2334's rolling migration)
// the live mirror carries the queue's pause (app/data/support-paused.json): these checks run with no pause, as pause_allow.php does, the file put back after
$pf2380 = $app . '/data/support-paused.json'; $kept2380 = is_file($pf2380) ? (string) file_get_contents($pf2380) : null;
if ($kept2380 !== null) { unlink($pf2380); register_shutdown_function(function () use ($pf2380, $kept2380) { if (!is_file($pf2380)) file_put_contents($pf2380, $kept2380); }); }
foreach (['control_gauge_tasks', 'control_gauge_task_git'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
foreach (['Database.php', 'ControlLog.php'] as $f) if (is_file($app . '/lib/' . $f)) require_once $app . '/lib/' . $f;
require_once $app . '/lib/GaugeTasks.php'; GaugeTasks::ensure($pdo);
$pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, item, kind, what, why, who, ticket, stage, stage_at) VALUES (8201, UTC_TIMESTAMP(), 'area:records', 'An old ticket of 2380', 'fix', 'An old ticket of 2380', 'x', 'Session (t)', 'work', 'planning', UTC_TIMESTAMP())");
$sent = [];
$g1 = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 238001, 'session' => 'Session (t)', 'new' => ['gauge' => 'area:records', 'what' => 'An old ticket of 2380', 'why' => 'y', 'goal_words' => 'g']]]]));
$ok('1: a queue.py new that finds an OLD open ticket (the open-title check) links no support ticket', strpos($g1[0] ?? '', 'already task #8201') !== false && (int) $pdo->query('SELECT COUNT(*) FROM support_tickets WHERE legacy_task_id = 8201')->fetchColumn() === 0, $g1);
$g2 = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 238002, 'session' => 'Session (t)', 'new' => ['gauge' => 'area:records', 'what' => 'A ticket 2380 makes', 'why' => 'y', 'goal_words' => 'g']]]]));
$nw = (int) $pdo->query("SELECT id FROM control_gauge_tasks WHERE item = 'A ticket 2380 makes'")->fetchColumn();
$fk = $pdo->query('SELECT * FROM support_tickets WHERE legacy_task_id = ' . $nw)->fetchAll(PDO::FETCH_ASSOC);
$ok('1: a queue.py new that MAKES its Work ticket opens its one support ticket ($made: add() really inserted it)', $nw > 0 && count($fk) === 1 && GaugeTasks::$lastInserted === $nw && strpos($g2[0] ?? '', 'made task #' . $nw) !== false, $g2);
$gsrc = (string) file_get_contents($app . '/lib/GaugeTasks.php');
$ok('1: fromGit links only when $made (the open-title and duplicate branches leave it false; fromSession counts only "made task #")', strpos($gsrc, 'if ($made && $id > 0 && is_file') !== false && strpos($gsrc, "\$made = \$id > 0 && str_starts_with((string) \$said, 'made task #')") !== false && strpos($gsrc, '$made = $id > 0 && self::$lastInserted === $id;') !== false);
$isrc = (string) file_get_contents($app . '/lib/SupportIntake.php');
$lw = substr($isrc, strpos($isrc, 'public static function linkWork('), strpos($isrc, 'public const RECORD_KINDS') - strpos($isrc, 'public static function linkWork('));
$ok('1: linkWork\'s No-go texts name #2334\'s rolling migration, never "link it with queue.py new"', substr_count($lw, 'rolling migration (10 at a time), never by hand') === 2 && substr_count($lw, '#2334') >= 2 && strpos($lw, 'queue.py new with that Work ticket') === false);
// 2. the follow marker, the wait, and only code writes it
$fid = (int) $fk[0]['id'];
$mk2380 = $pdo->query("SELECT * FROM support_thread WHERE ticket_id = $fid AND body LIKE 'Follows Work #%'")->fetchAll(PDO::FETCH_ASSOC);
$firstTask = (int) $pdo->query("SELECT MIN(id) FROM support_thread WHERE ticket_id = $fid AND body LIKE 'Task added:%'")->fetchColumn();
$ok('2: the ticket linkWork opened says "Follows Work #N\'s run", by the system, before its first task', count($mk2380) === 1 && $mk2380[0]['agent'] === 'the system' && $mk2380[0]['evidence'] === json_encode(['follow' => $nw]) && (int) $mk2380[0]['id'] < $firstTask, $mk2380);
$ft = $pdo->query("SELECT * FROM support_tasks WHERE ticket_id = $fid")->fetchAll(PDO::FETCH_ASSOC);
$waits = array_filter($ft, fn ($t) => $t['status'] === 'Queued' && $t['next_step'] === 'waiting for Work #' . $nw . ' (its run on the Work queue)');
$ok('2: its non-code tasks are Queued "waiting for Work #N (its run on the Work queue)"; the rest were done by code; none Running', count($waits) >= 1 && !array_filter($ft, fn ($t) => !in_array($t['status'], ['Done', 'Queued'], true) || ($t['status'] === 'Queued' && !isset($waits[array_search($t, $ft, true)]))), $ft);
$ok('2: no session call and no build job was sent for them (the Work queue\'s run is their one runner)', !array_filter($sent, fn ($c) => in_array((int) ($c[1]['task'] ?? 0), array_map('intval', array_column($ft, 'id')), true)), $sent);
$ok('2: SupportRun::followed gives the Work ticket while it is open and active', SupportRun::followed($pdo, $S::ticket($pdo, $fid)) === $nw);
$pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, item, kind, what, why, who, ticket, stage, stage_at) VALUES (8203, UTC_TIMESTAMP(), 'area:records', 'Batch one', 'fix', 'Batch one', 'x', 'S', 'work', 'planning', UTC_TIMESTAMP())");
$rb = $I::receive('work_queue', $I::fromWorkQueue($pdo, 8203), $pdo, 'Intake (work_queue)');
$ok('2: a ticket received without linkWork (runApproved\'s first batch, #2334\'s migration) has no marker and is not followed', (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . (int) $rb['id'] . " AND body LIKE 'Follows Work #%'")->fetchColumn() === 0 && SupportRun::followed($pdo, $S::ticket($pdo, (int) $rb['id'])) === 0);
$pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, item, kind, what, why, who, ticket, stage, stage_at) VALUES (8204, UTC_TIMESTAMP(), 'area:records', 'Open 8204', 'fix', 'Open 8204', 'x', 'S', 'work', 'planning', UTC_TIMESTAMP())");   // open and active (Release & QA move 21183): only the marker's absence can make followed() 0
$rs = $I::receive('session', ['key' => 'k-2380-f', 'subject' => 's', 'request' => 'r', 'category' => 'process', 'area' => 'config/workflows', 'role' => 'Builder', 'session' => 'session_X', 'work' => 8204, 'follow' => 1], $pdo);
$pdo->exec("INSERT INTO support_thread (ticket_id, at, kind, agent, body) VALUES (" . (int) $rs['id'] . ", UTC_TIMESTAMP(), 'action', 'Builder (session_X)', 'Follows Work #8204''s run')");
$ok('2 (21006 (3)): a payload\'s "follow" or a session\'s line with the words is no marker: only receive writes it, for linkWork', SupportRun::followed($pdo, $S::ticket($pdo, (int) $rs['id'])) === 0 && strpos($isrc, "if (\$follow && \$source === 'work_queue' && \$key > 0)") !== false);
// 3. dateless system ids: a multi-day failure is one open ticket
$cal = ['SupportIntake.php' => "'support-record-log'", 'SupportRun.php' => "'support-batch'", 'TestAccounts.php' => "'check-accounts-secret'"];
$ok3 = true; foreach ($cal as $f => $id) { $src = (string) file_get_contents($app . '/lib/' . $f); if (strpos($src, "'id' => " . $id . ',') === false || preg_match('/' . preg_quote(trim($id, "'"), '/') . "-' \\. g?m?date\\(/", $src)) $ok3 = false; }
$qp = (string) @file_get_contents(dirname($app) . '/website/api/queue-pull.php');
$ok('3: the four callers use stable ids without the date (support-record-log, support-batch, queue-pull-support, check-accounts-secret)', $ok3 && $qp !== '' && strpos($qp, "'id' => 'queue-pull-support',") !== false && strpos($qp, "queue-pull-support-' . date(") === false);
$before = $count(); $a1 = $I::receive('system', ['id' => 'support-batch', 'what' => 'A support task\'s Batch answer was not applied', 'detail' => 'd1', 'component' => 'support-queue'], $pdo);
$a2 = $I::receive('system', ['id' => 'support-batch', 'what' => 'A support task\'s Batch answer was not applied', 'detail' => 'd2 (the next day)', 'component' => 'support-queue'], $pdo);
$ok('3: the same failure seen again (another day) is the one open ticket (byKey)', $a1['created'] && !$a2['created'] && $a2['id'] === $a1['id'] && $count() === $before + 1);
// 4. a session's tier 5 and priority 1 decide nothing: flagged, the map's provisional value stored, the Project Manager settles it
$c5 = $I::conform('session', ['key' => 'k', 'subject' => 's', 'category' => 'process', 'area' => 'config/workflows', 'session' => 'x', 'tier' => '5', 'priority' => '1']);
$ok('4: a session\'s tier 5 and priority 1 are flagged "needs mapping", stored as the map\'s provisional tier 1 and priority 4', in_array('tier', $c5['flags'], true) && in_array('priority', $c5['flags'], true) && $c5['values']['tier'] === 1 && $c5['values']['priority'] === 4, $c5);
$cw = $I::conform('session', ['key' => 'k', 'subject' => 's', 'category' => 'process', 'area' => 'config/workflows', 'session' => 'x', 'priority' => 'critical']);
$c4 = $I::conform('session', ['key' => 'k', 'subject' => 's', 'category' => 'process', 'area' => 'config/workflows', 'session' => 'x', 'tier' => '4', 'priority' => '2']);
$ok('4: the word "critical" is dropped from the session map; tier 4 and priority 2 are taken', in_array('priority', $cw['flags'], true) && $cw['values']['priority'] === 4 && $c4['values']['tier'] === 4 && $c4['values']['priority'] === 2 && !in_array('tier', $c4['flags'], true) && !in_array('priority', $c4['flags'], true), [$cw, $c4]);   // Release & QA move 21093: no || that makes it true on live
$cs = $I::conform('system', ['id' => 'x', 'what' => 'w', 'tier' => '5', 'priority' => '1']);
$ok('4: the system source still takes tier 5 and priority 1', $cs['values']['tier'] === 5 && $cs['values']['priority'] === 1, $cs);
// 5. races: one ticket per keyed record under GET_LOCK; an ALTER another request raced to is tolerated
$pdo2 = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$lk = 'si:' . md5('system:race-2380'); $pdo2->query("SELECT GET_LOCK('$lk', 0)");
$before = $count(); $t0 = microtime(true); $rl = $I::receive('system', ['id' => 'race-2380', 'what' => 'Race', 'detail' => 'd', 'component' => 'support-queue'], $pdo); $dt = microtime(true) - $t0;
$ok('5: a lock held elsewhere is waited for (5 s), then byKey is read again and the door goes on: one ticket', $dt >= 4.5 && $rl['created'] && $count() === $before + 1, $dt);
$pdo2->query("SELECT RELEASE_LOCK('$lk')");
$ok('5: the lock is released in finally (free after receive)', (int) $pdo->query("SELECT IS_FREE_LOCK('" . 'si:' . md5('system:race-ok') . "')")->fetchColumn() === 1 && (function () use ($I, $pdo) { $I::receive('system', ['id' => 'race-ok', 'what' => 'R', 'component' => 'support-queue'], $pdo); return (int) $pdo->query("SELECT IS_FREE_LOCK('" . 'si:' . md5('system:race-ok') . "')")->fetchColumn() === 1; })());
$kids = [];   // each child is killed when done, never exit(): its exit would close the parent's inherited connection
if (function_exists('pcntl_fork') && function_exists('posix_kill')) {
    $before = $count(); $at = microtime(true) + 1.0;
    for ($k = 0; $k < 4; $k++) { $pid = pcntl_fork(); if ($pid === 0) { $c = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); SupportQueue::reset(); time_sleep_until($at); $I::receive('system', ['id' => 'race-fork-2380', 'what' => 'Race', 'detail' => 'd', 'component' => 'support-queue'], $c); $c = null; posix_kill(posix_getpid(), SIGKILL); } $kids[] = $pid; }
    foreach ($kids as $pid) pcntl_waitpid($pid, $st);
    $ok('5: four receives of the same record at the same moment make one ticket', (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key = 'system:race-fork-2380'")->fetchColumn() === 1);
}
$ao = new ReflectionMethod('SupportQueue', 'addOnly'); $ao->setAccessible(true);
$e1 = null; try { $ao->invoke(null, $pdo, "ALTER TABLE support_tickets ADD COLUMN intake_key VARCHAR(191) NOT NULL DEFAULT ''"); $ao->invoke(null, $pdo, 'ALTER TABLE support_tickets ADD KEY intake_key (intake_key)'); } catch (Throwable $x) { $e1 = $x->getMessage(); }
$e2 = null; try { $ao->invoke(null, $pdo, 'ALTER TABLE no_such_table_2380 ADD COLUMN x INT'); } catch (PDOException $x) { $e2 = (int) ($x->errorInfo[1] ?? 0); }
$ok('5: ensureTaskColumns\' ALTER that another request raced to (1060 duplicate column, 1061 duplicate key) is tolerated; any other error is thrown', $e1 === null && $e2 === 1146, [$e1, $e2]);

if ($kept2380 !== null) file_put_contents($pf2380, $kept2380);
echo "\n" . ($n - $fails) . " of $n pass\n"; exit($fails ? 1 : 0);
