<?php
// paid-ledger-test (Work-queue #6): the Ledger tab lists one row per paid account (cap, spend, bills, source), read only.
// Run: php paid-ledger-test.php <root>/app   (needs the app's database, as backoff-gate.php)
declare(strict_types=1);
$app = $argv[1];
if (is_file($app . '/admin/Access.php')) require_once $app . '/admin/Access.php';
require_once $app . '/lib/Database.php';
require_once $app . '/lib/PaidLedger.php';
require_once $app . '/admin/paid-ledger-console.php';
if (!function_exists('tv_w_e')) { function tv_w_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
$pdo = Database::connection();
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$rows = PaidLedger::rows($pdo);
$t('rows come back as a list', is_array($rows));
foreach ($rows as $r) {
    $ok = isset($r['key'], $r['name'], $r['cap'], $r['spend'], $r['bills'], $r['source']) && $r['cap'] !== '' && $r['source'] !== '' && $r['spend'] >= 0;
    $t('row ' . $r['key'] . ' has name, cap, spend, bills and source', $ok, $r);
}
$html = tv_admin_mod_paid_ledger($pdo);
$t('the tab draws a table or the empty line with a way forward', str_contains($html, 'pl-t') || str_contains($html, 'Service register'));
$t('bill links count outbound taps', !str_contains($html, 'href="http') || str_contains($html, 'data-out'));
echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
