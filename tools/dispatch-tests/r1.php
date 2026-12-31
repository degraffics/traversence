<?php
// Ticket #608 release 1: the scheduler's dispatcher (app/lib/Dispatcher.php) on MariaDB. The schedule (cron fields, a job's
// due moment, the night window), the order (woken first, fastest first, ageing), the expiring lock, a measuring run (plans and
// records, runs nothing), a running run with a stand-in runner (the budget, two failures setting a job aside with back-off, one
// alarm and one ticket, a good run clearing it), a crash recorded against its job, and the real child process (ok, a crash, a
// kill at its timer).
// Run: DB_HOST=localhost DB_DATABASE=tvtest DB_USERNAME=tv DB_PASSWORD=tv php r1.php <mirror>/sync-app
//   (the mirror's sync-app with the release's app/ laid over it; tables are made in the named, throwaway database)
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php r1.php <mirror>/sync-app', ['sync-app' => [$src, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($src . '/lib/Dispatcher.php')) { fwrite(STDERR, "usage: php r1.php <root>/sync-app\n"); exit(2); }
$app = sys_get_temp_dir() . '/disp-' . getmypid() . '/app';
@mkdir($app, 0777, true); exec('cp -r ' . escapeshellarg($src . '/lib') . ' ' . escapeshellarg($src . '/scripts') . ' ' . escapeshellarg($app));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg(dirname($app))));
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Dispatcher.php';
$pdo = Database::connection();
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_SLASHES), 0, 500) : '') . "\n"; } };
foreach (['dispatch_locks', 'dispatch_state', 'dispatch_runs', 'job_runs', 'job_setup', 'control_alarms', 'control_gauge_tasks'] as $x) $pdo->exec("DROP TABLE IF EXISTS $x");
Dispatcher::ensure($pdo);
$az = fn (string $s) => (new DateTimeImmutable($s, new DateTimeZone('America/Phoenix')))->getTimestamp();

// ---- the schedule
$t('*/5 matches :05 and not :07', Dispatcher::fieldMatch('*/5', 5) && !Dispatcher::fieldMatch('*/5', 7));
$t('1-4 and lists', Dispatcher::fieldMatch('1-4', 4) && !Dispatcher::fieldMatch('1-4', 5) && Dispatcher::fieldMatch('2,17', 17));
$t('weekday 0 or 7 is Sunday', Dispatcher::cronMatch(['13', '3', '*', '*', '7'], $az('2026-12-13 03:13')));
$t('daily 6:13 am Arizona', Dispatcher::cronMatch(['13', '6', '*', '*', '*'], $az('2026-12-09 06:13')) && !Dispatcher::cronMatch(['13', '6', '*', '*', '*'], $az('2026-12-09 07:13')));
$now = $az('2026-12-09 10:07');
$t('a 5-minute job last at 10:00 is due at 10:05', Dispatcher::dueAt('control_tick', $az('2026-12-09 10:00'), $now) === $az('2026-12-09 10:05'));
$t('… and not after starting at 10:05', Dispatcher::dueAt('control_tick', $az('2026-12-09 10:05'), $now) === null);
$t('hourly (:17) last at 9:17 is not due at 10:07', Dispatcher::dueAt('work_orders_tick', $az('2026-12-09 09:17'), $now) === null);
$t('hourly due at 10:17 by 10:30', Dispatcher::dueAt('work_orders_tick', $az('2026-12-09 09:17'), $az('2026-12-09 10:30')) === $az('2026-12-09 10:17'));
$t('never run: due for 8 days', Dispatcher::dueAt('control_tick', 0, $now) === $now - 8 * 86400);
$t('the night window: closed at 10:07', Dispatcher::windowOpen($now) === null);
$t('… open at 2:40, from 1:00', Dispatcher::windowOpen($az('2026-12-10 02:40')) === $az('2026-12-10 01:00'));
$t('a heavy job ran last night is due tonight once', Dispatcher::dueAt('guest_tick', $az('2026-12-09 01:10'), $az('2026-12-10 01:05')) === $az('2026-12-10 01:00')
    && Dispatcher::dueAt('guest_tick', $az('2026-12-10 01:05'), $az('2026-12-10 01:15')) === null);
