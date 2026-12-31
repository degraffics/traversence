<?php
// Ticket #1200 (decisions/0183 §9, One scheduler call; Jason 2026-12-12): the one scheduler call on MariaDB. Dispatcher::callAll()
// runs Fast, then Routine, then Heavy in turn within one total budget and each class's lock; Lead scores (sales_tick, #13) is a
// Routine job due every hour at :17; check() names the jobs with no class; Scheduler::toDispatcher() / fromDispatcher() switch
// to the one call and back with a stand-in cPanel (the per-job lines removed with their presets saved, then put back as they
// were); sync's lines in run mode are only the one call; and a simulated 24 hours of calls misses no job's due run.
// Run: DB_HOST=localhost DB_DATABASE=tvtest DB_USERNAME=tv DB_PASSWORD=tv php r3.php <mirror>/sync-app
//   (the mirror's sync-app with the release's app/ laid over it; tables are made in the named, throwaway database)
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php r3.php <mirror>/sync-app', ['sync-app' => [$src, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($src . '/lib/Dispatcher.php')) { fwrite(STDERR, "usage: php r3.php <root>/sync-app\n"); exit(2); }
$app = sys_get_temp_dir() . '/disp3-' . getmypid() . '/app';
@mkdir($app, 0777, true); exec('cp -r ' . escapeshellarg($src . '/lib') . ' ' . escapeshellarg($src . '/scripts') . ' ' . escapeshellarg($app));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg(dirname($app))));
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Dispatcher.php';
$pdo = Database::connection();
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_SLASHES), 0, 600) : '') . "\n"; } };
foreach (['dispatch_locks', 'dispatch_state', 'dispatch_runs', 'job_runs', 'job_setup', 'control_alarms', 'control_gauge_tasks'] as $x) $pdo->exec("DROP TABLE IF EXISTS $x");
Dispatcher::ensure($pdo);
$az = fn (string $s) => (new DateTimeImmutable($s, new DateTimeZone('America/Phoenix')))->getTimestamp();
$reset = function () use ($pdo) { foreach (['dispatch_locks', 'dispatch_state', 'dispatch_runs', 'job_runs'] as $x) $pdo->exec("DELETE FROM $x"); };

// ---- Lead scores (#13) and the classes
$t('Lead scores (sales_tick) is a Routine job', (Dispatcher::CLASS_OF['sales_tick'] ?? '') === 'routine');
$t('… set up by itself (AUTO), with the one call', in_array('sales_tick', Scheduler::AUTO, true) && in_array('scheduler_call', Scheduler::AUTO, true) && Scheduler::JOBS['scheduler_call'][2] === 'minute');
$t('… due at 11:17, an hour after 10:17', Dispatcher::dueAt('sales_tick', $az('2026-12-14 10:17'), $az('2026-12-14 11:16')) === null
    && Dispatcher::dueAt('sales_tick', $az('2026-12-14 10:17'), $az('2026-12-14 11:17')) === $az('2026-12-14 11:17'));
$t('staging\'s refresh, carried on, runs under Routine\'s 300 s kill timer (147 s on average against Fast\'s 45 s)', Dispatcher::CLASS_OF['staging_carry_tick'] === 'routine');
$un = Dispatcher::unclassed();
$t('the jobs with no class are named, never the scheduler\'s own or the retired', in_array('ai_worker', $un, true) && !array_intersect($un, array_merge(Dispatcher::SELF, Scheduler::RETIRED, array_keys(Dispatcher::CLASS_OF))), $un);
$c = Dispatcher::check($pdo);
$t('… and check() flags them: counted in its note, named in its result', str_contains($c['note'], count($un) . ' with no class keep their own line') && $c['unclassed'] === $un, $c['note']);

