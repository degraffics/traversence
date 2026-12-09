<?php
// tools/hostusage-tests/hostusage.php: HostUsage's pure parts (move 1161 item 4): cPanel's usage rows → limit hits, the site's own
// failure signs → a hit. No database needed. php hostusage.php <app/lib>
declare(strict_types=1);
$lib = $argv[1] ?? '';
if (!is_file($lib . '/HostUsage.php')) { fwrite(STDERR, "usage: php hostusage.php <app/lib>\n"); exit(2); }
require_once $lib . '/HostUsage.php';
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };

[$rows, $said] = HostUsage::fromUapi([['id' => 'lveep', 'description' => 'Entry Processes', 'usage' => 20, 'maximum' => 20], ['id' => 'lvmem', 'usage' => 100, 'maximum' => 1024], ['id' => 'lvcpu', 'usage' => 5, 'maximum' => 100]]);
$t('three usage rows read', count($rows) === 3);
$t('usage at its maximum is a hit, named in words', $rows[0][3] === true && str_contains($said, 'Entry processes at its limit (20 of 20)'));
$t('usage under its maximum is not', $rows[1][3] === false && $rows[2][3] === false);
[$rows, $said] = HostUsage::fromUapi([['id' => 'lvcpu', 'usage' => 5, 'maximum' => 100]]);
$t('no hit says so', $said === 'No limit hit (1 readings).');
[$rows] = HostUsage::fromUapi([['id' => 'lvio', 'usage' => 1, 'maximum' => 100, 'error' => 'faults']]);
$t('a row with an error is a hit', $rows[0][3] === true);
[$rows, $said] = HostUsage::fromUapi(null);
$t('an empty answer is no rows, not a hit', $rows === [] && str_contains($said, 'no usage rows'));
[$rows] = HostUsage::fromUapi([['id' => 'lvnproc', 'usage' => 3, 'maximum' => 0]]);
$t('no maximum (unlimited) is never a hit', $rows[0][3] === false);

$f = HostUsage::fromFails([['server', '', 4], ['timeout', 'Couldn\'t reach Claude (getaddrinfo() thread failed to start)', 22], ['', 'x', 1]]);
$t('failed calls counted by kind, biggest first', $f['all'] === 27 && array_key_first($f['by']) === 'timeout' && $f['by']['other'] === 1);
$t('the getaddrinfo thread failures are told apart', $f['thread'] === 22);
$t('a thread failure is a hit', HostUsage::symptomHit($f, 0) === true);
$none = HostUsage::fromFails([['server', 'HTTP 500', 3]]);
$t('ordinary failures are not a hit', HostUsage::symptomHit($none, 2) === false);
$t('three overlapping job runs are a hit', HostUsage::symptomHit($none, 3) === true);
$t('no failures at all reads clean', HostUsage::fromFails([]) === ['all' => 0, 'thread' => 0, 'by' => []]);
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
