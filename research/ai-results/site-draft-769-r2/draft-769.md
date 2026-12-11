PLAN:
Assumes: QueueDispatch::incident() records the incident with who_ref = the who string and (via record()) a 'role' column; I dedupe with a SELECT on control_ticket_sessions (kind='incident', who_ref, task_id, rule='R6', body LIKE 'R6: %standing session on routine work%').
Assumes: TaskCall::isSession($who) stays unchanged (hand-started session = name contains "(session_" and is not a task call); a new TaskCall::isHandStarted($who) is added beside it as the sweep's test, same rule.
Assumes: a release Builder's claim is a ticket whose rel is non-empty (as QueueDispatch.php already tests); the sweep flags only claims with rel = ''.
Assumes: control_gauge_tasks.session holds the claim holder; task calls hold "PM task call (…)", so they are never flagged.
TeamRunner: add const ROUTINE_TASKS = [check, route, draft, review]; route() maps a routine task to 'code' if code settles it, else 'batch', never 'session'. SESSION_TASKS unchanged.
QueueDispatch::sweep: (a) for each open claim held by a hand-started session on a ticket with empty rel, record one R6 incident "standing session on routine work", once per session and ticket; (b) per open ticket, write one 'result' record "Routing (0182 §3): …" naming how each routine step ran, rewritten only when its text changes.
Tests (tools/team-tests) are written by the apply session: route() never gives 'session' for routine tasks; sweep() incident for a hand-started claim, none for a task call or release Builder.
Note: ROUTINE_TASKS is a fixed decision list (decisions/0182 §3), not a tunable.

FILES:
app/lib/TaskCall.php @ 9e95a168f9a3c2b2
app/lib/TeamRunner.php @ 2d4e2b16aa117f73
app/lib/QueueDispatch.php @ cf790471db77c08f

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** The record id of the ticket's last session resolution (0: none), from its help requests, answers and results. */
=======
    /** A hand-started session (not a task call, the system or a person): the sweep's test for a standing session (decisions/0182 §3). */
    public static function isHandStarted(string $who): bool
    {
        return self::isSession($who);
    }

    /** The record id of the ticket's last session resolution (0: none), from its help requests, answers and results. */
>>>>>>> NEW

=== app/lib/TeamRunner.php ===
<<<<<<< OLD
    /** A Work ticket idle this many hours at its stage is stalled, by its priority (decisions/0182 Settled 1: "P1 1 hour, P2 4
=======
    /** Routine agent work (decisions/0182 §3): never a session; code if code settles it, else batch. A fixed list of the decision, not a tunable. */
    public const ROUTINE_TASKS = ['check', 'route', 'draft', 'review'];
    /** A Work ticket idle this many hours at its stage is stalled, by its priority (decisions/0182 Settled 1: "P1 1 hour, P2 4
>>>>>>> NEW
<<<<<<< OLD
            if ($codeSettles) return 'code';
            return in_array($task, self::SESSION_TASKS, true) ? 'session' : 'batch';
=======
            if ($codeSettles) return 'code';
            if (in_array($task, self::ROUTINE_TASKS, true)) return 'batch';   // routine work never uses a session (0182 §3)
            return in_array($task, self::SESSION_TASKS, true) ? 'session' : 'batch';
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        foreach (self::lostCalls($pdo) as $l) $out[] = $l;
        try { require_once __DIR__ . '/TaskCall.php'; foreach (TaskCall::answerSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('queue sweep, questions: ' . $x->getMessage()); }
=======
        foreach (self::lostCalls($pdo) as $l) $out[] = $l;
        try { require_once __DIR__ . '/TaskCall.php'; foreach (TaskCall::answerSweep($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('queue sweep, questions: ' . $x->getMessage()); }
        // sessions only for building and judgement calls (decisions/0182 §3; #200): a hand-started session on a ticket with no release is routine work in a session
        try {
            require_once __DIR__ . '/TaskCall.php';
            $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = '' ORDER BY t.id LIMIT 60");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id = (int) $r['id']; $s = (string) $r['session'];
                if (!TaskCall::isHandStarted($s)) continue;   // a task call or a release Builder is never flagged
                $d = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'incident' AND rule = 'R6' AND who_ref = ? AND body LIKE '%standing session on routine work%'");
                $d->execute([$id, $s]); if ((int) $d->fetchColumn() > 0) continue;   // once per session and ticket
                self::incident($pdo, $id, 'R6', $s, 'standing session on routine work: a hand-started session holds a ticket with no release; routine agent work runs in the runner or batch (decisions/0182 §3)', 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'recorded; routine work goes to TeamRunner/batch');
                $out[] = 'Task #' . $id . ': standing session on routine work (' . $s . ').';
            }
            // how each routine step ran, one 'result' record per ticket, rewritten only when its text changes
            $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' ORDER BY t.id LIMIT 60");
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $tid = (int) $tid;
                $q = $pdo->prepare("SELECT step, COUNT(*) n FROM team_runs WHERE task_id = ? GROUP BY step ORDER BY step");
                try { $q->execute([$tid]); $runs = $q->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $x) { $runs = []; }
                $b = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Called a task session (%'"); $b->execute([$tid]); $calls = (int) $b->fetchColumn();
                $parts = []; foreach ($runs as $x) $parts[] = $x['step'] . ' ×' . (int) $x['n'] . ' (code)';
                if ($calls > 0) $parts[] = 'task call ×' . $calls;
                if (!$parts) continue;
                $text = 'Routing (0182 §3): ' . implode(', ', $parts);
                $l = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'result' AND body LIKE 'Routing (0182 §3):%' ORDER BY id DESC LIMIT 1"); $l->execute([$tid]);
                if ((string) $l->fetchColumn() === $text) continue;
                self::record($pdo, $tid, self::BY, 'result', $text, 'the queue');
            }
        } catch (Throwable $x) { error_log('queue sweep, routing: ' . $x->getMessage()); }
>>>>>>> NEW
