<?php
// app/lib/CartHoldEmails.php — the email when a cart order settles (#2372 R3b-2; round 33 of design/2372-cart: #emailok "You're all set",
// #emailnone "Nothing was charged"; the PM's design approve 23281). It's what "Keep trying and email me" promises (#resolving), and every
// order's confirmation with its receipt. CartHold calls it once per hold (CartHold::$onSettled, set below; CartHold::settled loads this file
// before it marks the hold told, so no order ends without it). A send that fails throws, and CartHold opens the ticket.
//   - captured or partial: #emailok, each item with its direct link to where it's used (round 26: Plans, the Gallery, the GO Code, the
//     domain's set-up) and the receipt (the lines, the tax, the total and the card). A partial capture names what wasn't bought and says
//     CartHold::RELEASE_WORDS.
//   - voided or timed out: #emailnone, with CartHold::RELEASE_ALL (the whole hold goes back: the CFO's 22612 point 4 and 23271), never the
//     drawing's older "Your bank releases it". Not after the buyer's own Cancel order: the page tells them at once (#cancelled).
//   - A plan or pack renewal's hold: never; Billing's own receipt and release emails tell its owner.
// To the person who placed it and the order's billing email (a business's, or its owner's: 2372-cart-build.md), each once. The site's own
// mail (Mailer, as ORDERS: R36): staging keeps it, and a test account gets nothing (Mailer::send says so; decisions/0145 §3, R29).
declare(strict_types=1);

require_once __DIR__ . '/CartHold.php';
require_once __DIR__ . '/Orders.php';
require_once __DIR__ . '/Billing.php';

final class CartHoldEmails
{
    /** Kinds whose holds are told by their own owner (Billing::renewHeld's receipt and release emails), not here. */
    public const OWN_MAIL = ['plan_renewal', 'pack_renewal'];
    /** Tests only: called in place of Mailer::send, fn (to, subject, text, name, html): string (Mailer's answer). */
    public static ?Closure $send = null;

    /** CartHold::$onSettled: the result email, once per hold. Throws if any send failed (CartHold::settled opens the ticket). */
    public static function settled(PDO $pdo, array $h, array $items): void
    {
        $m = self::compose($pdo, $h, $items);
        if (!$m) return;
        $failed = [];
        foreach ($m['to'] as $who => $to) {
            try {
                if (self::$send) $r = (self::$send)($to, $m['subject'], $m['text'], $m['name'], $m['html']);
                else { require_once __DIR__ . '/Mailer.php'; $r = Mailer::send($to, $m['subject'], $m['text'], $m['name'], 'ORDERS', $m['html']); }
                Orders::event($pdo, (int) $h['order_id'], 'emailed', mb_substr('"' . $m['subject'] . '" to ' . $who . ': ' . $r, 0, 300));
            } catch (Throwable $e) {
                $failed[] = $who . ': ' . $e->getMessage();
                Orders::event($pdo, (int) $h['order_id'], 'email_failed', mb_substr('"' . $m['subject'] . '" to ' . $who . ' wasn\'t sent: ' . $e->getMessage(), 0, 300));
            }
        }
        if ($failed) throw new RuntimeException(mb_substr('The order\'s email wasn\'t sent (' . implode('; ', $failed) . ')', 0, 300));
    }

    /**
     * The email for a settled hold: ['kind' => ok|none, 'to' => [who => address], 'name', 'subject', 'text', 'html'], or null when none is
     * sent (still open, the buyer cancelled, or a renewal). Public for the tests and the renders.
     */
    public static function compose(PDO $pdo, array $h, array $items): ?array
    {
        $state = (string) $h['state'];
        if (in_array($state, CartHold::OPEN, true)) return null;
        if ($items && !array_filter($items, fn ($i) => !in_array((string) $i['kind'], self::OWN_MAIL, true))) return null;   // a renewal: Billing tells its owner
        if ($state === 'voided' && str_starts_with((string) $h['why'], 'You cancelled it')) return null;   // the buyer's own Cancel order (CartHold::cancel's words): the page said it at once
        $o = Orders::get($pdo, (int) $h['order_id']) ?? [];
        $no = $o ? Orders::no($o) : '#' . (int) $h['order_id'];
        $type = (string) $h['holder_type']; $hid = (int) $h['holder_id'];
        $u = self::user($pdo, (int) $h['user_id']);
        $first = self::first((string) ($u['display_name'] ?? '') ?: (string) ($o['bill_name'] ?? ''));
        $to = [];
        if (filter_var($u['email'] ?? '', FILTER_VALIDATE_EMAIL)) $to['the buyer'] = (string) $u['email'];
        $bill = trim((string) ($o['bill_email'] ?? ''));
        if (filter_var($bill, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($bill), array_map('strtolower', $to), true)) $to['the billing email'] = $bill;
        if (!$to) return null;
        $biz = $type === 'listing' ? (string) (Billing::owner($pdo, $type, $hid)['name'] ?? '') : '';
        $card = self::card($pdo, $h);
        $site = rtrim((string) (getenv('SITE_BASE') ?: 'https://traversence.com'), '/');
        $for = $type === 'listing' ? '?for=listing:' . $hid : '';
        $m = in_array($state, ['captured', 'partial'], true)
            ? self::ok($pdo, $h, $items, $o, $no, $first, $biz, $card, $site, $for)
            : self::none($h, $items, $no, $first, $biz, $card, $site, $for);
        return $m + ['to' => $to, 'name' => (string) ($u['display_name'] ?? '') ?: (string) ($o['bill_name'] ?? '')];
    }

