<?php
// tools/identity-tests/variants-db.php: #339 r2, resolve() reads a public place for the containment rule (Guard moves 1270, 1273):
// either listing's kind, the find's point and the twin's stored point inside a nation's shape; a read that can't answer holds.
// Guard move 1278: nation_shapes with no rows is not loaded (held), and with no point anywhere containment is held.
// Guard move 1287: held means 'maybe' (never 'same' or 'covered'), so the import paths and fold() inherit it.
// Release & QA move 1306, CTO: the ingest's step names the hidden listing; Keep apart shows it (any other twin queued, never
// merged); Merge onto it shows it; a lead keeps it hidden and the call reopens the step; one pair is one step whoever raises it;
// a step that can't be raised (engine_steps not ready, or its write fails) leaves the listing shown, as live, with a ticket.
//   mariadb < tools/release-b-tests/schema.sql, then the identity columns and tables (README), then
//   php variants-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $mode = $argv[2] ?? '';
if (!is_file("$app/lib/ListingIdentity.php")) { fwrite(STDERR, "usage: php variants-db.php <app dir>\n"); exit(2); }
require "$app/lib/Database.php"; require "$app/lib/ListingIdentity.php"; require "$app/lib/crawler/AutoImport.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
// held (Guard 1287, Release & QA 1291): the pair is found, its hit marked held, never exact (never merged by itself); its kind
// is live's, so an import still attaches to the listing ($attach: same or covered, as CrawlerIngest, IntakeStager::approve,
// NpiBulk and OpenLoads read it) and no duplicate is made
$held = fn (array $r, int $id) => $r['id'] === $id && !empty($r['hits'][0]['held']) && !$r['exact'];
$attach = fn (array $r) => in_array($r['kind'], ['same', 'covered'], true);
$pdo->exec('CREATE TABLE IF NOT EXISTS categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec("INSERT IGNORE INTO categories VALUES (901, 'Government & Public Services', NULL), (902, 'Courts', 901), (903, 'Food', NULL)");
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
foreach (['nosteps' => 'engine_steps not there', 'raisefail' => 'the step\'s write fails'] as $md => $why) {   // its own process and a fresh table (EngineCase::ready is read once a run)
    $pdo->exec('DROP TABLE IF EXISTS engine_steps'); $pdo->exec("DELETE FROM entities WHERE name LIKE 'Kayenta Welding%'"); $pdo->exec('DROP TABLE IF EXISTS support_tickets');   // each case's own ticket
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($app) . ' ' . $md, $rc);
    $t("no step can be raised ($why): shown with a ticket (its own process)", $rc === 0);
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
