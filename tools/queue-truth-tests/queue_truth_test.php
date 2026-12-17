<?php
// tools/queue-truth-tests/queue_truth_test.php — ticket #609 (item 8 part 1): the Work queue's levels, flags, "Waiting on…",
// the Team's pick order, the old priorities' mapping (the migration's two UPDATEs, run twice on SQLite), and the wiring.
//   php queue_truth_test.php <the build's app folder> <the live mirror's sync-app folder>
declare(strict_types=1);
[$app, $live] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
if (!is_file("$app/lib/QueueTruth.php") || !is_file("$live/lib/PmCommand.php")) { fwrite(STDERR, "usage: php queue_truth_test.php <build app> <live sync-app>\n"); exit(2); }
$lib = is_file("$app/lib/PmCommand.php") ? "$app/lib" : "$live/lib";
require_once "$lib/PmCommand.php"; require_once "$app/lib/QueueTruth.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$now = (int) strtotime('2026-12-10 12:00:00 UTC'); $ago = fn (int $s) => gmdate('Y-m-d H:i:s', $now - $s);
$t = fn (array $x) => $x + ['id' => 1, 'at' => $ago(3600), 'stage' => 'planning', 'ticket' => 'work', 'cleared_at' => null, 'undone_at' => null, 'due_on' => null, 'level' => '', 'level_at' => null, 'priority' => null];

// levels and the mapping
$ok(QueueTruth::fromPriority(1, null) === 'urgent' && QueueTruth::fromPriority(1, '2026-12-20') === 'urgent', 'old priority 1 → Urgent (never Critical)');
$ok(QueueTruth::fromPriority(2, '2026-12-20') === 'due' && QueueTruth::fromPriority(3, '2026-12-20') === 'due' && QueueTruth::fromPriority(null, '2026-12-20') === 'due', '2, 3 or none with a due date → Due');
$ok(QueueTruth::fromPriority(2, null) === 'routine' && QueueTruth::fromPriority(null, '') === 'routine', '2, 3 or none without a date → Routine');
$ok(QueueTruth::level($t(['level' => 'critical', 'priority' => 3])) === 'critical', 'a stored level wins');
$ok(QueueTruth::parse('2') === 'urgent' && QueueTruth::parse('Critical') === 'critical' && QueueTruth::parse('routine') === 'routine' && QueueTruth::parse('5') === '' && QueueTruth::parse('') === '', 'parse: a key, a name or its number; anything else refused');
$ok(QueueTruth::stallMinutes('critical') === 60 && QueueTruth::stallMinutes('urgent') === 240, 'stall: Critical 1 hour, Urgent 4 hours (Jason\'s words, through PmCommand / STALL_HOURS)');
$ok(QueueTruth::stallMinutes('due') === null && QueueTruth::stallMinutes('routine') === null, 'Due and Routine never flag stalled');

