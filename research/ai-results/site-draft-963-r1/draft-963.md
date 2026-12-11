PLAN:
Assumes: AiCredits::count() is private and only called inside AiCredits, so it may throw a new AiCreditsUnavailable without breaking other callers.
Assumes: Database::t('ai_jobs') returns the table name, as used elsewhere in AiClient.
Assumes: The ai_jobs columns used by record() (kind, ref_id, provider, model, status, attempts, result, error, tokens_in, tokens_out, cost_micros, charged_to, created_by, started_at, done_at) exist with defaults for the rest. reserve() inserts a subset of them.
Assumes: claude's queue path does not take 'topic_assist' or 'item_write' kinds. This is answered in the brief: claim()/finish() work on queue rows with cost 0, and count() filters those kinds.
Assumes: AiAssist::ask and ItemWriter::write are the only callers of AiCredits::state() that need the 'unavailable' message. Other callers see next=null and why='unavailable' and treat it as a refusal.
Assumes: Thresholds::get can itself throw on a DB error. state() reads it after the guarded queries, so a throw there is allowed to propagate.
Design:
- AiCreditsUnavailable (exception class in AiCredits.php). count() throws it on a DB error and pots()/state() let it through. state() catches it and returns next=null, why='unavailable'. funded() returns false on it. pots() `$try('user')` currently swallows Throwable, so the per-pot try/catch is changed to rethrow AiCreditsUnavailable.
- state() no longer swallows the spent query: a failure throws AiCreditsUnavailable, caught by the outer wrapper into an unavailable state.
- AiClient::monthUsd returns INF on a DB error, so overCap() is true and allow() refuses, with a message distinguishing "can't be checked". used() fails closed with PHP_INT_MAX counts and INF usd, which trips every per-day and per-month limit.
- AiClient::reserve() takes GET_LOCK('ai_reserve',5), re-reads the pot's count (including working rows younger than 15 minutes) and the month's spend plus the estimate against the cap, inserts a 'working' row and returns its id. It returns null (refused) when the lock or DB fails or a limit is hit. It releases the lock in a finally. The 'free' pot is checked against freePerDay for today. A real pot is checked against `credits - used`. The pot credits are re-derived through AiCredits::pots(). reserve() returns [id, why].
- AiClient::settle() updates the row to done/failed with the real cost.
- AiCredits::count counts status IN ('done','working') AND (status='done' OR created_at >= now-15min).
- AiAssist::ask and ItemWriter::write reserve after state()/allow(), settle 'done' on success and 'failed' with cost 0 on error. The asks use a conservative estimate of 20000 micros (documented as an assumption; a Thresholds key would be the proper home, flagged below). ItemWriter::write on failure previously recorded 'failed' under 'free'; now settle releases the reservation instead.
- The estimate and the 15-minute stale window are limits: they should be Thresholds keys, but Thresholds.php was not given. Both are therefore carried as named class constants on AiClient (RESERVE_EST_MICROS, RESERVE_STALE_MIN) with a comment, and the follow-up to move them into Thresholds is noted. Tests are added by the applying session.

FILES:
app/lib/AiCredits.php @ 30178df788a815e7
app/lib/AiClient.php @ 376d317c14cc47b2
app/lib/AiAssist.php @ 39edb04437c62390
app/lib/ItemWriter.php @ f1dd8b1216cc5ae1

CHANGES:
=== app/lib/AiCredits.php ===
<<<<<<< OLD
final class AiCredits
{
=======
/** The AI credit count can't be read (a database error): the ask is refused, never counted as zero used (#963; R5, R36). */
class AiCreditsUnavailable extends RuntimeException {}

final class AiCredits
{
>>>>>>> NEW
<<<<<<< OLD
        try { $try('user', $uid, 'Your plan'); } catch (Throwable $e) {}
        try {
            require_once __DIR__ . '/Team.php';
            foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        } catch (Throwable $e) {}
=======
        try { $try('user', $uid, 'Your plan'); } catch (AiCreditsUnavailable $e) { throw $e; } catch (Throwable $e) {}
        try {
            require_once __DIR__ . '/Team.php';
            foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        } catch (AiCreditsUnavailable $e) { throw $e; } catch (Throwable $e) {}
>>>>>>> NEW
<<<<<<< OLD
        $pots = self::pots($pdo, $uid);
        $cents = array_sum(array_column($pots, 'cents'));
        $spent = 0.0;
        try { $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6; } catch (Throwable $e) {}
        require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
=======
        try {
            $pots = self::pots($pdo, $uid);
            $cents = array_sum(array_column($pots, 'cents'));
            $spent = 0.0;
            try { $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6; }
            catch (Throwable $e) { throw new AiCreditsUnavailable('The spend can\'t be read.', 0, $e); }
            return self::stateFrom($pdo, $uid, $want, $pots, $cents, $spent);
        } catch (AiCreditsUnavailable $e) {
            // a database error: the ask is refused (fail closed), never read as nothing used
            return ['pots' => [], 'funded' => false, 'free_left' => 0, 'spent' => 0.0, 'cover' => 0.0, 'next' => null, 'why' => 'unavailable', 'trial' => ''];
        }
    }

