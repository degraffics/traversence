<?php
// /api/go-codes.php — GO Codes: getting codes, the cart, checkout and Manage GO Codes (decisions/0095, 0096).
// For a member or a guest (no account needed; a guest's codes are theirs by a private key in their browser). POST with
// the page's form token (X-CSRF-Token). All JSON; a logo is sent first through /api/upload.php (target go_logo) and named here by its id.
//   {action: 'status'}                    -> {member, free_left, free_total, price_cents, blocked, buying_open, cart, codes, orders, bill}
//   {action: 'create', type, title, f, style: {dark, light, round}, logo: id}  -> {code, free} + status
//   {action: 'fix', id, f, title}         fix what it holds while it's in the cart (once issued, our team corrects it)
//   {action: 'remove', id}                out of the cart
//   {action: 'checkout', bill: {name, email, street, city, state, zip}} -> {order: {id, pay_url, manage, total_cents, …}}
//   {action: 'pay', order_id, token}     pays it with the card form's one-time token (the card went to Intuit, not here)
//   {action: 'cancel', order_id}          back to the cart before paying
//   {action: 'refresh'}                   asks QuickBooks about orders waiting for payment -> {issued} + status
//   Plans and packs in the same cart (decisions/0154 §6; members only, app/lib/CartPlans.php): status carries `plans`
//   (by account, with what's due now and how it's paid) and `plan_tokens` (card tokens the plans need);
//   {action: 'plan_add', type: 'user'|'listing', id, item, cycle} · {action: 'plan_remove', line} · {action: 'plans_pay', tokens: [...]}
//   The cart's lines (#2372 R3a-1, app/lib/CartLines.php): status carries `lines` (the person's cart: one list, one
//   subtotal, Saved for later, the last removal to Undo). A business's cart: {action: 'lines', type: 'listing', id}.
//   Each takes a line's key ('plan:<id>' or 'code:<id>') and the holder (type, id; the person's own when left out):
//   {action: 'line_save', key} · {action: 'line_unsave', key} (Move to cart) · {action: 'line_qty', key, qty} (a pack, 1-20)
//   {action: 'line_remove', key} -> {removed: {key, name}} (kept a day for Undo) · {action: 'line_undo', key}
//   {action: 'wallet', type, id} -> {wallet: {cards: [{pick, label, exp, default, expired}], pick, update}} (reads only)
//   A member's Place order (#2372 R3b-1, app/lib/CartCheckout.php; R1's CartHold moves the money, through guardReal, R29), each with the holder (type, id):
//   {action: 'hold_quote'} -> {quote: {lines: [{key, kind, title, cents, note, waits, why, renews, held}], subtotal_cents, taxed}, hold: open order id or 0}
//   {action: 'hold_place', sent: {key: cents}, tax_cents (or null), pick: 'wallet:<id>'|'new', token (a new card's one-time token), bill: {street, city, state, zip}, key}
//     -> {hold: view} or {result: changed|tax|declined|unavailable, why, tax_cents, quote}: nothing held then
//   {action: 'hold_view', hold} (stepped while open) · {action: 'hold_keep', hold} (Keep trying and email me) · {action: 'hold_remove_failed', hold} · {action: 'hold_cancel', hold}
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/QrIssue.php';
require_once __DIR__ . '/../../app/lib/QuickBooksPay.php';
require_once __DIR__ . '/../../app/lib/CartPlans.php';
require_once __DIR__ . '/../../app/lib/CartLines.php';

Response::requireMethod('POST');
Response::requireCsrf();
$me = Auth::currentUser();
$pdo = Database::connection();
if (!QrIssue::ready($pdo)) Response::error('GO Codes are being set up. Try again soon.', 503, 'not_ready');
$form = !empty($_POST['action']);
$b = $form ? $_POST : Response::jsonBody();
$action = (string) ($b['action'] ?? '');
$o = QrIssue::owner($me, in_array($action, ['create', 'checkout'], true));   // a guest's key is made when they first add a code
if ($me) { $g = QrIssue::guestKey(); if ($g !== '') QrIssue::claim($pdo, (int) $me['id'], $g); else QrIssue::claim($pdo, (int) $me['id']); }

