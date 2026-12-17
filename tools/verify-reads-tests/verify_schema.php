<?php
// VerifyReads::schema (#2067 r2j): the live tables' structure for a verify call's test database, never a row. #14's verify
// (call 14-261217084524) couldn't run m2b: "no schema in the test database"; migrations are cleared once run, so the live
// database is the one record of the schema. On the bench's MySQL or MariaDB (DB_DATABASE; it makes two tables, vs_2067_*,
// with a row each, and drops them after).
//   php tools/verify-reads-tests/verify_schema.php <app folder>
$app = rtrim($argv[1] ?? '', '/');
putenv('TV_TEST=1'); putenv('STAGING=0');
if (!getenv('DB_DATABASE')) putenv('DB_DATABASE=lv_main'); foreach (['DB_HOST' => '127.0.0.1', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv'] as $k => $v) if (!getenv($k)) putenv("$k=$v");   // #2067 r2j: the bench's defaults (release #684's gate had no DB_DATABASE)
require_once $app . '/lib/Database.php'; require_once $app . '/lib/VerifyReads.php';
$pdo = Database::connection();
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }

// pure: a CREATE TABLE as a test database takes it
$c = VerifyReads::createFor("CREATE TABLE `orders` (\n  `id` int NOT NULL AUTO_INCREMENT,\n  PRIMARY KEY (`id`)\n) ENGINE=InnoDB AUTO_INCREMENT=412 DEFAULT CHARSET=utf8mb4");
ok(str_starts_with($c, 'CREATE TABLE IF NOT EXISTS `orders`'), 'createFor: IF NOT EXISTS, so loading it twice is safe');
ok(!str_contains($c, 'AUTO_INCREMENT=412') && str_contains($c, 'AUTO_INCREMENT,'), 'createFor: the live counter is dropped; the column keeps AUTO_INCREMENT');
ok(VerifyReads::createFor('CREATE TABLE IF NOT EXISTS `x` (a int)') === 'CREATE TABLE IF NOT EXISTS `x` (a int)', 'createFor: one already IF NOT EXISTS is kept as it is');

$pdo->exec('DROP TABLE IF EXISTS vs_2067_b, vs_2067_a');
$pdo->exec("CREATE TABLE vs_2067_a (id INT AUTO_INCREMENT PRIMARY KEY, secret VARCHAR(40) NOT NULL DEFAULT '', access_token CHAR(40) NULL, KEY k_s (secret)) ENGINE=InnoDB");
$pdo->exec('CREATE TABLE vs_2067_b (id INT AUTO_INCREMENT PRIMARY KEY, a_id INT, CONSTRAINT fk_vs_2067 FOREIGN KEY (a_id) REFERENCES vs_2067_a (id)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO vs_2067_a (secret, access_token) VALUES ('a-row-value-2067', 'tok')");
$pdo->exec('DROP VIEW IF EXISTS vs_2067_v'); $pdo->exec('CREATE VIEW vs_2067_v AS SELECT id FROM vs_2067_a');

$all = []; $total = null;
for ($pg = 0; $pg < 50; $pg++) { $r = VerifyReads::schema($pdo, $pg, 7); $total ??= $r['total']; $all = array_merge($all, $r['rows']); if (count($r['rows']) < 7) break; }
$by = array_column($all, null, 'table');
ok(count($all) === $total && $total >= 2, 'schema: paged 7 at a time, every table once (' . count($all) . ' of ' . $total . ')');
ok(isset($by['vs_2067_a'], $by['vs_2067_b']), 'schema: both test tables are listed');
ok(!isset($by['vs_2067_v']), 'schema: a view is not a table: left out');
$a = (string) ($by['vs_2067_a']['create'] ?? '');
ok(str_contains($a, '`access_token`') && str_contains($a, 'KEY `k_s`'), 'schema: every column (a token column too, as a seed writes it) and its keys');
$blob = json_encode($all);
ok(!str_contains($blob, 'a-row-value-2067') && !str_contains($blob, "'tok'"), 'schema: no row of any table is read');
ok(str_contains((string) ($by['vs_2067_b']['create'] ?? ''), 'FOREIGN KEY'), 'schema: foreign keys are kept as they are live (the read drops them for the test database)');
$per = VerifyReads::schema($pdo, 0, 1000);
ok(count($per['rows']) === min(100, $total), 'schema: at most 100 tables a page');

// round trip: what it gives loads into an empty database, twice
$db = Database::mainName();
$pdo->exec('DROP DATABASE IF EXISTS vs_2067_copy'); $pdo->exec('CREATE DATABASE vs_2067_copy');
$pdo->exec('USE vs_2067_copy'); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
$err = ''; foreach ([1, 2] as $_) foreach ([$by['vs_2067_a'], $by['vs_2067_b']] as $t) { try { $pdo->exec($t['create']); } catch (Throwable $x) { $err = $x->getMessage(); } }
$cols = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'vs_2067_copy' AND TABLE_NAME = 'vs_2067_a'")->fetchColumn();
ok($err === '' && (int) $cols === 3, 'schema: loads into an empty database, twice' . ($err ? ' (' . $err . ')' : ''));
$pdo->exec('SET FOREIGN_KEY_CHECKS=1'); $pdo->exec('USE `' . str_replace('`', '', $db) . '`');
$pdo->exec('DROP DATABASE vs_2067_copy'); $pdo->exec('DROP VIEW vs_2067_v'); $pdo->exec('DROP TABLE vs_2067_b, vs_2067_a');

echo "\n" . ($n - $fails) . " passed, $fails failed\n";
exit($fails ? 1 : 0);
