<?php
// tools/needs-founder-tests/needs.php — Work-queue ticket #201 (handoffs/session-jobs/plan-201.md), on the bench's MySQL or
// MariaDB, in a database of its own (nf, made fresh). Proves the ticket's Done when:
//  - a Resolution shows in Needs Founder only once its brief is complete and sent (Waiting for you); at Brief it is in Backlog,
//    "Brief: still missing …", with the Executive Translator & Briefing Lead; a Work ticket held for a Tier 5 ruling is Held,
//    not in Needs Founder;
//  - Needs Founder shows one at a time ("1 of N waiting"), the fold's count N, one Decide, the other actions greyed;
//  - sessions fill a brief through the brief move (fromGit → briefEdit), send it (refused while incomplete), and record at Brief;
//  - the hold move parks a ticket (On hold, its reason, never in Needs Founder, never dispatched) and unhold returns it;
//  - Site health findings become one Work ticket each in lane it-manager (the Release & QA Engineering Lead), Tier 3, made once,
//    closed when off the open list (never on a failed read), and no Pulse send to the founders; the board folds the list.
//   DB_HOST=localhost DB_USERNAME=t DB_PASSWORD=t php tools/needs-founder-tests/needs.php <app folder: live app with the build over it>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/GaugeTasks.php')) { fwrite(STDERR, "usage: php needs.php <app folder>\n"); exit(2); }
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS nf'); $root->exec('CREATE DATABASE nf CHARACTER SET utf8mb4'); $root->exec('USE nf');
putenv('DB_DATABASE=nf'); putenv('DB_USERNAME=' . (getenv('DB_USERNAME') ?: 't')); putenv('DB_PASSWORD=' . (getenv('DB_PASSWORD') ?: 't')); putenv('TV_TEST=1'); putenv('STAGING=0');
$pdo = $root;
require_once $app . '/lib/ControlLog.php'; require_once $app . '/lib/GaugeTasks.php'; require_once $app . '/lib/QueueDispatch.php';
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }
ControlLog::ensure($pdo); GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
foreach (['due_on DATE NULL', 'priority TINYINT NULL', 'goal VARCHAR(400) NOT NULL DEFAULT \'\'', 'done_when VARCHAR(400) NOT NULL DEFAULT \'\'', 'in_scope TEXT NULL', 'build_brief TEXT NULL'] as $c) { try { $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN ' . $c); } catch (Throwable $x) {} }
$me = 'Builder (session_test201)';

// ---- the brief move, records at Brief, send refused while incomplete -------------------------------------------------------
$r1 = GaugeTasks::add($pdo, 'area:records', 'Decide: the lock\'s lift date', 'Tier 5', 'test', 'tester', 1, '', 'resolution');
$r2 = GaugeTasks::add($pdo, 'area:records', 'Decide: legal texts', 'Tier 5', 'test', 'tester', 1, '', 'resolution');
$r3 = GaugeTasks::add($pdo, 'area:records', 'Decide: a third one', 'Tier 5', 'test', 'tester', 1, '', 'resolution');
$full = ['decision' => 'When the lock lifts', 'why_you' => '0181 §4: his call', 'boundary' => 'address', 'a_text' => 'Jan 1', 'a_pros' => 'search at launch', 'a_cons' => 'none',
    'b_text' => 'Jan 15', 'b_pros' => 'two quiet weeks', 'b_cons' => 'no search at launch', 'recommend' => 'a', 'delay_impact' => 'G.4 can\'t be scheduled'];
$moves = [
  ['n' => 1, 'session' => $me, 'id' => $r1, 'record' => ['kind' => 'decision', 'body' => 'recorded at Brief']],
  ['n' => 2, 'session' => $me, 'id' => $r1, 'brief' => ['fields' => ['decision' => 'When the lock lifts']]],
  ['n' => 3, 'session' => $me, 'id' => $r1, 'brief' => ['send' => true]],          // incomplete: refused by the gate
  ['n' => 4, 'session' => $me, 'id' => $r1, 'brief' => ['fields' => $full, 'send' => true]],
  ['n' => 5, 'session' => $me, 'id' => $r2, 'brief' => ['fields' => $full + ['recommend' => 'b'], 'send' => true]],
  ['n' => 6, 'session' => $me, 'id' => $r3, 'brief' => ['fields' => ['boundary' => 'not-a-territory']]],   // refused: its own rule
];
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => $moves]));
echo '    ' . implode("\n    ", $lines) . "\n";
ok(count(QueueDispatch::records($pdo, $r1)) === 1, 'a record on a ticket at Brief is kept (move 1)');
ok(str_contains($lines[2], 'refused') && str_contains($lines[2], 'why it needs you'), 'sending an incomplete brief is refused with what it misses (move 3)');
ok((string) GaugeTasks::task($pdo, $r1)['stage'] === 'waiting', 'a complete brief sent: Waiting for you (move 4)');
ok((string) GaugeTasks::brief($pdo, $r1)['why_you'] === '0181 §4: his call', 'the brief move wrote its fields (briefEdit)');
ok(str_contains($lines[5], 'refused') && (string) GaugeTasks::task($pdo, $r3)['stage'] === 'brief', 'a field its rule refuses is refused; it stays at Brief (move 6)');
$again = GaugeTasks::fromGit($pdo, json_encode(['moves' => $moves]));
ok($again === [], 'a second read applies nothing');

