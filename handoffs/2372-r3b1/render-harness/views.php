<?php
// scratch: the views of the closed test orders (test_cart_checkout's database, left after its run), for the renders' fixtures
declare(strict_types=1);
$root = $argv[1];
foreach (['DB_HOST' => '127.0.0.1', 'DB_DATABASE' => 'cart_hold_test', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv', 'APP_SECRET' => 'x', 'QB_ENV' => ''] as $k => $v) putenv("$k=$v");
require_once $root . '/app/lib/Database.php'; require_once $root . '/app/lib/CartCheckout.php';
$pdo = Database::connection(); CartHold::$testOn = true;
$out = [];
foreach ($pdo->query("SELECT id, state FROM cart_holds WHERE user_id = 7 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $h) {
    if (in_array($h['state'], CartHold::OPEN, true)) continue;
    $out[$h['state']] ??= CartCheckout::view($pdo, 7, (int) $h['id']);
}
echo json_encode($out, JSON_PRETTY_PRINT);
