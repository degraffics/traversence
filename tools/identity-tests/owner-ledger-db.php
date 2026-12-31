<?php
// tools/identity-tests/owner-ledger-db.php: #339 r3 part 2c, on MariaDB. "Is this also yours?" (IdentityOwner): a claimed
// listing's owner is asked about an unclaimed, shown twin off a nation's land with a point, never about a pair on a
// nation's land, at a public place, with no point, a listing held hidden or another owner's listing; Yes, No and Not sure
// each do what they say and each can be undone while our team hasn't answered since; the question no longer standing is
// withdrawn; the backfill asks once. The identity ledger (IdentityLedger): joins grouped by run, Undo this run, the
// read-only preview changes nothing, a load's recheck writes the event line, words carry no record numbers. r3d's fix:
// Run now passes only the check's own daily switch (a master, W2 or Control Board pause holds and says why, R&QA 1515),
// the owner's Undo closes after 30 days on the server too, an answered card leaves once the pair is held (Guard 1519);
// the preview writes nothing even over unkeyed rows that clash on the guard, and Run now's seconds hold inside a run (CTO 1524).
//   mariadb < tools/release-b-tests/schema.sql && mariadb < handoffs/339-r2/bench.sql, then
//   php owner-ledger-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD); variants-db.php runs it too
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/IdentityOwner.php")) { echo "FAIL  the release's IdentityOwner.php is there\n\n0 passed, 1 failed\n"; exit(1); }
require "$app/lib/Database.php"; require "$app/lib/ListingIdentity.php"; require "$app/lib/IdentityOwner.php"; require "$app/lib/IdentityLedger.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
$pdo->exec("CREATE TABLE IF NOT EXISTS engine_steps (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40), ref VARCHAR(120), title VARCHAR(500), data LONGTEXT, value INT, status VARCHAR(20), answer VARCHAR(500) NULL, done_by INT NULL, assigned_to INT NULL, opened_at DATETIME, updated_at DATETIME, done_at DATETIME NULL, UNIQUE KEY (kind, ref))");
$pdo->exec('CREATE TABLE IF NOT EXISTS categories (id INT PRIMARY KEY, name VARCHAR(80), parent_id INT NULL)');
$pdo->exec("INSERT IGNORE INTO categories VALUES (901, 'Government & Public Services', NULL), (902, 'Courts', 901), (903, 'Food', NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS nations (id INT PRIMARY KEY)'); $pdo->exec('CREATE TABLE IF NOT EXISTS nation_decision_log (id INT PRIMARY KEY)');
$pdo->exec('CREATE TABLE IF NOT EXISTS nation_shapes (name VARCHAR(120), rings LONGTEXT, min_lat DOUBLE, max_lat DOUBLE, min_lon DOUBLE, max_lon DOUBLE)');
$pdo->exec('DELETE FROM nation_shapes');
$pdo->prepare('INSERT INTO nation_shapes VALUES (?, ?, 35.7, 36.0, -110.6, -110.2)')->execute(['Hopi Reservation', json_encode([[[-110.6, 35.7], [-110.2, 35.7], [-110.2, 36.0], [-110.6, 36.0], [-110.6, 35.7]]])]);
$zip = 85700;
$mk = function (string $n, string $status, string $ph, string $ad, ?float $lat = 34.2, ?float $lng = -110.0, int $cat = 903, string $z = '') use ($pdo, &$zip): int {
    $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, latitude, longitude) VALUES (?, ?, ?, 'ai_crawler', ?, ?, ?)")->execute([$n, $z ?: (string) $zip, $status, $cat, $lat, $lng]);
    $id = (int) $pdo->lastInsertId();
    foreach (['phone' => $ph, 'address' => $ad, 'city' => 'Show Low', 'state' => 'AZ'] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')->execute([$id, $k, json_encode($v)]);
    ListingIdentity::writeKeys($pdo, $id);
    return $id;
};
// one pair per ZIP, so each pair's town share is its own
$pair = function (string $n, string $sa, string $sb, ?float $lat = 34.2, ?float $lng = -110.0, int $cat = 903) use ($mk, &$zip): array {
    $zip++; $ph = '928-555-' . str_pad((string) ($zip % 10000), 4, '0', STR_PAD_LEFT);
    return [$mk($n, $sa, $ph, $zip . ' Deuce of Clubs', $lat, $lng, $cat), $mk($n, $sb, $ph, $zip . ' Deuce of Clubs', $lat, $lng, $cat)];
};
$ref = fn (int $a, int $b) => 'pair:' . min($a, $b) . ':' . max($a, $b);
$owner = fn (int $a, int $b) => EngineCase::find($pdo, IdentityOwner::KIND, $ref($a, $b));
$team = fn (int $a, int $b) => EngineCase::find($pdo, 'identity', $ref($a, $b));
$shown = fn (int $id): bool => (string) $pdo->query('SELECT is_suppressed FROM entities WHERE id = ' . $id)->fetchColumn() === '0';
$verdict = fn (int $a, int $b) => ListingIdentity::verdict($pdo, $a, $b);
$noNum = fn (string $s): bool => !preg_match('/#\d|\b\d{3,}\b(?! Deuce)/', $s);

// --- asked: a claimed listing and an unclaimed twin, off the land, with a point
[$own, $twin] = $pair('Show Low Bakery', 'claimed-unverified', 'unclaimed');
ListingIdentity::recheckTick($pdo, [$own, $twin], true);
$o = $owner($own, $twin); $tm = $team($own, $twin);
$t('a claimed pair: our team\'s step and the owner\'s question, both open', $tm && $tm['status'] === 'open' && $o && $o['status'] === 'open' && (int) $o['data']['owner'] === $own && (int) $o['data']['other'] === $twin, [$tm['status'] ?? null, $o]);
$t('the owner\'s question isn\'t in our team\'s case (EngineCase::open)', !array_filter(EngineCase::open($pdo, 2000), fn ($r) => $r['kind'] === IdentityOwner::KIND));
$t('our team\'s step says its owner is asked too', str_contains(IdentityOwner::teamLine($pdo, $ref($own, $twin)), 'owner is asked too'));
$asks = IdentityOwner::asks($pdo, $own);
$t('the card: one open question, the other listing\'s public name, street address and town, no record numbers', count($asks) === 1 && $asks[0]['state'] === 'open' && $asks[0]['other']['name'] === 'Show Low Bakery' && $asks[0]['other']['town'] === 'Show Low, AZ' && str_contains($asks[0]['other']['address'], 'Deuce of Clubs'), $asks);
$t('the unclaimed listing\'s side has no card', IdentityOwner::asks($pdo, $twin) === []);
$sid = $asks[0]['step'];

// --- never asked
[$ha, $hb] = $pair('Second Mesa Trading', 'claimed-unverified', 'unclaimed', 35.84, -110.5);
ListingIdentity::recheckTick($pdo, [$ha, $hb], true);
$t('on a nation\'s land: our team\'s step only, the owner is never asked', $team($ha, $hb) && !$owner($ha, $hb) && IdentityOwner::asks($pdo, $ha) === []);
[$pa, $pb] = $pair('Navajo County Court', 'claimed-unverified', 'unclaimed', 34.2, -110.0, 902);
ListingIdentity::recheckTick($pdo, [$pa, $pb], true);
$t('a public place: never asked', $team($pa, $pb) && !$owner($pa, $pb));
[$na, $nb] = $pair('Pinedale Feed', 'claimed-unverified', 'unclaimed', null, null);
ListingIdentity::recheckTick($pdo, [$na, $nb], true);
$t('no map point anywhere: never asked', $team($na, $nb) && !$owner($na, $nb));
[$ca, $cb] = $pair('Linden Hardware', 'claimed-unverified', 'verified');
ListingIdentity::recheckTick($pdo, [$ca, $cb], true);
$t('both claimed (another owner\'s listing): our team only', $team($ca, $cb) && !$owner($ca, $cb));
[$xa, $xb] = $pair('Lakeside Diner', 'claimed-unverified', 'unclaimed');
$pdo->exec('UPDATE entities SET is_suppressed = 1 WHERE id = ' . $xb);
EngineCase::raise($pdo, 'identity', $ref($xa, $xb), 'held for our team', ['a' => $xa, 'b' => $xb, 'hidden' => $xb]);
$xo = $owner($xa, $xb);   // with the database guard on, the second listing's write raised the pair before it was hidden
$t('a twin held hidden for our team: never shown to the owner (a question asked before it was hidden is withdrawn)', IdentityOwner::asks($pdo, $xa) === [] && (!$xo || ($owner($xa, $xb)['status'] === 'done' && str_starts_with((string) $owner($xa, $xb)['answer'], 'withdrawn'))), $xo);

// --- Yes, and its Undo
$r = IdentityOwner::answer($pdo, $own, $sid, 'yes', 7);
$m = (int) $pdo->query('SELECT id FROM identity_merges WHERE drop_id = ' . $twin . ' AND undone_at IS NULL')->fetchColumn();
$t('Yes: the twin is folded into the owner\'s listing (hidden, its link opens theirs), logged with Undo', $m > 0 && !$shown($twin) && $shown($own) && $verdict($own, $twin) === 'same' && $noNum($r), $r);
$t('Yes: our team\'s step and the owner\'s question are answered', $team($own, $twin)['status'] === 'done' && $owner($own, $twin)['status'] === 'done');
$asks = IdentityOwner::asks($pdo, $own);
$t('the card shows the answer with Undo', count($asks) === 1 && $asks[0]['state'] === 'yes' && $asks[0]['undo'], $asks);
$g = IdentityLedger::groups($pdo);
$t('the ledger: the owner\'s join is its own entry, a person\'s, in plain words', $g && (int) $g[0]['merges'][0]['id'] === $m && $g[0]['run'] === 0 && $g[0]['by'] === 'person' && $noNum($g[0]['merges'][0]['why']), $g[0] ?? null);
$t('answering again is refused', (function () use ($pdo, $own, $sid) { try { IdentityOwner::answer($pdo, $own, $sid, 'no', 7); return false; } catch (InvalidArgumentException $x) { return str_contains($x->getMessage(), 'Undo'); } })());
$r = IdentityOwner::answer($pdo, $own, $sid, 'undo', 7);
$t('Undo of Yes: the twin is shown again, the pair back with our team, both questions open again', $shown($twin) && $verdict($own, $twin) === 'queue' && $team($own, $twin)['status'] === 'open' && $owner($own, $twin)['status'] === 'open' && empty($owner($own, $twin)['data']['merge']), [$r, $verdict($own, $twin)]);
$t('Undo of Yes: the join is undone in the ledger', $pdo->query('SELECT undone_at IS NOT NULL FROM identity_merges WHERE id = ' . $m)->fetchColumn() == 1);

// --- No, and its Undo; our team answering since
$r = IdentityOwner::answer($pdo, $own, $sid, 'no', 7);
$t('No: kept apart for good, both shown, both steps answered', $verdict($own, $twin) === 'different' && $shown($twin) && $team($own, $twin)['status'] === 'done' && $owner($own, $twin)['status'] === 'done', $r);
$t('No: the recheck never offers them again', ListingIdentity::recheckTick($pdo, [$own, $twin], true)['queued'] === 0 && $team($own, $twin)['status'] === 'done');
IdentityOwner::answer($pdo, $own, $sid, 'undo', 7);
$t('Undo of No: the pair back with our team, both questions open', $verdict($own, $twin) === 'queue' && $team($own, $twin)['status'] === 'open' && $owner($own, $twin)['status'] === 'open');
IdentityOwner::answer($pdo, $own, $sid, 'no', 7);
$pdo->prepare("UPDATE engine_steps SET answer = 'Kept apart' WHERE id = ?")->execute([(int) $team($own, $twin)['id']]);   // our team answered since
$asks = IdentityOwner::asks($pdo, $own);
$t('our team answered since: Undo is greyed with why', $asks && !$asks[0]['undo'] && str_contains($asks[0]['why_not'], 'Our team'), $asks);
$t('…and refused if sent anyway', (function () use ($pdo, $own, $sid) { try { IdentityOwner::answer($pdo, $own, $sid, 'undo', 7); return false; } catch (InvalidArgumentException $x) { return true; } })());

// --- Not sure, and its Undo
[$ua, $ub] = $pair('Snowflake Florist', 'claimed-unverified', 'unclaimed');
ListingIdentity::recheckTick($pdo, [$ua, $ub], true);
$us = (int) $owner($ua, $ub)['id'];
IdentityOwner::answer($pdo, $ua, $us, 'unsure', 7);
$t('Not sure: the owner\'s question answered, our team\'s step still open, nothing changed', $owner($ua, $ub)['status'] === 'done' && $team($ua, $ub)['status'] === 'open' && $shown($ub) && $verdict($ua, $ub) === 'queue' && str_contains(IdentityOwner::teamLine($pdo, $ref($ua, $ub)), 'isn\'t sure'));
IdentityOwner::answer($pdo, $ua, $us, 'undo', 7);
$t('Undo of Not sure: asked again', $owner($ua, $ub)['status'] === 'open');
$t('another business\'s question is refused', (function () use ($pdo, $ca, $us) { try { IdentityOwner::answer($pdo, $ca, $us, 'yes', 7); return false; } catch (InvalidArgumentException $x) { return true; } })());
$t('an answer that isn\'t one is refused', (function () use ($pdo, $ua, $us) { try { IdentityOwner::answer($pdo, $ua, $us, 'maybe', 7); return false; } catch (InvalidArgumentException $x) { return true; } })());
$pdo->exec("UPDATE entities SET status = 'verified' WHERE id = " . $ub);   // the other listing was claimed meanwhile
$t('the other listing claimed since: the question is withdrawn, not shown', IdentityOwner::asks($pdo, $ua) === [] && $owner($ua, $ub)['status'] === 'done' && str_starts_with((string) $owner($ua, $ub)['answer'], 'withdrawn'));

// --- the backfill: steps raised before owners were asked
[$ba, $bb] = $pair('Taylor Saddlery', 'claimed-unverified', 'unclaimed');
ListingIdentity::recheckTick($pdo, [$ba, $bb], true);
$pdo->prepare('DELETE FROM engine_steps WHERE kind = ? AND ref = ?')->execute([IdentityOwner::KIND, $ref($ba, $bb)]);
$n1 = IdentityOwner::backfill($pdo); $n2 = IdentityOwner::backfill($pdo);
$t('the backfill asks an open step\'s owner once (safe twice)', $n1 >= 1 && $owner($ba, $bb) && $owner($ba, $bb)['status'] === 'open' && $n2 === 0, [$n1, $n2]);

// --- the ledger: a run's joins, Undo this run
$zip++; $z = (string) $zip;
$ga = $mk('Heber Tire', 'unclaimed', '928-555-7001', '1 Heber Rd', 34.2, -110.0, 903, $z); $gb = $mk('Heber Tire', 'unclaimed', '928-555-7001', '1 Heber Rd', 34.2, -110.0, 903, $z);
$gc = $mk('Heber Pizza', 'unclaimed', '928-555-7002', '2 Heber Rd', 34.2, -110.0, 903, $z); $gd = $mk('Heber Pizza', 'unclaimed', '928-555-7002', '2 Heber Rd', 34.2, -110.0, 903, $z);
for ($i = 0; $i < 40; $i++) $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, entity_type) VALUES (?, ?, 'unclaimed', 'ai_crawler', 903, 'merchant')")->execute(['Heber filler ' . $i, $z]);   // a town big enough for two merges a day
$before = (int) $pdo->query('SELECT COUNT(*) FROM identity_merges')->fetchColumn(); $steps0 = (int) $pdo->query('SELECT COUNT(*) FROM engine_steps')->fetchColumn();
$pdo->exec('UPDATE entities SET ident_checked_at = NULL WHERE id IN (' . implode(',', [$ga, $gb, $gc, $gd]) . ')');
$pv = IdentityLedger::preview($pdo, 1000);
$t('the preview finds the run\'s two joins', $pv['merge'] >= 2 && count(array_filter($pv['examples']['merge'], fn ($x) => $x[0] === 'Heber Tire' || $x[0] === 'Heber Pizza')) === 2, $pv);
$t('the preview changes nothing (no join, no step, nothing marked checked)', (int) $pdo->query('SELECT COUNT(*) FROM identity_merges')->fetchColumn() === $before && (int) $pdo->query('SELECT COUNT(*) FROM engine_steps')->fetchColumn() === $steps0 && $pdo->query("SELECT COUNT(*) FROM entities WHERE id IN ($ga, $gb) AND ident_checked_at IS NOT NULL")->fetchColumn() == 0 && $shown($ga) && $shown($gb));
$t('the preview\'s words carry no record numbers', !array_filter(array_merge(...array_values($pv['examples'])), fn ($x) => !$noNum($x[2])));
// the preview with listings that have no keys yet, two of them clashing on the database guard: still nothing written (CTO 1524 (2))
$zip++; $z = (string) $zip;
$raw = function (string $n, string $ph) use ($pdo, $z): int {   // as an old row: no ident keys (ident_at NULL)
    $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, latitude, longitude, entity_type) VALUES (?, ?, 'unclaimed', 'ai_crawler', 903, 34.2, -110.0, 'merchant')")->execute([$n, $z]);
    $id = (int) $pdo->lastInsertId();
    foreach (['phone' => $ph, 'address' => '4 Pinedale Rd', 'city' => 'Show Low', 'state' => 'AZ'] as $k => $v) $pdo->prepare('INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')->execute([$id, $k, json_encode($v)]);
    return $id;
};
$pdo->exec('UPDATE entities SET ident_live = NULL');   // the guard's unique key, as live has it (ListingIdentity's migration), on this bench for this case only
$pdo->exec('ALTER TABLE entities ADD UNIQUE KEY uq_ident_test (ident_live)');
$ka = $raw('Pinedale Grocery', '928-555-7401'); $kb = $raw('Pinedale Grocery', '928-555-7401'); $kc = $raw('Pinedale Claimed Grocery', '928-555-7401');
$pdo->exec("UPDATE entities SET status = 'claimed-unverified' WHERE id = " . $kc);
$keys0 = (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE ident_at IS NOT NULL")->fetchColumn(); $steps1 = (int) $pdo->query('SELECT COUNT(*) FROM engine_steps')->fetchColumn(); $pairs1 = (int) $pdo->query('SELECT COUNT(*) FROM identity_pairs')->fetchColumn();
$pv2 = IdentityLedger::preview($pdo, 1000);
$t('the preview reads the unkeyed twins (a clash the guard would raise)', count(array_filter($pv2['examples']['merge'] ?? [], fn ($x) => $x[0] === 'Pinedale Grocery')) + count(array_filter(array_merge(...array_values($pv2['examples'])), fn ($x) => $x[0] === 'Pinedale Grocery' || $x[1] === 'Pinedale Grocery')) >= 1, $pv2['examples']);
$t('…and writes nothing: no keys, no guard step, no owner\'s question, no pair', $pdo->query("SELECT COUNT(*) FROM entities WHERE id IN ($ka, $kb, $kc) AND ident_at IS NOT NULL")->fetchColumn() == 0 && (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE ident_at IS NOT NULL")->fetchColumn() === $keys0 && (int) $pdo->query('SELECT COUNT(*) FROM engine_steps')->fetchColumn() === $steps1 && (int) $pdo->query('SELECT COUNT(*) FROM identity_pairs')->fetchColumn() === $pairs1);
ListingIdentity::ensureKeys($pdo, $z);
$t('(the same rows keyed for real do clash: the guard raises its step, so the preview above was a real test)', (bool) $team($ka, $kb), [$ka, $kb]);
$pdo->exec("UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id IN ($ka, $kb, $kc)");
$pdo->exec('ALTER TABLE entities DROP KEY uq_ident_test');

$o2 = ListingIdentity::recheckTick($pdo, [$ga, $gb, $gc, $gd], true);
$g = IdentityLedger::groups($pdo);
$t('one run, two joins: one ledger entry with its run', $o2['merged'] === 2 && $g[0]['run'] > 0 && count($g[0]['merges']) === 2 && $g[0]['open'] === 2, [$o2, $g[0] ?? null]);
[$u, $l] = IdentityLedger::undoRun($pdo, (int) $g[0]['run'], 9);
$t('Undo this run: both joins undone, all four shown, the pairs kept apart', $u === 2 && $l === 0 && $shown($ga) && $shown($gb) && $shown($gc) && $shown($gd) && $verdict($ga, $gb) === 'different');
$t('Undo this run again: refused, in plain words', (function () use ($pdo, $g) { try { IdentityLedger::undoRun($pdo, (int) $g[0]['run'], 9); return false; } catch (InvalidArgumentException $x) { return str_contains($x->getMessage(), 'undone already'); } })());

// --- the run ledger's lines, in plain words
if (!method_exists('ListingIdentity', 'recheckNow')) echo "  --  a load's recheck on the event's line: skipped, part 2b (ListingIdentity::recheckNow) isn't under this build\n";
elseif (is_file("$app/lib/crawler/OpenLoads.php")) {
    require_once "$app/lib/crawler/OpenLoads.php";
    $la = $mk('Clay Springs Market', 'unclaimed', '928-555-7101', '9 Clay Rd'); $lb = $mk('Clay Springs Market', 'unclaimed', '928-555-7101', '9 Clay Rd');
    $pdo->exec("DELETE FROM search_index_state WHERE k = 'identity:last_event'");
    $run0 = IdentityLedger::lines($pdo)['run'];
    $pdo->exec("UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id IN ($la, $lb)");
    OpenLoads::recheck($pdo, [$la, $lb]);   // the recheck is switched off on this bench: an event's way (recheckNow), not the daily run's
    $ln = IdentityLedger::lines($pdo);
    $t('a load\'s recheck goes the event\'s way: the daily line untouched, and switched off its listings go first in the next run\'s line', $ln['run'] === $run0 && $pdo->query("SELECT COUNT(*) FROM entities WHERE id IN ($la, $lb) AND ident_checked_at IS NULL")->fetchColumn() == 2, $ln);
    ListingIdentity::recheckNow($pdo, [$la, $lb], 'load', true);
    $ln = IdentityLedger::lines($pdo);
    $t('a load\'s check writes the event line, by a load, in plain words', ($ln['event']['by'] ?? '') === 'load' && (int) $ln['event']['merged'] === 1 && IdentityLedger::byWords('load') === 'a load from our open-data sources' && $ln['run'] === $run0, $ln);
}
$t('a run line in plain words', IdentityLedger::say(['checked' => 3, 'merged' => 1, 'queued' => 2, 'why' => 'Stopped at #12.']) === '3 listings checked, 1 joined as one, 2 to our team. Stopped at.');
$t('a ledger why without record numbers', IdentityLedger::plain('Shown again as a twin of #123 (same phone)') === 'Shown again as a twin (same phone)');
$t('the audit\'s line in plain words', $noNum(IdentityLedger::auditWords(['read' => 2, 'undone' => 1, 'failed' => 0, 'done' => true])));

// --- the owner's Undo closes after DAYS days, on the server too (Release & QA 1515 (2))
[$xa, $xb] = $pair('Lakeside Hardware', 'claimed-unverified', 'unclaimed');
ListingIdentity::recheckTick($pdo, [$xa, $xb], true);
$xs = (int) $owner($xa, $xb)['id'];
IdentityOwner::answer($pdo, $xa, $xs, 'no', 7);
$pdo->exec('UPDATE engine_steps SET done_at = UTC_TIMESTAMP() - INTERVAL 29 DAY WHERE id = ' . $xs);
$asks = IdentityOwner::asks($pdo, $xa);
$t('29 days after No: the card still offers Undo', count($asks) === 1 && $asks[0]['undo'], $asks);
$pdo->exec('UPDATE engine_steps SET done_at = UTC_TIMESTAMP() - INTERVAL 31 DAY WHERE id = ' . $xs);
$t('31 days after No: off the card', IdentityOwner::asks($pdo, $xa) === []);
$t('31 days after No: Undo sent anyway is refused, with a way forward (Help)', (function () use ($pdo, $xa, $xs) { try { IdentityOwner::answer($pdo, $xa, $xs, 'undo', 7); return false; } catch (InvalidArgumentException $x) { return str_contains($x->getMessage(), '30 days') && str_contains($x->getMessage(), 'Help'); } })());
$t('…and nothing changed: still two listings, kept apart', $verdict($xa, $xb) === 'different' && $owner($xa, $xb)['status'] === 'done');

// --- an answered card leaves when the pair is later held (a nation's land; Guard 1519 (1))
[$na, $nb] = $pair('Pinetop Feed', 'claimed-unverified', 'unclaimed');
ListingIdentity::recheckTick($pdo, [$na, $nb], true);
IdentityOwner::answer($pdo, $na, (int) $owner($na, $nb)['id'], 'unsure', 7);
$t('Not sure: on the card with Undo', count(IdentityOwner::asks($pdo, $na)) === 1);
$pdo->exec("UPDATE entities SET latitude = 35.84, longitude = -110.5 WHERE id = " . $nb);   // the other listing now reads as on a nation's land
$t('the other listing later on a nation\'s land: its name and address leave the owner\'s card', IdentityOwner::asks($pdo, $na) === []);

// --- the preview counts an owner's question by the run's own test (Guard 1519 (2))
[$wa, $wb] = $pair('Linden Saddle', 'claimed-unverified', 'unclaimed');
$t('wouldAsk: a claimed listing and a shown twin', IdentityOwner::wouldAsk($pdo, $wa, $wb));
$pdo->prepare("INSERT INTO entity_metadata (entity_id, meta_key, meta_value, created_at, updated_at) VALUES (?, 'same_as', ?, NOW(), NOW())")->execute([$wb, json_encode(['id' => $wa])]);
$t('wouldAsk: not once the twin is the same as another (parties()\'s same_as test)', !IdentityOwner::wouldAsk($pdo, $wa, $wb));

// --- Run now passes the check's own daily switch, never a pause (Release & QA 1515 (1))
require_once "$app/lib/Automation.php";
$pdo->exec("CREATE TABLE IF NOT EXISTS automation_switches (kind VARCHAR(10), ref VARCHAR(60), paused TINYINT, why VARCHAR(255), by_name VARCHAR(80), by_uid INT NULL, at DATETIME, PRIMARY KEY (kind, ref))");
$pdo->exec("CREATE TABLE IF NOT EXISTS crawl_workflows (wf VARCHAR(10) PRIMARY KEY, name VARCHAR(80), paused TINYINT DEFAULT 0, paused_why VARCHAR(255) NULL, paused_by INT NULL, paused_at DATETIME NULL)");
Automation::ensurePauses($pdo);
$pdo->exec("REPLACE INTO crawl_workflows (wf, name, paused) VALUES ('W2', 'Identity recheck', 0)");
$pdo->exec("UPDATE crawl_capture_tasks SET enabled = 0 WHERE task = 'recheck'");   // the daily switch off: Run now passes it
$zip++; $z = (string) $zip;
$ra = $mk('Concho Feed', 'unclaimed', '928-555-7301', '3 Concho Rd', 34.2, -110.0, 903, $z); $rb = $mk('Concho Feed', 'unclaimed', '928-555-7301', '3 Concho Rd', 34.2, -110.0, 903, $z);
for ($i = 0; $i < 20; $i++) $pdo->prepare("INSERT INTO entities (name, primary_zip, status, created_by_type, category_id, entity_type) VALUES (?, ?, 'unclaimed', 'ai_crawler', 903, 'merchant')")->execute(['Concho filler ' . $i, $z]);
$joins = fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM identity_merges WHERE undone_at IS NULL AND (keep_id IN ($ra, $rb) OR drop_id IN ($ra, $rb))")->fetchColumn();
$fresh = function () use ($pdo, $ra, $rb): void { Automation::forget(); $pdo->exec("UPDATE entities SET ident_checked_at = NULL WHERE id IN ($ra, $rb)"); $pdo->exec("UPDATE entities SET ident_checked_at = UTC_TIMESTAMP() WHERE id NOT IN ($ra, $rb)"); };
$pdo->exec("REPLACE INTO automation_switches (kind, ref, paused, why, by_name, at) VALUES ('master', 'all', 1, 'the crawler review', 'Jason', UTC_TIMESTAMP())");
$fresh(); $r = IdentityLedger::runNow($pdo);
$t('master switch paused: Run now merges nothing and says why', $r['paused'] && $r['merged'] === 0 && $joins() === 0 && str_contains($r['why'], 'Automation is paused') && str_contains($r['why'], 'Run now waits') && $noNum($r['why']), $r);
$t('…and the button is greyed with the same reason', IdentityLedger::runWhyNot($pdo) === $r['why']);
$pdo->exec("UPDATE automation_switches SET paused = 0 WHERE kind = 'master'");
$pdo->exec("UPDATE crawl_workflows SET paused = 1, paused_why = 'a person paused it' WHERE wf = 'W2'");
$fresh(); $r = IdentityLedger::runNow($pdo);
$t('W2 paused: Run now merges nothing and says why', $r['paused'] && $joins() === 0 && str_contains($r['why'], 'W2'), $r);
$pdo->exec("UPDATE crawl_workflows SET paused = 0 WHERE wf = 'W2'");
$pdo->exec("INSERT INTO system_pauses (kind, ref, why, at) VALUES ('task', 'recheck', 'too many joins in an hour', UTC_TIMESTAMP())");
$fresh(); $r = IdentityLedger::runNow($pdo);
$t('a Control Board pause on the task: Run now merges nothing and says why', $r['paused'] && $joins() === 0 && str_contains($r['why'], 'Paused by the system'), $r);
$pdo->exec("UPDATE system_pauses SET cleared_at = UTC_TIMESTAMP() WHERE ref = 'recheck'");
$pdo->exec("INSERT INTO system_pauses (kind, ref, why, at) VALUES ('master', 'all', 'a guard rail tripped', UTC_TIMESTAMP())");
$fresh(); $r = IdentityLedger::runNow($pdo);
$t('a Control Board pause on everything: Run now merges nothing and says why', $r['paused'] && $joins() === 0 && str_contains($r['why'], 'All gathering'), $r);
$pdo->exec("UPDATE system_pauses SET cleared_at = UTC_TIMESTAMP()");
$fresh(); $t('nothing paused: Run now isn\'t greyed', IdentityLedger::runWhyNot($pdo) === null);
$r = IdentityLedger::runNow($pdo);
$t('nothing paused, its own daily switch off: Run now runs and joins the twins', !$r['paused'] && $r['merged'] >= 1 && $joins() === 1, $r);
$pdo->exec('UPDATE entities SET ident_checked_at = NULL');
$bk = ListingIdentity::recheckBacklog($pdo, 0, 5, true);
$t('Run now\'s seconds hold inside a run, not only between runs (CTO 1524): spent at once, it stops after one listing, the rest first next run', $bk['runs'] === 1 && $bk['checked'] === 1 && $bk['more'] && str_contains($bk['why'], 'this job\'s time') && (int) $pdo->query('SELECT COUNT(*) FROM entities WHERE ident_checked_at IS NULL')->fetchColumn() > 1, $bk);
$pdo->exec('DROP TABLE automation_switches'); $pdo->exec('DROP TABLE crawl_workflows'); $pdo->exec('DROP TABLE system_pauses'); Automation::forget();

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