    /** #emailok: everything bought, each with its link, and the receipt. */
    private static function ok(PDO $pdo, array $h, array $items, array $o, string $no, string $first, string $biz, string $card, string $site, string $for): array
    {
        $kept = array_values(array_filter($items, fn ($i) => $i['state'] === 'done'));
        $left = array_values(array_filter($items, fn ($i) => in_array($i['state'], ['failed', 'removed', 'cancelled'], true)));
        $cents = (int) $h['captured_cents'];
        $when = self::when($pdo, (int) $h['user_id'], (string) ($h['closed_at'] ?: $h['updated_at']));
        $title = 'Good news' . ($first !== '' ? ', ' . $first : '') . ': ' . ($biz !== '' ? $biz . '\'s order' : 'your order') . ' is confirmed.';
        $p = [($left ? 'Everything you kept is set up' : 'Everything is set up') . ', and we charged ' . Orders::usd($cents) . ' to ' . $card . ' at ' . $when . '.'];
        $rows = [];
        foreach ($kept as $i) $rows[] = self::where($i, (string) $h['holder_type'], (int) $h['holder_id'], $o, $site);
        $after = [];
        if ($left) $after[] = self::names(array_column($left, 'title')) . (count($left) === 1 ? ' wasn\'t' : ' weren\'t') . ' bought, so ' . (count($left) === 1 ? 'it wasn\'t' : 'they weren\'t') . ' charged. ' . CartHold::RELEASE_WORDS;
        $receipt = [];
        foreach ($kept as $i) $receipt[] = [(string) $i['title'], (int) $i['cents']];
        $tax = array_sum(array_map(fn ($i) => (int) $i['tax_cents'], $kept));
        $sum = array_sum(array_column($receipt, 1)) + $tax;
        if ($sum !== $cents) throw new RuntimeException('The receipt doesn\'t add up: its lines and tax come to ' . Orders::usd($sum) . ', but ' . Orders::usd($cents) . ' was charged. Nothing was emailed; the CFO compares the order\'s lines with its charge.');   // never a receipt that doesn't match the charge (the PM's design check)
        $see = [['See your order', $site . '/qr/cart.php?order=' . (int) $h['id'] . ($for !== '' ? '&' . substr($for, 1) : '')]];
        return ['kind' => 'ok', 'subject' => 'You\'re all set · Order ' . $no, 'title' => $title]
            + self::render($title, $p, $rows, $after, ['lines' => $receipt, 'tax' => $tax, 'total' => $cents, 'card' => $card, 'no' => $no], $see);
    }

    /** #emailnone: nothing charged, everything still in the cart, the hold released. */
    private static function none(array $h, array $items, string $no, string $first, string $biz, string $card, string $site, string $for): array
    {
        $held = (string) $h['charge_id'] !== '';   // a hold was made (CartHold::view gives the release words only then)
        $stuck = array_values(array_filter($items, fn ($i) => (int) $i['held'] && ($i['state'] === 'failed' || $i['why'] !== '' || $h['state'] === 'timed_out')));
        $amt = Orders::usd((int) $h['held_cents']);
        $title = 'Nothing was charged' . ($first !== '' ? ', ' . $first : '') . '.';
        $lead = $stuck && $h['state'] === 'timed_out' ? self::names(array_column($stuck, 'title')) . ' didn\'t go through after several tries'
            : ($biz !== '' ? $biz . '\'s order' : 'Your order') . ' ' . $no . ' didn\'t go through';
        $p = [$lead . ', so ' . ($held ? 'we released the ' . $amt . ' hold on ' . $card . '. ' . CartHold::RELEASE_ALL : 'nothing was held or charged on ' . $card . '.')];
        $dom = array_filter($stuck ?: $items, fn ($i) => (string) $i['kind'] === 'domain_purchase' || (string) $i['kind'] === 'domain');
        $p[] = 'Everything\'s still in your cart.' . ($dom ? ' The name isn\'t reserved, so someone else could register it.' : '');
        $links = [['Back to my cart', $site . '/qr/cart.php' . $for]];
        if ($dom) $links[] = ['Find another name', $site . '/shop/domains.php' . $for];
        return ['kind' => 'none', 'subject' => 'Nothing was charged; your cart is waiting · Order ' . $no, 'title' => $title]
            + self::render($title, $p, [], [], null, $links);
    }

