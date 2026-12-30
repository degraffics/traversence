<?php
// tools/cart-tests/test_cart_move_page.php <root>: #2372 R3c-1, the change of customer at checkout: CartMove::fit and the except list
// ("Keep it in my cart"), and /api/cart-move.php (accounts, move, undo) through PHP's own server as a signed-in member, with acting-as
// switched through the one switcher (Roles::setCurrent). <root> holds app/ and website/ (the live mirror with the release over it).
// Its own MariaDB database (cart_move_page_test: dropped and made again); DB_HOST (127.0.0.1), DB_USERNAME (tv), DB_PASSWORD (tv).
// Nothing here reaches QuickBooks: no order is placed (R29); a move holds and charges nothing (CartMove: no order exists before Place order).
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/');
if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);   // the staging look passes <root>/app (donewhen.run_tests)
if (!is_file($root . '/app/lib/CartMove.php') || !is_dir($root . '/website')) { fwrite(STDERR, "usage: php test_cart_move_page.php <root>\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 500) : '') . "\n"; } };
$thrown = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS cart_move_page_test'); $adm->exec('CREATE DATABASE cart_move_page_test');
$env = ['DB_HOST' => $host, 'DB_DATABASE' => 'cart_move_page_test', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'cart-move-page-test', 'QB_ENV' => 'sandbox', 'QB_TEST_API' => 'http://127.0.0.1:9',
    'DOMAINS_MODE' => 'mock', 'DOMAIN_SALES_MODE' => 'mock', 'DOMAINS_MOCK_TAKEN' => '[]', 'SES_MODE' => 'off', 'MAIL_MODE' => 'log'];   // no test reaches Name.com or mail (the CTO, 23440)
foreach ($env as $k => $v) putenv("$k=$v");
require_once $root . '/app/lib/Database.php';
require_once $root . '/app/lib/CartMove.php';
$pdo = Database::connection();
foreach ([
    "CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(160), display_name VARCHAR(120), home_cluster_id INT NULL, role VARCHAR(20) DEFAULT 'member', is_admin TINYINT DEFAULT 0, session_version INT DEFAULT 0, email_verified_at DATETIME NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, is_test TINYINT DEFAULT 0, is_suspended TINYINT DEFAULT 0, deleted_at DATETIME NULL)",
    "CREATE TABLE entities (id INT PRIMARY KEY, name VARCHAR(120), owner_user_id INT, status VARCHAR(20) DEFAULT 'active', plan_tier VARCHAR(20) DEFAULT 'free')",
    "CREATE TABLE listing_access (entity_id INT, user_id INT, access_level VARCHAR(20))",
    "CREATE TABLE community_groups (id INT PRIMARY KEY, name VARCHAR(120), status VARCHAR(20))",
    "CREATE TABLE community_group_members (group_id INT, user_id INT, status VARCHAR(20), role VARCHAR(20))",
    "CREATE TABLE subscriptions (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(10), owner_id INT, plan VARCHAR(30), cycle VARCHAR(10), status VARCHAR(20), card_id VARCHAR(60) DEFAULT '', card_label VARCHAR(60) DEFAULT '')",
    "CREATE TABLE cart_plans (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type VARCHAR(10), owner_id INT, item VARCHAR(40), qty INT DEFAULT 1, cycle VARCHAR(10) DEFAULT 'month', created_at DATETIME, removed_at DATETIME NULL, UNIQUE KEY one (user_id, owner_type, owner_id, item))",
    "CREATE TABLE domain_cart (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, owner_type VARCHAR(10), owner_id INT, kind VARCHAR(10), years INT DEFAULT 1, domain VARCHAR(190), domain_id INT NULL, price_cents INT, cost_cents INT DEFAULT 0, renew_cents INT DEFAULT 0, renew_cost_cents INT DEFAULT 0, who TEXT NULL, pay_with VARCHAR(30) DEFAULT '', created_at DATETIME)",
    "CREATE TABLE qr_issued (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, guest_key CHAR(64) NULL, type VARCHAR(20), fields TEXT, content TEXT, style TEXT, title VARCHAR(120), status VARCHAR(20), price_cents INT, order_id INT NULL, issued_at DATETIME NULL, short_code_id INT NULL)",
    "CREATE TABLE promotions (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40), status VARCHAR(10), kind VARCHAR(10), percent INT, starts_on DATE NULL, ends_on DATE NULL, max_uses INT NULL, uses INT DEFAULT 0, for_type VARCHAR(10) DEFAULT 'any', for_id INT NULL, applies_to VARCHAR(200) DEFAULT 'go_code')",
    "CREATE TABLE promotion_uses (id INT AUTO_INCREMENT PRIMARY KEY, promo_id INT, owner_type VARCHAR(10), owner_id INT, email VARCHAR(160), order_id INT NULL)",
] as $q) $pdo->exec($q);
$pdo->exec("INSERT INTO users (id, email, display_name) VALUES (7, 'pat@example.com', 'Pat'), (8, 'sam@example.com', 'Sam')");
$pdo->exec("INSERT INTO entities (id, name, owner_user_id) VALUES (40, 'Brew House', 7), (41, 'Someone Else\\'s Shop', 8), (43, 'Pine Ridge', 8)");
$pdo->exec("INSERT INTO listing_access (entity_id, user_id, access_level) VALUES (43, 7, 'editor')");   // Pat edits Pine Ridge's listing but doesn't handle its billing
$pdo->exec("INSERT INTO community_groups VALUES (5, 'Flagstaff Neighbors', 'active')"); $pdo->exec("INSERT INTO community_group_members VALUES (5, 7, 'active', 'owner')");   // Pat is a Steward
$U = ['type' => 'user', 'id' => 7]; $L = ['type' => 'listing', 'id' => 40];

// the setup both processes share: a pack's price waits for a plan on an account with none (R2's CartPackShare words)
$prelude = <<<'PHP'
final class WaitsPack implements CartHoldAdapter
{
    public function held(): bool { return false; }
    public function price(PDO $pdo, array $line, array $holder): array
    { $w = $holder['type'] === 'listing' && !Billing::current($pdo, 'listing', (int) $holder['id']) ? 'Waits for a plan' : ''; return ['cents' => $w ? 0 : (int) $line['cents'], 'note' => '', 'waits' => $w, 'taxable' => false]; }
    public function confirm(PDO $pdo, array $item, array $hold): array { return ['state' => 'ok', 'why' => '']; }
    public function status(PDO $pdo, array $item, array $hold): array { return ['state' => 'ok', 'why' => '']; }
    public function cancel(PDO $pdo, array $item, array $hold): void {}
    public function fulfil(PDO $pdo, array $item, array $hold): void {}
}
CartHold::adapt('pack', new WaitsPack());
PHP;
eval($prelude);
CartHold::$testOn = true;

$fill = function () use ($pdo) {
    foreach (['cart_plans', 'domain_cart', 'qr_issued'] as $x) $pdo->exec("DELETE FROM $x");
    $pdo->exec("INSERT INTO qr_issued (user_id, type, title, status, price_cents) VALUES (7, 'wifi', 'Garage sale', 'cart', 500)");
    $pdo->exec("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at) VALUES (7, 'user', 7, 'qr_plan', 1, 'month', NOW()), (7, 'user', 7, 'storage_50', 1, 'month', NOW())");
    foreach ([[7, 'user', 7, 'samrivera-photos.com'], [7, 'user', 7, 'brewhouse.com'], [7, 'listing', 40, 'brewhouse.com']] as [$u, $ot, $oi, $d]) {
        $pdo->prepare("INSERT INTO domain_cart (user_id, owner_type, owner_id, kind, domain, price_cents, who, created_at) VALUES (?, ?, ?, 'register', ?, 1599, '{\"privacy\":true}', NOW())")->execute([$u, $ot, $oi, $d]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO cart_plans (user_id, owner_type, owner_id, item, qty, cycle, created_at) VALUES (?, 'oneoff', ?, 'domain_purchase', 1, 'year', NOW())")->execute([$u, $id]);
    }
};
$fill();
$dom = fn (string $d, string $t = 'user') => (int) $pdo->query("SELECT id FROM domain_cart WHERE domain = '$d' AND owner_type = '$t'")->fetchColumn();
$where = fn (int $id) => (string) $pdo->query("SELECT CONCAT(owner_type, ':', owner_id) FROM domain_cart WHERE id = $id")->fetchColumn();

echo "CartMove::fit: each item's fate in the Change list (#switchacct)\n";
$f = CartMove::fit($pdo, 7, $U, $L); $by = array_column($f, null, 'title');
$t('the GO Code moves', ($by['GO Code: Garage sale']['fit'] ?? '') === 'move', $by);
$t('samrivera-photos.com moves', ($by['samrivera-photos.com']['fit'] ?? '') === 'move');
$t('brewhouse.com is already in Brew House\'s cart: merge, "so we won\'t add it twice"', ($by['brewhouse.com']['fit'] ?? '') === 'merge' && str_contains($by['brewhouse.com']['why'], 'won\'t add it twice'), $by['brewhouse.com'] ?? null);
$t('the QR plan stays, with why', ($by['QR plan plan']['fit'] ?? '') === 'stay' && str_contains($by['QR plan plan']['why'], 'person only'), $by['QR plan plan'] ?? null);
$t('+50 GB storage waits for a plan (Brew House is on Free)', ($by['+50 GB storage']['fit'] ?? '') === 'waits' && $by['+50 GB storage']['why'] === 'Waits for a plan', $by['+50 GB storage'] ?? null);
$t('in the cart\'s own order, each with its key', array_column($f, 'key') === array_map(fn ($r) => CartMove::rowKey($r), CartMove::rows($pdo, 7, $U)));
$sp = $dom('samrivera-photos.com');
$f = CartMove::fit($pdo, 7, $U, $L, ['domain_cart:' . $sp]); $by = array_column($f, null, 'title');
$t('Keep it in my cart: the domain is kept, with "You\'re keeping it in your cart."', ($by['samrivera-photos.com']['fit'] ?? '') === 'kept' && $by['samrivera-photos.com']['why'] === CartMove::KEPT, $by['samrivera-photos.com'] ?? null);
$t('a key the cart doesn\'t hold changes nothing', count(CartMove::plan($pdo, 7, $U, $L, ['domain_cart:99999'])['move']) === count(CartMove::plan($pdo, 7, $U, $L)['move']));

echo "CartMove::move with an except list\n";
$r = CartMove::move($pdo, 7, $U, $L, '', ['domain_cart:' . $sp]);
$t('the kept domain stays in Pat\'s cart; the rest moved', $where($sp) === 'user:7' && !in_array('samrivera-photos.com', array_column($r['moved'], 'title'), true) && in_array('GO Code: Garage sale', array_column($r['moved'], 'title'), true), $r);
$t('stayed says it was kept (kept: true)', (bool) array_filter($r['stayed'], fn ($s) => $s['title'] === 'samrivera-photos.com' && $s['kept'] && $s['why'] === CartMove::KEPT), $r['stayed']);
$u = CartMove::undo($pdo, 7, $r['move_id']);
$t('Undo puts back what moved, and the kept one never left', $u['undone'] === $r['move_id'] && $where($sp) === 'user:7' && $where($dom('brewhouse.com')) === 'user:7', $u);
$f = CartMove::fit($pdo, 7, $U, $L, array_map(fn ($x) => $x['key'], array_filter(CartMove::fit($pdo, 7, $U, $L), fn ($x) => in_array($x['fit'], ['move', 'merge', 'waits'], true))));
$t('keeping everything that could move: nothing moves, and move() says so', !array_filter($f, fn ($x) => in_array($x['fit'], ['move', 'merge', 'waits'], true))
    && str_starts_with($thrown(fn () => CartMove::move($pdo, 7, $U, $L, '', array_column($f, 'key'))), CartMove::NOTHING));

echo "/api/cart-move.php through PHP's own server, signed in as Pat\n";
$fill();
$tmp = sys_get_temp_dir() . '/cartmovepage-' . getmypid(); @mkdir($tmp . '/sess', 0700, true);
file_put_contents($tmp . '/on', '1');
$router = $tmp . '/router.php';
file_put_contents($router, '<?php
$p = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
require_once ' . var_export($root . '/app/lib/CartMove.php', true) . ';
' . $prelude . '
CartHold::$testOn = is_file(' . var_export($tmp . '/on', true) . ');
if ($p === "/__login") { require ' . var_export($root . '/app/bootstrap.php', true) . '; $_SESSION["user_id"] = (int) $_GET["uid"]; $_SESSION["session_version"] = 0; $_SESSION["tv_ctx"] = (string) ($_GET["ctx"] ?? "member"); echo json_encode(["csrf" => $_SESSION["csrf_token"]]); exit; }
if ($p === "/__ctx") { require ' . var_export($root . '/app/bootstrap.php', true) . '; echo json_encode(["ctx" => $_SESSION["tv_ctx"] ?? ""]); exit; }
if ($p === "/api/cart-move.php") { chdir(' . var_export($root . '/website/api', true) . '); require ' . var_export($root . '/website/api/cart-move.php', true) . '; exit; }
http_response_code(404);');
$port = 19500 + getmypid() % 400;
$penv = $env + ['PATH' => getenv('PATH')];
$proc = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $tmp . '/sess', '-S', '127.0.0.1:' . $port, $router], [1 => ['file', $tmp . '/server.out', 'a'], 2 => ['file', $tmp . '/server.out', 'a']], $pipes, $root . '/website', $penv);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
$jar = []; $csrf = '';
$http = function (string $path, ?array $body = null) use ($port, &$jar, &$csrf): array {
    $h = "Content-Type: application/json\r\nUser-Agent: Mozilla/5.0 test\r\nX-CSRF-Token: $csrf\r\n" . ($jar ? 'Cookie: ' . implode('; ', array_map(fn ($k, $v) => "$k=$v", array_keys($jar), $jar)) . "\r\n" : '');
    $ctx = stream_context_create(['http' => ['method' => $body === null ? 'GET' : 'POST', 'header' => $h, 'content' => $body === null ? '' : json_encode($body), 'ignore_errors' => true]]);
    $raw = (string) @file_get_contents('http://127.0.0.1:' . $port . $path, false, $ctx);
    $code = 0; foreach ($http_response_header ?? [] as $l) { if (preg_match('#^HTTP/\S+ (\d+)#', $l, $m)) $code = (int) $m[1]; if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $l, $m)) $jar[$m[1]] = $m[2]; }
    return ['code' => $code, 'body' => json_decode($raw, true) ?? $raw];
};
$login = function (int $uid, string $ctx = 'member') use ($http, &$jar, &$csrf) { $jar = []; $csrf = ''; $csrf = (string) ($http('/__login?uid=' . $uid . '&ctx=' . rawurlencode($ctx))['body']['csrf'] ?? ''); };
$move = fn (array $b) => $http('/api/cart-move.php', $b);

