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
// r2 (Guard move 2699): (4) the Geocoder's writers (the Census batch through takeAnswers/apply, setPoint for a site's map
//     as crawler/Refresh.php calls it) hold a raw point on the land, a person's point stays; (5) the walk holds the raw
//     points already stored (held first, safe twice, counted) and Undo puts one back; only 'verified' is the owner's; a
//     held point is never overwritten; (6) the pages' own reads (VCard, ListingLocation::get, and the entities read every
//     page makes) get only the guarded point.
// r2c (Guard move 2769): (5) a per-point undo only by the Guard or an Editor with data.nations (Access::can from a page),
//     with a ticket, a reason ('off-land', 'nation-opens') and an Editor's public source, and only it is exempt; the
//     rollback (undoSource) takes a ticket, a role and, from the command line, the Guard's recorded Go, and never exempts.
//   php nations-guard-489-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD on a loopback test database):
//   it lays its own bench (tools/release-b-tests/schema.sql, handoffs/339-r2/bench.sql, and the tables below), a fresh one each run.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Nations.php")) { fwrite(STDERR, "usage: php nations-guard-489-db.php <app dir>\n"); exit(2); }
if ((getenv('DB_DATABASE') ?: 'lv_main') !== 'lv_main' || !in_array((string) (getenv('DB_HOST') ?: 'localhost'), ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "a loopback lv_main test database only\n"); exit(2); }
require "$app/lib/Database.php";
require_once "$app/admin/Access.php";
foreach (['Nations', 'ListingIdentity', 'CrawlerIngest', 'SearchIndex', 'TrustScore', 'Geocoder', 'VCard', 'ListingLocation'] as $c) require_once "$app/lib/$c.php";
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
$heldN = function (int $id) use ($pdo): int { try { $s = $pdo->prepare('SELECT COUNT(*) FROM nation_held_points WHERE entity_id = ?'); $s->execute([$id]); return (int) $s->fetchColumn(); } catch (PDOException $x) { return 0; } };
$held = function (int $id) use ($pdo): ?array { try { $s = $pdo->prepare('SELECT id, lat, lon, nation, shown_lat, shown_lon, source, undone_at FROM nation_held_points WHERE entity_id = ? ORDER BY id LIMIT 1'); $s->execute([$id]); return $s->fetch(PDO::FETCH_ASSOC) ?: null; } catch (PDOException $x) { return null; } };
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
$t('a re-crawl\'s new point on the land is held too, the first never overwritten (a row each), the listing shows none', $pt($b) === [null, null] && round((float) $held($b)['lat'], 3) == 35.832 && $heldN($b) === 2, [$pt($b), $held($b), $heldN($b)]);
$pdo->prepare('UPDATE entities SET latitude = 35.81, longitude = -110.55 WHERE id = ?')->execute([$b]);   // the same raw point again
Nations::guardEntity($pdo, $b, 'api/ingest.php');
$t('… the same raw point again: no new row, nothing overwritten', $heldN($b) === 2 && round((float) $held($b)['lat'], 3) == 35.832 && $pt($b) === [null, null]);
$c = $mk('Winslow Feed', 34.60, -110.40, 'unclaimed', '86047');
$t('off every nation\'s land: unchanged, nothing held', Nations::guardEntity($pdo, $c, 'api/ingest.php') === null && $pt($c) === [34.6, -110.4] && $held($c) === null);
$d = $mk('Claimed Shop', 35.80, -110.51, 'claimed-unverified');
$t('a bare claim (claimed-unverified) isn\'t an owner: its machine point on the land is held', Nations::guardEntity($pdo, $d, 'api/ingest.php') !== null && $pt($d) === [null, null] && $held($d) !== null);
$d2 = $mk('Pending Shop', 35.80, -110.515, 'pending-verification');
$t('… nor pending verification: held', Nations::guardEntity($pdo, $d2, 'api/ingest.php') !== null && $pt($d2) === [null, null]);
$d3 = $mk('Verified Shop', 35.80, -110.512, 'verified');
$t('a verified owner\'s listing: unchanged', Nations::guardEntity($pdo, $d3, 'api/ingest.php') === null && $pt($d3) === [35.8, -110.512] && $held($d3) === null);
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
$t('… indexing alone leaves the stored point to the walk', $pt($s1) === [35.75, -110.35]);
$t('beside one of the nation\'s public places: search shows it there', $si($s2) === [35.83, -110.5], $si($s2));
$t('an owner\'s listing on the land: as stored', $si($s3) === [35.76, -110.36], $si($s3));
$t('off the land: as stored', $si($s4) === [34.61, -110.41], $si($s4));
$pdo->exec("DELETE FROM search_index_state WHERE k LIKE 'nations_walk1%'");
$pdo->exec("DELETE FROM search_index_state WHERE k = 'refreshed_at'");
$ids = array_map('intval', $pdo->query('SELECT id FROM entities ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
SearchIndex::refresh($pdo, true);
$st = fn (string $k) => SearchIndex::state($pdo, $k);
$t('the walk: done, its numbers kept (moved, hidden, no failures)', $st('nations_walk1') === 'done' && (int) $st('nations_walk1_hidden') >= 1 && (int) $st('nations_walk1_moved') >= 1 && (int) $st('nations_walk1_failed') === 0, [$st('nations_walk1'), $st('nations_walk1_moved'), $st('nations_walk1_hidden'), $st('nations_walk1_failed')]);
$h1 = $held($s1);
$t('the walk held a raw point already stored on the land (the backup row first, source walk1), the listing shows none', $pt($s1) === [null, null] && $h1 && round((float) $h1['lat'], 2) == 35.75 && $h1['source'] === Nations::WALK, [$pt($s1), $h1]);
$t('… one beside a public place moved onto it', $pt($s2) === [35.83, -110.5] && $held($s2) !== null, $pt($s2));
$t('… a verified owner\'s and an off-land point untouched, nothing held', $pt($s3) === [35.76, -110.36] && $pt($s4) === [34.61, -110.41] && $held($s3) === null && $held($s4) === null);
$t('… and search reindexed from the guarded point', $si($s1) === [null, null] && $si($s2) === [35.83, -110.5]);
$m = (int) $st('nations_walk1_moved'); $hd = (int) $st('nations_walk1_hidden'); $rows = (int) $pdo->query('SELECT COUNT(*) FROM nation_held_points')->fetchColumn();
SearchIndex::refresh($pdo, true);
$t('… and once only (a second refresh adds nothing)', (int) $st('nations_walk1_moved') === $m && (int) $st('nations_walk1_hidden') === $hd);
$w2 = Nations::walk($pdo, 0, 500);
$t('safe twice: the walk run again changes nothing and holds nothing new', $w2['moved'] === 0 && $w2['hidden'] === 0 && (int) $pdo->query('SELECT COUNT(*) FROM nation_held_points')->fetchColumn() === $rows, $w2);

echo "(5) Undo puts a held point back\n";
$u = $mk('Undo Me', 35.74, -110.34);
$pdo->exec("DELETE FROM search_index_state WHERE k LIKE 'nations_walk1%'"); $pdo->exec("DELETE FROM search_index_state WHERE k = 'refreshed_at'");
SearchIndex::refresh($pdo, true);
$hu = $held($u);
$t('(walked again for the test: held)', $pt($u) === [null, null] && $hu !== null);
// r2c (Guard move 2769 (1)): a per-point undo needs the role, a ticket, a reason and an Editor's public source
$src = 'https://www.hopi-nsn.gov/visitors/';
$refused = function (callable $f, string $needle = '') { try { $f(); return false; } catch (InvalidArgumentException $x) { return $needle === '' || stripos($x->getMessage(), $needle) !== false; } };
$hid = (int) $hu['id'];
$t('Undo refused without a role, or for a role that isn\'t the Guard or an Editor (the CTO, a builder): nothing changes',
    $refused(fn () => Nations::undoHold($pdo, $hid, 'test', '', '489', 'off-land', 'Ed Itor', $src), 'Privacy & 0066 Guard')
    && $refused(fn () => Nations::undoHold($pdo, $hid, 'test', 'cto', '489', 'off-land', 'Ed Itor', $src), 'Privacy & 0066 Guard')
    && $pt($u) === [null, null] && $held($u)['undone_at'] === null, $pt($u));
$t('… refused without a ticket, with a reason that isn\'t off the land or the nation opening it, without the Editor, or without a public https source',
    $refused(fn () => Nations::undoHold($pdo, $hid, 'test', 'privacy-guard', '', 'off-land', 'Ed Itor', $src, 'move 2822'), 'ticket')
    && $refused(fn () => Nations::undoHold($pdo, $hid, 'test', 'privacy-guard', '489', 'the owner asked', 'Ed Itor', $src, 'move 2822'), 'reason')
    && $refused(fn () => Nations::undoHold($pdo, $hid, 'test', 'privacy-guard', '489', 'off-land', '', $src, 'move 2822'), 'Editor')
    && $refused(fn () => Nations::undoHold($pdo, $hid, 'test', 'privacy-guard', '489', 'off-land', 'Ed Itor', 'a phone call', 'move 2822'), 'public source')
    && $pt($u) === [null, null] && $held($u)['undone_at'] === null);
Nations::$webTest = true; Access::actAs(null);
[$okW, $whyW] = Nations::undoAllowed('editor');
$t('… from a page or endpoint, Access::can(\'data.nations\') decides: nobody signed in is refused, the reason shown greyed',
    !$okW && stripos($whyW, 'data.nations') !== false && $refused(fn () => Nations::undoHold($pdo, $hid, 'test', 'editor', '489', 'off-land', 'Ed Itor', $src), 'data.nations') && $pt($u) === [null, null], $whyW);
Access::actAs('staff', 'eng');
[$okS, $whyS] = Nations::undoAllowed('editor');
$t('… a Staff login outside Content is refused too (greyed with who can)', !$okS && stripos($whyS, 'Content') !== false, $whyS);
Access::actAs('manager', 'con');
$t('… an Editor-level login in Content may', Nations::undoAllowed('editor') === [true, '']);
// #537 (sm-nations-guard-3): from a page the Editor who confirmed it is a staff account data.nations allows, recorded as that account
$pdo->exec("CREATE TABLE IF NOT EXISTS staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, staff_id VARCHAR(12) NULL, name VARCHAR(100) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', level VARCHAR(20) NULL, department VARCHAR(8) NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', email VARCHAR(190) NOT NULL DEFAULT '', user_id INT NULL, assists INT NULL)");
$pdo->exec("DELETE FROM staff_accounts"); $pdo->exec("INSERT INTO staff_accounts (staff_id, name, role, level, department, status, email) VALUES ('TRV-0007', 'Ed Itor', 'editor', 'editor', 'con', 'active', 'ed@traversence.com')");
$edAcct = 'staff:' . (int) $pdo->lastInsertId();
$line = Nations::undoHold($pdo, $hid, 'Ed Itor (staff #7)', 'editor', '#489', 'off-land', $edAcct, $src);
Access::actAs(null); Nations::$webTest = null;
$hu2 = $held($u); $r2 = $pdo->query("SELECT undone_by, undo_ticket, undo_role, undo_why, confirmed_by, undo_source FROM nation_held_points WHERE id = $hid")->fetch(PDO::FETCH_ASSOC);
$t('a confirmed Undo: the listing\'s point is back, the row kept and marked with who, the ticket, the reason, the Editor and the source',
    $pt($u) === [35.74, -110.34] && $hu2['undone_at'] !== null && round((float) $hu2['lat'], 2) == 35.74
    && $r2 === ['undone_by' => 'Ed Itor (staff #7)', 'undo_ticket' => '489', 'undo_role' => 'editor', 'undo_why' => 'off-land', 'confirmed_by' => 'Ed Itor · Editor · Content (TRV-0007)', 'undo_source' => $src], [$pt($u), $r2]);
$t('… its line says why, who confirmed it, the ticket, and that code won\'t hold it again', strpos($line, 'off the land') !== false && strpos($line, 'Ed Itor') !== false && strpos($line, 'confirmed against a public source') !== false && strpos($line, '#489') !== false && strpos($line, 'won\'t hold this point again') !== false, $line);
$t('… twice: refused (undone already), nothing changes', $refused(fn () => Nations::undoHold($pdo, $hid, 'test', 'privacy-guard', '489', 'off-land', 'Ed Itor', $src, 'move 2822'), 'undone already') && $pt($u) === [35.74, -110.34]);
$t('… a confirmed undo stays: the next machine write doesn\'t hold it again', Nations::guardNow($pdo, $u, 'ingest') === null && $pt($u) === [35.74, -110.34] && $heldN($u) === 1);
SearchIndex::indexListings($pdo, [$u]);
$t('… and search shows it as stored', $si($u) === [35.74, -110.34], $si($u));
$v = $mk('Changed Since', 35.73, -110.33);
Nations::guardNow($pdo, $v, Nations::WALK);
$pdo->prepare('UPDATE entities SET latitude = 34.7, longitude = -110.6 WHERE id = ?')->execute([$v]);   // a person moved it since
$t('… a point changed since the hold is never overwritten by Undo', $refused(fn () => Nations::undoHold($pdo, (int) $held($v)['id'], 'test', 'privacy-guard', '489', 'nation-opens', 'Ed Itor', $src, 'move 2822'), 'changed') && $pt($v) === [34.7, -110.6]);
$pdo->prepare('UPDATE entities SET latitude = NULL, longitude = NULL WHERE id = ?')->execute([$v]);

// r2c (Guard move 2769 (2), the session manager's addition): undoSource(WALK) is the release's rollback, never an exemption
$open = fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM nation_held_points WHERE source = 'walk1' AND undone_at IS NULL")->fetchColumn();
$before = $open();
$t('the rollback refused without a ticket, without a role, or for a role that isn\'t the Guard or an Editor: nothing put back',
    $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'test', '', 'privacy-guard', 'move 2790'), 'ticket')
    && $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'test', '489', '', 'move 2790'), 'role')
    && $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'test', '489', 'cto', 'move 2790'), 'Privacy & 0066 Guard')
    && $open() === $before && $pt($s1) === [null, null], [$before, $open()]);
