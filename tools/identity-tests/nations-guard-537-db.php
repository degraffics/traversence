<?php
// tools/identity-tests/nations-guard-537-db.php: #537 (sm-nations-guard-3; the Guard's advisories (a), (b), (c), move 3009; the CTO's,
// 3026 and 3062; R33, decisions/0066), after #510.
// (1) CrawlerIngest::upsertEntity writes a listing's point and its nation hold in one transaction (pointAndHold): its own when the
//     caller has none, else the caller's; a failed hold rolls the write back (no raw point on the land stored unheld); no DDL inside;
// (2) the Undo's "Editor who confirmed it" is a staff account data.nations allows (Nations::confirmers/confirmer), recorded as the
//     account; from a page a typed name or a disallowed account is refused in plain words;
// (3) the rollback of the check over stored pins, from a page, takes an incident ticket only (Nations::rollbackTicket: a support
//     ticket of category Issue or Alert), refused with why and the way forward; from the command line the Guard's Go stays the check.
// (4) #548 (sm-nations-page-access, move 3188; R14, decisions/0109): opening /admin/nations.php is its manifest section's (Local →
//     Nations, Nations::pageAllowed through Access), not Journeys::staffCan: the test Executive and the test Founder open it, an Editor
//     in Content opens it and can Undo, Sales staff and a member with no staff login can't, each refusal in plain words.
//   php nations-guard-537-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD on a loopback test database)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Nations.php")) { fwrite(STDERR, "usage: php nations-guard-537-db.php <app dir>\n"); exit(2); }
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


$refused = function (callable $f, string $word): array { try { $f(); return [false, 'no refusal']; } catch (InvalidArgumentException $x) { return [stripos($x->getMessage(), $word) !== false, $x->getMessage()]; } };
$named = fn (string $n): int => (int) $pdo->query('SELECT COUNT(*) FROM entities WHERE name = ' . $pdo->quote($n))->fetchColumn();
$src = 'https://www.hopi-nsn.gov/visit';
$away = fn () => $pdo->exec('RENAME TABLE nation_held_points TO nhp_away');
$back = fn () => $pdo->exec('RENAME TABLE nhp_away TO nation_held_points');
Nations::holdReady($pdo);   // made once, outside any transaction (holdReady's rule); later calls read the cached answer

