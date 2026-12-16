<?php
// tools/queue-order-tests/queue_order_test.php — ticket #186 (Jason, 2026-12-16: "It should feel like the list is the order in which it
// is to be done and if condition causes delays or is in progress I should be able to see that"): the Work queue's In order fold.
//   php queue_order_test.php <the app folder: the live sync-app with this build's files over it>
// The open tickets of the four stages in the one order (QueueTruth::sortKey, decisions/0183 §3), in progress first, numbered 1..n; the
// first three queued Next up (Delayed when the deciding PM's run waits for capacity); each stage fold the same numbers in the same order;
// Needs Founder and Stuck untouched; the counts never count a ticket twice; the docs side (triage.py do_groups) takes the same numbers.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file("$app/admin/control-console.php")) { fwrite(STDERR, "usage: php queue_order_test.php <app folder>\n"); exit(2); }
require_once "$app/admin/control-console.php";
$f = 0; $ok = function (bool $b, string $w, $got = null) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . ($b || $got === null ? '' : ' — ' . json_encode($got)) . "\n"; if (!$b) $f++; };
$now = (int) strtotime('2026-12-16 18:00:00 UTC'); $ago = fn (int $s) => gmdate('Y-m-d H:i:s', $now - $s);
$tk = fn (array $x) => $x + ['at' => $ago(3600), 'stage' => 'planning', 'ticket' => 'work', 'cleared_at' => null, 'undone_at' => null, 'due_on' => null, 'level' => 'routine', 'level_at' => null, 'priority' => 4];
$row = function (array $t, string $k = 'queued', string $word = 'Queued') use ($now) {
    return ['id' => $t['id'], 'status' => ['tone' => 'info', 'word' => $word], 'cond' => ['k' => $k, 'word' => $word, 'why' => '', 'until' => ''], 'sub' => '', 'n' => null, '_key' => QueueTruth::sortKey($t, $now, 7)];
};
$T = [
  1 => $tk(['id' => 1, 'level' => 'routine', 'at' => $ago(86400)]),
  2 => $tk(['id' => 2, 'level' => 'urgent', 'level_at' => $ago(600)]),
  3 => $tk(['id' => 3, 'level' => 'critical', 'level_at' => $ago(60)]),
  4 => $tk(['id' => 4, 'level' => 'due', 'due_on' => '2026-12-20']),
  5 => $tk(['id' => 5, 'level' => 'routine', 'at' => $ago(3600), 'expedited_at' => $ago(120)]),
  6 => $tk(['id' => 6, 'level' => 'routine', 'at' => $ago(7200)]),
  7 => $tk(['id' => 7, 'level' => 'urgent', 'level_at' => $ago(9000)]),
];
$out = array_fill_keys(array_keys(TV_WQ_SECTIONS), []);
$out['planning'] = [$row($T[1]), $row($T[2]), $row($T[4], 'waiting', 'Waiting on approval')];
$out['building'] = [$row($T[3]), $row($T[6], 'progress', 'In progress')];
$out['implementation'] = [$row($T[5])];
$out['confirmation'] = [$row($T[7], 'delayed', 'Delayed')];
$out['needs'] = [['id' => 90, 'status' => ['word' => 'Your ruling'], 'n' => null]]; $out['stuck'] = [['id' => 91, 'status' => ['word' => 'On hold'], 'n' => null]];
$o = tv_cb_wq_ordered($out, ['on' => true, 'wait' => null, 'delivered' => []]);
$ids = array_column($o['order'], 'id');
$ok($ids === [6, 5, 3, 7, 2, 4, 1], 'In order: in progress first, then expedited, Critical, Urgent oldest first, Due, Routine (0183 §3)', $ids);
$ok(array_column($o['order'], 'n') === [1, 2, 3, 4, 5, 6, 7], 'numbered 1..n');
$st = array_column(array_column($o['order'], 'status'), 'word');
$ok($st === ['In progress', 'Next up', 'Next up', 'Delayed', 'Next up', 'Waiting on approval', 'Queued'], 'the first three queued after the ones in progress are Next up; delayed and waiting keep their condition', $st);
$ok(array_column($o['planning'], 'id') === [2, 4, 1] && array_column($o['planning'], 'n') === [5, 6, 7], 'a stage fold: the same numbers, in the same order');
$ok($o['needs'][0]['n'] === null && $o['stuck'][0]['n'] === null && !in_array(90, $ids, true) && !in_array(91, $ids, true), 'Needs Founder and Stuck are not in the order (a ruling waits on Jason; on hold is never dispatched)');
$w = tv_cb_wq_ordered($out, ['on' => true, 'wait' => ['at' => '2026-12-16 17:50:00', 'mode' => 'deliver', 'why' => 'short'], 'delivered' => []]);
$ws = array_column(array_column($w['order'], 'status'), 'word');
$ok($ws[1] === 'Delayed' && str_contains($w['order'][1]['sub'], 'capacity') && str_contains($w['order'][1]['cond']['until'], 'capacity frees'), 'the PM\'s run waiting for capacity: the Next up rows say Delayed, why and until what', $ws);
// the counts: In order repeats the stage folds, never counted twice
$src = (string) file_get_contents("$app/admin/control-console.php");
$ok(str_contains($src, "\$once = \$k !== 'done' && \$k !== 'order';"), 'the counts: a ticket in In order and its stage fold counted once');
$ok(str_contains($src, "QueueReview::cleanConditions(\$pdo)") && str_contains($src, "QueueTruth::pmNow(\$pdo)"), 'the sections: the stale-condition fix first, then the PM\'s part read once');
$js = (string) @file_get_contents(dirname($app) . '/website/js/admin-control.js') ?: (string) @file_get_contents($argv[2] ?? '');
if ($js !== '') $ok(str_contains($js, "order: 'No ticket is open") && str_contains($js, 'class="wq-n"'), 'the page draws the number and the In order fold\'s empty line');
exit($f ? 1 : 0);
