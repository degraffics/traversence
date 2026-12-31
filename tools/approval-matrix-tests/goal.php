<?php
// tools/approval-matrix-tests/goal.php: a ticket's goal from git (#185; #194): a session's "goal" move sets it through
// GaugeTasks::edit (its History keeps the old one), and the Planning gate stops asking for it.
//   php goal.php <live sync-app> <build folder>     (database gl_test)
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php goal.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
$S = sys_get_temp_dir() . '/gl-' . getmypid(); @mkdir("$S/app/storage", 0775, true);
foreach (['lib', 'admin', 'ui', 'data'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=localhost;charset=utf8mb4', 't', 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS gl_test'); $root->exec('CREATE DATABASE gl_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=gl_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php"; DocsRepo::$fake = fn () => [404, '{}'];
require_once "$S/app/lib/GaugeTasks.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . $w . ($p || $got === null ? '' : ' — ' . json_encode($got)) . "\n"; };
$pdo = Database::connection(); GaugeTasks::ensure($pdo);
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }
$id = GaugeTasks::add($pdo, 'area:records', 'The approval matrix', 'who approves what', 'test', 'Jason', 7);
$t('before: the Planning gate asks for a goal', in_array('a goal', GaugeTasks::gate($pdo, GaugeTasks::task($pdo, $id)), true));
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (s)', 'id' => $id, 'goal' => 'Gate safety: the system runs on its own within the approval matrix']]]));
$T = GaugeTasks::task($pdo, $id);
$t('a "goal" move sets it', $T['goal'] === 'Gate safety: the system runs on its own within the approval matrix', [$lines, $T['goal']]);
$t('… and the gate stops asking', !in_array('a goal', GaugeTasks::gate($pdo, $T), true));
$lines = GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'Builder (s)', 'id' => $id, 'goal' => 'A sharper goal']]]));
$t('a second one replaces it, applied once', GaugeTasks::task($pdo, $id)['goal'] === 'A sharper goal' && count(GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 2, 'session' => 'B (s)', 'id' => $id, 'goal' => 'x']]]))) === 0);
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
