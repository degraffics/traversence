<?php
// Ticket #1200's rework (the CEO's plan change, move 10459; decisions/0183 §9): the release switches to the one scheduler call.
// Its migration sets the dispatcher running (job_setup '_dispatch' = 'run', safe twice, clears the hourly sync mark); in run mode
// Scheduler::sync() hands each ready job's line to the one call (Scheduler::handOver: the scheduler_call line placed, each preset
// saved before its line goes), keeps a job the readiness check doesn't read ready on its own line until it is, and the dispatcher
// runs only the handed jobs, so none runs twice; fromDispatcher() is its Undo. A stand-in cPanel holds the lines.
// Run: DB_HOST=localhost DB_DATABASE=tvtest DB_USERNAME=tv DB_PASSWORD=tv php r4.php <root>/sync-app <the migration .sql>
//   (the mirror's sync-app with the release's app/ laid over it; tables are made in the named, throwaway database)
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/'); $mig = (string) ($argv[2] ?? '');
if (!is_file($src . '/lib/Dispatcher.php') || !is_file($mig)) { fwrite(STDERR, "usage: php r4.php <root>/sync-app <migration.sql>\n"); exit(2); }
$app = sys_get_temp_dir() . '/disp4-' . getmypid() . '/app';
@mkdir($app, 0777, true); exec('cp -r ' . escapeshellarg($src . '/lib') . ' ' . escapeshellarg($src . '/scripts') . ' ' . escapeshellarg($src . '/admin') . ' ' . escapeshellarg($app));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg(dirname($app))));
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Dispatcher.php'; require_once $app . '/lib/DbUpdates.php'; require_once $app . '/admin/DataMove.php';
$pdo = Database::connection();
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_SLASHES), 0, 600) : '') . "\n"; } };
foreach (['dispatch_locks', 'dispatch_state', 'dispatch_runs', 'job_runs', 'job_setup', 'control_alarms', 'control_gauge_tasks', 'control_log'] as $x) $pdo->exec("DROP TABLE IF EXISTS $x");
Dispatcher::ensure($pdo);

// ---- the migration
$sql = (string) file_get_contents($mig);
$moved = []; foreach (DataMove::GROUPS as [, $tables]) $moved = array_merge($moved, $tables);
$t('the migration\'s table (job_setup) is in the main database: DataMove::GROUPS moves none it names (R34)', !in_array('job_setup', $moved, true) && preg_match_all('/\b(?:INTO|FROM|TABLE IF NOT EXISTS)\s+`?(\w+)/i', $sql, $m) && array_unique($m[1]) === ['job_setup'], $m[1] ?? null);
$t('… no DELIMITER, no procedure, says its data_reason and its Undo', !preg_match('/DELIMITER|PROCEDURE/i', $sql) && str_contains($sql, 'data_reason:') && str_contains($sql, 'Undo:'));
$pdo->exec("REPLACE INTO job_setup (job, state, at) VALUES ('_sync', 'ran', NOW()), ('_dispatch', 'measure', NOW())");
$run = function () use ($pdo, $sql) { foreach (DbUpdates::statements($sql) as $q) { $st = $pdo->query($q); if ($st) $st->closeCursor(); } };
$run();
$t('the migration sets the dispatcher running and clears the hourly sync mark (the next job\'s start syncs)', Dispatcher::mode($pdo) === 'run' && Scheduler::oneCall($pdo) && (int) $pdo->query("SELECT COUNT(*) FROM job_setup WHERE job = '_sync'")->fetchColumn() === 0);
$run();
$t('… safe twice', Dispatcher::mode($pdo) === 'run' && (int) $pdo->query("SELECT COUNT(*) FROM job_setup WHERE job = '_dispatch'")->fetchColumn() === 1);

// ---- before the hand-over: run mode runs nothing that still has its line
$order = [];
Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = $job; return ['ok', '']; };
$az = fn (string $s) => (new DateTimeImmutable($s, new DateTimeZone('America/Phoenix')))->getTimestamp();
Dispatcher::$now = $az('2026-12-14 10:00');
Dispatcher::callAll($pdo);
$t('run mode before the hand-over: the one call runs no job still on its own line (none runs twice)', $order === [], $order);

