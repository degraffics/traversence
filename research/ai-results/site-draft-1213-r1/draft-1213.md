PLAN:
Cause: remeasureOne() lifts #372's pause only when ticketOver() is no longer over, and ticketOver() counts every call in the last NORM_DAYS, including spend from earlier stages that was already ruled on, so the pause can persist. Change in FlowGuard.php only:
- ticketOver($pdo, $id, $since = '') counts only calls whose outcome is at or after $since. Callers pass '' (all calls in the window) or a cutoff.
- New private helper ticketSince($pdo, $id): the later of the ticket's current stage start (stage_at) and the time of its last 'Guard rail lifted' decision record. The lift cutoff is derived from the record's own time, not from the pause's trip time.
- onOutcome and remeasureOne use ticketOver($pdo, $id, self::ticketSince($pdo, $id)).
- remeasureOne ends with the 'Escalation done: …' note on the ticket and on the cause ticket, in addition to the existing 'Guard rail lifted' record that lift() writes on the offender. It still returns true when the pause is lifted.
- ticketCost stays pure. onOutcome's per-call test keeps its own-call-excluded median.
- The apply session adds the tools/guard-tests cases: one with #372-shaped outcomes ($2.13 over 6 mixed verify/apply calls, flat $0.20) that fails on the old code and passes once lifted, and one where a real runaway still trips.

Assumes: GaugeTasks::task returns the ticket row with 'stage_at' (a 'Y-m-d H:i:s' string or null), 'cleared_at' and 'undone_at'; loop() already reads 'stage_at' from it. If 'stage_at' is null, the stage-start cutoff is ignored.
Assumes: QueueDispatch::record(PDO, int, string, string, string, string, array) inserts a session record with 'at' set to UTC_TIMESTAMP() and throws on failure, so the calls are wrapped in try/catch.
Assumes: TaskCall::KINDS[$kind][2] is the dollar seed, as costNorm already uses it.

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
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0));
    }
=======
    /** The time from which a ticket's calls are counted: its current stage's start or the last 'Guard rail lifted' record on it, whichever is later ('' for none). */
    public static function ticketSince(PDO $pdo, int $id): string
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $since = '';
        try {
            $t = GaugeTasks::task($pdo, $id);
            if ($t && !empty($t['stage_at'])) $since = (string) $t['stage_at'];
            $st = $pdo->prepare("SELECT MAX(at) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Guard rail lifted: %'");
            $st->execute([$id]); $lf = $st->fetchColumn();
            if ($lf !== false && $lf !== null && (string) $lf > $since) $since = (string) $lf;
        } catch (Throwable $x) {}
        return $since;
    }

    /** Ticket $id's calls (since $since when given, else the last NORM_DAYS) against 2× the sum of their kinds' norms: ticketCost()'s answer. */
    public static function ticketOver(PDO $pdo, int $id, string $since = ''): array
    {
        $calls = []; $norm = [];
        foreach (self::outcomes($pdo) as [$tk, $k, , , $usd, , $at]) if ($tk === $id && $usd > 0 && ($since === '' || $at >= $since)) { $calls[] = [$k, $usd]; if (!array_key_exists($k, $norm)) $norm[$k] = self::costNorm($pdo, $k); }
        return self::ticketCost($calls, $norm, self::setting($pdo, 'guard_cost_x', 2.0));
    }
>>>>>>> NEW
<<<<<<< OLD
        $id = (int) substr($k, 8); $c = self::ticketOver($pdo, $id); if ($c['over']) return false;
=======
        $id = (int) substr($k, 8); $c = self::ticketOver($pdo, $id, self::ticketSince($pdo, $id)); if ($c['over']) return false;
>>>>>>> NEW
<<<<<<< OLD
        foreach (array_unique(array_filter([$cause, self::CAUSE_1211])) as $t) if ($t !== $id)
            try { QueueDispatch::record($pdo, $t, self::BY, 'decision', 'Guard rail lifted on #' . $id . ': ' . $how . '. It had tripped on ' . (string) ($g['why'] ?? '') . ' (the flat done-ticket norm #1126 r7 replaced).', 'project-manager'); } catch (Throwable $x) {}
        return true;
=======
        foreach (array_unique(array_filter([$cause, self::CAUSE_1211])) as $t) if ($t !== $id)
            try { QueueDispatch::record($pdo, $t, self::BY, 'decision', 'Guard rail lifted on #' . $id . ': ' . $how . '. It had tripped on ' . (string) ($g['why'] ?? '') . ' (the flat done-ticket norm #1126 r7 replaced).', 'project-manager'); } catch (Throwable $x) {}
        // 0183 §7: the escalation's note, on the offender and on the cause's ticket
        $note = 'Escalation done: ' . (string) ($g['why'] ?? '') . ' is resolved; ' . $how . '. The pause on #' . $id . ' is lifted.';
        foreach (array_unique(array_filter([$id, $cause])) as $t)
            try { QueueDispatch::record($pdo, $t, self::BY, 'decision', $note, 'project-manager'); } catch (Throwable $x) {}
        return true;
>>>>>>> NEW
<<<<<<< OLD
                    $c = self::ticketOver($pdo, $id);
                    if ($c['over']) self::trip(
=======
                    $c = self::ticketOver($pdo, $id, self::ticketSince($pdo, $id));
                    if ($c['over']) self::trip(
>>>>>>> NEW
