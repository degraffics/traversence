<?php
// The "Runs:" line on a page whose job the one scheduler call runs (#2029; #1200 removed each moved job's own cron line).
// Seen 2026-12-16 on /admin/config/releases: "not set up in cPanel", in red, minutes after the job ran. Now such a job reads
// "from the one scheduler call (every minute) · last ran …", and "not set up in cPanel" (red) is left only for a job with
// neither its own line nor the one call: one call off, its line missing, or the job kept on its own line (_own:<job>).
// Each case runs in its own PHP process (tv_job_when() keeps what it read for the request).
// Run: mariadb < ../release-b-tests/start-schema.sql && php one-call-line.php <root>/app
declare(strict_types=1);
$app = $argv[1]; $case = $argv[2] ?? '';
if ($case === '') {
    $pass = 0; $fail = 0;
    foreach (['ran', 'off', 'noline', 'own', 'phone'] as $c) {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' ' . $c . ' 2>&1', $out, $rc);
        foreach ($out as $l) { echo $l, "\n"; if (str_starts_with($l, '  ok')) $pass++; elseif (str_starts_with($l, 'FAIL')) $fail++; }
        $out = [];
    }
    @unlink($app . '/storage/job-schedules.json');   // the bench's copy only: other tests read no schedule file
    echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
}
if (is_file($app . '/admin/Access.php')) require_once $app . '/admin/Access.php';
require_once $app . '/lib/Auth.php'; require_once $app . '/lib/Database.php'; $pdo = Database::connection();
$t = function (string $n, bool $ok, $got = null) { echo $ok ? "  ok  $n\n" : "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(strip_tags((string) $got), 0, 400) : '') . "\n"; };
require $app . '/admin/widgets.php'; require $app . '/ui/app-shell.php'; $_SESSION = ['csrf_token' => 'x'];
require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/Dispatcher.php'; require_once $app . '/admin/job-line.php';
Scheduler::ensure($pdo); Dispatcher::ensure($pdo);
$pdo->exec('DELETE FROM job_runs'); $js = Database::t('job_setup'); $pdo->exec("DELETE FROM $js");
// as the Scheduled tasks page last read cPanel: every moved job without a line; the one call's line there unless 'noline'
$jobs = []; foreach (array_keys(Scheduler::JOBS) as $j) $jobs[$j] = '';
if ($case !== 'noline') $jobs['scheduler_call'] = 'Every minute';
$f = tv_job_schedules_file(); if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true);
file_put_contents($f, json_encode(['at' => gmdate('c'), 'jobs' => $jobs]));
Dispatcher::setMode($pdo, $case === 'off' ? 'measure' : 'run');
if ($case === 'own') $pdo->prepare("REPLACE INTO $js (job, state, at) VALUES ('_own:releases_tick', 'unmeasured', NOW())")->execute();
$pdo->prepare("INSERT INTO job_runs (job, started_at, finished_at, ok, note) VALUES ('releases_tick', NOW() - INTERVAL 3 MINUTE, NOW() - INTERVAL 3 MINUTE, 1, '')")->execute();
$t("[$case] releases_tick is run by the one call once switched (Dispatcher::CLASS_OF)", Scheduler::byOneCall('releases_tick'));
$line = tv_admin_job_line($pdo, 'config', 'releases');
$red = str_contains($line, 'data-tv-status="bad"'); $notSet = str_contains($line, 'not set up in cPanel');
if ($case === 'ran' || $case === 'phone') {
    $t('[ran] Releases\' line says it runs from the one scheduler call (every minute)', str_contains($line, 'Runs:</b> from the one scheduler call (every minute) · last ran 3 minutes ago'), $line);
    $t('[ran] …no "not set up in cPanel", and not red', !$notSet && !$red, $line);
    $t('[ran] …Change is still there (greyed with its reason when not allowed, as before)', str_contains($line, '>Change<'), $line);
    if ($case === 'phone') {   // the same words drawn at 1280 and 390 (the line is text that wraps; one markup for both widths)
        $html = '<!doctype html><meta name="viewport" content="width=device-width"><body style="margin:0;padding:12px;font-family:system-ui">' . $line . '</body>';
        file_put_contents(sys_get_temp_dir() . '/tv-2029-line.html', $html);
        $t('[phone] the line\'s markup written for the 1280/390 check (' . sys_get_temp_dir() . '/tv-2029-line.html)', is_file(sys_get_temp_dir() . '/tv-2029-line.html'));
    }
} else {
    $why = ['off' => 'the one call is off (measuring)', 'noline' => 'the one call\'s own cron line is missing', 'own' => 'the job is kept on its own line, and it has none'][$case];
    $t("[$case] $why: still \"not set up in cPanel\", in red", $notSet && $red, $line);
    $t("[$case] …never claims the one call runs it", !str_contains($line, 'one scheduler call'), $line);
}
