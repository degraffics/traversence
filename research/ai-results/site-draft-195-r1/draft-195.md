PLAN:
- Stage 1 only: standalone, read-only. Nothing is posted, no connector or QuickBooks call (0166 §2, 0178 §4).
- Bookkeeper.php: add `exportRows(PDO,$from,$to)` beside `period()`. It returns `['rows' => [...], 'debit_micros', 'credit_micros', 'balanced' => bool]`. Each row is `[date, source table, ref, account, side, usd, tag]`, from order_ledger (money in, test orders left out as period() does), ai_jobs (cost_micros) and crawl_costs (usd_micros). Money in is a credit to `Sales` and money out is a debit to its service. Refund, chargeback and cancel rows go the other way, in the same ledger-kind sign convention period() uses for 'net'.
- The balanced-total check: the signed ledger rows must sum to period()'s `net` (charge + deposit − refund − chargeback + chargeback_reversed). The check also compares the exported money-out total with spendByMonth's total for the period. A difference gives `balanced=false`. Cancelled payments are exported as a debit tagged `cancelled`, so net matches.
- `flags()` gains an 'unbalanced period' flag, key `unbalanced:<month>`, per month in `$months`, from `exportRows`' check. It is found, never fixed, like the other flags.
- `entries()` gets optional `$month` (YYYY-MM) filter parameters (default `''`, existing callers unchanged).
- Console: a read-only "Export for your accountant (CSV)" GET link for a chosen period (a month selector). The export is handled at the top of `tv_admin_mod_money`, before any output: view permission checked, month validated against `Bookkeeper::months()`, `Bookkeeper::csv()` streamed with headers, then exit. Nothing is posted.
- Bookkeeper::csv() quotes fields containing comma, quote or newline, and prefixes a formula-leading `= + - @` text field with `'`. This is to keep it safe in a spreadsheet.
- The apply session adds the faq.md entry and the tools/bookkeeper-tests (export rows sum to period() totals, CSV escaping, no writes, no QuickBooks call), per the brief. Neither is changed here.
- Assumes: `Orders::KINDS` (given) is the ledger's kind list. `Orders::ready` and `Orders::hasCol` behave as `period()` already uses them. `order_ledger` has `created_at`, `kind`, `amount_cents`, `order_id`. `ai_jobs` has `created_at`, `provider`, `cost_micros`, `id`. `crawl_costs` has `at`, `service`, `usd_micros`.
- No Thresholds setting is added: the export has no limit, count or budget.

FILES:
app/lib/Bookkeeper.php @ e369aaba50d668ec
app/admin/bookkeeper-console.php @ 11096ea4d2053ce2

