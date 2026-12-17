<?php
// tools/queue-truth-tests/stage_truth_test.php — ticket #186 release 2 (Jason, 2026-12-16 ~18:45 UTC, on #186 move 13976: "each stage of the
// queue needs to reflect accurate status and information"; move 13476: "we don't create arbitrary dates and due"). The pure parts:
//   QueueTruth::dueSet / dueSetter / flags (Late only against a date a person or role set, with its reason, saying who),
//   QueueTruth::stageTruth (Building only with a claim, zip or delivery run; Confirmation only with a live release),
//   QueueTruth::odd (the check: each contradiction between a row and its records), QueueTruth::doneVerified,
//   QueueReview::duePlan (the data fix: system-set or unaccounted dates cleared, a person's or role's kept with its setter),
//   tv_cb_wq_route (the Area from the ticket's own words: #99 guides and #89 paths.mjs are not Money).
//   php stage_truth_test.php <app folder: the live sync-app with this build's files over it>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/QueueTruth.php")) { fwrite(STDERR, "usage: php stage_truth_test.php <app folder>\n"); exit(2); }
require_once "$app/lib/PmCommand.php"; require_once "$app/lib/QueueTruth.php"; require_once "$app/lib/QueueReview.php";
$f = 0; $ok = function (bool $b, string $w, $got = null) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . ($b || $got === null ? '' : ' — ' . json_encode($got)) . "\n"; if (!$b) $f++; };
$now = (int) strtotime('2026-12-16 20:00:00 UTC');
$t = fn (array $x) => $x + ['id' => 7, 'at' => '2026-12-01 10:00:00', 'stage' => 'planning', 'ticket' => 'work', 'state' => 'open', 'cleared_at' => null, 'undone_at' => null,
    'due_on' => null, 'due_by' => '', 'due_why' => '', 'level' => 'routine', 'level_at' => null, 'priority' => 4, 'session' => '', 'rel_now' => '', 'done_how' => ''];

// (b) Late only against a real due date
$ok(!QueueTruth::dueSet($t(['due_on' => '2026-12-10'])), 'a date with no setter is not a real due date');
$ok(!QueueTruth::dueSet($t(['due_on' => '2026-12-10', 'due_by' => 'CEO (session_x)'])), 'a setter without a reason: not real');
$ok(!QueueTruth::dueSet($t(['due_on' => '2026-12-10', 'due_by' => 'PM task call (call 12)', 'due_why' => 'triage'])), 'a task call is the system, not a person or role');
$ok(!QueueTruth::dueSet($t(['due_on' => '2026-12-10', 'due_by' => 'system · Project Manager', 'due_why' => 'x y z'])), '"system · " is the system');
$ok(QueueTruth::dueSet($t(['due_on' => '2026-12-10', 'due_by' => 'Jason', 'due_why' => 'the partner launch'])), 'a person with a reason: real');
$fl = QueueTruth::flags($t(['due_on' => '2026-12-10']), $now, $now - 60);
$ok($fl['late'] === '', 'past an invented date: not Late', $fl);
$fl = QueueTruth::flags($t(['due_on' => '2026-12-10', 'due_by' => 'CFO (session_y)', 'due_why' => 'the quarter closes']), $now, $now - 60);
$ok(str_contains($fl['late'], 'was due Dec 10, 2026') && str_contains($fl['late'], 'set by CFO (session_y): the quarter closes'), 'past a real date: Late, saying who set it and why', $fl);
$fl = QueueTruth::flags($t(['level' => 'urgent', 'level_at' => '2026-12-14 10:00:00', 'priority' => 2]), $now, $now - 60);
$ok($fl['late'] === '', 'an Urgent ticket from yesterday is not Late: no date was set', $fl);
$h = [['2026-12-02 10:00:00', 'Session (session_a)', 'Task #7 edited: due not set → 2026-12-05'], ['2026-12-03 10:00:00', 'PM task call (call 9)', 'Task #7 edited: due 2026-12-05 → 2026-12-10']];
$ok(QueueTruth::dueSetter($h, '2026-12-10') === 'PM task call (call 9)' && QueueTruth::dueSetter($h, '2026-12-05') === 'Session (session_a)' && QueueTruth::dueSetter($h, '2026-12-20') === '', 'dueSetter: the History line that set that date');

