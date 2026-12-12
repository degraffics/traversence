<?php
// app/lib/FlowMeasures.php — the operating model's measures (decisions/0183 §4.6, §9 and its note of 2026-12-12 (afternoon), items 1–3,
// 5 and 7; ticket #1126 r4). Read from what the system already records, never typed in:
//   - every open ticket's three separate fields: priority (Critical, Urgent, Due, Routine), stage (Plan, Build, Implement, Confirm) and
//     condition (Moving; Delayed with its reason; Escalated), each condition with its entry trigger, exit event and expected time;
//   - stage timing per ticket from its moves (control_gauge_task_moves), with Delayed and Escalated time counted apart (the condition
//     ledger, control_ticket_conditions), against each priority×stage's expected time: the note's table 2 as seeds, replaced by the
//     measured norm (the median of the last NORM_DAYS' finished stages at that priority) once NORM_MIN are in;
//   - cost per Done by kind and model (FlowGuard::calls and outcomes: every task call's kind, model, status and cost);
//   - the daily trends (§9): Done per day, cost per Done, repeat failure causes, escalations, guard-rail trips, rollbacks, queue size;
//     and "spinning" when Done stops rising while cost per Done stops falling, or a cause repeats.
// A stage or condition past its expected time, and spinning, are guard-rail trips to the COO's lane (FlowGuard::trip; move 10379, and
// move 10368: to the lanes, never the Founder). They pause nothing: pausing a slow ticket only makes it slower (0183 §1.3); the trip
// records it on the ticket and opens one ticket for the cause, as every trip does. watch() runs after every call's outcome
// (FlowGuard::sweep, from TaskCall::onRecord: an event, R38) and when Operations is opened.
declare(strict_types=1);

final class FlowMeasures
{
    public const STAGES = ['planning' => 'Plan', 'building' => 'Build', 'implementation' => 'Implement', 'confirmation' => 'Confirm'];
    public const PRIOS = [1 => 'Critical', 2 => 'Urgent', 3 => 'Due', 4 => 'Routine'];
    /** The note's table 2, minutes a stage may take at each priority (Critical, Urgent, Due, Routine): seeds, never a hold on ready work. */
    public const SEED = ['planning' => [5, 15, 60, 240], 'building' => [15, 30, 120, 480], 'implementation' => [15, 30, 120, 480], 'confirmation' => [5, 15, 60, 240]];
    /** Accept and start to Done, for the view (Due: its date; queue order where none). */
    public const ACCEPT = [1, 15, null, null];
    public const TOTAL = [45, 120, null, 1440];
    /** The note's table 3. Escalated is seeded by priority; Delayed has no seed (its measured norm only). */
    public const CONDS = [
        'moving' => ['Moving', 'a stage\'s call starts', 'its exit gate passes (next stage) or another condition starts', 'the stage\'s time (table 2)'],
        'delayed:capacity' => ['Delayed: capacity', 'real capacity is short (0183 §4.5: the plan\'s usage or the API balance)', 'the event that frees it', 'measured norm (no seed)'],
        'delayed:claim' => ['Delayed: claim', 'another release holds an in-scope file or part (§6)', 'the holder checks in (live and byte-checked)', 'the holder\'s claim-to-live norm (r5)'],
        'delayed:event' => ['Delayed: named event', 'a step only a named event can verify (a live-only Done-when item)', 'that event', 'measured norm (no seed; r5)'],
        'escalated' => ['Escalated', '§7\'s triggers: two failures in one stage, a guard-rail trip, a lost call, a held gate', '"Escalation done: …" recorded (its help request answered, or the trip\'s ticket closed)', 'Critical 30 min; Urgent 2 h; Due and Routine 1 day'],
    ];
    public const ESCALATED = [1 => 30, 2 => 120, 3 => 1440, 4 => 1440];
    public const NORM_MIN = 5;
    public const NORM_DAYS = 30;
    /** A stage or condition passed in under a minute is a code move, not work: it never makes a norm (else instant moves set one near 0). */
    public const MIN_SPAN_S = 60;
    public const LEDGER = 'control_ticket_conditions';
    /** Only stages and conditions entered from this moment are watched: what was open when r4 went live is shown, never tripped. */
    public const WATCH_FROM = 'flow:watch_from';
    public const SLOW = 'guard:s:';   // a timing trip's key: FlowGuard::pausedWhy reads only guard:t: and guard:k:, so it pauses nothing

    /** Tests: the clock. */
    public static $now = null;
    private static $memo = [];
    public static function now(): int { return self::$now ?? time(); }
    public static function forget(): void { self::$memo = []; }

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . self::LEDGER . ' (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
            cond VARCHAR(20) NOT NULL, why VARCHAR(300) NOT NULL DEFAULT \'\', start_at DATETIME NOT NULL, end_at DATETIME NULL, KEY task (task_id, end_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    private static function ts(?string $s): ?int { return $s === null || $s === '' ? null : (int) strtotime($s . ' UTC'); }
    private static function dt(int $t): string { return gmdate('Y-m-d H:i:s', $t); }
    public static function prio($r): int { $p = (int) ($r['priority'] ?? 0); return isset(self::PRIOS[$p]) ? $p : 4; }

    // ---- the condition ------------------------------------------------------------------------------------------------------------------

    /**
     * Each open ticket's condition now: id => ['cond' => moving|delayed:capacity|escalated, 'why', 'since' (UTC) | null], read in three
     * queries for all of them: a guard-rail pause on it or its open help request is Escalated (0183 §7), a capacity wait is Delayed
     * (TaskCall::delayed, §4.5). Claim and named-event waits come with r5 (§6 claims; the AFTER audit's events).
     */
    public static function conditions(PDO $pdo, array $ids): array
    {
        $out = []; foreach ($ids as $i) $out[(int) $i] = ['cond' => 'moving', 'why' => '', 'since' => null];
        if (!$ids) return $out;
        try { foreach ($pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'delayed:%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $i = (int) substr((string) $k, 8); $d = json_decode((string) $v, true);
            if (isset($out[$i]) && is_array($d)) $out[$i] = ['cond' => 'delayed:capacity', 'why' => 'its ' . (string) ($d['kind'] ?? '') . ' call waits for capacity: ' . mb_substr((string) ($d['why'] ?? ''), 0, 200), 'since' => (string) ($d['at'] ?? '') ?: null];
        } } catch (Throwable $x) {}
        try { foreach ($pdo->query("SELECT task_id, MIN(at) a, COUNT(*) n FROM control_ticket_sessions WHERE kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%' GROUP BY task_id")->fetchAll(PDO::FETCH_ASSOC) as $h) {
            $i = (int) $h['task_id']; if (isset($out[$i])) $out[$i] = ['cond' => 'escalated', 'why' => (int) $h['n'] . ' open help request' . ((int) $h['n'] === 1 ? '' : 's') . ' with the escalation flow (0182 §2.4)', 'since' => (string) $h['a']];
        } } catch (Throwable $x) {}
        try { foreach ($pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'guard:t:%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            $i = (int) substr((string) $k, 8); $g = json_decode((string) $v, true);
            if (isset($out[$i]) && is_array($g)) $out[$i] = ['cond' => 'escalated', 'why' => 'paused by a guard rail: ' . mb_substr((string) ($g['why'] ?? ''), 0, 200) . ' (#' . (int) ($g['cause'] ?? 0) . ' finds the cause)', 'since' => (string) ($g['at'] ?? '') ?: null];
        } } catch (Throwable $x) {}
        return $out;
    }

    /**
     * The ledger follows the conditions: a condition that started gets its row (from when it started), one that ended is closed now.
     * So the time in each condition is measured apart from the stage's (note item 3). Returns the rows opened and closed. Never throws.
     */
    public static function sync(PDO $pdo, array $rows): array
    {
        $ch = [];
        try {
            self::ensure($pdo);
            $ids = array_map(fn ($r) => (int) $r['id'], $rows);
            $now = self::conditions($pdo, $ids);
            $open = [];
            foreach ($pdo->query('SELECT id, task_id, cond, start_at FROM ' . self::LEDGER . ' WHERE end_at IS NULL')->fetchAll(PDO::FETCH_ASSOC) as $l) $open[(int) $l['task_id']] = $l;
            $close = $pdo->prepare('UPDATE ' . self::LEDGER . ' SET end_at = ? WHERE id = ?');
            $add = $pdo->prepare('INSERT INTO ' . self::LEDGER . ' (task_id, cond, why, start_at) VALUES (?, ?, ?, ?)');
            foreach ($open as $i => $l) {   // closed tickets and ended conditions
                if (isset($now[$i]) && $now[$i]['cond'] === (string) $l['cond']) continue;
                $close->execute([self::dt(self::now()), (int) $l['id']]); $ch[] = '-' . $i . ':' . $l['cond']; unset($open[$i]);
            }
            foreach ($now as $i => $c) {
                if ($c['cond'] === 'moving' || isset($open[$i])) continue;
                $since = self::ts($c['since']); $since = $since !== null && $since <= self::now() ? $since : self::now();
                $add->execute([$i, $c['cond'], mb_substr($c['why'], 0, 300), self::dt($since)]); $ch[] = '+' . $i . ':' . $c['cond'];
            }
        } catch (Throwable $x) { error_log('flow measures sync: ' . $x->getMessage()); }
        return $ch;
    }

    // ---- stage timing -------------------------------------------------------------------------------------------------------------------

    /** Pure: minutes of [$a, $b) not covered by the condition spans [[start, end|null]] (Delayed and Escalated counted apart). */
    public static function active(int $a, int $b, array $conds, int $now): float
    {
        $off = 0;
        foreach ($conds as [$s, $e]) { $e = $e ?? $now; $lo = max($a, $s); $hi = min($b, $e); if ($hi > $lo) $off += $hi - $lo; }
        return max(0, $b - $a - $off) / 60;
    }

