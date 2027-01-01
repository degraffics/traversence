<?php
// sm-main-writer-apps (support ticket #562, move 3425; the CTO's moves 2664, 3229): DocsRepo writes to GitHub with an installation token
// minted from the site's own GitHub App once GITHUB_SITE_APP_ID and GITHUB_SITE_APP_KEY_FILE are set in .env, kept until five minutes
// before it expires, and falls back to GITHUB_DOCS_TOKEN exactly as before when the app isn't set or can't give a token.
// Against a fake GitHub (DocsRepo::$fake), a fake signer (DocsRepo::$signer) and a fake clock (DocsRepo::$clock), cli with TV_TEST only;
// one case signs with a real RSA key made here, so the openssl path is proven too. Nothing reaches the network.
// Usage: php tools/docsrepo-tests/site_app_token.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if ($app === '' || !is_file($app . '/lib/DocsRepo.php')) { fwrite(STDERR, "usage: php site_app_token.php <site root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/DocsRepo.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $what): void { global $pass, $fail; if ($c) { $pass++; echo "PASS $what\n"; } else { $fail++; echo "FAIL $what\n"; } }
function b64d(string $s): string { return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

$cache = $app . '/storage/docs/site-app-token.json';
$reset = function () use ($cache) {
    @unlink($cache);
    $r = new ReflectionProperty('DocsRepo', 'appMem'); $r->setAccessible(true); $r->setValue(null, null);
    DocsRepo::$tokenFrom = ''; DocsRepo::$appWhy = '';
};
$newRequest = function () { $r = new ReflectionProperty('DocsRepo', 'appMem'); $r->setAccessible(true); $r->setValue(null, null); };   // a new PHP request: only the file is kept
$env = function (array $kv) { foreach (['GITHUB_DOCS_TOKEN', 'GITHUB_SITE_APP_ID', 'GITHUB_SITE_APP_KEY_FILE', 'GITHUB_SITE_APP_INSTALLATION_ID'] as $k) putenv($k . (array_key_exists($k, $kv) ? '=' . $kv[$k] : '')); };

$now = 1798800000; DocsRepo::$clock = function () use (&$now) { return $now; };
DocsRepo::$signer = function (string $in) { return 'fake-signature'; };
$calls = []; $mintCode = 201; $putCode = 201; $minted = 0; $installCode = 200;
DocsRepo::$fake = function ($m, $url, $json, $bearer = '') use (&$calls, &$mintCode, &$putCode, &$minted, &$installCode, &$now) {
    $calls[] = [$m, $url, $json, $bearer];
    if ($m === 'GET' && str_ends_with($url, '/repos/degraffics/traversence/installation')) return [$installCode, $installCode === 200 ? '{"id":777}' : '{"message":"Not Found"}'];
    if ($m === 'POST' && preg_match('#/app/installations/(\d+)/access_tokens$#', $url)) {
        if ($mintCode !== 201) return [$mintCode, '{"message":"Resource not accessible by integration"}'];
        $minted++;
        return [201, json_encode(['token' => 'ghs_app_' . $minted, 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $now + 3600)])];
    }
    if ($m === 'GET' && str_contains($url, '/contents/deliveries/')) return [404, '{"message":"Not Found"}'];
    if ($m === 'PUT' && $bearer === '') return [401, '{"message":"Requires authentication"}'];
    if ($m === 'PUT' && str_contains($url, '/contents/deliveries/')) return [$putCode, $putCode === 201 ? '{"commit":{"html_url":"https://github.com/x"}}' : '{"message":"Bad credentials"}'];
    return [599, ''];
};
$save = function () { return DocsRepo::saveDelivery('deliveries/test-app-token.json', '{"a":1}', 'test'); };
$bearers = function (string $method) use (&$calls) { return array_values(array_map(fn ($c) => $c[3], array_filter($calls, fn ($c) => $c[0] === $method))); };
$mints = function () use (&$calls) { return count(array_filter($calls, fn ($c) => $c[0] === 'POST')); };

// 1. Today: no app in .env, GITHUB_DOCS_TOKEN set. Every write carries the PAT; nothing is minted; nothing is kept.
$reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real']); $calls = [];
$r = $save();
ok($r['ok'] === true, 'no app set: the write goes through as today');
ok($bearers('PUT') === ['pat-not-real'] && $bearers('GET') === ['pat-not-real'], 'no app set: the read and the write carry GITHUB_DOCS_TOKEN');
ok($mints() === 0 && !is_file($cache) && DocsRepo::$tokenFrom === 'pat', 'no app set: nothing minted, nothing kept, the credential is the PAT');
ok(DocsRepo::canSave() === true && DocsRepo::appConfigured() === false, 'no app set: canSave as today, the app not configured');

// 2. No key at all: nothing saves, the old words.
$reset(); $env([]);
ok(DocsRepo::canSave() === false, 'no key at all: canSave is false');
ok(str_contains((string) ($save()['error'] ?? ''), 'No GITHUB_DOCS_TOKEN'), 'no key at all: the old message (SupportRun reads "No GITHUB_DOCS_TOKEN")');

