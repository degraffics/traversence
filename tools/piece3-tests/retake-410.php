<?php
// #410's fix (Jason 2026-12-04: a passing before-and-after verdict publishes by itself): BeforeAfter::retake takes a later look's
// verdict for a staged release the check couldn't judge. Stand-ins for Releases and the verdict; no database, no network.
// Run: php tools/piece3-tests/retake-410.php [path/to/BeforeAfter.php]
declare(strict_types=1);
$file = $argv[1] ?? __DIR__ . '/../../handoffs/retake-410/build/app/lib/BeforeAfter.php';
$dir = sys_get_temp_dir() . '/retake-' . getmypid(); @mkdir($dir);
copy($file, $dir . '/BeforeAfter.php');
file_put_contents($dir . '/Database.php', '<?php');
file_put_contents($dir . '/Releases.php', '<?php');   // the stand-in is declared below
file_put_contents($dir . '/Staging.php', '<?php final class Staging { public static function here(): bool { return false; } }');
file_put_contents($dir . '/Switches.php', '<?php final class Switches { public static function all($p): array { return ["before_after" => ["state" => ($GLOBALS["ba_on"] ?? true) ? "on" : "off", "killed" => false]]; } }');
$src = file_get_contents($file);
$fail = 0; $t = function (bool $ok, string $w) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$ok) $fail++; };
final class Releases { public static array $rows = []; public static array $notes = [];
    public static array $held = [];
    public static function held(PDO $p, ?array $r): string { return self::$held[(int) ($r['id'] ?? 0)] ?? ''; }
    public static function all(PDO $p, int $n = 30): array { return self::$rows; }
    public static function noteFromCheck(PDO $p, int $id, string $m): void { self::$notes[] = [$id, $m]; } }
$pdo = new class extends PDO { public array $kv = [];
    public function __construct() {}
    #[\ReturnTypeWillChange] public function query($sql, $m = null, ...$a) { $rows = []; foreach ($this->kv as $k => $v) if (str_starts_with((string) $k, 'ba:')) $rows[] = ['k' => $k, 'v' => $v];
        return new class($rows) { public function __construct(public array $rows) {} public function fetchAll($m = 0): array { return $this->rows; } public function fetchColumn($c = 0) { return 0; } }; }
    #[\ReturnTypeWillChange] public function prepare($sql, $o = []) { $self = $this; return new class($self, $sql) extends PDOStatement { public $row = false; public function __construct(public $p, public $q) {}
        public function execute($a = null): bool { if (str_starts_with($this->q, 'REPLACE')) $this->p->kv[$a[0]] = $a[1]; else $this->row = $this->p->kv[$a[0]] ?? false; return true; }
        public function fetchColumn($c = 0): mixed { return $this->row; } }; } };
