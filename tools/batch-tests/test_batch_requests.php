<?php
// BatchRun::fromGit (the batch lane's trigger, #2263): each request on main is taken once, old ones are skipped, a refusal is said once.
// Run: php tools/batch-tests/test_batch_requests.php <a copy of app/lib/BatchRun.php with Database.php beside it>   (no database, no network: submit is stubbed)
declare(strict_types=1);
$lib = $argv[1] ?? __DIR__ . '/../../handoffs/batch-lane-trigger/build/app/lib/BatchRun.php';
require_once $lib;
$fail = 0; $ok = function (bool $c, string $w) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$c) $fail++; };
$pdo = new PDO('sqlite::memory:');
BatchRun::$seenFile = tempnam(sys_get_temp_dir(), 'brq'); @unlink(BatchRun::$seenFile);
$now = gmdate('Y-m-d\TH:i:s\Z'); $old = gmdate('Y-m-d\TH:i:s\Z', time() - 100 * 3600);
$json = json_encode(['requests' => [
    ['n' => 1, 'at' => $now, 'jobs' => 'research/ai-results/x/jobs.jsonl', 'ticket' => 0, 'max_usd' => 1, 'by' => 'test'],
    ['n' => 2, 'at' => $old, 'jobs' => 'research/ai-results/y/jobs.jsonl', 'ticket' => 0, 'max_usd' => 1, 'by' => 'test'],
    ['n' => 3, 'at' => $now, 'jobs' => 'bad', 'ticket' => 0, 'max_usd' => 1, 'by' => 'test'],
]]);
$calls = [];
$send = function ($j, $t, $m, $b) use (&$calls) { $calls[] = $j; return $j === 'bad' ? 'Name the jobs file as its path on main (a .jsonl file).' : ''; };
$l = BatchRun::fromGit($pdo, $json, $send);
$ok(count($calls) === 2, 'the fresh requests are sent, the 100-hour-old one is not (' . count($calls) . ' sent)');
$ok(str_contains($l[0] ?? '', 'sent') && str_contains($l[1] ?? '', 'not sent: Name the jobs file'), 'each says sent or why not');
$calls = []; $l2 = BatchRun::fromGit($pdo, $json, $send);
$ok($calls === [] && $l2 === [], 'a second look sends nothing and says nothing (taken once, a refusal never retried)');
$json2 = json_encode(['requests' => [['n' => 4, 'at' => $now, 'jobs' => 'research/ai-results/x/jobs.jsonl', 'ticket' => 0, 'max_usd' => 1]]]);
$calls = []; BatchRun::fromGit($pdo, $json2, $send);
$ok(count($calls) === 1, 'a new request (a new number) asks again');
$ok(BatchRun::fromGit($pdo, 'not json', $send) === [] && BatchRun::fromGit($pdo, '{}', $send) === [], 'an unreadable or empty file takes nothing');
@unlink(BatchRun::$seenFile);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
