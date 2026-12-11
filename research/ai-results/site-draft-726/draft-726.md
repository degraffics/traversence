PLAN:
Assumes: Thresholds::get throws on a DB error (stored() reads the DB); if it silently returns the default, the state() try/catch still holds because nothing above it is swallowed.
Assumes: ai_jobs.status accepts the new value 'reserved' (a varchar or an enum; if an enum it needs a migration I cannot see). If it is an enum this is a blocker, and the apply session adds a migration.
Assumes: Billing::current, Billing::addons and Team::listingsOf throw on a DB error; they are not changed here.
Assumes: ai_jobs.charged_to is short (record() cuts it to 20 chars); 'listing:<id>' fits.
AiCredits: pots() no longer swallows errors. Its two try/catch blocks are removed, so a DB error propagates. state() catches that and returns no pots, next=null, why='error', cover=0, and its spent query and Thresholds::get fail closed the same way. count() rethrows and counts status IN ('done','reserved'), so a held ask counts against credits and free asks. funded() returns false on a DB error.
AiClient: add reserve(), which inserts a 'reserved' ai_jobs row and returns its id, and settle(), which sets it to done or failed with the real cost; a failed ask is settled to failed with cost 0 so it no longer counts. Claude's paid failures are already recorded by paidFailure().
AiAssist::ask and ItemWriter::write: inside GET_LOCK('aicredits:'.uid), call state() and reserve the row (the held row counts for any parallel ask), then release the lock. Call Claude outside the lock, so the lock is held only for the short check and reserve. Then settle the row, or settle it failed on an error.
Co-owner cover: spent still sums the member's own asks across all pots. This is NOT changed, because the brief makes per-pot cover depend on CFO confirmation. The per-pot spend change goes to QUESTIONS and is not guessed.
The tools/ test is written by the apply session.

FILES:
app/lib/AiCredits.php @ 30178df788a815e7
app/lib/AiClient.php @ 376d317c14cc47b2
app/lib/AiAssist.php @ 39edb04437c62390
app/lib/ItemWriter.php @ f1dd8b1216cc5ae1

CHANGES:
=== app/lib/AiCredits.php ===
<<<<<<< OLD
        try { $try('user', $uid, 'Your plan'); } catch (Throwable $e) {}
        try {
            require_once __DIR__ . '/Team.php';
            foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        } catch (Throwable $e) {}
        return $out;
=======
        $try('user', $uid, 'Your plan');   // an error is not swallowed: state() fails closed on it
        require_once __DIR__ . '/Team.php';
        foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        return $out;
>>>>>>> NEW
<<<<<<< OLD
        $pots = self::pots($pdo, $uid);
        $cents = array_sum(array_column($pots, 'cents'));
        $spent = 0.0;
        try { $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6; } catch (Throwable $e) {}
        require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
        $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');
        $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0;
        $next = null; $why = null;
        if (!$pots) $why = 'no_plan';
=======
        try {
            $pots = self::pots($pdo, $uid);
            $cents = array_sum(array_column($pots, 'cents'));
            $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6;
            require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
            $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');
            $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0;
        } catch (Throwable $e) {   // fail closed: no pots, nothing next, no cover
            error_log('ai credits: ' . $e->getMessage());
            return ['pots' => [], 'funded' => false, 'free_left' => 0, 'spent' => 0.0, 'cover' => 0.0, 'next' => null, 'why' => 'error', 'trial' => ''];
        }
        $next = null; $why = null;
        if (!$pots) $why = 'no_plan';
>>>>>>> NEW
<<<<<<< OLD
        return $uid ? (bool) self::pots($pdo, $uid) : false;
=======
        if (!$uid) return false;
        try { return (bool) self::pots($pdo, $uid); } catch (Throwable $e) { return false; }
>>>>>>> NEW
<<<<<<< OLD
        try { $st = $pdo->prepare("SELECT COUNT(*) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND status = 'done' AND " . $where . " AND created_at >= ?"); $st->execute(array_merge($args, [$from])); return (int) $st->fetchColumn(); }
        catch (Throwable $e) { return 0; }
=======
        $st = $pdo->prepare("SELECT COUNT(*) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND status IN ('done', 'reserved') AND " . $where . " AND created_at >= ?");
        $st->execute(array_merge($args, [$from]));
        return (int) $st->fetchColumn();   // a DB error is thrown, never read as 0
>>>>>>> NEW

=== app/lib/AiClient.php ===
<<<<<<< OLD
    /** Takes a queued job for this worker (so two never run the same one). Returns the job or null. */
