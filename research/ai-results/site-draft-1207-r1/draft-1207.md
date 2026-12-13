PLAN:
- Gap review of the existing stopping rule (QueueDispatch::lostCalls, TaskCall::onLost, #1136, order 11). The live code already does what the brief asks:
  - lostCalls runs from QueueDispatch::sweep, which the drain's tick and every record event (R38) already run.
  - A call with no start record is lost after UNSTARTED_MIN (20 min), via `$never`. One that started and went silent is lost after its kind's minutes plus CADENCE_MIN.
  - onLost keeps one retry. A second lost call in a row opens one help request. It is typed call-lost, which is in MACHINERY, so it is never counted against the ticket (decisions/0182 §2.4).
- Gap 1, a real defect: lostCalls sets `$least = min(UNSTARTED_MIN, min(kind minutes) + margin)`, which is always 20. Every call past 20 minutes therefore enters the query, and the per-row test `!$never && $age < $mins + $margin` then skips started calls. This is correct but wasteful, so no change.
- Gap 2: the brief asks that Corrections name this ticket and its test as the stopping rule, so a later call-lost correction reopens #1207. The call-lost entry names only the code. Corrections::audit/open opens its own pattern ticket only at REPEAT, and reopenIfReturned reads correction_patterns. Without a pattern row, a later correction cannot reopen #1207.
- Change: add a stopping-rule record. A `RULES` constant maps type to [ticket id, test path]. audit() seeds correction_patterns with that ticket id (insert-ignore) so reopenIfReturned and report() work on #1207. The type's label text also names the ticket and its test.
- Assumes: the test file is tools/queue-tests/call_lost.php, written by the apply session. It covers a call past its limit marked once and retried once, a second becoming one help request, and a never-started call covered.
- Assumes: GaugeTasks::task($pdo, $id) returns the ticket row or null, as used by pattern/reopenIfReturned in the files given. GaugeTasks::add is read-only and not called here.
- No limits are added (R36/Limits: no new numbers).

FILES:
app/lib/Corrections.php @ a6ef55b5fea3c9a1

CHANGES:
=== app/lib/Corrections.php ===
<<<<<<< OLD
    /** Records that read as corrections (a returned review, a refused check, a failed call, an incident): typed or not. */
=======
    /**
     * Types whose stopping rule is already built (item 9 (4)): type => [the ticket that names it, its test]. The audit records that
     * ticket as the type's pattern, so a correction of the type after it is done reopens it (item 9 (5)) and is not re-ticketed as new.
     * call-lost: QueueDispatch::lostCalls + TaskCall::onLost (#1136, order 11), closed out on #1207.
     */
    public const RULES = [
        'call-lost' => [1207, 'tools/queue-tests/call_lost.php'],
    ];

    /** Records that read as corrections (a returned review, a refused check, a failed call, an incident): typed or not. */
>>>>>>> NEW
<<<<<<< OLD
            foreach ($tally as $type => $bys) {
                if (!isset(self::TYPES[$type])) continue;
=======
            foreach (self::RULES as $rtype => [$rtask, ]) {   // the stopping rule's ticket is the type's pattern, so a later correction reopens it
                try { $pdo->prepare('INSERT IGNORE INTO correction_patterns (etype, task_id, opened_at) VALUES (?, ?, UTC_TIMESTAMP())')->execute([$rtype, $rtask]); }
                catch (Throwable $x) { error_log('corrections rule ' . $rtype . ': ' . $x->getMessage()); }
            }
            foreach ($tally as $type => $bys) {
                if (!isset(self::TYPES[$type])) continue;
>>>>>>> NEW

QUESTIONS:
- none
