<?php
// app/lib/CartHeldRenewal.php — a plan's scheduled renewal, held (#2372 R2; Cart/Shop's ruling on 20895 and the CFO's 20896), on
// R1's CartHoldAdapter (app/lib/CartHold.php, move 22587). No cart line and no person: Billing::renew holds the plan and its packs
// on the account's saved wallet card (capture:false), this adapter's confirm extends the period, and CartHold captures once; the
// Sales Receipt and the email come only with the capture. Not confirmed in the window: released, the period put back, Needs
// attention raised by renew(). The item's ref is the renewal's subscription_charges row (its lines, and the period as it was).
declare(strict_types=1);

require_once __DIR__ . '/CartPaidItems.php';

final class CartHeldRenewal extends CartItem
{
    public function held(): bool { return true; }

    private static function row(array $item): int { return (int) ($item['ref'] ?? 0); }

    /** The renewal's price as held: its lines' total (the plan at the price it was taken at, its packs, the promo). */
    public function price(PDO $pdo, array $line, array $holder): array
    {
        $r = Billing::renewalHeld($pdo, (int) ($line['ref'] ?? 0));
        if (!$r) return ['cents' => 0, 'note' => '', 'waits' => '', 'why' => 'The renewal is gone.'];
        return ['cents' => (int) array_sum(array_column($r['lines'], 1)), 'note' => implode(', ', array_column($r['lines'], 0)), 'waits' => '', 'why' => ''];
    }

    public function confirm(PDO $pdo, array $item, array $hold): array { return Billing::renewalConfirm($pdo, self::row($item), (int) $hold['id']); }
    public function status(PDO $pdo, array $item, array $hold): array { return $this->confirm($pdo, $item, $hold); }
    public function cancel(PDO $pdo, array $item, array $hold): void { Billing::renewalRelease($pdo, self::row($item), (int) $hold['id']); }
    public function fulfil(PDO $pdo, array $item, array $hold): void { Billing::renewalCaptured($pdo, self::row($item), (int) $hold['id'], (string) ($hold['charge_id'] ?? '')); }
}

foreach (['plan_renewal', 'pack_renewal'] as $k) CartHold::adapt($k, new CartHeldRenewal());   // a plan and its packs: one hold, one item
