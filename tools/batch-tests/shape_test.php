<?php
// #888 (Corrections draft-data-shape): DraftCheck::shapeMisreads refuses a list read as a string and null read as empty.
// Run: php tools/batch-tests/shape_test.php [the app folder, or a lib folder, holding DraftCheck.php (default: the live mirror's sync-app)]
declare(strict_types=1);
$dir = rtrim($argv[1] ?? 'traverse-3way-sync/sync-app', '/');   // an app folder (the staging look passes the mirror with the zip laid over it)
if (is_dir($dir . '/lib')) $dir .= '/lib';
putenv('TV_TEST=1');
$w = sys_get_temp_dir() . '/shape-test-' . getmypid(); @mkdir($w, 0777, true);
copy($dir . '/DraftCheck.php', $w . '/DraftCheck.php'); copy($dir . '/Thresholds.php', $w . '/Thresholds.php');
file_put_contents($w . '/SearchIndex.php', '<?php final class SearchIndex { public static function state(PDO $p, string $k): string { return ""; } }');
file_put_contents($w . '/Database.php', '<?php final class Database { public static function t(string $n): string { return $n; } }');
require $w . '/DraftCheck.php';
$pass = 0; $fail = 0;
function ok($c, string $m): void { global $pass, $fail; if ($c) $pass++; else { $fail++; echo "FAIL: $m\n"; } }
$s = fn (string $c) => DraftCheck::shapeMisreads($c);
ok($s('$x = trim(json_decode($raw, true));') !== [], 'trim of json_decode');
ok($s('$x = (string) json_decode($raw, true);') !== [], 'string cast of json_decode');
ok($s('$a = (string) $row[\'tags\']; foreach ($row[\'tags\'] as $t) {}') !== [], 'cast and iterated');
ok($s('$a = (string) $r[\'k\']; echo implode(\',\', $r[\'k\']);') !== [], 'cast and imploded');
ok($s('$v = $r[\'k\'] ?? null; if ($v === \'\') { return 1; }') !== [], 'null compared with empty string');
ok($s('$v = $st->fetchColumn(); if ($v == \'\') { return 1; }') !== [], 'fetchColumn false compared with empty string');
// clean code passes
ok($s('$j = json_decode($raw, true); foreach ((array) $j as $x) { echo $x; }') === [], 'a decoded list iterated');
ok($s('$a = (string) $row[\'name\']; echo trim($a);') === [], 'a string cast alone');
ok($s('$v = $r[\'k\'] ?? null; if ($v === null || $v === \'\') { return 1; }') === [], 'null tested first');
ok($s('$v = $r[\'k\'] ?? null; if (!isset($v) || $v === \'\') { return 1; }') === [], 'isset first');
ok($s('') === [], 'empty code');
// check() end to end: a draft with a misread is sent back with the words; a clean one passes
$t = ['id' => 7, 'what' => 'x', 'goal' => 'g', 'done_when' => 'd', 'in_scope' => 'app/lib/Foo.php', 'build_brief' => 'b', 'stage' => 'building', 'state' => 'open', 'cleared_at' => null, 'undone_at' => null];
$old = "<?php\nfinal class Foo { public static function a(): int { return 1; } }\n";
$files = ['app/lib/Foo.php' => $old];
DraftCheck::$read = fn ($p) => $files[$p] ?? null;
$ctx = ['hash' => DraftCheck::ticketHash($t), 'files' => ['app/lib/Foo.php' => DraftCheck::fp($old)]];
$mk = fn (string $new) => ['ok' => true, 'why' => '', 'plan' => 'p', 'files' => ['app/lib/Foo.php' => DraftCheck::fp($old)], 'changes' => [['app/lib/Foo.php', 'return 1;', $new]], 'questions' => []];
$rd = fn ($p) => DraftCheck::mirrorRead($p); $risk = fn ($p) => '';
$r = DraftCheck::check($t, $ctx, $mk('$v = $r[\'k\'] ?? null; return $v === \'\' ? 1 : 2;'), ['app/lib/Foo.php'], 0.0, $rd, $risk);
ok($r[0] === 'stale' && str_contains($r[1], DraftCheck::SHAPE) && str_contains($r[1], 'may be null'), 'check sends the misread back: ' . $r[1]);
$r = DraftCheck::check($t, $ctx, $mk('return 2;'), ['app/lib/Foo.php'], 0.0, $rd, $risk);
ok($r[0] === 'pass', 'a clean draft passes: ' . $r[0] . ' ' . $r[1]);
$p = DraftCheck::prompt($t, ['files' => [], 'rules' => DraftCheck::RULES, 'feedback' => '']);
ok(str_contains($p, 'SHAPES (#888)') && str_contains(DraftCheck::formatWords(), 'a value\'s shape is read from its definition'), 'the prompt and format carry the shape rule');
echo "shape: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
