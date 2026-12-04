tools/security-tests/claim-locations-status-tests.php
```php
<?php
// Static: the 'locations' case must check claim status before reading siblings. No database needed.
$src = file_get_contents(__DIR__ . '/../../sync-storage/listing/api/claim.php');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $msg . "\n"; if (!$ok) $fail++; };

// Source with //, # and /* */ comments removed (strings and code kept).
// $src is a fragment that starts mid-switch, so prefix an opening tag to make it PHP code,
// then drop that tag token from the output.
function code_only(string $src): string {
    $out = '';
    $tokens = token_get_all('<?php ' . $src);
    array_shift($tokens);
    foreach ($tokens as $t) {
        if (is_array($t)) {
            if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) continue;
            $out .= $t[1];
        } else {
            $out .= $t;
        }
    }
    return $out;
}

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
$check(!preg_match('/withdrawn|declined/', code_only($case)), 'no closed statuses allowed by name');
exit($fail ? 1 : 0);
```