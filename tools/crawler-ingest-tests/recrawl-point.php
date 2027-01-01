<?php
// tools/crawler-ingest-tests/recrawl-point.php: support #455, sm-recrawl-zip-overwrite (move 2385). On the listing update
// path (CrawlerIngest::upsertEntity, an unclaimed listing found again by its hash), a re-crawl that brings no map point used
// to write its ZIP's middle (fallbackCoordinates, Geocoder::APPROX) over the point already stored. Now:
//   (a) a stored point of its own stays after a re-crawl with none;
//   (b) a better source (the find's own point, not a ZIP middle) replaces it;
//   (c) a ZIP's middle never replaces a point of its own, even when the find sends the middle as its point;
//   (d) a stored ZIP middle (or none) is still replaced, by the find's point or the middle, as before;
//   (e) a person's or the Census's point is never changed, even by the find's own point (unchanged, decisions/0058 §15);
//   (f) nations' land (Privacy & 0066 Guard move 2596): a precise point on a nation's land is not kept by this path (live's
//       write), and ListingIdentity still holds the pair there;
//       #510: upsertEntity holds a point it writes on the land itself (Nations::guardNow), so the listing shows none there;
//   (g) with the land shapes not loaded, no point is kept by this path (live's write).
//   php recrawl-point.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD; loopback only): it lays its own
//   bench first (tools/release-b-tests/schema.sql, then handoffs/339-r2/bench.sql), a fresh one each run. Fails on live's code.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/CrawlerIngest.php")) { fwrite(STDERR, "usage: php recrawl-point.php <app dir>\n"); exit(2); }
if ((getenv('DB_DATABASE') ?: 'lv_main') !== 'lv_main' || !in_array((string) (getenv('DB_HOST') ?: 'localhost'), ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "loopback lv_main only\n"); exit(2); }
require "$app/lib/Database.php"; require "$app/lib/CrawlerIngest.php"; require_once "$app/lib/ListingIdentity.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach ([dirname(__DIR__) . '/release-b-tests/schema.sql', dirname(__DIR__, 2) . '/handoffs/339-r2/bench.sql'] as $sql) {
    if (!is_file($sql)) { fwrite(STDERR, "the bench's $sql is missing\n"); exit(2); }
    $pdo->exec((string) file_get_contents($sql));
}
$pdo->exec('USE lv_main');
$pdo->exec('CREATE TABLE IF NOT EXISTS zip_coordinates (id INT AUTO_INCREMENT PRIMARY KEY, zip VARCHAR(5), latitude DOUBLE, longitude DOUBLE, city VARCHAR(80), state VARCHAR(2), county VARCHAR(80), population INT NULL)');
$pdo->exec("CREATE TABLE IF NOT EXISTS micro_clusters (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120), slug VARCHAR(120), primary_zip VARCHAR(5), associated_zips JSON NULL, geo_hub_id INT NULL, state VARCHAR(2), county VARCHAR(80), latitude DOUBLE NULL, longitude DOUBLE NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS geo_hubs (id INT AUTO_INCREMENT PRIMARY KEY, hub_id INT NULL, slug VARCHAR(120), name VARCHAR(120), status VARCHAR(20))');   // empty: no zone (PlaceResolver reads it once a ZIP is known)
$pdo->exec('CREATE TABLE IF NOT EXISTS categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec("INSERT IGNORE INTO categories VALUES (903, 'Food', NULL)");
$pdo->exec('DELETE FROM zip_coordinates');
$pdo->exec("INSERT INTO zip_coordinates (zip, latitude, longitude, city, state) VALUES ('85929', 34.1700000, -109.9800000, 'Lakeside', 'AZ'), ('86043', 35.8300000, -110.5100000, 'Second Mesa', 'AZ')");
$pdo->exec('DROP TABLE IF EXISTS nations'); $pdo->exec('DROP TABLE IF EXISTS nation_held_points'); $pdo->exec('CREATE TABLE nations (id INT PRIMARY KEY, name VARCHAR(120), match_names VARCHAR(400))'); $pdo->exec("INSERT INTO nations VALUES (1, 'The Hopi Tribe', 'Hopi Reservation')"); $pdo->exec('CREATE TABLE IF NOT EXISTS nation_decision_log (id INT PRIMARY KEY)');
$pdo->exec('CREATE TABLE IF NOT EXISTS nation_shapes (name VARCHAR(120), rings LONGTEXT, min_lat DOUBLE, max_lat DOUBLE, min_lon DOUBLE, max_lon DOUBLE)');
$pdo->exec('DELETE FROM nation_shapes');
$pdo->prepare('INSERT INTO nation_shapes VALUES (?, ?, 35.7, 36.0, -110.6, -110.2)')->execute(['Hopi Reservation', json_encode([[[-110.6, 35.7], [-110.2, 35.7], [-110.2, 36.0], [-110.6, 36.0], [-110.6, 35.7]]])]);
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
$point = function (int $id) use ($pdo): array { $r = $pdo->query('SELECT latitude, longitude FROM entities WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC); return [$r['latitude'] === null ? null : round((float) $r['latitude'], 6), $r['longitude'] === null ? null : round((float) $r['longitude'], 6)]; };
$rec = fn (string $n, string $zip, ?float $lat = null, ?float $lon = null): array => ['name' => $n, 'address' => '12 Main St', 'city' => 'Lakeside', 'state' => 'AZ', 'zip' => $zip, 'phone' => '928-555-0101'] + ($lat !== null ? ['latitude' => $lat, 'longitude' => $lon] : []);
$geocode = fn (int $id, string $s) => $pdo->prepare("INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, 'geocode', ?, NOW(), NOW())")->execute([$id, json_encode(['s' => $s, 'at' => '2026-12-01'])]);

// (a) a stored point of its own stays after a re-crawl with none
$a = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Saddlery', '85929', 34.1523, -109.9711));
$id = (int) $a['entity_id'];
$t('(a) the first crawl stores the site\'s own point', $a['action'] === 'created' && $point($id) === [34.1523, -109.9711], [$a, $point($id)]);
$b = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Saddlery', '85929'));
$t('(a) a re-crawl with no point keeps the stored point (not the ZIP\'s middle 34.17, -109.98)', $b['action'] === 'updated' && (int) $b['entity_id'] === $id && $point($id) === [34.1523, -109.9711], [$b, $point($id)]);
$mid = $pdo->query("SELECT COUNT(*) FROM entities e WHERE e.id = $id AND " . (function () use ($app) { require_once "$app/lib/Geocoder.php"; return Geocoder::APPROX; })())->fetchColumn();
$t('(a) and Geocoder::APPROX still reads it as a point of its own (the map keeps it, the Census is not sent it)', (int) $mid === 0, $mid);

// (b) a better source replaces it: the find's own point
$c = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Saddlery', '85929', 34.1530, -109.9720));
$t('(b) a re-crawl with the site\'s own new point replaces the stored one', (int) $c['entity_id'] === $id && $point($id) === [34.153, -109.972], $point($id));

// (c) a ZIP's middle never replaces a point of its own, even sent as the find's point
$d = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Saddlery', '85929', 34.17, -109.98));
$t('(c) a find whose point is exactly its ZIP\'s middle does not replace a point of its own', $point($id) === [34.153, -109.972], $point($id));
$d2 = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Saddlery', '85929', 34.17005, -109.98005));
$t('(c) nor one within 0.0002 degrees of it (Geocoder::APPROX\'s rule)', $point($id) === [34.153, -109.972], $point($id));

// (d) a stored ZIP middle (or none) is still replaced, as before
$e = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Bakery', '85929'));
$eid = (int) $e['entity_id'];
$t('(d) a new find with no point gets its ZIP\'s middle (kept on the map, as live)', $point($eid) === [34.17, -109.98], $point($eid));
CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Bakery', '85929'));
$t('(d) a re-crawl with none leaves the middle (nothing better)', $point($eid) === [34.17, -109.98], $point($eid));
CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Bakery', '85929', 34.1610, -109.9650));
$t('(d) a re-crawl with the site\'s own point replaces the stored middle', $point($eid) === [34.161, -109.965], $point($eid));
$pdo->prepare('UPDATE entities SET latitude = NULL, longitude = NULL WHERE id = ?')->execute([$eid]);
CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Bakery', '85929'));
$t('(d) a listing with no point gets the ZIP\'s middle on a re-crawl with none (as live)', $point($eid) === [34.17, -109.98], $point($eid));

// (e) a person's or the Census's point is never changed, even by the site's own point
foreach (['staff', 'match'] as $i => $s) {
    $g = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Feed ' . $s, '85929', 34.1400 + $i / 100, -109.9500));
    $gid = (int) $g['entity_id']; $want = $point($gid); $geocode($gid, $s);
    CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Feed ' . $s, '85929', 34.1000, -109.9000));
    CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Feed ' . $s, '85929'));
    $t("(e) a point set by '$s' stays through a re-crawl with a point and one without", $point($gid) === $want, [$want, $point($gid)]);
}

// (f) nations' land: unchanged. A listing on a nation's land keeps its stored point, and the identity check still holds there
$h = CrawlerIngest::upsertEntity($pdo, ['name' => 'Second Mesa Crafts', 'address' => '3 Hwy 264', 'city' => 'Second Mesa', 'state' => 'AZ', 'zip' => '86043', 'phone' => '928-555-0202', 'latitude' => 35.8000, 'longitude' => -110.4000]);
$hid = (int) $h['entity_id'];
CrawlerIngest::upsertEntity($pdo, ['name' => 'Second Mesa Crafts', 'address' => '3 Hwy 264', 'city' => 'Second Mesa', 'state' => 'AZ', 'zip' => '86043', 'phone' => '928-555-0202']);
$t('(f) a precise point on a nation\'s land is not kept by a re-crawl with none, and (#510) upsertEntity holds what it writes there: no raw point, no ZIP middle', $point($hid) === [null, null], $point($hid));
$hn = $pdo->prepare('SELECT COUNT(*) FROM nation_held_points WHERE entity_id = ? AND source = ?'); $hn->execute([$hid, 'crawler:upsertEntity']);
$t('(f) … both points held, each a row of its own (the find\'s and the ZIP\'s middle)', (int) $hn->fetchColumn() === 2);
$pdo->prepare('UPDATE entities SET category_id = 903 WHERE id = ?')->execute([$hid]);   // a kind that isn't a public place: only the land holds it
$r = ListingIdentity::resolve($pdo, ['name' => 'Second Mesa Crafts Gallery', 'zip' => '86043', 'phone' => '928-555-0202', 'address' => '3 Hwy 264']);
$t('(f) and the identity check still holds a name inside another there (never exact)', !empty($r['hits'][0]['held']) && empty($r['exact']), $r);

// (g) the land shapes not loaded (nation_shapes empty: Nations::at would answer null everywhere, Guard move 1278): no point
// can be told off the land, so none is kept by this path; the write is live's
$pdo->exec('DELETE FROM nation_shapes');
$n = CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Tack', '85929', 34.1450, -109.9600));
$nid = (int) $n['entity_id'];
CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Tack', '85929'));
$t('(g) with the nations\' land shapes not loaded, a stored point off the land is not kept (live\'s write: the ZIP\'s middle)', $point($nid) === [34.17, -109.98], $point($nid));
CrawlerIngest::upsertEntity($pdo, $rec('Lakeside Tack', '85929', 34.1460, -109.9610));
$t('(g) and the find\'s own point is still written, as live', $point($nid) === [34.146, -109.961], $point($nid));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
