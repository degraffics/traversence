PLAN:
- This is a Tier 4 review ticket, and its recorded verdict goes on the ticket, which the applying session writes. I cannot write that record, and I do not know the CIO's or CTO's verdict. Code changes below close the three conditions.
- Condition 1 (Undo for approve): PmCommand has no unapprove. Add `PmCommand::unapprove`, beside `approve`. It refuses when the task is done or withdrawn, at Tier 5, acted on (acted_at set), or has no approval row. It clears approved_at and approved_by and records "Approval undone". The ApprovalMatrix ticket.plan record column states that approve is undoable until Building.
- Condition 2 (R3a never extends Tier 5): `PmCommand::approved` inherited approval from any parent, so a Tier 5 child could ride its parent's approval. It now stops inheriting when the child's tier is 5, which needs its own approved row (the Founder's answer, set by steer()). The R3a wording in the approve() record says so. The ApprovalMatrix ticket.plan source column states it. steer() calls `approved()` only to fall back to the chain, so a Tier 5 ticket now never gets the chain stand-in.
- Condition 3 (data_reason exemption): `ReleaseKind::changesRows` gets a docblock stating that INSERT/REPLACE are exempt from data_reason, and that its row-changing verbs are UPDATE and DELETE only.
- Assumes: `GaugeTasks::task` returns a row with keys cleared_at, undone_at, parent_id, ticket, stage. `GaugeTasks::task`, `QueueDispatch::record` and `PmCommand::tierOf` behave as already used in the file.
- Assumes: no `ROW_CHANGING_VERBS` constant exists in `ReleaseKind`. The docblock names the verbs in words and no constant is added.
- Tests (unit tests for `PmCommand::unapprove`, for `approved` at Tier 5, and for the ReleaseKind exemption) and the per-condition and run #1968 check verdicts are written by the applying session, not here.
- I do not know the five checks of run #1968, so no verdict on them is drafted here.
FILES:
app/lib/PmCommand.php @ 664415c28bdc2cc8
app/lib/ApprovalMatrix.php @ 277906498bfc21f0
app/lib/ReleaseKind.php @ 9fcf04246a9391b2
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
        if ($r && self::tierOf($pdo, $r) >= 5) return false;   // R3a never extends a Tier 5 ruling: it needs its own approved row
        return $r && !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
>>>>>>> NEW
<<<<<<< OLD
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. Its plan and whole chain may go ahead (R3a).', 'approver');
=======
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. Its plan and whole chain may go ahead (R3a), except a Tier 5 ruling, which is never covered and needs its own approval.', 'approver');
>>>>>>> NEW
<<<<<<< OLD
    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------

    public static function reconcile(
=======
    /** Undo an approval at Tier 3 or 4: refused when done, withdrawn, Tier 5, or already acted on (moved to Building). */
    public static function unapprove(PDO $pdo, int $id, string $who): string
    {
        self::ensure($pdo); self::need('GaugeTasks');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes it?');
        if (self::tierOf($pdo, $r) >= 5) throw new RuntimeException('Tier 5: the Founder\'s approval is not undone here.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('It has no approval of its own to undo.');
        if (!empty($a['acted_at'])) throw new RuntimeException('It has been acted on (moved to Building): the approval can no longer be undone.');
        $pdo->prepare("UPDATE pm_approvals SET approved_at = NULL, approved_by = '' WHERE task_id = ? AND acted_at IS NULL")->execute([$id]);
        self::need('QueueDispatch');
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approval undone. Task #' . $id . ' waits for approval again.', 'approver');
        return 'Approval undone: task #' . $id . ' waits for approval again.';
    }

    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------

    public static function reconcile(
>>>>>>> NEW
=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a;
=======
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket; approve is undoable until Building; R3a never extends a Tier 5 ruling', 'R3a;
>>>>>>> NEW
=== app/lib/ReleaseKind.php ===
<<<<<<< OLD
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
=======
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     * INSERT and REPLACE are exempt from data_reason: its row-changing verbs are UPDATE and DELETE only.
>>>>>>> NEW
