<?php
// tools/identity-tests/nations-guard-510-db.php: #510 (sm-nations-guard-2; R33, decisions/0066), after #489.
// (1) AddBusiness::create's ZIP-middle fallback is guarded (Guard 2748 (1)); (2) Nations::at caches decoded rings and reads a
// changed shape afresh (CTO 2689 (3)); (3) CrawlerIngest::upsertEntity guards the point it writes itself (the TrustScore
// geocode-match path, with no caller's guard after); (4) undoHold from the command line needs the Guard's recorded Go (R&Q 2833);
// (5) Geocoder::write names the nation when it held a point (the map card's words, move 2766); (6) the admin's Undo reads
// (heldList, stillShown) and the same refusals from a page (Access::can('data.nations')).
//   php nations-guard-510-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD on a loopback test database)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Nations.php")) { fwrite(STDERR, "usage: php nations-guard-510-db.php <app dir>\n"); exit(2); }
if ((getenv('DB_DATABASE') ?: 'lv_main') !== 'lv_main' || !in_array((string) (getenv('DB_HOST') ?: 'localhost'), ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "a loopback lv_main test database only\n"); exit(2); }
require "$app/lib/Database.php";
require_once "$app/admin/Access.php";
foreach (['Nations', 'ListingIdentity', 'CrawlerIngest', 'SearchIndex', 'TrustScore', 'Geocoder', 'VCard', 'ListingLocation', 'AddBusiness'] as $c) require_once "$app/lib/$c.php";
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


$refused = function (callable $f, string $word): bool { try { $f(); return false; } catch (InvalidArgumentException $x) { return stripos($x->getMessage(), $word) !== false; } };
$src = 'https://www.hopi-nsn.gov/visit';

