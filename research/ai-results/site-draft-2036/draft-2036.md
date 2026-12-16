PLAN:
- Cause (from the ticket's brief, taken as given): #2033's Confirm clock ran while its verify call waited on a named event (TaskCall::verifyWait), because FlowMeasures::conditions never emits 'delayed:event'. That wait then counted as Moving Confirm time against the 15 min Urgent seed.
- TaskCall::waitingSince($pdo,$id): a read-only helper. It finds the newest decision on the ticket that starts with WAIT_BYTE or WAIT_RUN (sayOnce records the wait this way), then checks whether a verify call has started after it. It returns the wait's record time, or null when there is no wait or a verify started later. It does not change when verify starts.
- FlowMeasures::conditions: add one query for tickets at confirmation and, for each, call TaskCall::waitingSince. Where it returns a time, set that ticket's entry to cond 'delayed:event' with why = the wait's words and since = that time. It runs before the capacity, help and guard blocks, so those still take precedence for the same ticket. sync() already opens and closes ledger rows from conditions(), so the wait is measured apart. board() then excludes it from stage minutes and shows over='' while the wait is under its condition norm. There is no seed for this condition, so condExpected returns null.
- Assumes: GaugeTasks::task is not needed; the helper reads control_ticket_sessions directly (columns task_id, kind, body, at, id as used throughout TaskCall).
- Assumes: the tests are written by the apply session; no test is added here.
- Not changed: the 15 min seed, and the retirement of existing 'past its Confirm time' guard rails (#2030's follow-up).

FILES:
app/lib/TaskCall.php @ 41a432c09501b5e6
app/lib/FlowMeasures.php @ b13c58db0024f982

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** #1136 r13: a verify call that ran before what its Done when needs could be seen (onVerifyEarly): not a failure. */
=======
    /**
     * #2036: when ticket $id's open verify wait (WAIT_BYTE or WAIT_RUN, said by sayOnce) was recorded, a UTC datetime, or null when it
     * has none or a verify call started after it. Read-only: FlowMeasures::conditions measures that wait apart from the Confirm stage.
     */
    public static function waitingSince(PDO $pdo, int $id): ?array
    {
        try {
            $st = $pdo->prepare("SELECT id, body, at FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND (body LIKE ? OR body LIKE ?) ORDER BY id DESC LIMIT 1");
            $st->execute([$id, self::WAIT_BYTE . '%', self::WAIT_RUN . '%']);
            $w = $st->fetch(PDO::FETCH_ASSOC); if (!$w) return null;
            $v = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session (verify,%'");
            $v->execute([$id, (int) $w['id']]);
            return (int) $v->fetchColumn() > 0 ? null : ['at' => (string) $w['at'], 'why' => (string) $w['body']];
        } catch (Throwable $x) { return null; }
    }

    /** #1136 r13: a verify call that ran before what its Done when needs could be seen (onVerifyEarly): not a failure. */
>>>>>>> NEW

=== app/lib/FlowMeasures.php ===
<<<<<<< OLD
        try { foreach ($pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'delayed:%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
=======
        try {   // #2036: a verify waiting on a named event (its release's byte check, the next run) is Delayed: named event, measured apart from Confirm
            require_once __DIR__ . '/TaskCall.php';
            foreach ($pdo->query("SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND stage = 'confirmation' AND cleared_at IS NULL AND undone_at IS NULL")->fetchAll(PDO::FETCH_COLUMN) as $i) {
                $i = (int) $i; if (!isset($out[$i])) continue;
                $w = TaskCall::waitingSince($pdo, $i);
                if ($w) $out[$i] = ['cond' => 'delayed:event', 'why' => mb_substr($w['why'], 0, 280), 'since' => $w['at'] ?: null];
            }
        } catch (Throwable $x) {}
        try { foreach ($pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'delayed:%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
>>>>>>> NEW
