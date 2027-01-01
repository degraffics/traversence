<?php
// tools/identity-tests/variants-db.php: #339 r2, resolve() reads a public place for the containment rule (Guard moves 1270, 1273):
// either listing's kind, the find's point and the twin's stored point inside a nation's shape; a read that can't answer holds.
// Guard move 1278: nation_shapes with no rows is not loaded (held), and with no point anywhere containment is held.
// Guard move 1287: held means 'maybe' (never 'same' or 'covered'), so the import paths and fold() inherit it.
// Release & QA move 1306, CTO: the ingest's step names the hidden listing; Keep apart shows it (any other twin queued, never
// merged); Merge onto it shows it; a lead keeps it hidden and the call reopens the step; one pair is one step whoever raises it;
// a step that can't be raised (engine_steps not ready, or its write fails) leaves the listing shown, as live, with a ticket.
// #339 r3: the recheck merges exact twins by code, never a held pair; Undo shows a crawler-hidden drop; the town share caps.
// Guard move 1345, Release & QA 1351: twins with exactly the same name are never merged by code (the recheck or a machine's
// un-hide) on a nation's land, at a public place or with no point: queued once; off the land with a point they still merge.
// Release & QA 1349: a pair sent to the recheck that the run read and didn't find again has its 'recheck' cleared.
// #339 r3b, sm-merge-closes-step (move 1357): a merge by code answers the pair's open identity step. sm-927-merge-audit (move
// 1361): Release #927's machine merges (beforeShow) of a held pair are undone once, the pair queued for a person, the drop left
// hidden, a business off the land with a point left merged; safe twice; it waits while the boundaries aren't loaded.
// #339 r3 part 2b: the recheck on events (an edit's or a batch's write, a pair sent), the day's town share across events,
// a person's edit never merged by code; CTO 1405 (a) a step that can't be written is kept and raised next, (b) a person's
// merge in the window stands, (c) the job's run ledger is its own line.
// sm-zip-centre-point (move 1303): a point that is only its ZIP's middle (what the ingest stores without one) is no point to
// the check: it never clears containment, never makes two listings near, and equal-name twins on it are queued, not merged;
// one on a nation's land still holds the pair (Guard move 2390). #489 (Guard move 2612): one party at its ZIP's middle holds the
// pair, whatever point its twin has (the middle can stand where a point on a nation's land was).
// CTO move 1460: an event (a person's request) never runs the daily job's offers or unique key, and stops at its seconds
// (recheckNow's budget): what's past it goes first in the next run's line.
//   php variants-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD): it lays its own bench first
//   (tools/release-b-tests/schema.sql, then handoffs/339-r2/bench.sql's identity columns and tables, README), a fresh one each run
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $mode = $argv[2] ?? '';
if (!is_file("$app/lib/ListingIdentity.php")) { fwrite(STDERR, "usage: php variants-db.php <app dir>\n"); exit(2); }
require "$app/lib/Database.php"; require "$app/lib/ListingIdentity.php"; require "$app/lib/crawler/AutoImport.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// a fresh bench each run (sm-zip-centre-point): the named test runs on whatever test database the check has (loopback only,
// tools/page-audit/testdb.py), so the main process lays its own schema (release-b's, then #339 r2's identity columns) over lv_main;
// the modes below run in their own process on the main one's bench. Only the bench's own database name is ever reset.
if ($mode === '' && (getenv('DB_DATABASE') ?: 'lv_main') === 'lv_main' && in_array((string) (getenv('DB_HOST') ?: 'localhost'), ['127.0.0.1', 'localhost', '::1'], true)) {
    foreach ([dirname(__DIR__) . '/release-b-tests/schema.sql', dirname(__DIR__, 2) . '/handoffs/339-r2/bench.sql'] as $sql) {
        if (!is_file($sql)) { fwrite(STDERR, "the bench's $sql is missing\n"); exit(2); }
        $pdo->exec((string) file_get_contents($sql));
    }
    $pdo->exec('USE lv_main');
}
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
// held (Guard 1287, Release & QA 1291): the pair is found, its hit marked held, never exact (never merged by itself); its kind
// is live's, so an import still attaches to the listing ($attach: same or covered, as CrawlerIngest, IntakeStager::approve,
// NpiBulk and OpenLoads read it) and no duplicate is made
$held = fn (array $r, int $id) => $r['id'] === $id && !empty($r['hits'][0]['held']) && !$r['exact'];
$attach = fn (array $r) => in_array($r['kind'], ['same', 'covered'], true);
$pdo->exec('CREATE TABLE IF NOT EXISTS categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec("INSERT IGNORE INTO categories VALUES (901, 'Government & Public Services', NULL), (902, 'Courts', 901), (903, 'Food', NULL)");
// sm-zip-centre-point (move 1303): live has zip_coordinates (the identity check reads a ZIP's middle from it); empty here, so no point is one
$pdo->exec('CREATE TABLE IF NOT EXISTS zip_coordinates (id INT AUTO_INCREMENT PRIMARY KEY, zip VARCHAR(5), latitude DOUBLE, longitude DOUBLE, city VARCHAR(80), state VARCHAR(2), county VARCHAR(80), population INT NULL)');
$mk = function (string $n, int $cat, string $ph, string $ad, ?float $lat = null, ?float $lng = null) use ($pdo): int {
    $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, latitude, longitude) VALUES (?, '85936', 'unclaimed', 'ai_crawler', ?, ?, ?)")->execute([$n, $cat, $lat, $lng]);
    $id = (int) $pdo->lastInsertId();
    foreach (['phone' => $ph, 'address' => $ad] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')->execute([$id, $k, json_encode($v)]);
    ListingIdentity::writeKeys($pdo, $id);
    return $id;
};
$steps = "CREATE TABLE IF NOT EXISTS engine_steps (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40), ref VARCHAR(120), title VARCHAR(500), data LONGTEXT, value INT, status VARCHAR(20), answer VARCHAR(500) NULL, done_by INT NULL, assigned_to INT NULL, opened_at DATETIME, updated_at DATETIME, done_at DATETIME NULL, UNIQUE KEY (kind, ref))";
$ingestTables = function () use ($pdo): void {
    $pdo->exec('CREATE TABLE IF NOT EXISTS zip_coordinates (id INT AUTO_INCREMENT PRIMARY KEY, zip VARCHAR(5), latitude DOUBLE, longitude DOUBLE, city VARCHAR(80), state VARCHAR(2), county VARCHAR(80), population INT NULL)');   // empty: no ZIP point
    $pdo->exec("CREATE TABLE IF NOT EXISTS micro_clusters (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120), slug VARCHAR(120), primary_zip VARCHAR(5), associated_zips JSON NULL, geo_hub_id INT NULL, state VARCHAR(2), county VARCHAR(80), latitude DOUBLE NULL, longitude DOUBLE NULL)");   // empty: no town
};
$shown = fn (int $id): bool => (string) $pdo->query('SELECT is_suppressed FROM entities WHERE id = ' . $id)->fetchColumn() === '0';
$ticket = function (string $key) use ($pdo): bool { try { $st = $pdo->prepare('SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE ?'); $st->execute(['%' . $key . '%']); return (int) $st->fetchColumn() > 0; } catch (Throwable) { return false; } };
// a nation's shape (a square around Second Mesa), as the monthly landmarks load sends it
$pdo->exec('CREATE TABLE IF NOT EXISTS nations (id INT PRIMARY KEY)'); $pdo->exec('CREATE TABLE IF NOT EXISTS nation_decision_log (id INT PRIMARY KEY)');
$pdo->exec('CREATE TABLE IF NOT EXISTS nation_shapes (name VARCHAR(120), rings LONGTEXT, min_lat DOUBLE, max_lat DOUBLE, min_lon DOUBLE, max_lon DOUBLE)');
$pdo->exec('DELETE FROM nation_shapes');
$pdo->prepare('INSERT INTO nation_shapes VALUES (?, ?, 35.7, 36.0, -110.6, -110.2)')->execute(['Hopi Reservation', json_encode([[[-110.6, 35.7], [-110.2, 35.7], [-110.2, 36.0], [-110.6, 36.0], [-110.6, 35.7]]])]);
if ($mode === 'noshapes') {   // the boundaries not loaded: a containment match can't be told safe, so it is held
    $pdo->exec('DROP TABLE nation_shapes');
    $h = $mk('Kykotsmovi Village Store Annex', 903, '928-734-0951', '1 Main St', 34.20, -110.00);
    $r = ListingIdentity::resolve($pdo, ['name' => 'Kykotsmovi Village Store', 'zip' => '85936', 'phone' => '928-734-0951', 'address' => '1 Main St']);
    $t('the nations\' boundaries unreadable: one name inside the other is held, not exact', $held($r, $h), $r);
    // Release & QA 1351 (b): equal-name twins can't be cleared either; the backlog's failures are one ticket, not one per pair
    $pdo->exec($steps); $p = [];
    foreach (['Kykotsmovi Feed', 'Kykotsmovi Hardware'] as $i => $n) { $x = $mk($n, 903, '928-734-096' . $i, (20 + $i) . ' Main St', 34.20, -110.00); $y = $mk($n, 903, '928-734-096' . $i, (20 + $i) . ' Main St', 34.20, -110.00); $p[] = $x; $p[] = $y; }
    $o = ListingIdentity::recheckTick($pdo, $p, true);
    $nt = 0; try { $nt = (int) $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE intake_key LIKE '%identity-public-place%'")->fetchColumn(); } catch (Throwable) {}
    $t('the boundaries unreadable: equal-name twins not merged, both pairs queued, one ticket for the run', $o['merged'] === 0 && $o['queued'] === 2 && count(array_filter($p, $shown)) === 4 && $nt === 1, [$o, $nt]);
    // sm-927-merge-audit: with the boundaries not loaded the check reads nothing (publicPlace would hold every pair) and waits
    if (method_exists('ListingIdentity', 'audit927')) {
    $x = $mk('Kykotsmovi Coffee', 903, '928-734-0970', '30 Main St', 35.84, -110.5); $y = $mk('Kykotsmovi Coffee', 903, '928-734-0970', '30 Main St', 35.84, -110.5);
    $pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $y);
    $m = ListingIdentity::merge($pdo, $x, $y, 'Shown again as a twin of #' . $x . ' (test)', 0); $pdo->exec("UPDATE identity_merges SET at = '2026-12-31 17:40:00' WHERE id = $m");
    $pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
    $a = ListingIdentity::audit927($pdo);
    $t('the #927 check with the boundaries not loaded: nothing undone, not done, it waits for the next job', $a !== null && !$a['done'] && $a['undone'] === 0 && $a['read'] === 0 && str_starts_with($a['why'], 'Waiting') && (int) $pdo->query("SELECT COUNT(*) FROM identity_merges WHERE id = $m AND undone_at IS NULL")->fetchColumn() === 1, $a);
    } else $t('the #927 check (ListingIdentity::audit927) is there', false);
    echo "  (noshapes) $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
}
if ($mode === 'nosteps' || $mode === 'raisefail') {   // no step can be raised: the held pair's new listing is shown, as live, and a ticket opens
    if ($mode === 'raisefail') $pdo->exec('CREATE TABLE engine_steps (id INT AUTO_INCREMENT PRIMARY KEY)');   // there (ready), but its write fails
    $ingestTables(); require_once "$app/lib/CrawlerIngest.php";
    $kw = $mk('Kayenta Welding & Fabrication', 903, '928-697-0950', '30 Hwy 160');
    $res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kayenta Welding', 'address' => '30 Hwy 160', 'city' => 'Kayenta', 'state' => 'AZ', 'zip' => '85936', 'phone' => '928-697-0950'], true);
    $new = (int) $res['entity_id'];
    $t("($mode) a held pair with no step: the new listing is shown (not hidden with nobody asked), action created", $new !== $kw && $shown($new) && $res['action'] === 'created', $res);
    $t("($mode) and the failure is a ticket", $ticket('identity-held-no-step'));
    echo "  ($mode) $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
}
if ($mode === 'zipcentre' || $mode === 'nozip') {   // sm-zip-centre-point (move 1303): a stored point that is only its ZIP's middle is no point
    // ZIP 86047's middle, off every nation's land (the Hopi square is 35.7-36.0); its own process, so the check reads it fresh
    $z = function (string $n, string $ph, string $ad, ?float $lat, ?float $lng) use ($pdo): int {
        $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, latitude, longitude) VALUES (?, '86047', 'unclaimed', 'ai_crawler', 903, ?, ?)")->execute([$n, $lat, $lng]);
        $id = (int) $pdo->lastInsertId();
        foreach (['phone' => $ph, 'address' => $ad] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')->execute([$id, $k, json_encode($v)]);
        ListingIdentity::writeKeys($pdo, $id);
        return $id;
    };
    if ($mode === 'nozip') {   // zip_coordinates can't be read: containment can't be cleared on a point, so it is held, with one ticket
        $pdo->exec('DROP TABLE zip_coordinates');
        $tw = $z('Holbrook Saddle Shop', '928-289-0980', '5 Main St', 34.50, -110.30);
        $r = ListingIdentity::resolve($pdo, ['name' => 'Holbrook Saddle', 'zip' => '86047', 'phone' => '928-289-0980', 'address' => '5 Main St']);
        $t('(nozip) zip_coordinates unreadable: one name inside the other is held, not exact, and the failure is a ticket', $held($r, $tw) && $ticket('identity-public-place'), $r);
        echo "  (nozip) $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
    }
    $pdo->exec("INSERT INTO zip_coordinates (zip, latitude, longitude, city, state) VALUES ('86047', 34.5000000, -110.3000000, 'Winslow', 'AZ')");
    $tw = $z('Winslow Feed Store', '928-289-0990', '7 Main St', 34.50, -110.30);   // what CrawlerIngest::fallbackCoordinates stores
    $l = ListingIdentity::load($pdo, [$tw])[$tw];
    $t('load(): a point that is only its ZIP\'s middle reads as no point, marked approx', $l['lat'] === null && $l['lng'] === null && !empty($l['approx']), $l);
    $r = ListingIdentity::resolve($pdo, ['name' => 'Winslow Feed', 'zip' => '86047', 'phone' => '928-289-0990', 'address' => '7 Main St']);
    $t('a twin at its ZIP\'s middle (off every land) doesn\'t clear containment: held, not exact', $held($r, $tw), $r);
    $t('… found as the same name written another way, so \'maybe\' to the identity queue (Guard 1287), never a second visible listing', $r['kind'] === 'maybe', $r);
    $r = ListingIdentity::resolve($pdo, ['name' => 'Winslow Feed', 'zip' => '86047', 'phone' => '928-289-0990', 'address' => '7 Main St', 'lat' => 34.50, 'lng' => -110.30]);
    $t('a find whose own point is its ZIP\'s middle doesn\'t clear it either: held', $held($r, $tw), $r);
    $tw2 = $z('Winslow Hardware Supply', '928-289-0991', '9 Main St', 34.5012, -110.3015);   // a point of its own, about 150 m from the middle
    $r = ListingIdentity::resolve($pdo, ['name' => 'Winslow Hardware', 'zip' => '86047', 'phone' => '928-289-0991', 'address' => '9 Main St']);
    $t('a twin with a point of its own off every land still clears: exact (as live)', $r['id'] === $tw2 && $r['exact'], $r);
    // relate()'s near: the same name written another way, one phone, other street addresses, both at the ZIP's middle
    $a1 = $z("Joe's Tire", '928-289-0992', '10 Main St', 34.50, -110.30);
    $a2 = $z('Joes Tire', '928-289-0992', '400 Elm Ave', 34.50, -110.30);
    $L = ListingIdentity::load($pdo, [$a1, $a2]);
    $c = ListingIdentity::cand(['name' => $L[$a1]['name'], 'address' => $L[$a1]['address'], 'zip' => $L[$a1]['zip'], 'phone' => $L[$a1]['phone'], 'lat' => $L[$a1]['lat'], 'lng' => $L[$a1]['lng']]);
    $rel = ListingIdentity::relate($c, $L[$a2]);
    $t('two listings at their ZIP\'s middle aren\'t near: no squash (other street addresses), not exact', empty($rel['squash']) && !ListingIdentity::exact($rel), $rel);
    $pdo->exec("UPDATE entities SET latitude = 34.5101, longitude = -110.3101 WHERE id IN ($a1, $a2)");   // a real point, the same spot
    $L = ListingIdentity::load($pdo, [$a1, $a2]);
    $c = ListingIdentity::cand(['name' => $L[$a1]['name'], 'address' => $L[$a1]['address'], 'zip' => $L[$a1]['zip'], 'phone' => $L[$a1]['phone'], 'lat' => $L[$a1]['lat'], 'lng' => $L[$a1]['lng']]);
    $rel = ListingIdentity::relate($c, $L[$a2]);
    $t('… with a point of their own within branch_m they are near: squashed, same (as live)', !empty($rel['squash']) && $rel['kind'] === 'same', $rel);
    // the recheck: equal-name twins both at the ZIP's middle are never merged by code (no point clears them): queued
    $pdo->exec($steps);
    $x = $z('Winslow Coffee', '928-289-0993', '30 Main St', 34.50, -110.30); $y = $z('Winslow Coffee', '928-289-0993', '30 Main St', 34.50, -110.30);
    $o = ListingIdentity::recheckTick($pdo, [$x, $y], true);
    $t('the recheck: equal-name twins at their ZIP\'s middle are not merged by code, queued, both shown', $o['merged'] === 0 && $o['queued'] === 1 && $shown($x) && $shown($y), $o);
    // Guard move 2390: a ZIP's middle on a nation's land still holds: every point is read against the shapes first, and only
    // then are ZIP middles set aside when asking whether a point of its own clears the pair
    $pdo->exec("INSERT INTO zip_coordinates (zip, latitude, longitude, city, state) VALUES ('86039', 35.8500000, -110.4500000, 'Kykotsmovi Village', 'AZ')");   // inside the Hopi square
    $zz = function (string $n, string $ph, string $ad, ?float $lat, ?float $lng) use ($pdo): int {
        $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, latitude, longitude) VALUES (?, '86039', 'unclaimed', 'ai_crawler', 903, ?, ?)")->execute([$n, $lat, $lng]);
        $id = (int) $pdo->lastInsertId();
        foreach (['phone' => $ph, 'address' => $ad] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')->execute([$id, $k, json_encode($v)]);
        ListingIdentity::writeKeys($pdo, $id);
        return $id;
    };
    $on = $zz('Kykotsmovi Trading', '928-734-0994', '40 Main St', 35.85, -110.45);    // the ZIP's middle, on the land
    $off = $zz('Kykotsmovi Trading', '928-734-0994', '40 Main St', 35.60, -110.45);   // a point of its own, off every land
    $t('Guard 2390: a ZIP\'s middle on a nation\'s land holds the pair though its twin has a point of its own off the land', ListingIdentity::publicPlace($pdo, [$on, $off]));
    $o = ListingIdentity::recheckTick($pdo, [$on, $off], true);
    $t('… and the recheck doesn\'t merge those equal-name twins by code: queued, both shown', $o['merged'] === 0 && $o['queued'] === 1 && $shown($on) && $shown($off), $o);
    // #489 (Guard move 2612): a ZIP's middle can stand where a point on a nation's land was, so it never lets the pair clear on its twin's point
    $t('#489: a ZIP\'s middle off the land beside a point of its own off the land: held (never cleared on its twin\'s point)', ListingIdentity::publicPlace($pdo, [$tw, $tw2]));
    $t('a ZIP\'s middle off the land alone: no point of its own, held', ListingIdentity::publicPlace($pdo, [$tw]));
    echo "  (zipcentre) $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
}
if ($mode === 'emptyshapes') {   // Guard 1278 (1): the tables there but nation_shapes empty answers "off every land": not loaded, held
    $pdo->exec('DELETE FROM nation_shapes');
    $h = $mk('Second Mesa Trading Post Annex', 903, '928-734-0952', '2 Main St', 35.80, -110.40);
    $r = ListingIdentity::resolve($pdo, ['name' => 'Second Mesa Trading Post', 'zip' => '85936', 'phone' => '928-734-0952', 'address' => '2 Main St', 'lat' => 35.80, 'lng' => -110.40]);
    $t('nation_shapes present but empty: one name inside the other (points inside the real shape) is held, not exact', $held($r, $h), $r);
    $h = $mk('Show Low Hardware Supply', 903, '928-537-0953', '4 Main St', 34.25, -110.03);
    $r = ListingIdentity::resolve($pdo, ['name' => 'Show Low Hardware', 'zip' => '85936', 'phone' => '928-537-0953', 'address' => '4 Main St']);
    $t('nation_shapes empty: even a point off every land can\'t be cleared, held', $held($r, $h), $r);
    echo "  (emptyshapes) $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
}
$a = $mk('Apache County Justice of the Peace', 902, '928-337-0906', '70 W 3rd S');
$r = ListingIdentity::resolve($pdo, ['name' => 'Apache Justice of the Peace', 'zip' => '85936', 'phone' => '928-337-0906', 'address' => '70 W 3rd S']);
$t('a public place (Claims::kind public), one name inside the other: held, not exact (to the identity queue)', $held($r, $a), $r);
$b = $mk('Acdc Design & Fabrication', 903, '928-537-0905', '1500 W Mcneil St');
$r = ListingIdentity::resolve($pdo, ['name' => 'Acdc Design', 'zip' => '85936', 'phone' => '928-537-0905', 'address' => '1500 W Mcneil St']);
$t('Guard 1278 (2): businesses, one name inside the other, same phone and address, no point on either or the find: held (not exact)', $held($r, $b), $r);
$b2 = $mk('Kayenta Auto Parts & Service', 903, '928-697-0906', '12 Hwy 163');   // on a nation's land in life, no point anywhere: no address check can clear it
$r = ListingIdentity::resolve($pdo, ['name' => 'Kayenta Auto Parts', 'zip' => '85936', 'phone' => '928-697-0906', 'address' => '12 Hwy 163']);
$t('Guard 1278 (2): no point anywhere, a business on a nation\'s land by its address only: held, not exact', $held($r, $b2), $r);
$r = ListingIdentity::resolve($pdo, ['name' => 'Acdc Design', 'zip' => '85936', 'phone' => '928-537-0905', 'address' => '1500 W Mcneil St', 'lat' => 34.25, 'lng' => -110.03]);
$t('the same business pair, the find with a point off every nation\'s land: exact', $r['id'] === $b && $r['exact'], $r);
// Guard 1273 (1): a business-kind twin inside a nation's shape, the find with no point of its own
foreach ([['Hopi Cultural Center', 'Hopi Cultural Center Restaurant'], ['Navajo Arts and Crafts Enterprise', 'Navajo Arts and Crafts Enterprise Gallery'], ['Hopi Health Care Center', 'Hopi Health Care Center Pharmacy']] as $i => [$x, $y]) {
    $tw = $mk($y, 903, '928-734-09' . (60 + $i), (5 + $i) . ' Hwy 264', 35.80, -110.40);
    $r = ListingIdentity::resolve($pdo, ['name' => $x, 'zip' => '85936', 'phone' => '928-734-09' . (60 + $i), 'address' => (5 + $i) . ' Hwy 264']);
    $t("'$x' (no point) / '$y' (a business inside a nation's shape): held, not exact", $held($r, $tw), $r);
}
$tw = $mk('Show Low Feed Store', 903, '928-537-0970', '7 Main St', 34.25, -110.03);
$r = ListingIdentity::resolve($pdo, ['name' => 'Show Low Feed', 'zip' => '85936', 'phone' => '928-537-0970', 'address' => '7 Main St']);
$t('the same shape off a nation\'s land (a business, a point outside every shape): exact', $r['id'] === $tw && $r['exact'], $r);
$own = $mk('Hopi Silver Arts', 903, '928-734-0980', '9 Hwy 264');   // the listing checked again (beforeShow) has no point; its twin does
$tw = $mk('Hopi Silver Arts Gallery', 903, '928-734-0980', '9 Hwy 264', 35.85, -110.45);
$r = ListingIdentity::resolve($pdo, ['name' => 'Hopi Silver Arts', 'zip' => '85936', 'phone' => '928-734-0980', 'address' => '9 Hwy 264'], ['self' => $own]);
$t('beforeShow\'s shape: a listing with no point beside a twin on a nation\'s land: held, not exact', $held($r, $tw), $r);
// Guard 1287 / Release & QA 1291: Kayenta Health Center / its Dental Clinic and Twin Arrows Navajo Casino / its Resort, on a
// nation's land with points, through the import paths' check (resolve()): held, never exact (never merged by itself); live
// already attaches them (covered, same), kept so (no duplicate): that live matching on a nation's land is move 1289's
foreach ([['Kayenta Health Center', 'Kayenta Health Center Dental Clinic', '928-697-4000', '1 Hwy 163'], ['Twin Arrows Navajo Casino', 'Twin Arrows Navajo Casino Resort', '928-856-7200', '22181 Resort Blvd']] as [$x, $y, $ph, $ad]) {
    $tw = $mk($y, 903, $ph, $ad, 35.80, -110.40);
    $find = ['name' => $x, 'zip' => '85936', 'phone' => $ph, 'address' => $ad, 'lat' => 35.80, 'lng' => -110.40];
    $r = ListingIdentity::resolve($pdo, $find);
    $t("'$x' / '$y' through resolve() (the import paths): held, not exact, attached as live (" . $r['kind'] . ')', $held($r, $tw) && $attach($r), $r);
}
// Release & QA 1291: containment live already matches stays matched (no import inserts a duplicate), never exact unless cleared
$sm = $mk('Smith Dental', 903, '928-537-0200', '4 Main St');
$r = ListingIdentity::resolve($pdo, ['name' => 'Smith', 'zip' => '85936', 'phone' => '928-537-0200', 'address' => '4 Main St']);
$t("'Smith' / 'Smith Dental', no point: covered as live (an import attaches, no duplicate), held, not exact", $r['kind'] === 'covered' && $held($r, $sm), $r);
$hc = $mk('Hopi Cultural Center Restaurant', 903, '928-734-0999', '50 Hwy 264', 35.80, -110.40);
$r = ListingIdentity::resolve($pdo, ['name' => 'Hopi Cultural Center', 'zip' => '85936', 'phone' => '928-734-0999', 'address' => '50 Hwy 264', 'lat' => 35.80, 'lng' => -110.40]);
$t("'Hopi Cultural Center' / '…Restaurant' on a nation's land: same as live (attached, no duplicate), not exact", $r['kind'] === 'same' && $held($r, $hc), $r);
foreach ([['Smith', '928-537-0200', '4 Main St', null], ['Hopi Cultural Center', '928-734-0999', '50 Hwy 264', 35.80]] as [$x, $ph, $ad, $la]) {
    $f = ['name' => $x, 'zip' => '85936', 'phone' => $ph, 'address' => $ad, 'lat' => $la, 'lng' => $la ? -110.40 : null];
    $kept = array_values(array_filter(ListingIdentity::fold([$f]), fn ($c) => !$attach(ListingIdentity::resolve($pdo, $c))));
    $t("'$x' through NpiBulk's fold() and drop: listed already, not staged as new (no duplicate)", count($kept) === 0, $kept);
}
// CTO move 1293: the ingest API (CrawlerIngest::upsertEntity with the check) never makes a visible duplicate of a held pair:
// the new listing is hidden and the pair is a step of the identity queue
$pdo->exec($steps); $ingestTables();
require_once "$app/lib/CrawlerIngest.php";
$kw = $mk('Kayenta Welding & Fabrication', 903, '928-697-0950', '30 Hwy 160');
$pre = ListingIdentity::resolve($pdo, ['name' => 'Kayenta Welding', 'zip' => '85936', 'phone' => '928-697-0950', 'address' => '30 Hwy 160']);
$t('the ingest case: held and only r2 matches it (maybe)', $pre['kind'] === 'maybe' && $held($pre, $kw), $pre);
$before = (int) $pdo->query('SELECT COUNT(*) FROM entities WHERE is_suppressed = 0')->fetchColumn();
$res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kayenta Welding', 'address' => '30 Hwy 160', 'city' => 'Kayenta', 'state' => 'AZ', 'zip' => '85936', 'phone' => '928-697-0950'], true);
$new = (int) $res['entity_id'];
$hidden = (int) $pdo->query('SELECT is_suppressed FROM entities WHERE id = ' . $new)->fetchColumn();
$step = (int) $pdo->query("SELECT COUNT(*) FROM engine_steps WHERE kind = 'identity' AND status = 'open' AND ref = 'pair:" . min($kw, $new) . ':' . max($kw, $new) . "'")->fetchColumn();
$t('CrawlerIngest on a held pair: made hidden (no visible duplicate), its pair in the identity queue, action held', $res['action'] === 'held' && $new !== $kw && $hidden === 1 && $step === 1 && (int) $pdo->query('SELECT COUNT(*) FROM entities WHERE is_suppressed = 0')->fetchColumn() === $before, [$res, $hidden, $step]);
// Release & QA move 1306: the step records the listing it hid, and Keep apart shows it again
require_once "$app/lib/EngineCase.php";
$sid = (int) $pdo->query("SELECT id FROM engine_steps WHERE kind = 'identity' AND ref = 'pair:" . min($kw, $new) . ':' . max($kw, $new) . "'")->fetchColumn();
$sd = EngineCase::step($pdo, $sid)['data'] ?? [];
$t('the step\'s data names the hidden listing', (int) ($sd['hidden'] ?? 0) === $new, $sd);
$lines = EngineCase::pulseSteps($pdo, fn ($t, $h, $act = null) => [$t, $h]);
$mine = array_values(array_filter($lines, fn ($l) => str_contains((string) $l[0], '#' . $new)));
$t('its line says the newer one stays hidden until answered (not "both stay public")', $mine && str_contains($mine[0][1], 'stays hidden until this is answered') && !str_contains($mine[0][1], 'Both stay public'), $mine);
// CTO (b): beforeShow's key is the ingest's, so a machine's un-hide of the hidden one finds the same step; CTO (a): it never merges a held pair
$q = ListingIdentity::beforeShow($pdo, $new, false);
$t('beforeShow on the hidden one: the twin found and held (not merged), the pair still one step, the hidden id kept', (int) (EngineCase::step($pdo, $sid)['data']['hidden'] ?? 0) === $new && ($q['hold'] ?? 0) === $kw && ListingIdentity::verdict($pdo, $kw, $new) !== 'same' && (int) $pdo->query("SELECT COUNT(*) FROM engine_steps WHERE kind = 'identity' AND ref LIKE '%:" . max($kw, $new) . "' OR ref LIKE 'pair:" . min($kw, $new) . ":%'")->fetchColumn() === 1, $q);
$msg = EngineCase::pulseDo($pdo, 'eng_identity:' . $sid, ['do' => 'apart'], 1, 'Test');
$t('Keep apart: the hidden listing is shown, the pair recorded different, the step done', $shown($new) && ListingIdentity::verdict($pdo, $kw, $new) === 'different' && EngineCase::step($pdo, $sid)['status'] === 'done' && str_contains($msg, 'is shown now'), [$msg, $shown($new)]);
// Merge keeping the hidden one: it is the listing now, so it is shown; the other is folded in (hidden)
$kb = $mk('Kayenta Bakery & Cafe', 903, '928-697-0961', '40 Hwy 160');
$res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kayenta Bakery', 'address' => '40 Hwy 160', 'city' => 'Kayenta', 'state' => 'AZ', 'zip' => '85936', 'phone' => '928-697-0961'], true);
$nb = (int) $res['entity_id']; $sb = (int) $pdo->query("SELECT id FROM engine_steps WHERE kind = 'identity' AND ref = 'pair:" . min($kb, $nb) . ':' . max($kb, $nb) . "'")->fetchColumn();
$err = '';
try { EngineCase::pulseDo($pdo, 'eng_identity:' . $sb, ['do' => 'keep_b'], 1, 'Test'); } catch (Throwable $x) { $err = $x->getMessage(); }
$t('Merge keeping the hidden one: it is shown, the other folded in', $res['action'] === 'held' && $shown($nb) && !$shown($kb), [$res, $err, $shown($nb), $shown($kb)]);
// a lead keeps it hidden; the call's outcome reopens the step with what was said (settleLeads), it never closes it alone
$pdo->exec("CREATE TABLE IF NOT EXISTS prospect_log (id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT, outcome VARCHAR(80), staff_id INT NULL, created_at DATETIME)");
$kc = $mk('Kayenta Florist & Gifts', 903, '928-697-0971', '50 Hwy 160');
$res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kayenta Florist', 'address' => '50 Hwy 160', 'city' => 'Kayenta', 'state' => 'AZ', 'zip' => '85936', 'phone' => '928-697-0971'], true);
$nc = (int) $res['entity_id']; $sc = (int) $pdo->query("SELECT id FROM engine_steps WHERE kind = 'identity' AND ref = 'pair:" . min($kc, $nc) . ':' . max($kc, $nc) . "'")->fetchColumn();
$pdo->prepare('UPDATE engine_steps SET data = ? WHERE id = ?')->execute([json_encode(EngineCase::step($pdo, $sc)['data'] + ['lead' => $kc, 'lead_at' => gmdate('Y-m-d H:i:s', time() - 60)]), $sc]);
$pdo->prepare('INSERT INTO prospect_log (entity_id, outcome, staff_id, created_at) VALUES (?, ?, 1, UTC_TIMESTAMP())')->execute([$kc, 'Two businesses, the owner says']);
$m = new ReflectionMethod(EngineCase::class, 'settleLeads'); $m->setAccessible(true); $m->invoke(null, $pdo);
$sr = EngineCase::step($pdo, $sc);
$t('a lead on a hidden pair: the call is added, the step stays open, the listing stays hidden', $sr['status'] === 'open' && ($sr['data']['call'] ?? '') === 'Two businesses, the owner says' && empty($sr['data']['lead']) && !$shown($nc), $sr);
$sm2 = $mk('Smith Dental Lab', 903, '928-537-0201', '6 Main St');
$res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Smith', 'address' => '6 Main St', 'city' => 'Concho', 'state' => 'AZ', 'zip' => '85936', 'phone' => '928-537-0201'], true);
$t('CrawlerIngest on a pair live already matches (covered): attached to the listing, as live (no duplicate)', $res['action'] === 'matched' && (int) $res['entity_id'] === $sm2, $res);
// #339 r3: merges by code. The recheck merges an exact twin with Undo; a held pair (a nation's land, a public place, no
// point) never merges by code; Undo of a merge whose drop the crawler hid shows it (sm-undo-hidden, move 1314); a listing
// shown by hand drops 'hidden' from its step (CTO 1313); a 'maybe' the ingest keeps public goes to the recheck (CTO 1307);
// the town share is a cap: the rest is carried, no one is asked
$on = fn (int ...$ids) => ListingIdentity::recheckTick($pdo, $ids, true);
$mergedInto = function (int $drop) use ($pdo): int { $v = $pdo->prepare("SELECT meta_value FROM entity_metadata WHERE entity_id = ? AND meta_key = 'same_as'"); $v->execute([$drop]); return (int) ((json_decode((string) $v->fetchColumn(), true) ?: [])['id'] ?? 0); };
// Release & QA 1304: a cleared pair (a business, points off every nation's land) live calls covered is same and exact: merged
$wa = $mk('Walgreens', 903, '928-537-0300', '1501 E Deuce Of Clubs', 34.25, -110.03);
$wb = $mk('Walgreens Pharmacy', 903, '928-537-0300', '1501 E Deuce Of Clubs', 34.25, -110.03);
$r = ListingIdentity::resolve($pdo, ListingIdentity::cand(['name' => 'Walgreens', 'zip' => '85936', 'phone' => '928-537-0300', 'address' => '1501 E Deuce Of Clubs', 'lat' => 34.25, 'lng' => -110.03]), ['self' => $wa]);
$t('Release & QA 1304: Walgreens / Walgreens Pharmacy cleared (a business, a point off every nation\'s land): same and exact, not held', $r['id'] === $wb && $r['exact'] && empty($r['hits'][0]['held']), $r);
$o = $on($wa, $wb);
$drop = $shown($wa) ? $wb : $wa; $keep = $drop === $wa ? $wb : $wa;
$mid = (int) $pdo->query('SELECT MAX(id) FROM identity_merges WHERE drop_id = ' . $drop)->fetchColumn();
$t('the recheck merges that exact twin by itself: one shown, the other hidden as same_as it, in the ledger', $o['merged'] === 1 && $shown($keep) && !$shown($drop) && $mergedInto($drop) === $keep && $mid > 0, $o);
$u = ListingIdentity::undo($pdo, $mid, 1);
$t('its Undo: both shown again, the pair kept apart for good', $shown($wa) && $shown($wb) && ListingIdentity::verdict($pdo, $wa, $wb) === 'different' && $on($wa, $wb)['merged'] === 0, $u);
// a held pair never merges by code: a nation's land, a public place, no point
foreach ([['Hopi Trading Post', 'Hopi Trading Post Gift Shop', 903, '928-734-0310', 35.80, -110.40, 'on a nation\'s land'], ['Concho Court', 'Concho Court Clerk', 902, '928-337-0311', 34.25, -110.03, 'a public place'], ['Concho Saddlery', 'Concho Saddlery & Tack', 903, '928-337-0312', null, null, 'no point']] as [$x, $y, $cat, $ph, $la, $lo, $why]) {
    $ha = $mk($x, $cat, $ph, '8 Main St', $la, $lo); $hb = $mk($y, $cat, $ph, '8 Main St', $la, $lo);
    $o = $on($ha, $hb);
    $t("a held pair ($why): the recheck never merges it, both stay shown, the pair goes to a person", $o['merged'] === 0 && $shown($ha) && $shown($hb) && !$mergedInto($ha) && !$mergedInto($hb), $o);
}
// Guard move 1345, Release & QA 1351 (a), (d): exactly the same name, phone and address is exact, but on a nation's land, at a
// public place or with no point the recheck never merges it: both shown, queued once (a second run asks nobody again); a
// machine's un-hide of one of them (beforeShow, not a person) doesn't merge either, the pair stays the one step
// (two listings with the same name and phone already meet the database guard's own step as they're made: the recheck's
// hold is that same step, so the pair is still one step)
$stepsOf = fn (int $a, int $b): int => (int) $pdo->query("SELECT COUNT(*) FROM engine_steps WHERE kind = 'identity' AND status = 'open' AND ref = 'pair:" . min($a, $b) . ':' . max($a, $b) . "'")->fetchColumn();
foreach ([['Hopi Cultural Center', 903, '928-734-0410', '5 Hwy 264', 35.84, -110.5, 'on a nation\'s land'], ['Concho Justice Court', 902, '928-337-0411', '9 Main St', 34.25, -110.03, 'a public kind of place'], ['Concho Feed Barn', 903, '928-337-0412', '11 Main St', null, null, 'no point anywhere']] as [$n, $cat, $ph, $ad, $la, $lo, $why]) {
    $ea = $mk($n, $cat, $ph, $ad, $la, $lo); $eb = $mk($n, $cat, $ph, $ad, $la, $lo);
    $r = ListingIdentity::resolve($pdo, ListingIdentity::cand(['name' => $n, 'zip' => '85936', 'phone' => $ph, 'address' => $ad, 'lat' => $la, 'lng' => $lo]), ['self' => $ea]);
    $t("equal names ($why): found as exact twins, not held (the path the Guard found)", $r['id'] === $eb && $r['exact'] && empty($r['hits'][0]['held']), $r);
    $o = $on($ea, $eb);
    $t("equal names ($why): the recheck doesn't merge them, both stay shown, queued once for our team", $o['merged'] === 0 && $o['queued'] === 1 && $shown($ea) && $shown($eb) && !$mergedInto($ea) && !$mergedInto($eb) && ListingIdentity::verdict($pdo, $ea, $eb) === 'queue' && $stepsOf($ea, $eb) === 1, $o);
    $o = $on($ea, $eb);
    $t("equal names ($why): the next run doesn't merge or ask again", $o['merged'] === 0 && $o['queued'] === 0 && $shown($ea) && $shown($eb) && $stepsOf($ea, $eb) === 1, $o);
    $pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $eb);
    $q = ListingIdentity::beforeShow($pdo, $eb, false);
    $t("equal names ($why): a machine's un-hide of one doesn't merge it, the pair stays one step", ($q['hold'] ?? 0) === $ea && !$mergedInto($eb) && $shown($ea) && $stepsOf($ea, $eb) === 1, $q);
    $pdo->exec('UPDATE entities SET is_suppressed = 0 WHERE id = ' . $eb);
}
// (d) equal names, a business, a point off every nation's land: still merged by the recheck, with Undo
$ea = $mk('Concho Bakery', 903, '928-337-0413', '13 Main St', 34.25, -110.03); $eb = $mk('Concho Bakery', 903, '928-337-0413', '13 Main St', 34.25, -110.03);
$o = $on($ea, $eb);
$drop = $shown($ea) ? $eb : $ea; $keep = $drop === $ea ? $eb : $ea;
$mid = (int) $pdo->query('SELECT MAX(id) FROM identity_merges WHERE drop_id = ' . $drop)->fetchColumn();
$t('equal names off the land with a point: the recheck still merges them, in the ledger', $o['merged'] === 1 && $shown($keep) && !$shown($drop) && $mergedInto($drop) === $keep && $mid > 0 && $o['queued'] === 0, $o);
$u = ListingIdentity::undo($pdo, $mid, 1);
$t('and its Undo shows both again, kept apart', $shown($ea) && $shown($eb) && ListingIdentity::verdict($pdo, $ea, $eb) === 'different', $u);
// sm-undo-hidden: Undo of a merge whose drop is the listing the crawler hid shows it, as Keep apart does
$kd = $mk('Kayenta Drywall & Paint', 903, '928-697-0320', '60 Hwy 160');
$res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kayenta Drywall', 'address' => '60 Hwy 160', 'city' => 'Kayenta', 'state' => 'AZ', 'zip' => '85936', 'phone' => '928-697-0320'], true);
$nd = (int) $res['entity_id']; $sd2 = (int) $pdo->query("SELECT id FROM engine_steps WHERE kind = 'identity' AND ref = 'pair:" . min($kd, $nd) . ':' . max($kd, $nd) . "'")->fetchColumn();
EngineCase::pulseDo($pdo, 'eng_identity:' . $sd2, ['do' => $kd < $nd ? 'keep_a' : 'keep_b'], 1, 'Test');   // a person merges, keeping the listing already shown
$mid = (int) $pdo->query('SELECT MAX(id) FROM identity_merges WHERE drop_id = ' . $nd)->fetchColumn();
$t('a person merged the hidden find into the shown one (setup)', $res['action'] === 'held' && $mid > 0 && !$shown($nd) && EngineCase::step($pdo, $sd2)['status'] === 'done', [$res, $mid]);
$u = ListingIdentity::undo($pdo, $mid, 1);
$t('sm-undo-hidden: its Undo shows the listing the crawler hid (two businesses, as Keep apart), not hidden with no one asked', $shown($nd) && $shown($kd) && ListingIdentity::verdict($pdo, $kd, $nd) === 'different' && !empty($u['shown']), $u);
$lh = $mk('Old Hidden Record', 903, '928-697-0321', '61 Hwy 160'); $lk = $mk('Old Shown Record', 903, '928-697-0322', '62 Hwy 160');
$pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $lh);   // hidden for another reason (no step of the crawler's)
$m2 = ListingIdentity::merge($pdo, $lk, $lh, 'test', 1, 'person', true);
$u = ListingIdentity::undo($pdo, $m2, 1);
$t('a listing hidden for another reason stays hidden after Undo, as before', !$shown($lh) && empty($u['shown']), $u);
// CTO 1313: a listing shown by hand (Data cleanup) drops 'hidden' from its step on the next refresh, so its line no longer says hidden
$kp = $mk('Kayenta Pottery & Crafts', 903, '928-697-0330', '70 Hwy 160');
$res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Kayenta Pottery', 'address' => '70 Hwy 160', 'city' => 'Kayenta', 'state' => 'AZ', 'zip' => '85936', 'phone' => '928-697-0330'], true);
$np = (int) $res['entity_id']; $sp = (int) $pdo->query("SELECT id FROM engine_steps WHERE kind = 'identity' AND ref = 'pair:" . min($kp, $np) . ':' . max($kp, $np) . "'")->fetchColumn();
$pdo->exec('UPDATE entities SET is_suppressed = 0 WHERE id = ' . $np);   // staff show it by hand
ListingIdentity::beforeShow($pdo, $np, true, 1);   // the un-hide's own check refreshes the step
$sdp = EngineCase::step($pdo, $sp);
$lines = EngineCase::pulseSteps($pdo, fn ($t, $h, $act = null) => [$t, $h]);
$mine = array_values(array_filter($lines, fn ($l) => str_contains((string) $l[0], '#' . $np) || str_contains((string) $l[0], '"Kayenta Pottery')));
$t('CTO 1313: shown by hand, the step drops hidden and its line no longer says it stays hidden', $res['action'] === 'held' && empty($sdp['data']['hidden']) && $sdp['status'] === 'open' && $mine && !str_contains($mine[0][1], 'stays hidden'), [$sdp['data'], $mine]);
// CTO 1307: a 'maybe' the ingest keeps public (not held) is sent to the recheck first, which vets it
$la2 = $mk('Lakeside Auto Repair', 903, '', '20 Main St');
$pre = ListingIdentity::resolve($pdo, ['name' => 'Lakeside Auto', 'zip' => '85936', 'address' => '20 Main St']);
$res = CrawlerIngest::upsertEntity($pdo, ['name' => 'Lakeside Auto', 'address' => '20 Main St', 'city' => 'Lakeside', 'state' => 'AZ', 'zip' => '85936'], true);
$nl = (int) $res['entity_id'];
$t('CTO 1307: a maybe kept public (as live) has its pair sent to the recheck', $pre['kind'] === 'maybe' && empty($pre['hits'][0]['held']) && $res['action'] === 'created' && $shown($nl) && ListingIdentity::verdict($pdo, $nl, $la2) === 'recheck', [$pre['kind'], $res, ListingIdentity::verdict($pdo, $nl, $la2)]);
// the town share is a cap: past it the rest is carried to the next day, no "OK it" step, and the carried one stays first in line
$tw3 = [];
foreach (['Alpine Feed', 'Alpine Glass', 'Alpine Tire'] as $i => $n) { $p = '928-339-03' . (40 + $i); $x = $mk($n, 903, $p, (10 + $i) . ' Elm St', 34.25, -110.03); $y = $mk($n . ' Inc', 903, $p, (10 + $i) . ' Elm St', 34.25, -110.03); $pdo->exec("UPDATE entities SET primary_zip = '85920' WHERE id IN ($x, $y)"); $tw3[] = [$x, $y]; }
$towns = [];
$o = ListingIdentity::recheckTick($pdo, array_merge(...$tw3), true, $towns);
$mass = (int) $pdo->query("SELECT COUNT(*) FROM engine_steps WHERE kind = 'identity_mass'")->fetchColumn();
$t('the town cap: 2 merged in the small town, the third pair carried, no one asked to OK it', $o['merged'] === 2 && $o['held'] >= 1 && $mass === 0 && ($towns['85920'] ?? 0) === 2, [$o, $towns, $mass]);
$left = array_values(array_filter($tw3, fn ($p) => $shown($p[0]) && $shown($p[1])));
$nul = $left ? (int) $pdo->query('SELECT COUNT(*) FROM entities WHERE id IN (' . $left[0][0] . ',' . $left[0][1] . ') AND ident_checked_at IS NULL')->fetchColumn() : 0;
$o2 = ListingIdentity::recheckTick($pdo, array_merge(...$tw3), true, $towns);
$t('within the same job the cap holds (nothing more merged there)', $o2['merged'] === 0, $o2);
$o3 = ListingIdentity::recheckBacklog($pdo, 60, 50, true);
$t('the next day\'s job (a fresh share) merges the carried twin, and the backlog job ends by itself', count($left) === 1 && $nul >= 1 && !($shown($left[0][0]) && $shown($left[0][1])) && $o3['runs'] >= 1 && $o3['runs'] < 50 && !$o3['more'], [$o3, $left, $nul]);
// CTO: the backlog's progress counts the listings carried, not the pairs (one listing can carry two)
$t('a run reports the listings it carried as well as the pairs', isset($o3['carried']) && isset($o['carried']) && $o['carried'] <= $o['held'], [$o, $o3]);
// Release & QA 1349: a pair sent to the recheck that the run reads and doesn't find again has 'recheck' cleared; one it finds is vetted
$ra = $mk('Show Low Florist', 903, '928-537-0500', '30 Pine St', 34.25, -110.03); $rb = $mk('Pinetop Lumber Yard', 903, '928-367-0501', '90 Oak St', 34.13, -109.95);
$rc1 = $mk('Lakeside Auto Body', 903, '', '22 Main St'); $rc2 = $mk('Lakeside Auto Body Shop', 903, '', '22 Main St');
ListingIdentity::pair($pdo, $ra, $rb, 'recheck', 'test'); ListingIdentity::pair($pdo, $rc1, $rc2, 'recheck', 'test');
$o4 = ListingIdentity::recheckTick($pdo, null, true);
$t('a sent pair the run read and didn\'t find again: its recheck is cleared (not read every run)', ListingIdentity::verdict($pdo, $ra, $rb) === null, [$o4, ListingIdentity::verdict($pdo, $ra, $rb)]);
$t('a sent pair the run found: decided as usual, no longer recheck', ListingIdentity::verdict($pdo, $rc1, $rc2) !== 'recheck', ListingIdentity::verdict($pdo, $rc1, $rc2));
// sm-merge-closes-step (move 1357): the recheck merging a pair answers the pair's open identity step, in plain words
$ca = $mk('Concho Hardware', 903, '928-337-0600', '40 Main St', 34.25, -110.03); $cb = $mk('Concho Hardware', 903, '928-337-0600', '40 Main St', 34.25, -110.03);
$ck = 'pair:' . min($ca, $cb) . ':' . max($ca, $cb);
require_once "$app/lib/EngineCase.php"; EngineCase::raise($pdo, 'identity', $ck, 'The database guard found "Concho Hardware" listed twice', ['a' => $ca, 'b' => $cb]);
$o = $on($ca, $cb); $sc = EngineCase::find($pdo, 'identity', $ck);
$t('a merge by code answers the pair\'s open step (done, with a plain answer: no record numbers)', $o['merged'] === 1 && $sc && $sc['status'] === 'done' && str_starts_with((string) $sc['answer'], 'Merged by the identity check') && !str_contains((string) $sc['answer'], '#'), [$o, $sc]);
// a machine's un-hide (beforeShow) merging a pair answers its open step too
$cc = $mk('Concho Laundry', 903, '928-337-0601', '42 Main St', 34.25, -110.03); $cd = $mk('Concho Laundry', 903, '928-337-0601', '42 Main St', 34.25, -110.03);
$ck2 = 'pair:' . min($cc, $cd) . ':' . max($cc, $cd);
EngineCase::raise($pdo, 'identity', $ck2, 'The database guard found "Concho Laundry" listed twice', ['a' => $cc, 'b' => $cd]);
$pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $cd);
EngineCase::raise($pdo, 'identity', 'pair:' . min($ca, $cc) . ':' . max($ca, $cc), 'Another pair', ['a' => $ca, 'b' => $cc]);   // another pair's step, left alone
$q = ListingIdentity::beforeShow($pdo, $cd, false); $sc = EngineCase::find($pdo, 'identity', $ck2);
$t('a machine\'s un-hide that merges answers the pair\'s open step', ($q['merged'] ?? 0) === $cc && $sc && $sc['status'] === 'done', [$q, $sc]);
// a step for another pair stays open; a pair with no step gets none
$t('a merge closes only its own pair\'s step', $stepsOf($ca, $cc) === 1 && (int) $pdo->query("SELECT COUNT(*) FROM engine_steps WHERE kind = 'identity' AND ref IN ('$ck', '$ck2') AND status = 'open'")->fetchColumn() === 0);

