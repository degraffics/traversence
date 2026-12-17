<?php
// tools/report-tests/report-stages-2090.php — #2090, the CEO's verify (move 17865) failed on two items; this proves both fixed:
// (2) every stage count in the Report equals the queue's own count for the same snapshot. The live Report (19:20 UTC) showed Planning
//     140, Building 2, Confirmation 120 (the table's folds) while the queue's stage records at 19:17 showed planning 89, building 96,
//     confirmation 67, hold 40. Now the Report counts control_gauge_tasks.stage, the key GaugeTasks::report exports to
//     site-audit/results/build-requests.json ('stage'), named by GaugeTasks::stageName, On hold included.
// (4) Objectives lists only standing directions that have a measure (with its measure and its Now reading); one-off rulings and directions
//     with no measure are one line, "Directions with no measure set: N", naming the owner who sets one; read from the recorded rulings.
//   php report-stages-2090.php <app folder: the live sync-app with the build's app/ over it> [build-requests.json]   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Report.php")) { fwrite(STDERR, "usage: php report-stages-2090.php <app folder> [build-requests.json]\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'Report'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$byKey = function (array $rows): array { $c = []; foreach ($rows as $r) { $k = (string) ($r['stage'] ?? ''); $c[$k] = ($c[$k] ?? 0) + 1; } ksort($c); return $c; };
$nz = function (array $c): array { $c = array_filter($c); ksort($c); return $c; };

// ---- pure: the exported snapshot itself (build-requests.json, written by GaugeTasks::report) --------------------------------------
$snap = $argv[2] ?? dirname(__DIR__, 2) . '/site-audit/results/build-requests.json';
if (is_file($snap)) {
    $j = json_decode((string) file_get_contents($snap), true); $req = (array) ($j['requests'] ?? []);
    $rows = array_map(fn ($q) => ['id' => (int) $q['id'], 'ticket' => (string) ($q['ticket'] ?? 'work'), 'stage' => (string) ($q['stage'] ?? '')], $req);
    $c = Report::stageCounts($rows);
    $ok($req && $nz($c) === $byKey($rows) && array_sum($c) === count($req), 'the exported snapshot (' . basename($snap) . ', ' . ($j['at'] ?? '?') . '): each stage count = the export\'s own count of that stage key (' . json_encode($nz($c)) . ')');
    $r = Report::compose(['now' => time(), 'since' => time() - 86400, 'since_label' => '24 hours ago', 'sections' => [], 'stage_rows' => $rows, 'verifies' => [], 'confirms' => [], 'releases' => [],
        'withdrawn' => [], 'questions' => [], 'run_failures' => [], 'rulings' => [], 'jason' => [], 'opened' => [], 'moves' => []]);
    $t = Report::text($r); $bad = [];
    foreach (['planning' => 'Planning', 'building' => 'Building', 'implementation' => 'Implementation', 'confirmation' => 'Confirmation', 'hold' => 'On hold'] as $k => $w) {
        $want = (int) ($byKey($rows)[$k] ?? 0);
        if (!str_contains($t, "\n" . $w . ': ' . $want . ' · since') || !preg_match('/Open: ' . count($req) . ' \([^)]*\b' . preg_quote($w, '/') . ' ' . $want . '\b/', $t)) $bad[] = "$w $want";
    }
    $ok(!$bad, 'the exported snapshot: In progress and Numbers say the export\'s own count of each stage, On hold included' . ($bad ? ' (wrong: ' . implode(', ', $bad) . ')' : ''));
} else $ok(false, 'build-requests.json read (' . $snap . ')');

