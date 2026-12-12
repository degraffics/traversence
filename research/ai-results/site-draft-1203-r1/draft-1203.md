PLAN:
- Root cause: #379's six redrafts were measured against one flat $0.19 norm. r7 (#1126) already measures a ticket against 2x the sum of its calls' kind norms, so six draft calls get six draft norms. The only remaining gap is that a trip's words name only the total.
- `ticketCost` also returns `kinds` (kind => [usd, n, norm]). Calls with no known norm stay out of it, as they already do from the totals.
- `ticketOver` passes `ticketCost`'s answer through unchanged, so it picks up `kinds` with no edit.
- `ticketWhy` appends the costliest kind by dollars, its call count and its per-call norm, e.g. "; 6 draft calls, $1.30 against $0.19 each". Without `kinds` (a caller that builds the array by hand) it keeps the old words.
- A trip's history record and the cause ticket then name the kind that drives the cost.
- `remeasureOne` is not changed. Its own lift wording does not use `ticketWhy`.
- Assumes: TaskCall::KINDS is a map of kind => [turns, minutes, dollars, description], as the reference shows. Only `FlowGuard::costNorm` reads it, and this change does not touch that code.
- Assumes: `ticketCost`'s only callers are `ticketOver` and the apply session's pure test, and both read the array by key. The added `kinds` key breaks neither.
- Assumes: `FlowGuard::outcomes` returns calls with `kind` '' when the kind is unknown. Such a call has no norm in `ticketOver`'s `$norm`, so `ticketCost` skips it already.
- Test (written by the apply session, not here): tools/guard-tests/test_ticket_why.php. Six draft calls at $0.22 with norm $0.19 is not over, with limit 2 × 6 × 0.19 = $2.28. Seven calls at $0.40 is over, and `ticketWhy` names draft.
- Follow-up, not this ticket: name large files as path::fn so a draft's input stays small.
- No migration, no UI, no FAQ change.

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
            $kinds[$k] = [($kinds[$k][0] ?? 0.0) + $usd, ($kinds[$k][1] ?? 0) + 1, (float) $norm[$k]];   // kind => [usd, calls, norm each]
        }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'kinds' => $kinds, 'over' => $n > 0 && $tot > $x * $sum];
>>>>>>> NEW
<<<<<<< OLD
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
=======
        $s = sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
        $top = null; $topKind = '';
        foreach ((array) ($c['kinds'] ?? []) as $k => $v) if ($top === null || $v[0] > $top[0]) { $top = $v; $topKind = (string) $k; }
        if ($top !== null) $s .= sprintf('; %d %s call%s, $%.2f against $%.2f each', $top[1], $topKind, $top[1] === 1 ? '' : 's', $top[0], $top[2]);
        return $s;
>>>>>>> NEW
