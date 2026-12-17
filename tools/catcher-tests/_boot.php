<?php
// The catcher tests' shared set-up (blueprint stage B, #2125): real classes on a test MariaDB (a database named lv_…, made fresh).
//   DB_HOST=127.0.0.1 DB_USERNAME=tv DB_PASSWORD=tv [TEST_DB=lv_cc] php tools/catcher-tests/<test>.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php <test>.php <root>/app\n"); exit(2); }
$db = getenv('TEST_DB') ?: 'lv_cc'; putenv('DB_DATABASE=lv_main');   // connect where the structure is, then work in a fresh lv_… copy
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-key');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if ($db === 'lv_main' || !preg_match('/^lv_/', $db)) { fwrite(STDERR, "a test database (lv_…) only\n"); exit(2); }
$pdo->exec("DROP DATABASE IF EXISTS `$db`"); $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $pdo->exec("USE `$db`");
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE site_releases (id INT AUTO_INCREMENT PRIMARY KEY, zip_name VARCHAR(160) NOT NULL, state VARCHAR(20) NOT NULL, at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT NULL)');
foreach (['ControlLog', 'GaugeTasks', 'QueueDispatch', 'QueueReview', 'QueueTruth', 'TaskCall', 'TeamRunner', 'Switches', 'FlowGuard', 'TicketGuard', 'ControlAlarms', 'ControlSensor'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); QueueReview::ensure($pdo); QueueTruth::ensure($pdo); ControlLog::ensure($pdo);
foreach (['build_brief' => 'TEXT NULL', 'due_on' => 'DATE NULL'] as $col => $def) if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $col $def");
try { Switches::fresh($pdo); } catch (Throwable $x) {}
TaskCall::$sender = fn (string $ev, array $p) => '';
$fails = 0; $ok = function (string $n, bool $c, $got = null) use (&$fails) { echo ($c ? 'PASS ' : 'FAIL ') . $n . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$tasks = fn (string $like = '%') => $pdo->query("SELECT id, what, cleared_at FROM control_gauge_tasks WHERE what LIKE " . $pdo->quote($like) . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$recs = function (int $id, string $like) use ($pdo) { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$done = function () use (&$fails) { echo $fails ? "\n$fails FAILED\n" : "\nALL PASSED\n"; exit($fails ? 1 : 0); };
