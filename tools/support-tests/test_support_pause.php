<?php
// Jason, 2026-12-23 ~15:40 UTC: "We need all task activity to stop, so pause them." With app/data/support-paused.json present, SupportRun
// starts nothing: onTask leaves the task Open (its next step says why), the sweep does nothing, no hand-off is made. Without it, all runs.
//   php tools/support-tests/test_support_pause.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php test_support_pause.php <root>/app\n"); exit(2); }
$dir = sys_get_temp_dir() . '/spz-' . getmypid(); @mkdir($dir . '/lib', 0777, true); @mkdir($dir . '/data');
copy($app . '/lib/SupportRun.php', $dir . '/lib/SupportRun.php');
foreach (['SupportQueue', 'TeamRunner', 'UsageMeter', 'AuditClock', 'BatchRun', 'SupportIntake', 'DocsRepo'] as $n) file_put_contents($dir . '/lib/' . $n . '.php', "<?php\n");
final class SupportQueue { public static function ensure($p) {} public static function ticket($p, int $id) { return ['id' => $id, 'ticket_no' => 'TRV-1', 'status' => 'Diagnosing', 'subject' => 's']; } public static function addTask(...$a) { throw new RuntimeException('a task was added while paused'); } public static function line(...$a) {} }
final class TeamRunner { public static array $asked = []; public static function route(...$a) { self::$asked[] = $a; return 'session'; } }
require $dir . '/lib/SupportRun.php';
$fail = 0; $ok = function (bool $c, string $w) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$c) $fail++; };
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE support_tasks (id INTEGER PRIMARY KEY, ticket_id INT, task TEXT, action TEXT, agent TEXT, status TEXT, call_id TEXT, next_step TEXT, evidence TEXT, done_at TEXT, at TEXT)");
$pdo->exec("CREATE TABLE support_tickets (id INTEGER PRIMARY KEY, status TEXT, merged_into INT)");
$pdo->exec("INSERT INTO support_tickets VALUES (1, 'Diagnosing', NULL)");
$pdo->exec("INSERT INTO support_tasks VALUES (5, 1, 'Plan it', 'plan', 'Project Manager', 'Open', '', '', NULL, NULL, '2026-12-23 00:00:00')");
$ok(SupportRun::paused() === '', 'no file: not paused');
file_put_contents($dir . '/data/support-paused.json', json_encode(['why' => 'all task activity stops']));
$ok(strpos(SupportRun::paused(), 'all task activity stops') !== false, 'the file pauses it, with its reason');
$r = SupportRun::onTask($pdo, 5);
$st = $pdo->query('SELECT status, next_step FROM support_tasks WHERE id = 5')->fetch(PDO::FETCH_ASSOC);
$ok(strpos($r, 'paused') === 0 && $st['status'] === 'Open' && strpos($st['next_step'], 'Waiting: the support queue is paused') === 0 && !TeamRunner::$asked, 'a task is not run: it stays Open and says why');
$ok(SupportRun::sweep($pdo) === 0 && !TeamRunner::$asked, 'the sweep (lost calls, watchdog) starts nothing');
$h = SupportRun::handOff($pdo, ['id' => 5, 'task' => 'Plan it', 'next_step' => ''], SupportQueue::ticket($pdo, 1), 'x');
$ok(strpos($h, 'not handed off') === 0, 'no hand-off task is made');
array_map('unlink', array_merge(glob($dir . '/lib/*') ?: [], glob($dir . '/data/*') ?: [])); @rmdir($dir . '/lib'); @rmdir($dir . '/data'); @rmdir($dir);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