$jar = []; $csrf = '';
$r = $move(['action' => 'accounts', 'from' => $U]);
$t('signed out: refused (no account, nothing listed)', in_array($r['code'], [401, 403], true), $r);
$login(7);
$csrf0 = $csrf; $csrf = 'wrong';
$t('a wrong form token is refused', $move(['action' => 'accounts', 'from' => $U])['code'] === 403); $csrf = $csrf0;
$r = $move(['action' => 'accounts', 'from' => $U]); $a = $r['body']['accounts'] ?? [];
$t('accounts: only Brew House (never the Steward context, never Pine Ridge, whose billing Pat doesn\'t handle)', $r['code'] === 200 && array_column($a, 'id') === [40], $r);
$t('…with its role word ("Owner"), its key (entity:40), N of M ("4 of your 5 items")', ($a[0]['role'] ?? '') === 'Owner' && ($a[0]['key'] ?? '') === 'entity:40' && ($a[0]['moves'] ?? 0) === 4 && ($a[0]['total'] ?? 0) === 5, $a[0] ?? null);
$t('…and each item\'s fit (move, merge, stay, waits)', count(array_unique(array_column($a[0]['items'] ?? [], 'fit'))) === 4, array_column($a[0]['items'] ?? [], 'fit'));
$t('Pat can\'t list from a cart that isn\'t theirs (Someone Else\'s Shop)', $move(['action' => 'accounts', 'from' => ['type' => 'listing', 'id' => 41]])['code'] === 422);
$sp = $dom('samrivera-photos.com');
$r = $move(['action' => 'move', 'from' => $U, 'to' => $L, 'except' => ['domain_cart:' . $sp, 'users:1; DROP TABLE x']]);
$t('move: done, switched to Brew House, back to the cart', $r['code'] === 200 && ($r['body']['switched'] ?? null) === true && ($r['body']['go'] ?? '') === '/qr/cart.php' && ($r['body']['move']['to_name'] ?? '') === 'Brew House', $r);
$t('…the kept domain stayed; a key that isn\'t a cart row is ignored', $where($sp) === 'user:7' && $pdo->query("SELECT guest_key FROM qr_issued LIMIT 1")->fetchColumn() === 'listing:40');
$t('acting-as is now Brew House (entity:40), through Roles::setCurrent', ($http('/__ctx')['body']['ctx'] ?? '') === 'entity:40');
$mid = (int) ($r['body']['move']['move_id'] ?? 0);
$t('Sam can\'t undo Pat\'s change', (function () use ($login, $move, $mid) { $login(8); $c = $move(['action' => 'undo', 'move_id' => $mid])['code']; return $c === 409; })());
$login(7, 'entity:40');
$r = $move(['action' => 'undo', 'move_id' => $mid]);
$t('undo: put back, acting-as back to Pat (member)', $r['code'] === 200 && ($r['body']['switched'] ?? null) === true && ($http('/__ctx')['body']['ctx'] ?? '') === 'member' && $pdo->query("SELECT user_id FROM qr_issued LIMIT 1")->fetchColumn() == 7, $r);
$r = $move(['action' => 'undo', 'move_id' => $mid]);
$t('a second undo is refused with move/undo\'s own words', $r['code'] === 409 && str_contains((string) ($r['body']['error']['message'] ?? json_encode($r['body'])), 'undone already'), $r);
$t('moving to an account Pat can\'t pay for is refused (Pine Ridge)', $move(['action' => 'move', 'from' => $U, 'to' => ['type' => 'listing', 'id' => 43]])['code'] === 422);
@unlink($tmp . '/on');
$r = $move(['action' => 'accounts', 'from' => $U]);
if (str_contains((string) file_get_contents($root . '/app/lib/CartHold.php'), 'public const ON = true;')) {   // switched on (support #58): the test flag no longer turns it off
    $t('switched on (#58): accounts lists them with no flag', $r['code'] === 200 && ($r['body']['on'] ?? false) === true && $r['body']['accounts'] && ($r['body']['off'] ?? '') === '', $r);
} else {
$t('while CartHold is off: accounts lists nothing and says why ("pay on today\'s checkout")', $r['code'] === 200 && ($r['body']['on'] ?? true) === false && !$r['body']['accounts'] && str_contains($r['body']['off'], 'today\'s checkout'), $r);
$r = $move(['action' => 'move', 'from' => $U, 'to' => $L]);
$t('…and move is refused, nothing moved', $r['code'] === 409 && $pdo->query("SELECT user_id FROM qr_issued LIMIT 1")->fetchColumn() == 7, $r);
}

echo "The page (app/ui/cart-page.php): the band, Change and its card, each id once\n";
$src = (string) file_get_contents($root . '/app/ui/cart-page.php');
preg_match_all('/id="(tvc-[a-z0-9-]+)"/', $src, $mm); $dup = array_keys(array_filter(array_count_values($mm[1]), fn ($n) => $n > 1));
$t('each id="tvc-…" appears once in the page', !$dup, $dup);
foreach (['tvc-act' => 'the acting band', 'tvc-bizline' => 'the business line', 'tvc-s-switch' => 'Customer → Change', 'tvc-mvnote' => '#switched / #undone notice'] as $id => $what) $t("$what ($id) is in the page", in_array($id, $mm[1], true));
$t('Change and Switch go through /api/cart-move.php and /user/api/context.php (the one switcher), never go-codes.php', str_contains($src, "'/api/cart-move.php'") && str_contains($src, "'/user/api/context.php'"));
$t('acting-as never takes a preview (sample) business or a Steward/Admin context', str_contains($src, "empty(\$ctx['scope']['preview'])") && str_contains($src, "\$ctx['kind'] === 'org'"));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
