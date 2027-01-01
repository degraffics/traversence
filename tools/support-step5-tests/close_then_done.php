<?php
// sm-close-then-done (support ticket #575, move 3568; #572's follow-up, move 3566): task 2675's one action was closed_set, which closed ticket 439
// first, so the task_done that followed was refused (the ticket is Closed) and applyResult threw, leaving the task Running. Now a task whose own
// action closes (or merges) its open ticket ends Done with it, for every task kind, not only a decide task; a task on a ticket that something else
// closed before its result still takes today's task_done path (refused, thrown). And the one-off migration ends the live task, safe twice.
// Real SupportQueue/SupportRun on MariaDB.
//   MYSQL_TEST_DSN=… php close_then_done.php <site root>/app [<migration .sql>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $mig = $argv[2] ?? $app . '/migrations/2027-01-01_task_2675_done.sql';   // the lay-over leaves app/migrations/ out: name the zip's copy to test it
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php close_then_done.php <site root>/app [<migration .sql>]\n"); exit(2); }
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr(json_encode($i, JSON_UNESCAPED_UNICODE), 0, 500)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php';
$pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;   // run with no pause, as no_dead_ends.php does; the file put back after
if ($kept !== null) { unlink($pf); register_shutdown_function(function () use ($pf, $kept) { if (!is_file($pf)) file_put_contents($pf, $kept); }); }
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'control_log', 'control_alarms'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
SupportQueue::reset(); $S = 'SupportQueue';
if (property_exists('SupportRun', 'capSeam')) SupportRun::$capSeam = 1000;
SupportRun::$sender = fn (string $ev, array $p): string => '';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$mk = function (string $subj) use ($S, $pdo) { $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Request', 'area' => SupportQueue::areas()[0], 'subject' => $subj, 'request' => 'Please look.', 'priority' => 3, 'tier' => 2], 'test'); $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE id = " . (int) $id); return $id; };
$task = fn (int $id) => $pdo->query("SELECT * FROM support_tasks WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$running = function (int $k, string $what, string $kind, string $agent) use ($S, $pdo): int { $tid = $S::addTask($pdo, $k, $what, $kind, $agent, 'test'); $pdo->exec("UPDATE support_tasks SET status = 'Running', call_id = 'c-$tid' WHERE id = $tid"); return $tid; };
$close = [['type' => 'move', 'event' => 'closed_set', 'cite' => 'decisions/0164 §2', 'reason' => 'already set by the crawler rules']];

// 1. a task (not a decide task) whose one action is closed_set: the ticket closes and the task ends Done, with no throw
foreach ([['task', 'Build & QA Sessions'], ['plan', 'Project Manager']] as [$kind, $agent]) {
    $k = $mk('Close then done: ' . $kind); $S::apply($pdo, $k, 'picked_up', ['reason' => 'mine', 'owner' => 'Project Manager'], 'Project Manager');
    $tid = $running($k, 'Check it is already set', $kind, $agent);
    $ok("setup ($kind): not a decide task, Running on an open ticket", SupportRun::decideOf($task($tid)) === 0 && $task($tid)['status'] === 'Running' && $S::ticket($pdo, $k)['status'] !== 'Closed', [$task($tid), $S::ticket($pdo, $k)['status']]);
    $thrown = ''; $w = '';
    try { $w = SupportRun::applyResult($pdo, ['task' => $tid, 'outcome' => 'done', 'evidence' => 'Read decisions/0164 §2: it sets this', 'actions' => $close], 'Project Manager (st-pm)'); } catch (Throwable $e) { $thrown = $e->getMessage(); }
    $t = $task($tid);
    $ok("its own closed_set ($kind): no throw, the ticket Closed and the task Done with its evidence, its call cleared", $thrown === '' && $S::ticket($pdo, $k)['status'] === 'Closed' && $t['status'] === 'Done' && $t['call_id'] === '' && strpos((string) $t['evidence'], 'decisions/0164') !== false && strpos($w, 'Done') !== false, [$thrown, $w, $t, $S::ticket($pdo, $k)['status']]);
    $ok("its thread says so ($kind)", (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $k AND body = 'Task #$tid is done: its own action closed the ticket.'")->fetchColumn() === 1);
    $again = ''; try { $again = SupportRun::applyResult($pdo, ['task' => $tid, 'outcome' => 'done', 'evidence' => 'again', 'actions' => []], 'Project Manager (st-pm)'); } catch (Throwable $e) { $again = 'threw: ' . $e->getMessage(); }
    $ok("a second result on the Done task changes nothing ($kind)", strpos($again, 'threw') !== 0 && $task($tid)['status'] === 'Done', $again);
}

// 2. a task on a ticket closed by something else (before its result): today's path, the task_done refused and thrown, the task left as it was
$k2 = $mk('Closed by something else'); $S::apply($pdo, $k2, 'picked_up', ['reason' => 'mine', 'owner' => 'Project Manager'], 'Project Manager');
$t2 = $running($k2, 'Check the page', 'task', 'Build & QA Sessions');
SupportRun::applyActions($pdo, $k2, $close, 'Project Manager (another)', 'agent');
$ok('setup: the ticket was closed by another result', $S::ticket($pdo, $k2)['status'] === 'Closed' && $task($t2)['status'] === 'Running', [$S::ticket($pdo, $k2)['status'], $task($t2)['status']]);
$thrown = ''; try { SupportRun::applyResult($pdo, ['task' => $t2, 'outcome' => 'done', 'evidence' => 'Read the page', 'actions' => []], 'Build & QA (st-b)'); } catch (Throwable $e) { $thrown = $e->getMessage(); }
$ok('closed by something else, no action of its own: today\'s path (task_done refused, thrown), the task not marked Done here', strpos($thrown, 'not done') !== false && $task($t2)['status'] === 'Running', [$thrown, $task($t2)['status']]);
$thrown = ''; try { SupportRun::applyResult($pdo, ['task' => $t2, 'outcome' => 'done', 'evidence' => 'Read the page', 'actions' => [['type' => 'reply', 'body' => 'Thanks']]], 'Build & QA (st-b)'); } catch (Throwable $e) { $thrown = $e->getMessage(); }
$ok('closed by something else, with actions of its own that did not close it: today\'s path too', $thrown !== '' && $task($t2)['status'] === 'Running', [$thrown, $task($t2)['status']]);

// 3. the one-off migration: it ends task 2675 on Closed ticket 439, writes one thread line, and is safe twice; it touches no other task
if (is_file($mig)) {
    $pdo->exec('DELETE FROM support_tasks'); $pdo->exec('DELETE FROM support_thread');
    $pdo->exec("CREATE TEMPORARY TABLE ctd_k AS SELECT * FROM support_tickets WHERE id = $k2"); $pdo->exec("UPDATE ctd_k SET id = 439, ticket_no = 'TRV-T-00000439', status = 'Closed'"); $pdo->exec('INSERT INTO support_tickets SELECT * FROM ctd_k');
    $pdo->exec("INSERT INTO support_tasks (id, ticket_id, at, task, action, agent, status, call_id) VALUES (2675, 439, UTC_TIMESTAMP(), 'Decide it', 'task', 'Project Manager', 'Running', 'c-2675'), (2676, 439, UTC_TIMESTAMP(), 'Other', 'task', 'Project Manager', 'Running', 'c-2676'), (2677, $k2, UTC_TIMESTAMP(), 'Other ticket', 'task', 'Project Manager', 'Running', 'c-2677')");
    $sql = (string) file_get_contents($mig);
    $run = function () use ($pdo, $sql) { foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql)))) as $st) $pdo->exec($st); };
    $run(); $lines = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = 439")->fetchColumn();
    $ok('migration: task 2675 Done, its call cleared, one thread line; tasks 2676 and 2677 untouched', $task(2675)['status'] === 'Done' && $task(2675)['call_id'] === '' && $task(2675)['done_at'] !== null && $lines() === 1 && $task(2676)['status'] === 'Running' && $task(2677)['status'] === 'Running', [$task(2675), $lines()]);
    $d = $task(2675)['done_at']; $run();
    $ok('migration: safe twice (nothing changes the second time)', $task(2675)['done_at'] === $d && $lines() === 1);
    $pdo->exec("UPDATE support_tasks SET status = 'Running' WHERE id = 2675"); $pdo->exec("UPDATE support_tickets SET status = 'Resolving' WHERE id = 439"); $pdo->exec('DELETE FROM support_thread'); $run();
    $ok('migration: on a ticket that is not Closed it changes nothing', $task(2675)['status'] === 'Running' && $lines() === 0);
} else echo 'NOTE the migration is not in this tree (the lay-over leaves app/migrations/ out): its checks run with its path as the second argument' . "\n";

echo "\n" . ($n - $fails) . " of $n pass\n";
exit($fails ? 1 : 0);