// ---- the one call: Fast, then Routine, then Heavy, in turn
Dispatcher::setMode($pdo, 'run');
$order = [];
Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = [$job, Dispatcher::CLASS_OF[$job], $kill]; return ['ok', '']; };
Dispatcher::$now = $az('2026-12-14 01:00');
$line = Dispatcher::callAll($pdo);
$rank = ['fast' => 0, 'routine' => 1, 'heavy' => 2]; $ranks = array_map(fn ($o) => $rank[$o[1]], $order);
$sorted = $ranks; sort($sorted);
$t('at 1:00 am every class runs, in turn: Fast, then Routine, then Heavy', $ranks === $sorted && count(array_unique($ranks)) === 3, array_column($order, 1));
$t('… each due job once (never run: all are due but staging\'s nightly pass, which keeps its 2:13 am)', count($order) === count(Dispatcher::CLASS_OF) - 1 && !in_array('staging_night_tick', array_column($order, 0), true) && count(array_unique(array_column($order, 0))) === count($order), count($order));
$t('… the call\'s line names each class', str_contains($line, 'Fast (run)') && str_contains($line, 'Routine (run)') && str_contains($line, 'Heavy (run)'), $line);
$t('… one dispatch_runs row per class', (int) $pdo->query("SELECT COUNT(DISTINCT cls) FROM dispatch_runs WHERE cls IN ('fast','routine','heavy')")->fetchColumn() === 3);

// one total budget: each job takes 20 s; Fast fills the 55 s, Routine still starts its first under its full kill timer
$reset(); $order = []; $start = $az('2026-12-14 10:00'); Dispatcher::$now = $start;
Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = [$job, Dispatcher::CLASS_OF[$job], $kill]; Dispatcher::$now += 20; return ['ok', '']; };
$line = Dispatcher::callAll($pdo);
$byCls = array_count_values(array_column($order, 1));
$t('one total budget: Fast runs within it, Routine starts just its first, Heavy waits for the night', ($byCls['fast'] ?? 0) === 3 && ($byCls['routine'] ?? 0) === 1 && !isset($byCls['heavy']), $byCls);
$first = array_values(array_filter($order, fn ($o) => $o[1] === 'routine'))[0] ?? null;
$t('… Routine\'s first job keeps its class\'s full kill timer (300 s), not what is left of the budget', $first && $first[2] === 300, $first);
$t('… the rest wait for the next call (deferred, counted)', (int) $pdo->query("SELECT COUNT(*) FROM dispatch_state WHERE deferred > 0")->fetchColumn() > 0 && str_contains($line, 'to the next run'), $line);
$life = (int) $pdo->query("SELECT MAX(expires_at - taken_at) FROM dispatch_locks")->fetchColumn();
$t('… and no lock is left behind', (int) $pdo->query('SELECT COUNT(*) FROM dispatch_locks')->fetchColumn() === 0);

// the per-class locks: a Routine run still going makes this call's Routine stand down, Fast still runs
$reset(); $order = []; Dispatcher::$now = $az('2026-12-14 10:30');
Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = [$job, Dispatcher::CLASS_OF[$job], $kill]; return ['ok', '']; };
Dispatcher::lock($pdo, 'routine', 'other.1', 600);
$line = Dispatcher::callAll($pdo);
$t('a Routine run that still holds its lock: this call\'s Routine stands down, Fast runs', str_contains($line, 'Routine: the last run still holds its lock') && !in_array('routine', array_column($order, 1), true) && in_array('fast', array_column($order, 1), true), $line);
$pdo->exec('DELETE FROM dispatch_locks');

// a job a person removed on Scheduled tasks stays off
$reset(); $order = []; $pdo->exec("REPLACE INTO job_setup (job, state, at) VALUES ('mail_sync', 'removed', NOW())");
Dispatcher::callAll($pdo);
$t('a job removed on Scheduled tasks is not run by the one call', !in_array('mail_sync', array_column($order, 0), true) && in_array('control_tick', array_column($order, 0), true));
$pdo->exec("DELETE FROM job_setup WHERE job = 'mail_sync'");

