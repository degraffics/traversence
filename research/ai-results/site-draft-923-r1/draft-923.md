PLAN:
- TeamRunner::applies (privacy step): add a guard so a ticket whose source starts with PM_SOURCE gets no privacy check. The existing guard already covers PRIVACY_SOURCE.
- TeamRunner::stallFor: add a guard so a PRIVACY_SOURCE ticket never gets an Unstick. The PM_SOURCE guard already exists.
- TeamRunner::accept (privacy branch): return without opening a check ticket when the ticket's own source starts with PM_SOURCE or PRIVACY_SOURCE. The parent's gate carries the work, and the proposal is settled with a plain message.
- QueueReview::consolidate: a meta ticket (source starting with the Unstick or privacy-check prefix) may be consolidated into its root. A new `rootOf` helper walks the chain by source '#N)' to the first non-meta ticket. When $new is 0 or names a meta ticket, `$new` resolves to the root. Undo is the existing unconsolidate, and no ticket is opened.
- Assumes: the old ticket's `source` column holds the prefix plus '<id>)', as `unstick()` and the privacy accept write it with `PM_SOURCE . $id . ')'`.
- Assumes: TeamRunner is loaded when consolidate runs, so `QueueReview` does a `require_once` of TeamRunner.php for PM_SOURCE and PRIVACY_SOURCE.
- Assumes: GaugeTasks::task returns the row with `source`; its definition was carried.
- Test tools/queue-review-tests/test_meta_chain.py is added by the applying session. The 196-ticket cleanup is a PM run of consolidate, not code.

FILES:
app/lib/TeamRunner.php @ 4fd126e3d182cee1
app/lib/QueueReview.php @ e9151d50119909c3

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        if ($step === 'privacy') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && !str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE) /* never its own check ticket */ && !self::openProposal($pdo, (int) $t['id'], 'privacy')
=======
        if ($step === 'privacy') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && !str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE) /* never its own check ticket */ && !str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE) /* an Unstick ticket gets no privacy check */ && !self::openProposal($pdo, (int) $t['id'], 'privacy')
>>>>>>> NEW
<<<<<<< OLD
        if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE)) return null;
        $p = (int) ($t['priority'] ?? 0); $limit = self::stallHours($p);
=======
        if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE) || str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE)) return null;   // a meta ticket never gets an Unstick
        $p = (int) ($t['priority'] ?? 0); $limit = self::stallHours($p);
>>>>>>> NEW
<<<<<<< OLD
            if ($cid = self::privacyTicket($pdo, $tid)) { $settle(); return 'Accepted: its check is already task #' . $cid . '.'; }
=======
            if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE) || str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE)) { $settle(); return 'Accepted: this is a meta ticket; it inherits its parent\'s gate, so no new check ticket is opened.'; }
            if ($cid = self::privacyTicket($pdo, $tid)) { $settle(); return 'Accepted: its check is already task #' . $cid . '.'; }
>>>>>>> NEW

=== app/lib/QueueReview.php ===
<<<<<<< OLD
        if (!$n || $n['undone_at'] !== null) throw new RuntimeException('Ticket #' . $new . ' isn\'t an open or done ticket to consolidate into.');
=======
        if (self::isMeta($o) && ($new <= 0 || ($n && self::isMeta($n)))) {   // a meta ticket folds into its root
            $root = self::rootOf($pdo, $o);
            if ($root === 0) throw new RuntimeException('Ticket #' . $old . ' has no root ticket to consolidate into.');
            $new = $root; $n = GaugeTasks::task($pdo, $new);
            if ($old === $new) throw new RuntimeException('A ticket can\'t be consolidated into itself.');
        }
        if (!$n || $n['undone_at'] !== null) throw new RuntimeException('Ticket #' . $new . ' isn\'t an open or done ticket to consolidate into.');
>>>>>>> NEW
<<<<<<< OLD
    /** Undo of consolidate (before it's retired): back open where it stood. */
=======
    /** Pure: is this row an Unstick or privacy-check meta ticket, by its source line. */
    public static function isMeta(array $r): bool
    {
        require_once __DIR__ . '/TeamRunner.php';
        $s = (string) ($r['source'] ?? '');
        return str_starts_with($s, TeamRunner::PM_SOURCE) || str_starts_with($s, TeamRunner::PRIVACY_SOURCE);
    }

    /** The first non-meta ticket up a meta chain (source "...#N)"), or 0 when the chain breaks or loops. */
    public static function rootOf(PDO $pdo, array $r): int
    {
        $seen = [];
        while (self::isMeta($r)) {
            if (!preg_match('/#(\d+)\)\s*$/', (string) $r['source'], $m)) return 0;
            $id = (int) $m[1];
            if ($id <= 0 || isset($seen[$id])) return 0;
            $seen[$id] = true;
            $r = GaugeTasks::task($pdo, $id);
            if (!$r) return 0;
        }
        return (int) $r['id'];
    }

    /** Undo of consolidate (before it's retired): back open where it stood. */
>>>>>>> NEW
