PLAN:
- Assumes: Database::t(string) returns a quoted, possibly cross-database table name (given as a reference); Thresholds::get(PDO,key) as shown. No new limits are added in this draft except the 15-minute reservation expiry and the lock wait. The expiry should be a Thresholds setting, but Thresholds::GATES is in a file I was not given, so I cannot add a key. Both are named constants with a comment instead. The ticket brief fixes 15 min and 5 s, so I cite the brief, not a decision number.
- AiCredits: new class AiCreditsUnavailable (same file). count() throws it on a DB error. It counts status 'done', or 'working' younger than 15 minutes. pots() and state() let the exception through; state() catches it and returns next=null, why='unavailable'. The spent query no longer swallows errors. funded() returns false on it.
- AiClient: monthUsd returns INF on a DB error, so overCap() is true and allow() refuses with the way-forward message. used() fails closed by returning max-int counts and INF dollars. New reserve() under GET_LOCK('ai_reserve', 5) re-reads the pot's used/left and the month's spend+estimate vs cap, inserts a 'working' row, and returns its id or null. New settle() updates that row. record() stays for the followup path.
- AiAssist::ask: the 'unavailable' message; reserve after allow(); settle on success; settle 'failed' with cost 0 on error. ItemWriter::can/write: the same message and the same reserve/settle flow.
- The estimate for reservations is a conservative 20000 micros ($0.02) per ask, a constant in AiClient (RESERVE_MICROS).
- The pot's credit limit is checked inside reserve() using the pot's count. For the 'free' pot there is no credit limit, so the free-per-day limit is re-checked from freePerDay(). Parallel asks use the same lock.
- The user id for the free count is passed in.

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
/** The database could not say what a member has used: the ask is refused, never counted as 0 (ticket #963, R5/R36). */
class AiCreditsUnavailable extends RuntimeException {}

final class AiCredits
{
    /** A reservation (a 'working' row) older than this many minutes no longer counts (ticket #963 brief). */
    public const RESERVE_MIN = 15;

>>>>>>> NEW
=== app/lib/AiCredits.php ===
<<<<<<< OLD
        try { $try('user', $uid, 'Your plan'); } catch (Throwable $e) {}
        try {
            require_once __DIR__ . '/Team.php';
            foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        } catch (Throwable $e) {}
        return $out;
=======
        try { $try('user', $uid, 'Your plan'); } catch (AiCreditsUnavailable $e) { throw $e; } catch (Throwable $e) {}
        try {
            require_once __DIR__ . '/Team.php';
            foreach (Team::listingsOf($pdo, $uid) as $id => $l) if ($l['role'] === 'owner') $try('listing', (int) $id, (string) $l['name']);
        } catch (AiCreditsUnavailable $e) { throw $e; } catch (Throwable $e) {}
        return $out;
>>>>>>> NEW
=== app/lib/AiCredits.php ===
<<<<<<< OLD
        $pots = self::pots($pdo, $uid);
        $cents = array_sum(array_column($pots, 'cents'));
        $spent = 0.0;
        try { $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6; } catch (Throwable $e) {}
        require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
        $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');
        $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0;
=======
        try {
            $pots = self::pots($pdo, $uid);
            $cents = array_sum(array_column($pots, 'cents'));
            $st = $pdo->prepare("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND created_by = ? AND created_at >= ?"); $st->execute([$uid, date('Y-m-01')]); $spent = (int) $st->fetchColumn() / 1e6;
            require_once __DIR__ . '/Thresholds.php';   // tuned in System Configuration → Thresholds & gates
            $cover = $cents / 100 * (float) Thresholds::get($pdo, 'ai_cover');
            $free = $pots ? max(0, self::freePerDay($pdo) - self::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'))) : 0;
        } catch (Throwable $e) {
            return ['pots' => [], 'funded' => false, 'free_left' => 0, 'spent' => 0.0, 'cover' => 0.0, 'next' => null, 'why' => 'unavailable', 'trial' => ''];   // fail closed: the ask is refused
        }
>>>>>>> NEW
=== app/lib/AiCredits.php ===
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
        try { return (bool) self::pots($pdo, $uid); } catch (AiCreditsUnavailable $e) { return false; }
    }