// 3. The app set: the installation is looked up with the JWT, a token is minted, narrowed, and the write carries it.
$reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => '12345', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem']); $calls = [];
$r = $save();
ok($r['ok'] === true && DocsRepo::$tokenFrom === 'app', 'the app set: the write goes through as the app');
ok($bearers('PUT') === ['ghs_app_1'], 'the app set: the write carries the installation token, not the PAT');
$look = array_values(array_filter($calls, fn ($c) => str_ends_with($c[1], '/installation')));
ok(count($look) === 1, 'the app set: the installation is looked up once');
$jwt = $look[0][3] ?? ''; $parts = explode('.', $jwt);
$head = json_decode(b64d($parts[0] ?? ''), true); $claims = json_decode(b64d($parts[1] ?? ''), true);
ok(count($parts) === 3 && ($head['alg'] ?? '') === 'RS256' && b64d($parts[2]) === 'fake-signature', 'the lookup carries a JWT, RS256, signed by the signer');
ok(($claims['iss'] ?? '') === '12345' && (int) $claims['iat'] === $now - 60 && (int) $claims['exp'] - (int) $claims['iat'] === 600, 'the JWT: iss the app id, from a minute ago, ten minutes long');
$mint = array_values(array_filter($calls, fn ($c) => $c[0] === 'POST'))[0] ?? null;
ok($mint !== null && str_ends_with($mint[1], '/app/installations/777/access_tokens') && $mint[3] === $jwt, 'the token is minted for the installation found, with the JWT');
ok(($mint[2] ?? null) === ['repositories' => ['traversence'], 'permissions' => ['contents' => 'write']], 'the token is narrowed: this repository, Contents write only');
$kept = json_decode((string) @file_get_contents($cache), true);
ok(($kept['token'] ?? '') === 'ghs_app_1' && (int) $kept['expires'] === $now + 3600 && (fileperms($cache) & 0777) === 0600, 'the token is kept with its expiry, readable by the site only');

// 4. Kept until five minutes before expiry: no new mint, in this request or the next; then minted again.
$calls = []; $save();
ok($mints() === 0 && $bearers('PUT') === ['ghs_app_1'], 'the same request: the kept token, no mint');
$newRequest(); $now += 3000; $calls = []; $save();
ok($mints() === 0 && $bearers('PUT') === ['ghs_app_1'], 'a later request, 50 minutes on: the kept token from the file, no mint');
$now += 301; $newRequest(); $calls = []; $save();
ok($mints() === 1 && $bearers('PUT') === ['ghs_app_2'], 'within five minutes of expiry: minted again');

// 5. The installation named in .env: no lookup.
$reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => '12345', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem', 'GITHUB_SITE_APP_INSTALLATION_ID' => '888']); $calls = [];
$save();
ok(!array_filter($calls, fn ($c) => str_ends_with($c[1], '/installation')) && str_ends_with((string) (array_values(array_filter($calls, fn ($c) => $c[0] === 'POST'))[0][1] ?? ''), '/installations/888/access_tokens'), 'GITHUB_SITE_APP_INSTALLATION_ID set: no lookup, that installation minted');

// 6. Another app id in .env: the kept token is never used for it.
$env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => '99999', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem', 'GITHUB_SITE_APP_INSTALLATION_ID' => '888']); $newRequest(); $calls = [];
$save();
ok($mints() === 1, 'the app id changed: a new token, the old one not used');

// 7. GitHub refuses the mint: the PAT, as before; asked again only after five minutes.
$reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => '12345', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem']); $mintCode = 403; $calls = [];
$r = $save();
ok($r['ok'] === true && $bearers('PUT') === ['pat-not-real'] && DocsRepo::$tokenFrom === 'pat', 'the mint refused: the write falls back to GITHUB_DOCS_TOKEN');
ok(str_contains(DocsRepo::$appWhy, '403'), 'the mint refused: appWhy says what GitHub answered');
$newRequest(); $now += 60; $calls = []; $save();
ok($mints() === 0 && $bearers('PUT') === ['pat-not-real'], 'a minute later: not asked again (R38), the PAT');
$mintCode = 201; $now += 241; $newRequest(); $calls = []; $save();
ok($mints() === 1 && $bearers('PUT') === ['ghs_app_' . $minted], 'five minutes on: asked again, and the app is back');

// 8. The app not installed on the repository: the PAT, with the reason.
$reset(); $installCode = 404; $calls = [];
$r = $save();
ok($r['ok'] === true && $bearers('PUT') === ['pat-not-real'] && str_contains(DocsRepo::$appWhy, 'installed'), 'the app not installed: the PAT, and the reason names the installation');
$installCode = 200;

// 9. GitHub turns the app's token down mid-life (401): the kept token is dropped, and the next call mints a new one.
$reset(); $calls = []; $save(); $first = $minted;
$putCode = 401; $r = $save();
ok($r['ok'] === false && !is_file($cache) && str_contains((string) $r['error'], 'GitHub App'), 'a 401 on the app\'s token: the kept token is dropped, the error names the app');
$putCode = 201; $calls = []; $save();
ok($mints() === 1 && $minted === $first + 1, 'the next call mints a new token');

