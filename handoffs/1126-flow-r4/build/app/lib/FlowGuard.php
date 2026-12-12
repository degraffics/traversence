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
//   - a call costing more than guard_cost_x (2×, 0183 §5) its kind's median cost per done call, or a ticket's calls together more than 2× the
//     median total of the tickets done; a norm needs NORM_MIN samples, and until then nothing trips on cost;
//   - the API balance's floor reached, or the allocations set aside from it over the balance (ApiBalance; money()).
// A trip pauses only the offender (that ticket, or that kind of call), records why on it, and opens one ticket for the cause in its lane:
// flow in the COO's (the Project Manager's lane, TeamRunner tier4-ops), money in the CFO's (the Accounting Manager's lane). Never the
// Founder (move 10368). TaskCall::start refuses a paused offender with "paused: guard rail …": that is not a capacity wait (never Delayed),
// not a failure and no help request. The pause lifts when the cause's ticket closes (sweep(), on every call's outcome, and on the next
// start); the money tickets close by themselves once the balance is above the floor and the allocations fit.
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
        if ($off > 0 && str_starts_with($k, 'guard:')) {
            try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $off, self::BY, 'decision', 'Guard rail lifted: ' . $how . ' (' . (string) ($g['why'] ?? '') . '). Its calls start again (decisions/0183 §5).', 'project-manager'); } catch (Throwable $x) {}
        }
    }

    /** Every guard whose cause closed is lifted, and the offender's next call is offered now. Returns the keys lifted. Never throws. */
    public static function sweep(PDO $pdo): array
    {
        $done = [];
        try {
            foreach (self::all($pdo) as $k => $g) {
                $c = (int) ($g['cause'] ?? 0);
                if (str_starts_with($k, 'guard:m:') || str_starts_with($k, 'guard:s:') || $c <= 0 || !self::closed($pdo, $c)) continue;   // money and timing trips pause nothing (#1126 r4)
                self::lift($pdo, $k, 'its ticket #' . $c . ' closed'); $done[] = $k;
                $off = (int) ($g['offender'] ?? 0);
                if ($off > 0 && str_starts_with($k, 'guard:t:')) { require_once __DIR__ . '/TaskCall.php'; $t = GaugeTasks::task($pdo, $off); if ($t) TaskCall::onReady($pdo, $t); }
            }
        } catch (Throwable $x) { error_log('flow guard sweep: ' . $x->getMessage()); }
        // #1126 r4: the stage timing and the conditions, on the same event (a call's outcome): past its time trips to the COO's lane (0183's note, items 3, 5)
        try { require_once __DIR__ . '/FlowMeasures.php'; FlowMeasures::watch($pdo); } catch (Throwable $x) { error_log('flow measures: ' . $x->getMessage()); }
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

    /** The calls' outcomes in the last NORM_DAYS: [[ticket, kind, call, status, usd, detail, at]], oldest first. */
    public static function outcomes(PDO $pdo): array
    {
        if (isset(self::$memo['out'])) return self::$memo['out'];
        require_once __DIR__ . '/TaskCall.php'; require_once __DIR__ . '/UsageMeter.php';
        $kindOf = []; foreach (self::calls($pdo) as [, $k, $c]) $kindOf[$c] = $k;
        $out = [];
        try {
            $st = $pdo->prepare("SELECT task_id, body, at FROM control_ticket_sessions WHERE kind = 'outcome' AND session LIKE 'PM task call (%' AND at >= ? ORDER BY id");
            $st->execute([gmdate('Y-m-d H:i:s', time() - self::NORM_DAYS * 86400)]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $o = TaskCall::parseOutcome((string) $r['body']); if (!$o) continue;
                $out[] = [(int) $r['task_id'], $kindOf[$o[0]] ?? '', $o[0], $o[1], UsageMeter::costOf((string) $r['body']), $o[2], (string) $r['at']]; }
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

    /** The median of the done tickets' call costs together (closed in the last NORM_DAYS), or null. */
    public static function ticketNorm(PDO $pdo): ?float
    {
        $tot = []; foreach (self::outcomes($pdo) as [$t, , , , $usd]) if ($usd > 0) $tot[$t] = ($tot[$t] ?? 0) + $usd;
        if (!$tot) return null;
        try { $done = array_map('intval', $pdo->query('SELECT id FROM control_gauge_tasks WHERE cleared_at IS NOT NULL AND id IN (' . implode(',', array_map('intval', array_keys($tot))) . ')')->fetchAll(PDO::FETCH_COLUMN)); }
        catch (Throwable $x) { return null; }
        return self::median(array_values(array_intersect_key($tot, array_flip($done))));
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
                // the call's own cost is measured against the norm before it (its own record is in outcomes() now: a norm leaves it out)
                $rest = []; $mine = false; foreach (self::outcomes($pdo) as [$tk, $k, $c, $s, $u]) { if ($c === $call && !$mine) { $mine = true; continue; } if ($k === $kind && $s === 'done' && $u > 0) $rest[] = $u; }
                $norm = self::median($rest);
                if ($norm !== null && $usd > $x * $norm) {
                    self::trip($pdo, 'guard:t:' . $id, $id, $kind, sprintf('a %s call cost $%.2f, more than %s× its kind\'s norm of $%.2f a done call (call %s)', $kind, $usd, rtrim(rtrim(number_format($x, 1), '0'), '.'), $norm, $call), self::LANE_FLOW, 'Guard rail: a ' . $kind . ' call on #' . $id . ' cost past its norm');
                } else {
                    $tot = 0.0; foreach (self::outcomes($pdo) as [$tk, , , , $u]) if ($tk === $id) $tot += $u;
                    $tn = self::ticketNorm($pdo);
                    if ($tn !== null && $tot > $x * $tn) self::trip($pdo, 'guard:t:' . $id, $id, $kind, sprintf('its calls together cost $%.2f, more than %s× the norm of $%.2f a done ticket', $tot, rtrim(rtrim(number_format($x, 1), '0'), '.'), $tn), self::LANE_FLOW, 'Guard rail: #' . $id . '\'s calls cost past the norm');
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
     * A trip: the offender paused (its key), why recorded on it, and one ticket opened for the cause in its lane (the same title: the open
     * ticket stands, GaugeTasks::add). Returns the cause ticket's id. Once per key: a guard in force is never tripped twice.
     */
    public static function trip(PDO $pdo, string $k, int $offender, string $kind, string $why, string $lane, string $title, string $words = ''): int
    {
        if (($g = self::get($pdo, $k)) && (int) ($g['cause'] ?? 0) > 0 && !self::closed($pdo, (int) $g['cause'])) return (int) $g['cause'];
        require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/QueueDispatch.php'; require_once __DIR__ . '/ControlLog.php';
        $money = $lane === self::LANE_MONEY;
        $words = $words !== '' ? $words : 'Tripped on ' . ($offender > 0 ? '#' . $offender : 'the system') . ': ' . $why . '. Only ' . (str_starts_with($k, 'guard:k:') ? 'the ' . $kind . ' calls are' : 'that ticket is') . ' paused; nothing else stops (decisions/0183 §5). Find the cause and resolve it within the ticket\'s terms (rework, or "Escalation done: …", 0183 §7); closing this ticket lifts the pause.';
        $c = GaugeTasks::add($pdo, 'area:alarms', $title, $words, 'The system: a guard rail (' . $k . ', decisions/0183 §5)', self::BY, 0);
        try { GaugeTasks::edit($pdo, $c, ['goal' => $money ? 'Spend stays inside the real API balance, above its floor (0183 §4.3, §4.4).' : 'The cause of the trip is found and resolved, so the paused work runs again without harm (0183 §5).',
            'done_when' => $money ? 'The balance is above its floor and the allocations fit it; this ticket closes by itself.' : 'The cause is fixed, or recorded as a check (0183 §8); closing this ticket lifts the pause.'], self::BY); } catch (Throwable $x) { error_log('guard ticket #' . $c . ': ' . $x->getMessage()); }
        try { GaugeTasks::adrAttach($pdo, $c, '0183', self::BY); } catch (Throwable $x) {}
        try { QueueDispatch::setLane($pdo, $c, $lane, self::BY); } catch (Throwable $x) { error_log('guard ticket lane #' . $c . ': ' . $x->getMessage()); }
        self::put($pdo, $k, ['why' => mb_substr($why, 0, 400), 'at' => gmdate('Y-m-d H:i:s'), 'cause' => $c, 'offender' => $offender, 'kind' => $kind]);
        if ($offender > 0 && $offender !== $c) {
            try { QueueDispatch::record($pdo, $offender, self::BY, 'decision', 'Guard rail tripped: ' . $why . '. Only ' . (str_starts_with($k, 'guard:k:') ? 'the ' . $kind . ' calls are' : 'this ticket is') . ' paused, never failed or Delayed; #' . $c . ' in the ' . ($money ? 'CFO' : 'COO') . '\'s lane finds the cause, and its closing lifts the pause (decisions/0183 §5).', 'project-manager'); }
            catch (Throwable $x) { error_log('guard record #' . $offender . ': ' . $x->getMessage()); }
        }
        ControlLog::add($pdo, 'control', '', 'Guard rail tripped (' . $k . '): ' . $why . '; task #' . $c . ' opened in the ' . $lane . ' lane', self::BY);
        return $c;
    }
}
