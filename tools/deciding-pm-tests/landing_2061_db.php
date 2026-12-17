<?php
// tools/deciding-pm-tests/landing_2061_db.php — ticket #2061 r2d on a real MariaDB: the live app with this build's files over it.
//   php claims_2061_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Verdicts need evidence (the CEO's brief for #2061, item 2): "already done" counts only citing a commit, a file:line on the live mirror,
// a passing test or a live-read row, and then goes to the verifier (Confirmation, its verify call), never closed by the claim; "likely" or
// any unproven claim is no claim (said, the ticket left as it was). Cases: #82 (a passing test), #89 (no evidence), #149 ("likely").
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php landing_2061_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

putenv('TV_TEST=1'); require_once "$app/lib/DraftCheck.php";
$main = ['4c87ddec5aa1' => true, 'e2cb86b2a20e' => false]; DraftCheck::$onMain = function (string $sha) use (&$main) { return $main[$sha] ?? null; };
$R81 = 'PM delivery run 49945618118: done · branch pm-task-pm-49945618118-000 (tools-only: paths.mjs, message-promise.mjs) · landed on main with no site release (4c87ddec5aa1, branch pm-task-pm-49945618118-000) · cost $0.41 (the builder\'s call, for the group #81). https://x';
$ok(preg_match(DecidingPm::DELIVERY_LANDED, $R81, $m) === 1 && $m[1] === '49945618118' && $m[2] === '4c87ddec5aa1', 'pure: a delivery result names its landed commit (land.py landed_line)');
$ok(preg_match(DecidingPm::DELIVERY_LANDED, 'PM delivery run 1: done · tools-only: branch pm-task-89 (4c87ddec5), no zip · cost $0.13') === 0, 'pure: an unlanded branch is no landing (#89)');
$W = 'Release withdrawn: its release g99.zip (release #638) was withdrawn: Withdrawn by itself: its checks on staging failed (Release check (before and after): Text contrast 4.5:1: 3.67:1 #b45309 on #e4dcc5). Back at Building.';
$ok(DecidingPm::selfWithdrawn($W) && !DecidingPm::selfWithdrawn('Release withdrawn: its release x.zip (release #1) was withdrawn: by a person. Back at Building.'), 'pure: a self-withdrawn release record');
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS l2061_test'); $pdo->exec('CREATE DATABASE l2061_test CHARACTER SET utf8mb4'); $pdo->exec('USE l2061_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', live_at DATETIME NULL)");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $set += ['ticket' => 'work', 'stage' => 'building', 'session' => '', 'done_when' => 'the path checker signs in as staff on live'];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$task = fn (int $id) => GaugeTasks::task($pdo, $id);
$asks = []; $sent = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) { return []; };
TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');   // #752: these are the one-run cases (N=1, the fallback); parallel_752_db.php covers N > 1
$ok(DecidingPm::on($pdo), 'setup: the deciding PM is on');

