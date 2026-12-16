PLAN:
- In QueueDispatch::sweep, the first claim query (claims whose last own record is 'end') gets `AND t.session NOT LIKE 'PM task call (%'`, so a task call that records its 'end' before its outcome keeps its claim. TaskCall::outcome already clears the claim when the outcome posts.
- The second (no live sign) query and silent() are unchanged, so a call that never posts an outcome is still returned, and a plain session that ends and keeps its claim is still returned.
- The pattern is written as a literal in the SQL because the query is a double-quoted string and the prefix is only used in a LIKE. It mirrors TaskCall::AS_PREFIX ('PM task call ('), and a comment says so. This avoids adding a require of TaskCall before the query, which is only loaded later in the method.
- Assumes: TaskCall::AS_PREFIX is the string 'PM task call (' (seen in the reference). The session column of a task call equals that prefix plus the call id plus ')'.
- Tests under tools/queue-tests/ are written by the applying session; none are changed here.

FILES:
app/lib/QueueDispatch.php @ c8f9b8a7b5cb0246

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = ''
            AND (SELECT s.kind FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session ORDER BY s.id DESC LIMIT 1) = 'end' ORDER BY t.id LIMIT 40");
=======
        // #1031 (help plan G32): a task call ('PM task call (…)', TaskCall::AS_PREFIX) keeps its claim until its outcome record
        // (TaskCall::outcome clears it), even after its 'end' record; the no-live-sign query below still returns one that never posts an outcome.
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = ''
            AND t.session NOT LIKE 'PM task call (%'
            AND (SELECT s.kind FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session ORDER BY s.id DESC LIMIT 1) = 'end' ORDER BY t.id LIMIT 40");
>>>>>>> NEW