// the data fix's plan
$ok(QueueReview::duePlan($t(['due_on' => '2026-12-10']), $h)[0] === 'clear', 'set by a task call: cleared');
$ok(QueueReview::duePlan($t(['due_on' => '2026-12-20']), $h)[0] === 'clear', 'no line accounts for it and no goal carries it: cleared');
$ok(QueueReview::duePlan($t(['due_on' => '2026-12-20']), $h, ['id' => 80, 'what' => 'Launch: 1A has guides', 'owner' => 'Editorial Director', 'due_on' => '2026-12-20']) === ['keep', 'goal #80 (Editorial Director)', 'the due date of its goal #80: Launch: 1A has guides'], 'its goal carries the date: kept, the goal\'s owner and the goal as its reason');
$ok(QueueReview::duePlan($t(['due_on' => '2026-12-20']), $h, ['id' => 80, 'what' => 'x', 'owner' => '', 'due_on' => '2027-01-15'])[0] === 'clear', 'a goal with another date: no reason for this one');
$ok(QueueReview::duePlan($t(['due_on' => '2026-12-05']), $h) === ['keep', 'Session (session_a)', ''], 'set by a session (a role at work): kept, its setter recorded, its reason to come');
$ok(QueueReview::duePlan($t(['due_on' => '2026-12-05', 'due_by' => 'Jason']), $h) === ['', '', ''] && QueueReview::duePlan($t([]), $h) === ['', '', ''], 'one with its setter, or none: nothing to do (safe twice)');

// (a) stage truth
$pm = ['on' => true, 'wait' => null, 'delivered' => [8 => ['at' => '2026-12-16 19:00:00', 'st' => '', 'line' => ''], 9 => ['at' => '', 'st' => 'failed', 'line' => 'x']]];
$ev = fn (array $x = []) => $x + ['live' => false, 'lived' => false, 'pm' => $pm, 'now' => $now];   // #735: a run's age against now
$ok(QueueTruth::stageTruth($t(['stage' => 'building']), $ev())['stage'] === 'planning', 'Building with nothing on record: shown in Planning');
$ok(str_starts_with(QueueTruth::stageTruth($t(['stage' => 'building']), $ev())['why'], 'stage said Building, but nobody is building it: no session\'s claim'), '… saying why');   // #735's words
$ok(QueueTruth::stageTruth($t(['stage' => 'building', 'session' => 'Builder (session_z)']), $ev())['why'] === '', 'Building with a claim: Building');
$ok(QueueTruth::stageTruth($t(['id' => 8, 'stage' => 'building']), $ev())['why'] === '', 'Building with the PM\'s delivery run on it: Building');
$ok(QueueTruth::stageTruth($t(['id' => 9, 'stage' => 'building']), $ev())['stage'] === 'planning', 'a delivery run that ended without a release is no build');
$ok(QueueTruth::stageTruth($t(['stage' => 'implementation', 'rel_now' => 'x.zip']), $ev())['why'] === '', 'Implementation with its release named: Implementation');
$ok(QueueTruth::stageTruth($t(['stage' => 'implementation']), $ev())['stage'] === 'planning', 'Implementation with no release: Planning');
$ok(QueueTruth::stageTruth($t(['stage' => 'confirmation', 'rel_now' => 'x.zip']), $ev(['live' => true]))['why'] === '', 'Confirmation with its release Live: Confirmation');
$ok(QueueTruth::stageTruth($t(['stage' => 'confirmation']), $ev(['lived' => true]))['why'] === '', 'Confirmation with a Live record (tooling on main): Confirmation');
$ok(QueueTruth::stageTruth($t(['stage' => 'confirmation', 'rel_now' => 'x.zip']), $ev())['stage'] === 'implementation', 'Confirmation whose release isn\'t Live: Implementation');
$ok(QueueTruth::stageTruth($t(['stage' => 'confirmation', 'session' => 'Builder (s)']), $ev())['stage'] === 'building', 'Confirmation with only a claim: Building');
$ok(QueueTruth::stageTruth($t(['stage' => 'planning', 'session' => 'Builder (s)']), $ev())['why'] === '', 'a stage behind its records keeps its stage (the system moves it on)');
$ok(QueueTruth::stageTruth($t(['stage' => 'waiting', 'ticket' => 'resolution']), $ev())['why'] === '', 'a Resolution is not judged by build records');

