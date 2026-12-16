PLAN:
- Stage 1 only: read-only export for the accountant. No QuickBooks call, no row written, nothing posted.
- Bookkeeper.php: add `exportRows(PDO,from,to)` beside `period()`. It returns `['rows','debit_cents','credit_cents','balanced']`. Each row has date, source table, ref, account, side (debit/credit), USD, tag.
  - order_ledger: one row per money event, test orders left out the same way `period()` does it. Sign by kind: charge, deposit, credit_used and chargeback_reversed are money in. Refund, chargeback and credit_issued are money out.
  - Cancelled payments come from order_payment_cancels.
  - ai_jobs.cost_micros and crawl_costs.usd_micros are one row each, as an expense debit.
  - Every event is written as a debit/credit pair against a fixed offset account (Cash/Payments, Services expense), so the balanced-total check is debit total vs credit total.
- `exportCsv(array $x)` builds the CSV text with quote-doubling and a leading-apostrophe guard on cells that start with `=+-@`.
- `flags()` gains an `unbalanced:<month>` flag from that check, for each of the months shown.
- `entries()` gets an optional `$month` filter (`''` means all, as today).
- Console: a GET form with a month select and an "Export for your accountant (CSV)" button. It runs before any HTML, only for those who can view, and only reads. CSV headers are sent, then it exits.
- faq.md is not changed here: a session that applies this draft writes the entry. The tests (tools/bookkeeper-tests) are likewise added by that session.
- Assumes: `Orders::ready`, `Orders::hasCol` and `Orders::KINDS` are used exactly as `period()` already uses them (references given).
- Assumes: `Database::t('ai_jobs')` is as already used in `spendByMonth`.
- Assumes: order_ledger has `id`, `order_id`, `kind`, `amount_cents` and `created_at` (all already used in this file). I use `id` only as a ref and do not rely on any other column.
- Assumes: order_payment_cancels has `id`, `order_id`, `amount_cents` and `created_at` (`order_id` and the others are already used in `period()`). Its query is wrapped in try/catch so a missing `id` column cannot break the export.
- Assumes: ai_jobs has `id`, `provider`, `cost_micros` and `created_at`. crawl_costs has `at`, `service` and `usd_micros`; a missing column is caught and the source is skipped.

FILES:
app/lib/Bookkeeper.php @ e369aaba50d668ec
app/admin/bookkeeper-console.php @ 11096ea4d2053ce2

CHANGES:
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
    // ---- money out: our counts, by service and month -----------------------------------------------------------------------

    /** The crawler ledger's service names
=======
    // ---- the export for an accountant: one row per money event, read only (Stage 1, #195) ----------------------------------

    /**
     * Every money event in [from, to) as rows [date, source, ref, account, side, usd, tag], with a balanced-total check.
     * Each event is a debit/credit pair against a fixed offset account, so the totals match unless a row is lost.
     * Sources: order_ledger, order_payment_cancels, ai_jobs, crawl_costs. Test orders are left out, as period() does.
     * Returns ['rows', 'debit', 'credit', 'balanced', 'in_cents', 'out_usd']. Nothing is written or posted.
     */
    public static function exportRows(PDO $pdo, string $from, string $to): array
    {
        require_once __DIR__ . '/Orders.php';
        $rows = []; $in = 0; $outUsd = 0.0;
        $pair = function (string $date, string $src, string $ref, string $acct, string $other, float $usd, string $tag) use (&$rows) {
            $rows[] = [$date, $src, $ref, $acct, 'debit', number_format($usd, 2, '.', ''), $tag];
            $rows[] = [$date, $src, $ref, $other, 'credit', number_format($usd, 2, '.', ''), $tag];
        };
        if (Orders::ready($pdo)) {
            $env = Orders::hasCol($pdo, 'qb_env');
            $real = $env ? " AND order_id IN (SELECT id FROM orders WHERE qb_env <> 'sandbox')" : '';
            try {
                $st = $pdo->prepare('SELECT id, kind, amount_cents, created_at FROM order_ledger WHERE created_at >= ? AND created_at < ?' . $real . ' ORDER BY created_at, id');
                $st->execute([$from, $to]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $k = (string) $r['kind']; $usd = abs((int) $r['amount_cents']) / 100; $d = substr((string) $r['created_at'], 0, 10); $ref = 'order_ledger#' . $r['id'];
                    if (in_array($k, ['charge', 'deposit', 'chargeback_reversed'], true)) { $pair($d, 'order_ledger', $ref, 'Cash and payments', 'Sales', $usd, $k); $in += (int) round($usd * 100); }
                    elseif (in_array($k, ['refund', 'chargeback'], true)) { $pair($d, 'order_ledger', $ref, 'Sales returns and disputes', 'Cash and payments', $usd, $k); $in -= (int) round($usd * 100); }
                    else $pair($d, 'order_ledger', $ref, $k === 'credit_issued' ? 'Customer credit given' : 'Customer credit used', $k === 'credit_issued' ? 'Customer credit owed' : 'Sales', $usd, $k);
                }
            } catch (Throwable $x) {}
            try {
                $st = $pdo->prepare('SELECT id, amount_cents, created_at FROM order_payment_cancels WHERE created_at >= ? AND created_at < ?' . $real . ' ORDER BY created_at, id');
                $st->execute([$from, $to]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $usd = abs((int) $r['amount_cents']) / 100; $pair(substr((string) $r['created_at'], 0, 10), 'order_payment_cancels', 'order_payment_cancels#' . $r['id'], 'Sales returns and disputes', 'Cash and payments', $usd, 'cancelled'); $in -= (int) round($usd * 100); }
            } catch (Throwable $x) {}
        }
        try {
            $st = $pdo->prepare('SELECT id, provider, cost_micros, created_at FROM ' . Database::t('ai_jobs') . ' WHERE created_at >= ? AND created_at < ? AND cost_micros > 0 ORDER BY created_at, id');
            $st->execute([$from, $to]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $usd = self::usd($r['cost_micros']); $outUsd += $usd; $pair(substr((string) $r['created_at'], 0, 10), 'ai_jobs', 'ai_jobs#' . $r['id'], 'Services expense', 'Services payable', $usd, (string) $r['provider']); }
        } catch (Throwable $x) {}
        try {
            $st = $pdo->prepare('SELECT at, service, usd_micros FROM crawl_costs WHERE at >= ? AND at < ? AND usd_micros > 0 ORDER BY at');
            $st->execute([$from, $to]); $n = 0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $usd = self::usd($r['usd_micros']); $outUsd += $usd; $pair(substr((string) $r['at'], 0, 10), 'crawl_costs', 'crawl_costs#' . (++$n), 'Services expense', 'Services payable', $usd, (string) $r['service']); }
        } catch (Throwable $x) {}
        $dr = 0; $cr = 0;
        foreach ($rows as $r) { $c = (int) round((float) $r[5] * 100); if ($r[4] === 'debit') $dr += $c; else $cr += $c; }
        return ['rows' => $rows, 'debit' => $dr / 100, 'credit' => $cr / 100, 'balanced' => $dr === $cr, 'in_cents' => $in, 'out_usd' => round($outUsd, 2)];
    }

    /** The export as CSV text: header row, quotes doubled, a cell that starts = + - @ guarded so a spreadsheet won't run it. */
    public static function exportCsv(array $x): string
    {
        $cell = function ($v): string {
            $s = (string) $v;
            if ($s !== '' && strpbrk($s[0], "=+-@") !== false && !is_numeric($s)) $s = "'" . $s;
            return '"' . str_replace('"', '""', $s) . '"';
        };
        $out = [implode(',', array_map($cell, ['date', 'source', 'ref', 'account', 'side', 'usd', 'tag']))];
        foreach ($x['rows'] as $r) $out[] = implode(',', array_map($cell, $r));
        return implode("\r\n", $out) . "\r\n";
    }

    // ---- money out: our counts, by service and month -----------------------------------------------------------------------

    /** The crawler ledger's service names
>>>>>>> NEW
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
     *   unmatched-qb:<month>    with QuickBooks connected: payments recorded here with no QuickBooks reference
     */
=======
     *   unmatched-qb:<month>    with QuickBooks connected: payments recorded here with no QuickBooks reference
     *   unbalanced:<month>      the month's export rows don't balance (debits differ from credits)
     */
>>>>>>> NEW
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
        // 6. with QuickBooks connected: payments here it can't match
=======
        // 7. the export's balanced-total check, per month
        foreach ($months as $m) {
            try {
                [$from, $to] = self::bounds($m); $x = self::exportRows($pdo, $from, $to);
                if (!$x['balanced']) $add('unbalanced:' . $m, $m, '', abs($x['debit'] - $x['credit']), 'The export for ' . self::monthWord($m) . ' doesn\'t balance', 'Debits $' . number_format($x['debit'], 2) . ' against credits $' . number_format($x['credit'], 2) . '. A money event may be missing a side; nothing is adjusted.', 'exportRows');
            } catch (Throwable $e) {}
        }
        // 6. with QuickBooks connected: payments here it can't match
>>>>>>> NEW
=== app/lib/Bookkeeper.php ===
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
        $mw = '';
        if ($month !== '') { $mw = ' AND month = ?'; $args[] = $month; }
        $st = $pdo->prepare('SELECT * FROM money_review_items WHERE ' . ($kind !== '' ? 'kind = ?' : "kind <> 'flag'") . $mw . ' ORDER BY id DESC LIMIT 500');
        $st->execute($args);
>>>>>>> NEW
=== app/admin/bookkeeper-console.php ===
<<<<<<< OLD
    $months = Bookkeeper::months();
    $spend = Bookkeeper::spendByMonth($pdo, $months);
=======
    $months = Bookkeeper::months();
    // the accountant's export: read only, one month, CSV; nothing is posted or written
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['bk_export'])) {
        $em = (string) $_GET['bk_export'];
        if (in_array($em, $months, true)) {
            $b = [$em . '-01 00:00:00', date('Y-m-01', strtotime($em . '-01 +1 month')) . ' 00:00:00'];
            $csv = Bookkeeper::exportCsv(Bookkeeper::exportRows($pdo, $b[0], $b[1]));
            if (!headers_sent()) {
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="bookkeeper-' . $em . '.csv"');
            }
            echo $csv;
            exit;
        }
    }
    $spend = Bookkeeper::spendByMonth($pdo, $months);
>>>>>>> NEW
=== app/admin/bookkeeper-console.php ===
<<<<<<< OLD
    // 3. unmatched and flagged items
=======
    $exOpts = ''; foreach ($months as $m) $exOpts .= '<option value="' . $e($m) . '">' . $e(Bookkeeper::monthWord($m)) . '</option>';
    $h .= '<div class="ak-card tv-bleed"><h3 style="margin:0 0 .2rem">Export for your accountant (CSV)</h3><p class="ak-note" style="margin:0">One row per money event for the month: date, source, reference, account, debit or credit, USD and tag. Read only: nothing is posted to QuickBooks or changed.</p>'
        . '<form method="get" class="bk-f"><select class="ak-in" name="bk_export" aria-label="Month to export">' . $exOpts . '</select><button class="ak-b go" type="submit">Export for your accountant (CSV)</button></form></div>';

    // 3. unmatched and flagged items
>>>>>>> NEW