// sm-927-merge-audit (move 1361): #927's beforeShow merged equal-name exact twins on a nation's land, at a public place and
// with no point (17:21 to about 18:45 UTC). Those merges, made as #927 made them (merge() with beforeShow's why, a hidden drop):
if (!method_exists('ListingIdentity', 'audit927')) $t('the #927 check (ListingIdentity::audit927) is there', false);
else {
$bad = [];
foreach ([['Hopi Arts Cooperative', 903, '928-734-0700', '60 Hwy 264', 35.84, -110.5, 'on a nation\'s land'], ['Concho Magistrate Court', 902, '928-337-0701', '61 Main St', 34.25, -110.03, 'a public kind of place'], ['Concho Pottery', 903, '928-337-0702', '62 Main St', null, null, 'no point anywhere'], ['Concho Barber', 903, '928-337-0703', '63 Main St', 34.25, -110.03, 'business'], ['Hopi Bead Shop', 903, '928-734-0704', '64 Hwy 264', 35.84, -110.5, 'before #927']] as [$n, $cat, $ph, $ad, $la, $lo, $why]) {
    $ka = $mk($n, $cat, $ph, $ad, $la, $lo); $kb = $mk($n, $cat, $ph, $ad, $la, $lo);
    $pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $kb);
    $m = ListingIdentity::merge($pdo, $ka, $kb, 'Shown again as a twin of #' . $ka . ' (the same name)', 0);
    $pdo->prepare('UPDATE identity_merges SET at = ? WHERE id = ?')->execute([$why === 'before #927' ? '2026-12-30 12:00:00' : '2026-12-31 17:40:00', $m]);
    $bad[$why] = [$ka, $kb, $m];
}
require_once "$app/lib/SearchIndex.php";
$undone = fn (int $m): bool => $pdo->query("SELECT undone_at IS NOT NULL FROM identity_merges WHERE id = $m")->fetchColumn() == 1;
$pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
$a = ListingIdentity::audit927($pdo);
$t('the #927 check reads the window\'s machine merges and undoes the three held ones, done', $a !== null && $a['done'] && $a['read'] >= 4 && $a['undone'] === 3 && $a['failed'] === 0, $a);
foreach (['on a nation\'s land', 'a public kind of place', 'no point anywhere'] as $why) {
    [$ka, $kb, $m] = $bad[$why]; $s3 = EngineCase::find($pdo, 'identity', 'pair:' . min($ka, $kb) . ':' . max($ka, $kb));
    $t("#927's held merge ($why): undone with the ledger's Undo, the kept one shown, the hidden one still hidden (no same_as), the pair queued for a person (not 'different'), one open step naming the hidden one in plain words",
        $undone($m) && $shown($ka) && !$shown($kb) && !$mergedInto($kb) && ListingIdentity::verdict($pdo, $ka, $kb) === 'queue' && $s3 && $s3['status'] === 'open' && (int) ($s3['data']['hidden'] ?? 0) === $kb && !str_contains((string) $s3['title'], '#') && $stepsOf($ka, $kb) === 1, [$s3, ListingIdentity::verdict($pdo, $ka, $kb)]);
}
$t('#927\'s merge of a business off the land with a point stands (merged, with its Undo)', !$undone($bad['business'][2]) && $mergedInto($bad['business'][1]) === $bad['business'][0]);
$t('a machine merge from before #927 is outside the check', !$undone($bad['before #927'][2]) && $mergedInto($bad['before #927'][1]) === $bad['before #927'][0]);
$t('once done, the check doesn\'t run again (and records what it did in its state)', ListingIdentity::audit927($pdo) === null && (json_decode(SearchIndex::state($pdo, 'identity:audit_927'), true)['undone_all'] ?? 0) === 3);
// safe twice: even with its state gone, a second run undoes nothing again and asks nobody twice
$pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
$a2 = ListingIdentity::audit927($pdo);
$t('safe twice: run again, it reads only the merges that stand, undoes nothing, one step a pair', $a2 && $a2['done'] && $a2['read'] === $a['read'] - 3 && $a2['undone'] === 0 && $stepsOf($bad['no point anywhere'][0], $bad['no point anywhere'][1]) === 1, $a2);
// the job: the run ledger carries what it did; the recheck after it never merges an undone pair again
$pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
$job = ListingIdentity::recheckBacklog($pdo, 60, 50, true); $lr = ListingIdentity::lastRun($pdo);
$t('the identity job runs the check first and its run ledger (last run) carries it', isset($job['audit']['done'], $lr['audit_927']['done']) && $lr['audit_927']['undone'] === 0, [$job['audit'] ?? null, $lr]);
$t('the recheck after it leaves the undone pairs to our team (none merged again)', !$mergedInto($bad['on a nation\'s land'][1]) && !$mergedInto($bad['a public kind of place'][1]) && !$mergedInto($bad['no point anywhere'][1]));
// a failed undo is a ticket and the check isn't done (it runs again with the next job)
$fa = $mk('Hopi Weaving', 903, '928-734-0705', '65 Hwy 264', 35.84, -110.5); $fb = $mk('Hopi Weaving', 903, '928-734-0705', '65 Hwy 264', 35.84, -110.5);
$pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $fb);
$fm = ListingIdentity::merge($pdo, $fa, $fb, 'Shown again as a twin of #' . $fa . ' (the same name)', 0); $pdo->exec("UPDATE identity_merges SET at = '2026-12-31 17:45:00', moved = '{\"rows\":[[\"no_such_db\",\"t\",\"c\",\"id\",[1]]]}' WHERE id = $fm");
$pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
$a3 = ListingIdentity::audit927($pdo);
$t('an undo that fails: counted, a ticket, not done (the next job tries again), the merge left as it was', $a3 && !$a3['done'] && $a3['failed'] === 1 && $ticket('identity-audit-927') && !$undone($fm) && ListingIdentity::audit927($pdo) !== null, $a3);
}