// BeforeAfter requires a few files at load; give it a path where they are empty
require $dir . '/BeforeAfter.php';
$ITEM = BeforeAfter::ITEM;
$release = fn (int $id, string $state, $ok, string $detail) => ['id' => $id, 'state' => $state, 'checks' => ['items' => [['PHP files parse', true, '9 checked'], [$ITEM, $ok, $detail]]]];
$verdict = fn (string $run, string $phase = 'after-done', string $verdict = 'pass') => json_encode(['release' => '410', 'phase' => $phase, 'verdict' => $verdict, 'run' => $run, 'views' => 12, 'seconds' => 60]);
$taken = [];
BeforeAfter::$decideFn = function (int $id, array $v) use (&$taken) { $taken[] = [$id, $v['verdict']]; return 'decided'; };
$old = 'https://github.com/degraffics/traversence/actions/runs/47215538934'; $new = 'https://github.com/degraffics/traversence/actions/runs/47244811015';
$run = function (array $rows, ?string $raw) use (&$taken, $pdo) { $taken = []; $pdo->kv = []; Releases::$held = []; Releases::$rows = $rows; BeforeAfter::$readFn = fn ($p) => $raw; return BeforeAfter::retake($pdo); };
$j = $release(410, 'staged', null, "Couldn't be judged in 3 looks · $old");
$o = $run([$j], $verdict($new));
$t($taken === [[410, 'pass']] && count($o) === 1, 'a staged, unjudged release takes a later look\'s passing verdict');
$o = $run([$j], $verdict($new, 'after-done', 'block'));
$t($taken === [[410, 'block']], 'a later block is decided too (it withdraws as any block does)');
$o = $run([$j], $verdict($old));
$t($taken === [], 'the look it already has is not taken again');
$o = $run([$j], $verdict($new, 'before-done'));
$t($taken === [], 'a before verdict is not taken');
$o = $run([$j], $verdict($new, 'after-done', 'incomplete'));
$t($taken === [], 'an incomplete later look is not taken (the check asks again by itself)');
$o = $run([$j], null);
$t($taken === [], 'no verdict on main: nothing happens');
$o = $run([$release(410, 'live', null, "Couldn't be judged · $old")], $verdict($new));
$t($taken === [], 'a release not on staging is left alone');
$o = $run([$release(410, 'staged', true, 'ok · ' . $old)], $verdict($new));
$t($taken === [], 'a release the check already passed is left alone');
// a paused pipeline: nothing is taken (fix 2)
$taken = []; $pdo->kv = []; Releases::$rows = [$j]; Releases::$held = [410 => 'paused']; BeforeAfter::$readFn = fn ($p) => $verdict($new); BeforeAfter::retake($pdo);
$t($taken === [], 'a paused pipeline takes no verdict');
// a verdict is taken once, even if deciding it throws (fix 1)
$taken = []; $pdo->kv = []; Releases::$held = []; $n = 0; BeforeAfter::$decideFn = function (int $id, array $v) use (&$n) { $n++; throw new RuntimeException('boom'); };
for ($i = 0; $i < 3; $i++) { try { BeforeAfter::retake($pdo); } catch (Throwable $e) {} }
$t($n === 1, 'a verdict whose decision threw is not decided again each run');
BeforeAfter::$decideFn = function (int $id, array $v) use (&$taken) { $taken[] = [$id, $v['verdict']]; return 'decided'; };
// a release with no check item at all (#426, 2026-12-04): its after verdict is taken only when nothing waits for it and the check is on
$noItem = [['id' => 410, 'state' => 'staged', 'checks' => ['items' => [['PHP files parse', true, 'ok']]]]];
$taken = []; $pdo->kv = []; Releases::$rows = $noItem; BeforeAfter::$readFn = fn ($p) => $verdict($new); BeforeAfter::retake($pdo);
$t($taken === [[410, 'pass']], 'a staged release with no item and nothing waiting takes its after verdict (#426)');
$taken = []; $pdo->kv = ['ba:410' => '{"phase":"after","asked_at":1}']; Releases::$rows = $noItem; BeforeAfter::retake($pdo);
$t($taken === [], '… but not while its own look still waits (step decides it)');
$GLOBALS['ba_on'] = false; $taken = []; $pdo->kv = []; Releases::$rows = $noItem; BeforeAfter::retake($pdo); $GLOBALS['ba_on'] = true;
$t($taken === [], '… nor with the check off');
$taken = []; $pdo->kv = []; Releases::$rows = $noItem; BeforeAfter::$readFn = fn ($p) => $verdict($new, 'before-done'); BeforeAfter::retake($pdo);
$t($taken === [], '… nor on a before verdict');
// the no-item case, deciding it throws: decided once only, its run kept before the decision (the Release & QA re-check, fix 1)
$n = 0; $pdo->kv = []; Releases::$rows = $noItem; BeforeAfter::$readFn = fn ($p) => $verdict($new); BeforeAfter::$decideFn = function (int $id, array $v) use (&$n) { $n++; throw new RuntimeException('boom'); };
for ($i = 0; $i < 3; $i++) { try { BeforeAfter::retake($pdo); } catch (Throwable $e) {} }
$t($n === 1, 'a no-item release whose decision threw is not decided again each run');
BeforeAfter::$decideFn = function (int $id, array $v) use (&$taken) { $taken[] = [$id, $v['verdict']]; return 'decided'; };
$t(str_contains($src, "return [self::lockLine(\$pdo)]") && str_contains($src, "IS_USED_LOCK('tv_rel_ba')"), 'a busy lock is said, with its holder, never silent');
// it runs inside advance() and a failure in it never stops the check's own releases
$t(str_contains($src, 'foreach (self::retake($pdo) as $l)') && str_contains($src, "'before-and-after (retake): '"), 'advance() runs it, a failure only said');
$t(!preg_match('/\breadonly\b|\benum\s+\w/', $src), 'PHP 8.0 only');
echo $fail ? "$fail failing\n" : "all passed\n"; exit($fail ? 1 : 0);
