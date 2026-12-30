<?php
// app/lib/CartHold.php — the cart's one order, held, then captured once or voided (#2372 R1, "the money core"; decisions/0154's note of
// 2026-12-24 and 0098's note of 2026-12-25). Switched off on the live site until R3 (CartHold::ON): no page calls it before then.
//
// The ruled design (handoffs/2372-cart-build.md, "The money design"; Jason 20812, 20854; the CTO's 22320-22321, the CFO's 22322-22325):
//   - One holder per cart, one account per checkout, one card and one order.
//   - One authorization for the order's full amount (capture:false), captured once: in full, or for the rest after the buyer removes a failed
//     item; otherwise voided. The amount is final before the capture (a second capture is refused, sandbox 43369: 400 PMT-4000). A partly
//     captured charge is never voided: the issuer releases the remainder.
//   - Any item that needs confirming is held (domains, plan and pack renewals: their adapters' held()). Nothing starts until the capture.
//   - The window: 2 minutes, extended by the system itself while an item is still being confirmed, to 10 minutes at most; the limit is never
//     shown. When time's up the hold is voided, nothing is charged, everything stays in the cart and no name is held. A failed item is never
//     charged. A transaction never waits on a person (21597): the sweep (pay_wait_tick, CartHold::sweep) voids what the buyer left.
//   - Every charge, capture and void goes through QuickBooksPay::holdCharge / captureHold / voidHold / readHold, each through guardReal (R29).
//
// The interfaces R2 and R3 build on (named on #2372, move 22587):
//   - CartHoldAdapter, one per line kind, registered with CartHold::adapt(kind, adapter).
//   - The order states (cart_holds.state): held, confirming, captured, partial, voided, timed_out. Items: waiting, confirming, done, failed,
//     removed, cancelled.
//   - place / step / removeFailed / keepTrying / cancel / view / locked / sweep, below; CartMove (app/lib/CartMove.php) for the change of customer.
declare(strict_types=1);

require_once __DIR__ . '/Billing.php';
require_once __DIR__ . '/Orders.php';
require_once __DIR__ . '/QuickBooksPay.php';

/**
 * One line kind in the cart (a GO Code, a plan, a pack, a domain, a renewal…). Its adapter is the only code that knows the item; CartHold
 * only moves the money. Every method is safe to call twice.
 */
interface CartHoldAdapter
{
    /** Does this kind need confirming before the capture (a domain's registration, a plan or pack renewal)? Then it's held. */
    public function held(): bool;

    /** The line's price for this holder now: ['cents' => int, 'note' => '', 'waits' => '' (why it can't be bought yet: not charged, not in the total),
     *  'taxable' => bool (a GO Code is; plans, packs and domains aren't: TAX or NON on the invoice; false when left out), 'item' => its QuickBooks
     *  product's name ('' or left out: by kind)]. */
    public function price(PDO $pdo, array $line, array $holder): array;

    /** Starts confirming a held item: ['state' => 'done'|'pending'|'failed', 'why' => plain words]. Nothing is registered for good before the capture. */
    public function confirm(PDO $pdo, array $item, array $hold): array;

    /** The item's state now, asked on each retry while it is pending: the same shape as confirm(). */
    public function status(PDO $pdo, array $item, array $hold): array;

    /** The order didn't go through, or the buyer removed the item: undo what confirm() started (no name held, nothing started). */
    public function cancel(PDO $pdo, array $item, array $hold): void;

    /** After the one capture: start what was bought and take its line out of the cart. Throws if it can't (retried by the sweep). */
    public function fulfil(PDO $pdo, array $item, array $hold): void;
}

/** Optional, for a kind whose row needs more than its owner changed when it moves (a domain's registrant; a pack priced to the new plan; R2).
 *  CartMove calls it inside its transaction, after the row moved; unmoved() gets moved()'s answer back on Undo. */
interface CartMoveAware
{
    public function moved(PDO $pdo, array $row, array $from, array $to, int $moveId): array;
    public function unmoved(PDO $pdo, array $row, array $undo): void;
}

final class CartHold
{
    /** On: the cart's held order is live (support #58's switch-on, after R3a-R3c; handoffs/2372-r3-build.md item 5). Its way back is the
     *  release cart-switchoff-58 (this line set to false): placing, held renewals and change-of-customer go back to off; placed orders finish. */
    public const ON = true;
    /** The window: 2 minutes, extended by itself while an item is still being confirmed, never past 10 (20865, 20898). Never shown. */
    public const WINDOW_S = 120;
    public const WINDOW_MAX_S = 600;
    /** A tax-only press keeps its order's invoice this long (the CFO's Tier 4 on R3b-1, move 23399): the next press with the same lines, address and tax uses it. */
    public const KEEP_S = 600;
    /** A void that got no answer from Intuit is sent again after 1, 2, 5, 15 and 60 minutes, then hourly (the CFO's 21603), never on every
     *  sweep: void_tries counts the sends that got none, void_next_at is when the next one goes (support #58, the CTO's 22613 and move 534). */
    public const VOID_BACKOFF_MIN = [1, 2, 5, 15, 60];
    /** One sweep's time budget (the CTO's ruling, support move 545): past it no further order is started, and the rest wait for the next
     *  minute's run, so cart_hold_tick stays well inside Fast's 50 seconds even when Intuit is slow. A test shortens it ($sweepBudgetS). */
    public const SWEEP_BUDGET_S = 20;
    public static float $sweepBudgetS = self::SWEEP_BUDGET_S;
    public const STATES = ['held', 'confirming', 'captured', 'partial', 'voided', 'timed_out'];
    public const OPEN = ['held', 'confirming'];
    public const ITEM_STATES = ['waiting', 'confirming', 'done', 'failed', 'removed', 'cancelled'];
    /** On every release line (#partial's remainder, #timeout, #cancelled, #regfail, #emailnone; 22335, 22336). Never "at once". */
    public const RELEASE_WORDS = 'The rest of the hold is released by your bank. It usually leaves your statement within 10 business days, but your bank decides.';
    /** A full void or a timeout (nothing was captured): the whole hold goes back (the CFO's No-go 22612, point 4). RELEASE_WORDS only after a partial capture. */
    public const RELEASE_ALL = 'The hold is released by your bank. It usually leaves your statement within 10 business days, but your bank decides.';

    /** Tests only: the switch, and the clock. */
    public static bool $testOn = false;
    public static ?int $now = null;
    /** R3's emails ("Keep trying and email me", the result): called once when a hold settles, fn (PDO, array $hold, array $items). CartHoldEmails.php
     *  sets it, and settled() loads that file itself (#2372 R3b-2). */
    public static $onSettled = null;

    /** @var array<string, CartHoldAdapter> */
    private static array $adapters = [];
    private static bool $built = false;

    public static function on(): bool { return self::ON || self::$testOn; }
    private static function t(): int { return self::$now ?? time(); }
    private static function at(int $t): string { return date('Y-m-d H:i:s', $t); }

    public static function adapt(string $kind, CartHoldAdapter $a): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,29}$/', $kind)) throw new InvalidArgumentException('A line kind is a short lowercase name.');
        self::$adapters[$kind] = $a;
    }

    public static function has(string $kind): bool
    {
        if (!self::$built) { self::$built = true; self::builtIn(); }
        return isset(self::$adapters[$kind]);
    }

    public static function adapter(string $kind): CartHoldAdapter
    {
        if (!self::$built) { self::$built = true; self::builtIn(); }
        if (!isset(self::$adapters[$kind])) throw new RuntimeException('That item can\'t be checked out here yet. Nothing was held or charged.');
        return self::$adapters[$kind];
    }

    /** The adapters R1 ships: GO Codes (20740 point 7). R2 adds domains and the renewals; each registers itself where it's defined, and is
     *  loaded here too, so every caller has them: pay_wait_tick's sweep loaded none, and a domain's order its buyer left threw in step() and
     *  was never voided (#2372 R3b-2). One registered before (a test's) is kept. */
    private static function builtIn(): void
    {
        require_once __DIR__ . '/CartHoldGoCodes.php';
        self::$adapters += ['go_code' => new QrIssueHoldAdapter()];
        $before = self::$adapters;
        foreach (['CartPaidItems', 'CartHeldDomain', 'CartHeldRenewal'] as $f) if (is_file(__DIR__ . '/' . $f . '.php')) require_once __DIR__ . '/' . $f . '.php';
        self::$adapters = $before + self::$adapters;
    }

    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS cart_holds (
            id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, holder_type VARCHAR(10) NOT NULL, holder_id INT NOT NULL, user_id INT NOT NULL,
            state VARCHAR(12) NOT NULL DEFAULT 'held', card_id INT NULL, sandbox TINYINT NOT NULL DEFAULT 0, hold_key VARCHAR(50) NOT NULL, charge_id VARCHAR(60) NOT NULL DEFAULT '',
            held_cents INT NOT NULL, tax_cents INT NOT NULL DEFAULT 0, captured_cents INT NOT NULL DEFAULT 0, window_until DATETIME NOT NULL, window_max DATETIME NOT NULL,
            keep_trying TINYINT NOT NULL DEFAULT 0, priced TINYINT NOT NULL DEFAULT 0, capture_due INT NOT NULL DEFAULT 0, invoice_void VARCHAR(20) NOT NULL DEFAULT '', capture_sent TINYINT NOT NULL DEFAULT 0, void_due TINYINT NOT NULL DEFAULT 0, void_tries INT NOT NULL DEFAULT 0, void_next_at DATETIME NULL, settled_told TINYINT NOT NULL DEFAULT 0, why VARCHAR(300) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, closed_at DATETIME NULL,
            UNIQUE KEY hold_key (hold_key), KEY open_by (state, window_until), KEY holder (holder_type, holder_id, state), KEY order_id (order_id)
        ) DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS cart_hold_items (
            id INT AUTO_INCREMENT PRIMARY KEY, hold_id INT NOT NULL, kind VARCHAR(30) NOT NULL, ref VARCHAR(60) NOT NULL, line_id INT NULL, title VARCHAR(190) NOT NULL,
            cents INT NOT NULL, taxable TINYINT NOT NULL DEFAULT 0, tax_cents INT NOT NULL DEFAULT 0, held TINYINT NOT NULL DEFAULT 0, state VARCHAR(12) NOT NULL, why VARCHAR(300) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0,
            data TEXT NULL, fulfilled_at DATETIME NULL, updated_at DATETIME NOT NULL, KEY hold_id (hold_id)
        ) DEFAULT CHARSET=utf8mb4");
        $have = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds' AND COLUMN_NAME = 'kept_until'")->fetchColumn();
        if (!(int) $have) $pdo->exec("ALTER TABLE cart_holds ADD kept_until DATETIME NULL, ADD kept_key VARCHAR(64) NOT NULL DEFAULT ''");   // a tax-only press's invoice, kept for the next press (#2372 R3b-3)
        foreach (['void_tries' => 'INT NOT NULL DEFAULT 0', 'void_next_at' => 'DATETIME NULL'] as $col => $def) {   // a void with no answer, on the CFO's 21603 backoff (#58; also app/migrations/2026-12-30-cart-hold-void-next-at.sql)
            $have = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds' AND COLUMN_NAME = '$col'")->fetchColumn();
            if (!(int) $have) $pdo->exec("ALTER TABLE cart_holds ADD $col $def");
        }
        $done = true;
    }

    /** The holder's open order (held or confirming), or null: R3 greys Change, line edits, quantities and removals while there is one. */
    public static function locked(PDO $pdo, array $holder): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT * FROM cart_holds WHERE holder_type = ? AND holder_id = ? AND state IN ('held','confirming') ORDER BY id DESC LIMIT 1");
        $st->execute([(string) $holder['type'], (int) $holder['id']]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function get(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM cart_holds WHERE id = ?'); $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function items(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT * FROM cart_hold_items WHERE hold_id = ? ORDER BY id'); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** What R3 shows: the hold, its items, and the words for its state now (the release line where one applies). Only for one who may pay for it. */
    public static function view(PDO $pdo, int $uid, int $id): array
    {
        $h = self::mine($pdo, $uid, $id);
        $items = self::items($pdo, $id);
        $released = in_array($h['state'], ['voided', 'timed_out', 'partial'], true) && (string) $h['charge_id'] !== '';
        return ['hold' => $h, 'items' => $items, 'open' => in_array($h['state'], self::OPEN, true),
            'unanswered' => in_array($h['state'], self::OPEN, true) && (string) $h['charge_id'] === '',   // the hold got no answer yet: R3's "unknown"
            'void_due' => (bool) (int) $h['void_due'],
            'failed' => array_values(array_filter($items, fn ($i) => $i['state'] === 'failed')),
            'release' => $released ? ($h['state'] === 'partial' ? self::RELEASE_WORDS : self::RELEASE_ALL) : ''];
    }

    private static function mine(PDO $pdo, int $uid, int $id): array
    {
        $h = self::get($pdo, $id);
        if (!$h || !Billing::canManage($pdo, $uid, (string) $h['holder_type'], (int) $h['holder_id'])) throw new RuntimeException('That order isn\'t here.');
        return $h;
    }

    /**
     * Place order: one order for the holder, its QuickBooks invoice (the tax worked out there, on the server), one authorization of its full
     * amount, then the held items are confirmed (step). $lines: [{kind, ref, title, cents (the price shown on Review)}]; each is priced again
     * through its adapter, and a change refuses with old → new, so the price shown is the price held. $source: ['token' => one-time token] or
     * ['wallet' => card id from the holder's wallet]. $bill: ['name', 'email', 'street', 'city', 'state', 'zip', 'tax_cents' (the tax Review
     * showed)]: QuickBooks' Automated Sales Tax works the tax out from the billing address on the taxable lines only (a GO Code is taxable;
     * plans, packs and domains aren't: each adapter's price() says), and a tax that differs from the page's refuses with old → new (409),
     * the invoice voided and nothing held (the CFO's No-go 22612, point 1). $key: the page's one key for this press. Two presses are one
     * order: the holder's cart_locks row is held FOR UPDATE around the checks and the INSERT (Release & QA's No-go 22620, point 2). Returns
     * the hold id. A decline throws (402) with nothing held, and the cart unchanged.
     */
    public static function place(PDO $pdo, int $uid, array $holder, array $lines, array $source, array $bill, string $key): int
    {
        if (!self::on()) throw new RuntimeException('The new checkout isn\'t switched on yet. Nothing was held or charged.');
        self::ensure($pdo);
        self::sweep($pdo);   // anything past its time is settled first (R38: on the event, not a timer)
        $type = (string) ($holder['type'] ?? ''); $hid = (int) ($holder['id'] ?? 0);
        if (!in_array($type, ['user', 'listing'], true) || !Billing::canManage($pdo, $uid, $type, $hid)) throw new RuntimeException('Only the owner, or someone they let handle billing, can check out this cart.');
        if (!preg_match('/^[A-Za-z0-9_-]{8,40}$/', $key)) throw new InvalidArgumentException('key');
        $hk = substr('ch-' . $type[0] . $hid . '-' . $key, 0, 50);
        $again = $pdo->prepare('SELECT id FROM cart_holds WHERE hold_key = ?'); $again->execute([$hk]);
        if ($id = (int) $again->fetchColumn()) return $id;   // the same press again: the same order
        if (!$lines) throw new RuntimeException('Your cart is empty.');
        $changed = []; $rows = [];
        foreach ($lines as $l) {
            $a = self::adapter((string) $l['kind']);
            $p = $a->price($pdo, $l, ['type' => $type, 'id' => $hid]);
            if (($p['waits'] ?? '') !== '') continue;   // "Waits for a plan": not charged, not in the total (the CFO)
            if ((int) $p['cents'] !== (int) $l['cents']) $changed[] = $l['title'] . ': ' . Orders::usd((int) $l['cents']) . ' → ' . Orders::usd((int) $p['cents']);
            $rows[] = ['kind' => (string) $l['kind'], 'ref' => (string) $l['ref'], 'title' => mb_substr((string) $l['title'], 0, 190), 'cents' => (int) $p['cents'], 'held' => $a->held() ? 1 : 0,
                'taxable' => empty($p['taxable']) ? 0 : 1, 'item' => (string) ($p['item'] ?? ''), 'data' => $l['data'] ?? []];
        }
        if ($changed) throw new RuntimeException('A price changed since you looked: ' . implode('; ', $changed) . '. Look it over and place the order again. Nothing was held or charged.', 409);
        if (!$rows) throw new RuntimeException('Nothing in this cart can be bought yet. Nothing was held or charged.');
        $addr = [];
        foreach (['street', 'city', 'state', 'zip'] as $f) $addr[$f] = mb_substr(trim((string) ($bill[$f] ?? '')), 0, $f === 'street' ? 160 : ($f === 'zip' ? 12 : ($f === 'state' ? 40 : 80)));
        $taxed = (bool) array_filter($rows, fn ($r) => $r['taxable']);   // the address is for the tax: an order with nothing taxed (a scheduled plan renewal, #2372 R2) needs none
        if ($taxed && in_array('', $addr, true)) throw new RuntimeException('Add the billing address (street, city, state and ZIP code) so the tax can be worked out. Nothing was held or charged.', 422);
        $sub = array_sum(array_column($rows, 'cents'));
        $o = Billing::owner($pdo, $type, $hid);
        $name = mb_substr(trim((string) ($bill['name'] ?? '')) ?: (string) $o['name'], 0, 120);
        $email = mb_substr(trim((string) ($bill['email'] ?? '')) ?: (string) $o['email'], 0, 190);   // a business's billing email; the owner's as its fallback
        [$card, $src, $sandbox] = self::source($pdo, $uid, $type, $hid, $source);
        require_once __DIR__ . '/CartMove.php';
        CartMove::ensure($pdo);
        $now = self::t();
        // a tax-only press's order and invoice, kept KEEP_S for this press (#2372 R3b-3): used when the lines, address, card's mode and the tax shown all match; otherwise voided first
        $fp = hash('sha256', json_encode([$type, $hid, $sandbox ? 1 : 0, array_map(fn ($r) => [$r['kind'], $r['ref'], $r['cents'], $r['taxable'], $r['title']], $rows), array_map('strtoupper', $addr), $name, $email]));
        $kq = $pdo->prepare("SELECT * FROM cart_holds WHERE holder_type = ? AND holder_id = ? AND state = 'voided' AND kept_until IS NOT NULL ORDER BY id DESC");
        $kq->execute([$type, $hid]); $reuse = 0;
        $kept = $kq->fetchAll(PDO::FETCH_ASSOC);
        foreach ($kept as $k) if (!$reuse && (string) $k['kept_key'] === $fp && strtotime((string) $k['kept_until']) > $now && array_key_exists('tax_cents', $bill) && (int) $bill['tax_cents'] === (int) $k['tax_cents']) $reuse = (int) $k['id'];
        // past the tax-press limit (CartCheckout::TAX_TRIES, the CFO's cap; Release & QA's No-go on ed8762ac): only a press that uses the kept invoice goes on.
        // Any other (a wrong tax, a changed address or line) would make a new invoice: refused before anything is written, the kept one left for the right press
        if (!$reuse && !empty($bill['reuse_only'])) throw new RuntimeException('You\'ve checked the tax several times in a few minutes, so placing is paused for this cart. Try again in about 10 minutes, or place it with the tax shown on Review. Nothing was held or charged.', 429);
        foreach ($kept as $k) if ((int) $k['id'] !== $reuse) self::dropKept($pdo, $k, 'Replaced by a newer press. Nothing was held or charged.');
        $pdo->beginTransaction();
        try {
            CartMove::lock($pdo, ['type' => $type, 'id' => $hid]);   // one order per cart: a second press waits here, then finds the first
            $again->execute([$hk]);
            if ($id = (int) $again->fetchColumn()) { $pdo->commit(); return $id; }
            if (self::locked($pdo, ['type' => $type, 'id' => $hid])) throw new RuntimeException('This cart has an order going through already. Wait for it to finish.');
            if ($reuse) {   // the kept order, opened again for this press: its invoice, lines and items are the ones the buyer was shown
                $up = $pdo->prepare("UPDATE cart_holds SET hold_key = ?, user_id = ?, state = 'held', why = '', closed_at = NULL, settled_told = 0, kept_until = NULL, kept_key = '', card_id = ?, window_until = ?, window_max = ?, created_at = ?, updated_at = ? WHERE id = ? AND state = 'voided' AND kept_until > ? AND kept_key = ?");
                $up->execute([$hk, $uid, $card ? (int) $card['id'] : null, self::at($now + self::WINDOW_S), self::at($now + self::WINDOW_MAX_S), self::at($now), self::at($now), $reuse, self::at($now), $fp]);
                if (!$up->rowCount()) $reuse = 0;   // ended meanwhile (the sweep): a new order below
                else { $id = $reuse; $oid = (int) self::get($pdo, $id)['order_id']; }
            }
            if (!$reuse) {
            $pdo->prepare("INSERT INTO orders (status, user_id, access_token, items, subtotal_cents, tax_cents, total_cents, bill_name, bill_email, bill_street, bill_city, bill_state, bill_zip, approved_at) VALUES ('pending', ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, NOW())")
                ->execute([$uid, bin2hex(random_bytes(20)), count($rows), $sub, $sub, $name, $email, $addr['street'], $addr['city'], strtoupper($addr['state']), $addr['zip']]);
            $oid = (int) $pdo->lastInsertId();
            if ($type === 'listing') { try { $pdo->prepare('UPDATE orders SET client_company = ? WHERE id = ?')->execute([mb_substr((string) $o['name'], 0, 190), $oid]); } catch (Throwable) {} }
            try { $pdo->prepare('UPDATE orders SET qb_env = ? WHERE id = ?')->execute([$sandbox ? 'sandbox' : QuickBooksPay::env(), $oid]); } catch (Throwable) {}
            $pdo->prepare('INSERT INTO cart_holds (order_id, holder_type, holder_id, user_id, state, card_id, sandbox, hold_key, held_cents, tax_cents, window_until, window_max, created_at, updated_at) VALUES (?, ?, ?, ?, \'held\', ?, ?, ?, ?, 0, ?, ?, ?, ?)')
                ->execute([$oid, $type, $hid, $uid, $card ? (int) $card['id'] : null, $sandbox ? 1 : 0, $hk, $sub, self::at($now + self::WINDOW_S), self::at($now + self::WINDOW_MAX_S), self::at($now), self::at($now)]);
            $id = (int) $pdo->lastInsertId();
            $ln = $pdo->prepare("INSERT INTO order_lines (order_id, product, title, qty, unit_cents, approved_at) VALUES (?, 'product', ?, 1, ?, NOW())");
            $it = $pdo->prepare('INSERT INTO cart_hold_items (hold_id, kind, ref, line_id, title, cents, taxable, held, state, data, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($rows as $r) {
                $ln->execute([$oid, $r['title'], $r['cents']]);
                $it->execute([$id, $r['kind'], $r['ref'], (int) $pdo->lastInsertId(), $r['title'], $r['cents'], $r['taxable'], $r['held'], $r['held'] ? 'waiting' : 'done', json_encode($r['data']), self::at($now)]);
            }
            }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if ($reuse) Orders::event($pdo, $oid, 'placed', 'Placed again with the tax shown on its invoice (' . Orders::usd((int) $bill['tax_cents']) . '): the same invoice, no new one', $uid);
        else Orders::number($pdo, $oid);
        if (!$reuse) Orders::event($pdo, $oid, 'placed', 'Placed for ' . ($type === 'listing' ? $o['name'] : 'a personal account') . ': ' . count($rows) . ' item' . (count($rows) === 1 ? '' : 's') . ', ' . Orders::usd($sub) . ' before tax', $uid);
        // the tax, on the server: the order's QuickBooks invoice (Automated Sales Tax from the billing address, taxable lines only)
        if ($reuse) $tax = (int) $bill['tax_cents'];   // the kept invoice's own tax, matched above
        else {
        try { $inv = self::invoice($pdo, self::get($pdo, $id), self::items($pdo, $id), ''); }
        catch (Throwable $e) { self::refuse($pdo, $id, self::words($e->getMessage()) . ' Everything is still in your cart.'); throw new RuntimeException(self::words($e->getMessage()), 503); }
        $tax = max(0, (int) $inv['tax_cents']);
        if (!array_key_exists('tax_cents', $bill) || (int) $bill['tax_cents'] !== $tax) {
            $why = 'The tax changed since you looked: ' . Orders::usd(max(0, (int) ($bill['tax_cents'] ?? 0))) . ' → ' . Orders::usd($tax) . '. Look it over and place the order again. Nothing was held or charged.';
            // nothing held: closed, its order and invoice kept KEEP_S for the next press (the sweep voids them after); the tax kept is the invoice's
            self::set($pdo, $id, ['settled_told' => 1, 'state' => 'voided', 'void_due' => 0, 'why' => mb_substr($why, 0, 300), 'closed_at' => self::at(self::t()), 'tax_cents' => $tax, 'kept_until' => self::at(self::t() + self::KEEP_S), 'kept_key' => $fp]);
            throw new RuntimeException($why, 409);
        }
        }
        self::allot($pdo, $id, $tax);
        self::set($pdo, $id, ['held_cents' => $sub + $tax, 'tax_cents' => $tax, 'priced' => 1]);
        $pdo->prepare('UPDATE orders SET tax_cents = ?, total_cents = ? WHERE id = ?')->execute([$tax, $sub + $tax, $oid]);
        $lock = $pdo->quote('tv-cart-hold-' . $id);   // the authorization under the hold's own lock, so a cancel can't void its Request-Id before the hold exists (Release & QA, r2)
        if ((int) $pdo->query("SELECT GET_LOCK($lock, 10)")->fetchColumn() !== 1) throw new RuntimeException('This order is being worked on. Wait a moment and look at it again.', 503);
        try { if (in_array(self::get($pdo, $id)['state'], self::OPEN, true)) self::authorize($pdo, $id, $src); }
        finally { $pdo->query("SELECT RELEASE_LOCK($lock)"); }
        $h = self::get($pdo, $id);
        if ($h['state'] === 'voided') throw new RuntimeException((string) $h['why'], 402);
        self::step($pdo, $id);
        return $id;
    }

    /**
     * The order's QuickBooks invoice for these items (each line under its kind's QuickBooks product, TAX or NON as its adapter said), kept on
     * the order: ['id', 'number', 'tax_cents', 'total_cents', …] as QuickBooksPay::invoiceFor. $rid: '' for the first, else the requestid of
     * the one that replaces it (the kept lines, before a partial capture). Through invoiceFor's guardReal (R29).
     */
    private static function invoice(PDO $pdo, array $h, array $items, string $rid, ?int $tax = null): array
    {
        $o = self::order($pdo, $h);
        $lines = array_map(fn ($i) => ['title' => (string) $i['title'], 'qty' => 1, 'unit_cents' => (int) $i['cents'], 'taxable' => (bool) (int) $i['taxable'],
            'item' => (string) ((json_decode((string) $i['data'], true) ?: [])['qb_item'] ?? '') ?: self::itemName((string) $i['kind']), 'item_desc' => 'Traversence: ' . str_replace('_', ' ', (string) $i['kind'])], $items);
        $b = ['name' => (string) $o['bill_name'], 'email' => (string) $o['bill_email'], 'street' => (string) $o['bill_street'], 'city' => (string) $o['bill_city'], 'state' => (string) $o['bill_state'], 'zip' => (string) $o['bill_zip']];
        $inv = self::money($h, fn () => QuickBooksPay::invoiceFor($pdo, (int) $h['order_id'], (int) $h['user_id'], $b, $lines,
            'Traversence order ' . Orders::no($o) . '. Your card is held for this amount and charged once everything is confirmed.', false, [], $rid, $tax));
        $pdo->prepare('UPDATE orders SET invoice_id = ?, invoice_no = ? WHERE id = ?')->execute([(string) $inv['id'], (string) $inv['number'], (int) $h['order_id']]);
        if (!empty($inv['customer_id'])) { try { $pdo->prepare('UPDATE orders SET qb_customer_id = ? WHERE id = ?')->execute([(string) $inv['customer_id'], (int) $h['order_id']]); } catch (Throwable) {} }
        return $inv;
    }

    /** The QuickBooks product a kind's lines are booked under: GO Codes their own; the rest by kind (made once by name, NON unless the adapter says taxable). */
    private static function itemName(string $kind): string
    {
        return $kind === 'go_code' ? QuickBooksPay::ITEM_NAME : 'Traversence ' . ucfirst(str_replace('_', ' ', $kind));
    }

    /** Each line keeps its own tax (the CFO's No-go 22612, point 2): the invoice's tax over the taxable lines only, by amount, the cents left over largest first. */
    private static function allot(PDO $pdo, int $id, int $tax): void
    {
        $tx = array_values(array_filter(self::items($pdo, $id), fn ($i) => (int) $i['taxable'] && (int) $i['cents'] > 0));
        $base = array_sum(array_map(fn ($i) => (int) $i['cents'], $tx));
        $share = []; $frac = []; $left = $tax;
        foreach ($tx as $n => $i) { $exact = $base > 0 ? $tax * (int) $i['cents'] / $base : 0; $share[$n] = (int) floor($exact); $left -= $share[$n]; $frac[$n] = $exact - $share[$n]; }
        if ($tx && $left > 0) { arsort($frac); foreach (array_keys($frac) as $n) { if ($left-- <= 0) break; $share[$n]++; } }
        $up = $pdo->prepare('UPDATE cart_hold_items SET tax_cents = ? WHERE id = ?');
        foreach ($tx as $n => $i) $up->execute([$share[$n], (int) $i['id']]);
        if (!$tx && $tax > 0) { error_log('cart hold ' . $id . ': QuickBooks taxed an order with no taxable line'); self::ticketEvent($pdo, 'cart-hold-tax-' . $id, 'QuickBooks taxed a cart order with no taxable line (hold #' . $id . ')', 'Its ' . Orders::usd($tax) . ' tax has no line to sit on, so the capture is short of the hold by it. Next: the CFO compares the order\'s invoice with its lines and fixes the item\'s tax code in QuickBooks.'); }
    }

    /** Refused before anything was held (the tax changed, or QuickBooks couldn't make the invoice): the order is void, nothing held, no email (nothing settled). */
    private static function refuse(PDO $pdo, int $id, string $why): void
    {
        self::set($pdo, $id, ['settled_told' => 1]);
        self::close($pdo, $id, 'voided', $why);
    }

    /** The card: a saved one from the holder's wallet (its test card only in the sandbox), or a one-time token. [card row or null, source, sandbox]. */
    private static function source(PDO $pdo, int $uid, string $type, int $hid, array $source): array
    {
        if (!empty($source['wallet'])) {
            require_once __DIR__ . '/Wallet.php';
            $c = Wallet::resolve($pdo, $uid, $type, $hid, 'wallet:' . (int) $source['wallet']);   // theirs and usable, or why not
            return [$c, ['cardOnFile' => (string) $c['card_ref']], Wallet::isTest($c)];
        }
        $tok = (string) ($source['token'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.:-]{6,300}$/', $tok)) throw new RuntimeException('The card details didn\'t come through. Nothing was held or charged. Try again.');
        return [null, ['token' => $tok], false];
    }

    /** A money call in the card's own place: a test wallet card only ever in the sandbox (as Wallet::charge). */
    private static function money(array $h, callable $f)
    {
        if (!(int) $h['sandbox']) return $f();
        return QuickBooksPay::withEnv('sandbox', function () use ($f) {
            if (QuickBooksPay::env() === 'production') throw new RuntimeException('A test card is held only in QuickBooks\' sandbox, and it couldn\'t be reached that way. Nothing was held or charged.', 402);
            return $f();
        });
    }

    private static function order(PDO $pdo, array $h): array { return Orders::get($pdo, (int) $h['order_id']) ?? ['id' => (int) $h['order_id']]; }

    /** The authorization, with the hold's own Request-Id (a resend is the same hold, 43369 (5)). No answer leaves it held with no charge id: step() sends it again. */
    private static function authorize(PDO $pdo, int $id, ?array $src = null, bool $again = true): void
    {
        $h = self::get($pdo, $id);
        if ($src === null) {   // a resend after no answer: the same card again
            if (!$h['card_id']) return;   // a one-time token isn't kept: its Request-Id is voided at the window's end
            require_once __DIR__ . '/Wallet.php';
            $c = Wallet::card($pdo, (string) $h['holder_type'], (int) $h['holder_id'], (int) $h['card_id']);
            if (!$c) { self::close($pdo, $id, 'voided', 'The card left the wallet before it could be held. Nothing was charged; everything is still in your cart.'); return; }
            $src = ['cardOnFile' => (string) $c['card_ref']];
        }
        try {
            $r = self::money($h, fn () => QuickBooksPay::holdCharge($pdo, self::order($pdo, $h), $src, (int) $h['held_cents'], (string) $h['hold_key']));
            self::set($pdo, $id, ['charge_id' => $r['id']]);
            Orders::event($pdo, (int) $h['order_id'], 'held', Orders::usd((int) $h['held_cents']) . ' held on the card (' . $r['id'] . '); nothing charged yet');
        } catch (RuntimeException $e) {
            if ($e->getCode() === 503 && $again) { self::authorize($pdo, $id, $src, false); return; }   // one resend at once, the same Request-Id (the same hold, 43369 (5))
            if ($e->getCode() === 503) {   // a saved card is sent again on the next step (the same Request-Id, so the same hold); a one-time token can't be
                $then = $h['card_id'] ? ' It is sent again by itself with the same Request-Id, so it can only ever be the one hold.' : ' A one-time card can\'t be sent again: at the window\'s end its Request-Id is voided, so nothing stays held.';
                Orders::event($pdo, (int) $h['order_id'], 'hold_unanswered', mb_substr($e->getMessage() . $then, 0, 300)); return;
            }
            self::close($pdo, $id, 'voided', self::words($e->getMessage()) . ' Everything is still in your cart.');
            Orders::event($pdo, (int) $h['order_id'], 'card_declined', mb_substr($e->getMessage(), 0, 300));
        }
    }

    private static function words(string $m): string { $m = trim($m); return str_contains($m, 'Nothing was') ? $m : rtrim($m, '.') . '. Nothing was charged.'; }

    private static function set(PDO $pdo, int $id, array $v): void
    {
        $v['updated_at'] = self::at(self::t());
        $pdo->prepare('UPDATE cart_holds SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($v))) . ' WHERE id = ?')->execute([...array_values($v), $id]);
    }

    private static function setItem(PDO $pdo, int $iid, string $state, string $why = '', bool $tried = false): void
    {
        $pdo->prepare('UPDATE cart_hold_items SET state = ?, why = ?, tries = tries + ?, updated_at = ? WHERE id = ?')->execute([$state, mb_substr($why, 0, 300), $tried ? 1 : 0, self::at(self::t()), $iid]);
    }

    /**
     * One pass of the order: send the hold again after no answer, ask each held item (confirm, then status), extend the window by itself
     * while one is still pending (never past 10 minutes), capture once when every item left is done, and void when time's up. Safe to call
     * any time; R3's page calls it while the buyer waits, the sweep for orders the buyer left. Returns the hold's state.
     */
    public static function step(PDO $pdo, int $id): string
    {
        self::ensure($pdo);
        $lock = $pdo->quote('tv-cart-hold-' . $id);
        if ((int) $pdo->query("SELECT GET_LOCK($lock, 10)")->fetchColumn() !== 1) return (string) (self::get($pdo, $id)['state'] ?? '');
        try { return self::stepLocked($pdo, $id); }
        finally { $pdo->query("SELECT RELEASE_LOCK($lock)"); }
    }

    private static function stepLocked(PDO $pdo, int $id): string
    {
        $h = self::get($pdo, $id);
        if (!$h) return '';
        if ((string) $h['invoice_void'] !== '') self::voidOldInvoice($pdo, $h);
        if ((int) $h['void_due']) {   // sent again only once its backoff step has passed (21603), whoever steps it: the sweep or the buyer's page
            if ($h['void_next_at'] !== null && self::t() < strtotime((string) $h['void_next_at'])) return (string) $h['state'];
            self::voidNow($pdo, $h, (string) $h['state'], (string) $h['why']); return (string) self::get($pdo, $id)['state'];
        }
        if ((string) $h['state'] === 'captured' || (string) $h['state'] === 'partial') { self::fulfilAll($pdo, $h); return (string) $h['state']; }
        if (!in_array($h['state'], self::OPEN, true)) return (string) $h['state'];
        $now = self::t();
        if (!(int) $h['priced']) {   // place() is still getting its invoice; nothing was held. Left that way past 10 minutes, it's closed
            // and the buyer is told once (#emailnone through close() → settled()): the page that pressed it may be gone (the CTO, #2372 moves 23419/23420)
            if ($now >= strtotime((string) $h['window_max'])) self::close($pdo, $id, 'voided', 'It didn\'t go through, so nothing was held or charged. Everything is still in your cart.');
            return (string) self::get($pdo, $id)['state'];
        }
        if ((string) $h['charge_id'] === '') {   // no answer to the hold yet
            if ($h['card_id']) self::authorize($pdo, $id);
            $h = self::get($pdo, $id);
            if (!in_array($h['state'], self::OPEN, true)) return (string) $h['state'];
            if ((string) $h['charge_id'] === '') {
                if ($now >= strtotime((string) $h['window_max'])) self::timeout($pdo, $h);
                return (string) self::get($pdo, $id)['state'];
            }
        }
        if ($h['state'] === 'held') { self::set($pdo, $id, ['state' => 'confirming']); $h['state'] = 'confirming'; }
        $pending = 0;
        foreach (self::items($pdo, $id) as $it) {
            if (!in_array($it['state'], ['waiting', 'confirming'], true)) continue;
            $a = self::adapter((string) $it['kind']);
            try { $r = $it['state'] === 'waiting' ? $a->confirm($pdo, $it, $h) : $a->status($pdo, $it, $h); }
            catch (Throwable $e) { error_log('cart hold item ' . $it['id'] . ': ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-item-' . $it['id'], 'A cart item\'s check failed in our own code (' . $it['kind'] . ', hold #' . $id . ')', mb_substr($e->getMessage(), 0, 200) . '. It is tried again on each step until the window ends, then voided. Next: the CTO reads the adapter\'s error.'); $r = ['state' => 'pending', 'why' => '']; }   // our own failure: tried again, never a stop
            $s = (string) ($r['state'] ?? 'pending');
            if ($s === 'done') self::setItem($pdo, (int) $it['id'], 'done', '', true);
            elseif ($s === 'failed') { self::setItem($pdo, (int) $it['id'], 'failed', (string) ($r['why'] ?? 'It couldn\'t be done.'), true); Orders::event($pdo, (int) $h['order_id'], 'item_failed', mb_substr($it['title'] . ': ' . ($r['why'] ?? ''), 0, 300)); }
            else { self::setItem($pdo, (int) $it['id'], 'confirming', (string) ($r['why'] ?? ''), true); $pending++; }
        }
        $items = self::items($pdo, $id);
        $failed = array_filter($items, fn ($i) => $i['state'] === 'failed');
        if (!$pending && !$failed) { self::capture($pdo, $h, $items); return (string) self::get($pdo, $id)['state']; }
        $until = strtotime((string) $h['window_until']); $max = strtotime((string) $h['window_max']);
        if ($now >= $until) {
            if (($pending || (int) $h['keep_trying']) && $now < $max) self::set($pdo, $id, ['window_until' => self::at(min($max, $now + self::WINDOW_S))]);   // extended by itself
            else self::timeout($pdo, $h);
        }
        return (string) self::get($pdo, $id)['state'];
    }

    /**
     * The one capture: every item left is done. The amount is what's kept, each line with its own tax (a removed line takes only its own;
     * the CFO's No-go 22612, point 2). After a removal the order's invoice is replaced by one of the kept lines first, with the kept lines'
     * own tax set on it as charged (the CFO's r2 Tier 4), so the invoice, the figure shown and the capture match; never above the hold.
     * The amount is fixed once (capture_due), so a resend after no answer is the same capture. A definite
     * refusal (402) is read back: still only authorized, the hold is voided and nothing is charged; captured after all, it stands (the CFO's
     * point 3, the CTO's 22614, Release & QA's point 3). On the capture, a Payment on the invoice for the captured amount (the CFO's point 3).
     */
    private static function capture(PDO $pdo, array $h, array $items): void
    {
        $id = (int) $h['id'];
        $keep = array_values(array_filter($items, fn ($i) => $i['state'] === 'done'));
        $sub = array_sum(array_map(fn ($i) => (int) $i['cents'], $keep));
        if ($sub <= 0) { self::voidNow($pdo, $h, 'voided', 'Nothing was left to buy, so the hold was voided and nothing was charged. ' . self::RELEASE_ALL); return; }
        $tax = array_sum(array_map(fn ($i) => (int) $i['tax_cents'], $keep));
        if ((int) $h['capture_due'] > 0) $cents = (int) $h['capture_due'];   // fixed already: the same capture again
        else {
            $cents = $sub + $tax;
            if (count($keep) < count($items)) {   // a line was removed: the invoice is replaced by one of the kept lines before the capture
                $o = self::order($pdo, $h);
                $no = !empty($o['invoice_id']) ? QuickBooksPay::voidInvoice($pdo, (string) $o['invoice_id']) : '';
                if ($no !== '') {   // tried again by code (the sweep), never left "by hand" (the CFO's condition before ON)
                    self::set($pdo, $id, ['invoice_void' => mb_substr((string) $o['invoice_id'], 0, 20)]);
                    Orders::event($pdo, (int) $h['order_id'], 'invoice_void_due', mb_substr('QuickBooks invoice ' . $o['invoice_no'] . ' (replaced by the kept lines) is voided again by itself: ' . $no, 0, 300));
                }
                try { $inv = self::invoice($pdo, $h, $keep, 'inv-' . (int) $h['order_id'] . '-k' . $id, $tax); }   // the kept lines' own tax, as charged, never worked out again (the CFO's r2 Tier 4)
                catch (Throwable $e) {   // tried again on the next step; at the window's end nothing is captured and the hold is voided
                    Orders::event($pdo, (int) $h['order_id'], 'needs_books', mb_substr('The kept lines\' invoice wasn\'t made yet (tried again by itself): ' . $e->getMessage(), 0, 300));
                    if (self::t() >= strtotime((string) $h['window_max'])) self::timeout($pdo, $h);
                    return;
                }
                if ((int) $inv['total_cents'] !== $sub + $tax) Orders::event($pdo, (int) $h['order_id'], 'needs_books', 'The kept lines\' invoice reads ' . Orders::usd((int) $inv['total_cents']) . ', not the ' . Orders::usd($sub + $tax) . ' captured: set its tax to ' . Orders::usd($tax) . ' in QuickBooks');
                $cents = min((int) $h['held_cents'], $sub + $tax);   // the figure the buyer pressed: the kept lines and their own tax, never above the hold
            }
            self::set($pdo, $id, ['capture_due' => $cents]);
        }
        $o = self::order($pdo, $h);
        self::set($pdo, $id, ['capture_sent' => 1]);   // from here on it's never voided or cancelled: a capture may have reached Intuit
        try { self::money($h, fn () => QuickBooksPay::captureHold($pdo, $o, (string) $h['charge_id'], $cents, 'cap-' . $id)); }
        catch (RuntimeException $e) {
            $code = $e->getCode();
            try { $r = self::money($h, fn () => QuickBooksPay::readHold($pdo, $o, (string) $h['charge_id'])); } catch (Throwable) { $r = ['status' => '']; }   // read back before anything else
            $st = (string) $r['status'];
            if (!in_array($st, ['CAPTURED', 'SETTLED'], true)) {
                if ($code === 402 && $st === 'AUTHORIZED') {   // refused for good, nothing taken: the hold is voided (a fresh row: capture_sent cleared first)
                    self::set($pdo, $id, ['capture_sent' => 0, 'capture_due' => 0]);
                    Orders::event($pdo, (int) $h['order_id'], 'capture_refused', mb_substr('The capture was refused, so the hold is voided and nothing is charged: ' . $e->getMessage(), 0, 300));
                    self::voidNow($pdo, self::get($pdo, $id), 'voided', self::words($e->getMessage()) . ' Everything is still in your cart. ' . self::RELEASE_ALL);
                    return;
                }
                // no answer, Intuit's temporary PMT-6000, or a status we can't settle: kept as it is; the same Request-Id next time is the same capture
                Orders::event($pdo, (int) $h['order_id'], $code === 402 || $code === 409 ? 'capture_refused' : 'capture_unanswered', mb_substr($e->getMessage() . ($st !== '' ? ' (read back: ' . strtolower($st) . ')' : ''), 0, 300));
                return;
            }
            if ($code === 409) Orders::event($pdo, (int) $h['order_id'], 'capture_again', 'A second capture was refused (PMT-4000); the first one stands.');
        }
        $state = $cents < (int) $h['held_cents'] ? 'partial' : 'captured';
        self::set($pdo, $id, ['state' => $state, 'captured_cents' => $cents, 'closed_at' => self::at(self::t())]);
        $pdo->prepare('UPDATE orders SET subtotal_cents = ?, tax_cents = ?, total_cents = ? WHERE id = ?')->execute([$cents - $tax, $tax, $cents, (int) $h['order_id']]);
        try { $pdo->prepare('UPDATE orders SET charge_id = ? WHERE id = ?')->execute([(string) $h['charge_id'], (int) $h['order_id']]); } catch (Throwable) {}
        $pdo->prepare("UPDATE orders SET status = 'paid', paid_at = NOW() WHERE id = ? AND status = 'pending'")->execute([(int) $h['order_id']]);
        try { Orders::record($pdo, (int) $h['order_id'], 'charge', $cents, 'charge-' . (int) $h['order_id'], 'card', 'card ' . $h['charge_id'], 'Card on our checkout page'); }
        catch (Throwable $e) { Orders::event($pdo, (int) $h['order_id'], 'needs_books', 'The card was charged (' . $h['charge_id'] . ') but the ledger didn\'t take it: ' . mb_substr($e->getMessage(), 0, 200)); }
        try {   // the Payment on the order's invoice, for what was captured, linked to the charge (the CFO's point 3)
            $p = self::money($h, fn () => QuickBooksPay::recordCardPayment($pdo, self::order($pdo, $h), (string) $h['charge_id'], 'pay-' . $id, $cents));
            Orders::event($pdo, (int) $h['order_id'], 'books', 'QuickBooks payment ' . $p['id'] . ' of ' . Orders::usd($cents) . ' on the invoice' . ($p['linked'] ? ', linked to the charge' : ''));
        } catch (Throwable $e) { Orders::event($pdo, (int) $h['order_id'], 'needs_books', mb_substr('Charged ' . Orders::usd($cents) . ' (' . $h['charge_id'] . '), but QuickBooks didn\'t take its payment on the invoice: ' . $e->getMessage(), 0, 300)); }
        Orders::event($pdo, (int) $h['order_id'], 'paid', 'Charged ' . Orders::usd($cents) . ($state === 'partial' ? ' of the ' . Orders::usd((int) $h['held_cents']) . ' hold. ' . self::RELEASE_WORDS : ' (the whole hold)'));
        self::fulfilAll($pdo, self::get($pdo, $id));
        self::settled($pdo, $id);
    }

    /** The first invoice a partial capture replaced, voided again until QuickBooks takes it (a payment on it, or its "already void", ends it too). */
    private static function voidOldInvoice(PDO $pdo, array $h): void
    {
        $no = QuickBooksPay::voidInvoice($pdo, (string) $h['invoice_void']);
        if ($no !== '' && !str_contains($no, 'has a payment') && !str_contains($no, 'has no invoice')) return;   // tried again by the sweep
        self::set($pdo, (int) $h['id'], ['invoice_void' => '']);
        Orders::event($pdo, (int) $h['order_id'], $no === '' ? 'invoice_voided' : 'needs_books', $no === '' ? 'The replaced QuickBooks invoice ' . $h['invoice_void'] . ' is voided' : 'The replaced QuickBooks invoice ' . $h['invoice_void'] . ' wasn\'t voided: ' . $no);
    }

    /** After the capture, each item starts (its adapter's fulfil), once; one that can't is tried again by the sweep and named on the order. */
    private static function fulfilAll(PDO $pdo, array $h): void
    {
        foreach (self::items($pdo, (int) $h['id']) as $it) {
            if ($it['state'] !== 'done' || $it['fulfilled_at'] !== null) continue;
            try {
                self::adapter((string) $it['kind'])->fulfil($pdo, $it, $h);
                $pdo->prepare('UPDATE cart_hold_items SET fulfilled_at = ? WHERE id = ?')->execute([self::at(self::t()), (int) $it['id']]);
                $pdo->prepare("UPDATE order_lines SET status = 'done' WHERE id = ?")->execute([(int) $it['line_id']]);
            } catch (Throwable $e) {
                Orders::event($pdo, (int) $h['order_id'], 'needs_attention', mb_substr('Paid, not started yet (tried again by itself): ' . $it['title'] . ': ' . $e->getMessage(), 0, 300));
            }
        }
    }

    /** Time's up: voided, nothing charged, everything still in the cart, and no name held. */
    private static function timeout(PDO $pdo, array $h): void
    {
        self::voidNow($pdo, $h, 'timed_out', 'It took too long to confirm everything, so nothing was charged and everything is still in your cart. ' . self::RELEASE_ALL);
    }

    /**
     * Voids a hold never captured (by its Request-Id, so even one whose hold got no answer), cancels every item, and closes the order. Refused
     * in code for a charge that was captured, in full or in part, or whose capture was sent: the issuer releases a partial capture's rest, and
     * Intuit answers a void on it with PMT-6000 while the capture stands (sandbox 43648). A void that fails is read back first: captured, it's
     * never tried again; voided or declined already, it's done; otherwise the sweep sends it again (the CFO's 21603).
     */
    private static function voidNow(PDO $pdo, array $h, string $state, string $why): void
    {
        if (in_array($h['state'], ['captured', 'partial'], true) || (int) $h['captured_cents'] > 0) { self::set($pdo, (int) $h['id'], ['void_due' => 0]); return; }   // never void a captured charge (22321)
        if ((int) $h['capture_sent']) { Orders::event($pdo, (int) $h['order_id'], 'void_refused', 'Not voided: its capture was sent, so it is read back and finished instead'); return; }
        try { self::money($h, fn () => QuickBooksPay::voidHold($pdo, self::order($pdo, $h), (string) $h['hold_key'], 'void-' . (int) $h['id'])); }
        catch (RuntimeException $e) {
            $gone = $e->getCode() === 402 && (string) $h['charge_id'] === '';   // no hold was ever made for its Request-Id
            $st = '';
            if (!$gone && (string) $h['charge_id'] !== '') {
                try { $st = (string) self::money($h, fn () => QuickBooksPay::readHold($pdo, self::order($pdo, $h), (string) $h['charge_id']))['status']; } catch (Throwable) {}
            }
            if (in_array($st, ['CAPTURED', 'SETTLED'], true)) {   // captured after all: never voided, never tried again; read back and finished as a sent capture
                self::set($pdo, (int) $h['id'], ['void_due' => 0, 'capture_sent' => 1]);
                Orders::event($pdo, (int) $h['order_id'], 'void_refused', mb_substr('Not voided: the charge reads back as captured (' . $e->getMessage() . '). Look at the order in QuickBooks.', 0, 300));
                return;
            }
            $gone = $gone || in_array($st, ['VOIDED', 'CANCELLED', 'DECLINED'], true);
            if (!$gone) {   // tried again by the sweep on the CFO's 21603 backoff; its items are cancelled now, so nothing starts and no name is held
                $tries = (int) ($h['void_tries'] ?? 0) + 1;
                $wait = self::voidWait($tries);
                self::set($pdo, (int) $h['id'], ['void_due' => 1, 'void_tries' => $tries, 'void_next_at' => self::at(self::t() + $wait * 60), 'state' => $state, 'why' => mb_substr($why, 0, 300)]);
                Orders::event($pdo, (int) $h['order_id'], 'void_unanswered', mb_substr('The void is tried again by itself in ' . ($wait === 1 ? '1 minute' : $wait . ' minutes') . ' (try ' . $tries . '): ' . $e->getMessage(), 0, 300));
                if ($tries === count(self::VOID_BACKOFF_MIN)) self::ticketEvent($pdo, 'cart-hold-void-' . (int) $h['id'], 'A cart order\'s void has had no answer from Intuit for over an hour (hold #' . (int) $h['id'] . ', order #' . (int) $h['order_id'] . ')', mb_substr($e->getMessage(), 0, 200) . '. Nothing was captured; the void is sent again every hour by itself until Intuit answers. Next: the CFO reads the hold in QuickBooks Payments.');
                self::cancelItems($pdo, $h);
                return;
            }
        }
        self::cancelItems($pdo, $h);
        self::close($pdo, (int) $h['id'], $state, $why);
    }

    /** Minutes until a void that got no answer for the $tries-th time is sent again: 1, 2, 5, 15, 60, then every 60 (21603). */
    public static function voidWait(int $tries): int
    {
        $steps = self::VOID_BACKOFF_MIN;
        return $steps[max(0, min($tries, count($steps)) - 1)];
    }

    private static function cancelItems(PDO $pdo, array $h): void
    {
        foreach (self::items($pdo, (int) $h['id']) as $it) {
            if (in_array($it['state'], ['cancelled', 'removed'], true)) continue;
            try { if ((int) $it['held']) self::adapter((string) $it['kind'])->cancel($pdo, $it, $h); } catch (Throwable $e) { error_log('cart hold cancel ' . $it['id'] . ': ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-cancel-' . $it['id'], 'A held cart item wasn\'t cancelled after its order was voided (' . $it['kind'] . ', hold #' . $h['id'] . ')', mb_substr($e->getMessage(), 0, 200) . '. Nothing was charged; what it started may still be held (a name). Next: the CTO cancels it through its adapter.'); }
            self::setItem($pdo, (int) $it['id'], 'cancelled', (string) $it['why']);
        }
    }

    private static function close(PDO $pdo, int $id, string $state, string $why): void
    {
        $h = self::get($pdo, $id);
        self::set($pdo, $id, ['state' => $state, 'void_due' => 0, 'void_next_at' => null, 'why' => mb_substr($why, 0, 300), 'closed_at' => self::at(self::t())]);
        $o = Orders::get($pdo, (int) $h['order_id']);
        if ($o && in_array($o['status'], ['pending', 'draft', 'sent'], true)) {
            try { Orders::cancelUnpaid($pdo, (int) $h['order_id'], mb_substr($why, 0, 300), 0); }   // the order is void; its items stay in the cart (nothing was taken out)
            catch (Throwable $e) { error_log('cart hold close ' . $id . ': ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-close-' . $id, 'A voided cart order wasn\'t closed (hold #' . $id . ', order #' . $h['order_id'] . ')', mb_substr($e->getMessage(), 0, 200) . '. Nothing was charged. Next: the CFO cancels the order and voids its invoice from the order page.'); }
        }
        self::settled($pdo, $id);
    }

    /** A failure the code can't settle by itself opens a ticket (FAILURE-IS-A-TICKET): one per $key while it's open. Never throws. */
    private static function ticketEvent(PDO $pdo, string $key, string $what, string $detail): void
    {
        try {
            require_once __DIR__ . '/SupportIntake.php';
            SupportIntake::receive('system', ['id' => mb_substr($key, 0, 60), 'what' => mb_substr($what, 0, 190), 'detail' => mb_substr($detail, 0, 600), 'component' => 'cart'], $pdo);
        } catch (Throwable $y) {
            if (class_exists('SupportIntake')) { try { SupportIntake::noGo($pdo, mb_substr('a cart order\'s failure couldn\'t open its ticket (' . $key . '): ' . $y->getMessage(), 0, 200), 'read the error log (cart hold) and fix its cause'); } catch (Throwable) {} }
        }
    }

    /** Once per hold: R3's emails hear it settled (the result, or "Keep trying and email me"). */
    private static function settled(PDO $pdo, int $id): void
    {
        if (self::$onSettled === null && is_file(__DIR__ . '/CartHoldEmails.php')) require_once __DIR__ . '/CartHoldEmails.php';   // the emails (#2372 R3b-2), loaded before the hold is marked told: told once, never lost
        $st = $pdo->prepare('UPDATE cart_holds SET settled_told = 1 WHERE id = ? AND settled_told = 0'); $st->execute([$id]);
        if (!$st->rowCount() || !is_callable(self::$onSettled)) return;
        try { (self::$onSettled)($pdo, self::get($pdo, $id), self::items($pdo, $id)); } catch (Throwable $e) { error_log('cart hold settled ' . $id . ': ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-settled-' . $id, 'A cart order\'s result email wasn\'t sent (hold #' . $id . ')', mb_substr($e->getMessage(), 0, 200) . '. Next: the Cart/Shop owner reads the error and sends the result from the order.'); }
    }

    /** A kept tax-only order let go: its unpaid order cancelled and its invoice voided (Orders::cancelUnpaid), once; nothing was ever held. */
    private static function dropKept(PDO $pdo, array $k, string $why): void
    {
        $st = $pdo->prepare("UPDATE cart_holds SET kept_until = NULL, kept_key = '' WHERE id = ? AND kept_until IS NOT NULL"); $st->execute([(int) $k['id']]);
        if (!$st->rowCount()) return;
        try { Orders::cancelUnpaid($pdo, (int) $k['order_id'], $why, 0); }
        catch (Throwable $e) { error_log('cart hold kept ' . $k['id'] . ': ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-kept-' . $k['id'], 'A tax-only cart order\'s invoice wasn\'t voided (hold #' . $k['id'] . ', order #' . $k['order_id'] . ')', mb_substr($e->getMessage(), 0, 200) . '. Nothing was held or charged. Next: the CFO cancels the order and voids its invoice from the order page.'); }
    }

    /** The buyer removes the items that failed (the failed-item prompt): they're never charged; the rest is captured once every other item is done. */
    public static function removeFailed(PDO $pdo, int $uid, int $id): string
    {
        $h = self::mine($pdo, $uid, $id);
        if (!in_array($h['state'], self::OPEN, true)) throw new RuntimeException('This order has finished already.');
        foreach (self::items($pdo, $id) as $it) {
            if ($it['state'] !== 'failed') continue;
            try { self::adapter((string) $it['kind'])->cancel($pdo, $it, $h); } catch (Throwable $e) { error_log('cart hold remove ' . $it['id'] . ': ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-remove-' . $it['id'], 'A failed cart item the buyer removed wasn\'t cancelled (' . $it['kind'] . ', hold #' . $id . ')', mb_substr($e->getMessage(), 0, 200) . '. It is never charged. Next: the CTO cancels it through its adapter.'); }
            self::setItem($pdo, (int) $it['id'], 'removed', (string) $it['why']);
            $pdo->prepare("UPDATE order_lines SET status = 'cancelled' WHERE id = ?")->execute([(int) $it['line_id']]);
            Orders::event($pdo, (int) $h['order_id'], 'item_removed', mb_substr('Removed by the buyer, never charged: ' . $it['title'], 0, 300), $uid);
        }
        return self::step($pdo, $id);
    }

    /** "Keep trying and email me": the system keeps going to the window's end by itself, and R3's email says how it ended. */
    public static function keepTrying(PDO $pdo, int $uid, int $id): void
    {
        $h = self::mine($pdo, $uid, $id);
        if (!in_array($h['state'], self::OPEN, true)) throw new RuntimeException('This order has finished already.');
        self::set($pdo, $id, ['keep_trying' => 1]);
        Orders::event($pdo, (int) $h['order_id'], 'keep_trying', 'The buyer asked us to keep trying and email them', $uid);
    }

    /** Cancel before the capture: the hold is voided, nothing is charged, everything stays in the cart. Refused once captured. */
    public static function cancel(PDO $pdo, int $uid, int $id): void
    {
        $h = self::mine($pdo, $uid, $id);
        if (!in_array($h['state'], self::OPEN, true)) throw new RuntimeException('This order has finished already, so it can\'t be cancelled here.');
        $lock = $pdo->quote('tv-cart-hold-' . $id);
        if ((int) $pdo->query("SELECT GET_LOCK($lock, 10)")->fetchColumn() !== 1) throw new RuntimeException('This order is being worked on. Try again in a moment.');
        try {
            $h = self::get($pdo, $id);
            if (!in_array($h['state'], self::OPEN, true)) throw new RuntimeException('This order has finished already, so it can\'t be cancelled here.');
            if ((int) $h['capture_sent']) throw new RuntimeException('Your payment is being finished (it was sent to the bank), so it can\'t be cancelled now. It finishes by itself, and you\'re never charged twice.', 409);   // never "cancelled" and then charged (Release & QA's No-go 22620, point 1)
            self::voidNow($pdo, $h, 'voided', 'You cancelled it, so nothing was charged and everything is still in your cart. ' . self::RELEASE_ALL);
        } finally { $pdo->query("SELECT RELEASE_LOCK($lock)"); }
    }

    /**
     * The backstop for orders the buyer left (a transaction never waits on a person, 21597): each open order past its window is stepped
     * (extended by itself, or voided at 10 minutes), a void that got no answer is sent again, and a paid item not started yet is tried
     * again. Run on each place(), every minute by the Fast job cart_hold_tick (so a left order's hold ends within a minute of its window, the
     * CTO's 22613), and by pay_wait_tick as the fail-safe. A void with no answer waits for its void_next_at (21603). Past SWEEP_BUDGET_S it starts no further order (move 545). Returns how many it looked at.
     */
    public static function sweep(PDO $pdo): int
    {
        // switched off and never on: nothing to look at, and no table made (Release & QA's 22620, point 5). Switched off after being on
        // (the way back, cart-switchoff-58): the orders already placed are still finished here, never left held (support #58)
        if (!self::on() && !(int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds'")->fetchColumn()) return 0;
        $t0 = microtime(true); $over = fn () => microtime(true) - $t0 >= self::$sweepBudgetS;   // real time, never the test's clock (move 545)
        try { self::ensure($pdo); } catch (Throwable $e) { error_log('cart hold sweep: ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-sweep', 'The cart orders\' sweep couldn\'t read its tables', mb_substr($e->getMessage(), 0, 200) . '. Orders left open aren\'t voided until it can. Next: the CTO reads the database error.'); return 0; }
        $kq = $pdo->prepare("SELECT * FROM cart_holds WHERE kept_until IS NOT NULL AND kept_until <= ? ORDER BY id LIMIT 50");   // a kept tax-only invoice past its time: voided (#2372 R3b-3)
        $kq->execute([self::at(self::t())]);
        foreach ($kq->fetchAll(PDO::FETCH_ASSOC) as $k) if (!$over()) self::dropKept($pdo, $k, 'Not placed within 10 minutes of seeing the tax. Nothing was held or charged.');
        $st = $pdo->prepare("SELECT h.id FROM cart_holds h WHERE (h.state IN ('held','confirming') AND h.window_until <= ?) OR (h.void_due = 1 AND (h.void_next_at IS NULL OR h.void_next_at <= ?)) OR h.invoice_void <> ''
            OR (h.state IN ('captured','partial') AND EXISTS (SELECT 1 FROM cart_hold_items i WHERE i.hold_id = h.id AND i.state = 'done' AND i.fulfilled_at IS NULL)) ORDER BY h.id LIMIT 50");
        $st->execute([self::at(self::t()), self::at(self::t())]);
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) { if ($over()) break; $n++; try { self::step($pdo, (int) $id); } catch (Throwable $e) { error_log('cart hold sweep ' . $id . ': ' . $e->getMessage()); self::ticketEvent($pdo, 'cart-hold-step-' . $id, 'The sweep couldn\'t step a cart order (hold #' . $id . ')', mb_substr($e->getMessage(), 0, 200) . '. It is tried again on the next sweep. Next: the CTO reads the error.'); } }
        return $n;
    }
}
