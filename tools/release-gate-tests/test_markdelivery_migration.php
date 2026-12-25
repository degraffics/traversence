<?php
// php test_markdelivery_migration.php <root>/app
$app = $argv[1] ?? '';
$fail = 0;
function chk(string $n, bool $c): void { global $fail; echo ($c ? 'ok' : 'FAIL') . ' ' . $n . "\n"; if (!$c) $fail++; }
putenv('TV_TEST=1');
if (!class_exists('Database')) { class Database { public static function readEnv(): void {} public static function connection() { throw new Exception('none'); } } }
if (!class_exists('Releases')) { class Releases { public static function ensure($p): void {} } }
// the loader's require_once of these would hit the real files: pre-register by stubbing via include path trick
$src = file_get_contents($app . '/lib/ReleaseWatch.php');
$src = preg_replace('/^<\?php/', '', $src, 1);
$src = str_replace(["require_once __DIR__ . '/Database.php';", "require_once __DIR__ . '/Releases.php';"], '', $src);
$src = str_replace('declare(strict_types=1);', '', $src);
eval($src);
class DocsRepo {
    public static array $files = []; public static array $saved = [];
    public static function now(string $p) { return self::$files[$p] ?? null; }
    public static function saveDelivery(string $p, string $c, string $m) { self::$saved[$p] = $c; return ['ok' => true]; }
}
ReleaseWatch::$fake = function ($m, $u, $j) { return [0, '']; };
$root = sys_get_temp_dir() . '/mdm' . getmypid();
@mkdir($root . '/app/lib', 0777, true); @mkdir($root . '/app/migrations', 0777, true); @mkdir($root . '/website', 0777, true);
file_put_contents($root . '/app/lib/A.php', 'a'); file_put_contents($root . '/website/b.php', 'b'); file_put_contents($root . '/app/migrations/m.sql', 'm');
function rec(array $paths, string $root): array { $f = []; foreach ($paths as $p => $override) $f[$p] = ['sha256' => $override ?? hash_file('sha256', $root . '/' . $p), 'live' => false]; return ['status' => 'pending', 'files' => $f]; }
$call = function (array $rec, string $root) {
    DocsRepo::$files = ['deliveries/z1.json' => json_encode($rec)]; DocsRepo::$saved = [];
    $m = new ReflectionMethod('ReleaseWatch', 'markDelivery'); $m->setAccessible(true);
    $m->invoke(null, ['id' => 9, 'zip_name' => 'z1.zip'], 'abcdef012345', $root);
    return DocsRepo::$saved['deliveries/z1.json'] ?? null;
};
$s = $call(rec(['app/lib/A.php' => null, 'website/b.php' => null, 'app/migrations/m.sql' => null], $root), $root);
$d = $s ? json_decode($s, true) : null;
chk('mirrored + migration marked live', $d && $d['status'] === 'live');
chk('all three live:true', $d && $d['files']['app/lib/A.php']['live'] === true && $d['files']['website/b.php']['live'] === true && $d['files']['app/migrations/m.sql']['live'] === true);
chk('mismatch stays pending', $call(rec(['app/lib/A.php' => 'deadbeef', 'app/migrations/m.sql' => null], $root), $root) === null);
chk('migrations only not marked', $call(rec(['app/migrations/m.sql' => null], $root), $root) === null);
$s = $call(rec(['app/lib/A.php' => null], $root), $root);
chk('no migration still marked', $s !== null && json_decode($s, true)['status'] === 'live');
exit($fail ? 1 : 0);
