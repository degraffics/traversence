PLAN:
- parseOutcome accepts a 4th status `waiting` ("Task call <call>: waiting · <event>").
- outcome(): for a verify call, `waiting` frees the ticket (the session clear already runs above), files no incident and no help request, and records the decision "Verify not yet observable: waits on <event>" (marker NOT_YET). A non-verify call that says waiting becomes `failed` as before.
- failures(): counts incidents only, so a waiting record never counts toward escalation (comment added). The existing query already reads only kind='incident'.
- decide(): a waiting marker is a decision record, never an incident and never a "Called a task session…" row, so 'already had its call' (calls > fails_since) and escalation are untouched. A comment says so.
- onEvent(pdo,event) (new, beside onLive): for each ticket at Implementation/Confirmation whose latest NOT_YET marker names that event and has no later verify call, starts one verify call via start(). Not-yet markers are matched as "Verify not yet observable: waits on <event>" with the event after the last "waits on ".
- briefFrom: the verify line now says a part needing a named event not yet run ends 'RESULT: waiting — <event>', not fail. The result-line text also offers waiting for verify.
- staging_night_tick.php: call TaskCall::onEvent($pdo, 'staging_night_tick') after the night state is saved; early exits stay.
- Assumes: GaugeTasks::task($pdo,$id) returns the ticket row (used as elsewhere in TaskCall). Assumes the control_gauge_tasks columns id, stage, cleared_at, undone_at are as in start(). Assumes QueueDispatch::record signature as used here.
- Tests (tools/) and faq.md are written by the apply session. The apply session also notes whether .github/workflows/pm-task.yml needs a 'waiting' result line.

FILES:
app/lib/TaskCall.php @ cf7e5ba1b7c5071b
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public const BRIEF_MAX = 12000;
=======
    /** A verify call that can't yet observe its Done when ends 'waiting': recorded with this marker, never an incident (#678). */
    public const NOT_YET = 'Verify not yet observable: waits on ';
    public const BRIEF_MAX = 12000;
>>>>>>> NEW
<<<<<<< OLD
    /** Whether to call, without the database: '' to call, else why not. */
=======
    /**
     * A named event happened (staging_night_tick's full pass, R38): one verify call per Live ticket whose latest "not yet observable"
     * marker waits on $event with no verify call since (#678). Returns how many calls started.
     */
    public static function onEvent(PDO $pdo, string $event): int
    {
        $n = 0;
        try {
            if (!self::on($pdo)) return 0;
            $st = $pdo->prepare("SELECT m.task_id, m.id, m.body FROM control_ticket_sessions m WHERE m.kind = 'decision' AND m.body LIKE ?
                AND m.id = (SELECT MAX(x.id) FROM control_ticket_sessions x WHERE x.task_id = m.task_id AND x.kind = 'decision' AND x.body LIKE ?)");
            $st->execute([self::NOT_YET . '%', self::NOT_YET . '%']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (trim(mb_substr((string) $r['body'], mb_strlen(self::NOT_YET))) !== $event) continue;
                $tid = (int) $r['task_id'];
                $c = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session (verify%'"); $c->execute([$tid, (int) $r['id']]);
                if ((int) $c->fetchColumn() > 0) continue;
                if (self::start($pdo, $tid, 'verify') === '') $n++;
            }
        } catch (Throwable $x) { error_log('task call on event ' . $event . ': ' . $x->getMessage()); }
        return $n;
    }

    /** Whether to call, without the database: '' to call, else why not. A waiting marker (NOT_YET) is a decision record, never an incident or a call record, so it never trips 'already had its call' or escalation (#678). */
>>>>>>> NEW
<<<<<<< OLD
    public static function failures(PDO $pdo, int $id): int
    {
=======
    public static function failures(PDO $pdo, int $id): int
    {
        // counts incidents only: a verify call that ended 'waiting' (NOT_YET) files none, so it never counts toward the 2-failure escalation (0182 §2.4, #678)
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'verify') $L[] = '- In your result record, say for each part of the Done when what you saw and where (the file in live-read/ or the mirror\'s path); a part none of them shows is said as "not shown", with the event it needs and when that event is next due if the Scheduled tasks page says.';
=======
        if ($kind === 'verify') $L[] = '- In your result record, say for each part of the Done when what you saw and where (the file in live-read/ or the mirror\'s path); a part none of them shows is said as "not shown", with the event it needs and when that event is next due if the Scheduled tasks page says.';
        if ($kind === 'verify') $L[] = '- A part that needs a named event which has not run yet (for example staging\'s nightly full pass, 09:13 UTC) cannot be observed: end with "RESULT: waiting — <event>" (the event\'s name, e.g. staging_night_tick), not fail. It is recorded without counting as a failure and the verify starts again on that event.';
>>>>>>> NEW
<<<<<<< OLD
        $L[] = '- Result line: the very last line of your answer is exactly "RESULT: pass — <one line>", "RESULT: fail — <one line>"' . (in_array($kind, self::ASK_KINDS, true) ? ', "RESULT: question — <the question you recorded>"' : '') . ' or "RESULT: refused — <why>". A failed check is "fail": record it and end.';
=======
        $L[] = '- Result line: the very last line of your answer is exactly "RESULT: pass — <one line>", "RESULT: fail — <one line>"' . (in_array($kind, self::ASK_KINDS, true) ? ', "RESULT: question — <the question you recorded>"' : '') . ($kind === 'verify' ? ', "RESULT: waiting — <event>"' : '') . ' or "RESULT: refused — <why>". A failed check is "fail": record it and end.';
>>>>>>> NEW
<<<<<<< OLD
(done|timeout|refused|failed|stale|asked)\b
=======
(done|timeout|refused|failed|stale|asked|waiting)\b
>>>>>>> NEW
<<<<<<< OLD
        if ($status === 'stale') $status = 'failed';
=======
        if ($status === 'stale') $status = 'failed';
        // #678: a verify that can't yet observe its Done when waits on a named event: no incident, no help request, not counted; the event starts the next verify
        if ($status === 'waiting' && $kind === 'verify' && trim($detail) !== '') {
            QueueDispatch::record($pdo, $id, $pm, 'decision', self::NOT_YET . mb_substr(trim($detail), 0, 200), 'project-manager');
            return 'waiting';
        }
        if ($status === 'waiting') { $status = 'failed'; $detail = trim('it ended waiting but is not a verify call with an event' . ($detail !== '' ? ' · ' . $detail : '')); }
>>>>>>> NEW

=== app/scripts/staging_night_tick.php ===
<<<<<<< OLD
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
=======
require_once __DIR__ . '/../lib/TaskCall.php';
try { TaskCall::onEvent($pdo, 'staging_night_tick'); } catch (Throwable $e) { error_log('night tick verify: ' . $e->getMessage()); }   // R38: verify calls waiting on the full pass start now (#678)
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
>>>>>>> NEW
