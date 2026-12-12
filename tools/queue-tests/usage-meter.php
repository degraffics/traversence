<?php
// The week's Claude usage, measured (Jason, 2026-12-11, Tier 5, #1014 move 5014; pipeline plan A0): UsageMeter on the real classes
// (UsageMeter, Thresholds, TaskCall, QueueDispatch, GaugeTasks) against MariaDB:
//   - costs: a task call's outcome "(cost $x)" and a session's hand-off cost_usd, nothing else; the rate-limit status as the second signal;
//   - the estimate's calibration: dollars per percent from Jason's reading (the seed, 38% at 2026-12-10 23:15 UTC), re-done at each new reading;
//   - the week: the reset set in Thresholds, else a call's seven-day reset, else the earliest cost record of the last seven days;
//   - the stop (ticket #1117, Jason 2026-12-11): only a real signal stops at claude_week_stop_pct (75): his reading at or past it within 24 hours, or a
//     call's seven-day rate-limit status (rejected, or a warning at or past it); the estimate alone never stops; 48% runs; the #1117 data fix.
// Run: php tools/queue-tests/usage-meter.php <root>/app   (it resets lv_main; MariaDB or MySQL, user tv/tv, as gate-calls.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php usage-meter.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE search_index_state (k VARCHAR(190) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT NULL)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'Switches', 'Thresholds', 'UsageMeter', 'SearchIndex'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$pdo->exec("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES ('pm_task_calls', 'on', 0, UTC_TIMESTAMP()), ('team_runner', 'off', 0, UTC_TIMESTAMP())");
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$rec = function (string $at, string $kind, string $body, ?float $usd = null) use ($pdo) {
    $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body, cost_usd) VALUES (1, ?, 's', 'r', ?, ?, ?)")->execute([$at, $kind, $body, $usd]);
};
$set = function (string $k, $v) use ($pdo) { SearchIndex::setState($pdo, 'gate:' . $k, json_encode(['v' => $v, 'by' => 1, 'at' => 'x'])); (function () { self::$memo = []; })->bindTo(null, Thresholds::class)(); };
$at = fn (string $s) => (int) strtotime($s . ' UTC');

// 1. pure
$t('costOf reads an outcome\'s "(cost $x)"', UsageMeter::costOf('Task call 5-1: done · ok (cost $1.25) · run: u') === 1.25 && UsageMeter::costOf('no cost') === 0.0);
$l = UsageMeter::limitOf('Task call 5-1: done · ok (cost $1.23) (limit seven_day allowed_warning 42%, resets 2026-12-17T23:00:00Z) · run: u');
$t('limitOf reads outcome.py\'s rate-limit status', $l === ['seven_day', 'allowed_warning', 42.0, $at('2026-12-17 23:00:00')], $l);
$t('resetBefore: Thursday 23:00 UTC, seen from Friday 01:00 → the Thursday before', UsageMeter::resetBefore($at('2026-12-11 01:00:00'), 4, 23) === $at('2026-12-10 23:00:00'));
$t('… seen from Thursday 22:00 → the Thursday a week before', UsageMeter::resetBefore($at('2026-12-10 22:00:00'), 4, 23) === $at('2026-12-03 23:00:00'));

$t('the default reset is Jason\'s: Wednesday 01:00 UTC (Tuesday 6 pm Phoenix; the CEO, 2026-12-11)', Thresholds::GATES['claude_week_reset_day'][2] === 3 && Thresholds::GATES['claude_week_reset_hour'][2] === 1);
$t('… so the week in progress started 2026-12-09 01:00 UTC and resets 2026-12-16 01:00 UTC', UsageMeter::resetBefore($at('2026-12-11 01:30:00'), 3, 1) === $at('2026-12-09 01:00:00'));
$set('claude_week_reset_day', 0);   // the fallbacks below: as if no reset were set
$set('claude_week_stop_pct', 75);   // #1126: the cases below are written for a stop at 75 (the default is 85 since Jason's ruling of 2026-12-11; these failed on live)
// 2. the seed calibration: $19.00 recorded from the week's first record to Jason's 38% → $0.50 a percent
UsageMeter::$now = $at('2026-12-11 01:30:00');
$rec('2026-12-05 10:00:00', 'outcome', 'Task call 9-1: done · x (cost $4.00) · run: u');
$rec('2026-12-08 12:00:00', 'end', 'hand-off', 10.00);
$rec('2026-12-10 20:00:00', 'outcome', 'Task call 9-2: failed · y (cost $5.00) · run: u');
$rec('2026-12-10 21:00:00', 'outcome', 'Task call 9-3: done · no cost line · run: u');
$rec('2026-11-30 10:00:00', 'outcome', 'Task call 9-0: done · last week (cost $50.00) · run: u');   // outside the seven days: not this week
$rec('2026-12-11 00:30:00', 'outcome', 'Task call 9-4: done · z (cost $3.00) · run: u');
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('the week counts from the earliest cost record of the last seven days (no reset set)', ($r['week_from'] ?? '') === '2026-12-05 10:00 UTC' && str_contains((string) $r['week_how'], 'earliest'), $r);
$t('the seed reading calibrates: $19 by 23:15 at 38% → $0.50 a percent', $r['usd_per_pct'] === 0.5 && $r['readings'][0]['usd'] === 19.0, $r['readings'] ?? $r);
$t('now: $22 recorded → 44% of the week, not paused', $r['spent_usd'] === 22.0 && $r['pct'] === 44.0 && $r['paused'] === false && UsageMeter::pausedWhy($pdo) === '', $r);
$pdo->exec("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, in_scope, owner, session, at) VALUES (7, 'area:records', 'w7', 'Gate ticket 7', 'its words', 'test', 'fix', 'work', 'planning', '', '', '', '', '', UTC_TIMESTAMP())");
$sent = []; $w = TaskCall::start($pdo, 7, 'scope');
$t('below the stop a task call starts (or waits only on #1126\'s hour budget, never the week\'s stop)', (($w === '' && count($sent) === 1) || (str_starts_with($w, 'delayed: the hour\'s budget') && $sent === [])), $w);
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 7");

