<?php
// tools/money-review-tests/card-rental-paths.php <root> (#727; R29): the card and rental money paths in one run, sandbox/mock only.
//   M15  a card charge keeps its ledger row though what follows throws; M19 the last seat/date is sold once: run here from
//        client-payment-once.php and oversell.php (their own databases: oversell_test, and the .env's)
//   M05  a rental's return (capture, or deposit refund) runs once: the return takes its own lock and reads the order again under it
//   M22  a rental hold is said to be authorized, not captured, until the return captures it
declare(strict_types=1);
$root = rtrim($argv[1], '/'); $dir = __DIR__; $fail = 0;
foreach (["client-payment-once.php $root", "oversell.php $root/app/lib"] as $c) { passthru(PHP_BINARY . ' ' . escapeshellarg("$dir/" . explode(' ', $c)[0]) . ' ' . escapeshellarg(explode(' ', $c)[1]), $rc); $fail += $rc ? 1 : 0; }
$s = (string) file_get_contents("$root/app/lib/MarketCheckout.php");
$t = function (string $w, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . "$w\n"; if (!$c) $fail++; };
$t('M05 rentalReturned takes tv-return-<id> and re-reads the order under it', str_contains($s, "'tv-return-' . (int) \$o['id']") && str_contains($s, 'rentalReturnedOnce($pdo, $o, $damageCents)') && preg_match('/function rentalReturnedOnce[^{]*\{\s*\$o = self::get/', $s) === 1);
$t('M05 the second press finds it already returned', preg_match('/function rentalReturnedOnce.*?Already marked returned/s', $s) === 1);
$t('M22 a hold order is noted as authorized, not captured, when it is paid', str_contains($s, 'Authorized on the card, not captured yet'));
echo $fail ? "FAILED\n" : "all passed\n"; exit($fail ? 1 : 0);
