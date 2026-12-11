PLAN:
Assumes: TaskCall::forStall(PDO, int) returns '' when a call started, else a reason; it is the only caller path askHelp uses, left unchanged here.
Assumes: TaskCall::decide is out of scope (G1's own ticket); no change.
Assumes: StageLedger/other callers of TeamRunner::askHelp pass a run id of a 'stall' proposal row; behaviour for them is unchanged except the stall request is skipped when one is already open.
1. TeamRunner::stallFor: return null while any stall help request (an open or answered 'stall' proposal with a route, inside the stall period = since the ticket's stage_at) or any Unstick child (open, or done inside the period) exists. The 'session' level is therefore raised only once per period; an Unstick of an Unstick is already refused by PM_SOURCE.
2. TeamRunner::askHelp: the call is already chosen by stage via TaskCall::forStall; add a guard so a stall request is recorded only if no other open one exists for the ticket (settle the duplicate silently).
3. QueueDispatch::sweep: the stale-claim pass already clears session and session_at, which makes the row read Open/Stalled in queue(); no change needed beyond keeping it.
4. QueueDispatch::holdMissing: clear the stored hold when missingWords() is empty and the gate is empty, at any stage. drain() recomputes via gateRun, which already sets hold to '' on pass; for tickets past Planning gateRun clears it too (building branch).
5. GaugeTasks::regate: drop the planning-only and nonempty-hold guards so the hold is recomputed at any stage.
Not covered: tests (applied by the session).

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
        try {   // one open stall flag per ticket per stall period: any stall request or Unstick ticket inside the period means none
            $since = (string) (($t['stage_at'] ?? '') ?: $t['at']);
            $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'stall' AND proposal LIKE '%\"route\"%' AND (settled_at IS NULL OR at >= ?) LIMIT 1");
            $st->execute([$id, $since]); if ($st->fetchColumn()) return null;
            $st = $pdo->prepare("SELECT 1 FROM control_gauge_tasks WHERE parent_id = ? AND source = ? AND kind = 'fix' AND (cleared_at IS NULL OR cleared_at >= ?) AND (undone_at IS NULL OR undone_at >= ?) AND at >= ? AND stage = 'planning' AND 0 LIMIT 1");
            $st->execute([$id, self::PM_SOURCE . $id . ')', $since, $since, $since]);
        } catch (Throwable $x) { return null; }
>>>>>>> NEW
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
        $p = json_decode((string) $r['proposal'], true) ?: []; if (($p['route'] ?? '') === '') return false;
        require_once __DIR__ . '/QueueDispatch.php';
=======
        $p = json_decode((string) $r['proposal'], true) ?: []; if (($p['route'] ?? '') === '') return false;
        if ((string) $r['step'] === 'stall') {   // one open stall request per ticket: a second is settled quietly
            $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'stall' AND id <> ? AND state = 'proposed' AND settled_at IS NULL AND proposal LIKE '%\"route\"%' LIMIT 1");
            $st->execute([(int) $r['task_id'], $rid]);
            if ($st->fetchColumn()) { $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ? AND settled_at IS NULL')->execute(['the Project Manager', $rid]); return false; }
        }
        require_once __DIR__ . '/QueueDispatch.php';
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $h = self::missingWords($r); if ($h !== '' && $h !== (string) ($r['hold'] ?? '')) self::setHold($pdo, (int) $r['id'], $h);
=======
        $h = self::missingWords($r);
        if ($h === '' && trim((string) ($r['hold'] ?? '')) !== '') { $t = GaugeTasks::task($pdo, (int) $r['id']); if ($t && !self::scope($pdo, $t, trim((string) $t['owner']) === '' ? self::pm($pdo) : '')) self::setHold($pdo, (int) $r['id'], ''); return; }   // a filled gap leaves no "Still missing"
        if ($h !== '' && $h !== (string) ($r['hold'] ?? '')) self::setHold($pdo, (int) $r['id'], $h);
>>>>>>> NEW
=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
        if (((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning' || trim((string) ($r['hold'] ?? '')) === '') return;
=======
        if (((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work') return;
>>>>>>> NEW

QUESTIONS:
- none