// ---- a stand-in cPanel with live's lines
$cron = [];
$cp = function (string $fn, array $a) use (&$cron) {
    if ($fn === 'listcron') { $o = []; foreach (array_values($cron) as $i => $l) $o[] = $l + ['line' => $i + 1, 'linekey' => md5($l['command'])]; $o[] = ['count' => count($o)]; return $o; }
    if ($fn === 'add_line') { $cron[] = ['minute' => $a['minute'], 'hour' => $a['hour'], 'day' => $a['day'], 'month' => $a['month'], 'weekday' => $a['weekday'], 'command' => $a['command']]; return []; }
    $cron = array_values($cron);
    foreach ($cron as $i => $l) if (md5($l['command']) === $a['linekey'] && $i + 1 === (int) $a['line']) {
        if ($fn === 'remove_line') { array_splice($cron, $i, 1); return []; }
        if ($fn === 'edit_line') { $cron[$i] = ['minute' => $a['minute'], 'hour' => $a['hour'], 'day' => $a['day'], 'month' => $a['month'], 'weekday' => $a['weekday'], 'command' => $a['command']]; return []; }
    }
    throw new RuntimeException("stub cPanel: no line $fn " . json_encode($a));
};
$add = function (string $job, string $preset, string $cmd = '') use (&$cron) { $p = Scheduler::PRESETS[$preset]; $cron[] = ['minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5], 'command' => $cmd ?: Scheduler::command($job)]; };
foreach (Scheduler::AUTO as $j) if ($j !== 'scheduler_call') $add($j, $j === 'team_tick' ? '10min' : Scheduler::JOBS[$j][2]);   // team_tick: a person's own pace
$pdo->exec("REPLACE INTO job_setup (job, state, at) VALUES ('team_tick', 'changed', NOW())");   // (a person's Change stands: keepPace leaves it)
$add('ai_worker', 'minute');
$add('control_tick', '5min', '/usr/local/bin/php /home/u/staging.trvgo.us/app/scripts/control_tick.php >/dev/null 2>&1');
$add('x', 'daily', '/usr/local/bin/php /home/u/other-site/backup.php');
$before = $cron;
$norm = function (array $ls) { $o = array_map(fn ($l) => implode(' ', [$l['minute'], $l['hour'], $l['day'], $l['month'], $l['weekday'], $l['command']]), $ls); sort($o); return $o; };

// staging (decisions/0165): no cPanel key there, so its sync stops before the lines and nothing is touched
$pdo->exec("DELETE FROM job_setup WHERE job = '_sync'");
Scheduler::$cpanel = null; $stg = Scheduler::sync($pdo, true);
$t('with no cPanel (staging), sync hands nothing over and touches no line', $stg === [] && Scheduler::handed($pdo) === [] && $norm($cron) === $norm($before));
Scheduler::$cpanel = $cp;

// measured runs: every classed job ready but two; one runs past its kill timer, one never ran
$ins = $pdo->prepare('INSERT INTO job_runs (job, started_at, finished_at, ok, note) VALUES (?, NOW(), NOW() + INTERVAL ? SECOND, 1, ?)');
foreach (Dispatcher::CLASS_OF as $j => $c) if (!in_array($j, ['guide_finds_tick', 'mail_keep'], true)) $ins->execute([$j, 2, 'done']);
$ins->execute(['guide_finds_tick', 400, 'long']);   // Routine's kill timer is 300 s
$pdo->exec("DELETE FROM job_setup WHERE job = '_sync'");
Scheduler::sync($pdo, true);
$lines = Scheduler::cronLines(); $handed = Scheduler::handed($pdo);
$l1 = Scheduler::lineFor($lines, 'scheduler_call');
$t('sync in run mode places the one scheduler call\'s line, every minute', $l1 !== null && Scheduler::presetOf($l1) === 'minute');
$ready = array_values(array_diff(array_keys(Dispatcher::CLASS_OF), ['guide_finds_tick', 'mail_keep']));
$t('… hands every ready job\'s line to it, and the three class lines', !array_diff(array_merge($ready, ['dispatch_fast', 'dispatch_routine', 'dispatch_heavy']), array_keys($handed)) && count($handed) === count($ready) + 3, count($handed));
$t('… their lines removed', !array_filter(array_keys($handed), fn ($j) => Scheduler::lineFor($lines, $j) !== null));
$t('… each preset saved first, for Undo (a person\'s 10 minutes on team_tick kept)', $handed['team_tick'] === '10min' && $handed['sales_tick'] === 'hourly' && $handed['control_tick'] === Scheduler::JOBS['control_tick'][2], [$handed['team_tick'] ?? null, $handed['sales_tick'] ?? null]);
$t('… a job longer than its kill timer, and one not measured, keep their own lines', Scheduler::lineFor($lines, 'guide_finds_tick') !== null && Scheduler::lineFor($lines, 'mail_keep') !== null && !isset($handed['guide_finds_tick']) && !isset($handed['mail_keep']));
$t('… the jobs with no class, staging\'s copies and other sites\' lines as they were', Scheduler::lineFor($lines, 'ai_worker') !== null && Scheduler::lineFor($lines, 'control_tick', true) !== null
    && in_array('/usr/local/bin/php /home/u/other-site/backup.php', array_column($lines, 'command'), true));
$t('… and the logbook says what was handed and what was kept', (bool) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE '%one scheduler call took over%guide_finds_tick (longer than its kill timer)%mail_keep (not measured)%'")->fetchColumn());

// the one call runs the handed jobs, never a kept one
$order = []; $pdo->exec('DELETE FROM dispatch_state'); $pdo->exec('DELETE FROM dispatch_locks');
Dispatcher::$now = $az('2026-12-15 01:30');
Dispatcher::callAll($pdo, 100000);
$t('the one call runs the handed jobs', in_array('sales_tick', $order, true) && in_array('control_tick', $order, true) && in_array('guest_tick', $order, true), count($order));
$t('… never one kept on its own line', !in_array('guide_finds_tick', $order, true) && !in_array('mail_keep', $order, true));

// sync again: a handed job's line is never put back, even with its own mark gone
$pdo->exec("DELETE FROM job_setup WHERE job = 'sales_tick'");
$added = Scheduler::syncLines($pdo);
$t('run mode: sync never puts back a handed job\'s line', $added === [] && Scheduler::lineFor(Scheduler::cronLines(), 'sales_tick') === null, $added);

// once ready, a kept job is handed on the next sync
$ins->execute(['mail_keep', 30, 'done']); $pdo->exec("DELETE FROM job_runs WHERE job = 'guide_finds_tick'"); $ins->execute(['guide_finds_tick', 20, 'done']);
[$gone2, $kept2] = Scheduler::handOver($pdo);
$t('a kept job, ready now, is handed on the next sync', $gone2 === ['guide_finds_tick', 'mail_keep'] && $kept2 === [] && Scheduler::lineFor(Scheduler::cronLines(), 'mail_keep') === null, [$gone2, $kept2]);
[$gone3] = Scheduler::handOver($pdo);
$t('… and a sync after that changes nothing', $gone3 === [] && count(Scheduler::cronLines()) === 4, count(Scheduler::cronLines()));

// Undo
$back = Scheduler::fromDispatcher($pdo);
$t('Undo (fromDispatcher): measuring again, every line back at its own time, the one call removed', Dispatcher::mode($pdo) === 'measure' && $norm($cron) === $norm($before), array_values(array_diff($norm($before), $norm($cron))));
$t('… the hand-over records cleared, and sync in measure mode adds nothing', Scheduler::handed($pdo) === [] && Scheduler::syncLines($pdo) === [] && $norm($cron) === $norm($before));

// the code says it where it is
$s = (string) file_get_contents($app . '/lib/Scheduler.php');
$t('sync() hands over in run mode, before its lines', (bool) preg_match('/if \(self::oneCall\(\$pdo\)\) \{ try \{ self::handOver\(\$pdo\);.*\n\s*return self::syncLines\(\$pdo\);/', $s));
Scheduler::$cpanel = null; Dispatcher::$runner = null; Dispatcher::$now = null;

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
