<?php
// app/lib/CartHeldDomain.php — a domain in the cart's one held order (#2372 R2), on R1's CartHoldAdapter (app/lib/CartHold.php,
// move 22587): bought or renewed through Name.com (app/lib/AccountDomains.php). Held: the order's full amount is authorized
// first, then the name is registered (confirm), and only then is the order captured; a refusal is a failed item, never charged,
// and no answer is pending, asked again within the window with the same idempotency key, so it can't register twice. Timed out
// or cancelled: nothing registered, the line stays in the cart, the name isn't held. The registrant is the account the cart is
// for (a business's name as its organisation), shown before Place order, with the WHOIS privacy setting kept when the cart moves.
declare(strict_types=1);

require_once __DIR__ . '/CartPaidItems.php';
require_once __DIR__ . '/AccountDomains.php';

final class CartHeldDomain extends CartItem implements CartMoveAware
{
    public function held(): bool { return true; }

    /** The domain_cart row behind a place line or a hold item (its ref is the domain_cart id; a cart_plans row: its owner_id). */
    private static function row(PDO $pdo, array $x): array
    {
        $r = AccountDomains::cartRow($pdo, isset($x['item'], $x['owner_type'], $x['user_id']) ? (int) $x['owner_id'] : (int) ($x['ref'] ?? 0));
        if (!$r) throw new RuntimeException('That domain isn\'t in the cart any more.');
        return $r;
    }

    public function price(PDO $pdo, array $line, array $holder): array
    {
        [$type, $id] = self::holder($holder);
        $r = self::row($pdo, $line);
        $p = AccountDomains::heldPrice($pdo, $r, $type, $id);
        [$org, $person, $privacy] = AccountDomains::registrantOf($r);
        $yrs = max(1, (int) ($r['years'] ?? 1));
        $renews = date('Y-m-d', strtotime('+' . ($r['kind'] === 'renewal' ? 1 : $yrs) . ' years'));
        $who = $type === 'listing' ? AccountDomains::ownerName($pdo, 'listing', $id) : ($org !== '' ? $org : $person);
        $note = ($r['kind'] === 'renewal' ? 'Renews for a year. ' : 'Registered to ' . ($who !== '' ? $who : 'you') . ($person !== '' && $who !== $person ? ' (contact ' . $person . ')' : '') . ', ' . ($privacy ? 'with' : 'without') . ' WHOIS privacy. ')
            . 'Renews ' . date('M j, Y', strtotime($renews)) . ' at ' . AccountDomains::usd((int) $r['renew_cents'] ?: $p['cents']) . '/year. '
            . 'With a domain, the order is held while it ' . ($r['kind'] === 'renewal' ? 'renews' : 'registers') . ', then charged. Non-refundable once ' . ($r['kind'] === 'renewal' ? 'renewed' : 'registered') . '.';
        return ['cents' => (int) $p['cents'], 'note' => $note, 'waits' => '', 'why' => (string) $p['why'], 'renews' => $renews, 'registrant' => $who, 'privacy' => $privacy];
    }

    /** Registers (or renews) it at Name.com, after the authorization and before the capture. */
    public function confirm(PDO $pdo, array $item, array $hold): array
    {
        try {
            $r = self::row($pdo, $item);
            if ($r['kind'] === 'renewal') { AccountDomains::renewHeld($pdo, self::buyer($hold), $r, (int) $hold['id'], self::orderId($hold)); return ['state' => 'done', 'why' => '', 'ref' => (string) $r['domain_id']]; }
            $p = AccountDomains::heldPrice($pdo, $r, (string) $r['owner_type'], (int) $r['owner_id']);
            if ($p['why'] !== '') return ['state' => 'failed', 'why' => $p['why']];
            if ($p['cents'] > (int) ($item['cents'] ?? $r['price_cents'])) return ['state' => 'failed', 'why' => $r['domain'] . '\'s price changed to ' . AccountDomains::usd($p['cents']) . ': nothing was registered or charged for it.'];
            $did = AccountDomains::registerHeld($pdo, self::buyer($hold), $r, (int) $hold['id'], self::orderId($hold), (int) ($hold['card_id'] ?? 0));
            return ['state' => 'done', 'why' => '', 'ref' => (string) $did];
        } catch (Throwable $x) {
            if (self::noAnswer($x)) return ['state' => 'pending', 'why' => 'Name.com hasn\'t answered yet.'];
            return ['state' => 'failed', 'why' => mb_substr($x->getMessage(), 0, 240)];
        }
    }