=======
    /** Holds one ask before it is made: a 'reserved' row counts against credits and free asks (AiCredits::count) until settled. Returns its id. */
    public static function reserve(PDO $pdo, string $kind, int $uid, string $charged): int
    {
        $pdo->prepare('INSERT INTO ' . Database::t('ai_jobs') . " (kind, ref_id, provider, status, attempts, charged_to, created_by, started_at) VALUES (?, 0, 'claude', 'reserved', 1, ?, ?, NOW())")
            ->execute([$kind, mb_substr($charged, 0, 20), $uid ?: null]);
        return (int) $pdo->lastInsertId();
    }

    /** Settles a held ask to done or failed with the real cost; a failed one no longer counts. */
    public static function settle(PDO $pdo, int $id, string $status, array $r): void
    {
        $pdo->prepare('UPDATE ' . Database::t('ai_jobs') . ' SET status = ?, provider = ?, model = ?, result = ?, error = ?, tokens_in = ?, tokens_out = ?, cost_micros = ?, done_at = NOW() WHERE id = ?')
            ->execute([$status, (string) ($r['provider'] ?? 'claude'), (string) ($r['model'] ?? ''), isset($r['data']) ? json_encode($r['data'], JSON_UNESCAPED_UNICODE) : null,
                mb_substr((string) ($r['error'] ?? ''), 0, 500), (int) ($r['in'] ?? 0), (int) ($r['out'] ?? 0), (int) ($r['micros'] ?? 0), $id]);
    }

    /** Takes a queued job for this worker (so two never run the same one). Returns the job or null. */
>>>>>>> NEW

=== app/lib/AiAssist.php ===
<<<<<<< OLD
        $cr = AiCredits::state($pdo, $uid, (string) ($in['pot'] ?? ''));
        if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan' ? 'AI Assist comes with a paid plan: see the Plans page.' : 'Today\'s free asks and this month\'s AI Assist credits are used. The free asks are back tomorrow, or add credits on the Plans page.');
        $k = self::knowledge($pdo, $ask, (string) ($in['topic'] ?? ''), (string) ($in['place'] ?? ''));
        require_once __DIR__ . '/AiClient.php';
        [$ok, $why] = AiClient::allow($pdo, 'topic_assist');
        if (!$ok) throw new RuntimeException($why);
        $r = self::write($pdo, $ask, $k);
        AiClient::record($pdo, 'topic_assist', (int) ($k['topic_id'] ?? 0), 'done', $r, $uid, (string) $cr['next']);   // counted against their free asks or credits
=======
        require_once __DIR__ . '/AiClient.php';
        $k = self::knowledge($pdo, $ask, (string) ($in['topic'] ?? ''), (string) ($in['place'] ?? ''));
        [$ok, $why] = AiClient::allow($pdo, 'topic_assist');
        if (!$ok) throw new RuntimeException($why);
        $lock = 'aicredits:' . $uid;
        $got = (int) $pdo->query('SELECT GET_LOCK(' . $pdo->quote($lock) . ', 5)')->fetchColumn();
        if ($got !== 1) throw new RuntimeException('AI Assist is busy: please try again in a moment.');
        try {
            $cr = AiCredits::state($pdo, $uid, (string) ($in['pot'] ?? ''));   // counts held asks, so a parallel ask sees them
            if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan' ? 'AI Assist comes with a paid plan: see the Plans page.' : ($cr['why'] === 'error' ? 'AI Assist can\'t check your credits right now: please try again shortly.' : 'Today\'s free asks and this month\'s AI Assist credits are used. The free asks are back tomorrow, or add credits on the Plans page.'));
            $held = AiClient::reserve($pdo, 'topic_assist', $uid, (string) $cr['next']);
        } finally { $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($lock) . ')'); }
        try { $r = self::write($pdo, $ask, $k); }
        catch (Throwable $x) { AiClient::settle($pdo, $held, 'failed', ['error' => $x->getMessage()]); throw $x; }   // a failed call releases the hold
        AiClient::settle($pdo, $held, 'done', $r);   // counted against their free asks or credits
>>>>>>> NEW

=== app/lib/ItemWriter.php ===
<<<<<<< OLD
        $cr = AiCredits::state($pdo, $uid, 'listing:' . $e);
        $brief = "Write the description
=======
        $lock = 'aicredits:' . $uid;
        $got = (int) $pdo->query('SELECT GET_LOCK(' . $pdo->quote($lock) . ', 5)')->fetchColumn();
        if ($got !== 1) throw new RuntimeException('It\'s busy: please try again in a moment.');
        try {
            $cr = AiCredits::state($pdo, $uid, 'listing:' . $e);   // counts held asks, so a parallel ask sees them
            if (!$cr['next']) throw new InvalidArgumentException('No AI credits are left to write this right now.');
            $held = AiClient::reserve($pdo, 'item_write', $uid, (string) $cr['next']);
        } finally { $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($lock) . ')'); }
        $brief = "Write the description
>>>>>>> NEW
<<<<<<< OLD
        catch (Throwable $x) { AiClient::record($pdo, 'item_write', 0, 'failed', ['error' => $x->getMessage()], $uid, 'free'); throw new RuntimeException('It couldn\'t be written right now: ' . $x->getMessage()); }
        AiClient::record($pdo, 'item_write', 0, 'done', $r, $uid, (string) $cr['next']);   // counted against their free asks or credits
=======
        catch (Throwable $x) { AiClient::settle($pdo, $held, 'failed', ['error' => $x->getMessage()]); throw new RuntimeException('It couldn\'t be written right now: ' . $x->getMessage()); }   // a failed call releases the hold
        AiClient::settle($pdo, $held, 'done', $r);   // counted against their free asks or credits
>>>>>>> NEW

QUESTIONS:
- CFO: should co-owner cover count per pot (each business's spend charged_to that pot, against that pot's own cents), or per member across all their pots as now? The ticket asks for per pot, but this is not changed until it is confirmed, and no cover change is made here.
