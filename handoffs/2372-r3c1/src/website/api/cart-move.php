<?php
// /api/cart-move.php — "Check out as <account>": the change of customer at checkout (#2372 R3c-1; round 33 #switchacct #switched #switchreview
// #switchfree #undone; ADR 22350, CTO 22352, CFO 22353). Members only; POST JSON with the page's form token (X-CSRF-Token), as go-codes.php.
// The money-free move is R1's CartMove; acting-as is switched here through the one switcher (Roles::setCurrent, the call /user/api/context.php
// makes), never to a Steward, Admin or preview context. Refused while CartHold::on() is false (the page greys Change with the same words).
//   {action: 'accounts', from: {type, id}}                       -> {on, from, accounts: [{type, id, key, name, role, moves, total, greyed, why, items: CartMove::fit}]}
//   {action: 'move', from: {type, id}, to: {type, id}, except: ['domain_cart:12', …]}
//                                                                -> {move: CartMove::move's answer, switched, go}
//   {action: 'undo', move_id}                                    -> {undo, switched, go}
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/CartMove.php';
require_once __DIR__ . '/../../app/lib/Roles.php';

Response::requireMethod('POST');
Response::requireCsrf();
header('Cache-Control: no-store');
$me = Auth::currentUser();
if ($me === null) Response::error('Sign in to change who the order is for.', 401, 'unauthenticated');
$uid = (int) $me['id'];
$pdo = Database::connection();
$b = Response::jsonBody();
$action = (string) ($b['action'] ?? '');
$off = 'Changing the customer opens with the new checkout. Until then, pay on today\'s checkout.';

/** A holder from the request: the person themself, or a business they handle billing for. */
$holder = function ($h) use ($pdo, $uid): array {
    $h = (array) $h; $t = (string) ($h['type'] ?? 'user'); $id = (int) ($h['id'] ?? 0);
    if ($t === 'user' && ($id === 0 || $id === $uid)) return ['type' => 'user', 'id' => $uid];
    if ($t === 'listing' && $id > 0 && Billing::canManage($pdo, $uid, 'listing', $id)) return ['type' => 'listing', 'id' => $id];
    throw new InvalidArgumentException('Only your own accounts, the ones you can pay for, can be chosen here.');
};
/** Acting-as follows the cart: the business's context (entity:<id>) or yourself (member). False when no such context is held. */
$switch = function (array $h) use ($pdo, $uid): bool {
    try { Roles::setCurrent($pdo, $uid, $h['type'] === 'listing' ? 'entity:' . (int) $h['id'] : 'member'); return true; } catch (InvalidArgumentException) { return false; }
};
$go = fn (array $h, bool $switched) => '/qr/cart.php' . ($h['type'] === 'listing' && !$switched ? '?for=listing:' . (int) $h['id'] : '');

/** A failure nobody chose (the database, a bug): a support ticket for the CTO's area, never only a log line. Nothing moved: move() is one transaction. */
$tvcFail = function (Throwable $e) use ($pdo, $action): void {
    error_log('api/cart-move.php: ' . $e->getMessage());
    try {
        require_once __DIR__ . '/../../app/lib/SupportIntake.php';
        SupportIntake::receive('system', ['id' => 'cart-move-' . preg_replace('/[^a-z]/', '', $action), 'what' => 'Change of customer (' . $action . ') failed on the server: ' . mb_substr($e->getMessage(), 0, 160),
            'detail' => 'The buyer was told nothing moved (CartMove::move and undo roll back in one transaction). Next: the CTO\'s area reads the server error log (api/cart-move.php) and fixes the cause; the buyer can press again.', 'component' => 'cart'], $pdo);
    } catch (Throwable) {}
};

try {
    if ($action === 'accounts') {
        $from = $holder($b['from'] ?? []);
        $roles = []; foreach (Roles::contexts($pdo, $uid) as $c) $roles[$c['key']] = (string) $c['sub'];
        $out = [];
        if (CartHold::on()) foreach (CartMove::accounts($pdo, $uid, $from) as $a) {
            $to = ['type' => $a['type'], 'id' => (int) $a['id']];
            $items = CartMove::fit($pdo, $uid, $from, $to);
            $key = $to['type'] === 'listing' ? 'entity:' . $to['id'] : 'member';
            $out[] = $a + ['key' => $key, 'role' => $to['type'] === 'user' ? 'Your own account' : ($roles[$key] ?? 'Billing'),
                'total' => count($items), 'items' => $items];
        }
        Response::json(['ok' => true, 'on' => CartHold::on(), 'off' => CartHold::on() ? '' : $off, 'from' => $from, 'accounts' => $out]);
    }
    if ($action === 'move') {
        if (!CartHold::on()) Response::error($off, 409, 'not_on');
        $from = $holder($b['from'] ?? []); $to = $holder($b['to'] ?? []);
        $except = array_values(array_filter(array_map('strval', (array) ($b['except'] ?? [])), fn ($k) => (bool) preg_match('/^(cart_plans|domain_cart|qr_issued):\d+$/', $k)));
        $r = CartMove::move($pdo, $uid, $from, $to, (string) ($_SESSION['tv_go_promo'] ?? ''), $except);
        $r['to_name'] = (string) (Billing::owner($pdo, $to['type'], $to['id'])['name'] ?? '');
        $sw = $switch($to);
        Response::json(['ok' => true, 'move' => $r, 'switched' => $sw, 'go' => $go($to, $sw)]);
    }
    if ($action === 'undo') {
        $u = CartMove::undo($pdo, $uid, (int) ($b['move_id'] ?? 0));
        $back = (array) $u['back_to'];
        $sw = $switch($back);
        Response::json(['ok' => true, 'undo' => $u, 'switched' => $sw, 'go' => $go($back, $sw)]);
    }
    Response::error('Unknown request.', 422, 'bad_request');
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422, 'bad_request');
} catch (RuntimeException $e) {
    if ($e instanceof PDOException) { $tvcFail($e); Response::error('That didn\'t work, and nothing moved. Try again, or ask our team at support@traversence.com.', 500, 'server_error'); }
    Response::error($e->getMessage(), 409, 'refused');
} catch (Throwable $e) {
    $tvcFail($e);
    Response::error('That didn\'t work, and nothing moved. Try again, or ask our team at support@traversence.com.', 500, 'server_error');
}
