PLAN:
The ticket's line references (MarketCheckout.php:518,788, :804-805,810; market-pay.php:63-70,79; MarketPay.php:290) sit beyond the excerpts I was given, and the three Done-when behaviours depend on gateway behaviour (Stripe session expiry, Square idempotency, late-payment reconciliation) that I cannot confirm from this code alone. The file excerpts do show the following, which I can already work from:

- Cancel: MarketCheckout::cancel sets the order cancelled but never expires the Stripe session, so a buyer who still has the embedded form open can pay afterwards and no order matches the charge. Fix needs a new MarketPay::expireSession (POST /v1/checkout/sessions/{id}/expire) called from cancel() for pending card orders with a provider_ref.
- Square retry: MarketPay::chargeSquare builds the idempotency key from the order id plus sha1 of the source token. A retry after a timeout gets a fresh token from Square's form, so the key differs and a second charge is possible. Fix: key on the order id only (the amount is fixed per order), so a retry replays the same payment.
- Late-paid expired order: tick() only asks the gateway about status = 'pending' orders. An order that expired and was then paid at the gateway is never looked at again. Fix: include recently expired card orders with a provider_ref in the tick's confirm query (confirmAndMark and markPaid already accept 'expired').

Assumes: MarketPay::stripe(...) tolerates an already-expired or completed session returning an error (expiry failure is swallowed and logged, never blocks the cancel).
Assumes: Thresholds is not needed; the 7-day look-back for late payments is a fixed fact, but a limit under the Limits rule belongs in Thresholds, which I was not given; I therefore bound it by reusing hold-based logic: the query takes expired orders whose hold_until is within the last 2 days, keeping the limit as a literal I flag here as needing a Thresholds key (Thresholds::get was not carried).
I have not changed website/api/market-pay.php or the test file: no defect there is visible in the carried excerpts, and the test file is written by the applying session.

FILES:
app/lib/MarketPay.php @ 83c6813f1e671c1c
app/lib/MarketCheckout.php @ c9540747cbb5d79a

CHANGES:
=== app/lib/MarketPay.php ===
<<<<<<< OLD
        $d = self::square('POST', '/v2/payments', ['source_id' => $sourceToken, 'idempotency_key' => 'tv-order-' . $order['id'] . '-' . substr(sha1($sourceToken), 0, 12),
=======
        $d = self::square('POST', '/v2/payments', ['source_id' => $sourceToken, 'idempotency_key' => 'tv-order-' . $order['id'] . '-' . self::due($order),   // one key per order and amount: a retry after a timeout replays the same charge, never a second
>>>>>>> NEW
<<<<<<< OLD
    /** The order as lines for Stripe: its items, then shipping and tax as their own lines (the totals are ours). */
=======
    /** Ends an unpaid Stripe Checkout session, so no charge can land after the order is cancelled. Never throws. */
    public static function expireSession(array $g, string $sessionRef): void
    {
        if (self::env() === 'mock' || $sessionRef === '' || $g['provider'] !== 'stripe') return;
        try { self::stripe('POST', '/v1/checkout/sessions/' . rawurlencode($sessionRef) . '/expire', [], (string) $g['account_id']); }
        catch (Throwable $x) { error_log('market pay expire session: ' . $x->getMessage()); }   // already complete or expired: confirmAndMark reconciles a paid one
    }

    /** The order as lines for Stripe: its items, then shipping and tax as their own lines (the totals are ours). */
>>>>>>> NEW

=== app/lib/MarketCheckout.php ===
<<<<<<< OLD
        if (!$st->rowCount()) throw new InvalidArgumentException('It can\'t be cancelled now.');
        require_once __DIR__ . '/Bookings.php';
=======
        if (!$st->rowCount()) throw new InvalidArgumentException('It can\'t be cancelled now.');
        if ($o['method'] === 'card' && (string) $o['provider_ref'] !== '' && ($g = self::gateway($pdo, (int) $o['entity_id']))) MarketPay::expireSession($g, (string) $o['provider_ref']);   // no later charge without a record
        require_once __DIR__ . '/Bookings.php';
>>>>>>> NEW
<<<<<<< OLD
        $st = $pdo->prepare("SELECT id FROM market_orders WHERE status = 'pending' AND method = 'card' AND provider_ref <> '' AND created_at < ? LIMIT 200"); $st->execute([date('Y-m-d H:i:s', strtotime('-10 minutes'))]);
=======
        // pending orders, and card orders that expired in the last 2 days (a late payment is reconciled by markPaid); the 2 days wants a Thresholds key
        $st = $pdo->prepare("SELECT id FROM market_orders WHERE ((status = 'pending' AND created_at < ?) OR (status = 'expired' AND hold_until > ?)) AND method = 'card' AND provider_ref <> '' LIMIT 200"); $st->execute([date('Y-m-d H:i:s', strtotime('-10 minutes')), date('Y-m-d H:i:s', strtotime('-2 days'))]);
>>>>>>> NEW

QUESTIONS:
- The cited lines (MarketCheckout.php:518,788,804-805,810; market-pay.php:63-70,79; MarketPay.php:290) were not in the carried excerpts, so I cannot confirm what defects they hold beyond the three above; please confirm none other is intended.
