<?php
// app/lib/CartCheckout.php — a member's Place order in the new cart, and what the page shows while it goes through (#2372 R3b-1; round 33 of
// design/2372-cart: #review #placing #neterr #unknown #done #resolving #timeout #cancelled #regfail #regdone #partial).
// It moves no money itself: every hold, capture and void is R1's (CartHold, through QuickBooksPay's guardReal, R29). Here:
//   - quote(): Review's lines, taken from the cart itself (CartLines::lines, never from the page: Release & QA's R3a-1 note) and each priced
//     by its own adapter's quote(), with its note (the registrant and WHOIS privacy, "Waits for a plan", a prorated pack).
//   - place(): CartHold::place with those lines; the page's prices and tax are checked there (409 with old → new). The tax is the order's own
//     invoice's (QuickBooks' Automated Sales Tax), never an estimate: a first press with GO Codes in it gets the figure back to show.
//   - view(): the order now, stepped while it's open (R1: "R3's page calls it while the buyer waits"; the sweep does it for orders left).
declare(strict_types=1);

require_once __DIR__ . '/CartHold.php';
require_once __DIR__ . '/CartLines.php';
foreach (['CartPaidItems', 'CartHeldDomain', 'CartHeldRenewal'] as $f) if (is_file(__DIR__ . '/' . $f . '.php')) require_once __DIR__ . '/' . $f . '.php';   // R2's adapters register themselves

final class CartCheckout
{
    /** After this long with a held item still confirming, the page offers Keep trying and email me (round 33 #resolving: "a little longer"). */
    public const SLOW_S = 20;
    /** Tax-only presses per holder (the CFO's Tier 4 on R3b-1, move 23399): each makes and voids one QuickBooks invoice, so at most this many in TAX_TRIES_S. */
    public const TAX_TRIES = 5;
    public const TAX_TRIES_S = 600;

    /**
     * Review's lines for the holder: [{key, kind, ref, title, cents, note, waits, why, renews, held}], and what they come to. A line that
     * waits for a plan or can't be bought (its why) is shown with its words, never held or charged (the CFO). $o: the GO Codes' owner.
     */
    public static function quote(PDO $pdo, int $uid, array $holder, ?array $o): array
    {
        $L = CartLines::lines($pdo, $uid, $holder, $o, null);
        $out = ['lines' => [], 'subtotal_cents' => 0, 'taxed' => false, 'locked' => (string) $L['locked']];
        foreach ($L['lines'] as $l) {
            if (!empty($l['out']) || !empty($l['setup'])) continue;   // a setup is in its pack's price (CartPackShare); an out line is never in an order
            [$kind, $ref] = self::kindOf($pdo, $uid, $l);
            $q = ['cents' => (int) $l['cents'], 'note' => '', 'waits' => '', 'why' => ''];
            $held = false;
            try {
                $a = CartHold::adapter($kind); $held = $a->held();
                $line = ['kind' => $kind, 'ref' => $ref, 'title' => (string) $l['name'], 'cents' => (int) $l['cents']];
                $q = method_exists($a, 'quote') ? $a->quote($pdo, $line, $holder) : $a->price($pdo, $line, $holder);
            } catch (Throwable $e) { $q['why'] = $e->getMessage(); }
            $why = trim((string) ($q['why'] ?? '')); $waits = trim((string) ($q['waits'] ?? ''));
            $row = ['key' => (string) $l['key'], 'kind' => $kind, 'ref' => $ref, 'title' => (string) $l['name'], 'cents' => (int) ($q['cents'] ?? 0),
                'note' => (string) ($q['note'] ?? ''), 'waits' => $waits, 'why' => $why, 'renews' => (string) ($q['renews'] ?? ''), 'held' => $held, 'per' => (string) $l['per']];
            $out['lines'][] = $row;
            if ($why !== '' || $waits !== '') continue;
            $out['subtotal_cents'] += $row['cents'];
            if ($kind === 'go_code') $out['taxed'] = true;
        }
        return $out;
    }