// flags
$fl = QueueTruth::flags($t(['level' => 'critical', 'level_at' => $ago(7200)]), $now, $now - 3700);
$ok($fl['stalled'] !== '' && $fl['late'] === '', 'Critical quiet past its hour: stalled; set today: not late');
$fl = QueueTruth::flags($t(['level' => 'critical', 'level_at' => $ago(600)]), $now, $now - 600);
$ok($fl['stalled'] === '', 'Critical active inside its hour: not stalled');
$fl = QueueTruth::flags($t(['level' => 'urgent', 'level_at' => $ago(86400 + 3600)]), $now, $now - 3600);
$ok($fl['late'] === '' && $fl['stalled'] === '', 'Urgent set yesterday and not done: not Late (no date was set; #186 r2, Jason move 13476); active an hour ago: not stalled');
$fl = QueueTruth::flags($t(['level' => 'urgent']), $now, $now - 5 * 3600);
$ok($fl['stalled'] !== '', 'Urgent quiet 5 hours: stalled');
$fl = QueueTruth::flags($t(['level' => 'urgent', 'stage' => 'hold']), $now, $now - 5 * 3600);
$ok($fl['stalled'] === '', 'on hold: never stalled');
$fl = QueueTruth::flags($t(['level' => 'urgent', 'ticket' => 'resolution', 'stage' => 'waiting']), $now, $now - 9 * 3600, 'jason');
$ok($fl['stalled'] === '', 'waiting on Jason: never stalled');
$fl = QueueTruth::flags($t(['level' => 'due', 'due_on' => '2026-12-09', 'due_by' => 'Jason', 'due_why' => 'the partner launch']), $now, $now - 86400 * 9);
$ok($fl['late'] !== '' && $fl['stalled'] === '', 'Due past a date a person set with its reason: late; Due never stalled');
$fl = QueueTruth::flags($t(['level' => 'due', 'due_on' => '2026-12-09']), $now, $now - 86400 * 9);
$ok($fl['late'] === '', 'Due past a date no person or role set with a reason: not Late (#186 r2)');
$fl = QueueTruth::flags($t(['level' => 'routine']), $now, $now - 86400 * 30);
$ok($fl === ['late' => '', 'stalled' => ''], 'Routine a month old: no flag (it rises instead)');
$fl = QueueTruth::flags($t(['level' => 'critical', 'cleared_at' => $ago(60)]), $now, $now - 86400);
$ok($fl === ['late' => '', 'stalled' => ''], 'closed: no flags');

// Waiting on…
$w = fn (array $r, array $c = []) => QueueTruth::waitingOn($t($r), $c);
$ok(($w(['ticket' => 'resolution', 'stage' => 'waiting'])[0] ?? '') === 'jason', 'a Resolution waiting: waiting on Jason');
$ok(($w([], ['hold' => 'Still missing: a goal · Tier 5: a Founder ruling first (decisions/0180 §3)'])[0] ?? '') === 'escalated', 'a Tier 5 hold with no brief: escalated to the ADR manager and the CEO, never "Waiting on Jason" (#186, R20)');
$ok(($w([], ['hold' => 'Tier 4 review: it touches Privacy, so an executive reviews it first'])[0] ?? '') === 'approval', 'a Tier 4 hold: waiting on approval');
$ok(($w([], ['approval' => 'the COO'])[1] ?? '') === 'Waiting on approval: the COO', 'an approval asked: named');
$ok(($w([], ['design' => [['name' => 'UI/UX Manager'], 'pm' => false]])[1] ?? '') === 'Waiting on design: UI/UX Manager' || ($w([], ['design' => [['name' => 'UI/UX Manager']], 'pm' => false])[1] ?? '') === 'Waiting on design: UI/UX Manager', 'design due: named (the stage dispatch on)');
$ok($w([], ['design' => [['name' => 'UI/UX Manager']], 'pm' => true]) === null && $w([], ['gate' => ['a goal'], 'pm' => true]) === null, 'the deciding PM on (#2035): the retired design and scope waits aren\'t shown (#186)');
$ok(($w(['stage' => 'building'], ['batch' => 'msgbatch_1'])[0] ?? '') === 'batch', 'a batch with no answer: waiting on a batch answer');
$ok(($w(['stage' => 'building'], ['help' => ['Help request: which table?']])[1] ?? '') === 'Waiting on a help request: which table?', 'an open help request: named');
$ok(($w([], ['gate' => ['a goal', 'Done when'], 'pm' => false])[1] ?? '') === 'Waiting on its scope: a goal, Done when', 'its scope gap, read now (the stage dispatch on)');
$ok($w([], ['hold' => 'Still missing: a goal', 'gate' => []]) === null, 'a stored "Still missing…" whose gap is filled no longer shows (move 1123)');
$ok($w(['stage' => 'hold'], ['gate' => ['a goal']]) === null && $w(['cleared_at' => $ago(5)], ['gate' => ['a goal']]) === null, 'on hold or closed: waits on nothing');
$ok(($w([], ['hold' => 'Guard STOP: paused'])[0] ?? '') === 'pipeline', 'the guard STOP: waiting on the release pipeline');

