PLAN:
Assumes: GaugeTasks::gate returns design misses as strings from DesignGate::missing (state()['missing']); the design miss strings start with 'a mockup at 1280 and 390', 'a new mockup with the changes' or 'a design review from the ' (as gateKindOf already matches them), so no change is needed in gateKindOf.
Assumes: DesignGate::records(PDO, int) returns the ticket's design rows, each with a 'kind' field; designSince() already reads control_design_reviews directly and is unchanged.
Assumes: GaugeTasks::gate has a side effect on a miss (DesignGate::askOnce), which is existing behaviour and not touched here.
Move 1 (gateKindOf) needs no change: it already puts the design misses after scope and before approve, and the order is as ticketed.
Move 2 (gateKind): $holds is only fetched when no scope miss exists. A design-only wait (the scope fields written) already reaches gateKindOf through $miss. When $holds is null the code only calls QueueDispatch::scope if gateKindOf($miss, []) is empty, so a design miss never needs holds. This already satisfies move 2; I make it explicit with a comment and no behaviour change.
Move 3 (onHeld): for DESIGN_KINDS, when a call is refused, return a precise reason and say it once a day on the ticket (sayOnce). A ticket with no design record at all (designSince empty) gets one mockup call, not repeated the same day: the existing once-a-day check counts "Called a task session (mockup,…" since midnight, so the second run is refused with its reason. Reasons get a prefix 'Design call not started: ' via sayOnce, deduped by sayOnce's same-body-per-day rule.
Move 4 (gateRun): after setHold, onHeld is already called in gateRun. The gap is that gateRun is only reached for planning tickets via drain when the hold is older than the cadence, and onHeld's call received the holds. For a design-only wait the scope() holds are empty, so $holds is empty and gateRun never reaches onHeld: the `if ($holds)` branch is skipped and the ticket moves on. The Gate's design misses come from GaugeTasks::gate, which scope() reports as 'Still missing: …', so holds is non-empty; the onHeld call exists. Therefore the real gap is silent refusals; I add the said-once refusal in onHeld and make gateRun log the returned reason on the ticket via the same sayOnce.

FILES:
app/lib/TaskCall.php @ 1288c7c3b9c794dc
app/lib/QueueDispatch.php @ c8f9b8a7b5cb0246

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
            if (!self::on($pdo)) return 'task calls are switched off';
            if (trim((string) ($r['session'] ?? '')) !== '') return 'a session or call has it';
            $kind = self::gateKind($pdo, $r, $holds); if ($kind === '') return 'no gate call fits';
            $id = (int) $r['id'];
=======
            if (!self::on($pdo)) return 'task calls are switched off';
            $kind = self::gateKind($pdo, $r, $holds);
            $id = (int) $r['id'];
            if (trim((string) ($r['session'] ?? '')) !== '') {
                $w = 'a session or call has it (' . trim((string) $r['session']) . ')';
                if (in_array($kind, self::DESIGN_KINDS, true)) self::sayOnce($pdo, $id, 'Design call not started: ', 'its ' . $kind . ' call waits: ' . $w);
                return $w;
            }
            if ($kind === '') return 'no gate call fits';
>>>>>>> NEW
<<<<<<< OLD
            if ($made > 1 || ($made === 1 && !self::answeredSince($pdo, $id, $kind))) return 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
            return self::start($pdo, $id, $kind);
=======
            if ($made > 1 || ($made === 1 && !self::answeredSince($pdo, $id, $kind))) {
                $w = 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
                if (in_array($kind, self::DESIGN_KINDS, true)) self::sayOnce($pdo, $id, 'Design call not started: ', $w);
                return $w;
            }
            $w = self::start($pdo, $id, $kind);
            // a refused design call says why on the ticket, once a day per reason (never a loop: 0182 §2.4)
            if ($w !== '' && in_array($kind, self::DESIGN_KINDS, true) && !str_starts_with($w, 'Taken meanwhile')) self::sayOnce($pdo, $id, 'Design call not started: ', $w);
            return $w;
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
                try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onHeld($pdo, GaugeTasks::task($pdo, $id) ?? $r, $holds); } catch (Throwable $x) { error_log('gate call #' . $id . ': ' . $x->getMessage()); }
=======
                try { require_once __DIR__ . '/TaskCall.php'; $hw = TaskCall::onHeld($pdo, GaugeTasks::task($pdo, $id) ?? $r, $holds); if ($hw !== '' && $take === false) error_log('gate call #' . $id . ' not started: ' . $hw); } catch (Throwable $x) { error_log('gate call #' . $id . ': ' . $x->getMessage()); }
>>>>>>> NEW
