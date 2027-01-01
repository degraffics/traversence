<?php
// #407 r3 (sq-places-407c; support move 1960): DocsRepo::now() reads a file over 1 MB as main holds it this moment. GitHub's contents API
// answers such a file with encoding "none" and no content; the read fell to raw.githubusercontent.com's copy (up to 5 minutes old), so
// queue pings said "none new" with the moves on main. Now it reads the blob by the sha main names, checked, and keeps it by that sha.
// Against a fake GitHub (DocsRepo::$fake, cli with TV_TEST only). Usage: php tools/docsrepo-tests/now_big.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if ($app === '' || !is_file($app . '/lib/DocsRepo.php')) { fwrite(STDERR, "usage: php now_big.php <site root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('GITHUB_DOCS_TOKEN=test-token-not-real');
require_once $app . '/lib/DocsRepo.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $what): void { global $pass, $fail; if ($c) { $pass++; echo "PASS $what\n"; } else { $fail++; echo "FAIL $what\n"; } }
function gsha(string $b): string { return sha1('blob ' . strlen($b) . "\0" . $b); }

$path = 'releases/support-moves.json';
$main = '{"moves":[{"n":1}]}';       // what main holds this moment
$cdn = '{"moves":[]}';               // raw.githubusercontent.com's older copy
$big = true; $blobBad = false; $gone = false;
$calls = [];
DocsRepo::$fake = function ($m, $url, $json) use (&$main, &$cdn, &$big, &$blobBad, &$gone, &$calls, $path) {
    if (str_contains($url, '/contents/' . $path)) {
        $calls[] = 'contents';
        if ($gone) return [404, '{"message":"Not Found"}'];
        return [200, json_encode($big ? ['sha' => gsha($main), 'size' => strlen($main), 'encoding' => 'none', 'content' => '']
                                      : ['sha' => gsha($main), 'encoding' => 'base64', 'content' => chunk_split(base64_encode($main), 60, "\n")])];
    }
    if (preg_match('#/git/blobs/([a-f0-9]{40})$#', $url, $x)) {
        $calls[] = 'blob';
        if ($x[1] !== gsha($main)) return [404, '{}'];
        return [200, json_encode(['sha' => $x[1], 'encoding' => 'base64', 'content' => base64_encode($blobBad ? $main . ' ' : $main)])];
    }
    if (str_contains($url, 'raw.githubusercontent.com/')) { $calls[] = 'raw'; return [200, $cdn]; }
    return [599, ''];
};
$dir = $app . '/storage/docs'; $stem = $dir . '/' . md5($path);
$clean = function () use ($stem) { foreach ((array) glob($stem . '.*') as $f) @unlink($f); };
$clean();

// 1. a file under 1 MB: the contents API's own bytes, no blob read
$big = false; $calls = [];
ok(DocsRepo::now($path) === $main && $calls === ['contents'], 'a file under 1 MB is read from the contents answer, one call');

// 2. a file over 1 MB: main's bytes by the blob sha, never the CDN's older copy
$big = true; $calls = [];
ok(DocsRepo::now($path) === $main, 'a file over 1 MB reads as main holds it, not the raw CDN copy');
ok($calls === ['contents', 'blob'], 'the first read asks the blob once (' . implode(',', $calls) . ')');
ok(is_file($stem . '.' . gsha($main) . '.blob'), 'the blob is kept by its sha');

// 3. main unchanged: only the small metadata read, no bytes asked again (R38: polite outside)
$calls = [];
ok(DocsRepo::now($path) === $main && $calls === ['contents'], 'an unchanged file costs one metadata read (' . implode(',', $calls) . ')');

// 4. a move lands on main: the new sha is read at once, the old kept copy removed
$oldSha = gsha($main); $main = '{"moves":[{"n":1},{"n":2}]}'; $calls = [];
ok(DocsRepo::now($path) === $main, 'a new move on main is seen on the next read');
ok($calls === ['contents', 'blob'], 'the moved sha asks the blob once (' . implode(',', $calls) . ')');
ok(!is_file($stem . '.' . $oldSha . '.blob') && is_file($stem . '.' . gsha($main) . '.blob'), 'the earlier kept copy is removed');

// 5. a kept copy that is not its sha's bytes is read again
file_put_contents($stem . '.' . gsha($main) . '.blob', 'broken'); $calls = [];
ok(DocsRepo::now($path) === $main && $calls === ['contents', 'blob'], 'a damaged kept copy is read again from GitHub');

// 6. a blob whose bytes don't match its sha is refused: the read falls back to raw()'s fresh read, as before this release
$clean(); $blobBad = true; $calls = [];
ok(DocsRepo::now($path) === $cdn && $calls === ['contents', 'blob', 'raw'], 'bytes that are not the sha fall back to the fresh raw read (' . implode(',', $calls) . ')');
ok(!glob($stem . '.*.blob'), 'nothing wrong is kept');
$blobBad = false;

// 7. not on main: null, no blob asked
$gone = true; $calls = [];
ok(DocsRepo::now($path) === null && $calls === ['contents'], 'a file not on main reads null');
$gone = false;

// 8. no key: nothing saves and blob() is not asked; the fresh raw read, as before
putenv('GITHUB_DOCS_TOKEN='); $clean(); $calls = [];
ok(DocsRepo::now($path) === $cdn && !in_array('blob', $calls, true), 'with no key the read is the fresh raw read, as before');
putenv('GITHUB_DOCS_TOKEN=test-token-not-real');

$clean(); @unlink($dir . '/' . md5($path) . '.txt');
echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
