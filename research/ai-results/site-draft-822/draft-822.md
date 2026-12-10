PLAN:
- TaskCall::machinery: also name the zip. New pure helper TaskCall::blockedZip(string $detail): string, which reads the release name from "held by release <zip>" or a "release <zip>" after a send.py refusal; '' when none is named.
- TaskCall::outcome: when a failed|refused call of kind apply or verify has machinery(detail) === 'apply-send-blocked', file no incident and no help request. It records a decision outcome row, with etype 'apply-send-blocked' set through the existing record() extras (this is where failures() reads the etype), saying "Task call <call>: waiting on release <zip>", and returns 'waiting'. The ticket's session is already cleared. mirror-unreadable keeps the current path (incident plus help request, typed and uncounted).
- state()/failures(): unchanged. A blocked apply files no incident row, so it is never counted, and a second blocked outcome is not counted either.
- TaskCall::onReleaseLive(PDO, string $zip): finds each ticket whose latest outcome row (via waitingOn) is "waiting on release <zip>" naming this release, and calls start(apply). start() re-checks held(), so a still-held file just waits again, recording a new waiting outcome only if send.py is refused again.
- TaskCall::waitingOn: pure matcher that extracts the zip from a waiting outcome body.
- ReleaseWatch::onLive: after the sync handling, call TaskCall::onReleaseLive in try/catch, as GaugeTasks' verify hook does. The hook must run on every path through onLive, so onLive is split into onLiveSync (the old body) plus a wrapper.
- Assumes: QueueDispatch::record (signature $pdo, $id, $by, $kind, $body, $role, ?array $extra) accepts the extras array whose keys are column names, as in incident()'s ['rule','who']; I assume the key 'etype' is accepted by it.
- Assumes: Releases rows carry 'zip_name' and 'title' (used in name()). The hook matches on zip_name, with and without ".zip".
- Tests (written by the apply session): tools/test_task_call_blocked.php.

FILES:
app/lib/TaskCall.php @ 9d5e3f3487c47d70
app/lib/ReleaseWatch.php @ 8d8b364fc11a775f

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
=======
    /** Pure: the release (zip) name a blocked apply's detail names ("held by release <zip>", "release <zip>" after a send.py refusal), else ''. */
    public static function blockedZip(string $detail): string
    {
        if (preg_match('/\b(?:held|claimed) by (?:another )?release\s+([\w.\-]+)/i', $detail, $m) || preg_match('/send\.py refused[^.]{0,80}?\brelease\s+([\w.\-]+)/i', $detail, $m)) return rtrim($m[1], '.');
        return '';
    }

    /** Pure: the zip a "Task call <call>: waiting on release <zip>" outcome body names, else ''. */
    public static function waitingOn(string $body): string
    {
        return preg_match('/^Task call \S+: waiting on release (\S+)/u', trim($body), $m) ? $m[1] : '';
    }

    /**
     * Release $zip went Live (ReleaseWatch::onLive, R38): each ticket whose latest outcome is "waiting on release <zip>" starts its apply call
     * again at once; start() checks held() again, so a file still held just waits again. Returns how many calls started.
     */
    public static function onReleaseLive(PDO $pdo, string $zip): int
    {
        $zip = trim($zip); if ($zip === '' || !self::on($pdo)) return 0;
        $base = preg_replace('/\.zip$/i', '', $zip); $n = 0;
        $ids = $pdo->query("SELECT DISTINCT task_id FROM control_ticket_sessions WHERE kind = 'outcome' AND body LIKE 'Task call %: waiting on release %' ORDER BY task_id LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $tid) {
            $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' ORDER BY id DESC LIMIT 1"); $st->execute([(int) $tid]);
            $w = self::waitingOn((string) $st->fetchColumn());
            if ($w === '' || preg_replace('/\.zip$/i', '', $w) !== $base) continue;
            try { if (self::start($pdo, (int) $tid, 'apply') === '') $n++; } catch (Throwable $x) { error_log('blocked apply restart #' . $tid . ': ' . $x->getMessage()); }
        }
        return $n;
    }

    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
>>>>>>> NEW
<<<<<<< OLD
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
=======
        // a refusal only because another pending release holds the file is not a failure: no incident, no help request, restarted on that release's Live (0182 §2.4)
        if (in_array($kind, ['apply', 'verify'], true) && self::machinery($detail) === 'apply-send-blocked' && ($zip = self::blockedZip($detail)) !== '') {
            QueueDispatch::record($pdo, $id, $pm, 'outcome', 'Task call ' . $call . ': waiting on release ' . $zip . ' · ' . mb_substr($detail, 0, 300), 'project-manager', ['etype' => 'apply-send-blocked']);
            return 'waiting';
        }
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
>>>>>>> NEW

=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
    public static function onLive(PDO $pdo, array $r): string
    {
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
=======
    public static function onLive(PDO $pdo, array $r): string
    {
        $line = self::onLiveSync($pdo, $r);
        // R38: apply calls that waited on this release start again at once
        try { if (!self::staging() && ($r['state'] ?? '') === 'live') { require_once __DIR__ . '/TaskCall.php'; TaskCall::onReleaseLive($pdo, (string) ($r['zip_name'] ?? '')); } }
        catch (Throwable $e) { error_log('release watch, blocked applies #' . (int) ($r['id'] ?? 0) . ': ' . $e->getMessage()); }
        return $line;
    }

    private static function onLiveSync(PDO $pdo, array $r): string
    {
        if (self::staging() || ($r['state'] ?? '') !== 'live') return '';
>>>>>>> NEW

QUESTIONS:
- Does QueueDispatch::record's last parameter accept ['etype' => …] (it takes ['rule'=>…,'who'=>…] in incident())? If not, the etype must be set by Corrections::tag on the returned record id instead.