// 10. The app set, no PAT, and the app can't give a token: nothing is sent with a key, and the error says why.
$reset(); $env(['GITHUB_SITE_APP_ID' => '12345', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem']); $mintCode = 403; $calls = [];
$r = $save();
ok(DocsRepo::canSave() === true && $r['ok'] === false && str_contains((string) $r['error'], 'no GITHUB_DOCS_TOKEN to fall back on'), 'the app failing and no PAT: the save says the app gave no token and there is no PAT');
$mintCode = 201;

// 11. A bad app id: never sent to GitHub.
$reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => 'not-a-number', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem']); $calls = [];
$save();
ok($mints() === 0 && !array_filter($calls, fn ($c) => str_ends_with($c[1], '/installation')) && $bearers('PUT') === ['pat-not-real'], 'an app id that isn\'t a number: nothing asked, the PAT');

// 12. The real signer: the key file's private key signs, and the signature verifies with its public key. An unreadable file: the PAT.
DocsRepo::$signer = null;
$reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => '12345', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem']); $calls = [];
$save();
ok($mints() === 0 && $bearers('PUT') === ['pat-not-real'] && str_contains(DocsRepo::$appWhy, 'no readable key file'), 'the key file missing: nothing asked, the PAT, the reason');
if (function_exists('openssl_pkey_new')) {
    $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($k, $pem); $pub = openssl_pkey_get_details($k)['key'];
    $f = tempnam(sys_get_temp_dir(), 'tvkey'); file_put_contents($f, $pem);
    $reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => '12345', 'GITHUB_SITE_APP_KEY_FILE' => $f]); $calls = [];
    $save();
    $jwt = (array_values(array_filter($calls, fn ($c) => $c[0] === 'POST'))[0][3] ?? ''); $p = explode('.', $jwt);
    ok(count($p) === 3 && openssl_verify($p[0] . '.' . $p[1], b64d($p[2]), $pub, OPENSSL_ALGO_SHA256) === 1, 'the real key signs the JWT, and it verifies with the public key');
    ok(DocsRepo::$tokenFrom === 'app' && $bearers('PUT') === ['ghs_app_' . $minted], 'the real key: the write carries the app\'s token');
    file_put_contents($f, "not a key\n"); $reset(); $calls = [];
    $save();
    ok($mints() === 0 && $bearers('PUT') === ['pat-not-real'] && str_contains(DocsRepo::$appWhy, 'isn\'t a private key'), 'a key file that isn\'t a key: the PAT, the reason');
    @unlink($f);
} else ok(false, 'openssl is needed for the real-key case');

// 13. sm-token-cache-0600 (move 3496): the kept token is created 0600 from the start, never written wide and chmod'ed after: with a
// umask of 0 (a plain write would make it 0666), the temporary file is 0600 before it is renamed into place, the old file stays whole
// until the rename, nothing temporary is left behind, and the umask is put back.
DocsRepo::$signer = function (string $in) { return 'fake-signature'; };
$reset(); $env(['GITHUB_DOCS_TOKEN' => 'pat-not-real', 'GITHUB_SITE_APP_ID' => '12345', 'GITHUB_SITE_APP_KEY_FILE' => '/nowhere/key.pem']); $calls = [];
$seen = [];
DocsRepo::$onKeep = function (string $tmp) use (&$seen, $cache) {
    clearstatcache();
    $seen[] = ['mode' => fileperms($tmp) & 0777, 'dir' => realpath(dirname($tmp)) === realpath(dirname($cache)), 'old' => is_file($cache) ? (string) @file_get_contents($cache) : null];
};
$oldMask = umask(0);
$save();
ok(umask() === 0, 'the cache write puts the umask back');
umask($oldMask);
clearstatcache();
ok(count($seen) === 1 && $seen[0]['mode'] === 0600 && $seen[0]['dir'] && $seen[0]['old'] === null, 'umask 0: the new file is 0600 before it is in place, beside the cache (one rename)');
ok((fileperms($cache) & 0777) === 0600 && (json_decode((string) file_get_contents($cache), true)['token'] ?? '') === 'ghs_app_' . $minted, 'umask 0: the kept token is 0600, whole');
$before = (string) file_get_contents($cache);
$now += 3600; $newRequest(); $seen = []; $save();
clearstatcache();
ok(count($seen) === 1 && $seen[0]['mode'] === 0600 && $seen[0]['old'] === $before, 'a new token over the old one: the old file stays whole until the rename, the new one 0600');
ok((fileperms($cache) & 0777) === 0600 && (string) file_get_contents($cache) !== $before, 'the new token replaced the old, 0600');
ok(glob(dirname($cache) . '/site-app-token.json.*.tmp') === [], 'no temporary file left behind');
DocsRepo::$onKeep = null;

$reset(); $env([]);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