$t('… from the command line, refused without the Guard\'s recorded Go', $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'test', '489', 'privacy-guard', ''), 'recorded Go') && $open() === $before);
Nations::$webTest = true; Access::actAs(null);
$t('… from a page or endpoint, refused by Access::can(\'data.nations\') when nobody with it is signed in', $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'test', '489', 'privacy-guard', ''), 'data.nations') && $open() === $before);
Nations::$webTest = null;
[$un, $left, $rline] = Nations::undoSource($pdo, Nations::WALK, 'session_test', '#489', 'privacy-guard', 'move 2790');
$rb = $pdo->query("SELECT undone_by, undo_ticket, undo_role, confirmed_by, undo_why, undo_source FROM nation_held_points WHERE entity_id = $s1")->fetch(PDO::FETCH_ASSOC);
$t('the rollback: every walk hold still as the walk left it gets its stored point back', $un >= 2 && $pt($s1) === [35.75, -110.35] && $pt($v) === [35.73, -110.33], [$un, $left, $pt($s1)]);
$t('… each row kept, marked undone_by rollback with the ticket and the Guard\'s Go, no Editor and no reason (never an exemption)',
    $rb['undone_by'] === 'rollback' && $rb['undo_ticket'] === '489' && $rb['undo_role'] === 'privacy-guard' && $rb['confirmed_by'] === null && $rb['undo_why'] === null && strpos((string) $rb['undo_source'], 'Guard Go move 2790') === 0, $rb);
