<?php
// tools/queue-tests/queue-read-2061.php — #2061 r2a on a real MariaDB: the deciding PM's queue read with no browser
// (app/lib/QueueRead.php, served by website/api/queue-read.php): the same export as live-read.mjs READ=queue-review
// (tools/page-audit/live-read-queue.mjs readQueue, deep), field for field, from the server's own reads; read-only.
//   php queue-read-2061.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/QueueRead.php")) { fwrite(STDERR, "usage: php queue-read-2061.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'QueueRead'] as $c) require_once "$app/lib/$c.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

// pure: one table row and its ticket's row, as readQueue writes them
$r = ['id' => 7, 'title' => 'Fix it', 'stage' => 'Building', 'role' => ['name' => 'Project Manager'], 'area' => 'Records', 'launch' => 'Launch: gate 2',
    'status' => ['word' => 'Next up'], 'sub' => 's', 'next' => ['label' => 'Open'], 'n' => 3, 'cond' => ['k' => 'queued']];
$row = ['ticket' => 'work', 'stage' => 'building', 'lane' => 'it-manager', 'due_on' => '2026-12-20', 'priority' => '2', 'goal' => 'G', 'rel' => 'a.zip',
    'what' => 'Fix it', 'why' => 'because', 'done_when' => 'it works', 'in_scope' => 'app/lib/X.php', 'who' => 'CEO', 'at' => '2026-12-01 00:00:00', 'tier' => '3', 'parent_id' => '5'];
$t = QueueRead::ticket($r, 'building', $row, [['2026-12-02', 'PM', 'Task #7 moved'], ['2026-12-01', 'CEO', 'Task #77 other'], ['2026-12-01', 'CEO', 'Task #7 made']], 3);
$ok($t['id'] === 7 && $t['section'] === 'building' && $t['role'] === 'Project Manager' && $t['status'] === 'Next up' && $t['next'] === 'Open' && $t['order'] === 3 && $t['condition'] === 'queued', 'pure: the table row\'s fields as readQueue names them');
$ok($t['stage_key'] === 'building' && $t['lane'] === 'it-manager' && $t['due'] === '2026-12-20' && $t['priority'] === 2 && $t['checklist'] === 'G' && $t['release'] === 'a.zip', 'pure: the ticket row\'s fields (stage_key, lane, due, priority, checklist, release)');
$ok($t['done_when'] === 'it works' && $t['in_scope'] === 'app/lib/X.php' && $t['created_by'] === 'CEO' && $t['tier'] === 3 && $t['parent'] === '5', 'pure: deep fields (done_when, in_scope, created_by, tier, parent)');
$ok(count($t['history']) === 2 && $t['history'][0][2] === 'Task #7 made' && $t['history'][1][2] === 'Task #7 moved' && $t['history_total'] === 3, 'pure: History is the ticket\'s own lines only ("Task #77" isn\'t #7), oldest first');
$ok(QueueRead::sections(['needs' => [], 'order' => [], 'planning' => [], 'done' => [], 'stuck' => []]) === ['needs', 'planning', 'stuck'], 'pure: the open sections, without Done and In order');

$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test_qr2061'); $pdo->exec('CREATE DATABASE qa_test_qr2061 CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test_qr2061');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', title VARCHAR(255) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL, staged_at DATETIME NULL, checks_ok TINYINT NULL, log MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(190) PRIMARY KEY, v TEXT NULL)");
$ids = [];
foreach (['planning', 'building', 'confirmation'] as $i => $sg) {
    $ids[$sg] = GaugeTasks::add($pdo, 'area:control-board', 'Ticket in ' . $sg, 'asked', '', 'tester', 1);
    $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = ?, done_when = ?, in_scope = 'app/lib/X.php' WHERE id = ?")->execute([$sg, 'Done when ' . $sg, $ids[$sg]]);
}
$closed = GaugeTasks::add($pdo, 'area:control-board', 'A closed ticket', 'asked', '', 'tester', 1);
$pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = 'confirmation', cleared_at = UTC_TIMESTAMP(), done_how = 'Done: test' WHERE id = ?")->execute([$closed]);
for ($k = 0; $k < 18; $k++) ControlLog::add($pdo, 'control', '', 'Task #' . $ids['building'] . ' line ' . $k, 'tester');
$pdo->prepare("INSERT INTO site_releases (zip_name, title, state, live_at) VALUES ('wq-b.zip', 'b', 'staged', NULL)")->execute();
$pdo->prepare("UPDATE control_gauge_tasks SET rel = 'wq-b.zip' WHERE id = ?")->execute([$ids['building']]);
$before = (int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn();

$q = QueueRead::export($pdo);
$got = array_column($q['tickets'], null, 'id');
// the queue's own steps run on the read, as on the Board: the Building ticket with its release named moves on, the Confirmation one with
// nothing to verify closes; the export is what's open after them
$open = array_map('intval', $pdo->query("SELECT id FROM control_gauge_tasks WHERE cleared_at IS NULL AND undone_at IS NULL")->fetchAll(PDO::FETCH_COLUMN));
$ok($q['n'] === count($q['tickets']) && $q['n'] === count($open) && !array_diff($open, array_keys($got)) && isset($got[$ids['planning']], $got[$ids['building']]), 'export: every open ticket (' . $q['n'] . '; errors: ' . (implode('; ', $q['errors']) ?: 'none') . ')');
$ok(!isset($got[$closed]), 'export: a closed ticket isn\'t in it');
$b = $got[$ids['building']] ?? [];
$ok(in_array($b['stage_key'] ?? '', ['building', 'implementation'], true) && ($b['done_when'] ?? '') === 'Done when building' && ($b['in_scope'] ?? '') === 'app/lib/X.php' && ($b['release'] ?? '') === 'wq-b.zip', 'export: its own row\'s fields');
$hl = array_column($b['history'] ?? [], 2); $p17 = array_search('Task #' . $ids['building'] . ' line 17', $hl, true); $p16 = array_search('Task #' . $ids['building'] . ' line 16', $hl, true);
$ok(count($hl) === 15 && ($b['history_total'] ?? 0) >= 18 && $p16 !== false && $p17 === $p16 + 1 && !in_array('Task #' . $ids['building'] . ' line 0', $hl, true), 'export: the newest 15 History lines, oldest first, with the total (' . ($b['history_total'] ?? 0) . ')');
$ok(($b['releases'][0]['zip'] ?? '') === 'wq-b.zip' && count($q['releases']) === 1, 'export: its releases (VerifyReads) and the release records');
$ok(isset($b['section'], $b['status'], $b['order'], $b['condition'], $b['next']), 'export: the table\'s own fields (section, status, order, condition, next)');
$q2 = QueueRead::export($pdo, false, [$ids['planning']]);
$ok($q2['n'] === 1 && $q2['tickets'][0]['id'] === $ids['planning'] && $q2['tickets'][0]['history'] === [], '?ids and ?history=0: only that ticket, no History');
$ok((int) $pdo->query('SELECT COUNT(*) FROM control_gauge_tasks')->fetchColumn() === $before, 'nothing of its own written: no ticket added');
$j = json_encode(['ok' => true] + $q); $back = json_decode($j, true);
$ok(is_array($back['tickets'] ?? null) && is_array($back['releases_by_ticket'] ?? null), 'JSON: tickets a list, releases_by_ticket an object');
if (!getenv('KEEP')) $pdo->exec('DROP DATABASE qa_test_qr2061');
echo $f ? "$f failed\n" : "all passed\n"; exit($f ? 1 : 0);
