<?php
// Shared by founder_mail_tick_test.php, notify_release_late_test.php and work_orders_tick_late_test.php (#614, #1324, #1382).
// Scheduler::CRITICAL jobs keep their cron line at its pace whatever job_setup says ('changed', 'removed'), and a missing line is
// put back by the hourly look unless the one scheduler call runs the job; each put-back is said in the Control board's logbook.
// cPanel is stood in for (Scheduler::$cpanel). Needs MariaDB (user tv/tv) as batch-tests/schedpace_test.php.
function critical_pace_test(string $app, string $job): int
{
    $app = rtrim($app, '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php <test>.php <root>/app\n"); return 2; }
    putenv('TV_TEST=1');
    require_once $app . '/lib/Database.php';
    $pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
    require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/ControlLog.php';
    Scheduler::ensure($pdo);
    $pass = 0; $fail = 0;
    $t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
    $lines = []; $calls = [];
    $mk = fn (int $n, string $min, bool $stg = false) => ['line' => $n, 'linekey' => 'k' . $n, 'minute' => $min, 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*',
        'command' => '/usr/local/bin/php ' . ($stg ? '/home4/x/staging.trvgo.us/' : '/home4/x/') . 'app/scripts/' . $job . '.php >/dev/null 2>&1'];
    Scheduler::$cpanel = function (string $fn, array $a) use (&$lines, &$calls) {
        $calls[] = $fn;
        if ($fn === 'listcron') return array_merge(array_values($lines), [['count' => count($lines)]]);
        if ($fn === 'edit_line') { foreach ($lines as $i => $l) if ($l['line'] === $a['line']) $lines[$i] = array_merge($l, array_intersect_key($a, array_flip(['minute', 'hour', 'day', 'month', 'weekday', 'command']))); return [['status' => 1]]; }
        if ($fn === 'add_line') { $lines[] = array_merge(['line' => count($lines) + 1, 'linekey' => 'n' . count($lines)], array_intersect_key($a, array_flip(['minute', 'hour', 'day', 'month', 'weekday', 'command']))); return [['status' => 1]]; }
        return [];
    };
    $state = fn () => (string) ($pdo->query('SELECT state FROM job_setup WHERE job = ' . $pdo->quote($job))->fetchColumn() ?: '');
    $min = function (bool $stg = false) use (&$lines, $job) { foreach ($lines as $l) if (str_contains($l['command'], '/' . $job . '.php') && str_contains($l['command'], 'staging.trvgo.us') === $stg) return $l['minute']; return null; };
    $pre = Scheduler::JOBS[$job][2]; $want = Scheduler::PRESETS[$pre][1];
    $t("$job is CRITICAL and PACED", in_array($job, Scheduler::CRITICAL, true) && in_array($job, Scheduler::PACED, true));
    $t("$job is in AUTO and JOBS (preset $pre)", in_array($job, Scheduler::AUTO, true) && isset(Scheduler::JOBS[$job]));

    $lines = [$mk(1, '*/16'), $mk(2, '*/16', true)];
    $pdo->exec("INSERT INTO job_setup (job, state, at) VALUES (" . $pdo->quote($job) . ", 'changed', NOW())");
    $t('a drifted line ("changed" before) is put back at its pace', Scheduler::keepPace($pdo, $job) !== '' && $min() === $want, $lines);
    $t("staging's own copy is not the one edited", $min(true) === '*/16');
    $t('marked paced', $state() === 'paced');
    $t('said in the board\'s logbook', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Scheduled tasks: %" . $job . "%'")->fetchColumn() === 1);
    $calls = [];
    $t('its next run reads cPanel no more', Scheduler::keepPace($pdo, $job) === '' && $calls === [], $calls);

    $pdo->exec("UPDATE job_setup SET state = 'removed' WHERE job = " . $pdo->quote($job));
    $lines = [$mk(1, '*/30')];
    $t('a drifted line stays corrected even after a Remove mark (hourly look)', Scheduler::keepPace($pdo, $job, true) !== '' && $min() === $want);

    $lines = []; $pdo->exec("UPDATE job_setup SET state = 'removed' WHERE job = " . $pdo->quote($job));
    $t('its own run (no look) never adds a line', Scheduler::keepPace($pdo, $job) === '' && $lines === []);
    $m = Scheduler::keepPace($pdo, $job, true);
    $t('a missing line is put back by the hourly look, whatever job_setup says', $m !== '' && count($lines) === 1 && $min() === $want && str_contains($m, 'missing'), [$m, $lines]);
    $t('…and is recorded as paced', $state() === 'paced');
    $t('…and the put-back is in the board\'s logbook', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Scheduled tasks: %" . $job . "%missing%'")->fetchColumn() === 1);
    $t('the line it adds runs this job\'s script', str_contains($lines[0]['command'], 'app/scripts/' . $job . '.php'), $lines);
    $calls = [];
    $t('a second look changes nothing', Scheduler::keepPace($pdo, $job, true) === '' && !in_array('add_line', $calls, true) && count($lines) === 1);

    $lines = []; $pdo->exec("UPDATE job_setup SET state = 'added' WHERE job = " . $pdo->quote($job));
    $pdo->exec("REPLACE INTO job_setup (job, state, at) VALUES ('_dispatch', 'run', NOW())");
    $t('while the one scheduler call runs jobs, no own line is added', Scheduler::keepPace($pdo, $job, true) === '' && $lines === []);
    echo "\n$job: $pass passed, $fail failed\n";
    return $fail ? 1 : 0;
}
