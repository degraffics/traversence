<?php
// #2523 (Jason, 2026-12-25, "option 2 now"): a support build job (call rel-st…, SupportRun::toBuildJob) with no usable answer is re-sent once by code,
// with a new call; the second failure stops the task with its one question and opens ONE machinery ticket for it (SupportIntake 'system',
// build-job-st<task>); a repeat opens no second. While its batch is out and young, the clock's time allowed is held (SupportQueue::working, the 0184
// §2 note of #2385). ReleaseJob: a superseded call's answer is never sent; a refusal of a rel-st call opens no per-call ticket; a test may be named the
// repo's way (ticket 6's answer, refused twice for its name). Real SupportQueue, SupportRun, SupportIntake and ReleaseJob on MariaDB; BatchRun is a
// stand-in (it records the submit and writes the ledger row the real one writes), so nothing reaches Anthropic or GitHub. Works on a temp copy.
//   MYSQL_TEST_DSN=… php build_job_retry.php <site root>/app
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/'); $fails = 0; $n = 0;
if (!is_file($src . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php build_job_retry.php <site root>/app\n"); exit(2); }
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' — ' . mb_substr((string) json_encode($i, JSON_UNESCAPED_UNICODE), 0, 600)) . "\n"; if (!$c) $fails++; };
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
$app = sys_get_temp_dir() . '/build-job-retry-' . getmypid() . '/app';
exec('mkdir -p ' . escapeshellarg(dirname($app)) . ' && cp -r ' . escapeshellarg($src) . ' ' . escapeshellarg($app));
@unlink($app . '/data/support-paused.json');   // the copy's pause: none, so the stop rule runs at once
// the Batch lane's stand-in: the submit is recorded, and a sent job gets its ledger row as BatchRun::send writes it
file_put_contents($app . '/lib/BatchRun.php', '<?php final class BatchRun { public static array $sent = []; public static string $refuse = "";
  public static function submitBuildJob(PDO $pdo, int $ticket, string $call, array $job, float $max): string { self::$sent[] = $call; if (self::$refuse !== "") return self::$refuse;
    $pdo->prepare("INSERT INTO ai_batches (jobs_path, status, error, created_at) VALUES (?, \'sent\', \'\', UTC_TIMESTAMP())")->execute(["site:build-" . $call]); return ""; } }');
