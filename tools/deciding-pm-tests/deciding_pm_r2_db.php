<?php
// tools/deciding-pm-tests/deciding_pm_r2_db.php — ticket #2035 release 2 on a real MariaDB: the live app with this build's files over it.
//   php deciding_pm_r2_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Part 2: delivers() (a run's plan on a ticket lets its event calls start while the stage dispatch is off: TaskCall::onLive and
// onReviewHold), capacity() (health.php's claude_capacity: UsageMeter::capacityWhy, the Batch lane's kinds while short), the wait on #2035
// as a state and resume() on the event that frees capacity (said once, safe twice), measures() (the trial's measures from the records).
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php deciding_pm_r2_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS dpm2_test'); $pdo->exec('CREATE DATABASE dpm2_test CHARACTER SET utf8mb4'); $pdo->exec('USE dpm2_test');
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_by INT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    if ($set) { $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); } return $id; })();
// ticket #2035 itself, so the move's line lands on it
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $t2035 = $mk('The PM rebuilt as one deciding agent');
$ok($t2035 === 2035, 'the test ticket is #2035');


// the stage dispatch off by the deciding PM
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
$ok(DecidingPm::on($pdo) && !TaskCall::on($pdo), 'the deciding PM is on, the stage dispatch off');

// delivers(): only a ticket whose plan the run recorded
$a = $mk('Delivered one', ['stage' => 'building']); $b = $mk('Not delivered', ['stage' => 'building']);
$ok(!DecidingPm::delivers($pdo, $a) && !TaskCall::pmDelivers($pdo, $a), 'before its plan: not the run\'s');
DecidingPm::note($pdo, $a, 'Project Manager (pm-run 1)', DecidingPm::DELIVER . 'pm-run 1 delivers it now, group "g", P2, team: builder, verifier');
$ok(DecidingPm::delivers($pdo, $a) && TaskCall::pmDelivers($pdo, $a) && !DecidingPm::delivers($pdo, $b), 'after its plan: the run\'s (and only that ticket)');
$ok(TaskCall::onLive($pdo, $b) === 'task calls are switched off', 'a ticket not delivered: no verify call while the stage dispatch is off');
$w = TaskCall::onLive($pdo, $a);
$ok($w !== 'task calls are switched off', 'a delivered ticket: its Live event reaches the verify step (' . mb_substr($w, 0, 80) . ')');
// #2035 r3g-2 (item 0, #632): while the deciding PM is on it owns every held release's reviews, delivered or not (was: no review call)
$ok(TaskCall::onReviewHold($pdo, ['ticket' => $b, 'rid' => 5, 'due' => ['design' => 'Design reviewer']]) !== 'task calls are switched off', 'a held release of a ticket not delivered: its review call is the PM\'s now (r3g-2)');
$w = TaskCall::onReviewHold($pdo, ['ticket' => $a, 'rid' => 5, 'due' => ['design' => 'Design reviewer']]);
$ok($w !== 'task calls are switched off', 'a delivered ticket\'s held release: its review call goes on (' . mb_substr($w, 0, 80) . ')');
SearchIndex::setState($pdo, DecidingPm::STATE, json_encode(['on' => false]));
$ok(!DecidingPm::delivers($pdo, $a), 'with the deciding PM undone, delivers() is false (the stage dispatch decides again)');
SearchIndex::setState($pdo, DecidingPm::STATE, json_encode(['on' => true, 'key' => 'pm-2035-1']));

// capacity(): ok, then a usage hold (the Batch lane's kinds named)
UsageMeter::forget();
$c = DecidingPm::capacity($pdo);
$ok($c['ok'] === true && $c['session'] === '' && $c['batch_lane'] === [] && $c['wait'] === null, 'capacity: a session may start, nothing waits');
UsageMeter::hold($pdo, time() + 3600, 'a test call'); UsageMeter::forget();
$c = DecidingPm::capacity($pdo);
$ok($c['ok'] === false && str_starts_with($c['session'], 'paused: Claude usage') && $c['batch_lane'] === UsageMeter::BATCH_KINDS && $c['until'] !== null, 'a usage hold: not ok, why, the Batch lane\'s kinds and the reset');