// check() every 15 minutes, not every minute
$pdo->exec("DELETE FROM dispatch_runs WHERE cls = 'check'"); $reset();
Dispatcher::$now = $az('2026-12-14 11:00'); Dispatcher::callAll($pdo);
$c1 = (int) $pdo->query("SELECT finished_at FROM dispatch_runs WHERE cls = 'check'")->fetchColumn();
Dispatcher::$now = $az('2026-12-14 11:01'); Dispatcher::callAll($pdo);
$c2 = (int) $pdo->query("SELECT finished_at FROM dispatch_runs WHERE cls = 'check'")->fetchColumn();
Dispatcher::$now = $az('2026-12-14 11:15'); Dispatcher::callAll($pdo);
$c3 = (int) $pdo->query("SELECT finished_at FROM dispatch_runs WHERE cls = 'check'")->fetchColumn();
$t('the readiness check is brought up to date every 15 minutes by the one call, not every minute', $c1 === $az('2026-12-14 11:00') && $c2 === $c1 && $c3 === $az('2026-12-14 11:15'), [$c1, $c2, $c3]);

// ---- 24 hours of calls, one a minute: no job misses a due run
$reset(); $starts = [];
Dispatcher::$runner = function ($job, $kill) use (&$starts) { $starts[$job][] = Dispatcher::$now; return ['ok', '']; };
$t0 = $az('2026-12-15 00:00');
for ($m = 0; $m < 1440; $m++) { Dispatcher::$now = $t0 + $m * 60; Dispatcher::callAll($pdo); }
$miss = [];
foreach (Dispatcher::CLASS_OF as $job => $cls) {
    $want = 1;   // never run before: due at the first call
    if ($cls === 'heavy') $want = 1;   // once in the night window
    else { $c = Dispatcher::cronOf($job); for ($x = $t0 + 60; $x < $t0 + 1440 * 60; $x += 60) if (Dispatcher::cronMatch($c, $x)) $want++; }
    $got = count($starts[$job] ?? []);
    if ($got !== $want) $miss[$job] = [$got, $want];
}
$t('24 simulated hours: every job ran at each of its due moments, none missed or doubled', !$miss, $miss);
$sales = array_slice($starts['sales_tick'] ?? [], 1);
$t('… Lead scores every hour at :17 (24 runs after its first)', count($sales) === 24 && !array_filter($sales, fn ($x) => (int) gmdate('i', $x) !== 17), array_map(fn ($x) => gmdate('H:i', $x), $sales));
$heavyAt = $starts['guest_tick'][0] ?? 0;
$t('… the heavy jobs once, inside the night window', Dispatcher::windowOpen($heavyAt) !== null, gmdate('c', $heavyAt));

