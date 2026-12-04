<?php
// QueueDispatch::sweep (2026-12-04): ended sessions' claims go back; intake drafts idle over an hour are chased; the drain and the
// PM's onEvent run it; the Work queue no longer shows "Today's batch". A source check: php sweep.php <app folder>
$app = rtrim($argv[1] ?? '', '/'); $q = (string) @file_get_contents("$app/lib/QueueDispatch.php"); $p = (string) @file_get_contents("$app/lib/PmCommand.php"); $c = (string) @file_get_contents("$app/admin/control-console.php"); $f = 0;
function ok(bool $b, string $w): void { global $f; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; }
ok(str_contains($q, 'public static function sweep('), 'sweep exists');
ok(str_contains($q, "= 'end' ORDER BY t.id") && str_contains($q, "'claim held after the session ended'"), 'an ended session\'s claim is returned with an end record and an R6 incident');
ok(str_contains($q, "t.stage = 'brief'") && str_contains($q, "INTERVAL 1 HOUR"), 'drafts idle over an hour get a PM chase record');
ok(str_contains($q, 'self::sweep($pdo)'), 'the drain runs it (the 5-minute backstop)');
ok(str_contains($p, 'QueueDispatch::sweep($pdo)'), 'each event runs it');
ok(!str_contains($c, '. tv_cb_wq_batch($pdo, $active)'), "Today's batch line is off the page");
ok(str_contains($q, "'team_runs'") && str_contains($q, 'MAX(r.at) FROM team_runs') && str_contains($q, 'shows no sign of work'), 'a claim with no record, move, git sign or team_runs event inside its stall time goes back at any stage or release');
ok(str_contains($q, "'claim held with no sign of work since '"), 'that return writes an end record and an R6 incident');
exit($f ? 1 : 0);
