<?php
// Ticket #234: api/upload.php must not echo a database fault's text and must catch a failed connection. Static.
// Run: php tools/security-tests/upload-pdo-error-test.php [path/to/upload.php]
$file = $argv[1] ?? __DIR__ . '/../../sync-storage/api/upload.php';
$src = @file_get_contents($file); if ($src === false) { fwrite(STDERR, "cannot read $file\n"); exit(2); }
$f = 0; function check(bool $ok, string $w): void { global $f; echo ($ok ? 'PASS ' : 'FAIL ') . $w . "\n"; if (!$ok) $f++; }
$t = strpos($src, "\ntry {"); $c = strpos($src, '$pdo = Database::connection();');
check($t !== false && $c !== false && $c > $t, 'Database::connection() is inside the try');
$p = strpos($src, 'catch (PDOException'); $r = strpos($src, 'catch (RuntimeException');
check($p !== false && $r !== false && $p < $r, 'PDOException caught before RuntimeException');
$blk = $p !== false ? substr($src, $p, $r - $p) : '';
check($blk !== '' && !str_contains($blk, 'getMessage(), 409'), 'PDOException block does not send getMessage()');
check(str_contains($blk, "409, 'error'") && str_contains($blk, 'error_log'), 'status and code kept, detail logged');
check(str_contains($src, "Response::error(\$x->getMessage(), 409, 'error');"), 'visitor-facing RuntimeException unchanged (R3)');
check(str_contains($src, 'catch (InvalidArgumentException'), 'InvalidArgumentException branch kept');
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $o, $rc); check($rc === 0, 'php -l');
echo $f ? "$f failing\n" : "all passed\n"; exit($f ? 1 : 0);
