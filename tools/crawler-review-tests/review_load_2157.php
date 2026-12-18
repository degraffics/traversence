<?php
// tools/crawler-review-tests/review_load_2157.php — #2157: Admin → Crawler → Review (/admin/crawler-review.php) took ~40–60 s
// to open (live reads 50186616565, 50220919068), past the release check's 45 s, and withdrew #2110 r3 three times. Its load ran
// the listings pipeline's pass itself (AutoImport::advance: a JSON_EXTRACT scan and sort over every staged row, 32,083 on
// 2026-12-18), the same pass listings_tick runs. The page now wakes listings_tick (R38) instead of running the pass in its load.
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
ok((bool) preg_match('/Dispatcher::wake\(\$pdo,\s*\'listings_tick\'\)/', $get), '… it wakes listings_tick, which runs that pass (R38: at once, not on its 15-minute schedule)');
$tick = (string) @file_get_contents("$app/scripts/listings_tick.php");
ok(str_contains($tick, 'AutoImport::advance('), 'listings_tick still runs the pass (nothing dropped)');
$disp = (string) @file_get_contents("$app/lib/Dispatcher.php");
ok((bool) preg_match("/'listings_tick' => 'routine'/", $disp), '… and it is a routine job, so a wake starts it on the next Fast run');
$out = []; exec('php -l ' . escapeshellarg($page) . ' 2>&1', $out, $rc);
ok($rc === 0, 'the page parses');
echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
