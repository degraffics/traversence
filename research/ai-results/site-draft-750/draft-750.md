PLAN:
Add goal measure and due date to the queue, a goalGaps reader, the area:goals gauge, and goal/decision lines on the Work queue page.
- Migration: control_gauge_tasks.due_on DATE NULL and goal_measure VARCHAR(400) NULL, each guarded via information_schema, safe twice (R11, R34: no IF NOT EXISTS in ALTER, no DELIMITER).
- GaugeTasks::edit: accepts goal_measure (400 chars, History kept) beside due_on, in the same field loop. due_on is already handled there.
- GaugeTasks::goalGaps($pdo): returns ['tickets' => open tickets (not in area:goals) with no parent goal or no decision (adrs rows incl. 'none'), 'goals' => open area:goals parents missing owner/measure/due/decision, 'n' => total]. Reads only. Returns n=0 with a 'note' when the new columns are absent, so the page never fails before the migration.
- ControlGauges::queueGauge: adds 'goals' => GaugeTasks::goalGaps; the area:goals gauge passes when n = 0. It does not touch the Work queue's own stage math (the gauge's score and stage are unchanged).
- control-console.php: tv_cb_wq_sections reads goalGaps once and passes it into tv_cb_wq_trow, which appends goal and decision lines to the sub-line: a goal parent shows Owner, Measure, Due, Decision; an open ticket shows Goal: <parent> and Decision: <adrs> or "No decision applies" (or the missing words).
Assumes: control_gauge_tasks.parent_id points at the goal parent (GaugeTasks::add stores parent_id); goal parents are rows with gauge = 'area:goals' (the existing code looks them up that way, by item). Assumes the area:goals gauge has no other reader of queueGauge's return, so the added 'goals' key is safe.
Assumes: GaugeTasks::adrs rows with adr='none' count as a decision (noDecision stores them that way).
Not done here: seeding owners/measures/dates on existing goal parents (data work via queue.py). Tests are written by the applying session.

FILES:
app/migrations/2026-12-11_goal_fields.sql @ new
app/lib/GaugeTasks.php @ 4cf8da2bdbf3a520
app/lib/ControlGauges.php @ dd431d468f553be3
app/admin/control-console.php @ a809fafd0ff64f16

CHANGES:
=== app/migrations/2026-12-11_goal_fields.sql ===
<<<<<<< OLD
=======
-- Goal fields on the Work queue (ticket #750): a due date and a measure per ticket. Safe to run twice (R11).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'due_on');
SET @s := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'goal_measure');
SET @s := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN goal_measure VARCHAR(400) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
>>>>>>> NEW

