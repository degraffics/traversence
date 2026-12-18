<?php
// #2185 (Audit #2041): the Development tab's Ask chip is drawn only in brand palette colours (css-theme-brand.md §2-3).
$root = getcwd();
$f = null;
foreach ([$root.'/app/admin/control-console.php', $root.'/traverse-3way-sync/sync-app/admin/control-console.php'] as $c) {
    if (is_file($c)) { $f = $c; break; }
}
if (!$f) { fwrite(STDERR, "FAIL: control-console.php not found\n"); exit(1); }
$s = file_get_contents($f);
$fail = 0;
if (!preg_match('/#cb \.wq-chip\.ask\{([^}]*)\}/', $s, $m)) { echo "FAIL: .wq-chip.ask rule missing\n"; exit(1); }
$rule = $m[1];
if (stripos($s, '#eef5f0') !== false) { echo "FAIL: #EEF5F0 still present\n"; $fail++; }
if (!preg_match('/background:rgba\(146,190,165,[.\d]+\)/', $rule)) { echo "FAIL: background is not a tint of #92BEA5\n"; $fail++; }
if (stripos($rule, 'border-color:#92BEA5') === false) { echo "FAIL: border lost the sage\n"; $fail++; }
echo $fail ? "FAILED ($fail)\n" : "ok: 3 of 3\n";
exit($fail ? 1 : 0);
