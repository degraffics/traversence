<?php
// A link that opens a file or staging must never land on raw JSON (Work-queue #1980; R24, R26): ak_nav_fail answers a page
// with the reason and the way forward; posted calls and the page's own check=1 fetch keep the JSON. Run: php nav-fail.php <api.php>
$src = file_get_contents($argv[1] ?? __DIR__ . '/../../../traverse-3way-sync/sync-storage/admin/api.php');
preg_match('/\/\*\*\n \* A link that opens.*?\n}\n\/\*\* True where.*?\n}\n/s', $src, $m) or exit("FAIL: helpers not found\n");
eval('?><?php ' . preg_replace('/^<\?php/', '', $m[0]));
if (($argv[2] ?? '') === 'child') { $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/admin/api/config/releases?action=enter&id=410'; ak_nav_fail('Staging is being refreshed.'); }
$bad = 0; $t = function (string $n, bool $ok) use (&$bad) { echo ($ok ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$ok) $bad++; };
foreach (['enter', 'download', 'report', 'doc'] as $a) { $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = []; $t("GET $a is a navigation", ak_is_nav($a)); }
$_SERVER['REQUEST_METHOD'] = 'GET'; $t('GET list is not', !ak_is_nav('list'));
$_GET = ['check' => '1']; $t('GET enter check=1 keeps JSON', !ak_is_nav('enter'));
$_GET = []; $_SERVER['REQUEST_METHOD'] = 'POST'; $t('POST enter keeps JSON', !ak_is_nav('enter'));
$h = (string) shell_exec(PHP_BINARY . ' -d display_errors=0 ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($argv[1] ?? '') . ' child 2>/dev/null');
$t('says why', str_contains($h, 'Staging is being refreshed.')); $t('is a page, not JSON', str_starts_with($h, '<!doctype html>') && !str_contains($h, '"ok"'));
$t('offers try again, back and our team', str_contains($h, 'Try again') && str_contains($h, '/admin/config/releases') && str_contains($h, 'Ask our team'));
exit($bad ? 1 : 0);
