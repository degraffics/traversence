<?php
// #1126 r9 (Jason, 2026-12-12 ~19:18 UTC, move 10599: "The process chain for escalation should apply to proving set like everything else"):
// a guard rail's cause ticket on a proving ticket is escalation work the proving set's review never holds. #1211 (#1200's cause) and #1222
// (#237's) were born "Under review: Paused for Proving set", so no agent could close them and the pauses they hold never lifted.
//   1. escalationRuns (pure): a guard:t:N cause ticket runs when N is in the set; a guard:k: one runs; any other ticket is untouched.
//   2. a cause ticket born while the set is in force is not born under review; another ticket still is.
//   3. one already under review (as #1211 is on live) is lifted by the drain's liftSet and by its next start (held), said once on it.
//   4. TaskCall::start sends its call with client_payload.critical (pm-task.yml's pass), and still refuses a ticket outside the set.
// Real classes on a test MariaDB:  DB_HOST=127.0.0.1 DB_DATABASE=lv_r9 DB_USERNAME=… DB_PASSWORD=… php tools/guard-tests/test_escalation_runs_r9.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php test_escalation_runs_r9.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db = getenv('DB_DATABASE') ?: 'lv_r9'; if ($db === 'lv_main' || !preg_match('/^lv_/', $db)) { fwrite(STDERR, "a test database (lv_…) only\n"); exit(2); }
$pdo->exec("DROP DATABASE IF EXISTS `$db`"); $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $pdo->exec("USE `$db`");
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(160) NOT NULL, state VARCHAR(20) NOT NULL, at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT NULL)');
foreach (['ControlLog', 'GaugeTasks', 'QueueDispatch', 'QueueReview', 'QueueTruth', 'TaskCall', 'TeamRunner', 'Switches', 'FlowGuard'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); QueueReview::ensure($pdo); QueueTruth::ensure($pdo); ControlLog::ensure($pdo);
foreach (['build_brief' => 'TEXT NULL', 'due_on' => 'DATE NULL'] as $col => $def) if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $col $def");
foreach (['pm_task_calls', 'team_runner'] as $k) $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, 'on', 0, UTC_TIMESTAMP())")->execute([$k]);
try { Switches::fresh($pdo); } catch (Throwable $x) {}
$fails = 0; $ok = function (string $n, bool $c, $got = null) use (&$fails) { echo ($c ? 'PASS ' : 'FAIL ') . $n . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; };

// 1. pure
$g = fn (string $k) => ['source' => 'The system: a guard rail (' . $k . ', decisions/0183 §5)'];
$ok('guard:t:1200 runs when #1200 is in the set', QueueReview::escalationRuns($g('guard:t:1200'), [10, 1200]));
$ok('guard:t:1200 does not when it is not', !QueueReview::escalationRuns($g('guard:t:1200'), [10, 12000]));
$ok('guard:t:12 is not guard:t:1200', !QueueReview::escalationRuns($g('guard:t:12'), [1200]));
$ok('a kind pause\'s cause ticket runs', QueueReview::escalationRuns($g('guard:k:apply'), [10]));
$ok('an ordinary ticket is not escalation', !QueueReview::escalationRuns(['source' => 'Jason'], [10]) && !QueueReview::escalationRuns([], [10]));

// 2. born during the set
$mk = fn (string $what, string $src) => GaugeTasks::add($pdo, 'area:alarms', $what, 'e2e', $src, 'e2e', 0);
$p1 = $mk('A proving ticket', 'e2e'); $p2 = $mk('Another proving ticket', 'e2e');
QueueReview::$setIds = [$p1, $p2];
$why = QueueReview::PROVING . ' (e2e): agents work only the 2 proving tickets (#' . $p1 . ', #' . $p2 . ') until they reach Done on live; this ticket waits. Undo: unreview.';
$o = $mk('Outside the set', 'e2e');
$pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id = ?')->execute([$why, $o]);
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$c1 = $mk('Guard rail: #' . $p1 . '\'s calls cost past the norm', 'The system: a guard rail (guard:t:' . $p1 . ', decisions/0183 §5)');
$o2 = $mk('Another outside ticket', 'e2e');
$ok('a guard cause ticket on a proving ticket is not born under review', $row($c1)['review_at'] === null, $row($c1));
$ok('… an ordinary ticket still is', $row($o2)['review_at'] !== null && QueueReview::isProving((string) $row($o2)['review_why']), $row($o2));

