<?php
// Support key sm-key-number (move 577): SupportQueue::numbersText, what the site writes back to releases/support-numbers.json after each support
// move: id, TRV number, status and a session ticket's key, never a word; SupportRun::fromGit calls publishNumbers; DocsRepo writes only that path.
// No database. PHP 8.0 (R37).   php test_numbers_text.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php test_numbers_text.php <site root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/SupportQueue.php';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . json_encode($got) : '') . "\n"; if (!$c) $fails++; };
if (!method_exists('SupportQueue', 'numbersText')) { echo "FAIL SupportQueue::numbersText is missing\n"; exit(1); }
$rows = [
    ['id' => 323, 'ticket_no' => 'TRV-20261230-00009', 'status' => 'Incoming', 'intake_key' => 'session:sm-key-number', 'merged_into' => null, 'subject' => 'SECRET words'],
    ['id' => 58, 'ticket_no' => 'TRV-20261201-00001', 'status' => 'Resolving', 'intake_key' => '', 'merged_into' => null],
    ['id' => 60, 'ticket_no' => 'TRV-20261201-00003', 'status' => 'Closed', 'intake_key' => 'email:abc', 'merged_into' => 58],
];
$t = SupportQueue::numbersText($rows); $d = json_decode($t, true);
$ok('valid JSON, tickets in id order', is_array($d) && array_column($d['tickets'], 'id') === [58, 60, 323], $d);
$ok('a session ticket carries its key; others none', ($d['tickets'][2]['key'] ?? '') === 'sm-key-number' && !isset($d['tickets'][0]['key']) && !isset($d['tickets'][1]['key']), $d);
$ok('number, status and a merge carried', $d['tickets'][2]['no'] === 'TRV-20261230-00009' && $d['tickets'][2]['status'] === 'Incoming' && ($d['tickets'][1]['merged_into'] ?? 0) === 58, $d);
$ok('no words of a ticket', strpos($t, 'SECRET') === false && strpos($t, 'email:') === false);
$run = (string) file_get_contents($app . '/lib/SupportRun.php');
$ok('fromGit publishes the numbers after applying moves', strpos($run, 'SupportQueue::publishNumbers($pdo)') !== false);
$repo = (string) file_get_contents($app . '/lib/DocsRepo.php');
$ok('DocsRepo writes releases/support-numbers.json', strpos($repo, "putFile('releases/support-numbers.json'") !== false);
echo "$n checks, $fails failed\n"; exit($fails ? 1 : 0);
