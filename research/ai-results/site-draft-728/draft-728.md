PLAN:
This draft changes AiCredits.php only, as a first step: database-error fail-closed, and a reserve step that counts 'working' rows. AiAssist.php, ItemWriter.php and AiClient.php are not changed here, because settle/release needs a reserved-row id that AiClient::record would have to update, and I cannot do that safely from the excerpts without guessing. Stated plainly below.

- count() now throws on a DB error (fail-closed); every caller catches it. pots() catches it per pot (treated as no pot, so the ask is refused). state() catches it and returns next=null, why='error', message 'try again shortly'. Money read of the month's spend does the same.
- count() counts status IN ('done','working') so a reserved row holds a credit.
- reserve(pdo,uid,pot) added: under GET_LOCK('aicr:'.pot) it re-reads state, and inserts a status='working' ai_jobs row with charged_to set, returning its id (or null when nothing is left or on error). release(pdo,id) deletes the working row (data_reason: a reservation never used; it carries no cost).
- Cover (CFO #8894 part 2): cover is computed once per member from the plans charged, as 0.5 x the sum of the distinct pots' monthly cents. Pots are keyed by 'user:id' or 'listing:id', so a plan shared by co-owners appears under one listing key and is counted once; no multiplication by owner count occurs in this code. I cannot confirm intent for co-owner cover from the files given (see QUESTIONS).
- Not done here: AiAssist::ask, ItemWriter::can/write and AiClient::record/monthUsd/overCap wiring (reserve, settle via record, release on throw, 'error' message, fail-closed monthUsd). These follow once the record-updates-reserved-row shape is confirmed.

Assumes: AiClient::record inserts a new row (as shown), so settle-by-update is a later change; Database::t('ai_jobs') names the table; ai_jobs has columns kind, status, charged_to, created_by, created_at, ref_id; a 'working' row may be inserted with those columns only; the Thresholds key 'ai_cover' exists (already read).

FILES:
app/lib/AiCredits.php @ 30178df788a815e7

CHANGES:
=== app/lib/AiCredits.php ===
<<<<<<< OLD
            $used = self::count($pdo, 'charged_to = ?', [$key], date('Y-m-01'));
=======
            $used = self::count($pdo, 'charged_to = ?', [$key], date('Y-m-01'));   // throws on a database error: caught below, the pot is left out (refused)
>>>>>>> NEW
<<<<<<< OLD
        $spent = 0.0;
        try { $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6; } catch (Throwable $e) {}
        require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
        $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');
        $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0;
        $next = null; $why = null;
        if (!$pots) $why = 'no_plan';
=======
        $spent = 0.0; $err = false;
        try { $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6; } catch (Throwable $e) { $err = true; }   // fail closed: a database error refuses the ask
        require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
        $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');   // from the distinct pots' plans, once each: a shared plan is one pot, not one per owner
        $free = 0;
        try { $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0; } catch (Throwable $e) { $err = true; }
        $next = null; $why = null;
        if ($err) $why = 'error';
        elseif (!$pots) $why = 'no_plan';
>>>>>>> NEW
<<<<<<< OLD
        return ['pots' => $pots, 'funded' => (bool) $pots, 'free_left' => $free, 'spent' => $spent, 'cover' => $cover, 'next' => $next, 'why' => $why, 'trial' => $trial];
    }
=======
        return ['pots' => $pots, 'funded' => (bool) $pots, 'free_left' => $free, 'spent' => $spent, 'cover' => $cover, 'next' => $next, 'why' => $why, 'trial' => $trial,
                'message' => $why === 'error' ? 'AI credits can\'t be checked right now: try again shortly.' : ''];
    }

    /**
     * Holds one credit (or free ask) for an ask before it is made, so parallel asks can't take more than remain: under a
     * lock named for the pot, re-reads state and inserts a 'working' ai_jobs row carrying charged_to. Returns the row id,
     * or null when nothing is left or the database errored (refuse). Settle it by updating the row; release() it on failure.
     */
    public static function reserve(PDO $pdo, int $uid, string $pot = ''): ?int
    {
        $lock = 'aicr:' . ($pot !== '' ? $pot : 'u' . $uid);
        $got = false;
        try {
            $st = $pdo->prepare('SELECT GET_LOCK(?, 5)'); $st->execute([$lock]); $got = (int) $st->fetchColumn() === 1;
            if (!$got) return null;
            $cr = self::state($pdo, $uid, $pot);
            if (!$cr['next']) return null;
            $pdo->prepare('INSERT INTO ' . Database::t('ai_jobs') . " (kind, ref_id, status, charged_to, created_by, started_at) VALUES ('topic_assist', 0, 'working', ?, ?, NOW())")
                ->execute([mb_substr((string) $cr['next'], 0, 20), $uid]);
            return (int) $pdo->lastInsertId();
        } catch (Throwable $e) { return null; }
        finally { if ($got) { try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); } catch (Throwable $e) {} } }
    }

    /** Gives a reserved credit back (the ask failed before it was paid for). */
    public static function release(PDO $pdo, int $id): void
    {
        try { $pdo->prepare('DELETE FROM ' . Database::t('ai_jobs') . " WHERE id = ? AND status = 'working' AND cost_micros = 0")->execute([$id]); } catch (Throwable $e) { error_log('ai release: ' . $e->getMessage()); }   // data_reason: an unused reservation, no cost
    }
>>>>>>> NEW
<<<<<<< OLD
        try { $st = $pdo->prepare("SELECT COUNT(*) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND status = 'done' AND " . $where . " AND created_at >= ?"); $st->execute(array_merge($args, [$from])); return (int) $st->fetchColumn(); }
        catch (Throwable $e) { return 0; }
=======
        $st = $pdo->prepare("SELECT COUNT(*) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND status IN ('done', 'working') AND " . $where . " AND created_at >= ?"); $st->execute(array_merge($args, [$from])); return (int) $st->fetchColumn();   // throws on a database error: callers fail closed
>>>>>>> NEW

QUESTIONS:
- M25 co-owner cover: is it intended that a business's plan cover be shared once across its owners (counted once per listing pot, as now), or should each owner's spend backstop use only their own share? The files show one pot per listing, so cover is not multiplied here; confirm on the ticket.
- Should the follow-up (AiAssist::ask, ItemWriter::can/write, AiClient::record/monthUsd/overCap) wait on a second draft once AiClient::record can update a reserved row by id, or may record() gain an optional reserved-row id parameter in that change?
