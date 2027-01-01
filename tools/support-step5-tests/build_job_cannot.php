<?php
// sm-incoming-new-family (support #568, move 3475): Incoming grew by about 50 System tickets after 10:49 UTC on 2027-01-01, one per build task, keyed
// build-job-st<task> (SupportRun::buildKey), "A support build job failed twice". Their cause (the live rows of 563 and 558, read through
// live-read.yml): the build job answered CANNOT, a hand-off naming what it needs (ReleaseJob::send: "not re-sent unchanged"). SupportRun::onBuildAnswer
// sent it down buildFailed's stop rule: the same packet re-sent once, the same CANNOT again, then one machinery ticket per task. A CANNOT now stops its
// task at once with its one question on its own ticket, re-sends nothing and opens no build-job-st ticket; every other refusal keeps the stop rule
// (build_job_retry.php). Real SupportQueue, SupportRun, SupportIntake and ReleaseJob on MariaDB; BatchRun is build_job_retry's stand-in.
//   MYSQL_TEST_DSN=… php build_job_cannot.php <site root>/app
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php build_job_cannot.php <site root>/app', ['app' => [$src, 'lib']]);
if (!is_file($src . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php build_job_cannot.php <site root>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr((string) json_encode($i, JSON_UNESCAPED_UNICODE), 0, 600)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$app = sys_get_temp_dir() . '/build-job-cannot-' . getmypid() . '/app';
exec('mkdir -p ' . escapeshellarg(dirname($app)) . ' && cp -rL ' . escapeshellarg($src) . ' ' . escapeshellarg($app));
@unlink($app . '/data/support-paused.json');   // the copy's pause: none, so the stop rule runs at once
file_put_contents($app . '/lib/BatchRun.php', '<?php final class BatchRun { public static array $sent = []; public static string $refuse = "";
  public static function submitBuildJob(PDO $pdo, int $ticket, string $call, array $job, float $max): string { self::$sent[] = $call; if (self::$refuse !== "") return self::$refuse;
    $pdo->prepare("INSERT INTO ai_batches (jobs_path, status, error, created_at) VALUES (?, \'sent\', \'\', UTC_TIMESTAMP())")->execute(["site:build-" . $call]); return ""; } }');
putenv('TV_TEST=1'); putenv('GITHUB_DOCS_TOKEN=test-only');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/ReleaseJob.php'; require_once $app . '/lib/DocsRepo.php'; require_once $app . '/lib/BatchRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'ai_batches'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, jobs_path VARCHAR(255) NOT NULL, status VARCHAR(20) NOT NULL, error TEXT NULL, created_at DATETIME NOT NULL, done_at DATETIME NULL)');
SupportQueue::reset(); $S = 'SupportQueue'; $R = 'SupportRun'; $R::$staging = false; $S::$follow = false;
$R::$sender = fn (string $ev, array $p): string => '';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
ReleaseJob::$save = fn (string $p, string $b) => ['ok' => true];
$mach = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE 'system:build-job-st%' OR subject LIKE 'A support build job failed twice%'")->fetchColumn();
$cannotTickets = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE 'system:release-job-cannot-%'")->fetchColumn();
/** A staff ticket with one build task, Running on a young rel-st call whose batch is done (ReleaseJob is reading its answer). */
$make = function (int $i) use ($pdo, $S): array {
    $id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => SupportQueue::areas()[0], 'subject' => 'Build job sample ' . $i, 'request' => "Sample.\nDone when: the sample test passes", 'sent_by' => 'Sample staff', 'priority' => 3, 'tier' => 4], 'test');
    $pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id");
    $call = '';
    $pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($id, UTC_TIMESTAMP(), 'Build the fix in one release', 'build', 'Builder', 'Queued', '', '')"); $tid = (int) $pdo->lastInsertId();
    $call = 'rel-st' . $tid . '-' . gmdate('ymdHis', time() - 300);
    $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ? WHERE id = ?")->execute([$call, $tid]);
    $pdo->prepare("INSERT INTO ai_batches (jobs_path, status, error, created_at, done_at) VALUES (?, 'done', '', DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE), UTC_TIMESTAMP())")->execute(['site:build-' . $call]);
    return [$id, $tid, $call];
};
$st = fn (int $tid) => $pdo->query("SELECT status, call_id, next_step, tries FROM support_tasks WHERE id = $tid")->fetch(PDO::FETCH_ASSOC);
$lines = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$need = 'the change sits in app/lib/TaskCall.php, which was not given';

