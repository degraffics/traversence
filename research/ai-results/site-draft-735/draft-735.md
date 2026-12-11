PLAN:
Assumes: QueueTruth::lastActivity($pdo) returns [id => unix time] and counts every non-incident ticket session record (including the PM's own "system · …" records) as activity.
Assumes: control_gauge_tasks.session is cleared by QueueDispatch::sweep, so a non-empty session counts as a live claim.
Assumes: pm_flags has no unique key on (task_id, kind), so duplicates can exist and need collapsing.
Assumes: the tz-less "UTC_TIMESTAMP()" in pm_flags.raised_at is UTC like the other tables.

1. GaugeTasks::queue: today any claim (session non-empty) makes the ticket Working, whether or not its worker is live; a person owner is already narrowed to stallMinutes. Narrow it so a claim counts only when the ticket has activity inside its stall time (P1 1h, P2 4h, else 12h). A stale claim then falls through to waiting/open (flags show Stalled), never Working. The one `$active` value is read by the counts and the console, so Active now and the Working count agree. Only the `$active` line changes; the control-console folds already read the state from queue().
2. GaugeTasks::regate (called on edit, ADR attach, noDecision) already rewrites the stored hold via QueueDispatch::scope. Change it so a filled gap that leaves scope empty clears the hold instead of keeping the old text, with a blank hold_at left as is.
3. QueueDispatch::sweep: when a gap is filled, re-run scope for tickets at Planning with a stored hold and rewrite or clear it (fixes the case where a fill happened outside regate). Added as a new block in sweep.
4. PmCommand::reconcile: before INSERT of a stall flag, skip if a stall flag was raised since the ticket's last activity (one per stall period). Collapse older open duplicate flags of the same kind by setting cleared_at on all but the newest (no new incident, no logbook line).

Not done (cannot know): the tests under tools/ are written by the applying session.

FILES:
app/lib/GaugeTasks.php @ 4cf8da2bdbf3a520
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/PmCommand.php @ 664415c28bdc2cc8

CHANGES:
=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
            $active = trim((string) ($r['session'] ?? '')) !== '' || ($person && $now - $last < PmCommand::stallMinutes(isset($r['priority']) ? (int) $r['priority'] : null) * 60);
=======
            $claimed = trim((string) ($r['session'] ?? '')) !== '' || $person;   // a claim or a named person, but only live while there is a sign inside its stall time
            $active = $claimed && $now - $last < PmCommand::stallMinutes(isset($r['priority']) ? (int) $r['priority'] : null) * 60;
>>>>>>> NEW
=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
            if ($h !== (string) $t['hold']) $pdo->prepare('UPDATE control_gauge_tasks SET hold = ? WHERE id = ?')->execute([$h, (int) $t['id']]);
=======
            if ($h !== (string) $t['hold']) $pdo->prepare('UPDATE control_gauge_tasks SET hold = ?, hold_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$h, (int) $t['id']]);   // '' clears the stale "Still missing" text
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'brief'
=======
        // a gap filled elsewhere (goal, Done when, decision, owner): the stored hold is recomputed, rewritten or cleared
        $st = $pdo->query("SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage = 'planning' AND hold <> '' ORDER BY id LIMIT 40");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $hid) {
            $t = GaugeTasks::task($pdo, (int) $hid); if (!$t) continue;
            $h = mb_substr(implode(' · ', self::scope($pdo, $t, trim((string) $t['owner']) === '' ? self::pm($pdo) : '')), 0, 400);
            if ($h !== (string) $t['hold']) { self::setHold($pdo, (int) $hid, $h); $out[] = 'Task #' . $hid . ': ' . ($h === '' ? 'hold cleared (its gap is filled).' : 'hold text updated.'); }
        }
        $st = $pdo->query("SELECT t.id FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'brief'
>>>>>>> NEW
=== app/lib/PmCommand.php ===
<<<<<<< OLD
        foreach ($mm as $k => $words) {
            if (isset($open[$k])) continue;
=======
        // one open stall flag per ticket: older open repeats are cleared (no new incident)
        $pdo->prepare("UPDATE pm_flags f SET f.cleared_at = UTC_TIMESTAMP() WHERE f.task_id = ? AND f.cleared_at IS NULL AND f.id < (SELECT m FROM (SELECT MAX(id) m FROM pm_flags WHERE task_id = ? AND kind = f.kind AND cleared_at IS NULL) x)")->execute([$id, $id]);
        foreach ($mm as $k => $words) {
            if (isset($open[$k])) continue;
            if ($k === 'stall') {   // one stall flag per stall period: none if one was raised since the last activity
                $la = max((int) strtotime((string) ($r['stage_at'] ?? '') . ' UTC'), (int) strtotime((string) ($r['session_at'] ?? '') . ' UTC'), (int) strtotime((string) ($r['at'] ?? '') . ' UTC'));
                $st2 = $pdo->prepare("SELECT MAX(raised_at) FROM pm_flags WHERE task_id = ? AND kind = 'stall'"); $st2->execute([$id]);
                $ra = (int) strtotime((string) $st2->fetchColumn() . ' UTC');
                if ($ra > 0 && $ra >= $la) continue;
            }
>>>>>>> NEW
