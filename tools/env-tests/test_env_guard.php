<?php
// #2308: one bad .env line can't take the site down (outage 2026-12-18 23:09-23:31 UTC: a line with no name made putenv() throw).
//   php tools/env-tests/test_env_guard.php <root>/app
// Runs Database::loadEnv on a .env with a BOM, a nameless line, a name with a space and good lines: every valid key is set, the
// bad lines are skipped and kept for the ticket event (never their values), and nothing throws.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/Database.php')) { fwrite(STDERR, "usage: php test_env_guard.php <root>/app\n"); exit(2); }
$dir = sys_get_temp_dir() . '/envg-' . getmypid(); @mkdir($dir);
$env = $dir . '/.env';
file_put_contents($env, "\xEF\xBB\xBFDB_DATABASE-main=db1\n=orphan-secret\n\nFOO=\"bar\"\nbad key=1\n# c\nDB_USERNAME=u\n");
$src = file_get_contents($app . '/lib/Database.php');
$src = preg_replace('/public static function envPath\(\)[^{]*\{/', 'public static function envPath(): string { return $GLOBALS["ENVG"]; ', $src, 1, $c);
$GLOBALS['ENVG'] = $env; $fail = 0;
$ok = function (bool $t, string $what) use (&$fail) { echo ($t ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$t) $fail++; };
$ok($c === 1, 'envPath can be pointed at the test file');
ini_set('error_log', $dir . '/err.log');
eval('?>' . $src);
try { $m = new ReflectionMethod('Database', 'loadEnv'); $m->setAccessible(true); $m->invoke(null); $threw = ''; }
catch (Throwable $e) { $threw = get_class($e) . ': ' . $e->getMessage(); }
$ok($threw === '', 'loadEnv does not throw on a nameless line' . ($threw ? " ($threw)" : ''));
$ok(getenv('DB_DATABASE-main') === 'db1', 'the first line is read despite its BOM');
$ok(getenv('DB_DATABASE') === 'db1', 'the alias still sets the standard name');
$ok(getenv('FOO') === 'bar', 'a quoted value is unquoted');
$ok(getenv('DB_USERNAME') === 'u', 'lines after the bad ones are still read');
$p = new ReflectionProperty('Database', 'envSkips'); $p->setAccessible(true); $sk = $p->getValue();
$ok(count($sk) === 2, 'both bad lines are kept for the ticket event (' . count($sk) . ')');
$ok(!str_contains(implode(' ', $sk) . @file_get_contents($dir . '/err.log'), 'orphan-secret'), 'a skipped line\'s value is never logged');
array_map('unlink', glob($dir . '/{,.}*', GLOB_BRACE) ?: []); @rmdir($dir);
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
