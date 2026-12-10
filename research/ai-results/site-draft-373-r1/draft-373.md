PLAN:
- PmCommand::approve(): keep the Tier 5 refusal; its record line now says the approval covers only the plan and chain it names, never a Tier 5 ruling or a later new setting (R3a).
- PmCommand::unapprove(pdo,id,who): new, beside approve(). It refuses at Tier 5, once the ticket is past Planning, or once acted_at is set. Otherwise it sets approved_at NULL and approved_by '' on its pm_approvals row, records 'Approval undone by <who>' as an 'answer', then calls onEvent. approvalNext already reads a row with approved_at NULL and asked_at set as wait/chase/ask.
- PmCommand::approved(): a parent's approval never satisfies a Tier 5 ticket. The check is its own row only, and at Tier 5 steer() sets approved_at from the Founder's answered Decision Brief. approved() gets a $child flag so the parent chain is skipped when tierOf>=5.
- ApprovalMatrix ticket.plan: the note states the approve is undoable until Building and that R3a never extends a Tier 5 ruling. It adds no no_undo flag. The note goes in the 'record' column ('Ticket'), the only free-text column that is neither checks nor source. undoable() already returns true for this row.
- ReleaseKind: add const ROW_CHANGING_VERBS = ['UPDATE','DELETE']. changesRows() uses it, and its docblock states that INSERT/REPLACE are exempt (see insertsRows). Behaviour is unchanged.
- Tests (tools/pm-command/pm_command_test.php, tools/approval-matrix-tests/matrix.php, a ReleaseKind case) are added by the apply session. I cannot see those files, so no CHANGES are given for them (see QUESTIONS).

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
        // R3a never extends a Tier 5 ruling: at Tier 5 only the ticket's own Founder-answered Decision Brief row approves it
        if ($r && self::tierOf($pdo, $r) >= 5) return false;
        return $r && !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
>>>>>>> NEW
<<<<<<< OLD
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. Its plan and whole chain may go ahead (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
        $now = GaugeTasks::task($pdo, $id);
        return 'Approved: task #' . $id . ' is at ' . ucfirst((string) ($now['stage'] ?? 'planning')) . (($now['stage'] ?? '') === 'planning' && trim((string) ($now['hold'] ?? '')) !== '' ? ' (still held: ' . $now['hold'] . ')' : '') . '.';
    }
=======
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. It covers only the plan and chain it names, never a Tier 5 ruling or a later new setting (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
        $now = GaugeTasks::task($pdo, $id);
        return 'Approved: task #' . $id . ' is at ' . ucfirst((string) ($now['stage'] ?? 'planning')) . (($now['stage'] ?? '') === 'planning' && trim((string) ($now['hold'] ?? '')) !== '' ? ' (still held: ' . $now['hold'] . ')' : '') . '.';
    }

    /** Undo an approval (Tier 3-4) while the ticket is still at Planning and the PM has not acted on it. Tier 5 is the Founder's answer, never undone here. */
    public static function unapprove(PDO $pdo, int $id, string $who): string
    {
        self::ensure($pdo); self::need('GaugeTasks');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who undoes it?');
        if (self::tierOf($pdo, $r) >= 5) throw new RuntimeException('Tier 5: the Founder\'s answer to its Decision Brief is not undone here.');
        if ((string) ($r['stage'] ?? '') !== 'planning') throw new RuntimeException('It is past Planning: the approval can no longer be undone.');
        $a = self::approval($pdo, $id);
        if (!$a || empty($a['approved_at'])) throw new RuntimeException('There is no approval on this task to undo.');
        if (!empty($a['acted_at'])) throw new RuntimeException('The Project Manager has already acted on the approval: it can no longer be undone.');
        $pdo->prepare("UPDATE pm_approvals SET approved_at = NULL, approved_by = '' WHERE task_id = ?")->execute([$id]);
        self::need('QueueDispatch');
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approval undone by ' . $who . '.', 'approver');
        self::onEvent($pdo, $id, 'its approval undone');
        return 'Approval undone: task #' . $id . ' is back to waiting for approval at Planning.';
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
        return false;
    }
=======
    /** The verbs that need a release.json "data_reason": only these change or remove existing rows. */
    public const DATA_REASON_VERBS = ['UPDATE', 'DELETE'];

    /**
     * Does a release's migration change or remove rows (UPDATE or DELETE: the ones release.json gives a "data_reason" for)?
     * data_reason exemption: only UPDATE and DELETE need a data_reason; INSERT and REPLACE (see insertsRows) are exempt, since
     * adding rows touches nothing that was there. Only UPDATE/DELETE wait for the Founder as data (Jason's ruling 1, 2026-11-28);
     * adding rows goes live on its checks.
     */
    public static function changesRows(array $files): bool
    {
        foreach ($files as $p => [$new]) if (str_starts_with($p, 'app/migrations/') && array_intersect(self::DATA_REASON_VERBS, self::writes((string) $new))) return true;
        return false;
    }
>>>>>>> NEW

=== app/lib/ApprovalMatrix.php ===
<<<<<<< OLD
['ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a; 0180\'s notes
=======
['ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket. The approve is undoable until Building (PmCommand::unapprove; no no_undo flag); R3a never extends a Tier 5 ruling', 'R3a; 0180\'s notes
>>>>>>> NEW

QUESTIONS:
- The three test files (tools/pm-command/pm_command_test.php, tools/approval-matrix-tests/matrix.php, and the file holding the ReleaseKind cases) were not provided, so I gave no OLD/NEW blocks for them. The apply session must add the listed cases there.
- ApprovalMatrix has no separate "note" field. I put the note text in the row's 'record' column, which is the free-text slot. If a dedicated note field is wanted, that is a structural change to ROWS that needs your decision.
- In approved(), tierOf() reads $r['tier'] or falls back to text analysis. If a Tier 5 ticket has no explicit tier set and its text maps lower, the parent chain still applies. Confirm tiers are set explicitly on such tickets.
