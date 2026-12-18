<?php
// #737 (0180 G1): V12 is the roster of record: LANES lists release-qa-lead and data-trust-lead, refuses it-manager; a retired lane
// maps on; data territories route to the Data & Trust lane.   php lanes-v12.php <app dir containing lib/>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/') . '/lib';
if (!is_file("$app/TeamRoster.php")) { fwrite(STDERR, "usage: php lanes-v12.php <app dir>\n"); exit(2); }
require_once "$app/TeamRoster.php";
$pdo = new PDO('sqlite::memory:'); $f = 0;
$ck = function (string $n, $a, $b) use (&$f) { if ($a !== $b) { $f++; echo "FAIL $n: " . json_encode($a) . ' != ' . json_encode($b) . "\n"; } };
$ck('has qa', in_array('release-qa-lead', TeamRoster::LANES, true), true);
$ck('has trust', in_array('data-trust-lead', TeamRoster::LANES, true), true);
$ck('refuses it-manager', in_array('it-manager', TeamRoster::LANES, true), false);
$ck('eight', count(TeamRoster::LANES), 8);
$ck('no it route', isset(TeamRoster::LANE_ROUTES['it-manager']), false);
$ck('names', TeamRoster::LANE_NAMES['data-trust-lead'], 'Data & Trust Governance Lead');
$ck('retired maps', TeamRoster::areaLane($pdo, ['lane' => 'it-manager']), 'release-qa-lead');
$ck('stored retired ignored', TeamRoster::lane($pdo, ['lane' => 'it-manager']) === 'it-manager', false);
$ck('lib route', TeamRoster::laneOf(['lib:Releases']), 'release-qa-lead');
$ck('territory route', TeamRoster::laneOf(['table:zip_coordinates']) !== 'it-manager', true);
foreach (TeamRoster::LANE_ROUTES as $k => $_) $ck("route $k is a lane", in_array($k, TeamRoster::LANES, true), true);
echo $f ? "$f failed\n" : "ok\n"; exit($f ? 1 : 0);
