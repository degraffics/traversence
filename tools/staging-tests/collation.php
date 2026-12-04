<?php
// Staging's nightly full pass failed 3 nights ("illegal mix of collations", StagingSync.php passTable): both comparisons of stg_base's
// key with live's key now name utf8mb4_unicode_ci on each side. A source check (no database): php collation.php <app folder>
$app = rtrim($argv[1] ?? '', '/'); $s = (string) @file_get_contents("$app/lib/StagingSync.php"); $f = 0;
foreach (["AND b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql(\$m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci", "' l ON b.k COLLATE utf8mb4_unicode_ci = ' . self::keySql(\$m['pk'], 'l') . ' COLLATE utf8mb4_unicode_ci WHERE"] as $n) { $ok = str_contains($s, $n); echo ($ok ? '  ok  ' : 'FAIL  ') . substr($n, 0, 40) . "\n"; if (!$ok) $f++; }
$bare = preg_match("/b\\.k = ' \\. self::keySql/", $s); echo ($bare ? 'FAIL' : '  ok ') . "  no bare b.k = keySql comparison\n"; if ($bare) $f++;
exit($f ? 1 : 0);
