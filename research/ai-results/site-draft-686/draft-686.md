PLAN:
Cause: `TeamRunner::privacyFor` reads the words of check and Unstick tickets as surfaces, so a check ticket gets a check of its own. `applies()` already refuses a ticket whose `metaKind` is non-empty, but that only covers tickets raised with PRIVACY_SOURCE or PM_SOURCE. A check ticket whose source was lost, or an entry through another path such as the event step or a caller of `privacyFor`, still gets through.
Change: in `TeamRunner::privacyFor`, return null first when the ticket is a meta ticket (`metaKind` non-empty), or its `what` begins 'Privacy and 0066 check for' or 'Unstick task'. The parent is the one checked.
No page, API or HeldNames change. The tests under tools/ (a check-ticket row returns null; a real nations ticket still returns areas) and the PM's withdrawal of #638..#674 are for the apply session and the PM, not this draft.
Assumes: `GaugeTasks::add` stores `what` unchanged, so the opened check ticket's `what` begins 'Privacy and 0066 check for task #'.

FILES:
app/lib/TeamRunner.php @ 19e68eb44d1ee5d6

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        try {
            $targets = TeamRoster::ticketTargets($t);
            $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
            if (self::privacyFrom($targets, $text, []) === null) return null;
=======
        // a ticket about a ticket (a privacy-check ticket or an Unstick ticket) is never checked: its parent is the one checked (#686)
        $what = ltrim((string) ($t['what'] ?? ''));
        if (self::metaKind($t) !== '' || str_starts_with($what, 'Privacy and 0066 check for') || str_starts_with($what, 'Unstick task')) return null;
        try {
            $targets = TeamRoster::ticketTargets($t);
            $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
            if (self::privacyFrom($targets, $text, []) === null) return null;
>>>>>>> NEW
