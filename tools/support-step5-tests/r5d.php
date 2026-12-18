<?php
// Support queue step 5, r5d (#2263): the live proof ticket's code is gone once the Senior CEO saw it Resolved on live (TRV-20261218-00013, run 50363659877):
// SupportQueue::proof() and its constant, and its call in the clock's script. The ticket stays; the import and the clock still run. No database.
//   php r5d.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportQueue.php')) { fwrite(STDERR, "usage: php r5d.php <site root>/app\n"); exit(2); }
$fails = 0; $n = 0;
$ok = function (string $name, bool $c) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$c) $fails++; };
$q = (string) file_get_contents($app . '/lib/SupportQueue.php'); $sc = (string) file_get_contents($app . '/scripts/support_tick.php');
$ok('SupportQueue has no proof() and no PROOF_SUBJECT', strpos($q, 'function proof(') === false && strpos($q, 'PROOF_SUBJECT') === false);
$ok('the clock\'s script does not call it and prints no proof line', strpos($sc, '::proof(') === false && strpos($sc, 'Proof ticket') === false);
$ok('the clock still runs: the import, then SupportQueue::tick, each recorded on failure', strpos($sc, 'SupportIntake::runApproved') !== false && strpos($sc, 'SupportQueue::tick') !== false && substr_count($sc, 'SupportIntake::noGo(') === 2);
$ok('the rest of SupportQueue is intact (tick, open, apply, reply)', strpos($q, 'public static function tick(') !== false && strpos($q, 'public static function open(') !== false && strpos($q, 'public static function apply(') !== false && strpos($q, 'public static function reply(') !== false);
foreach (['lib/SupportQueue.php', 'scripts/support_tick.php'] as $f) $ok($f . ' is clean PHP', strpos((string) shell_exec('php -l ' . escapeshellarg($app . '/' . $f) . ' 2>&1'), 'No syntax errors') === 0);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
