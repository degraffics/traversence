PLAN:
- QueueDispatch::record: new private static helper `unverifiedCause(string $body): bool`. It is true when the body states a cause as found or fixed (root cause, the cause was/is, caused by, cause fixed) and cites no proof. Proof is `record #N`, a ticket-session id (`session_…`), an http(s) link, or a test name (`test_xxx`, `xxx_test`, or a path under tools/ or `*.py`/`*.php` test file). For kinds 'result', 'decision' and 'incident', record() throws "name the record that proves the cause (R7)" before anything is written.
- DraftCheck::RULES gets an R7-cause line (a fix names the record that proves its cause), carried in every draft's prompt.
- DraftCheck::check: after the "Assumes" check, the PLAN is scanned with `QueueDispatch::unverifiedCause`. A draft whose PLAN states a cause with no cited record returns ['questions', 'Its PLAN states a cause with no cited record (R7) …'], the same shape as the other refusals. The test for this rule is that DraftCheck::check refuses it.
- Corrections::TYPES 'review-unverified-cause': its logic text now names QueueDispatch::record and DraftCheck::check as the check.
- Assumes: QueueDispatch::record's 'incident' bodies are built by QueueDispatch::incident from caller-supplied "what" text. An incident saying "root cause X" must cite evidence. The built body contains "evidence: <link or none>", so a link there counts as proof. The existing R6 silence incidents (links in evidence, no cause words) are unaffected.
- Assumes: DraftCheck.php can require QueueDispatch.php lazily inside check (it already does in `pm()`), so no circular-load problem.
- The apply session adds tools/corrections-tests/test_unverified_cause.py (not drafted here).

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/DraftCheck.php @ b5b96ddcf3ff6ec9
app/lib/Corrections.php @ 3956995a04c7367d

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
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
    /**
     * Record an incident (plan "Incidents"): the rule, who broke it (a session or a release), the ticket, the time (UTC, the
=======
    /**
     * R7: true when the words name a cause as found or fixed (root cause, the cause was/is, caused by, cause fixed) and cite no proof:
     * a record id ("record #N"), a ticket-session id, a link, or a test name. Pure.
     */
    public static function unverifiedCause(string $body): bool
    {
        if (!preg_match('/\b(root cause|the cause (?:was|is)|caused by|cause fixed)\b/i', $body)) return false;
        return !preg_match('/\brecord\s*#\d+|\bsession_[A-Za-z0-9]+|https?:\/\/|\btest_\w+|\w+_test\b|\btools\/\S+/i', $body);
    }

    /**
     * Record an incident (plan "Incidents"): the rule, who broke it (a session or a release), the ticket, the time (UTC, the
>>>>>>> NEW
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        ['Assumes', 'Never guess code you were not given
=======
        ['R7 cause', 'A fix names the record that proves its cause: a cause stated as found or fixed (root cause, caused by) cites a record id (record #N), a ticket-session id, a link or a test name; an unproven cause is an Assumes line, never a statement.', 'CLAUDE.md R7; Corrections review-unverified-cause'],
        ['Assumes', 'Never guess code you were not given
>>>>>>> NEW
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        // #628: a limit is a Thresholds setting (RULES 'Limits'): a numeric constant
=======
        // R7 (#1114): a cause stated as found or fixed in the PLAN cites the record that proves it
        require_once __DIR__ . '/QueueDispatch.php';
        foreach (explode("\n", $d['plan']) as $pl) {
            if (preg_match('/^\s*[-*]?\s*Assumes\b/i', $pl)) continue;
            if (QueueDispatch::unverifiedCause($pl)) return ['questions', 'Its PLAN states a cause with no cited record (R7): name the record that proves it (record #N, a session id, a link or a test), or put it under "Assumes:". Line: ' . mb_strimwidth(trim($pl), 0, 160, '…')];
        }
        // #628: a limit is a Thresholds setting (RULES 'Limits'): a numeric constant
>>>>>>> NEW
=== app/lib/Corrections.php ===
<<<<<<< OLD
'R7 in the review and incident steps: a fix names the record that proves its cause'],
=======
'R7 in the review and incident steps: a fix names the record that proves its cause; checked by QueueDispatch::record (a result, decision or incident naming a cause without a cited record is refused) and DraftCheck::check (a draft PLAN stating a cause with no cited record is returned)'],
>>>>>>> NEW
