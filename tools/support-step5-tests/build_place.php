<?php
// sm-queue-stalled-1111 (#572, support move 3532): on 2027-01-01 six build jobs (calls rel-st…) waited at the Batch service from 10:18 to past
// 13:40 UTC and held all six of RUN_CAP's places, so no session task started after 11:11. A build job holds a place for
// SupportRun::BUILD_PLACE_MIN (LOST_CALL_MIN, 90) after its call; after that it waits at Batch without one (still Running, its answer still
// applied by BatchRun::finish), and the clock's sweep starts the next task in line. A session's call (st-…) still counts until lostCalls
// settles it. Real SupportQueue/SupportRun on MariaDB. Writes and puts back the copy's pause file: run it on a copy of the site, never the live
// folder.
//   MYSQL_TEST_DSN=… php build_place.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php build_place.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/UsageMeter.php'; require_once $app . '/lib/BatchRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'site_release_settings'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$hadState = (bool) $pdo->query("SHOW TABLES LIKE 'search_index_state'")->fetchColumn();
if (!$hadState) $pdo->exec('CREATE TABLE search_index_state (k VARCHAR(80) NOT NULL PRIMARY KEY, v VARCHAR(200) NOT NULL, v_long MEDIUMTEXT NULL)');
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $R = 'SupportRun';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
$put = function (?array $d) use ($pf) { if ($d === null) { @unlink($pf); return; } @mkdir(dirname($pf), 0777, true); file_put_contents($pf, json_encode($d)); };
$sent = []; $R::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = (int) ($p['task'] ?? 0); return ''; };
$R::$runnerState = fn (string $f) => 'active';
$S::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$area = $S::areas()[0];
$mk = function (string $subject) use ($pdo, $S, $area) { $id = $S::open($pdo, ['channel' => 'Agent', 'category' => 'Question', 'area' => $area, 'subject' => $subject, 'request' => 'Please look.', 'sent_by' => 'Session', 'priority' => 3, 'tier' => 1], 'Code'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = " . (int) $id); return $id; };
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$add = function (int $tk, string $what, string $action = 'diagnose') use ($pdo, $S, &$sent) { $was = $sent; $S::$follow = false; $id = $S::addTask($pdo, $tk, $what, $action, 'Project Manager', 'Code'); $S::$follow = true; $sent = $was; $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '', done_at = NULL, evidence = NULL WHERE id = $id"); return $id; };
// only this test's own tasks are under way: a new ticket's own first steps (its Diagnostic and the rest) are set aside as Done
$mine = []; $quiet = function () use ($pdo, &$mine) { $pdo->exec("UPDATE support_tasks SET status = 'Done', call_id = '', next_step = '' WHERE id NOT IN (" . implode(',', $mine ?: [0]) . ")"); };
$ago = fn (int $min) => gmdate('ymdHis', time() - $min * 60);
// a build job at the Batch service, as sendBuildJob leaves it: Running on its rel-st call, sent $min minutes ago
$building = function (int $id, int $min) use ($pdo, $ago) { $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, next_step = 'Running: built by the site''s release job (Batch)' WHERE id = ?")->execute(['rel-st' . $id . '-' . $ago($min), $id]); };

try {
    $put(['off' => true, 'off_why' => 'move 1398', 'allow' => [5, 6]]);
    $ok('the place a build job holds lasts as long as a lost call\'s window (90 minutes)', $R::BUILD_PLACE_MIN === $R::LOST_CALL_MIN && $R::BUILD_PLACE_MIN === 90);

    // 1. six build jobs sent within the window hold the six places; a session task waits in line
    $b = [];
    for ($i = 1; $i <= 6; $i++) { $k = $mk('Build ' . $i); $b[$i] = $add($k, 'Build the release ' . $i, 'build'); $mine[] = $b[$i]; $quiet(); $building($b[$i], 10 + $i); }
    $ok('six build jobs sent 11 to 16 minutes ago count as six runs', $R::inFlight($pdo) === 6, $R::inFlight($pdo));
    $w = $mk('A session task'); $st = $add($w, 'Find the answer in what is set'); $mine[] = $st; $quiet();
    $sent = []; $R::onTask($pdo, $st);
    $ok('the session task is held in line for a free place', $task($st)['status'] === 'Queued' && (string) $task($st)['call_id'] === '' && $sent === [] && strpos((string) $task($st)['next_step'], $R::PLACE) === 0, $task($st));

    // 2. the window's edge: at 89 minutes a build job still holds its place; past 90 it does not
    $building($b[1], 89);
    $ok('a build job sent 89 minutes ago still holds its place', $R::inFlight($pdo) === 6, $R::inFlight($pdo));
    $building($b[1], 91);
    $ok('a build job sent 91 minutes ago holds none (five runs)', $R::inFlight($pdo) === 5, $R::inFlight($pdo));

    // 3. the stall of 2027-01-01: every build job past its window; the clock's sweep starts the task in line
    foreach ($b as $i => $id) $building($id, 100 + $i * 20);
    $ok('six build jobs waiting at Batch past 90 minutes hold no place', $R::inFlight($pdo) === 0, $R::inFlight($pdo));
    $sent = []; $R::sweep($pdo);
    $ok('the sweep sends the task that was in line', in_array($st, $sent, true) && (string) $task($st)['call_id'] !== '' && strpos((string) $task($st)['next_step'], $R::SENT) === 0, [$sent, $task($st)]);
    $still = true; foreach ($b as $id) { $t = $task($id); if ($t['status'] !== 'Running' || strpos((string) $t['call_id'], 'rel-st' . $id . '-') !== 0) $still = false; }
    $ok('...and the build jobs are still Running on their calls (their answers are applied when the batches end)', $still);
    $ok('...and the session run counts as one of the six', $R::inFlight($pdo) === 1, $R::inFlight($pdo));

    // 4. a session's call is never released by this rule: it counts until its result or lostCalls
    $k2 = $mk('An old session run'); $s2 = $add($k2, 'Another answer'); $mine[] = $s2; $quiet();
    $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, next_step = 'Running: by the Batch lane (the plan is out)' WHERE id = ?")->execute(['st-' . $s2 . '-' . $ago(80), $s2]);
    $ok('a session or Batch-lane call (st-…) still counts as a run, whatever its age here', $R::inFlight($pdo) === 2, $R::inFlight($pdo));

    // 5. the source says why (the ticket and its move), so the rule is never taken for a mistake
    $src = (string) file_get_contents($app . '/lib/SupportRun.php');
    $ok('inFlight names the stall it answers (sm-queue-stalled-1111, #572)', strpos($src, 'sm-queue-stalled-1111 (#572') !== false && strpos($src, "t.call_id LIKE 'rel-st%'") !== false);
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
    if (!$hadState) $pdo->exec('DROP TABLE IF EXISTS search_index_state');
}
echo $fails === 0 ? "all $n passed\n" : "$fails of $n failed\n";
exit($fails === 0 ? 0 : 1);
