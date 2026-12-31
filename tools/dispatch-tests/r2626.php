<?php
// Ticket #2626 (2026-12-26, "Alarm: Daily report keeps flapping"): the one scheduler call was killed while it waited on a long job
// (guide_live_tick, 2-3 minutes, which finished well), and Routine's lock, taken for its whole 900 s life, stood every call down for
// 15 minutes, so every Routine job (the Daily report among them) started late. The lock is now a lease (Dispatcher::LEASE) that a
// live run renews every BEAT seconds (Dispatcher::beat()), and a job whose own run finished well when the call died takes no strike.
// Checks, on real processes (the lease and beat shortened to 6 s and 1 s): a live run renews its lease while its job runs three leases long, and a second run is refused meanwhile; a call killed mid-job (SIGKILL, no shutdown) leaves a
// lease that lapses within LEASE, so the next call runs the class instead of standing down; the job that finished well is recorded
// as the call's stop, not a failure; a job with no finished run keeps the crash and its strike.
// Run: DB_HOST=localhost DB_DATABASE=tvtest DB_USERNAME=tv DB_PASSWORD=tv php r2626.php <mirror>/sync-app (the release's app/ laid
// over it; about 50 s). On the code before #2626 the lease and take-over checks fail (its lock lasts 900 s).
declare(strict_types=1);
$src = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php r2626.php <mirror>/sync-app', ['sync-app' => [$src, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($src . '/lib/Dispatcher.php')) { fwrite(STDERR, "usage: php r2626.php <root>/sync-app\n"); exit(2); }
$app = sys_get_temp_dir() . '/disp2626-' . getmypid() . '/app';
@mkdir($app, 0777, true); exec('cp -r ' . escapeshellarg($src . '/lib') . ' ' . escapeshellarg($src . '/scripts') . ' ' . escapeshellarg($app));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg(dirname($app))));
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Dispatcher.php';
$pdo = Database::connection();
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_SLASHES), 0, 500) : '') . "\n"; } };
foreach (['dispatch_locks', 'dispatch_state', 'dispatch_runs', 'job_runs', 'job_setup', 'control_alarms', 'control_gauge_tasks'] as $x) $pdo->exec("DROP TABLE IF EXISTS $x");
Dispatcher::ensure($pdo); Scheduler::ensure($pdo); Dispatcher::setMode($pdo, 'run');
// production's lease and beat (90 s, 15 s) shortened here to 6 s and 1 s, so the test fits the release check's two minutes: a
// child running over three leases is the ADR manager's "a 120 s child keeps the class locked throughout" at 1/15 the time
$lease = 6; $hook = 'if (property_exists("Dispatcher", "leaseS")) { Dispatcher::$leaseS = 6; Dispatcher::$beatS = 1; }';
$t('production: a 90 s lease renewed every 15 s (several renewals per lease)', defined('Dispatcher::LEASE') && Dispatcher::LEASE === 90 && Dispatcher::BEAT * 4 <= Dispatcher::LEASE);

// the stand-in job: records its own start, runs 30 s (five of the test's leases), then records a good finish (as Scheduler::run's shutdown would)
$jobFile = dirname($app) . '/job.txt';
file_put_contents($app . '/scripts/zz_live.php', '<?php require ' . var_export($app . '/lib/Database.php', true) . '; $pdo = Database::connection(); $job = trim(file_get_contents(' . var_export($jobFile, true) . '));'
    . ' $pdo->prepare("INSERT INTO job_runs (job, started_at) VALUES (?, NOW())")->execute([$job]); $id = (int) $pdo->lastInsertId(); sleep(30);'
    . ' $pdo->prepare("UPDATE job_runs SET finished_at = NOW(), ok = 1, note = \'fine\' WHERE id = ?")->execute([$id]);');
// the call: a Routine run whose first job is the stand-in (the rest end at once), as the one scheduler call runs it
file_put_contents(dirname($app) . '/call.php', '<?php require ' . var_export($app . '/lib/Database.php', true) . '; require ' . var_export($app . '/lib/Dispatcher.php', true) . ';'
    . $hook . ' $first = true; Dispatcher::$runner = function ($job, $kill) use (&$first) { if (!$first) return ["ok", ""]; $first = false;'
    . ' file_put_contents(' . var_export($jobFile, true) . ', $job); return Dispatcher::spawn("zz_live", $kill); };'
    . ' echo Dispatcher::tick(Database::connection(), "routine", 55);');

