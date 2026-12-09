<?php
// StrayFolders (CEO queue move 1187, 2026-12-09): read-only look at public_html/website_b4762934 and website_b8a47050 through
// cPanel's Fileman API. cPanel is a stand-in (StrayFolders::$fake); no database, no network. Run: TV_TEST=1 php stray-folders.php <root>/app
declare(strict_types=1);
$src = rtrim((string) realpath($argv[1] ?? ''), '/'); if (!is_file($src . '/lib/StrayFolders.php')) { fwrite(STDERR, "usage: php stray-folders.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); require_once $src . '/lib/StrayFolders.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
$H = '/home4/u'; $calls = []; $writes = 0;
$tree = [
  "$H/public_html" => [['file' => 'traversence', 'type' => 'dir'], ['file' => 'website_b4762934', 'type' => 'dir', 'mtime' => 100], ['file' => 'website_b8a47050', 'type' => 'dir'], ['file' => '.htaccess', 'type' => 'file']],
  "$H/public_html/website_b4762934" => [['file' => 'index.html', 'type' => 'file', 'size' => 1200, 'mtime' => 1600000000], ['file' => 'assets', 'type' => 'dir']],
  "$H/public_html/website_b4762934/assets" => [['file' => 'a.css', 'type' => 'file', 'size' => 300, 'mtime' => 1500000000]],
  "$H/public_html/website_b8a47050" => [['file' => '.', 'type' => 'dir'], ['file' => 'x.php', 'type' => 'file', 'size' => 50, 'mtime' => 1700000000]],
];
$domains = ['main_domain' => ['domain' => 'traversence.com', 'documentroot' => "$H/public_html/traversence/website"], 'sub_domains' => [], 'addon_domains' => [['domain' => 'trvgo.us', 'documentroot' => "$H/public_html/traversence/trvgo"]]];
$htaccess = [];
StrayFolders::$fake = function ($m, $f, $q) use (&$calls, &$writes, $tree, &$domains, &$htaccess) {
    $calls[] = "$m::$f";
    if ($m === 'Fileman' && $f === 'list_files') return $tree[$q['dir']] ?? throw new RuntimeException('cPanel: no such folder');
    if ($m === 'DomainInfo' && $f === 'domains_data') return $domains;
    if ($m === 'Fileman' && $f === 'get_file_content') return ['content' => $htaccess[$q['dir']] ?? ''];
    $writes++; throw new RuntimeException('a write call: ' . "$m::$f");
};
$r = StrayFolders::report($H);
$a = $r['folders']['website_b4762934']; $b = $r['folders']['website_b8a47050'];
$t('a folder\'s files are walked into its subfolders', array_column($a['files'], 'path') === ['public_html/website_b4762934/index.html', 'public_html/website_b4762934/assets', 'public_html/website_b4762934/assets/a.css'], $a['files']);
$t('sizes and dates: bytes, newest and oldest', $a['bytes'] === 1500 && $a['newest'] === 1600000000 && $a['oldest'] === 1500000000 && $a['dirs'] === 1);
$t('"." and ".." are never listed', count($b['files']) === 1 && $b['bytes'] === 50);
$t('nothing refers to them: not referenced, and complete', $r['referenced'] === false && $r['complete'] === true, $r);
$t('read-only: every call is a read (list_files, domains_data, get_file_content)', $writes === 0 && !array_filter($calls, fn ($c) => !in_array($c, ['Fileman::list_files', 'DomainInfo::domains_data', 'Fileman::get_file_content'], true)));
$t('the web root\'s first level is shown beside them', count($r['web_root']['entries']) === 4);
// a domain pointing at one
$domains['sub_domains'][] = ['domain' => 'old.traversence.com', 'documentroot' => "$H/public_html/website_b8a47050/site"];
$r = StrayFolders::report($H);
$t('a domain whose document root is inside one: referenced, named', $r['referenced'] === true && $r['domains']['hits'][0]['domain'] === 'old.traversence.com', $r['domains']);
array_pop($domains['sub_domains']);
// an .htaccess naming one
$htaccess["$H/public_html"] = "RewriteEngine On\nRewriteRule ^old/ /website_b4762934/ [L]\n";
$r = StrayFolders::report($H);
$t('an .htaccess naming one: referenced', $r['referenced'] === true && str_contains($r['htaccess']['hits'][0], 'website_b4762934'), $r['htaccess']);
$htaccess = [];
// failures say so and never claim complete
StrayFolders::$fake = function ($m, $f, $q) { throw new RuntimeException('cPanel refused the API token.'); };
$r = StrayFolders::report($H);
$t('cPanel refusing: errors kept, not complete, not claimed unreferenced-and-safe', $r['complete'] === false && $r['folders']['website_b4762934']['error'] !== '' && $r['domains']['error'] !== '', $r);
// names are fixed
$t('another folder name is refused', StrayFolders::listing('traversence', $H)['error'] !== '' && StrayFolders::listing('../x', $H)['files'] === []);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