// ---- the hold stage --------------------------------------------------------------------------------------------------------
$w = GaugeTasks::add($pdo, 'area:records', 'Work to park', 'parked', 'test', 'tester', 1);
$hl = GaugeTasks::fromGit($pdo, json_encode(['moves' => [
  ['n' => 7, 'session' => $me, 'id' => $w, 'hold' => 'Jason is reworking it'],
  ['n' => 8, 'session' => $me, 'id' => $r3, 'hold' => 'the Founder brings it to the CEO'],
  ['n' => 9, 'session' => $me, 'id' => $w, 'record' => ['kind' => 'decision', 'body' => 'recorded while on hold']],
  ['n' => 10, 'session' => $me, 'id' => $w, 'stage' => 'building'],                // refused while on hold
]]));
echo '    ' . implode("\n    ", $hl) . "\n";
ok((string) GaugeTasks::task($pdo, $w)['stage'] === GaugeTasks::HOLD && GaugeTasks::holdWhy($pdo, $w) === 'Jason is reworking it', 'hold parks it with its reason');
ok(str_contains($hl[3], 'refused') && str_contains($hl[3], 'unhold it first'), 'a stage move on a parked ticket is refused');
ok(GaugeTasks::gate($pdo, GaugeTasks::task($pdo, $w)) === ['its hold is lifted (Unhold; on hold: Jason is reworking it)'], 'its gate says what lifts it');
$pdo->exec("UPDATE control_gauge_tasks SET owner = '' WHERE id = " . $w);
QueueDispatch::drain($pdo);
ok((string) GaugeTasks::task($pdo, $w)['stage'] === GaugeTasks::HOLD && trim((string) GaugeTasks::task($pdo, $w)['owner']) === '', 'the drain leaves a parked ticket alone');
try { GaugeTasks::park($pdo, $w, '', 'tester'); ok(false, 'a hold without a reason is refused'); } catch (RuntimeException $x) { ok(str_contains($x->getMessage(), 'Say why'), 'a hold without a reason is refused'); }

// ---- the queue's folds (control-console) ------------------------------------------------------------------------------------
foreach (['TeamRoster', 'ControlGauges'] as $c) if (is_file($app . '/lib/' . $c . '.php')) require_once $app . '/lib/' . $c . '.php';
require_once $app . '/admin/control-console.php';
$t5 = GaugeTasks::add($pdo, 'area:records', 'Work held for a ruling', 'x', 'test', 'tester', 1);
$pdo->exec("UPDATE control_gauge_tasks SET hold = 'Tier 5: a Founder ruling first (decisions/0180 §3)', tier = 5 WHERE id = " . $t5);
$d4 = GaugeTasks::add($pdo, 'area:records', 'Decide: an empty draft', 'Tier 5', 'test', 'tester', 1, '', 'resolution');
$secs = tv_cb_wq_sections($pdo); $where = [];
foreach ($secs as $s => $rows) foreach ($rows as $r) $where[$r['id']] = [$s, $r];
ok(($where[$r1][0] ?? '') === 'needs' && ($where[$r2][0] ?? '') === 'needs', 'complete, sent briefs are in Needs Founder');
ok(($where[$d4][0] ?? '') === 'backlog' && ($where[$d4][1]['status']['word'] ?? '') === 'Brief' && str_starts_with($where[$d4][1]['sub'], 'Brief: still missing why it needs you, its high-risk territory') && str_ends_with($where[$d4][1]['sub'], ' · the Executive Translator & Briefing Lead writes it')
    && ($where[$d4][1]['role']['name'] ?? '') === 'Executive Translator & Briefing Lead', 'an empty brief is in Backlog, "Brief: still missing …", with the Briefing Lead');
