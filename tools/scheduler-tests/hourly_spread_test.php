<?php
// #13: the hourly jobs spread over more minutes. Reads Scheduler.php as text (PHP 8.0-safe, no database).
// Run: php tools/scheduler-tests/hourly_spread_test.php <root>/app
$app = rtrim($argv[1] ?? '', '/'); $f = $app . '/lib/Scheduler.php';
if (!is_file($f)) { fwrite(STDERR, "usage: php hourly_spread_test.php <root>/app\n"); exit(2); }
$s = file_get_contents($f); $pass = 0; $fail = 0;
$t = function ($n, $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
preg_match_all("/^        '([a-z0-9_]+)' => \\['(?:[^'\\\\]|\\\\.)*', '(?:[^'\\\\]|\\\\.)*', '([a-z0-9]+)', \\d+\\],/m", $s, $m);
$jobs = array_combine($m[1], $m[2]);
$p = substr($s, strpos($s, 'const PRESETS')); $p = substr($p, 0, strpos($p, '];'));
preg_match_all("/^        '([a-z0-9]+)' => \\['/m", $p, $pm); $presets = $pm[1];
preg_match("/const PACED = \\[([^\\]]*)\\]/", $s, $pc); preg_match_all("/'([a-z_0-9]+)'/", $pc[1], $pj); $paced = $pj[1];
$t('jobs were read', count($jobs) > 40, count($jobs));
$bad = []; foreach ($jobs as $j => $k) if (!in_array($k, $presets, true)) $bad[] = "$j $k";
$t('every job\'s preset exists', !$bad, $bad);
$cnt = array_count_values($jobs); $over = []; foreach ($cnt as $k => $n) if (strpos($k, 'hourly') === 0 && $n > 3) $over[$k] = $n;
$t('no hourly preset holds over 3 jobs', !$over, $over);
$t('PACED jobs are in JOBS', !array_diff($paced, array_keys($jobs)), array_diff($paced, array_keys($jobs)));
foreach (['sales_tick', 'work_orders_tick', 'got_it_tick'] as $j) $t("$j stays hourly", ($jobs[$j] ?? '') === 'hourly');
$t('daily_report stays hourly2', ($jobs['daily_report'] ?? '') === 'hourly2');
$t('page_read_tick and vectors_tick are moved but not PACED', $jobs['page_read_tick'] === 'hourly4' && $jobs['vectors_tick'] === 'hourly5' && !in_array('page_read_tick', $paced) && !in_array('vectors_tick', $paced));
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
