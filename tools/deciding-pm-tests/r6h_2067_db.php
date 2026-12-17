<?php
// tools/deciding-pm-tests/r6h_2067_db.php — #2067 r6h on a real MariaDB: the live app with this build's files over it.
//   php r6h_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// Live counted every call pm-task.yml's gate skipped (#2067 r6g) as a failed call, and a verify whose page was unread twice started again at
// every retype (#139, nine times). Each case marked "live:" fails on the live copy.
//   (a) a skipped call ("Live-read gap (#2067 r6g): …" or "no call re-asks it") is parked: no failure, no incident, no help request
//   (b) the 2nd unread of the same page opens the ticket's live-read gap; a different page or the 1st doesn't; "Live-read gap closed" ends it
//   (c) start() refuses a verify while the gap is open (so Corrections::reverify does too) and starts it once closed
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php r6h_2067_db.php <app folder>\n"); exit(2); }
putenv('TV_TEST=1');
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand', 'DraftCheck'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS r6hx2067_test'); $pdo->exec('CREATE DATABASE r6hx2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE r6hx2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
foreach (['due_on' => 'DATE NULL', 'build_brief' => 'TEXT NULL', 'owner_at' => 'DATETIME NULL', 'session_at' => 'DATETIME NULL', 'level_at' => 'DATETIME NULL', 'audit_key' => "VARCHAR(120) NOT NULL DEFAULT ''", 'tier' => 'TINYINT NULL'] as $c => $d) if (!in_array($c, $have, true)) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $d");
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, v_long MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', log MEDIUMTEXT NULL, live_at DATETIME NULL)");
GaugeTasks::$exportFn = function () {};
TaskCall::$sender = fn (string $ev, array $p) => ''; TaskCall::$claims = fn () => [];
AuditClock::$askFor = fn (string $e, array $p) => ''; AuditClock::$runsFor = fn (string $file) => [];
// GitHub, as the site asks it: main holds these commits; PR #2570 merged as 16230135a; 0000000ff isn't in main; dead1234 gets no answer
$asked = 0;
DraftCheck::$onMain = function (string $sha) use (&$asked): ?bool { $asked++; if (str_starts_with('dead1234', $sha)) return null; foreach (['4ab8490a8', 'ea11ed76d', '16230135a', 'abc1234de'] as $m) if (str_starts_with($sha, $m)) return true; return false; };
if (property_exists('DraftCheck', 'prSha')) DraftCheck::$prSha = fn (int $n): ?string => $n === 2570 ? '16230135a' : '';
$mk = function (string $what, array $set) use ($pdo): int { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $set += ['ticket' => 'work', 'session' => '', 'goal' => 'g', 'priority' => 3, 'rel' => ''];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]);
    $pdo->prepare('DELETE FROM control_ticket_sessions WHERE task_id = ?')->execute([$id]); return $id; };
