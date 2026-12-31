<?php
// Ticket #744 (item 6 part 2's prerequisites, 2026-12-10): what the dispatcher's switch-over was missing, on MariaDB. A planned
// job counts as started while measuring (each plan forecasts run mode; the live plans re-planned the same jobs every run); a
// heavy job whose own schedule falls in the night window keeps its time (staging's nightly pass at 2:13 am); Dispatcher::check()
// compares plans with cron starts and measured times with the kill timers (ready, longer than its kill timer, not measured), in
// one dispatch_runs row (cls 'check') that each Routine run brings up to date.
// Run: DB_HOST=localhost DB_DATABASE=tvtest DB_USERNAME=tv DB_PASSWORD=tv php r2.php <mirror>/sync-app
//   (the mirror's sync-app with the release's app/ laid over it; tables are made in the named, throwaway database)
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php r2.php <mirror>/sync-app', ['sync-app' => [$src, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($src . '/lib/Dispatcher.php')) { fwrite(STDERR, "usage: php r2.php <root>/sync-app\n"); exit(2); }
$app = sys_get_temp_dir() . '/disp2-' . getmypid() . '/app';
@mkdir($app, 0777, true); exec('cp -r ' . escapeshellarg($src . '/lib') . ' ' . escapeshellarg($src . '/scripts') . ' ' . escapeshellarg($app));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg(dirname($app))));
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Dispatcher.php';
$pdo = Database::connection();
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_SLASHES), 0, 600) : '') . "\n"; } };
foreach (['dispatch_locks', 'dispatch_state', 'dispatch_runs', 'job_runs', 'job_setup', 'control_alarms', 'control_gauge_tasks'] as $x) $pdo->exec("DROP TABLE IF EXISTS $x");
Dispatcher::ensure($pdo);
$az = fn (string $s) => (new DateTimeImmutable($s, new DateTimeZone('America/Phoenix')))->getTimestamp();
$runs = $pdo->prepare('INSERT INTO job_runs (job, started_at, finished_at, ok, note) VALUES (?, FROM_UNIXTIME(?), FROM_UNIXTIME(?), ?, ?)');
$plan = function () use ($pdo) { $r = $pdo->query("SELECT ran FROM dispatch_runs WHERE cls <> 'check' ORDER BY id DESC LIMIT 1")->fetchColumn(); return array_column((array) json_decode((string) $r, true), 'job'); };
$called = 0; Dispatcher::$runner = function ($job, $kill) use (&$called) { $called++; return ['ok', '']; };

// ---- heavy jobs: their own time inside the window, else the window's opening; once a night
$t('staging\'s nightly pass (2:13 am) is not due at 1:30', Dispatcher::dueAt('staging_night_tick', $az('2026-12-09 02:13'), $az('2026-12-10 01:30')) === null);
$t('… due at 2:13 by 2:20', Dispatcher::dueAt('staging_night_tick', $az('2026-12-09 02:13'), $az('2026-12-10 02:20')) === $az('2026-12-10 02:13'));
$t('… and not again after it started at 2:20', Dispatcher::dueAt('staging_night_tick', $az('2026-12-10 02:20'), $az('2026-12-10 03:00')) === null);
$t('a daily 6:13 job (guests\' 30 days) is due from the window\'s opening', Dispatcher::dueAt('guest_tick', $az('2026-12-09 06:13'), $az('2026-12-10 01:05')) === $az('2026-12-10 01:00'));
$t('… once a night', Dispatcher::dueAt('guest_tick', $az('2026-12-10 01:05'), $az('2026-12-10 03:05')) === null);
$t('the 6:13 jobs\' schedule has no moment in the window: none moved into it by mistake', Dispatcher::dueAt('team_audit_tick', 0, $az('2026-12-10 00:59')) === null);

// ---- measuring forecasts run mode: a planned job counts as started
$now = $az('2026-12-09 10:07');
foreach (Dispatcher::CLASS_OF as $j => $c) if ($c === 'fast') $runs->execute([$j, $az('2026-12-09 10:00'), $az('2026-12-09 10:00') + 2, 1, 'done']);
Dispatcher::$now = $now; Dispatcher::tick($pdo, 'fast'); $p1 = $plan();
$t('measuring: control_tick (every 5 minutes, last at 10:00) planned at 10:07', in_array('control_tick', $p1, true) && $called === 0, $p1);
Dispatcher::$now = $now + 60; Dispatcher::tick($pdo, 'fast'); $p2 = $plan();
$t('… and not planned again at 10:08 (before: planned every run until its cron line ran it)', !in_array('control_tick', $p2, true), $p2);
$t('… a minute job is (batch_tick)', in_array('batch_tick', $p2, true), $p2);
$t('… nothing run while measuring', $called === 0);
$t('… the shadow start never moves a start back', (int) $pdo->query("SELECT last_start FROM dispatch_state WHERE job = 'control_tick'")->fetchColumn() === $now);
Dispatcher::$now = $az('2026-12-10 01:00') + 5; Dispatcher::tick($pdo, 'heavy'); $h1 = $plan();
Dispatcher::$now = $az('2026-12-10 01:10') + 5; Dispatcher::tick($pdo, 'heavy'); $h2 = $plan();
$t('Heavy at 1:00: the 6:13 jobs planned, staging\'s nightly pass not yet', in_array('guest_tick', $h1, true) && !in_array('staging_night_tick', $h1, true), $h1);
$t('Heavy at 1:10: none planned again (before: the same six every 10 minutes all night)', $h2 === [], $h2);
Dispatcher::$now = $az('2026-12-10 02:20') + 5; Dispatcher::tick($pdo, 'heavy');
$t('Heavy at 2:20: staging\'s nightly pass, at its own time', $plan() === ['staging_night_tick'], $plan());