    /** One bought item: its line, and its direct link to where it's used (round 26). [text, [[label, url]…]] */
    private static function where(array $i, string $type, int $hid, array $o, string $site): array
    {
        $k = (string) $i['kind']; $t = (string) $i['title'];
        if ($k === 'go_code') {
            require_once __DIR__ . '/QrIssue.php';
            return [$t . ' is live.', [['Open your GO Codes', $o && !empty($o['access_token']) ? QrIssue::manageUrl($o) : $site . '/qr/manage.php']]];
        }
        if (str_starts_with($k, 'domain')) {
            require_once __DIR__ . '/AccountDomains.php';
            return [$t . ($k === 'domain_renewal' ? ' is renewed.' : ' is yours.'), [['Set up your domain', AccountDomains::tabUrl($type, $hid)]]];
        }
        if (str_starts_with($k, 'storage_') && $type === 'user') return [$t . ' is added: your Gallery has more room.', [['Open your Gallery', $site . '/gallery/']]];
        if (isset(Billing::ADDONS[$k]) || $k === 'pack') return [$t . ' is added.', [['See your plan', Billing::link($type, $hid)]]];
        return [$t . ' is on.', [['See what\'s included', Billing::link($type, $hid)]]];
    }

    /** The email in both forms: plain text, and the site's card (Mailer::card's layout and colours; tables, so Outlook draws it too). */
    private static function render(string $title, array $paras, array $rows, array $after, ?array $receipt, array $links): array
    {
        $e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $font = 'font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;'; $wrap = 'overflow-wrap:anywhere;word-break:break-word;';
        $pS = 'margin:0 0 14px;' . $wrap . $font . 'font-size:16px;line-height:24px;color:#3E2B1F';
        $aS = 'color:#92400E;font-weight:600';
        $a = fn (array $l): string => '<a href="' . $e($l[1]) . '" style="' . $aS . '">' . $e($l[0]) . '</a>';
        $text = $title . "\n\n" . implode("\n\n", $paras) . "\n";
        $html = '';
        foreach ($paras as $p) $html .= '<p style="' . $pS . '">' . $e($p) . '</p>';
        if ($rows) {
            $html .= '<ul style="margin:0 0 14px;padding-left:20px;' . $font . 'font-size:16px;line-height:24px;color:#3E2B1F">';
            foreach ($rows as [$line, $ls]) {
                $html .= '<li style="margin:0 0 12px;' . $wrap . '">' . $e($line) . '<br>' . implode(' · ', array_map($a, $ls)) . '</li>';   // the link on its own line, as drawn
                $text .= "\n- " . $line . implode('', array_map(fn ($l) => "\n  " . $l[0] . ': ' . $l[1], $ls));
            }
            $html .= '</ul>'; $text .= "\n";
        }
        foreach ($after as $p) { $html .= '<p style="' . $pS . '">' . $e($p) . '</p>'; $text .= "\n" . $p . "\n"; }
        if ($receipt) {
            $td = 'padding:4px 0;' . $font . 'font-size:14px;line-height:20px;color:#3E2B1F;';
            $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 14px;border-top:1px solid #EADFC4;border-bottom:1px solid #EADFC4">'
                   . '<tr><td colspan="2" style="padding:8px 0 4px;' . $font . 'font-size:13px;font-weight:700;color:#6B5638">Receipt · Order ' . $e($receipt['no']) . '</td></tr>';
            $text .= "\nReceipt · Order " . $receipt['no'] . "\n";
            $row = function (string $l, int $c, bool $b = false) use (&$html, &$text, $e, $td) {
                $html .= '<tr><td style="' . $td . 'overflow-wrap:anywhere;word-break:break-word;' . ($b ? 'font-weight:700;' : '') . '">' . $e($l) . '</td><td align="right" style="' . $td . 'white-space:nowrap;padding-left:12px;' . ($b ? 'font-weight:700;' : '') . '">' . Orders::usd($c) . '</td></tr>';
                $text .= '  ' . $l . ': ' . Orders::usd($c) . "\n";
            };
            foreach ($receipt['lines'] as [$l, $c]) $row($l, $c);
            if ($receipt['tax'] > 0) $row('Tax', $receipt['tax']);
            $row('Charged to ' . $receipt['card'], $receipt['total'], true);
            $html .= '</table>';
        }
        $html .= '<p style="margin:0 0 6px;' . $font . 'font-size:16px;line-height:24px">' . implode(' · ', array_map($a, $links)) . '</p>';
        $text .= "\n" . implode("\n", array_map(fn ($l) => $l[0] . ': ' . $l[1], $links)) . "\n\nQuestions about your order? Reply to this email, or write to support@traversence.com.\n\nTraversence\n";
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#EFE3C8" style="background:#EFE3C8"><tr><td align="center" style="padding:24px 12px">'
              . '<!--[if mso]><table role="presentation" width="560" align="center" cellpadding="0" cellspacing="0"><tr><td><![endif]-->'
              . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" bgcolor="#FFFBF2" style="width:100%;max-width:560px;background:#FFFBF2;border:1px solid #CBB98D;border-radius:12px">'
              . '<tr><td bgcolor="#3E2B1F" style="padding:14px 28px;border-radius:12px 12px 0 0;font-family:Georgia,serif;font-size:20px;font-weight:700;color:#F7EFDC">Traversence</td></tr>'
              . '<tr><td style="padding:24px 28px 12px;' . $wrap . 'font-family:Georgia,serif;font-size:21px;line-height:28px;font-weight:700;color:#3E2B1F">' . $e($title) . '</td></tr>'
              . '<tr><td style="padding:0 28px 14px">' . $html . '</td></tr>'
              . '<tr><td style="padding:12px 28px;border-top:1px solid #EADFC4;' . $font . 'font-size:12px;line-height:18px;color:#6B5638">Questions about your order? Reply to this email, or write to <a href="mailto:support@traversence.com" style="color:#92400E">support@traversence.com</a>.</td></tr>'
              . '</table><!--[if mso]></td></tr></table><![endif]--></td></tr></table>';
        return ['text' => $text, 'html' => $html];
    }

