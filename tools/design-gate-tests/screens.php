<?php
// tools/design-gate-tests/screens.php: a release's before-and-after screens on the site (queue move 25, part d) on a real
// MariaDB, with the live app and this build's files over it, GitHub faked: the verdict's screens kept only under the
// release's own folder; the release record keeps them; BeforeAfter::screen reads one from GitHub once, a JPEG only, then from
// its own copy; a path from elsewhere is never read; the card's and the ticket's fold draws each page at 1280 and 390 it holds,
// and, once screens are sealed only (support #390, ba-screen-fold), the committed verdict's result in counts and where they are.
//   php screens.php <live sync-app> <this build's folder>    (database bs_test)
//   php screens.php <app with the build laid over>           (one argument: as a release's named test runs, donewhen.run_tests)
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php screens.php <live sync-app> [<build root>]', ['app' => [$app, 'lib']] + (count($argv) > 2 ? ['build' => [$build, 'app']] : []));   // ticket 405: refuse an empty or unsafe path before any copy
$S = sys_get_temp_dir() . '/bs-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
if ($build !== '') exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=localhost;charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS bs_test'); $root->exec('CREATE DATABASE bs_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=bs_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$jpeg = "\xFF\xD8\xFF\xE0" . str_repeat('x', 100); $reads = [];
DocsRepo::$fake = function ($m, $url, $json) use ($jpeg, &$reads) {
    if (preg_match('#/contents/(site-audit/results/beforeafter/screens/[^?]+)#', $url, $x)) { $reads[] = $x[1]; return [200, json_encode(['encoding' => 'base64', 'content' => base64_encode(str_contains($x[1], 'notjpeg') ? '<html>' : $jpeg)])]; }
    return [404, '{"message":"Not Found"}'];
};
$pdo = Database::connection();
require_once "$S/app/lib/Releases.php"; require_once "$S/app/lib/BeforeAfter.php"; require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/ba-screens.php";
Releases::ensure($pdo);
$P = 'site-audit/results/beforeafter/screens/7/';
$v = [['page' => '/plans.php', 'size' => 1280, 'who' => 'guest', 'before' => $P . 'plans-php-1280-before.jpg', 'after' => $P . 'plans-php-1280-after.jpg'],
      ['page' => '/plans.php', 'size' => 390, 'who' => 'guest', 'before' => '', 'after' => $P . 'plans-php-390-after.jpg'],
      ['page' => '/x', 'size' => 1280, 'before' => 'site-audit/results/beforeafter/screens/8/x-1280-before.jpg', 'after' => '../../etc/passwd'],
      ['page' => '/y', 'size' => 800, 'before' => $P . 'y-1280-before.jpg', 'after' => ''],
      ['page' => '/n', 'size' => 1280, 'before' => '', 'after' => $P . 'notjpeg-1280-after.jpg']];
