<?php
// tools/queue-truth-tests/live_735_test.php — ticket #735 on its live case: Jason's screenshot of the Work queue panel (2026-12-17 ~12:48 UTC,
// https://traversence.com/admin/config/control#cb-wq): "this doesn't seem to be keeping up with the moves nor accurate status of things".
// Each of the four numbers, from the records in git at that moment (live-735.json, made by live_735_fixture.py: the 12:44 export and every
// queue move since 2026-12-13), read by the rule before this build and by this build's code:
//   (1) Building: the export said building 140, of which 3 had a session and 0 a release; a PM delivery plan of any age, or a run that
//       ended (done, a question), still counted as someone building. Now: only a live worker (a claim, an open run, a named release).
//   (2) Rescues: "330 rescues in the last 24 hours": every session-named move on any ticket. Now: a session's move on a ticket the PM
//       delivered, after its plan (DecidingPm::measures' rule); "#170 (1 session move)" had none.
//   (3) "340 of 340 on time · 0 late" with no expected time on any ticket. Now: on time only against an expected time.
//   (4) "228 done this week": verified Done, Done with no check, merged and withdrawn said apart.
//   php live_735_test.php <app folder: the live sync-app with this build's app/ over it>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/lib/QueueTruth.php")) { fwrite(STDERR, "usage: php live_735_test.php <app folder>\n"); exit(2); }
require_once "$app/lib/PmCommand.php"; require_once "$app/lib/QueueTruth.php"; require_once "$app/lib/Rescues.php";
$f = 0; $ok = function (bool $b, string $w, $got = null) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . ($b || $got === null ? '' : ' — ' . json_encode($got)) . "\n"; if (!$b) $f++; };
$L = json_decode((string) file_get_contents(__DIR__ . '/live-735.json'), true);
$now = (int) strtotime($L['at']); $pm = ['on' => true, 'wait' => null, 'delivered' => []];
foreach ($L['delivered'] as $id => $d) $pm['delivered'][(int) $id] = $d;
$ok(count($L['tickets']) === 340, 'the live case: the 12:44 export\'s 340 open tickets (the panel\'s "340 of 340")', count($L['tickets']));

// (1) Building
$stored = array_filter($L['tickets'], fn ($t) => $t['ticket'] === 'work' && $t['stage'] === 'building');
$ok(count($stored) >= 140, 'stored at Building: ' . count($stored) . ' (the export\'s "building 140")');
$worker = array_filter($stored, fn ($t) => $t['session'] !== '' || $t['rel'] !== '');
$ok(count($worker) <= 3, 'of them with a session or a release: ' . count($worker) . ' (Jason: "only 2 have a session and 0 a release")');
$before = function (array $t) use ($pm) {   // the rule before #735: a delivery plan of any age, or a run that ended done or with a question, was "building"
    $d = $pm['delivered'][(int) $t['id']] ?? null; return $t['session'] !== '' || ($d && in_array($d['st'], ['', 'done', 'question'], true));
};
$was = count(array_filter($stored, $before));
$now735 = 0; $why = [];
foreach ($stored as $t) {
    $s = QueueTruth::stageTruth($t + ['rel_now' => $t['rel']], ['live' => false, 'lived' => false, 'pm' => $pm, 'now' => $now]);
    if ($s['stage'] === 'building') $now735++; elseif ($s['why'] !== '') $why[] = $s['why'];
}
$open = count(array_filter($pm['delivered'], fn ($d) => QueueTruth::runOpen($d, $now)));
$ok($was > count($worker), 'before: ' . $was . ' counted as building by the old rule (a run that ended, or a plan of any age, counted as someone building)');
$ok($now735 <= count($worker) + $open && $now735 < $was, 'now: ' . $now735 . ' building, each with a live worker (' . count($worker) . ' claims or releases, ' . $open . ' delivery runs open at 12:48)', $now735);
$ok($why && str_contains($why[0], 'nobody is building it'), 'each one moved out says why: "' . ($why[0] ?? '') . '"');
$ended = array_filter($stored, fn ($t) => ($pm['delivered'][(int) $t['id']]['st'] ?? '') !== '' && $t['session'] === '');
if ($ended) { $t = reset($ended); $c = QueueTruth::condition($t + ['state' => 'open', 'rel_now' => '', '_now' => $now], $pm);
    $ok($c['k'] !== 'progress', 'a ticket whose delivery run ended is not "In progress": #' . $t['id'] . ' is ' . $c['word'], $c); }

