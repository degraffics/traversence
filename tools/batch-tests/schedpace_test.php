<?php
// The Team's backstop every 5 minutes (#628, decisions/0182 Settled 1; Jason 2026-12-09 "cut out anything that waits"). Live's
// Scheduled tasks read team_tick and queue_drain_tick at */24 while Scheduler::JOBS said '5min': Scheduler::sync() only added
// missing cron lines and never re-timed one. Checks Scheduler::keepPace on the real class, cPanel stood in for:
//   - a PACED job's drifted line is set to its preset (edit_line with */5), marked 'paced', said in the board's logbook;
//   - its own run then reads cPanel no more; sync()'s hourly look ($look) puts back a line that drifted again;
//   - a person's Change ('changed') and a Remove ('removed') stand; a job not set up is left to sync(); a job not PACED is never touched;
//   - staging's own copy of the line is never the one edited.
// Run: php tools/batch-tests/schedpace_test.php <root>/app   (it resets lv_main; MariaDB, user tv/tv, .env as planstep_test.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php schedpace_test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
require_once $app . '/lib/Scheduler.php'; require_once $app . '/lib/ControlLog.php';
Scheduler::ensure($pdo);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };

$lines = []; $calls = [];
$line = function (int $n, string $job, string $min, bool $staging = false) {
    return ['line' => $n, 'linekey' => 'k' . $n, 'minute' => $min, 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*',
        'command' => '/usr/local/bin/php ' . ($staging ? '/home4/x/staging.trvgo.us/' : '/home4/x/') . 'app/scripts/' . $job . '.php >/dev/null 2>&1'];
};
Scheduler::$cpanel = function (string $fn, array $a) use (&$lines, &$calls) {
    $calls[] = $fn;
    if ($fn === 'listcron') return array_merge(array_values($lines), [['count' => count($lines)]]);
    if ($fn === 'edit_line') { foreach ($lines as $i => $l) if ($l['line'] === $a['line']) $lines[$i] = array_merge($l, array_intersect_key($a, array_flip(['minute', 'hour', 'day', 'month', 'weekday', 'command']))); return [['status' => 1]]; }
    return [];
};
$state = fn (string $j) => (string) ($pdo->query("SELECT state FROM job_setup WHERE job = " . $pdo->quote($j))->fetchColumn() ?: '');
$min = function (string $j, bool $stg = false) use (&$lines) { foreach ($lines as $l) if (str_contains($l['command'], '/' . $j . '.php') && str_contains($l['command'], 'staging.trvgo.us') === $stg) return $l['minute']; return null; };

$lines = [$line(1, 'team_tick', '*/24'), $line(2, 'queue_drain_tick', '*/24'), $line(3, 'team_tick', '*/24', true), $line(4, 'founder_mail_tick', '*/16')];
$pdo->exec("INSERT INTO job_setup (job, state, at) VALUES ('team_tick', 'added', NOW()), ('queue_drain_tick', 'added', NOW()), ('founder_mail_tick', 'added', NOW())");

$t('PACED names the two 5-minute backstops of 0182 Settled 1', array_slice(Scheduler::PACED, 0, 2) === ['team_tick', 'queue_drain_tick'] && Scheduler::JOBS['team_tick'][2] === '5min' && Scheduler::JOBS['queue_drain_tick'][2] === '5min');
$m = Scheduler::keepPace($pdo, 'team_tick');
$t('team_tick */24 → */5 (its live line)', $min('team_tick') === '*/5', $lines);
$t('staging\'s own copy is not the one edited', $min('team_tick', true) === '*/24');
$t('it says what it did (was, now, the decision)', str_contains($m, 'was */24 * * * * (cron), now every 5 minutes') && str_contains($m, '0182 Settled 1'), $m);
$t('marked paced', $state('team_tick') === 'paced');
$t('said in the board\'s logbook', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Scheduled tasks: The Team%runner%'")->fetchColumn() === 1);
$calls = [];
$t('its next run reads cPanel no more', Scheduler::keepPace($pdo, 'team_tick') === '' && $calls === [], $calls);
$lines[0]['minute'] = '*/24';   // drifted again (by hand in cPanel, or anything else)
$t('the hourly look puts a drifted line back', Scheduler::keepPace($pdo, 'team_tick', true) !== '' && $min('team_tick') === '*/5');
$calls = [];
$t('the hourly look on a line at its pace changes nothing', Scheduler::keepPace($pdo, 'team_tick', true) === '' && !in_array('edit_line', $calls, true));
$t('a job not PACED is never touched', Scheduler::keepPace($pdo, 'founder_mail_tick', true) === '' && $min('founder_mail_tick') === '*/16');
$pdo->exec("UPDATE job_setup SET state = 'changed' WHERE job = 'queue_drain_tick'");
$t('a person\'s Change stands', Scheduler::keepPace($pdo, 'queue_drain_tick', true) === '' && $min('queue_drain_tick') === '*/24');
$pdo->exec("UPDATE job_setup SET state = 'removed' WHERE job = 'queue_drain_tick'");
$t('a Remove stays removed', Scheduler::keepPace($pdo, 'queue_drain_tick', true) === '' && $min('queue_drain_tick') === '*/24');
$pdo->exec("UPDATE job_setup SET state = 'added' WHERE job = 'queue_drain_tick'");
$t('queue_drain_tick */24 → */5', Scheduler::keepPace($pdo, 'queue_drain_tick') !== '' && $min('queue_drain_tick') === '*/5');
$lines = [];
$pdo->exec("DELETE FROM job_setup WHERE job = 'team_tick'");
$t('a job with no line is left to sync() (nothing edited, not marked)', Scheduler::keepPace($pdo, 'team_tick', true) === '' && $state('team_tick') === '');
$t('the preset words are cPanel\'s */5', Scheduler::PRESETS['5min'][1] === '*/5');

echo "\nschedpace: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
