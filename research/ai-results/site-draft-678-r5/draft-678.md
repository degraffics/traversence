PLAN:
- parseOutcome accepts a 4th status `waiting` ("Task call <call>: waiting · <event>"), with the event as the detail.
- outcome(): the waiting check goes right after the stale/asked handling. For a verify call with status `waiting`, it frees the ticket (already done at the top of outcome), files no incident and no help request, and records the decision "Verify not yet observable: waits on <event>" (marker NOT_YET). The marker is a constant so onEvent can find it.
- For a non-verify call, `waiting` falls through to the failed path as before ($status is set to 'failed' with the detail kept).
- failures(): counts incidents only, so a waiting record never counts. A comment says so.
- decide(): the 'already had its call' and escalation checks use incidents and the count of "Called a task session" records. For verify, `fails_since` and `fails` are incident counts, so a waiting marker trips neither. A comment says so; no logic change needed.
- onEvent(pdo, event): new, beside onLive. It selects tickets whose latest NOT_YET marker names the event and has no "Called a task session (verify" record after it. For each such ticket still at implementation or confirmation, it calls self::start(pdo, id, 'verify'). That is one call per ticket, because start() records the call, which then counts as "a later verify call".
- briefFrom (verify lines): a part needing a named event not yet run ends `RESULT: waiting — <event>`, not fail. The result-line instruction also lists "waiting" for a verify call.
- staging_night_tick.php: calls TaskCall::onEvent($pdo, 'staging_night_tick') after StagingSite::putState($pdo, 'night', …), inside a try/catch. The early exits stay.
- Assumes: QueueDispatch::record(PDO, int, string session, string kind, string body, string role = '', array x = []): int, as given in the reference; kind 'decision' is valid.
- Assumes: GaugeTasks::task(PDO, int): ?array, as given in the reference.
- Assumes: Scheduler::run('staging_night_tick') is untouched and needs no change.
- Follow-up for the apply session: add a 'waiting' result line to .github/workflows/pm-task.yml (and outcome.py) if they map RESULT lines to outcomes; they are not site files. Add the tests under tools/ named in the brief.

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public const MAX_FAILS = 2;
=======
    public const MAX_FAILS = 2;
    /** A verify call's decision when its Done when waits on a named event: neither a pass nor a failure; the verify runs again on that event (R38; #678). */
    public const NOT_YET = 'Verify not yet observable: waits on ';
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /**
     * The stall step's session ask (TeamRunner::askHelp; Help plan G1, #628)
=======
    /**
     * An event happened (R38; #678): every Live ticket whose latest "not yet observable" marker waits on $event, with no verify call after
     * it, gets its verify call now. Returns the ids a call was started for. One call each: start() records the call, which is the later one.
     */
    public static function onEvent(PDO $pdo, string $event): array
    {
        $started = [];
        try {
            if (!self::on($pdo)) return $started;
            QueueDispatch::ensureRecords($pdo);
            $st = $pdo->prepare("SELECT m.task_id, m.id FROM control_ticket_sessions m WHERE m.kind = 'decision' AND m.body = ?
                AND m.id = (SELECT MAX(x.id) FROM control_ticket_sessions x WHERE x.task_id = m.task_id AND x.kind = 'decision' AND x.body LIKE 'Verify not yet observable: waits on %')
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = m.task_id AND c.id > m.id AND c.kind = 'decision' AND c.body LIKE 'Called a task session (verify,%')");
            $st->execute([self::NOT_YET . $event]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $id = (int) $row['task_id'];
                try { if (self::start($pdo, $id, 'verify') === '') $started[] = $id; }
                catch (Throwable $x) { error_log('verify on event #' . $id . ': ' . $x->getMessage()); }
            }
        } catch (Throwable $x) { error_log('verify on event ' . $event . ': ' . $x->getMessage()); }
        return $started;
    }

    /**
     * The stall step's session ask (TeamRunner::askHelp; Help plan G1, #628)
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ((int) $s['fails'] >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' task calls failed on it (decisions/0182 §2.4)';
=======
        // a "not yet observable" marker (NOT_YET) is a decision record, not an incident: it is in neither 'fails' nor 'fails_since', so it never trips this or 'already had its call' (#678)
        if ((int) $s['fails'] >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' task calls failed on it (decisions/0182 §2.4)';
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        // task calls' own incidents only (who_ref "PM task call (…"), as collectFailures()
=======
        // incidents only: a verify call that waits on an event (NOT_YET) files none, so a waiting record never counts toward the 2-failure escalation (0182 §2.4; #678)
        // task calls' own incidents only (who_ref "PM task call (…"), as collectFailures()
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($kind === 'verify') $L[] = '- In your result record, say for each part
=======
        if ($kind === 'verify') $L[] = '- A part of the Done when that needs a named event which has not run yet (for example staging\'s nightly full pass, 09:13 UTC) is neither a pass nor a failure: end with "RESULT: waiting — <the event\'s name>", not fail. The Project Manager runs this verify again on that event (#678).';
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
        // #678: a verify call whose Done when waits on a named event is neither pass nor failure: no incident, no help request; it runs again on that event (onEvent, R38)
        if ($status === 'waiting' && $kind === 'verify') {
            $ev = $detail !== '' ? mb_substr($detail, 0, 200) : 'its event';
            QueueDispatch::record($pdo, $id, $pm, 'decision', self::NOT_YET . $ev, 'project-manager');
            return 'waiting';
        }
        if ($status === 'waiting') { $detail = trim('it ended waiting, which only a verify call may' . ($detail !== '' ? ' · ' . $detail : '')); $status = 'failed'; }
        if ($status === 'stale') $status = 'failed';
>>>>>>> NEW
=== app/scripts/staging_night_tick.php ===
<<<<<<< OLD
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
=======
try { require_once __DIR__ . '/../lib/TaskCall.php'; TaskCall::onEvent($pdo, 'staging_night_tick'); } catch (Throwable $e) { error_log('night verify: ' . $e->getMessage()); }   // the verify calls waiting on this pass start now (R38; #678)
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
>>>>>>> NEW

QUESTIONS:
- The event name 'staging_night_tick' must be exactly what the verify call writes after "RESULT: waiting —". Whether the call says that or the clock time "09:13 UTC" is only known by running one; the apply session should check what the call writes and, if needed, map it to that name.
