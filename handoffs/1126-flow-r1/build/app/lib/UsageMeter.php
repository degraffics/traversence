<?php
// app/lib/UsageMeter.php — the week's Claude usage: the stop acts only on a real signal; the estimate is shown, and stops nothing.
//
// Jason, 2026-12-11 (Tier 5, #1014 move 5014): "Usage is capped at 75% of the weekly Claude total. At 75%, agent task calls and new
// sessions pause until the weekly reset; answers and records already running finish." And, the same day (Tier 5, through the CEO):
// "current usage is at 45% so an arbitrary pause on something that was not actual got it fired": release #526's estimate read the
// week past 75% while his own reading was 48% (13:05 UTC), and no task call started for ten hours. So:
//   - the stop (Thresholds claude_week_stop_pct, 75, Jason's) acts only on a real signal:
//       (a) a Claude call's own weekly rate-limit status ("(limit seven_day … NN%)", outcome.py, from the run's rate_limit_event):
//           "rejected", or "allowed_warning" at or past the stop, until the reset it names (the week's reset when it names none);
//       (b) Jason's own reading (Thresholds & gates → Claude this week) at or past the stop, entered within the last 24 hours
//           (READING_HOLDS) and inside the week in progress. A newer reading under the stop lifts it at once.
//   - the estimate is shown as an estimate and never stops anything: each PM task call's "(cost $x)" (outcome.py, from the run's
//     total_cost_usd) and each session's hand-off spend (queue.py record <id> end --cost <usd>: control_ticket_sessions.cost_usd),
//     from the week's start, divided by the dollars a percent of the newest reading (recorded spend to the reading's moment ÷ his
//     percent). It leaves out his own chats and unrecorded work, so it drifts; each reading's own rate is listed, so the drift shows.
//   - the week: the reset Jason sets (Thresholds claude_week_reset_day and _hour, UTC); else the seven-day reset a call's
//     rate-limit status named; else the earliest cost record of the last seven days.
// At a stop TaskCall::start starts no call (pausedWhy); sessions read the same state from health.php's claude_week and the
// Thresholds page before starting. Calls already running finish.
declare(strict_types=1);

final class UsageMeter
{
    /** Jason's reading of 2026-12-10 ~23:15 UTC, through the CEO (#1014 move 5014; pipeline plan §1): the first calibration. */
    public const SEED = ['pct' => 38.0, 'at' => '2026-12-10 23:15:00', 'by' => 'Jason (his reading, through the CEO; #1014)'];
    public const READINGS = 'claude_week_readings';   // search_index_state: [{pct, at, by}], newest last
    public const COST = '/\(cost \$([0-9]+(?:\.[0-9]+)?)\)/';
    public const LIMIT = '/\(limit (seven_day\w*|five_hour|\w+) (\w+)(?: ([0-9]+(?:\.[0-9]+)?)%)?(?:, resets ([0-9T:\-]+Z))?\)/';
    public const WEEK = 604800;
    /** A reading at or past the stop holds this long (Jason, 2026-12-11: "entered within the last 24 hours"), then it's too old to stop anything. */
    public const READING_HOLDS = 86400;
    /** A test's clock (unix seconds); null is now. */
    public static ?int $now = null;
    private static array $memo = [];

    public static function now(): int { return self::$now ?? time(); }