$lock = function () use ($pdo) { return $pdo->query("SELECT holder, taken_at, expires_at FROM dispatch_locks WHERE cls = 'routine'")->fetch(PDO::FETCH_ASSOC) ?: null; };
$env = []; foreach (['DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'PATH'] as $k) if (getenv($k) !== false) $env[$k] = getenv($k);
$p = proc_open([PHP_BINARY, dirname($app) . '/call.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env);
$pid = (int) proc_get_status($p)['pid'];
sleep(2); $a = $lock(); $job = trim((string) @file_get_contents($jobFile));
$t('a live run holds Routine as a lease, not its 900 s life', $a && (int) $a['expires_at'] - time() <= $lease + 1, [$a, time()]);
sleep(12); $b = $lock();   // 14 s in: two leases past the take, the 30 s child still running
$t('… renewed while its 30 s job runs: still held two leases past its take', $a && $b && (int) $b['expires_at'] > time() && (int) $b['expires_at'] > (int) $a['expires_at'] + 10 && $b['holder'] === $a['holder'], [$a, $b, time()]);
$t('… and a second run during the renewed lease is refused', $b && !Dispatcher::lock($pdo, 'routine', 'second.1', $lease) && ($lock()['holder'] ?? '') === $b['holder']);
$t('… never renewed past the class\'s longest hold (budget + kill + 60)', $b && (int) $b['expires_at'] <= (int) $b['taken_at'] + 55 + 300 + 60, $b);
posix_kill($pid, 9); proc_close($p);   // the call killed mid-job, as on 2026-12-26 at 16:01 UTC: no shutdown, no unlock
$c = $lock(); $st = $pdo->prepare('SELECT running_by FROM dispatch_state WHERE job = ?'); $st->execute([$job]);
$t('killed mid-job: its lock and its job\'s running mark stay behind', $c !== null && $job !== '' && (string) $st->fetchColumn() === (string) $c['holder'], [$c, $job]);
// #2626 r2 (the CTO's No-go, move 23370): the killed call's child is an orphan, still running with no kill timer. Once the dead lease
// lapses the next call takes the class, but it never starts a second copy of the orphan's job while its run is open in its window
sleep(8); $calls = []; Dispatcher::$runner = function ($j, $k) use (&$calls) { $calls[] = $j; return ['ok', '']; };
$o = $pdo->prepare('SELECT COUNT(*) FROM job_runs WHERE job = ? AND finished_at IS NULL'); $o->execute([$job]); $open = (int) $o->fetchColumn();
$line0 = Dispatcher::tick($pdo, 'routine', 55, false);
$t('orphan: the next call runs the class once the dead lease lapsed', $open === 1 && !str_contains($line0, 'stood down') && $calls !== [], [$open, $line0]);
$t('… but never a second copy of the orphan\'s job while its run is open', !in_array($job, $calls, true) && !str_contains($line0, 'crash recorded'), [$job, $calls, $line0]);
$st->execute([$job]); $t('… which stays marked running', (string) $st->fetchColumn() === (string) $c['holder']);
sleep(11);   // the job itself lives on and finishes well (guide_live_tick's run 139132 finished at 09:03:10 AZ)
$r = $pdo->prepare('SELECT ok FROM job_runs WHERE job = ? ORDER BY id DESC LIMIT 1'); $r->execute([$job]);
$t('… and its job finished well after the call died', (string) $r->fetchColumn() === '1');

// the next call, two minutes after the kill: before #2626 it stood down until 900 s had passed (16:02 to 16:16 UTC)
Dispatcher::$now = time() + 120; $calls = []; Dispatcher::$runner = function ($j, $k) use (&$calls) { $calls[] = $j; return ['ok', '']; };
$line = Dispatcher::tick($pdo, 'routine', 55, false);
$t('two minutes later the next call runs Routine (the dead lease lapsed)', !str_contains($line, 'stood down') && $calls !== [], $line);
$t('a lease always lapses within LEASE of the last renewal', (int) $c['expires_at'] <= time() + $lease + 1, $c);
$s = $pdo->prepare('SELECT strikes, last_result, running_by FROM dispatch_state WHERE job = ?'); $s->execute([$job]); $s = $s->fetch(PDO::FETCH_ASSOC);
$t('the job whose own run finished well: the call\'s stop, not its failure (no strike)', (int) $s['strikes'] === 0 && $s['last_result'] === 'ok' && $s['running_by'] === null, $s);
$t('… and the run line says so', str_contains($line, $job . ' (the call stopped; its own run finished)'), $line);

// an orphan past its kill timer plus a minute: the crash it always was, its mark cleared, so the job can run again
$pdo->exec("INSERT INTO job_runs (job, started_at) VALUES ('takedowns_tick', NOW() - INTERVAL 400 SECOND)");
$pdo->exec("UPDATE dispatch_state SET running_by = 'gone.7', running_since = " . (time() - 400) . ", strikes = 0 WHERE job = 'takedowns_tick'");
Dispatcher::$now = null; $out7 = Dispatcher::crashes($pdo, 'run');
$k = $pdo->query("SELECT running_by, last_result FROM dispatch_state WHERE job = 'takedowns_tick'")->fetch(PDO::FETCH_ASSOC);
$t('an orphan past its kill timer + 60 s: a crash, its mark cleared', in_array('takedowns_tick', $out7, true) && $k['running_by'] === null && $k['last_result'] === 'crash', [$out7, $k]);

// a job with no finished run since the call started it keeps the crash and its strike (r1's two-in-a-row still holds)
$pdo->exec("UPDATE dispatch_state SET running_by = 'gone.1', running_since = " . (time() + 100) . ", strikes = 0 WHERE job = 'heritage_tick'");
$out = Dispatcher::crashes($pdo, 'run');
$h = $pdo->query("SELECT strikes, last_result FROM dispatch_state WHERE job = 'heritage_tick'")->fetch(PDO::FETCH_ASSOC);
$t('no finished run since it started: still a crash, one strike', in_array('heritage_tick', $out, true) && (int) $h['strikes'] === 1 && $h['last_result'] === 'crash', [$out, $h]);
// a held lock of a live run is still respected
Dispatcher::$now = null; $t('a live lease still stands others down', Dispatcher::lock($pdo, 'fast', 'live.1', $lease) && !Dispatcher::lock($pdo, 'fast', 'other.2', $lease));
Dispatcher::unlock($pdo, 'fast', 'live.1');
$t('beat() outside a run changes nothing and never throws', (function () { if (method_exists('Dispatcher', 'beat')) Dispatcher::beat(true); return true; })());

// #2626 r2 (the CTO): the call says how it runs at its start, and a caught signal is its last line, the class freed at once
foreach (['dispatch_locks', 'dispatch_state'] as $x) $pdo->exec("DELETE FROM $x");
file_put_contents(dirname($app) . '/sig.php', '<?php require ' . var_export($app . '/lib/Database.php', true) . '; require ' . var_export($app . '/lib/Dispatcher.php', true) . ';'
    . ' $pdo = Database::connection(); $pdo->exec("INSERT INTO job_runs (job, started_at) VALUES (\'scheduler_call\', NOW())"); $id = (int) $pdo->lastInsertId();'
    . ' register_shutdown_function(function () use ($pdo, $id) { $o = (string) ob_get_clean(); $l = array_values(array_filter(array_map("trim", explode("\n", $o))));'
    . ' $pdo->prepare("UPDATE job_runs SET finished_at = NOW(), ok = 1, note = ? WHERE id = ?")->execute([mb_substr((string) end($l), 0, 255), $id]); }); ob_start();'
    . ' Dispatcher::$runner = function ($j, $k) { if ($j === "batch_tick") return ["ok", ""]; sleep(6); return ["ok", ""]; };'
    . ' echo Dispatcher::callAll($pdo);');
$q = proc_open([PHP_BINARY, dirname($app) . '/sig.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $qp, null, $env);
$qpid = (int) proc_get_status($q)['pid']; sleep(3);
$n = $pdo->query("SELECT note, finished_at FROM job_runs WHERE job = 'scheduler_call' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$t('the call\'s own row says how it runs, while it runs', $n && $n['finished_at'] === null && str_contains((string) $n['note'], 'Running: CLI (cron), max_execution_time') && str_contains((string) $n['note'], 'pid'), $n);
$held = (int) $pdo->query('SELECT COUNT(*) FROM dispatch_locks')->fetchColumn();
posix_kill($qpid, 15); for ($i = 0; $i < 30 && proc_get_status($q)['running']; $i++) usleep(100000); proc_close($q);
$n = $pdo->query("SELECT note, finished_at FROM job_runs WHERE job = 'scheduler_call' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$t('SIGTERM: its last line says the signal and how it ran', $n && $n['finished_at'] !== null && str_contains((string) $n['note'], 'Stopped by signal 15 (SIGTERM)') && str_contains((string) $n['note'], 'max_execution_time'), $n);
$t('… and its class freed at once', $held === 1 && (int) $pdo->query('SELECT COUNT(*) FROM dispatch_locks')->fetchColumn() === 0, $held);

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
