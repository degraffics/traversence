PLAN:
- TaskCall::blockedZip (new, pure, beside machinery): returns the zip named in "held by release <zip>" in a refusal detail, '' if none.
- TaskCall::outcome: after the stale/asked handling and the notOnMain step, an apply or verify call with status failed or refused whose machinery($detail)==='apply-send-blocked' and blockedZip() non-empty files no incident and no help request. It records "Task call <call>: waiting on release <zip>" on the ticket via QueueDispatch::record with ['etype'=>'apply-send-blocked'] and returns 'waiting'. Because the row is typed, failures() skips it and it never counts toward the 2-failure escalation. Real failures and mirror-unreadable keep their existing path.
- TaskCall::onReleaseLive (new, beside onLive): for each ticket whose latest "waiting on release <zip>" decision names the release now Live and whose session column is empty, calls start(apply) at once (R38). start()'s held() check makes a still-held file wait again. It returns lines for logging, never throws.
- ReleaseWatch::onLive: after the Live ask, calls TaskCall::onReleaseLive in try/catch with error_log. The call goes at the top, before the "once per release" early return, so a re-entry still restarts waiting applies.
- Assumes: Releases::get row has 'zip_name' (used in ReleaseWatch::tickNow and check). Assumes: Corrections::TYPES contains 'apply-send-blocked' (shown in the reference).
- The tests (task-call-test.php cases) are written by the apply session.

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
=======
    /** Pure: the release zip a refusal's detail says holds the file ("held by release <zip>"), '' when none (#822). */
    public static function blockedZip(string $detail): string
    {
        return preg_match('/\b(?:held|claimed) by (?:another )?release\s+(\S+?\.zip)\b/i', $detail, $m) ? $m[1] : '';
    }

    /**
     * A release went Live (ReleaseWatch::onLive, R38): each ticket whose latest outcome said "waiting on release <zip>" for this zip
     * starts its apply call again at once; start()'s held() check makes a file still held wait again. Lines for the log (#822).
     */
    public static function onReleaseLive(PDO $pdo, string $zip): array
    {
        $out = [];
        try {
            if ($zip === '' || !self::on($pdo)) return [];
            $st = $pdo->prepare("SELECT task_id, MAX(id) FROM control_ticket_sessions WHERE kind = 'decision' AND session LIKE 'PM task call (%' AND body LIKE ? GROUP BY task_id");
            $st->execute(['Task call %: waiting on release ' . $zip . '%']);
            foreach ($st->fetchAll(PDO::FETCH_NUM) as [$tid, $rid]) {
                $tid = (int) $tid;
                $l = $pdo->prepare("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session (apply,%'"); $l->execute([$tid, (int) $rid]);
                if ((int) $l->fetchColumn() > 0) continue;   // an apply call has started since: nothing is waiting
                $w = self::start($pdo, $tid, 'apply');
                $out[] = '#' . $tid . ': ' . ($w === '' ? 'apply call started after release ' . $zip . ' went live' : 'still waiting: ' . $w);
            }
        } catch (Throwable $x) { error_log('release live apply restart: ' . $x->getMessage()); }
        return $out;
    }

    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
>>>>>>> NEW
<<<<<<< OLD
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout'
=======
        // #822: an apply or verify refused at send only because another pending release holds its file is waiting, not failed:
        // no incident, no help request; typed so it is never counted; it starts again on that release's Live (onReleaseLive)
        if (in_array($kind, ['apply', 'verify'], true) && in_array($status, ['failed', 'refused'], true) && self::machinery($detail) === 'apply-send-blocked' && ($bz = self::blockedZip($detail)) !== '') {
            QueueDispatch::record($pdo, $id, $session, 'decision', 'Task call ' . $call . ': waiting on release ' . $bz . ' (its file is held by that release; not a failure, not counted, no help request; the apply call starts again when it is Live, #822).', 'project-manager', ['etype' => 'apply-send-blocked', 'eby' => 'TaskCall']);
            return 'waiting';
        }
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout'
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
        $id = (int) $r['id'];
=======
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
        $id = (int) $r['id'];
        // #822: applies that waited on this release's zip start again now (R38)
        try { require_once __DIR__ . '/TaskCall.php'; foreach (TaskCall::onReleaseLive($pdo, (string) ($r['zip_name'] ?? '')) as $l) error_log('release #' . $id . ' live: ' . $l); }
        catch (Throwable $e) { error_log('release watch, waiting applies #' . $id . ': ' . $e->getMessage()); }
>>>>>>> NEW

QUESTIONS:
- none
