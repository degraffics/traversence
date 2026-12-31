<?php
// #2523, run by build_job_retry.php: the real BatchRun::finish with its HTTP and git seams (nothing reaches Anthropic or GitHub). When the Batch service
// ends a support build job's batch with no answer to send (errored, expired, canceled), its task is told at once (Jason, 2026-12-25: "response should
// trigger action"): the first time it is re-sent once with the service's own error on the thread; the second opens one machinery ticket naming it.
// A succeeded answer still goes to ReleaseJob. Real classes on MariaDB, on a temp copy of the site.
//   MYSQL_TEST_DSN=… php build_job_finish.php <site root>/app
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/'); $fails = 0;
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php build_job_finish.php <site root>/app', ['app' => [$src, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
$ok = function (string $name, bool $c, $i = null) use (&$fails) { echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr((string) json_encode($i, JSON_UNESCAPED_UNICODE), 0, 600)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$app = sys_get_temp_dir() . '/build-job-finish-' . getmypid() . '/app';
exec('mkdir -p ' . escapeshellarg(dirname($app)) . ' && cp -r ' . escapeshellarg($src) . ' ' . escapeshellarg($app));
@unlink($app . '/data/support-paused.json');
putenv('TV_TEST=1'); putenv('ANTHROPIC_API_KEY=test-only-not-a-key');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/BatchRun.php'; require_once $app . '/lib/ReleaseJob.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'ai_batches'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT NOT NULL DEFAULT 0, name VARCHAR(120) NOT NULL DEFAULT \'\', jobs_path VARCHAR(255) NOT NULL, jobs TEXT NULL, batch_id VARCHAR(120) NOT NULL DEFAULT \'\', status VARCHAR(20) NOT NULL,
  est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL, by_who VARCHAR(80) NOT NULL DEFAULT \'\', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error TEXT NULL, created_at DATETIME NOT NULL, done_at DATETIME NULL)');
