<?php
// Jason, 2026-12-23: tasks sent to a session whose run never recorded a result stayed Working for 3.5 days. #2263 A2: SupportRun::lostCalls finds
// a call older than LOST_CALL_MIN that never confirmed its start (Queued) or never returned (Running): a timeout, the stop rule's. It runs again
// once at most (a new call), then stops with ONE question to the Project Manager, and no task is made but its one runner, the decide task. Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php lost_calls.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . json_encode($i)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';   // #2383 item 2: the test database from tools/test-db.json when the environment names none
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
SupportQueue::reset(); $S = 'SupportQueue';
$calls = []; SupportRun::$sender = function (string $ev, array $p) use (&$calls): string { $calls[] = $p; return ''; };
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$id = $S::open($pdo, ['channel' => 'Customer', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => 'Lost call', 'request' => 'Please look.', 'sender_uid' => 7, 'priority' => 3, 'tier' => 2], 'test');
try { $pdo->prepare("UPDATE support_tickets SET visibility = 'staff' WHERE id = ?")->execute([$id]); } catch (Throwable $x) { }   // #2525: a private ticket's task is held from the public job (22519); this test is the lost call's retry
$tid = $S::addTask($pdo, $id, 'Write the plan', 'plan', 'Project Manager', 'test');
$set = function (string $call, string $status = 'Running') use ($pdo, $tid) { $pdo->prepare("UPDATE support_tasks SET status = ?, call_id = ? WHERE id = ?")->execute([$status, $call, $tid]); };
$st = fn () => $pdo->query("SELECT status, call_id, next_step, tries FROM support_tasks WHERE id = $tid")->fetch(PDO::FETCH_ASSOC);
$tasks = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = $id")->fetchColumn();
$set('st-' . $tid . '-' . gmdate('ymdHis', time() - 10 * 60)); $calls = [];
$ok('a call 10 minutes old is left alone', SupportRun::lostCalls($pdo) === 0 && $st()['status'] === 'Running' && !$calls);
$set('st-' . $tid . '-' . gmdate('ymdHis', time() - 4 * 86400)); $calls = []; $n0 = $tasks();
$r = SupportRun::lostCalls($pdo);
$ok('a call 4 days old with no result is a timeout: it runs once more (a new call, Queued until its start is confirmed), said on the thread', $r === 1 && count($calls) === 1 && $st()['status'] === 'Queued' && (int) $st()['tries'] === 1 && $st()['call_id'] !== '' && strpos((string) $st()['next_step'], 'Queued: sent to its session') === 0, [$r, $st(), count($calls)]);
$set('st-' . $tid . '-' . gmdate('ymdHis', time() - 4 * 86400), 'Queued'); $calls = [];
$r = SupportRun::lostCalls($pdo);
// sm-stopped-question-runner (move 3454): the one task made is its question's runner, the Project Manager's decide task (no_dead_ends.php §13)
$ok('the retry\'s run never confirmed its start either: it is not sent a third time; it stops with ONE question to the Project Manager and no task is made but its decide task', $r === 1 && !array_filter($calls, fn ($p) => (int) ($p['task'] ?? 0) === $tid) && $st()['status'] === 'No-go' && strpos((string) $st()['next_step'], 'No-go: timed out: call st-' . $tid . '-') === 0 && strpos((string) $st()['next_step'], 'its run never confirmed its start') !== false && strpos((string) $st()['next_step'], ' · Question to Project Manager: ') !== false && $tasks() === $n0 + 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE task LIKE '" . SupportRun::DECIDE_STOP_PREFIX . $tid . ":%'")->fetchColumn() === 1, [$st(), $calls, $tasks(), $n0]);
$ok('a stopped task is not timed out again', SupportRun::lostCalls($pdo) === 0 && $st()['status'] === 'No-go');
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