    /** "A", "A and B", "A, B and C". */
    private static function names(array $n): string
    {
        $n = array_values(array_map('strval', $n));
        return count($n) < 2 ? (string) ($n[0] ?? '') : implode(', ', array_slice($n, 0, -1)) . ' and ' . end($n);
    }

    private static function first(string $name): string { $w = preg_split('/\s+/', trim($name)) ?: []; return (string) ($w[0] ?? ''); }

    private static function user(PDO $pdo, int $uid): array
    {
        try { $st = $pdo->prepare('SELECT email, display_name FROM users WHERE id = ?'); $st->execute([$uid]); return $st->fetch(PDO::FETCH_ASSOC) ?: []; }
        catch (Throwable) { return []; }
    }

    /** The card the hold was on, as the wallet names it ("your Visa ··4242"); a card typed in at checkout is "your card". */
    private static function card(PDO $pdo, array $h): string
    {
        if (!(int) $h['card_id']) return 'your card';
        try { $st = $pdo->prepare('SELECT label FROM wallet_cards WHERE id = ?'); $st->execute([(int) $h['card_id']]); $l = trim((string) $st->fetchColumn()); return $l !== '' ? 'your ' . $l : 'your card'; }
        catch (Throwable) { return 'your card'; }
    }

    /** The moment, in the buyer's own zone where we know it (their notification settings, Notify's quiet hours), else the site's, labelled (R27). */
    private static function when(PDO $pdo, int $uid, string $at): string
    {
        $tz = '';
        try { $st = $pdo->prepare('SELECT tz FROM comms_quiet WHERE user_id = ?'); $st->execute([$uid]); $tz = (string) $st->fetchColumn(); } catch (Throwable) {}
        try { $z = new DateTimeZone($tz !== '' ? $tz : date_default_timezone_get()); } catch (Throwable) { $z = new DateTimeZone('UTC'); }
        $d = (new DateTimeImmutable($at ?: 'now', new DateTimeZone(date_default_timezone_get())))->setTimezone($z);
        return $d->format('g:i A T') . ' on ' . $d->format('M j');
    }
}

CartHold::$onSettled = [CartHoldEmails::class, 'settled'];
