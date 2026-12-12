PLAN:
Cause (from the brief): #367's verify said a part is "not shown, needs the next nightly pass". onVerifyFailed turned it into a rework apply with nothing to build. verify/apply then repeated at one stage until FlowGuard::loop tripped. verifyEarly misses a "not shown: needs event X" verdict.
Changes:
1. TaskCall::verifyEarly: after the existing checks, return a reason when the failure detail says a part is "not shown" and names a due event (a Scheduler::JOBS job by key, or a recurring run) that has not run since Live. It takes an optional `$detail` parameter (default ''), so existing callers still work. The check is two new helpers, `notShown` and `pendingEvent`.
2. TaskCall::outcome: pass `$detail` to verifyEarly. onVerifyEarly already records VERIFY_EARLY (no rework, uncounted) and starts the verify on its event through onLive, which waits via verifyWait/jobWait.
3. TaskCall::onVerifyFailed: when every unmet part is "not shown" (nothing for an apply to build), do not rework. Record a wait and return a reason. The wait goes through verifyWait/jobWait, which `onLive` reads. The verify call itself is marked early, so it is not counted.
4. TaskCall::verifyWait: also cover a Done when whose jobs are named only through the recorded detail. Existing jobsMeant handling is kept; no signature change.
5. FlowGuard::loop: do not count verify calls recorded as early (TaskCall::VERIFY_EARLY decisions). Their call ids are subtracted from the count.
Assumes: Scheduler::JOBS keys are job names matching job_runs.job (used by jobWait already). Assumes: Database::t('job_runs') as used in jobWait. Assumes: the failure detail text contains the phrase "not shown" (verify brief says so).
Not changed: the verify brief wording (follow-up, out of scope).

FILES:
app/lib/TaskCall.php @ 529b548c6f344618
app/lib/FlowGuard.php @ fcc9c81ed5254837

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public static function verifyEarly(PDO $pdo, int $id, string $call): string
    {
=======
    public static function verifyEarly(PDO $pdo, int $id, string $call, string $detail = ''): string
    {
>>>>>>> NEW
<<<<<<< OLD
        if ($sec > 0 && $at < ($due = self::liveAt($pdo, $t) + $sec)) return 'it started ' . gmdate('H:i', $at) . ' UTC, before the recurring run its Done when names was due after Live (' . gmdate('H:i', $due) . ' UTC)';
        return '';
    }
=======
        if ($sec > 0 && $at < ($due = self::liveAt($pdo, $t) + $sec)) return 'it started ' . gmdate('H:i', $at) . ' UTC, before the recurring run its Done when names was due after Live (' . gmdate('H:i', $due) . ' UTC)';
        if ($detail !== '' && self::notShown($detail) && ($ev = self::pendingEvent($pdo, $t, $detail)) !== '') return 'its verdict says a part is "not shown" and needs ' . $ev . ', which has not run since Live';
        return '';
    }

    /** Pure: whether a verify's failure detail says a part is "not shown" (needs an event, nothing for an apply to build). */
    public static function notShown(string $detail): bool
    {
        return (bool) preg_match('/\bnot shown\b/i', $detail);
    }

    /** The due event a "not shown" verdict (or the Done when) names that has not run since Live: a Scheduler job key, or a recurring run; '' when none. */
    public static function pendingEvent(PDO $pdo, array $t, string $detail): string
    {
        $jobs = self::jobsNamed($detail) ?: self::jobsMeant((string) ($t['done_when'] ?? ''));
        $since = self::waitSince($pdo, $t) - 120;
        foreach ($jobs as $j) {
            try { $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ? AND finished_at IS NOT NULL AND UNIX_TIMESTAMP(started_at) >= ?'); $st->execute([$j, $since]); if ((int) $st->fetchColumn() === 0) return $j; }
            catch (Throwable $x) { return $j; }
        }
        if (!$jobs && preg_match('/\b(next|nightly|hourly|daily|weekly)\b/i', $detail) && ($sec = self::recurringWait((string) ($t['done_when'] ?? $detail))) > 0 && time() < self::waitSince($pdo, $t) + $sec) return 'its recurring run';
        return '';
    }
>>>>>>> NEW
<<<<<<< OLD
            $what = trim((string) preg_replace('/\s*·?\s*\(cost \$.*$/su', '', $detail)); if ($what === '') $what = 'its Done when was not shown on live';
=======
            $what = trim((string) preg_replace('/\s*·?\s*\(cost \$.*$/su', '', $detail)); if ($what === '') $what = 'its Done when was not shown on live';
            // #1240: every unmet part is "not shown" (it needs an event, nothing for an apply to build): no rework; wait on that event instead
            if (self::notShown($what) && !preg_match('/\b(wrong|differs|mismatch|broken|missing from|error)\b/i', $what)) {
                $ev = self::pendingEvent($pdo, $t, $what);
                $wt = self::verifyWait($pdo, $t);
                self::sayOnce($pdo, $id, self::WAIT_RUN, 'its verify found only "not shown" parts' . ($ev !== '' ? ' that need ' . $ev : '') . '; no rework (nothing to build): ' . ($wt !== null ? $wt[1] : 'the verify starts again when that event has run (#1240).'));
                return 'every unmet part is "not shown": waits on its event, no rework (#1240)';
            }
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'verify' && $status === 'failed' && self::machinery($detail) === '' && ($early = self::verifyEarly($pdo, $id, $call)) !== '') {
=======
        if ($kind === 'verify' && $status === 'failed' && self::machinery($detail) === '' && ($early = self::verifyEarly($pdo, $id, $call, $detail)) !== '') {
>>>>>>> NEW

=== app/lib/FlowGuard.php ===
<<<<<<< OLD
        $n = (int) $st->fetchColumn();
        $norm = self::norms($pdo, $kind)['calls']; $min = (int) self::setting($pdo, 'guard_loop_calls', 6);
=======
        $n = (int) $st->fetchColumn();
        if ($kind === 'verify') {   // #1240: a verify recorded as early (TaskCall::VERIFY_EARLY) is no loop: it waited on its event
            require_once __DIR__ . '/TaskCall.php';
            $n = max(0, $n - count(TaskCall::earlySet($pdo, $id)));
        }
        $norm = self::norms($pdo, $kind)['calls']; $min = (int) self::setting($pdo, 'guard_loop_calls', 6);
>>>>>>> NEW
