<?php
// tools/identity-tests/nations-guard-489-db.php: #489 (sm-ingest-nations-guard; Guard move 2612; R33, decisions/0066).
// (1) every ingest write of a listing's point goes through Nations::pin (Nations::guardEntity, called in api/ingest.php's and
//     IntakeStager's transactions): a machine's point on a nation's land is held in nation_held_points (kept, never deleted)
//     and the listing keeps a public place's point within half a mile, or none; safe twice; an owner's or a person's point,
//     a point off the land, or no boundaries loaded: unchanged;
// (2) SearchIndex::indexListings shows a machine's point on a nation's land only where Nations::pin puts it (never the
//     listing's own row), and its one-time walk counts what it moved and hid;
// (3) ListingIdentity::publicPlace holds a pair when a party's point was held on a nation's land, or is only its ZIP's middle,
//     whatever point its twin has.
//   php nations-guard-489-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD on a loopback test database):
//   it lays its own bench (tools/release-b-tests/schema.sql, handoffs/339-r2/bench.sql, and the tables below), a fresh one each run.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Nations.php")) { fwrite(STDERR, "usage: php nations-guard-489-db.php <app dir>\n"); exit(2); }
if ((getenv('DB_DATABASE') ?: 'lv_main') !== 'lv_main' || !in_array((string) (getenv('DB_HOST') ?: 'localhost'), ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "a loopback lv_main test database only\n"); exit(2); }
require "$app/lib/Database.php";
foreach (['Nations', 'ListingIdentity', 'CrawlerIngest', 'SearchIndex', 'TrustScore'] as $c) require_once "$app/lib/$c.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach ([dirname(__DIR__) . '/release-b-tests/schema.sql', dirname(__DIR__, 2) . '/handoffs/339-r2/bench.sql'] as $sql) {
    if (!is_file($sql)) { fwrite(STDERR, "the bench's $sql is missing\n"); exit(2); }
    $pdo->exec((string) file_get_contents($sql));
}
$pdo->exec('USE lv_main');
$pdo->exec('ALTER TABLE entities ADD COLUMN IF NOT EXISTS verified_tier VARCHAR(20) NULL');   // live's column SearchIndex reads (MariaDB's bench)
$pdo->exec('ALTER TABLE listing_categories ADD COLUMN IF NOT EXISTS position INT DEFAULT 0');
foreach (['nation_held_points', 'search_index', 'nations', 'nation_decision_log', 'nation_shapes', 'zip_coordinates', 'categories', 'micro_clusters', 'geo_hubs'] as $tb) $pdo->exec("DROP TABLE IF EXISTS $tb");
$pdo->exec('CREATE TABLE nations (id INT PRIMARY KEY, name VARCHAR(120), match_names VARCHAR(400))');
$pdo->exec("INSERT INTO nations VALUES (1, 'The Hopi Tribe', 'Hopi Reservation')");
$pdo->exec('CREATE TABLE nation_decision_log (id INT PRIMARY KEY)');
$pdo->exec('CREATE TABLE nation_shapes (name VARCHAR(120), rings LONGTEXT, min_lat DOUBLE, max_lat DOUBLE, min_lon DOUBLE, max_lon DOUBLE)');
$pdo->prepare('INSERT INTO nation_shapes VALUES (?, ?, 35.7, 36.0, -110.6, -110.2)')->execute(['Hopi Reservation', json_encode([[[-110.6, 35.7], [-110.2, 35.7], [-110.2, 36.0], [-110.6, 36.0], [-110.6, 35.7]]])]);
$pdo->exec('CREATE TABLE zip_coordinates (id INT AUTO_INCREMENT PRIMARY KEY, zip VARCHAR(5), latitude DOUBLE, longitude DOUBLE, city VARCHAR(80), state VARCHAR(2), county VARCHAR(80), population INT NULL)');
$pdo->exec("INSERT INTO zip_coordinates (zip, latitude, longitude, city, state) VALUES ('86047', 34.5, -110.3, 'Winslow', 'AZ'), ('86039', 35.85, -110.45, 'Kykotsmovi', 'AZ')");
$pdo->exec('CREATE TABLE categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec("CREATE TABLE IF NOT EXISTS micro_clusters (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120), slug VARCHAR(120), primary_zip VARCHAR(5), associated_zips JSON NULL, geo_hub_id INT NULL, state VARCHAR(2), county VARCHAR(80), latitude DOUBLE NULL, longitude DOUBLE NULL)");   // empty: no town (as variants-db.php's ingest bench)
$pdo->exec('CREATE TABLE IF NOT EXISTS geo_hubs (id INT PRIMARY KEY, hub_id INT, slug VARCHAR(80), name VARCHAR(120), status VARCHAR(20))');   // empty: no zone
$pdo->exec("CREATE TABLE search_index (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(20), item_id VARCHAR(40), label VARCHAR(200), sub VARCHAR(200), url VARCHAR(300), terms TEXT, who VARCHAR(300), why VARCHAR(200),
    hours TEXT NULL, about VARCHAR(400), category_id INT NULL, zip VARCHAR(5), city VARCHAR(80), state VARCHAR(2), place_key VARCHAR(80), micro_cluster_id INT NULL, lat DOUBLE NULL, lon DOUBLE NULL,
    weight INT DEFAULT 0, private_location TINYINT DEFAULT 0, indexed_at DATETIME, also_cats VARCHAR(200) DEFAULT '')");
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
$mk = function (string $n, ?float $lat, ?float $lng, string $status = 'unclaimed', string $zip = '86039', string $geo = '') use ($pdo): int {
    $pdo->prepare("INSERT INTO entities (name, primary_zip, status, entity_type, created_by_type, latitude, longitude) VALUES (?, ?, ?, 'merchant', 'ai_crawler', ?, ?)")->execute([$n, $zip, $status, $lat, $lng]);
    $id = (int) $pdo->lastInsertId();
    if ($geo !== '') $pdo->prepare("INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, 'geocode', ?, NOW(), NOW())")->execute([$id, json_encode(['s' => $geo])]);
    return $id;
};
$pt = function (int $id) use ($pdo): array { $s = $pdo->prepare('SELECT latitude, longitude FROM entities WHERE id = ?'); $s->execute([$id]); $r = $s->fetch(PDO::FETCH_NUM); return [$r[0] === null ? null : round((float) $r[0], 5), $r[1] === null ? null : round((float) $r[1], 5)]; };
$held = function (int $id) use ($pdo): ?array { try { $s = $pdo->prepare('SELECT lat, lon, nation, shown_lat, shown_lon, source FROM nation_held_points WHERE entity_id = ?'); $s->execute([$id]); return $s->fetch(PDO::FETCH_ASSOC) ?: null; } catch (PDOException $x) { return null; } };
$si = function (int $id) use ($pdo): ?array { $s = $pdo->prepare("SELECT lat, lon FROM search_index WHERE kind = 'listing' AND item_id = ?"); $s->execute([(string) $id]); $r = $s->fetch(PDO::FETCH_NUM); return $r ? [$r[0] === null ? null : round((float) $r[0], 5), $r[1] === null ? null : round((float) $r[1], 5)] : null; };

