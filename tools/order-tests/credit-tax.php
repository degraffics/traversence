<?php
// tools/order-tests/credit-tax.php <root>: #720, a credit reverses the order's tax in proportion (as a refund does).
declare(strict_types=1);
$root = $argv[1];
require_once $root . '/app/lib/Orders.php';
require_once $root . '/app/lib/QuickBooksPay.php';
$o = ['total_cents' => 10860, 'tax_cents' => 860];
$bad = 0;
foreach ([[10860, 860], [5430, 430], [0, 0], [100, 8]] as [$c, $want]) {
    $got = QuickBooksPay::proportionalTax($o, $c);
    if ($got !== $want) { echo "FAIL $c: $got != $want\n"; $bad++; }
}
if (QuickBooksPay::proportionalTax(['total_cents' => 0, 'tax_cents' => 0], 500) !== 0) { echo "FAIL no tax\n"; $bad++; }
echo $bad ? "$bad failed\n" : "5 of 5 passed\n"; exit($bad ? 1 : 0);