// a promotion (decisions/0108) is kept with the cart until checkout, and checked again then
require_once __DIR__ . '/../../app/lib/Promotions.php';
$who = fn (string $email = '') => ['type' => $me ? 'user' : 'guest', 'id' => $me ? (int) $me['id'] : 0, 'uid' => $me ? (int) $me['id'] : 0, 'email' => $email !== '' ? $email : (string) ($me['email'] ?? '')];
$promo = function (string $email = '') use ($pdo, $who): ?array {
    $c = (string) ($_SESSION['tv_go_promo'] ?? '');
    if ($c === '') return null;
    try { return Promotions::check($pdo, $c, 'cart', $who($email)); } catch (RuntimeException) { unset($_SESSION['tv_go_promo']); return null; }
};

$status = function () use ($pdo, $o, $me, $promo): array {
    $bill = ['name' => '', 'email' => ''];
    if ($me) $bill = ['name' => (string) ($me['display_name'] ?? ''), 'email' => (string) ($me['email'] ?? '')];
    $last = QrIssue::orders($pdo, $o)[0] ?? null;   // a returning guest: their last details, to check out faster
    if ($last && $bill['email'] === '') $bill = ['name' => (string) $last['bill_name'], 'email' => (string) $last['bill_email']];
    return ['member' => (bool) $me, 'free_left' => QrIssue::freeLeft($pdo, $o), 'free_total' => QrIssue::FREE_TOTAL, 'price_cents' => QrIssue::PRICE_CENTS,
            'blocked' => QrIssue::blocked($pdo, $o), 'buying_open' => QuickBooksPay::open($pdo),
            'pay' => ['token_url' => QuickBooksPay::tokenUrl(), 'test' => QuickBooksPay::env() !== 'production', 'mock' => QuickBooksPay::env() === 'mock'], 'cart' => QrIssue::withPromo(QrIssue::cart($pdo, $o), $p = $promo()),
            'promo' => $p ? ['code' => $p['code'], 'offer' => Promotions::offer($p)] : null, 'codes' => QrIssue::listFor($pdo, $o), 'orders' => QrIssue::orders($pdo, $o), 'bill' => $bill]
        + ($me && CartPlans::ready($pdo) ? ['plans' => CartPlans::groups($pdo, (int) $me['id']), 'plan_tokens' => CartPlans::tokensNeeded($pdo, (int) $me['id'])] : ['plans' => [], 'plan_tokens' => 0])
        + ['lines' => CartLines::lines($pdo, $me ? (int) $me['id'] : 0, ['type' => 'user', 'id' => $me ? (int) $me['id'] : 0], $o, $p)];
};
// the cart a line action is for: the person's own (with their GO Codes), or a business's they handle billing for
$holder = function () use ($pdo, $me, $b): array {
    $t = (string) ($b['type'] ?? 'user');
    if (!$me) { if ($t === 'listing') Response::error('Sign in first: a business\'s cart belongs to its account.', 401, 'unauthenticated'); return ['type' => 'user', 'id' => 0]; }
    return CartLines::holder($pdo, (int) $me['id'], $t, (int) ($b['id'] ?? 0));
};