// 3. held already (live: #1211, #1222)
$c2 = $mk('Guard rail: a apply call on #' . $p2 . ' cost past its norm', 'The system: a guard rail (guard:t:' . $p2 . ', decisions/0183 §5)');
$c3 = $mk('Guard rail: #' . $p1 . ' past its Escalated time', 'The system: a guard rail (guard:t:' . $p1 . ', decisions/0183 §5)');
$pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id IN (?, ?)')->execute([$why, $c2, $c3]);
$lifted = QueueReview::liftSet($pdo);
$ok('the drain\'s liftSet lifts the held cause tickets', in_array($c2, $lifted, true) && in_array($c3, $lifted, true) && $row($c2)['review_at'] === null && $row($c3)['review_at'] === null, $lifted);
$ok('… and leaves an ordinary held ticket held', $row($o2)['review_at'] !== null && !in_array($o2, $lifted, true));
$recs = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE 'Back from review: this is a guard rail%'")->fetchColumn();
$ok('… said once on each', $recs($c2) === 1 && $recs($c3) === 1);
$ok('a second drain lifts nothing more', array_intersect(QueueReview::liftSet($pdo), [$c2, $c3]) === []);
$pdo->prepare('UPDATE control_gauge_tasks SET review_at = UTC_TIMESTAMP(), review_why = ? WHERE id = ?')->execute([$why, $c2]);
$ok('its next start lifts it too (held)', QueueReview::held($pdo, $row($c2)) === '' && $row($c2)['review_at'] === null);
$ok('held still holds an ordinary outside ticket', QueueReview::held($pdo, $row($o2)) !== '');
$ok('a cause ticket for a ticket outside the set stays held', (function () use ($mk, $pdo, $why, $row, $o) {
    $c = $mk('Guard rail: #' . $o . '\'s calls cost past the norm', 'The system: a guard rail (guard:t:' . $o . ', decisions/0183 §5)');
    return $row($c)['review_at'] !== null && QueueReview::held($pdo, $row($c)) !== '';
})());

// 4. the call passes pm-task.yml's gate (the file lists only the proving tickets)
$w = TaskCall::start($pdo, $c1, 'scope');
$ok('the cause ticket\'s start is not refused as outside the set', !str_contains($w, 'outside the proving set'), $w);
$pdo->prepare("UPDATE control_gauge_tasks SET review_at = NULL, review_why = '' WHERE id = ?")->execute([$o2]);
QueueReview::$setIds = [$p1, $p2];
$ok('an ordinary ticket outside the file still is (outsideSet)', QueueReview::outsideSet($o2) !== '' && QueueReview::outsideSet($c1) !== '', [QueueReview::outsideSet($o2)]);
$src = (string) file_get_contents($app . '/lib/TaskCall.php');
$ok('start\'s gate pass is Critical or escalation, and send() carries it as client_payload.critical', str_contains($src, "\$crit = (string) (\$t['level'] ?? '') === 'critical' || QueueReview::escalation(\$pdo, \$t);")
    && str_contains($src, 'self::send($id, $kind, $call, $as, $brief, $mx, $crit)') && str_contains($src, "if (\$critical) \$payload['critical'] = true;"));
$ok('escalation() reads the set in force and the file together', QueueReview::escalation($pdo, $row($c1)) && !QueueReview::escalation($pdo, $row($o2)));

$pdo->exec("DROP DATABASE IF EXISTS `$db`");
echo ($fails ? $fails . ' FAILED' : 'all passed') . "\n"; exit($fails ? 1 : 0);