// ---- the readiness check
$pdo->exec('DELETE FROM job_runs'); $pdo->exec("DELETE FROM job_setup WHERE job = '_dispatch_check'");
$base = time() + 60;   // runs after the check began (MySQL's NOW())
foreach ([2, 3, 2] as $i => $s) $runs->execute(['control_tick', $base + $i * 300, $base + $i * 300 + $s, 1, 'done']);
$runs->execute(['staging_carry_tick', $base, $base + 400, 1, 'Refresh: 900 rows']);   // Routine since #1200 (300 s kill)
$runs->execute(['mail_sync', $base, $base + 1, 0, 'Stopped: refused']);
$runs->execute(['mail_sync', $base + 300, $base + 302, 1, 'done']);
$runs->execute(['guide_live_tick', $base, $base + 61, 1, 'done']);
$runs->execute(['moments_tick', $base, $base + 9, 1, 'Paused: automation is paused']);
$pdo->prepare("INSERT INTO dispatch_runs (cls, mode, started_at, finished_at, ran, deferred, note) VALUES ('fast', 'measure', ?, ?, ?, '[]', '')")
    ->execute([$base, $base, json_encode([['job' => 'control_tick'], ['job' => 'mail_sync']])]);
$pdo->prepare("INSERT INTO dispatch_runs (cls, mode, started_at, finished_at, ran, deferred, note) VALUES ('fast', 'measure', ?, ?, ?, '[]', '')")
    ->execute([$base + 300, $base + 300, json_encode([['job' => 'control_tick']])]);
Dispatcher::$now = null;
$c = Dispatcher::check($pdo); $by = array_column($c['jobs'], null, 'job');
$t('every class job has a line', count($c['jobs']) === count(Dispatcher::CLASS_OF));
$t('control_tick: planned 2, cron 3, longest 3 s against 45 s: ready', $by['control_tick']['planned'] === 2 && $by['control_tick']['cron'] === 3 && $by['control_tick']['max'] === 3 && $by['control_tick']['verdict'] === 'ready', $by['control_tick']);
$t('staging_carry_tick: 400 s against Routine\'s 300 s (#1200): longer than its kill timer', $by['staging_carry_tick']['verdict'] === 'longer than its kill timer' && $by['staging_carry_tick']['kill'] === 300, $by['staging_carry_tick']);
$t('guide_live_tick: 61 s against Routine\'s 300 s: ready', $by['guide_live_tick']['verdict'] === 'ready', $by['guide_live_tick']);
$t('mail_sync: its failure counted', $by['mail_sync']['fails'] === 1 && $by['mail_sync']['cron'] === 2, $by['mail_sync']);
$t('a paused run is not a measure: moments_tick not measured', $by['moments_tick']['verdict'] === 'not measured' && $by['moments_tick']['cron'] === 1, $by['moments_tick']);
$t('a job never run: not measured, not ready', $by['staging_publish_tick']['verdict'] === 'not measured' && in_array('staging_publish_tick', json_decode($c['deferred'], true), true));
$t('the summary names the long one with its numbers', str_contains($c['note'], 'staging_carry_tick (400 s, kill 300 s)') && !$c['ready'], $c['note']);
$c2 = Dispatcher::check($pdo);
$t('one check row, brought up to date in place', (int) $pdo->query("SELECT COUNT(*) FROM dispatch_runs WHERE cls = 'check'")->fetchColumn() === 1 && $c2['id'] === $c['id']);
$t('the check row is not a class\'s last run', Dispatcher::status($pdo)['classes']['fast']['cls'] === 'fast');
Dispatcher::$now = $az('2026-12-10 09:00');
$line = Dispatcher::tick($pdo, 'routine');
$t('each Routine run brings the check up to date and says it', str_contains($line, 'Ready ') && (int) $pdo->query("SELECT finished_at FROM dispatch_runs WHERE cls = 'check'")->fetchColumn() === $az('2026-12-10 09:00'), $line);
$t('… still measuring: nothing run', $called === 0 && Dispatcher::mode($pdo) === 'measure');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