// 3. the estimate alone never stops (Jason, 2026-12-11: "an arbitrary pause on something that was not actual")
$rec('2026-12-11 01:00:00', 'end', 'a session\'s hand-off', 15.50);   // $37.50 → 75% estimated
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('$37.50 recorded → the estimate reads 75%, and it stops nothing', $r['pct'] === 75.0 && $r['paused'] === false && UsageMeter::pausedWhy($pdo) === '' && str_contains((string) $r['pct_is'], 'never stops'), $r);
$rec('2026-12-11 01:10:00', 'end', 'a big session', 400.00);
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('… nor at an estimate far past 100%', $r['pct'] > 100 && $r['paused'] === false, $r);
$sent = []; $w = TaskCall::start($pdo, 7, 'scope');
$t('… a task call starts on it (or waits only on #1126\'s hour budget)', (($w === '' && count($sent) === 1) || (str_starts_with($w, 'delayed: the hour\'s budget') && $sent === [])), $w);
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 7");
$t('the newest reading (the seed, 38%) is reported as the real number, under the stop', ($r['reading']['pct'] ?? null) === 38.0 && $r['reading']['fresh'] === true && $r['by'] === '', $r['reading'] ?? $r);

// 4. Jason's reading is a real signal: 75% or more within 24 hours stops; under it runs; an old one stops nothing
UsageMeter::addReading($pdo, 48.0, 'Jason', $at('2026-12-11 01:20:00'));
$r = UsageMeter::report($pdo);
$t('a reading of 48% runs', !$r['paused'] && $r['reading']['pct'] === 48.0 && count($r['readings']) === 2, $r);
$t('… both readings listed with their own rate (drift shows)', $r['readings'][0]['usd_per_pct'] === 0.5 && $r['readings'][1]['usd_per_pct'] !== null);
UsageMeter::addReading($pdo, 75.0, 'Jason', $at('2026-12-11 01:25:00'));
$r = UsageMeter::report($pdo);
$t('a reading of 75% stops', $r['paused'] === true && $r['by'] === 'reading', $r);
$sent = []; $w = TaskCall::start($pdo, 7, 'scope');
$t('… TaskCall::start starts no call and says why: the reading, the reset, a newer reading, 24 hours', $sent === [] && str_starts_with($w, 'paused: Claude usage this week is at 75% by the reading entered for 2026-12-11 01:25 UTC')
    && str_contains($w, 'weekly reset (2026-12-12 10:00 UTC)') && str_contains($w, 'a newer reading under the stop') && str_contains($w, '2026-12-12 01:25 UTC') && str_contains($w, 'already running finish'), $w);
$t('… the ticket is left free (no session written)', (string) GaugeTasks::task($pdo, 7)['session'] === '');
UsageMeter::$now = $at('2026-12-12 01:24:00'); UsageMeter::forget();
$t('… it still holds 23 h 59 min after it was read', UsageMeter::report($pdo)['paused'] === true);
UsageMeter::$now = $at('2026-12-12 01:26:00'); UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('… and stops nothing once it is more than 24 hours old', $r['paused'] === false && $r['reading']['fresh'] === false, $r);
UsageMeter::$now = $at('2026-12-11 01:30:00'); UsageMeter::forget();
UsageMeter::addReading($pdo, 80.0, 'Jason', $at('2026-12-11 01:26:00')); UsageMeter::addReading($pdo, 60.0, 'Jason', $at('2026-12-11 01:28:00'));
$r = UsageMeter::report($pdo);
$t('a newer reading under the stop lifts it at once (80% then 60%)', $r['paused'] === false && $r['reading']['pct'] === 60.0, $r);
UsageMeter::addReading($pdo, 90.0, 'Jason', $at('2026-12-11 01:00:00'));   // entered later, but read earlier: the newest by its own time decides
$t('a reading entered late for an earlier moment doesn\'t outrank a newer one', UsageMeter::report($pdo)['paused'] === false && UsageMeter::report($pdo)['reading']['pct'] === 60.0);
$bad = ''; try { UsageMeter::addReading($pdo, 0, 'x'); } catch (InvalidArgumentException $x) { $bad = $x->getMessage(); }
$t('a reading of 0% is refused with its reason', str_contains($bad, 'above 0'), $bad);