// ---- MariaDB: the live tables, the 19:17 snapshot's shape -------------------------------------------------------------------------
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test_rep2090s'); $pdo->exec('CREATE DATABASE qa_test_rep2090s CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test_rep2090s');
$pdo->exec("SET time_zone = '+00:00'");
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', title VARCHAR(255) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL, staged_at DATETIME NULL, checks_ok TINYINT NULL, log MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(190) PRIMARY KEY, v TEXT NULL)");
$mk = function (string $what, string $ticket, string $stage, array $set = []) use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:control-board', $what, 'asked', '', 'tester', 1);
    $pdo->prepare("UPDATE control_gauge_tasks SET ticket = ?, stage = ?, done_when = 'it works', in_scope = 'app/lib/X.php' WHERE id = ?")->execute([$ticket, $stage, $id]);
    foreach ($set as $k => $v) $pdo->prepare("UPDATE control_gauge_tasks SET `$k` = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
// the CEO's 19:17 records: planning 89, building 96, confirmation 67, hold 40; and the other keys the export carries (an Audit at Found and
// Confirmed, a Resolution at Brief, Waiting and On hold, one with no stage). Building rows with no claim are shown by the table at Planning
// or Confirmation (QueueTruth::stageTruth): the Report still counts them where the records hold them.
$want = ['planning' => 89, 'building' => 96, 'confirmation' => 67, 'hold' => 40];
foreach ($want as $k => $m) for ($i = 0; $i < $m; $i++) $mk("W $k $i", 'work', $k, $k === 'hold' ? ['hold' => 'parked for the test'] : []);
$mk('A found', 'audit', 'found'); $mk('A confirmed', 'audit', 'confirmed');
$mk('R brief', 'resolution', 'brief'); $mk('R waiting', 'resolution', 'waiting'); $mk('R held', 'resolution', 'hold');
$mk('No stage', 'work', '');
$closed = $mk('Closed one', 'work', 'confirmation'); $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = 'Done: test' WHERE id = ?")->execute([$closed]);
// the Founder's rulings: two standing directions with a measure, two one-off rulings and a direction with none
$rid = $mk('Rulings', 'work', 'planning');
$rec = function (string $body) use ($pdo, $rid) { $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP(), 'tester', 'CEO', 'decision', ?)")->execute([$rid, $body]); };
$rec("Founder's direction (Jason, 2026-12-17 ~12:20 UTC): 'never a ticket sitting unattended.' Measure: open tickets to zero; no ticket without a move past its expected time.");
$rec("Founder's direction (Jason, 2026-12-17): 'first time, right.' Measure: first-time-right at 70% or better.");
$rec("Founder's ruling (Tier 5, Jason 2026-12-17 ~04:35 UTC): 'Lift A'. The front-end hold is lifted.");
$rec("Founder's direction (Jason, 2026-12-17 ~01:08 UTC): 'Omit 6'. Item 6 is dropped: not built.");
$rec("Founder's direction (Jason, 2026-12-16): 'each stage of the queue needs to reflect accurate status.' Measure: none");

$in = Report::read($pdo, time()); $r = Report::compose($in); $num = $r['numbers']; $t = Report::text($r);
// the queue's own counts, the same minute: (a) its stage records directly, (b) what GaugeTasks::report exports to build-requests.json
$direct = $pdo->query("SELECT stage, COUNT(*) FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL GROUP BY stage")->fetchAll(PDO::FETCH_KEY_PAIR);
$direct = array_map('intval', $direct); ksort($direct);
$export = $byKey((array) (GaugeTasks::report($pdo)['requests'] ?? []));
$ok($in['errors'] === [] || !preg_grep('/^stage records/', $in['errors']), 'the stage records read' . ($in['errors'] ? ' (not read: ' . implode('; ', $in['errors']) . ')' : ''));
$ok($nz($num['by_stage']) === $direct, 'each stage count = the queue\'s stage records read the same minute (' . json_encode($direct) . ')');
$ok($nz($num['by_stage']) === $export, 'each stage count = the export\'s (GaugeTasks::report → build-requests.json) count of that stage key');
$ok($num['by_stage']['planning'] === 90 && $num['by_stage']['building'] === 96 && $num['by_stage']['confirmation'] === 67 && $num['by_stage']['hold'] === 41 && $num['by_stage']['implementation'] === 0, 'the 19:17 case: Planning 89 (+ the rulings\' ticket), Building 96, Confirmation 67, On hold 40 (+ a Resolution held), Implementation 0');
$ok($num['open'] === array_sum($direct) && $num['open'] === array_sum($num['by_stage']), 'open: ' . $num['open'] . ' = the open records = the sum of the stage counts (the closed one not counted)');
$ok(str_contains($t, 'Open: ' . $num['open'] . ' (Planning 90, Building 96, Implementation 0, Confirmation 67, On hold 41, Audit · Found 1, Audit · Confirmed 1, Resolution · Brief 1, Resolution · Waiting for you 1, no stage recorded 1) · by the queue\'s own stage records'), 'Numbers: every stage in the queue\'s words, in its order, On hold included');
$ok(str_contains($t, "\nPlanning: 90 · since") && str_contains($t, "\nBuilding: 96 · since") && str_contains($t, "\nImplementation: 0 · since") && str_contains($t, "\nConfirmation: 67 · since") && str_contains($t, "\nOn hold: 41 · since"), 'In progress: each stage line says the same count as Numbers, On hold included');
$h = Report::html($r);
$ok(str_contains($h, 'href="/admin/config/control?tab=development#wq-stuck"') && str_contains($h, 'href="/admin/config/control?tab=development#wq-building"'), 'the page: On hold links to the Work queue\'s Stuck section (held tickets), each stage to its own');

// (4) Objectives
$obj = $r['sections']['objectives']['lines']; $ot = implode("\n", array_map([Report::class, 'line'], $obj));
$ok(count($obj) === 3 && str_contains($ot, "'never a ticket sitting unattended.'") && str_contains($ot, "'first time, right.'"), 'Objectives: only the two standing directions with a measure');
$ok(str_contains($ot, "Measure: open tickets to zero; no ticket without a move past its expected time.\n    Now: " . $num['open'] . ' open') && str_contains($ot, "Measure: first-time-right at 70% or better.\n    Now: first time right"), 'Objectives: each with its measure and its Now reading, from the same numbers');
$ok(!str_contains($ot, 'Lift A') && !str_contains($ot, 'Omit 6') && !str_contains($ot, 'accurate status') && !str_contains($ot, 'none recorded with it'), 'Objectives: no one-off ruling, no direction without a measure ("Measure: none" is none)');
$ok(end($obj) === 'Directions with no measure set: 3 (one-off rulings and directions recorded without "Measure:"; the CEO sets one when recording the direction)' && $num['no_measure'] === 3 && $num['objectives'] === 2, 'Objectives: the rest in one line, "Directions with no measure set: 3", naming the owner who sets one');
$pdo->exec("DELETE FROM control_ticket_sessions WHERE kind = 'decision'");
$o2 = Report::compose(Report::read($pdo, time()))['sections']['objectives']['lines'];
$ok(count($o2) === 2 && str_starts_with($o2[0], 'No standing direction with a measure is recorded') && $o2[1] === 'Directions with no measure set: 0', 'Objectives: none recorded says so, never typed in');

if (getenv('SHOW')) echo $t;
if (!getenv('KEEP')) $pdo->exec('DROP DATABASE qa_test_rep2090s');
echo $f ? "FAILED $f of $n\n" : "all $n passed\n"; exit($f ? 1 : 0);