SupportQueue::reset(); $S = 'SupportQueue'; $R = 'SupportRun'; $R::$staging = false; $S::$follow = false;
$R::$sender = fn (string $ev, array $p): string => '';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$results = ''; $posts = 0;
BatchRun::$fake = function (string $m, string $u, ?array $j) use (&$results, &$posts) { if ($m === 'POST') { $posts++; return [200, '{"id":"msgbatch_retry' . $posts . '"}']; } return [200, $results]; };
BatchRun::$save = fn (string $p, string $t, string $msg) => ['ok' => true];
ReleaseJob::$save = fn (string $p, string $b) => ['ok' => true];
$id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => SupportQueue::areas()[0], 'subject' => 'Build job finish sample', 'request' => "Sample.\nDone when: the sample test passes", 'sent_by' => 'Sample staff', 'priority' => 3, 'tier' => 4], 'test');
$pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id");
$pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($id, UTC_TIMESTAMP(), 'Build the fix in one release', 'build', 'Builder', 'Queued', '', '')"); $tid = (int) $pdo->lastInsertId();
$st = fn () => $pdo->query("SELECT status, call_id, next_step, tries FROM support_tasks WHERE id = $tid")->fetch(PDO::FETCH_ASSOC);
$lines = fn (string $like) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$mach = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject LIKE 'A support build job failed twice%'")->fetchColumn();
$finish = (new ReflectionClass('BatchRun'))->getMethod('finish'); $finish->setAccessible(true);
/** The task on a call whose batch the service has just ended; $type the result's type ('succeeded' with $text). */
$end = function (int $tries, string $type, string $text = '') use ($pdo, $tid, &$results, $finish): string {
    $call = 'rel-st' . $tid . '-' . gmdate('ymdHis', time() - 60 * $tries - 30);
    $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, tries = ? WHERE id = ?")->execute([$call, $tries, $tid]);
    $pdo->prepare("INSERT INTO ai_batches (ticket, name, jobs_path, jobs, batch_id, status, created_at) VALUES (2266, ?, ?, ?, ?, 'sent', UTC_TIMESTAMP())")->execute(['site:build-' . $call, 'site:build-' . $call, json_encode([$call => 'claude-sonnet-5-5']), 'msgbatch_' . $tries]);
    $row = $pdo->query('SELECT * FROM ai_batches ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $res = $type === 'succeeded' ? ['type' => 'succeeded', 'message' => ['content' => [['type' => 'text', 'text' => $text]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10], 'stop_reason' => 'end_turn']]
        : ['type' => $type] + ($type === 'errored' ? ['error' => ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]] : []);
    $results = json_encode(['custom_id' => $call, 'result' => $res]) . "\n";
    $finish->invoke(null, $pdo, $row, 'https://api.anthropic.com/v1/messages/batches/x/results');
    return $call;
};
$c1 = $end(0, 'errored'); $s = $st();
$ok('9. an errored build job, as the service ended it, is told to its task at once: re-sent once with a new call', (int) $s['tries'] === 1 && $s['call_id'] !== $c1 && $posts === 1 && $lines('No-go: the release job ' . $c1 . ' could not build it: the Batch service ended batch msgbatch_0 with errored: Overloaded%') === 1 && $lines('Retry 1 of 1: task #' . $tid . '%') === 1, [$s, $posts, $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $id ORDER BY id DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN)]);
$ok('9. no machinery ticket on the first', $mach() === 0);
$c2 = $end(1, 'expired'); $s = $st();
$ok('9. an expired one after its retry stops the task and opens one machinery ticket naming the service\'s word', $s['status'] === 'No-go' && $posts === 1 && $mach() === 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject LIKE 'A support build job failed twice%' AND request LIKE " . $pdo->quote('%' . $c2 . '%expired%'))->fetchColumn() === 1, [$s, $mach()]);
$good = "FILE app/lib/Sample.php\n```php\n<?php // sample\n```\n\nFILE tools/sample-tests/test_sample.php\n```php\n<?php echo 'ok';\n```\n\nRELEASE release.json\n```json\n" . json_encode(['ticket' => 2266, 'title' => 't', 'why' => 'w', 'scope' => ['app/lib/Sample.php'], 'tests' => ['tools/sample-tests/test_sample.php'], 'evidence' => 'e']) . "\n```\n";
$pdo->exec("UPDATE support_tasks SET status = 'Running' WHERE id = $tid");
$c3 = $end(0, 'succeeded', $good); $s = $st();
$ok('9. a succeeded one still goes to ReleaseJob and its task is done', $s['status'] === 'Done' && $posts === 1, $s);
// release-send's door (2026-12-25): a failure to tell the task is a ticket event, never only a log line
$call = 'rel-st' . $tid . '-' . gmdate('ymdHis', time() - 40);
$pdo->prepare("INSERT INTO ai_batches (ticket, name, jobs_path, jobs, batch_id, status, created_at) VALUES (2266, ?, ?, ?, 'msgbatch_t', 'sent', UTC_TIMESTAMP())")->execute(['site:build-' . $call, 'site:build-' . $call, json_encode([$call => 'claude-sonnet-5-5'])]);
$row = $pdo->query('SELECT * FROM ai_batches ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$results = json_encode(['custom_id' => $call, 'result' => ['type' => 'expired']]) . "\n";
$pdo->exec('RENAME TABLE support_tasks TO support_tasks_away');
try { $finish->invoke(null, $pdo, $row, 'https://api.anthropic.com/v1/messages/batches/x/results'); } finally { $pdo->exec('RENAME TABLE support_tasks_away TO support_tasks'); }
$ok('9. when the task can\'t be told (its table unreadable), a system ticket opens naming the job and the batch\'s end', (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject LIKE 'A build job\\'s end could not be told%' AND request LIKE " . $pdo->quote('%' . $call . '%expired%'))->fetchColumn() === 1);
exec('rm -rf ' . escapeshellarg(dirname($app)));
exit($fails ? 1 : 0);
