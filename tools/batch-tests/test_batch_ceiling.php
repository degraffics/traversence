<?php
// BatchRun::build's ceiling (#2263; Jason 2026-12-19 "send the appropriate amount to complete a task or phase"): twice the expected size,
// never under the job's or kind's max_tokens, never over MAX_OUT; the estimate uses the expected size.
// Run: php tools/batch-tests/test_batch_ceiling.php <path to app/lib/BatchRun.php>   (no database, no network)
declare(strict_types=1);
$src = $argv[1] ?? ''; if (!is_file($src)) { fwrite(STDERR, "usage: php test_batch_ceiling.php <BatchRun.php>\n"); exit(2); }
$d = sys_get_temp_dir() . '/ceil-' . getmypid(); @mkdir($d); copy($src, "$d/BatchRun.php");
file_put_contents("$d/Database.php", '<?php final class Database { public static function connection() { return new PDO("sqlite::memory:"); } public static function t(string $n): string { return $n; } }');
require "$d/BatchRun.php";
$fail = 0; $ok = function (bool $c, string $w) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$c) $fail++; };
$job = fn (array $x) => json_encode($x + ['id' => 'j', 'ticket' => 9, 'prompt' => 'p', 'model' => 'claude-sonnet-5-5']);
$mx = function (array $x) use ($job) { [$r] = BatchRun::build($job($x), 9, fn ($f) => null); return (int) ($r[0]['params']['max_tokens'] ?? -1); };
$ok($mx(['expect_tokens' => 20000, 'max_tokens' => 12000]) === 40000, 'twice the expected size when that is more than its own ceiling');
$ok($mx(['expect_tokens' => 3000, 'max_tokens' => 12000]) === 12000, "never under the job's own max_tokens");
$ok($mx([]) === 2000, "no expected size: the kind's default stands");
$ok($mx(['expect_tokens' => 100000]) === BatchRun::MAX_OUT, "never over the model's 128K");
[, , $e1] = BatchRun::build($job(['expect_tokens' => 1000, 'max_tokens' => 12000]), 9, fn ($f) => null);
[, , $e2] = BatchRun::build($job(['expect_tokens' => 12000, 'max_tokens' => 12000]), 9, fn ($f) => null);
$ok($e1 < $e2, 'the estimate follows the expected size, not the ceiling');
array_map('unlink', glob("$d/*")); @rmdir($d);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
