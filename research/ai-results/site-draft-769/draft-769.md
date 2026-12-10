PLAN:
- TaskCall: add `callOf(string $session): string` ('' unless a task call, using AS_PREFIX) so `isSession` stays the one who-test (its negation plus a hand-start test), and add `isHandStarted(string $who): bool` (a session, not a task call, not system, not a person).
- TeamRunner: add `ROUTINE_TASKS` (check, route, draft, review) and make `route()` map them to 'code' (if code settles) else 'batch'; never 'session'. `SESSION_TASKS` stays as is.
- QueueDispatch::sweep: after the existing steps, (1) for each ticket whose claim `session` is a hand-started session (TaskCall::isSession is true, i.e. not a task call) and which is not a release Builder (the ticket has no release in `rel`... see Assumes), record one R6 incident 'standing session on routine work' once per session/ticket; (2) write one 'result' record per ticket naming how each routine step ran (code, batch or task call), from team_runs and the ticket's task-call decision records.
- Assumes: a Builder claim is tied to a release when `control_gauge_tasks.rel` is non-empty (the ticket-level release link used elsewhere in this file).
- Assumes: "routine work" for a hand-started claim = claim at stage planning (no release), since a Builder for a release has `rel` set.
- Assumes: the 0182 §3 routing record dedupes by a body prefix 'Routing (0182 §3):' and is rewritten only when its text changes.
- Assumes: TaskCall::isSession(session) returns true for hand-started sessions only (it does: contains '(session_' and not the task-call prefix).
- Tests are written by the apply session (tools/team-tests).

FILES:
app/lib/TeamRunner.php @ 64950626a3e79717
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/TaskCall.php @ 103fe34e96064974

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
    public const SESSION_TASKS = ['apply', 'verify', 'collect', 'scope', 'approve', 'mockup', 'design-review'];
=======
    public const ROUTINE_TASKS = ['check', 'route', 'draft', 'review'];   // routine agent work (decisions/0182 §3): runner code or batch, never a session
    public const SESSION_TASKS = ['apply', 'verify', 'collect', 'scope', 'approve', 'mockup', 'design-review'];
>>>>>>> NEW
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
            if ($codeSettles) return 'code';
            return in_array($task, self::SESSION_TASKS, true) ? 'session' : 'batch';
=======
            if ($codeSettles) return 'code';
            if (in_array($task, self::ROUTINE_TASKS, true)) return 'batch';   // routine work never gets a session
            return in_array($task, self::SESSION_TASKS, true) ? 'session' : 'batch';
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'brief'
=======
        // who holds a claim (#769): a hand-started session on a ticket with no release is a standing session on routine work (R6)
        require_once __DIR__ . '/TaskCall.php';
        foreach ($pdo->query("SELECT t.id, t.session, t.rel FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' ORDER BY t.id LIMIT 60")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $id = (int) $c['id']; $s = (string) $c['session'];
            if (!TaskCall::isSession($s)) continue;   // a task call (PM task call (...)): one-shot by design
            if (trim((string) $c['rel']) !== '') continue;   // a Builder tied to a release: one-shot
            $q = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'incident' AND rule = 'R6' AND who_ref = ? AND body LIKE '%standing session on routine work%'");
            $q->execute([$id, $s]); if ((int) $q->fetchColumn() > 0) continue;
            self::incident($pdo, $id, 'R6', $s, 'standing session on routine work: a hand-started session holds it with no release named', 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'recorded; routine work belongs to the runner, batch or a task call (decisions/0182 §3)');
            $out[] = 'Task #' . $id . ': incident, ' . $s . ' is a standing session on routine work.';
        }
        // how each routine step ran, one result record per ticket (0182 §3), rewritten only when it changes
        $hasRuns = (bool) $pdo->query("SHOW TABLES LIKE 'team_runs'")->fetchColumn();
        if ($hasRuns) foreach ($pdo->query("SELECT task_id, GROUP_CONCAT(DISTINCT step ORDER BY step SEPARATOR ', ') steps FROM team_runs WHERE task_id > 0 AND at > UTC_TIMESTAMP() - INTERVAL 1 DAY GROUP BY task_id LIMIT 60")->fetchAll(PDO::FETCH_ASSOC) as $g) {
            $id = (int) $g['task_id'];
            $b = $pdo->prepare("SELECT COUNT(*) FROM ai_batches WHERE ticket = ?"); $nb = 0; try { $b->execute([$id]); $nb = (int) $b->fetchColumn(); } catch (Throwable $x) {}
            $k = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Called a task session%'"); $k->execute([$id]); $nk = (int) $k->fetchColumn();
            $body = 'Routing (0182 §3): steps run in code: ' . $g['steps'] . ' · batch drafts: ' . $nb . ' · task calls: ' . $nk . '; no standing session did routine work.';
            $l = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'result' AND body LIKE 'Routing (0182 §3):%' ORDER BY id DESC LIMIT 1"); $l->execute([$id]);
            if ((string) $l->fetchColumn() === $body) continue;
            try { self::record($pdo, $id, self::BY, 'result', $body, 'the queue'); } catch (Throwable $x) { error_log('routing record #' . $id . ': ' . $x->getMessage()); }
        }
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'brief'
>>>>>>> NEW

QUESTIONS:
- None blocking. Assumption to verify: `ai_batches.ticket` exists (TeamRunner::draftBatch queries it, so it does) and a release Builder is recognised by a non-empty `rel`.
