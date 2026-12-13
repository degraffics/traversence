PLAN:
- Why six tickets sit silent: gateRun only calls TaskCall::onHeld when scope() returns holds, and a ticket whose gate misses only a mockup may reach onHeld with holds that gateKind cannot use. Also onHeld returns its refusals as plain strings the drain never logs.
- Assumes: GaugeTasks::gate returns design misses worded as DesignGate::missing gives them: "a mockup at 1280 and 390…", "a new mockup with the changes…", "a design review from the …". gateKindOf already matches those prefixes, so step 1 changes nothing in meaning and I leave it untouched.
- Assumes: DesignGate::records and designSince behave as they do in TaskCall today.
- Step 2 (TaskCall::gateKind): when $holds is passed as an empty array and the gate lists design misses (the case gateRun creates), gateKindOf already returns mockup/design-review, since the design check precedes the holds check. So the real defect is the null path: it only computes holds when no scope miss exists, which is fine. The change is to skip the QueueDispatch::scope call whenever the gate lists a design miss, so a design-only wait is a gate event without needing holds.
- Step 3 (TaskCall::onHeld): log each design-call refusal through sayOnce, so the drain leaves a reason on the ticket. A ticket with no design record (designSince empty) gets the mockup call once: the existing once-a-day count already prevents a loop.
- Step 4 (QueueDispatch::gateRun): after setHold, onHeld is already called there. For a ticket whose hold was written earlier, the drain re-checks held tickets hourly, and gateRun reaches onHeld each time. The gap is that onHeld's design refusals were silent, which step 3 fixes. I add nothing further there.
- Tests are written by the apply session: tools/queue-tests/design-calls-backfill.php as in the ticket.

FILES:
app/lib/TaskCall.php @ 1288c7c3b9c794dc

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($holds === null) { $holds = []; if (self::gateKindOf($miss, []) === '') { try {
=======
        // a design-only wait is a gate event without QueueDispatch::scope's holds (#904)
        if ($holds === null) { $holds = []; if (self::gateKindOf($miss, []) === '') { try {
>>>>>>> NEW
<<<<<<< OLD
            if (in_array($kind, self::DESIGN_KINDS, true)) { if (($w = self::roundsLeft($pdo, $r, $kind)) !== '') return $w; $d = self::designSince($pdo, $id); if ($d >= $since) { $since = $d; $op = '>'; } }
=======
            if (in_array($kind, self::DESIGN_KINDS, true)) { if (($w = self::roundsLeft($pdo, $r, $kind)) !== '') return $w; $d = self::designSince($pdo, $id); if ($d !== '' && $d >= $since) { $since = $d; $op = '>'; } }   // no design record at all: the mockup call starts once today (#904)
>>>>>>> NEW
<<<<<<< OLD
            if ($made > 1 || ($made === 1 && !self::answeredSince($pdo, $id, $kind))) return 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
            return self::start($pdo, $id, $kind);
=======
            if ($made > 1 || ($made === 1 && !self::answeredSince($pdo, $id, $kind))) return 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
            $w = self::start($pdo, $id, $kind);
            if ($w !== '' && in_array($kind, self::DESIGN_KINDS, true) && !str_starts_with($w, 'Taken meanwhile')) self::sayOnce($pdo, $id, 'Design call not started: ', $w);   // a refusal is said on the ticket (#904)
            return $w;
>>>>>>> NEW
