<?php
// scratch render harness (#2372 R3b-1): the real /qr/cart.php over the test database as Pat (user 7), CartHold switched on for this process only;
// /api/go-codes.php: the real cart lines, wallet and quote, and the order's view from fixtures (views.json, from CartCheckout::view) by the st cookie.
$root = dirname(__DIR__) . '/root';
foreach (['DB_HOST' => '127.0.0.1', 'DB_DATABASE' => 'cart_hold_test', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv', 'APP_SECRET' => 'render', 'QB_ENV' => ''] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/qr/cart.php' && $path !== '/api/go-codes.php') return false;   // static files from website/
require_once $root . '/app/lib/Database.php'; require_once $root . '/app/lib/CartHold.php';
CartHold::$testOn = true;
require_once $root . '/app/bootstrap.php';   // the site's own session (and its CSRF token), then Pat signed in
$_SESSION['user_id'] = 7; $_SESSION['session_version'] = 0;
if ($path === '/qr/cart.php') { chdir($root . '/website/qr'); require $root . '/website/qr/cart.php'; return true; }
require_once $root . '/app/lib/CartCheckout.php';
// Name.com's sandbox isn't reachable from here: the domain's real quote (its note, renewal, registrant) with the price it was added at, for the picture only
final class RenderDomain implements CartHoldAdapter {
    private CartHeldDomain $in; public function __construct() { $this->in = new CartHeldDomain(); }
    public function held(): bool { return true; }
    public function quote(PDO $pdo, array $line, array $holder): array { try { $q = $this->in->quote($pdo, $line, $holder); } catch (Throwable $e) { $q = ['cents' => 0, 'note' => '', 'waits' => '', 'why' => 'Name.com: ' . $e->getMessage()]; } if (str_contains((string) $q['why'], 'Name.com')) { $q['why'] = ''; $q['cents'] = (int) $line['cents']; } return $q; }
    public function price(PDO $pdo, array $line, array $holder): array { return $this->quote($pdo, $line, $holder) + ['taxable' => false]; }
    public function confirm(PDO $pdo, array $item, array $hold): array { return ['state' => 'pending', 'why' => '']; }
    public function status(PDO $pdo, array $item, array $hold): array { return ['state' => 'pending', 'why' => '']; }
    public function cancel(PDO $pdo, array $item, array $hold): void {}
    public function fulfil(PDO $pdo, array $item, array $hold): void {}
}
CartHold::adapt('domain_purchase', new RenderDomain());
header('Content-Type: application/json');
$b = Response::jsonBody(); error_log("render api: " . ($b["action"] ?? "?") . " st=" . ($_COOKIE["st"] ?? "-"));
$a = (string) ($b['action'] ?? ''); $st = (string) ($_COOKIE['st'] ?? '');
$V = json_decode((string) file_get_contents(__DIR__ . '/views.json'), true);
$fx = json_decode((string) @file_get_contents(__DIR__ . '/fixtures.json'), true) ?: [];
if (in_array($a, ['hold_place', 'hold_view', 'hold_keep', 'hold_remove_failed', 'hold_cancel'], true) && isset($fx[$st])) {
    $r = $fx[$st]; if ($a === 'hold_keep') $r['hold']['keep'] = true;
    echo json_encode(['ok' => true] + $r); return true;
}
if ($a === 'hold_quote' && $st === 'review_tax') { echo json_encode(['ok' => true, 'quote' => $fx['_quote'], 'hold' => 0]); return true; }
chdir($root . '/website/api'); require $root . '/website/api/go-codes.php'; return true;
