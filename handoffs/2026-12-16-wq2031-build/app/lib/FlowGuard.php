<?php
// app/lib/FlowGuard.php — guard rails that trip on harm, not volume (#1126 r3; decisions/0183 §5, Jason's ruling of 2026-12-12 ~10:35 UTC,
// move 10332: "the allocation for resources and funds needs specific guard rails to keep overspending or out of bounds processes or
// routines from causing our system/platform harm").
//
// No fixed cap holds work (0183 §1.3). A guard rail trips only on harm, measured against the system's own records:
//   - a runaway loop: one kind of task call started on a ticket again and again with no stage move (more than twice its kind's measured
//     calls per ticket, and at least Thresholds guard_loop_calls);
//   - a repeated failure: the same kind of call failing (not the machinery's, and not a verify's verdict, which starts its rework) on
//     guard_kind_fails different tickets in a row;
//   - a call costing more than guard_cost_x (2×, 0183 §5) its kind's median cost per done call (a norm needs NORM_MIN samples, and until then
//     no single call trips on cost); #1222: scaled by the files its ticket's scope names (the median cost per scope file times its count),
//     the flat median only when the scope names none or too few calls have a count; sweep() lifts such a pause once the call is within it;
//   - a ticket's calls together costing more than guard_cost_x (2×) the sum of its calls' kind norms (#1126 r7, Jason's Tier 5 "Yes" of
//     2026-12-12 ~18:16 UTC; moves 10332, 10368): each kind's norm is its measured median cost per done call once it has NORM_MIN, else
//     the kind's own limit in TaskCall::KINDS (apply $7.50, verify $2.50 …) as its seed (0183's note of 2026-12-12: expectations are seeds,
//     replaced by measured norms; #1201: the seed stays the floor of a measured norm, each call is measured without itself, and only the
//     calls since the ticket's last lifted pause count). It replaced one flat norm for every ticket (the median of done tickets' totals, $0.20 on 12-12), which
//     paused nearly every proving-set ticket for doing ordinary work (#1200 at $3.32, cause #1211). sweep() re-measures the ticket-cost
//     pauses on every call's outcome, on a release's Live event (ReleaseWatch::onLive) and on the queue's drain (queue_drain_tick), and
//     the pause itself re-measures before it refuses a start (pausedWhy), lifting those no longer over (#1126 r8: a pause waiting only on a
//     call's outcome held the calls that would end it);
//   - the API balance's floor reached, or the allocations set aside from it over the balance (ApiBalance; money()).
// A trip pauses only the offender (that ticket, or that kind of call), records why on it, and opens one ticket for the cause in its lane:
// flow in the COO's (the Project Manager's lane, TeamRunner tier4-ops), money in the CFO's (the Accounting Manager's lane). Never the
// Founder (move 10368). TaskCall::start refuses a paused offender with "paused: guard rail …": that is not a capacity wait (never Delayed),
// not a failure and no help request. The pause lifts when the cause's ticket closes (sweep(), on every call's outcome, a release's Live event and
// the drain, and on the next start); the money tickets close by themselves once the balance is above the floor and the allocations fit.
// State: site_release_settings 'guard:t:<ticket>', 'guard:k:<kind>', 'guard:m:floor', 'guard:m:over' = {why, at, cause, offender, kind}.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class FlowGuard
{
    public const BY = 'system · Guard rails';
    public const PAUSED = 'paused: guard rail';
    /** A norm is measured from at least this many records; until then nothing trips on it. */
    public const NORM_MIN = 5;
    public const NORM_DAYS = 30;
    public const LANE_FLOW = 'project-manager';      // the COO's lane (TeamRunner tier4-ops: the Project Manager's and Customer Service Manager's lanes)
    public const LANE_MONEY = 'accounting-manager';  // the CFO's lane (TeamRunner tier4-money)
    /** #1211: the cause ticket of #1200's ticket-cost trip; every pause the re-measure lifts is recorded on it too (#1126 r7). */
    public const CAUSE_1211 = 1211;
    private static array $memo = [];

    public static function forget(): void { self::$memo = []; }

    // ---- state --------------------------------------------------------------------------------------------------------------------

    private static function table(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public static function get(PDO $pdo, string $k): ?array
    {
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]); $v = $st->fetchColumn(); }
        catch (Throwable $x) { return null; }
        $a = $v === false ? null : json_decode((string) $v, true);
        return is_array($a) ? $a : null;
    }

    private static function put(PDO $pdo, string $k, array $v): void
    {
        self::table($pdo);
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, json_encode($v, JSON_UNESCAPED_UNICODE)]);
    }

    /** The guards in force: key => state. */
    public static function all(PDO $pdo): array
    {
        $out = [];
        try { foreach ($pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'guard:%'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $a = json_decode((string) $r['v'], true); if (is_array($a)) $out[(string) $r['k']] = $a; } }
        catch (Throwable $x) {}
        return $out;
    }

    private static function setting(PDO $pdo, string $k, float $def): float
    {
        try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, $k); return $v === null ? $def : (float) $v; } catch (Throwable $x) { return $def; }
    }

    private static function closed(PDO $pdo, int $id): bool
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $t = GaugeTasks::task($pdo, $id);
        return !$t || $t['cleared_at'] !== null || $t['undone_at'] !== null;
    }

    // ---- the pause ------------------------------------------------------------------------------------------------------------------

    /** '' when a $kind call may start on ticket $id as far as the guard rails go, else "paused: guard rail …" (TaskCall::start). Never throws. */
    public static function pausedWhy(PDO $pdo, int $id, string $kind): string
    {
        try {
            foreach (['guard:t:' . $id, 'guard:k:' . $kind] as $k) {
                $g = self::get($pdo, $k); if (!$g) continue;
                if ((int) ($g['cause'] ?? 0) > 0 && self::closed($pdo, (int) $g['cause'])) { self::lift($pdo, $k, 'its ticket #' . (int) $g['cause'] . ' closed'); continue; }
                if (self::remeasureOne($pdo, $k, $g)) continue;   // #1126 r8: a ticket-cost pause no longer over lifts here, at the start it held (R38)
                return self::PAUSED . ' (' . (string) ($g['why'] ?? '') . '): only ' . (str_starts_with($k, 'guard:t:') ? 'this ticket' : 'the ' . $kind . ' calls') . ' wait; #' . (int) ($g['cause'] ?? 0) . ' finds the cause, and its closing lifts the pause (decisions/0183 §5)';
            }
            if (($w = self::loop($pdo, $id, $kind)) !== '') return $w;
        } catch (Throwable $x) { error_log('flow guard #' . $id . ': ' . $x->getMessage()); }
        return '';
    }

    /** A guard whose cause closed is lifted: its record says so on the offender, and the offender's next call starts now (R38). */
    public static function lift(PDO $pdo, string $k, string $how): void
    {
        $g = self::get($pdo, $k); if (!$g) return;
        $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([$k]);
        $off = (int) ($g['offender'] ?? 0);
        // #1126 r9b: the pause is gone, so its cause ticket has nothing left to hold: it closes by itself (a cause closed already stays as it is)
        // #2031: a cause ticket shared by several pauses closes only once none names it; until then the lift is said on it
        $c = (int) ($g['cause'] ?? 0);
        if ($c > 0 && $c !== $off) { if (self::holders($pdo, $c) === 0) self::closeCause($pdo, $c, $k, 'the pause it held (' . $k . ') lifted: ' . $how);
            else try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $c, self::BY, 'decision', 'Lifted on #' . $off . ' (' . $k . '): ' . $how . '. Its other pauses still stand.', 'project-manager'); } catch (Throwable $x) {} }
        if ($off > 0 && str_starts_with($k, 'guard:')) {
            try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $off, self::BY, 'decision', 'Guard rail lifted: ' . $how . ' (' . (string) ($g['why'] ?? '') . '). Its calls start again (decisions/0183 §5).', 'project-manager'); } catch (Throwable $x) {}
        }
    }

    /**
     * #1126 r9b: a guard's cause ticket closes by itself once its pause no longer stands (Done by itself, as a money guard's does; clear()).
     * After r9 freed the cause tickets from the proving set's review (move 10599), those whose pauses r7/r8 had already lifted had nothing
     * left to do: each call ended "asked" or "no change", the PM answered "close it", and it was offered again (#1226: seven calls 19:41-20:00).
     * Recorded on it with its Undo (undoClose). Never throws.
     */
    public static function closeCause(PDO $pdo, int $c, string $k, string $how): bool
    {
        try {
            $st = $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL');
            $st->execute([mb_substr('Done by itself: ' . $how, 0, 255), $c]); if ($st->rowCount() !== 1) return false;
            require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'clear', '', 'Task #' . $c . ' done by itself: ' . $how, self::BY);
            require_once __DIR__ . '/QueueDispatch.php';
            QueueDispatch::record($pdo, $c, self::BY, 'decision', 'Done by itself: ' . $how . '. Nothing is left for this ticket to resolve (decisions/0183 §5; #1126 r9b). Undo: FlowGuard::undoClose reopens it.', 'project-manager');
            return true;
        } catch (Throwable $x) { error_log('guard cause close #' . $c . ': ' . $x->getMessage()); return false; }
    }

    /** #1126 r9b: closeCause's Undo: the ticket open again as it was (only one this closed). */
    public static function undoClose(PDO $pdo, int $c, string $who): bool
    {
        $st = $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = NULL, done_how = '' WHERE id = ? AND done_how LIKE ?"); $st->execute([$c, 'Done by itself: ' . '%']);
        if ($st->rowCount() !== 1) return false;
        try { require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'control', '', 'Task #' . $c . ' reopened (Undo of a guard cause ticket\'s closing)', $who); } catch (Throwable $x) {}
        return true;
    }

    /** #1126 r9b: the open guard cause tickets whose pause no longer names them close by themselves (sweep: the drain, a Live event, a call's outcome). The ids closed. */
    public static function staleCauses(PDO $pdo): array
    {
        $out = []; $all = self::all($pdo);
        try { $rows = $pdo->query("SELECT id, source FROM control_gauge_tasks WHERE source LIKE 'The system: a guard rail (%' AND cleared_at IS NULL AND undone_at IS NULL")->fetchAll(PDO::FETCH_ASSOC); }
        catch (Throwable $x) { return []; }
        foreach ($rows as $r) {
            if (!preg_match('/^The system: a guard rail \(((?:guard|cause):[^,)\s]+)/', (string) $r['source'], $m)) continue;
            $k = $m[1]; $id = (int) $r['id'];
            $held = false; foreach ($all as $g) if ((int) ($g['cause'] ?? 0) === $id) { $held = true; break; }
            if ($held) continue;   // a pause still names it (#2031: a cause ticket may hold several): it has work
            if (self::closeCause($pdo, $id, $k, 'the pause it was opened for (' . $k . ') no longer stands')) $out[] = $id;
        }
        return $out;
    }

    /** Every guard whose cause closed is lifted, and the offender's next call is offered now. Returns the keys lifted. Never throws.
     *  $measures: also the stage timing and conditions (FlowMeasures::watch), on a call's outcome only; a release's Live event and the drain
     *  sweep the guards alone (#1126 r8), so the measures keep their own events. */
    public static function sweep(PDO $pdo, bool $measures = true): array
    {
        $done = [];
        try {   // #1126 r7: the ticket-cost pauses re-measured under the kinds' norms; each one lifted has its next call offered now (R38)
            self::$memo = []; $done = self::remeasure($pdo);
            if ($done) { require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/TaskCall.php'; }
            foreach ($done as $k) if ($t = GaugeTasks::task($pdo, (int) substr($k, 8))) TaskCall::onReady($pdo, $t);
        } catch (Throwable $x) { error_log('flow guard re-measure: ' . $x->getMessage()); }
        try {
            foreach (self::all($pdo) as $k => $g) {
                $c = (int) ($g['cause'] ?? 0);
                if (str_starts_with($k, 'guard:m:') || str_starts_with($k, 'guard:s:') || $c <= 0 || !self::closed($pdo, $c)) continue;   // money and timing trips pause nothing (#1126 r4)
                self::lift($pdo, $k, 'its ticket #' . $c . ' closed'); $done[] = $k;
                $off = (int) ($g['offender'] ?? 0);
                if ($off > 0 && str_starts_with($k, 'guard:t:')) { require_once __DIR__ . '/TaskCall.php'; $t = GaugeTasks::task($pdo, $off); if ($t) TaskCall::onReady($pdo, $t); }
            }
        } catch (Throwable $x) { error_log('flow guard sweep: ' . $x->getMessage()); }
        try { self::staleCauses($pdo); } catch (Throwable $x) { error_log('guard stale causes: ' . $x->getMessage()); }   // #1126 r9b
        // #1126 r4: the stage timing and the conditions, on the same event (a call's outcome): past its time trips to the COO's lane (0183's note, items 3, 5)
        if ($measures) try { require_once __DIR__ . '/FlowMeasures.php'; FlowMeasures::watch($pdo); } catch (Throwable $x) { error_log('flow measures: ' . $x->getMessage()); }
        return $done;
    }

    // ---- what trips -----------------------------------------------------------------------------------------------------------------

    /** The task calls started in the last NORM_DAYS: [[ticket, kind, call, model, at]], from the Project Manager's "Called a task session" records. */
    public static function calls(PDO $pdo): array
    {
        if (isset(self::$memo['calls'])) return self::$memo['calls'];
        $out = [];
        try {
            $st = $pdo->prepare("SELECT task_id, body, at FROM control_ticket_sessions WHERE kind = 'decision' AND body LIKE 'Called a task session (%' AND at >= ? ORDER BY id");
            $st->execute([gmdate('Y-m-d H:i:s', time() - self::NORM_DAYS * 86400)]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if (preg_match('/^Called a task session \(([\w-]+), call (\S+?)\)/', (string) $r['body'], $m))
                $out[] = [(int) $r['task_id'], $m[1], $m[2], preg_match('/; model (\w+), effort/', (string) $r['body'], $mm) ? $mm[1] : '', (string) $r['at']];
        } catch (Throwable $x) {}
        return self::$memo['calls'] = $out;
    }

    /** The calls' outcomes in the last NORM_DAYS: [[ticket, kind, call, status, usd, detail, at, record id]], oldest first. */
    public static function outcomes(PDO $pdo): array
    {
        if (isset(self::$memo['out'])) return self::$memo['out'];
        require_once __DIR__ . '/TaskCall.php'; require_once __DIR__ . '/UsageMeter.php';
        $kindOf = []; foreach (self::calls($pdo) as [, $k, $c]) $kindOf[$c] = $k;
        $out = [];
        try {
            $st = $pdo->prepare("SELECT id, task_id, body, at FROM control_ticket_sessions WHERE kind = 'outcome' AND session LIKE 'PM task call (%' AND at >= ? ORDER BY id");
            $st->execute([gmdate('Y-m-d H:i:s', time() - self::NORM_DAYS * 86400)]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $o = TaskCall::parseOutcome((string) $r['body']); if (!$o) continue;
                $out[] = [(int) $r['task_id'], $kindOf[$o[0]] ?? '', $o[0], $o[1], UsageMeter::costOf((string) $r['body']), $o[2], (string) $r['at'], (int) $r['id']]; }
        } catch (Throwable $x) {}
        return self::$memo['out'] = $out;
    }

    /** Pure: the median of a list of numbers, or null when it has fewer than NORM_MIN. */
    public static function median(array $v): ?float
    {
        $v = array_values(array_filter($v, fn ($x) => $x > 0)); if (count($v) < self::NORM_MIN) return null;
        sort($v); $n = count($v);
        return $n % 2 ? (float) $v[intdiv($n, 2)] : ((float) $v[$n / 2 - 1] + (float) $v[$n / 2]) / 2;
    }

    /** A kind's measured norms: ['cost' => median cost per done call|null, 'calls' => median calls per ticket|null]. */
    public static function norms(PDO $pdo, string $kind): array
    {
        $cost = []; foreach (self::outcomes($pdo) as [, $k, , $s, $usd]) if ($k === $kind && $s === 'done' && $usd > 0) $cost[] = $usd;
        $per = []; foreach (self::calls($pdo) as [$t, $k]) if ($k === $kind) $per[$t] = ($per[$t] ?? 0) + 1;
        return ['cost' => self::median($cost), 'calls' => self::median(array_values($per))];
    }

    /** The median of the done tickets' call costs together (closed in the last NORM_DAYS), or null. #1126 r7: a measure only; no trip compares with it (the kinds' norms do, ticketOver). */
    public static function ticketNorm(PDO $pdo): ?float
    {
        $tot = []; foreach (self::outcomes($pdo) as [$t, , , , $usd]) if ($usd > 0) $tot[$t] = ($tot[$t] ?? 0) + $usd;
        if (!$tot) return null;
        try { $done = array_map('intval', $pdo->query('SELECT id FROM control_gauge_tasks WHERE cleared_at IS NOT NULL AND id IN (' . implode(',', array_map('intval', array_keys($tot))) . ')')->fetchAll(PDO::FETCH_COLUMN)); }
        catch (Throwable $x) { return null; }
        return self::median(array_values(array_intersect_key($tot, array_flip($done))));
    }

    /** A call kind's cost norm (#1126 r7): its measured median cost per done call once it has NORM_MIN, else its seed (TaskCall::KINDS' dollars);
     *  #1201: the seed is the floor of a measured norm, never below it, so a cheap median cannot make a normal call look 2× over. Null for no known kind. */
    public static function costNorm(PDO $pdo, string $kind, int $files = 0): ?float
    {
        if ($files > 0 && $kind !== '') {   // #1222: scaled by the ticket's scope files, as onOutcome and ticketOver measure a call
            $outs = self::outcomes($pdo);
            return self::scaledNorm($outs, $kind, '', self::filesOf($pdo, array_map(fn ($o) => (int) $o[0], $outs)), $files, self::seed($kind))['norm'];
        }
        if (isset(self::$memo['norm'][$kind])) return self::$memo['norm'][$kind];
        $m = $kind !== '' ? self::norms($pdo, $kind)['cost'] : null;
        return self::$memo['norm'][$kind] = self::floorNorm($m, self::seed($kind));
    }

    /** #1222: the files each ticket's scope names (TaskCall::scopeOf over its in-scope paths and build brief): ticket => count, 0 when none. */
    public static function filesOf(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        $memo = self::$memo['files'] ?? []; $need = array_values(array_diff($ids, array_keys($memo)));
        if ($need) {
            foreach ($need as $i) $memo[$i] = 0;
            try {
                require_once __DIR__ . '/TaskCall.php';
                foreach ($pdo->query('SELECT id, in_scope, build_brief FROM control_gauge_tasks WHERE id IN (' . implode(',', $need) . ')')->fetchAll(PDO::FETCH_ASSOC) as $r)
                    $memo[(int) $r['id']] = count(TaskCall::scopeOf((string) ($r['in_scope'] ?? '') . "\n" . (string) ($r['build_brief'] ?? '')));
            } catch (Throwable $x) {}
            self::$memo['files'] = $memo;
        }
        return array_intersect_key($memo, array_flip($ids));
    }

    /**
     * Pure (#1222): call $call's norm scaled by its ticket's scope files. An apply's cost grows with the files its ticket's scope names, so
     * the norm is the median cost per scope file of its kind's other done calls (those whose ticket names a file; $filesOf = ticket => count)
     * times this ticket's $files (min 1), floored by $seed (#1201). With no files in this scope, or fewer than NORM_MIN calls with a file
     * count, it is the flat median (normWithout). ['norm' => float|null, 'per_file' => float|null, 'files' => int].
     */
    public static function scaledNorm(array $outs, string $kind, string $call, array $filesOf, int $files, ?float $seed): array
    {
        $flat = ['norm' => self::normWithout($outs, $kind, $call, $seed), 'per_file' => null, 'files' => $files];
        if ($files <= 0) return $flat;
        $per = []; $mine = false;
        foreach ($outs as $o) { [$t, $k, $c, $s, $u] = $o; if ($call !== '' && $c === $call && !$mine) { $mine = true; continue; }
            if ($k === $kind && $s === 'done' && $u > 0 && ($filesOf[(int) $t] ?? 0) > 0) $per[] = $u / $filesOf[(int) $t]; }
        $m = self::median($per); if ($m === null) return $flat;
        return ['norm' => self::floorNorm($m * max(1, $files), $seed), 'per_file' => $m, 'files' => $files];
    }

    /** A kind's seed: its dollars in TaskCall::KINDS, or null for no known kind. */
    public static function seed(string $kind): ?float
    {
        require_once __DIR__ . '/TaskCall.php';
        return $kind !== '' && isset(TaskCall::KINDS[$kind]) ? (float) TaskCall::KINDS[$kind][2] : null;
    }

    /** Pure (#1201): a measured median floored by the kind's seed: the seed when nothing is measured, never below it. */
    public static function floorNorm(?float $measured, ?float $seed): ?float
    {
        if ($measured === null) return $seed;
        return $seed === null ? $measured : max($seed, $measured);
    }

    /** Pure (#1201): call $call's norm: the median of its kind's other done calls in $outs (outcomes() rows; its own record left out, as
     *  onOutcome always did), floored by $seed. One measure for the single-call and the ticket checks. */
    public static function normWithout(array $outs, string $kind, string $call, ?float $seed): ?float
    {
        $rest = []; $mine = false;
        foreach ($outs as $o) { [, $k, $c, $s, $u] = $o; if ($c === $call && !$mine) { $mine = true; continue; } if ($k === $kind && $s === 'done' && $u > 0) $rest[] = $u; }
        return self::floorNorm(self::median($rest), $seed);
    }

    /** Pure: a ticket's cost against its calls' norms. $calls = [[key, usd]], $norm = key => norm|null (a key is a kind, or one call's
     *  label, #1201). Calls of no known norm count in neither. 'dear' = [key, usd, norm] of the call furthest over its norm (#1201). */
    public static function ticketCost(array $calls, array $norm, float $x): array
    {
        $tot = 0.0; $sum = 0.0; $n = 0; $dear = null;
        foreach ($calls as [$k, $usd]) { if ($usd <= 0 || ($norm[$k] ?? null) === null || (float) $norm[$k] <= 0) continue; $tot += $usd; $sum += (float) $norm[$k]; $n++;
            if ($dear === null || $usd / (float) $norm[$k] > $dear[1] / $dear[2]) $dear = [(string) $k, (float) $usd, (float) $norm[$k]]; }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $sum, 'dear' => $dear];
    }

    /** #1201: the record id of the last "Guard rail lifted: …" on ticket $id (0 when none): calls before it were judged and are not counted again. */
    public static function liftedAt(PDO $pdo, int $id): int
    {
        try { $st = $pdo->prepare("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'"); $st->execute([$id]); return (int) $st->fetchColumn(); }
        catch (Throwable $x) { return 0; }
    }

    /** Ticket $id's calls in the last NORM_DAYS, since its last lifted pause (#1201), each against 2× its own kind's norm computed without
     *  that call, scaled by the ticket's scope files and floored by the kind's seed (scaledNorm, as onOutcome measures one call; #1222): ticketCost()'s answer. */
    public static function ticketOver(PDO $pdo, int $id): array
    {
        $calls = []; $norm = []; $outs = self::outcomes($pdo); $since = self::liftedAt($pdo, $id);
        $fo = self::filesOf($pdo, array_merge([$id], array_map(fn ($o) => (int) $o[0], $outs))); $files = (int) ($fo[$id] ?? 0);   // #1222
        foreach ($outs as $o) { [$tk, $k, $c, , $usd] = $o; if ($tk !== $id || $usd <= 0 || (int) ($o[7] ?? 0) <= $since) continue;
            $key = ($k !== '' ? $k : 'unknown') . ' call ' . $c; $calls[] = [$key, $usd]; $norm[$key] = $k !== '' ? self::scaledNorm($outs, $k, $c, $fo, $files, self::seed($k))['norm'] : null; }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0));
    }

    /** Pure: the words of a ticket-cost trip, and of its re-measure; #1201: they name the dearest call and the norm it was measured against. */
    public static function ticketWhy(array $c, float $x): string
    {
        $w = sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
        if (!empty($c['dear'])) $w .= sprintf(' (the dearest, the %s, cost $%.2f against its kind\'s norm of $%.2f)', $c['dear'][0], $c['dear'][1], $c['dear'][2]);
        return $w;
    }

    /** A ticket-cost pause (guard:t:*, "its calls together cost …") re-measured under the kinds' norms: lifted when no longer over (#1126 r7). */
    public static function remeasure(PDO $pdo): array
    {
        $done = [];
        foreach (self::all($pdo) as $k => $g) if (self::remeasureOne($pdo, $k, $g)) $done[] = $k;
        return $done;
    }

    /** #1126 r8: one guard re-measured (sweep and the pause itself, pausedWhy): true when it was a ticket-cost pause no longer over, or (#1222)
     *  a single call's cost pause now within its per-file norm, now lifted. */
    public static function remeasureOne(PDO $pdo, string $k, array $g): bool
    {
        if (str_starts_with($k, 'guard:t:') && preg_match('/^a [\w-]+ call cost \$/', (string) ($g['why'] ?? ''))) return self::remeasureCall($pdo, $k, $g);   // #1222
        if (!str_starts_with($k, 'guard:t:') || !str_starts_with((string) ($g['why'] ?? ''), 'its calls together cost')) return false;
        $id = (int) substr($k, 8); $c = self::ticketOver($pdo, $id); if ($c['over']) return false;
        $how = sprintf('re-measured under each call kind\'s norm (#1126 r7): its calls together cost $%.2f, within %s× the $%.2f its %d calls\' kind norms add up to ($%.2f)', $c['total'], rtrim(rtrim(number_format(self::setting($pdo, 'guard_cost_x', 2.0), 1), '0'), '.'), $c['norms'], $c['calls'], $c['limit']);
        self::lift($pdo, $k, $how);
        $cause = (int) ($g['cause'] ?? 0);
        require_once __DIR__ . '/QueueDispatch.php';
        foreach (array_unique(array_filter([$cause, self::CAUSE_1211])) as $t) if ($t !== $id)
            try { QueueDispatch::record($pdo, $t, self::BY, 'decision', 'Guard rail lifted on #' . $id . ': ' . $how . '. It had tripped on ' . (string) ($g['why'] ?? '') . ' (the flat done-ticket norm #1126 r7 replaced).', 'project-manager'); } catch (Throwable $x) {}
        return true;
    }

    /** #1222: call $call on ticket $id against its kind's norm scaled by the ticket's scope files (scaledNorm over outcomes()). */
    public static function callNorm(PDO $pdo, int $id, string $kind, string $call): array
    {
        $outs = self::outcomes($pdo); $fo = self::filesOf($pdo, array_merge([$id], array_map(fn ($o) => (int) $o[0], $outs)));
        return self::scaledNorm($outs, $kind, $call, $fo, (int) ($fo[$id] ?? 0), self::seed($kind));
    }

    /** Pure (#1222): how a call's norm was measured, for a trip's or a lift's words. */
    public static function normWords(array $n): string
    {
        return $n['per_file'] !== null ? sprintf(' (%d scope files at its kind\'s $%.2f a file)', $n['files'], $n['per_file']) : ' (its kind\'s median a done call)';
    }

    /**
     * #1222: a single call's cost pause (guard:t:*, "a <kind> call cost $…") re-measured under the per-file norm: lifted when the call is
     * within guard_cost_x of its scaled norm, recorded on the ticket and on its cause ("Escalation done: …", 0183 §7, §8). True when lifted.
     */
    public static function remeasureCall(PDO $pdo, string $k, array $g): bool
    {
        if (!str_starts_with($k, 'guard:t:') || !preg_match('/^a ([\w-]+) call cost \$([0-9.]+), more than .*\(call (\S+?)\)$/s', (string) ($g['why'] ?? ''), $m)) return false;
        $id = (int) substr($k, 8); [, $kind, , $call] = $m; $usd = null;
        foreach (self::outcomes($pdo) as $o) if ($o[0] === $id && $o[2] === $call && $o[4] > 0) $usd = (float) $o[4];
        if ($usd === null) return false;   // its outcome is no longer measured: the pause waits for its cause ticket
        $n = self::callNorm($pdo, $id, $kind, $call); $x = self::setting($pdo, 'guard_cost_x', 2.0);
        if ($n['norm'] === null || $usd > $x * $n['norm']) return false;
        $how = sprintf('re-measured under the per-file norm (#1222): the %s call %s cost $%.2f, within %s× its norm of $%.2f%s', $kind, $call, $usd, rtrim(rtrim(number_format($x, 1), '0'), '.'), $n['norm'], self::normWords($n));
        $cause = (int) ($g['cause'] ?? 0);
        require_once __DIR__ . '/QueueDispatch.php';
        if ($cause > 0 && $cause !== $id)
            try { QueueDispatch::record($pdo, $cause, self::BY, 'decision', 'Guard rail lifted on #' . $id . ': ' . $how . '. It had tripped on ' . (string) ($g['why'] ?? '') . ' (the flat median a done call). Escalation done: the cause, a flat norm for calls whose cost grows with their scope, is fixed in FlowGuard (#1222; decisions/0183 §7, §8).', 'project-manager'); } catch (Throwable $x) {}
        self::lift($pdo, $k, $how);
        return true;
    }

    /** A runaway loop (checked before a call starts): '' or the trip's "paused: guard rail …". */
    public static function loop(PDO $pdo, int $id, string $kind): string
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $t = GaugeTasks::task($pdo, $id); if (!$t) return '';
        // counted since its stage began, or since a pause on it was last lifted (its cause resolved: the count starts again)
        $since = (string) ($t['stage_at'] ?? '1970-01-01 00:00:00');
        $lf = $pdo->prepare("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'"); $lf->execute([$id]); $lid = (int) $lf->fetchColumn();
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? AND at >= ? AND id > ?");
        $st->execute([$id, 'Called a task session (' . $kind . ', call %', $since, $lid]);
        $n = (int) $st->fetchColumn();
        $norm = self::norms($pdo, $kind)['calls']; $min = (int) self::setting($pdo, 'guard_loop_calls', 6);
        $limit = max($min, $norm !== null ? (int) ceil(2 * $norm) : 0);
        if ($n < $limit) return '';
        $why = 'a runaway loop: ' . $n . ' ' . $kind . ' calls on it at ' . ((string) ($t['stage'] ?? '') ?: 'its stage') . ' with no stage move (the most is ' . $limit . ': twice its kind\'s measured ' . ($norm !== null ? rtrim(rtrim(number_format($norm, 1), '0'), '.') : 'norm, none yet') . ', and at least guard_loop_calls ' . $min . ')';
        $c = self::trip($pdo, 'guard:t:' . $id, $id, $kind, $why, self::LANE_FLOW, 'Guard rail: a runaway loop of ' . $kind . ' calls on #' . $id);
        return self::PAUSED . ' (' . $why . '): only this ticket waits; #' . $c . ' finds the cause, and its closing lifts the pause (decisions/0183 §5)';
    }

    /** A call's outcome (TaskCall::onRecord): its cost against its kind's norm, the ticket's total, and a kind's repeated failure. Never throws. */
    public static function onOutcome(PDO $pdo, int $id, string $session, string $body): void
    {
        try {
            require_once __DIR__ . '/TaskCall.php'; require_once __DIR__ . '/UsageMeter.php';
            $o = TaskCall::parseOutcome($body); if (!$o) return;
            [$call, $status, $detail] = $o; self::$memo = [];
            $kind = TaskCall::callKind($pdo, $id, $call); $usd = UsageMeter::costOf($body);
            $x = self::setting($pdo, 'guard_cost_x', 2.0);
            if ($usd > 0 && $kind !== '' && !self::get($pdo, 'guard:t:' . $id)) {
                // the call's own cost is measured against the norm before it (its own record is in outcomes() now: a norm leaves it out),
                // floored by its kind's seed: the same measure ticketOver uses for each call (#1201)
                // #1222: scaled by the files its ticket's scope names (an apply's cost grows with them), else the flat median
                $n = self::callNorm($pdo, $id, $kind, $call); $norm = $n['norm'];
                if ($norm !== null && $usd > $x * $norm) {
                    self::trip($pdo, 'guard:t:' . $id, $id, $kind, sprintf('a %s call cost $%.2f, more than %s× its norm of $%.2f%s (call %s)', $kind, $usd, rtrim(rtrim(number_format($x, 1), '0'), '.'), $norm, self::normWords($n), $call), self::LANE_FLOW, 'Guard rail: a ' . $kind . ' call on #' . $id . ' cost past its norm');
                } else {
                    // #1126 r7: against 2× the sum of its calls' kind norms (measured, else TaskCall::KINDS' seed), never one flat norm
                    $c = self::ticketOver($pdo, $id);
                    if ($c['over']) self::trip($pdo, 'guard:t:' . $id, $id, $kind, self::ticketWhy($c, $x), self::LANE_FLOW, 'Guard rail: #' . $id . '\'s calls cost past the norm');
                }
            }
            // a failed verify is its release's verdict (rework follows, 0183 §2 Confirm), not the call misfiring: it never trips its kind
            if ($kind !== '' && $kind !== 'verify' && in_array($status, ['failed', 'timeout', 'refused'], true) && TaskCall::machinery($detail) === '' && !self::get($pdo, 'guard:k:' . $kind)) {
                $need = max(2, (int) self::setting($pdo, 'guard_kind_fails', 3)); $tickets = []; $run = true;
                foreach (array_reverse(self::outcomes($pdo)) as [$tk, $k, , $s, , $d]) {
                    if ($k !== $kind) continue;
                    if (!in_array($s, ['failed', 'timeout', 'refused'], true) || TaskCall::machinery($d) !== '') break;   // a pass (or the machinery's) ends the run
                    $tickets[$tk] = true; if (count($tickets) >= $need) break;
                }
                if (count($tickets) >= $need) self::trip($pdo, 'guard:k:' . $kind, $id, $kind, 'a repeated failure: the last ' . $kind . ' calls failed on ' . count($tickets) . ' different tickets in a row (#' . implode(', #', array_keys($tickets)) . '; guard_kind_fails ' . $need . ')', self::LANE_FLOW, 'Guard rail: ' . $kind . ' calls failing on ' . count($tickets) . ' tickets in a row');
            }
        } catch (Throwable $x) { error_log('flow guard outcome #' . $id . ': ' . $x->getMessage()); }
    }

    /** The money trips (ApiBalance::stopWhy): the floor reached, allocations over the balance; each ticket closes by itself once it clears. */
    public static function money(PDO $pdo, array $r): void
    {
        $f = fn ($v) => '$' . number_format((float) $v, 2);
        $marks = implode('; ', array_map(fn ($e) => $e['what'] . ': ' . $f($e['left']) . ' left of ' . $f($e['alloc']), (array) $r['earmarks']));
        $state = 'The API balance is ' . $f($r['balance']) . ' (promotional ' . $f($r['promo_left']) . ($r['promo_expired'] ? ', expired' : '') . ', purchased ' . $f($r['purchased_left']) . ') by the reading of ' . substr((string) ($r['reading']['at'] ?? ''), 0, 16) . ' UTC less ' . $f($r['spent']) . ' logged since; its floor ' . $f($r['floor']) . '.';
        if ((string) $r['stop'] !== '') self::trip($pdo, 'guard:m:floor', 0, '', 'the API balance reached its floor', self::LANE_MONEY, 'Guard rail: the API balance is at its floor',
            $state . ' The site\'s AI and Batch sends are paused until a new console reading above the floor (https://traversence.com/admin/config/thresholds#api-balance) or the floor changes. ' . $marks . '.');
        elseif (self::get($pdo, 'guard:m:floor')) self::clear($pdo, 'guard:m:floor', 'the balance is above its floor again (' . $f($r['balance']) . ')');
        if (!empty($r['over'])) self::trip($pdo, 'guard:m:over', 0, '', 'the allocations are over the API balance', self::LANE_MONEY, 'Guard rail: the AI allocations are over the API balance',
            $state . ' Set aside this month: ' . $f($r['earmarked']) . ' (' . $marks . '), more than the ' . $f($r['available']) . ' above the floor: the balance is spent by priority (Critical first) and the CFO decides which allocation gives way, or tops up (decisions/0183 §4.4).');
        elseif (self::get($pdo, 'guard:m:over')) self::clear($pdo, 'guard:m:over', 'the allocations fit the balance again');
    }

    /** A guard that pauses nothing (money, spinning) whose condition is gone: its ticket closes by itself, the key is free (#1126 r4). */
    public static function settle(PDO $pdo, string $k, string $how): void { self::clear($pdo, $k, $how); }

    /** A money guard's condition is gone: its ticket closes by itself (its History says how), and the key is free. */
    private static function clear(PDO $pdo, string $k, string $how): void
    {
        $g = self::get($pdo, $k); if (!$g) return;
        $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([$k]);
        $c = (int) ($g['cause'] ?? 0); if ($c <= 0) return;
        $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL')->execute([mb_substr('Done by itself: ' . $how, 0, 255), $c]);
        try { require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'clear', '', 'Task #' . $c . ' done by itself: ' . $how, self::BY); } catch (Throwable $x) {}
    }

    /**
     * A trip: the offender paused (its key) and why recorded on it as its condition; one ticket for the CAUSE, never one per offender (#2031;
     * Jason, 2026-12-16: "a ticket should not spawn multiple tickets that clog the queue"). A ticket's own trip (guard:t:N) shares the open
     * ticket for its kind of trip (the title without the ticket's number: "a runaway loop of apply calls"), each offender said on it; a slow
     * ticket (guard:s:N, FlowMeasures) pauses nothing and opens nothing: the breach is its condition and a record on it (Operations shows it).
     * A kind's or money's trip keeps its own one ticket. Returns the cause ticket's id (0 for a slow ticket). Once per key.
     */
    public static function trip(PDO $pdo, string $k, int $offender, string $kind, string $why, string $lane, string $title, string $words = ''): int
    {
        if (($g = self::get($pdo, $k)) && (int) ($g['cause'] ?? 0) > 0 && !self::closed($pdo, (int) $g['cause'])) return (int) $g['cause'];
        require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/QueueDispatch.php'; require_once __DIR__ . '/ControlLog.php';
        $money = $lane === self::LANE_MONEY;
        if ($offender > 0 && str_starts_with($k, 'guard:s:')) {   // #2031: late is a condition on the ticket, never a ticket
            if ($g) return 0;
            self::put($pdo, $k, ['why' => mb_substr($why, 0, 400), 'at' => gmdate('Y-m-d H:i:s'), 'cause' => 0, 'offender' => $offender, 'kind' => $kind]);
            try { QueueDispatch::record($pdo, $offender, self::BY, 'decision', 'Past its time: ' . $why . '. Nothing is paused (a slow ticket is never held: 0183 §1.3) and no ticket is opened (#2031); its lane finds why it is slow and resolves it within the ticket\'s terms (rework, or "Escalation done: …", 0183 §7).', 'project-manager'); }
            catch (Throwable $x) { error_log('guard record #' . $offender . ': ' . $x->getMessage()); }
            ControlLog::add($pdo, 'control', '', 'Guard rail (' . $k . '): #' . $offender . ' ' . $why . '; said on it, no ticket opened (#2031)', self::BY);
            return 0;
        }
        $cause = str_starts_with($k, 'guard:t:') ? self::causeKey($title) : $k;
        $src = 'The system: a guard rail (' . $cause . ', decisions/0183 §5)';
        $c = self::openCause($pdo, $src);
        if ($c > 0) {
            if ($offender > 0 && $offender !== $c) try { QueueDispatch::record($pdo, $c, self::BY, 'decision', 'Also tripped on #' . $offender . ' (' . $k . '): ' . $why . '. One ticket for the cause (#2031): closing it lifts every pause it holds.', 'project-manager'); } catch (Throwable $x) {}
        } else {
            $words = $words !== '' ? $words : 'Tripped on ' . ($offender > 0 ? '#' . $offender : 'the system') . ': ' . $why . '. Only ' . (str_starts_with($k, 'guard:k:') ? 'the ' . $kind . ' calls are' : 'that ticket is') . ' paused; nothing else stops (decisions/0183 §5). One ticket for the cause: a later trip of the same kind is said here, never opened again (#2031). Find the cause and resolve it within the ticket\'s terms (rework, or "Escalation done: …", 0183 §7); closing this ticket lifts the pauses.';
            $c = GaugeTasks::add($pdo, 'area:alarms', str_starts_with($k, 'guard:t:') ? self::causeTitle($title) : $title, $words, $src, self::BY, 0);
            try { GaugeTasks::edit($pdo, $c, ['goal' => $money ? 'Spend stays inside the real API balance, above its floor (0183 §4.3, §4.4).' : 'The cause of the trip is found and resolved, so the paused work runs again without harm (0183 §5).',
                'done_when' => $money ? 'The balance is above its floor and the allocations fit it; this ticket closes by itself.' : 'The cause is fixed, or recorded as a check (0183 §8); closing this ticket lifts the pause.'], self::BY); } catch (Throwable $x) { error_log('guard ticket #' . $c . ': ' . $x->getMessage()); }
            try { GaugeTasks::adrAttach($pdo, $c, '0183', self::BY); } catch (Throwable $x) {}
            try { QueueDispatch::setLane($pdo, $c, $lane, self::BY); } catch (Throwable $x) { error_log('guard ticket lane #' . $c . ': ' . $x->getMessage()); }
        }
        self::put($pdo, $k, ['why' => mb_substr($why, 0, 400), 'at' => gmdate('Y-m-d H:i:s'), 'cause' => $c, 'offender' => $offender, 'kind' => $kind]);
        if ($offender > 0 && $offender !== $c) {
            try { QueueDispatch::record($pdo, $offender, self::BY, 'decision', 'Guard rail tripped: ' . $why . '. Only ' . (str_starts_with($k, 'guard:k:') ? 'the ' . $kind . ' calls are' : 'this ticket is') . ' paused, never failed or Delayed; #' . $c . ' in the ' . ($money ? 'CFO' : 'COO') . '\'s lane finds the cause, and its closing lifts the pause (decisions/0183 §5).', 'project-manager'); }
            catch (Throwable $x) { error_log('guard record #' . $offender . ': ' . $x->getMessage()); }
        }
        ControlLog::add($pdo, 'control', '', 'Guard rail tripped (' . $k . '): ' . $why . '; task #' . $c . ' holds its cause in the ' . $lane . ' lane', self::BY);
        return $c;
    }

    /** #2031: a ticket's trip title without its ticket ("Guard rail: a runaway loop of apply calls on #12" → "… of apply calls"). Pure. */
    public static function causeTitle(string $title): string
    {
        $t = preg_replace("/\s+on #\d+\b|#\d+'s\s+|\s*#\d+\b/", ' ', $title);
        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /** #2031: the cause's key in its ticket's source (cause:<slug>, at most 60 characters). Pure. */
    public static function causeKey(string $title): string
    {
        $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(preg_replace('/^Guard rail:\s*/i', '', self::causeTitle($title)))), '-');
        return 'cause:' . substr($s !== '' ? $s : 'trip', 0, 54);
    }

    /** The open cause ticket born with this source, or 0. */
    private static function openCause(PDO $pdo, string $src): int
    {
        try { $st = $pdo->prepare('SELECT id FROM control_gauge_tasks WHERE source = ? AND cleared_at IS NULL AND undone_at IS NULL ORDER BY id LIMIT 1'); $st->execute([$src]); return (int) $st->fetchColumn(); }
        catch (Throwable $x) { return 0; }
    }

    /** #2031: how many guards in force name this ticket as their cause. */
    private static function holders(PDO $pdo, int $c): int
    {
        $n = 0; foreach (self::all($pdo) as $g) if ((int) ($g['cause'] ?? 0) === $c) $n++;
        return $n;
    }
}
