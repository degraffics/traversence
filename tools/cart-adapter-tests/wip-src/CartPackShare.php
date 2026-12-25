<?php
// app/lib/CartPackShare.php — a storage or AI pack's price in the cart, for the account it's for (#2372 R2; ADR 22350, the CFO):
// on a paid plan it's prorated to that plan's period (Billing::previewAddon: Dec 24 to Jan 9 on $5.95 is $3.07) and renews with
// it; with a plan for that account in the same cart it starts with the plan, a full period; on Free or a trial it "Waits for a
// plan": not charged and not in the total, with Add a plan (the cart's Review and the change of customer both read this).
declare(strict_types=1);

require_once __DIR__ . '/Billing.php';

final class CartPackShare
{
    public const WAITS = 'Waits for a plan';

    /**
     * ['cents' (0 when it waits), 'note' (what Review says under it), 'waits' ('' or WAITS), 'why' ('' or why it can't be
     * bought: the Maps add-on on a plan that doesn't take it), 'renews' (Y-m-d or ''), 'month' (its full price a period)].
     */
    public static function price(PDO $pdo, int $uid, string $type, int $id, string $addon, int $qty = 1): array
    {
        $qty = max(1, min(20, $qty));
        if (!isset(Billing::ADDONS[$addon])) return ['cents' => 0, 'note' => '', 'waits' => '', 'why' => 'That isn\'t something we sell.', 'renews' => '', 'month' => 0];
        $s = Billing::current($pdo, $type, $id);
        $paid = $s && $s['status'] === 'active' && Billing::planPrice((string) $s['plan'], 'month') > 0;
        $inCart = $paid ? '' : self::planInCart($pdo, $uid, $type, $id);   // a change of plan in the cart: the pack still prorates to the running period
        $plan = $inCart !== '' ? $inCart : ($paid ? (string) $s['plan'] : '');
        $cycle = $inCart !== '' ? self::cartCycle($pdo, $uid, $type, $id) : ($paid ? (string) $s['cycle'] : 'month');
        $per = Billing::addonPrice($addon, $cycle, $qty);
        $every = Billing::usd($per) . ($cycle === 'year' ? '/year' : '/month');
        if ($plan === '') return ['cents' => 0, 'waits' => self::WAITS, 'why' => '', 'renews' => '', 'month' => $per,
            'note' => self::WAITS . ': packs go on a paid plan' . ($s && $s['status'] === 'trial' ? ' once the trial is kept' : '') . '. Add a plan, and it starts with it. Not charged now.'];
        if ($paid && ($c = self::changeInCart($pdo, $uid, $type, $id)) !== '' && Billing::addonWhyNot($addon, $c) === '') $plan = $c;   // the Maps add-on with an upgrade to a plan that takes it
        if (($why = Billing::addonWhyNot($addon, $plan)) !== '') return ['cents' => 0, 'note' => '', 'waits' => '', 'why' => $why, 'renews' => '', 'month' => $per];
        $setup = (Billing::ADDON_SETUP[$addon] ?? 0) * $qty;
        if ($inCart !== '') {   // starts with the plan in this cart: the whole first period
            $renews = date('Y-m-d', strtotime(self::today() . ($cycle === 'year' ? ' +1 year' : ' +1 month')));
            return ['cents' => $per + $setup, 'waits' => '', 'why' => '', 'renews' => $renews, 'month' => $per,
                'note' => 'Starts with the plan; renews with it, ' . date('M j', strtotime($renews)) . ' at ' . $every . '.'];
        }
        $end = (string) $s['period_end'];
        $cents = Billing::previewAddon($s, $addon, $qty);   // the rest of the period, and a setup once
        return ['cents' => $cents, 'waits' => '', 'why' => '', 'renews' => $end, 'month' => $per,
            'note' => Billing::usd($cents - $setup) . ' to ' . date('M j', strtotime($end)) . ($setup ? ', ' . Billing::usd($setup) . ' setup once' : '') . ', then ' . $every . ' with the plan.'];
    }

    /** The paid main plan for this account in the member's cart, or ''. */
    private static function planInCart(PDO $pdo, int $uid, string $type, int $id): string
    {
        $mains = array_keys(array_filter(Billing::PLANS, fn ($p, $k) => Billing::kind((string) $k) === '' && $p[2] > 0, ARRAY_FILTER_USE_BOTH));
        $st = $pdo->prepare("SELECT item FROM cart_plans WHERE user_id = ? AND owner_type = ? AND owner_id = ? AND item IN ('" . implode("','", $mains) . "') LIMIT 1");
        $st->execute([$uid, $type, $id]);
        return (string) ($st->fetchColumn() ?: '');
    }

    private static function changeInCart(PDO $pdo, int $uid, string $type, int $id): string { return self::planInCart($pdo, $uid, $type, $id); }

    private static function cartCycle(PDO $pdo, int $uid, string $type, int $id): string
    {
        $st = $pdo->prepare("SELECT cycle FROM cart_plans WHERE user_id = ? AND owner_type = ? AND owner_id = ? AND item = ? LIMIT 1");
        $st->execute([$uid, $type, $id, self::planInCart($pdo, $uid, $type, $id)]);
        return (string) $st->fetchColumn() === 'year' ? 'year' : 'month';
    }

    private static function today(): string { return date('Y-m-d', (int) (getenv('BILLING_NOW') ? strtotime((string) getenv('BILLING_NOW')) : time())); }
}
