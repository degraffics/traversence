<?php
// Support queue step 5, r5c (#2263): the clock's script no longer stops whole when the Work-ticket import fails, and every silent stop becomes a
// recorded No-go with its owner and next step (0184 §5's note, R26): one Control log line, once. A failing Work ticket never stops the others;
// a missing one is named; the clock's script wraps the import and the clock each on its own. Real SupportIntake on MariaDB.
//   MYSQL_TEST_DSN=… php r5c.php <site root>/app <repo root>
//   MYSQL_TEST_DSN=… php r5c.php <site root>/app <repo root> [<table out file>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $repo = rtrim($argv[2] ?? '', '/'); $tableOut = $argv[3] ?? '';
if (!is_file($app . '/lib/SupportIntake.php') || !is_file($repo . '/releases/support-intake-map.json')) { fwrite(STDERR, "usage: php r5c.php <site root>/app <repo root> [table out]\n"); exit(2); }
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportIntake.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'control_log'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
SupportQueue::reset();
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$S = 'SupportQueue'; $I = 'SupportIntake';
$pdo->exec("CREATE TABLE control_gauge_tasks (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', gauge VARCHAR(80) NOT NULL, item VARCHAR(255) NOT NULL DEFAULT '', kind VARCHAR(10) NOT NULL, what VARCHAR(400) NOT NULL DEFAULT '', bucket VARCHAR(10) NOT NULL DEFAULT '', value VARCHAR(255) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, undone_at DATETIME NULL, cleared_at DATETIME NULL, why VARCHAR(400) NOT NULL DEFAULT '', source VARCHAR(255) NOT NULL DEFAULT '', owner VARCHAR(80) NOT NULL DEFAULT '', owner_at DATETIME NULL, rel VARCHAR(120) NOT NULL DEFAULT '', done_how VARCHAR(255) NOT NULL DEFAULT '', goal TEXT NULL, in_scope TEXT NULL, out_scope TEXT NULL, done_when TEXT NULL, priority TINYINT NULL, ticket VARCHAR(12) NOT NULL DEFAULT 'work', stage VARCHAR(16) NULL, stage_at DATETIME NULL, tier TINYINT NULL, audit_key VARCHAR(120) NOT NULL DEFAULT '', parent_id INT UNSIGNED NULL, flag VARCHAR(20) NOT NULL DEFAULT '', hold VARCHAR(400) NOT NULL DEFAULT '', asked_by VARCHAR(120) NOT NULL DEFAULT '', level VARCHAR(10) NOT NULL DEFAULT '')");
$map = json_decode((string) file_get_contents($repo . '/releases/support-intake-map.json'), true);
$pdo->exec("INSERT INTO control_gauge_tasks (id, at, gauge, kind, what, why, who, ticket, stage, tier, priority, asked_by) VALUES
 (7001, '2026-12-18 15:00:00', 'area:issues', 'fix', 'Seven thousand one', 'x', 'Session (q)', 'work', 'planning', 2, 2, 'Jason'),
 (7003, '2026-12-18 15:02:00', 'area:issues', 'fix', '', 'a Work ticket with no title: the door refuses it', 'Session (q)', 'work', 'planning', 2, 2, 'Jason'),
 (7002, '2026-12-18 15:01:00', 'area:issues', 'fix', 'Seven thousand two', 'x', 'Session (q)', 'work', 'building', 3, 3, 'Jason')");
$m2 = $map; $m2['first_batch']['ids'] = [7001, 7003, 7002, 99999]; $m2['first_batch']['approved'] = 'test'; $I::useMap($m2);
$logs = fn () => $pdo->query("SELECT what FROM control_log WHERE proc = 'support intake' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$o = $I::runApproved($pdo);
$ok('a Work ticket the door refuses does not stop the others: the two good ones are made', count($o['made']) === 2, $o);
$ok('... the failed one is named with its reason', array_keys($o['failed']) === [7003] && $o['failed'][7003] !== '', $o);
$ok('... the missing one is named', $o['missing'] === [99999], $o);
$l = $logs();
$ok('... each stop is a recorded No-go in the Control log with its owner and its next step', count($l) === 2 && strpos($l[0], 'No-go: Intake of Work ticket #7003 failed') === 0 && strpos($l[0], 'Owner:') !== false && strpos($l[0], 'Next step:') !== false && strpos($l[1], '#99999') !== false && strpos($l[1], 'Next step:') !== false, $l);
$I::runApproved($pdo); $I::runApproved($pdo);
$ok('... the same No-go is not written again on the next ticks', count($logs()) === 2, $logs());
$I::noGo($pdo, 'x', 'y'); $I::noGo($pdo, 'x', 'y'); $ok('noGo: the same words once; an owner is always named', count($logs()) === 3 && strpos($logs()[2], 'Owner: the Project Manager') !== false, $logs());

$I::useMap(null);
$sc = (string) file_get_contents($app . '/scripts/support_tick.php');
$ok('the clock\'s script runs the import and the clock each in its own try, so one that fails never stops the other', preg_match('/try \{ \$in = SupportIntake::runApproved.*catch \(Throwable/', $sc) === 1 && preg_match('/try \{ \$r = SupportQueue::tick.*catch \(Throwable/', $sc) === 1);
$ok('... and each failure is a recorded No-go (SupportIntake::noGo), not only a line of output', substr_count($sc, 'SupportIntake::noGo(') >= 2);
$ok('the script is clean PHP', (string) shell_exec('php -l ' . escapeshellarg($app . '/scripts/support_tick.php') . ' 2>&1') !== '' && strpos((string) shell_exec('php -l ' . escapeshellarg($app . '/scripts/support_tick.php') . ' 2>&1'), 'No syntax errors') === 0);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
