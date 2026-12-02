<?php
// tools/task-seed-tests/seed10.php: task-seed-10 on a real MariaDB (php seed10.php <live app/lib> <seed 4's migration> <seed 10's migration>).
// Launch gate 1's failures at 390 as Work-queue tickets (the UI/UX manager, 2026-12-02): rows added only, under gate 1's goal,
// run twice the way DbUpdates::autoRun does, a ticket already there left as it is, nothing made before the goals.
declare(strict_types=1);
[$lib, $m4, $m9] = [$argv[1] ?? '', $argv[2] ?? '', $argv[3] ?? ''];
if (!is_file($lib . '/GaugeTasks.php') || !is_file($m4) || !is_file($m9)) { fwrite(STDERR, "usage: php seed10.php <live app/lib> <seed 4's migration> <seed 8's migration>\n"); exit(2); }
require_once $lib . '/ControlLog.php'; require_once $lib . '/GaugeTasks.php';
$u = getenv('DB_USERNAME') ?: 't'; $pw = getenv('DB_PASSWORD') ?: 't'; $h = getenv('DB_HOST') ?: 'localhost';
$root = new PDO("mysql:host=$h;charset=utf8mb4", $u, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$D = json_decode((string) file_get_contents(__DIR__ . '/../../handoffs/task-seed-10/items.json'), true)['new'];
$run = function (PDO $pdo, string $file) { foreach (array_filter(array_map('trim', explode(';', (string) file_get_contents($file)))) as $s) { $s = trim(preg_replace('/^--.*$/m', '', $s)); if ($s !== '') $pdo->exec($s); } };
$fresh = function (string $db, array $seeds) use ($root, $run, $h, $u, $pw): PDO {
    $root->exec("DROP DATABASE IF EXISTS $db"); $root->exec("CREATE DATABASE $db CHARACTER SET utf8mb4");
    $pdo = new PDO("mysql:host=$h;dbname=$db;charset=utf8mb4", $u, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $r = new ReflectionProperty(GaugeTasks::class, 'ready'); $r->setAccessible(true); $r->setValue(null, false); GaugeTasks::ensure($pdo);
    foreach ($seeds as $s) $run($pdo, $s);
    return $pdo;
};
$n = fn (PDO $pdo, string $sql) => (int) $pdo->query($sql)->fetchColumn();
$mine = "who = 'task-seed-10 (UI/UX manager)'";
$sql = (string) file_get_contents($m9);
$t('the migration only adds rows: no UPDATE, DELETE, DROP, ALTER or CREATE', !preg_match('/^\s*(UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE)\b/mi', $sql));
$t('nine tickets in the list, each why within 400', count($D) === 9 && !array_filter($D, fn ($x) => mb_strlen($x['why']) > 400));

// 1. on the goals, with one of the nine already there
$pdo = $fresh('seed10_a', [$m4]);
$live = $D[1]['what'];   // one already there (say the Orders lane seeded the split fix's ticket under this title)
$pdo->prepare("INSERT INTO control_gauge_tasks (at, gauge, item, kind, what, bucket, who, why, ticket, stage) VALUES (UTC_TIMESTAMP(), 'area:gate-paths', ?, 'fix', ?, 'task', 'the release line (for the session manager)', 'already there', 'work', 'planning')")->execute([$live, $live]);
$before = $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks');
$run($pdo, $m9);
$t('eight tickets made', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $mine") === 8 && $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks') === $before + 8);
$t('the ticket already there is left as it is, and not made twice', $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks WHERE item = ' . $pdo->quote($live)) === 1 && $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE why = 'already there'") === 1);
foreach ($D as $x) { if ($x['what'] === $live) continue;
    $st = $pdo->prepare("SELECT c.*, p.item AS goal FROM control_gauge_tasks c LEFT JOIN control_gauge_tasks p ON p.id = c.parent_id WHERE c.item = ? AND c.gauge = ?"); $st->execute([$x['what'], $x['gauge']]); $r = $st->fetch(PDO::FETCH_ASSOC);
    $t('"' . mb_substr($x['what'], 0, 50) . '": a Work ticket at Planning under its goal, its priority and source', $r && $r['goal'] === $x['parent'] && $r['ticket'] === 'work' && $r['stage'] === 'planning' && (int) $r['priority'] === (int) $x['priority'] && $r['source'] === $x['source'] && $r['what'] === $x['what'] && $r['kind'] === 'fix' && $r['bucket'] === 'task');
}
$t('each is in the queue, open', count(array_filter(GaugeTasks::queue($pdo), fn ($q) => $q['who'] === 'task-seed-10 (UI/UX manager)' && in_array($q['state'], ['open', 'late'], true))) === 8);
$run($pdo, $m9);
$t('run twice: nothing more', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $mine") === 8 && $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks') === $before + 8);
$t('ids are distinct', $n($pdo, 'SELECT COUNT(*) - COUNT(DISTINCT id) FROM control_gauge_tasks') === 0);

// 2. before the goals: nothing is made
$pdo = $fresh('seed10_b', []);
$run($pdo, $m9);
$t('before the goals: no ticket made', $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks') === 0);
foreach (['seed10_a', 'seed10_b'] as $db) $root->exec("DROP DATABASE IF EXISTS $db");
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
