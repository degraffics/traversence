PLAN:
- ticketCost (pure) also returns `kinds` => kind => [usd, n, norm]: the per-kind total, call count and each call's kind norm. `total`, `norms`, `limit`, `calls` and `over` are unchanged, so the existing trip and re-measure behave as before.
- ticketOver already returns ticketCost's whole answer, so it passes `kinds` through with no edit.
- ticketWhy names the costliest kind and its call count, e.g. "6 draft calls, $1.30 against $0.19 each", appended after the existing total sentence. It still works when `kinds` is absent or empty (the words are then the old ones).
- Because the trip words are stored on the guard and the cause ticket, the cause is recorded on the ticket. The sweep lifts the #379 pause when #1203 closes, and the pause also re-measures itself under the kinds' norms (#1126 r7). No other code change is needed.
- Assumes: FlowGuard::ticketCost callers read only the keys total, norms, limit, calls and over (adding a key is safe).
- Assumes: TaskCall::KINDS[$kind][2] is the dollar seed (already used by costNorm, unchanged).
- The test tools/guard-tests/test_ticket_why.php is written by the apply session, not here. Large input files (path::fn naming) are a follow-up, not in this ticket. No migration, UI or FAQ change.

FILES:
app/lib/FlowGuard.php @ ad09ab8b9fe6c6d9

CHANGES:
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
        $tot = 0.0; $sum = 0.0; $n = 0;
        foreach ($calls as [$k, $usd]) { if ($usd <= 0 || ($norm[$k] ?? null) === null) continue; $tot += $usd; $sum += (float) $norm[$k]; $n++; }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $sum];
=======
        $tot = 0.0; $sum = 0.0; $n = 0; $kinds = [];
        foreach ($calls as [$k, $usd]) {
            if ($usd <= 0 || ($norm[$k] ?? null) === null) continue;
            $tot += $usd; $sum += (float) $norm[$k]; $n++;
            if (!isset($kinds[$k])) $kinds[$k] = [0.0, 0, (float) $norm[$k]];
            $kinds[$k][0] += $usd; $kinds[$k][1]++;
        }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $sum, 'kinds' => $kinds];
>>>>>>> NEW
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
=======
        $s = sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
        $top = null; $topKind = '';
        foreach ((array) ($c['kinds'] ?? []) as $k => $v) if ($top === null || $v[0] > $top[0]) { $top = $v; $topKind = (string) $k; }
        if ($top !== null) $s .= sprintf('; the costliest kind is %s: %d %s calls, $%.2f against $%.2f each', $topKind, $top[1], $topKind, $top[0], $top[2]);
        return $s;
>>>>>>> NEW