CHANGES:
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
    // ---- money out: our counts, by service and month -----------------------------------------------------------------------

    /** The crawler ledger's service names
=======
    /**
     * The accountant's export for a period: one row per money event, read only (no connector, nothing posted).
     * rows: [date, source table, ref, account, side (debit|credit), usd, tag]. Money in is a credit to Sales (a refund,
     * dispute or cancelled payment goes the other way); money out is a debit to its service. 'balanced' is true when the
     * signed order_ledger rows add up to period()'s net and the spend rows to spendByMonth's total (a person explains a
     * difference: flags(), 'unbalanced').
     */
    public static function exportRows(PDO $pdo, string $from, string $to): array
    {
        require_once __DIR__ . '/Orders.php';
        $rows = []; $inC = 0; $outC = 0; $netCents = 0; $spendMicros = 0;
        if (Orders::ready($pdo)) {
            $env = Orders::hasCol($pdo, 'qb_env');
            $real = $env ? " AND order_id IN (SELECT id FROM orders WHERE qb_env <> 'sandbox')" : '';
            $sign = ['charge' => 1, 'deposit' => 1, 'refund' => -1, 'chargeback' => -1, 'chargeback_reversed' => 1];
            $st = $pdo->prepare('SELECT id, created_at, kind, amount_cents, order_id FROM order_ledger WHERE created_at >= ? AND created_at < ?' . $real . ' ORDER BY created_at, id');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $k = (string) $r['kind'];
                if (!isset($sign[$k])) continue;   // credits given and used move no cash: not money in or out
                $c = (int) $r['amount_cents']; $netCents += $sign[$k] * $c;
                $rows[] = [substr((string) $r['created_at'], 0, 10), 'order_ledger', 'order ' . (int) $r['order_id'] . ' #' . (int) $r['id'], 'Sales', $sign[$k] > 0 ? 'credit' : 'debit', number_format($c / 100, 2, '.', ''), $k];
            }
            try {
                $st = $pdo->prepare('SELECT id, created_at, amount_cents, order_id FROM order_payment_cancels WHERE created_at >= ? AND created_at < ?' . $real . ' ORDER BY created_at, id');
                $st->execute([$from, $to]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $c = (int) $r['amount_cents']; $netCents -= $c;
                    $rows[] = [substr((string) $r['created_at'], 0, 10), 'order_payment_cancels', 'order ' . (int) $r['order_id'] . ' #' . (int) $r['id'], 'Sales', 'debit', number_format($c / 100, 2, '.', ''), 'cancelled'];
                }
            } catch (Throwable $x) {}
        }
        try {
            $st = $pdo->prepare('SELECT id, at, service, usd_micros FROM crawl_costs WHERE at >= ? AND at < ? ORDER BY at, id');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $co = self::companyOf((string) $r['service']); $m = (int) $r['usd_micros']; $spendMicros += $m;
                $rows[] = [substr((string) $r['at'], 0, 10), 'crawl_costs', '#' . (int) $r['id'], self::name($co !== '' ? $co : (string) $r['service']), 'debit', number_format($m / 1e6, 2, '.', ''), 'spend'];
            }
        } catch (Throwable $x) {}
        try {
            $st = $pdo->prepare('SELECT id, created_at, provider, cost_micros FROM ' . Database::t('ai_jobs') . ' WHERE created_at >= ? AND created_at < ? AND cost_micros > 0 ORDER BY created_at, id');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $m = (int) $r['cost_micros']; $spendMicros += $m;
                $rows[] = [substr((string) $r['created_at'], 0, 10), 'ai_jobs', '#' . (int) $r['id'], self::name((string) $r['provider'] === 'tavily' ? 'tavily' : 'anthropic'), 'debit', number_format($m / 1e6, 2, '.', ''), 'spend'];
            }
        } catch (Throwable $x) {}
        $p = self::period($pdo, $from, $to);
        $m0 = substr($from, 0, 7);
        $sp = self::spendByMonth($pdo, [$m0])['spend'][$m0] ?? [];
        $balanced = $netCents === $p['net'] && abs(array_sum($sp) - $spendMicros / 1e6) < 0.005;
        return ['rows' => $rows, 'net_cents' => $netCents, 'spend_usd' => $spendMicros / 1e6, 'balanced' => $balanced];
    }

    /** The export as CSV text. A field with a comma, quote or line break is quoted; one starting = + - @ is made safe for a spreadsheet. */
    public static function csv(array $rows): string
    {
        $out = "date,source,ref,account,side,usd,tag\r\n";
        foreach ($rows as $r) {
            $line = [];
            foreach ($r as $i => $f) {
                $f = (string) $f;
                if ($i !== 5 && $f !== '' && strpos('=+-@', $f[0]) !== false) $f = "'" . $f;
                if (preg_match('/[",\r\n]/', $f)) $f = '"' . str_replace('"', '""', $f) . '"';
                $line[] = $f;
            }
            $out .= implode(',', $line) . "\r\n";
        }
        return $out;
    }

    // ---- money out: our counts, by service and month -----------------------------------------------------------------------

    /** The crawler ledger's service names
>>>>>>> NEW
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
        // 6. with QuickBooks connected: payments here it can't match
=======
        // 5b. a period whose export doesn't balance against the period's totals
        foreach ($months as $m) {
            try {
                [$from, $to] = self::bounds($m);
                $x = self::exportRows($pdo, $from, $to);
                if (!$x['balanced']) $add('unbalanced:' . $m, $m, '', 0.0, 'The export for ' . self::monthWord($m) . ' doesn\'t balance',
                    'The money events listed for the accountant add up to ' . number_format($x['net_cents'] / 100, 2) . ' kept and $' . number_format($x['spend_usd'], 2) . ' out, which differs from the period totals shown here. Nothing is adjusted; a person explains it.', 'order_ledger, ai_jobs, crawl_costs');
            } catch (Throwable $e) {}
        }
        // 6. with QuickBooks connected: payments here it can't match
>>>>>>> NEW
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
    /** Entries people added (kind note or provider), newest first. */
    public static function entries(PDO $pdo, string $kind = ''): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM money_review_items WHERE ' . ($kind !== '' ? 'kind = ?' : "kind <> 'flag'") . ' ORDER BY id DESC LIMIT 500');
        $st->execute($kind !== '' ? [$kind] : []);
=======
    /** Entries people added (kind note or provider), newest first; $month (YYYY-MM) keeps only that period's. */
    public static function entries(PDO $pdo, string $kind = '', string $month = ''): array
    {
        self::ensure($pdo);
        $args = $kind !== '' ? [$kind] : [];
        $w = $kind !== '' ? 'kind = ?' : "kind <> 'flag'";
        if ($month !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) { $w .= ' AND month = ?'; $args[] = $month; }
        $st = $pdo->prepare('SELECT * FROM money_review_items WHERE ' . $w . ' ORDER BY id DESC LIMIT 500');
        $st->execute($args);
>>>>>>> NEW
=== app/admin/bookkeeper-console.php ===
<<<<<<< OLD
    $months = Bookkeeper::months();
    $spend = Bookkeeper::spendByMonth($pdo, $months);
=======
    $months = Bookkeeper::months();
    // the accountant's export: read only, nothing posted (streams before any page output)
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['bk_export'])) {
        $em = (string) $_GET['bk_export'];
        if (in_array($em, $months, true)) {
            $b = [$em . '-01 00:00:00', date('Y-m-01', strtotime($em . '-01 +1 month')) . ' 00:00:00'];
            $x = Bookkeeper::exportRows($pdo, $b[0], $b[1]);
            if (!headers_sent()) {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="bookkeeper-' . $em . '.csv"');
            }
            echo Bookkeeper::csv($x['rows']);
            exit;
        }
    }
    $spend = Bookkeeper::spendByMonth($pdo, $months);
>>>>>>> NEW
=== app/admin/bookkeeper-console.php ===
<<<<<<< OLD
    // out by service and month; the control ledger's and the worker's counts beside them
=======
    $exp = '';
    foreach ($months as $m) $exp .= '<a class="ak-b" href="?bk_export=' . $e($m) . '">' . $e(Bookkeeper::monthWord($m)) . '</a> ';
    $h .= '<div class="ak-card tv-bleed"><h3 style="margin:0 0 .2rem">Export for your accountant (CSV)</h3><p class="ak-note" style="margin:0 0 .4rem">One row per money event for the month you choose: date, source, reference, account, debit or credit, dollars, tag. Read only: nothing is posted anywhere.</p>' . $exp . '</div>';
    // out by service and month; the control ledger's and the worker's counts beside them
>>>>>>> NEW
