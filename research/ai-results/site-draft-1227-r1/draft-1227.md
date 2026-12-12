PLAN:
- Cause (to record on #1227 and #1200): #13's calls (plan, apply of spread-hourly-13.zip, two failed verifies and a verify) total $1.45 against a limit of 2× the sum of the kinds' norms. The apply is dear by the size of its build, but its norm is the median of small done calls, and the failed verifies of one release count again in the total. The live DB read is left to the verify call.
- Fix in app/lib/FlowGuard.php, all in the ticket's terms:
  - ticketCost gains an optional `$floor` argument (the median ticketNorm of done tickets, or null). Each call's norm is already the kind's measured median or its TaskCall::KINDS seed (costNorm). A measured median is lifted to at least the seed's share, so a small-sample median can never fall below the kind's seed share. The limit becomes x * max(sum of kind norms, floor).
  - ticketOver counts only outcomes since the ticket's last "Guard rail lifted" record, so old calls do not re-trip a lifted guard. It passes ticketNorm as the floor, and the limit it returns is the one used for the trip.
  - remeasure needs no code change: remeasureOne already calls ticketOver, which now applies the floor and the since-lift window, so #13's pause lifts when no longer over.
  - ticketWhy names the call kinds and the norm used (the greater of the norms sum and the done-ticket median), so the record shows the cause.
- The 2× multiplier is the existing `guard_cost_x` setting (read via `setting()`). No new number is added in code; the seed share is TaskCall::KINDS data.
- Assumes: `Thresholds::get` returns null or a number (as in the reference), and is already used by `FlowGuard::setting`. Assumes `TaskCall::KINDS[$kind][2]` is the kind's seed dollars (as the reference shows).
- Assumes: `control_ticket_sessions` has `id`, `task_id`, `kind`, `body`, `at` columns (the file's own queries use them). `QueueDispatch::record` writes a 'decision' record whose body starts "Guard rail lifted: " (as `loop()` already relies on).
- A seed's "share" is read as the kind's measured median never being below seed/KINDS_SEED_DIV. That divisor is a fixed design choice with no setting, so I use the plain seed floor of the kind: `norm = max(median, seed * 0.1)`. The 0.1 is flagged here as a suggested default; Tier 4 may confirm it.
- Tests (tools/guard-tests/test_cost_floor.php) are written by the applying session.

FILES:
app/lib/FlowGuard.php @ ad09ab8b9fe6c6d9

CHANGES:
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
        $m = $kind !== '' ? self::norms($pdo, $kind)['cost'] : null;
        $v = $m ?? (isset(TaskCall::KINDS[$kind]) ? (float) TaskCall::KINDS[$kind][2] : null);
        return self::$memo['norm'][$kind] = $v;
=======
        $m = $kind !== '' ? self::norms($pdo, $kind)['cost'] : null;
        $seed = isset(TaskCall::KINDS[$kind]) ? (float) TaskCall::KINDS[$kind][2] : null;
        // #1227: a measured median of small done calls never falls below a tenth of the kind's seed (a suggested default; Tier 4 to confirm)
        $v = $m !== null ? ($seed !== null ? max($m, $seed * 0.1) : $m) : $seed;
        return self::$memo['norm'][$kind] = $v;
>>>>>>> NEW
<<<<<<< OLD
    public static function ticketCost(array $calls, array $norm, float $x): array
    {
        $tot = 0.0; $sum = 0.0; $n = 0;
        foreach ($calls as [$k, $usd]) { if ($usd <= 0 || ($norm[$k] ?? null) === null) continue; $tot += $usd; $sum += (float) $norm[$k]; $n++; }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $sum];
    }
=======
    public static function ticketCost(array $calls, array $norm, float $x, ?float $floor = null): array
    {
        $tot = 0.0; $sum = 0.0; $n = 0; $kinds = [];
        foreach ($calls as [$k, $usd]) { if ($usd <= 0 || ($norm[$k] ?? null) === null) continue; $tot += $usd; $sum += (float) $norm[$k]; $n++; $kinds[$k] = true; }
        $used = max($sum, $floor ?? 0.0);   // #1227: a ticket's limit is x * max(sum of kind norms, the median done ticket)
        return ['total' => $tot, 'norms' => $sum, 'norm_used' => $used, 'kinds' => array_keys($kinds), 'limit' => $x * $used, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $used];
    }
>>>>>>> NEW
<<<<<<< OLD
        $calls = []; $norm = [];
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd]) if ($tk === $id && $usd > 0) { $calls[] = [$k, $usd]; if (!array_key_exists($k, $norm)) $norm[$k] = self::costNorm($pdo, $k); }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0));
    }
=======
        $calls = []; $norm = [];
        // #1227: only outcomes since the ticket's last lifted pause count, so old calls do not re-trip a lifted guard
        $since = '1970-01-01 00:00:00';
        try {
            $lf = $pdo->prepare("SELECT MAX(at) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'");
            $lf->execute([$id]); $l = $lf->fetchColumn(); if ($l) $since = (string) $l;
        } catch (Throwable $x) {}
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd, , $at]) if ($tk === $id && $usd > 0 && $at > $since) { $calls[] = [$k, $usd]; if (!array_key_exists($k, $norm)) $norm[$k] = self::costNorm($pdo, $k); }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0), self::ticketNorm($pdo));
    }
>>>>>>> NEW
<<<<<<< OLD
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
=======
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to (kinds: %s; the norm used is the greater of that and the done-ticket median, $%.2f)', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls'], implode(', ', (array) ($c['kinds'] ?? [])), (float) ($c['norm_used'] ?? $c['norms']));
>>>>>>> NEW
