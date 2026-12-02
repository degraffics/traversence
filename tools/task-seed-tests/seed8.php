<?php
// tools/task-seed-tests/seed8.php: task-seed-8 on a real MariaDB (php seed8.php <live app/lib> <seed 4's migration> <seed 8's migration>).
// The tickets for Jason's direction of 2026-12-02 (decisions/0179's note): rows added only, under their goals, run twice the way
// DbUpdates::autoRun does, the ticket already on live left as it is, nothing made before the goals.
declare(strict_types=1);
[$lib, $m4, $m8] = [$argv[1] ?? '', $argv[2] ?? '', $argv[3] ?? ''];
if (!is_file($lib . '/GaugeTasks.php') || !is_file($m4) || !is_file($m8)) { fwrite(STDERR, "usage: php seed8.php <live app/lib> <seed 4's migration> <seed 8's migration>\n"); exit(2); }
require_once $lib . '/ControlLog.php'; require_once $lib . '/GaugeTasks.php';
$u = getenv('DB_USERNAME') ?: 't'; $pw = getenv('DB_PASSWORD') ?: 't'; $h = getenv('DB_HOST') ?: 'localhost';
$root = new PDO("mysql:host=$h;charset=utf8mb4", $u, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$D = json_decode((string) file_get_contents(__DIR__ . '/../../handoffs/task-seed-8/items.json'), true)['new'];
$run = function (PDO $pdo, string $file) { foreach (array_filter(array_map('trim', explode(';', (string) file_get_contents($file)))) as $s) { $s = trim(preg_replace('/^--.*$/m', '', $s)); if ($s !== '') $pdo->exec($s); } };
$fresh = function (string $db, array $seeds) use ($root, $run, $h, $u, $pw): PDO {
    $root->exec("DROP DATABASE IF EXISTS $db"); $root->exec("CREATE DATABASE $db CHARACTER SET utf8mb4");
    $pdo = new PDO("mysql:host=$h;dbname=$db;charset=utf8mb4", $u, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $r = new ReflectionProperty(GaugeTasks::class, 'ready'); $r->setAccessible(true); $r->setValue(null, false); GaugeTasks::ensure($pdo);
    foreach ($seeds as $s) $run($pdo, $s);
    return $pdo;
};
$n = fn (PDO $pdo, string $sql) => (int) $pdo->query($sql)->fetchColumn();
$mine = "who = 'task-seed-8 (Build & QA, 21)'";
$sql = (string) file_get_contents($m8);
$t('the migration only adds rows: no UPDATE, DELETE, DROP, ALTER or CREATE', !preg_match('/^\s*(UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE)\b/mi', $sql));
$t('five tickets in the list, each why within 400', count($D) === 5 && !array_filter($D, fn ($x) => mb_strlen($x['why']) > 400));

// 1. on the goals, with the ticket release #356 added already there
$pdo = $fresh('seed8_a', [$m4]);
$live = "A passed after-look verdict isn't acted on (#351, #353 stuck at staged)";
$pdo->prepare("INSERT INTO control_gauge_tasks (at, gauge, item, kind, what, bucket, who, why, ticket, stage) VALUES (UTC_TIMESTAMP(), 'area:records', ?, 'fix', ?, 'task', 'the release line (for the session manager)', 'as #356 wrote it', 'work', 'planning')")->execute([$live, $live]);
$before = $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks');
$run($pdo, $m8);
$t('four tickets made', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $mine") === 4 && $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks') === $before + 4);
$t('the ticket already on live is left as it is, and not made twice', $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks WHERE item = ' . $pdo->quote($live)) === 1 && $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE why = 'as #356 wrote it'") === 1);
foreach ($D as $x) { if ($x['what'] === $live) continue;
    $st = $pdo->prepare("SELECT c.*, p.item AS goal FROM control_gauge_tasks c LEFT JOIN control_gauge_tasks p ON p.id = c.parent_id WHERE c.item = ? AND c.gauge = ?"); $st->execute([$x['what'], $x['gauge']]); $r = $st->fetch(PDO::FETCH_ASSOC);
    $t('"' . mb_substr($x['what'], 0, 50) . '": a Work ticket at Planning under its goal, its priority and source', $r && $r['goal'] === $x['parent'] && $r['ticket'] === 'work' && $r['stage'] === 'planning' && (int) $r['priority'] === (int) $x['priority'] && $r['source'] === $x['source'] && $r['what'] === $x['what'] && $r['kind'] === 'fix' && $r['bucket'] === 'task');
}
$t('each is in the queue, open', count(array_filter(GaugeTasks::queue($pdo), fn ($q) => $q['who'] === 'task-seed-8 (Build & QA, 21)' && in_array($q['state'], ['open', 'late'], true))) === 4);
$run($pdo, $m8);
$t('run twice: nothing more', $n($pdo, "SELECT COUNT(*) FROM control_gauge_tasks WHERE $mine") === 4 && $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks') === $before + 4);
$t('ids are distinct', $n($pdo, 'SELECT COUNT(*) - COUNT(DISTINCT id) FROM control_gauge_tasks') === 0);

// 2. before the goals: nothing is made
$pdo = $fresh('seed8_b', []);
$run($pdo, $m8);
$t('before the goals: no ticket made', $n($pdo, 'SELECT COUNT(*) FROM control_gauge_tasks') === 0);
foreach (['seed8_a', 'seed8_b'] as $db) $root->exec("DROP DATABASE IF EXISTS $db");
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
