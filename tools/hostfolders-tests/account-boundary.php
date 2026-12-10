<?php
// AccountBoundary (#746, which replaced #633; Jason, 2026-12-09): sessions, agents and site code act only inside
// Traversence's own folders on the shared Bluehost account (public_html/traversence/, public_html/traversence/trvgo/,
// staging.trvgo.us/, traversence-private/). Builds a stand-in home folder with real folders and symlinks, then proves the
// refusals (m2servcore.com, public_html/website_b4762934, ../ and symlink escapes) and the allowed paths, through
// AccountBoundary and through CPanel::uapi / api2 (the guard runs before anything is sent). No database, no network.
// Run: TV_TEST=1 php account-boundary.php <root>/app
declare(strict_types=1);
$src = rtrim((string) realpath($argv[1] ?? ''), '/'); if (!is_file($src . '/lib/AccountBoundary.php')) { fwrite(STDERR, "usage: php account-boundary.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); foreach (['CPANEL_HOST', 'CPANEL_USER', 'CPANEL_TOKEN'] as $k) putenv($k);
require_once $src . '/lib/AccountBoundary.php'; require_once $src . '/lib/CPanel.php'; require_once $src . '/lib/StrayFolders.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
$refused = function (callable $f): string { try { $f(); return ''; } catch (AccountBoundaryRefused $e) { return $e->getMessage(); } catch (Throwable $e) { return 'OTHER: ' . $e->getMessage(); } };

// a stand-in account home: our folders, another site's, and links that try to step out
$H = sys_get_temp_dir() . '/tv-boundary-' . bin2hex(random_bytes(4));
foreach (['public_html/traversence/website', 'public_html/traversence/app/lib', 'public_html/traversence/trvgo', 'public_html/website_b4762934', 'public_html/website_b8a47050',
          'public_html/m2servcore.com', 'staging.trvgo.us/public_html/traversence', 'traversence-private/claims', 'public_html/traversence-evil'] as $d) mkdir("$H/$d", 0755, true);
symlink("$H/public_html/website_b4762934", "$H/public_html/traversence/website/escape");            // a link inside ours to theirs
symlink('../../website_b4762934/new.php', "$H/public_html/traversence/website/dangling.php");      // a dangling link to a file not there yet
symlink("$H/public_html/traversence/app", "$H/traversence-private/applink");                         // a link from ours to ours
AccountBoundary::$home = $H;
register_shutdown_function(function () use ($H) { exec('rm -rf ' . escapeshellarg($H)); });

// the four, and only the four
$t('the list is Jason\'s four (2026-12-09), in one place', AccountBoundary::ROOTS === ['public_html/traversence', 'public_html/traversence/trvgo', 'staging.trvgo.us', 'traversence-private']);
foreach (['public_html/traversence', 'public_html/traversence/app/lib/X.php', "$H/public_html/traversence/trvgo/index.php", 'staging.trvgo.us/public_html/traversence/.htaccess',
          'traversence-private/claims/new/file.pdf', '~/traversence-private', 'traversence-private/applink/lib', 'public_html/traversence/website/../app/lib'] as $p)
    $t('allowed: ' . $p, AccountBoundary::inside($p) && $refused(fn () => AccountBoundary::check($p, 'test')) === '');

// m2servcore.com and the website_* folders
foreach (['public_html/website_b4762934', 'public_html/website_b4762934/index.php', "$H/public_html/website_b8a47050", 'public_html/m2servcore.com/index.html', "$H/m2servcore.com",
          '~/public_html/website_b4762934', 'public_html', "$H/.env", $H, '/etc/passwd', 'public_html/traversence-evil/x', 'traversence-private2'] as $p) {
    $m = $refused(fn () => AccountBoundary::check($p, 'A test write'));
    $t('refused: ' . $p, str_starts_with($m, 'Refused: A test write') && str_contains($m, 'Jason, 2026-12-09') && str_contains($m, 'Nothing was changed'), $m);
}
// ../ escapes, and links
foreach (['public_html/traversence/../website_b4762934/x.php', 'public_html/traversence/app/../../website_b4762934', 'staging.trvgo.us/../public_html/website_b4762934',
          'traversence-private/../../../etc', "$H/public_html/traversence/./../m2servcore.com", 'public_html/traversence/website/escape/index.php',
          'public_html/traversence/website/escape', 'public_html/traversence/website/dangling.php', 'public_html/traversence/website/escape/../website_b8a47050'] as $p)
    $t('escape refused: ' . $p, !AccountBoundary::inside($p) && str_starts_with($refused(fn () => AccountBoundary::check($p)), 'Refused:'), AccountBoundary::resolve($p));
$t('a link is judged by where it goes: escape/… resolves into website_b4762934', AccountBoundary::resolve('public_html/traversence/website/escape/a') === "$H/public_html/website_b4762934/a");
$t('a link then ../ goes where the filesystem goes (not where the letters say): escape/../website_b8a47050 is public_html/website_b8a47050', AccountBoundary::resolve('public_html/traversence/website/escape/../website_b8a47050') === "$H/public_html/website_b8a47050");

// every cPanel call: the guard (Fileman writes refused outside, reads report only inside the home)
$c = fn (string $m, string $f, array $q, ?callable $cron = null) => $refused(fn () => AccountBoundary::cpanel($m, $f, $q, $cron));
$t('Fileman save_file_content into website_b4762934: refused', str_starts_with($c('Fileman', 'save_file_content', ['dir' => "$H/public_html/website_b4762934", 'file' => 'index.php', 'content' => 'x']), 'Refused: cPanel Fileman::save_file_content'));
$t('Fileman save_file_content with a file name stepping out (../): refused', str_starts_with($c('Fileman', 'save_file_content', ['dir' => 'public_html/traversence', 'file' => '../website_b4762934/x.php']), 'Refused:'));
$t('Fileman save_file_content inside ours: sent', $c('Fileman', 'save_file_content', ['dir' => 'public_html/traversence/website', 'file' => 'robots.txt']) === '');
$t('API 2 fileop, one of several files outside: refused', str_starts_with($c('Fileman', 'fileop', ['op' => 'move', 'sourcefiles' => "$H/public_html/traversence/a,$H/public_html/m2servcore.com/b", 'destfiles' => "$H/traversence-private"]), 'Refused:'));
$t('API 2 fileop moving into another site: refused', str_starts_with($c('Fileman', 'fileop', ['op' => 'move', 'sourcefiles' => "$H/public_html/traversence/a", 'destfiles' => "$H/public_html/website_b4762934"]), 'Refused:'));
$t('a Fileman change naming no folder (empty_trash): refused', str_contains($c('Fileman', 'empty_trash', []), 'names no folder'));
$t('a read-only listing of website_b4762934: allowed, reports only', $c('Fileman', 'list_files', ['dir' => "$H/public_html/website_b4762934"]) === '' && $c('Fileman', 'get_file_content', ['dir' => "$H/public_html", 'file' => '.htaccess']) === '');
$t('a read outside the account\'s home: refused', str_contains($c('Fileman', 'get_file_content', ['dir' => '/etc', 'file' => 'passwd']), 'outside the hosting account\'s home'));
$t('a subdomain served from staging.trvgo.us/: sent', $c('SubDomain', 'addsubdomain', ['domain' => 'staging', 'rootdomain' => 'trvgo.us', 'dir' => 'staging.trvgo.us/public_html/traversence']) === '');
$t('a subdomain served from public_html/staging.trvgo.us/ (not one of the four): refused', str_starts_with($c('SubDomain', 'addsubdomain', ['domain' => 'staging', 'rootdomain' => 'trvgo.us', 'dir' => 'public_html/staging.trvgo.us/public_html/traversence']), 'Refused:'));
$t('a document root moved onto website_b4762934: refused', str_starts_with($c('SubDomain', 'changedocroot', ['subdomain' => 'x', 'rootdomain' => 'trvgo.us', 'dir' => 'public_html/website_b4762934']), 'Refused:'));
$t('calls that name no folder (DNS, Mysql) pass untouched', $c('DNS', 'mass_edit_zone', ['zone' => 'trvgo.us', 'serial' => '1']) === '' && $c('Mysql', 'create_database', ['name' => 'x']) === '');

// cron lines: ours only
$ours = "/usr/local/bin/php $H/public_html/traversence/app/scripts/batch_tick.php >/dev/null 2>&1";
$theirs = "/usr/local/bin/php $H/public_html/website_b4762934/cron.php >/dev/null 2>&1";
$lines = fn () => [['line' => 1, 'linekey' => 'a', 'command' => $ours], ['line' => 2, 'linekey' => 'b', 'command' => $theirs], ['line' => 3, 'linekey' => 'c', 'command' => 'curl -s https://m2servcore.com/tick'], 4];
$t('add a line running our script: sent', $c('Cron', 'add_line', ['command' => $ours, 'minute' => '*']) === '');
$t('add a line on staging\'s copy: sent', $c('Cron', 'add_line', ['command' => "/usr/local/bin/php $H/staging.trvgo.us/public_html/traversence/app/scripts/x.php"]) === '');
$t('add a line running another site\'s script: refused', str_contains($c('Cron', 'add_line', ['command' => $theirs]), 'isn\'t one of Traversence\'s scripts'));
$t('add a line naming no path of ours: refused', str_starts_with($c('Cron', 'add_line', ['command' => 'curl -s https://example.com/']), 'Refused:'));
$t('add a line mixing ours and theirs: refused', str_starts_with($c('Cron', 'add_line', ['command' => "$ours; $theirs"]), 'Refused:'));
$t('remove our line: sent', $c('Cron', 'remove_line', ['line' => 1, 'linekey' => 'a'], $lines) === '');
$t('remove another site\'s line: refused', str_contains($c('Cron', 'remove_line', ['line' => 2, 'linekey' => 'b'], $lines), 'isn\'t one of Traversence\'s'));
$t('remove a line with no path (curl another site): refused', str_starts_with($c('Cron', 'remove_line', ['line' => 3, 'linekey' => 'c'], $lines), 'Refused:'));
$t('edit another site\'s line into ours: refused (the line there is checked)', str_starts_with($c('Cron', 'edit_line', ['line' => 2, 'linekey' => 'b', 'command' => $ours], $lines), 'Refused:'));
$t('a line it can\'t find: refused', str_contains($c('Cron', 'remove_line', ['line' => 9, 'linekey' => 'z'], $lines), 'couldn\'t find the line'));
$t('listing the lines: a read', $c('Cron', 'listcron', []) === '');

// end to end: CPanel refuses before it would send (no cPanel set up here, so an allowed call stops at "isn't connected")
$e = function (callable $f) { try { $f(); return ['none', '']; } catch (AccountBoundaryRefused $x) { return ['refused', $x->getMessage()]; } catch (RuntimeException $x) { return ['other', $x->getMessage()]; } };
[$k, $m] = $e(fn () => CPanel::uapi('Fileman', 'save_file_content', ['dir' => 'public_html/website_b4762934', 'file' => 'index.php', 'content' => '']));
$t('CPanel::uapi into m2servcore.com\'s folder: refused before anything is sent', $k === 'refused' && str_contains($m, 'public_html/website_b4762934'), $m);
[$k, $m] = $e(fn () => CPanel::api2('Fileman', 'fileop', ['op' => 'unlink', 'sourcefiles' => 'public_html/traversence/../website_b8a47050/x']));
$t('CPanel::api2 with a ../ escape: refused before anything is sent', $k === 'refused', $m);
[$k, $m] = $e(fn () => CPanel::uapi('Fileman', 'save_file_content', ['dir' => 'public_html/traversence/website', 'file' => 'robots.txt']));
$t('CPanel::uapi inside ours: passes the boundary (stops only at the missing connection)', $k === 'other' && str_contains($m, 'isn\'t connected'), [$k, $m]);
[$k, $m] = $e(fn () => CPanel::api2('Cron', 'remove_line', ['line' => 5, 'linekey' => 'q']));
$t('CPanel::api2 removing a cron line reads the line first (here: the read can\'t be made, so nothing is removed)', $k !== 'none', [$k, $m]);

// StrayFolders: report only, and says whose they are
StrayFolders::$fake = fn ($m, $f, $q) => $f === 'domains_data' ? [] : [];
$r = StrayFolders::report($H);
$t('the stray-folders report says they aren\'t ours and offers nothing to do', $r['ours'] === false && str_contains($r['note'], 'm2servcore.com') && !array_key_exists('actions', $r));

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
