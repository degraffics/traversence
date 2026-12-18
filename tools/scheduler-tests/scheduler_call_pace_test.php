<?php
// #20480: the one scheduler call's cron line is held at 'minute' (Scheduler::CRITICAL + PACED): a line that drifted to */15 is put back,
// found on the call's own run at most every 10 minutes, and said as an alarm (a ticket event), not only a log line. Run: php scheduler_call_pace_test.php <root>/app
// cPanel stood in for (Scheduler::$cpanel). Needs MariaDB (user tv/tv) as critical_pace_common.php.
$app = rtrim((string) ($argv[1] ?? ''), '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php scheduler_call_pace_test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/ControlLog.php'; require_once $app . '/lib/ControlAlarms.php';
Scheduler::ensure($pdo);
$pass = 0; $fail = 0; $job = 'scheduler_call';
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_SLASHES) : '') . "\n"; } };
$lines = []; $calls = [];
$mk = fn (string $min) => ['line' => 1, 'linekey' => 'k1', 'minute' => $min, 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*', 'command' => '/usr/local/bin/php /home4/x/app/scripts/scheduler_call.php >/dev/null 2>&1'];
Scheduler::$cpanel = function (string $fn, array $a) use (&$lines, &$calls) {
    $calls[] = $fn;
    if ($fn === 'listcron') return array_merge(array_values($lines), [['count' => count($lines)]]);
    if ($fn === 'edit_line') { foreach ($lines as $i => $l) if ($l['line'] === $a['line']) $lines[$i] = array_merge($l, array_intersect_key($a, array_flip(['minute', 'hour', 'day', 'month', 'weekday']))); }
    if ($fn === 'add_line') $lines[] = array_merge(['line' => count($lines) + 1, 'linekey' => 'n'], array_intersect_key($a, array_flip(['minute', 'hour', 'day', 'month', 'weekday', 'command'])));
    return [];
};
$min = function () use (&$lines) { return $lines[0]["minute"] ?? null; };
$t('scheduler_call is CRITICAL and PACED', in_array($job, Scheduler::CRITICAL, true) && in_array($job, Scheduler::PACED, true));
$t('its preset is every minute', Scheduler::PRESETS[Scheduler::JOBS[$job][2]][1] === '*');
// the live case: state 'added', line */15
$lines = [$mk('*/15')]; $pdo->exec("REPLACE INTO job_setup (job, state, at) VALUES ('scheduler_call', 'added', NOW())");
$m = Scheduler::keepPace($pdo, $job);
$t('a line at */15 is put back every minute on its own run', $m !== '' && $min() === '*', [$m, $lines]);
$t('a ticket event (an alarm) is raised, not only a log line', (int) $pdo->query("SELECT COUNT(*) FROM control_alarms WHERE akey = 'scheduler_call_pace'")->fetchColumn() >= 1);
$t('and said in the logbook', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Scheduled tasks: %scheduler_call%'")->fetchColumn() === 1);
// politeness: a look within 10 minutes reads cPanel no more
$calls = []; $t('a run within 10 minutes reads cPanel no more', Scheduler::keepPace($pdo, $job) === '' && $calls === [], $calls);
// drift again, 11 minutes later
$pdo->exec("UPDATE job_setup SET at = NOW() - INTERVAL 11 MINUTE WHERE job = 'scheduler_call'"); $lines = [$mk('*/15')];
$t('after 10 minutes its own run looks again and puts it back', Scheduler::keepPace($pdo, $job) !== '' && $min() === '*');
// a person's Change/Remove mark never stands
$pdo->exec("UPDATE job_setup SET state = 'changed', at = NOW() WHERE job = 'scheduler_call'"); $lines = [$mk('*/15')];
$t('a "changed" mark does not hold a drifted line', Scheduler::keepPace($pdo, $job) !== '' && $min() === '*');
// missing line: only syncLines() adds it (once switched over), never keepPace while measuring
$lines = []; $pdo->exec("REPLACE INTO job_setup (job, state, at) VALUES ('scheduler_call', 'added', NOW() - INTERVAL 1 HOUR)");
$t('measuring: a missing line is not added by keepPace', Scheduler::keepPace($pdo, $job, true) === '' && $lines === []);
echo "\n$job: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
