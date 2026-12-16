PLAN:
- Bookkeeper.php: add `exportRows(PDO $pdo, string $from, string $to): array` beside `period()`. It reads three sources: order_ledger (money in; refunds/chargebacks as the opposite side), ai_jobs (cost_micros), and crawl_costs (usd_micros), all SELECT-only. It returns `['rows' => [...], 'balanced' => bool, 'diff_cents' => int]`. Each row is date, source table, ref, account, debit/credit, USD and tag.
- Balanced-total check: the export's order_ledger rows (test orders left out, same filter as `period()`) are summed per kind and compared with `period()`'s per-kind cents (charge, deposit, refund, chargeback, chargeback_reversed, cancelled). A difference means "unbalanced period".
- Cancels: `period()` subtracts order_payment_cancels, so the export also emits those as rows (source table order_payment_cancels, credit-side tag "cancelled"). Without them the check could never reconcile.
- Bookkeeper.php: add `exportCsv(array $rows): string`, with CSV escaping and a guard against a leading `= + - @` (formula injection), prefixed with an apostrophe.
- `flags()` gains an `unbalanced:<month>` flag for each month where `exportRows(...)['balanced']` is false. It is in the existing `$add` pattern and has no side effects.
- `entries()` gets an optional period filter `$month = ''` (a "YYYY-MM"); the existing calls `entries($pdo, 'provider')` and `entries($pdo)` still work.
- Console: a read-only "Export for your accountant (CSV)" GET form (month select) on tv_admin_mod_money. It sits before the POST handler's HTML is built and streams the CSV, with `Content-Type: text/csv` and `Content-Disposition`, then exits. It needs the VIEW permission only, which the early return already enforces. No Claude or QuickBooks call is made and nothing is written.
- Assumes: Orders::KINDS has the keys charge, deposit, refund, chargeback, chargeback_reversed, credit_issued, as `period()` uses them.
- Assumes: order_ledger has columns order_id, kind, amount_cents, created_at, and an id usable as ref.
- Assumes: order_payment_cancels has order_id, amount_cents, created_at.
- Assumes: ai_jobs has an id column, plus provider, created_at and cost_micros (the last three are used by `spendByMonth`).
- Assumes: crawl_costs has an id column, plus at, service and usd_micros (the last three are used by `spendByMonth`).
- Assumes: the console runs before any output is sent, so headers can still be set. If tv_admin_mod_money's caller has already started output, the download will fail; that is checked when the apply session runs the code.
- Per R3 and 0166 note, no double-entry ledger or posting is added; "debit/credit" is a column label on a single-entry export.
- The apply session adds tools/bookkeeper-tests and the faq entry (not drafted here).

FILES:
app/lib/Bookkeeper.php @ e369aaba50d668ec
app/admin/bookkeeper-console.php @ 11096ea4d2053ce2

CHANGES:
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
    // ---- money out: our counts, by service and month -----------------------------------------------------------------------