$t('… a confirmed undo isn\'t touched by it (still its Editor\'s)', $pdo->query("SELECT confirmed_by FROM nation_held_points WHERE id = $hid")->fetchColumn() === 'Ed Itor · Editor · Content (TRV-0007)');
$t('… its line says search still shows none raw and the next write holds them again', strpos($rline, '#489') !== false && strpos($rline, 'Search still shows none') !== false && strpos($rline, 'holds each again') !== false, $rline);
$t('… not undone for the guard or search (Nations::undone is false for a rollback row)', !Nations::undone($pdo, $s1, 35.75, -110.35));
SearchIndex::indexListings($pdo, [$s1, $v]);
$t('… search never re-shows a rolled-back raw point: it follows the pin rule', $si($s1) === [null, null] && $si($v) !== [35.73, -110.33], [$si($s1), $si($v)]);
$t('… and the next machine write holds it again: the same row, held, the rollback\'s ticket kept', Nations::guardNow($pdo, $s1, 'ingest') !== null && $pt($s1) === [null, null] && $held($s1)['undone_at'] === null && $heldN($s1) === 1
    && $pdo->query("SELECT undo_ticket FROM nation_held_points WHERE entity_id = $s1")->fetchColumn() === '489', [$pt($s1), $held($s1)]);
