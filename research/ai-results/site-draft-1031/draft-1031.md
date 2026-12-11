PLAN:
- In QueueDispatch::sweep's first query, exclude claims held by a task call (session starting with TaskCall::AS_PREFIX), so a task call that records its 'end' before its outcome keeps its claim; TaskCall::outcome already clears it (its UPDATE sets session = '' where session = the call's name).
- The second query (no live sign) and silent() are unchanged, so a call that never posts an outcome is still returned, and a plain session that ends and keeps its claim is still returned by the first query.
- The prefix is bound as a LIKE parameter, with `%`, `_` and `\` in TaskCall::AS_PREFIX escaped so the prefix matches literally. The query is switched from query() to prepare()/execute().
- TaskCall.php is a reference and not a changed file, so I require it inside sweep (once, like other methods here do), with no new load-order dependency.
- Assumes: TaskCall::AS_PREFIX is the public constant 'PM task call (' as shown in the reference.
- Tests (tools/queue-tests/) are written by the applying session; they are not part of this draft.

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        self::ensure($pdo); self::ensureRecords($pdo); $out = [];
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = ''
            AND (SELECT s.kind FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session ORDER BY s.id DESC LIMIT 1) = 'end' ORDER BY t.id LIMIT 40");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
=======
        self::ensure($pdo); self::ensureRecords($pdo); $out = [];
        // a task call keeps its claim until its outcome (TaskCall::outcome clears it): #1031, help plan G32
        require_once __DIR__ . '/TaskCall.php';
        $callLike = addcslashes(TaskCall::AS_PREFIX, '\\%_') . '%';
        $st = $pdo->prepare("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = ''
            AND t.session NOT LIKE ?
            AND (SELECT s.kind FROM control_ticket_sessions s WHERE s.task_id = t.id AND s.session = t.session ORDER BY s.id DESC LIMIT 1) = 'end' ORDER BY t.id LIMIT 40");
        $st->execute([$callLike]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
>>>>>>> NEW