// #186: each condition in plain words (decisions/0183's note of 2026-12-12 §3)
$pmOff = ['on' => false, 'wait' => null, 'delivered' => []];
$pmOn = ['on' => true, 'wait' => null, 'delivered' => [21 => ['at' => '2026-12-16 18:00:00', 'st' => '', 'line' => ''], 22 => ['at' => '2026-12-16 17:00:00', 'st' => 'failed', 'line' => 'the call ended with no RESULT line'], 23 => ['at' => '2026-12-16 17:00:00', 'st' => 'question', 'line' => 'which table?']]];
$cd = fn (array $r, array $pm) => QueueTruth::condition($t($r) + ['_now' => (int) strtotime('2026-12-16 20:00:00 UTC')], $pm);   // #735: a run's age against now
$x = $cd(['ticket' => 'resolution', 'stage' => 'waiting', 'state' => 'waiting'], $pmOn); $ok($x['k'] === 'waiting' && $x['word'] === 'Waiting on Jason', 'a Resolution waiting: Waiting on Jason (as Needs Founder)');
$x = $cd(['state' => 'open', 'waiting_on' => ['escalated', 'Escalated: a Tier 5 question']], $pmOn); $ok($x['k'] === 'escalated' && $x['word'] === 'Escalated' && $x['until'] !== '', 'a Tier 5 hold with no brief: Escalated, until the ADR manager\'s verdict');
$x = $cd(['state' => 'fixing', 'rel_now' => 'wq-186.zip', 'stage' => 'implementation'], $pmOn); $ok($x['k'] === 'progress' && str_contains($x['why'], 'wq-186.zip') && str_contains($x['until'], 'byte check'), 'a release in flight: In progress, until Live and the byte check');
$x = $cd(['id' => 21, 'state' => 'open', 'stage' => 'building'], $pmOn); $ok($x['k'] === 'progress' && str_contains($x['why'], 'deciding PM'), 'the PM\'s delivery run on it: In progress');
$x = $cd(['id' => 21, 'state' => 'open', 'stage' => 'building'], ['wait' => ['at' => '2026-12-16 18:10:00', 'mode' => 'deliver', 'why' => 'short']] + $pmOn); $ok($x['k'] === 'delayed' && str_contains($x['why'], 'capacity') && str_contains($x['until'], 'capacity frees'), 'its run waiting for capacity: Delayed: capacity, until capacity frees');
$x = $cd(['id' => 22, 'state' => 'open', 'stage' => 'building'], $pmOn); $ok($x['k'] === 'delayed' && str_contains($x['why'], 'without a release (failed)'), 'its delivery run failed: Delayed, why named');
$x = $cd(['id' => 23, 'state' => 'open', 'stage' => 'building'], $pmOn); $ok($x['k'] === 'waiting' && $x['word'] === 'Waiting on the PM' && str_contains($x['why'], 'which table?'), 'its build asked a question: Waiting on the PM, the question named');
$x = $cd(['id' => 21, 'state' => 'open', 'stage' => 'building'], $pmOff); $ok($x['k'] === 'queued', 'the PM off: a delivery record doesn\'t count');
$x = $cd(['state' => 'working', 'session' => 'Builder (session_01ABCDEFGHIJ)'], $pmOn); $ok($x['k'] === 'progress' && $x['why'] === 'Builder has it', 'a session has it: In progress, who');
$x = $cd(['state' => 'review', 'review_why' => 'the queue review'], $pmOn); $ok($x['k'] === 'delayed' && str_contains($x['until'], 'back from review'), 'Under review: Delayed until it\'s back');
$x = $cd(['state' => 'waiting', 'waiting_on' => ['approval', 'Waiting on approval: the COO']], $pmOn); $ok($x['k'] === 'waiting' && $x['word'] === 'Waiting on approval' && $x['why'] === 'the COO', 'an approval: Waiting on approval, who');
$x = $cd(['state' => 'waiting', 'waiting_on' => ['help', 'Waiting on a help request: which table?']], $pmOn); $ok($x['k'] === 'escalated' && str_contains($x['why'], 'which table?') && str_contains($x['until'], 'Escalation done'), 'a help request: Escalated until "Escalation done" (0183 §7)');
$x = $cd(['state' => 'waiting', 'waiting_on' => ['batch', 'Waiting on a batch answer: msgbatch_1']], $pmOn); $ok($x['k'] === 'delayed' && str_contains($x['why'], 'msgbatch_1'), 'a batch: Delayed on a named event');
$x = $cd(['state' => 'waiting', 'waiting_on' => ['pipeline', 'Waiting on the release pipeline: Guard STOP: paused']], $pmOn); $ok($x['k'] === 'delayed' && str_contains($x['until'], 'guard lifts'), 'the guard STOP: Delayed until it lifts');
$x = $cd(['state' => 'open', '_gate' => ['a goal', 'Done when', 'someone to have it (Take it)']], $pmOn); $ok($x['k'] === 'queued' && $x['why'] === 'next: the deciding PM\'s plan step sets a goal, Done when', 'the PM on, scope missing: Queued, its next step the PM\'s plan step (never "Waiting on its scope")');
$x = $cd(['state' => 'hold', 'stage' => 'hold'], $pmOn); $ok($x['k'] === 'held', 'on hold: held, out of the order');
$x = $cd(['state' => 'done', 'cleared_at' => $ago(5)], $pmOn); $ok($x['k'] === 'closed', 'closed: no condition');

