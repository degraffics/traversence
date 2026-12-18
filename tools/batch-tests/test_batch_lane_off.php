<?php
// BatchRun::laneOff (#2263, Jason 2026-12-18 "we still need batch to work"; 0183 §5 a trip pauses only the offender): the site-AI cap's
// "out of budget" trip no longer holds the Batch lane; a person's pause, any other system pause and an open issue still do.
// Run: php tools/batch-tests/test_batch_lane_off.php <path to app/lib/BatchRun.php>   (stubs Automation, ServiceHealth, Database; no network)
declare(strict_types=1);
$src = $argv[1] ?? ''; if (!is_file($src)) { fwrite(STDERR, "usage: php test_batch_lane_off.php <BatchRun.php>\n"); exit(2); }
$d = sys_get_temp_dir() . '/lane-off-' . getmypid(); @mkdir($d);
copy($src, "$d/BatchRun.php");
file_put_contents("$d/Database.php", '<?php final class Database { public static function connection() { return new PDO("sqlite::memory:"); } public static function t(string $n): string { return $n; } }');
file_put_contents("$d/Automation.php", '<?php final class Automation { public static ?string $p = null; public static function provider(string $x): ?string { return self::$p; } }');
file_put_contents("$d/ServiceHealth.php", '<?php final class ServiceHealth { public static ?string $a = null; public static ?array $o = null; public static function allowed($p, string $h, bool $g = false): ?string { return self::$a; } public static function open($p, string $h, string $c): ?array { return self::$o; } public static function holding(array $r): bool { return true; } }');
require "$d/BatchRun.php"; require_once "$d/Automation.php"; require_once "$d/ServiceHealth.php";
$fail = 0; $ok = function (bool $c, string $w) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$c) $fail++; };
$cap = 'Paused by the system (a trip): Anthropic (Claude) is out of budget (since Dec 18, 7:15 AM UTC).';
$ok(BatchRun::laneOff(null) === null, 'nothing paused: the lane is open');
Automation::$p = $cap; ServiceHealth::$a = $cap;
$ok(BatchRun::laneOff(null) === null, 'the site-AI cap trip (out of budget) does not hold Batch');
ServiceHealth::$o = ['kind' => 'refused'];
$ok(str_contains((string) BatchRun::laneOff(null), 'open issue'), 'with the cap trip in force, an open issue still holds it');
ServiceHealth::$o = null; Automation::$p = 'Anthropic is paused: paused by Jason.'; ServiceHealth::$a = null;
$ok(BatchRun::laneOff(null) === 'Anthropic is paused: paused by Jason.', "a person's pause holds it");
Automation::$p = null; ServiceHealth::$a = 'held: a back-off until 22:00';
$ok(BatchRun::laneOff(null) === 'held: a back-off until 22:00', 'a ServiceHealth hold still holds it');
array_map('unlink', glob("$d/*")); @rmdir($d);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