echo "(1) upsertEntity: the point and its nation hold commit or roll back together\n";
$a = CrawlerIngest::upsertEntity($pdo, ['name' => 'Sipaulovi Crafts', 'address' => '10 Main St', 'zip' => '86039', 'latitude' => 35.9, 'longitude' => -110.3]);
$t('outside a transaction, on the land: written and held together, no raw point, no transaction left open', $a['action'] === 'created' && $pt((int) $a['entity_id']) === [null, null] && $heldN((int) $a['entity_id']) === 1 && !$pdo->inTransaction());
$away();   // the hold's write now fails (a crash between the point and its hold)
$e = ''; try { CrawlerIngest::upsertEntity($pdo, ['name' => 'Walpi Overlook Cafe', 'address' => '11 Main St', 'zip' => '86039', 'latitude' => 35.88, 'longitude' => -110.31]); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('a new listing on the land whose hold fails: the error is thrown', $e !== '', $e);
$t('… and the insert rolled back with it: no listing with a raw point left unheld (live code leaves it)', $named('Walpi Overlook Cafe') === 0 && !$pdo->inTransaction(), $named('Walpi Overlook Cafe'));
$z = CrawlerIngest::upsertEntity($pdo, ['name' => 'Winslow Feed Store', 'address' => '12 Main St', 'zip' => '86047', 'latitude' => 34.51, 'longitude' => -110.31]);
$t('off the land, the hold table away: written as found (no hold needed, so none can fail)', $pt((int) $z['entity_id']) === [34.51, -110.31] && !$pdo->inTransaction());
$e = ''; try { CrawlerIngest::upsertEntity($pdo, ['name' => 'Winslow Feed Store', 'address' => '12 Main St', 'zip' => '86047', 'latitude' => 35.95, 'longitude' => -110.25]); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('a re-crawl moving an unclaimed listing onto the land whose hold fails: thrown, and the update rolled back (its point as before)', $e !== '' && $pt((int) $z['entity_id']) === [34.51, -110.31] && !$pdo->inTransaction(), [$e, $pt((int) $z['entity_id'])]);
$pdo->beginTransaction();
$e = ''; try { CrawlerIngest::upsertEntity($pdo, ['name' => 'Mishongnovi Bakery', 'address' => '13 Main St', 'zip' => '86039']); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('in a caller\'s transaction (api/ingest.php, IntakeStager), the hold fails: thrown, the caller\'s transaction still open for its rollback', $e !== '' && $pdo->inTransaction(), $e);
$rb = ''; try { $pdo->rollBack(); } catch (Throwable $x) { $rb = $x->getMessage(); }
$t('… the caller\'s rollback works and leaves nothing', $rb === '' && $named('Mishongnovi Bakery') === 0, $rb);
$back();
$pdo->beginTransaction();
$c = CrawlerIngest::upsertEntity($pdo, ['name' => 'Shipaulovi Pottery', 'address' => '14 Main St', 'zip' => '86039', 'latitude' => 35.86, 'longitude' => -110.4]);
$t('in a caller\'s transaction: upsertEntity opens none of its own (its writes are the caller\'s)', $pdo->inTransaction() && $heldN((int) $c['entity_id']) === 1);
$pdo->rollBack();
$t('… the caller rolls back: neither the listing nor its hold is left', $named('Shipaulovi Pottery') === 0 && (int) $pdo->query('SELECT COUNT(*) FROM nation_held_points WHERE ABS(lat - 35.86) < 0.00001 AND ABS(lon + 110.4) < 0.00001')->fetchColumn() === 0);
$pdo->beginTransaction();
$c2 = CrawlerIngest::upsertEntity($pdo, ['name' => 'Shipaulovi Pottery', 'address' => '14 Main St', 'zip' => '86039', 'latitude' => 35.86, 'longitude' => -110.4]);
$pdo->commit();
$t('… or commits: both are there', $named('Shipaulovi Pottery') === 1 && $heldN((int) $c2['entity_id']) === 1 && $pt((int) $c2['entity_id']) === [null, null]);
$n0 = CrawlerIngest::upsertEntity($pdo, ['name' => 'No Point Yet', 'address' => '', 'zip' => '99999']);
$t('no point written (no ZIP middle either): the write alone, nothing held, no transaction left open', $pt((int) $n0['entity_id']) === [null, null] && $heldN((int) $n0['entity_id']) === 0 && !$pdo->inTransaction());

echo "(2) who confirmed an Undo: a staff account data.nations allows, recorded as the account\n";
$pdo->exec('DROP TABLE IF EXISTS staff_accounts');
$pdo->exec("CREATE TABLE staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, staff_id VARCHAR(12) NULL, name VARCHAR(100) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', level VARCHAR(20) NULL, department VARCHAR(8) NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', email VARCHAR(190) NOT NULL DEFAULT '', user_id INT NULL, assists INT NULL)");
$acct = function (string $name, string $level, string $dep, string $status = 'active', string $email = '') use ($pdo): int {
    $pdo->prepare('INSERT INTO staff_accounts (staff_id, name, role, level, department, status, email) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([null, $name, 'general', $level, $dep, $status, $email ?: strtolower(str_replace(' ', '.', $name)) . '@traversence.com']);
    $id = (int) $pdo->lastInsertId(); $pdo->exec(sprintf("UPDATE staff_accounts SET staff_id = 'TRV-%04d' WHERE id = %d", $id, $id)); return $id; };
$ed = $acct('Ed Itor', 'editor', 'con'); $dir = $acct('Dana Director', 'director', 'con'); $ex = $acct('Eve Exec', 'executive', 'fin'); $fo = $acct('Faye Founder', 'founder', '');
$ops = $acct('Omar Ops', 'manager', 'ops'); $stf = $acct('Sam Staff', 'staff', 'con'); $cr = $acct('Cora Creator', 'creator', 'con'); $as = $acct('Ann Assist', 'assistant', '');
$gone = $acct('Ended Editor', 'editor', 'con', 'ended'); $tst = $acct('Test Editor', 'editor', 'con', 'active', 'check+staff-editor@traversence.com');
$ids = array_map(fn ($c) => $c['id'], Nations::confirmers($pdo)); sort($ids);
$want = [$ed, $dir, $ex, $fo]; sort($want);
$t('confirmers: an Editor or above in Content, an Executive, the Founder; never a Manager outside Content, Staff, a Content Creator, an Assistant, an ended or a test login', $ids === $want, $ids);
$lab = array_values(array_filter(Nations::confirmers($pdo), fn ($c) => $c['id'] === $ed))[0]['label'] ?? '';
$t('… each named in plain words with its level and its staff ID', $lab === sprintf('Ed Itor · Editor · Content (TRV-%04d)', $ed), $lab);
$t('confirmer: by \'7\' or \'staff:7\'; null for an account that can\'t confirm, or for typed words', Nations::confirmer($pdo, (string) $ed)['id'] === $ed && Nations::confirmer($pdo, "staff:$ed")['id'] === $ed
   && Nations::confirmer($pdo, "staff:$ops") === null && Nations::confirmer($pdo, "staff:$gone") === null && Nations::confirmer($pdo, 'Ed Itor') === null);
$u1 = $mk('Polacca Arts', 35.84, -110.38); Nations::guardNow($pdo, $u1, 'api/ingest.php'); $h1 = (int) $held($u1)['id'];
$u2 = $mk('Sichomovi Jewelry', 35.83, -110.37); Nations::guardNow($pdo, $u2, 'api/ingest.php'); $h2 = (int) $held($u2)['id'];
Nations::$webTest = true; Access::actAs('manager', 'con');
[$ok, $w] = $refused(fn () => Nations::undoHold($pdo, $h1, 'Ed Itor (staff #' . $ed . ')', 'editor', '537', 'off-land', 'Ed Itor', $src), 'Choose who confirmed it');
$t('from a page, a typed name is refused in plain words (who can be picked), nothing changes', $ok && str_contains($w, 'Editor in Content') && $pt($u1) === [null, null], $w);
[$ok, $w] = $refused(fn () => Nations::undoHold($pdo, $h1, 'x', 'editor', '537', 'off-land', "staff:$ops", $src), 'Choose who confirmed it');
$t('… an account data.nations doesn\'t allow (a Manager in Operations) is refused too', $ok && $pt($u1) === [null, null], $w);
$line = Nations::undoHold($pdo, $h1, 'Ed Itor (staff #' . $ed . ')', 'editor', '#537', 'off-land', "staff:$ed", $src);
$cb = $pdo->query("SELECT confirmed_by FROM nation_held_points WHERE id = $h1")->fetchColumn();
$t('… an allowed account: undone, the account recorded (name, level and staff ID), not a typed name', $pt($u1) === [35.84, -110.38] && $cb === $lab, [$cb, $pt($u1)]);
$t('… and the line names it', str_contains($line, $lab) && str_contains($line, '#537'), $line);
Access::actAs(null); Nations::$webTest = null;
[$ok, $w] = $refused(fn () => Nations::undoHold($pdo, $h2, 'a session', 'privacy-guard', '537', 'off-land', "staff:$stf", $src, 'move 3009'), 'Choose who confirmed it');
$t('from the command line, an account number that can\'t confirm is refused', $ok && $pt($u2) === [null, null], $w);
Nations::undoHold($pdo, $h2, 'a session', 'privacy-guard', '537', 'nation-opens', (string) $dir, $src, 'move 3009');
$t('… an allowed account number is recorded as the account', $pdo->query("SELECT confirmed_by FROM nation_held_points WHERE id = $h2")->fetchColumn() === sprintf('Dana Director · Director · Content (TRV-%04d)', $dir));

echo "(3) the rollback of the check over stored pins: incident tickets only\n";
$pdo->exec('DROP TABLE IF EXISTS support_tickets');
$w1 = $mk('Old Oraibi Stand', 35.79, -110.36); Nations::guardNow($pdo, $w1, Nations::WALK);
$w2 = $mk('Hano Pottery', 35.8, -110.35); Nations::guardNow($pdo, $w2, Nations::WALK);
$open = fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM nation_held_points WHERE source = 'walk1' AND undone_at IS NULL")->fetchColumn();
$before = $open();
Nations::$webTest = true; Access::actAs('manager', 'con');
[$ok, $w] = $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'Ed Itor', '901', 'editor'), 'isn\'t in the support queue');
$t('from a page with no support queue yet: refused, with the way forward, nothing put back', $ok && str_contains($w, 'category Issue') && $open() === $before && $before >= 2, [$w, $before]);
$pdo->exec('CREATE TABLE support_tickets (id INT UNSIGNED NOT NULL PRIMARY KEY, category VARCHAR(12) NOT NULL)');
$pdo->exec("INSERT INTO support_tickets VALUES (901, 'Issue'), (902, 'Alert'), (903, 'Request'), (904, 'Question')");
[$ok, $w] = $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'Ed Itor', '#903', 'editor'), 'is a Request, not an incident');
$t('… a Request ticket: refused in plain words (incident only; use Undo for one pin), nothing put back', $ok && str_contains($w, 'its Undo') && $open() === $before && $pt($w1) === [null, null], $w);
[$ok, $w] = $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'Ed Itor', '904', 'editor'), 'is a Question, not an incident');
$t('… a Question: refused the same', $ok && $open() === $before, $w);
[$ok, $w] = $refused(fn () => Nations::undoSource($pdo, Nations::WALK, 'Ed Itor', '999', 'editor'), 'isn\'t in the support queue');
$t('… a number the queue hasn\'t got: refused', $ok && $open() === $before, $w);
$t('rollbackTicket: Issue and Alert are incidents', Nations::rollbackTicket($pdo, '901') === [true, ''] && Nations::rollbackTicket($pdo, '#902') === [true, ''] && Nations::rollbackTicket($pdo, '903')[0] === false);
[$n, $left] = Nations::undoSource($pdo, Nations::WALK, 'Ed Itor', '#901', 'editor');
$t('… an Issue ticket: rolled back, each row marked with the ticket', $n === $before && $open() === 0 && $pt($w1) === [35.79, -110.36] && $pdo->query("SELECT undo_ticket FROM nation_held_points WHERE entity_id = $w1")->fetchColumn() === '901', [$n, $left]);
Access::actAs(null); Nations::$webTest = null;
Nations::guardNow($pdo, $w1, 'ingest');   // held again by the next machine write (never an exemption)
[$n2] = Nations::undoSource($pdo, Nations::WALK, 'a session', '903', 'privacy-guard', 'move 3009');
$t('from the command line the Guard\'s recorded Go on the ticket is the check (unchanged): put back', $n2 === 1 && $pt($w1) === [35.79, -110.36], $n2);

