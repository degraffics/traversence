<?php
// #284's case on the bench (decisions/0162, note of 2026-12-10; ticket #42, release #490).
// A data migration whose CREATE TABLE IF NOT EXISTS names a table that already exists must still run its inserts:
// it is never cleared as "already there" because its tables exist. Usage: php bench_284.php <app folder> (needs a local
// MySQL/MariaDB through the app's .env, as tools/batch-tests do). It works in a scratch copy of lib/ with its own migrations/.
$app = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php bench_284.php <app folder>', ['app' => [$app, 'lib']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/DbUpdates.php")) { fwrite(STDERR, "Usage: php bench_284.php <app folder>\n"); exit(2); }
// Database reads the .env four folders above lib/, so the scratch copy sits at <base>/a/b/c/lib with a .env at <base>,
// from the local test database's settings (BENCH_DB_*; defaults are the local test MariaDB's, never a live one)
$base = sys_get_temp_dir() . '/bench284-' . getmypid(); $tmp = "$base/a/b/c"; @mkdir("$tmp/migrations", 0777, true);
exec('cp -r ' . escapeshellarg("$app/lib") . ' ' . escapeshellarg("$tmp/lib"));
$e = fn ($k, $d) => getenv($k) !== false ? getenv($k) : $d;
file_put_contents("$base/.env", 'DB_HOST=' . $e('BENCH_DB_HOST', '127.0.0.1') . "\nDB_DATABASE=" . $e('BENCH_DB_NAME', 'lv_main') . "\nDB_USERNAME=" . $e('BENCH_DB_USER', 'tv') . "\nDB_PASSWORD=" . $e('BENCH_DB_PASS', 'tv') . "\n");
require_once "$tmp/lib/Database.php";
require_once "$tmp/lib/DbUpdates.php";
$pdo = Database::connection();
$f = 0; $ok = function (bool $c, string $w) use (&$f) { echo ($c ? '  ok  ' : '  FAIL') . " $w\n"; if (!$c) $f++; };
$pdo->exec('DROP TABLE IF EXISTS bench284_seed');
$pdo->exec('CREATE TABLE bench284_seed (id INT PRIMARY KEY, what VARCHAR(40))');   // made by an earlier release (#283's role)
$body = "CREATE TABLE IF NOT EXISTS bench284_seed (id INT PRIMARY KEY, what VARCHAR(40));\nINSERT IGNORE INTO bench284_seed (id, what) VALUES (1, 'seeded'), (2, 'seeded');\n";
file_put_contents("$tmp/migrations/2026-12-10_bench284_seed.sql", $body);
$st = array_values(array_filter(DbUpdates::all($pdo), fn ($r) => $r['file'] === '2026-12-10_bench284_seed.sql'))[0] ?? null;
$ok($st !== null && $st['state'] === 'notrun', 'a data file whose table exists is not counted as run before it runs (state ' . ($st['state'] ?? '?') . ')');
DbUpdates::autoRun($pdo, false, 'bench');
$n = (int) $pdo->query('SELECT COUNT(*) FROM bench284_seed')->fetchColumn();
$ok($n === 2, "its inserts ran ($n rows)");
$lg = DbUpdates::log($pdo)['2026-12-10_bench284_seed.sql'] ?? null;   // a run file is cleared from migrations/; its log entry stays
$ok($lg !== null && (int) $lg['ok'] === 1 && $lg['error'] === '' && $lg['hash'] === sha1($body), 'its own db_updates_log entry says it ran (ok, same hash, not "already there")');
DbUpdates::autoRun($pdo, false, 'bench');
$ok((int) $pdo->query('SELECT COUNT(*) FROM bench284_seed')->fetchColumn() === 2, 'safe twice: a second run changes nothing');
$pdo->exec('DROP TABLE IF EXISTS bench284_seed');
try { $pdo->prepare('DELETE FROM db_updates_log WHERE file = ?')->execute(['2026-12-10_bench284_seed.sql']); } catch (Throwable $x) {}
exec('rm -rf ' . escapeshellarg($base));
echo $f ? "$f failed\n" : "All passed\n"; exit($f ? 1 : 0);
