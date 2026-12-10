PLAN:
- Assumes: TaskCall::machinery() returns 'apply-send-blocked' for a refusal detail like "send.py refused … held by release <zip>"; the zip name is read from "held by release <zip>" in that detail, as TaskCall::held() words it ("claimed by release <zip>") and as send.py is reported to say it; the ticket's text gives this form.
- Assumes: Corrections::TYPES accepts 'apply-send-blocked' (Corrections::check only validates; the ticket brief says it is a TYPE).
- Assumes: the 'outcome' record the new "waiting" row writes goes through QueueDispatch::record, so TaskCall::onRecord ignores it (session is not a PM task call and the kind 'outcome' with a non-"Task call" session returns at the elseif chain); a body "Task call <call>: waiting on release <zip>" does not match parseOutcome (no done|timeout|… status), so it never re-enters outcome().
- TaskCall::blockedZip (new, beside machinery): returns the zip name from "(?:held|claimed) by release <zip>" in a detail, '' if none.
- TaskCall::outcome: after the stale/asked handling, before the G24 notOnMain line, a failed|refused apply|verify call whose machinery($detail)==='apply-send-blocked' and blockedZip()!=='' clears the call, files no incident and no help request, records "Task call <call>: waiting on release <zip>" with etype 'apply-send-blocked' by the PM, and returns 'waiting'. failures() skips the typed row (it excludes MACHINERY-typed incidents; this row is an outcome typed so, which its NOT EXISTS clause matches by the call id, but no incident exists to count). Mirror-unreadable and real failures keep their path.
- TaskCall::onReleaseLive (new, beside onLive): for each ticket whose newest "waiting on release <zip>" outcome names the release now Live (by zip name) and that has no later "Called a task session (apply" record, calls start(apply) via onReady (R38). start()'s held() re-check makes a still-held file wait again.
- ReleaseWatch::onLive: after the Live event line is built, call TaskCall::onReleaseLive in try/catch with error_log. Because onLive has several returns, the call is placed at its top, after the staging/state guard, so it runs once per Live event.
- Tests the apply session adds: tools/pm-task/task-call-test.php cases (blocked outcome: waiting row, failures()==0, no incident or help request; a second blocked outcome still not escalated; Live starts apply; a real failure still escalates at 2).
- Follow-up: the drain's held() path stays as backstop.

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
=======
    /** Pure: the release zip a send refusal names ("held by release <zip>" / "claimed by release <zip>"), else ''. */
    public static function blockedZip(string $detail): string
    {
        return preg_match('/\b(?:held|claimed) by release (\S+\.zip)/i', $detail, $m) ? rtrim($m[1], '.,;)') : '';
    }

    /**
     * A release went Live (ReleaseWatch::onLive, R38): each ticket whose latest outcome says "waiting on release <that zip>" gets its
     * apply call again at once. start()'s held() check makes a file still held by another release wait again. Returns the tickets called.
     */
    public static function onReleaseLive(PDO $pdo, string $zip): array
    {
        $zip = trim($zip); $out = [];
        if ($zip === '' || !self::on($pdo)) return $out;
        $st = $pdo->prepare("SELECT w.task_id FROM control_ticket_sessions w WHERE w.kind = 'outcome' AND w.body LIKE ?
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = w.task_id AND c.id > w.id AND c.kind = 'decision' AND c.body LIKE 'Called a task session (apply%')
            GROUP BY w.task_id");
        $st->execute(['Task call %: waiting on release ' . $zip]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) {
            try { $t = GaugeTasks::task($pdo, (int) $tid); if ($t && self::onReady($pdo, $t) === '') $out[] = (int) $tid; }
            catch (Throwable $x) { error_log('release live apply #' . $tid . ': ' . $x->getMessage()); }
        }
        return $out;
    }

    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
>>>>>>> NEW
<<<<<<< OLD
        if ($status === 'stale') $status = 'failed';
=======
        if ($status === 'stale') $status = 'failed';
        // #822: an apply refused at send only because another pending release holds its file is waiting, not failed: no incident, no help
        // request, not counted; it starts again on that release's Live event (onReleaseLive, R38)
        if (in_array($kind, ['apply', 'verify'], true) && in_array($status, ['failed', 'refused'], true) && self::machinery($detail) === 'apply-send-blocked' && ($bz = self::blockedZip($detail)) !== '') {
            QueueDispatch::record($pdo, $id, $pm, 'outcome', 'Task call ' . $call . ': waiting on release ' . $bz, 'project-manager', ['etype' => 'apply-send-blocked']);
            return 'waiting';
        }
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        $id = (int) $r['id'];
        if (self::get($pdo, (string) $id)) return '';   // once per release
=======
        $id = (int) $r['id'];
        // #822: tickets whose apply waits on this release's zip start again now (R38)
        try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onReleaseLive($pdo, (string) ($r['zip_name'] ?? '')); } catch (Throwable $x) { error_log('release live apply: ' . $x->getMessage()); }
        if (self::get($pdo, (string) $id)) return '';   // once per release
>>>>>>> NEW

QUESTIONS:
- None.
