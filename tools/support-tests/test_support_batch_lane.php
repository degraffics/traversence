<?php
// Jason, 2026-12-19: while the Claude plan is out, a support task goes by the site's Batch lane (no key in GitHub), and its answer is applied.
// #2263 A2: a session call is Queued until its run confirms its start; the Batch API's accepted job is Running at once.
//   php tools/support-tests/test_support_batch_lane.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php test_support_batch_lane.php <root>/app\n"); exit(2); }
final class SupportQueue { public static array $done = [], $lines = []; public static function ensure($p) {} public static function taskDone($p, int $id, string $ev, string $who, string $tz = '', int $t = 0): string { self::$done[] = [$id, $ev, $who]; $p->prepare("UPDATE support_tasks SET status = 'Done' WHERE id = ?")->execute([$id]); return ''; }
  public static function line($p, int $t, string $k, string $who, string $body, ...$r) { self::$lines[] = $body; } public static function derive(...$a) {}
  public static function ticket($p, int $id): ?array { return ['id' => $id, 'ticket_no' => 'TRV-1', 'merged_into' => null, 'status' => 'Evaluating', 'tier' => 1]; } }   // #2263 Release A: the answer goes through SupportRun::applyActions, which reads the ticket
final class UsageMeter { public static ?array $out = null; public static function planOut($p): ?array { return self::$out; } }
final class BatchRun { public const STASK = 'site:stask-'; public static array $sent = []; public static function submitSupportTask($p, int $t, string $call, array $job, float $max): string { self::$sent[] = [$t, $call, $job]; return ''; } }
final class AuditClock { public static array $asked = []; public static function askGitHub(string $k, array $p): string { self::$asked[] = $p; return ''; } }
final class SupportIntake { public static array $got = []; public static function receive(...$a) { self::$got[] = $a; return []; } }
$dir = sys_get_temp_dir() . '/sbl-' . getmypid(); @mkdir($dir); copy($app . '/lib/SupportRun.php', $dir . '/SupportRun.php');
foreach (['SupportQueue', 'UsageMeter', 'BatchRun', 'AuditClock', 'SupportIntake', 'TeamRunner', 'DocsRepo'] as $n) file_put_contents($dir . '/' . $n . '.php', "<?php\n");   // the stubs above stand in
require $dir . '/SupportRun.php';
$fail = 0; $ok = function (bool $c, string $w) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$c) $fail++; };
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE support_tasks (id INTEGER PRIMARY KEY, ticket_id INT, agent TEXT, task TEXT, action TEXT, status TEXT, call_id TEXT, next_step TEXT)");
$pdo->exec("CREATE TABLE support_tickets (id INTEGER PRIMARY KEY, ticket_no TEXT, subject TEXT, request TEXT, status TEXT, capacity_wait INT DEFAULT 0)");
$pdo->exec("CREATE TABLE support_thread (id INTEGER PRIMARY KEY, ticket_id INT, at TEXT, kind TEXT, agent TEXT, body TEXT)");
$pdo->exec("INSERT INTO support_tickets VALUES (7, 'TRV-1', 'A thing', 'Please do it', 'Evaluating', 0)");
$pdo->exec("INSERT INTO support_tasks VALUES (30, 7, 'Diagnostician', 'Find the cause', 'diagnose', 'Queued', '', '')");
$to = new ReflectionMethod('SupportRun', 'toSession'); $to->setAccessible(true);
$task = $pdo->query('SELECT * FROM support_tasks WHERE id = 30')->fetch(PDO::FETCH_ASSOC); $tk = $pdo->query('SELECT * FROM support_tickets WHERE id = 7')->fetch(PDO::FETCH_ASSOC);
$r = $to->invoke(null, $pdo, $task, $tk, '');
$ok(str_starts_with($r, 'sent ') && count(AuditClock::$asked) === 1 && !BatchRun::$sent, 'plan in: the task goes to a session (GitHub), not Batch');
$ok(strpos((string) $pdo->query('SELECT status || "|" || next_step FROM support_tasks WHERE id = 30')->fetchColumn(), 'Queued|Queued: sent to its session') === 0, 'a sent session call is Queued (its start not confirmed), never Running');
UsageMeter::$out = ['until' => time() + 3600, 'why' => 'limit'];
$r = $to->invoke(null, $pdo, $task, $tk, '');
$call = BatchRun::$sent[0][1] ?? '';
$ok(str_starts_with($r, 'by batch ') && count(AuditClock::$asked) === 1 && $call !== '', 'plan out: the task goes by the Batch lane, no GitHub call');
$ok(str_contains(BatchRun::$sent[0][2]['prompt'] ?? '', 'Please do it') && str_contains(BatchRun::$sent[0][2]['prompt'] ?? '', 'DONE:'), 'the Batch job carries the request and the DONE/CANNOT form');
$ok($pdo->query("SELECT status || '|' || call_id FROM support_tasks WHERE id = 30")->fetchColumn() === 'Running|' . $call, 'the task is Running under the batch call (the Batch API accepted it)');
$line = SupportRun::onBatchAnswer($pdo, $call, "DONE: read the request and the thread; the cause is the missing require.\n\nDetails…");
$ok(str_contains($line, 'Done') && (SupportQueue::$done[0][0] ?? 0) === 30 && str_contains(SupportQueue::$done[0][1] ?? '', 'missing require'), 'a DONE answer marks the task done with its evidence');
$ok(str_contains(SupportRun::onBatchAnswer($pdo, 'st-nope', 'DONE: x y z a b c d'), 'no Running task'), 'an answer for no Running task changes nothing');
array_map('unlink', glob($dir . '/*') ?: []); @rmdir($dir);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
