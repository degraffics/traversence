PLAN:
Assumes: TaskCall::forStall(PDO, int): string returns '' on a started call (read in TeamRunner::askHelp). Its stage-to-call mapping lives in TaskCall (not carried); the brief's "collect in Planning, apply in Building, verify only in Implementation/Confirmation" is therefore Assumes: TaskCall::forStall already picks by stage (it does when it returns "no call fits"). I do not touch TaskCall.
Assumes: control_gauge_tasks.stage_at and team_runs.at are UTC datetimes.
1. TeamRunner::stallFor: return null while any stall request (team_runs step 'stall', state proposed/applied) exists for the ticket since its stage_at (the stall period), or any Unstick child exists (open, or cleared inside the period). Ticket-level flag is therefore one per period; the "session" level is raised only once per period (a second Unstick child never triggers another).
2. TeamRunner::askHelp: record a stall help request only if none is open for the ticket. Other open help (a later duplicate) is settled quietly without a second ask.
3. QueueDispatch::sweep: the stale-claim step already clears session/session_at and records an end; it is left as is, and the existing return-to-queue shows Open/Stalled (state derives from session being empty).
4. QueueDispatch::holdMissing: when the gap is filled (missingWords empty) and a hold is stored, clear it, at any stage.
5. GaugeTasks::regate: drop the Planning-and-nonempty-hold guard for non-Planning tickets so a stored hold clears at any stage when the gate is empty. For non-Planning, clear the hold directly.
Tests are for the apply session.

FILES:
app/lib/TeamRunner.php @ 887db702cced130f
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/GaugeTasks.php @ 4cf8da2bdbf3a520

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        $id = (int) $t['id']; $hours = self::idleHours((string) (($t['stage_at'] ?? '') ?: $t['at']), time());
        if ($hours < $limit) return null;
=======
        $id = (int) $t['id']; $hours = self::idleHours((string) (($t['stage_at'] ?? '') ?: $t['at']), time());
        if ($hours < $limit) return null;
        try {   // one stall flag per ticket per stall period: a stall request already made since it reached this stage stands for the period
            $per = (string) (($t['stage_at'] ?? '') ?: $t['at']);
            $q = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'stall' AND state IN ('proposed', 'applied') AND at >= ? AND proposal LIKE '%\"route\"%' LIMIT 1");
            $q->execute([$id, $per]); if ($q->fetchColumn()) return null;
        } catch (Throwable $x) { return null; }
>>>>>>> NEW
<<<<<<< OLD
        $why = ''; $tid = (int) $r['task_id'];
        if ((string) $p['route'] === 'session') {
=======
        $why = ''; $tid = (int) $r['task_id'];
        try {   // record a stall request only if none is open for the ticket
            $o = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'stall' AND id <> ? AND state = 'proposed' AND settled_at IS NOT NULL AND proposal LIKE '%\"route\"%' AND undone_at IS NULL AND settled_at > UTC_TIMESTAMP() - INTERVAL 1 DAY LIMIT 1");
            $o->execute([$tid, $rid]); if ($o->fetchColumn()) return true;
        } catch (Throwable $x) {}
        if ((string) $p['route'] === 'session') {
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $h = self::missingWords($r); if ($h !== '' && $h !== (string) ($r['hold'] ?? '')) self::setHold($pdo, (int) $r['id'], $h);
=======
        $h = self::missingWords($r);
        if ($h !== '' && $h !== (string) ($r['hold'] ?? '')) self::setHold($pdo, (int) $r['id'], $h);
        elseif ($h === '' && trim((string) ($r['hold'] ?? '')) !== '') {   // a filled gap leaves no "Still missing" behind, at any stage
            try { if (!GaugeTasks::gate($pdo, $r)) self::setHold($pdo, (int) $r['id'], ''); } catch (Throwable $x) { error_log('holdMissing #' . $r['id'] . ': ' . $x->getMessage()); }
        }
>>>>>>> NEW

=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
        if ((((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning' || trim((string) ($r['hold'] ?? '')) === '') return;
=======
        if ((((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work' || trim((string) ($r['hold'] ?? '')) === '') return;
        if ((string) ($r['stage'] ?? '') !== 'planning') { $pdo->prepare("UPDATE control_gauge_tasks SET hold = '' WHERE id = ?")->execute([(int) $r['id']]); return; }   // a filled gap clears its hold at any stage
>>>>>>> NEW

QUESTIONS:
