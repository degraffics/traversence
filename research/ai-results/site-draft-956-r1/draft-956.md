PLAN:
- Thresholds.php: add `session_context_k` (number, default 200, range 50-1000, 'k tokens'). The default is R6's 200k guide.
- record(): `context_k` is read for any record kind (it was 'end' only), so progress records carry their session's context. `cost_usd` stays 'end'-only.
- New `QueueDispatch::contextWatch()`:
  - It selects claimed working sessions with the same predicate silent() uses (kind 'fix', open, `session <> ''`, `rel = ''`, stage planning or building).
  - For each one it reads the newest non-null `context_k` among that session's records on the ticket.
  - Over the threshold, and with no 'handoff-told' note carrying `context_k` at least as large as the current figure after the last record that set it, it records a 'note' (kind handoff-told) and asks the session manager through `AuditClock::dispatch('gauge-requests','context')`.
  - One note per session per crossing: a later reading is "since that figure" only if a newer record carries a higher or different `context_k` and there is no handoff-told note newer than it. In practice the check is that no handoff-told note exists with id greater than the id of the newest `context_k` record.
  - It never moves the stage and never clears the claim.
- sweep() calls contextWatch() and appends its lines.
- Adding a 'note' kind: the brief says to record a 'note' (kind handoff-told), but `RECORD_KINDS` has no 'note', so `record()` would throw. I add `'note' => 'noted'` to `RECORD_KINDS`.
- Side effects of record() for a note: it triggers `teamStep` and `PmCommand::onEvent`, a PM event per note. Both are guarded by try/catch. A note fires once per crossing, so this is acceptable. Since sweep() runs inside event handling, the session manager is told through AuditClock only, and the PM event is fine.
- Assumes: `PmCommand::onEvent` and `TeamRunner::onEvent` tolerate a 'note' record kind (they accept any kind string).
- Assumes: `Thresholds::get` returns an int for an int default (code in `Thresholds::get`).
- Assumes: the 'handoff-told' marker is kept in the note body prefix "handoff-told:" (the brief's "kind handoff-told" has no column), matched with LIKE.
- Failure handling: every step is in try/catch, with errors going to error_log. An unavailable Thresholds read falls back to 200.
- Test (written by the apply session): tools/queue-tests/test_context_watch.php.

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/Thresholds.php @ dac68d48bc199544

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'indexer_found_batch' => ['W0 Indexer: found URLs a batch',
=======
        'session_context_k' => ['Session manager: a working session\'s context past this is told to hand off', 'number', 200, 50, 1000, 10, 'k tokens', 'QueueDispatch::contextWatch (#956): R6\'s guide (CLAUDE.md) is 200k of context; a working session over it is told, once per crossing, to hand off at its next handoff point. Tier 4 to confirm.'],
        'indexer_found_batch' => ['W0 Indexer: found URLs a batch',
>>>>>>> NEW

=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        'incident' => 'recorded an incident'];   // a rule broken
=======
        'note' => 'noted',
        'incident' => 'recorded an incident'];   // a rule broken
>>>>>>> NEW
<<<<<<< OLD
        $ck = $kind === 'end' && isset($x['context_k']) && is_numeric($x['context_k'])
=======
        $ck = isset($x['context_k']) && is_numeric($x['context_k'])
>>>>>>> NEW
<<<<<<< OLD
    /**
     * The queue tells the truth about who is working (Jason, 2026-12-04): on each event and in the 5-minute backstop, a claim whose
=======
    /**
     * R6's context guide (#956): each claimed working session's newest context_k is checked; over Thresholds 'session_context_k'
     * (200 = 200k) with no 'handoff-told' note since that figure, a note is recorded once and the session manager told.
     * Never moves the stage or takes the claim. Lines for the event log.
     */
    public static function contextWatch(PDO $pdo): array
    {
        self::ensure($pdo); self::ensureRecords($pdo); $out = [];
        try { require_once __DIR__ . '/Thresholds.php'; $limit = (int) Thresholds::get($pdo, 'session_context_k'); } catch (Throwable $x) { $limit = 200; }
        if ($limit < 1) $limit = 200;
        $told = 0;
        $st = $pdo->query("SELECT t.id, t.session FROM control_gauge_tasks t WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session <> '' AND t.rel = '' AND t.stage IN ('planning', 'building') ORDER BY t.id LIMIT 60");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['id']; $s = (string) $r['session'];
            try {
                $q = $pdo->prepare("SELECT id, context_k FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND context_k IS NOT NULL ORDER BY id DESC LIMIT 1");
                $q->execute([$id, $s]); $c = $q->fetch(PDO::FETCH_ASSOC);
                if (!$c) { $out[] = 'Task #' . $id . ': ' . $s . ' context not reported yet.'; continue; }
                $k = (int) $c['context_k'];
                if ($k <= $limit) { $out[] = 'Task #' . $id . ': ' . $s . ' context ' . $k . 'k, within ' . $limit . 'k.'; continue; }
                $n = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind = 'note' AND body LIKE 'handoff-told:%' AND id > ?");
                $n->execute([$id, $s, (int) $c['id']]);
                if ((int) $n->fetchColumn() > 0) { $out[] = 'Task #' . $id . ': ' . $s . ' context ' . $k . 'k, already told to hand off.'; continue; }
                self::record($pdo, $id, self::BY, 'note', 'handoff-told: over ' . $limit . 'k: hand off at your next handoff point (R6). ' . $s . ' is at ' . $k . 'k.', 'the queue', ['context_k' => $k]);
                $told++; $out[] = 'Task #' . $id . ': ' . $s . ' at ' . $k . 'k, told to hand off (R6).';
            } catch (Throwable $x) { error_log('context watch #' . $id . ': ' . $x->getMessage()); }
        }
        if ($told) { try { require_once __DIR__ . '/AuditClock.php'; $w = AuditClock::dispatch('gauge-requests', 'context'); if ($w !== '') error_log('queue context: ' . $w); } catch (Throwable $x) { error_log('queue context: ' . $x->getMessage()); } }
        return $out;
    }

    /**
     * The queue tells the truth about who is working (Jason, 2026-12-04): on each event and in the 5-minute backstop, a claim whose
>>>>>>> NEW
<<<<<<< OLD
            $out[] = 'Task #' . $id . ': intake draft chased.';
        }
        return $out;
=======
            $out[] = 'Task #' . $id . ': intake draft chased.';
        }
        foreach (self::contextWatch($pdo) as $l) $out[] = $l;
        return $out;
>>>>>>> NEW

QUESTIONS:
