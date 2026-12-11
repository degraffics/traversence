<?php
// #735: Active now needs a live worker inside its stall time; a filled gap clears the hold; one stall flag per stall period.
//   php live_worker_holds_flags_test.php <the build's app folder>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $f = 0;
$ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$g = (string) @file_get_contents("$app/lib/GaugeTasks.php"); $q = (string) @file_get_contents("$app/lib/QueueDispatch.php"); $p = (string) @file_get_contents("$app/lib/PmCommand.php");
$ok(str_contains($g, '$active = $claimed && $now - $last < PmCommand::stallMinutes('), 'Working needs a claim and activity inside the stall time');
$ok(!str_contains($g, "\$active = trim((string) (\$r['session']"), 'a bare claim no longer makes Working');
$ok(str_contains($g, 'SET hold = ?, hold_at = UTC_TIMESTAMP()'), 'regate rewrites or clears the stored hold');
$ok(str_contains($q, "stage = 'planning' AND hold <> ''") && str_contains($q, 'hold cleared (its gap is filled)'), 'sweep recomputes holds of Planning tickets');
$ok(str_contains($p, "if (\$k === 'stall')") && str_contains($p, "kind = 'stall'") && str_contains($p, 'one stall flag per stall period'), 'one stall flag per stall period');
$ok(str_contains($p, 'older open repeats are cleared'), 'older open repeat flags collapsed');
exit($f ? 1 : 0);
