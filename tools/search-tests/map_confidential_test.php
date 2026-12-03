<?php
// Ticket #221: map view must not send confidential listings' pins. Static; no database.
$file = $argv[1] ?? __DIR__ . '/../../sync-storage/api/search_listings.php';
$src = @file_get_contents($file);
if ($src === false) { fwrite(STDERR, "cannot read $file\n"); exit(2); }

$fails = 0;
function check(bool $ok, string $what): void { global $fails; echo ($ok ? 'PASS ' : 'FAIL ') . $what . "\n"; if (!$ok) $fails++; }

$start = strpos($src, "if (\$view === 'map') {");
$end   = strpos($src, '// ---- The requested page');
check($start !== false && $end !== false && $end > $start, 'map block found');
$map = ($start !== false && $end !== false) ? substr($src, $start, $end - $start) : '';

$sel = preg_match('/SELECT x\.id,[^"]*FROM \(\$pinInner\)/s', $map, $m) ? $m[0] : '';
check(str_contains($sel, 'x.category_id'), 'pin SELECT carries x.category_id');

$conf = strpos($map, 'ListingSafety::isConfidential');
$push = strpos($map, '$pins[] =');
$mgd  = strpos($map, 'ListingActions::managedSet');
check($conf !== false, 'map block calls ListingSafety::isConfidential');
check($conf !== false && $push !== false && $conf < $push, 'confidential test runs before pins are built');
check($conf !== false && $mgd !== false && $conf < $mgd, 'confidential rows dropped before managedSet');
check((bool)preg_match("/isConfidential\(\s*\\\$r\['category_id'\][^;]*\\\$r\['business_name'\]/s", $map), 'same inputs as cards (category_id, raw business_name)');
check(!preg_match("/'truncated'\s*=>[^\n]*count\(\\\$pins\)/", $map), 'truncated not computed from kept pins');

// R3: nothing removed
foreach (["'phone' =>", "'managed' =>", "'is_claimed' =>", "'is_verified' =>", "'total' => \$total", "'center' =>", "'scope' =>", 'LIMIT " . MAX_PINS', 'x.lat IS NOT NULL'] as $keep) {
    check(str_contains($map, $keep), "kept: $keep");
}
check(str_contains($src, "if (\$private) { \$l['lat'] = null; \$l['lon'] = null; }"), 'card path unchanged');

if (function_exists('exec')) {
    exec('php -l ' . escapeshellarg($file) . ' 2>&1', $out, $rc);
    check($rc === 0, 'php -l');
}
echo $fails ? "$fails failing\n" : "all passed\n";
exit($fails ? 1 : 0);