$t('every automatic job has a class', count(array_diff(array_diff(Scheduler::AUTO, Dispatcher::SELF), array_keys(Dispatcher::CLASS_OF))) === 0);
$t('every class job is one of the Scheduler\'s', count(array_diff(array_keys(Dispatcher::CLASS_OF), array_keys(Scheduler::JOBS))) === 0);
$t('the dispatchers\' own lines through the Scheduler (cPanel, R35)', in_array('dispatch_fast', Scheduler::AUTO, true) && Scheduler::JOBS['dispatch_heavy'][2] === 'window' && isset(Scheduler::PRESETS['window']));

// ---- the order
$o = Dispatcher::order(['a' => ['avg' => 9, 'due' => $now, 'woken' => null], 'b' => ['avg' => 1, 'due' => $now, 'woken' => null], 'c' => ['avg' => 30, 'due' => $now, 'woken' => $now - 5]], $now);
$t('woken first, then fastest', $o === ['c', 'b', 'a'], $o);
$o = Dispatcher::order(['slow' => ['avg' => 20, 'due' => $now - 3600, 'woken' => null], 'quick' => ['avg' => 1, 'due' => $now, 'woken' => null]], $now);
$t('ageing: a slow job an hour overdue goes ahead', $o === ['slow', 'quick'], $o);

// ---- the lock
Dispatcher::$now = $now;
$t('a lock is taken', Dispatcher::lock($pdo, 'fast', 'A', 90));
$t('a second run stands down', !Dispatcher::lock($pdo, 'fast', 'B', 90));
Dispatcher::$now = $now + 91;
$t('an expired lock is taken over', Dispatcher::lock($pdo, 'fast', 'B', 90));
Dispatcher::unlock($pdo, 'fast', 'A');
$t('only its holder unlocks it', (string) $pdo->query("SELECT holder FROM dispatch_locks WHERE cls = 'fast'")->fetchColumn() === 'B');
Dispatcher::unlock($pdo, 'fast', 'B');
$t('… and the holder does', (int) $pdo->query('SELECT COUNT(*) FROM dispatch_locks')->fetchColumn() === 0);

