PLAN:
Assumes: GaugeTasks::task returns the task row with keys cleared_at, undone_at, parent_id, stage, ticket (control_gauge_tasks, kind 'fix'); null when absent.
Assumes: QueueDispatch::record($pdo, $id, $session, $kind, $body, $role) returns the new record id and accepts kind 'answer' (it is already used for the approval line); no 'note' kind is assumed.
Review ticket #637: the Tier 4 verdict itself is recorded on the ticket by the CIO with the CTO, which a session cannot do. A check of the three files finds two of the three conditions failing, so the change below closes them. The CIO's verdict still needs recording on the ticket by a person.
Verdicts from reading the live code:
1. Undo for approve: FAILS. PmCommand has no unapprove(). Added beside approve(): refused when the task is done or withdrawn, at Tier 5, or already acted on (acted_at set) or past Planning (it has moved to Building). It clears approved_at and approved_by, then records 'Approval undone'.
2. R3a never extends a Tier 5 ruling: FAILS. approved() inherits from the parent at any tier, and steer() treats a chain approval as the Tier 5 approval. Fixed: approved() takes an optional $tier. A Tier 5 ticket needs its own approved row and is never inherited. steer() now calls approved() with its tier. The ask() wording and the ApprovalMatrix ticket.plan row state this.
3. The data_reason exemption: FAILS, it was unstated. It is now stated in the docblock of changesRows(): INSERT/REPLACE are exempt, and only UPDATE and DELETE need data_reason.
The 5 checks of run #1968 are not given here, so I cannot give a verdict on them. They need the CIO and CTO.
Tests (written by the applying session): unit tests for PmCommand::unapprove, for approved at Tier 5, and for the ReleaseKind exemption.
Assumes: the ApprovalMatrix::ROWS 'ticket.plan' record column is the 'Ticket' string; I append the undo and R3a wording to its checks column instead, so no flag or shape changes.
Follow-up: none.
FILES:
app/lib/PmCommand.php @ 664415c28bdc2cc8
app/lib/ApprovalMatrix.php @ 277906498bfc21f0
app/lib/ReleaseKind.php @ 9fcf04246a9391b2
CHANGES:
=== app/lib/PmCommand.php ===
<<<<<<< OLD
    /** Approved, itself or by an approved plan above it (R3a). */
    public static function approved(PDO $pdo, int $id, int $depth = 0): bool
    {
        $a = self::approval($pdo, $id); if ($a && !empty($a['approved_at'])) return true;
        if ($depth >= 3) return false;
        self::need('GaugeTasks'); $r = GaugeTasks::task($pdo, $id);
        return $r && !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
    }
=======
    /**
     * Approved, itself or by an approved plan above it (R3a). R3a never extends a Tier 5 ruling: a Tier 5 ticket needs its own
     * approved row (the Founder's answer), never inherited from its parent. $tier: the ticket's tier when the caller knows it (0 = read it here).
     */
    public static function approved(PDO $pdo, int $id, int $depth = 0, int $tier = 0): bool
    {
        $a = self::approval($pdo, $id); if ($a && !empty($a['approved_at'])) return true;
        if ($depth >= 3) return false;
        self::need('GaugeTasks'); $r = GaugeTasks::task($pdo, $id);
        if (!$r) return false;
        if ($tier < 1) $tier = self::tierOf($pdo, $r);
        if ($tier >= 5) return false;   // Tier 5: its own approved row only, never the chain's
        return !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
    }
>>>>>>> NEW
<<<<<<< OLD
        if ((!$a || empty($a['approved_at'])) && self::approved($pdo, $id)) $a = ['asked_at' => 'chain', 'approved_at' => 'chain', 'acted_at' => null];   // R3a
=======
        if ((!$a || empty($a['approved_at'])) && self::approved($pdo, $id, 0, $tier)) $a = ['asked_at' => 'chain', 'approved_at' => 'chain', 'acted_at' => null];   // R3a (never a Tier 5 ruling)
>>>>>>> NEW
<<<<<<< OLD
    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------
=======
    /**
     * Undo for approve: withdraw an approval recorded at Tier 3 or 4 until the plan is acted on (Building). Refused when the task is
     * done or withdrawn, at Tier 5 (the Founder's answer stands), already acted on, or past Planning. Clears approved_at and approved_by.
     */
    public static function unapprove(PDO $pdo, int $id, string $who): string
    {
        self::ensure($pdo); self::need('GaugeTasks');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes it?');
        $tier = self::tierOf($pdo, $r);
        if ($tier >= 5) throw new RuntimeException('Tier 5: the Founder\'s approval is his answer to its Decision Brief; it is not undone here.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('Nothing to undo: task #' . $id . ' has no approval of its own.');
        if (!empty($a['acted_at']) || (string) ($r['stage'] ?? '') !== 'planning') throw new RuntimeException('Too late: the approval was acted on (the task is past Planning).');
        $pdo->prepare('UPDATE pm_approvals SET approved_at = NULL, approved_by = \'\' WHERE task_id = ? AND acted_at IS NULL')->execute([$id]);
        self::need('QueueDispatch');
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approval undone (Tier ' . $tier . '): task #' . $id . ' waits at Planning for approval again.', 'approver');
        return 'Approval undone: task #' . $id . ' waits at Planning for approval.';
    }

    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------
>>>>>>> NEW
=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a;
=======
'ADR manager\'s check; "Suggest a change" decided before Building; approve is undoable until Building; R3a never extends a Tier 5 ruling (a Tier 5 ticket needs its own approved row)', 'Ticket', 'R3a;
>>>>>>> NEW
=== app/lib/ReleaseKind.php ===
<<<<<<< OLD
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
=======
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     * INSERT and REPLACE are exempt from data_reason: the row-changing verbs are UPDATE and DELETE only (R11).
>>>>>>> NEW