$sc = BeforeAfter::screensOf($v, 7);
$t('the verdict\'s screens: kept only under the release\'s own folder, 1280 or 390', count($sc) === 3 && $sc[0]['before'] !== '' && $sc[1]['before'] === '' && $sc[2]['page'] === '/n');
$pdo->exec("INSERT INTO site_releases (id, created_at, updated_at, title, state, checks, files, log, zip_name) VALUES (7, NOW(), NOW(), 'Plans renew', 'staged', '[]', '[]', '[]', 'plans-renew.zip')");
BeforeAfter::keepScreens(7, $v);
$t('kept with the release: the same three, from the raw verdict', BeforeAfter::screens(7) == $sc && BeforeAfter::screens(8) === []);
$img = BeforeAfter::screen(7, 0, 'after');
$t('BeforeAfter::screen reads one from GitHub: a JPEG', $img === $jpeg && $reads === [$P . 'plans-php-1280-after.jpg']);
BeforeAfter::screen(7, 0, 'after');
$t('… once: the second read is its own copy', count($reads) === 1 && is_file("$S/app/storage/ba-screens/7-plans-php-1280-after.jpg"));
$t('not a JPEG: nothing', BeforeAfter::screen(7, 2, 'after') === null);
$t('no such row or side: nothing', BeforeAfter::screen(7, 9, 'after') === null && BeforeAfter::screen(7, 1, 'before') === null && BeforeAfter::screen(7, 0, 'x') === null);
file_put_contents("$S/app/storage/ba-screens/7.json", json_encode([['page' => '/z', 'size' => 1280, 'before' => '/etc/passwd', 'after' => 'app/.env']]));
$n = count($reads); $t('a path from outside its folder in the kept list is never read', BeforeAfter::screen(7, 0, 'after') === null && BeforeAfter::screen(7, 0, 'before') === null && count($reads) === $n);
// support #390 (ba-screen-fold): a screen is drawn only where the site holds its bytes; here all four are held
BeforeAfter::keepScreens(7, $v); foreach ($sc as $x) foreach (['before', 'after'] as $w) if ($x[$w] !== '') file_put_contents("$S/app/storage/ba-screens/7-" . basename($x[$w]), $jpeg);
$h = tv_ba_screens(7, $sc);
$t('the fold: one line naming the pages and the sizes', str_contains($h, '<details') && str_contains($h, 'Before and after: 2 pages at 1280 and 390'));
$t('… each screen through the staff endpoint, with its words as alt text, lazy', substr_count($h, '<img ') === 4 && str_contains($h, '/admin/api/config/releases?action=screen&amp;id=7&amp;i=0&amp;w=after') && str_contains($h, 'alt="After: /plans.php at 1280 wide"') && str_contains($h, 'loading="lazy"'));
$t('… a new page says so instead of an empty box', str_contains($h, 'Before at 390: a new page, nothing before'));
$t('none: nothing drawn', tv_ba_screens(7, []) === '');
BeforeAfter::keepScreens(7, $v);
$t('the ticket\'s release by its zip: the same fold', str_contains(tv_ba_screens_for_zip($pdo, 'plans-renew.zip'), 'Before and after: 2 pages') && tv_ba_screens_for_zip($pdo, 'nope.zip') === '');