$pdo->exec('UPDATE nation_held_points SET undone_at = NULL, undone_by = NULL, undo_ticket = NULL, undo_role = NULL, undo_why = NULL, confirmed_by = NULL, undo_source = NULL');   // the test's own reset: held again for what follows
foreach ([$s1, $s2, $v, $u] as $hid) Nations::guardNow($pdo, $hid, Nations::WALK);
SearchIndex::indexListings($pdo, [$s1, $s2]);
$t('… (reset for the test: held again, the same row, no new row)', $pt($s1) === [null, null] && $held($s1)['undone_at'] === null && $heldN($s1) === 1);

echo "(5b) a walk that fails keeps what it couldn't hold and isn't done\n";
$walkAgain = function () use ($pdo) { $pdo->exec("DELETE FROM search_index_state WHERE k LIKE 'nations_walk1%' OR k = 'refreshed_at'"); };
$f1 = $mk('Fail One', 35.72, -110.31); $f2 = $mk('Fail Two', 35.72, -110.32); $f3 = $mk('Fail Three', 35.72, -110.33); $ok4 = $mk('Walk Fine', 35.72, -110.34);
$pdo->exec("CREATE TRIGGER nhp_fail BEFORE INSERT ON nation_held_points FOR EACH ROW IF NEW.entity_id IN ($f1, $f2, $f3) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test: the hold fails'; END IF");
$walkAgain(); SearchIndex::refresh($pdo, true);
$fids = array_map('intval', array_filter(explode(',', $st('nations_walk1_failed_ids'))));
$t('3 listings fail: the walk isn\'t done, the 3 are kept for the next run, the rest held', $st('nations_walk1') !== 'done' && $fids === [$f1, $f2, $f3] && (int) $st('nations_walk1_failed') === 3 && $pt($ok4) === [null, null], [$st('nations_walk1'), $fids, $pt($ok4)]);
$t('… the failed ones keep their point as it was (rolled back), nothing held for them', $pt($f1) === [35.72, -110.31] && $heldN($f1) === 0);
SearchIndex::refresh($pdo, true);
$t('… still failing: still not done, still kept (never passed over)', $st('nations_walk1') !== 'done' && count(array_filter(explode(',', $st('nations_walk1_failed_ids')))) === 3);
$pdo->exec('DROP TRIGGER nhp_fail');
SearchIndex::refresh($pdo, true);
$t('once fixed, the next run holds them and the walk is done', $st('nations_walk1') === 'done' && $st('nations_walk1_failed_ids') === '' && $pt($f1) === [null, null] && $pt($f3) === [null, null] && $heldN($f2) === 1, [$st('nations_walk1'), $st('nations_walk1_failed_ids'), $pt($f1)]);
$g7 = $mk('Systematic One', 35.71, -110.31); $g8 = $mk('Systematic Two', 35.71, -110.32);
$pdo->exec('RENAME TABLE nation_held_points TO nhp_away'); $pdo->exec('CREATE TABLE nation_held_points (entity_id INT PRIMARY KEY)');   // a systematic error: no hold can be written
$many = []; for ($k = 0; $k < 55; $k++) $many[] = $mk('Systematic ' . $k, 35.70, -110.30 - $k / 1000);
$walkAgain(); $w = Nations::walk($pdo, 0, 500);
$kept = $w['failed_ids'];
$t('a systematic error (every hold fails): stops at ' . Nations::WALK_MAX_FAILED . ' kept, the cursor at the last one kept, nothing after it passed over, nothing changed', count($kept) === Nations::WALK_MAX_FAILED && $w['last'] === end($kept) && !in_array(end($many), $kept, true) && $w['last'] < end($many) && $pt($g7) === [35.71, -110.31] && $pt(end($many)) === [35.70, round(-110.30 - 54 / 1000, 5)], [count($kept), $w['last'], end($many)]);
SearchIndex::refresh($pdo, true);
$t('… and the walk isn\'t done', $st('nations_walk1') !== 'done', $st('nations_walk1'));
$pdo->exec('DROP TABLE nation_held_points'); $pdo->exec('RENAME TABLE nhp_away TO nation_held_points');
SearchIndex::refresh($pdo, true);
for ($k = 0; $k < 3 && $st('nations_walk1') !== 'done'; $k++) SearchIndex::refresh($pdo, true);
$t('… once fixed: every one held (the kept first, then the rest), done', $st('nations_walk1') === 'done' && $pt($g7) === [null, null] && $pt($g8) === [null, null] && $pt(end($many)) === [null, null] && $st('nations_walk1_failed_ids') === '', [$st('nations_walk1'), $pt($g7), $pt(end($many))]);

