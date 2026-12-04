<?php
// "The PM works every ticket each tick" (#368, decisions/0182 Settled 1, 3): pure parts run, the wiring is checked in source. No database.
// Run: php pm-tick.php <the release's app/lib folder>
declare(strict_types=1);
$lib = rtrim($argv[1] ?? '', '/'); $f = 0;
function ok(bool $b, string $w): void { global $f; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; }
$src = fn (string $n) => (string) @file_get_contents("$lib/$n.php");
$code = '<?php namespace PT; use PDO; ' . preg_replace('/^<\?php/', '', preg_replace('/^(declare\(strict_types=1\);|require_once [^\n]*)$/m', '', $src('TeamRunner')));
$tmp = tempnam(sys_get_temp_dir(), 'pt') . '.php'; file_put_contents($tmp, $code); require $tmp; unlink($tmp);
$R = '\PT\TeamRunner'; $tr = $src('TeamRunner'); $gt = $src('GaugeTasks');
$o = $R::order([['id' => 22, 'priority' => 0], ['id' => 367, 'priority' => 1], ['id' => 379, 'priority' => 1], ['id' => 40, 'priority' => 2], ['id' => 5, 'priority' => 1]]);
ok(array_column($o, 'id') === [379, 367, 5, 40, 22], 'order: P1 first, newest first inside a priority, no priority last');
ok($R::order([]) === [], 'order: an empty queue stays empty');
ok($R::TICK_BUDGET_S > 0 && $R::TICK_BUDGET_S <= 55 && $R::TICK_MAX_STEPS > 1, 'a tick has a time budget under the job\'s 60 s and more than one step');
ok(preg_match('/while \(count\(\$lines\) < self::TICK_MAX_STEPS.*?self::pick\(\$pdo, 0, false, \$done\).*?self::run\(.*?self::settleOpen\(\$pdo\)/s', $tr) === 1, 'tick: pick, run and settle repeat until the budget (not one step a run)');
ok(str_contains($tr, 'ORDER BY id DESC LIMIT') && !str_contains($tr, "' ORDER BY id LIMIT '"), 'settleOpen takes the newest proposals first');
ok(preg_match('/function setLanes.*?try \{ QueueDispatch::setLane.*?catch \(Throwable \$x\) \{ error_log\(\'team lane #/s', $tr) === 1, 'setLanes: each ticket in its own try, one failure never stops the rest');
ok(preg_match('/function setLanes.*?self::order\(GaugeTasks::queue/s', $tr) === 1, 'setLanes works P1 and newest first');
ok(preg_match('/function add\(.*?TeamRunner::setLanes\(\$pdo, \$id\); QueueDispatch::dispatch\(\$pdo, \$id,.*?return \$id;/s', $gt) === 1, 'a new Work ticket gets its lane, then dispatch, the moment it is added');
ok(str_contains($gt, "if (\$ticket === 'work') {"), 'only a Work ticket is dispatched on creation');
ok(str_contains($tr, '$done[(int) $t[\'id\']] = true;') && str_contains($tr, '!isset($skip[(int) $t[\'id\']])'), 'a ticket is worked once a tick (a run with no row can\'t repeat)');
ok(preg_match('/try \{ \$lines\[\] = self::run.*?catch \(Throwable \$x\) \{ error_log\(\'team tick #/s', $tr) === 1, 'a failing run never stops the tick');
echo $f ? "\n$f failed\n" : "\nall ok\n"; exit($f ? 1 : 0);
