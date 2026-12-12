PLAN:
- Cause: ticketOver counts every call in the last NORM_DAYS on the ticket, including calls from earlier stages and from before a pause was last lifted. Spend already ruled on is recounted, so #372's pause stays (or re-trips) on heavy verify/apply calls from earlier stages.
- Change in FlowGuard.php only:
  - New private helper `since($pdo, $id)`: the later of the ticket's current stage start (`stage_at`) and the time of its last "Guard rail lifted: …" decision record (same sources as loop()).
  - `ticketOver` counts only outcomes at or after that moment. `ticketCost` stays pure.
  - `onOutcome` is left as is: its own-call-excluded median per-call test already works that way, and its ticket total goes through the narrowed `ticketOver`.
  - `remeasureOne` already lifts the pause with a "Guard rail lifted" record (via lift()) and returns true when not over. It now also puts the "Escalation done: …" note (0183 §7) on the offender ticket itself, and on the cause (#1213) and CAUSE_1211.
- Assumes: GaugeTasks::task returns an array with 'stage_at' (a 'Y-m-d H:i:s' UTC string or null), as loop() already uses it.
- Assumes: QueueDispatch::record($pdo, $ticket, $by, $kind, $body, $lane) as already used in this file.
- Assumes: outcome 'at' values (control_ticket_sessions.at) are 'Y-m-d H:i:s' UTC strings, so string comparison is valid.
- Tests (under tools/guard-tests) are added by the applying session: a #372-shaped case ($2.13 over 6 mixed verify/apply calls, flat $0.20) lifting under the fix, and a real runaway still tripping.

FILES:
app/lib/FlowGuard.php @ ad09ab8b9fe6c6d9

CHANGES:
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
    /** Ticket $id's calls in the last NORM_DAYS against 2× the sum of their kinds' norms: ticketCost()'s answer. */
    public static function ticketOver(PDO $pdo, int $id): array
    {
        $calls = []; $norm = [];
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd]) if ($tk === $id && $usd > 0) { $calls[] = [$k, $usd]; if (!array_key_exists($k, $norm)) $norm[$k] = self::costNorm($pdo, $k); }
=======
    /** The moment from which ticket $id's calls count: its current stage's start or its pause's last lift, whichever is later (as loop() counts). */
    private static function since(PDO $pdo, int $id): string
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $t = GaugeTasks::task($pdo, $id);
        $since = $t ? (string) ($t['stage_at'] ?? '') : '';
        try {
            $st = $pdo->prepare("SELECT MAX(at) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'");
            $st->execute([$id]); $lf = (string) $st->fetchColumn();
            if ($lf !== '' && $lf > $since) $since = $lf;
        } catch (Throwable $x) {}
        return $since;
    }

    /** Ticket $id's calls since its stage began or its pause last lifted (spend already ruled on is not recounted) against 2× the sum of their kinds' norms: ticketCost()'s answer. */
    public static function ticketOver(PDO $pdo, int $id): array
    {
        $calls = []; $norm = []; $since = self::since($pdo, $id);
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd, , $at]) if ($tk === $id && $usd > 0 && ($since === '' || $at >= $since)) { $calls[] = [$k, $usd]; if (!array_key_exists($k, $norm)) $norm[$k] = self::costNorm($pdo, $k); }
>>>>>>> NEW
<<<<<<< OLD
        foreach (array_unique(array_filter([$cause, self::CAUSE_1211])) as $t) if ($t !== $id)
            try { QueueDispatch::record($pdo, $t, self::BY, 'decision', 'Guard rail lifted on #' . $id . ': ' . $how . '. It had tripped on ' . (string) ($g['why'] ?? '') . ' (the flat done-ticket norm #1126 r7 replaced).', 'project-manager'); } catch (Throwable $x) {}
=======
        $off = (int) ($g['offender'] ?? 0);
        foreach (array_unique(array_filter([$cause, self::CAUSE_1211, $off, $id])) as $t)
            try { QueueDispatch::record($pdo, $t, self::BY, 'decision', 'Escalation done: guard rail lifted on #' . $id . ': ' . $how . '. It had tripped on ' . (string) ($g['why'] ?? '') . ' (the flat done-ticket norm #1126 r7 replaced; only calls since its stage or last lift now count).', 'project-manager'); } catch (Throwable $x) {}
>>>>>>> NEW
