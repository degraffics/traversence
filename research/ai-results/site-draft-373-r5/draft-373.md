PLAN:
- PmCommand::approve: the record line now says the approval covers only the named plan and its chain, never a Tier 5 ruling or a later new setting (R3a).
- New PmCommand::unapprove beside approve. It refuses at Tier 5, past Planning, or once acted_at is set. Otherwise it clears approved_at (NULL) and approved_by (''), records 'Approval undone by <who>' via QueueDispatch::record, then calls onEvent.
- PmCommand::approved: a parent's approval never satisfies a ticket whose tierOf is 5 or more. Such a ticket is approved only by its own pm_approvals row. steer() sets that row from the Founder's Decision Brief answer, so the Brief row is the only path.
- ApprovalMatrix ticket.plan record column: now says approve is undoable until Building and R3a never extends Tier 5. No no_undo flag is added.
- ReleaseKind: new const ROW_CHANGING_VERBS = ['UPDATE','DELETE'] placed beside writes. changesRows uses it. The changesRows docblock now states INSERT/REPLACE are exempt from data_reason.
- Assumes: GaugeTasks::task returns the control_gauge_tasks row (given), so stage, parent_id, cleared_at and undone_at are read as approve already reads them.
- Assumes: QueueDispatch::record(PDO,int,string,string,string,string) is as given, and 'answer' is a valid kind.
- Assumes: TeamRunner::TERRITORIES data sql includes UPDATE/DELETE, per the ticket, so changesRows behaviour is unchanged.
- Tests (pm_command_test.php, matrix.php) are written by the applying session.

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
        if (!$r) return false;
        if (self::tierOf($pdo, $r) >= 5) return false;   // R3a never extends a Tier 5 ruling: only its own Founder-answered Brief row approves it
        return !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
>>>>>>> NEW
<<<<<<< OLD
. '. Its plan and whole chain may go ahead (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
=======
. '. This approval covers only the named plan and its chain, never a Tier 5 ruling or a later new setting (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
>>>>>>> NEW
<<<<<<< OLD
    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------
=======
    /** Undo an approval until Building: refused at Tier 5, past Planning, or once the PM has acted on it. */
    public static function unapprove(PDO $pdo, int $id, string $who): string
    {
        self::ensure($pdo); self::need('GaugeTasks'); self::need('QueueDispatch');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes it?');
        if (self::tierOf($pdo, $r) >= 5) throw new RuntimeException('Tier 5: the Founder\'s ruling is not undone here.');
        if ((string) ($r['stage'] ?? '') !== 'planning') throw new RuntimeException('Approval is undoable only at Planning; this task is at ' . ucfirst((string) ($r['stage'] ?? '')) . '.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('Nothing approved to undo.');
        if (!empty($a['acted_at'])) throw new RuntimeException('Already acted on: it is past Planning.');
        $pdo->prepare("UPDATE pm_approvals SET approved_at = NULL, approved_by = '' WHERE task_id = ? AND acted_at IS NULL")->execute([$id]);
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approval undone by ' . $who, 'approver');
        self::onEvent($pdo, $id, 'its approval undone');
        return 'Approval undone: task #' . $id . ' waits at Planning.';
    }

    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------
>>>>>>> NEW

=== app/lib/ReleaseKind.php ===
<<<<<<< OLD
    /** The data-changing verbs a migration uses
=======
    /** The verbs that change or remove existing rows: the ones release.json gives a "data_reason" for. */
    public const ROW_CHANGING_VERBS = ['UPDATE', 'DELETE'];

    /** The data-changing verbs a migration uses
>>>>>>> NEW
<<<<<<< OLD
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     */
=======
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     * INSERT and REPLACE are exempt from data_reason: they add rows, not change or remove them.
     */
>>>>>>> NEW
<<<<<<< OLD
array_intersect(['UPDATE', 'DELETE'], self::writes(
=======
array_intersect(self::ROW_CHANGING_VERBS, self::writes(
>>>>>>> NEW

=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
['a'], 'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket',
=======
['a'], 'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket; approve is undoable until Building; R3a never extends a Tier 5 ruling',
>>>>>>> NEW