echo "(4) the Geocoder's writers hold a raw point on the land\n";
$addr = function (int $id, string $a) use ($pdo) { foreach (['address' => $a, 'city' => 'Kykotsmovi', 'state' => 'AZ'] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')->execute([$id, $k, json_encode($v)]); };
$g1 = $mk('Site Map Store', null, null);
$ok1 = Geocoder::setPoint($pdo, $g1, 35.78, -110.40, 'site');   // crawler/Refresh.php's call for a site's own map
$t("setPoint('site') on the land (Refresh.php's path): held, the listing shows none, not counted as filled", !$ok1 && $pt($g1) === [null, null] && $held($g1) !== null && str_starts_with((string) $held($g1)['source'], 'geocoder:site'), [$ok1, $pt($g1), $held($g1)]);
$g2 = $mk('Site Near Center', null, null);
$t("setPoint('site') beside a public place: moved onto it", Geocoder::setPoint($pdo, $g2, 35.8315, -110.5015, 'site') && $pt($g2) === [35.83, -110.5], $pt($g2));
$g3 = $mk('Staff Pick', null, null);
$t("setPoint('staff') on the land: a person's point, as set", Geocoder::setPoint($pdo, $g3, 35.79, -110.41, 'staff') && $pt($g3) === [35.79, -110.41] && $held($g3) === null);
$g4 = $mk('Census Store', null, null); $addr($g4, '12 Mesa Rd');
$res = Geocoder::takeAnswers($pdo, [$g4], '"' . $g4 . '","12 Mesa Rd, Kykotsmovi, AZ, 86039","Match","Exact","12 MESA RD, KYKOTSMOVI, AZ, 86039","-110.42,35.77","1","L"');
$t('the Census batch (takeAnswers and apply, as run and the backup): held, the listing shows none', $res['found'] === 1 && $pt($g4) === [null, null] && $held($g4) !== null && round((float) $held($g4)['lat'], 2) == 35.77, [$res, $pt($g4), $held($g4)]);
$g5 = $mk('Census Off Land', null, null, 'unclaimed', '86047'); $addr($g5, '14 Second St');
Geocoder::takeAnswers($pdo, [$g5], '"' . $g5 . '","x","Match","Exact","14 SECOND ST","-110.61,34.52","1","L"');
$t('the Census batch off the land: as found', $pt($g5) === [34.52, -110.61] && $held($g5) === null, $pt($g5));
$pdo->exec('RENAME TABLE nation_held_points TO nhp_away'); $pdo->exec('CREATE TABLE nation_held_points (entity_id INT PRIMARY KEY)');
$g6 = $mk('Geocoder Rollback', null, null); $boom = false;
try { Geocoder::setPoint($pdo, $g6, 35.76, -110.39, 'site'); } catch (Throwable $y) { $boom = true; }
$t('a hold that fails rolls the Geocoder\'s write back: no raw point stored', $boom && $pt($g6) === [null, null], [$boom, $pt($g6)]);
$pdo->exec('DROP TABLE nation_held_points'); $pdo->exec('RENAME TABLE nhp_away TO nation_held_points');

echo "(6) the pages read only the guarded point\n";
$card = VCard::listingCard($pdo, $s1);
$t('VCard: no geo for a held listing with no public place', is_array($card) && !isset($card['geo']), $card);
$card2 = VCard::listingCard($pdo, $s2);
$t('VCard: a moved listing\'s geo is the public place', is_array($card2) && (isset($card2['geo']) && round($card2['geo'][0], 2) == 35.83), $card2);
$ll = ListingLocation::get($pdo, $s1);
$t('ListingLocation::get (the map card and Edit pin): no point for a held listing', is_array($ll) && ($ll['lat'] === null && $ll['lon'] === null), $ll);
// the read every other page makes (listing/view.php, UniversalSearch, api/search_listings.php, discovery, api/place.php,
// Trips, JourneyPlan, Nexus, Experiences): e.latitude, e.longitude FROM entities e WHERE e.id: the guarded column
foreach (['listing/view.php', 'UniversalSearch (directions)', 'api/search_listings.php', 'discovery', 'api/place.php', 'Trips', 'JourneyPlan', 'Nexus', 'Experiences'] as $page) {
    $q = $pdo->prepare('SELECT e.latitude, e.longitude FROM entities e WHERE e.id IN (?, ?, ?, ?)'); $q->execute([$s1, $g1, $g4, $a]);
    $raw = array_filter($q->fetchAll(PDO::FETCH_NUM), fn ($r) => $r[0] !== null && Nations::at($pdo, (float) $r[0], (float) $r[1]) !== null);
    $t("$page: its entities read gives no raw point on the land for the held listings", !$raw, $raw);
}
$t('nowhere: any machine point on the land outside a public place', (function () use ($pdo, $e) { foreach ($pdo->query("SELECT id, latitude, longitude, status FROM entities WHERE latitude IS NOT NULL AND status <> 'verified'")->fetchAll(PDO::FETCH_ASSOC) as $r) { if (Nations::machinePoint((string) $r['status'], Nations::geocodeSource($pdo, (int) $r['id'])) && Nations::at($pdo, (float) $r['latitude'], (float) $r['longitude']) !== null) { [$la, $lo] = Nations::pin($pdo, (float) $r['latitude'], (float) $r['longitude'], (int) $r['id']); if (($la === null || abs($la - (float) $r['latitude']) > 1e-6) && (int) $r['id'] !== $e) { echo '      left raw: #' . $r['id'] . "\n"; return false; } } } return true; })());   // $e: the staff point above (geocode staff)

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
