PLAN:
- A design-review call that recorded its review(s) but ended `RESULT: fail` (verdict "changes") is treated as done in TaskCall::outcome, so no incident and no help request are raised.
- The next design round starts through the existing done path: `QueueDispatch::dispatch` for design-review (already in the done branch), after which `gateKindOf` returns 'mockup' because DesignGate lists "a new mockup with the changes…".
- TaskCall::briefFrom: for kind design-review, one added line says a recorded "changes" verdict is a done call, ending `RESULT: pass — <role>: changes asked`. Failure is only for when no review could be recorded.
- TaskCall::gateUnmet: logic unchanged. It already returns '' while no "a design review from the" line is missing, and a "changes" review shows as a new-mockup line. Comment added to say so.
- TaskCall::outcome: before the failure path, when kind is design-review, status is failed and gateUnmet is '' and this session recorded a review (DesignGate::records, who = session), the status becomes done. No change to the failure counting.
- Assumes: DesignGate::records rows have keys 'kind', 'who' and 'verdict'. The existing code already reads 'kind' and 'who' (gateUnmet) and 'verdict' (state), and 'who' is the session name.
- Assumes: the check `$x['kind'] === 'review' && $x['verdict'] === 'changes'` identifies a changes review recorded by this call.
- Assumes: a "pass" review recorded by a call that then says fail is not my concern. Only a recorded "changes" review (by this session) converts, so a call with no review, or only passes and a fail, still fails.

FILES:
app/lib/TaskCall.php @ 7cd99a7284bcc627

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($status === 'done' && in_array($kind, self::GATE_KINDS, true) && ($miss = self::gateUnmet($pdo, $id, $kind, $session)) !== '') { $status = 'failed'; $detail = trim($miss . ($detail !== '' ? ' · ' . $detail : '')); }
=======
        // help plan G31 (#1030): a design review whose verdict is "changes" is a done call: the review is recorded and DesignGate sends the next round
        if ($status === 'failed' && $kind === 'design-review' && self::gateUnmet($pdo, $id, $kind, $session) === '') {
            require_once __DIR__ . '/DesignGate.php';
            foreach (DesignGate::records($pdo, $id) as $dr) if ($dr['kind'] === 'review' && (string) $dr['who'] === $session && (string) $dr['verdict'] === 'changes') { $status = 'done'; break; }
        }
        if ($status === 'done' && in_array($kind, self::GATE_KINDS, true) && ($miss = self::gateUnmet($pdo, $id, $kind, $session)) !== '') { $status = 'failed'; $detail = trim($miss . ($detail !== '' ? ' · ' . $detail : '')); }
>>>>>>> NEW
<<<<<<< OLD
            $left = array_values(array_filter(DesignGate::state($pdo, $t)['missing'], fn ($m) => str_starts_with($m, 'a design review from the ')));
=======
            // a recorded "changes" review satisfies a due review: DesignGate lists it as "a new mockup with the changes", not "a design review from the" (help plan G31)
            $left = array_values(array_filter(DesignGate::state($pdo, $t)['missing'], fn ($m) => str_starts_with($m, 'a design review from the ')));
>>>>>>> NEW
<<<<<<< OLD
        $L[] = '- Release: ' . ['apply' =>
=======
        if ($kind === 'design-review') $L[] = '- A "changes" verdict you recorded is a done call, not a failure: end RESULT: pass — <role>: changes asked. End RESULT: fail only when no review could be recorded (help plan G31).';
        $L[] = '- Release: ' . ['apply' =>
>>>>>>> NEW
