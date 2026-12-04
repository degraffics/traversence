<?php
// A release's landing page is never an endpoint (Work-queue ticket "Admin links that open staging or a file land on raw JSON";
// R24): Releases::pages() skips website/admin/api.php and website/api/*, so "Open it on staging" lands on a page, not JSON.
// Run: php pages-not-endpoints.php <Releases.php>   (the method is lifted and run on its own)
$src = file_get_contents($argv[1]); preg_match('/public static function pages\(array \$r\): array\n    \{.*?\n    \}\n/s', $src, $m) or exit("FAIL: pages() not found\n");
eval('class RelStub { private static function changes($r) { return []; } private static function pathOf($w) { return ""; } ' . $m[0] . ' }');
$r = ['files' => ['website/admin/api.php' => 1, 'website/api/x.php' => 1, 'website/faq.php' => 1, 'website/admin/index.php' => 1, 'app/lib/A.php' => 1]];
$p = RelStub::pages($r); $bad = 0;
foreach ([['no /admin/api.php', !in_array('/admin/api.php', $p, true)], ['no /api/x.php', !in_array('/api/x.php', $p, true)], ['keeps /faq.php', in_array('/faq.php', $p, true)], ['keeps /admin/', in_array('/admin/', $p, true)]] as [$n, $ok]) { echo ($ok ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$ok) $bad++; }
exit($bad ? 1 : 0);
