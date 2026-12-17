<?php
// #138: the weekly ladder report files counts only, once, and tells a missing source. Run: DB_DATABASE=tvh php tools/ladder-tests/test_ladder_report.php
declare(strict_types=1);
$app = getenv('APP_DIR') ?: __DIR__ . '/../../traverse-3way-sync/sync-app';
$lib = is_file(__DIR__ . '/../../handoffs/138-ladder/build/app/lib/LadderReport.php') ? __DIR__ . '/../../handoffs/138-ladder/build/app/lib' : $app . '/lib';
require_once $app . '/lib/Database.php'; require_once $lib . '/LadderReport.php';
$pdo = new PDO('mysql:host=127.0.0.1;dbname=' . (getenv('DB_DATABASE') ?: 'tvh'), 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$n = 0; $f = 0; $ok = function (bool $c, string $m) use (&$n, &$f) { $n++; if (!$c) { $f++; echo "FAIL $m\n"; } };
foreach ([
  'platform_counts' => "(day DATE NOT NULL, metric VARCHAR(24) NOT NULL, k VARCHAR(160) NOT NULL DEFAULT '', n INT UNSIGNED NOT NULL DEFAULT 0, visits INT UNSIGNED NOT NULL DEFAULT 0)",
  'listing_actions' => "(entity_id INT UNSIGNED NOT NULL, action VARCHAR(12) NOT NULL, day DATE NOT NULL, n INT UNSIGNED NOT NULL DEFAULT 0)",
  'prospect_log' => "(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, entity_id BIGINT UNSIGNED NOT NULL, staff_id INT UNSIGNED NOT NULL, kind VARCHAR(12) NOT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)",
  'listing_claims' => "(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, status VARCHAR(12) NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)",
  'subscriptions' => "(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(8), plan VARCHAR(20), status VARCHAR(10), price_cents INT UNSIGNED DEFAULT 0)"] as $t => $d) $pdo->exec("CREATE TABLE IF NOT EXISTS $t $d");
$pdo->exec('DROP TABLE IF EXISTS ladder_reports');
$mon = '2026-12-14'; $prev = '2026-12-07';
$pdo->exec("DELETE FROM platform_counts"); $pdo->exec("DELETE FROM listing_actions"); $pdo->exec("DELETE FROM prospect_log"); $pdo->exec("DELETE FROM listing_claims");
$pdo->exec("INSERT INTO platform_counts (day, metric, k, n, visits) VALUES ('$prev','land','/',5,5),('2026-12-10','land','/x',3,3),('$mon','land','/',99,99),('2026-12-01','land','/',50,50)");
$pdo->exec("INSERT INTO listing_actions (entity_id, action, day, n) VALUES (1,'call','$prev',4),(1,'website','2026-12-09',2),(2,'directions','2026-12-09',3),(3,'save','2026-12-09',9),(2,'call','$mon',50)");
$r = LadderReport::file($pdo, $mon);
$ok($r !== null, 'filed');
$ok($r['visitors'] === 8, 'visitors ' . $r['visitors']);
$ok($r['taps'] === 9 && $r['listings_tapped'] === 2 && $r['taps_per_listing'] == 4.5 && $r['most_taps'] === 6, 'taps ' . json_encode($r));
$ok(LadderReport::file($pdo, $mon) === null, 'second run files nothing');
$rows = LadderReport::recent($pdo); $ok(count($rows) === 1 && $rows[0]['week_start'] === $mon, 'one dated row');
$ok(array_keys($rows[0]) === ['week_start','filed_at','visitors','taps','listings_tapped','taps_per_listing','most_taps','invites','claims','multipliers','gaps'], 'only counts and dates in the row');
$ok(LadderReport::weekStart(new DateTime('2026-12-17 10:00', new DateTimeZone('UTC'))) === $mon, 'weekStart');
$pdo->exec('RENAME TABLE prospect_log TO prospect_log_t'); $q = LadderReport::counts($pdo, $prev); $pdo->exec('RENAME TABLE prospect_log_t TO prospect_log');
$ok(strpos($q['gaps'], 'invites') !== false && $q['invites'] === 0, 'missing source told: ' . $q['gaps']);
$pdo->exec('DROP TABLE ladder_reports');
echo "$n checks, " . ($n - $f) . " passed\n"; exit($f ? 1 : 0);
