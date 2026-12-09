<?php
// #628 (CEO, 2026-12-09 20:54 UTC): the first drafts with files called app/lib/StagingSync.php and app/lib/DbUpdates.php "new, does not
// exist yet", though both are live. DraftCheck::mirrorRead used GITHUB_DOCS_TOKEN (degraffics/traversence only) and GitHub answers 404
// for a private repository a token can't see, which collect() took as a new file. Checks (no network: DraftCheck::$get stands in):
// the mirror's own token goes first; an existing file is read and fingerprinted (not "new"); a 404 is "new" only when the mirror's
// folder answered 200 with that token; a token that can't see the mirror falls through to the next; none seeing it → "did not answer"
// (asked again later), never a new file; a server error is not retried with another token.
// Run: php tools/batch-tests/mirrorread_test.php <app/lib of the build>
declare(strict_types=1);
$lib = rtrim($argv[1] ?? '', '/'); if (!is_file($lib . '/DraftCheck.php')) { fwrite(STDERR, "usage: php mirrorread_test.php <app/lib>\n"); exit(2); }
require_once $lib . '/Database.php'; require_once $lib . '/DraftCheck.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
putenv('GITHUB_SYNC_TOKEN=sync'); putenv('GITHUB_DOCS_TOKEN=docs');
$t('the mirror\'s own token first, then the docs token', DraftCheck::mirrorTokens() === ['sync', 'docs'], DraftCheck::mirrorTokens());
$live = ['sync-app/lib/StagingSync.php' => "<?php\nfinal class StagingSync {}\n"];
$calls = [];
// $sees: the tokens that can see the private mirror (others get GitHub's 404, as for a repository they can't see)
$gh = function (array $sees, int $err = 0) use (&$calls, $live) {
    return function (string $url, string $tok, int $to) use (&$calls, $live, $sees, $err) {
        $calls[] = [$tok, preg_replace('#^.*/contents/|\?.*$#', '', $url)];
        if ($err) return [$err, null];
        if (!in_array($tok, $sees, true)) return [404, '{"message":"Not Found"}'];
        $p = preg_replace('#^.*/contents/|\?.*$#', '', $url);
        if (isset($live[$p])) return [200, $live[$p]];
        return in_array($p, ['sync-app', 'sync-storage', 'sync-trvgo'], true) ? [200, '[]'] : [404, '{"message":"Not Found"}'];
    };
};
$c = fn (string $p) => DraftCheck::collect(['build_brief' => 'b', 'done_when' => 'd', 'what' => 'w'], [$p], [DraftCheck::class, 'mirrorRead']);

DraftCheck::$get = $gh(['sync']); $calls = [];
$r = DraftCheck::mirrorRead('app/lib/StagingSync.php');
$t('an existing file is read with the mirror\'s token', $r === [200, $live['sync-app/lib/StagingSync.php']] && $calls === [['sync', 'sync-app/lib/StagingSync.php']], $calls);
$x = $c('app/lib/StagingSync.php');
$t('… and collect fingerprints it, not "new"', $x['why'] === '' && $x['files']['app/lib/StagingSync.php']['fp'] === DraftCheck::fp($live['sync-app/lib/StagingSync.php']) && $x['files']['app/lib/StagingSync.php']['fp'] !== 'new', $x);

DraftCheck::$get = $gh(['docs']); $calls = [];
$t('a token that can\'t see the mirror falls through to the next', DraftCheck::mirrorRead('app/lib/StagingSync.php')[0] === 200 && array_column($calls, 0) === ['sync', 'sync', 'docs'], $calls);

DraftCheck::$get = $gh(['sync']); $calls = [];
$r = DraftCheck::mirrorRead('app/lib/Brand.php');
$t('a truly missing file is 404 (new) once the mirror\'s folder answered 200', $r === [404, null] && $calls === [['sync', 'sync-app/lib/Brand.php'], ['sync', 'sync-app']], $calls);
$t('… so collect carries it as new', $c('app/lib/Brand.php')['files']['app/lib/Brand.php']['fp'] === 'new');

DraftCheck::$get = $gh([]); $calls = [];
$r = DraftCheck::mirrorRead('app/lib/StagingSync.php');
$t('no token sees the mirror: "did not answer" (403), never a new file', $r === [403, null], $r);
$x = $c('app/lib/StagingSync.php');
$t('… collect asks again later (retry), carrying nothing', $x['retry'] === true && $x['files'] === [] && str_contains($x['why'], 'did not answer'), $x);

DraftCheck::$get = $gh(['sync'], 502); $calls = [];
$t('a server error is not tried with another token', DraftCheck::mirrorRead('app/lib/StagingSync.php') === [502, null] && count($calls) === 1, $calls);

putenv('GITHUB_SYNC_TOKEN'); putenv('GITHUB_DOCS_TOKEN');
$t('no tokens: one try without', DraftCheck::mirrorTokens() === ['']);
echo "\nmirrorread: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
