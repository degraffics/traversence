<?php
// sm-queue-stalled-1111 (#572, support move 3532): on 2027-01-01 six build jobs (calls rel-st…) waited at the Batch service from 10:18 to past
// 13:40 UTC and held all six of RUN_CAP's places, so no session task started after 11:11. A build job holds a place for
// SupportRun::BUILD_PLACE_MIN (LOST_CALL_MIN, 90) after its call; after that it waits at Batch without one (still Running, its answer still
// applied by BatchRun::finish), and the clock's sweep starts the next task in line. A session's call (st-…) still counts until lostCalls
// settles it. sm-batch-no-place (#574, the CTO's ruling, support move 3548; ticket move 3550): a build job holds a place only until the Batch
// service confirms its call (the create response with a batch id: the task goes Running); a confirmed one, of any age, holds none. An
// unconfirmed one (Queued on its rel-st call) holds one only until its send fails or lostBuilds ends it after BUILD_PLACE_MIN; a late answer
// still applies; the cap of six holds. Real SupportQueue/SupportRun/BatchRun on MariaDB. Writes and puts back the copy's pause file: run it on a
// copy of the site, never the live folder.
//   MYSQL_TEST_DSN=… php build_place.php <site root copy>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php build_place.php <site root copy>/app\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/UsageMeter.php'; require_once $app . '/lib/BatchRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'site_release_settings', 'ai_batches'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$pdo->exec('CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT NOT NULL DEFAULT 0, name VARCHAR(120) NOT NULL DEFAULT \'\', jobs_path VARCHAR(255) NOT NULL, jobs TEXT NULL, batch_id VARCHAR(120) NOT NULL DEFAULT \'\', status VARCHAR(20) NOT NULL,
  est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL, by_who VARCHAR(80) NOT NULL DEFAULT \'\', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error TEXT NULL, created_at DATETIME NOT NULL, done_at DATETIME NULL)');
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
$mine = []; $quiet = function () use ($pdo, &$mine, &$places) { $pdo->exec("UPDATE support_tasks SET status = 'Done', call_id = '', next_step = '' WHERE id NOT IN (" . implode(',', $mine ?: [0]) . ")"); $places(); };
$ago = fn (int $min) => gmdate('ymdHis', time() - $min * 60);
// sm-queue-six-tickets (#407 move 4747): the places are tickets'. A case that sets a task's state by hand sets its ticket's place as the real path
// would leave it: held while one of its tasks is at work (a session's run, a build job not yet confirmed), let go once none is (sendBuildJob's park)
$places = function () use ($pdo) {
    $work = "SELECT t.ticket_id FROM support_tasks t WHERE (t.status = 'Running' AND t.call_id <> '' AND t.call_id NOT LIKE 'rel-st%') OR (t.status = 'Queued' AND t.call_id <> '')";
    $pdo->exec("UPDATE support_tickets SET run_place = NULL WHERE id NOT IN ($work)");
    $pdo->exec("UPDATE support_tickets SET run_place = UTC_TIMESTAMP() WHERE run_place IS NULL AND id IN ($work)");
};
// a build job at the Batch service, as sendBuildJob leaves it: Running on its rel-st call, sent $min minutes ago
$building = function (int $id, int $min) use ($pdo, $ago, &$places) { $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, next_step = 'Running: built by the site''s release job (Batch)' WHERE id = ?")->execute(['rel-st' . $id . '-' . $ago($min), $id]);  $places(); };

// a build job claimed on its call but not yet confirmed by Batch, as claimCall leaves it: Queued on its rel-st call, sent $min minutes ago
$claimed = function (int $id, int $min) use ($pdo, $ago, &$places) { $pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = ?, next_step = '' WHERE id = ?")->execute(['rel-st' . $id . '-' . $ago($min), $id]);  $places(); };
// a session's run under way: Running on its st- call
$session = function (int $id, int $min) use ($pdo, $ago, &$places) { $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, next_step = 'Running: its session' WHERE id = ?")->execute(['st-' . $id . '-' . $ago($min), $id]);  $places(); };
$ledger = function (string $call, string $status) use ($pdo) { $pdo->prepare("INSERT INTO ai_batches (ticket, name, jobs_path, jobs, batch_id, status, created_at) VALUES (1, ?, ?, '{}', ?, ?, UTC_TIMESTAMP())")->execute(['site:build-' . $call, 'site:build-' . $call, $status === 'sent' || $status === 'done' ? 'msgbatch_t' : '', $status]); };

// no test call ever leaves: the Batch API is this fake (a refusal unless a case sets its own), and the test key is set only while a case sends
BatchRun::$fake = fn (string $m, string $u, ?array $j) => [400, '{"error":{"message":"no call leaves this test"}}'];
BatchRun::$save = fn (string $p, string $t, string $msg) => ['ok' => true];
try {
    $put(['off' => true, 'off_why' => 'move 1398', 'allow' => [5, 6]]);
    $ok('an unconfirmed call\'s place lasts at most a lost call\'s window (90 minutes)', $R::BUILD_PLACE_MIN === $R::LOST_CALL_MIN && $R::BUILD_PLACE_MIN === 90);

    // 1. a confirmed Batch call holds no place: six build jobs Running at Batch (just sent, or long ago) hold none; a session task starts
    $b = [];
    for ($i = 1; $i <= 6; $i++) { $k = $mk('Build ' . $i); $b[$i] = $add($k, 'Build the release ' . $i, 'build'); $mine[] = $b[$i]; $quiet(); $building($b[$i], $i === 1 ? 0 : ($i < 4 ? 10 + $i : 100 + $i * 60)); }
    $ok('six confirmed build jobs (sent 0 minutes to 7 hours ago) hold no place', $R::inFlight($pdo) === 0, $R::inFlight($pdo));
    $w = $mk('A session task'); $st = $add($w, 'Find the answer in what is set'); $mine[] = $st; $quiet();
    $sent = []; $R::onTask($pdo, $st);
    $ok('a session task starts at once beside them', in_array($st, $sent, true) && strpos((string) $task($st)['next_step'], $R::SENT) === 0, [$sent, $task($st)]);
    $ok('...and it is the one run counted', $R::inFlight($pdo) === 1, $R::inFlight($pdo));
    $still = true; foreach ($b as $id) { $t = $task($id); if ($t['status'] !== 'Running' || strpos((string) $t['call_id'], 'rel-st' . $id . '-') !== 0) $still = false; }
    $ok('...and the build jobs are still Running on their calls, waiting at Batch', $still);

    // 2. an unconfirmed call holds a place while it is being sent, and the send's confirmation gives it back
    $k3 = $mk('A build being sent'); $bs = $add($k3, 'Build the release now', 'build'); $mine[] = $bs;
    $k4 = $mk('A build refused'); $bf = $add($k4, 'Build the refused release', 'build'); $mine[] = $bf; $quiet();
    $pdo->exec("UPDATE support_tasks SET status = 'Done' WHERE id = $bf");   // set aside until case 3
    putenv('ANTHROPIC_API_KEY=test-only-not-a-key');   // the key the Batch lane asks for, only while these cases send (to the fake)
    $during = null; $posts = 0;
    BatchRun::$fake = function (string $m, string $u, ?array $j) use (&$during, &$posts, $pdo, $R) { if ($m === 'POST') { $posts++; $during = $R::inFlight($pdo); return [200, '{"id":"msgbatch_place' . $posts . '"}']; } return [200, '']; };
    $R::onTask($pdo, $bs);
    $ok('while Batch has not yet answered its create, the build job holds a place (the session run and it: 2)', $during === 2, $during);
    $ok('once Batch confirms (a batch id) the task is Running on its call', $task($bs)['status'] === 'Running' && strpos((string) $task($bs)['call_id'], 'rel-st' . $bs . '-') === 0, $task($bs));
    $ok('...and holds no place from then on (1: the session run)', $R::inFlight($pdo) === 1, $R::inFlight($pdo));

    // 3. an unconfirmed call whose send fails gives its place back at once
    $pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '' WHERE id = $bf");
    $during = null; $posts = 0;
    BatchRun::$fake = function (string $m, string $u, ?array $j) use (&$during, &$posts, $pdo, $R) { if ($m === 'POST') { $posts++; if ($during === null) $during = $R::inFlight($pdo); return [400, '{"error":{"message":"refused in the test"}}']; } return [200, '']; };
    $R::onTask($pdo, $bf);
    $ok('the refused build held a place while it was being sent', $during === 2, $during);
    $ok('...and after its send failed it holds none (its call cleared, not Running)', $R::inFlight($pdo) === 1 && $task($bf)['status'] !== 'Running' && strpos((string) $task($bf)['call_id'], 'rel-st') !== 0, [$R::inFlight($pdo), $task($bf)]);
    putenv('ANTHROPIC_API_KEY');
    BatchRun::$fake = fn (string $m, string $u, ?array $j) => [400, '{"error":{"message":"no call leaves this test"}}'];

    // 4. an unconfirmed call whose send never came back: counted until lostBuilds ends it after BUILD_PLACE_MIN
    $pdo->exec("UPDATE support_tasks SET status = 'Done', call_id = '' WHERE id IN ($bf, $st)"); $mine = array_values(array_diff($mine, [$bf, $st]));
    $k5 = $mk('A lost send'); $bl = $add($k5, 'Build the lost release', 'build'); $mine[] = $bl; $quiet();
    $claimed($bl, 30);
    $ok('a call claimed 30 minutes ago and never confirmed holds a place', $R::inFlight($pdo) === 1, $R::inFlight($pdo));
    $R::lostBuilds($pdo);
    $ok('...and lostBuilds leaves it inside BUILD_PLACE_MIN', $task($bl)['status'] === 'Queued' && strpos((string) $task($bl)['call_id'], 'rel-st' . $bl . '-') === 0, $task($bl));
    $claimed($bl, 91);
    $R::lostBuilds($pdo);
    $t = $task($bl);
    $ok('past BUILD_PLACE_MIN with no batch in the ledger, lostBuilds ends it (its one retry or its stop) and its place is free', strpos((string) $t['call_id'], 'rel-st' . $bl . '-') !== 0 && $t['status'] !== 'Running' && $R::inFlight($pdo) === 0, [$t, $R::inFlight($pdo)]);
    $ok('...with its reason on the task', strpos((string) $t['next_step'] . ' ' . (string) $t['evidence'], 'never confirmed') !== false, $t);
    // the send reached Batch but its answer was never recorded: the ledger shows the batch, so it is confirmed (Running, no place), not re-sent
    $k6 = $mk('A send Batch took'); $bt = $add($k6, 'Build the taken release', 'build'); $mine[] = $bt; $quiet();
    $claimed($bt, 95); $callT = (string) $task($bt)['call_id']; $ledger($callT, 'sent');
    $R::lostBuilds($pdo);
    $ok('a lost send that Batch took (ledger: sent) is confirmed Running on the same call, with no place', $task($bt)['status'] === 'Running' && (string) $task($bt)['call_id'] === $callT && $R::inFlight($pdo) === 0, [$task($bt), $R::inFlight($pdo)]);

    // 5. a late answer still applies: a build job confirmed 20 hours ago, holding no place, is done by its answer
    $k7 = $mk('A late answer'); $ba = $add($k7, 'Build the late release', 'build'); $mine[] = $ba; $quiet();
    $building($ba, 20 * 60); $callA = (string) $task($ba)['call_id'];
    $ok('a build job 20 hours at Batch holds no place', $R::inFlight($pdo) === 0, $R::inFlight($pdo));
    $R::onBuildAnswer($pdo, $callA, true, 'sent release sample.zip');
    $ok('...and its answer, when the batch ends, still marks the task Done', $task($ba)['status'] === 'Done', $task($ba));

    // 6. the cap of six holds: six session runs fill it, a seventh waits in line; an unconfirmed build counts toward it, a confirmed one does not
    $s6 = [];
    for ($i = 1; $i <= 6; $i++) { $k = $mk('Run ' . $i); $s6[$i] = $add($k, 'Answer ' . $i); $mine[] = $s6[$i]; $quiet(); }
    for ($i = 1; $i <= 5; $i++) $session($s6[$i], 5);
    $claimed($s6[6], 1); $pdo->exec("UPDATE support_tasks SET action = 'build' WHERE id = " . (int) $s6[6]);
    $ok('five session runs and one unconfirmed build job are six, each its own ticket\'s place', $R::inFlight($pdo) === 6 && $R::placesHeld($pdo) === 6, [$R::inFlight($pdo), $R::placesHeld($pdo)]);
    $k8 = $mk('The seventh'); $s7 = $add($k8, 'The seventh answer'); $mine[] = $s7; $quiet();
    $sent = []; $R::onTask($pdo, $s7);
    $ok('the seventh waits in line for a free place', $sent === [] && $task($s7)['status'] === 'Queued' && (string) $task($s7)['call_id'] === '' && strpos((string) $task($s7)['next_step'], $R::PLACE) === 0, $task($s7));
    $building($s6[6], 1);
    $ok('once the build is confirmed its place is free (five)', $R::inFlight($pdo) === 5 && $R::placesHeld($pdo) === 5, [$R::inFlight($pdo), $R::placesHeld($pdo)]);
    $sent = []; $R::sweep($pdo);
    $ok('...and the sweep starts the seventh, filling the cap and not past it', in_array($s7, $sent, true) && $R::inFlight($pdo) === 6 && $R::placesHeld($pdo) === 6, [$sent, $R::inFlight($pdo), $R::placesHeld($pdo)]);
    $ok('a session call (st-…) still counts as a run whatever its age here', (function () use ($session, $s6, $R, $pdo) { $session($s6[1], 80); return $R::inFlight($pdo) === 6; })());

    // 7. the source says why (the ticket and its move), so the rule is never taken for a mistake
    $src = (string) file_get_contents($app . '/lib/SupportRun.php');
    $ok('inFlight names the ruling it carries out (sm-batch-no-place, move 3548)', strpos($src, 'sm-batch-no-place (#574, the CTO\'s ruling, support move 3548') !== false && strpos($src, "t.call_id LIKE 'rel-st%' AND t.status = 'Queued'") !== false);
} finally {
    if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept);
    if (!$hadState) $pdo->exec('DROP TABLE IF EXISTS search_index_state');
    $pdo->exec('DROP TABLE IF EXISTS ai_batches'); putenv('ANTHROPIC_API_KEY');
}
echo $fails === 0 ? "all $n passed\n" : "$fails of $n failed\n";
exit($fails === 0 ? 0 : 1);
