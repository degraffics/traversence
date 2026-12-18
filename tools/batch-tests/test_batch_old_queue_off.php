<?php
// BatchRun::$oldQueueOff (#2263, Jason 2026-12-18 "Stop old queue work going to batch"): the old Work queue's agent calls send nothing.
// Run: php tools/batch-tests/test_batch_old_queue_off.php <path to app/lib/BatchRun.php>   (stubs Database; no network, nothing sent)
declare(strict_types=1);
$src = $argv[1] ?? ''; if (!is_file($src)) { fwrite(STDERR, "usage: php test_batch_old_queue_off.php <BatchRun.php>\n"); exit(2); }
$d = sys_get_temp_dir() . '/oldq-' . getmypid(); @mkdir($d); copy($src, "$d/BatchRun.php");
file_put_contents("$d/Database.php", '<?php final class Database { public static function connection() { return new PDO("sqlite::memory:"); } public static function t(string $n): string { return $n; } }');
require "$d/BatchRun.php";
$fail = 0; $ok = function (bool $c, string $w) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$c) $fail++; };
$pdo = new PDO('sqlite::memory:');
$ok(BatchRun::submitTask($pdo, 58, 'c1', ['id' => 'x', 'prompt' => 'p'], 1.0) === BatchRun::$oldQueueOff, 'a TaskCall batch call is not sent');
$ok(BatchRun::submitDraft($pdo, 58, ['id' => 'x', 'prompt' => 'p'], 2.0) === BatchRun::$oldQueueOff, "a TeamRunner draft is not sent");
$ok(str_starts_with(BatchRun::$oldQueueOff, 'Not sent:'), 'the refusal reads as not sent, with its way forward');
array_map('unlink', glob("$d/*")); @rmdir($d);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