    /** Asked again on each retry: the same registration (its key), never a second. */
    public function status(PDO $pdo, array $item, array $hold): array { return $this->confirm($pdo, $item, $hold); }

    /** Voided, timed out or removed: nothing was registered, so nothing to undo; the line stays in the cart and the name isn't held. */
    public function cancel(PDO $pdo, array $item, array $hold): void
    {
        $r = AccountDomains::cartRow($pdo, (int) ($item['ref'] ?? 0));
        if (!$r || ($item['state'] ?? '') !== 'done') return;
        // registered, then not captured (the contract never voids after a done held item; this is the record if it ever does)
        $did = self::domainId($pdo, $r);
        $msg = 'The order (hold ' . (int) $hold['id'] . ') was voided after ' . $r['domain'] . ' was ' . ($r['kind'] === 'renewal' ? 'renewed' : 'registered') . ': our team settles it (charge it, or let it lapse).';
        if ($did > 0) AccountDomains::event($pdo, $did, 'attention', $msg, self::orderId($hold) ?: null);
        error_log('cart hold ' . (int) $hold['id'] . ': ' . $msg);
    }

    /** After the capture: the line is paid; the domain was registered in confirm and renews on the hold's card. */
    public function fulfil(PDO $pdo, array $item, array $hold): void
    {
        $r = self::row($pdo, $item);
        $did = self::domainId($pdo, $r);
        if ($did <= 0) throw new RuntimeException($r['domain'] . ' was paid, but its registration isn\'t found: our team checks it.');
        AccountDomains::event($pdo, $did, 'paid', 'Paid ' . AccountDomains::usd((int) ($item['cents'] ?? $r['price_cents'])) . ' in the cart\'s order' . (self::orderId($hold) ? ' #' . self::orderId($hold) : '') . ' (charged once, after it ' . ($r['kind'] === 'renewal' ? 'renewed' : 'registered') . ').', self::orderId($hold) ?: null, self::buyer($hold) ?: null);
    }

    /**
     * The change of customer (CartMoveAware: CartMove calls it inside its transaction, after the row's owner moved): the
     * registrant becomes the account it moved to, the WHOIS privacy setting kept. $row: {table 'domain_cart', id, line, kind,
     * item, title, cents, row}. Returns what Undo needs. A renewal keeps its domain's registrant (price() says why it stays).
     */
    public function moved(PDO $pdo, array $row, array $from, array $to, int $moveId): array
    {
        [$type, $id] = self::holder($to);
        return ['dc' => (int) $row['id'], 'who' => AccountDomains::setRegistrant($pdo, (int) $row['id'], $type, $id), 'from' => self::holder($from), 'move' => $moveId];
    }

    /** Undo, before anything is registered: the registrant and the account as they were. */
    public function unmoved(PDO $pdo, array $row, array $undo): void
    {
        [$type, $id] = $undo['from'];
        AccountDomains::setRegistrant($pdo, (int) $undo['dc'], $type, $id, (string) $undo['who']);
    }

    /** The account_domains row a cart line registered (or renews). */
    private static function domainId(PDO $pdo, array $r): int
    {
        if ($r['kind'] === 'renewal') return (int) $r['domain_id'];
        $st = $pdo->prepare("SELECT id FROM account_domains WHERE domain = ? AND owner_type = ? AND owner_id = ? AND source = 'bought'"); $st->execute([$r['domain'], $r['owner_type'], (int) $r['owner_id']]);
        return (int) ($st->fetchColumn() ?: 0);
    }

    private static function noAnswer(Throwable $x): bool
    {
        return (bool) preg_match('/isn.t answering|paused for a moment|timed? ?out|didn.t answer/i', $x->getMessage());
    }
}

foreach (['domain', 'domain_purchase', 'domain_renewal'] as $k) CartHold::adapt($k, new CartHeldDomain());   // by kind or by item (CartHold looks the item up first): a purchase or a renewal, by its domain_cart row
