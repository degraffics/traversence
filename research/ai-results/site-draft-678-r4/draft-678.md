PLAN:
- A verify call can now end `Task call <call>: waiting · <event>`. `parseOutcome` accepts the 4th status.
- `outcome()`: for a verify call, 'waiting' frees the ticket (the existing UPDATE already does) and returns before any incident or help request. It records a decision "Verify not yet observable: waits on <event>" (marker NOT_YET). A non-verify call that says waiting is turned into a failure (status 'failed') as before.
- `failures()` counts incidents only, so a waiting record never counts. A comment says so.
- `decide()`: a waiting marker is a decision record, not a 'Called a task session' or incident row, so it never trips 'already had its call' or escalation. Verify takes the apply-or-verify branch, which is unchanged. A comment says so.
- `onEvent(pdo,event)` (new, beside `onLive`) finds each Live (implementation or confirmation) ticket whose latest verify state is a NOT_YET decision naming this event with no later verify call. It starts one verify call per such ticket through `start()`.
- `briefFrom`: a part needing a named event not yet run ends 'RESULT: waiting — <event>', not fail. The result-line text is extended for verify.
- `staging_night_tick.php`: call `TaskCall::onEvent` after the night state is saved. The early exits stay.
- Assumes: `QueueDispatch::record` writes a decision row whose `at` and `id` order after the ticket's earlier rows (id is auto-increment). The "latest" NOT_YET and "later verify call" are compared by control_ticket_sessions.id.
- Assumes: `TaskCall::onEvent` is run in a CLI cron script that has already required `TaskCall.php` via `GaugeTasks`/`QueueDispatch`. I add `require_once` in the script.
- Assumes: `.github/workflows/pm-task.yml` posts the RESULT line as the outcome status. It is not a site file, so the apply session checks whether it needs a 'waiting' line.
- Tests (tools/) are added by the apply session: parseOutcome waiting; no incident and `failures()` unchanged; `onEvent` starts exactly one verify; escalation still at 2 real failures.

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335
app/scripts/staging_night_tick.php @ ef81867eb52cf5d9

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    public const BRIEF_MAX = 12000;
=======
    public const BRIEF_MAX = 12000;
    /** A verify call's decision record when it can't yet observe its Done when: "Verify not yet observable: waits on <event>" (#678). Neither pass nor failure. */
    public const NOT_YET = 'Verify not yet observable: waits on ';
>>>>>>> NEW
<<<<<<< OLD
    /**
     * The stall step's session ask (TeamRunner::askHelp; Help plan G1, #628)
=======
    /**
     * An event happened (R38; e.g. 'staging_night_tick'): every Live ticket whose latest verify state is "not yet observable: waits on
     * <event>" with no verify call since gets one verify call now (#678). Returns the ticket ids a call started for.
     */
    public static function onEvent(PDO $pdo, string $event): array
    {
        $started = [];
        try {
            if ($event === '' || !self::on($pdo)) return $started;
            QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
            $st = $pdo->prepare("SELECT w.task_id, w.id FROM control_ticket_sessions w WHERE w.kind = 'decision' AND w.body LIKE ?
                AND w.id = (SELECT MAX(x.id) FROM control_ticket_sessions x WHERE x.task_id = w.task_id AND x.kind = 'decision' AND x.body LIKE ?)
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = w.task_id AND c.id > w.id AND c.kind = 'decision' AND c.body LIKE 'Called a task session (verify,%')");
            $st->execute([self::NOT_YET . '%', self::NOT_YET . '%']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $id = (int) $row['task_id'];
                $b = $pdo->prepare('SELECT body FROM control_ticket_sessions WHERE id = ?'); $b->execute([(int) $row['id']]);
                $waits = trim(substr(trim((string) $b->fetchColumn()), strlen(self::NOT_YET)));
                if (strcasecmp(rtrim($waits, '. '), $event) !== 0) continue;   // it waits on another event
                if (self::start($pdo, $id, 'verify') === '') $started[] = $id;
            }
        } catch (Throwable $x) { error_log('verify on event ' . $event . ': ' . $x->getMessage()); }
        return $started;
    }

    /**
     * The stall step's session ask (TeamRunner::askHelp; Help plan G1, #628)
>>>>>>> NEW
<<<<<<< OLD
        if ((int) $s['fails'] >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' task calls failed on it (decisions/0182 §2.4)';
=======
        // a verify's "not yet observable" record (NOT_YET) is a decision, never an incident or a "Called a task session" row: it trips neither
        // 'already had its call' nor this escalation (#678)
        if ((int) $s['fails'] >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' task calls failed on it (decisions/0182 §2.4)';
>>>>>>> NEW
<<<<<<< OLD
    public static function failures(PDO $pdo, int $id): int
    {
=======
    public static function failures(PDO $pdo, int $id): int
    {
        // incidents only: a verify's "waiting" outcome files none (outcome()), so it never counts toward the 2-failure escalation (0182 §2.4; #678)
>>>>>>> NEW
<<<<<<< OLD
        if ($kind === 'verify') $L[] = '- In your result record, say for each part
=======
        if ($kind === 'verify') $L[] = '- A part of the Done when that needs a named event not yet run (e.g. staging\'s nightly full pass, 09:13 UTC) is neither pass nor fail: when no part fails and some wait only on it, end with "RESULT: waiting — <the event, as its job name, e.g. staging_night_tick>"; the verify call then runs again on that event (#678, R38).';
        if ($kind === 'verify') $L[] = '- In your result record, say for each part
>>>>>>> NEW
<<<<<<< OLD
        return preg_match('/^Task call (\S+): (done|timeout|refused|failed|stale|asked)\b
=======
        return preg_match('/^Task call (\S+): (done|timeout|refused|failed|stale|asked|waiting)\b
>>>>>>> NEW
<<<<<<< OLD
        if ($status === 'stale') $status = 'failed';
=======
        if ($status === 'stale') $status = 'failed';
        // #678: a verify that can't yet observe its Done when waits on a named event: neither pass nor failure, no incident, no help request
        if ($status === 'waiting') {
            if ($kind === 'verify' && $detail !== '') {
                QueueDispatch::record($pdo, $id, $pm, 'decision', self::NOT_YET . mb_substr(rtrim($detail, '. '), 0, 200) . ' (task call ' . $call . '); its verify call starts again on that event (R38).', 'project-manager');
                return 'waiting';
            }
            $status = 'failed'; $detail = trim('it ended waiting' . ($kind === 'verify' ? ' on no named event' : ' (only a verify call may wait)') . ($detail !== '' ? ' · ' . $detail : ''));
        }
>>>>>>> NEW

=== app/scripts/staging_night_tick.php ===
<<<<<<< OLD
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
=======
require_once __DIR__ . '/../lib/TaskCall.php';
try { TaskCall::onEvent($pdo, 'staging_night_tick'); } catch (Throwable $e) { error_log('night tick verify: ' . $e->getMessage()); }   // #678: verify calls waiting on this pass start now (R38)
$words = []; foreach ($all as $k => $n) if ($k !== 'same') $words[] = $n . ' ' . $k;
>>>>>>> NEW