    /** The recorded readings, oldest first by their own time (the newest reading is the last); the seed when none is stored. */
    public static function readings(PDO $pdo): array
    {
        $r = [];
        try { require_once __DIR__ . '/SearchIndex.php'; $r = json_decode(SearchIndex::state($pdo, self::READINGS), true); } catch (Throwable $x) {}
        $r = is_array($r) && $r ? array_values(array_filter($r, fn ($x) => is_array($x) && isset($x['pct'], $x['at']))) : [];
        if (!$r) return [self::SEED];
        usort($r, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));   // stable: equal times keep the order entered
        return $r;
    }

    /** Jason's new reading: recorded; the stop and the estimate's calibration follow it at once. Returns the reading as stored. */
    public static function addReading(PDO $pdo, float $pct, string $by, ?int $at = null): array
    {
        if ($pct <= 0 || $pct > 100) throw new InvalidArgumentException('A reading is a share of the week, above 0 and at most 100.');
        $at = $at ?? self::now();
        if ($at > self::now() + 300 || $at < self::now() - self::WEEK) throw new InvalidArgumentException('A reading\'s time is within the last seven days.');
        $all = self::readings($pdo);
        $all[] = ['pct' => round($pct, 1), 'at' => gmdate('Y-m-d H:i:s', $at), 'by' => mb_substr($by, 0, 80)];
        $all = array_slice($all, -20);
        require_once __DIR__ . '/SearchIndex.php';
        SearchIndex::setState($pdo, self::READINGS, json_encode($all));
        self::$memo = [];
        return ['pct' => round($pct, 1), 'at' => gmdate('Y-m-d H:i:s', $at), 'by' => mb_substr($by, 0, 80)];
    }

    /** Pure: the cost a record's words carry ("(cost $x)"), else 0. */
    public static function costOf(string $body): float
    {
        return preg_match_all(self::COST, $body, $m) ? (float) end($m[1]) : 0.0;
    }

    /** Pure: the rate-limit status a record carries: [type, status, pct|null, resets unix|null], else null. */
    public static function limitOf(string $body): ?array
    {
        if (!preg_match(self::LIMIT, $body, $m)) return null;
        $r = isset($m[4]) && $m[4] !== '' ? strtotime($m[4]) : false;
        return [$m[1], $m[2], isset($m[3]) && $m[3] !== '' ? (float) $m[3] : null, $r === false ? null : $r];
    }

    /** The cost records in [$from, $to): [[unix, usd], …], oldest first (task-call outcomes and sessions' hand-offs). */
    public static function costs(PDO $pdo, int $from, int $to): array
    {
        $k = 'c' . $from . '-' . $to; if (isset(self::$memo[$k])) return self::$memo[$k];
        $out = [];
        $st = $pdo->prepare("SELECT at, kind, body, cost_usd FROM control_ticket_sessions WHERE at >= ? AND at < ?
            AND ((kind = 'outcome' AND body LIKE '%(cost $%') OR (kind = 'end' AND cost_usd IS NOT NULL)) ORDER BY at, id");
        $st->execute([gmdate('Y-m-d H:i:s', $from), gmdate('Y-m-d H:i:s', $to)]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $usd = $r['kind'] === 'end' ? (float) $r['cost_usd'] : self::costOf((string) $r['body']);
            if ($usd > 0) $out[] = [(int) strtotime($r['at'] . ' UTC'), $usd];
        }
        return self::$memo[$k] = $out;
    }

    public static function spent(PDO $pdo, int $from, int $to): float
    {
        return round(array_sum(array_column(self::costs($pdo, $from, $to), 1)), 2);
    }

    /** The latest rate-limit status in the last week's outcomes: [type, status, pct|null, resets|null, at] or null. */
    public static function limitSignal(PDO $pdo): ?array
    {
        if (array_key_exists('lim', self::$memo)) return self::$memo['lim'];
        $hit = null;
        try {
            $st = $pdo->prepare("SELECT at, body FROM control_ticket_sessions WHERE kind = 'outcome' AND at >= ? AND body LIKE '%(limit %' ORDER BY at DESC, id DESC LIMIT 20");
            $st->execute([gmdate('Y-m-d H:i:s', self::now() - self::WEEK)]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $l = self::limitOf((string) $r['body']); if ($l && str_starts_with($l[0], 'seven_day')) { $hit = array_merge($l, [(int) strtotime($r['at'] . ' UTC')]); break; } }
        } catch (Throwable $x) {}
        return self::$memo['lim'] = $hit;
    }

    /** Pure: the latest weekly reset at or before $t for a set day (1 Monday … 7 Sunday) and hour, UTC. */
    public static function resetBefore(int $t, int $day, int $hour): int
    {
        $d = (int) gmdate('N', $t);
        $at = gmmktime($hour, 0, 0, (int) gmdate('n', $t), (int) gmdate('j', $t) - (($d - $day + 7) % 7), (int) gmdate('Y', $t));
        return $at > $t ? $at - self::WEEK : $at;
    }

    /** The week holding moment $t starts: [unix, how it's known]. */
    public static function weekStart(PDO $pdo, int $t): array
    {
        require_once __DIR__ . '/Thresholds.php';
        $day = 0; $hour = 0;
        try { $day = (int) Thresholds::get($pdo, 'claude_week_reset_day'); $hour = (int) Thresholds::get($pdo, 'claude_week_reset_hour'); } catch (Throwable $x) {}
        if ($day >= 1 && $day <= 7) return [self::resetBefore($t, $day, max(0, min(23, $hour))), 'the reset set in Thresholds'];
        $l = self::limitSignal($pdo);
        if ($l && $l[3]) { $r = (int) $l[3]; while ($r > $t) $r -= self::WEEK; while ($r + self::WEEK <= $t) $r += self::WEEK; return [$r, 'the seven-day reset a call\'s rate-limit status named']; }
        $c = self::costs($pdo, $t - self::WEEK, $t + 1);
        return [$c ? $c[0][0] : $t - self::WEEK, 'the earliest cost record of the last seven days; no reset set yet'];
    }

    /** One reading's calibration: [dollars per percent|null, the week's spend to it, its week's start]. */
    public static function calibrate(PDO $pdo, array $r): array
    {
        $at = (int) strtotime($r['at'] . ' UTC'); [$from] = self::weekStart($pdo, $at);
        $usd = self::spent($pdo, $from, $at + 1);
        return [$usd > 0 && $r['pct'] > 0 ? round($usd / (float) $r['pct'], 4) : null, $usd, $from];
    }

    /** The week now: the estimate (pct), the real signals (signal, reading), and the stop and why (paused, by, why). Never throws. */
    public static function report(PDO $pdo): array
    {
        if (isset(self::$memo['report'])) return self::$memo['report'];
        // pct is the estimate (pct_is says so): it is shown, and never read for the stop
        $out = ['pct' => null, 'pct_is' => 'an estimate from recorded costs: it never stops anything', 'spent_usd' => 0.0, 'usd_per_pct' => null, 'stop_pct' => 75, 'paused' => false, 'by' => '', 'why' => '', 'signal' => null, 'reading' => null];
        try {
            require_once __DIR__ . '/Thresholds.php';
            $now = self::now(); $out['stop_pct'] = (float) Thresholds::get($pdo, 'claude_week_stop_pct');
            [$from, $how] = self::weekStart($pdo, $now);
            $out['week_from'] = gmdate('Y-m-d H:i', $from) . ' UTC'; $out['week_how'] = $how; $out['resets'] = gmdate('Y-m-d H:i', $from + self::WEEK) . ' UTC';
            $out['spent_usd'] = self::spent($pdo, $from, $now + 1);
            $cal = []; foreach (self::readings($pdo) as $r) { [$per, $usd] = self::calibrate($pdo, $r); $cal[] = $r + ['usd' => $usd, 'usd_per_pct' => $per]; }
            $out['readings'] = $cal;
            $use = null; foreach (array_reverse($cal) as $c) if ($c['usd_per_pct']) { $use = $c; break; }
            if ($use) { $out['usd_per_pct'] = $use['usd_per_pct']; $out['pct'] = round($out['spent_usd'] / $use['usd_per_pct'], 1); }
            // The real signals, and only they, stop (Jason, 2026-12-11). (a) a call's own weekly rate-limit status, while it holds:
            // until the reset it names, or, naming none, while its record is in the week in progress.
            $pc = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
            $l = self::limitSignal($pdo);
            $live = $l && ($l[3] ? $l[3] > $now : $l[4] >= $from);
            if ($live) $out['signal'] = ['type' => $l[0], 'status' => $l[1], 'pct' => $l[2], 'at' => gmdate('Y-m-d H:i', $l[4]) . ' UTC'];
            // (b) Jason's newest reading, while it's fresh: entered within READING_HOLDS and inside the week in progress.
            $rd = $cal ? end($cal) : null; $rt = $rd ? (int) strtotime($rd['at'] . ' UTC') : 0;
            if ($rd) $out['reading'] = ['pct' => (float) $rd['pct'], 'at' => substr((string) $rd['at'], 0, 16) . ' UTC', 'by' => (string) ($rd['by'] ?? ''),
                'in_week' => $rt >= $from && $rt <= $now + 300, 'fresh' => $rt >= $from && $rt > $now - self::READING_HOLDS && $rt <= $now + 300];
            $tail = '%, Jason 2026-12-11): new task calls and sessions wait for ';
            if ($live && ($l[1] === 'rejected' || ($l[1] === 'allowed_warning' && $l[2] !== null && $l[2] >= $out['stop_pct']))) {
                $until = $l[3] ? gmdate('Y-m-d H:i', $l[3]) . ' UTC' : $out['resets'];
                $out['paused'] = true; $out['by'] = 'signal';
                $out['why'] = ($l[1] === 'rejected' ? 'Claude usage this week is at its limit' : 'Claude usage this week is at ' . $pc($l[2]) . '%')
                    . ' by Claude\'s own count (a call\'s rate-limit status at ' . $out['signal']['at'] . ': ' . $l[0] . ' ' . $l[1] . '), at or past its stop (' . $pc($out['stop_pct'])
                    . $tail . 'the weekly reset (' . $until . '); calls already running finish';
            } elseif ($rd && $out['reading']['fresh'] && (float) $rd['pct'] >= $out['stop_pct']) {
                $out['paused'] = true; $out['by'] = 'reading';
                $out['why'] = 'Claude usage this week is at ' . $pc($rd['pct']) . '% by the reading entered for ' . $out['reading']['at'] . ', at or past its stop (' . $pc($out['stop_pct'])
                    . $tail . 'the weekly reset (' . $out['resets'] . '), a newer reading under the stop, or ' . gmdate('Y-m-d H:i', $rt + self::READING_HOLDS)
                    . ' UTC (a reading holds 24 hours); calls already running finish';
            }
        } catch (Throwable $x) { $out['error'] = mb_substr($x->getMessage(), 0, 200); error_log('usage meter: ' . $x->getMessage()); }
        return self::$memo['report'] = $out;
    }

    /** '' while agent work may start, else why not (TaskCall::start). */
    public static function pausedWhy(PDO $pdo): string
    {
        $r = self::report($pdo);
        return $r['paused'] ? 'paused: ' . $r['why'] : '';
    }

    // ---- the queue's flow (Jason, 2026-12-12, #1126: "a cap on calls running at once and on spend per hour … agents use usage only where
    // needed, and the queue resolves as fast as the system allows; a call with no usage available halts that ticket's request and delays it
    // until work can resume, never breaking the system"). Set by code from Thresholds, never by a session: TaskCall::start asks capacityWhy
    // before it sends a call; a call it holds is Delayed (TaskCall::delay) and starts by itself when capacity returns (TaskCall::resumeDelayed).

    /** The model and effort ladder a call kind's Thresholds step names (task_tier_<kind>): the cheapest model that does the step well. */
    public const TIERS = [1 => ['haiku', 'low'], 2 => ['sonnet', 'low'], 3 => ['sonnet', 'medium'], 4 => ['opus', 'medium'], 5 => ['opus', 'high']];
    /** A running call's expected cost when no cost is recorded yet (dollars). */
    public const EXPECT_USD = 1.0;

    /** A call kind's [model alias, effort, step] from Thresholds (task_tier_<kind>); Sonnet, medium for a kind it doesn't name. Never throws. */
    public static function modelFor(PDO $pdo, string $kind): array
    {
        $n = 3;
        try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, 'task_tier_' . $kind); if ($v !== null) $n = max(1, min(5, (int) $v)); } catch (Throwable $x) {}
        return [self::TIERS[$n][0], self::TIERS[$n][1], $n];
    }

    /** The task calls running now: [[ticket, as], …] (a ticket's session names its call while it runs, TaskCall::start). */
    public static function running(PDO $pdo): array
    {
        try { return array_map(fn ($r) => [(int) $r['id'], (string) $r['session']], $pdo->query("SELECT id, session FROM control_gauge_tasks WHERE session LIKE 'PM task call (%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC)); }
        catch (Throwable $x) { return []; }
    }

    /** What a call is expected to cost: the mean of the last 20 task calls' recorded costs, else EXPECT_USD. */
    public static function expected(PDO $pdo): float
    {
        try {
            $st = $pdo->query("SELECT body FROM control_ticket_sessions WHERE kind = 'outcome' AND body LIKE 'Task call %(cost $%' ORDER BY id DESC LIMIT 20");
            $c = array_filter(array_map(fn ($b) => self::costOf((string) $b), $st->fetchAll(PDO::FETCH_COLUMN)), fn ($v) => $v > 0);
            return $c ? round(array_sum($c) / count($c), 2) : self::EXPECT_USD;
        } catch (Throwable $x) { return self::EXPECT_USD; }
    }

    /**
     * Pure: the hour's budget. $ceiling (Thresholds task_spend_hour_usd); the pace that lasts to the reset: (stop − pct now) × dollars a
     * percent ÷ hours to the reset, when pct now and the calibration are known. Returns [budget, paced|null].
     */
    public static function budget(float $ceiling, ?float $pctNow, ?float $usdPerPct, float $stop, int $now, int $resets): array
    {
        if ($pctNow === null || $usdPerPct === null || $usdPerPct <= 0) return [round($ceiling, 2), null];
        $hours = max(1.0, ($resets - $now) / 3600);
        $paced = round(max(0.0, ($stop - $pctNow) * $usdPerPct) / $hours, 2);
        return [round(min($ceiling, $paced), 2), $paced];
    }

    /** The flow now: running calls and the cap; the last hour's spend, what running calls are expected to cost, and the budget. Never throws. */
    public static function flow(PDO $pdo): array
    {
        $out = ['running' => 0, 'cap' => 4, 'hour_usd' => 0.0, 'reserved_usd' => 0.0, 'expected_usd' => self::EXPECT_USD, 'ceiling_usd' => 15.0, 'paced_usd' => null, 'budget_usd' => 15.0, 'pct_now' => null, 'pct_from' => ''];
        try {
            require_once __DIR__ . '/Thresholds.php';
            $now = self::now(); $r = self::report($pdo);
            $out['running'] = count(self::running($pdo));
            $out['cap'] = max(1, (int) Thresholds::get($pdo, 'task_calls_running_max'));
            $out['ceiling_usd'] = (float) Thresholds::get($pdo, 'task_spend_hour_usd');
            $out['hour_usd'] = self::spent($pdo, $now - 3600, $now + 1);
            $out['expected_usd'] = self::expected($pdo);
            $out['reserved_usd'] = round($out['running'] * $out['expected_usd'], 2);
            // pct now: the newest real reading in the week (a call's seven_day status with its share, or Jason's own reading), plus the cost since
            [$from] = self::weekStart($pdo, $now); $best = null;
            $l = self::limitSignal($pdo); if ($l && $l[2] !== null && $l[4] >= $from) $best = [(float) $l[2], (int) $l[4], 'a call\'s seven_day rate-limit status'];
            $rd = $r['reading'] ?? null; if ($rd) { $rt = (int) strtotime(str_replace(' UTC', '', (string) $rd['at']) . ' UTC'); if ($rt >= $from && (!$best || $rt > $best[1])) $best = [(float) $rd['pct'], $rt, 'Jason\'s reading']; }
            $per = $r['usd_per_pct'] !== null ? (float) $r['usd_per_pct'] : null;
            if ($best) { $out['pct_now'] = round($best[0] + ($per ? self::spent($pdo, $best[1] + 1, $now + 1) / $per : 0.0), 1); $out['pct_from'] = $best[2] . ' at ' . gmdate('Y-m-d H:i', $best[1]) . ' UTC'; }
            [$out['budget_usd'], $out['paced_usd']] = self::budget($out['ceiling_usd'], $out['pct_now'], $per, (float) $r['stop_pct'], $now, $from + self::WEEK);
        } catch (Throwable $x) { $out['error'] = mb_substr($x->getMessage(), 0, 200); error_log('usage flow: ' . $x->getMessage()); }
        return $out;
    }

    /** A usage stop with no reset named holds new calls this long (seconds): a real signal, Claude's own refusal, never an estimate. */
    public const HOLD_S = 900;
    public const HOLD = 'claude_usage_hold';

    /** A call Claude's usage limit stopped (TaskCall::onUsageStopped): new calls wait until the reset it named ($resets), else HOLD_S. Returns the moment. */
    public static function hold(PDO $pdo, int $resets, string $why): int
    {
        $now = self::now(); $until = $resets > $now ? min($resets, $now + self::WEEK) : $now + self::HOLD_S;
        $h = self::held($pdo); if ($h && (int) $h['until'] > $until) $until = (int) $h['until'];
        try { require_once __DIR__ . '/SearchIndex.php'; SearchIndex::setState($pdo, self::HOLD, json_encode(['until' => $until, 'why' => mb_substr($why, 0, 90), 'at' => gmdate('Y-m-d H:i', $now)])); } catch (Throwable $x) { error_log('usage hold: ' . $x->getMessage()); }
        return $until;
    }

    /** The usage hold in force: ['until', 'why', 'at'], or null once its moment has passed (or none). */
    public static function held(PDO $pdo): ?array
    {
        try { require_once __DIR__ . '/SearchIndex.php'; $h = json_decode((string) SearchIndex::state($pdo, self::HOLD), true); } catch (Throwable $x) { return null; }
        return is_array($h) && (int) ($h['until'] ?? 0) > self::now() ? $h : null;
    }

    /** The words that mark a capacity wait (TaskCall::isCapacity reads them): the week's stop, the running cap, the hour's budget. */
    public const CAPACITY = '/^(?:paused: Claude usage|delayed: (?:the running cap|the hour\'s budget))/';

    /** '' when a call of $kind may start now, else why not, starting "paused: " (the week's stop) or "delayed: " (the cap or the budget). Never throws. */
    public static function capacityWhy(PDO $pdo, string $kind = ''): string
    {
        if (($p = self::pausedWhy($pdo)) !== '') return $p;
        if (($h = self::held($pdo)) !== null) return 'paused: Claude usage limit stopped ' . $h['why'] . ' at ' . $h['at'] . ' UTC: new task calls wait until ' . gmdate('Y-m-d H:i', (int) $h['until']) . ' UTC (the reset it named, else ' . intdiv(self::HOLD_S, 60) . ' minutes), then the Delayed tickets start, the highest priority first (#1126)';
        $f = self::flow($pdo); $usd = fn ($v) => '$' . number_format((float) $v, 2);
        if ($f['running'] >= $f['cap'])
            return 'delayed: the running cap: ' . $f['running'] . ' task calls are running, the most at once (Thresholds task_calls_running_max ' . $f['cap'] . ', Jason 2026-12-12, #1126); it starts when one ends';
        if ($f['hour_usd'] + $f['reserved_usd'] + $f['expected_usd'] > $f['budget_usd'] && ($f['hour_usd'] > 0 || $f['running'] > 0))
            return 'delayed: the hour\'s budget: ' . $usd($f['hour_usd']) . ' recorded in the last hour and ' . $usd($f['reserved_usd']) . ' expected from ' . $f['running'] . ' running, with ' . $usd($f['expected_usd'])
                . ' more, passes ' . $usd($f['budget_usd']) . ' (' . ($f['paced_usd'] !== null && $f['paced_usd'] < $f['ceiling_usd'] ? 'the pace that lasts to the weekly reset, from ' . $f['pct_from'] . ' at ' . $f['pct_now'] . '%' : 'Thresholds task_spend_hour_usd')
                . ', Jason 2026-12-12, #1126); it starts as the hour\'s spend falls';
        return '';
    }

    /** Forget what this request measured (a test, or after a new reading). */
    public static function forget(): void { self::$memo = []; }
}
