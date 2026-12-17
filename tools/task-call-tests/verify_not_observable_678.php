<?php
// tools/task-call-tests/verify_not_observable_678.php — #678 (0182 §2.4): a verify that can't yet observe its Done when ends
// "RESULT: fail — not yet observable: waits on <event>": read as that, not counted, started again by onEvent on its event.
//   php verify_not_observable_678.php <app folder>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/TaskCall.php")) { fwrite(STDERR, "usage: php verify_not_observable_678.php <app folder>\n"); exit(2); }
require "$app/lib/TaskCall.php";
$f = 0; $ok = function (bool $b, string $w) use (&$f) { echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$ev = TaskCall::notObservable('not yet observable: waits on staging_night_tick (the nightly full pass, 09:13 UTC).');
$ok($ev === 'staging_night_tick (the nightly full pass, 09:13 UTC)', 'the event is read from the result line');
$ok(TaskCall::notObservable('Not yet observable — waits on the nightly full pass') === 'the nightly full pass', 'dash and case');
$ok(TaskCall::notObservable('its check failed: the page shows no row') === '' && TaskCall::notObservable('') === '', 'any other failure is not it');
$o = TaskCall::parseOutcome('Task call 367-261217090000: failed · not yet observable: waits on the nightly full pass');
$ok($o && $o[1] === 'failed' && TaskCall::notObservable($o[2]) === 'the nightly full pass', 'a posted outcome carries it');
$ok(TaskCall::eventMatches($ev, ['staging_night_tick', 'nightly full pass']), 'the night pass ending matches its waiter');
$ok(!TaskCall::eventMatches('the hourly scheduler run', ['staging_night_tick', 'nightly full pass']), 'another event does not');
$ok(TaskCall::onEvent(new class extends PDO { public function __construct() {} #[\ReturnTypeWillChange] public function query($q, $m = null, ...$a) { throw new RuntimeException('no table'); } }, ['x']) === [], 'onEvent never throws and starts none when it can\'t read');
echo $f ? "$f failed\n" : "all passed\n"; exit($f ? 1 : 0);
