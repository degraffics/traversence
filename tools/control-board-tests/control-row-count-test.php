<?php
// #2132: the System Control Board keeps its rows. Release #405 was stopped by the before-and-after check (241 rows before,
// 216 after) because its build started from a stale copy of control-console.php; this test keeps a later build from
// dropping the board's builders again (R3). Static: reads the live mirror's source, no database.
// Run: php control-row-count-test.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
$f = "$app/admin/control-console.php";
if (!is_file($f)) { fwrite(STDERR, "usage: php control-row-count-test.php <root>/app\n"); exit(2); }
$src = (string) file_get_contents($f);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . json_encode($got) : '') . "\n"; } };
$lint = shell_exec('php -l ' . escapeshellarg($f) . ' 2>&1');
$t('control-console.php parses', str_contains((string) $lint, 'No syntax errors'), $lint);
$t('the board\'s entry point exists', (bool) preg_match('/^function tv_admin_mod_control\(PDO \$pdo\): string/m', $src));
// the floors at the time of this ticket: the board's builders and cards may grow, never shrink
$fns = preg_match_all('/^function \w+/m', $src);
$cards = substr_count($src, 'ak-card');
$t('the board keeps its 92 builders', $fns >= 92, $fns);
$t('the board keeps its cards (30)', $cards >= 30, $cards);
$m = (string) @file_get_contents("$app/admin/manifests.php");
$t('manifests.php registers the board as "System Control Board"', (bool) preg_match("/'control'\s*=>\s*\\\$W\('System Control Board'.*tv_admin_mod_control/", $m));
echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
