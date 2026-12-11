PLAN:
Assumes: GaugeTasks::regate's live text is the version carried above; the only change there is to the guard line, so the OLD block is one line.
Assumes: TaskCall::forStall (given) already picks collect/apply/verify by stage via stallKind (collect in Planning, apply in Building, verify only from Implementation/Confirmation), so TeamRunner::askHelp already routes a session ask through it and never defaults to verify. Item 2's "record only if none open" is done in TeamRunner::run, where the stall request is logged.
Assumes: QueueDispatch::sweep's existing stale-claim pass already returns a quiet claim to the queue and clears session (a stale claim then reads Open or Stalled, never Working, in GaugeTasks::queue). I leave that code as is.
1. stallFor: returns null while any stall request run (open, or answered inside the period) or an Unstick child (open) exists. The period is the stage's age. The old "child is idle too, then ask once" path is replaced, so a new Unstick child never raises a second 'session' ask. Unstick of an Unstick is already refused by the PM_SOURCE check at the top.
2. run (stall, session level): the request is recorded only if no stall request is open for the ticket (openProposal).
3. holdMissing: recomputes each pass, clearing the stored hold when missingWords() is empty. The Planning gate's other reasons are handled by regate.
4. drain: the held-ticket pass skips only tickets at Planning. I add a short pass that clears a stored hold on any non-Planning open ticket, so a ticket past Planning leaves no stale 'Still missing'.
5. GaugeTasks::regate: drops the Planning-and-nonempty-hold guard. It keeps the Work-type guard and, for a ticket with no hold, does nothing. It clears or refreshes a hold at any stage when the gate is empty.
Tests are written by the applying session, not here.

FILES:
app/lib/TeamRunner.php @ 887db702cced130f
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/GaugeTasks.php @ 4cf8da2bdbf3a520

CHANGES:
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
            $st = $pdo->prepare("SELECT id, at FROM control_gauge_tasks WHERE parent_id = ? AND source = ? AND kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL ORDER BY id LIMIT 1");
            $st->execute([$id, self::PM_SOURCE . $id . ')']); $c = $st->fetch(PDO::FETCH_ASSOC);
            if (!$c) return self::dismissedBefore($pdo, $id, 'stall', max(1, intdiv($limit + 23, 24)), '"unstick"') ? null : ['level' => 'ticket'] + $base;
            if (self::idleHours((string) $c['at'], time()) < $limit) return null;
            $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'stall' AND proposal LIKE ? LIMIT 1"); $st->execute([$id, '%"child":' . (int) $c['id'] . ',%']);
            if ($st->fetchColumn()) return null;   // one question per Unstick ticket
            return ['level' => 'session', 'child' => (int) $c['id']] + $base;
=======
            $period = (string) (($t['stage_at'] ?? '') ?: $t['at']);   // one stall flag per stall period: the time at this stage
            $st = $pdo->prepare("SELECT id, at FROM control_gauge_tasks WHERE parent_id = ? AND source = ? AND kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL ORDER BY id LIMIT 1");
            $st->execute([$id, self::PM_SOURCE . $id . ')']); $c = $st->fetch(PDO::FETCH_ASSOC);
            // a stall request (open, or answered inside this period) already stands: no second flag, whatever Unstick child exists
            $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'stall' AND at >= ? AND proposal LIKE '%\"route\":%' LIMIT 1"); $st->execute([$id, $period]);
            if ($st->fetchColumn()) return null;
            if ($c) {
                // an Unstick ticket is open: still only one session ask per period, and only once (below)
                if (self::idleHours((string) $c['at'], time()) < $limit) return null;
                return ['level' => 'session', 'child' => (int) $c['id']] + $base;
            }
            return self::dismissedBefore($pdo, $id, 'stall', max(1, intdiv($limit + 23, 24)), '"unstick"') ? null : ['level' => 'ticket'] + $base;
>>>>>>> NEW
<<<<<<< OLD
                if ($s['level'] === 'session') {   // code couldn't unstick it: the next rung of STEP_AI (the API only once its counter is live)
                    $via = self::route('stall', false);
=======
                if ($s['level'] === 'session') {   // code couldn't unstick it: the next rung of STEP_AI (the API only once its counter is live)
                    if (self::openProposal($pdo, $id, 'stall')) return '';   // one request open per ticket: never a second
                    $via = self::route('stall', false);
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $h = self::missingWords($r); if ($h !== '' && $h !== (string) ($r['hold'] ?? '')) self::setHold($pdo, (int) $r['id'], $h);
=======
        $h = self::missingWords($r);
        if ($h !== '' && $h !== (string) ($r['hold'] ?? '')) { self::setHold($pdo, (int) $r['id'], $h); return; }
        if ($h === '' && trim((string) ($r['hold'] ?? '')) !== '' && (string) ($r['stage'] ?? '') !== 'planning') self::setHold($pdo, (int) $r['id'], '');   // gap filled and past Planning: leaves no 'Still missing'
        elseif ($h === '' && trim((string) ($r['hold'] ?? '')) !== '' && str_starts_with(trim((string) $r['hold']), 'Still missing:') && !self::scope($pdo, $r, trim((string) ($r['owner'] ?? '')) === '' ? self::pm($pdo) : '')) self::setHold($pdo, (int) $r['id'], '');   // gate empty too
>>>>>>> NEW
<<<<<<< OLD
            if ($held) $out[] = $held . ' held at Planning, each with its reason on its row.';
=======
            // a filled gap clears its stored hold even once the ticket is past Planning (no stale 'Still missing')
            foreach ($pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage <> 'planning' AND hold <> '' LIMIT 80")->fetchAll(PDO::FETCH_ASSOC) as $hr) {
                if (self::missingWords($hr) === '') self::setHold($pdo, (int) $hr['id'], '');
            }
            if ($held) $out[] = $held . ' held at Planning, each with its reason on its row.';
>>>>>>> NEW

=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
        if ((((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning' || trim((string) ($r['hold'] ?? '')) === '') return;
=======
        if ((((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work') return;
>>>>>>> NEW
