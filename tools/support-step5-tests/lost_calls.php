<?php
// Jason, 2026-12-23: tasks sent to a session whose run never recorded a result stayed Working for 3.5 days. SupportRun::lostCalls sends such a
// task again after LOST_CALL_MIN, at most LOST_CALL_TRIES times, then hands it to the Project Manager. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php lost_calls.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . json_encode($i)) . "\n"; if (!$c) $fails++; };
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
SupportQueue::reset(); $S = 'SupportQueue';
$calls = []; SupportRun::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => 'Lost call', 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test');
$tid = $S::addTask($pdo, $id, 'Write the plan', 'plan', 'Project Manager', 'test');
$set = function (string $call) use ($pdo, $tid) { $pdo->prepare("UPDATE support_tasks SET status = 'Working', call_id = ? WHERE id = ?")->execute([$call, $tid]); };
$st = fn () => $pdo->query("SELECT status, call_id, next_step FROM support_tasks WHERE id = $tid")->fetch(PDO::FETCH_ASSOC);
$set('st-' . $tid . '-' . gmdate('ymdHis', time() - 10 * 60)); $calls = [];
$ok('a call 10 minutes old is left alone', SupportRun::lostCalls($pdo) === 0 && $st()['status'] === 'Working' && !$calls);
$set('st-' . $tid . '-' . gmdate('ymdHis', time() - 4 * 86400)); $calls = [];
$r = SupportRun::lostCalls($pdo);
$ok('a call 4 days old with no result is sent again: a new call, said on the thread', $r === 1 && count($calls) === 1 && $st()['status'] === 'Working' && $st()['call_id'] !== '' , [$r, $st(), count($calls)]);
$set('st-' . $tid . '-' . gmdate('ymdHis', time() - 4 * 86400)); SupportRun::lostCalls($pdo);
$set('st-' . $tid . '-' . gmdate('ymdHis', time() - 4 * 86400)); $calls = [];
$ok('after two tries it is not sent a third time: it is handed to the Project Manager as a task that runs', SupportRun::lostCalls($pdo) === 0 && $st()['status'] === 'Blocked' && strpos((string) $st()['next_step'], 'waiting on its resolving task (Project Manager)') !== false && count(array_filter($calls, fn ($p) => (int) $p['task'] === $tid)) === 0 && count($calls) === 1, [$st(), $calls]);
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
