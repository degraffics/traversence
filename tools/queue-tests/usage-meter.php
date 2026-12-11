<?php
// The week's Claude usage, measured (Jason, 2026-12-11, Tier 5, #1014 move 5014; pipeline plan A0): UsageMeter on the real classes
// (UsageMeter, Thresholds, TaskCall, QueueDispatch, GaugeTasks) against MariaDB:
//   - costs: a task call's outcome "(cost $x)" and a session's hand-off cost_usd, nothing else; the rate-limit status as the second signal;
//   - calibration: dollars per percent from Jason's reading (the seed, 38% at 2026-12-10 23:15 UTC), re-done at each new reading;
//   - the week: the reset set in Thresholds, else a call's seven-day reset, else the earliest cost record of the last seven days;
//   - the stop: at claude_week_stop_pct (75) TaskCall::start starts nothing and says why; below it a call starts.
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
$t('below the stop a task call starts', $w === '' && count($sent) === 1, $w);
$pdo->exec("UPDATE control_gauge_tasks SET session = '' WHERE id = 7");

// 3. at 75%: nothing starts, and it says why and until when
$rec('2026-12-11 01:00:00', 'end', 'a session\'s hand-off', 15.50);   // $37.50 → 75%
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('$37.50 recorded → 75%: paused', $r['pct'] === 75.0 && $r['paused'] === true, $r);
$sent = []; $w = TaskCall::start($pdo, 7, 'scope');
$t('… TaskCall::start starts no call and says why, with the reset', $sent === [] && str_starts_with($w, 'paused: Claude usage this week is at 75%') && str_contains($w, 'weekly reset (2026-12-12 10:00 UTC)') && str_contains($w, 'already running finish'), $w);
$t('… the ticket is left free (no session written)', (string) GaugeTasks::task($pdo, 7)['session'] === '');

// 4. a new reading re-calibrates at once
UsageMeter::addReading($pdo, 40.0, 'Jason', $at('2026-12-11 00:45:00'));   // $22 by then at 40% → $0.55 a percent
$r = UsageMeter::report($pdo);
$t('Jason\'s new reading: $22 by then at 40% → $0.55 a percent; now 68.2%, running again', $r['usd_per_pct'] === 0.55 && $r['pct'] === 68.2 && !$r['paused'] && count($r['readings']) === 2, $r);
$t('… both readings listed with their own rate (drift shows)', $r['readings'][0]['usd_per_pct'] === 0.5 && $r['readings'][1]['usd_per_pct'] === 0.55);
$bad = ''; try { UsageMeter::addReading($pdo, 0, 'x'); } catch (InvalidArgumentException $x) { $bad = $x->getMessage(); }
$t('a reading of 0% is refused with its reason', str_contains($bad, 'above 0'), $bad);

// 5. the second signal: a call's seven-day status at 80% pauses, and names the week's reset
$rec('2026-12-11 01:25:00', 'outcome', 'Task call 9-5: done · w (cost $0.10) (limit seven_day allowed_warning 80%, resets 2026-12-12T10:00:00Z) · run: u');
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('a rate-limit status of 80% (seven-day) pauses, though the measure says less', $r['paused'] && ($r['signal']['pct'] ?? null) === 80.0 && str_contains($r['why'], '80%'), $r);
$t('… and its reset sets the week: from 2026-12-05 10:00 UTC, the reading\'s calibration unchanged', ($r['week_from'] ?? '') === '2026-12-05 10:00 UTC' && $r['usd_per_pct'] === 0.55 && str_contains((string) $r['week_how'], 'rate-limit'), $r['week_from'] ?? $r);

// 6. Jason's reset setting wins: Friday 00:00 UTC
$set('claude_week_reset_day', 5); $set('claude_week_reset_hour', 0);
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('the reset set in Thresholds (Friday 00:00 UTC) starts the week', ($r['week_from'] ?? '') === '2026-12-11 00:00 UTC' && ($r['resets'] ?? '') === '2026-12-18 00:00 UTC' && str_contains((string) $r['week_how'], 'Thresholds'), $r);

// 7. the stop is a setting; the removed pace caps are retired
$pdo->exec("DELETE FROM control_ticket_sessions WHERE body LIKE '%(limit %'");
$set('claude_week_stop_pct', 100); UsageMeter::forget();
$t('the stop is Thresholds claude_week_stop_pct (75 by default, Jason\'s)', Thresholds::GATES['claude_week_stop_pct'][2] === 75 && UsageMeter::report($pdo)['stop_pct'] === 100.0);
foreach (['collect_per_day', 'collect_per_run', 'collect_running_max', 'gate_calls_running_max', 'draft_collects'] as $k)
    $t("$k is retired (0, 0, 0: nothing reads it)", Thresholds::GATES[$k][2] === 0 && Thresholds::GATES[$k][4] === 0 && str_contains(Thresholds::GATES[$k][7], '#1014 move 5014'));

// 8. no records, no reading: not measured, never paused
$pdo->exec('DELETE FROM control_ticket_sessions'); $pdo->exec("DELETE FROM search_index_state");
UsageMeter::forget(); $r = UsageMeter::report($pdo);
$t('nothing recorded: not measured (null), not paused', $r['pct'] === null && !$r['paused'], $r);

echo "usage-meter: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
