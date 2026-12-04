<?php
// Ticket #221 (CIO F1): the geo (map) rows of SearchIndex must skip private_location rows. Static. Run: php tools/search-tests/map_private_location_test.php [path/to/SearchIndex.php]
$file = $argv[1] ?? __DIR__ . '/../../sync-app/lib/SearchIndex.php';
$src = @file_get_contents($file); if ($src === false) { fwrite(STDERR, "cannot read $file\n"); exit(2); }
$f = 0; function check(bool $ok, string $w): void { global $f; echo ($ok ? 'PASS ' : 'FAIL ') . $w . "\n"; if (!$ok) $f++; }
check(preg_match("/if \(!empty\(\\\$o\['geo'\]\)\) \\\$w\[\] = '[^']*si\.private_location = 0'/", $src) === 1, 'geo filter adds si.private_location = 0');
check(str_contains($src, "si.lat IS NOT NULL AND si.lon IS NOT NULL"), 'point filter kept (R3)');
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $o, $rc); check($rc === 0, 'php -l');
echo $f ? "$f failing\n" : "all passed\n"; exit($f ? 1 : 0);