ok(($where[$t5][0] ?? '') === 'backlog' && ($where[$t5][1]['status']['word'] ?? '') === 'Held', 'a Work ticket held for a Tier 5 ruling is Held, not in Needs Founder');
ok(($where[$w][0] ?? '') === 'backlog' && ($where[$w][1]['status']['word'] ?? '') === 'On hold' && $where[$w][1]['sub'] === 'On hold: Jason is reworking it' && $where[$w][1]['stage'] === 'On hold', 'a parked Work ticket: Backlog, On hold, its reason');
ok(($where[$r3][0] ?? '') === 'backlog' && ($where[$r3][1]['status']['word'] ?? '') === 'On hold' && $where[$r3][1]['stage'] === 'Resolution · On hold', 'a parked Resolution is never in Needs Founder');
[$rows, $tot, ] = tv_cb_wq_list($pdo, ['sec' => 'needs']);
$cnt = tv_cb_wq_list($pdo, ['sec' => 'counts'])[2];
ok(count($rows) === 1 && $tot === 1 && (int) $rows[0]['id'] === $r1, 'Needs Founder shows one at a time, the oldest first');
ok(str_starts_with($rows[0]['sub'], '1 of 2 waiting: the next shows once you decide'), 'its line says how many wait');
ok(($cnt['needs'] ?? 0) === 2, 'the fold\'s count says 2');
ok($rows[0]['next'] === ['label' => 'Decide', 'act' => 'page'] && count($rows[0]['_off']) === 7 && ($rows[0]['_off']['assign'] ?? '') === 'A Founder ruling: Decide opens its brief', 'one Decide; the other actions greyed with why');
GaugeTasks::answer($pdo, $r1, 'a', '', 'Jason');
[$rows] = tv_cb_wq_list($pdo, ['sec' => 'needs']);
ok(count($rows) === 1 && (int) $rows[0]['id'] === $r2 && !str_contains($rows[0]['sub'], 'of'), 'once he decides, the next one shows (the last: no count)');

// ---- unhold -----------------------------------------------------------------------------------------------------------------
$ul = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 11, 'session' => $me, 'id' => $r3, 'unhold' => 'the Founder is ready'], ['n' => 12, 'session' => $me, 'id' => $w, 'unhold' => '']]]));
echo '    ' . implode("\n    ", $ul) . "\n";
ok((string) GaugeTasks::task($pdo, $r3)['stage'] === 'brief' && (string) GaugeTasks::task($pdo, $w)['stage'] === 'planning', 'unhold returns each to the stage it was parked from');
$mv = GaugeTasks::moves($pdo, $w);
ok(end($mv)['to_stage'] === 'planning' && str_starts_with((string) end($mv)['why'], 'Off hold'), 'both moves are in its History');

// ---- Site health → the Release & QA lead -------------------------------------------------------------------------------------
require_once $app . '/lib/SiteHealth.php';
$f = fn ($id, $blocks, $title) => ['id' => $id, 'who' => [], 'paths' => [], 'page' => '/x', 'shot_url' => '', 'kind' => 'k', 'rule' => 'R17', 'title' => $title, 'detail' => 'detail of ' . $id,
    'severity' => 'alert', 'sig' => 's-' . $id, 'blocks' => $blocks, 'proposal' => '', 'proposal_url' => '', 'verdict' => '', 'decided' => '', 'first_seen' => '2026-12-01', 'last_seen' => '2026-12-03'];