// 5. a call's own weekly rate-limit status is a real signal: rejected stops; a warning stops at or past the stop
$rec('2026-12-11 01:27:00', 'outcome', 'Task call 9-5: done · w (cost $0.10) (limit seven_day allowed_warning 70%, resets 2026-12-12T10:00:00Z) · run: u');
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('a seven-day warning at 70% (under the stop) runs, and is shown', !$r['paused'] && ($r['signal']['pct'] ?? null) === 70.0 && $r['signal']['status'] === 'allowed_warning', $r);
$rec('2026-12-11 01:28:00', 'outcome', 'Task call 9-6: done · w (cost $0.10) (limit seven_day allowed_warning 80%, resets 2026-12-12T10:00:00Z) · run: u');
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('a seven-day warning at 80% stops, though the newest reading says 60%', $r['paused'] && $r['by'] === 'signal' && ($r['signal']['pct'] ?? null) === 80.0 && str_contains($r['why'], '80%') && str_contains($r['why'], 'weekly reset (2026-12-12 10:00 UTC)'), $r);
$t('… and its reset sets the week: from 2026-12-05 10:00 UTC', ($r['week_from'] ?? '') === '2026-12-05 10:00 UTC' && str_contains((string) $r['week_how'], 'rate-limit'), $r['week_from'] ?? $r);
$rec('2026-12-11 01:29:00', 'outcome', 'Task call 9-7: failed · w (limit seven_day rejected, resets 2026-12-12T10:00:00Z) · run: u');
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$sent = []; $w = TaskCall::start($pdo, 7, 'scope');
$t('a rejected seven-day rate limit stops (no percent needed), and TaskCall::start starts nothing', $r['paused'] && $r['by'] === 'signal' && str_contains($r['why'], 'at its limit') && str_contains($r['why'], 'seven_day rejected') && $sent === [] && str_starts_with($w, 'paused: '), [$r['why'], $w]);
UsageMeter::$now = $at('2026-12-12 10:01:00'); UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('… it lifts by itself once the reset it named has passed', $r['paused'] === false && $r['signal'] === null, $r);
UsageMeter::$now = $at('2026-12-11 01:30:00');
$rec('2026-12-11 01:29:30', 'outcome', 'Task call 9-8: done · w (cost $0.10) (limit five_hour rejected, resets 2026-12-11T05:00:00Z) · run: u');
$pdo->exec("DELETE FROM control_ticket_sessions WHERE body LIKE '%(limit seven_day%'");
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('a five-hour status is not the week\'s: it stops nothing here (as #526)', $r['paused'] === false && $r['signal'] === null, $r);
$rec('2026-12-11 01:29:40', 'outcome', 'Task call 9-9: done · w (cost $0.10) (limit seven_day allowed 99%, resets 2026-12-12T10:00:00Z) · run: u');
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('a seven-day status of "allowed" stops nothing (only rejected, or a warning past the stop)', $r['paused'] === false && $r['signal']['status'] === 'allowed', $r);

// 6. Jason's reset setting wins: Friday 00:00 UTC
$set('claude_week_reset_day', 5); $set('claude_week_reset_hour', 0);
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('the reset set in Thresholds (Friday 00:00 UTC) starts the week', ($r['week_from'] ?? '') === '2026-12-11 00:00 UTC' && ($r['resets'] ?? '') === '2026-12-18 00:00 UTC' && str_contains((string) $r['week_how'], 'Thresholds'), $r);

// 7. the stop is a setting; the removed pace caps are retired
$pdo->exec("DELETE FROM control_ticket_sessions WHERE body LIKE '%(limit %'");
$set('claude_week_stop_pct', 100); UsageMeter::forget();
$t('the stop is Thresholds claude_week_stop_pct (85 by default, Jason\'s ruling of 2026-12-11)', Thresholds::GATES['claude_week_stop_pct'][2] === 85 && UsageMeter::report($pdo)['stop_pct'] === 100.0);
foreach (['collect_per_day', 'collect_per_run', 'collect_running_max', 'gate_calls_running_max', 'draft_collects'] as $k)
    $t("$k is retired (0, 0, 0: nothing reads it)", Thresholds::GATES[$k][2] === 0 && Thresholds::GATES[$k][4] === 0 && str_contains(Thresholds::GATES[$k][7], '#1014 move 5014'));

