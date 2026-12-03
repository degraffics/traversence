<?php
// Ticket #225: api/trips.php must not echo a database fault's text. Static. Run: php tools/trips-tests/trips_pdo_error_test.php [path/to/trips.php]
$file = $argv[1] ?? __DIR__ . '/../../sync-storage/api/trips.php';
$src = @file_get_contents($file); if ($src === false) { fwrite(STDERR, "cannot read $file\n"); exit(2); }
$f = 0; function check(bool $ok, string $w): void { global $f; echo ($ok ? 'PASS ' : 'FAIL ') . $w . "\n"; if (!$ok) $f++; }
$p = strpos($src, 'catch (PDOException'); $r = strpos($src, 'catch (RuntimeException');
check($p !== false && $r !== false && $p < $r, 'PDOException caught before RuntimeException');
$blk = $p !== false ? substr($src, $p, ($r ?: strlen($src)) - $p) : '';
check($blk !== '' && !str_contains($blk, 'getMessage(), 422'), 'PDOException block does not send getMessage() to the visitor');
check(str_contains($blk, "error_log('api/trips: '"), 'detail is logged');
check(str_contains($blk, "422, 'refused'"), 'status and code kept (R3)');
check(str_contains($blk, 'try { if ($pdo->inTransaction()) $pdo->rollBack(); } catch'), 'rollback guarded');
check(str_contains($src, "Response::error(\$e->getMessage(), 422, 'refused');"), 'trips own refusals unchanged');
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $o, $rc); check($rc === 0, 'php -l');
echo $f ? "$f failing\n" : "all passed\n"; exit($f ? 1 : 0);