$b = 'Builder (pm-run 49945618118, group 000)'; $pm = 'Project Manager (pm-run 49945618118)';
$deliver = function (int $id) use ($pdo, $pm) { QueueDispatch::record($pdo, $id, $pm, 'decision', 'PM triage (#2035): Do — x', 'project-manager'); QueueDispatch::record($pdo, $id, $pm, 'decision', DecidingPm::DELIVER . 'pm-run 49945618118 delivers it now, group "launch checks"', 'project-manager'); };
// #81: tools-only (its plan names tools/), delivered by the PM, landed on main by the run
$t81 = $mk('Message promise path', ['in_scope' => 'tools/page-audit/paths.mjs, tools/path-checker-tests/message-promise.mjs']); $deliver($t81);
QueueDispatch::record($pdo, $t81, $b, 'result', $R81, 'builder');
$ok($recs($t81, 'Landed on main: 4c87ddec5aa1%') === 1, '#81: the site checked main and recorded the Landed on main evidence');
$ok((string) $task($t81)['stage'] === 'confirmation', '#81: a tools-only ticket with its evidence moves to Confirmation (' . (string) $task($t81)['stage'] . ')');
$ok($recs($t81, 'Called a task session (verify%') === 1, '#81: its verify call started; only the verifier\'s pass closes it');
QueueDispatch::record($pdo, $t81, $b, 'result', $R81, 'builder');
$ok($recs($t81, 'Landed on main: 4c87ddec5aa1%') === 1, '#81: once per commit');
// main doesn't hold it: not counted, said once, stays at Building
$t89 = $mk('Launch paths', ['in_scope' => 'tools/path-checker-tests/buy-runners.mjs']); $deliver($t89);
QueueDispatch::record($pdo, $t89, $b, 'result', str_replace('4c87ddec5aa1', 'e2cb86b2a20e', $R81), 'builder');
$ok($recs($t89, 'Landed on main:%') === 0 && $recs($t89, 'Landing not counted:%main doesn%') === 1, '#89: main doesn\'t hold it: not counted, said on the ticket');
$ok((string) $task($t89)['stage'] === 'building', '#89: stays at Building (taken again by the PM: triage "never landed")');
// GitHub doesn't answer: waits under the landing decision; the backstop's regex reads a PM call id (pm-<run>)
$tq = $mk('Unanswered landing', ['in_scope' => 'tools/x.py']); $deliver($tq);
QueueDispatch::record($pdo, $tq, $b, 'result', str_replace('4c87ddec5aa1', 'abcdef1234567', $R81), 'builder');
$ok($recs($tq, TaskCall::LANDING_WAITS . '%for commit abcdef1234567 (task call pm-49945618118)%') === 1, 'unanswered: waits, said with its commit and the PM call');
$main['abcdef1234567'] = true; $pdo->exec("UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE task_id = $tq");
$ok(TaskCall::confirmLanding($pdo, $tq) && $recs($tq, 'Landed on main: abcdef1234567%confirmed at the backstop%') === 1, 'the backstop confirms a PM call\'s landing (its call id has letters: pm-…)');
// a site-files plan isn't landed this way
$ts = $mk('Site change', ['in_scope' => 'app/lib/Guides.php']); $deliver($ts);
QueueDispatch::record($pdo, $ts, $b, 'result', $R81, 'builder');
$ok($recs($ts, 'Landed on main:%') === 0 && $recs($ts, 'Landing not counted:%names site files%') === 1, 'a plan naming site files: not counted (a release carries it)');
// #99: a PM release withdrawn by its checks comes back to the PM (kicked), never an apply call
$t99 = $mk('Per-ring guide counts', ['in_scope' => 'app/lib/Guides.php']); $deliver($t99);
$asks = []; $sent = []; $pdo->prepare('REPLACE INTO search_index_state (k, v, updated_at) VALUES (?, ?, UTC_TIMESTAMP())')->execute([DecidingPm::RUN_STATE, json_encode(['at' => time() - 4000, 'out_at' => time() - 3990, 'sig' => 'x'])]);
QueueDispatch::record($pdo, $t99, 'system · releases', 'decision', $W, 'project-manager');
$ok($recs($t99, 'Called a task session (apply%') === 0, '#99: no apply call (the PM delivers it)');
$ok(in_array($t99, DecidingPm::work($pdo)['ids'], true) && in_array($t89, DecidingPm::work($pdo)['ids'], true) && !in_array($t81, DecidingPm::work($pdo)['ids'], true), 'work(): #99\'s rework and #89\'s unlanded delivery are deliver work again; #81 (landed) isn\'t (' . json_encode(DecidingPm::work($pdo)) . ')');
$ok(count(array_filter($asks, fn ($a) => $a[0] === 'pm-run')) === 1, '#99: the PM is kicked for its rework (' . json_encode($asks) . ')');
// after RETAKE_MAX deliveries it stays with the PM's question
for ($i = 0; $i < 2; $i++) QueueDispatch::record($pdo, $t89, $pm, 'decision', DecidingPm::DELIVER . 'pm-run 2 delivers it now', 'project-manager');
QueueDispatch::record($pdo, $t89, $b, 'result', 'PM delivery run 2: done · tools-only: branch pm-task-89 (4c87ddec5), no zip · cost $0.1', 'builder');
$ok(!in_array($t89, DecidingPm::work($pdo)['ids'], true), 'after 3 deliveries with no landing: not work again (the PM asks)');
// a ticket the PM doesn't deliver keeps TaskCall's own rework path
$t5 = $mk('Not the PM\'s', ['in_scope' => 'app/lib/Guides.php']); $asks = [];
QueueDispatch::record($pdo, $t5, 'system · releases', 'decision', str_replace('g99.zip', 'x5.zip', $W), 'project-manager');
$ok(count(array_filter($asks, fn ($a) => str_contains(json_encode($a), 'rework of #' . $t5))) === 0, 'a ticket the PM doesn\'t deliver: not the PM\'s rework');

$pdo->exec('DROP DATABASE IF EXISTS l2061_test');
echo ($f ? "FAILED $f of $n\n" : "all $n pass\n"); exit($f ? 1 : 0);