// a record as the site has it, at a time (raw, so no other event of the test's own runs on it)
$rec = function (int $id, string $at, string $session, string $role, string $kind, string $body) use ($pdo): int {
    $pdo->prepare('INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $at, $session, $role, $kind, $body]); return (int) $pdo->lastInsertId(); };
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$done = fn (int $id) => ($row($id)['cleared_at'] ?? null) !== null;
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$reset = function () { if (property_exists('DecidingPm', 'mainSeen')) DecidingPm::$mainSeen = []; };
$PMC = fn (string $c) => 'PM task call (' . $c . ')';
$call = function (int $id, string $c, string $at, string $outAt, string $outcome) use ($rec, $PMC) {   // a verify call and its outcome
    $rec($id, $at, 'system · Project Manager', 'project-manager', 'decision', 'Called a task session (verify, call ' . $c . ') for #' . $id . ': its Done when on live');
    $rec($id, $outAt, $PMC($c), 'PM task call', 'outcome', 'Task call ' . $c . ': ' . $outcome);
};

$stg = fn (int $id, string $stage) => $pdo->prepare('UPDATE control_gauge_tasks SET stage = ? WHERE id = ?')->execute([$stage, $id]);
$fails = function (int $id) use ($pdo): int { $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND (kind = 'incident' OR body LIKE 'Help request%')"); $st->execute([$id]); return (int) $st->fetchColumn(); };
$KIT = '/admin/growth/meeting-kit';
$unread = fn (string $page) => "couldn't judge after 2 tries on $page (verify-unread; #2067 r2j)";

// ---- (a) a call the gate skipped is parked --------------------------------------------------------------------------------------
$a = $mk('a verify the gate skipped', ['stage' => 'confirmation']);
$call($a, 'c1', '2026-12-17 10:00:00', '2026-12-17 10:05:00', 'asked · ' . TaskCall::GAP . "$KIT was typed verify-unread twice with nothing changed since: its verify isn't run a third time.");
$ok(TaskCall::outcome($pdo, $a, $PMC('c1'), 'Task call c1: asked · ' . TaskCall::GAP . "$KIT was typed verify-unread twice") === 'parked', 'live: a gate-skipped verify is parked');
$ok($fails($a) === 0, 'live: and counts as no failure, incident or help request');
$s = $mk('a scope call the gate skipped', ['stage' => 'planning']);
$rec($s, '2026-12-17 10:00:00', 'system · Project Manager', 'project-manager', 'decision', 'Called a task session (scope, call s1) for #' . $s . ': its plan');
$ok(TaskCall::outcome($pdo, $s, $PMC('s1'), 'Task call s1: asked · This question already has a recorded answer and nothing on the ticket changed since: no call re-asks it (#2067 r6g). The answer: yes') === 'parked' && $fails($s) === 0, 'live: a repeat question the gate skipped is parked too, no failure');
$ok(TaskCall::skippedByGate('it ended on a question but recorded none') === false, 'an ordinary asked line is no skip');

// ---- (b) the gap opens on the 2nd unread of the same page ----------------------------------------------------------------------
$g = $mk('#139: the kit page', ['stage' => 'confirmation']);
$ok(TaskCall::liveGap($pdo, $g) === '', 'no gap at first');
TaskCall::onVerifyUnread($pdo, $g, 'g1', $unread($KIT), '', 'PM', 'failed');
$ok(TaskCall::liveGap($pdo, $g) === '', 'one unread is no gap');
TaskCall::onVerifyUnread($pdo, $g, 'g2', $unread('/admin/orders'), '', 'PM', 'failed');
$ok(TaskCall::liveGap($pdo, $g) === '', 'a different page is no gap');
TaskCall::onVerifyUnread($pdo, $g, 'g3', $unread($KIT), '', 'PM', 'failed');
$ok(strpos(TaskCall::liveGap($pdo, $g), $KIT) !== false, 'live: the 2nd unread of the same page opens the gap, naming it');
$ok(TaskCall::gapIn(['x', TaskCall::GAP . 'p', TaskCall::GAP_END . ': fixed']) === '' && TaskCall::gapIn([TaskCall::GAP_END, TaskCall::GAP . 'p']) === 'p', 'the closing record ends it, a later gap opens again');
$ok(TaskCall::gapIn(['Task call c: asked · ' . TaskCall::GAP . 'p, record "' . TaskCall::GAP_END . '" on the ticket']) !== '' , 'a gap line that quotes the closing words is not a close');

// ---- (c) a verify isn't started while the gap is open ---------------------------------------------------------------------------
$w = TaskCall::start($pdo, $g, 'verify');
$ok(strpos($w, 'parked') === 0 && strpos($w, $KIT) !== false, 'live: start(verify) is refused while the gap is open, naming the page');
$rec($g, '2026-12-17 12:00:00', 'Builder (s)', 'builder', 'decision', TaskCall::GAP_END . ': a test listing number added to the read');
$ok(TaskCall::liveGap($pdo, $g) === '' && strpos(TaskCall::start($pdo, $g, 'verify'), 'parked') !== 0, 'once closed, the verify is not parked by it');
$c = $mk('a ticket with no gap', ['stage' => 'confirmation']);
$ok(strpos(TaskCall::start($pdo, $c, 'verify'), 'parked') !== 0, 'a ticket without a gap is not parked');

$pdo->exec('DROP DATABASE IF EXISTS r6hx2067_test');
echo $f === 0 ? "all $n passed\n" : "$f of $n failed\n";
exit($f === 0 ? 0 : 1);
