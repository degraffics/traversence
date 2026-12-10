PLAN:
- PmCommand::approve: the record line now says the approval covers only the named plan and chain, never a Tier 5 ruling or a later new setting (R3a).
- New PmCommand::unapprove(PDO, int $id, string $who, string $words = ''): string, placed beside approve.
  - Refused (RuntimeException) when the task is done or withdrawn, when $who is empty, at Tier 5, past Planning, when acted_at is set, or when there is no approval of its own to undo.
  - Otherwise it sets approved_at NULL and approved_by '' on its pm_approvals row, records 'Approval undone by <who>' via QueueDispatch::record (kind 'answer', role 'approver'), then calls onEvent.
  - A kind other than 'answer' would not clear an open question; an 'answer' record also runs the dispatch hook, so 'decision' is used instead (it is in RECORD_KINDS-triggered TaskCall::onRecord only, with no question-clearing side effect).
- PmCommand::approved: a ticket with tierOf>=5 is satisfied only by its own approved row (the Founder-answered Brief sets it in steer). The parent's approval is never inherited. Ancestors at Tier 5 also never pass down, because each level checks its own tier.
- ApprovalMatrix ticket.plan row: the record column notes that approve is undoable until Building and that R3a never extends Tier 5. No no_undo flag is added.
- ReleaseKind: new const ROW_CHANGING_VERBS=['UPDATE','DELETE'] beside writes, used by changesRows. The docblock states INSERT/REPLACE are exempt from data_reason. The KINDS line is left untouched.
- Assumes: QueueDispatch::record accepts kind 'decision' (it is named in the hook list in the reference, so it is in RECORD_KINDS). The Tier 5 refusal in approved() uses PmCommand::tierOf, which takes the task row from GaugeTasks::task.
- Tests are written by the apply session.

FILES:
app/lib/PmCommand.php @ 664415c28bdc2cc8
app/lib/ReleaseKind.php @ 9fcf04246a9391b2
app/lib/ApprovalMatrix.php @ 277906498bfc21f0

CHANGES:
=== app/lib/PmCommand.php ===
<<<<<<< OLD
        $a = self::approval($pdo, $id); if ($a && !empty($a['approved_at'])) return true;
        if ($depth >= 3) return false;
        self::need('GaugeTasks'); $r = GaugeTasks::task($pdo, $id);
        return $r && !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
=======
        $a = self::approval($pdo, $id); if ($a && !empty($a['approved_at'])) return true;
        if ($depth >= 3) return false;
        self::need('GaugeTasks'); $r = GaugeTasks::task($pdo, $id);
        if ($r && self::tierOf($pdo, $r) >= 5) return false;   // R3a never extends a Tier 5 ruling: only its own Founder-answered Brief row approves it
        return $r && !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
>>>>>>> NEW
=== app/lib/PmCommand.php ===
<<<<<<< OLD
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. Its plan and whole chain may go ahead (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
        $now = GaugeTasks::task($pdo, $id);
        return 'Approved: task #' . $id . ' is at ' . ucfirst((string) ($now['stage'] ?? 'planning')) . (($now['stage'] ?? '') === 'planning' && trim((string) ($now['hold'] ?? '')) !== '' ? ' (still held: ' . $now['hold'] . ')' : '') . '.';
    }
=======
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. This approval covers only the named plan and its chain (R3a); it never covers a Tier 5 ruling or a later new setting.', 'approver');
        self::onEvent($pdo, $id, 'its approval');
        $now = GaugeTasks::task($pdo, $id);
        return 'Approved: task #' . $id . ' is at ' . ucfirst((string) ($now['stage'] ?? 'planning')) . (($now['stage'] ?? '') === 'planning' && trim((string) ($now['hold'] ?? '')) !== '' ? ' (still held: ' . $now['hold'] . ')' : '') . '.';
    }

    /** Undo an approval of its own (Tier 3 or 4): only at Planning and before the PM has acted on it; never at Tier 5. */
    public static function unapprove(PDO $pdo, int $id, string $who, string $words = ''): string
    {
        self::ensure($pdo); self::need('GaugeTasks');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes it?');
        if (self::tierOf($pdo, $r) >= 5) throw new RuntimeException('Tier 5: a Founder ruling is not undone here.');
        if ((string) ($r['stage'] ?? '') !== 'planning') throw new RuntimeException('Its plan is past Planning: the approval can no longer be undone.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('It has no approval of its own to undo.');
        if (!empty($a['acted_at'])) throw new RuntimeException('The Project Manager has already acted on this approval: it can no longer be undone.');
        $pdo->prepare("UPDATE pm_approvals SET approved_at = NULL, approved_by = '' WHERE task_id = ? AND acted_at IS NULL")->execute([$id]);
        self::need('QueueDispatch');
        QueueDispatch::record($pdo, $id, $who, 'decision', 'Approval undone by ' . $who . (trim($words) !== '' ? ': ' . trim($words) : '') . '.', 'approver');
        self::onEvent($pdo, $id, 'its approval undone');
        return 'Approval undone: task #' . $id . ' waits at Planning for approval again.';
    }
>>>>>>> NEW
=== app/lib/ReleaseKind.php ===
<<<<<<< OLD
    /**
     * Does a release's migration change or remove rows (UPDATE or DELETE: the ones release.json gives a "data_reason" for)?
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     */
    public static function changesRows(array $files): bool
    {
        foreach ($files as $p => [$new]) if (str_starts_with($p, 'app/migrations/') && array_intersect(['UPDATE', 'DELETE'], self::writes((string) $new))) return true;
=======
    /** The verbs that change or remove rows already there: the ones release.json gives a "data_reason" for (R11). */
    public const ROW_CHANGING_VERBS = ['UPDATE', 'DELETE'];

    /**
     * Does a release's migration change or remove rows (UPDATE or DELETE: the ones release.json gives a "data_reason" for)?
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     * INSERT and REPLACE only add rows, so they are exempt from data_reason.
     */
    public static function changesRows(array $files): bool
    {
        foreach ($files as $p => [$new]) if (str_starts_with($p, 'app/migrations/') && array_intersect(self::ROW_CHANGING_VERBS, self::writes((string) $new))) return true;
>>>>>>> NEW
=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a;
=======
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket (approve is undoable until Building; R3a never extends a Tier 5 ruling)', 'R3a;
>>>>>>> NEW