=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
            'goal' => [2000, 'goal'], 'in_scope' => [4000, 'in scope'], 'out_scope' => [4000, 'out of scope'], 'done_when' => [2000, 'done when'], 'due_on' => [10, 'due']] as $k => [$max, $word]) {
            if (!array_key_exists($k, $in)) continue;
=======
            'goal' => [2000, 'goal'], 'in_scope' => [4000, 'in scope'], 'out_scope' => [4000, 'out of scope'], 'done_when' => [2000, 'done when'], 'due_on' => [10, 'due'], 'goal_measure' => [400, 'measure']] as $k => [$max, $word]) {
            if (!array_key_exists($k, $in)) continue;
            if ($k === 'goal_measure' && !array_key_exists('goal_measure', $r)) throw new RuntimeException('Measures aren\'t on the queue yet: they come with its update.');
>>>>>>> NEW
<<<<<<< OLD
    /**
     * Hand a ticket off to another lane (decisions/0180 §7 "Sequential hand-offs: cross-lane work moves one lane at a time,
=======
    /**
     * Goal gaps (ticket #750): open tickets with no parent goal or no decision (an attached decision or "No decision applies"),
     * and open goal parents missing owner, measure, due date or decision. ['tickets' => [id => [missing words]], 'goals' => [...], 'n' => count].
     */
    public static function goalGaps(PDO $pdo): array
    {
        self::ensure($pdo);
        $out = ['tickets' => [], 'goals' => [], 'n' => 0];
        try {
            $dec = array_flip(array_map('intval', $pdo->query('SELECT DISTINCT task_id FROM control_gauge_task_adrs WHERE removed_at IS NULL')->fetchAll(PDO::FETCH_COLUMN)));
            $rows = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL AND retired_at IS NULL")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return $out + ['note' => 'not readable yet']; }
        $goals = []; foreach ($rows as $r) if ((string) $r['gauge'] === 'area:goals') $goals[(int) $r['id']] = true;
        foreach ($rows as $r) {
            $id = (int) $r['id']; $m = [];
            if ((string) $r['gauge'] === 'area:goals') {
                if (trim((string) $r['owner']) === '') $m[] = 'owner';
                if (trim((string) ($r['goal_measure'] ?? '')) === '') $m[] = 'measure';
                if (empty($r['due_on'])) $m[] = 'due date';
                if (!isset($dec[$id])) $m[] = 'decision';
                if ($m) $out['goals'][$id] = $m;
            } else {
                if (empty($r['parent_id']) || !isset($goals[(int) $r['parent_id']])) $m[] = 'goal';
                if (!isset($dec[$id])) $m[] = 'decision';
                if ($m) $out['tickets'][$id] = $m;
            }
        }
        $out['n'] = count($out['tickets']) + count($out['goals']);
        return $out;
    }

    /**
     * Hand a ticket off to another lane (decisions/0180 §7 "Sequential hand-offs: cross-lane work moves one lane at a time,
>>>>>>> NEW

=== app/lib/ControlGauges.php ===
<<<<<<< OLD
        $q = GaugeTasks::queue($pdo, $pk); $c = GaugeTasks::counts($q);
=======
        $q = GaugeTasks::queue($pdo, $pk); $c = GaugeTasks::counts($q);
        $goals = GaugeTasks::goalGaps($pdo);   // the area:goals gauge: zero open tickets or goals missing a goal, owner, measure, due date or decision passes (#750)
>>>>>>> NEW
<<<<<<< OLD
            'counts' => $c, 'tasks' => $q];
=======
            'counts' => $c, 'tasks' => $q, 'goals' => $goals, 'goals_pass' => ($goals['n'] ?? 0) === 0];
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    $seen = [];   // a duplicate: the same title open twice; the later one is stale, pointing at the first
=======
    $gaps = GaugeTasks::goalGaps($pdo);   // goal and decision lines (#750)
    $GLOBALS['tv_wq_gaps'] = $gaps;
    $seen = [];   // a duplicate: the same title open twice; the later one is stale, pointing at the first
>>>>>>> NEW
<<<<<<< OLD
    if (!$closed && ($openQ[$id] ?? 0)) $sub = trim($sub . ' · ' . $openQ[$id] . ' open question' . ($openQ[$id] === 1 ? '' : 's'), ' ·');
=======
    if (!$closed && ($openQ[$id] ?? 0)) $sub = trim($sub . ' · ' . $openQ[$id] . ' open question' . ($openQ[$id] === 1 ? '' : 's'), ' ·');
    if (!$closed) {   // goal parents show owner, measure, due and decision; every other ticket its goal and decision (#750)
        $gp = (array) ($GLOBALS['tv_wq_gaps'] ?? []); $miss = (array) (($gp['goals'][$id] ?? $gp['tickets'][$id] ?? []));
        if ((string) $t['gauge'] === 'area:goals')
            $sub = trim($sub . ' · Owner: ' . (in_array('owner', $miss, true) ? 'not set' : $owner) . ' · Measure: ' . (in_array('measure', $miss, true) ? 'not set' : (string) ($t['goal_measure'] ?? ''))
                . ' · Due: ' . (in_array('due date', $miss, true) ? 'not set' : (string) ($t['due_on'] ?? '')) . ' · Decision: ' . (in_array('decision', $miss, true) ? 'not set' : (!empty($t['adrs']) ? implode(', ', (array) $t['adrs']) : 'attached')), ' ·');
        else
            $sub = trim($sub . ' · Goal: ' . (in_array('goal', $miss, true) ? 'none' : (string) ($parents[(int) ($t['parent_id'] ?? 0)] ?? '')) . ' · Decision: ' . (in_array('decision', $miss, true) ? 'none yet' : 'attached or No decision applies'), ' ·');
    }
>>>>>>> NEW

QUESTIONS:
