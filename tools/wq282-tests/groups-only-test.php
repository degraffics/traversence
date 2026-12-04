<?php
// Static check: tv_cb_wq_groups accepts $only and orders its groups by TV_WQ_SECTIONS.
// Usage: php tools/wq282-tests/groups-only-test.php path/to/helper-file.php
if ($argc < 2) { fwrite(STDERR, "usage: php groups-only-test.php <helper-file>\n"); exit(2); }
$src = file_get_contents($argv[1]);
if ($src === false) { fwrite(STDERR, "cannot read {$argv[1]}\n"); exit(2); }

$fails = 0;
$check = function (bool $ok, string $what) use (&$fails) {
    echo ($ok ? 'PASS' : 'FAIL') . ": $what\n";
    if (!$ok) $fails++;
};

$found = preg_match('/function tv_cb_wq_groups\s*\(.*?\n\}/s', $src, $m);
$check((bool) $found, 'tv_cb_wq_groups is present');
$body = $found ? $m[0] : '';

$check((bool) preg_match('/function tv_cb_wq_groups\(PDO \$pdo, array \$only = \[\]\): array/', $body),
    'signature takes array $only = []');
$check((bool) preg_match('/if \(\$only\)/', $body), 'branches on non-empty $only');
$check((bool) preg_match('/foreach \(TV_WQ_SECTIONS as \$key => \$def\)/', $body),
    'only-branch iterates TV_WQ_SECTIONS (gives TV_WQ_SECTIONS order)');
$check((bool) preg_match('/in_array\(\$key, \$only, true\)/', $body),
    'only-branch selects by listed keys');
$check((bool) preg_match('/\$out\[\] = \[\$def\[0\], \$rows\]/', $body),
    'only-branch labels each group with the section name ($def[0])');
$check((bool) preg_match("/'wait' => array_values\(\\\$all\['needs'\] \?\? \[\]\)/", $body),
    "'wait' unchanged");

echo $fails ? "$fails failed\n" : "all passed\n";
exit($fails ? 1 : 0);