// the pick order
$rows = [
  $t(['id' => 1, 'level' => 'routine', 'at' => $ago(86400)]),
  $t(['id' => 2, 'level' => 'due', 'due_on' => '2026-12-20']),
  $t(['id' => 3, 'level' => 'urgent', 'level_at' => $ago(600)]),
  $t(['id' => 4, 'level' => 'critical', 'level_at' => $ago(60)]),
  $t(['id' => 5, 'level' => 'due', 'due_on' => '2026-12-01']),
  $t(['id' => 6, 'level' => 'routine', 'at' => $ago(86400 * 20)]),
  $t(['id' => 7, 'level' => 'urgent', 'level_at' => $ago(7200)]),
  $t(['id' => 8, 'level' => 'routine', 'at' => $ago(86400 * 3)]),
];
$ids = array_column(QueueTruth::order($rows, $now, 7), 'id');
$ok($ids === [4, 7, 3, 6, 5, 2, 8, 1], 'order: Critical, Urgent oldest first, Due overdue first, a Routine risen past 7 days among the Due by the day it rose (Nov 27, before Dec 1), then Routine oldest first (' . implode(',', $ids) . ')');
$ids = array_column(QueueTruth::order($rows, $now, 30), 'id');
$ok($ids === [4, 7, 3, 5, 2, 6, 8, 1], 'a longer rise keeps the old Routine ticket in its band (' . implode(',', $ids) . ')');
$ok(array_column(QueueTruth::order([$t(['id' => 9, 'priority' => 1]), $t(['id' => 10, 'priority' => 3, 'due_on' => '2026-12-11'])], $now, 7), 'id') === [9, 10], 'no stored level: read through the mapping (old 1 = Urgent first)');

