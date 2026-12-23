<?php
// Jason, 2026-12-23 ~15:40 UTC: "We need all task activity to stop, so pause them." With app/data/support-paused.json present, SupportRun
// starts nothing: onTask leaves the task Queued (its next step says why), the sweep does nothing, no task is made (#2263 A2: a stopped task's
// one question is still recorded: it runs nothing). Without it, all runs.
//   php tools/support-tests/test_support_pause.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php test_support_pause.php <root>/app\n"); exit(2); }
$dir = sys_get_temp_dir() . '/spz-' . getmypid(); @mkdir($dir . '/lib', 0777, true); @mkdir($dir . '/data');
copy($app . '/lib/SupportRun.php', $dir . '/lib/SupportRun.php');
foreach (['SupportQueue', 'TeamRunner', 'UsageMeter', 'AuditClock', 'BatchRun', 'SupportIntake', 'DocsRepo'] as $n) file_put_contents($dir . '/lib/' . $n . '.php', "<?php\n");
final class SupportQueue { public static function ensure($p) {} public static function ticket($p, int $id) { return ['id' => $id, 'ticket_no' => 'TRV-1', 'status' => 'Diagnosing', 'subject' => 's', 'merged_into' => null]; } public static function addTask(...$a) { throw new RuntimeException('a task was added while paused'); } public static function line(...$a) {} }
final class TeamRunner { public static array $asked = []; public static function route(...$a) { self::$asked[] = $a; return 'session'; } }
require $dir . '/lib/SupportRun.php';
$fail = 0; $ok = function (bool $c, string $w) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$c) $fail++; };
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE support_tasks (id INTEGER PRIMARY KEY, ticket_id INT, task TEXT, action TEXT, agent TEXT, status TEXT, call_id TEXT, next_step TEXT, evidence TEXT, done_at TEXT, at TEXT)");
$pdo->exec("CREATE TABLE support_tickets (id INTEGER PRIMARY KEY, status TEXT, merged_into INT)");
$pdo->exec("INSERT INTO support_tickets VALUES (1, 'Diagnosing', NULL)");
$pdo->exec("INSERT INTO support_tasks VALUES (5, 1, 'Plan it', 'plan', 'Project Manager', 'Queued', '', '', NULL, NULL, '2026-12-23 00:00:00')");
$ok(SupportRun::paused() === '', 'no file: not paused');
file_put_contents($dir . '/data/support-paused.json', json_encode(['why' => 'all task activity stops']));
$ok(strpos(SupportRun::paused(), 'all task activity stops') !== false, 'the file pauses it, with its reason');
$r = SupportRun::onTask($pdo, 5);
$st = $pdo->query('SELECT status, next_step FROM support_tasks WHERE id = 5')->fetch(PDO::FETCH_ASSOC);
$ok(strpos($r, 'paused') === 0 && $st['status'] === 'Queued' && strpos($st['next_step'], 'Queued: the support queue is paused') === 0 && !TeamRunner::$asked, 'a task is not run: it stays Queued and says why');
$ok(strpos(SupportRun::agentLine(['agent' => 'Project Manager', 'status' => 'Queued', 'next_step' => 'Queued: sent to its session (call st-5-1)', 'call_id' => 'st-5-1']), 'Project Manager · Queued: the support queue is paused: all task activity stops') === 0, 'while paused a Queued task shows Queued and the pause\'s reason (#2263 A2)');
$ok(SupportRun::sweep($pdo) === 0 && !TeamRunner::$asked, 'the sweep (lost calls, watchdog) starts nothing');
$h = SupportRun::handOff($pdo, ['id' => 5, 'task' => 'Plan it', 'agent' => 'Project Manager', 'next_step' => ''], SupportQueue::ticket($pdo, 1), 'x');
$st = $pdo->query('SELECT status, next_step FROM support_tasks WHERE id = 5')->fetch(PDO::FETCH_ASSOC);
$ok(strpos($h, 'one question') === 0 && $st['status'] === 'No-go' && strpos($st['next_step'], 'No-go: x · Question to Project Manager') === 0, 'no task is made: a stopped task asks its one question (it runs nothing)');
array_map('unlink', array_merge(glob($dir . '/lib/*') ?: [], glob($dir . '/data/*') ?: [])); @rmdir($dir . '/lib'); @rmdir($dir . '/data'); @rmdir($dir);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
