<?php
// tools/design-gate-tests/screens.php: a release's before-and-after screens on the site (queue move 25, part d) on a real
// MariaDB, with the live app and this build's files over it, GitHub faked: the verdict's screens kept only under the
// release's own folder; the release record keeps them; BeforeAfter::screen reads one from GitHub once, a JPEG only, then from
// its own copy; a path from elsewhere is never read; the card's and the ticket's fold draws each page at 1280 and 390.
//   php screens.php <live sync-app> <this build's folder>    (database bs_test)
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php screens.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
$S = sys_get_temp_dir() . '/bs-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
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
$h = tv_ba_screens(7, $sc);
$t('the fold: one line naming the pages and the sizes', str_contains($h, '<details') && str_contains($h, 'Before and after: 2 pages at 1280 and 390'));
$t('… each screen through the staff endpoint, with its words as alt text, lazy', substr_count($h, '<img ') === 4 && str_contains($h, '/admin/api/config/releases?action=screen&amp;id=7&amp;i=0&amp;w=after') && str_contains($h, 'alt="After: /plans.php at 1280 wide"') && str_contains($h, 'loading="lazy"'));
$t('… a new page says so instead of an empty box', str_contains($h, 'Before at 390: a new page, nothing before'));
$t('none: nothing drawn', tv_ba_screens(7, []) === '');
BeforeAfter::keepScreens(7, $v);
$t('the ticket\'s release by its zip: the same fold', str_contains(tv_ba_screens_for_zip($pdo, 'plans-renew.zip'), 'Before and after: 2 pages') && tv_ba_screens_for_zip($pdo, 'nope.zip') === '');
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