// (2) Rescues
$plans = []; foreach ($L['plans'] as $id => $at) $plans[(int) $id] = $at;
$named = array_filter($L['session_moves'], fn ($m) => !$m['new'] && $m['task_id'] !== null);
$ok(count($named) >= 300, 'before: ' . count($named) . ' session-named moves on tickets in the 24 hours (the panel\'s "330 rescues", less those refused)');
$rows = array_map(fn ($m) => ['at' => $m['at'], 'task_id' => (int) $m['task_id'], 'session' => $m['session']], array_values($named));
$day = count(array_filter($rows, fn ($r) => Rescues::after($r, $plans)));
$ok($day < 30 && $day < count($named) / 10, 'now: ' . $day . ' session moves on a ticket the PM delivered, after its plan (at most; refused ones are left out on the site)', $day);
$by = Rescues::count($rows, $plans);
$ok(!isset($by[170]), '#170: no session move after its delivery plan (' . ($plans[170] ?? 'none') . '), so never "the last rescued"', $by[170] ?? null);
$ok(count(array_filter($rows, fn ($r) => $r['task_id'] === 170)) === 0, '#170: no session moved it in the 24 hours at all');

// (3) on time
$q = array_map(fn ($t) => $t + ['state' => 'open', 'due_on' => null, 'flags' => ['late' => '', 'stalled' => ''], 'last_at' => $now - 86400], $L['tickets']);
foreach (array_slice(array_keys($q), 0, 29) as $i) $q[$i]['flags']['stalled'] = 'no activity';   // the panel's 29 stalled
$c = QueueTruth::timeCounts($q, $now); $w = QueueTruth::timeText($c);
$ok($c['untimed'] === 340 && $c['on_time'] === 0 && $c['stalled'] === 29, 'no due date set with its reason: 340 with no expected time, 0 on time', $c);
$ok(!str_contains($w, '340 of 340') && str_contains($w, 'no expected time on any of the 340 open tickets') && str_contains($w, '29 stalled'), 'the reading: "' . $w . '"');
$q[0]['due_on'] = '2026-12-10'; $q[0]['due_by'] = 'CFO (session_x)'; $q[0]['due_why'] = 'the quarter'; $q[0]['flags']['late'] = 'was due';
$q[1]['due_on'] = '2026-12-30'; $q[1]['due_by'] = 'Jason'; $q[1]['due_why'] = 'launch';
$c = QueueTruth::timeCounts($q, $now);
$ok($c['timed'] === 2 && $c['on_time'] === 1 && $c['late'] === 1 && $c['untimed'] === 338, 'with two expected times: 1 of 2 on time, 1 late, 338 with none', $c);

$c = QueueTruth::timeCounts(array_slice($q, 2, 3), $now, [(int) $q[2]['id'] => 'on time', (int) $q[3]['id'] => 'late', (int) $q[4]['id'] => 'none']);
$ok($c['timed'] === 2 && $c['on_time'] === 1 && $c['late'] === 1 && $c['untimed'] === 1, '#2067 r4: an expected next step\'s time (ExpectedTime::state) counts; "none" is no expected time', $c);

// (4) done this week
$cl = QueueTruth::closedWeek([['state' => 'done', 'done_how' => 'Done: r1.zip is live and byte-checked'], ['state' => 'done', 'done_how' => 'Done: cleared by its own check'],
    ['state' => 'done', 'done_how' => 'Consolidated into #12.'], ['state' => 'withdrawn', 'done_how' => 'Withdrawn: a duplicate'], ['state' => 'done', 'done_how' => 'Done: its verify call passed']]);
$ok($cl === ['verified' => 2, 'unverified' => 1, 'merged' => 1, 'withdrawn' => 1], 'closed this week, apart: verified 2, no check 1, merged 1, withdrawn 1', $cl);
$ok(str_starts_with(QueueTruth::closedText($cl), '2 verified Done this week · 1 closed Done with no check on record · 1 merged'), 'its line: ' . QueueTruth::closedText($cl));

// the one computation: the export carries the table's own fold (GaugeTasks::shown), QueueRead reads the same tv_cb_wq_sections
$g = (string) file_get_contents("$app/lib/GaugeTasks.php"); $h = is_file("$app/../website/api/health.php") ? (string) file_get_contents("$app/../website/api/health.php") : '';
$ok(str_contains($g, 'public static function shown(') && str_contains($g, 'tv_cb_wq_sections($pdo)') && str_contains($g, "'sections'"), 'the export\'s folds are the table\'s (tv_cb_wq_sections), with their counts');
$con = (string) file_get_contents("$app/admin/control-console.php");
$ok(str_contains($con, 'QueueTruth::records($pdo)') && str_contains($con, 'QueueTruth::closedText(') && !str_contains($con, "' done this week'"), 'the panel reads the records through QueueTruth and says Done apart');
// (5) the CEO's addition (12:50): "Needs Founder 0" while 7 briefs sat incomplete: counted beside it, and an hour-old one asks the CEO's lane
$ok(str_contains($con, "\$c['_briefs']") && str_contains($con, 'being completed (in Planning, shown here once complete)') && str_contains($g, 'briefs_being_completed'), 'briefs being completed are counted beside Needs Founder, on the panel and in the export');
$ok(str_contains($con, "DecidingPm::helpRequest(\$pdo, (int) \$t['id'], 'Decision Brief'") && str_contains($con, '> 3600'), 'an incomplete brief an hour old goes to the CEO\'s lane as one help request');
echo $f ? "\n$f FAILED\n" : "\nall passed\n"; exit($f ? 1 : 0);
