<?php
// #2133: the company identity page keeps its cards. Release #408 was stopped by the before-and-after check (67 cards before,
// 3 after) when its build replaced the page; this test keeps a later build from dropping the page's sections again (R3).
// Static: reads the live mirror's source, no database.
// Run: php identity-cards-test.php <root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
$f = "$app/admin/identity-console.php";
if (!is_file($f)) { fwrite(STDERR, "usage: php identity-cards-test.php <root>/app\n"); exit(2); }
$src = (string) file_get_contents($f);
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . json_encode($got) : '') . "\n"; } };
$lint = shell_exec('php -l ' . escapeshellarg($f) . ' 2>&1');
$t('identity-console.php parses', str_contains((string) $lint, 'No syntax errors'), $lint);
$t('the entry point exists', str_contains($src, 'function tv_admin_mod_identity(PDO $pdo): string'));
$t('Legal identity card', str_contains($src, '<h3 style="margin:0 0 .2rem">Legal identity</h3>'));
$t('Employer Identification Number (EIN) heading and card', str_contains($src, 'id="ci-ein">Employer Identification Number (EIN)</h2>'));
$t('CP 575 card', str_contains($src, 'id="ci-doc">The IRS\\\'s letter (CP 575)</h2>'));
$t('the log fold', str_contains($src, 'Who did what, and who saw it'));
$t('four ak-card blocks at least', substr_count($src, 'ak-card') >= 4, substr_count($src, 'ak-card'));
$m = (string) @file_get_contents("$app/admin/manifests.php");
$t('manifests.php registers identity', (bool) preg_match("/'identity'\s*=>\s*\\\$W\('Company identity'.*tv_admin_mod_identity/", $m));
echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
