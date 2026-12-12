PLAN:
- Cause (from the code; #1126's live records are not given): `ticketOver` judges each call against `costNorm`, a median that includes that call. `costNorm` has no floor, so a cheap measured median ($0.21) sits below a normal call. Old calls also keep counting after a pause lifts. `ticketWhy` does not name the call or norm used.
- `costNorm`: take the larger of the measured median and the TaskCall::KINDS seed, so a cheap median never goes below the seed. A kind with no seed keeps the measured median; no median and no seed gives null.
- `ticketOver`: count only outcomes after the ticket's last lifted pause, using the newest "Guard rail lifted: …" record on the ticket. For each call, the norm is `normFor`: the kind's median over its done calls with this call left out (as `onOutcome` does), floored by the seed. `ticketCost` stays pure, so each call is passed with its own norm by giving it kind keys `kind#call`.
- `ticketWhy`: names the call carrying the largest overshoot and the norm used. `ticketCost` adds 'worst' (call id and norm).
- `onOutcome`: its ticket check goes through the same `ticketOver`, so both checks share one measure. The single-call check also floors its norm by the seed, so it uses the same measure.
- Assumes: TaskCall::KINDS[$kind][2] is the seed dollars (shown in the reference). Assumes: `control_ticket_sessions` has `id` and `task_id`; `lift()` records bodies starting 'Guard rail lifted: ' (seen in `loop` and `lift`). Assumes: `outcomes()` rows are oldest first with call ids unique per call.
- Tests under tools/ and faq.md are written by the applying session.

FILES:
app/lib/FlowGuard.php @ ad09ab8b9fe6c6d9

CHANGES:
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
        $m = $kind !== '' ? self::norms($pdo, $kind)['cost'] : null;
        $v = $m ?? (isset(TaskCall::KINDS[$kind]) ? (float) TaskCall::KINDS[$kind][2] : null);
        return self::$memo['norm'][$kind] = $v;
    }
=======
        $m = $kind !== '' ? self::norms($pdo, $kind)['cost'] : null;
        return self::$memo['norm'][$kind] = self::floored($m, $kind);
    }

    /** #1201: a measured norm kept at or above its kind's seed (TaskCall::KINDS' dollars), so a cheap median never makes a normal call look 2× over. */
    private static function floored(?float $measured, string $kind): ?float
    {
        require_once __DIR__ . '/TaskCall.php';
        $seed = isset(TaskCall::KINDS[$kind]) ? (float) TaskCall::KINDS[$kind][2] : null;
        if ($measured === null) return $seed;
        return $seed === null ? $measured : max($measured, $seed);
    }

    /** #1201: a kind's norm without one call's own cost in its median (as onOutcome does), floored by the seed. */
    private static function normWithout(PDO $pdo, string $kind, string $call): ?float
    {
        $rest = []; $mine = false;
        foreach (self::outcomes($pdo) as [, $k, $c, $s, $u]) { if ($c === $call && !$mine) { $mine = true; continue; } if ($k === $kind && $s === 'done' && $u > 0) $rest[] = $u; }
        return self::floored(self::median($rest), $kind);
    }
>>>>>>> NEW
<<<<<<< OLD
        $tot = 0.0; $sum = 0.0; $n = 0;
        foreach ($calls as [$k, $usd]) { if ($usd <= 0 || ($norm[$k] ?? null) === null) continue; $tot += $usd; $sum += (float) $norm[$k]; $n++; }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $sum];
    }
=======
        $tot = 0.0; $sum = 0.0; $n = 0; $worst = ''; $wn = 0.0; $wr = 0.0;
        foreach ($calls as $row) {
            $k = $row[0]; $usd = $row[1]; $call = (string) ($row[2] ?? '');
            $nk = $call !== '' && array_key_exists($k . '#' . $call, $norm) ? $k . '#' . $call : $k;
            if ($usd <= 0 || ($norm[$nk] ?? null) === null) continue;
            $tot += $usd; $sum += (float) $norm[$nk]; $n++;
            $r = $usd / max(0.0001, (float) $norm[$nk]); if ($r > $wr) { $wr = $r; $worst = $call; $wn = (float) $norm[$nk]; }
        }
        return ['total' => $tot, 'norms' => $sum, 'limit' => $x * $sum, 'calls' => $n, 'over' => $n > 0 && $tot > $x * $sum, 'worst' => $worst, 'worst_norm' => $wn];
    }
>>>>>>> NEW
<<<<<<< OLD
        $calls = []; $norm = [];
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd]) if ($tk === $id && $usd > 0) { $calls[] = [$k, $usd]; if (!array_key_exists($k, $norm)) $norm[$k] = self::costNorm($pdo, $k); }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0));
    }
=======
        // #1201: only calls since the ticket's last lifted pause count, each against its own kind's norm left without that call
        $lf = $pdo->prepare("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'");
        $lf->execute([$id]); $lid = (int) $lf->fetchColumn(); $since = '';
        if ($lid > 0) { $at = $pdo->prepare('SELECT at FROM control_ticket_sessions WHERE id = ?'); $at->execute([$lid]); $since = (string) $at->fetchColumn(); }
        $calls = []; $norm = [];
        foreach (self::outcomes($pdo) as [$tk, $k, $c, , $usd, , $at2]) if ($tk === $id && $usd > 0 && ($since === '' || $at2 > $since)) {
            $calls[] = [$k, $usd, $c]; $norm[$k . '#' . $c] = $k === '' ? null : self::normWithout($pdo, $k, $c);
        }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0));
    }
>>>>>>> NEW
<<<<<<< OLD
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']);
=======
        $w = ($c['worst'] ?? '') !== '' ? sprintf(' (the dearest call %s, judged against a norm of $%.2f)', $c['worst'], (float) ($c['worst_norm'] ?? 0)) : '';
        return sprintf('its calls together cost $%.2f, more than %s× the $%.2f its %d calls\' kind norms add up to', $c['total'], rtrim(rtrim(number_format($x, 1), '0'), '.'), $c['norms'], $c['calls']) . $w;
>>>>>>> NEW
<<<<<<< OLD
                $rest = []; $mine = false; foreach (self::outcomes($pdo) as [$tk, $k, $c, $s, $u]) { if ($c === $call && !$mine) { $mine = true; continue; } if ($k === $kind && $s === 'done' && $u > 0) $rest[] = $u; }
                $norm = self::median($rest);
                if ($norm !== null && $usd > $x * $norm) {
=======
                $rest = []; $mine = false; foreach (self::outcomes($pdo) as [$tk, $k, $c, $s, $u]) { if ($c === $call && !$mine) { $mine = true; continue; } if ($k === $kind && $s === 'done' && $u > 0) $rest[] = $u; }
                $norm = self::median($rest);
                if ($norm !== null) $norm = self::floored($norm, $kind);   // #1201: the same floored measure as the ticket check
                if ($norm !== null && $usd > $x * $norm) {
>>>>>>> NEW

QUESTIONS:
- none
