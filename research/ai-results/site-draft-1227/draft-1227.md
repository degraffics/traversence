PLAN:
- Cause (to record on #1227 and #1200): an apply is dear by the size of its build, but its norm is the median of small done apply calls; failed or escalated verifies of one release add to the total. #13's plan, apply of spread-hourly-13.zip, two failed verifies and a verify together cost $1.45 against 2× the sum of the kinds' norms, so ticketOver tripped. The live DB read is left to the verify call; this draft does not claim the exact numbers.
- Floor per call: a call's norm is never below its TaskCall::KINDS seed's share. "Share" is read as the seed (KINDS[kind][2]) times the new Thresholds key guard_seed_floor (default 0.1, a setting, not a code number).
- Floor per ticket: the limit is x * max(sum of kind norms, the median ticketNorm of done tickets).
- ticketOver counts only outcomes after the ticket's last lifted pause: the highest id of a "Guard rail lifted: %" record on it, as loop() does.
- ticketWhy names the kinds and the norm used.
- remeasureOne already re-runs ticketOver and lifts; it passes through the new ticketCost signature unchanged. The ticketNorm and the per-call floor are measured inside ticketOver and applied in ticketCost, so the pure function stays pure.
- Assumes: Thresholds::get($pdo, 'guard_seed_floor') returns null when the key is not in Thresholds::GATES; setting() then falls back to the default. The key should also be added to Thresholds::GATES with that default and its reason, but app/lib/Thresholds.php was not given, so it is left to a follow-up release. Until then the fallback default applies.
- Assumes: a "Guard rail lifted: %" record is written on the offender ticket by lift(), as already used in loop().
- ticketCost's new 4th and 5th params are optional ($doneNorm, $floorShare), so existing callers and tests keep working.
- ticketWhy's new third param is optional, same reason.
- Tests (tools/guard-tests/test_cost_floor.php) are written by the applying session.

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
    public static function ticketCost(array $calls, array $norm, float $x, ?float $doneNorm = null, float $floorShare = 0.0, array $seed = []): array
    {
        $tot = 0.0; $sum = 0.0; $n = 0; $kinds = [];
        foreach ($calls as [$k, $usd]) {
            if ($usd <= 0 || ($norm[$k] ?? null) === null) continue;
            $nk = max((float) $norm[$k], $floorShare * (float) ($seed[$k] ?? 0));   // a call's norm is never below its seed's share
            $tot += $usd; $sum += $nk; $n++; $kinds[$k] = ($kinds[$k] ?? 0) + 1;
        }
        $base = max($sum, $doneNorm ?? 0.0);   // a normal multi-call release cannot look 2x over the done tickets' median either
        return ['total' => $tot, 'norms' => $sum, 'base' => $base, 'done_norm' => $doneNorm, 'kinds' => $kinds, 'limit' => $x * $base, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $base];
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
        // only outcomes since this ticket's last lifted pause count, so old calls do not re-trip a lifted guard
        $lid = 0;
        try { $lf = $pdo->prepare("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'"); $lf->execute([$id]); $lid = (int) $lf->fetchColumn(); } catch (Throwable $x) {}
        $since = '';
        if ($lid > 0) { try { $at = $pdo->prepare('SELECT at FROM control_ticket_sessions WHERE id = ?'); $at->execute([$lid]); $since = (string) $at->fetchColumn(); } catch (Throwable $x) {} }
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd, , $at]) if ($tk === $id && $usd > 0 && ($since === '' || $at > $since)) {
            $calls[] = [$k, $usd];
            if (!array_key_exists($k, $norm)) { $norm[$k] = self::costNorm($pdo, $k); $seed[$k] = isset(TaskCall::KINDS[$k]) ? (float) TaskCall::KINDS[$k][2] : 0.0; }
        }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0), self::ticketNorm($pdo), self::setting($pdo, 'guard_seed_floor', 0.1), $seed);
    }
>>>>>>> NEW
<<<<<<< OLD
    public static function ticketWhy(array $c, float $x): string
    {
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
    }
=======
    public static function ticketWhy(array $c, float $x): string
    {
        $ks = []; foreach ((array) ($c['kinds'] ?? []) as $k => $n) $ks[] = $n . ' ' . $k;
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to (%s; the norm used $%.2f, the larger of that sum and the done tickets\' median)', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls'], implode(', ', $ks), (float) ($c['base'] ?? $c['norms']));
    }
>>>>>>> NEW
