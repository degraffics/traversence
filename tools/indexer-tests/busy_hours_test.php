<?php
// #107 (B.6): W0 is paced slower in busy hours (Frontier::settings). Stubs stand in for the database; no network.
// Run: php tools/indexer-tests/busy_hours_test.php [build dir (default: build)] [mirror (default: traverse-3way-sync)]
declare(strict_types=1);
$dir = rtrim($argv[1] ?? 'build', '/') . '/app/lib'; $mir = rtrim($argv[2] ?? 'traverse-3way-sync', '/') . '/sync-app/lib';
$w = sys_get_temp_dir() . '/busy-test-' . getmypid() . '/lib'; @mkdir($w . '/crawler', 0777, true);
foreach (glob($mir . '/crawler/*.php') as $f) copy($f, $w . '/crawler/' . basename($f));
foreach (glob($dir . '/crawler/*.php') as $f) copy($f, $w . '/crawler/' . basename($f));
copy($dir . '/Thresholds.php', $w . '/Thresholds.php'); copy($dir . '/crawler/Frontier.php', $w . '/crawler/Frontier.php');
file_put_contents($w . '/SearchIndex.php', '<?php final class SearchIndex { public static $s = []; public static function state(PDO $p, string $k): string { return self::$s[$k] ?? ""; } }');
file_put_contents($w . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } }');
require $w . '/SearchIndex.php'; require $w . '/Thresholds.php'; require $w . '/crawler/Frontier.php';
$pdo = new PDO('sqlite::memory:'); $pass = 0; $fail = 0;
function ok(bool $c, string $m): void { global $pass, $fail; $c ? $pass++ : $fail++; echo ($c ? 'ok   ' : 'FAIL ') . $m . "\n"; }
function set(string $k, int $v): void { global $pdo; SearchIndex::$s['gate:' . $k] = json_encode(['v' => $v]); $m = new ReflectionProperty(Thresholds::class, 'memo'); $m->setAccessible(true); $m->setValue(null, []); }
$base = Frontier::settings($pdo, 3);
ok($base['busy'] === false, 'outside 9 to 21 it is not busy');
$b = Frontier::settings($pdo, 12);
ok($b['busy'] === true && $b['gap_s'] === $base['gap_s'] * 3, 'in busy hours the gap is x3');
ok($b['found_batch'] === max(1, (int) floor($base['found_batch'] / 2)) && $b['page_batch'] >= 1, 'batches are cut to 50%');
ok(Frontier::settings($pdo, 21)['busy'] === false && Frontier::settings($pdo, 9)['busy'] === true, 'window is from inclusive, to exclusive');
set('indexer_busy_from', 22); set('indexer_busy_to', 6);
ok(Frontier::settings($pdo, 23)['busy'] && Frontier::settings($pdo, 2)['busy'] && !Frontier::settings($pdo, 12)['busy'], 'a window may cross midnight');
set('indexer_busy_from', 8); set('indexer_busy_to', 8);
ok(!Frontier::settings($pdo, 8)['busy'], 'equal hours mean no busy window');
set('indexer_busy_from', 9); set('indexer_busy_to', 21); set('indexer_busy_gap_x', 0);
ok(!Frontier::settings($pdo, 12)['busy'] && Frontier::settings($pdo, 12)['gap_s'] === $base['gap_s'], 'multiplier 0 turns it off');
echo "$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
