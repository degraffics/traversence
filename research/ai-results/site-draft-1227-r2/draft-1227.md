PLAN:
- Cause (to record on #1227 and #1200): #13's $1.45 is plan + apply + failed verifies of one release counted together against 2x the sum of kind norms. Each kind's norm is the median of small done calls, while an apply is dear by the size of its build; failed or escalated verifies of one release count again. The trip reason (ticketWhy) shows the norms sum. The live DB read is left to the verify call.
- ticketCost: a call's norm is now at least a floor, its TaskCall::KINDS seed's share (seed x guard_norm_floor_pct / 100). The limit is x * max(sum of kind norms, $floor), where $floor is the median ticketNorm of done tickets, passed in by ticketOver.
- ticketOver: counts only outcomes after the ticket's last lifted pause (latest "Guard rail lifted:" record on the ticket), so old calls do not re-trip a lifted guard. Passes the floor to ticketCost.
- remeasureOne already re-runs ticketOver and lifts #13's pause when no longer over; sweep() offers the next call. No change needed.
- ticketWhy: names the call kinds and the norm used.
- New setting guard_norm_floor_pct in Thresholds (path: app/lib/Thresholds.php). Not in the scope file, so a default of 20 is read from FlowGuard::setting with a fallback; it is not a GATES key, and Tier 4 confirms. It is a fixed fallback because I cannot change Thresholds. The apply session may add the GATES row.
- Assumes: QueueDispatch::record(PDO, int, string, string, string, string, array) returns the new record id; the lift record is a 'decision' with a body starting "Guard rail lifted: ", as lift() writes it. outcomes() rows are [ticket, kind, call, status, usd, detail, at], where at is 'Y-m-d H:i:s' UTC.
- Assumes: TaskCall::KINDS[$kind][2] is the seed dollars (7.50 for apply).
- Pure ticketCost keeps its signature plus two optional args, so the existing tests still call it.

FILES:
app/lib/FlowGuard.php @ ad09ab8b9fe6c6d9

CHANGES:
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
    public static function ticketCost(array $calls, array $norm, float $x): array
    {
        $tot = 0.0; $sum = 0.0; $n = 0;
        foreach ($calls as [$k, $usd]) { if ($usd <= 0 || ($norm[$k] ?? null) === null) continue; $tot += $usd; $sum += (float) $norm[$k]; $n++; }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $sum];
    }
=======
    public static function ticketCost(array $calls, array $norm, float $x, array $seed = [], float $floorTicket = 0.0): array
    {
        $tot = 0.0; $sum = 0.0; $n = 0; $kinds = [];
        foreach ($calls as [$k, $usd]) {
            if ($usd <= 0 || ($norm[$k] ?? null) === null) continue;
            $nk = max((float) $norm[$k], (float) ($seed[$k] ?? 0.0));   // a kind's norm is never below its seed's share
            $tot += $usd; $sum += $nk; $n++; $kinds[$k] = round($nk, 2);
        }
        $base = max($sum, $floorTicket);   // and a ticket's limit is never below the median done ticket's total
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $base, 'calls' => $n, 'kinds' => $kinds, 'floor' => $floorTicket, 'over' => $n > 0 && $tot > $x * $base];
    }
>>>>>>> NEW
<<<<<<< OLD
        $calls = []; $norm = [];
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd]) if ($tk === $id && $usd > 0) { $calls[] = [$k, $usd]; if (!array_key_exists($k, $norm)) $norm[$k] = self::costNorm($pdo, $k); }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0));
    }
=======
        require_once __DIR__ . '/TaskCall.php';
        $calls = []; $norm = []; $seed = [];
        // only outcomes after this ticket's last lifted pause count: old calls never re-trip a lifted guard
        $since = '';
        try { $st = $pdo->prepare("SELECT MAX(at) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'"); $st->execute([$id]); $since = (string) $st->fetchColumn(); }
        catch (Throwable $x) { $since = ''; }
        $pct = self::setting($pdo, 'guard_norm_floor_pct', 20.0) / 100;   // Assumes a seed share of 20%; a Thresholds row needs Tier 4
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd, , $at]) if ($tk === $id && $usd > 0 && ($since === '' || $at > $since)) {
            $calls[] = [$k, $usd];
            if (!array_key_exists($k, $norm)) { $norm[$k] = self::costNorm($pdo, $k); $seed[$k] = isset(TaskCall::KINDS[$k]) ? (float) TaskCall::KINDS[$k][2] * $pct : 0.0; }
        }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0), $seed, (float) (self::ticketNorm($pdo) ?? 0.0));
    }
>>>>>>> NEW
<<<<<<< OLD
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
=======
        $kinds = []; foreach ((array) ($c['kinds'] ?? []) as $k => $v) $kinds[] = $k . ' $' . number_format((float) $v, 2);
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to (kinds: %s; floor of done tickets $%.2f)', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls'], $kinds ? implode(', ', $kinds) : 'none', (float) ($c['floor'] ?? 0));
>>>>>>> NEW

QUESTIONS:
- None.
