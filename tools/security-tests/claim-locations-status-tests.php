<?php
// Static: the 'locations' case must check claim status before reading siblings. No database needed.
$src = file_get_contents(__DIR__ . '/../../sync-storage/listing/api/claim.php');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $msg . "\n"; if (!$ok) $fail++; };

$start = strpos($src, "case 'locations':");
$end = strpos($src, "case 'add_locations':");
$check($start !== false && $end !== false && $end > $start, "locations case found");
$case = substr($src, (int) $start, (int) $end - (int) $start);

$owner = strpos($case, "(int) \$c['user_id'] !== \$uid");
$status = strpos($case, "\$c['status']");
$sib = strpos($case, 'Claims::siblings');
$check($owner !== false, 'owner check kept');
$check($status !== false && $sib !== false && $status < $sib, 'status checked before siblings are read');
$check($owner !== false && $status !== false && $owner < $status, 'owner check comes first');
$check(preg_match("/in_array\(\(string\) \\\$c\['status'\], \['managed', 'verified', 'on_hold'\], true\)/", $case) === 1, 'open set is exactly managed, verified, on_hold');
$check(substr_count($case, "Response::error('Claim not found.', 404, 'not_found')") === 2, 'same 404 text on both refusals');
$check(!preg_match('/withdrawn|declined/', $case), 'no closed statuses allowed by name');
exit($fail ? 1 : 0);
