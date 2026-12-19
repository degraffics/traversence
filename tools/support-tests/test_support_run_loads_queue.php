<?php
// Move 20598 (2026-12-19): queue-pull.php requires only SupportRun.php, and SupportRun::fromGit stopped at once with
// 'Class "SupportQueue" not found', so no support move was applied after 2026-12-18 21:01 UTC. fromGit loads SupportQueue itself.
//   php tools/support-tests/test_support_run_loads_queue.php <root>/app
$app = rtrim($argv[1] ?? '', '/'); $f = $app . '/lib/SupportRun.php';
if (!is_file($f)) { fwrite(STDERR, "usage: php test_support_run_loads_queue.php <root>/app\n"); exit(2); }
$src = (string) file_get_contents($f);
$body = substr($src, (int) strpos($src, 'function fromGit('));
$ensure = strpos($body, 'SupportQueue::ensure('); $req = strpos($body, "require_once __DIR__ . '/SupportQueue.php'");
$ok = $req !== false && $ensure !== false && $req < $ensure;
echo ($ok ? 'ok   ' : 'FAIL ') . "fromGit loads SupportQueue.php before it calls SupportQueue::ensure\n";
exit($ok ? 0 : 1);