// the wait: a state on #2035, resumed on the event once capacity is back, said once
$tickets0 = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();
DecidingPm::note($pdo, 2035, 'Project Manager (pm-run 7)', DecidingPm::WAIT . 'mode deliver, run 7: paused: Claude usage limit stopped x.');
$wt = DecidingPm::waiting($pdo);
$ok($wt && $wt['mode'] === 'deliver' && DecidingPm::capacity($pdo)['wait'] !== null, 'the wait reads back with its mode');
$ok((int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $tickets0, 'the wait opened no ticket (a state on #2035)');
$ok(DecidingPm::resume($pdo) === '' && DecidingPm::waiting($pdo) !== null, 'still held: resume does nothing, the run keeps waiting');
SearchIndex::setState($pdo, UsageMeter::HOLD, json_encode(['until' => time() - 1, 'why' => 'x', 'at' => 'y'])); UsageMeter::forget();
$r = DecidingPm::resume($pdo);
$ok(str_contains($r, 'waits') || str_contains($r, 'started again'), 'capacity back: resume asks GitHub (here it says why it can\'t: ' . mb_substr($r, 0, 90) . ')');
// a test can't reach GitHub; the asked-again record is what follows a 204, so write it as resume does and check the state ends
DecidingPm::note($pdo, 2035, DecidingPm::BY, DecidingPm::AGAIN . 'capacity is back');
$ok(DecidingPm::waiting($pdo) === null && DecidingPm::resume($pdo) === '', 'after it started again: nothing waits, resume is safe twice');

// measures(): from the records
DecidingPm::note($pdo, $b, 'Project Manager (pm-run 1)', DecidingPm::NOTE . 'Do: x · group: g');
DecidingPm::note($pdo, $a, 'Project Manager (pm-run 1)', DecidingPm::NOTE . 'Do: y');
$c1 = $mk('closed'); DecidingPm::note($pdo, $c1, 'Project Manager (pm-run 1)', DecidingPm::NOTE . 'Close: z');
$c2 = $mk('t5'); DecidingPm::note($pdo, $c2, 'Project Manager (pm-run 1)', DecidingPm::NOTE . 'Tier 5: q');
DecidingPm::note($pdo, 2035, 'Project Manager (pm-run 1)', 'PM triage run 11 sent to the site as triage-2035-11: 4 tickets: 2 do, 0 merge, 1 close, 0 done, 1 tier5; the executives agreed with 3 of 4 spot-checked; cost $1.50 (the PM\'s and the executives\' calls)');
DecidingPm::note($pdo, 2035, 'Project Manager (pm-run 1)', 'PM triage run 11 (the deciding PM, Part 1): 4 tickets …; the executives agreed with 3 of 4 spot-checked');
DecidingPm::note($pdo, 2035, 'Project Manager (pm-run 1)', 'PM delivery run 12 group 000 (#' . $a . '): done · x.zip; cost $2.50');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'PM task call (verify, call v1)', 'verifier', 'outcome', 'Task call v1: done · all shown · cost $0.50')")->execute([$a]);
$pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 HOUR) WHERE id = ?")->execute([$a]);
$m = DecidingPm::measures($pdo);
$ok(($m['verdicts']['do'] ?? 0) === 2 && ($m['verdicts']['close'] ?? 0) === 1 && ($m['verdicts']['tier5'] ?? 0) === 1, 'verdicts counted by kind');
$ok($m['agreed'] === 3 && $m['sampled'] === 4, 'triage accuracy from the run\'s result line only (not twice)');
$ok($m['delivered'] === 1 && $m['done'] === 1 && abs($m['usd'] - 4.5) < 0.001 && $m['per_done'] === 4.5, 'Done on live with a passing verify; cost per Done = the runs\' lines plus its calls ($' . $m['usd'] . ')');
$ok($m['hours'] !== null && $m['hours'] >= 1.9 && $m['hours'] <= 2.1 && $m['rescues'] === 0, 'time to Done ~2 hours, no rescue (' . $m['hours'] . ')');
$pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'Builder (session_01ABCDEFGHJK)', 'builder', 'decision', 'I fixed it by hand')")->execute([$a]);
$ok(DecidingPm::measures($pdo)['rescues'] === 1, 'a session recording on a delivered ticket after its plan is a rescue');
$ok(DecidingPm::verdictOf(DecidingPm::NOTE . 'Tier 5: x') === 'tier5' && DecidingPm::verdictOf(DecidingPm::NOTE . 'Done: r') === 'done' && DecidingPm::verdictOf('other') === '', 'verdictOf');
$pdo->exec('DROP DATABASE dpm2_test');
echo $f ? "$f failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