// ---- support #390 (ba-screen-fold): screens sealed, the fold from the committed verdict's counts --------------------------------
$run = 'https://github.com/degraffics/traversence/actions/runs/47138594482';
BeforeAfter::$readFn = fn ($p) => $p === 'site-audit/results/beforeafter/9.json' ? json_encode(['release' => '9', 'phase' => 'after-done', 'verdict' => 'pass', 'blocks_total' => 0, 'views' => 70, 'run' => $run, 'screens_sealed' => 4, 'first' => '']) : null;
$v9 = BeforeAfter::verdict(9);
$t('the committed verdict: its sealed screens counted, none listed', $v9['screens_sealed'] === 4 && $v9['screens'] === []);
BeforeAfter::keepFold(9, $v9); $f9 = BeforeAfter::fold(9);
$t('kept with the release: verdict, problems, views, sealed and run only', $f9 === ['verdict' => 'pass', 'blocks' => 0, 'views' => 70, 'sealed' => 4, 'run' => $run, 'signins' => []] && BeforeAfter::fold(10) === null);
$t('… a run from elsewhere or words in it are never kept', BeforeAfter::foldOf(['verdict' => '<b>x', 'run' => 'https://evil.example/actions/runs/1', 'first' => 'Listing name', 'blocks' => -3, 'signins_failed' => ['ops-staff' => 'Listing name said this', 'Bad Key!' => 'x']]) === ['verdict' => '', 'blocks' => 0, 'views' => 0, 'sealed' => 0, 'run' => '', 'signins' => ['ops-staff']]);
$h9 = tv_ba_screens(9, [], $f9);
$t('no screens held: one line with pass and the counts, never an empty box', str_contains($h9, 'Before and after: passed · 70 views compared · no problems') && !str_contains($h9, '<img') && !str_contains($h9, '<details') && !str_contains($h9, 'dashed'));
$t('… says the 4 screens are in the run\'s sealed record for signed-in staff, with the run', str_contains($h9, '4 screens at 1280 and 390 are in the run&#039;s sealed record, for signed-in staff') === false && str_contains($h9, "4 screens at 1280 and 390 are in the run's sealed record, for signed-in staff") && str_contains($h9, 'href="' . $run . '"') && str_contains($h9, 'rel="noopener"'));
$t('… never a screen\'s address (the staff endpoint isn\'t linked)', !str_contains($h9, 'action=screen'));
$hb = tv_ba_screens(9, [], ['verdict' => 'block', 'blocks' => 2, 'views' => 12, 'sealed' => 1, 'run' => '']);
$t('blocked: the problems counted; one screen said once', str_contains($hb, 'Before and after: blocked: 2 problems · 12 views compared.') && str_contains($hb, '1 screen at 1280 and 390 is in the run') && !str_contains($hb, 'href='));
$hi = tv_ba_screens(9, [], ['verdict' => 'incomplete', 'blocks' => 0, 'views' => 0, 'sealed' => 0, 'run' => $run, 'signins' => ['ops-staff', 'member']]);
$t('couldn\'t be judged: why (the accounts that couldn\'t sign in, by key only) and the run, never a dead end', str_contains($hi, 'couldn&#039;t be judged: ops-staff, member couldn&#039;t sign in') && str_contains($hi, 'Why, in full: <a href="' . $run . '"') && !str_contains($hi, 'said this'));
$t('… with no run known: still says why', str_contains(tv_ba_screens(9, [], ['verdict' => 'incomplete', 'blocks' => 0, 'views' => 0, 'sealed' => 0, 'run' => '', 'signins' => ['member']]), 'member couldn&#039;t sign in.'));
BeforeAfter::keepFold(13, ['verdict' => 'incomplete', 'signins_failed' => ['ops-staff' => 'Connection refused at /admin/x'], 'run' => $run]);
$t('… kept from the verdict: the key, never what it said', BeforeAfter::fold(13)['signins'] === ['ops-staff'] && !str_contains((string) file_get_contents("$S/app/storage/ba-screens/13-fold.json"), 'Connection'));
$t('nothing to say: nothing drawn', tv_ba_screens(9, [], ['verdict' => '', 'blocks' => 0, 'views' => 0, 'sealed' => 0, 'run' => '']) === '');
// an older release: its list kept, but main no longer has the screens and the site held none
BeforeAfter::keepScreens(11, [['page' => '/a', 'size' => 1280, 'before' => 'site-audit/results/beforeafter/screens/11/a-1280-before.jpg', 'after' => 'site-audit/results/beforeafter/screens/11/a-1280-after.jpg']]);
$n = count($reads); $h11 = tv_ba_screens(11, BeforeAfter::screens(11), null);
$t('an older release with none held: a line, no broken image, GitHub not asked', !str_contains($h11, '<img') && str_contains($h11, "Before and after: 2 screens at 1280 and 390 are in the run's sealed record") && count($reads) === $n);
// some held, some not: the held drawn, the rest named
BeforeAfter::keepScreens(12, [['page' => '/b', 'size' => 390, 'before' => 'site-audit/results/beforeafter/screens/12/b-390-before.jpg', 'after' => 'site-audit/results/beforeafter/screens/12/b-390-after.jpg']]);
file_put_contents("$S/app/storage/ba-screens/12-b-390-after.jpg", $jpeg);
$h12 = tv_ba_screens(12, BeforeAfter::screens(12), ['verdict' => 'pass', 'blocks' => 0, 'views' => 3, 'sealed' => 0, 'run' => $run]);
$t('some held: those drawn, the other says it is sealed', substr_count($h12, '<img ') === 1 && str_contains($h12, "Before at 390: in the run's sealed record") && str_contains($h12, 'Before and after: passed · 3 views compared · no problems · 1 page'));
$pdo->exec("INSERT INTO site_releases (id, created_at, updated_at, title, state, checks, files, log, zip_name) VALUES (9, NOW(), NOW(), 'Sealed', 'live', '[]', '[]', '[]', 'sealed-fold.zip')");
$t('the ticket\'s release by its zip: its counts line', str_contains(tv_ba_screens_for_zip($pdo, 'sealed-fold.zip'), 'Before and after: passed · 70 views compared'));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
