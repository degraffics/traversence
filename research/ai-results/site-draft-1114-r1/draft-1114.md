PLAN:
Assumes: GaugeTasks::task($pdo, $id) returns the ticket row (already used in QueueDispatch::record); nothing else is needed.
1) QueueDispatch::record: before inserting, for kinds result, decision and incident, a note that says a cause was found or fixed (root cause, the cause was/is, caused by, cause fixed) must also cite proof (record #N, a session id such as session_xxx, a link, or a test name like test_x.py / tools/…) or it throws "name the record that proves the cause (R7)". The pattern lives in a new private helper `unprovenCause`, placed beside record.
2) DraftCheck::RULES gets an R7 line, "A fix names the record that proves its cause". DraftCheck::check returns ['questions', …] for a draft whose PLAN states a cause with no cited record, using the same helper. The helper is public static on DraftCheck (`causeUnproven`) and QueueDispatch calls it, so there is one pattern.
3) Corrections::TYPES 'review-unverified-cause' text names QueueDispatch::record and DraftCheck::check as the check.
The test tools/corrections-tests/test_unverified_cause.py is added by the apply session.

FILES:
app/lib/DraftCheck.php @ 0bea8842f3fb071b
app/lib/QueueDispatch.php @ cf790471db77c08f
app/lib/Corrections.php @ 1390f7cad3e9ee18

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        ['R11', 'Migrations run themselves, oldest first, are safe twice;
=======
        ['R7 cause', 'A fix names the record that proves its cause: a cause stated as found or fixed cites a record (record #N), a session id, a link or a test name.', 'CLAUDE.md R7; Corrections::TYPES review-unverified-cause (#1114)'],
        ['R11', 'Migrations run themselves, oldest first, are safe twice;
>>>>>>> NEW
<<<<<<< OLD
    /** Pure: the PLAN's lines that state an assumption or what the drafter couldn't see (#628). */
=======
    /** Pure: whether some words name a cause as found or fixed without citing the record that proves it (R7; #1114). */
    public static function causeUnproven(string $words): bool
    {
        if (!preg_match('/root cause|\bthe cause (?:was|is)\b|caused by|cause fixed/i', $words)) return false;
        return !preg_match('/record\s*#\d+|session_[A-Za-z0-9]+|https?:\/\/|\btest_\w+|\btools\/\S+\.(?:py|php|js)\b/i', $words);
    }

    /** Pure: the PLAN's lines that state an assumption or what the drafter couldn't see (#628). */
>>>>>>> NEW
<<<<<<< OLD
        if (!$ctx || ($ctx['hash'] ?? '') !== self::ticketHash($t)) return ['stale', 'The ticket\'s words changed since the draft was asked.'];
=======
        if (!$ctx || ($ctx['hash'] ?? '') !== self::ticketHash($t)) return ['stale', 'The ticket\'s words changed since the draft was asked.'];
        if (self::causeUnproven($d['plan'])) return ['questions', 'Its PLAN names a cause with no cited record: name the record that proves the cause (R7).'];
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        if (!GaugeTasks::task($pdo, $id)) throw new RuntimeException('No ticket #' . $id . '.');
        // a hand-off's spend
=======
        if (!GaugeTasks::task($pdo, $id)) throw new RuntimeException('No ticket #' . $id . '.');
        if (in_array($kind, ['result', 'decision', 'incident'], true) && self::causeUnproven($body)) throw new RuntimeException('name the record that proves the cause (R7)');
        // a hand-off's spend
>>>>>>> NEW
<<<<<<< OLD
    /**
     * Record an incident (plan "Incidents"): the rule,
=======
    /** A note naming a cause as found or fixed with no cited record (R7; #1114): the pattern is DraftCheck::causeUnproven's. */
    private static function causeUnproven(string $body): bool
    {
        require_once __DIR__ . '/DraftCheck.php';
        return DraftCheck::causeUnproven($body);
    }

    /**
     * Record an incident (plan "Incidents"): the rule,
>>>>>>> NEW

=== app/lib/Corrections.php ===
<<<<<<< OLD
'R7 in the review and incident steps: a fix names the record that proves its cause'],
=======
'R7 in the review and incident steps: a fix names the record that proves its cause. The check: QueueDispatch::record refuses a result, decision or incident that names a cause with no cited record, and DraftCheck::check returns a draft whose PLAN does (#1114)'],
>>>>>>> NEW