// 1. one build job answers CANNOT
[$id, $tid, $call] = $make(1); BatchRun::$sent = [];
$line = ReleaseJob::send($pdo, 2266, $call, "CANNOT: " . $need . "\nmore text");
$s = $st($tid);
$ok('1. ReleaseJob reads the answer as a hand-off (CANNOT), not a refusal', strpos($line, 'handed off (CANNOT)') !== false, $line);
$ok('1. the CANNOT is not re-sent: no submit, no retry (tries 0)', BatchRun::$sent === [] && (int) $s['tries'] === 0, [BatchRun::$sent, $s]);
$ok('1. its task stops at once (No-go) with its one question', $s['status'] === 'No-go' && strpos((string) $s['next_step'], 'Question to ') !== false, $s);
$ok('1. no machinery ticket for the task (build-job-st<task>): nothing in the machinery failed', $mach() === 0, $mach());
$ok('1. its own thread says what the job needs, once, and that it was not re-sent', $lines($id, 'No-go: the release job ' . $call . ' needs more to build it (CANNOT): ' . $need . '%Not re-sent%') === 1, $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $id ORDER BY id DESC LIMIT 4")->fetchAll(PDO::FETCH_COLUMN));
$ok('1. no "Retry 1 of" line and no "failed twice" line', $lines($id, 'Retry %') === 0 && $lines($id, 'The build job failed twice%') === 0);
$ok('1. the one CANNOT record ReleaseJob keeps (release-job-cannot-<ticket>) is there', $cannotTickets() === 1, $cannotTickets());

// 2. the stream: many build tasks answering CANNOT (10:49 UTC, 2027-01-01) open no ticket each
$before = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn(); $made = [];
for ($i = 2; $i <= 6; $i++) { [$id2, $tid2, $call2] = $make($i); $made[] = $tid2; ReleaseJob::send($pdo, 2266, $call2, 'CANNOT: too big for one answer'); }
$after = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn();
$ok('2. five more CANNOTs add only their own five tickets: no System ticket per task (the family build-job-st)', $after - $before === 5 && $mach() === 0, [$before, $after, $mach()]);
$ok('2. and still one CANNOT record for the Work ticket, with its repeats counted on it', $cannotTickets() === 1, $cannotTickets());
$ok('2. each task stopped with its question, none re-sent', BatchRun::$sent === [] && count(array_filter($made, fn ($t) => $st($t)['status'] === 'No-go')) === 5, array_map($st, $made));

$free = fn () => $pdo->exec("UPDATE support_tickets SET status = 'Closed' WHERE intake_key IS NULL OR intake_key NOT LIKE 'system:%'");   // the stopped tickets' question runners hold RUN_CAP's places: closed, so a re-send gets one
$free();
// 3. a refusal that is not a CANNOT keeps the stop rule: re-sent once, then one machinery ticket (build_job_retry.php tests it whole)
[$id3, $tid3, $call3] = $make(7); BatchRun::$sent = [];
ReleaseJob::send($pdo, 2266, $call3, 'no blocks at all');
$ok('3. a refused answer (no FILE or RELEASE blocks) is still re-sent once by code', count(BatchRun::$sent) === 1 && $st($tid3)['status'] === 'Running' && (int) $st($tid3)['tries'] === 1, [BatchRun::$sent, $st($tid3)]);
ReleaseJob::send($pdo, 2266, $st($tid3)['call_id'], 'no blocks at all');
$ok('3. and its second refusal still opens the one machinery ticket for its task', $st($tid3)['status'] === 'No-go' && $mach() === 1, [$st($tid3), $mach()]);

$free();
// 4. the Batch service's own end (errored, canceled, blank) is a machinery failure as before, not a CANNOT
[$id4, $tid4, $call4] = $make(8); BatchRun::$sent = [];
SupportRun::onBuildAnswer($pdo, $call4, false, 'the Batch service ended batch msgbatch_x with errored');
$ok('4. a batch the service ended with an error is re-sent once (the stop rule), not stopped as a CANNOT', count(BatchRun::$sent) === 1 && (int) $st($tid4)['tries'] === 1, [BatchRun::$sent, $st($tid4)]);

exec('rm -rf ' . escapeshellarg(dirname($app)));
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