echo "(4) #548: who opens the Nations page (its manifest section, Local → Nations, through Access)\n";
// a staff session as StaffLogin::inSession gives it (asTest's marks for the test logins), set where Access reads it
$as = function (?array $s) { $r = new ReflectionClass('Access'); foreach (['staff' => $s, 'loaded' => true, 'failed' => false, 'rules' => null] as $k => $v) { $p = $r->getProperty($k); $p->setAccessible(true); $p->setValue(null, $v); } };
$row = function (int $id) use ($pdo): array { return $pdo->query("SELECT * FROM staff_accounts WHERE id = $id")->fetch(PDO::FETCH_ASSOC); };
$tEx = $acct('Test Executive', 'executive', '', 'active', 'check+staff-executive@traversence.com');
$tFo = $acct('Test Founder', 'founder', '', 'active', 'check+staff-founder@traversence.com'); $pdo->exec("UPDATE staff_accounts SET role = 'owner' WHERE id = $tFo");
$pdo->exec("UPDATE staff_accounts SET role = 'owner' WHERE id = $fo");   // the Founder's own login: staff logins are enforced (decisions/0100)
$sal = $acct('Sal Sales', 'staff', 'sal');
Access::actAs(null); Access::$cliTest = false; Nations::$webTest = true; $_SERVER['REQUEST_URI'] = '/admin/nations.php?held=1';
$as($row($tEx) + ['tv_test' => true]);
$t('the test Executive opens it (moves 3182: it saw "Staff only")', Nations::pageAllowed() === [true, ''], Nations::pageAllowed());
$t('… and Undo is open to it (data.nations)', Nations::undoAllowed('editor') === [true, ''], Nations::undoAllowed('editor'));
$as(array_merge($row($tFo), ['tv_test' => true, 'tv_test_founder' => true, 'tv_founder_reads' => true]));
$t('the test Founder on a read (a live read\'s GET) opens it (move 3183)', Nations::pageAllowed() === [true, ''], Nations::pageAllowed());
$as(array_merge($row($tFo), ['tv_test' => true, 'tv_test_founder' => true, 'role' => 'general']));
$t('… and off a read (an Executive with no owner\'s powers) still opens it', Nations::pageAllowed() === [true, ''], Nations::pageAllowed());
$as($row($ed));
$t('an Editor in Content opens it', Nations::pageAllowed() === [true, ''], Nations::pageAllowed());
$t('… and may Undo (data.nations: an Editor in Content)', Nations::undoAllowed('editor') === [true, '']);
$u3 = $mk('Walpi Kachina House', 35.82, -110.39); Nations::guardNow($pdo, $u3, 'api/ingest.php'); $h3 = (int) $held($u3)['id'];
$line = Nations::undoHold($pdo, $h3, 'Ed Itor (staff #' . $ed . ')', 'editor', '#548', 'off-land', "staff:$ed", $src);
$t('… and its Undo from the page puts the raw point back, the account recorded', $pt($u3) === [35.82, -110.39] && str_contains($line, '#548') && $pdo->query("SELECT confirmed_by FROM nation_held_points WHERE id = $h3")->fetchColumn() === $lab, [$pt($u3), $line]);
$as($row($stf));
[$okS] = Nations::pageAllowed(); [$okSU, $whyU] = Nations::undoAllowed('editor');
$t('Staff in Content open it, and Undo stays greyed with its plain reason', $okS && !$okSU && str_contains($whyU, 'Needs a Manager or above in Content'), $whyU);
$as($row($sal));
[$ok, $why] = Nations::pageAllowed();
$t('Staff in Sales can\'t open it: the reason in plain words (the section\'s tool\'s rule)', !$ok && $why === 'Needs Staff in Operations or Content', $why);
$as(null);
[$ok, $why] = Nations::pageAllowed();
$t('a member with no staff login can\'t open it (never read as every module): sign in with a staff login', !$ok && $why === 'Sign in with your staff login first', $why);
$as($row($ops));
$t('a Manager in Operations (Local is Operations\' too) opens it, with no Undo (data.nations is Content\'s)', Nations::pageAllowed() === [true, ''] && !Nations::undoAllowed('editor')[0]);
$as(null); Access::$cliTest = null; Nations::$webTest = null; unset($_SERVER['REQUEST_URI']);
$r = new ReflectionClass('Access'); $p = $r->getProperty('loaded'); $p->setAccessible(true); $p->setValue(null, false);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
