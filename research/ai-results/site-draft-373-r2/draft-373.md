PLAN:
- PmCommand::approve: the record line now says the approval covers only the plan and chain named, never a Tier 5 ruling or a later new setting (R3a). The Tier 5 refusal is unchanged.
- PmCommand::unapprove (new, beside approve): refuses at Tier 5, past Planning, or once acted_at is set. Otherwise it clears approved_at and approved_by on pm_approvals, records 'Approval undone by <who>' through QueueDispatch::record, then calls onEvent. A row that does not exist or is not approved is refused.
- PmCommand::approved: a ticket at tierOf>=5 is satisfied only by its own approval row, never a parent's. That row is only ever set from the Founder's answer to its Decision Brief.
- ApprovalMatrix ticket.plan: the record column note says approve is undoable until Building and that R3a never extends a Tier 5 ruling. There is no no_undo flag.
- ReleaseKind: new const ROW_CHANGING_VERBS=['UPDATE','DELETE'], used by changesRows. The docblock states that INSERT/REPLACE are exempt from data_reason (see insertsRows). Behaviour is unchanged.
- The test files are not among the files I was given. As the brief says, the apply session adds them.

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
        // R3a never extends a Tier 5 ruling: a parent's approval does not satisfy a Tier 5 ticket; only its own Founder-answered Brief row does
        if (self::tierOf($pdo, $r) >= 5) return false;
        return !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
>>>>>>> NEW
<<<<<<< OLD
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. Its plan and whole chain may go ahead (R3a).', 'approver');
=======
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. This approval covers only the plan and chain named; it never covers a Tier 5 ruling or a later new setting (R3a).', 'approver');
>>>>>>> NEW
<<<<<<< OLD
    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------

    public static function reconcile(
=======
    /** Undo an approval recorded at Tier 3 or 4: refused at Tier 5, past Planning, or once the PM has acted on it. */
    public static function unapprove(PDO $pdo, int $id, string $who): string
    {
        self::ensure($pdo); self::need('GaugeTasks'); self::need('QueueDispatch');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes it?');
        if (self::tierOf($pdo, $r) >= 5) throw new RuntimeException('Tier 5: the Founder\'s ruling is not undone here.');
        if ((string) ($r['stage'] ?? '') !== 'planning') throw new RuntimeException('Its plan is past Planning: an approval is undone only at Planning.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('Nothing approved to undo.');
        if (!empty($a['acted_at'])) throw new RuntimeException('The Project Manager has already acted on it.');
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
final class ReleaseKind
{
    public const KINDS =
=======
final class ReleaseKind
{
    /** The verbs that change or remove existing rows, the ones release.json gives a "data_reason" for. INSERT/REPLACE are exempt from data_reason (see insertsRows). */
    public const ROW_CHANGING_VERBS = ['UPDATE', 'DELETE'];
    public const KINDS =
>>>>>>> NEW
<<<<<<< OLD
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
=======
     * Only these wait for the Founder as data (Jason's ruling 1, 2026-11-28); adding rows goes live on its checks.
     * INSERT/REPLACE are exempt from data_reason (see insertsRows).
>>>>>>> NEW
<<<<<<< OLD
array_intersect(['UPDATE', 'DELETE'], self::writes((string) $new))) return true;
=======
array_intersect(self::ROW_CHANGING_VERBS, self::writes((string) $new))) return true;
>>>>>>> NEW

=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a;
=======
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket; approve is undoable until Building; R3a never extends a Tier 5 ruling', 'R3a;
>>>>>>> NEW

QUESTIONS:
- ReleaseKind::writes() reads its verbs from TeamRunner::TERRITORIES, which I did not see. I assumed it includes UPDATE and DELETE, since the old code relied on that. The ReleaseKind test will confirm it.
