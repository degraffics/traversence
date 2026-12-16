PLAN:
- Cause (from the ticket's brief): #2030's Confirm held while the clean move waited on the CEO's word. That wait counted as Moving time, so the stage clock passed the 6.3 min norm with no Delayed or Escalated condition open.
- Change: add `FlowMeasures::holdOf`. It returns the text of an open held-gate or awaiting-ruling condition for a ticket, or '' if none. `FlowMeasures::board` calls it. When a hold exists and the stage would otherwise be over, `over` is '' and the hold text shows as the ticket's `why`. A Confirm that is actually running stays watched.
- Check recorded (0183 §8): when `watch` trips a stage while a hold is open, the trip text names the hold. A hold that rules out a trip also means no trip is written, so in practice this path only fires if the hold appears between the board read and the trip; the note is cheap and keeps the record honest.
- Assumes: the 'Escalated: a held gate' trigger of 0183 §7 is recorded in the condition ledger `control_ticket_conditions` as an open row (end_at IS NULL) whose `why` text contains 'held gate' or 'awaiting ruling'. This is the only open-row shape I can see; nothing in the given files writes it.
- Assumes: `FlowMeasures::conditions` still reports 'moving' for such a ticket, since nothing opens that row by code. The follow-up ticket covers having the CEO's wait open the held-gate condition by code.
- Not done: the test file `tools/guard-tests/test_flow_hold_not_slow.php` is written by the apply session. No Thresholds change is needed, because no new limit is added.
- Per-call cost: `holdOf` reads one LEDGER row per ticket on the board, wrapped in try/catch so it can't break the watch.

FILES:
app/lib/FlowMeasures.php @ b13c58db0024f982

CHANGES:
=== app/lib/FlowMeasures.php ===
<<<<<<< OLD
            $over = $c['cond'] === 'moving' && $e['min'] !== null && $m > $e['min'] ? 'stage' : ($ce !== null && $cm > $ce ? 'condition' : '');
=======
            $over = $c['cond'] === 'moving' && $e['min'] !== null && $m > $e['min'] ? 'stage' : ($ce !== null && $cm > $ce ? 'condition' : '');
            if ($over === 'stage') {   // a ticket held at a gate (waiting on a ruling) is not slow: show the hold, never trip (0183 §7)
                $hold = self::holdOf($pdo, $i);
                if ($hold !== '') { $over = ''; $c['why'] = $hold; }
            }
>>>>>>> NEW
=== app/lib/FlowMeasures.php ===
<<<<<<< OLD
    private static function open(PDO $pdo): array
=======
    /** The open held-gate / awaiting-ruling condition of a ticket from the ledger (0183 §7's 'Escalated: a held gate'), or ''. Never throws. */
    public static function holdOf(PDO $pdo, int $id): string
    {
        try {
            $st = $pdo->prepare('SELECT why FROM ' . self::LEDGER . ' WHERE task_id = ? AND end_at IS NULL ORDER BY id DESC');
            $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $w) {
                if (stripos((string) $w, 'held gate') !== false || stripos((string) $w, 'awaiting ruling') !== false) return (string) $w;
            }
        } catch (Throwable $x) {}
        return '';
    }

    private static function open(PDO $pdo): array
>>>>>>> NEW
=== app/lib/FlowMeasures.php ===
<<<<<<< OLD
                $p = self::PRIOS[$b['prio']];
                $why = $b['over'] === 'stage'
=======
                $p = self::PRIOS[$b['prio']];
                $hold = self::holdOf($pdo, (int) $b['id']);
                $why = $b['over'] === 'stage'
>>>>>>> NEW
=== app/lib/FlowMeasures.php ===
<<<<<<< OLD
                FlowGuard::trip($pdo, $k, $b['id'], '', $why, FlowGuard::LANE_FLOW,
=======
                if ($hold !== '') $why .= ' [open hold: ' . $hold . ']';
                FlowGuard::trip($pdo, $k, $b['id'], '', $why, FlowGuard::LANE_FLOW,
>>>>>>> NEW

QUESTIONS:
- The edit sits where the board is read for a ticket that is slow only in the Moving stage. I can't see where the held-gate condition is stored, so I assumed ledger rows with 'held gate' or 'awaiting ruling' in `why`. If it lives elsewhere (e.g. site_release_settings), what key shape does it use?
