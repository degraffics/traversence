<?php
// tools/crawler-review-tests/review_load_2157.php — #2157: Admin → Crawler → Review (/admin/crawler-review.php) took ~40–60 s
// to open (live reads 50186616565, 50220919068), past the release check's 45 s, and withdrew #2110 r3 three times. Its load ran
// the listings pipeline's pass itself (AutoImport::advance: a JSON_EXTRACT scan and sort over every staged row, 32,083 on
// 2026-12-18), the same pass listings_tick runs. The page no longer runs it (r2: nor wakes the job, which then ran beside the next
// loads); its parts are timed into page_cache, and its window loop is bounded by time.
//   php tools/crawler-review-tests/review_load_2157.php <app folder>   (website/ beside it; or a traverse-3way-sync root)
// It fails on today's live copy (the page calls AutoImport::advance) and passes on the build.
declare(strict_types=1);

$arg = rtrim($argv[1] ?? '', '/');
// the release check passes <root>/app with <root>/website beside it; the live mirror's names are sync-app and sync-storage
[$app, $web] = is_dir("$arg/sync-app") ? ["$arg/sync-app", "$arg/sync-storage"] : [$arg, dirname($arg) . '/' . (basename($arg) === 'sync-app' ? 'sync-storage' : 'website')];
$page = "$web/admin/crawler-review.php";
if (!is_file($page)) { fwrite(STDERR, "usage: php review_load_2157.php <app folder>\n"); exit(2); }
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }

$src = (string) file_get_contents($page);
$code = preg_replace('~//[^\n]*|/\*.*?\*/~s', '', $src);   // comments aside
$get = substr($code, (int) strpos($code, '$cap = '));       // the page's load, after its POST handling
ok(!str_contains($get, 'AutoImport::advance('), 'Review\'s load runs no pipeline pass itself (AutoImport::advance)');
ok(!str_contains($get, "Dispatcher::wake(\$pdo, 'listings_tick')"), '… nor wakes listings_tick (r2: a pass a visit started ran beside the next page loads, #754\'s after look)');
ok(str_contains($code, "register_shutdown_function") && str_contains($code, "'timing:crawler-review'") && substr_count($get, '$tvMark(') >= 5, 'each part of the load is timed and kept server-side (page_cache timing:crawler-review), even when the page is stopped part way');
ok((bool) preg_match('/\$tvLoopEnd = microtime\(true\) \+ (\d+);/', $get, $m) && (int) $m[1] <= 15 && str_contains($get, 'if (microtime(true) > $tvLoopEnd) { $tvUnread++; continue; }'), '… the window\'s finds are read for at most 15 s, the rest counted');
ok(str_contains($src, 'data-tv-label="Not read yet:"'), '… and what wasn\'t read is said on the page (never a silent short list)');
// r3 (the CEO's answer, 2026-12-18 05:21): no kind draws all it has; 2,820 suggested sources made 3,400+ cards on live
ok((bool) preg_match('/const TV_CAP = (\d+);/', $code, $m) && (int) $m[1] > 0 && (int) $m[1] <= 100, 'each kind but the capped listings draws at most 100 cards');
ok(str_contains($get, 'All<b><?= array_sum($counts) ?></b>') && ($ci = strpos($get, 'foreach ($items as $it) $counts[$it[\'kind\']]++;')) !== false && $ci < (int) strpos($get, 'const TV_CAP'), '… its chip keeps the true count (counted before the cap)');
ok(str_contains($get, "'source' => ['/admin/sources.php', 'All sources']") && str_contains($get, 'show here as you answer these'), '… and a line says where the rest are (All sources) or that they come next: no dead end (R26)');
$tick = (string) @file_get_contents("$app/scripts/listings_tick.php");
ok(str_contains($tick, 'AutoImport::advance('), 'listings_tick still runs the pass (nothing dropped)');
$disp = (string) @file_get_contents("$app/lib/Dispatcher.php");
ok((bool) preg_match("/'listings_tick' => 'routine'/", $disp), '… and it is a routine job, so a wake starts it on the next Fast run');
$out = []; exec('php -l ' . escapeshellarg($page) . ' 2>&1', $out, $rc);
ok($rc === 0, 'the page parses');
echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
