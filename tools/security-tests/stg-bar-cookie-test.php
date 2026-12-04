<?php
// Ticket #236: stg-bar.php must refuse a challenge cookie value that could split a header. Run: php tools/security-tests/stg-bar-cookie-test.php [path/to/stg-bar.php]
$file = $argv[1] ?? __DIR__ . '/../../sync-storage/api/stg-bar.php';
$src = @file_get_contents($file); if ($src === false) { fwrite(STDERR, "cannot read $file\n"); exit(2); }
$f = 0; function check(bool $ok, string $w): void { global $f; echo ($ok ? 'PASS ' : 'FAIL ') . $w . "\n"; if (!$ok) $f++; }
check(preg_match('/function stg_bar_cookie_value_ok\(string \$v\): bool\s*\{.*?\n\}/s', $src, $m) === 1, 'validator exists');
if ($m) { eval($m[0]);
  foreach (['', 'abc123', 'a.b-c_d'] as $v) check(stg_bar_cookie_value_ok($v), 'accepts ' . json_encode($v));
  foreach (["a\r\nX: y", "a\nb", "a;b", 'a b', 'a"b', "a'b", "a\x00b", "a\x7fb", "a\xffb"] as $v) check(!stg_bar_cookie_value_ok($v), 'refuses ' . json_encode($v)); }
check(str_contains($src, '|| !stg_bar_cookie_value_ok($hm[2])) break;'), 'retry refused on a bad value');
check(str_contains($src, "(\$hm[2] !== '' ? \$hm[2] : '1')"), 'empty value still becomes 1 (R3)');
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $o, $rc); check($rc === 0, 'php -l');
echo $f ? "$f failing\n" : "all passed\n"; exit($f ? 1 : 0);
