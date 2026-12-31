<?php
// tools/identity-tests/variants-db.php: #339 r2, resolve() reads a public place for the containment rule (Guard moves 1270, 1273):
// either listing's kind, the find's point and the twin's stored point inside a nation's shape; a read that can't answer holds.
//   mariadb < tools/release-b-tests/schema.sql, then the identity columns and tables (README), then
//   php variants-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $mode = $argv[2] ?? '';
if (!is_file("$app/lib/ListingIdentity.php")) { fwrite(STDERR, "usage: php variants-db.php <app dir>\n"); exit(2); }
require "$app/lib/Database.php"; require "$app/lib/ListingIdentity.php"; require "$app/lib/crawler/AutoImport.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
$pdo->exec('CREATE TABLE IF NOT EXISTS categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec("INSERT IGNORE INTO categories VALUES (901, 'Government & Public Services', NULL), (902, 'Courts', 901), (903, 'Food', NULL)");
$mk = function (string $n, int $cat, string $ph, string $ad, ?float $lat = null, ?float $lng = null) use ($pdo): int {
    $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, latitude, longitude) VALUES (?, '85936', 'unclaimed', 'ai_crawler', ?, ?, ?)")->execute([$n, $cat, $lat, $lng]);
    $id = (int) $pdo->lastInsertId();
    foreach (['phone' => $ph, 'address' => $ad] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')->execute([$id, $k, json_encode($v)]);
    ListingIdentity::writeKeys($pdo, $id);
    return $id;
};
// a nation's shape (a square around Second Mesa), as the monthly landmarks load sends it
$pdo->exec('CREATE TABLE IF NOT EXISTS nations (id INT PRIMARY KEY)'); $pdo->exec('CREATE TABLE IF NOT EXISTS nation_decision_log (id INT PRIMARY KEY)');
$pdo->exec('CREATE TABLE IF NOT EXISTS nation_shapes (name VARCHAR(120), rings LONGTEXT, min_lat DOUBLE, max_lat DOUBLE, min_lon DOUBLE, max_lon DOUBLE)');
$pdo->exec('DELETE FROM nation_shapes');
$pdo->prepare('INSERT INTO nation_shapes VALUES (?, ?, 35.7, 36.0, -110.6, -110.2)')->execute(['Hopi Reservation', json_encode([[[-110.6, 35.7], [-110.2, 35.7], [-110.2, 36.0], [-110.6, 36.0], [-110.6, 35.7]]])]);
if ($mode === 'noshapes') {   // the boundaries not loaded: a containment match can't be told safe, so it is held
    $pdo->exec('DROP TABLE nation_shapes');
    $h = $mk('Kykotsmovi Village Store Annex', 903, '928-734-0951', '1 Main St', 34.20, -110.00);
    $r = ListingIdentity::resolve($pdo, ['name' => 'Kykotsmovi Village Store', 'zip' => '85936', 'phone' => '928-734-0951', 'address' => '1 Main St']);
    $t('the nations\' boundaries unreadable: one name inside the other is held, not exact', $r['id'] === $h && !$r['exact'], $r);
    echo "  (noshapes) $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
}
$a = $mk('Apache County Justice of the Peace', 902, '928-337-0906', '70 W 3rd S');
$r = ListingIdentity::resolve($pdo, ['name' => 'Apache Justice of the Peace', 'zip' => '85936', 'phone' => '928-337-0906', 'address' => '70 W 3rd S']);
$t('a public place (Claims::kind public), one name inside the other: the same, not exact (to the identity queue)', $r['kind'] === 'same' && $r['id'] === $a && !$r['exact'], $r);
$b = $mk('Acdc Design & Fabrication', 903, '928-537-0905', '1500 W Mcneil St');
$r = ListingIdentity::resolve($pdo, ['name' => 'Acdc Design', 'zip' => '85936', 'phone' => '928-537-0905', 'address' => '1500 W Mcneil St']);
$t('a business, one name inside the other, same phone and address: exact', $r['kind'] === 'same' && $r['id'] === $b && $r['exact'], $r);
// Guard 1273 (1): a business-kind twin inside a nation's shape, the find with no point of its own
foreach ([['Hopi Cultural Center', 'Hopi Cultural Center Restaurant'], ['Navajo Arts and Crafts Enterprise', 'Navajo Arts and Crafts Enterprise Gallery'], ['Hopi Health Care Center', 'Hopi Health Care Center Pharmacy']] as $i => [$x, $y]) {
    $tw = $mk($y, 903, '928-734-09' . (60 + $i), '5 Hwy 264', 35.80, -110.40);
    $r = ListingIdentity::resolve($pdo, ['name' => $x, 'zip' => '85936', 'phone' => '928-734-09' . (60 + $i), 'address' => '5 Hwy 264']);
    $t("'$x' (no point) / '$y' (a business inside a nation's shape): the same, not exact", $r['id'] === $tw && $r['kind'] === 'same' && !$r['exact'], $r);
}
$tw = $mk('Show Low Feed Store', 903, '928-537-0970', '7 Main St', 34.25, -110.03);
$r = ListingIdentity::resolve($pdo, ['name' => 'Show Low Feed', 'zip' => '85936', 'phone' => '928-537-0970', 'address' => '7 Main St']);
$t('the same shape off a nation\'s land (a business, a point outside every shape): exact', $r['id'] === $tw && $r['exact'], $r);
$own = $mk('Hopi Silver Arts', 903, '928-734-0980', '9 Hwy 264');   // the listing checked again (beforeShow) has no point; its twin does
$tw = $mk('Hopi Silver Arts Gallery', 903, '928-734-0980', '9 Hwy 264', 35.85, -110.45);
$r = ListingIdentity::resolve($pdo, ['name' => 'Hopi Silver Arts', 'zip' => '85936', 'phone' => '928-734-0980', 'address' => '9 Hwy 264'], ['self' => $own]);
$t('beforeShow\'s shape: a listing with no point beside a twin on a nation\'s land: not exact', $r['id'] === $tw && !$r['exact'], $r);
// Guard 1273 (2): the kind can't be read (categories gone): held, not exact
$pdo->exec('RENAME TABLE categories TO categories_away');
$tw = $mk('Concho Tire Shop', 903, '928-337-0990', '3 Main St');
$r = ListingIdentity::resolve($pdo, ['name' => 'Concho Tire', 'zip' => '85936', 'phone' => '928-337-0990', 'address' => '3 Main St']);
$t('a kind that can\'t be read: held, not exact', $r['id'] === $tw && !$r['exact'], $r);
$pdo->exec('RENAME TABLE categories_away TO categories');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' noshapes', $rc);
$t('the boundaries-not-loaded case (its own process: Nations::ready is read once a run)', $rc === 0);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