    /**
     * Each ticket's stage spans: id => [[stage, start, end|null], …] from its creation and its moves (control_gauge_task_moves), and its
     * condition spans: id => [[start, end|null, cond]]. $ids [] reads every ticket with a move in the last NORM_DAYS.
     */
    public static function spans(PDO $pdo, array $ids = []): array
    {
        $key = 'spans:' . implode(',', $ids); if (isset(self::$memo[$key])) return self::$memo[$key];
        self::ensure($pdo);
        $since = self::dt(self::now() - self::NORM_DAYS * 86400);
        $in = $ids ? 'id IN (' . implode(',', array_map('intval', $ids)) . ')' : 'id IN (SELECT DISTINCT task_id FROM control_gauge_task_moves WHERE at >= ' . $pdo->quote($since) . ')';
        $t = [];
        foreach ($pdo->query("SELECT id, at, stage, priority, cleared_at, undone_at FROM control_gauge_tasks WHERE kind = 'fix' AND $in")->fetchAll(PDO::FETCH_ASSOC) as $r) $t[(int) $r['id']] = $r;
        if (!$t) return self::$memo[$key] = [[], [], []];
        $list = implode(',', array_keys($t));
        $mv = []; foreach ($pdo->query("SELECT task_id, at, from_stage, to_stage FROM control_gauge_task_moves WHERE task_id IN ($list) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $m) $mv[(int) $m['task_id']][] = $m;
        $cd = []; foreach ($pdo->query('SELECT task_id, cond, start_at, end_at FROM ' . self::LEDGER . " WHERE task_id IN ($list) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $c) $cd[(int) $c['task_id']][] = [self::ts($c['start_at']), self::ts($c['end_at']), (string) $c['cond']];
        $sp = [];
        foreach ($t as $i => $r) {
            $end = self::ts($r['cleared_at'] ?? null) ?? self::ts($r['undone_at'] ?? null);
            $ms = $mv[$i] ?? []; $cur = $ms ? (string) $ms[0]['from_stage'] : (string) $r['stage']; $at = self::ts($r['at']) ?? self::now();
            foreach ($ms as $m) { $sp[$i][] = [$cur, $at, self::ts($m['at'])]; $cur = (string) $m['to_stage']; $at = (int) self::ts($m['at']); }
            $sp[$i][] = [$cur, $at, $end];
        }
        return self::$memo[$key] = [$sp, $cd, $t];
    }

    /**
     * The expected minutes for a stage at a priority: ['min', 'from' (seed|measured), 'n']. Measured: the median active minutes of that
     * priority's stages finished in the last NORM_DAYS, once NORM_MIN are in; until then the note's seed.
     */
    public static function expected(PDO $pdo, int $prio, string $stage): array
    {
        $seed = self::SEED[$stage][$prio - 1] ?? null;
        if (!isset(self::$memo['norms'])) {
            $n = []; [$sp, $cd, $t] = self::spans($pdo);
            foreach ($sp as $i => $ss) foreach ($ss as [$s, $a, $b]) if ($b !== null && isset(self::SEED[$s]) && $b - $a >= self::MIN_SPAN_S && $b >= self::now() - self::NORM_DAYS * 86400)
                $n[self::prio($t[$i]) . ':' . $s][] = self::active($a, $b, $cd[$i] ?? [], self::now());
            self::$memo['norms'] = $n;
        }
        $v = self::$memo['norms'][$prio . ':' . $stage] ?? [];
        if (count($v) >= self::NORM_MIN) { sort($v); $c = count($v); $m = $c % 2 ? $v[intdiv($c, 2)] : ($v[$c / 2 - 1] + $v[$c / 2]) / 2; return ['min' => round($m, 1), 'from' => 'measured', 'n' => $c]; }
        return ['min' => $seed, 'from' => 'seed', 'n' => count($v)];
    }

    /** A condition's expected minutes: Escalated seeded by priority, a Delayed reason by its measured norm only (null until then). */
    public static function condExpected(PDO $pdo, string $cond, int $prio): ?float
    {
        if (!isset(self::$memo['cnorm'])) {
            $n = []; try { self::ensure($pdo); foreach ($pdo->query('SELECT cond, TIMESTAMPDIFF(SECOND, start_at, end_at) s FROM ' . self::LEDGER . ' WHERE end_at IS NOT NULL AND TIMESTAMPDIFF(SECOND, start_at, end_at) >= ' . self::MIN_SPAN_S . ' AND end_at >= ' . $pdo->quote(self::dt(self::now() - self::NORM_DAYS * 86400)))->fetchAll(PDO::FETCH_ASSOC) as $r) $n[(string) $r['cond']][] = (int) $r['s'] / 60; } catch (Throwable $x) {}
            self::$memo['cnorm'] = $n;
        }
        $v = self::$memo['cnorm'][$cond] ?? [];
        if (count($v) >= self::NORM_MIN) { sort($v); $c = count($v); return round($c % 2 ? $v[intdiv($c, 2)] : ($v[$c / 2 - 1] + $v[$c / 2]) / 2, 1); }
        return $cond === 'escalated' ? (float) self::ESCALATED[$prio] : null;
    }

    /**
     * Every open ticket in a stage, slowest against its norm first: [id, what, prio, stage, stage_min (active), expected, from, cond, why,
     * cond_min, cond_expected, over (stage|condition|'')], plus its stage's entry time.
     */
    public static function board(PDO $pdo): array
    {
        $rows = self::open($pdo); if (!$rows) return [];
        $ids = array_map(fn ($r) => (int) $r['id'], $rows);
        $cond = self::conditions($pdo, $ids);
        [$sp, $cd] = self::spans($pdo, $ids); $now = self::now(); $out = [];
        foreach ($rows as $r) {
            $i = (int) $r['id']; $last = $sp[$i] ? end($sp[$i]) : [(string) $r['stage'], $now, null]; [$sg, $a] = $last;
            if (!isset(self::STAGES[$sg])) continue;
            $p = self::prio($r); $e = self::expected($pdo, $p, $sg); $m = self::active($a, $now, $cd[$i] ?? [], $now);
            $c = $cond[$i]; $cs = self::ts($c['since']); $cm = $c['cond'] !== 'moving' && $cs !== null ? max(0, $now - $cs) / 60 : 0.0;
            $ce = $c['cond'] !== 'moving' ? self::condExpected($pdo, $c['cond'], $p) : null;
            $over = $c['cond'] === 'moving' && $e['min'] !== null && $m > $e['min'] ? 'stage' : ($ce !== null && $cm > $ce ? 'condition' : '');
            $out[] = ['id' => $i, 'what' => (string) $r['what'], 'prio' => $p, 'stage' => $sg, 'since' => self::dt($a), 'min' => round($m, 1), 'expected' => $e['min'], 'from' => $e['from'],
                'cond' => $c['cond'], 'why' => $c['why'], 'cond_min' => round($cm, 1), 'cond_expected' => $ce, 'over' => $over, 'entered' => $a];
        }
        usort($out, fn ($x, $y) => [$x['over'] === '', $x['prio'], -$x['min']] <=> [$y['over'] === '', $y['prio'], -$y['min']]);
        return $out;
    }

    private static function open(PDO $pdo): array
    {
        try { return $pdo->query("SELECT id, what, stage, priority, at FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND stage IN ('planning', 'building', 'implementation', 'confirmation') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); }
        catch (Throwable $x) { return []; }
    }

    // ---- the watch: past its time is a trip to its lane -------------------------------------------------------------------------------

    /**
     * After every call's outcome (FlowGuard::sweep) and when Operations opens: the ledger synced; a stage or condition entered since
     * WATCH_FROM and past its expected time trips the guard rail to the COO's lane, once per ticket and stage (or condition); spinning
     * (§9) trips once. A timing trip pauses nothing. Its key is freed when the ticket leaves that stage or condition, so a later one
     * can trip again. Returns the keys tripped. Never throws.
     */
    public static function watch(PDO $pdo): array
    {
        $done = [];
        try {
            require_once __DIR__ . '/FlowGuard.php';
            self::forget(); FlowGuard::forget();
            $rows = self::open($pdo); self::sync($pdo, $rows);
            $from = self::watchFrom($pdo);
            $board = self::board($pdo); $live = [];
            foreach ($board as $b) {
                $k = self::SLOW . $b['id'] . ':' . ($b['over'] === 'condition' ? $b['cond'] : $b['stage']);
                if ($b['over'] === 'stage') $live[$k] = true;
                if ($b['over'] === 'condition') $live[$k] = true;
                if ($b['over'] === '' || FlowGuard::get($pdo, $k)) continue;
                $since = $b['over'] === 'stage' ? (int) $b['entered'] : (int) (self::ts(self::condSince($pdo, $b['id'])) ?? 0);
                if ($since < $from) continue;   // open before r4 went live: shown on Operations, never tripped
                $p = self::PRIOS[$b['prio']];
                $why = $b['over'] === 'stage'
                    ? sprintf('%s at %s for %s min of work (Delayed and Escalated time apart), past its expected %s min (%s, %s)', $p, self::STAGES[$b['stage']], self::n($b['min']), self::n((float) $b['expected']), $b['from'] === 'measured' ? 'the measured norm' : 'the seed from 0183\'s table 2', 'note of 2026-12-12 items 2, 5')
                    : sprintf('%s for %s min, past its expected %s min (%s ticket; 0183\'s note, item 3): %s', self::CONDS[$b['cond']][0], self::n($b['cond_min']), self::n((float) $b['cond_expected']), $p, $b['why']);
                FlowGuard::trip($pdo, $k, $b['id'], '', $why, FlowGuard::LANE_FLOW, 'Guard rail: #' . $b['id'] . ' past its ' . ($b['over'] === 'stage' ? self::STAGES[$b['stage']] . ' time' : self::CONDS[$b['cond']][0] . ' time'),
                    'Tripped on #' . $b['id'] . ': ' . $why . '. Nothing is paused (a slow ticket is never held: 0183 §1.3); find why it is slow and resolve it within the ticket\'s terms (rework, or "Escalation done: …", 0183 §7), or record the cause as a check (§8). This ticket is the record of the breach; its own closing is the lane\'s call.');
                $done[] = $k;
            }
            foreach (FlowGuard::all($pdo) as $k => $g) if (str_starts_with($k, self::SLOW) && $k !== self::SLOW . 'spin' && !isset($live[$k])) $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([$k]);   // it moved on: a later stage may trip
            $sp = self::spinning(self::trends($pdo));
            if ($sp !== '' && !FlowGuard::get($pdo, self::SLOW . 'spin')) { FlowGuard::trip($pdo, self::SLOW . 'spin', 0, '', 'the system is spinning: ' . $sp, FlowGuard::LANE_FLOW, 'Guard rail: the system is spinning (0183 §9)',
                'The daily measures (0183 §9, on Operations → Costs, its Flow folds: https://traversence.com/admin/config/costs) show the system spinning: ' . $sp . '. Find the cause and record it as a check (§8); the COO\'s lane handles it and the digest shows it, never the Founder (move 10368). Nothing is paused by this ticket.'); $done[] = self::SLOW . 'spin'; }
            elseif ($sp === '' && FlowGuard::get($pdo, self::SLOW . 'spin')) FlowGuard::settle($pdo, self::SLOW . 'spin', 'the measures no longer show it spinning');
        } catch (Throwable $x) { error_log('flow measures watch: ' . $x->getMessage()); }
        return $done;
    }

    private static function n(float $v): string { return rtrim(rtrim(number_format($v, 1), '0'), '.'); }

    private static function condSince(PDO $pdo, int $id): ?string
    {
        $st = $pdo->prepare('SELECT start_at FROM ' . self::LEDGER . ' WHERE task_id = ? AND end_at IS NULL ORDER BY id DESC LIMIT 1'); $st->execute([$id]);
        $v = $st->fetchColumn(); return $v === false ? null : (string) $v;
    }

    /** When the watch began (set on its first run): stages and conditions entered before it are never tripped. */
    public static function watchFrom(PDO $pdo): int
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([self::WATCH_FROM]); $v = $st->fetchColumn();
        if ($v !== false && (int) $v > 0) return (int) $v;
        $pdo->prepare('INSERT IGNORE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([self::WATCH_FROM, (string) self::now()]);
        return self::now();
    }

    // ---- cost per Done (0183 §4.6, §9) ------------------------------------------------------------------------------------------------

    /**
     * The task calls of the last NORM_DAYS by kind and model: [kind|model => [kind, model, calls, done, failed, usd, per_done]], and the
     * Done tickets' cost: ['tickets' => n, 'usd' => total of their calls, 'per_done' => usd a Done ticket].
     */
    public static function costPerDone(PDO $pdo): array
    {
        require_once __DIR__ . '/FlowGuard.php';
        $model = []; foreach (FlowGuard::calls($pdo) as [, $k, $c, $m]) $model[$c] = $m !== '' ? $m : 'default';
        $by = []; $tick = [];
        foreach (FlowGuard::outcomes($pdo) as [$t, $k, $c, $s, $u]) {
            $key = ($k ?: 'unknown') . '|' . ($model[$c] ?? 'default');
            $b = $by[$key] ?? ['kind' => $k ?: 'unknown', 'model' => $model[$c] ?? 'default', 'calls' => 0, 'done' => 0, 'failed' => 0, 'usd' => 0.0];
            $b['calls']++; if ($s === 'done') $b['done']++; elseif (in_array($s, ['failed', 'timeout', 'refused'], true)) $b['failed']++;
            $b['usd'] += $u; $by[$key] = $b; $tick[$t] = ($tick[$t] ?? 0) + $u;
        }
        foreach ($by as &$b) { $b['usd'] = round($b['usd'], 4); $b['per_done'] = $b['done'] > 0 ? round($b['usd'] / $b['done'], 4) : null; } unset($b);
        uasort($by, fn ($x, $y) => $y['usd'] <=> $x['usd']);
        $done = [];
        if ($tick) { try { $done = array_map('intval', $pdo->query('SELECT id FROM control_gauge_tasks WHERE cleared_at IS NOT NULL AND undone_at IS NULL AND id IN (' . implode(',', array_map('intval', array_keys($tick))) . ')')->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $x) {} }
        $usd = 0.0; foreach ($done as $i) $usd += $tick[$i];
        return ['by' => $by, 'tickets' => count($done), 'usd' => round($usd, 4), 'per_done' => $done ? round($usd / count($done), 4) : null];
    }

    // ---- the daily trends (0183 §9) ---------------------------------------------------------------------------------------------------

    /**
     * The last $days days, oldest first: [day, done, usd (task calls), per_done, repeat (repeated-failure trips), escalations (help
     * requests opened), trips (guard rails), rollbacks, queue (open at the day's end)].
     */
    public static function trends(PDO $pdo, int $days = 14): array
    {
        if (isset(self::$memo['trends' . $days])) return self::$memo['trends' . $days];
        require_once __DIR__ . '/FlowGuard.php';
        $d0 = gmdate('Y-m-d', self::now() - ($days - 1) * 86400); $out = [];
        for ($i = 0; $i < $days; $i++) { $d = gmdate('Y-m-d', (int) strtotime($d0 . ' UTC') + $i * 86400); $out[$d] = ['day' => $d, 'done' => 0, 'usd' => 0.0, 'per_done' => null, 'repeat' => 0, 'escalations' => 0, 'trips' => 0, 'rollbacks' => 0, 'queue' => null]; }
        $q = function (string $sql) use ($pdo) { try { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $x) { return []; } };
        $from = $pdo->quote($d0 . ' 00:00:00');
        foreach ($q("SELECT DATE(cleared_at) d, COUNT(*) n FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at >= $from AND undone_at IS NULL AND (done_how IS NULL OR done_how NOT LIKE 'Consolidated%') GROUP BY DATE(cleared_at)") as $r) if (isset($out[$r['d']])) $out[$r['d']]['done'] = (int) $r['n'];
        foreach (FlowGuard::outcomes($pdo) as [, , , , $u, , $at]) { $d = substr((string) $at, 0, 10); if (isset($out[$d])) $out[$d]['usd'] += $u; }
        foreach ($q("SELECT DATE(at) d, COUNT(*) n FROM control_ticket_sessions WHERE kind = 'question' AND body LIKE 'Help request%' AND at >= $from GROUP BY DATE(at)") as $r) if (isset($out[$r['d']])) $out[$r['d']]['escalations'] = (int) $r['n'];
        foreach ($q("SELECT DATE(at) d, SUM(body LIKE '%repeated failure%') r, COUNT(*) n FROM control_ticket_sessions WHERE kind = 'decision' AND body LIKE 'Guard rail tripped:%' AND at >= $from GROUP BY DATE(at)") as $r) if (isset($out[$r['d']])) { $out[$r['d']]['trips'] = (int) $r['n']; $out[$r['d']]['repeat'] = (int) $r['r']; }
        foreach ($q("SELECT DATE(at) d, COUNT(*) n FROM site_releases WHERE state = 'rolled_back' AND at >= $from GROUP BY DATE(at)") as $r) if (isset($out[$r['d']])) $out[$r['d']]['rollbacks'] = (int) $r['n'];
        foreach ($out as $d => &$o) {
            $o['usd'] = round($o['usd'], 4); $o['per_done'] = $o['done'] > 0 ? round($o['usd'] / $o['done'], 4) : null;
            $end = $pdo->quote($d . ' 23:59:59');
            $r = $q("SELECT COUNT(*) n FROM control_gauge_tasks WHERE kind = 'fix' AND at <= $end AND (cleared_at IS NULL OR cleared_at > $end) AND (undone_at IS NULL OR undone_at > $end)");
            $o['queue'] = $r ? (int) $r[0]['n'] : null;
        } unset($o);
        return self::$memo['trends' . $days] = array_values($out);
    }

    /**
     * Pure: '' or why the system is spinning (§9): the last 3 days against the 3 before, with Done in both: Done per day not rising
     * while cost per Done is not falling; or a failure cause repeating (a repeated-failure trip) in the last 3 days. Read by trend,
     * never against a fixed number.
     */
    public static function spinning(array $days): string
    {
        $n = count($days); if ($n < 6) return '';
        $sum = function (array $s) { $d = array_sum(array_column($s, 'done')); $u = array_sum(array_column($s, 'usd')); return [$d, $d > 0 ? $u / $d : null]; };
        [$dB, $cB] = $sum(array_slice($days, $n - 6, 3)); [$dA, $cA] = $sum(array_slice($days, $n - 3, 3));
        $rep = array_sum(array_column(array_slice($days, $n - 3, 3), 'repeat'));
        if ($rep > 0) return $rep . ' repeated-failure trip' . ($rep === 1 ? '' : 's') . ' in the last 3 days (a cause repeating; it must stay at zero)';
        if ($dB > 0 && $dA > 0 && $cA !== null && $cB !== null && $dA <= $dB && $cA >= $cB && $cA > 0)
            return sprintf('Done in the last 3 days %d (the 3 before %d) is not rising, and cost per Done $%.2f (before $%.2f) is not falling', $dA, $dB, $cA, $cB);
        return '';
    }
}
