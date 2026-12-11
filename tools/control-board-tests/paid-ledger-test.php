<?php
// paid-ledger-test (Work-queue #6): PaidLedger::rows lists one row per paid account (cap, spend, bills, source), omits free ones,
// and the Ledger console draws them. Run: php paid-ledger-test.php <root>/app   (no database: Operations is stubbed)
declare(strict_types=1);
$app = $argv[1];
if (!class_exists('Operations')) {
    final class Operations {
        public static array $reg = []; public static array $costs = ['services' => []];
        public static function register($pdo): array { return self::$reg; }
        public static function costs($pdo): array { return self::$costs; }
    }
}
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
// PaidLedger requires the real Operations/OutsideServices; the stub class above wins by being defined first only if the files are skipped
$src = file_get_contents($app . '/lib/PaidLedger.php');
$src = preg_replace("/^require_once .*Operations\.php';\s*$/m", '', $src);
$src = preg_replace("/^require_once .*OutsideServices\.php';\s*$/m", '', $src);
if (!class_exists('OutsideServices')) { final class OutsideServices { const COMPANIES = ['paidco' => ['Paid Co', '', '', [['Docs', 'https://x.test/d'], ['Billing', 'https://x.test/bill']]], 'plainco' => ['Plain Co', '', '', []]]; } }
eval('?>' . $src);
Operations::$reg = [
    'paidco' => ['name' => 'Paid Co', 'cost' => 3.5, 'caps' => [['label' => 'Monthly', 'value' => 10, 'unit' => 'USD']], 'use' => []],
    'plainco' => ['name' => 'Plain Co', 'cost' => 1.0, 'caps' => [], 'use' => []],
    'freeco' => ['name' => 'Free Co', 'cost' => 0, 'caps' => [], 'use' => []],
];
Operations::$costs = ['services' => ['flatco' => 25]];
$rows = PaidLedger::rows(new stdClass() instanceof PDO ? null : (new ReflectionClass('PDO'))->newInstanceWithoutConstructor());
$by = []; foreach ($rows as $r) $by[$r['key']] = $r;
$t('free account omitted', !isset($by['freeco']), array_keys($by));
$t('paid account listed', isset($by['paidco']));
$t('cap rendered', isset($by['paidco']) && strpos($by['paidco']['cap'], 'Monthly: 10.00 USD') !== false, $by['paidco']['cap'] ?? null);
$t('billing link and source', ($by['paidco']['bills'] ?? '') === 'https://x.test/bill' && $by['paidco']['source'] === 'Their bill');
$t('no billing: our count only, no cap set', ($by['plainco']['source'] ?? '') === 'Our count only' && $by['plainco']['cap'] === 'No cap set');
$t('flat plan counted as spend', isset($by['flatco']) && $by['flatco']['spend'] === 25.0);
echo "$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
