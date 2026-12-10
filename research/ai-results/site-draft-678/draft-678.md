PLAN:
- parseOutcome accepts a 4th status `waiting`: 'Task call <call>: waiting · <event>'.
- outcome(): for a verify call, `waiting` frees the ticket and records 'Verify not yet observable: waits on <event>' as a decision (marker NOT_YET), filed under the call's own name. No incident and no help request, so failures() (incidents only) never counts it.
- onEvent(pdo, event) (new, beside onLive): for each ticket whose latest verify call ended waiting on that event, with no later verify call and still at Implementation or Confirmation, it starts one verify call (R38).
- decide(): the waiting marker is a decision that is not a call record, so it never feeds 'calls', 'fails' or the help count. A comment says so; the code is unchanged.
- briefFrom(): the verify lines say a part needing a named event not yet run ends 'RESULT: waiting — <event>', not fail.
- staging_night_tick.php: onEvent runs after the night state is saved. The two early exits that finish the pass are left as they are, because nothing of the full pass ran on them, so the event hasn't happened.
- Assumes: QueueDispatch::record(pdo, id, session, kind, body, who) writes a decision record with the given session and the control_ticket_sessions row has columns task_id, kind, body, id.
- Assumes: a waiting outcome for a non-verify call is treated as a refusal-like failure (it falls through the existing incident path), so a gate call can never wait.
- Assumes: the PM's decision record on the ticket, session = the call's name, so onRecord ignores it (it returns early for AS_PREFIX sessions with kind 'decision' via verdict(), which returns '' for a non-verdict body).
- The tests under tools/ (parseOutcome waiting; no incident, failures() unchanged; onEvent starts exactly one verify; escalation still at 2 real failures) are written by the apply session.

FILES:
app/lib/TaskCall.php @ 9d5e3f3487c47d70
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** Start the call stallKind() picks for ticket $id. '' when one started, else why not. */
=======
    /**
     * An event happened (R38; today 'staging_night_tick', the nightly full pass): every ticket whose latest verify call ended "waiting · <event>"
     * for this event, with no verify call since, gets its verify call now (one start per ticket). Returns the tickets started.
     */
    public static function onEvent(PDO $pdo, string $event): array
    {
        $started = [];
        try {
            if (!self::on($pdo)) return $started;
            $st = $pdo->prepare("SELECT n.task_id, n.body FROM control_ticket_sessions n WHERE n.kind = 'decision' AND n.body LIKE ?
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = n.task_id AND c.id > n.id AND c.kind = 'decision' AND c.body LIKE 'Called a task session (verify,%')
                AND n.id = (SELECT MAX(m.id) FROM control_ticket_sessions m WHERE m.task_id = n.task_id AND m.kind = 'decision' AND m.body LIKE ?)");
            $like = self::NOT_YET . '%'; $st->execute([$like, $like]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $wait = trim(mb_substr((string) $r['body'], mb_strlen(self::NOT_YET)));
                if (strcasecmp($wait, $event) !== 0) continue;
                $id = (int) $r['task_id'];
                $t = GaugeTasks::task($pdo, $id);
                if (!$t || !in_array((string) ($t['stage'] ?? ''), ['implementation', 'confirmation'], true)) continue;
                if (self::start($pdo, $id, 'verify') === '') $started[] = $id;
            }
        } catch (Throwable $x) { error_log('task call on event ' . $event . ': ' . $x->getMessage()); }
        return $started;
    }

    /** Start the call stallKind() picks for ticket $id. '' when one started, else why not. */
>>>>>>> NEW
<<<<<<< OLD
    public const BRIEF_MAX = 12000;
=======
    public const BRIEF_MAX = 12000;
    /** A verify call that can't yet observe its Done when ends 'waiting · <event>'; this marks the decision recorded for it (never an incident, never counted toward MAX_FAILS). */
    public const NOT_YET = 'Verify not yet observable: waits on ';
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'verify') $L[] = '- In your result record, say for each part of the Done when what you saw and where (the file in live-read/ or the mirror\'s path); a part none of them shows is said as "not shown", with the event it needs and when that event is next due if the Scheduled tasks page says.';
=======
        if ($kind === 'verify') $L[] = '- In your result record, say for each part of the Done when what you saw and where (the file in live-read/ or the mirror\'s path); a part none of them shows is said as "not shown", with the event it needs and when that event is next due if the Scheduled tasks page says.';
        if ($kind === 'verify') $L[] = '- A part that needs a named event that has not yet run (for example staging\'s nightly full pass) cannot be observed yet: that is not a failure. End with exactly "RESULT: waiting — <event>" (the event\'s name, e.g. staging_night_tick); the Project Manager records it without a failure and starts your check again when the event happens.';
>>>>>>> NEW
<<<<<<< OLD
        return preg_match('/^Task call (\S+): (done|timeout|refused|failed)\b\s*(?:·\s*)?(.*)$/su', trim($body), $m) ? [$m[1], $m[2], trim($m[3])] : null;
=======
        return preg_match('/^Task call (\S+): (done|timeout|refused|failed|waiting)\b\s*(?:·\s*)?(.*)$/su', trim($body), $m) ? [$m[1], $m[2], trim($m[3])] : null;
>>>>>>> NEW
<<<<<<< OLD
        $pm = QueueDispatch::pm($pdo); $kind = self::callKind($pdo, $id, $call);
=======
        $pm = QueueDispatch::pm($pdo); $kind = self::callKind($pdo, $id, $call);
        // a verify call that can't yet observe its Done when: recorded on the ticket, no incident, no help request, so it never counts toward MAX_FAILS (failures() counts incidents only)
        if ($status === 'waiting' && $kind === 'verify') {
            $ev = $detail !== '' ? mb_substr($detail, 0, 200) : 'its event';
            QueueDispatch::record($pdo, $id, $pm, 'decision', self::NOT_YET . $ev, 'project-manager');
            return 'waiting';
        }
        if ($status === 'waiting') $status = 'failed';   // only a verify call may wait; for any other kind it is a failed check
>>>>>>> NEW

=== app/scripts/staging_night_tick.php ===
<<<<<<< OLD
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown]);
=======
StagingSite::putState($pdo, 'night', ['at' => date('c'), 'counts' => $all, 'copied' => $copied, 'refs' => $refs, 'unknown' => $unknown]);
// the nightly full pass is done: a verify call that waited on it starts now (R38; decisions/0182 build step 5)
try { require_once __DIR__ . '/../lib/TaskCall.php'; TaskCall::onEvent($pdo, 'staging_night_tick'); } catch (Throwable $e) { error_log('staging_night_tick onEvent: ' . $e->getMessage()); }
>>>>>>> NEW

QUESTIONS:
- none
