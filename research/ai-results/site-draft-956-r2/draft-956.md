PLAN:
- record() keeps context_k on any record kind (was only 'end'), so a working session's progress records carry its context.
- New QueueDispatch::contextWatch(): for each claimed working session (same selection as silent(): open 'fix' ticket, claim set, stage planning or building, no release named), read the newest context_k that session recorded on the ticket. Over Thresholds 'session_context_k' with no 'handoff-told' note since that figure, record a 'note' and ping the session manager via AuditClock::dispatch('gauge-requests','context').
- 'note' is not a record kind yet, so it is added to RECORD_KINDS. control_ticket_sessions.kind is VARCHAR(12): "note" fits.
- The handoff-told marker: the note's body starts "handoff-told:". The watch fires only when no such note exists from that session after the newest context-bearing record. One note per crossing: the next crossing needs a newer record with context_k, and the old note then predates it.
- The note is excluded from the new-context lookup by choosing only records whose context_k is not null. The note itself carries context_k, so the search is "newest context_k record that is not a handoff-told note"; the note check is "newest handoff-told id > newest figure id".
- sweep() calls contextWatch() first and returns its lines; the event log shows each checked session (ControlLog line per checked session, throttled by the note's presence: a checked-and-under session logs nothing new, it is simply counted in one summary line per run).
- The ticket's stage and claim are never touched.
- Thresholds: add session_context_k (number, 200, 50-1000, step 10, 'k tokens'), citing R6's 200k guide.
- Assumes: AuditClock::dispatch returns '' on success, else the reason (as seen in its definition).
- Assumes: PmCommand::onEvent calls QueueDispatch::sweep (shown in its definition), so contextWatch runs on each event.
- Assumes: TeamRunner::onEvent does not call contextWatch; no change needed there.
- The tests under tools/queue-tests/ are written by the applying session.

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/Thresholds.php @ dac68d48bc199544

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'design_rounds_max' => ['Design: mockup rounds before a help request',
=======
        'session_context_k' => ['Session manager: a working session is told to hand off past', 'number', 200, 50, 1000, 10, 'k tokens', 'QueueDispatch::contextWatch (R6, CLAUDE.md: hand off past 200k of context; protects the spend caps of decisions/0182 Settled 2 and 0180 §4.1). Tier 4 to confirm.'],
        'design_rounds_max' => ['Design: mockup rounds before a help request',
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        'incident' => 'recorded an incident'];   // a rule broken (#200 r2): its rule and who in their own columns, for the history
=======
        'incident' => 'recorded an incident',   // a rule broken (#200 r2): its rule and who in their own columns, for the history
        'note' => 'was told'];   // the queue's own note to a session (kind handoff-told: R6's hand-off, contextWatch)
>>>>>>> NEW
<<<<<<< OLD
        $ck = $kind === 'end' && isset($x['context_k']) && is_numeric($x['context_k']) ? max(0, min(100000, (int) $x['context_k'])) : null;
=======
        $ck = isset($x['context_k']) && is_numeric($x['context_k']) ? max(0, min(100000, (int) $x['context_k'])) : null;   // any kind: a progress record carries its session's context too (R6)
>>>>>>> NEW
<<<<<<< OLD
    public static function sweep(PDO $pdo): array
    {
        self::ensure($pdo); self::ensureRecords($pdo); $out = [];
=======
    public static function sweep(PDO $pdo): array
    {
        self::ensure($pdo); self::ensureRecords($pdo); $out = [];
        try { foreach (self::contextWatch($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('context watch: ' . $x->getMessage()); }   // R6: every working session's context checked on each event
>>>>>>> NEW
<<<<<<< OLD
    /** Claims returned for silence in the last 24 hours, per ticket: id => its line (build-requests.json's "returned"). */
=======
    /**
     * R6's context watch: each claimed working session (as silent() selects them) has its newest recorded context checked; over
     * Thresholds 'session_context_k' with no handoff-told note since that figure, it is noted once and the session manager is
     * told. Never moves the ticket's stage or takes the claim. Lines for the event log: every session checked is counted.
     */
    public static function contextWatch(PDO $pdo): array
    {
        self::ensure($pdo); self::ensureRecords($pdo); require_once __DIR__ . '/Thresholds.php';
        $out = []; $told = 0; $checked = 0; $limit = (int) Thresholds::get($pdo, 'session_context_k');
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = '' AND t.stage IN ('planning', 'building') ORDER BY t.id LIMIT 60");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id']; $s = (string) $r['session'];
            $q = $pdo->prepare("SELECT id, context_k FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND context_k IS NOT NULL AND NOT (kind = 'note' AND body LIKE 'handoff-told:%') ORDER BY id DESC LIMIT 1");
            $q->execute([$id, $s]); $f = $q->fetch(PDO::FETCH_ASSOC);
            if (!$f) continue;   // no figure from it yet: nothing to check
            $checked++;
            if ((int) $f['context_k'] <= $limit) continue;
            $n = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'note' AND body LIKE 'handoff-told:%' AND id > ?");
            $n->execute([$id, (int) $f['id']]);
            if ((int) $n->fetchColumn() > 0) continue;   // already told for this figure
            self::record($pdo, $id, self::BY, 'note', 'handoff-told: ' . $s . ' is over ' . $limit . 'k: hand off at your next handoff point (R6)', 'the queue', ['context_k' => (int) $f['context_k']]);
            $told++; $out[] = 'Task #' . $id . ': ' . $s . ' at ' . (int) $f['context_k'] . 'k, over ' . $limit . 'k: told to hand off at its next handoff point (R6).';
        }
        if ($checked) array_unshift($out, 'Context checked on ' . $checked . ' working session' . ($checked === 1 ? '' : 's') . ' (R6, over ' . $limit . 'k is told to hand off): ' . $told . ' told.');
        if ($told) { try { require_once __DIR__ . '/AuditClock.php'; $w = AuditClock::dispatch('gauge-requests', 'context'); if ($w !== '') error_log('queue context: ' . $w); } catch (Throwable $x) { error_log('queue context: ' . $x->getMessage()); } }
        return $out;
    }

    /** Claims returned for silence in the last 24 hours, per ticket: id => its line (build-requests.json's "returned"). */
>>>>>>> NEW

QUESTIONS:
- none
