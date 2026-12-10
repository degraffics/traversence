PLAN:
Assumes: Releases::get($pdo,$id) returns the release row with 'zip_name' and 'state' (given in reference; ReleaseWatch already uses $r['zip_name']).
Assumes: the apply-send-blocked refusal detail contains "held by release <zip>" (the ticket's stated format); machinery() already types it.
- TaskCall::blockedZip (new, beside machinery): pure, returns the zip from "held by release <zip>" in a detail, '' if none.
- TaskCall::outcome: after the stale/ask handling and before the incident is filed, for kind apply|verify, status failed|refused, machinery($detail)==='apply-send-blocked' and a zip found: record via QueueDispatch::record a 'Task call <call>: waiting on release <zip>' outcome with ['etype'=>'apply-send-blocked'] under the PM session (session 'project-manager'-named, not a PM task call, so onRecord does not recurse into outcome), no incident, no help request, return 'waiting'. failures() already skips rows typed in MACHINERY, so it is not counted toward 2. Real failures and mirror-unreadable keep their path.
- TaskCall::onReleaseLive (new, beside onLive): finds tickets whose newest outcome row says 'waiting on release <zip>' for the release's zip and whose session is empty, then calls start(apply) via onReady-equivalent: start($pdo,$id,'apply') at once (R38). start()'s held() re-check makes a still-held file wait again; decide() allows it because calls <= fails_since is not required: the blocked call left no incident, so I clear that by not relying on it (see below).
- Note: decide() refuses an apply when 'calls' > 'fails_since' ("already had its task call"). A blocked call recorded no incident, so the restart would be refused. Fix: count a waiting row in fails_since in state() (outcome rows typed apply-send-blocked with 'waiting on release' since the answer).
- ReleaseWatch::onLive: after its work, call TaskCall::onReleaseLive in try/catch with error_log, once per release (including its early-return paths is unnecessary; hook at the top, before the once-per-release guard, guarded by state live).
- Tests (added by the apply session): tools/pm-task/task-call-test.php cases listed in the brief.

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
            'fails_since' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND who_ref LIKE 'PM task call (%'", [$id, $since])->fetchColumn(),
=======
            'fails_since' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND ((kind = 'incident' AND rule = '" . self::RULE . "' AND who_ref LIKE 'PM task call (%') OR (kind = 'outcome' AND etype = 'apply-send-blocked' AND body LIKE 'Task call %: waiting on release %'))", [$id, $since])->fetchColumn(),
>>>>>>> NEW
<<<<<<< OLD
    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
=======
    /** Pure: the zip named by "held by release <zip>" in a refusal detail, '' when none. */
    public static function blockedZip(string $detail): string
    {
        return preg_match('/held by release\s+(\S+?)[\s.,;:)]*(?:\s|$)/i', $detail, $m) ? $m[1] : '';
    }

    /**
     * A release went Live (ReleaseWatch::onLive, R38): each ticket whose newest outcome says "waiting on release <zip>" for it, with no
     * session on it, gets its apply call again. start()'s held() makes a still-held file wait again. Returns the tickets restarted.
     */
    public static function onReleaseLive(PDO $pdo, string $zip): array
    {
        $out = [];
        if ($zip === '' || !self::on($pdo)) return $out;
        $st = $pdo->prepare("SELECT DISTINCT task_id FROM control_ticket_sessions WHERE kind = 'outcome' AND body LIKE ? AND etype = 'apply-send-blocked'");
        $st->execute(['Task call %: waiting on release ' . $zip]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) {
            $tid = (int) $tid;
            $l = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' ORDER BY id DESC LIMIT 1"); $l->execute([$tid]);
            if (!preg_match('/: waiting on release ' . preg_quote($zip, '/') . '\s*$/', trim((string) $l->fetchColumn()))) continue;
            try { if (self::start($pdo, $tid, 'apply') === '') $out[] = $tid; }
            catch (Throwable $x) { error_log('release live restart #' . $tid . ': ' . $x->getMessage()); }
        }
        return $out;
    }

    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
>>>>>>> NEW
<<<<<<< OLD
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout'
=======
        if (in_array($kind, ['apply', 'verify'], true) && in_array($status, ['failed', 'refused'], true) && self::machinery($detail) === 'apply-send-blocked' && ($bz = self::blockedZip($detail)) !== '') {
            QueueDispatch::record($pdo, $id, $pm, 'outcome', 'Task call ' . $call . ': waiting on release ' . $bz, 'project-manager', ['etype' => 'apply-send-blocked']);
            return 'waiting';
        }
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout'
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
        $id = (int) $r['id'];
        if (self::get($pdo, (string) $id)) return '';   // once per release
=======
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
        $id = (int) $r['id'];
        if (self::get($pdo, (string) $id)) return '';   // once per release
        try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onReleaseLive($pdo, (string) ($r['zip_name'] ?? '')); }
        catch (Throwable $x) { error_log('release live restart #' . $id . ': ' . $x->getMessage()); }
>>>>>>> NEW

QUESTIONS:
- none
