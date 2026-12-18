<?php
// #848: a job the one scheduler call runs (Scheduler::byOneCall; no cron line of its own since #1200) is never "missing" and is judged by
// the call's own cadence (Dispatcher::dueAt + 5 min), so 'joblate:guide_finds_tick' isn't raised while it runs on time. One call off: the old
// reading (its default time) holds. Run: php joblate-one-call-test.php <root>/app   (MariaDB tv/tv, DB_DATABASE=tvh: the live structure, no rows; cPanel stood in for)
declare(strict_types=1);
$app = rtrim((string) ($argv[1] ?? ''), '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php joblate-one-call-test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('CPANEL_HOST=x'); putenv('CPANEL_USER=x'); putenv('CPANEL_TOKEN=x');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/Dispatcher.php'; require_once $app . '/lib/ControlAlarms.php';
Scheduler::ensure($pdo); Dispatcher::ensure($pdo); ControlAlarms::ensure($pdo);
Scheduler::$cpanel = function (string $fn, array $a) { return $fn === 'listcron' ? [['count' => 0]] : []; };   // no cron line for any job
$pdo->exec("DELETE FROM job_setup WHERE job LIKE '\\_own:%'");   // a clean start: an earlier run's own-line row
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$job = getenv('JL_JOB') ?: 'guide_finds_tick';
$open = fn () => ControlAlarms::openOf($pdo, 'joblate:' . $job) ? 1 : 0;
$ran = function (int $minAgo) use ($pdo, $job) { $pdo->exec('DELETE FROM job_runs'); $pdo->exec("INSERT INTO job_runs (job, started_at, finished_at, ok, note) VALUES ('$job', UTC_TIMESTAMP() - INTERVAL $minAgo MINUTE, UTC_TIMESTAMP() - INTERVAL $minAgo MINUTE, 1, '')"); };
$t("$job is run by the one call", Scheduler::byOneCall($job));
// one call on, ran 16 min ago (a 15-min job: past its time, inside the call's 5 minutes of grace)
Dispatcher::setMode($pdo, 'run'); $ran(17); ControlAlarms::tick($pdo);
$t('one call on, running on time: no late alarm', $open() === 0);
$ran(60); ControlAlarms::tick($pdo);
$t('one call on, silent an hour: late alarm raised', $open() === 1);
$r = (string) (ControlAlarms::openOf($pdo, 'joblate:' . $job)['means'] ?? '');
$t('…says the one call, never "cron line isn\'t in cPanel"', str_contains($r, 'one call') && !str_contains($r, 'cron line'), $r);
$ran(3); ControlAlarms::tick($pdo);
$t('recovery: it starts again, the alarm clears', $open() === 0);
// one call off: the job's own line is missing, as before
Dispatcher::setMode($pdo, 'measure'); $ran(60); ControlAlarms::tick($pdo);
$r = (string) (ControlAlarms::openOf($pdo, 'joblate:' . $job)['means'] ?? '');
$t('one call off, line missing: still "late" with its cron-line words', $open() === 1 && str_contains($r, 'cron line'), $r);
// kept on its own line (_own:): not the call's
Dispatcher::setMode($pdo, 'run'); $pdo->exec("REPLACE INTO job_setup (job, state, at) VALUES ('_own:$job', 'unmeasured', NOW())"); $ran(60); ControlAlarms::tick($pdo);
$t('kept on its own line, its line missing: judged as its own', $open() === 1);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
