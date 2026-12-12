PLAN:
- Cause (from the brief): #367's verify said "not shown, needs the next nightly pass" and failed. onVerifyFailed turned that into a rework apply with nothing to build, and the verify/apply cycle repeated at one stage until FlowGuard::loop tripped.
- TaskCall::notShownJob($pdo, $t, $detail): returns the due job key (Scheduler::JOBS) or ''. It returns a key only when the failure detail says "not shown", the ticket's done_when names a job (jobsMeant), and that job has no finished job_runs row since liveAt.
- TaskCall::verifyEarly returns a reason when notShownJob finds such a job, so the call counts as early: onOutcome → onVerifyEarly records VERIFY_EARLY, no rework, nothing counted.
- verifyEarly is declared with ($pdo, $id, $call) only and has no detail. onOutcome therefore passes the detail as an optional fourth parameter, "string $detail = ''"; the existing callers (outcome, reopenSweep) stay valid, with reopenSweep passing nothing.
- TaskCall::onVerifyFailed refuses the rework when every unmet part is "not shown", i.e. the detail reads "not shown" and carries no other failure wording. In that case it records the wait through verifyWait/jobWait, which names the job from done_when, and returns the reason. If no job is named, it still refuses, because an apply would have nothing to build.
- verifyWait is unchanged: it already reads the job wait via jobWait, so the verify restarts on the job's run event (waitSweep).
- FlowGuard::loop does not count verify calls that were recorded as early (earlySet), by subtracting them from the count when $kind is verify.
- The test file, written by the apply session: tools/guard-tests/test_verify_not_shown_loop.php.
- Assumes: Database::t('job_runs') gives the quoted table name (read-only definition given). job_runs.finished_at and started_at columns, as already used in jobWait. TaskCall::earlySet returns call => true, as shown.
- Assumes: the detail text of a failed verify contains "not shown" (case-insensitive) for such parts, as in the brief.