try {
    switch ($action) {
        case 'status':
            Response::success($status());
        case 'keep4k_add':   // Keep a video in 4K ($0.99): into the one cart (app/lib/OneOffs.php)
            if (!$me) Response::error('Sign in first.', 401, 'unauthenticated');
            require_once __DIR__ . '/../../app/lib/OneOffs.php';
            OneOffs::addKeep4k($pdo, (int) $me['id'], (int) ($b['media'] ?? 0));
            Response::success($status());
        case 'pro_month_add':   // a single month of Personal Pro, paid once (app/lib/OneOffs.php, Billing::oneMonth)
            if (!$me) Response::error('Sign in first.', 401, 'unauthenticated');
            require_once __DIR__ . '/../../app/lib/OneOffs.php';
            OneOffs::addProMonth($pdo, (int) $me['id']);
            Response::success($status());
        case 'plan_add':
        case 'plan_remove':
        case 'plans_pay':
            if (!$me) Response::error('Sign in first: a plan belongs to an account.', 401, 'unauthenticated');
            if (!CartPlans::ready($pdo)) throw new RuntimeException('Plans in the cart are being set up. Use the Plans page for now.');
            $u = (int) $me['id'];
            if ($action === 'plan_add') CartPlans::add($pdo, $u, (string) ($b['type'] ?? 'user'), (int) ($b['id'] ?? 0), (string) ($b['item'] ?? ''), (string) ($b['cycle'] ?? 'month'));
            elseif ($action === 'plan_remove') CartPlans::remove($pdo, $u, (int) ($b['line'] ?? 0));
            else { $done = CartPlans::pay($pdo, $u, array_map('strval', (array) ($b['tokens'] ?? []))); Response::success(['paid' => $done] + $status()); }
            Response::success($status());
        case 'lines':
            $h = $holder();
            Response::success(['lines' => CartLines::lines($pdo, $me ? (int) $me['id'] : 0, $h, $h['type'] === 'user' ? $o : QrIssue::owner($me, false, (int) $h['id']), $promo())]);
        case 'line_save':
        case 'line_unsave':
        case 'line_qty':
        case 'line_remove':
        case 'line_undo':
            $h = $holder(); $u = $me ? (int) $me['id'] : 0; $k = (string) ($b['key'] ?? '');
            $mine = $h['type'] === 'user' ? $o : QrIssue::owner($me, false, (int) $h['id']);   // a business's GO Codes (R1, 20740 point 7)
            if (!$me && !str_starts_with($k, 'code:')) Response::error('Sign in first: that line belongs to an account.', 401, 'unauthenticated');
            $extra = [];
            if ($action === 'line_save' || $action === 'line_unsave') CartLines::save($pdo, $u, $h, $mine, $k, $action === 'line_save');
            elseif ($action === 'line_qty') $extra['qty'] = CartLines::qty($pdo, $u, $h, $k, (int) ($b['qty'] ?? 0));
            elseif ($action === 'line_remove') $extra['removed'] = CartLines::remove($pdo, $u, $h, $mine, $k);
            else CartLines::undo($pdo, $u, $h, $mine, $k);
            Response::success($extra + ($h['type'] === 'user' ? $status() : ['lines' => CartLines::lines($pdo, $u, $h, $mine, null)]));
        case 'hold_quote':
        case 'hold_place':
        case 'hold_view':
        case 'hold_keep':
        case 'hold_remove_failed':
        case 'hold_cancel':   // a member's Place order and its result (#2372 R3b-1); switched off with the cart's new checkout (CartHold::ON)
            if (!$me) Response::error('Sign in first: this order belongs to an account.', 401, 'unauthenticated');
            require_once __DIR__ . '/../../app/lib/CartCheckout.php';
            if (!CartHold::on()) Response::error('Placing your order here opens with the next update. Nothing was held or charged.', 409, 'not_on');
            $u = (int) $me['id'];
            if ($action === 'hold_quote' || $action === 'hold_place') {
                $h = $holder(); $mine = $h['type'] === 'user' ? $o : QrIssue::owner($me, false, (int) $h['id']);
                if ($action === 'hold_quote') { $open = CartHold::locked($pdo, $h); Response::success(['quote' => CartCheckout::quote($pdo, $u, $h, $mine), 'hold' => $open ? (int) $open['id'] : 0]); }
                $pick = (string) ($b['pick'] ?? '');
                $source = preg_match('/^wallet:(\d+)$/', $pick, $w) ? ['wallet' => (int) $w[1]] : ['token' => (string) ($b['token'] ?? '')];
                $bb = is_array($b['bill'] ?? null) ? $b['bill'] : [];
                $bill = ['name' => (string) ($bb['name'] ?? ''), 'email' => '', 'street' => (string) ($bb['street'] ?? ''), 'city' => (string) ($bb['city'] ?? ''), 'state' => (string) ($bb['state'] ?? ''), 'zip' => (string) ($bb['zip'] ?? '')];
                $sent = []; foreach ((is_array($b['sent'] ?? null) ? $b['sent'] : []) as $k => $c) $sent[(string) $k] = (int) $c;
                $tax = isset($b['tax_cents']) && is_numeric($b['tax_cents']) ? (int) $b['tax_cents'] : null;
                $r = CartCheckout::place($pdo, $u, $h, $mine, $sent, $tax, $source, $bill, (string) ($b['key'] ?? ''));
                if (isset($r['id'])) Response::success(['hold' => CartCheckout::view($pdo, $u, (int) $r['id'])]);
                Response::success($r);
            }
            $id = (int) ($b['hold'] ?? 0);
            if ($action === 'hold_keep') CartHold::keepTrying($pdo, $u, $id);
            elseif ($action === 'hold_remove_failed') CartHold::removeFailed($pdo, $u, $id);
            elseif ($action === 'hold_cancel') CartHold::cancel($pdo, $u, $id);
            Response::success(['hold' => CartCheckout::view($pdo, $u, $id)]);
        case 'wallet':
            if (!$me) Response::error('Sign in first: a wallet belongs to an account.', 401, 'unauthenticated');
            $h = $holder();
            Response::success(['wallet' => CartLines::wallet($pdo, (int) $me['id'], $h), 'bill' => CartLines::billTo($pdo, (int) $me['id'], $h)]);   // Billing's "Billed to" (#2372 R3a-2b)
        case 'create':
            $logo = ($b['logo'] ?? '') !== '' ? QrIssue::logoTaken((string) $b['logo']) : '';   // sent first through /api/upload.php (go_logo)
            if (($b['logo'] ?? '') !== '' && $logo === '') throw new InvalidArgumentException('The logo didn\'t arrive. Pick it again.');
            try { $r = QrIssue::create($pdo, $o, (string) ($b['type'] ?? ''), (array) ($b['f'] ?? []), (array) ($b['style'] ?? []), (string) ($b['title'] ?? ''), $logo); }
            finally { if ($logo !== '') @unlink($logo); }
            Response::success(['code' => ['id' => (int) $r['id'], 'status' => $r['status']], 'free' => $r['free']] + $status());
        case 'fix':
            QrIssue::fix($pdo, $o, (int) ($b['id'] ?? 0), (array) ($b['f'] ?? []), (string) ($b['title'] ?? ''));
            Response::success($status());
        case 'remove':
            QrIssue::remove($pdo, $o, (int) ($b['id'] ?? 0));
            Response::success($status());
        case 'promo':
            $p = Promotions::check($pdo, (string) ($b['code'] ?? ''), 'cart', $who());
            $_SESSION['tv_go_promo'] = $p['code'];
            Response::success(['message' => 'Code applied: ' . Promotions::offer($p) . '.'] + $status());
        case 'unpromo':
            unset($_SESSION['tv_go_promo']);
            Response::success($status());
        case 'checkout':
            require_once __DIR__ . '/../../app/lib/Orders.php';
            $bl = (array) ($b['bill'] ?? []);
            $r = QrIssue::checkout($pdo, $o, $bl, $promo((string) ($bl['email'] ?? '')));
            unset($_SESSION['tv_go_promo']);
            Response::success(['order' => ['id' => (int) $r['id'], 'pay_url' => (string) $r['pay_url'], 'manage' => '/qr/manage.php?t=' . $r['access_token'] . '&paying=' . (int) $r['id'],
                                            'subtotal_cents' => (int) $r['subtotal_cents'], 'tax_cents' => (int) $r['tax_cents'], 'total_cents' => (int) $r['total_cents'], 'items' => (int) $r['items'],
                                            'no' => Orders::no($r), 'email' => (string) $r['bill_email'], 'place' => trim((string) $r['bill_city'] . ', ' . (string) $r['bill_state'], ', ')]]);   // the stepped checkout's Review and Done (#2372 R3a-2b)
        case 'pay':
            $r = QrIssue::payCard($pdo, $o, (int) ($b['order_id'] ?? 0), (string) ($b['token'] ?? ''));
            Response::success(['paid' => $r['status'] === 'paid', 'manage' => '/qr/manage.php?t=' . $r['access_token']] + $status());
        case 'cancel':
            QrIssue::cancelMine($pdo, $o, (int) ($b['order_id'] ?? 0));
            Response::success($status());
        case 'refresh':
            $n = QrIssue::refresh($pdo, $o);
            Response::success(['issued' => $n] + $status());
    }
    Response::error('Unknown action.', 400, 'bad_request');
} catch (PDOException $e) {
    error_log('go-codes ' . $action . ': ' . $e->getMessage());
    Response::error('Something went wrong on our side. If you were paying, nothing was charged twice: refresh the page, or write to support@traversence.com.', 500, 'server_error');
} catch (RuntimeException | InvalidArgumentException $e) {   // InvalidArgumentException: Billing's refusals (plans in the cart)
    Response::error($e->getMessage(), 400, 'bad_request');
}