$f3 = $f('f-3', 0, 'The order page cuts off its total'); $f3['page'] = '/admin/orders';
$d = ['ok' => true, 'error' => '', 'at' => '2026-12-03T10:00:00Z', 'run_url' => '', 'findings' => [$f('f-1', 2, 'Sideways scroll at 390'), $f('f-2', 0, 'A dead link'), $f3]];
$made = SiteHealth::tickets($pdo, $d);
$sh = $pdo->query("SELECT * FROM control_gauge_tasks WHERE source LIKE 'Site health (sh:%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
ok($made === 3 && count($sh) === 3, 'each open finding is one Work ticket');
ok($sh[0]['lane'] === 'it-manager' && (int) $sh[0]['tier'] === 3 && $sh[0]['ticket'] === 'work' && $sh[0]['what'] === 'Site health: R17: Sideways scroll at 390' && str_starts_with($sh[0]['why'], 'On /x. In the way of 2 paths. Alert'), 'no area owns it: the Release & QA lane (it-manager), Tier 3, its words from the finding');
ok($sh[2]['lane'] === 'customer-service-manager', 'a finding on an orders page goes to its owning lane (Customer Service)');
ok($sh[0]['goal'] === 'Live harm (R5): in the way of 2 paths (Site health)' && (string) $sh[1]['goal'] === '', 'its harm is named when it blocks a path; otherwise its lane manager names it');
ok(SiteHealth::tickets($pdo, $d) === 0, 'made once: a second look makes none');
$secs = tv_cb_wq_sections($pdo); $roleOf = []; foreach ($secs as $s => $rows) foreach ($rows as $r) $roleOf[$r['id']] = [$s, $r['role']['name']];
ok(($roleOf[(int) $sh[0]['id']] ?? [])[1] === 'Release & QA Engineering Lead' && $roleOf[(int) $sh[0]['id']][0] !== 'needs', 'it shows with the Release & QA Engineering Lead, not in Needs Founder');
QueueDispatch::dispatch($pdo, (int) $sh[0]['id'], 'test', '', false);
$h = (string) GaugeTasks::task($pdo, (int) $sh[0]['id'])['hold'];
ok(str_contains($h, 'Tier 3: its lane manager triages it first') && (string) GaugeTasks::task($pdo, (int) $sh[0]['id'])['stage'] === 'planning', 'its scope gate holds it for the lane manager: no session starts on its own');
SiteHealth::tickets($pdo, ['ok' => false, 'error' => 'timeout', 'at' => '', 'run_url' => '', 'findings' => []]);
ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE source LIKE 'Site health (sh:%' AND cleared_at IS NULL")->fetchColumn() === 3, 'a failed read closes nothing');
$pdo->exec("UPDATE control_gauge_tasks SET rel = 'fix.zip' WHERE id = " . (int) $sh[0]['id']);
SiteHealth::tickets($pdo, ['ok' => true, 'error' => '', 'at' => '2026-12-03T12:00:00Z', 'run_url' => '', 'findings' => []]);
$left = $pdo->query("SELECT id, done_how FROM control_gauge_tasks WHERE source LIKE 'Site health (sh:%' ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->exec("UPDATE control_gauge_tasks SET cleared_at = NULL WHERE id = " . (int) $sh[2]['id']);
ok($left[(int) $sh[0]['id']] === null || $left[(int) $sh[0]['id']] === '', 'a finding gone whose ticket has a release on it stays open');
ok(str_starts_with((string) $left[(int) $sh[1]['id']], 'Done: off Site health\'s open list'), 'a finding gone closes its own ticket');
$src = file_get_contents($app . '/lib/SiteHealth.php');
ok(!str_contains($src, "Notify::send(\$pdo, 'sitehealth.finding'"), 'no Pulse send to the founders one by one');
$cc = file_get_contents($app . '/admin/control-console.php');
ok(str_contains($cc, '<details class="cb-shf"><summary>') && str_contains($cc, ' · each a ticket in its owning lane</summary>'), 'the board folds the list under its count');

echo "\n" . ($n - $fails) . '/' . $n . " passed\n";
$root->exec('DROP DATABASE IF EXISTS nf');
exit($fails ? 1 : 0);
