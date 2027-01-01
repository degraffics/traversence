<?php
// #2263 (2026-12-19): a Batch release job's answer is checked like send.py's door and sent through releases/inbox by the site.
//   php tools/release-tests/test_release_job.php <root>/app      (TV_TEST: nothing is written to GitHub)
declare(strict_types=1);
putenv('TV_TEST=1');
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/ReleaseJob.php')) { fwrite(STDERR, "usage: php test_release_job.php <root>/app\n"); exit(2); }
final class Releases { public static function pathOk(string $p): array { return preg_match('#^(app|website|trvgo)/[A-Za-z0-9._\-/]+$#', $p) && !preg_match('#/\.#', $p) ? [true, ''] : [false, 'not a real path']; } }
final class SupportIntake { public static array $got = []; public static function receive(string $s, array $d, $pdo = null): array { self::$got[] = $d; return []; } }
require $app . '/lib/ReleaseJob.php';
$fail = 0; $ok = function (bool $t, string $w) use (&$fail) { echo ($t ? 'ok   ' : 'FAIL ') . $w . "\n"; if (!$t) $fail++; };
$saved = []; ReleaseJob::$save = function (string $p, string $b) use (&$saved) { $saved[$p] = $b; return ['ok' => true]; };
$good = "Intro.\n\nFILE app/lib/X.php\n```php\n<?php echo 1;\n```\n\nFILE tools/ab-tests/test_x.php\n```php\n<?php echo 2;\n```\n\nRELEASE release.json\n```json\n"
  . '{"ticket":5,"title":"t","why":"w","scope":["app/lib/X.php"],"tests":["tools/ab-tests/test_x.php"],"evidence":"e","proposals":"","switch":""}' . "\n```\n\nRISKS: none\n";
[$zip, $tests, $rel] = ReleaseJob::parse($good);
$ok(array_keys($zip) === ['app/lib/X.php'] && isset($tests['tools/ab-tests/test_x.php']) && $rel['ticket'] === 5, 'parse: the site file in the zip, the test kept apart, the release read');
$refuses = function (string $a, string $w) use ($ok) { try { ReleaseJob::parse($a); $ok(false, 'refuses ' . $w); } catch (RuntimeException $e) { $ok(true, 'refuses ' . $w . ' (' . $e->getMessage() . ')'); } };
$refuses(str_replace('app/lib/X.php', 'app/.htaccess', $good), 'a dotfile');
$refuses(preg_replace('/RELEASE release\.json\n```json\n.*?\n```\n/s', '', $good), 'no release.json');
$refuses(str_replace('"evidence":"e",', '', $good), 'no evidence');
$refuses(str_replace('"scope":["app/lib/X.php"]', '"scope":["app/lib/Y.php"]', $good), 'a file outside scope');
$refuses(str_replace('<?php echo 1;', "<?php\n// PATCH: insert after foo", $good), 'a patch instead of the whole file');
$refuses(str_replace('tools/ab-tests/test_x.php', 'tools/x.php', $good), 'a test outside tools/<area>-tests/');
$line = ReleaseJob::send((new ReflectionClass('PDO'))->newInstanceWithoutConstructor(), 5, 'rel-a', $good);
$zipPath = (string) (array_values(array_filter(array_keys($saved), fn ($p) => str_starts_with($p, 'releases/inbox/rel-5-a-')))[0] ?? '');
$ok(str_contains($line, ' sent: ') && $zipPath !== '', 'send: the zip goes to releases/inbox/rel-5-… (' . $line . ')');
$ok(array_keys($saved)[0] === 'tools/ab-tests/test_x.php' && array_key_last($saved) === $zipPath, 'send: the test and record first, the zip last');
$stem = basename($zipPath, '.zip'); $d = json_decode($saved['deliveries/' . $stem . '.json'] ?? '', true);
$ok(($d['files']['app/lib/X.php']['sha256'] ?? '') === hash('sha256', "<?php echo 1;\n"), 'send: the delivery record holds each file\'s sha256');
$t = tempnam(sys_get_temp_dir(), 'rjt'); file_put_contents($t, $saved[$zipPath]); $z = new ZipArchive(); $z->open($t);
$ok($z->getFromName('app/lib/X.php') === "<?php echo 1;\n" && json_decode((string) $z->getFromName('release.json'), true)['ticket'] === 5 && $z->locateName('tools/ab-tests/test_x.php') === false, 'the zip: release.json at its root, the file at its path, no test');
$z->close(); @unlink($t);
$pdo = (new ReflectionClass('PDO'))->newInstanceWithoutConstructor(); $saved = [];
$line = ReleaseJob::send($pdo, 6, 'rel-b', $good);
$ok(str_contains($line, 'not sent') && str_contains($line, 'ticket #5') && !$saved && count(SupportIntake::$got) === 1, 'a release naming another ticket is refused, nothing saved, one ticket event');
$line = ReleaseJob::send($pdo, 5, 'rel-c', 'no blocks here');
$ok(str_contains($line, 'not sent') && count(SupportIntake::$got) === 2 && SupportIntake::$got[1]['id'] === 'release-job-5' && SupportIntake::$got[1]['call'] === 'rel-c', 'a malformed answer: a line for the ticket, a ticket event keyed by its ticket (the call carried apart, #516), no throw');
[, , $r2] = ReleaseJob::parse(str_replace('RELEASE release.json', 'FILE release.json', $good));
$ok(($r2['ticket'] ?? 0) === 5, "'FILE release.json' is read as the release too");
echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