echo "(1) ingest writes through Nations::pin\n";
$t('heldAny before the hold table exists: nothing held (no error)', Nations::heldAny($pdo, [1, 2]) === false);
$a = $mk('Second Mesa Crafts', 35.80, -110.50);                    // on the land, no public place near
$g = Nations::guardEntity($pdo, $a, 'api/ingest.php');
$t('a machine\'s point on a nation\'s land, no public place near: the listing shows no point', $pt($a) === [null, null], $pt($a));
$h = $held($a);
$t('… and the point is held, never deleted (the nation, its source)', $h && round((float) $h['lat'], 2) == 35.80 && round((float) $h['lon'], 2) == -110.50 && $h['nation'] === 'Hopi Reservation' && $h['source'] === 'api/ingest.php' && $h['shown_lat'] === null, $h);
$t('… answered with the nation\'s own name', is_array($g) && $g['nation'] === 'The Hopi Tribe' && $g['lat'] === null, $g);
$t('safe twice: a second guard changes nothing (the held point stays)', Nations::guardEntity($pdo, $a, 'api/ingest.php') === null && $pt($a) === [null, null] && round((float) $held($a)['lat'], 2) == 35.80);
// a public place within half a mile: an outdoors place search already shows
$pdo->exec("INSERT INTO search_index (kind, item_id, label, lat, lon, private_location, indexed_at) VALUES ('outdoors', 'g0000000001', 'Hopi Cultural Center', 35.8300, -110.5000, 0, NOW())");
$b = $mk('Cultural Center Gifts', 35.8320, -110.5030);
Nations::guardEntity($pdo, $b, 'intake approve');
$t('on the land beside one of the nation\'s public places: moved onto it', $pt($b) === [35.83, -110.5], $pt($b));
$t('… its own point held, with where it shows', ($h = $held($b)) && round((float) $h['lat'], 3) == 35.832 && round((float) $h['shown_lat'], 2) == 35.83, $h);
$t('safe twice: the point shown where pin() put it stays, the held point isn\'t replaced by it', Nations::guardEntity($pdo, $b, 'intake approve') === null && round((float) $held($b)['lat'], 3) == 35.832);
$pdo->prepare('UPDATE entities SET latitude = 35.81, longitude = -110.55 WHERE id = ?')->execute([$b]);   // a re-crawl writes a new raw point
Nations::guardEntity($pdo, $b, 'api/ingest.php');
$t('a re-crawl\'s new point on the land is held in its place (the newest machine point), the listing shows none', $pt($b) === [null, null] && round((float) $held($b)['lat'], 2) == 35.81, [$pt($b), $held($b)]);
$c = $mk('Winslow Feed', 34.60, -110.40, 'unclaimed', '86047');
$t('off every nation\'s land: unchanged, nothing held', Nations::guardEntity($pdo, $c, 'api/ingest.php') === null && $pt($c) === [34.6, -110.4] && $held($c) === null);
$d = $mk('Owner Shop', 35.80, -110.51, 'claimed-unverified');
$t('an owner\'s listing (claimed): unchanged (the owner decides)', Nations::guardEntity($pdo, $d, 'api/ingest.php') === null && $pt($d) === [35.8, -110.51] && $held($d) === null);
$e = $mk('Staff Point', 35.80, -110.52, 'unclaimed', '86039', 'staff');
$t('a point a person set (geocode staff): unchanged (a person\'s call stays)', Nations::guardEntity($pdo, $e, 'api/ingest.php') === null && $pt($e) === [35.8, -110.52]);
$f = $mk('Pointless', null, null);
$t('no point: unchanged', Nations::guardEntity($pdo, $f, 'api/ingest.php') === null && $pt($f) === [null, null]);
// the ingest's own write: upsertEntity and the guard in one transaction, as api/ingest.php runs them
$r = Database::transaction(function (PDO $pdo) { $r = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kykotsmovi Village Store', 'address' => '1 Main St', 'zip' => '86039', 'latitude' => 35.87, 'longitude' => -110.43]); Nations::guardEntity($pdo, (int) $r['entity_id'], 'api/ingest.php'); return $r; });
$t('the ingest\'s write (upsertEntity, then the guard, one transaction): no raw point on the land, held', $pt((int) $r['entity_id']) === [null, null] && $held((int) $r['entity_id']) !== null, [$pt((int) $r['entity_id'])]);
$r2 = Database::transaction(function (PDO $pdo) { $r = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kykotsmovi Mercantile', 'address' => '2 Main St', 'zip' => '86039']); Nations::guardEntity($pdo, (int) $r['entity_id'], 'api/ingest.php'); return $r; });
$t('a find with no point, its ZIP\'s middle on the land: not stored raw either', $pt((int) $r2['entity_id']) === [null, null] && $held((int) $r2['entity_id']) !== null, $pt((int) $r2['entity_id']));
// a failed hold rolls the write back (nothing shown, nothing lost)
$pdo->exec('RENAME TABLE nation_held_points TO nhp_away'); $pdo->exec('CREATE TABLE nation_held_points (entity_id INT PRIMARY KEY)');   // a table the hold can't write
$x = $mk('Rollback Store', null, null);
$boom = false;
try { Database::transaction(function (PDO $pdo) use ($x) { $pdo->prepare('UPDATE entities SET latitude = 35.86, longitude = -110.44 WHERE id = ?')->execute([$x]); Nations::guardEntity($pdo, $x, 'api/ingest.php'); }); } catch (Throwable $y) { $boom = true; }
$t('a hold that fails throws and the write rolls back: the listing keeps no raw point on the land', $boom && $pt($x) === [null, null], [$boom, $pt($x)]);
$pdo->exec('DROP TABLE nation_held_points'); $pdo->exec('RENAME TABLE nhp_away TO nation_held_points');
// no boundaries loaded: nothing moved (as every nations read), shown as stored
$pdo->exec('RENAME TABLE nation_shapes TO ns_away'); $pdo->exec('CREATE TABLE nation_shapes LIKE ns_away');
$n = $mk('No Shapes Store', 35.80, -110.53);
$t('no boundaries loaded: unchanged (Nations::at answers off the land)', Nations::guardEntity($pdo, $n, 'api/ingest.php') === null && $pt($n) === [35.8, -110.53]);
$pdo->exec('DROP TABLE nation_shapes'); $pdo->exec('RENAME TABLE ns_away TO nation_shapes');
$pdo->exec("DELETE FROM entities WHERE id = $n");

echo "(2) search shows no raw point on a nation's land\n";
$s1 = $mk('Raw On Land', 35.75, -110.35);                 // on the land, raw (indexed before #489), no public place near
$s2 = $mk('Raw Near Center', 35.8310, -110.5010);         // on the land, beside the cultural center
$s3 = $mk('Owner On Land', 35.76, -110.36, 'verified');
$s4 = $mk('Off Land', 34.61, -110.41, 'unclaimed', '86047');
$pdo->exec("INSERT INTO search_index (kind, item_id, label, lat, lon, private_location, indexed_at) VALUES ('listing', '$s1', 'Raw On Land', 35.75, -110.35, 0, NOW())");   // its own raw row
SearchIndex::indexListings($pdo, [$s1, $s2, $s3, $s4]);
$t('a machine\'s point on the land, no public place near: search shows no point (never snapped onto its own row)', $si($s1) === [null, null], $si($s1));
$t('… the listing\'s stored point kept (never deleted)', $pt($s1) === [35.75, -110.35]);
$t('beside one of the nation\'s public places: search shows it there', $si($s2) === [35.83, -110.5], $si($s2));
$t('an owner\'s listing on the land: as stored', $si($s3) === [35.76, -110.36], $si($s3));
$t('off the land: as stored', $si($s4) === [34.61, -110.41], $si($s4));
$pdo->exec("DELETE FROM search_index_state WHERE k LIKE 'nations_walk1%'");
$pdo->exec("DELETE FROM search_index_state WHERE k = 'refreshed_at'");
$ids = array_map('intval', $pdo->query('SELECT id FROM entities ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
SearchIndex::refresh($pdo, true);
$st = fn (string $k) => SearchIndex::state($pdo, $k);
$t('the walk: every listing indexed again once under the rule, done, its numbers kept', $st('nations_walk1') === 'done' && (int) $st('nations_walk1_hidden') >= 1 && (int) $st('nations_walk1_moved') >= 1, [$st('nations_walk1'), $st('nations_walk1_moved'), $st('nations_walk1_hidden')]);
$m = (int) $st('nations_walk1_moved'); $hd = (int) $st('nations_walk1_hidden');
SearchIndex::refresh($pdo, true);
$t('… and once only (a second refresh adds nothing)', (int) $st('nations_walk1_moved') === $m && (int) $st('nations_walk1_hidden') === $hd);

echo "(3) a pair never clears on its twin's point\n";
$tw = $mk('Winslow Feed Store', 34.5, -110.3, 'unclaimed', '86047');        // its ZIP's middle, off the land
$tw2 = $mk('Winslow Feed Store Annex', 34.5012, -110.3015, 'unclaimed', '86047');   // a point of its own, off the land
$t('a ZIP\'s middle beside a point of its own, both off the land: held', ListingIdentity::publicPlace($pdo, [$tw, $tw2]));
$t('the find\'s own point its ZIP\'s middle, the twin\'s its own: held', ListingIdentity::publicPlace($pdo, [$tw2], ['geo' => ['latitude' => 34.5, 'longitude' => -110.3], 'where' => ['zip' => '86047']]));
$o1 = $mk('Own Point One', 34.61, -110.42, 'unclaimed', '86047'); $o2 = $mk('Own Point Two', 34.62, -110.43, 'unclaimed', '86047');
$t('two points of their own off the land: still clears (as live)', !ListingIdentity::publicPlace($pdo, [$o1, $o2]));
$pdo->prepare('UPDATE entities SET latitude = 34.63, longitude = -110.44 WHERE id = ?')->execute([$b]);   // a held listing whose point now reads off the land
$t('a listing whose point was held on a nation\'s land: held, wherever its point reads now', ListingIdentity::publicPlace($pdo, [$b, $o1]));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