// ---- the switch and its Undo, with a stand-in cPanel
Dispatcher::$now = null; Dispatcher::$runner = null; $reset(); Dispatcher::setMode($pdo, 'measure');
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
Scheduler::$cpanel = $cp;
$add = function (string $job, string $preset, string $cmd = '') use (&$cron) { $p = Scheduler::PRESETS[$preset]; $cron[] = ['minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5], 'command' => $cmd ?: Scheduler::command($job)]; };
foreach (Scheduler::AUTO as $j) if ($j !== 'scheduler_call') $add($j, $j === 'team_tick' ? '10min' : Scheduler::JOBS[$j][2]);   // team_tick: a person's own pace
$add('ai_worker', 'minute');
$add('control_tick', '5min', '/usr/local/bin/php /home/u/staging.trvgo.us/app/scripts/control_tick.php >/dev/null 2>&1');
$add('x', 'daily', '/usr/local/bin/php /home/u/other-site/backup.php');
$before = $cron;
$norm0 = function (array $ls) { $o = array_map(fn ($l) => implode(' ', [$l['minute'], $l['hour'], $l['day'], $l['month'], $l['weekday'], $l['command']]), $ls); sort($o); return $o; };
$t('measuring: sync adds no one-call line, and nothing else is missing', Scheduler::syncLines($pdo) === [] && !Scheduler::lineFor(Scheduler::cronLines(), 'scheduler_call'));
$refused = '';
try { Scheduler::toDispatcher($pdo); } catch (Throwable $e) { $refused = $e->getMessage(); }
$t('the switch is refused while no job is ready (no runs measured)', str_contains($refused, 'No job is ready') && count($cron) === count($before) && Dispatcher::mode($pdo) === 'measure', $refused);
$t('… and the hourly switch-on does nothing yet', Scheduler::autoSwitch($pdo) === '' && Dispatcher::mode($pdo) === 'measure' && count($cron) === count($before));
$ins = $pdo->prepare('INSERT INTO job_runs (job, started_at, finished_at, ok, note) VALUES (?, NOW(), NOW() + INTERVAL 2 SECOND, 1, ?)');
foreach (Dispatcher::CLASS_OF as $j => $c) if ($j !== 'mail_keep') $ins->execute([$j, 'done']);
$pdo->exec("INSERT INTO job_runs (job, started_at, finished_at, ok, note) VALUES ('staging_carry_tick', NOW(), NOW() + INTERVAL 400 SECOND, 1, 'long')");

// #1200 r2 (verify: the switch was still off on live): it comes on by itself, a job not ready kept on its own line
$did = Scheduler::autoSwitch($pdo);
$own = Scheduler::ownLine($pdo);
$t('r2: the hourly sync switches the one call on by itself once jobs read ready', str_starts_with($did, 'switched:') && Dispatcher::mode($pdo) === 'run' && Scheduler::lineFor(Scheduler::cronLines(), 'scheduler_call') !== null, $did);
$t('r2: … a job not measured (mail_keep) and one longer than its kill timer (staging_carry_tick, 400 s) keep their own line', array_keys($own) === ['mail_keep', 'staging_carry_tick'] || (count($own) === 2 && isset($own['mail_keep'], $own['staging_carry_tick'])), $own);
$t('r2: … their lines stay, every other job\'s line is gone', Scheduler::lineFor(Scheduler::cronLines(), 'mail_keep') !== null && Scheduler::lineFor(Scheduler::cronLines(), 'staging_carry_tick') !== null
    && Scheduler::lineFor(Scheduler::cronLines(), 'sales_tick') === null && Scheduler::lineFor(Scheduler::cronLines(), 'control_tick') === null);
$t('r2: … sync puts back no line and takes none of theirs', Scheduler::syncLines($pdo) === [] && Scheduler::lineFor(Scheduler::cronLines(), 'mail_keep') !== null);
$order = []; Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = $job; return ['ok', '']; };
$pdo->exec('DELETE FROM dispatch_state'); Dispatcher::$now = $az(date('Y-m-d', time() + 2 * 86400) . ' 01:00'); Dispatcher::callAll($pdo);
$t('r2: … the one call never runs a job kept on its own line (no double run), runs the rest', !in_array('mail_keep', $order, true) && !in_array('staging_carry_tick', $order, true) && in_array('sales_tick', $order, true) && in_array('guest_tick', $order, true), $order);
Dispatcher::$now = null; Dispatcher::$runner = null;
$pdo->exec("DELETE FROM job_runs WHERE job = 'staging_carry_tick' AND note = 'long'"); $ins->execute(['mail_keep', 'done']);
$did = Scheduler::autoSwitch($pdo);
$t('r2: once they read ready, the next hourly pass moves them over: their lines removed, saved for Undo', str_starts_with($did, 'moved:') && Scheduler::ownLine($pdo) === []
    && Scheduler::lineFor(Scheduler::cronLines(), 'mail_keep') === null && (int) $pdo->query("SELECT COUNT(*) FROM job_setup WHERE job IN ('_cron:mail_keep', '_cron:staging_carry_tick')")->fetchColumn() === 2, $did);
$back0 = Scheduler::fromDispatcher($pdo);
$t('r2: Undo puts every line back, theirs too', $norm0($cron) === $norm0($before) && Dispatcher::mode($pdo) === 'measure', array_values(array_diff($norm0($before), $norm0($cron))));
$t('r2: … and a person\'s Undo stands: the hourly pass doesn\'t switch it on again', Scheduler::autoSwitch($pdo) === '' && Dispatcher::mode($pdo) === 'measure');
$t('r2: sync() calls the switch-on hourly', str_contains((string) file_get_contents($app . '/lib/Scheduler.php'), 'self::autoSwitch($pdo)'));
$gone = Scheduler::toDispatcher($pdo);
$left = array_map(fn ($l) => $l['command'], Scheduler::cronLines());
$per = array_filter(array_keys(Scheduler::JOBS), fn ($j) => Scheduler::byOneCall($j) && Scheduler::lineFor(Scheduler::cronLines(), $j));
$t('switched: running, one scheduler_call line every minute', Dispatcher::mode($pdo) === 'run' && ($l1 = Scheduler::lineFor(Scheduler::cronLines(), 'scheduler_call')) && Scheduler::presetOf($l1) === 'minute');
$t('… every per-job line it runs removed (the three class lines too)', !$per && count($gone) === count(Dispatcher::CLASS_OF) + 3, [count($gone), $per]);
$t('… the jobs with no class, staging\'s copies and other sites\' lines left as they were', Scheduler::lineFor(Scheduler::cronLines(), 'ai_worker') !== null
    && Scheduler::lineFor(Scheduler::cronLines(), 'control_tick', true) !== null && in_array('/usr/local/bin/php /home/u/other-site/backup.php', $left, true) && count($left) === 4, $left);
$saved = $pdo->query("SELECT job, state FROM job_setup WHERE job LIKE '\\_cron:%'")->fetchAll(PDO::FETCH_KEY_PAIR);
$t('… each removed line\'s preset saved for Undo (a person\'s 10 minutes on team_tick kept)', count($saved) === count($gone) && $saved['_cron:team_tick'] === '10min' && $saved['_cron:sales_tick'] === 'hourly', $saved);
$t('run mode: sync adds no per-job line back', Scheduler::syncLines($pdo) === [] && count(Scheduler::cronLines()) === 4);
$l1 = Scheduler::lineFor(Scheduler::cronLines(), 'scheduler_call'); $cp('remove_line', ['line' => $l1['line'], 'linekey' => $l1['linekey']]);
$t('… and puts the one call back when its line went missing', Scheduler::syncLines($pdo) === ['scheduler_call'] && Scheduler::lineFor(Scheduler::cronLines(), 'scheduler_call') !== null);
$back = Scheduler::fromDispatcher($pdo);
$norm = function (array $ls) { $o = array_map(fn ($l) => implode(' ', [$l['minute'], $l['hour'], $l['day'], $l['month'], $l['weekday'], $l['command']]), $ls); sort($o); return $o; };
$t('Undo: measuring again, every line back at its own time, the one call removed', Dispatcher::mode($pdo) === 'measure' && $norm($cron) === $norm($before) && count($back) === count($gone), array_values(array_diff($norm($before), $norm($cron))));
$t('… the saved records cleared', (int) $pdo->query("SELECT COUNT(*) FROM job_setup WHERE job LIKE '\\_cron:%'")->fetchColumn() === 0);
$t('… and sync adds nothing after it', Scheduler::syncLines($pdo) === [] && $norm($cron) === $norm($before));
$gone2 = Scheduler::toDispatcher($pdo); $back2 = Scheduler::fromDispatcher($pdo);
$t('a second round trip ends where it started', count($gone2) === count($gone) && $norm($cron) === $norm($before));
Scheduler::$cpanel = null;

// ---- the script
$s = (string) file_get_contents($app . '/scripts/scheduler_call.php');
$t('app/scripts/scheduler_call.php records its run and makes the one call', str_contains($s, "Scheduler::run('scheduler_call')") && str_contains($s, 'Dispatcher::callAll(') && str_contains($s, "PHP_SAPI !== 'cli'"));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
