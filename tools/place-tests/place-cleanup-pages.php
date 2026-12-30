<?php
// Support #326 r2d (live read 2026-12-30 21:01 UTC): the backlog run (#1, 20:20 UTC) filed the Albuquerque towns under their zone and parked
// Abilene, yet /hub/?geo=ancient-borderlands kept listing them: the zone's towns come from Guides::children, cached an hour as
// 'guides:kids2:<place>', and a run forgot only 'hub:' and 'guides:count2:'. A run (and its Undo) now forgets every cache that lists or reads a
// place's towns, ZIPs, listings or keys (the PM's ask on #326: directory, suggest, place search, journeys, hub counts), so the pages show it at
// once. Every PageCache key in the tree is classed below as forgotten by a run or as not about places: a new cache must be classed here.
// SQLite stand-in for page_cache.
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
// what a run forgets: each prefix, as forgetPages names it
$FORGOTTEN = ['hub:', 'guides:count2:', 'guides:kids2:', 'guides:picks:', 'guides:ess:', 'guides:towns-synced', 'journeys:place:', 'guidepaths:'];
// caches that read nothing a run changes (no town, zone, ZIP list, listing's town or place key): weather by point, roads, incidents, counts…
$NOT_PLACES = ['control:heartbeat', 'crm:no-test-orders', 'geocode:counts', 'az511:', 'pulsebell:', 'gr:v:', 'journeys:tried:', 'guides:line:',
               'wx3:', 'wxs:', 'wx:pt', 'wdqs:', 'ors:', 'sitehealth:', 'gauges:', 'lm:cat:', 'auditclock:', 'timing:', 'cc:', 'tc:kinds:',
               // work markers that pace outside services by a place's point, name or key (R38): forgetting them would only call those services
               // again; a merged town's key leaves with it, and the kept town is already swept
               'pf:', 'tc:search:'];
$keys = ['guides:kids2:geo_hub:1', 'guides:kids2:hub:1', 'guides:kids2:cluster:111', 'hub:profile:geo_hub:1', 'hub:support:geo_hub:1', 'guides:count2:geo_hub:1',
         'guides:towns-synced', 'guides:picks:geo_hub:1:eat:v::', 'guides:ess:cluster:111', 'journeys:place:cluster:111', 'guidepaths:0:6',
         'wdqs:q1', 'guides:line:abc', 'wx3:35.1,-106.6', 'journeys:tried:cluster:111'];
$st = $db->prepare("INSERT INTO page_cache VALUES (?, '{\"v\":1}', '2999-01-01 00:00:00')");
foreach ($keys as $k) $st->execute([$k]);

$m = new ReflectionMethod(PlaceCleanup::class, 'forgetPages'); $m->setAccessible(true); $m->invoke(null, $db);
$left = $db->query('SELECT cache_key FROM page_cache ORDER BY cache_key')->fetchAll(PDO::FETCH_COLUMN);

$t('a zone\'s towns list is forgotten (guides:kids2:geo_hub:1)', !in_array('guides:kids2:geo_hub:1', $left, true), $left);
$t('the hub\'s zones list is forgotten (guides:kids2:hub:1)', !in_array('guides:kids2:hub:1', $left, true), $left);
$t('a kept town\'s list is forgotten (guides:kids2:cluster:111)', !in_array('guides:kids2:cluster:111', $left, true), $left);
$t('hub: and guides:count2: are still forgotten', !in_array('hub:profile:geo_hub:1', $left, true) && !in_array('guides:count2:geo_hub:1', $left, true), $left);
$t('the picks, essentials, journeys, guide paths and the towns\' sync are forgotten', !array_intersect(['guides:picks:geo_hub:1:eat:v::', 'guides:ess:cluster:111', 'journeys:place:cluster:111', 'guidepaths:0:6', 'guides:towns-synced'], $left), $left);
$t('nothing else is forgotten', $left === ['guides:line:abc', 'journeys:tried:cluster:111', 'wdqs:q1', 'wx3:35.1,-106.6'], $left);

// every cache key in the tree (app/, website/, trvgo/) is classed: forgotten by a run, or not about places
$found = [];
foreach (['app', 'website', 'trvgo'] as $top) {
    if (!is_dir("$root/$top")) continue;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$top", FilesystemIterator::SKIP_DOTS)) as $f) {
        if (substr((string) $f, -4) !== '.php') continue;
        $src = (string) file_get_contents((string) $f);
        if (!str_contains($src, 'PageCache::')) continue;
        if (preg_match_all('/PageCache::(?:remember|put|get)\(\$pdo,\s*([\'"])([^\'"]*)\1/', $src, $mm)) foreach ($mm[2] as $k) $found[$k][] = substr((string) $f, strlen($root) + 1);
        if (preg_match_all('/\$(?:ck|ptKey)\s*=\s*([\'"])([^\'"]*)\1/', $src, $mm)) foreach ($mm[2] as $k) $found[$k][] = substr((string) $f, strlen($root) + 1);
    }
}
$unclassed = [];
foreach ($found as $k => $where) {
    $ok = false;
    foreach (array_merge($FORGOTTEN, $NOT_PLACES) as $pre) if (str_starts_with($k, $pre) || ($k !== '' && str_starts_with($pre, $k))) { $ok = true; break; }
    if (!$ok) $unclassed[$k] = $where[0];
}
$t('the tree\'s cache keys were found (' . count($found) . ')', count($found) >= 10, array_keys($found));
$t('every cache key is classed: forgotten by a run, or not about places (a new one is classed in this test)', !$unclassed, $unclassed);
$src = (string) file_get_contents("$app/lib/PlaceCleanup.php");
$t('a run and its Undo both forget the pages', substr_count($src, 'self::forgetPages($pdo);') >= 2);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
