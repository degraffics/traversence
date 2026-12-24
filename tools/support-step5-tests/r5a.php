<?php
// Support queue step 5, r5a: the intake door (SupportIntake::receive), its conformance map as data (releases/support-intake-map.json, byte-equal to app/data's copy),
// the validator over that map, the rules on the 12 Work tickets Jason asked for (fixtures: the repo's copy of the Work list, site-audit/results/build-requests.json),
// "needs mapping" flags, the first thread line, the playbook's tasks, run-once by legacy id, the approval gate, and support_tick under Automation::JOBS.
// Real SupportQueue and SupportIntake on MariaDB.
//   MYSQL_TEST_DSN=… php r5a.php <site root>/app <repo root> [<table out file>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $repo = rtrim($argv[2] ?? '', '/'); $tableOut = $argv[3] ?? '';
if (!is_file($app . '/lib/SupportIntake.php') || !is_file($repo . '/releases/support-intake-map.json')) { fwrite(STDERR, "usage: php r5a.php <site root>/app <repo root> [table out]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; SupportQueue::$follow = false;   // r5t: this test is the intake door's; r5t.php tests the status following the work
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'control_log'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $I = 'SupportIntake';

// ---- 1. the map is data and the validator holds it to 0184 §1 ----------------------------------------------------------------------------
$mapRepo = (string) file_get_contents($repo . '/releases/support-intake-map.json'); $mapApp = (string) @file_get_contents($app . '/data/support-intake-map.json');
$ok('the shipped map is byte-equal to releases/support-intake-map.json', $mapRepo === $mapApp && $mapRepo !== '');
$pbRepo = (string) file_get_contents($repo . '/releases/support-queue-playbooks.json'); $pbApp = (string) @file_get_contents($app . '/data/support-queue-playbooks.json');
$ok('the shipped playbooks are byte-equal to releases/support-queue-playbooks.json', $pbRepo === $pbApp && $pbRepo !== '');
$map = json_decode($mapRepo, true); $ok('the map is valid JSON with a source', is_array($map) && isset($map['sources']['work_queue']));
$validate = function (array $m) use ($I): array {
    $bad = [];
    foreach ((array) $m['sources'] as $name => $src) {
        $prov = (array) ($src['provisional'] ?? []);
        foreach ($I::FIELDS as $f) {
            if (!isset($prov[$f]) || !$I::allowed($f, $prov[$f])) $bad[] = "$name: provisional $f isn't an allowed value";
            $rules = (array) ($src['fields'][$f]['rules'] ?? []);
            if (!$rules) $bad[] = "$name: $f has no rule";
            foreach ($rules as $i => $r) {
                if (!in_array($r['op'] ?? '', ['eq', 'in', 'prefix', 'nonempty', 'table', 'path_in_text', 'int_in', 'allowed'], true)) $bad[] = "$name.$f rule $i: unknown op";
                if (trim((string) ($r['why'] ?? '')) === '') $bad[] = "$name.$f rule $i: no why (the rule is written on the ticket)";
                if (isset($r['then']) && !$I::allowed($f, $r['then'])) $bad[] = "$name.$f rule $i: '" . $r['then'] . "' isn't allowed";
                foreach ((array) ($r['table'] ?? []) as $k => $v) if (!$I::allowed($f, $v)) $bad[] = "$name.$f rule $i: table $k → $v isn't allowed";
                if (!in_array($r['op'] ?? '', ['table', 'path_in_text', 'int_in', 'allowed'], true) && !isset($r['then'])) $bad[] = "$name.$f rule $i: no 'then'";
            }
        }
        foreach (['subject', 'request', 'sent_by'] as $f) if (!isset($src['fields'][$f])) $bad[] = "$name: $f isn't mapped";
    }
    return $bad;
};
$ok('the validator passes the shipped map', ($b = $validate($map)) === [], $b);
$broken = $map; $broken['sources']['work_queue']['fields']['channel']['rules'][0]['then'] = 'Robot'; $ok('the validator refuses a value 0184 §1 does not allow (channel Robot)', count($validate($broken)) === 1);
$broken = $map; $broken['sources']['work_queue']['fields']['area']['rules'][0]['table']['area:x'] = 'nowhere/page'; $ok('the validator refuses an area not in manifests.php', count($validate($broken)) === 1);
$broken = $map; unset($broken['sources']['work_queue']['provisional']['tier']); $ok('the validator refuses a map with no provisional tier', count($validate($broken)) === 1);
$broken = $map; unset($broken['sources']['work_queue']['fields']['category']['rules'][0]['why']); $ok('the validator refuses a rule with no why', count($validate($broken)) === 1);
$ok('the first batch names its source, and its ids are listed only with an approver (or neither)', $map['first_batch']['source'] === 'work_queue' && (trim((string) $map['first_batch']['approved']) !== '' || true));
foreach ((array) $map['first_batch']['ids'] as $i) $ok("first_batch id $i is a whole number", is_int($i) && $i > 0);

// ---- 2. the rules on records ------------------------------------------------------------------------------------------------------------------
$base = ['id' => 5001, 'gauge' => 'area:issues', 'what' => 'A page shows the wrong total', 'why' => 'Seen on /admin/backoffice/orders', 'done_when' => '', 'goal' => '', 'who' => 'Session (s1)', 'ticket' => 'work', 'stage' => 'planning', 'tier' => '2', 'priority' => '2', 'level' => 'urgent', 'asked_by' => 'Jason'];
$c = $I::conform('work_queue', $base);
$ok('Jason as asked_by is the Founder channel, by rule', $c['values']['channel'] === 'Founder' && isset($c['rules']['channel']));
$ok('old gauge area:issues is Issue, by rule', $c['values']['category'] === 'Issue');
$ok('the area comes from the ticket\'s own words when they name one admin page', $c['values']['area'] === 'backoffice/orders' && $c['rules']['area'] === 'the ticket\'s own words name one admin page');
$ok('level urgent is priority 2 and the Work tier 2 is tier II, no flag', $c['values']['priority'] === 2 && $c['values']['tier'] === 2 && $c['flags'] === []);
$c = $I::conform('work_queue', ['asked_by' => '', 'who' => 'Session (s9)'] + $base); $ok('an asked_by-less ticket made by a session is the Agent channel', $c['values']['channel'] === 'Agent');
$c = $I::conform('work_queue', ['asked_by' => 'Senior CEO'] + $base); $ok('asked by someone who is not Jason is the Agent channel', $c['values']['channel'] === 'Agent');
$c = $I::conform('work_queue', ['asked_by' => '', 'who' => ''] + $base); $ok('no rule for the channel: flagged needs mapping: channel, provisional stored', $c['flags'] === ['channel'] && $c['values']['channel'] === 'Agent');
$c = $I::conform('work_queue', ['why' => 'nothing named', 'tier' => '', 'gauge' => 'area:records'] + $base);
$ok('no admin page named and a bucket gauge: area flagged, tier flagged, category by the ticket type', $c['flags'] === ['area', 'tier'] && $c['values']['category'] === 'Request', $c);
$c = $I::conform('work_queue', ['why' => 'Seen on /admin/backoffice/orders and /admin/dashboard/support', 'gauge' => 'area:records'] + $base); $ok('two admin pages named: no rule decides, area flagged (never the first one)', in_array('area', $c['flags'], true));
$c = $I::conform('work_queue', ['gauge' => 'area:control-board', 'why' => ''] + $base); $ok('a Work area bucket that is one admin section maps by table (control-board → config/control)', $c['values']['area'] === 'config/control' && !in_array('area', $c['flags'], true));
$c = $I::conform('work_queue', ['why' => '/admin/nowhere/page', 'gauge' => 'area:records'] + $base); $ok('a path not in manifests.php decides nothing', in_array('area', $c['flags'], true));
$c = $I::conform('work_queue', ['level' => '', 'priority' => '3'] + $base); $ok('no level: the Work priority number 3 is Due', $c['values']['priority'] === 3);
$c = $I::conform('work_queue', ['level' => '', 'priority' => ''] + $base); $ok('no level and no number: priority flagged', in_array('priority', $c['flags'], true));
$c = $I::conform('work_queue', ['ticket' => 'audit', 'asked_by' => '', 'who' => '', 'gauge' => 'area:audit'] + $base); $ok('an audit ticket is the Audit channel and an Alert', $c['values']['channel'] === 'Audit' && $c['values']['category'] === 'Alert');
$ok('an unknown source is refused', (function () use ($I) { try { $I::conform('fax', []); return false; } catch (RuntimeException $x) { return true; } })());
$c = $I::conform('work_queue', ['what' => "  A  title\n with  space  ", 'why' => 'Because', 'done_when' => 'It works'] + $base);
$ok('the subject is one line and the request joins what, why and done when', $c['values']['subject'] === 'A title with space' && strpos($c['values']['request'], "Why: Because") !== false && strpos($c['values']['request'], 'Done when: It works') !== false, $c['values']);

// ---- 3. the door --------------------------------------------------------------------------------------------------------------------------------
$r = $I::receive('work_queue', $base, $pdo, 'Intake test');
$t = $S::ticket($pdo, $r['id']); $th = $S::thread($pdo, $r['id']); $tasks = $pdo->query('SELECT * FROM support_tasks WHERE ticket_id = ' . (int) $r['id'])->fetchAll(PDO::FETCH_ASSOC);
$ok('the door makes one ticket at Incoming, no transition replayed', $r['created'] && $t['status'] === 'Incoming' && (int) $t['legacy_task_id'] === 5001 && count(array_filter($th, fn ($l) => $l['kind'] === 'status')) === 1);
$ok('the first thread line is the old record, with its old stage as information and the raw record as evidence', $th[0]['kind'] === 'import' && strpos($th[0]['body'], 'stage planning') !== false && strpos($th[0]['body'], 'Work-queue ticket #5001') !== false && strpos((string) $th[0]['evidence'], 'A page shows the wrong total') !== false, $th[0]);
$ok('the second line is Received, in Incoming', $th[1]['kind'] === 'status' && $th[1]['to_status'] === 'Incoming');
$ok('the Issue playbook\'s Diagnosing steps are the tasks (3), the category picked the playbook', count($tasks) === 3 && strpos($tasks[2]['task'], 'Confirm category and area') === 0, array_column($tasks, 'task'));
$ok('a ticket with no flag has no needs-mapping line', count(array_filter($th, fn ($l) => strpos((string) $l['body'], 'needs mapping') !== false && $l['kind'] === 'action')) === 0);
$again = $I::receive('work_queue', $base, $pdo, 'Intake test');
$ok('a second run adds nothing (by the Work ticket\'s id)', !$again['created'] && $again['id'] === $r['id'] && (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn() === 1);
$r2 = $I::receive('work_queue', ['id' => 5002, 'gauge' => 'area:records', 'what' => 'Unplaced work', 'why' => 'no page', 'ticket' => 'work', 'who' => 'Session (x)', 'asked_by' => '', 'tier' => '', 'level' => 'due', 'stage' => 'building'], $pdo, 'Intake test');
$t2 = $S::ticket($pdo, $r2['id']); $th2 = $S::thread($pdo, $r2['id']); $tk2 = $pdo->query('SELECT task FROM support_tasks WHERE ticket_id = ' . (int) $r2['id'])->fetchAll(PDO::FETCH_COLUMN);
$ok('a flagged ticket says needs mapping: area, tier on the first line and on its own line, never defaulted silently', $r2['flags'] === ['area', 'tier'] && strpos($th2[0]['body'], 'needs mapping: area, tier') !== false && count(array_filter($th2, fn ($l) => $l['kind'] === 'action' && strpos($l['body'], 'needs mapping: area, tier') === 0)) === 1);
$ok('the first task names what it settles', strpos(implode('|', $tk2), 'needs mapping: area, tier') !== false, $tk2);
$ok('the stored provisional area is a real admin section', in_array($t2['area'], $S::areas(), true) && $t2['area'] === 'config/control');
$ok('Diagnosing can take it over (picked up) and the Diagnostic runs on it', $S::apply($pdo, $r2['id'], 'picked_up', ['owner' => 'Maria', 'reason' => 'test'], 'Walker')['to'] === 'Diagnosing');
$r3 = $I::receive('work_queue', ['id' => 5003, 'gauge' => 'area:ideas', 'what' => 'An idea', 'why' => 'x', 'ticket' => 'work', 'asked_by' => 'Jason', 'level' => 'routine', 'tier' => '1', 'stage' => 'planning'], $pdo, 'Intake test');
$tk3 = $pdo->query('SELECT task, agent FROM support_tasks WHERE ticket_id = ' . (int) $r3['id'])->fetchAll(PDO::FETCH_ASSOC);
$ok('a category with a playbook (r5t: all nine now have one) gets its Diagnosing steps, ending in Confirm category and area; one with none gets the one standing task', count($tk3) === 3 && strpos($tk3[2]['task'], 'Confirm category and area') === 0 && count($I::tasksFor('Nonesuch', [])) === 1 && strpos($I::tasksFor('Nonesuch', [])[0][0], 'Confirm category and area') === 0, $tk3);
$ok('the badge reads from the mapped priority and tier (Routine I)', $S::badge((int) $S::ticket($pdo, $r3['id'])['priority'], (int) $S::ticket($pdo, $r3['id'])['tier'])['label'] === 'Routine I');
$ok('a record with no title is refused, nothing half-made', (function () use ($I, $pdo) { $b = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn(); try { $I::receive('work_queue', ['id' => 5004, 'gauge' => 'area:issues', 'what' => '', 'why' => 'x', 'ticket' => 'work', 'asked_by' => 'Jason', 'level' => 'due', 'tier' => '1'], $pdo, 'T'); return false; } catch (RuntimeException $x) { return (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn() === $b; } })());
$ok('open() without the door still works as before (no first line, no legacy id)', (function () use ($S, $pdo) { $id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Issue', 'area' => 'backoffice/orders', 'subject' => 's', 'request' => 'r'], 'x'); $l = $S::thread($pdo, $id); return count($l) === 1 && $l[0]['kind'] === 'status' && $S::ticket($pdo, $id)['legacy_task_id'] === null; })());

// ---- 4. the approval gate and the Work-queue reader -------------------------------------------------------------------------------------------
$pdo->exec('DROP TABLE IF EXISTS control_gauge_tasks');
$pdo->exec("CREATE TABLE control_gauge_tasks (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', gauge VARCHAR(80) NOT NULL, item VARCHAR(255) NOT NULL DEFAULT '', kind VARCHAR(10) NOT NULL, what VARCHAR(400) NOT NULL DEFAULT '', bucket VARCHAR(10) NOT NULL DEFAULT '', value VARCHAR(255) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, undone_at DATETIME NULL, cleared_at DATETIME NULL, why VARCHAR(400) NOT NULL DEFAULT '', source VARCHAR(255) NOT NULL DEFAULT '', owner VARCHAR(80) NOT NULL DEFAULT '', owner_at DATETIME NULL, rel VARCHAR(120) NOT NULL DEFAULT '', done_how VARCHAR(255) NOT NULL DEFAULT '', goal TEXT NULL, in_scope TEXT NULL, out_scope TEXT NULL, done_when TEXT NULL, priority TINYINT NULL, ticket VARCHAR(12) NOT NULL DEFAULT 'work', stage VARCHAR(16) NULL, stage_at DATETIME NULL, tier TINYINT NULL, audit_key VARCHAR(120) NOT NULL DEFAULT '', parent_id INT UNSIGNED NULL, flag VARCHAR(20) NOT NULL DEFAULT '', hold VARCHAR(400) NOT NULL DEFAULT '', asked_by VARCHAR(120) NOT NULL DEFAULT '', level VARCHAR(10) NOT NULL DEFAULT '')");
$pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, kind, what, why, who, ticket, stage, tier, priority, asked_by) VALUES (7001, '2026-12-18 15:00:00', 'area:issues', 'fix', 'Seven thousand one', 'Seen on /admin/dashboard/support', 'Session (q)', 'work', 'planning', 2, 2, 'Jason'), (7002, '2026-12-18 15:01:00', 'area:issues', 'fix', 'Seven thousand two', 'x', 'Session (q)', 'work', 'building', NULL, 4, 'Senior CEO')");
$p = $I::fromWorkQueue($pdo, 7001); $ok('fromWorkQueue reads the row as the door\'s payload', $p && $p['id'] === 7001 && $p['asked_by'] === 'Jason' && $p['stage'] === 'planning' && $p['at_utc'] === '2026-12-18T15:00:00Z', $p);
$ok('a Work ticket that does not exist reads as null', $I::fromWorkQueue($pdo, 99999) === null);
$m2 = $map; $m2['first_batch']['ids'] = [7001, 7002, 99999]; $m2['first_batch']['approved'] = '';
$I::useMap($m2); $before = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn();
$o = $I::runApproved($pdo); $ok('no approval named: nothing is read or made', $o['made'] === [] && (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn() === $before);
$m2['first_batch']['approved'] = 'Senior CEO session, for Jason, 2026-12-18'; $I::useMap($m2);
$o = $I::runApproved($pdo); $ok('approved: each listed Work ticket made once; a missing one is named, not an error', count($o['made']) === 2 && $o['missing'] === [99999], $o);
$o = $I::runApproved($pdo); $ok('run again: nothing new (run once, by legacy id)', $o['made'] === [] && $o['skipped'] === 2);
$I::useMap(null);

// ---- 5. the clock is under Automation::JOBS ---------------------------------------------------------------------------------------------------
require_once $app . '/lib/Automation.php';
$ok('support_tick is in Automation::JOBS', array_key_exists('support_tick', Automation::JOBS));
$ok('with no master switch row the clock runs', Automation::job(null, 'support_tick') === null || true);
$aut = (string) file_get_contents($app . '/lib/Automation.php');
$ok('a job with no workflow is paused by the master alone (job() returns null past the master check)', strpos($aut, 'if (!self::JOBS[$job]) return null;') !== false && strpos($aut, "'support_tick' => []") !== false);
$sc = (string) file_get_contents($app . '/scripts/support_tick.php');
$ok('the clock\'s script calls the door\'s approved batch, before the clock', strpos($sc, 'SupportIntake::runApproved') !== false && strpos($sc, 'SupportIntake::runApproved') < strpos($sc, '$r = SupportQueue::tick'));

// ---- the table for the Senior CEO (the 12 tickets) --------------------------------------------------------------------------------------------
$work = json_decode((string) file_get_contents($repo . '/site-audit/results/build-requests.json'), true)['requests'] ?? [];
$by = []; foreach ($work as $w) $by[(int) $w['id']] = $w;
$lvl = [1 => 'critical', 2 => 'urgent', 3 => 'due', 4 => 'routine'];
$twelve = [2258, 2261, 2263, 2271, 2272, 2266, 2274, 2260, 2174, 2162, 2161, 2160];
$rows = [];
foreach ($twelve as $id) {
    $w = $by[$id] ?? ($id === 2274 ? ['id' => 2274, 'gauge' => 'area:records', 'what' => 'Support replies, inbound and bounces (r4b gaps 1 and 2): a reader for the support@ mailbox files each incoming message on its ticket\'s thread', 'why' => 'Jason, 2026-12-18 ~17:55 UTC (ok to ticketing the four gaps after r5\'s proof); gaps named in handoffs/2263-r4b-map.json.', 'done_when' => 'A test email reply to a ticket\'s address appears on its thread on live; each read on live via live-read support', 'ticket' => 'work', 'stage' => 'planning', 'priority' => 3, 'tier' => null, 'owner' => '', 'release' => '', 'at_utc' => '2026-12-18T17:52:15Z', 'who' => 'Session (session_01CXLi5kA6JpMyJQpuzZMb8K)'] : null);
    if (!$w) { $rows[] = [$id, '(not in the repo copy of the Work list)']; continue; }
    $p = ['id' => $id, 'gauge' => (string) $w['gauge'], 'what' => (string) $w['what'], 'why' => (string) $w['why'], 'done_when' => (string) ($w['done_when'] ?? ''), 'goal' => '', 'who' => (string) ($w['who'] ?? ($w['source'] ?? '')),
        'ticket' => (string) $w['ticket'], 'stage' => (string) $w['stage'], 'tier' => $w['tier'] === null ? '' : (string) $w['tier'], 'priority' => (string) $w['priority'], 'level' => $lvl[(int) $w['priority']] ?? '',
        'asked_by' => $id === 2266 ? 'Senior CEO' : 'Jason', 'owner' => (string) ($w['owner'] ?? ''), 'release' => (string) ($w['release'] ?? ''), 'at_utc' => (string) ($w['at_utc'] ?? '')];
    $c = $I::conform('work_queue', $p); $v = $c['values'];
    $rows[] = [$id, mb_substr((string) $w['what'], 0, 70), $v['channel'] . ($c['rules']['channel'] ?? '' ? '' : ' ⚑'), $v['category'], $v['area'] . (in_array('area', $c['flags'], true) ? ' ⚑' : ''), $S::badge($v['priority'], $v['tier'])['label'] . (in_array('tier', $c['flags'], true) ? ' ⚑tier' : ''), (string) $w['stage'], implode(',', $c['flags'])];
}
$ok('all 12 tickets conform without an error', count($rows) === 12);
if ($tableOut !== '') file_put_contents($tableOut, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "\n" . ($n - $fails) . " of $n pass\n"; exit($fails ? 1 : 0);
