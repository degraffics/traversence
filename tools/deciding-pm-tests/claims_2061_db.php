<?php
// tools/deciding-pm-tests/claims_2061_db.php — ticket #2061 r2c on a real MariaDB: the live app with this build's files over it.
//   php claims_2061_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Verdicts need evidence (the CEO's brief for #2061, item 2): "already done" counts only citing a commit, a file:line on the live mirror,
// a passing test or a live-read row, and then goes to the verifier (Confirmation, its verify call), never closed by the claim; "likely" or
// any unproven claim is no claim (said, the ticket left as it was). Cases: #82 (a passing test), #89 (no evidence), #149 ("likely").
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php claims_2061_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

$c82 = 'the sign-in selector and the staff two-step retry are already in `tools/page-audit/paths.mjs` and `check-kit.mjs`, and `tools/path-checker-tests/staff-in.mjs` passes (4 of 4)';
$c89 = '`tools/page-audit/paths.mjs` already has the paths this ticket asks for.';
$c149 = 'not rebuilt, only recorded as likely fixed';
$ok(DecidingPm::claimCounts($c82)[0] && str_contains(DecidingPm::claimCounts($c82)[1], '4 of 4'), 'pure: a passing test counts (#82)');
$ok(!DecidingPm::claimCounts($c89)[0] && str_contains(DecidingPm::claimCounts($c89)[1], 'cites no'), 'pure: a claim with no evidence is none (#89)');
$ok(!DecidingPm::claimCounts($c149)[0] && str_contains(DecidingPm::claimCounts($c149)[1], 'unproven'), 'pure: "likely" is no claim (#149)');
$ok(str_contains(DecidingPm::evidence('built in 4d919b2bb'), 'commit 4d919b2bb') && str_contains(DecidingPm::evidence('sync-app/lib/X.php:120 sets it'), 'file:line') && str_contains(DecidingPm::evidence('release #640 Live and byte-checked'), 'live read'), 'pure: a commit, a file:line, a live read');
$ok(DecidingPm::evidence('it was added and defaced') === '' && DecidingPm::evidence('ticket 1234567') === '', 'pure: words and numbers alone aren\'t a commit');
$ok(preg_match(DecidingPm::ALREADY_RESULT, 'PM delivery run 49950743893: refused · already done: ' . $c82 . ' · cost $0.20 (x)', $m) === 1 && $m[1] === $c82, 'pure: the older "refused · already done:" result is read');
$ok(preg_match(DecidingPm::ALREADY_RESULT, 'PM delivery run 1: already · a passing test (4 of 4) · ' . $c82 . ' · cost $0.20', $m) === 1 && preg_match(DecidingPm::ALREADY_PLAN, 'PM plan (#2035): already done — ' . $c82, $m2) === 1, 'pure: pm-run\'s "already" status and the plan step\'s "already done —"');

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS c2061_test'); $pdo->exec('CREATE DATABASE c2061_test CHARACTER SET utf8mb4'); $pdo->exec('USE c2061_test');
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
$ok(DecidingPm::on($pdo), 'setup: the deciding PM is on');

$t82 = $mk('Path checker sign-in'); $t89 = $mk('Launch paths'); $t149 = $mk('Releases that passed never went Live'); $tp = $mk('Planned and found done', ['stage' => 'planning']);
$b = 'Builder (pm-run 49950743893, group 000)';
QueueDispatch::record($pdo, $t82, $b, 'result', 'PM delivery run 49950743893: refused · already done: ' . $c82 . ' · cost $0.20 (the builder\'s call, for the group #82). https://x', 'builder');
$x = $task($t82);
$ok((string) $x['stage'] === 'confirmation' && $x['cleared_at'] === null, '#82: a counted claim moves it to Confirmation, still open');
$ok($recs($t82, 'Called a task session (verify%') === 1, '#82: its verify call started (the verifier proves it on live)');
$ok($recs($t82, DecidingPm::CLAIM . 'counted%4 of 4%Undo: queue.py pm ' . $t82 . ' unconfirm') === 1, '#82: said on the ticket with the evidence and its Undo');
QueueDispatch::record($pdo, $t82, $b, 'result', 'PM delivery run 49950743893: refused · already done: ' . $c82 . ' · cost $0.20 (the builder\'s call, for the group #82). https://x', 'builder');
$ok($recs($t82, DecidingPm::CLAIM . 'counted%') === 1, '#82: the same claim moves it once');
DecidingPm::unconfirm($pdo, $t82, 'tester');
$ok((string) $task($t82)['stage'] === 'building', '#82: Undo (queue.py pm <id> unconfirm) takes it back to Building (' . (string) $task($t82)['stage'] . ')');
QueueDispatch::record($pdo, $t89, 'Builder (pm-run 49953545776, group 000)', 'result', 'PM delivery run 49953545776: refused · already done: ' . $c89 . ' · cost $0.17', 'builder');
$ok((string) $task($t89)['stage'] === 'building' && $recs($t89, DecidingPm::CLAIM . 'not counted%cites no%') === 1, '#89: no evidence, no claim: it stays at Building, said on the ticket');
QueueDispatch::record($pdo, $t149, 'Builder (pm-run 49958911161, group 000)', 'result', 'PM delivery run 49958911161: refused · already done: ' . $c149 . ' · cost $0.71', 'builder');
$ok((string) $task($t149)['stage'] === 'building' && $recs($t149, DecidingPm::CLAIM . 'not counted%unproven%') === 1, '#149: "likely" is no claim');
QueueDispatch::record($pdo, $tp, 'Project Manager (pm-run 1, plan 000)', 'decision', 'PM plan (#2035): already done — the live mirror shows it at sync-app/lib/Paths.php:42, built in 4d919b2bb', 'project-manager');
$ok((string) $task($tp)['stage'] === 'confirmation' && $recs($tp, DecidingPm::CLAIM . 'counted%commit 4d919b2bb%') === 1, 'the plan step\'s check before any builder call: a counted claim goes to the verifier from Planning');
$ok($task($tp)['cleared_at'] === null && $task($t82)['cleared_at'] === null, 'no claim closes a ticket by itself');
if (!getenv('KEEP')) $pdo->exec('DROP DATABASE c2061_test');
echo $f ? "$f of $n failed\n" : "all $n passed\n"; exit($f ? 1 : 0);