// 8. no records, no reading: not measured, never paused
$pdo->exec('DELETE FROM control_ticket_sessions'); $pdo->exec("DELETE FROM search_index_state");
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('nothing recorded: not measured (null), not paused', $r['pct'] === null && !$r['paused'], $r);

// 9. the data fix (#1117): Jason's 48% at 2026-12-11 13:05 UTC, recorded once, with its Undo
require_once $app . '/lib/DbUpdates.php';
$mig = $app . '/migrations/2026-12-11_usage_reading_1117.sql';
if (!is_file($mig)) $mig = dirname(__DIR__, 2) . '/handoffs/usage-stop-real-signal/build/app/migrations/2026-12-11_usage_reading_1117.sql';
$sql = (string) file_get_contents($mig);
$run = function () use ($pdo, $sql) { foreach (DbUpdates::statements($sql) as $q) { $st = $pdo->query($q); if ($st) $st->closeCursor(); } UsageMeter::forget(); };
UsageMeter::$now = $at('2026-12-11 13:30:00');
$run(); $a = UsageMeter::readings($pdo);
$t('no readings stored: the seed and Jason\'s 48% at 13:05 UTC', count($a) === 2 && (float) $a[0]['pct'] === 38.0 && (float) $a[1]['pct'] === 48.0 && $a[1]['at'] === '2026-12-11 13:05:00' && str_contains($a[1]['by'], '#1117'), $a);
$run(); $t('run twice: still two readings', count(UsageMeter::readings($pdo)) === 2, UsageMeter::readings($pdo));
$r = UsageMeter::report($pdo);
$t('48% runs: not paused, and it is the reading shown', $r['paused'] === false && $r['reading']['pct'] === 48.0 && $r['reading']['fresh'] === true && $r['reading']['at'] === '2026-12-11 13:05 UTC', $r);
$undo = ''; foreach (explode("\n", $sql) as $ln) if (str_starts_with($ln, '--   UPDATE search_index_state')) $undo = substr($ln, 5);
$pdo->exec($undo); UsageMeter::forget(); $a = UsageMeter::readings($pdo);
$t('the Undo written in the file takes out that reading only', $undo !== '' && count($a) === 1 && (float) $a[0]['pct'] === 38.0, $a);
$pdo->exec('DELETE FROM search_index_state'); UsageMeter::forget();
UsageMeter::addReading($pdo, 41.5, 'Jason Smith', $at('2026-12-11 09:00:00')); UsageMeter::addReading($pdo, 52.0, 'Jason Smith', $at('2026-12-11 13:20:00'));
$run(); $run(); $a = UsageMeter::readings($pdo);
$t('readings already stored: this one is added once and theirs are kept, in time order', count($a) === 4 && array_map(fn ($x) => (float) $x['pct'], $a) === [38.0, 41.5, 48.0, 52.0] && UsageMeter::report($pdo)['reading']['pct'] === 52.0, $a);
$pdo->exec($undo); UsageMeter::forget();
$t('… and its Undo keeps the ones entered since', array_map(fn ($x) => (float) $x['pct'], UsageMeter::readings($pdo)) === [38.0, 41.5, 52.0], UsageMeter::readings($pdo));
$pdo->exec("UPDATE search_index_state SET v_long = '[]', v = '[]' WHERE k = 'claude_week_readings'"); UsageMeter::forget();
$run(); $run(); $a = UsageMeter::readings($pdo);
$t('a stored value that is no list of readings: the seed and the 48%', count($a) === 2 && (float) $a[1]['pct'] === 48.0, $a);

// 10. a reading from before the weekly reset stops nothing in the new week
$pdo->exec('DELETE FROM search_index_state'); UsageMeter::$now = $at('2026-12-11 01:30:00');
$set('claude_week_reset_day', 5); $set('claude_week_reset_hour', 0); UsageMeter::forget();   // the week in progress starts 2026-12-11 00:00 UTC
UsageMeter::addReading($pdo, 95.0, 'Jason', $at('2026-12-10 23:50:00')); $r = UsageMeter::report($pdo);
$t('95% read 10 minutes before the reset: the new week runs', $r['paused'] === false && $r['reading']['pct'] === 95.0 && $r['reading']['in_week'] === false && ($r['week_from'] ?? '') === '2026-12-11 00:00 UTC', $r);
UsageMeter::addReading($pdo, 95.0, 'Jason', $at('2026-12-11 00:10:00'));
$t('… the same reading taken after the reset stops', UsageMeter::report($pdo)['paused'] === true);
UsageMeter::$now = null;

echo "usage-meter: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