    /** A cart line's adapter kind and ref: a GO Code by its id; a plan line by its item (each item's adapter is looked up first); a domain by its domain_cart row. */
    private static function kindOf(PDO $pdo, int $uid, array $l): array
    {
        $p = explode(':', (string) $l['key']);
        if ($p[0] === 'code') return ['go_code', (string) (int) ($p[1] ?? 0)];
        $st = $pdo->prepare('SELECT item, owner_id FROM cart_plans WHERE id = ? AND user_id = ?'); $st->execute([(int) ($p[1] ?? 0), $uid]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: ['item' => (string) ($l['item'] ?? ''), 'owner_id' => 0];
        $item = (string) $r['item'];
        if (in_array($item, ['domain_purchase', 'domain_renewal'], true)) return [$item, (string) (int) $r['owner_id']];
        return [$item !== '' && CartHold::has($item) ? $item : (string) $l['kind'], (string) (int) ($p[1] ?? 0)];
    }

    /**
     * Place order. $sent: {key: cents} as Review showed them; $tax: Review's tax in cents, or null while the page doesn't know it yet.
     * Returns ['id' => hold id] once there's an order, or ['result' => changed|tax|declined|unavailable, 'why' => …] with nothing held:
     *   changed: a price moved (Review is quoted again); tax: the order's real tax, to show before the buyer presses again;
     *   declined: the bank said no (back to Billing, round 33 #declined); unavailable: the payment service or QuickBooks didn't answer (#neterr).
     */
    public static function place(PDO $pdo, int $uid, array $holder, ?array $o, array $sent, ?int $tax, array $source, array $bill, string $key): array
    {
        $q = self::quote($pdo, $uid, $holder, $o);
        if ($q['locked'] !== '') { $h = CartHold::locked($pdo, $holder); if ($h) return ['id' => (int) $h['id']]; }   // the same cart's order going through: show it, never a second
        $lines = []; $moved = [];
        foreach ($q['lines'] as $l) {
            if ($l['why'] !== '' || $l['waits'] !== '') continue;
            if (!array_key_exists($l['key'], $sent) || (int) $sent[$l['key']] !== $l['cents']) $moved[] = $l['title'];
            $lines[] = ['kind' => $l['kind'], 'ref' => $l['ref'], 'title' => $l['title'], 'cents' => $l['cents']];
        }
        foreach (array_keys($sent) as $k) if (!in_array($k, array_column($q['lines'], 'key'), true)) $moved[] = 'an item that left the cart';
        if ($moved) return ['result' => 'changed', 'why' => 'Your order changed since you looked (' . implode(', ', array_unique($moved)) . '). Look it over and place it again. Nothing was held or charged.', 'quote' => $q];
        // the tax: none to work out without a GO Code (plans, packs and domains are NON), so 0 then and no invoice made only to read it;
        // with one and unknown, place() makes the invoice, refuses (voided, nothing held) and tells us its figure for Review's second press
        $bill['tax_cents'] = $tax ?? ($q['taxed'] ? -1 : 0);
        CartHold::ensure($pdo);
        if ($q['taxed'] && self::taxTries($pdo, $holder) >= self::TAX_TRIES) {   // never another invoice made only to show the tax (the CFO's cap)
            if ($tax === null) throw new RuntimeException('You\'ve checked the tax several times in a few minutes, so placing is paused for this cart. Try again in about 10 minutes. Nothing was held or charged.');
            $bill['reuse_only'] = 1;   // past the cap, only a press with the tax on the holder's live kept invoice (same lines, address, card mode) goes on: CartHold::place refuses any other before it makes an invoice (Release & QA's No-go on ed8762ac)
        }
        try {
            return ['id' => CartHold::place($pdo, $uid, $holder, $lines, $source, $bill, $key)];
        } catch (RuntimeException $e) {
            $m = $e->getMessage(); $c = (int) $e->getCode();
            if ($c === 409 && preg_match('/The tax changed since you looked: \$[\d,.]+ → \$([\d,]+)\.(\d\d)\./u', $m, $t)) {
                $cents = (int) str_replace(',', '', $t[1]) * 100 + (int) $t[2];
                return ['result' => 'tax', 'tax_cents' => $cents, 'why' => $tax === null ? '' : $m];
            }
            if ($c === 409) return ['result' => 'changed', 'why' => $m, 'quote' => self::quote($pdo, $uid, $holder, $o)];
            if ($c === 402) return ['result' => 'declined', 'why' => $m];
            if ($c === 503) return ['result' => 'unavailable', 'why' => $m];
            if ($c === 429) throw new RuntimeException($m);   // paused past the cap (CartHold::place): the same words as the press with the tax unknown
            throw $e;
        }
    }

    /** The holder's orders refused for the tax in the last TAX_TRIES_S (CartHold::place made each one's invoice and voided it). */
    private static function taxTries(PDO $pdo, array $holder): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM cart_holds WHERE holder_type = ? AND holder_id = ? AND state = 'voided' AND why LIKE 'The tax changed since you looked%' AND created_at >= ?");
        $st->execute([(string) ($holder['type'] ?? ''), (int) ($holder['id'] ?? 0), date('Y-m-d H:i:s', (CartHold::$now ?? time()) - self::TAX_TRIES_S)]);
        return (int) $st->fetchColumn();
    }

