<?php
// tools/queue-tests/queue-advance.php — ticket #628 on a real MariaDB: GaugeTasks::queue() moves EVERY ticket whose release is live
// from Implementation to Confirmation, not only the first. The 06:27 UTC 2026-12-10 release reused $live (the live releases) as a
// row's Working flag inside the loop, so from the second row on isset($live[$rel]) read a bool and nothing advanced (#42, #22).
//   php queue-advance.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/GaugeTasks.php")) { fwrite(STDERR, "usage: php queue-advance.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS qa_test'); $pdo->exec('CREATE DATABASE qa_test CHARACTER SET utf8mb4'); $pdo->exec('USE qa_test');
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(190) NOT NULL DEFAULT '', state VARCHAR(20) NOT NULL DEFAULT '', live_at DATETIME NULL)");
$ids = [];
foreach (['First, a claim on it', 'Second, its release live', 'Third, its release live', 'Fourth, its release not live'] as $i => $what) {
    $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1); $ids[] = $id;
    $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', stage = 'implementation', rel = ?, session = ? WHERE id = ?")->execute(['r' . $i . '.zip', $i === 0 ? 'session_x' : '', $id]);
}
$pdo->exec("INSERT INTO site_releases (zip_name, state, live_at) VALUES ('r0.zip', 'live', UTC_TIMESTAMP()), ('r1.zip', 'live', UTC_TIMESTAMP()), ('r2.zip', 'live', UTC_TIMESTAMP()), ('r3.zip', 'staged', NULL)");
$q = array_column(GaugeTasks::queue($pdo), null, 'id');
$sg = fn (int $id) => (string) GaugeTasks::task($pdo, $id)['stage'];
$ok($sg($ids[0]) === 'confirmation', 'the first ticket, its release live: Confirmation');
$ok($sg($ids[1]) === 'confirmation' && $sg($ids[2]) === 'confirmation', 'every later ticket whose release is live: Confirmation too (#42, #22)');
$ok($sg($ids[3]) === 'implementation', 'a release not live yet: still Implementation');
$mv = (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_task_moves WHERE to_stage = 'confirmation' AND who = 'the system'")->fetchColumn();
$ok($mv === 3, 'each move in the moves table, by the system (' . $mv . ')');
$ok($q[$ids[0]]['state'] === 'fixing' && $q[$ids[3]]['state'] === 'fixing', 'their states still read (a named release: being fixed)');
GaugeTasks::queue($pdo);
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_task_moves WHERE to_stage = 'confirmation'")->fetchColumn() === 3, 'read again: no move twice');
$pdo->exec('DROP DATABASE qa_test');
echo $f ? "\n$f failed\n" : "\nall passed\n"; exit($f ? 1 : 0);