// #339 r3 part 2b (R38): the recheck runs on events, at once, not only in the daily job. An edit or a batch that writes a
// listing's name, phone, address or ZIP (Identity::listingWrote, the one place they're written) rechecks it when the request
// ends (ListingIdentity::flush); a pair the live-pairs pass or Data cleanup sends is rechecked as it's sent. The same rules:
// a held pair never merges by code, a person's edit is never merged by code, and the event never writes the job's ledger.
if (!method_exists('ListingIdentity', 'recheckNow')) $t('the recheck on events (ListingIdentity::recheckNow, touched, flush) is there', false);
else {
require_once "$app/lib/Identity.php"; require_once "$app/lib/SearchIndex.php";
$meta = fn (int $id, string $k, string $v) => $pdo->prepare("INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)")->execute([$id, $k, json_encode($v)]);
// a crawler batch writes a listing's phone and address so it becomes the exact twin of one already live: merged at once
$ea = $mk('Show Low Feed and Supply', 903, '928-537-1111', '400 W Cooley St', 34.25, -110.03);
$eb = $mk('Show Low Feed and Supply', 903, '928-537-2222', '9 Other Rd', 34.25, -110.03);
$t('before the batch they are two (another phone and address)', ListingIdentity::recheckTick($pdo, [$ea, $eb], true)['merged'] === 0 && $shown($ea) && $shown($eb));
ListingIdentity::flush($pdo, true);   // what the cases above wrote, rechecked: this case starts with nothing waiting
$jobLine = SearchIndex::state($pdo, 'identity:last_run');
$meta($eb, 'phone', '928-537-1111'); $meta($eb, 'address', '400 W Cooley St');
Identity::listingWrote($pdo, $eb, 'phone', '928-537-1111', 'ai_crawler'); Identity::listingWrote($pdo, $eb, 'address', '400 W Cooley St', 'ai_crawler');
$f = ListingIdentity::flush($pdo, true);
$ed = $shown($ea) ? $eb : $ea;
$t('the batch\'s write rechecks the listing when it ends: the exact twin merged at once, with its Undo in the ledger', $f !== null && $f['merged'] === 1 && $shown($ea) !== $shown($eb) && $mergedInto($ed) > 0, $f);
$le = json_decode(SearchIndex::state($pdo, 'identity:last_event'), true);
$t('an event writes its own line (identity:last_event, by a batch), never the daily job\'s run ledger', ($le['by'] ?? '') === 'batch' && (int) ($le['merged'] ?? -1) === 1 && SearchIndex::state($pdo, 'identity:last_run') === $jobLine, $le);
$t('nothing waits after the flush, and a recheck\'s own merge writes ask for no other (flush again: nothing)', ListingIdentity::flush($pdo, true) === null);
// a person's edit (staff's or the owner's word) is never merged by code: the identity queue, both shown
$pa = $mk('Pinedale Bakery', 903, '928-537-3333', '12 Main St', 34.25, -110.03);
$pb = $mk('Pinedale Bakery Shop', 903, '928-537-4444', '80 Elm St', 34.25, -110.03);
$pdo->exec("UPDATE entities SET name = 'Pinedale Bakery', updated_by_type = 'admin' WHERE id = $pb"); $meta($pb, 'phone', '928-537-3333'); $meta($pb, 'address', '12 Main St');
Identity::listingWrote($pdo, $pb, 'name', 'Pinedale Bakery', 'admin', 1);
$f = ListingIdentity::flush($pdo, true);
$t('a person\'s edit making an exact twin: rechecked at once, never merged by code, to the identity queue (both shown)', $f && $f['merged'] === 0 && $f['queued'] >= 1 && $shown($pa) && $shown($pb) && ListingIdentity::verdict($pdo, $pa, $pb) === 'queue' && $stepsOf($pa, $pb) === 1, $f);
$s4 = EngineCase::find($pdo, 'identity', 'pair:' . min($pa, $pb) . ':' . max($pa, $pb));
$t('its step for our team is in plain words (the names, no record numbers)', $s4 && !str_contains((string) $s4['title'], '#'), $s4['title'] ?? null);
// an edit making equal-name twins on a nation's land: held, never merged, one step
$na = $mk('Polacca Trading Post', 903, '928-737-5555', '3 Hwy 264', 35.84, -110.5);
$nb = $mk('Polacca Trading Post', 903, '928-737-6666', '77 Hwy 264', 35.84, -110.5);
$meta($nb, 'phone', '928-737-5555'); $meta($nb, 'address', '3 Hwy 264'); Identity::listingWrote($pdo, $nb, 'phone', '928-737-5555', 'ai_crawler');
$f = ListingIdentity::flush($pdo, true);
$t('an edit making equal-name twins on a nation\'s land: never merged by code, both shown, queued once', $f && $f['merged'] === 0 && $shown($na) && $shown($nb) && ListingIdentity::verdict($pdo, $na, $nb) === 'queue' && $stepsOf($na, $nb) === 1, $f);
// a field the identity check doesn't read (hours) asks for no recheck
Identity::listingWrote($pdo, $na, 'hours', 'Mo-Fr 9-5', 'ai_crawler');
$t('a write the identity check doesn\'t read (hours) asks for no recheck', ListingIdentity::flush($pdo, true) === null);
// a pair sent to the recheck (the live-pairs pass, Data cleanup) is rechecked as it's sent and its 'recheck' cleared
$ra = $mk('Lakeside Hardware', 903, '928-368-7777', '5 Lake Dr', 34.15, -109.97); $rb = $mk('Lakeside Hardware', 903, '928-368-7777', '5 Lake Dr', 34.15, -109.97);
$pdo->exec("UPDATE entities SET primary_zip = '85941', ident_checked_at = UTC_TIMESTAMP() WHERE id IN ($ra, $rb)");   // its own town: the day's share in 85936 is used
ListingIdentity::pair($pdo, $ra, $rb, 'recheck', 'The live-pairs pass: the same phone, the same ZIP and the same name');
$o = ListingIdentity::recheckNow($pdo, [$ra, $rb], 'live-pairs', true);
$t('a pair the live-pairs pass sends: rechecked at once and merged (exact, a business off the land with a point), its \'recheck\' cleared', $o['merged'] === 1 && $shown($ra) !== $shown($rb) && (int) $pdo->query("SELECT COUNT(*) FROM identity_pairs WHERE verdict = 'recheck' AND a_id IN ($ra, $rb) AND b_id IN ($ra, $rb)")->fetchColumn() === 0, $o);
$ha = $mk('Second Mesa Day School', 903, '928-737-8888', '9 Hwy 264', 35.84, -110.5); $hb = $mk('Second Mesa Day School', 903, '928-737-8888', '9 Hwy 264', 35.84, -110.5);
ListingIdentity::pair($pdo, $ha, $hb, 'recheck', 'Data cleanup: the same phone and name');
ListingIdentity::touched($pdo, $ha, 'cleanup'); ListingIdentity::touched($pdo, $hb, 'cleanup');
$o = ListingIdentity::flush($pdo, true);
$t('a held pair Data cleanup sends: rechecked at its pass\'s end, never merged, queued (its \'recheck\' answered)', $o && $o['merged'] === 0 && $shown($ha) && $shown($hb) && ListingIdentity::verdict($pdo, $ha, $hb) === 'queue', $o);
// past EVENT_MAX, the rest go first in the next run's line; none is dropped
$xa = $mk('Taylor Tack Shop', 903, '928-536-9999', '1 Center St', 34.46, -110.09); $xb = $mk('Taylor Tack Shop', 903, '928-536-9999', '1 Center St', 34.46, -110.09);
$pdo->exec("UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id IN ($xa, $xb)");
$o = ListingIdentity::recheckNow($pdo, array_merge(range(9000001, 9000000 + ListingIdentity::EVENT_MAX), [$xa, $xb]), 'batch', true);
$t('a batch past ' . ListingIdentity::EVENT_MAX . ' listings: the rest are not checked now but first in the next run\'s line (none dropped)', $o['merged'] === 0 && $shown($xa) && $shown($xb) && (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE id IN ($xa, $xb) AND ident_checked_at IS NULL")->fetchColumn() === 2, $o);
// the recheck switched off (a person's off switch stands): not run, the listings first in line for when it's on
$pdo->exec("UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id IN ($xa, $xb)");
$o = ListingIdentity::recheckNow($pdo, [$xa, $xb], 'edit');   // the switches here are off (automation paused): an event never forces
$t('switched off: an event runs nothing (both shown) and the listings go first in line', $o['checked'] === 0 && $o['why'] !== '' && $shown($xa) && $shown($xb) && (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE id IN ($xa, $xb) AND ident_checked_at IS NULL")->fetchColumn() === 2, $o);
// the town share holds for the day across events: today's merges by code in a town count against it
$pdo->exec("DELETE FROM identity_merges WHERE by_kind = 'recheck' AND at >= UTC_DATE()");
$tz = [];
foreach (['Vernon Feed', 'Vernon Gas', 'Vernon Diner'] as $i => $n) { $a = $mk($n, 903, '928-532-000' . $i, ($i + 1) . ' Main St', 34.26, -109.71); $b = $mk($n, 903, '928-532-000' . $i, ($i + 1) . ' Main St', 34.26, -109.71); $pdo->exec("UPDATE entities SET primary_zip = '85940' WHERE id IN ($a, $b)"); $tz[] = [$a, $b]; }
$m3 = 0; $h3 = 0; foreach ($tz as [$a, $b]) { $o = ListingIdentity::recheckNow($pdo, [$a, $b], 'edit', true); $m3 += $o['merged']; $h3 += $o['held']; }
$t('the town share holds across a day\'s events: two of a small town\'s three twin pairs merged, the third carried to the next day', $m3 === 2 && $h3 >= 1 && $shown($tz[2][0]) && $shown($tz[2][1]), [$m3, $h3]);
// CTO 1405 (c): the job's run ledger is its own line (its totals, its runs, this job's audit), never added to an earlier run's
$pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
SearchIndex::setState($pdo, 'identity:last_run', json_encode(['checked' => 1, 'merged' => 0, 'queued' => 0, 'audit_927' => ['old' => 1], 'at' => '2026-01-01']));
$job = ListingIdentity::recheckBacklog($pdo, 60, 50, true); $lr = ListingIdentity::lastRun($pdo);
$t('CTO 1405 (c): the job writes its own run ledger (its runs and totals, this job\'s audit, nothing of an earlier line)', isset($lr['runs'], $lr['audit_927']['done']) && !isset($lr['audit_927']['old']) && (int) $lr['runs'] === (int) $job['runs'] && (int) $lr['checked'] === (int) $job['checked'] && ($lr['at'] ?? '') !== '2026-01-01', $lr);
// CTO 1405 (b): a person's merge in the window (the identity queue's Merge, by a person) is never read by the #927 check
$qa = $mk('Hotevilla Crafts', 903, '928-734-0710', '70 Hwy 264', 35.84, -110.5); $qb = $mk('Hotevilla Crafts', 903, '928-734-0710', '70 Hwy 264', 35.84, -110.5);
$pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $qb);
$qm = ListingIdentity::merge($pdo, $qa, $qb, 'Shown again as a twin of #' . $qa . ' (the same name)', 1, 'person', true);
$pdo->exec("UPDATE identity_merges SET at = '2026-12-31 17:50:00' WHERE id = $qm");
$pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
$a5 = ListingIdentity::audit927($pdo);
$t('CTO 1405 (b): a person\'s merge in the window on a nation\'s land stands (the check reads only the site\'s own merges)', $a5 !== null && !$undone($qm) && $mergedInto($qb) === $qa, $a5);
// CTO 1405 (a): an undo whose step can't be written: counted, kept (ids only), a ticket, not done; the next job raises it first
$ga = $mk('Shungopavi Silver', 903, '928-734-0720', '72 Hwy 264', 35.84, -110.5); $gb = $mk('Shungopavi Silver', 903, '928-734-0720', '72 Hwy 264', 35.84, -110.5);
$pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $gb);
$gm = ListingIdentity::merge($pdo, $ga, $gb, 'Shown again as a twin of #' . $ga . ' (the same name)', 0); $pdo->exec("UPDATE identity_merges SET at = '2026-12-31 17:55:00' WHERE id = $gm");
$pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:audit_927'");
if (isset($fm)) $pdo->exec("UPDATE identity_merges SET undone_at = UTC_TIMESTAMP() WHERE id = $fm");   // the earlier failing undo's row, set aside: this case's own counts
$pdo->exec('RENAME TABLE engine_steps TO engine_steps_away');
$a6 = ListingIdentity::audit927($pdo);
$pdo->exec('RENAME TABLE engine_steps_away TO engine_steps');
$t('CTO 1405 (a): undone, but its step could not be written: counted failed, kept for the next job (ids only), a ticket, not done', $a6 && !$a6['done'] && $undone($gm) && $a6['failed'] === 1 && in_array([$gb, $ga, $gb], $a6['raise'], true) && $ticket('identity-audit-927') && $stepsOf($ga, $gb) === 0, $a6);
$a7 = ListingIdentity::audit927($pdo);
$s7 = EngineCase::find($pdo, 'identity', 'pair:' . min($ga, $gb) . ':' . max($ga, $gb));
$t('the next job raises the kept step first (plain words, the hidden one named), then is done', $a7 && $a7['done'] && $a7['raise'] === [] && $s7 && $s7['status'] === 'open' && (int) ($s7['data']['hidden'] ?? 0) === $gb && !str_contains((string) $s7['title'], '#') && !$shown($gb), [$a7, $s7['title'] ?? null]);
// CTO move 1460 (b): a flush leaves uq_ident and Review's offers untouched (the daily job keeps them). The table is set so
// that uniqueKey() would add the key now (no live twins, every listing keyed) and an offer is settled (its pair 'different').
$hide = array_map('intval', $pdo->query("SELECT id FROM entities WHERE is_suppressed = 0")->fetchAll(PDO::FETCH_COLUMN));
$unk = array_map('intval', $pdo->query("SELECT id FROM entities WHERE ident_at IS NULL")->fetchAll(PDO::FETCH_COLUMN));
if ($hide) $pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id IN (' . implode(',', $hide) . ')');
if ($unk) $pdo->exec('UPDATE entities SET ident_at = UTC_TIMESTAMP() WHERE id IN (' . implode(',', $unk) . ')');
$hasKey = fn (): bool => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'entities' AND INDEX_NAME = 'uq_ident'")->fetchColumn() > 0;
$live0 = $pdo->query('SELECT id, ident_live FROM entities')->fetchAll(PDO::FETCH_KEY_PAIR);
$had = $hasKey(); if ($had) $pdo->exec('ALTER TABLE entities DROP INDEX uq_ident');   // an earlier daily run here added it: set aside, put back after
$ka = $mk('Clay Springs Cafe', 903, '928-739-1001', '2 Hwy 260', 34.36, -110.32); $kb = $mk('Heber Glass', 903, '928-535-1002', '8 Hwy 260', 34.43, -110.59);
$pdo->exec("UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id IN ($ka, $kb)");
ListingIdentity::pair($pdo, $ka, $kb, 'different', 'A person: two businesses');
$pdo->prepare("INSERT INTO suggestions (kind, entity_id, same_as_id, status, device_hash, note) VALUES ('same', ?, ?, 'new', 'crawler-dupes', '')")->execute([$ka, $kb]);
$sg = (int) $pdo->lastInsertId();
$sgs = fn (): string => (string) $pdo->query('SELECT status FROM suggestions WHERE id = ' . $sg)->fetchColumn();
$meta($ka, 'phone', '928-739-1009'); Identity::listingWrote($pdo, $ka, 'phone', '928-739-1009', 'ai_crawler');
$f = ListingIdentity::flush($pdo, true);
$t('CTO 1460 (b): a flush (an event) leaves uq_ident and Review\'s offers untouched', $f !== null && $f['checked'] >= 1 && !$hasKey() && $sgs() === 'new', [$f, $hasKey(), $sgs()]);
$t('… which the daily job would have done (its offers settled, its unique key added): the case is real', ListingIdentity::settleOffers($pdo) >= 1 && $sgs() === 'dismissed' && ListingIdentity::uniqueKey($pdo) && $hasKey());
if ($hasKey()) $pdo->exec('ALTER TABLE entities DROP INDEX uq_ident');
if ($hide) $pdo->exec('UPDATE entities SET is_suppressed = 0 WHERE id IN (' . implode(',', $hide) . ')');
$rl = $pdo->prepare('UPDATE entities SET ident_live = ? WHERE id = ?'); foreach ($live0 as $lid => $lv) $rl->execute([$lv, $lid]);   // uniqueKey() rewrote ident_live table-wide: each row's as it was
if ($unk) $pdo->exec('UPDATE entities SET ident_at = NULL WHERE id IN (' . implode(',', $unk) . ')');
if ($had && !$hasKey()) try { $pdo->exec('ALTER TABLE entities ADD UNIQUE KEY uq_ident (ident_live)'); } catch (Throwable $x) { $t('uq_ident put back as it was before this case', false, $x->getMessage()); }
// CTO move 1460 (c): an event's seconds spent: it stops after the listing it's on, and the rest go first in the next run's line
$bt = []; foreach (['Overgaard Tire', 'Forest Lakes Lodge', 'Aripine Feed'] as $i => $n) { $bt[] = $mk($n, 903, '928-535-200' . $i, ($i + 10) . ' Hwy 260', 34.39, -110.55); }
$pdo->exec('UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id IN (' . implode(',', $bt) . ')');
$o = ListingIdentity::recheckNow($pdo, $bt, 'batch', true, 0.0);
$nul = array_map('intval', $pdo->query('SELECT id FROM entities WHERE ident_checked_at IS NULL AND id IN (' . implode(',', $bt) . ') ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
$t('CTO 1460 (c): a budget spent: one listing checked, the other two not checked now, none dropped (ident_checked_at cleared)', $o['checked'] === 1 && count($nul) === 2 && !in_array($bt[0], $nul, true) && $o['why'] !== '', [$o, $nul]);
$line = array_map('intval', $pdo->query("SELECT id FROM entities WHERE entity_type = 'merchant' AND is_suppressed = 0 AND id IN (" . implode(',', $bt) . ") ORDER BY ident_checked_at IS NOT NULL, ident_checked_at, id")->fetchAll(PDO::FETCH_COLUMN));
$t('… and the budget\'s overflow goes first in the daily run\'s line (its order: never checked first)', array_slice($line, 0, 2) === $nul && end($line) === $bt[0], $line);
$o = ListingIdentity::recheckNow($pdo, $bt, 'batch', true);
$t('with its seconds (EVENT_SECONDS) the same three are checked in one event', $o['checked'] === 3 && (int) $pdo->query('SELECT COUNT(*) FROM entities WHERE ident_checked_at IS NULL AND id IN (' . implode(',', $bt) . ')')->fetchColumn() === 0, $o);
}

// Guard 1273 (2): the kind can't be read (categories gone): held, not exact
$pdo->exec('RENAME TABLE categories TO categories_away');
$tw = $mk('Concho Tire Shop', 903, '928-337-0990', '3 Main St');
$r = ListingIdentity::resolve($pdo, ['name' => 'Concho Tire', 'zip' => '85936', 'phone' => '928-337-0990', 'address' => '3 Main St']);
$t('a kind that can\'t be read: held, not exact', $held($r, $tw), $r);
$pdo->exec('RENAME TABLE categories_away TO categories');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' noshapes', $rc);
$t('the boundaries-not-loaded case (its own process: Nations::ready is read once a run)', $rc === 0);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' emptyshapes', $rc);
$t('the boundaries-empty case (its own process)', $rc === 0);
foreach (['zipcentre' => 'a point that is only its ZIP\'s middle', 'nozip' => 'zip_coordinates unreadable'] as $md => $why) {   // sm-zip-centre-point: its own process (the ZIP middles are kept per process; identity-public-place stays one ticket, so the run's earlier one counts)
    $pdo->exec('CREATE TABLE IF NOT EXISTS zip_coordinates (id INT AUTO_INCREMENT PRIMARY KEY, zip VARCHAR(5), latitude DOUBLE, longitude DOUBLE, city VARCHAR(80), state VARCHAR(2), county VARCHAR(80), population INT NULL)');
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' ' . $md, $rc);
    $t("the ZIP-centre case ($why, its own process)", $rc === 0);
}
foreach (['nosteps' => 'engine_steps not there', 'raisefail' => 'the step\'s write fails'] as $md => $why) {   // its own process and a fresh table (EngineCase::ready is read once a run)
    $pdo->exec('DROP TABLE IF EXISTS engine_steps'); $pdo->exec("DELETE FROM entities WHERE name LIKE 'Kayenta Welding%'"); $pdo->exec('DROP TABLE IF EXISTS support_tickets');   // each case's own ticket
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' ' . $md, $rc);
    $t("no step can be raised ($why): shown with a ticket (its own process)", $rc === 0);
}
// #339 r3 part 2c: "Is this also yours?" (IdentityOwner) and the identity ledger (IdentityLedger), its own process and fixtures
$pdo->exec('DROP TABLE IF EXISTS engine_steps');   // the raisefail case's broken table: owner-ledger-db makes its own
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/owner-ledger-db.php') . ' ' . escapeshellarg($app), $rc);
$t('the owner\'s question and the identity ledger (owner-ledger-db.php, its own process)', $rc === 0);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