    /** Where a bought item is used (round 33 #regdone: each item's direct link): [group, link, its label]. */
    private static function where(array $h, string $kind): array
    {
        $t = (string) $h['holder_type']; $id = (int) $h['holder_id'];
        if ($kind === 'go_code') return ['code', '/qr/', 'Open'];
        if (str_starts_with($kind, 'domain')) { require_once __DIR__ . '/AccountDomains.php'; return ['domain', AccountDomains::tabUrl($t, $id), 'Domains']; }
        $g = isset(Billing::ADDONS[$kind]) || in_array($kind, ['pack', 'pack_renewal'], true) ? 'pack' : (in_array($kind, ['oneoff', 'pro_month', 'keep_4k'], true) ? 'oneoff' : 'plan');
        return [$g, Billing::link($t, $id), 'Plans'];
    }

    /** The order as the page draws it, stepped first while it's open. Only for one who may pay for it (CartHold::view checks). */
    public static function view(PDO $pdo, int $uid, int $id): array
    {
        $v = CartHold::view($pdo, $uid, $id);
        if ($v['open']) { CartHold::step($pdo, $id); $v = CartHold::view($pdo, $uid, $id); }
        $h = $v['hold']; $now = time();
        $o = Orders::get($pdo, (int) $h['order_id']) ?? [];
        $items = []; $kept = 0; $pending = false;
        foreach ($v['items'] as $i) {
            [$g, $link, $label] = self::where($h, (string) $i['kind']);
            $items[] = ['title' => (string) $i['title'], 'kind' => $g, 'state' => (string) $i['state'], 'why' => (string) $i['why'], 'held' => (bool) (int) $i['held'],
                'cents' => (int) $i['cents'], 'tax_cents' => (int) $i['tax_cents'], 'link' => $link, 'label' => $label];
            if (!in_array($i['state'], ['failed', 'removed', 'cancelled'], true)) $kept += (int) $i['cents'] + (int) $i['tax_cents'];
            if ((int) $i['held'] && in_array($i['state'], ['waiting', 'confirming'], true)) $pending = true;
        }
        $at = fn ($t) => $t ? date('c', strtotime((string) $t)) : '';
        return ['id' => (int) $h['id'], 'no' => $o ? Orders::no($o) : (string) $h['order_id'], 'state' => (string) $h['state'], 'open' => $v['open'], 'unanswered' => $v['unanswered'],
            'at' => $at($h['created_at']), 'closed' => $at($h['closed_at'] ?? null), 'until' => $at($h['window_until']), 'keep' => (bool) (int) $h['keep_trying'],
            'held_cents' => (int) $h['held_cents'], 'tax_cents' => (int) $h['tax_cents'], 'captured_cents' => (int) $h['captured_cents'], 'kept_cents' => $kept,
            'slow' => $v['open'] && $pending && $now - (int) strtotime((string) $h['created_at']) >= self::SLOW_S,
            'items' => $items, 'failed' => array_column($v['failed'], 'title'), 'why' => (string) $h['why'], 'release' => (string) $v['release'],
            'email' => (string) ($o['bill_email'] ?? '')];
    }
}
