PLAN:
- Cause (from the ticket's brief): apply calls on #678, #86 and #691 stopped at the 40-turn cap (TaskCall::KINDS 'apply' [40,45,7.50]) at about $2 of $7.50 and wrote no RESULT line, so FlowGuard counted them as failures (guard_kind_fails 3). The turn cap binds, not the dollars.
- Thresholds.php: add `task_apply_turns` (number, default 80, range 40-200, unit turns) beside `guard_kind_fails`. The limit is a Thresholds setting, never a bare number in code (decisions/0171).
- TaskCall.php: raise the KINDS apply default to 80 (minutes and dollars unchanged). Read apply turns through Thresholds::get in the two places that destructure KINDS: start() (the "Called a task session" record, the dispatch) and send() (the payload's max_turns). briefFrom() prints the brief's limits line and already receives the ticket, but has no PDO.
- Assumes: Thresholds::get($pdo, 'task_apply_turns') returns an int, and falls back to the default when nothing is stored (it does, per its code).
- Assumes: briefFrom() is called from tests and elsewhere with its current signature, so it is not given a PDO; instead start() passes the turns in through the ticket array key `apply_turns`, which briefFrom() reads when present, else uses KINDS. send() has no PDO either, so start() passes the turns through a new optional last parameter `$turnsOverride`.
- Assumes: the apply session adds the PHP test under tools/ (limit from Thresholds, a max-turns outcome unchanged); none is written here.
- Not in scope: pm-task.yml (already caps max_turns at 200 in outcome.py), and a collect-side check that a brief-built apply fits its turns.

FILES:
app/lib/Thresholds.php @ 6e447ec6e3a6e52f
app/lib/TaskCall.php @ 6f829c74dfd98a2b

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        // the before-and-after check's sign-ins on staging (#284, 2026-12-10: one dropped connection failed a test account's whole
=======
        'task_apply_turns' => ['Task call: turns an apply call may take', 'number', 80, 40, 200, 5, 'turns', 'TaskCall::start and send (#1260): the turn cap of an apply call. Calls on #678, #86 and #691 ran out of the old 40 turns at about $2 of $7.50 and were counted as failures (guard_kind_fails). Minutes and dollars are unchanged; the cap pm-task.yml/outcome.py puts on max_turns is 200. Suggested default; Tier 4 to confirm.'],
        // the before-and-after check's sign-ins on staging (#284, 2026-12-10: one dropped connection failed a test account's whole
>>>>>>> NEW

=== app/lib/TaskCall.php ===
<<<<<<< OLD
        'apply' => [40, 45, 7.50, 'Apply the fetched batch answer onto the live mirror, run its tests, and send it with send.py'],
=======
        'apply' => [80, 45, 7.50, 'Apply the fetched batch answer onto the live mirror, run its tests, and send it with send.py'],   // turns: #1260; the live value is Thresholds task_apply_turns (turnsFor)
>>>>>>> NEW
<<<<<<< OLD
    /** Ask GitHub for the run (the seam tests replace). */
    public static function send(int $id, string $kind, string $call, string $as, string $brief, array $mx = [], bool $critical = false): string
    {
        [$turns, $mins, $usd] = self::KINDS[$kind];
=======
    /** The turns a call kind may take: an apply's is the Thresholds setting task_apply_turns (#1260), the rest are KINDS'. */
    public static function turnsFor(PDO $pdo, string $kind): int
    {
        if ($kind === 'apply') { try { require_once __DIR__ . '/Thresholds.php'; return max(1, (int) Thresholds::get($pdo, 'task_apply_turns')); } catch (Throwable $x) {} }
        return (int) self::KINDS[$kind][0];
    }

    /** Ask GitHub for the run (the seam tests replace). */
    public static function send(int $id, string $kind, string $call, string $as, string $brief, array $mx = [], bool $critical = false, int $turnsOverride = 0): string
    {
        [$turns, $mins, $usd] = self::KINDS[$kind];
        if ($turnsOverride > 0) $turns = $turnsOverride;
>>>>>>> NEW
<<<<<<< OLD
        $brief = self::briefFrom($t, $kind, $s['answer'], self::scopeOf($text), $call, $as, $ask, in_array($kind, self::ASK_KINDS, true) ? self::answersText($pdo, $id) : '');
        $mx = []; try { $mx = UsageMeter::modelFor($pdo, $kind); } catch (Throwable $x) {}
        $w = self::send($id, $kind, $call, $as, $brief, $mx, $crit);
=======
        $turnsNow = self::turnsFor($pdo, $kind); $t['apply_turns'] = $turnsNow;
        $brief = self::briefFrom($t, $kind, $s['answer'], self::scopeOf($text), $call, $as, $ask, in_array($kind, self::ASK_KINDS, true) ? self::answersText($pdo, $id) : '');
        $mx = []; try { $mx = UsageMeter::modelFor($pdo, $kind); } catch (Throwable $x) {}
        $w = self::send($id, $kind, $call, $as, $brief, $mx, $crit, $turnsNow);
>>>>>>> NEW
<<<<<<< OLD
        [$turns, $mins, $usd] = self::KINDS[$kind];
        QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task'
=======
        [, $mins, $usd] = self::KINDS[$kind]; $turns = $turnsNow;
        QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task'
>>>>>>> NEW
<<<<<<< OLD
        [$turns, $mins, $usd, $does] = self::KINDS[$kind]; $id = (int) $t['id'];
=======
        [$turns, $mins, $usd, $does] = self::KINDS[$kind]; $id = (int) $t['id'];
        if (!empty($t['apply_turns']) && $kind === 'apply') $turns = (int) $t['apply_turns'];   // #1260: Thresholds task_apply_turns
>>>>>>> NEW
