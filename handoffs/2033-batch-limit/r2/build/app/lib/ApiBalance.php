<?php
// app/lib/ApiBalance.php — the real API balance and what is set aside from it (#1126 r3; decisions/0183 §4.2–4.4).
//
// Anthropic has no balance endpoint the site can read (#1126 move 10353), so the balance is Jason's own dated reading of the console
// (promotional credit left and when it expires, purchased credit left, auto-reload on or off) minus the spend the site has logged since
// it, the promotional credit spent first while it lasts (0183 §4.2). The first reading (Jason, about 10:15 UTC on 2026-12-12, through the
// CEO, move 10354's day) is recorded by app/migrations/2026-12-12_api_balance_reading_1126.sql; a new one is entered on Thresholds & gates
// (API balance) in seconds and counts at once.
//   - The spend since a reading: the site's own AI (ai_jobs.cost_micros, the AI cap's ledger) and the Batch API (ai_batches: cost, else the
//     estimate it reserved), both on the site's own key. Task calls run on the Max plan, not this balance; tools/batch/batch.py's jobs are
//     on the API credit but logged in git (research/ai-results), not here, so they show only in the next reading.
//   - The floor (Thresholds api_floor_usd, $2 by default, 0183 §4.3) is never spent: at it, the site's AI features and Batch sends stop
//     (AiClient::allow, BatchRun::send), said as why, and a ticket opens in the CFO's lane (FlowGuard::money). A new reading above it
//     lifts the stop at once; the ticket closes by itself.
//   - The earmarks are the allocations the system already holds (0183 §4.4; never asked of the Founder): the site AI's month
//     (Thresholds ai_month_usd) and the Batch API's month (BatchRun::limitUsd: batch_month_usd, or what the Console limit console_month_usd leaves after the AI, whichever is less; #2033), each what is left of it this month. When they add up to
//     more than the balance above the floor, a ticket opens in the CFO's lane (spend goes by priority, the CFO's call); it closes by itself
//     once they fit.
// Nothing here goes to the Founder (move 10368): a trip is its lane's.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class ApiBalance
{
    public const READINGS = 'api_balance_readings';   // search_index_state: [{promo, promo_expires, purchased, auto_reload, at, by}], newest last
    public const FLOOR = 'api_floor_usd';
    /** A test's clock (unix seconds); null is now. */
    public static ?int $now = null;
    private static array $memo = [];

    public static function now(): int { return self::$now ?? time(); }
    public static function forget(): void { self::$memo = []; }
    /** What a request measured holds a minute at most (a long job reads the balance again; R38: no stale stop). */
    private static function fresh(): void { if ((self::$memo['t'] ?? 0) < time() - 60) self::$memo = ['t' => time()]; }

    /** The readings, oldest first by their own time; [] when none is recorded (then the balance is unknown and stops nothing). */
    public static function readings(PDO $pdo): array
    {
        $r = null;
        try { require_once __DIR__ . '/SearchIndex.php'; $r = json_decode((string) SearchIndex::state($pdo, self::READINGS), true); } catch (Throwable $x) {}
        $r = is_array($r) ? array_values(array_filter($r, fn ($x) => is_array($x) && isset($x['promo'], $x['purchased'], $x['at']))) : [];
        usort($r, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));
        return $r;
    }

    /** A new console reading: recorded; the balance, the floor and the earmarks follow it at once. Returns it as stored. */
    public static function addReading(PDO $pdo, float $promo, ?int $promoExpires, float $purchased, bool $autoReload, string $by, ?int $at = null): array
    {
        if ($promo < 0 || $purchased < 0 || $promo > 100000 || $purchased > 100000) throw new InvalidArgumentException('Credit left is a dollar amount, 0 or more.');
        $at = $at ?? self::now();
        if ($at > self::now() + 300 || $at < self::now() - 30 * 86400) throw new InvalidArgumentException('A reading\'s time is within the last 30 days.');
        if ($promo > 0 && $promoExpires === null) {   // the promotional credit's expiry carries over from the last reading that named one
            foreach (array_reverse(self::readings($pdo)) as $o) if (!empty($o['promo_expires'])) { $promoExpires = (int) strtotime($o['promo_expires'] . ' UTC'); break; }
        }
        $r = ['promo' => round($promo, 2), 'promo_expires' => $promoExpires ? gmdate('Y-m-d H:i:s', $promoExpires) : null, 'purchased' => round($purchased, 2),
              'auto_reload' => $autoReload, 'at' => gmdate('Y-m-d H:i:s', $at), 'by' => mb_substr($by, 0, 80)];
        $all = array_slice(array_merge(self::readings($pdo), [$r]), -20);
        require_once __DIR__ . '/SearchIndex.php';
        SearchIndex::setState($pdo, self::READINGS, json_encode($all));
        self::$memo = [];
        try { require_once __DIR__ . '/FlowGuard.php'; FlowGuard::money($pdo, self::report($pdo)); } catch (Throwable $x) { error_log('api balance guard: ' . $x->getMessage()); }   // a stop it lifts, lifts now
        return $r;
    }

    /** The logged spend on the site's key in [$from, $to): ['usd', 'ai', 'batch']. Never throws. */
    public static function spent(PDO $pdo, int $from, int $to): array
    {
        $k = $from . '-' . $to; if (isset(self::$memo['s' . $k])) return self::$memo['s' . $k];
        $f = gmdate('Y-m-d H:i:s', $from); $t = gmdate('Y-m-d H:i:s', $to); $ai = 0.0; $bt = 0.0;
        try { $st = $pdo->prepare('SELECT COALESCE(SUM(cost_micros), 0) FROM ' . Database::t('ai_jobs') . ' WHERE created_at >= ? AND created_at < ?'); $st->execute([$f, $t]); $ai = (int) $st->fetchColumn() / 1e6; } catch (Throwable $x) {}
        try { $st = $pdo->prepare('SELECT COALESCE(SUM(COALESCE(cost_micros, est_micros)), 0) FROM ' . Database::t('ai_batches') . ' WHERE created_at >= ? AND created_at < ?'); $st->execute([$f, $t]); $bt = (int) $st->fetchColumn() / 1e6; } catch (Throwable $x) {}
        return self::$memo['s' . $k] = ['usd' => round($ai + $bt, 4), 'ai' => round($ai, 4), 'batch' => round($bt, 4)];
    }

    /** The floor under the balance, never spent (Thresholds api_floor_usd; 0183 §4.3: $2 by default). */
    public static function floor(PDO $pdo): float
    {
        try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, self::FLOOR); return $v === null ? 2.0 : max(0.0, (float) $v); } catch (Throwable $x) { return 2.0; }
    }

    /** The allocations set aside from the balance (0183 §4.4): [[key, what, alloc, spent, left]], this month. Never throws. */
    public static function earmarks(PDO $pdo): array
    {
        $out = [];
        try { require_once __DIR__ . '/AiClient.php'; $c = AiClient::capUsd(); $s = AiClient::monthUsd($pdo); $out[] = ['key' => 'ai_month_usd', 'what' => 'The site\'s own AI this month (Thresholds ai_month_usd)', 'alloc' => $c, 'spent' => round($s, 2), 'left' => round(max(0.0, $c - $s), 2)]; } catch (Throwable $x) {}
        try { require_once __DIR__ . '/BatchRun.php'; $c = BatchRun::limitUsd($pdo); $s = BatchRun::monthMicros($pdo) / 1e6; $out[] = ['key' => 'batch', 'what' => 'The Batch API this month (batch_month_usd, within the Console limit console_month_usd)', 'alloc' => $c, 'spent' => round($s, 2), 'left' => round(max(0.0, $c - $s), 2)]; } catch (Throwable $x) {}
        return $out;
    }

    /**
     * The balance now: ['known', 'reading', 'spent', 'promo_left', 'promo_expired', 'purchased_left', 'balance', 'floor', 'available',
     * 'earmarks', 'earmarked', 'over', 'stop' (why the site's AI and batches stop now, else '')]. Never throws.
     */
    public static function report(PDO $pdo): array
    {
        self::fresh(); if (isset(self::$memo['report'])) return self::$memo['report'];
        $now = self::now(); $floor = self::floor($pdo);
        $out = ['known' => false, 'reading' => null, 'spent' => 0.0, 'promo_left' => 0.0, 'promo_expired' => false, 'purchased_left' => 0.0, 'balance' => null,
                'floor' => $floor, 'available' => null, 'earmarks' => self::earmarks($pdo), 'earmarked' => 0.0, 'over' => false, 'stop' => ''];
        $out['earmarked'] = round(array_sum(array_column($out['earmarks'], 'left')), 2);
        $all = self::readings($pdo); $r = $all ? end($all) : null;
        if (!$r) return self::$memo['report'] = $out;
        $at = (int) strtotime($r['at'] . ' UTC'); $exp = !empty($r['promo_expires']) ? (int) strtotime($r['promo_expires'] . ' UTC') : 0;
        // the promotional credit is spent first while it lasts (0183 §4.2); what it can't cover, and everything after it expires, comes off the purchased credit
        $cut = $exp > 0 ? max($at, min($now + 1, $exp)) : $now + 1;
        $before = self::spent($pdo, $at, $cut)['usd']; $after = $cut <= $now ? self::spent($pdo, $cut, $now + 1)['usd'] : 0.0;
        $promo = (float) $r['promo']; $expired = $exp > 0 && $exp <= $now;
        $promoLeft = $expired ? 0.0 : max(0.0, $promo - $before);
        $purchLeft = (float) $r['purchased'] - max(0.0, $before - $promo) - $after;
        $bal = round($promoLeft + $purchLeft, 2);
        $out = array_merge($out, ['known' => true, 'reading' => $r, 'spent' => round($before + $after, 2), 'promo_left' => round($promoLeft, 2), 'promo_expired' => $expired,
            'purchased_left' => round($purchLeft, 2), 'balance' => $bal, 'available' => round($bal - $floor, 2)]);
        $out['over'] = $out['earmarked'] > $out['available'] + 0.005;
        if ($out['available'] <= 0) $out['stop'] = sprintf('paused: the API balance is $%.2f, at or under its floor of $%.2f (Thresholds api_floor_usd; decisions/0183 §4.3): the site\'s AI and Batch sends wait for a new console reading above it (Thresholds & gates → API balance)', $bal, $floor);
        return self::$memo['report'] = $out;
    }

    /**
     * '' while the site may spend on its key, else why not (AiClient::allow, BatchRun::send). Reaching the floor, or allocations over the
     * balance, opens (or keeps) one ticket in the CFO's lane; once it clears, the ticket closes by itself (FlowGuard::money). Never throws.
     */
    public static function stopWhy(PDO $pdo): string
    {
        self::fresh(); if (array_key_exists('why', self::$memo)) return self::$memo['why'];
        $r = self::report($pdo);
        if ($r['known']) { try { require_once __DIR__ . '/FlowGuard.php'; FlowGuard::money($pdo, $r); } catch (Throwable $x) { error_log('api balance guard: ' . $x->getMessage()); } }
        return self::$memo['why'] = (string) $r['stop'];
    }
}