    private static function stateFrom(PDO $pdo, int $uid, string $want, array $pots, $cents, float $spent): array
    {
        require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
>>>>>>> NEW
<<<<<<< OLD
        return $uid ? (bool) self::pots($pdo, $uid) : false;
    }

    private static function count(PDO $pdo, string $where, array $args, string $from): int
    {
        try { $st = $pdo->prepare("SELECT COUNT(*) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND status = 'done' AND " . $where . " AND created_at >= ?"); $st->execute(array_merge($args, [$from])); return (int) $st->fetchColumn(); }
        catch (Throwable $e) { return 0; }
    }
=======
        if (!$uid) return false;
        try { return (bool) self::pots($pdo, $uid); }
        catch (AiCreditsUnavailable $e) { return false; }
    }

    /**
     * Asks counted: done ones, and reservations (status 'working') younger than 15 minutes so parallel asks see each
     * other; an older reservation has expired (#963). Throws AiCreditsUnavailable on a database error, never 0.
     * Queue rows (claimed to 'working') are of other kinds, which the kind filter leaves out.
     */
    public static function count(PDO $pdo, string $where, array $args, string $from): int
    {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND status IN ('done', 'working') AND (status = 'done' OR created_at >= ?) AND " . $where . " AND created_at >= ?");
            $st->execute(array_merge([date('Y-m-d H:i:s', time() - 15 * 60)], $args, [$from]));
            return (int) $st->fetchColumn();
        }
        catch (Throwable $e) { throw new AiCreditsUnavailable('The AI credit count can\'t be read.', 0, $e); }
    }
>>>>>>> NEW

=== app/lib/AiClient.php ===
<<<<<<< OLD
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return 0.0; }
=======
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return INF; }   // can't be read: treated as over the cap (fail closed, #963)
>>>>>>> NEW
<<<<<<< OLD
        } catch (Throwable) { return ['today' => 0, 'month' => 0, 'usd' => 0.0]; }
    }
=======
        } catch (Throwable) { return ['today' => PHP_INT_MAX, 'month' => PHP_INT_MAX, 'usd' => INF]; }   // can't be read: at every limit (fail closed, #963)
    }

    /** Estimated cost of one member ask, micro-dollars, held while it runs (a setting in Thresholds & gates later: #963). */
    public const RESERVE_EST_MICROS = 20000;
    /** A reservation older than this many minutes has expired (AiCredits::count uses the same 15). */
    public const RESERVE_STALE_MIN = 15;

    /**
     * Holds one ask's credit and its estimated cost before Claude is called, under a lock so parallel asks can't together
     * pass a pot's credits or the month's cap. Returns [id, ''] or [0, why it was refused]. A lock or database failure refuses.
     */
    public static function reserve(PDO $pdo, string $kind, int $refId, int $uid, string $charged, int $estMicros = self::RESERVE_EST_MICROS): array
    {
        $way = 'The AI cap can\'t be checked right now: try again in a few minutes.';
        $locked = false;
        try {
            $st = $pdo->query("SELECT GET_LOCK('ai_reserve', 5)");
            if ((int) $st->fetchColumn() !== 1) return [0, $way];
            $locked = true;
            require_once __DIR__ . '/AiCredits.php';
            $month = self::monthUsd($pdo);
            if (!is_finite($month)) return [0, $way];
            if ($month + $estMicros / 1e6 > self::capUsd()) return [0, 'The month\'s AI cap ($' . number_format(self::capUsd(), 2) . ') is reached: it starts again on the 1st.'];
            if ($charged === 'free') {
                $used = AiCredits::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'));
                if ($used >= AiCredits::freePerDay($pdo)) return [0, 'Today\'s free asks are used: they are back tomorrow.'];
            } else {
                $pots = AiCredits::pots($pdo, $uid);
                $p = $pots[$charged] ?? null;
                if (!$p || $p['left'] <= 0) return [0, 'This month\'s AI credits are used: more come next month, or add credits on the Plans page.'];
            }
            $pdo->prepare('INSERT INTO ' . Database::t('ai_jobs') . " (kind, ref_id, provider, model, status, attempts, cost_micros, charged_to, created_by, started_at) VALUES (?, ?, 'claude', '', 'working', 1, ?, ?, ?, NOW())")
                ->execute([$kind, $refId, $estMicros, mb_substr($charged, 0, 20), $uid ?: null]);
            return [(int) $pdo->lastInsertId(), ''];
        } catch (Throwable $x) {
            error_log('ai reserve: ' . $x->getMessage());
            return [0, $way];
        } finally {
            if ($locked) { try { $pdo->query("SELECT RELEASE_LOCK('ai_reserve')"); } catch (Throwable $x) {} }
        }
    }

    /** Settles a reservation: done with the real cost, or failed (cost 0) so its credit is released. */
    public static function settle(PDO $pdo, int $id, string $status, array $r): void
    {
        if ($id <= 0) return;
        try {
            $pdo->prepare('UPDATE ' . Database::t('ai_jobs') . ' SET status = ?, provider = ?, model = ?, result = ?, error = ?, tokens_in = ?, tokens_out = ?, cost_micros = ?, done_at = NOW() WHERE id = ?')
                ->execute([$status, (string) ($r['provider'] ?? 'claude'), (string) ($r['model'] ?? ''), isset($r['data']) && $status === 'done' ? json_encode($r['data'], JSON_UNESCAPED_UNICODE) : null,
                    mb_substr((string) ($r['error'] ?? ''), 0, 500), (int) ($r['in'] ?? 0), (int) ($r['out'] ?? 0), $status === 'done' ? (int) ($r['micros'] ?? 0) : 0, $id]);
        } catch (Throwable $x) { error_log('ai settle: ' . $x->getMessage()); }
    }
