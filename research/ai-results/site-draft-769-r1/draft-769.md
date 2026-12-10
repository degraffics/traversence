PLAN:
- TaskCall::isSession stays the one who-test (hand-started session only). Add TaskCall::isHandStarted(string $who) beside it for the sweep to use.
- TeamRunner: add const ROUTINE_TASKS (check, route, draft, review). route() maps them to 'code' when code settles, else 'batch', never 'session'. SESSION_TASKS is unchanged.
- QueueDispatch::sweep: for a claim held by a hand-started session on a ticket with empty rel, record one R6 incident "standing session on routine work", once per session and ticket. It checks the existing incident records first, because incident() itself does not dedupe. Task calls ("PM task call (") and release Builders (rel set) are skipped.
- sweep also writes one 'result' record per Work ticket, "Routing (0182 §3): ...", naming how each routine step ran (code, batch or task call). It is rewritten only when its text changes. It is attributed to the queue's own BY identity so the task-call hooks (onRecord) ignore it. A 'result' record not starting "Batch" is ignored by onRecord, and record() also fires the PM event and teamStep. To avoid a storm, the routing result is only written when the text differs from the last such record.
- Assumes: TaskCall::AS_PREFIX is the task-call session prefix (given). Assumes: ai_batches.ticket exists (confirmed by the ticket brief). Assumes: control_ticket_sessions.id is monotone, so the newest "Routing (0182 §3)" record is found by ORDER BY id DESC.
- Routing text built from records: a batch exists if ai_batches has a row for the ticket; a task call exists if a "Called a task session" decision record exists; else "code". Each of the four routine steps is named in the text.
- Tests (tools/team-tests) are written by the applying session: route() never 'session' for routine steps; sweep() incident for hand-started claim, none for task call or release Builder.

FILES:
app/lib/TaskCall.php @ 103fe34e96064974
app/lib/TeamRunner.php @ 64950626a3e79717
app/lib/QueueDispatch.php @ 12000edc62b474ab

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** The record id of the ticket's last session resolution (0: none), from its help requests, answers and results. */
=======
    /** A hand-started session (not a task call, the system or a person): the only who a standing-session incident is about (decisions/0182 §3, #769). */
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
    /** Routine agent work (checks, routing, drafting, reviews) never takes a session: code, else batch (decisions/0182 §3, #769). */
    public const ROUTINE_TASKS = ['check', 'route', 'draft', 'review'];
    /** A Work ticket idle this many hours at its stage is stalled, by its priority (decisions/0182 Settled 1: "P1 1 hour, P2 4
>>>>>>> NEW
<<<<<<< OLD
            if ($codeSettles) return 'code';
            return in_array($task, self::SESSION_TASKS, true) ? 'session' : 'batch';
=======
            if ($codeSettles) return 'code';
            if (in_array($task, self::ROUTINE_TASKS, true)) return 'batch';   // routine work is never a session (0182 §3)
            return in_array($task, self::SESSION_TASKS, true) ? 'session' : 'batch';
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'brief'
=======
        // Sessions only for building and judgement calls (decisions/0182 §3, #769): a hand-started session holding a claim on a ticket with no
        // release named is standing on routine work: one R6 incident per session and ticket. Task calls and release Builders get none.
        require_once __DIR__ . '/TaskCall.php';
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = '' ORDER BY t.id LIMIT 60");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id']; $s = (string) $r['session'];
            if (!TaskCall::isHandStarted($s)) continue;
            $q = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'incident' AND rule = 'R6' AND who_ref = ? AND body LIKE '%standing session on routine work%'");
            $q->execute([$id, $s]);
            if ((int) $q->fetchColumn() > 0) continue;
            self::incident($pdo, $id, 'R6', $s, 'standing session on routine work: a session holds the ticket with no release named; sessions are for building and judgement calls, routine work runs in the runner or batch (decisions/0182 §3)', 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'recorded; the claim is not removed here');
            $out[] = 'Task #' . $id . ': standing session on routine work (' . $s . ').';
        }
        // the routing, in words, per Work ticket (0182 §3): how each routine step ran; rewritten only when it changes
        $hasB = (bool) $pdo->query("SHOW TABLES LIKE 'ai_batches'")->fetchColumn();
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage IN ('planning', 'building', 'implementation', 'confirmation') ORDER BY t.id LIMIT 60");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) {
            $tid = (int) $tid;
            $b = 0; if ($hasB) { try { $b = (int) $pdo->query('SELECT COUNT(*) FROM ' . Database::t('ai_batches') . ' WHERE ticket = ' . $tid)->fetchColumn(); } catch (Throwable $x) {} }
            $c = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Called a task session%'"); $c->execute([$tid]);
            $calls = (int) $c->fetchColumn();
            $how = ($b > 0 ? 'batch' : 'code') . ($calls > 0 ? ' and task call' : '');
            $txt = 'Routing (0182 §3): checks, routing, drafting and reviews ran by ' . $how . ($b > 0 ? ' (' . $b . ' batch' . ($b === 1 ? '' : 'es') . ')' : '') . ($calls > 0 ? ' (' . $calls . ' task call' . ($calls === 1 ? '' : 's') . ')' : '') . '; no standing session.';
            $l = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'result' AND session = ? AND body LIKE 'Routing (0182 §3)%' ORDER BY id DESC LIMIT 1");
            $l->execute([$tid, self::BY]);
            if ((string) $l->fetchColumn() === $txt) continue;
            self::record($pdo, $tid, self::BY, 'result', $txt, 'the queue');
        }
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'brief'
>>>>>>> NEW