echo "(0) no DDL inside a transaction (R&Q 3037 block 1)\n";
$pdo->beginTransaction();
$z = $mk('Moenkopi Stand', 35.77, -110.33);
$thrown = ''; try { Nations::guardEntity($pdo, $z, 'api/ingest.php'); } catch (RuntimeException $x) { $thrown = $x->getMessage(); }
$t('inside a transaction with the hold table not made: refused in words, no CREATE (the transaction is still open)', str_contains($thrown, 'not made yet') && $pdo->inTransaction(), $thrown);
$rb = ''; try { $pdo->rollBack(); } catch (Throwable $x) { $rb = $x->getMessage(); }
$t('… the caller\'s rollback works and nothing was committed: no listing, no table', $rb === '' && (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE name = 'Moenkopi Stand'")->fetchColumn() === 0
   && (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'nation_held_points'")->fetchColumn() === 0, $rb);
Nations::holdReady($pdo);   // outside a transaction: made
$t('outside a transaction: the table is made', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'nation_held_points'")->fetchColumn() === 1);
$pdo->beginTransaction();
$z1 = $mk('Moenkopi Stand', 35.77, -110.33);
$e = ''; try { Nations::guardEntity($pdo, $z1, 'api/ingest.php'); $pdo->commit(); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('inside a transaction with the table made: the write and its hold commit together, no throw', $e === '' && $pt($z1) === [null, null] && $heldN($z1) === 1, $e);
$pdo->beginTransaction();
$z2 = $mk('Bacavi Baskets', 35.78, -110.34);
Nations::guardEntity($pdo, $z2, 'api/ingest.php');
$e = ''; try { $pdo->rollBack(); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('… and roll back together: neither the listing nor its hold is left, no throw', $e === '' && (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE name = 'Bacavi Baskets'")->fetchColumn() === 0
   && (int) $pdo->query("SELECT COUNT(*) FROM nation_held_points WHERE source = 'api/ingest.php' AND ABS(lat - 35.78) < 0.00001")->fetchColumn() === 0, $e);

echo "(1) AddBusiness: the ZIP's middle is guarded\n";
$d = ['name' => 'Kykotsmovi Trading Post', 'point' => '', 'town' => 'Kykotsmovi', 'state' => 'AZ', 'address' => '', 'phone' => '', 'website' => '', 'facebook' => '', 'hours' => '', 'offers' => '', 'kind' => 'shops', 'email' => '', 'category_id' => 0, 'also_cat' => []];
$ab = 0; $err = '';
try { $ab = AddBusiness::create($pdo, $d, 'owner'); } catch (Throwable $x) { $err = get_class($x) . ': ' . $x->getMessage(); }
$t('a business added with no map pin, its ZIP\'s middle on the land: no raw point stored', $ab > 0 && $pt($ab) === [null, null], $err ?: $pt($ab));
$h = $ab ? $held($ab) : null;
$t('… the ZIP\'s middle held, source add-business:zip-middle', $h && round((float) $h['lat'], 2) == 35.85 && $h['source'] === 'add-business:zip-middle', $h);
$off = 0; try { $off = AddBusiness::create($pdo, ['name' => 'Winslow Diner', 'town' => 'Winslow'] + $d, 'owner'); } catch (Throwable $x) { $err = $x->getMessage(); }
$t('off the land: the ZIP\'s middle stays, nothing held', $off > 0 && $pt($off) === [34.5, -110.3] && $heldN($off) === 0, $pt($off));
$own = 0; try { $own = AddBusiness::create($pdo, ['name' => 'Mesa View Studio', 'point' => '35.81, -110.52'] + $d, 'owner'); } catch (Throwable $x) { $err = $x->getMessage(); }
$t('a pin the person set on the form isn\'t a ZIP\'s middle: not held by this path', $own > 0 && $heldN($own) === 0, [$pt($own), $err]);

echo "(2) Nations::at caches decoded rings\n";
$c0 = Nations::ringsCached();
$r1 = Nations::at($pdo, 35.8, -110.4); $c1 = Nations::ringsCached();
$r2 = Nations::at($pdo, 35.75, -110.3); $c2 = Nations::ringsCached();
$t('on the land: the area\'s name', $r1 === 'Hopi Reservation' && $r2 === 'Hopi Reservation');
$t('… its rings decoded once, then read from the cache', $c1 >= 1 && $c2 === $c1, [$c0, $c1, $c2]);
$t('off the land (outside every box): null', Nations::at($pdo, 34.5, -110.3) === null);
$pdo->prepare('UPDATE nation_shapes SET rings = ? WHERE name = ?')->execute([json_encode([[[-110.6, 35.7], [-110.4, 35.7], [-110.4, 36.0], [-110.6, 36.0], [-110.6, 35.7]]]), 'Hopi Reservation']);
$t('a changed shape is read afresh (a new hash): the point now off its rings', Nations::at($pdo, 35.75, -110.3) === null && Nations::at($pdo, 35.8, -110.5) === 'Hopi Reservation' && Nations::ringsCached() === $c2 + 1);
$pdo->prepare('UPDATE nation_shapes SET rings = ? WHERE name = ?')->execute([json_encode([[[-110.6, 35.7], [-110.2, 35.7], [-110.2, 36.0], [-110.6, 36.0], [-110.6, 35.7]]]), 'Hopi Reservation']);
$t('… and back: the first shape\'s rings still cached', Nations::at($pdo, 35.75, -110.3) === 'Hopi Reservation' && Nations::ringsCached() === $c2 + 1);
$t('the walk\'s answers are the same with the cache (a thousand reads, one decode each shape)', (function () { $n = 0; for ($i = 0; $i < 1000; $i++) if (Nations::at(Database::connection(), 35.71 + $i * 0.00028, -110.3) === 'Hopi Reservation') $n++; return $n === 1000; })() && Nations::ringsCached() === $c2 + 1);

echo "(3) CrawlerIngest::upsertEntity guards the point it writes\n";
$ci = CrawlerIngest::upsertEntity($pdo, ['name' => 'Polacca Silver', 'address' => '1 Main St', 'zip' => '86039']);   // no point: its ZIP's middle (TrustScore's geocode-match bonus)
$cid = (int) $ci['entity_id'];
$t('created with its ZIP\'s middle on the land, no caller guard after: no raw point stored', $ci['action'] === 'created' && $pt($cid) === [null, null], $pt($cid));
$t('… held, source crawler:upsertEntity', ($h = $held($cid)) && $h['source'] === 'crawler:upsertEntity' && round((float) $h['lat'], 2) == 35.85, $h);
$ts = $pdo->prepare('SELECT trust_score FROM entities WHERE id = ?'); $ts->execute([$cid]);
$t('… the geocode-match bonus is still given (TrustScore unchanged)', abs((float) $ts->fetchColumn() - (TrustScore::ENTITY_AI_CRAWLER_BASELINE + TrustScore::ENTITY_GEOCODE_MATCH_BONUS)) < 0.001);
$cj = CrawlerIngest::upsertEntity($pdo, ['name' => 'Hotevilla Pottery', 'address' => '2 Main St', 'zip' => '86039', 'latitude' => 35.9, 'longitude' => -110.3]);
$t('the find\'s own point on the land: held the same', $pt((int) $cj['entity_id']) === [null, null] && $heldN((int) $cj['entity_id']) === 1);
$ck = CrawlerIngest::upsertEntity($pdo, ['name' => 'Winslow Motor Inn', 'address' => '3 Main St', 'zip' => '86047']);
$t('off the land: written as found, nothing held', $pt((int) $ck['entity_id']) === [34.5, -110.3] && $heldN((int) $ck['entity_id']) === 0);
$cu = CrawlerIngest::upsertEntity($pdo, ['name' => 'Winslow Motor Inn', 'address' => '3 Main St', 'zip' => '86047', 'latitude' => 35.95, 'longitude' => -110.25]);   // a re-crawl moves it onto the land
$t('a re-crawl\'s update that writes a point on the land: held', $cu['action'] === 'updated' && $pt((int) $cu['entity_id']) === [null, null] && $heldN((int) $cu['entity_id']) === 1, [$cu['action'], $pt((int) $cu['entity_id'])]);
$pdo->beginTransaction();
$ct = CrawlerIngest::upsertEntity($pdo, ['name' => 'Shungopavi Arts', 'address' => '4 Main St', 'zip' => '86039']);
$g2 = Nations::guardEntity($pdo, (int) $ct['entity_id'], 'api/ingest.php');   // api/ingest.php's own guard after: safe twice
$pdo->commit();
$t('in the caller\'s transaction, with its guard after: held once, the second guard changes nothing', $g2 === null && $heldN((int) $ct['entity_id']) === 1 && $pt((int) $ct['entity_id']) === [null, null]);

echo "(4) undoHold from the command line needs the Guard's recorded Go\n";
$hid = (int) $held($cid)['id'];
Nations::$webTest = null;
$t('refused without the Guard\'s recorded Go (a role string alone isn\'t checked here)', $refused(fn () => Nations::undoHold($pdo, $hid, 'a session', 'privacy-guard', '510', 'off-land', 'Ed Itor', $src), 'recorded Go') && $pt($cid) === [null, null]);
$t('… nor with a Go that isn\'t a move number', $refused(fn () => Nations::undoHold($pdo, $hid, 'a session', 'privacy-guard', '510', 'off-land', 'Ed Itor', $src, 'the Guard said so'), 'recorded Go'));
$t('… an unknown role is still refused first', $refused(fn () => Nations::undoHold($pdo, $hid, 'a session', 'cto', '510', 'off-land', 'Ed Itor', $src, 'move 2822'), 'Privacy & 0066 Guard'));
$line = Nations::undoHold($pdo, $hid, 'a session', 'privacy-guard', '#510', 'off-land', 'Ed Itor', $src, 'move 2822');
$u = $pdo->prepare('SELECT undone_by, undo_ticket, confirmed_by FROM nation_held_points WHERE id = ?'); $u->execute([$hid]); $u = $u->fetch(PDO::FETCH_ASSOC);
$t('with the Go: undone, the Go kept on the row with who ran it', $pt($cid) === [35.85, -110.45] && $u['undone_by'] === 'a session (Guard Go move 2822)' && $u['undo_ticket'] === '510', [$pt($cid), $u]);
$t('… and the line says what happened', str_contains($line, 'ticket #510') && str_contains($line, 'Ed Itor'));

echo "(5) Geocoder::write names the nation when it holds a point\n";
$w = new ReflectionMethod('Geocoder', 'write'); $w->setAccessible(true);
$pdo->exec("INSERT INTO search_index (kind, item_id, label, lat, lon, private_location, indexed_at) VALUES ('outdoors', 'g0000000510', 'Kykotsmovi Village Center', 35.8700, -110.4200, 0, NOW())");
$e1 = $mk('Oraibi Crafts', 34.5, -110.3, 'unclaimed', '86039');
$s1 = $w->invoke(null, $pdo, $e1, 35.8720, -110.4230, 'census');
$t('held and moved onto a public place: [lat, lon, the nation]', is_array($s1) && round((float) $s1[0], 2) == 35.87 && ($s1[2] ?? '') === 'The Hopi Tribe', $s1);
$e2 = $mk('Keams Canyon Cafe', 34.5, -110.3, 'unclaimed', '86039');
$s2 = $w->invoke(null, $pdo, $e2, 35.75, -110.35, 'census');
$t('held with no public place near: no point, the nation named', $s2[0] === null && ($s2[2] ?? '') === 'The Hopi Tribe', $s2);
$e3 = $mk('Winslow Books', null, null, 'unclaimed', '86047');
$s3 = $w->invoke(null, $pdo, $e3, 34.51, -110.31, 'census');
$t('off the land: the point, no nation', count($s3) === 2 && round((float) $s3[0], 2) == 34.51, $s3);

echo "(6) the admin's Undo: heldList, stillShown and a page's refusals\n";
$hl = Nations::heldList($pdo, 100);
$t('heldList: the held rows, newest first, with each listing\'s name', count($hl['rows']) >= 5 && (int) $hl['rows'][0]['id'] > (int) $hl['rows'][1]['id'] && array_filter($hl['rows'], fn ($r) => $r['name'] === 'Polacca Silver'));
$t('… found by the nation, the listing\'s name or its number', count(Nations::heldList($pdo, 100, 'Polacca')['rows']) === 1 && count(Nations::heldList($pdo, 100, (string) $cid)['rows']) >= 1);
$row = array_values(array_filter($hl['rows'], fn ($r) => (int) $r['entity_id'] === $e1))[0];
$t('stillShown: true while the listing shows the guard\'s point', Nations::stillShown($row));
$pdo->prepare('UPDATE entities SET latitude = 35.0, longitude = -110.0 WHERE id = ?')->execute([$e1]);
$row = array_values(array_filter(Nations::heldList($pdo, 100)['rows'], fn ($r) => (int) $r['entity_id'] === $e1))[0];
$t('… false once the point changed (the button is greyed with why)', !Nations::stillShown($row));
Nations::$webTest = true; Access::actAs(null);
[$okW, $whyW] = Nations::undoAllowed('editor');
$t('from a page, nobody signed in with data.nations: greyed with the reason', !$okW && stripos($whyW, 'data.nations') !== false, $whyW);
$h2 = (int) $held($e2)['id'];
$t('… and undoHold refuses there too, with the same reason', $refused(fn () => Nations::undoHold($pdo, $h2, 'x', 'editor', '510', 'off-land', 'Ed Itor', $src), 'data.nations'));
Nations::$webTest = null;
$pdo->exec('RENAME TABLE nation_held_points TO nhp_away');
$t('heldList with no hold table yet: an empty list, no error', Nations::heldList($pdo)['rows'] === [] && Nations::heldList($pdo)['walk_open'] === 0);
$pdo->exec('RENAME TABLE nhp_away TO nation_held_points');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