>>>>>>> NEW
<<<<<<< OLD
        if (self::overCap($pdo)) return [false, 'The month\'s AI cap ($' . number_format(self::capUsd(), 2) . ') is reached: it starts again on the 1st.'];
=======
        if (!is_finite(self::monthUsd($pdo))) return [false, 'The AI cap can\'t be checked right now: try again in a few minutes.'];
        if (self::overCap($pdo)) return [false, 'The month\'s AI cap ($' . number_format(self::capUsd(), 2) . ') is reached: it starts again on the 1st.'];
>>>>>>> NEW

=== app/lib/AiAssist.php ===
<<<<<<< OLD
        if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan' ?
=======
        if (!$cr['next'] && $cr['why'] === 'unavailable') throw new RuntimeException('AI Assist can\'t check your credits right now: try again in a few minutes.');
        if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan' ?
>>>>>>> NEW
<<<<<<< OLD
        $r = self::write($pdo, $ask, $k);
        AiClient::record($pdo, 'topic_assist', (int) ($k['topic_id'] ?? 0), 'done', $r, $uid, (string) $cr['next']);   // counted against their free asks or credits
=======
        [$rid, $rwhy] = AiClient::reserve($pdo, 'topic_assist', (int) ($k['topic_id'] ?? 0), $uid, (string) $cr['next']);   // held so parallel asks can't pass the credits or the cap (#963)
        if ($rid <= 0) throw new RuntimeException($rwhy);
        try { $r = self::write($pdo, $ask, $k); }
        catch (Throwable $x) { AiClient::settle($pdo, $rid, 'failed', ['error' => $x->getMessage()]); throw $x; }   // the credit is released
        AiClient::settle($pdo, $rid, 'done', $r);   // counted against their free asks or credits
>>>>>>> NEW

=== app/lib/ItemWriter.php ===
<<<<<<< OLD
        $cr = AiCredits::state($pdo, $uid, 'listing:' . $e);
        if (!$cr['next']) return [false, $cr['why'] === 'no_plan' ?
=======
        $cr = AiCredits::state($pdo, $uid, 'listing:' . $e);
        if (!$cr['next'] && $cr['why'] === 'unavailable') return [false, 'Write it for me can\'t check your credits right now: try again in a few minutes.'];
        if (!$cr['next']) return [false, $cr['why'] === 'no_plan' ?
>>>>>>> NEW
<<<<<<< OLD
        $c = AiClient::feature($pdo, 'item_write');
        try { $r = AiClient::claudeAsk($brief, ['type' => 'object', 'properties' => ['text' => ['type' => 'string']], 'required' => ['text'], 'additionalProperties' => false], (string) $c['model'], 0, 600); }
        catch (Throwable $x) { AiClient::record($pdo, 'item_write', 0, 'failed', ['error' => $x->getMessage()], $uid, 'free'); throw new RuntimeException('It couldn\'t be written right now: ' . $x->getMessage()); }
        AiClient::record($pdo, 'item_write', 0, 'done', $r, $uid, (string) $cr['next']);   // counted against their free asks or credits
=======
        $c = AiClient::feature($pdo, 'item_write');
        [$rid, $rwhy] = AiClient::reserve($pdo, 'item_write', 0, $uid, (string) $cr['next']);   // held so parallel asks can't pass the credits or the cap (#963)
        if ($rid <= 0) throw new RuntimeException($rwhy);
        try { $r = AiClient::claudeAsk($brief, ['type' => 'object', 'properties' => ['text' => ['type' => 'string']], 'required' => ['text'], 'additionalProperties' => false], (string) $c['model'], 0, 600); }
        catch (Throwable $x) { AiClient::settle($pdo, $rid, 'failed', ['error' => $x->getMessage()]); throw new RuntimeException('It couldn\'t be written right now: ' . $x->getMessage()); }   // the credit is released
        AiClient::settle($pdo, $rid, 'done', $r);   // counted against their free asks or credits
>>>>>>> NEW

QUESTIONS:
