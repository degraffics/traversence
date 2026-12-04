<?php
// #368: the PM's lane comes from the ticket's area and is never a retired lane; retired lanes are re-laned; a missing goal or
// Done when gets a hold in words.   php lanes.php <traverse-3way-sync checkout>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/') . '/sync-app/lib';
if (!is_file("$app/TeamRoster.php")) { fwrite(STDERR, "usage: php lanes.php <mirror>\n"); exit(2); }
require_once "$app/TeamRoster.php"; require_once "$app/QueueDispatch.php";
$pdo = new PDO('sqlite::memory:'); $f = 0;
$ck = function (string $n, $a, $b) use (&$f) { if ($a !== $b) { $f++; echo "FAIL $n: " . json_encode($a) . ' != ' . json_encode($b) . "\n"; } };
$ck('retired maps', TeamRoster::areaLane($pdo, ['lane' => 'it-manager']), 'release-qa-lead');
$ck('live lane kept', TeamRoster::areaLane($pdo, ['lane' => 'sales-director']), 'sales-director');
$ck('unknown is PM', TeamRoster::areaLane($pdo, ['lane' => 'nonsense', 'what' => 'x']), 'project-manager');
$ck('audit never it-manager', TeamRoster::areaLane($pdo, ['ticket' => 'audit']), 'release-qa-lead');
$ck('allowed', in_array('release-qa-lead', TeamRoster::LANES, true), true);
$ck('missing both', QueueDispatch::missingWords(['goal' => '', 'done_when' => ' ']), 'Still missing: a goal, Done when');
$ck('missing done', QueueDispatch::missingWords(['goal' => 'g', 'done_when' => '']), 'Still missing: Done when');
$ck('none missing', QueueDispatch::missingWords(['goal' => 'g', 'done_when' => 'd']), '');
echo $f ? "$f failed\n" : "ok\n"; exit($f ? 1 : 0);