    /** Asks counted since $from: done ones, and reservations (working) younger than RESERVE_MIN. Throws AiCreditsUnavailable on a database error. */
    public static function count(PDO $pdo, string $where, array $args, string $from): int
    {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM " . Database::t('ai_jobs') . " WHERE kind IN ('topic_assist', 'item_write') AND status IN ('done', 'working') AND (status = 'done' OR created_at >= ?) AND " . $where . " AND created_at >= ?");
            $st->execute(array_merge([date('Y-m-d H:i:s', time() - self::RESERVE_MIN * 60)], $args, [$from]));
            return (int) $st->fetchColumn();
        }
        catch (Throwable $e) { throw new AiCreditsUnavailable('The AI credits can\'t be checked right now.', 0, $e); }
    }
>>>>>>> NEW

=== app/lib/AiClient.php ===
<<<<<<< OLD
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return 0.0; }
    }
=======
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return INF; }   // fail closed: unknown spend reads as over the cap (#963)
    }

    /** What an ask is reserved at, in micro-dollars, until it settles at its real cost (ticket #963 brief: a conservative estimate). */
    public const RESERVE_MICROS = 20000;
    /** Seconds to wait for the reservation lock (ticket #963 brief). */
    private const LOCK_WAIT = 5;
    public const UNAVAILABLE = 'The AI cap can\'t be checked right now: try again in a few minutes.';

    /**
     * Reserves one ask before it is made, so parallel asks can't together pass a pot's credits or the month's cap.
     * $charged: 'free' or a pot key ('user:<id>', 'listing:<id>'). Returns the 'working' row's id, or 0 when refused
     * (nothing left, over the cap, or the lock or database failed: fail closed).
     */
    public static function reserve(PDO $pdo, string $kind, int $refId, int $uid, string $charged, int $estMicros = 0): int
    {
        $est = $estMicros > 0 ? $estMicros : self::RESERVE_MICROS;
        $got = false;
        try {
            $st = $pdo->prepare('SELECT GET_LOCK(?, ?)'); $st->execute(['ai_reserve', self::LOCK_WAIT]);
            $got = (int) $st->fetchColumn() === 1;
            if (!$got) return 0;
            require_once __DIR__ . '/AiCredits.php';
            if ($charged === 'free') {
                $used = AiCredits::count($pdo, "created_by = ? AND charged_to = 'free'", [$uid], date('Y-m-d'));
                if ($used >= AiCredits::freePerDay($pdo)) return 0;
            } else {
                $pots = AiCredits::pots($pdo, $uid);
                if (($pots[$charged]['left'] ?? 0) <= 0) return 0;
            }
            $spent = self::monthUsd($pdo);
            if (is_infinite($spent) || $spent + $est / 1e6 > self::capUsd()) return 0;
            $pdo->prepare("INSERT INTO " . Database::t('ai_jobs') . " (kind, ref_id, status, attempts, charged_to, created_by, cost_micros, started_at) VALUES (?, ?, 'working', 1, ?, ?, ?, NOW())")
                ->execute([$kind, $refId, mb_substr($charged, 0, 20), $uid ?: null, $est]);
            return (int) $pdo->lastInsertId();
        } catch (Throwable $x) { error_log('ai reserve: ' . $x->getMessage()); return 0; }
        finally { if ($got) { try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(['ai_reserve']); } catch (Throwable) {} } }
    }

    /** Settles a reservation: 'done' with the real cost, or 'failed' (cost 0 when $r has none: the credit is released). */
    public static function settle(PDO $pdo, int $id, string $status, array $r): void
    {
        if ($id <= 0) return;
        try {
            $pdo->prepare('UPDATE ' . Database::t('ai_jobs') . ' SET status = ?, provider = ?, model = ?, result = ?, error = ?, tokens_in = ?, tokens_out = ?, cost_micros = ?, done_at = NOW() WHERE id = ?')
                ->execute([$status, (string) ($r['provider'] ?? 'claude'), (string) ($r['model'] ?? ''), isset($r['data']) ? json_encode($r['data'], JSON_UNESCAPED_UNICODE) : null,
                    mb_substr((string) ($r['error'] ?? ''), 0, 500), (int) ($r['in'] ?? 0), (int) ($r['out'] ?? 0), (int) ($r['micros'] ?? 0), $id]);
        } catch (Throwable $x) { error_log('ai settle: ' . $x->getMessage()); }
    }
