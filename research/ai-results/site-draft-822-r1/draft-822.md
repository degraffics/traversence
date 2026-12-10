PLAN:
- Assumes: QueueDispatch::record's last param ($x) accepts ['etype'=>…]; checked against Corrections::TYPES by Corrections::check, and 'apply-send-blocked' is a TYPE (the brief says so), so the call is valid (ticket brief's answered Q).
- Assumes: the release's pending zip name is in the refusal detail as 'held by release <zip>' (the brief); blockedZip returns '' when absent.
- TaskCall::blockedZip (new, beside machinery): pure, reads the zip from 'held by release <zip>' in a detail, '' if none.
- TaskCall::outcome: for an apply/verify call that ended failed|refused with machinery()==='apply-send-blocked' and a zip, it files no incident and no help request. It records 'Task call <call>: waiting on release <zip>' through QueueDispatch::record as an 'outcome' with ['etype'=>'apply-send-blocked'] and returns 'waiting'. That record is itself an outcome, so it re-enters onRecord → outcome(); parseOutcome doesn't match it (status 'waiting'), so it returns '' harmlessly. failures() skips outcome rows typed as machinery, so nothing counts toward 2 and the ticket stays unescalated. The session column is already cleared above that line. Mirror-unreadable, site-unreachable and real failures keep their paths.
- TaskCall::onReleaseLive (new, beside onLive): for each ticket whose latest outcome record says 'waiting on release <zip>' naming the release now Live, it calls start(apply) at once (R38). start()'s held() re-check makes a still-held file wait again. It skips tickets whose waiting row is already followed by a later 'Called a task session' record, and skips when task calls are off.
- ReleaseWatch::onLive: after the Live event it calls TaskCall::onReleaseLive in try/catch with error_log. It runs before the once-per-release early return, because the sync state can already exist. In the staging and non-live early return, nothing runs.
- Test the apply session adds: tools/pm-task/task-call-test.php (blocked outcome gives a waiting row, failures()==0, no incident or help request; a second blocked call is still not escalated; Live starts apply; a real failure still escalates at 2).

FILES:
app/lib/TaskCall.php @ cf7e5ba1b7c5071b
app/lib/ReleaseWatch.php @ 8d8b364fc11a775f

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
=======
    /** Pure: the release zip a refusal detail names ("held by release <zip>"), else ''. */
    public static function blockedZip(string $detail): string
    {
        return preg_match('/\b(?:held|claimed) by release\s+([\w.\-]+\.zip|[\w.\-]+)/i', $detail, $m) ? rtrim($m[1], '.,;:') : '';
    }

    /**
     * A release went Live (ReleaseWatch::onLive, R38): every ticket whose latest outcome says it waits on that release's zip starts its
     * apply call again at once. start()'s held() re-check makes a file another release still holds wait again. Returns the tickets started.
     */
    public static function onReleaseLive(PDO $pdo, array $r): array
    {
        $out = [];
        $zip = trim((string) ($r['zip_name'] ?? '')); if ($zip === '' || !self::on($pdo)) return $out;
        $base = preg_replace('/\.zip$/i', '', $zip);
        $st = $pdo->prepare("SELECT w.task_id, w.id FROM control_ticket_sessions w WHERE w.kind = 'outcome' AND w.body LIKE 'Task call %: waiting on release %'
            AND (w.body LIKE ? OR w.body LIKE ?)
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions n WHERE n.task_id = w.task_id AND n.id > w.id AND (n.kind = 'outcome' OR (n.kind = 'decision' AND n.body LIKE 'Called a task session%')))");
        $st->execute(['%waiting on release ' . $zip, '%waiting on release ' . $base]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $w) {
            $id = (int) $w['task_id'];
            try { if (self::start($pdo, $id, 'apply') === '') $out[] = $id; }
            catch (Throwable $x) { error_log('apply after release live #' . $id . ': ' . $x->getMessage()); }
        }
        return $out;
    }

    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
>>>>>>> NEW
<<<<<<< OLD
        $type = self::machinery($detail);
        $rid = QueueDispatch::incident(
=======
        $type = self::machinery($detail);
        // #822: an apply refused only because another pending release holds the file waits for that release: no failure, no incident, no help request
        if (in_array($kind, ['apply', 'verify'], true) && in_array($status, ['failed', 'refused'], true) && $type === 'apply-send-blocked' && ($zip = self::blockedZip($detail)) !== '') {
            QueueDispatch::record($pdo, $id, $pm, 'outcome', 'Task call ' . $call . ': waiting on release ' . $zip, 'project-manager', ['etype' => 'apply-send-blocked']);
            return 'waiting';
        }
        $rid = QueueDispatch::incident(
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
        $id = (int) $r['id'];
        if (self::get($pdo, (string) $id)) return '';   // once per release
=======
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
        $id = (int) $r['id'];
        // #822: tickets whose apply waits on this release start again now (R38), whether or not its sync was already asked
        try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onReleaseLive($pdo, $r); } catch (Throwable $e) { error_log('apply after release live #' . $id . ': ' . $e->getMessage()); }
        if (self::get($pdo, (string) $id)) return '';   // once per release
>>>>>>> NEW
