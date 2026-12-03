<?php
// app/lib/Bookkeeper.php — Back-Office → Money (/admin/backoffice/money), the standalone Bookkeeper (Work-queue #184,
// Jason, 2026-12-03). It works with no connector at all, from our own records, read only:
//   order_ledger (money in, as the Money reports bridge counted it), ai_jobs (cost_micros), crawl_costs, crawl_service_calls,
//   the service register's caps (Operations: decisions/0163 §1, 0173 §1) and the control ledger's counts (0171 §4).
// When QuickBooks is connected (Books::requirements' own test) it also says what isn't matched there; it never posts to it.
// What doesn't add up is listed for the Accounting Manager as a flag: the system finds, a person explains (0180 §4.1;
// 0178). Nothing here changes a ledger row, an order, a cap or a provider: the only rows it writes are its own review
// notes (money_review_items, money_review_log), each with who and when, also in the action log (Audit, 0102 §5).
// QuickBooks stays the books of record and there is no double-entry ledger of our own (decisions/0166's note).
// No money moves here and nothing is spent (R29, R36): every query is a SELECT on our own tables.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class Bookkeeper
{
    /** Who sees the section, and who writes its notes (System Configuration → Permissions can change either). The CFO's lane
     *  (Finance) and the Founder; Executives pass every rule (Access::can). ADR manager's check of 2026-12-03 on #184. */
    public const VIEW = ['backoffice.money.view', ['min' => 'staff', 'depts' => ['fin']]];
    public const REVIEW = ['backoffice.money.review', ['min' => 'manager', 'depts' => ['fin']]];
    /** Months shown in Money in & out by month: this one and the five before it. */
    public const MONTHS = 6;
    /** A review item's states: key => [word, tone]. A person sets each; the system only raises "Needs a look". */
    public const STATES = ['open' => ['Needs a look', 'bad'], 'explained' => ['Explained', 'ok'], 'accepted' => ['Accepted as it is', 'ok'], 'withdrawn' => ['Withdrawn', 'info']];
    /** The kinds of entry a person adds. */
    public const KINDS = ['note' => 'A note', 'provider' => 'The provider\'s own figure (a reconciliation entry)'];

    // ---- tables (its own; additive, app/migrations/2026-12-03_bookkeeper.sql makes the same) ------------------------------

    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS money_review_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_key VARCHAR(120) NOT NULL,
            kind VARCHAR(12) NOT NULL DEFAULT 'flag', month CHAR(7) NOT NULL DEFAULT '', service VARCHAR(40) NOT NULL DEFAULT '', amount_micros BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'open', note VARCHAR(1000) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '',
            at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', UNIQUE KEY item_key (item_key), KEY month (month)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS money_review_log (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_key VARCHAR(120) NOT NULL, at DATETIME NOT NULL,
            tz VARCHAR(64) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', what VARCHAR(40) NOT NULL DEFAULT '',
            before_v VARCHAR(255) NOT NULL DEFAULT '', after_v VARCHAR(255) NOT NULL DEFAULT '', note VARCHAR(1000) NOT NULL DEFAULT '', KEY item (item_key, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $done = true;
    }

    // ---- the months -------------------------------------------------------------------------------------------------------

    /** ['2026-12', '2026-11', …], newest first. */
    public static function months(int $n = self::MONTHS, ?string $now = null): array
    {
        $m0 = date('Y-m-01', $now !== null ? strtotime($now) : time()); $out = [];
        for ($i = 0; $i < $n; $i++) $out[] = date('Y-m', strtotime($m0 . ' -' . $i . ' month'));
        return $out;
    }

    private static function bounds(string $month): array
    {
        $from = $month . '-01';
        return [$from . ' 00:00:00', date('Y-m-01', strtotime($from . ' +1 month')) . ' 00:00:00'];
    }

    private static function usd($micros): float { return (int) $micros / 1e6; }

    // ---- connectors: standalone, or what's connected -----------------------------------------------------------------------

    /**
     * What's connected: ['standalone' => bool, 'lines' => [[name, on, words]]]. Standalone means no bookkeeping connector
     * is active: every figure is from our own records. QuickBooks counts as connected by Books::requirements' own test
     * (a connection that doesn't need reconnecting, or the mock in tests). The AI and crawler providers have no usage feed
     * (decisions/0163 §1, §7): their lines say "our count only".
     */
    public static function connectors(PDO $pdo): array
    {
        $qb = false; $env = '';
        try {
            if (is_file(__DIR__ . '/QuickBooksPay.php')) {
                require_once __DIR__ . '/QuickBooksPay.php';
                $env = QuickBooksPay::env();
                $c = QuickBooksPay::connection($pdo);
                $qb = $env === 'mock' || ($c && !QuickBooksPay::needsReconnect($c));
            }
        } catch (Throwable $x) { $qb = false; }
        $books = '';
        try { if (is_file(__DIR__ . '/Books.php')) { require_once __DIR__ . '/Books.php'; $books = Books::role($pdo, 'books'); } } catch (Throwable $x) {}
        $lines = [['QuickBooks Online', $qb, $qb ? 'Connected (' . $env . '): payments recorded here are checked against it below. Nothing is posted to it from this page.' : 'Not connected: the Bookkeeper works from our own records; nothing waits on it.'],
                  ['Outside services\' usage feeds', false, 'None connected: AI, web search, Places and Railway are our count only (decisions/0163 §1). A provider\'s own figure can be recorded below as a reconciliation entry.']];
        return ['standalone' => !$qb, 'quickbooks' => $qb, 'books' => $books, 'lines' => $lines];
    }

    // ---- money in: the order ledger (as the Money reports bridge counted it) -----------------------------------------------

    /**
     * A period's money from the order ledger, test orders left out: kind => [n, cents], 'tax' (on orders paid in it),
     * 'cancelled' (payments recorded and never processed, taken off: M2), 'net' (kept after refunds and disputes). The same
     * sums as the Money reports bridge (admin/ecommerce.php?sec=reports) showed, kept as they were.
     */
    public static function period(PDO $pdo, string $from, string $to): array
    {
        require_once __DIR__ . '/Orders.php';
        $k = array_fill_keys(array_keys(Orders::KINDS), ['n' => 0, 'c' => 0]);
        $k['tax'] = 0; $k['cancelled'] = 0; $k['net'] = 0;
        if (!Orders::ready($pdo)) return $k;
        $env = Orders::hasCol($pdo, 'qb_env');
        $real = $env ? " AND order_id IN (SELECT id FROM orders WHERE qb_env <> 'sandbox')" : '';
        $st = $pdo->prepare('SELECT kind, COUNT(*) AS n, COALESCE(SUM(amount_cents), 0) AS c FROM order_ledger WHERE created_at >= ? AND created_at < ?' . $real . ' GROUP BY kind');
        $st->execute([$from, $to]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($k[$r['kind']])) $k[$r['kind']] = ['n' => (int) $r['n'], 'c' => (int) $r['c']];
        $st = $pdo->prepare("SELECT COALESCE(SUM(tax_cents), 0) FROM orders WHERE paid_at >= ? AND paid_at < ? AND status <> 'void'" . ($env ? " AND qb_env <> 'sandbox'" : ''));
        $st->execute([$from, $to]);
        $k['tax'] = (int) $st->fetchColumn();
        try { $st = $pdo->prepare('SELECT COALESCE(SUM(amount_cents), 0) FROM order_payment_cancels WHERE created_at >= ? AND created_at < ?' . $real); $st->execute([$from, $to]); $k['cancelled'] = (int) $st->fetchColumn(); } catch (Throwable $x) {}
        $k['net'] = $k['charge']['c'] + $k['deposit']['c'] - $k['refund']['c'] - $k['chargeback']['c'] + $k['chargeback_reversed']['c'] - $k['cancelled'];
        return $k;
    }

    // ---- money out: our counts, by service and month -----------------------------------------------------------------------

    /** The crawler ledger's service names → the company card they belong to (OutsideServices::LEDGER; Claude's is anthropic). */
    private static function companyOf(string $svc): string
    {
        if ($svc === 'claude') return 'anthropic';
        if (is_file(__DIR__ . '/OutsideServices.php')) {
            require_once __DIR__ . '/OutsideServices.php';
            foreach (OutsideServices::LEDGER as $k => $names) if (in_array($svc, $names, true)) return $k;
        }
        return '';
    }

    /** A company card's name, else the key as it's recorded. */
    public static function name(string $k): string
    {
        if (is_file(__DIR__ . '/OutsideServices.php')) { require_once __DIR__ . '/OutsideServices.php'; if (isset(OutsideServices::COMPANIES[$k][0])) return (string) OutsideServices::COMPANIES[$k][0]; }
        return $k;
    }

    /**
     * Metered spend by our count, per month and company: month => company => usd, from crawl_costs (failed calls included,
     * as Costs counts them) and ai_jobs (Tavily's page reads are recorded there under provider tavily, as CrawlService::
     * spend reads them). A crawler ledger line no company card claims is kept under its own name and flagged.
     * Flat plans and email are this month's only (Operations::costs): their history isn't kept per month.
     */
    public static function spendByMonth(PDO $pdo, array $months): array
    {
        $out = array_fill_keys($months, []); $unmapped = array_fill_keys($months, []);
        if (!$months) return ['spend' => $out, 'unmapped' => $unmapped];
        [$from] = self::bounds(end($months)); [, $to] = self::bounds($months[0]);
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(at, '%Y-%m') m, service, COALESCE(SUM(usd_micros), 0) c FROM crawl_costs WHERE at >= ? AND at < ? GROUP BY m, service");
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!isset($out[$r['m']])) continue;
                $co = self::companyOf((string) $r['service']); $usd = self::usd($r['c']);
                if ($co === '') { $unmapped[$r['m']][(string) $r['service']] = ($unmapped[$r['m']][(string) $r['service']] ?? 0.0) + $usd; $co = (string) $r['service']; }
                $out[$r['m']][$co] = ($out[$r['m']][$co] ?? 0.0) + $usd;
            }
        } catch (Throwable $x) {}
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') m, provider, COALESCE(SUM(cost_micros), 0) c FROM " . Database::t('ai_jobs') . ' WHERE created_at >= ? AND created_at < ? GROUP BY m, provider');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!isset($out[$r['m']])) continue;
                $co = (string) $r['provider'] === 'tavily' ? 'tavily' : 'anthropic';
                $out[$r['m']][$co] = ($out[$r['m']][$co] ?? 0.0) + self::usd($r['c']);
            }
        } catch (Throwable $x) {}
        foreach ($out as &$bySvc) { $bySvc = array_filter($bySvc, fn ($v) => $v > 0); arsort($bySvc); }
        unset($bySvc);
        return ['spend' => $out, 'unmapped' => array_filter($unmapped)];
    }

    /**
     * This month by service against its cap (§1 first): [company => ['usd', 'caps' => [[what, used, cap, pct, unit, money]],
     * 'source']], from Operations::costs (the same total as System Configuration → Costs) and Operations::usage (the
     * register's caps: the one setting the code reads). ['total', 'revenue', 'covered', 'community'] beside it.
     */
    public static function thisMonth(PDO $pdo): array
    {
        $svc = []; $caps = []; $total = 0.0; $revenue = 0.0; $covered = true; $community = null; $ok = false;
        try {
            require_once __DIR__ . '/Operations.php';
            $c = Operations::costs($pdo); $svc = (array) $c['services']; $total = (float) $c['total']; $revenue = (float) $c['revenue']; $covered = (bool) $c['covered']; $community = $c['community'] ?? null;
            $caps = Operations::usage($pdo); $ok = true;
        } catch (Throwable $x) { error_log('bookkeeper this month: ' . $x->getMessage()); }
        if (!$ok) {   // the register can't be read: our own ledgers, this month, so the page still answers
            $m = date('Y-m'); $svc = self::spendByMonth($pdo, [$m])['spend'][$m] ?? []; $total = array_sum($svc);
        }
        $rows = [];
        foreach (array_unique(array_merge(array_keys($svc), array_keys($caps))) as $k) {
            $lines = [];
            foreach ($caps[$k] ?? [] as $u) if ((float) ($u['cap'] ?? 0) > 0 && empty($u['day'])) $lines[] = ['what' => (string) $u['what'], 'used' => (float) $u['used'], 'cap' => (float) $u['cap'], 'pct' => (int) $u['pct'], 'unit' => (string) $u['unit'], 'money' => (bool) $u['money']];
            if (!isset($svc[$k]) && !$lines) continue;
            $rows[$k] = ['usd' => (float) ($svc[$k] ?? 0.0), 'caps' => $lines, 'source' => 'Our count only'];
        }
        uasort($rows, fn ($a, $b) => $b['usd'] <=> $a['usd']);
        return ['rows' => $rows, 'total' => $total, 'revenue' => $revenue, 'covered' => $covered, 'community' => $community, 'register' => $ok];
    }

    /** The control ledger's counts by month (0171 §4; kept control_ledger_days, 90 by default): month => [calls, stored, updated, review, refused, failed]. */
    public static function controlCounts(PDO $pdo, array $months): array
    {
        $out = [];
        if (!$months) return $out;
        [$from] = self::bounds(end($months)); [, $to] = self::bounds($months[0]);
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(at, '%Y-%m') m, COUNT(*) n, COALESCE(SUM(n_stored), 0) s, COALESCE(SUM(n_updated), 0) u, COALESCE(SUM(n_review), 0) r, COALESCE(SUM(n_refused), 0) f, COALESCE(SUM(code >= 400), 0) bad FROM control_ledger WHERE at >= ? AND at < ? GROUP BY m");
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['m']] = ['calls' => (int) $r['n'], 'stored' => (int) $r['s'], 'updated' => (int) $r['u'], 'review' => (int) $r['r'], 'refused' => (int) $r['f'], 'failed' => (int) $r['bad']];
        } catch (Throwable $x) {}
        return $out;
    }

    /** The worker's calls by company and month (crawl_service_calls, kept 90 days): month => company => [calls, fails]. */
    public static function serviceCalls(PDO $pdo, array $months): array
    {
        $out = [];
        if (!$months) return $out;
        [$from] = self::bounds(end($months)); [, $to] = self::bounds($months[0]);
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(at, '%Y-%m') m, service, COALESCE(SUM(calls), 0) n, COALESCE(SUM(fails), 0) f FROM crawl_service_calls WHERE at >= ? AND at < ? GROUP BY m, service");
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['m']][(string) $r['service']] = [(int) $r['n'], (int) $r['f']];
        } catch (Throwable $x) {}
        return $out;
    }

    // ---- what doesn't add up: flags for the Accounting Manager -------------------------------------------------------------

    /**
     * Every flag the records raise now, newest month first: [key => ['key', 'month', 'service', 'usd', 'what', 'why', 'source']].
     * Found, never fixed: each is a line for a person to explain or accept (0180 §4.1). Keys are stable, so a person's
     * status and notes stay with the flag while it's still true; a flag the records no longer raise drops off, its history kept.
     *   gap:<svc>:<month>       a provider's own figure (a reconciliation entry a person recorded) differs from our count:
     *                           the difference is unattributed (e.g. an API drawdown our records don't explain)
     *   unmapped:<svc>:<month>  spend in the crawler's ledger under a name no company card claims
     *   nocost:<co>:<month>     the worker's calls to a paid company, with no cost recorded for it that month
     *   overcap:<co>:<month>    this month's spend past a dollar cap in the register
     *   uncovered:<month>       this month's spend past last month's revenue (no income, no expense: R36)
     *   unmatched-qb:<month>    with QuickBooks connected: payments recorded here with no QuickBooks reference
     */
    public static function flags(PDO $pdo, ?array $months = null, ?array $spend = null, ?array $now = null): array
    {
        $months = $months ?? self::months();
        $sp = $spend ?? self::spendByMonth($pdo, $months);
        $flags = [];
        $add = function (string $key, string $month, string $svc, float $usd, string $what, string $why, string $source) use (&$flags) {
            $flags[$key] = ['key' => $key, 'month' => $month, 'service' => $svc, 'usd' => round($usd, 2), 'what' => $what, 'why' => $why, 'source' => $source];
        };
        // 1. a provider's figure against our count
        foreach (self::entries($pdo, 'provider') as $e) {
            if ($e['status'] === 'withdrawn') continue;
            $m = (string) $e['month']; $s = (string) $e['service'];
            $ours = (float) (isset($sp['spend'][$m]) ? ($sp['spend'][$m][$s] ?? 0.0) : (self::spendByMonth($pdo, [$m])['spend'][$m][$s] ?? 0.0));
            $theirs = self::usd($e['amount_micros']); $gap = round($theirs - $ours, 2);
            if (abs($gap) < 0.01) continue;
            $add('gap:' . $s . ':' . $m, $m, $s, $gap, ($gap > 0 ? 'Unattributed: $' . number_format($gap, 2) . ' more at ' : 'Our count is $' . number_format(-$gap, 2) . ' more than ') . self::name($s) . ' for ' . self::monthWord($m),
                 self::name($s) . '\'s own figure is $' . number_format($theirs, 2) . ' (recorded by ' . ($e['who'] !== '' ? $e['who'] : 'a person') . '); our records count $' . number_format($ours, 2) . '. Nothing here explains the difference.', 'Reconciliation entry against ' . ($s === 'anthropic' ? 'ai_jobs (cost_micros)' : 'crawl_costs and ai_jobs'));
        }
        // 2. spend no company card claims
        foreach ($sp['unmapped'] as $m => $bySvc) foreach ($bySvc as $s => $usd) if ($usd > 0)
            $add('unmapped:' . $s . ':' . $m, $m, $s, $usd, 'Spend under "' . $s . '" belongs to no service card (' . self::monthWord($m) . ')', 'The crawler\'s ledger has $' . number_format($usd, 2) . ' under a name no card in the Service register claims, so it counts against no cap.', 'crawl_costs');
        // 3. calls to a paid company with no cost recorded
        $calls = self::serviceCalls($pdo, $months);
        $paid = [];
        if (is_file(__DIR__ . '/OutsideServices.php')) { require_once __DIR__ . '/OutsideServices.php'; $paid = array_keys(OutsideServices::LEDGER); }
        foreach ($calls as $m => $byCo) foreach ($byCo as $co => [$n, $f]) {
            if (!in_array($co, $paid, true) || $n - $f <= 0 || ($sp['spend'][$m][$co] ?? 0.0) > 0) continue;
            $add('nocost:' . $co . ':' . $m, $m, $co, 0.0, number_format($n - $f) . ' calls to ' . self::name($co) . ' with no cost recorded (' . self::monthWord($m) . ')', 'The worker reported these calls (crawl_service_calls) but the cost ledger has nothing for ' . self::name($co) . ' that month: a price may be missing, or the calls were free.', 'crawl_service_calls against crawl_costs');
        }
        // 4 and 5. this month: past a dollar cap; spend not covered by revenue
        $tm = $now ?? self::thisMonth($pdo); $m0 = $months[0];
        foreach ($tm['rows'] as $co => $r) foreach ($r['caps'] as $c) if ($c['money'] && $c['cap'] > 0 && $c['used'] > $c['cap'])
            $add('overcap:' . $co . ':' . $m0, $m0, $co, $c['used'] - $c['cap'], self::name($co) . ' is past its cap this month', $c['what'] . ': $' . number_format($c['used'], 2) . ' against a cap of $' . number_format($c['cap'], 2) . '. The cap is the Service register\'s; nothing here changes it.', 'The Service register (decisions/0163 §1)');
        if (!$tm['covered'] && $tm['total'] > 0)
            $add('uncovered:' . $m0, $m0, '', $tm['total'] - $tm['revenue'], 'This month\'s spend isn\'t covered by revenue', 'Spent $' . number_format($tm['total'], 2) . ' this month against $' . number_format($tm['revenue'], 2) . ' of revenue last month: no income, no expense (R36).', 'Costs (decisions/0163 §2)');
        // 6. with QuickBooks connected: payments here it can't match
        $con = self::connectors($pdo);
        if ($con['quickbooks']) {
            try {
                require_once __DIR__ . '/Orders.php';
                $env = Orders::hasCol($pdo, 'qb_env');
                foreach ($months as $m) {
                    [$from, $to] = self::bounds($m);
                    $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(amount_cents), 0) c FROM order_ledger WHERE kind IN ('charge', 'deposit', 'refund') AND (qb_ref IS NULL OR qb_ref = '') AND created_at >= ? AND created_at < ?" . ($env ? " AND order_id IN (SELECT id FROM orders WHERE qb_env <> 'sandbox')" : ''));
                    $st->execute([$from, $to]); $r = $st->fetch(PDO::FETCH_ASSOC);
                    if ((int) $r['n'] > 0) $add('unmatched-qb:' . $m, $m, 'quickbooks', (int) $r['c'] / 100, (int) $r['n'] . ' payment' . ((int) $r['n'] === 1 ? '' : 's') . ' recorded here with no QuickBooks reference (' . self::monthWord($m) . ')', 'QuickBooks is the books of record (decisions/0166\'s note): each payment, deposit or refund recorded on an order should carry its QuickBooks reference. Open the order to see it; nothing is posted from here.', 'order_ledger.qb_ref');
                }
            } catch (Throwable $x) {}
        }
        return $flags;
    }

    public static function monthWord(string $m): string { return date('F Y', (int) strtotime($m . '-01')); }

    // ---- a person's review: notes, reconciliation entries, a flag's status --------------------------------------------------

    /** Entries people added (kind note or provider), newest first. */
    public static function entries(PDO $pdo, string $kind = ''): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM money_review_items WHERE ' . ($kind !== '' ? 'kind = ?' : "kind <> 'flag'") . ' ORDER BY id DESC LIMIT 500');
        $st->execute($kind !== '' ? [$kind] : []);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** A flag's or entry's stored review (status, note, who, when), or null while nobody has touched it. */
    public static function review(PDO $pdo, string $key): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM money_review_items WHERE item_key = ?'); $st->execute([$key]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Its history, newest first. */
    public static function history(PDO $pdo, string $key, int $n = 20): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM money_review_log WHERE item_key = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $n))); $st->execute([$key]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** The flags with their review merged, open first: flag + ['status', 'note', 'who', 'at', 'tz']. */
    public static function items(PDO $pdo, ?array $flags = null): array
    {
        $flags = $flags ?? self::flags($pdo);
        $out = [];
        foreach ($flags as $k => $f) {
            $r = self::review($pdo, $k);
            $out[$k] = $f + ['status' => $r ? (string) $r['status'] : 'open', 'note' => $r ? (string) $r['note'] : '', 'who' => $r ? (string) $r['who'] : '', 'at' => $r ? (string) $r['at'] : '', 'tz' => $r ? (string) $r['tz'] : ''];
        }
        uasort($out, fn ($a, $b) => [$a['status'] !== 'open', $b['month'], $a['key']] <=> [$b['status'] !== 'open', $a['month'], $b['key']]);
        return $out;
    }

    private static function clean(string $s, int $n): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s)), 0, $n);
    }

    private static function log(PDO $pdo, string $key, string $what, string $before, string $after, string $note, int $uid, string $who, string $tz): void
    {
        $pdo->prepare('INSERT INTO money_review_log (item_key, at, tz, uid, who, what, before_v, after_v, note) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$key, $tz, $uid, $who, $what, mb_substr($before, 0, 255), mb_substr($after, 0, 255), $note]);
        try {
            if (!class_exists('Audit', false) && is_file(__DIR__ . '/Team.php')) require_once __DIR__ . '/Team.php';
            if (class_exists('Audit', false)) Audit::log($pdo, ['user' => $uid ?: null, 'route' => 'admin', 'action' => 'backoffice.money.review', 'detail' => $key . ': ' . $what . ($after !== '' ? ' → ' . $after : '')]);
        } catch (Throwable $x) {}
    }

    /**
     * A flag's status set by a person, with a note (required for Explained and Accepted as it is). Only a flag the records
     * raise now, or an entry, can be set. Returns the words for the notice.
     */
    public static function setStatus(PDO $pdo, string $key, string $status, string $note, int $uid, string $who, string $tz = '', ?array $flags = null): string
    {
        self::ensure($pdo);
        if (!isset(self::STATES[$status])) throw new RuntimeException('Choose one of: ' . implode(', ', array_column(self::STATES, 0)) . '.');
        $who = self::clean($who, 80); $note = self::clean($note, 1000); $tz = self::clean($tz, 64);
        if ($uid <= 0 || $who === '') throw new RuntimeException('Sign in with your staff login first.');
        $cur = self::review($pdo, $key);
        $flag = ($flags ?? self::flags($pdo))[$key] ?? null;
        if (!$flag && !($cur && $cur['kind'] !== 'flag')) throw new RuntimeException('That item isn\'t raised any more: nothing to set.');
        if (in_array($status, ['explained', 'accepted'], true) && $note === '') throw new RuntimeException('Say why in the note: it\'s kept with the item for the Accounting Manager.');
        if ($status === 'withdrawn' && !($cur && $cur['kind'] !== 'flag')) throw new RuntimeException('Only an entry a person added can be withdrawn; a flag is explained or accepted.');
        $before = $cur ? (string) $cur['status'] : 'open';
        if ($cur) $pdo->prepare('UPDATE money_review_items SET status = ?, note = ?, uid = ?, who = ?, at = UTC_TIMESTAMP(), tz = ? WHERE item_key = ?')->execute([$status, $note !== '' ? $note : (string) $cur['note'], $uid, $who, $tz, $key]);
        else $pdo->prepare("INSERT INTO money_review_items (item_key, kind, month, service, amount_micros, status, note, uid, who, at, tz) VALUES (?, 'flag', ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
            ->execute([$key, (string) $flag['month'], (string) $flag['service'], (int) round((float) $flag['usd'] * 1e6), $status, $note, $uid, $who, $tz]);
        self::log($pdo, $key, 'status', self::STATES[$before][0] ?? $before, self::STATES[$status][0], $note, $uid, $who, $tz);
        return 'Saved: ' . self::STATES[$status][0] . '. It\'s in the item\'s history with your name.';
    }

    /**
     * A note or a provider's own figure, added by a person. A provider figure needs its service and month and an amount;
     * a second one for the same service and month replaces the figure (the old one kept in its history), never adds.
     */
    public static function addEntry(PDO $pdo, string $kind, string $service, string $month, string $amount, string $note, int $uid, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        if (!isset(self::KINDS[$kind])) throw new RuntimeException('Choose a note or the provider\'s figure.');
        $who = self::clean($who, 80); $note = self::clean($note, 1000); $tz = self::clean($tz, 64);
        $service = strtolower(self::clean($service, 40)); $month = self::clean($month, 7);
        if ($uid <= 0 || $who === '') throw new RuntimeException('Sign in with your staff login first.');
        if ($month !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) throw new RuntimeException('Choose the month it\'s for.');
        if ($service !== '' && !preg_match('/^[a-z0-9_-]{1,40}$/', $service)) throw new RuntimeException('Choose the service it\'s for.');
        $a = trim(str_replace([',', '$', ' '], '', $amount));
        if ($a !== '' && !preg_match('/^-?\d{1,9}(\.\d{1,6})?$/', $a)) throw new RuntimeException('Write the amount in dollars, like 9.60.');
        $micros = $a === '' ? 0 : (int) round((float) $a * 1e6);
        if ($kind === 'provider') {
            if ($service === '' || $month === '' || $a === '') throw new RuntimeException('A provider\'s figure needs its service, its month and the amount the provider shows.');
            $key = 'provider:' . $service . ':' . $month; $cur = self::review($pdo, $key);
            if ($cur) {
                $pdo->prepare("UPDATE money_review_items SET amount_micros = ?, note = ?, status = 'open', uid = ?, who = ?, at = UTC_TIMESTAMP(), tz = ? WHERE item_key = ?")->execute([$micros, $note, $uid, $who, $tz, $key]);
                self::log($pdo, $key, 'figure', '$' . number_format(self::usd($cur['amount_micros']), 2), '$' . number_format(self::usd($micros), 2), $note, $uid, $who, $tz);
                return 'Saved: ' . self::name($service) . '\'s figure for ' . self::monthWord($month) . ' is now $' . number_format(self::usd($micros), 2) . ' (the old one is in its history).';
            }
        } else {
            if ($note === '') throw new RuntimeException('Write the note.');
            $key = 'note:' . bin2hex(random_bytes(6));
        }
        $pdo->prepare("INSERT INTO money_review_items (item_key, kind, month, service, amount_micros, status, note, uid, who, at, tz) VALUES (?, ?, ?, ?, ?, 'open', ?, ?, ?, UTC_TIMESTAMP(), ?)")
            ->execute([$key, $kind, $month, $service, $micros, $note, $uid, $who, $tz]);
        self::log($pdo, $key, $kind === 'provider' ? 'figure' : 'note', '', $kind === 'provider' ? '$' . number_format(self::usd($micros), 2) : '', $note, $uid, $who, $tz);
        return $kind === 'provider' ? 'Saved: ' . self::name($service) . '\'s figure for ' . self::monthWord($month) . '. Any difference from our count is flagged below.' : 'Saved: your note, with your name.';
    }
}
