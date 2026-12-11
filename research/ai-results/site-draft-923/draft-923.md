PLAN:
Assumes: GaugeTasks::task returns the ticket row with a `source` field. Meta-ticket sources look like "the Project Manager (stall of task #687)", or "the Privacy Guards (privacy check of task #675)". The root is found by following the trailing `#N)` to the parent ticket (the ticket named in its source), repeating until a ticket whose source is not PM_SOURCE or PRIVACY_SOURCE.
Assumes: GaugeTasks::task's row has `id`, `source`, `merged_into` and `undone_at`; consolidate already reads these.
1. TeamRunner::applies, privacy step: skip a ticket whose source starts with PM_SOURCE. The line already skips PRIVACY_SOURCE, so an Unstick ticket gets no privacy check.
2. TeamRunner::stallFor: return null for a ticket whose source starts with PRIVACY_SOURCE, so a check ticket never gets an Unstick. The PM_SOURCE skip already exists.
3. TeamRunner::accept, privacy branch: before opening a check ticket, if the ticket's source starts with PM_SOURCE or PRIVACY_SOURCE, settle the proposal and return without opening one. applies() already stops these, so this guards a proposal made earlier.
4. QueueReview::rootOf(old): walks the source `#N)` up to the first non-meta ticket, with a depth cap of 50 and a seen-set against loops. It returns 0 when there is none.
5. QueueReview::consolidate: when $old is a meta ticket and $new is not already the root, $new is replaced by the root, so a PM can fold each chain into its root with Undo. unconsolidate already exists. No tickets are opened.
Uses the PM_SOURCE and PRIVACY_SOURCE constants of TeamRunner, with a require_once of TeamRunner.php inside rootOf. Tests (tools/queue-review-tests/test_meta_chain.py) and the 196-ticket cleanup are the apply session's and the PM's, not part of this change.
FILES:
app/lib/TeamRunner.php @ 4fd126e3d182cee1
app/lib/QueueReview.php @ e9151d50119909c3
CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        if ($step === 'privacy') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && !str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE) /* never its own check ticket */ && !self::openProposal
=======
        if ($step === 'privacy') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && !str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE) /* an Unstick ticket gets no check */ && !str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE) /* never its own check ticket */ && !self::openProposal
>>>>>>> NEW
<<<<<<< OLD
        if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE)) return null;
        $p = (int) ($t['priority'] ?? 0); $limit = self::stallHours($p);
=======
        if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE) || str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE)) return null;   // a check ticket never gets an Unstick
        $p = (int) ($t['priority'] ?? 0); $limit = self::stallHours($p);
>>>>>>> NEW
<<<<<<< OLD
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to check.');
            if ($cid = self::privacyTicket($pdo, $tid)) { $settle(); return 'Accepted: its check is already task #' . $cid . '.'; }
=======
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to check.');
            if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE) || str_starts_with((string) ($t['source'] ?? ''), self::PRIVACY_SOURCE)) { $settle(); return 'Accepted: no new check ticket, it inherits its parent\'s gate.'; }
            if ($cid = self::privacyTicket($pdo, $tid)) { $settle(); return 'Accepted: its check is already task #' . $cid . '.'; }
>>>>>>> NEW
=== app/lib/QueueReview.php ===
<<<<<<< OLD
    /** The old ticket leaves the active queue: "Consolidated into #N" (closed, its History kept). */
    public static function consolidate(PDO $pdo, int $old, int $new, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        if ($old === $new) throw new RuntimeException('A ticket can\'t be consolidated into itself.');
        $o = GaugeTasks::task($pdo, $old); $n = GaugeTasks::task($pdo, $new);
=======
    /** The first non-meta ticket up a chain of Unstick / privacy-check tickets (their source ends "#N)"), or 0. */
    public static function rootOf(PDO $pdo, int $id): int
    {
        require_once __DIR__ . '/TeamRunner.php';
        $seen = [];
        for ($i = 0; $i < 50 && $id > 0 && !isset($seen[$id]); $i++) {
            $seen[$id] = true;
            $t = GaugeTasks::task($pdo, $id); if (!$t) return 0;
            $src = (string) ($t['source'] ?? '');
            if (!str_starts_with($src, TeamRunner::PM_SOURCE) && !str_starts_with($src, TeamRunner::PRIVACY_SOURCE)) return $id;
            if (!preg_match('/#(\d+)\)\s*$/', $src, $m)) return 0;
            $id = (int) $m[1];
        }
        return 0;
    }

    /** The old ticket leaves the active queue: "Consolidated into #N" (closed, its History kept). A meta ticket (Unstick / privacy check) resolves into its root. */
    public static function consolidate(PDO $pdo, int $old, int $new, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $o0 = GaugeTasks::task($pdo, $old);
        if ($o0 && ($root = self::rootOf($pdo, $old)) > 0 && $root !== $old && $root !== $new) {
            require_once __DIR__ . '/TeamRunner.php';
            $s0 = (string) ($o0['source'] ?? '');
            if (str_starts_with($s0, TeamRunner::PM_SOURCE) || str_starts_with($s0, TeamRunner::PRIVACY_SOURCE)) $new = $root;
        }
        if ($old === $new) throw new RuntimeException('A ticket can\'t be consolidated into itself.');
        $o = GaugeTasks::task($pdo, $old); $n = GaugeTasks::task($pdo, $new);
>>>>>>> NEW