// ---- a measuring run: every fast job last ran at 10:00 (control_tick at 10:05), averages from job_runs
Dispatcher::$now = $now;
$runs = $pdo->prepare('INSERT INTO job_runs (job, started_at, finished_at, ok, note) VALUES (?, FROM_UNIXTIME(?), FROM_UNIXTIME(?), 1, ?)');
foreach (Dispatcher::CLASS_OF as $j => $c) if ($c === 'fast') $runs->execute([$j, $az('2026-12-09 10:00'), $az('2026-12-09 10:00') + ($j === 'team_tick' ? 40 : 2), 'done']);
$runs->execute(['control_tick', $az('2026-12-09 10:05'), $az('2026-12-09 10:05') + 1, 'done']);
$called = 0; Dispatcher::$runner = function ($job, $kill) use (&$called) { $called++; return ['ok', '']; };
$line = Dispatcher::tick($pdo, 'fast');
$r = $pdo->query("SELECT * FROM dispatch_runs ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$plan = array_column(json_decode((string) $r['ran'], true), 'job');
$t('measuring by default: nothing run', $called === 0 && $r['mode'] === 'measure', $line);
$t('… the plan recorded: the minute jobs due, control_tick not (it ran at 10:05)', in_array('batch_tick', $plan, true) && !in_array('control_tick', $plan, true), $plan);
$t('… team_tick (40 s) last of the fast ones', end($plan) === 'team_tick', $plan);
$t('… its lock let go', (int) $pdo->query('SELECT COUNT(*) FROM dispatch_locks')->fetchColumn() === 0);

// ---- running: the budget, two failures set aside, one alarm, one ticket, a good run clears
Dispatcher::setMode($pdo, 'run');
$pdo->exec('UPDATE dispatch_state SET last_start = 0');   // #744: the measuring plan above counts as their start; these runs start from the cron records alone
$order = []; Dispatcher::$runner = function ($job, $kill) use (&$order, $now) { $order[] = $job; Dispatcher::$now = $now + ($job === 'team_tick' ? 40 : 3) * count($order); return $job === 'mail_sync' ? ['crash', 'its process ended with code 255'] : ['ok', '']; };
Dispatcher::tick($pdo, 'fast');
$st = $pdo->query("SELECT * FROM dispatch_state WHERE job = 'mail_sync'")->fetch(PDO::FETCH_ASSOC);
$t('running: jobs started fastest first within the budget', count($order) >= 3 && !in_array('team_tick', $order, true), $order);
$t('… what didn\'t fit counted as deferred', (int) $pdo->query("SELECT deferred FROM dispatch_state WHERE job = 'team_tick'")->fetchColumn() === 1);
$t('… one failure: a strike, not set aside', in_array('mail_sync', $order, true) && (int) $st['strikes'] === 1 && (int) $st['aside_until'] === 0, $st);
Dispatcher::$now = $now + 600; $order = [];
Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = $job; return $job === 'mail_sync' ? ['overrun', 'ran past its 45 s limit'] : ['ok', '']; };
Dispatcher::tick($pdo, 'fast');
$st = $pdo->query("SELECT * FROM dispatch_state WHERE job = 'mail_sync'")->fetch(PDO::FETCH_ASSOC);
// #2035 r3f: the drain (Dispatcher::FIRST) takes Fast's first slot; the deferred one goes first after it
$t('the deferred one goes first next run (ageing), after the drain\'s own first slot', (array_values(array_diff($order, Dispatcher::FIRST))[0] ?? '') === 'team_tick' && (!in_array('queue_drain_tick', $order, true) || $order[0] === 'queue_drain_tick'), $order);
$t('a second in a row: set aside 10 minutes', (int) $st['strikes'] === 2 && (int) $st['aside_until'] === $now + 600 + 600 && (int) $st['backoff_min'] === 10, $st);
$al = $pdo->query("SELECT * FROM control_alarms WHERE akey = 'dispatch:mail_sync'")->fetchAll(PDO::FETCH_ASSOC);
$t('… one alarm', count($al) === 1, $al);
$tk = $pdo->query("SELECT id, what FROM control_gauge_tasks WHERE what LIKE 'Fix the scheduled job mail_sync%'")->fetchAll(PDO::FETCH_ASSOC);
$t('… one ticket, its id kept', count($tk) === 1 && (int) $st['ticket'] === (int) $tk[0]['id'], $tk);
Dispatcher::$now = $now + 700; $order = []; Dispatcher::tick($pdo, 'fast');
$t('set aside: not started while it waits', !in_array('mail_sync', $order, true), $order);
Dispatcher::$now = $now + 1300; $order = []; Dispatcher::tick($pdo, 'fast');
$st = $pdo->query("SELECT * FROM dispatch_state WHERE job = 'mail_sync'")->fetch(PDO::FETCH_ASSOC);
$t('its wait over, tried again; failing still: the wait doubles to 20 minutes', in_array('mail_sync', $order, true) && (int) $st['backoff_min'] === 20, $st);
$t('… still one alarm and one ticket', (int) $pdo->query("SELECT COUNT(*) FROM control_alarms WHERE akey = 'dispatch:mail_sync'")->fetchColumn() === 1
    && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE what LIKE 'Fix the scheduled job mail_sync%'")->fetchColumn() === 1);
Dispatcher::$now = $now + 2600; Dispatcher::$runner = fn ($job, $kill) => ['ok', '']; Dispatcher::tick($pdo, 'fast');
$st = $pdo->query("SELECT * FROM dispatch_state WHERE job = 'mail_sync'")->fetch(PDO::FETCH_ASSOC);
$a = $pdo->query("SELECT * FROM control_alarms WHERE akey = 'dispatch:mail_sync'")->fetch(PDO::FETCH_ASSOC);
$t('a good run clears its strikes and its alarm', (int) $st['strikes'] === 0 && (int) $st['aside_until'] === 0 && $a && $a['cleared_at'] !== null, [$st, $a]);

// ---- a woken job goes first; a crash is recorded against the job that was running
Dispatcher::wake($pdo, 'guide_ondemand_tick'); $order = [];
Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = $job; return ['ok', '']; };
Dispatcher::$now = $now + 2660; Dispatcher::tick($pdo, 'fast');
$t('woken (a routine job): first on the next Fast run', ($order[0] ?? '') === 'guide_ondemand_tick', $order);
$pdo->exec("UPDATE dispatch_state SET running_by = 'gone.1', running_since = " . ($now + 2700) . " WHERE job = 'batch_tick'");
Dispatcher::$now = $now + 2800; $line = Dispatcher::tick($pdo, 'fast');
$st = $pdo->query("SELECT * FROM dispatch_state WHERE job = 'batch_tick'")->fetch(PDO::FETCH_ASSOC);
$t('a run still holding its lock: its job is not called crashed', Dispatcher::lock($pdo, 'fast', 'live.1', 90) && !in_array('batch_tick', (function () use ($pdo) { $pdo->exec("UPDATE dispatch_state SET running_by = 'live.1' WHERE job = 'guest_tick'"); return Dispatcher::crashes($pdo, 'run'); })(), true));
$pdo->exec("UPDATE dispatch_state SET running_by = NULL WHERE job = 'guest_tick'"); Dispatcher::unlock($pdo, 'fast', 'live.1');
$pdo->exec("UPDATE dispatch_state SET running_by = 'gone.2', running_since = " . ($now + 2870) . " WHERE job = 'batch_tick'");
$two = Dispatcher::crashes($pdo, 'run');
$pdo->exec("UPDATE dispatch_state SET running_by = 'gone.3', running_since = " . ($now + 2880) . " WHERE job = 'batch_tick'");
$two = array_merge($two, Dispatcher::crashes($pdo, 'run'));
$t('a dispatcher that died mid-job: the crash recorded against the job', str_contains($line, 'crash recorded: batch_tick'), $line);
$st = $pdo->query("SELECT * FROM dispatch_state WHERE job = 'batch_tick'")->fetch(PDO::FETCH_ASSOC);
$t('… two in a row (no good run between): set aside', $two === ['batch_tick', 'batch_tick'] && $st['last_result'] === 'crash' && $st['running_by'] === null && (int) $st['aside_until'] > $now + 2800, [$two, $st]);
$order = []; Dispatcher::$runner = function ($job, $kill) use (&$order) { $order[] = $job; return ['ok', '']; };
Dispatcher::$now = $now + 2900; Dispatcher::tick($pdo, 'fast');
$t('… and not started on the next run', $order && !in_array('batch_tick', $order, true), $order);

// ---- the real child process
Dispatcher::$runner = null;
file_put_contents($app . '/scripts/zz_ok.php', "<?php echo 'fine';");
file_put_contents($app . '/scripts/zz_bad.php', "<?php exit(3);");
file_put_contents($app . '/scripts/zz_slow.php', "<?php sleep(30);");
$t('a child that ends well: ok', Dispatcher::spawn('zz_ok', 10)[0] === 'ok');
$t('a child that crashes: crash, its code said', Dispatcher::spawn('zz_bad', 10) === ['crash', 'its process ended with code 3']);
$t0 = microtime(true); $r = Dispatcher::spawn('zz_slow', 1);
$t('a child past its kill timer: stopped, overrun, within seconds', $r[0] === 'overrun' && microtime(true) - $t0 < 6, [$r, microtime(true) - $t0]);
$t('a missing script: crash, said', Dispatcher::spawn('zz_none', 5)[0] === 'crash');

// ---- the heavy class outside its window, and the status
Dispatcher::$now = $now; $t('Heavy outside the window does nothing', str_contains(Dispatcher::tick($pdo, 'heavy'), 'outside the night window'));
$s = Dispatcher::status($pdo);
$t('status: mode, each class\'s last run, the jobs set aside', $s['mode'] === 'run' && $s['classes']['fast'] !== null && count($s['aside']) >= 1, $s);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