FILES:
app/lib/TaskCall.php @ 529b548c6f344618
app/lib/FlowGuard.php @ fcc9c81ed5254837

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public static function verifyEarly(PDO $pdo, int $id, string $call): string
    {
        if (!preg_match('/-(\d{12})$/', $call, $m) || !($d = DateTime::createFromFormat('ymdHis', $m[1], new DateTimeZone('UTC')))) return '';
        $t = GaugeTasks::task($pdo, $id); if (!$t) return '';
=======
    public static function verifyEarly(PDO $pdo, int $id, string $call, string $detail = ''): string
    {
        if (!preg_match('/-(\d{12})$/', $call, $m) || !($d = DateTime::createFromFormat('ymdHis', $m[1], new DateTimeZone('UTC')))) return '';
        $t = GaugeTasks::task($pdo, $id); if (!$t) return '';
        if ($detail !== '' && ($nj = self::notShownJob($pdo, $t, $detail)) !== '') return 'its verdict says a part is not shown and needs ' . $nj . ', which has not run since Live';
>>>>>>> NEW
<<<<<<< OLD
    /** #1136 r13: a verify call that ran too early ($why: verifyEarly) is no failure: no rework, nothing counted; its verify starts on the event. */
=======
    /** Pure-ish: true when a verify's failure detail is only "not shown" parts (nothing for an apply to build). */
    public static function onlyNotShown(string $detail): bool
    {
        if (!preg_match('/\bnot shown\b/i', $detail)) return false;
        return !preg_match('/\b(?:fails?|failed|wrong|incorrect|broken|missing|error|does not|doesn\'t|mismatch)\b/i', preg_replace('/\bnot shown\b/i', '', $detail));
    }

    /** The scheduled job its Done when names that has not finished a run since Live, when the verdict says a part is "not shown"; else ''. */
    public static function notShownJob(PDO $pdo, array $t, string $detail): string
    {
        if (!preg_match('/\bnot shown\b/i', $detail)) return '';
        $jobs = self::jobsMeant((string) ($t['done_when'] ?? '')); if ($jobs === []) return '';
        $since = self::liveAt($pdo, $t) - 120;
        foreach ($jobs as $j) {
            try { $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ? AND finished_at IS NOT NULL AND UNIX_TIMESTAMP(started_at) >= ?'); $st->execute([$j, $since]); if ((int) $st->fetchColumn() === 0) return $j; }
            catch (Throwable $x) { return $j; }
        }
        return '';
    }

    /** #1136 r13: a verify call that ran too early ($why: verifyEarly) is no failure: no rework, nothing counted; its verify starts on the event. */
>>>>>>> NEW
<<<<<<< OLD
            if ($zip !== '' && $rel === $zip) $pdo->prepare("UPDATE control_gauge_tasks SET rel = '' WHERE id = ? AND rel = ?")->execute([$id, $zip]);
=======
            if ($zip !== '' && $rel === $zip) $pdo->prepare("UPDATE control_gauge_tasks SET rel = '' WHERE id = ? AND rel = ?")->execute([$id, $zip]);
>>>>>>> NEW
<<<<<<< OLD
            $zip = trim((string) ($t['rel'] ?? ''));
            $what = trim((string) preg_replace('/\s*·?\s*\(cost \$.*$/su', '', $detail)); if ($what === '') $what = 'its Done when was not shown on live';
=======
            $zip = trim((string) ($t['rel'] ?? ''));
            // #1240: every unmet part is "not shown": nothing for an apply to build, so no rework; wait on the job's run instead
            if (self::onlyNotShown($detail)) {
                $wt = self::verifyWait($pdo, $t);
                $why = $wt !== null ? $wt[0] . $wt[1] : 'every unmet part is "not shown": nothing for an apply to build';
                if ($wt !== null) self::sayOnce($pdo, $id, $wt[0], $wt[1]);
                QueueDispatch::record($pdo, $id, $pm, 'decision', self::VERIFY_EARLY . $call . ': every unmet part is "not shown", so there is nothing to rework. ' . mb_substr($why, 0, 400), 'project-manager');
                return 'not reworked: ' . $why;
            }
            $what = trim((string) preg_replace('/\s*·?\s*\(cost \$.*$/su', '', $detail)); if ($what === '') $what = 'its Done when was not shown on live';
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'verify' && $status === 'failed' && self::machinery($detail) === '' && ($early = self::verifyEarly($pdo, $id, $call)) !== '') { self::onVerifyEarly($pdo, $id, $call, $early, $pm); return 'early'; }
=======
        if ($kind === 'verify' && $status === 'failed' && self::machinery($detail) === '' && ($early = self::verifyEarly($pdo, $id, $call, $detail)) !== '') { self::onVerifyEarly($pdo, $id, $call, $early, $pm); return 'early'; }
>>>>>>> NEW
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
        $n = (int) $st->fetchColumn();
        $norm = self::norms($pdo, $kind)['calls']; $min = (int) self::setting($pdo, 'guard_loop_calls', 6);
=======
        $n = (int) $st->fetchColumn();
        if ($kind === 'verify') {   // #1240: a verify recorded as early/waiting (VERIFY_EARLY) is no loop
            require_once __DIR__ . '/TaskCall.php';
            $cs = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Called a task session (verify, call %' AND at >= ? AND id > ?"); $cs->execute([$id, $since, $lid]);
            $early = TaskCall::earlySet($pdo, $id);
            foreach ($cs->fetchAll(PDO::FETCH_COLUMN) as $b) if (preg_match('/call ([^\s)]+)\)/', (string) $b, $cm) && isset($early[$cm[1]])) $n--;
            $n = max(0, $n);
        }
        $norm = self::norms($pdo, $kind)['calls']; $min = (int) self::setting($pdo, 'guard_loop_calls', 6);
>>>>>>> NEW
