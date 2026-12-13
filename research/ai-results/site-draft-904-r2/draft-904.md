PLAN:
Assumes: DesignGate::askOnce is called inside GaugeTasks::gate, which TaskCall::gateKind already calls, so the gate fires on its own; nothing here depends on its internals.
Assumes: DesignGate::records returns rows with 'kind' ('mockup', 'review', 'asked', …) and DesignGate::missing returns the words gateKindOf already matches ('a mockup at 1280 and 390…', 'a design review from the …').
Assumes: GaugeTasks::gate returns a list of strings; design misses are among them when a page-changing Planning ticket lacks a mockup or review.
Assumes: QueueDispatch::scope returns a list of hold strings, as gateRun already uses it.
Reading of the gap: gateRun calls onHeld only on the `$holds` branch. A ticket held only on its design wait has $holds non-empty (scope() adds "Still missing: a mockup…"), so onHeld is called. But gateKind then called gateKindOf($miss, $holds), which works. The silent refusals are the gap: onHeld returns 'a session or call has it' / 'no gate call fits' / 'its X call for today was made' without leaving a reason on the ticket.
Changes:
1. gateKindOf: unchanged in meaning; a design-only miss already matches. No edit needed.
2. gateKind: when $holds is null, skip the QueueDispatch::scope read whenever the gate lists any miss (not only scope ones), so a design-only wait resolves without scope holds.
3. onHeld: for design kinds, leave a precise reason on the ticket (TaskCall::sayOnce, once a day per reason) when a call is refused. For a ticket with no design record at all (designSince empty), the existing once-a-day check already limits it to one mockup call; the second run the same day starts none (made ≥ 1, not answered).
4. gateRun: no code change needed. It already calls onHeld right after setHold, which covers tickets held before #515. The drain re-reads held Planning tickets hourly, so already-held tickets are reached. Its return value is dropped; the reason is logged by onHeld itself via sayOnce.
FILES:
app/lib/TaskCall.php @ 1288c7c3b9c794dc
CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($holds === null) { $holds = []; if (self::gateKindOf($miss, []) === '') { try {
=======
        if ($holds === null) { $holds = []; if (self::gateKindOf($miss, []) === '' && !array_filter($miss, fn ($m) => str_starts_with((string) $m, 'a mockup at 1280') || str_starts_with((string) $m, 'a new mockup with the changes') || str_starts_with((string) $m, 'a design review from the '))) { try {
>>>>>>> NEW
<<<<<<< OLD
            if (trim((string) ($r['session'] ?? '')) !== '') return 'a session or call has it';
            $kind = self::gateKind($pdo, $r, $holds); if ($kind === '') return 'no gate call fits';
            $id = (int) $r['id'];
=======
            $kind = self::gateKind($pdo, $r, $holds);
            if (trim((string) ($r['session'] ?? '')) !== '') {
                $w = 'a session or call has it (' . trim((string) $r['session']) . ')';
                if (in_array($kind, self::DESIGN_KINDS, true)) self::sayOnce($pdo, (int) $r['id'], 'Design ' . $kind . ' call not started: ', $w);
                return $w;
            }
            if ($kind === '') return 'no gate call fits';
            $id = (int) $r['id'];
>>>>>>> NEW
<<<<<<< OLD
            if ($made > 1 || ($made === 1 && !self::answeredSince($pdo, $id, $kind))) return 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
            return self::start($pdo, $id, $kind);
=======
            if ($made > 1 || ($made === 1 && !self::answeredSince($pdo, $id, $kind))) return 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
            $w = self::start($pdo, $id, $kind);
            if ($w !== '' && in_array($kind, self::DESIGN_KINDS, true) && !str_starts_with($w, 'Taken meanwhile')) self::sayOnce($pdo, $id, 'Design ' . $kind . ' call not started: ', $w);
            return $w;
>>>>>>> NEW
<<<<<<< OLD
            if (in_array($kind, self::DESIGN_KINDS, true)) { if (($w = self::roundsLeft($pdo, $r, $kind)) !== '') return $w; $d = self::designSince($pdo, $id);
=======
            if (in_array($kind, self::DESIGN_KINDS, true)) { if (($w = self::roundsLeft($pdo, $r, $kind)) !== '') { self::sayOnce($pdo, $id, 'Design ' . $kind . ' call not started: ', $w); return $w; } $d = self::designSince($pdo, $id);
>>>>>>> NEW