>>>>>>> NEW
=== app/lib/AiClient.php ===
<<<<<<< OLD
            return ['today' => (int) $r['d'], 'month' => (int) $r['m'], 'usd' => (int) $r['c'] / 1e6];
        } catch (Throwable) { return ['today' => 0, 'month' => 0, 'usd' => 0.0]; }
=======
            return ['today' => (int) $r['d'], 'month' => (int) $r['m'], 'usd' => (int) $r['c'] / 1e6];
        } catch (Throwable) { return ['today' => PHP_INT_MAX, 'month' => PHP_INT_MAX, 'usd' => INF]; }   // fail closed: at every limit (#963)
>>>>>>> NEW
=== app/lib/AiClient.php ===
<<<<<<< OLD
        if (self::overCap($pdo)) return [false, 'The month\'s AI cap ($' . number_format(self::capUsd(), 2) . ') is reached: it starts again on the 1st.'];
=======
        if (is_infinite(self::monthUsd($pdo))) return [false, self::UNAVAILABLE];
        if (self::overCap($pdo)) return [false, 'The month\'s AI cap ($' . number_format(self::capUsd(), 2) . ') is reached: it starts again on the 1st.'];
>>>>>>> NEW

=== app/lib/AiAssist.php ===
<<<<<<< OLD
        if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan'
=======
        if (!$cr['next'] && $cr['why'] === 'unavailable') throw new RuntimeException('AI credits can\'t be checked right now: try again in a few minutes.');
        if (!$cr['next']) throw new InvalidArgumentException($cr['why'] === 'no_plan'
>>>>>>> NEW
=== app/lib/AiAssist.php ===
<<<<<<< OLD
        $r = self::write($pdo, $ask, $k);
        AiClient::record($pdo, 'topic_assist', (int) ($k['topic_id'] ?? 0), 'done', $r, $uid, (string) $cr['next']);   // counted against their free asks or credits
=======
        $resv = AiClient::reserve($pdo, 'topic_assist', (int) ($k['topic_id'] ?? 0), $uid, (string) $cr['next']);
        if ($resv <= 0) throw new RuntimeException('AI Assist can\'t take this ask right now (credits or the AI cap can\'t be confirmed): try again in a few minutes.');
        try { $r = self::write($pdo, $ask, $k); }
        catch (Throwable $x) { AiClient::settle($pdo, $resv, 'failed', ['error' => $x->getMessage()]); throw $x; }   // the reserved credit is released
        AiClient::settle($pdo, $resv, 'done', $r);   // counted against their free asks or credits
>>>>>>> NEW

=== app/lib/ItemWriter.php ===
<<<<<<< OLD
        if (!$cr['next']) return [false, $cr['why'] === 'no_plan'
=======
        if (!$cr['next'] && $cr['why'] === 'unavailable') return [false, 'AI credits can\'t be checked right now: try again in a few minutes.'];
        if (!$cr['next']) return [false, $cr['why'] === 'no_plan'
>>>>>>> NEW
=== app/lib/ItemWriter.php ===
<<<<<<< OLD
        try { $r = AiClient::claudeAsk($brief, ['type' => 'object', 'properties' => ['text' => ['type' => 'string']], 'required' => ['text'], 'additionalProperties' => false], (string) $c['model'], 0, 600); }
        catch (Throwable $x) { AiClient::record($pdo, 'item_write', 0, 'failed', ['error' => $x->getMessage()], $uid, 'free'); throw new RuntimeException('It couldn\'t be written right now: ' . $x->getMessage()); }
        AiClient::record($pdo, 'item_write', 0, 'done', $r, $uid, (string) $cr['next']);   // counted against their free asks or credits
=======
        $resv = AiClient::reserve($pdo, 'item_write', 0, $uid, (string) $cr['next']);
        if ($resv <= 0) throw new RuntimeException('It can\'t be written right now (credits or the AI cap can\'t be confirmed): try again in a few minutes.');
        try { $r = AiClient::claudeAsk($brief, ['type' => 'object', 'properties' => ['text' => ['type' => 'string']], 'required' => ['text'], 'additionalProperties' => false], (string) $c['model'], 0, 600); }
        catch (Throwable $x) { AiClient::settle($pdo, $resv, 'failed', ['error' => $x->getMessage()]); throw new RuntimeException('It couldn\'t be written right now: ' . $x->getMessage()); }   // the credit is released
        AiClient::settle($pdo, $resv, 'done', $r);   // counted against their free asks or credits
>>>>>>> NEW

QUESTIONS:
