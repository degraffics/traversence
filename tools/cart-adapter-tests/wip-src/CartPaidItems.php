<?php
// app/lib/CartPaidItems.php — the cart's item adapters for what isn't held (#2372 R2; Planning 22590), on R1's contract
// CartHoldAdapter (app/lib/CartHold.php, move 22587): a plan the order starts or changes, a pack, a month of Pro, Keep in 4K.
// None needs confirming: confirm() says done at once, and fulfil() runs only after the order's one capture (decisions/0098's
// note of 2026-12-25). Nothing here calls a card: Billing's own start, changePlan and addAddon run inside
// Billing::paidByHold(), which records each charge as paid by the captured hold (R29: the money moved through
// QuickBooksPay::guardReal/testHere in CartHold, never here). The held kinds are in CartHeldDomain.php and CartHeldRenewal.php.
declare(strict_types=1);

require_once __DIR__ . '/CartHold.php';
require_once __DIR__ . '/Billing.php';

/** What every adapter shares: reading R1's rows, and the plan charges paid by the hold. */
abstract class CartItem implements CartHoldAdapter
{
    public function held(): bool { return false; }

    /** Nothing to confirm: done at once. */
    public function confirm(PDO $pdo, array $item, array $hold): array { return ['state' => 'done', 'why' => '']; }
    public function status(PDO $pdo, array $item, array $hold): array { return $this->confirm($pdo, $item, $hold); }
    /** Nothing was started: the line stays in the cart, as it was. */
    public function cancel(PDO $pdo, array $item, array $hold): void {}

    /** The holder an adapter prices for: [type, id] from R1's holder (type/id, or holder_type/holder_id). */
    protected static function holder(array $h): array
    {
        $t = (string) ($h['type'] ?? $h['holder_type'] ?? 'user');
        return [$t === 'listing' ? 'listing' : 'user', (int) ($h['id'] ?? $h['holder_id'] ?? 0)];
    }

    /** The cart line (cart_plans row) behind a place line or a hold item: its ref is the cart_plans id (a row passed whole is used as it is). */
    protected static function line(PDO $pdo, array $x): array
    {
        if (isset($x['item'], $x['owner_type'], $x['user_id'])) return $x;
        $st = $pdo->prepare('SELECT * FROM cart_plans WHERE id = ?'); $st->execute([(int) ($x['ref'] ?? 0)]);
        $l = $st->fetch(PDO::FETCH_ASSOC);
        if (!$l) throw new RuntimeException('The cart line for this item is gone.');
        return $l;
    }

    /** The person who placed the order. */
    protected static function buyer(array $hold): int { return (int) ($hold['user_id'] ?? 0); }

    /** The order's number (orders.id) once Place order made it, else 0. */
    protected static function orderId(array $hold): int { return (int) ($hold['order_id'] ?? 0); }

    /** The wallet card the hold was taken on ('wallet:<id>'): the card a plan or a domain then renews on. */
    protected static function card(array $hold): string
    {
        $c = (int) ($hold['wallet_card_id'] ?? $hold['card_id'] ?? 0);
        if ($c <= 0) throw new RuntimeException('The order has no card in the wallet to renew on.');
        return 'wallet:' . $c;
    }

    /** Runs $f with Billing's charges recorded as paid by this captured hold. */
    protected static function paid(array $hold, callable $f)
    {
        return Billing::paidByHold(['id' => (int) $hold['id'], 'charge_id' => (string) ($hold['charge_id'] ?? '')], $f);
    }
}

/** A plan in the cart: started by the order (a new card on file is the hold's), or a change of plan now. */
final class CartPlanItem extends CartItem
{
    public function price(PDO $pdo, array $line, array $holder): array
    {
        [$type, $id] = self::holder($holder); $line = self::line($pdo, $line);
        $plan = (string) $line['item']; $cycle = (string) ($line['cycle'] ?? 'month') === 'year' ? 'year' : 'month';
        if ((Billing::PLANS[$plan][1] ?? '') !== $type) return ['cents' => 0, 'note' => '', 'waits' => '', 'why' => 'That plan is for a ' . ($type === 'user' ? 'business' : 'personal account') . '.'];
        $s = Billing::current($pdo, $type, $id, Billing::kind($plan));
        if ($s && $s['status'] !== 'trial') {   // a change of plan: an upgrade charged now for the rest of the period, a smaller one at the renewal
            $p = Billing::previewChange($s, $plan);
            if ($p['when'] === 'same') return ['cents' => 0, 'note' => '', 'waits' => '', 'why' => 'That\'s the plan now.'];
            return ['cents' => (int) $p['charge'], 'waits' => '', 'why' => '', 'renews' => (string) $s['period_end'],
                'note' => $p['when'] === 'renewal' ? 'Starts at the renewal, ' . date('M j', strtotime((string) $s['period_end'])) . ': nothing now.' : 'The rest of the period, to ' . date('M j', strtotime((string) $s['period_end'])) . ', then ' . Billing::usd(Billing::planPrice($plan, $cycle)) . ($cycle === 'year' ? '/year' : '/month') . '.'];
        }
        $cents = Billing::planPrice($plan, $cycle);
        return ['cents' => $cents, 'waits' => '', 'why' => '', 'renews' => date('Y-m-d', strtotime(self::today() . ($cycle === 'year' ? ' +1 year' : ' +1 month'))),
            'note' => 'Renews ' . date('M j', strtotime(self::today() . ($cycle === 'year' ? ' +1 year' : ' +1 month'))) . ' at ' . Billing::usd($cents) . ($cycle === 'year' ? '/year' : '/month') . '.'];
    }

    /** After the capture: the plan starts (renewing on the hold's card) or changes. Fulfil plans before their packs. */
    public function fulfil(PDO $pdo, array $item, array $hold): void
    {
        $l = self::line($pdo, $item);
        $type = (string) $l['owner_type']; $id = (int) $l['owner_id']; $plan = (string) $l['item'];
        $s = Billing::current($pdo, $type, $id, Billing::kind($plan));
        self::paid($hold, function () use ($pdo, $hold, $s, $type, $id, $plan, $l) {
            if ($s && $s['status'] !== 'trial') Billing::changePlan($pdo, (int) $s['id'], $plan);
            else Billing::start($pdo, self::buyer($hold), $type, $id, $plan, (string) ($l['cycle'] ?? 'month'), [], self::card($hold));
        });
    }

    private static function today(): string { return date('Y-m-d', (int) (getenv('BILLING_NOW') ? strtotime((string) getenv('BILLING_NOW')) : time())); }
}

/** A storage or AI pack: prorated to its account's plan, or "Waits for a plan" (CartPackShare). */
final class CartPackItem extends CartItem
{
    public function price(PDO $pdo, array $line, array $holder): array
    {
        require_once __DIR__ . '/CartPackShare.php';
        [$type, $id] = self::holder($holder); $line = self::line($pdo, $line);
        return CartPackShare::price($pdo, (int) $line['user_id'], $type, $id, (string) $line['item'], max(1, (int) ($line['qty'] ?? 1)));
    }

    /** After the capture: the pack goes on the account's plan (a plan started by the same order is fulfilled first). */
    public function fulfil(PDO $pdo, array $item, array $hold): void
    {
        $l = self::line($pdo, $item);
        $s = Billing::current($pdo, (string) $l['owner_type'], (int) $l['owner_id']);
        if (!$s || $s['status'] !== 'active' || Billing::planPrice((string) $s['plan'], 'month') === 0) throw new RuntimeException('Waits for a plan: the pack can\'t go on until the account has a paid plan.');
        self::paid($hold, fn () => Billing::addAddon($pdo, (int) $s['id'], (string) $l['item'], max(1, (int) $l['qty'])));
    }
}

/** A one-off: a month of Personal Pro, or Keep a video in 4K (app/lib/OneOffs.php). For a person only. */
final class CartOneOffItem extends CartItem
{
    public function price(PDO $pdo, array $line, array $holder): array
    {
        require_once __DIR__ . '/OneOffs.php';
        [$type, $id] = self::holder($holder); $line = self::line($pdo, $line);
        $k = (string) $line['item'];
        if (!isset(OneOffs::KINDS[$k])) return ['cents' => 0, 'note' => '', 'waits' => '', 'why' => 'That isn\'t something we sell.'];
        if ($type !== 'user') return ['cents' => OneOffs::KINDS[$k][1], 'note' => '', 'waits' => '', 'why' => ($k === 'pro_month' ? 'A month of Pro' : 'Keep in 4K') . ' is for a person only.'];
        $why = OneOffs::whyNot($pdo, (int) $line['user_id'], $k, (int) $line['owner_id']);
        return ['cents' => OneOffs::KINDS[$k][1], 'note' => $k === 'pro_month' ? 'One month; nothing renews.' : 'Once.', 'waits' => '', 'why' => $why];
    }

    public function fulfil(PDO $pdo, array $item, array $hold): void
    {
        require_once __DIR__ . '/OneOffs.php';
        $l = self::line($pdo, $item);
        OneOffs::fulfil($pdo, self::buyer($hold), (string) $l['item'], (int) $l['owner_id'], self::orderId($hold));
    }
}

// R1's kinds (CartMove, 22587): one adapter each, reading the cart line's item
// R1's kinds (CartMove, 22587) and each item (looked up first): one adapter per kind, reading the cart line's item
CartHold::adapt('plan', new CartPlanItem());
foreach (array_keys(Billing::PLANS) as $k) if (Billing::planPrice((string) $k, 'month') > 0) CartHold::adapt((string) $k, new CartPlanItem());
CartHold::adapt('pack', new CartPackItem());
foreach (array_keys(Billing::ADDONS) as $k) CartHold::adapt((string) $k, new CartPackItem());
foreach (['oneoff', 'pro_month', 'keep_4k'] as $k) CartHold::adapt($k, new CartOneOffItem());
