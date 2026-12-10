PLAN:
- Approve: record line now says approval covers only the named plan and chain, never a Tier 5 ruling or later new setting (R3a).
- New PmCommand::unapprove beside approve: refused at Tier 5, past Planning, or once acted_at is set. Otherwise it sets approved_at NULL and approved_by '', records "Approval undone by <who>" through QueueDispatch::record, then calls onEvent.
- PmCommand::approved: a parent's approval never satisfies a ticket with tierOf>=5. Such a ticket is satisfied only by its own approved row, which steer() sets from the Founder's answered Brief.
- ApprovalMatrix ticket.plan row: the record column now notes that approve is undoable until Building and that R3a never extends Tier 5. No no_undo flag is added.
- ReleaseKind: new const ROW_CHANGING_VERBS=['UPDATE','DELETE'] beside writes, used by changesRows. The docblock states that INSERT/REPLACE are exempt from data_reason.
- Assumes: TeamRunner::TERRITORIES['data']['sql'] includes UPDATE and DELETE (the given reference confirms it), so writes() returns them and changesRows behaviour is unchanged.
- Assumes: GaugeTasks::task returns the row with 'stage' and 'parent_id' keys (as the live code already uses).
- Assumes: the apply session adds the tests in tools/pm-command/pm_command_test.php and tools/approval-matrix-tests/matrix.php.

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
    }
=======
        $a = self::approval($pdo, $id); if ($a && !empty($a['approved_at'])) return true;
        if ($depth >= 3) return false;
        self::need('GaugeTasks'); $r = GaugeTasks::task($pdo, $id);
        if (!$r) return false;
        if (self::tierOf($pdo, $r) >= 5) return false;   // R3a never extends a Tier 5 ruling: only its own Founder-answered Brief row approves it
        return !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
    }
>>>>>>> NEW
<<<<<<< OLD
'. Its plan and whole chain may go ahead (R3a).', 'approver');
=======
'. Its approval covers only the named plan and its chain, never a Tier 5 ruling or a later new setting (R3a).', 'approver');
>>>>>>> NEW
<<<<<<< OLD
    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------

    public static function reconcile(
=======
    /** Undo an approval (Tier 3 or 4) until its plan is acted on: refused at Tier 5, past Planning, or once acted_at is set. */
    public static function unapprove(PDO $pdo, int $id, string $who): string
    {
        self::ensure($pdo); self::need('GaugeTasks'); self::need('QueueDispatch');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes the approval?');
        if (self::tierOf($pdo, $r) >= 5) throw new RuntimeException('Tier 5: the Founder\'s ruling is not undone here.');
        if ((string) ($r['stage'] ?? '') !== 'planning') throw new RuntimeException('Its plan is past Planning: the approval can no longer be undone.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('Task #' . $id . ' has no approval of its own to undo.');
        if (!empty($a['acted_at'])) throw new RuntimeException('Its approval was already acted on: it can no longer be undone.');
        $pdo->prepare("UPDATE pm_approvals SET approved_at = NULL, approved_by = '' WHERE task_id = ? AND acted_at IS NULL")->execute([$id]);
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approval undone by ' . $who . '.', 'approver');
        self::onEvent($pdo, $id, 'its approval undone');
        return 'Approval undone: task #' . $id . ' waits at Planning for approval again.';
    }

    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------

    public static function reconcile(
>>>>>>> NEW

=== app/lib/ReleaseKind.php ===
<<<<<<< OLD
    /** The data-changing verbs a migration uses
=======
    /** The verbs that change or remove existing rows (the ones release.json gives a "data_reason" for). */
    public const ROW_CHANGING_VERBS = ['UPDATE', 'DELETE'];

    /** The data-changing verbs a migration uses
>>>>>>> NEW
<<<<<<< OLD
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     */
=======
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     * INSERT and REPLACE are exempt from data_reason: they add rows and change none.
     */
>>>>>>> NEW
<<<<<<< OLD
array_intersect(['UPDATE', 'DELETE'], self::writes(
=======
array_intersect(self::ROW_CHANGING_VERBS, self::writes(
>>>>>>> NEW

=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a;
=======
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket; approve is undoable until Building; R3a never extends a Tier 5 ruling', 'R3a;
>>>>>>> NEW