// #735 r3 (the export of 2026-12-17 17:33: 53 tickets stored at Building shown at Confirmation on a record's words alone)
$ok(QueueTruth::stageTruth($t(['stage' => 'building']), $ev(['lived' => true]))['stage'] === 'planning', 'Building, nobody on it, only a record saying "Live": Planning, not Confirmation');
$ok(QueueTruth::stageTruth($t(['stage' => 'building']), $ev(['lived' => true, 'relt' => true]))['stage'] === 'confirmation', 'Building, nobody on it, a live release of its own (release.json): Confirmation');
$ok(QueueTruth::stageTruth($t(['stage' => 'building', 'session' => 'B (session_z)']), $ev(['lived' => true]))['why'] === '', 'Building with a claim and a Live record: stays Building');
$ok(QueueTruth::stageTruth($t(['stage' => 'confirmation']), $ev(['lived' => true]))['why'] === '', 'Confirmation with a Live record keeps Confirmation (tooling on main)');

// (d) the check
$ok(QueueTruth::odd($t(['stage' => 'building', 'session' => 'B (s)']), $ev()) === [], 'records agree: nothing flagged');
$o = QueueTruth::odd($t(['stage' => 'building', 'due_on' => '2026-12-10', 'cond' => 'progress']), $ev());
$ok(count($o) === 3, 'Building with nothing, an unsourced date, In progress with nothing: three flags', $o);
$ok(QueueTruth::odd($t(['stage' => 'hold', 'hold_why' => '']), $ev()) === ['On hold with no reason recorded'], 'On hold with no reason: flagged (Stuck only with a stated reason)');
$ok(QueueTruth::odd($t(['stage' => 'hold', 'hold_why' => 'waits on the partner']), $ev()) === [], 'On hold with its reason: fine');
$ok(QueueTruth::odd($t(['state' => 'done', 'done_how' => 'Done: by hand']), $ev()) !== [], 'Done with no check on record: flagged');
foreach (['Done: x.zip is live and byte-checked, and its verifier passed (record 5); closed by the deciding PM (#2035)', 'Done: x.zip is live', 'Consolidated into #618', 'Done: on main (abc123)'] as $how)
    $ok(QueueTruth::doneVerified(['done_how' => $how]), 'verified Done: ' . $how);
$ok(!QueueTruth::doneVerified(['done_how' => 'Done: fixed']) && !QueueTruth::doneVerified(['done_how' => '']), 'a Done with no check is not verified');

// (c) the Area from the ticket's own words
if (is_file("$app/admin/control-console.php")) {
    require_once "$app/admin/control-console.php";
    $r = fn (array $x) => tv_cb_wq_route($x + ['lane' => '', 'flag' => '', 'what' => '', 'why' => '', 'goal' => ''])[1];
    $ok($r(['what' => 'Guides: the article page shows its sources', 'goal' => 'Money protected: the paid plans\' guides']) === 'Guides', 'a guides ticket whose goal names money: Guides, not Money');
    $ok($r(['what' => 'paths.mjs: the path checker walks every page', 'why' => 'the $40 cap', 'goal' => 'Launch gate 3']) !== 'Money', 'paths.mjs (#89): not Money for a dollar sign in its why');
    $ok($r(['what' => 'Refunds above the threshold go to the CFO']) === 'Money', 'a refunds ticket: Money');
    $ok($r(['what' => 'Anything', 'flag' => 'money']) === 'Money' && $r(['what' => 'Anything', 'lane' => 'accounting-manager']) === 'Money', 'a money flag or the Accounting lane: Money');
}
echo $f ? "$f FAILED\n" : "all passed\n"; exit($f ? 1 : 0);
