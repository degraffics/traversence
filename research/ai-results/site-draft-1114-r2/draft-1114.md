PLAN:
Assumes: GaugeTasks::task returns the ticket row or null (given as a reference); it is already used in record() and is not changed here.
1. QueueDispatch::record: after the empty-body check, for kinds result, decision and incident, a new private helper unverifiedCause() tests the body. If it names a cause as found or fixed (root cause, the cause was/is, caused by, cause fixed) and cites no record, the record is refused with "name the record that proves the cause (R7)". A citation is one of: "record #N", a ticket-session id such as "session_01…", a link (https://…), or a test name (test_…, tools/…/test…).
2. DraftCheck::RULES gets an R7 line (a fix names the record that proves its cause). DraftCheck::check, after the Assumes check, returns a "questions" refusal when the PLAN states a cause (same pattern, via QueueDispatch::unverifiedCause made public) with no cited record. It returns the same shape as the other rule refusals.
3. Corrections::TYPES 'review-unverified-cause': the logic text now names QueueDispatch::record and DraftCheck::check.
Test (by the apply session): tools/corrections-tests/test_unverified_cause.py covers all of the above.
A cause line that is only a draft's own hypothesis is refused too. The draft must say "Assumes: …" instead of "root cause", or cite a record.

FILES:
app/lib/QueueDispatch.php @ 06d2c8b5b76b209f
app/lib/DraftCheck.php @ eee14c613b4041e9
app/lib/Corrections.php @ a6ef55b5fea3c9a1

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $body = trim($body); if ($body === '') throw new RuntimeException('Say what to record.');
        if (!GaugeTasks::task($pdo, $id)) throw new RuntimeException('No ticket #' . $id . '.');
=======
        $body = trim($body); if ($body === '') throw new RuntimeException('Say what to record.');
        if (in_array($kind, ['result', 'decision', 'incident'], true) && self::unverifiedCause($body)) throw new RuntimeException('name the record that proves the cause (R7)');
        if (!GaugeTasks::task($pdo, $id)) throw new RuntimeException('No ticket #' . $id . '.');
>>>>>>> NEW
<<<<<<< OLD
    /**
     * Record an incident (plan "Incidents"): the rule, who broke it (a session or a release), the ticket, the time (UTC, the
=======
    /**
     * R7 (#1114): true when the words name a cause as found or fixed (root cause, the cause was/is, caused by, cause fixed)
     * and cite no record that proves it (record #N, a ticket-session id, a link or a test name).
     */
    public static function unverifiedCause(string $body): bool
    {
        if (!preg_match('/\b(root cause|the cause (?:was|is)|caused by|cause fixed)\b/i', $body)) return false;
        return !preg_match('/record\s*#\d+|session_[A-Za-z0-9]{6,}|https?:\/\/\S+|\btest_\w+|\btools\/\S*test\S*/i', $body);
    }

    /**
     * Record an incident (plan "Incidents"): the rule, who broke it (a session or a release), the ticket, the time (UTC, the
>>>>>>> NEW

=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        ['R7', 'End to end: every state transition and side effect mapped; failures, edge cases and recovery tested.', 'CLAUDE.md R7'],
=======
        ['R7', 'End to end: every state transition and side effect mapped; failures, edge cases and recovery tested.', 'CLAUDE.md R7'],
        ['R7 cause', 'A fix names the record that proves its cause: a cause stated as found or fixed cites a record (record #N), a session id, a link or a test name; an unverified one goes in PLAN as "Assumes: …".', 'CLAUDE.md R7; ticket #1114'],
>>>>>>> NEW
<<<<<<< OLD
        if ($unseen) return ['redraft', 'Its PLAN ' . self::ASSUMED . implode(', ', $unseen) . '. The redraft carries their definitions from the live mirror as references (#628; Corrections draft-guessed-api).'];
=======
        if ($unseen) return ['redraft', 'Its PLAN ' . self::ASSUMED . implode(', ', $unseen) . '. The redraft carries their definitions from the live mirror as references (#628; Corrections draft-guessed-api).'];
        // #1114 (R7): a cause stated as found or fixed with no record that proves it
        require_once __DIR__ . '/QueueDispatch.php';
        foreach (explode("\n", $d['plan']) as $pl) {
            if (preg_match('/\bassum/i', $pl)) continue;   // an stated assumption is not a claimed cause
            if (QueueDispatch::unverifiedCause($pl)) return ['questions', 'Its PLAN names a cause with no record that proves it (R7): "' . mb_strimwidth(trim($pl), 0, 120, '…') . '". Cite the record (record #N, a session id, a link or a test name) or state it as "Assumes: …".'];
        }
>>>>>>> NEW

=== app/lib/Corrections.php ===
<<<<<<< OLD
'R7 in the review and incident steps: a fix names the record that proves its cause'],
=======
'R7 in the review and incident steps: a fix names the record that proves its cause. Checked by QueueDispatch::record (refuses a cause note with no cited record) and DraftCheck::check (returns a draft whose PLAN states a cause with no record)'],
>>>>>>> NEW
