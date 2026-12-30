<?php
// Support #326 r2d (live read 2026-12-30 21:01 UTC): the backlog run (#1, 20:20 UTC) filed the Albuquerque towns under their zone and parked
// Abilene, yet /hub/?geo=ancient-borderlands kept listing them: the zone's towns come from Guides::children, cached an hour as
// 'guides:kids2:<place>', and a run forgot only 'hub:' and 'guides:count2:'. A run (and its Undo) now forgets the towns lists too, so the
// pages show it at once. SQLite stand-in for page_cache.
// php tools/place-tests/place-cleanup-pages.php <live mirror with the zip laid over: the tree, or its app/>
declare(strict_types=1);

$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/PlaceCleanup.php")) $root = dirname($root);
if ($root === '' || !is_file("$root/app/lib/PlaceCleanup.php")) { fwrite(STDERR, "usage: php place-cleanup-pages.php <tree with app/>\n"); exit(2); }
$app = "$root/app";
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };

if (!class_exists('Database')) { final class Database { static function t(string $n): string { return $n; } } }
require_once "$app/lib/PlaceCleanup.php";

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE page_cache (cache_key VARCHAR(190) PRIMARY KEY, body MEDIUMTEXT, expires_at DATETIME)');
$keys = ['guides:kids2:geo_hub:1', 'guides:kids2:hub:1', 'guides:kids2:cluster:111', 'hub:profile:geo_hub:1', 'guides:count2:geo_hub:1',
         'guides:towns-synced', 'wdqs:q1', 'guides:sections:x'];
$st = $db->prepare("INSERT INTO page_cache VALUES (?, '{\"v\":1}', '2999-01-01 00:00:00')");
foreach ($keys as $k) $st->execute([$k]);

$m = new ReflectionMethod(PlaceCleanup::class, 'forgetPages'); $m->setAccessible(true); $m->invoke(null, $db);
$left = $db->query('SELECT cache_key FROM page_cache ORDER BY cache_key')->fetchAll(PDO::FETCH_COLUMN);

$t('a zone\'s towns list is forgotten (guides:kids2:geo_hub:1)', !in_array('guides:kids2:geo_hub:1', $left, true), $left);
$t('the hub\'s zones list is forgotten (guides:kids2:hub:1)', !in_array('guides:kids2:hub:1', $left, true), $left);
$t('a kept town\'s list is forgotten (guides:kids2:cluster:111)', !in_array('guides:kids2:cluster:111', $left, true), $left);
$t('hub: and guides:count2: are still forgotten', !in_array('hub:profile:geo_hub:1', $left, true) && !in_array('guides:count2:geo_hub:1', $left, true), $left);
$t('nothing else is forgotten', $left === ['guides:sections:x', 'guides:towns-synced', 'wdqs:q1'], $left);
$src = (string) file_get_contents("$app/lib/PlaceCleanup.php");
$t('a run and its Undo both forget the pages', substr_count($src, 'self::forgetPages($pdo);') >= 2);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
