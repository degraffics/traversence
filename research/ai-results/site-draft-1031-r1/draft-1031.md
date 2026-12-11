PLAN:
- In QueueDispatch::sweep, the first claim query (claims whose last own record is 'end') gets `AND t.session NOT LIKE 'PM task call (%'`, built from TaskCall::AS_PREFIX. A task call that records its 'end' before its outcome therefore keeps its claim until TaskCall::outcome clears it.
- The second query (no live sign) and QueueDispatch::silent() are unchanged, so a call that never posts an outcome is still returned, and so is a plain session that ends and keeps its claim.
- Assumes: TaskCall::AS_PREFIX is 'PM task call (' (a public const, as given in the reference). It contains no LIKE wildcards, so it is safe in a LIKE pattern.
- sweep already runs `require_once __DIR__ . '/TaskCall.php'` inside its own try block, but only after lostCalls; lostCalls also requires it, but the constant needs it loaded before the first query. I add a `require_once` just before the query.
- The test (tools/queue-tests/, MariaDB) is written by the applying session and is not part of this draft.

FILES:
app/lib/QueueDispatch.php @ cf790471db77c08f

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = ''
            AND (SELECT s.kind FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session ORDER BY s.id DESC LIMIT 1) = 'end' ORDER BY t.id LIMIT 40");
=======
        // help plan G32 (#1031): a task call records its 'end' before its outcome; its claim stays until TaskCall::outcome clears it
        // (a call that never posts an outcome is still returned by silent() and the no-live-sign rule below)
        require_once __DIR__ . '/TaskCall.php';
        $callLike = TaskCall::AS_PREFIX . '%';
        $st = $pdo->prepare("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = ''
            AND t.session NOT LIKE ?
            AND (SELECT s.kind FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session ORDER BY s.id DESC LIMIT 1) = 'end' ORDER BY t.id LIMIT 40");
        $st->execute([$callLike]);
>>>>>>> NEW
