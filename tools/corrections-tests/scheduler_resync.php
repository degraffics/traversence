<?php
// tools/corrections-tests/scheduler_resync.php — ticket #829 (unsticks #612): why team_audit_tick never ran, and the evidence
// that the live release fixes the start, on a real MariaDB against the live mirror's app/.
//   1. Scheduler::syncLines re-adds an AUTO job marked 'removed' that never ran (no job_runs row, no dispatch_state start),
//      and marks it 'added'; one that has run stays removed (a person's Remove stands).
//   2. Dispatcher::dueAt puts team_audit_tick (Heavy) inside the 1–5 am Arizona window and nowhere else; heavyStale() flags a
//      Heavy job with no run in 26 h, and check()'s note names it.
//   3. app/scripts/team_audit_tick.php, run as cron runs it on live: a job_runs row (finished, ok, its note the tally line),
//      today's correction_tallies row per type, the second of a type opening one "Make this a check or rule" ticket, the PM's
//      gauge (GaugeTasks::report → corrections) carrying the tally; a failed tally is a failed run with its error in the note.
//   Not shown here (only the live site can): consecutive days of job_runs rows (the nightly run itself).
// Run: DB_HOST=… DB_USERNAME=… DB_PASSWORD=… php scheduler_resync.php <the live mirror's sync-app>   (it resets cor_resync)
declare(strict_types=1);
$app = realpath(rtrim($argv[1] ?? '', '/'));
if (!$app || !is_file("$app/lib/Scheduler.php")) { fwrite(STDERR, "usage: php scheduler_resync.php <sync-app>\n"); exit(2); }
$db = 'cor_resync';
putenv("DB_DATABASE=$db"); $_ENV['DB_DATABASE'] = $db;
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("DROP DATABASE IF EXISTS $db"); $root->exec("CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
foreach (['Database', 'Scheduler', 'Dispatcher', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueDispatch', 'Corrections'] as $c) require_once "$app/lib/$c.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$J = 'team_audit_tick';
Dispatcher::ensure($pdo);
$js = Database::t('job_setup'); $jr = Database::t('job_runs');

// cPanel's Cron module, stood in: every AUTO job already has its line except team_audit_tick
$lines = []; $n = 0;
foreach (Scheduler::AUTO as $job) if ($job !== $J && $job !== 'scheduler_call') $lines[] = ['line' => ++$n, 'linekey' => "k$n", 'minute' => '13', 'hour' => '6', 'day' => '*', 'month' => '*', 'weekday' => '*', 'command' => "php /home/x/app/scripts/$job.php"];
$adds = [];
Scheduler::$cpanel = function (string $fn, array $a) use (&$lines, &$adds, &$n) {
    if ($fn === 'listcron') return $lines;
    if ($fn === 'add_line') { $adds[] = $a['command']; $lines[] = ['line' => ++$n, 'linekey' => "k$n", 'minute' => $a['minute'], 'hour' => $a['hour'], 'day' => $a['day'], 'month' => $a['month'], 'weekday' => $a['weekday'], 'command' => $a['command']]; return []; }
    return [];
};
$state = fn () => $pdo->query("SELECT state FROM $js WHERE job = '$J'")->fetchColumn();
foreach (Scheduler::AUTO as $job) if ($job !== $J) $pdo->prepare("REPLACE INTO $js (job, state, at) VALUES (?, 'added', NOW())")->execute([$job]);

// 1. removed, never ran: put back
$ok(in_array($J, Scheduler::AUTO, true) && !in_array($J, Scheduler::QUIET, true), 'team_audit_tick is an AUTO job and not QUIET');
$pdo->exec("REPLACE INTO $js (job, state, at) VALUES ('$J', 'removed', NOW())");
$ok(Scheduler::neverRan($pdo, $J), 'no job_runs row and no dispatcher start: it never ran');
$got = Scheduler::syncLines($pdo);
$ok($got === [$J] && count($adds) === 1 && str_contains($adds[0], "app/scripts/$J.php"), 'job_setup removed + no runs: sync re-adds its cron line (' . implode(', ', $got) . ')');
$ok($state() === 'added', 'and marks it added');
$ok(Scheduler::syncLines($pdo) === [] && count($adds) === 1, 'again: its line is there, nothing added twice');

// 1b. removed after it ran: a person's Remove stands
$lines = array_values(array_filter($lines, fn ($l) => !str_contains($l['command'], "/$J.php"))); $adds = [];
$pdo->exec("REPLACE INTO $js (job, state, at) VALUES ('$J', 'removed', NOW())");
$pdo->exec("INSERT INTO $jr (job, started_at, finished_at, ok, note) VALUES ('$J', NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 3 DAY, 1, 'x')");
$ok(!Scheduler::neverRan($pdo, $J) && Scheduler::syncLines($pdo) === [] && !$adds && $state() === 'removed', 'job_setup removed + a job_runs row: left removed');
$pdo->exec("DELETE FROM $jr WHERE job = '$J'");
$pdo->exec("REPLACE INTO " . Database::t('dispatch_state') . " (job, last_start, updated_at) VALUES ('$J', " . (time() - 86400) . ', ' . time() . ')');
$ok(!Scheduler::neverRan($pdo, $J) && Scheduler::syncLines($pdo) === [] && !$adds, 'removed + started by the dispatcher (dispatch_state): left removed');
$pdo->exec("DELETE FROM " . Database::t('dispatch_state') . " WHERE job = '$J'");

// 2. the Heavy window and the 26-hour flag
$ok((Dispatcher::CLASS_OF[$J] ?? '') === 'heavy', 'team_audit_tick is in the Heavy class');
$az = new DateTimeZone(Dispatcher::TZ);
$in = (new DateTimeImmutable('2026-12-14 02:30', $az))->getTimestamp(); $open = (new DateTimeImmutable('2026-12-14 01:00', $az))->getTimestamp();
$out = (new DateTimeImmutable('2026-12-14 09:30', $az))->getTimestamp();
$due = Dispatcher::dueAt($J, $in - 86400, $in);
$ok($due !== null && $due >= $open && $due <= $in, 'dueAt inside the 1–5 am Arizona window: due (' . ($due ? (new DateTimeImmutable('@' . $due))->setTimezone($az)->format('H:i') : 'null') . ')');
$ok(Dispatcher::dueAt($J, $in, $in + 600) === null, 'already run in tonight\'s window: not due again');
$ok(Dispatcher::dueAt($J, $in - 86400, $out) === null, 'outside the window: not due');
$ok(Scheduler::lineFor($lines, 'dispatch_heavy') !== null && in_array('dispatch_heavy', Scheduler::AUTO, true), 'the dispatch_heavy line exists (AUTO, kept by sync)');
$ok(in_array($J, Dispatcher::heavyStale($pdo), true), 'no run in 26 h: flagged by heavyStale()');
$c = Dispatcher::check($pdo);
$ok(str_contains((string) $c['note'], 'heavy job with no run in 26 h') && str_contains((string) $c['note'], $J), 'check()\'s note names it');

// 3. the script, as cron runs it on live
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); QueueDispatch::ensure($pdo); QueueTruth::ensure($pdo); Corrections::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
$pdo->exec("REPLACE INTO $js (job, state, at) VALUES ('_sync', 'ran', NOW())");   // sync's hourly upkeep is not this test's
$a = GaugeTasks::add($pdo, 'area:records', 'Ticket A', 'test', 'test', 'tester', 0);
$b = GaugeTasks::add($pdo, 'area:records', 'Ticket B', 'test', 'test', 'tester', 0);
QueueDispatch::record($pdo, $a, 'CEO (s1)', 'decision', 'Draft review: returned — d1: wrong shape', 'CEO', ['etype' => 'draft-data-shape', 'eby' => 'batch draft']);
QueueDispatch::record($pdo, $b, 'CEO (s1)', 'incident', 'R7: the review approved SQL unrun', 'CEO', ['etype' => 'review-sql-unrun', 'eby' => 'CEO review']);
$env = 'DB_DATABASE=' . $db . ' DB_HOST=' . escapeshellarg(getenv('DB_HOST') ?: 'localhost') . ' DB_USERNAME=' . escapeshellarg(getenv('DB_USERNAME') ?: 't') . ' DB_PASSWORD=' . escapeshellarg(getenv('DB_PASSWORD') ?: 't');
$runIt = function () use ($env, $app, $J) { $o = []; exec("$env php " . escapeshellarg("$app/scripts/$J.php") . ' 2>/dev/null', $o, $rc); return [$rc, implode("\n", $o)]; };
[$rc, $o] = $runIt();
$row = $pdo->query("SELECT finished_at, ok, note FROM $jr WHERE job = '$J' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$ok($rc === 0 && $row && $row['finished_at'] !== null && (int) $row['ok'] === 1 && str_starts_with((string) $row['note'], 'Corrections: '), 'run as cron runs it: a job_runs row, finished and ok, its note the tally (' . ($row['note'] ?? 'none') . ')');
$tl = $pdo->query("SELECT etype FROM correction_tallies WHERE day = UTC_DATE() ORDER BY etype")->fetchAll(PDO::FETCH_COLUMN);
$ok($tl === ['draft-data-shape', 'review-sql-unrun'], 'today\'s correction_tallies: a row per correction type (' . implode(', ', $tl) . ')');
$ok((int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE gauge = 'area:corrections'")->fetchColumn() === 0, 'one of each type: no ticket');
QueueDispatch::record($pdo, $b, 'CEO (s1)', 'decision', 'Draft review: returned — d2: null read as a list', 'CEO', ['etype' => 'draft-data-shape', 'eby' => 'batch draft']);
[$rc, $o] = $runIt(); [$rc2] = $runIt();
$tk = $pdo->query("SELECT id, item, lane FROM control_gauge_tasks WHERE gauge = 'area:corrections'")->fetchAll(PDO::FETCH_ASSOC);
$ok($rc === 0 && $rc2 === 0 && count($tk) === 1 && str_starts_with((string) $tk[0]['item'], 'Make this a check or rule: ') && (string) $tk[0]['lane'] === Corrections::TYPES['draft-data-shape'][2], 'the second of a type: one "Make this a check or rule" ticket for its lane, run twice (' . ($tk[0]['item'] ?? 'none') . ')');
$ok((int) $pdo->query("SELECT COUNT(*) FROM $jr WHERE job = '$J' AND ok = 1")->fetchColumn() === 3, 'each run its own job_runs row');
$rep = GaugeTasks::report($pdo);
$dds = current(array_filter($rep['corrections']['types'] ?? [], fn ($t) => ($t['type'] ?? '') === 'draft-data-shape'));
$ok($dds && $dds['total'] === 2 && ($dds['ticket']['id'] ?? 0) === (int) ($tk[0]['id'] ?? -1), 'the PM\'s status report carries the tally (corrections gauge: draft-data-shape 2, with its ticket)');

// 3b. a failed tally is a failed run, its error in the run note, never silent
$pdo->exec('DROP TABLE correction_tallies'); $pdo->exec('CREATE VIEW correction_tallies AS SELECT 1 AS x');
[$rc] = $runIt();
$row = $pdo->query("SELECT ok, note FROM $jr WHERE job = '$J' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$ok($rc === 1 && str_contains((string) $row['note'], 'the tally couldn\'t be made ('), 'a failed tally: the run exits 1, its error in the run note (' . mb_substr((string) $row['note'], 0, 90) . ')');

$root->exec("DROP DATABASE IF EXISTS $db");
echo "\n" . ($f ? "$f failed" : 'all passed') . "\n"; exit($f ? 1 : 0);
