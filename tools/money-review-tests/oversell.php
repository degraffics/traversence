<?php
// tools/money-review-tests/oversell.php <build app/lib dir> (#252, #727; M19): two buyers fire at the last seat and the last
// rental date at the same moment: the check and the order's insert sit inside KindCheckout::locked(), so exactly one order is made
// and the other is told no seats / "Those dates are taken". MariaDB at 127.0.0.1 (user tv, password tv); no gateway, no money (R29).
declare(strict_types=1);
$lib = rtrim($argv[1] ?? '', '/');
if (($argv[2] ?? '') === 'worker') {   // php oversell.php <lib> worker <locked|bare> <ticket|rental> <label>
    require "$lib/ItemKinds.php"; require "$lib/KindCheckout.php";
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=oversell_test', 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    [$mode, $kind, $who] = [$argv[3], $argv[4], $argv[5]];
    $it = $kind === 'ticket' ? ['id' => 7, 'entity_id' => 1, 'kind' => 'ticket', 'kind_data' => json_encode(['capacity' => 1])] : ['id' => 8, 'entity_id' => 1, 'kind' => 'rental', 'kind_data' => json_encode(['units' => 1])];
    $buy = function () use ($pdo, $it, $kind, $who) {
        $free = $kind === 'ticket' ? KindCheckout::seatsLeft($pdo, $it) : KindCheckout::freeOn($pdo, $it, '2030-01-10', '2030-01-12');
        if ($free < 1) throw new InvalidArgumentException($kind === 'ticket' ? 'No seats left.' : 'Those dates are taken. Try others.');
        usleep(400000);   // the gap another buyer would slip through
        $l = [['item_id' => (int) $it['id'], 'qty' => 1, 'kx' => $kind === 'rental' ? ['from' => '2030-01-10', 'to' => '2030-01-12', 'units' => 1] : []]];
        $pdo->prepare("INSERT INTO market_orders (order_lines, status, hold_until) VALUES (?, 'pending', ?)")->execute([json_encode($l), date('Y-m-d H:i:s', time() + 1800)]);
    };
    try { $mode === 'locked' ? KindCheckout::locked($pdo, 1, $buy) : $buy(); echo "made\n"; }
    catch (InvalidArgumentException $e) { echo 'told: ' . $e->getMessage() . "\n"; }
    exit(0);
}
$root = new PDO('mysql:host=127.0.0.1', 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('CREATE DATABASE IF NOT EXISTS oversell_test'); $pdo = new PDO('mysql:host=127.0.0.1;dbname=oversell_test', 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$ok = 0; $n = 0; $t = function (string $w, bool $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'ok   ' : 'FAIL ') . "$w\n"; };
$race = function (string $mode, string $kind) use ($pdo, $lib): array {
    $pdo->exec('DROP TABLE IF EXISTS market_orders'); $pdo->exec('CREATE TABLE market_orders (id INT AUTO_INCREMENT PRIMARY KEY, order_lines TEXT, status VARCHAR(20), hold_until DATETIME)');
    $ps = [];
    foreach (['A', 'B'] as $w) { $ps[$w] = proc_open([PHP_BINARY, __FILE__, $lib, 'worker', $mode, $kind, $w], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes); $pp[$w] = $pipes; }
    $out = []; foreach ($ps as $w => $p) { $out[$w] = trim((string) stream_get_contents($pp[$w][1])); proc_close($p); }
    return [(int) $pdo->query('SELECT COUNT(*) FROM market_orders')->fetchColumn(), $out];
};
foreach (['ticket' => 'the last seat', 'rental' => 'the last rental date'] as $kind => $what) {
    [$c0] = $race('bare', $kind); $t("control, no lock: $what is sold twice (the defect this closes)", $c0 === 2);
    [$c, $out] = $race('locked', $kind);
    $t("locked: two concurrent checkouts at $what make exactly one order", $c === 1);
    $told = array_values(array_filter($out, fn ($o) => str_starts_with($o, 'told: ')));
    $t("locked: the other buyer is told " . ($kind === 'ticket' ? 'no seats left' : '"Those dates are taken"'), count($told) === 1 && str_contains($told[0], $kind === 'ticket' ? 'No seats left' : 'Those dates are taken'));
}
require "$lib/ItemKinds.php"; require "$lib/KindCheckout.php";
$lock = $pdo->quote('tv-seat-1'); $pdo->query("SELECT GET_LOCK($lock, 1)");   // a lock held elsewhere: refused, nothing charged
$pdo2 = new PDO('mysql:host=127.0.0.1;dbname=oversell_test', 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
try { KindCheckout::locked($pdo2, 1, fn () => 'x'); $t('a busy lock is refused plainly', false); } catch (InvalidArgumentException $e) { $t('a busy lock is refused plainly, nothing charged', str_contains($e->getMessage(), 'Nothing was charged')); }
$pdo->query("SELECT RELEASE_LOCK($lock)");
$t('the lock is released after the call, even on a throw', (function () use ($pdo2) { try { KindCheckout::locked($pdo2, 2, function () { throw new InvalidArgumentException('x'); }); } catch (InvalidArgumentException $e) {} return KindCheckout::locked($pdo2, 2, fn () => 'again') === 'again'; })());
$root->exec('DROP DATABASE oversell_test');
echo "$ok/$n\n"; exit($ok === $n ? 0 : 1);