// the migration's mapping, run twice (SQLite stands in for its two UPDATEs; the ALTERs are MySQL's, guarded)
$sql = (string) file_get_contents("$app/migrations/2026-12-10_queue_truth.sql");
preg_match_all('/^UPDATE control_gauge_tasks.*?;/ms', $sql, $m);
$ok(count($m[0]) === 2 && !preg_match('/IF NOT EXISTS|DELIMITER/i', preg_replace('/--[^\n]*/', '', $sql)), 'the migration: two UPDATEs, no IF NOT EXISTS in ALTER, no DELIMITER (R34)');
$db = new PDO('sqlite::memory:'); $db->exec("CREATE TABLE control_gauge_tasks (id INTEGER PRIMARY KEY, kind TEXT, priority INT NULL, due_on TEXT NULL, level TEXT NOT NULL DEFAULT '', priority_was INT NULL)");
foreach ([[1, 1, null], [2, 1, '2026-12-20'], [3, 2, null], [4, 2, '2026-12-20'], [5, 3, null], [6, null, null], [7, null, '2026-12-01']] as [$i, $p, $d]) $db->prepare("INSERT INTO control_gauge_tasks (id, kind, priority, due_on) VALUES (?, 'fix', ?, ?)")->execute([$i, $p, $d]);
$run = function () use ($db, $m) { foreach ($m[0] as $u) $db->exec(rtrim($u, ';')); };
$run(); $a = $db->query('SELECT id, priority, level, priority_was FROM control_gauge_tasks ORDER BY id')->fetchAll(PDO::FETCH_NUM);
$run(); $b = $db->query('SELECT id, priority, level, priority_was FROM control_gauge_tasks ORDER BY id')->fetchAll(PDO::FETCH_NUM);
$want = [[1, 2, 'urgent', 1], [2, 2, 'urgent', 1], [3, 4, 'routine', 2], [4, 3, 'due', 2], [5, 4, 'routine', 3], [6, 4, 'routine', null], [7, 3, 'due', null]];
$ok($a == $want, 'mapped: 1 → Urgent; with a date → Due; else Routine; the old number kept in priority_was');
$ok($b == $a, 'safe twice: a second run changes nothing');
$ok(!in_array('critical', array_column($a, 2), true), 'nothing became Critical by mapping');

// the wiring (source checks)
$g = (string) file_get_contents("$app/lib/GaugeTasks.php"); $tr = (string) file_get_contents("$app/lib/TeamRunner.php"); $qd = (string) file_get_contents("$app/lib/QueueDispatch.php");
$cc = (string) file_get_contents("$app/admin/control-console.php"); $cg = (string) file_get_contents("$app/lib/ControlGauges.php"); $fm = (string) file_get_contents("$app/lib/FounderMail.php");
$ok(str_contains($tr, 'return QueueTruth::order($q, time(), QueueTruth::riseDays($pdo));') && str_contains($tr, 'self::order($q, $pdo)'), 'TeamRunner picks in the levels\' order');
$ok(str_contains($g, "QueueTruth::onNew(\$pdo, \$id, \$tz);"), 'the PM sets a priority on every new ticket');
$ok(str_contains($g, "'working'") && !str_contains($g, "'taken' : ") && !preg_match("/\\? 'late' :/", $g), 'states: Working only with activity; taken and late are no longer states');
$ok(str_contains($g, "'flags' => QueueTruth::flags(") && str_contains($g, "'waiting_on' => \$wait"), 'each row carries its flags and what it waits on');
$ok(substr_count($g, 'self::regate($pdo, ') === 3 && str_contains($g, 'QueueDispatch::scope($pdo, $t, '), 'an edit, a decision attached or "No decision applies" reads a held ticket\'s gate words again at once (move 1123)');
$ok(str_contains($g, "QueueTruth::fromPriority(\$x['priority']"), 'a move\'s old number 1–3 is read through the mapping, never as Critical');
$ok(str_contains($g, "'level', 'asked_by']))") , 'a PM task call can\'t set a level or a special request');
$ok(str_contains($qd, 'QueueTruth::stallCheck($pdo)') && str_contains($fm, "'founder.critical'"), 'a stalled Critical tells Jason (the drain), once per Critical');
$ok(str_contains($cg, "\$c['open'] + \$c['working'] + \$c['waiting'] + \$c['hold'] + \$c['fixing']"), 'the gauge counts every open ticket; late is a flag on some');
$ok(!str_contains($cc, "\$c['taken']") && str_contains($cc, "'Waiting on ' . (QueueTruth::WAIT_KINDS"), 'the page: no "taken" count; "Waiting on…" named');
// #186: one ordering function for the table and the deciding PM
$ok(str_contains($cc, "QueueTruth::sortKey(\$t, \$now,") && str_contains($cc, "function tv_cb_wq_ordered(") && str_contains($cc, "'order' => ['In order'"), 'the page numbers its In order fold by QueueTruth::sortKey (decisions/0183 §3)');
exit($f ? 1 : 0);
