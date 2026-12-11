PLAN:
- TeamRunner::applies (privacy step): add a PM_SOURCE exclusion beside the existing PRIVACY_SOURCE one, so an Unstick ticket gets no privacy check.
- TeamRunner::stallFor: return null for a ticket whose source starts with PRIVACY_SOURCE, so a check ticket never gets an Unstick.
- TeamRunner::accept (privacy branch): return without opening a check ticket when the ticket's source is PM_SOURCE or PRIVACY_SOURCE. It settles the proposal and says why.
- QueueReview::consolidate: when the old ticket is a PM_SOURCE/PRIVACY_SOURCE meta ticket and $new is not given (0), walk its source '#N)' to the first non-meta ticket and consolidate into it. The loop is capped and cycle-safe. unconsolidate already exists, so Undo is covered. The signature stays `int $new`; a non-positive $new means "resolve to root".
- Assumes: TeamRunner::PM_SOURCE and TeamRunner::PRIVACY_SOURCE are public constants (given). QueueReview already uses TeamRunner-free code, so it requires TeamRunner.php for the constants.
- Assumes: a meta ticket's source ends with '#N)' where N is the parent ticket id (as unstick() and the privacy accept write it, e.g. "(stall of task #687)").
- The 196-ticket cleanup is a PM run of consolidate, not code. The test file tools/queue-review-tests/test_meta_chain.py is written by the apply session.

FILES:
app/lib/TeamRunner.php @ 4a0ca03219702d44
app/lib/QueueReview.php @ e9151d50119909c3

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
&& !str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE) /* never its own check ticket */ && !self::openProposal($pdo, (int) $t['id'], 'privacy')
=======
&& !str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE) /* never its own check ticket */ && !str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE) /* an Unstick ticket gets no privacy check (#923) */ && !self::openProposal($pdo, (int) $t['id'], 'privacy')
>>>>>>> NEW
<<<<<<< OLD
        if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE)) return null;
        $p = (int) ($t['priority'] ?? 0); $limit = self::stallHours($p);
=======
        if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE)) return null;
        if (str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE)) return null;   // a check ticket never gets an Unstick (#923)
        $p = (int) ($t['priority'] ?? 0); $limit = self::stallHours($p);
>>>>>>> NEW
<<<<<<< OLD
            if ($cid = self::privacyTicket($pdo, $tid)) { $settle(); return 'Accepted: its check is already task #' . $cid . '.'; }
=======
            $src = (string) ($t['source'] ?? '');
            if (str_starts_with($src, self::PM_SOURCE) || str_starts_with($src, self::PRIVACY_SOURCE)) { $settle(); return 'Accepted: no check ticket opened; a meta ticket inherits its parent\'s gate (#923).'; }
            if ($cid = self::privacyTicket($pdo, $tid)) { $settle(); return 'Accepted: its check is already task #' . $cid . '.'; }
>>>>>>> NEW

=== app/lib/QueueReview.php ===
<<<<<<< OLD
        self::ensure($pdo);
        if ($old === $new) throw new RuntimeException('A ticket can\'t be consolidated into itself.');
        $o = GaugeTasks::task($pdo, $old); $n = GaugeTasks::task($pdo, $new);
=======
        self::ensure($pdo);
        if ($new <= 0) {   // a meta (Unstick / privacy-check) ticket resolves into its root ticket (#923)
            require_once __DIR__ . '/TeamRunner.php';
            $new = self::rootOf($pdo, $old);
            if ($new <= 0) throw new RuntimeException('Ticket #' . $old . ' is not a meta ticket with a root to resolve into.');
        }
        if ($old === $new) throw new RuntimeException('A ticket can\'t be consolidated into itself.');
        $o = GaugeTasks::task($pdo, $old); $n = GaugeTasks::task($pdo, $new);
>>>>>>> NEW
<<<<<<< OLD
    /** Undo of consolidate (before it's retired): back open where it stood. */
=======
    /** The first non-meta ticket up a meta ticket's source chain ('...#N)'), or 0 when $id is not meta, the chain breaks or it loops. */
    public static function rootOf(PDO $pdo, int $id): int
    {
        require_once __DIR__ . '/TeamRunner.php';
        $cur = GaugeTasks::task($pdo, $id); $seen = [];
        $meta = fn ($r) => str_starts_with((string) ($r['source'] ?? ''), TeamRunner::PM_SOURCE) || str_starts_with((string) ($r['source'] ?? ''), TeamRunner::PRIVACY_SOURCE);
        if (!$cur || !$meta($cur)) return 0;
        while ($cur && $meta($cur)) {
            if (isset($seen[(int) $cur['id']]) || count($seen) > 50) return 0;
            $seen[(int) $cur['id']] = true;
            if (!preg_match('/#(\d+)\)\s*$/', (string) $cur['source'], $m)) return 0;
            $cur = GaugeTasks::task($pdo, (int) $m[1]);
        }
        return $cur ? (int) $cur['id'] : 0;
    }

    /** Undo of consolidate (before it's retired): back open where it stood. */
>>>>>>> NEW
