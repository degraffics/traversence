<?php
// Ticket #231: the claim page's `locations` action must refuse a claim that is no longer open. Static. Run: php tools/security-tests/claim-locations-status-test.php [path/to/claim.php]
$file = $argv[1] ?? __DIR__ . '/../../sync-storage/listing/api/claim.php';
$src = @file_get_contents($file); if ($src === false) { fwrite(STDERR, "cannot read $file\n"); exit(2); }
$f = 0; function check(bool $ok, string $w): void { global $f; echo ($ok ? 'PASS ' : 'FAIL ') . $w . "\n"; if (!$ok) $f++; }
$i = strpos($src, "case 'locations':"); $j = strpos($src, "case 'add_locations':"); $b = ($i !== false && $j !== false) ? substr($src, $i, $j - $i) : '';
check($b !== '', 'locations block found');
check(str_contains($b, "(int) \$c['user_id'] !== \$uid"), 'owner check kept (R3)');
check(preg_match("/in_array\(\(string\) \\\$c\['status'\], \['managed', 'verified', 'on_hold'\], true\)\) Response::error\('Claim not found\.', 404/", $b) === 1, 'closed statuses get the same 404');
check(strpos($b, "['status']") < strpos($b, 'Claims::siblings'), 'status is checked before siblings are read');
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $o, $rc); check($rc === 0, 'php -l');
echo $f ? "$f failing\n" : "all passed\n"; exit($f ? 1 : 0);
