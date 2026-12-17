<?php
// tools/deciding-pm-tests/expected_2067b_db.php — #2067 r4b, result vs time on the Work queue and in the PM's work, on a real MariaDB: the live app with this build's files over it.
//   php expected_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Jason's rulings on #2035 (move 14102: "the absence of an expected change also triggers the PM"; move 14104: "result vs time") and his
// direction of 2026-12-17 (move 16154: no ticket sits unattended). Every open ticket carries an expected time for its next step, set by the
// step that moved it (0183's note, tables 2 and 3); one past it with no move is recorded once ("Overdue (#2067 r4): …"), acted on, and the
// PM kicked once; a ticket that moved isn't overdue; the Work queue's late flag and the export read the same expected times.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php expected_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'FlowMeasures', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
if (!is_file("$app/lib/ExpectedTime.php")) { $ok(false, 'app/lib/ExpectedTime.php exists (the live copy has no expected times: an overdue ticket is no event)'); echo "FAILED $f of $n\n"; exit(1); }
require_once "$app/lib/ExpectedTime.php";

// ---- a real database
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS e2067b_test'); $pdo->exec('CREATE DATABASE e2067b_test CHARACTER SET utf8mb4'); $pdo->exec('USE e2067b_test');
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
    $set += ['ticket' => 'work', 'stage' => 'building', 'session' => '', 'goal' => 'g', 'done_when' => 'd', 'priority' => 3];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$asks = []; $runs = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
TaskCall::$sender = fn (string $ev, array $p) => ''; TaskCall::$claims = fn () => [];
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };
$back = function (int $id, int $hours) use ($pdo) {   // everything on the ticket happened $hours ago
    foreach (['UPDATE control_gauge_tasks SET at = UTC_TIMESTAMP() - INTERVAL ? HOUR, owner_at = NULL, session_at = IF(session <> \'\', UTC_TIMESTAMP() - INTERVAL ? HOUR, NULL), level_at = NULL WHERE id = ?', 'UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL ? HOUR WHERE task_id = ?', 'UPDATE control_gauge_task_moves SET at = UTC_TIMESTAMP() - INTERVAL ? HOUR WHERE task_id = ?'] as $q) $pdo->prepare($q)->execute(substr_count($q, '?') === 3 ? [$hours, $hours, $id] : [$hours, $id]);
};
foreach (['owner_at', 'session_at', 'level_at'] as $c) if (!in_array($c, array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field'), true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c DATETIME NULL");

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');
$ok(DecidingPm::on($pdo), 'setup: the deciding PM is on');
$RUN = 'Project Manager (pm-run 49990000001)';
$do = fn (int $id) => QueueDispatch::record($pdo, $id, $RUN, 'decision', DecidingPm::NOTE . 'Do — group "G", P3, scope ok, done_when ok, team: builder, verifier', 'project-manager');
$deliver = fn (int $id) => QueueDispatch::record($pdo, $id, $RUN, 'decision', DecidingPm::DELIVER . 'pm-run 49990000001 delivers it now, group "G", P3', 'project-manager');


// r4b: an overdue delivery the check re-took is work for the PM's next deliver run (DecidingPm::work, the same rule as triage.py), and the
// Work queue's late flag (QueueTruth::flags, the panel and the on-time gauge) names its step and expected time
$tDel = $mk('Overdue: its delivery under way, no release'); $do($tDel); $deliver($tDel);
$tOk = $mk('On time: delivered an hour ago'); $do($tOk); $deliver($tOk);
foreach ([$tDel => 3, $tOk => 1] as $id => $h) $back($id, $h);
$w = DecidingPm::work($pdo);
$ok($w['mode'] === '' || !in_array($tDel, $w['ids'], true), 'before: the delivery under way is not work (' . json_encode($w['ids']) . ')');
SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode(['at' => time() - 900, 'why' => 'setup', 'mode' => 'deliver', 'sig' => 'earlier work', 'out_at' => time() - 600, 'out_run' => 49990000000]));
$asks = [];
ExpectedTime::check($pdo);
$ok($recs($tDel, ExpectedTime::OVERDUE . '%' . ExpectedTime::ACTS['retake'] . '%') === 1, 'the overdue delivery is re-taken, said once');
$w = DecidingPm::work($pdo);
$ok($w['mode'] === 'deliver' && $w['ids'] === [$tDel], 'DecidingPm::work: the re-taken delivery is work again, the on-time one is not (' . json_encode($w['ids']) . ')');
$p = $pm(); $ok(count($p) === 1 && $p[0][1]['mode'] === 'deliver', 'the PM kicked once: a deliver run asked for it');
$deliver($tDel);   // the run takes it: a move
$ok(DecidingPm::work($pdo)['mode'] === '', 'once its new delivery is recorded it is under way again, not work');
ExpectedTime::check($pdo);
$ok($recs($tDel, ExpectedTime::OVERDUE . '%') === 1 && ExpectedTime::state(ExpectedTime::all($pdo)[$tDel]) === 'on time', 'and on time again, with a new expected time');
$pdo->prepare('UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() - INTERVAL 3 HOUR WHERE task_id = ?')->execute([$tDel]);
ExpectedTime::check($pdo);

QueueTruth::context($pdo);
$fl = QueueTruth::flags(GaugeTasks::task($pdo, $tDel), time(), time());
$ok(str_starts_with($fl['late'], 'expected ' . ExpectedTime::STEP['building'] . ' by '), 'the queue\'s late flag names the step and its expected time: ' . $fl['late']);
$ok(QueueTruth::flags(GaugeTasks::task($pdo, $tOk), time(), time())['late'] === '', 'an on-time ticket is not late');
$pdo->prepare("UPDATE control_gauge_tasks SET due_on = CURDATE() - INTERVAL 2 DAY, due_by = 'the CFO', due_why = 'the month close' WHERE id = ?")->execute([$tDel]);
$fl = QueueTruth::flags(GaugeTasks::task($pdo, $tDel), time(), time());
$ok(!QueueTruth::dueSet(GaugeTasks::task($pdo, $tDel)) || str_starts_with($fl['late'], 'was due '), 'a due date someone set comes first: ' . $fl['late']);
$q = array_column(GaugeTasks::queue($pdo), null, 'id');
$ok(($q[$tDel]['flags']['late'] ?? '') !== '' && ($q[$tOk]['flags']['late'] ?? '') === '', 'GaugeTasks::queue (the panel and the on-time gauge) carries it');

echo $f ? "FAILED $f of $n\n" : "all $n passed\n";
exit($f ? 1 : 0);
