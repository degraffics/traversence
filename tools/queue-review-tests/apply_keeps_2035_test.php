<?php
// tools/queue-review-tests/apply_keeps_2035_test.php — #2035 (the CEO, 2026-12-17, move 16316): a spot-checked close or merge in
// QueueReview::apply is carried out on a Critical or draft-loop ticket; only a release in flight and a Resolution waiting for Jason keep it.
//   php apply_keeps_2035_test.php <app folder>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/QueueReview.php")) { fwrite(STDERR, "usage: php apply_keeps_2035_test.php <app folder>\n"); exit(2); }
require_once "$app/lib/QueueReview.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$t = fn (array $x) => $x + ['ticket' => 'work', 'stage' => 'planning', 'level' => '', 'cleared_at' => null, 'undone_at' => null, 'rel' => ''];
$ok(QueueReview::applyKeeps($t(['level' => 'critical'])) === '', 'a Critical ticket: the close is carried out');
$ok(QueueReview::exemptRow($t(['level' => 'critical'])) === 'Critical', 'the pause exemption for Critical is unchanged');
$ok(QueueReview::applyKeeps($t([])) === '', 'an ordinary Planning ticket: carried out');
$ok(QueueReview::applyKeeps($t(['stage' => 'implementation'])) === 'a release in flight', 'Implementation: kept (it closes through its verify)');
$ok(QueueReview::applyKeeps($t(['stage' => 'confirmation', 'level' => 'critical'])) === 'a release in flight', 'Confirmation, even Critical: kept');
$ok(QueueReview::applyKeeps($t(['ticket' => 'resolution', 'stage' => 'waiting'])) === 'a Resolution waiting for Jason', 'a Resolution waiting for Jason: kept');
$ok(QueueReview::applyKeeps($t(['cleared_at' => '2026-12-17 10:00:00'])) === 'closed', 'already closed: closed');
$src = file_get_contents("$app/lib/QueueReview.php");
$ok(substr_count($src, 'self::applyKeeps($r)') === 2, 'apply() uses it for merge and retire only (done keeps exempt())');
echo $f ? "$f failed\n" : "all passed\n"; exit($f ? 1 : 0);
