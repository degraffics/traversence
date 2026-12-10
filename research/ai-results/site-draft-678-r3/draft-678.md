PLAN:
- TaskCall::parseOutcome accepts a 5th status 'waiting' ('Task call <call>: waiting · <event>'). Assumes: the ticket's "4th status" counts done|timeout|refused|failed; stale and asked already exist, so 'waiting' is added to the regex only.
- TaskCall::outcome: for a verify call a 'waiting' outcome frees the ticket (the session column is already cleared at the top), files no incident and no help request, and records a decision "Verify not yet observable: waits on <event>" (marker NOT_YET) on the ticket as the PM. A non-verify call saying 'waiting' becomes 'failed' as before.
- TaskCall::failures counts incidents only, so a waiting record never counts toward the 2-failure escalation (0182 §2.4); a comment says so.
- TaskCall::decide: the 'already had its call' and escalation tests read the counts of incidents (fails, fails_since) and of 'Called a task session' records, never the waiting marker. A verify has no 'already had its call' check at all (apply only). A comment says a NOT_YET marker alone never trips either. No code change is needed in decide beyond that comment.
- TaskCall::onEvent(pdo, event) (new, beside onLive): for every Live ticket (implementation or confirmation, not cleared or undone, no session) whose latest verify-related record is a NOT_YET marker naming that event and with no 'Called a task session (verify' record after it, it starts one verify call (R38). One call per ticket per event.
- TaskCall::briefFrom (verify lines): a part needing a named event that has not yet run ends 'RESULT: waiting — <event>', not fail. The result-line text also lists waiting for verify.
- staging_night_tick.php: calls TaskCall::onEvent($pdo, 'staging_night_tick') after StagingSite::putState('night', …) is saved. The early exits stay, because then the full pass did not run.
- Assumes: Scheduler::run('staging_night_tick') names the event 'staging_night_tick' (the brief's wording). Assumes: GaugeTasks::task returns cleared_at, undone_at, session and stage (as used by start()).
- The apply session adds the tests under tools/ and notes whether .github/workflows/pm-task.yml needs a 'waiting' result line (outside the site, out of scope).

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public const MAX_FAILS = 2;
    /** A session's result
=======
    public const MAX_FAILS = 2;
    /** A verify call that can't yet see its Done when ends "waiting · <event>": recorded with this marker, neither pass nor failure (#678). */
    public const NOT_YET = 'Verify not yet observable: waits on ';
    /** A session's result
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /**
     * The stall step's session ask (TeamRunner::askHelp;
=======
    /**
     * An event ran (R38; #678): every Live ticket whose latest verify marker waits on $event, with no verify call since it, gets one verify
     * call now. Returns how many calls started. Never throws.
     */
    public static function onEvent(PDO $pdo, string $event): int
    {
        $n = 0;
        try {
            if (!self::on($pdo)) return 0;
            $st = $pdo->prepare("SELECT m.task_id, m.id FROM control_ticket_sessions m WHERE m.kind = 'decision' AND m.body LIKE ?
                AND m.id = (SELECT MAX(x.id) FROM control_ticket_sessions x WHERE x.task_id = m.task_id AND x.kind = 'decision' AND (x.body LIKE 'Verify not yet observable%' OR x.body LIKE 'Called a task session (verify,%'))");
            $st->execute([self::NOT_YET . $event . '%']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $id = (int) $row['task_id'];
                $t = GaugeTasks::task($pdo, $id);
                if (!$t || !in_array((string) ($t['stage'] ?? ''), ['implementation', 'confirmation'], true)) continue;
                if (self::start($pdo, $id, 'verify') === '') $n++;
            }
        } catch (Throwable $x) { error_log('verify on event ' . $event . ': ' . $x->getMessage()); }
        return $n;
    }

    /**
     * The stall step's session ask (TeamRunner::askHelp;
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if (!$ready) return 'not Ready to run (or a session is working it)';
=======
        // a NOT_YET (waiting) marker is a decision record: it is in neither 'fails', 'fails_since' nor 'calls', so it never trips escalation or "already had its call" (#678)
        if (!$ready) return 'not Ready to run (or a session is working it)';
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public static function failures(PDO $pdo, int $id): int
    {
=======
    public static function failures(PDO $pdo, int $id): int
    {
        // counts incidents only: a verify call that waits on an event files none, so a "waiting" record never counts toward the 2-failure escalation (0182 §2.4; #678)
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($kind === 'verify') $L[] = '- In your result record, say for each part
=======
        if ($kind === 'verify') $L[] = '- A part of the Done when that needs a named event that has not yet run (for example staging\'s nightly full pass at 09:13 UTC) cannot be judged yet: when that is all that stops a pass, end "RESULT: waiting — <the event, by its name>", never "fail"; the call runs again on that event (#678, R38).';
        if ($kind === 'verify') $L[] = '- In your result record, say for each part
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
' or "RESULT: refused — <why>". A failed check is "fail": record it and end.';
=======
' . ($kind === 'verify' ? ', "RESULT: waiting — <event>"' : '') . ' or "RESULT: refused — <why>". A failed check is "fail": record it and end.';
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
(done|timeout|refused|failed|stale|asked)\b
=======
(done|timeout|refused|failed|stale|asked|waiting)\b
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($status === 'stale') $status = 'failed';
=======
        if ($status === 'stale') $status = 'failed';
        // #678: a verify that can't yet observe its Done when waits on a named event: neither pass nor failure, no incident, no help request
        if ($status === 'waiting' && $kind === 'verify' && $detail !== '') {
            QueueDispatch::record($pdo, $id, $pm, 'decision', self::NOT_YET . mb_substr($detail, 0, 300) . ' (task call ' . $call . '; not counted toward the 2-failure escalation, 0182 §2.4): the verify call runs again on that event (R38).', 'project-manager');
            return 'waiting';
        }
        if ($status === 'waiting') { $status = 'failed'; $detail = trim('it said waiting' . ($kind === 'verify' ? ' without naming an event' : ' but only a verify call may') . ($detail !== '' ? ' · ' . $detail : '')); }
>>>>>>> NEW

=== app/scripts/staging_night_tick.php ===
<<<<<<< OLD
$words = []; foreach ($all as $k => $n)
=======
require_once __DIR__ . '/../lib/TaskCall.php';
try { TaskCall::onEvent($pdo, 'staging_night_tick'); } catch (Throwable $e) { error_log('staging_night_tick verify: ' . $e->getMessage()); }
$words = []; foreach ($all as $k => $n)
>>>>>>> NEW
