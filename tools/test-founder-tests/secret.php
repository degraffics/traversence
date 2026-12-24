<?php
// The site writes CHECK_ACCOUNTS to GitHub itself (#2263 move 20671): GitHub's Actions secrets API, the block sealed to the
// repository's public key (libsodium's sealed box, as GitHub's docs seal it) with the site's GitHub token setting (GITHUB_DOCS_TOKEN).
// GitHub stood in (GitHubSecrets::$fake): the PUT carries only the sealed value and the key's id, and opens with the key's secret
// half to the very block; 201 and 204 are written; every refusal names exactly what's missing with its full URL (R21), and then the
// one-time block is the fallback (TestAccounts::toGitHub and the Test accounts page). No network, no database.
// Run: php secret.php <the release's app/>
declare(strict_types=1);
$app = rtrim($argv[1] ?? (getenv('TV_APP') ?: ''), '/');
if (!is_file($app . '/lib/GitHubSecrets.php')) { echo "FAIL  app/lib/GitHubSecrets.php is in the release\n"; exit(1); }
putenv('TV_TEST=1'); putenv('GITHUB_DOCS_TOKEN=github_pat_test_stand_in');
require_once $app . '/lib/Database.php'; require_once $app . '/lib/GitHubSecrets.php'; require_once $app . '/lib/TestAccounts.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "PASS  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_SLASHES) : '') . "\n"; } };

$kp = sodium_crypto_box_keypair(); $pub = base64_encode(sodium_crypto_box_publickey($kp));
$calls = []; $putCode = 201;
GitHubSecrets::$fake = function (string $m, string $url, ?array $json) use (&$calls, &$putCode, $pub) {
    $calls[] = [$m, $url, $json];
    if ($m === 'GET' && str_ends_with($url, '/actions/secrets/public-key')) return [200, json_encode(['key_id' => 'k-123', 'key' => $pub])];
    if ($m === 'PUT') return [$putCode, ''];
    return [500, ''];
};
$block = json_encode(['made_at' => '2026-12-24T14:00:00+00:00', 'staff' => ['founder' => ['staff_id' => 'TRV-0099', 'password' => 'pw-T9', 'totp' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567']]], JSON_PRETTY_PRINT);

[$ok, $why] = TestAccounts::toGitHub($block);
$t('made: TestAccounts::toGitHub writes CHECK_ACCOUNTS (201 → made)', $ok === true && $why === 'made', [$ok, $why]);
$t('it reads degraffics/traversence\'s public key first', ($calls[0][0] ?? '') === 'GET' && $calls[0][1] === 'https://api.github.com/repos/degraffics/traversence/actions/secrets/public-key', $calls[0] ?? null);
$put = $calls[1] ?? ['', '', []];
$t('then PUTs the secret CHECK_ACCOUNTS with the key\'s id', $put[0] === 'PUT' && $put[1] === 'https://api.github.com/repos/degraffics/traversence/actions/secrets/CHECK_ACCOUNTS' && ($put[2]['key_id'] ?? '') === 'k-123', [$put[0], $put[1], array_keys($put[2] ?? [])]);
$t('the PUT carries only the sealed value and the key id (no sign-in in the clear)', array_keys($put[2]) === ['encrypted_value', 'key_id'] && !str_contains(json_encode($put[2]), 'pw-T9') && !str_contains(json_encode($put[2]), 'TRV-0099'));
$opened = sodium_crypto_box_seal_open((string) base64_decode((string) $put[2]['encrypted_value']), $kp);
$t('sealed: it opens with the repository key\'s secret half to the very block', $opened === $block);
$other = sodium_crypto_box_keypair();
$t('sealed: no other key opens it', sodium_crypto_box_seal_open((string) base64_decode((string) $put[2]['encrypted_value']), $other) === false);

$calls = []; $putCode = 204;
$t('updated: 204 is written too', GitHubSecrets::put('CHECK_ACCOUNTS', $block) === [true, 'updated']);

// refusals: exactly what's missing, with its full URL, and the fallback
$putCode = 403;
[$ok, $why] = TestAccounts::toGitHub($block);
$t('refused (403): not written, and it says the token needs "Secrets: Read and write" with its page', $ok === false && str_contains($why, 'GITHUB_DOCS_TOKEN') && str_contains($why, '"Secrets: Read and write"') && str_contains($why, 'https://github.com/settings/personal-access-tokens'), $why);
GitHubSecrets::$fake = fn ($m, $u, $j) => $m === 'GET' ? [404, json_encode(['message' => 'Not Found'])] : [500, ''];
[$ok, $why] = GitHubSecrets::put('CHECK_ACCOUNTS', $block);
$t('refused (404 on the public key: the token can\'t see the repo\'s secrets): says so, with the page', $ok === false && str_contains($why, '404') && str_contains($why, 'https://github.com/settings/personal-access-tokens'), $why);
GitHubSecrets::$fake = fn ($m, $u, $j) => [401, json_encode(['message' => 'Bad credentials'])];
[$ok, $why] = GitHubSecrets::put('CHECK_ACCOUNTS', $block);
$t('refused (401): the token expired or was revoked, make a new one (with both permissions and the page)', $ok === false && str_contains($why, '401') && str_contains($why, 'Contents: Read and write') && str_contains($why, 'Secrets: Read and write'), $why);
GitHubSecrets::$fake = fn ($m, $u, $j) => [0, 'Could not resolve host'];
[$ok, $why] = GitHubSecrets::put('CHECK_ACCOUNTS', $block);
$t('GitHub away: not written, and says GitHub didn\'t answer', $ok === false && str_contains($why, 'didn\'t answer'), $why);
GitHubSecrets::$fake = fn ($m, $u, $j) => $m === 'GET' ? [200, json_encode(['key_id' => 'k', 'key' => base64_encode('short')])] : [201, ''];
[$ok, $why] = GitHubSecrets::put('CHECK_ACCOUNTS', $block);
$t('a public key that isn\'t a key: nothing is sent', $ok === false && str_contains($why, 'didn\'t read as a key'), $why);
putenv('GITHUB_DOCS_TOKEN=');
[$ok, $why] = TestAccounts::toGitHub($block);
$t('no token set: names GITHUB_DOCS_TOKEN, both permissions and the page to make one', $ok === false && str_contains($why, 'GITHUB_DOCS_TOKEN isn\'t in .env') && str_contains($why, 'https://github.com/settings/personal-access-tokens'), $why);
$t('a bad secret name is refused before GitHub', GitHubSecrets::put('check accounts', 'x')[0] === false);

// the callers: the block only as the fallback
$sec = file_get_contents($app . '/admin/sections.php');
$t('Test accounts page: the one-time block only when GitHub refused, with why', str_contains($sec, "\$block = \$wrote ? '' : \$r['block'];") && str_contains($sec, 'GitHub didn\\\'t take it:'));
$t('Test accounts page: says where it went, with the secrets page\'s full URL', str_contains($sec, 'GitHubSecrets::SECRETS_PAGE') && GitHubSecrets::SECRETS_PAGE === 'https://github.com/degraffics/traversence/settings/secrets/actions');
$api = is_file(dirname($app) . '/website/admin/api.php') ? file_get_contents(dirname($app) . '/website/admin/api.php') : '';
$t('Staging set-up: the block only when GitHub refused', $api === '' || str_contains($api, "if (!empty(\$sec[0])) \$block = '';"));
$ta = file_get_contents($app . '/lib/TestAccounts.php');
$t('makeAll writes the block to GitHub whenever the accounts are made or reset', str_contains($ta, "'secret' => self::toGitHub(\$json)"));
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