putenv('TV_TEST=1'); putenv('GITHUB_DOCS_TOKEN=test-only');
require_once $app . '/lib/SupportIntake.php'; require_once $app . '/lib/SupportRun.php'; require_once $app . '/lib/ReleaseJob.php'; require_once $app . '/lib/DocsRepo.php'; require_once $app . '/lib/BatchRun.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links', 'support_moves_applied', 'users', 'ai_batches'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
$pdo->exec('CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT \'\', display_name VARCHAR(120) NOT NULL DEFAULT \'\', is_suspended TINYINT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, jobs_path VARCHAR(255) NOT NULL, status VARCHAR(20) NOT NULL, error TEXT NULL, created_at DATETIME NOT NULL, done_at DATETIME NULL)');
if (!method_exists('SupportRun', 'lostBuilds')) { echo "FAIL a build job with no usable answer stays Running for good: SupportRun::lostBuilds is missing (live before #2523)\n"; exit(1); }
SupportQueue::reset(); $S = 'SupportQueue'; $R = 'SupportRun'; $R::$staging = false; $S::$follow = false;
$R::$sender = fn (string $ev, array $p): string => '';
SupportQueue::$adrSeam = fn (array $t) => ['answer' => 'open', 'line' => 'nothing set for this', 'by' => 'test', 'src' => []];
$id = $S::open($pdo, ['channel' => 'Staff', 'category' => 'Issue', 'area' => SupportQueue::areas()[0], 'subject' => 'Build job sample', 'request' => "Sample.\nDone when: the sample test passes", 'sent_by' => 'Sample staff', 'priority' => 3, 'tier' => 4], 'test');
$no = (string) $pdo->query("SELECT ticket_no FROM support_tickets WHERE id = $id")->fetchColumn();
$pdo->exec("DELETE FROM support_tasks WHERE ticket_id = $id");
$pdo->exec("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step) VALUES ($id, UTC_TIMESTAMP(), 'Build the fix in one release', 'build', 'Builder', 'Queued', '', '')"); $tid = (int) $pdo->lastInsertId();
$st = fn () => $pdo->query("SELECT status, call_id, next_step, tries FROM support_tasks WHERE id = $tid")->fetch(PDO::FETCH_ASSOC);
$mach = fn () => (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE subject LIKE 'A support build job failed twice%'")->fetchColumn();
$lines = fn (string $like) => (int) $pdo->query("SELECT COUNT(*) FROM support_thread WHERE ticket_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$ago = fn (int $min) => gmdate('ymdHis', time() - $min * 60);
/** Puts the task on a call $min minutes old, its batch in $batch ('' for none), done $doneMin ago. */
$put = function (int $min, string $batch, int $doneMin = 0, int $tries = 0) use ($pdo, $tid, $ago): string {
    $call = 'rel-st' . $tid . '-' . $ago($min);
    $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, tries = ? WHERE id = ?")->execute([$call, $tries, $tid]);
    if ($batch !== '') $pdo->prepare("INSERT INTO ai_batches (jobs_path, status, error, created_at, done_at) VALUES (?, ?, ?, DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE), " . ($batch === 'done' || $batch === 'failed' ? 'DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . $doneMin . ' MINUTE)' : 'NULL') . ")")
        ->execute(['site:build-' . $call, $batch, $batch === 'failed' ? 'HTTP 500: overloaded' : '', $min]);
    return $call;
};

// the first send
$r = $R::onTask($pdo, $tid); $s = $st();
$ok('a build task is sent as a build job: Running on a rel-st call, its batch out', $s['status'] === 'Running' && strpos($s['call_id'], 'rel-st' . $tid . '-') === 0 && BatchRun::$sent === [$s['call_id']], [$r, $s]);
$tk = $S::ticket($pdo, $id);
$ok('while its batch is out and young, the time allowed is held: "a build job is running" (0184 §2 note, #2385)', $S::working($pdo, $tk) === 'a build job is running', $S::working($pdo, $tk));
$ok('a young job is not judged lost', $R::lostBuilds($pdo) === 0 && $st()['status'] === 'Running');

// 1. a failed batch: re-sent once by code, new call, two thread lines
BatchRun::$sent = []; $c1 = $put(30, 'failed', 5);
$r = $R::lostBuilds($pdo); $s = $st();
$ok('1. a build job whose batch failed is re-sent once by code: a new rel-st call, Running, tries 1', $r === 1 && $s['status'] === 'Running' && (int) $s['tries'] === 1 && $s['call_id'] !== $c1 && strpos($s['call_id'], 'rel-st' . $tid . '-') === 0 && count(BatchRun::$sent) === 1, [$r, $s, BatchRun::$sent]);
$ok('1. its thread says so: one No-go line naming the job and its error, one Retry line', $lines('No-go: build job ' . $c1 . '%failed: HTTP 500%') === 1 && $lines('Retry 1 of 1: task #' . $tid . '%') === 1, $pdo->query("SELECT body FROM support_thread WHERE ticket_id = $id ORDER BY id DESC LIMIT 4")->fetchAll(PDO::FETCH_COLUMN));
$ok('1. no machinery ticket on the first failure', $mach() === 0);

// 2. ended with no release
$c2 = $put(20, 'done', 2); $ok('2. a batch that ended 2 minutes ago is left alone (ReleaseJob runs as it settles)', $R::lostBuilds($pdo) === 0 && $st()['call_id'] === $c2);
$pdo->exec("UPDATE ai_batches SET done_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 11 MINUTE) WHERE jobs_path = 'site:build-$c2'"); $pdo->exec("UPDATE support_tasks SET tries = 0 WHERE id = $tid"); BatchRun::$sent = [];
$r = $R::lostBuilds($pdo); $s = $st();
$ok('2. one that ended 11 minutes ago with its task still Running came back with no release: re-sent the same way', $r === 1 && $s['status'] === 'Running' && (int) $s['tries'] === 1 && $s['call_id'] !== $c2 && count(BatchRun::$sent) === 1 && $lines('No-go: build job ' . $c2 . '%ended with no release%') === 1, [$r, $s]);

// 3. still out
$pdo->exec("UPDATE support_tasks SET tries = 0 WHERE id = $tid"); $c3 = $put(60, 'sent');
$ok('3. still out at 60 minutes: left alone, and the clock holds the ticket', $R::lostBuilds($pdo) === 0 && $S::working($pdo, $S::ticket($pdo, $id)) === 'a build job is running');
$c3 = $put(241, 'sent'); BatchRun::$sent = [];
$ok('3. at 241 minutes the clock no longer holds it for the job', $S::working($pdo, $S::ticket($pdo, $id)) !== 'a build job is running');
$r = $R::lostBuilds($pdo); $s = $st();
$ok('3. and it is timed out and re-sent once', $r === 1 && $s['status'] === 'Running' && (int) $s['tries'] === 1 && $s['call_id'] !== $c3 && count(BatchRun::$sent) === 1 && $lines('No-go: timed out: build job ' . $c3 . '%240 minutes%') === 1, [$r, $s]);

// 7. the old call's answer, ending late, is superseded: nothing saved
$saved = []; ReleaseJob::$save = function (string $p, string $b) use (&$saved) { $saved[] = $p; return ['ok' => true]; };
$good = "FILE app/lib/Sample.php\n```php\n<?php // sample\n```\n\nFILE tools/sample-tests/sample-check.php\n```php\n<?php echo 'ok';\n```\n\nRELEASE release.json\n```json\n" . json_encode(['ticket' => 2266, 'title' => 't', 'why' => 'w', 'scope' => ['app/lib/Sample.php'], 'tests' => ['tools/sample-tests/sample-check.php'], 'evidence' => 'e']) . "\n```\n";
$line = ReleaseJob::send($pdo, 2266, $c3, $good);
$ok('7. an answer to a superseded call saves nothing and is said as superseded', $saved === [] && strpos($line, 'superseded') !== false && $st()['call_id'] !== $c3, [$line, $saved]);

// 4. the second failure: stopped, one question, one machinery ticket, one line
$c4 = $st()['call_id']; BatchRun::$sent = [];
$pdo->prepare("UPDATE ai_batches SET status = 'failed', error = 'HTTP 529: overloaded', done_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE jobs_path = ?")->execute(['site:build-' . $c4]);
$r = $R::lostBuilds($pdo); $s = $st();
$ok('4. the second failure is not re-sent: the task stops (No-go) with its one question', $r === 1 && BatchRun::$sent === [] && $s['status'] === 'No-go' && strpos((string) $s['next_step'], 'Question to ') !== false, [$r, $s, BatchRun::$sent]);
$m = $pdo->query("SELECT ticket_no, subject, request FROM support_tickets WHERE subject LIKE 'A support build job failed twice%'")->fetch(PDO::FETCH_ASSOC);
$ok('4. it opens one machinery ticket naming the job, its error and the ticket', $mach() === 1 && strpos((string) $m['subject'], $no) !== false && strpos((string) $m['subject'], 'task #' . $tid) !== false && strpos((string) $m['request'], $c4) !== false && strpos((string) $m['request'], 'HTTP 529') !== false, $m);
$ok('4. the support thread names it once', $lines('The build job failed twice: machinery ticket ' . ($m['ticket_no'] ?? '?') . '%') === 1);
$ok('C1. a stopped task is not re-sent by the sweep again', $R::lostBuilds($pdo) === 0 && $R::lostCalls($pdo) === 0 && BatchRun::$sent === [] && $st()['status'] === 'No-go');

// 5. a repeat: a re-run that fails twice more opens no second ticket
$pdo->exec("UPDATE support_tasks SET status = 'Running', tries = 1 WHERE id = $tid"); $c5 = $put(30, 'failed', 5, 1);
$R::lostBuilds($pdo);
$ok('5. a repeat (a re-run failing again) opens no second machinery ticket, and no second thread line', $mach() === 1 && $lines('The build job failed twice:%') === 1 && $st()['status'] === 'No-go', [$mach(), $st()]);

// 6. a refusal by ReleaseJob of a rel-st call: no per-call ticket; retried once; the second opens nothing new for the same task
$pdo->exec("UPDATE support_tasks SET status = 'Running', tries = 0 WHERE id = $tid"); $c6 = $put(5, 'done', 0); BatchRun::$sent = []; $saved = [];
$before = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets")->fetchColumn();
$line = ReleaseJob::send($pdo, 2266, $c6, "no blocks at all");
$ok('6. a refused rel-st answer opens no per-call ticket and is re-sent once', (int) $pdo->query("SELECT COUNT(*) FROM support_tickets")->fetchColumn() === $before && count(BatchRun::$sent) === 1 && $st()['status'] === 'Running' && (int) $st()['tries'] === 1, [$line, $st()]);
$c6b = $st()['call_id']; ReleaseJob::send($pdo, 2266, $c6b, "no blocks at all");
$ok('6. its second refusal stops the task and finds the open machinery ticket (none new)', $st()['status'] === 'No-go' && $mach() === 1 && (int) $pdo->query("SELECT COUNT(*) FROM support_tickets")->fetchColumn() === $before, $st());
$pdo->exec("UPDATE support_tasks SET status = 'Queued', tries = 0, call_id = '' WHERE id = $tid"); BatchRun::$sent = []; BatchRun::$refuse = 'Claude said: HTTP 400 invalid request';
$r = $R::onTask($pdo, $tid); BatchRun::$refuse = '';
$ok('6. a submit that fails goes the same way: tried once more at once (two submits), then stopped, and the open machinery ticket is found, none new', count(BatchRun::$sent) === 2 && $st()['status'] === 'No-go' && $mach() === 1 && $lines('No-go: the build job rel-st' . $tid . '-% was not sent (Claude said: HTTP 400%') === 2, [$r, $st(), BatchRun::$sent]);

// 8. ticket 6's answer passes the door; the path rule still refuses what it must
$t6 = __DIR__ . '/../../research/ai-results/site-build-rel-st581-261225125306/rel-st581-261225125306.md';
if (is_file($t6)) { try { [$z, $ts] = ReleaseJob::parse((string) file_get_contents($t6)); $ok('8. ticket 6\'s answer parses: its test tools/release-gate-tests/markdelivery-migration.php is taken', isset($ts['tools/release-gate-tests/markdelivery-migration.php']) && isset($z['app/lib/ReleaseWatch.php'])); } catch (Throwable $x) { $ok('8. ticket 6\'s answer parses', false, $x->getMessage()); } }
else $ok('8. ticket 6\'s answer is in research/ai-results (run from the traversence repo)', false, $t6);
$ok('8. test_<name>.php and <name>.py still pass; ../, a bare tools/ file and a wrong folder are refused', ReleaseJob::testPathOk('tools/sample-tests/test_x.php') && ReleaseJob::testPathOk('tools/sample-tests/a_b-c.py') && !ReleaseJob::testPathOk('tools/sample-tests/../x.php') && !ReleaseJob::testPathOk('tools/x.php') && !ReleaseJob::testPathOk('tools/sample/x.php') && !ReleaseJob::testPathOk('tools/sample-tests/-x.php'));
$gh = []; DocsRepo::$fake = function (string $m, string $u, ?array $j) use (&$gh) { $gh[] = $m . ' ' . $u; if ($m === 'GET') return [strpos($u, 'there.php') !== false || strpos($u, 'test_there') !== false ? 200 : 404, '{"sha":"abc"}']; return [201, '{}']; };
$a = DocsRepo::saveReleaseJob('tools/sample-tests/new-check.php', 'x', 'm'); $b = DocsRepo::saveReleaseJob('tools/sample-tests/there.php', 'x', 'm'); $c = DocsRepo::saveReleaseJob('tools/sample-tests/test_there.php', 'x', 'm'); $d = DocsRepo::saveReleaseJob('tools/sample-tests/../../app/x.php', 'x', 'm');
$ok('8. DocsRepo takes the same names: a new one is written; one already on main is never replaced; test_<name> keeps its update; ../ is refused', !empty($a['ok']) && empty($b['ok']) && strpos((string) $b['error'], 'already on main') !== false && !empty($c['ok']) && empty($d['ok']) && (string) $d['error'] === 'Not a release job path.', [$a, $b, $c, $d]);
$z = DocsRepo::saveReleaseJob('releases/inbox/rel-6-x.zip', 'x', 'm'); $y = DocsRepo::saveReleaseJob('deliveries/rel-6-x.json', 'x', 'm'); $x = DocsRepo::saveReleaseJob('app/lib/X.php', 'x', 'm');
$ok('8. its zip and record paths are unchanged, and a site file is still refused', !empty($z['ok']) && !empty($y['ok']) && empty($x['ok']));

exec('rm -rf ' . escapeshellarg(dirname($app)));
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