=======
    // ---- export for an accountant: one row per money event, read only (Work-queue #195 stage 1; decisions/0166 §2, 0178 §4) ----

    /**
     * One row per money event in [from, to): ['date', 'source', 'ref', 'account', 'side', 'usd', 'tag'], from order_ledger
     * (test orders left out, as period() does), order_payment_cancels, ai_jobs and crawl_costs. Plus 'balanced': the export's
     * order-ledger sums agree with period()'s per-kind totals ('diff_cents' is the difference). SELECTs only; nothing posted.
     * Single entry: 'side' says which way money moved (in = debit to our bank, out = credit), not a double-entry posting.
     */
    public static function exportRows(PDO $pdo, string $from, string $to): array
    {
        require_once __DIR__ . '/Orders.php';
        $rows = []; $sum = []; $cancelled = 0;
        if (Orders::ready($pdo)) {
            $env = Orders::hasCol($pdo, 'qb_env');
            $real = $env ? " AND order_id IN (SELECT id FROM orders WHERE qb_env <> 'sandbox')" : '';
            $in = ['charge' => 1, 'deposit' => 1, 'chargeback_reversed' => 1];
            $st = $pdo->prepare('SELECT id, kind, order_id, amount_cents, created_at FROM order_ledger WHERE created_at >= ? AND created_at < ?' . $real . ' ORDER BY created_at, id');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $k = (string) $r['kind']; $c = (int) $r['amount_cents'];
                $sum[$k] = ($sum[$k] ?? 0) + $c;
                $rows[] = ['date' => (string) $r['created_at'], 'source' => 'order_ledger', 'ref' => 'L' . $r['id'] . '/order ' . $r['order_id'], 'account' => 'Sales', 'side' => isset($in[$k]) ? 'debit' : 'credit', 'usd' => number_format($c / 100, 2, '.', ''), 'tag' => $k];
            }
            try {
                $st = $pdo->prepare('SELECT id, order_id, amount_cents, created_at FROM order_payment_cancels WHERE created_at >= ? AND created_at < ?' . $real . ' ORDER BY created_at, id');
                $st->execute([$from, $to]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $c = (int) $r['amount_cents']; $cancelled += $c;
                    $rows[] = ['date' => (string) $r['created_at'], 'source' => 'order_payment_cancels', 'ref' => 'C' . $r['id'] . '/order ' . $r['order_id'], 'account' => 'Sales', 'side' => 'credit', 'usd' => number_format($c / 100, 2, '.', ''), 'tag' => 'cancelled'];
                }
            } catch (Throwable $x) {}
        }
        try {
            $st = $pdo->prepare('SELECT id, created_at, provider, cost_micros FROM ' . Database::t('ai_jobs') . ' WHERE created_at >= ? AND created_at < ? AND cost_micros > 0 ORDER BY created_at, id');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $co = (string) $r['provider'] === 'tavily' ? 'tavily' : 'anthropic';
                $rows[] = ['date' => (string) $r['created_at'], 'source' => 'ai_jobs', 'ref' => 'J' . $r['id'], 'account' => self::name($co), 'side' => 'credit', 'usd' => number_format(self::usd($r['cost_micros']), 6, '.', ''), 'tag' => 'ai cost'];
            }
        } catch (Throwable $x) {}
        try {
            $st = $pdo->prepare('SELECT id, at, service, usd_micros FROM crawl_costs WHERE at >= ? AND at < ? AND usd_micros > 0 ORDER BY at, id');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $co = self::companyOf((string) $r['service']);
                $rows[] = ['date' => (string) $r['at'], 'source' => 'crawl_costs', 'ref' => 'K' . $r['id'], 'account' => $co !== '' ? self::name($co) : (string) $r['service'], 'side' => 'credit', 'usd' => number_format(self::usd($r['usd_micros']), 6, '.', ''), 'tag' => 'crawl cost'];
            }
        } catch (Throwable $x) {}
        usort($rows, fn ($a, $b) => [$a['date'], $a['source'], $a['ref']] <=> [$b['date'], $b['source'], $b['ref']]);
        // the check: the export's order-ledger kinds, summed the way period() nets them, agree with period()'s own net
        $p = self::period($pdo, $from, $to);
        $net = ($sum['charge'] ?? 0) + ($sum['deposit'] ?? 0) - ($sum['refund'] ?? 0) - ($sum['chargeback'] ?? 0) + ($sum['chargeback_reversed'] ?? 0) - $cancelled;
        $diff = $net - (int) $p['net'];
        return ['rows' => $rows, 'balanced' => $diff === 0, 'diff_cents' => $diff];
    }

    /** CSV text for exportRows()'s rows: quoted, doubled quotes, and a leading = + - @ made harmless for a spreadsheet. */
    public static function exportCsv(array $rows): string
    {
        $cell = function ($v): string {
            $s = (string) $v;
            if ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) $s = "'" . $s;
            return '"' . str_replace('"', '""', $s) . '"';
        };
        $out = implode(',', array_map($cell, ['Date (UTC)', 'Source table', 'Reference', 'Account', 'Debit/Credit', 'USD', 'Tag'])) . "\r\n";
        foreach ($rows as $r) $out .= implode(',', array_map($cell, [$r['date'], $r['source'], $r['ref'], $r['account'], $r['side'], $r['usd'], $r['tag']])) . "\r\n";
        return $out;
    }

    // ---- money out: our counts, by service and month -----------------------------------------------------------------------
>>>>>>> NEW
<<<<<<< OLD
     *   unmatched-qb:<month>    with QuickBooks connected: payments recorded here with no QuickBooks reference
     */
=======
     *   unmatched-qb:<month>    with QuickBooks connected: payments recorded here with no QuickBooks reference
     *   unbalanced:<month>      the export's order-ledger rows don't sum to the period's totals (exportRows' balanced check)
     */
>>>>>>> NEW
<<<<<<< OLD
        // 6. with QuickBooks connected: payments here it can't match
        $con = self::connectors($pdo);
=======
        // 7. the accountant export doesn't balance against the period's totals
        foreach ($months as $m) {
            try {
                [$from, $to] = self::bounds($m);
                $x = self::exportRows($pdo, $from, $to);
                if (!$x['balanced']) $add('unbalanced:' . $m, $m, '', (int) $x['diff_cents'] / 100, 'Unbalanced period: ' . self::monthWord($m), 'The export\'s order-ledger rows differ from the period totals by $' . number_format(abs((int) $x['diff_cents']) / 100, 2) . '. A person should find which row is missing or double counted; nothing is adjusted.', 'order_ledger, order_payment_cancels against Bookkeeper::period');
            } catch (Throwable $x) {}
        }
        // 6. with QuickBooks connected: payments here it can't match
        $con = self::connectors($pdo);
>>>>>>> NEW
<<<<<<< OLD
    public static function entries(PDO $pdo, string $kind = ''): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM money_review_items WHERE ' . ($kind !== '' ? 'kind = ?' : "kind <> 'flag'") . ' ORDER BY id DESC LIMIT 500');
        $st->execute($kind !== '' ? [$kind] : []);
=======
    public static function entries(PDO $pdo, string $kind = '', string $month = ''): array
    {
        self::ensure($pdo);
        $args = $kind !== '' ? [$kind] : [];
        if ($month !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $args[] = $month; else $month = '';
        $st = $pdo->prepare('SELECT * FROM money_review_items WHERE ' . ($kind !== '' ? 'kind = ?' : "kind <> 'flag'") . ($month !== '' ? ' AND month = ?' : '') . ' ORDER BY id DESC LIMIT 500');
        $st->execute($args);
>>>>>>> NEW

=== app/admin/bookkeeper-console.php ===
<<<<<<< OLD
    $months = Bookkeeper::months();
    $spend = Bookkeeper::spendByMonth($pdo, $months);
=======
    $months = Bookkeeper::months();
    // the accountant's CSV for a chosen month: read only, nothing posted, nothing written (#195 stage 1)
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['bk_export'])) {
        $xm = (string) $_GET['bk_export'];
        if (in_array($xm, $months, true)) {
            $xb = [$xm . '-01 00:00:00', date('Y-m-01', strtotime($xm . '-01 +1 month')) . ' 00:00:00'];
            $csv = Bookkeeper::exportCsv(Bookkeeper::exportRows($pdo, $xb[0], $xb[1])['rows']);
            if (!headers_sent()) {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="bookkeeper-' . $xm . '.csv"');
                header('Cache-Control: no-store');
                echo $csv;
                exit;
            }
        }
    }
    $spend = Bookkeeper::spendByMonth($pdo, $months);
>>>>>>> NEW
<<<<<<< OLD
    // 1. this month's spend by service against its cap
=======
    // export for the accountant: a read-only CSV of one month's money events
    $xo = ''; foreach ($months as $m) $xo .= '<option value="' . $e($m) . '">' . $e(Bookkeeper::monthWord($m)) . '</option>';
    $h .= '<div class="ak-card tv-bleed"><h3 style="margin:0 0 .2rem">Export for your accountant (CSV)</h3><p class="ak-note" style="margin:0">One row per money event for the month: the order ledger, AI jobs and the crawler\'s costs, with a date, source, reference, account, debit or credit, dollars and a tag. Read only: nothing is posted to QuickBooks or anywhere else.</p>'
        . '<form method="get" class="bk-f"><select class="ak-in" name="bk_export" aria-label="Month to export">' . $xo . '</select><button class="ak-b go" type="submit">Export for your accountant (CSV)</button></form></div>';

    // 1. this month's spend by service against its cap
>>>>>>> NEW
