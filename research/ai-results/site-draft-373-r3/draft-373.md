PLAN:
- PmCommand::approve: record line now says the approval covers only the plan and chain named, never a Tier 5 ruling or a later new setting (R3a). The Tier 5 refusal stays.
- PmCommand::unapprove (new, beside approve): refused at Tier 5, past Planning, or once acted_at is set. Otherwise it sets approved_at NULL and approved_by '' on pm_approvals, records "Approval undone by <who>" via QueueDispatch::record, then calls onEvent.
- PmCommand::approved: a parent's approval never satisfies a ticket at Tier 5 or above. Only its own approval row counts there, and that row is the Founder's answer to its Decision Brief (steer writes it).
- ApprovalMatrix ticket.plan: the record column now carries the note that approve is undoable until Building and R3a never extends Tier 5. No no_undo flag is added.
- ReleaseKind: new const ROW_CHANGING_VERBS = ['UPDATE','DELETE'], used by changesRows. The docblock states that INSERT/REPLACE are exempt from data_reason (see insertsRows).
- Tests go in tools/pm-command/pm_command_test.php and tools/approval-matrix-tests/matrix.php. Those files were not provided, so I draft no changes to them; the apply session adds the cases the brief lists.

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
<<<<<<< OLD
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. Its plan and whole chain may go ahead (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
        $now = GaugeTasks::task($pdo, $id);
        return 'Approved: task #' . $id . ' is at ' . ucfirst((string) ($now['stage'] ?? 'planning')) . (($now['stage'] ?? '') === 'planning' && trim((string) ($now['hold'] ?? '')) !== '' ? ' (still held: ' . $now['hold'] . ')' : '') . '.';
    }
=======
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. This approval covers only the plan and chain named here, never a Tier 5 ruling or a later new setting (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
        $now = GaugeTasks::task($pdo, $id);
        return 'Approved: task #' . $id . ' is at ' . ucfirst((string) ($now['stage'] ?? 'planning')) . (($now['stage'] ?? '') === 'planning' && trim((string) ($now['hold'] ?? '')) !== '' ? ' (still held: ' . $now['hold'] . ')' : '') . '.';
    }

    /** Undo an approval while the ticket is still at Planning and not yet acted on. Refused at Tier 5 (the Founder's answer stands). */
    public static function unapprove(PDO $pdo, int $id, string $who): string
    {
        self::ensure($pdo); self::need('GaugeTasks');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes the approval?');
        $tier = self::tierOf($pdo, $r);
        if ($tier >= 5) throw new RuntimeException('Tier 5: the Founder\'s answer to its Decision Brief stands; it is not undone here.');
        if ((string) ($r['stage'] ?? '') !== 'planning') throw new RuntimeException('It is past Planning: an approval is undone only until Building.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('There is no approval on this task to undo.');
        if (!empty($a['acted_at'])) throw new RuntimeException('The Project Manager has already acted on this approval.');
        $pdo->prepare("UPDATE pm_approvals SET approved_at = NULL, approved_by = '' WHERE task_id = ? AND acted_at IS NULL")->execute([$id]);
        self::need('QueueDispatch');
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approval undone by ' . $who . '.', 'approver');
        self::onEvent($pdo, $id, 'its approval undone');
        return 'Approval undone: task #' . $id . ' waits at Planning for a new approval.';
    }
>>>>>>> NEW

=== app/lib/ReleaseKind.php ===
<<<<<<< OLD
    public const KINDS = ['faq' => 'the FAQ',
=======
    /** The verbs that change or remove existing rows: the ones release.json gives a "data_reason" for. INSERT and REPLACE are exempt from data_reason (see insertsRows). */
    public const ROW_CHANGING_VERBS = ['UPDATE', 'DELETE'];
    public const KINDS = ['faq' => 'the FAQ',
>>>>>>> NEW
<<<<<<< OLD
array_intersect(['UPDATE', 'DELETE'], self::writes((string) $new))
=======
array_intersect(self::ROW_CHANGING_VERBS, self::writes((string) $new))
>>>>>>> NEW

=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a;
=======
'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket (approve is undoable until Building; R3a never extends a Tier 5 ruling)', 'R3a;
>>>>>>> NEW

QUESTIONS:
- The ReleaseKind KINDS OLD block shows only the start of that line; the apply session should confirm it matches the file exactly once.
- The two test files were not provided, so no test changes are drafted; the apply session must add them for "Each condition is in code with a test".
