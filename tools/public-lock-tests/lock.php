<?php
// tools/public-lock-tests/lock.php: the public view lock (Work-queue #749; decisions/0181 §4 and its note of 2026-12-16;
// app/lib/PublicLock.php). On a throwaway site copy (app/ and website/ from the live mirror with the build laid over it):
// no state file reads as locked; Release turns it off, writes robots.txt and is read back; the submission waits as a
// guided step with no keys; "I've submitted it" and its Undo; Put the lock back restores it all; a held page keeps noindex
// either way; the FAQ's {lock}/{open} lines follow the state; the console's buttons are greyed for anyone but the Founder.
//   php lock.php <site copy: a folder with app/ and website/>
declare(strict_types=1);
$b = rtrim($argv[1] ?? '', '/');
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . $w . ($p || $got === null ? '' : ' — ' . json_encode($got)) . "\n"; };
@unlink("$b/app/storage/public-lock.json");
@mkdir("$b/app/storage", 0750, true);
putenv('STAGING=0'); putenv('SEARCH_CONSOLE_SA_JSON'); putenv('BING_WEBMASTER_API_KEY'); putenv('SEARCH_CONSOLE_PROPERTY');
$run = function (string $code) use ($b): string {   // a fresh PHP process, as each request is (TV_SEARCH_LOCK is a constant)
    $f = tempnam(sys_get_temp_dir(), 'pl'); file_put_contents($f, "<?php\n\$b = " . var_export($b, true) . ";\n" . $code);
    $out = (string) shell_exec('php ' . escapeshellarg($f) . ' 2>&1'); unlink($f); return trim($out);
};
$lockNow = fn () => $run('require "$b/app/ui/search-lock.php"; echo TV_SEARCH_LOCK ? "locked" : "open";');
$meta = fn () => $run('require "$b/app/ui/search-lock.php"; echo tv_robots_meta() ?: "none";');

$t('no state file: locked', $lockNow() === 'locked', $lockNow());
$t('locked: every page noindex', $meta() === '<meta name="robots" content="noindex">');
file_put_contents("$b/app/storage/public-lock.json", '{not json');
$t('an unreadable state file: locked', $lockNow() === 'locked');
@unlink("$b/app/storage/public-lock.json");

require "$b/app/lib/PublicLock.php";
$t('robots.txt locked: says not open', str_contains(PublicLock::robots(true), 'Not open to search engines yet') && str_contains(PublicLock::robots(true), 'Disallow: /admin/'));
$t('robots.txt open: says open, same rules', str_contains(PublicLock::robots(false), 'Open to search engines') && str_contains(PublicLock::robots(false), 'Disallow: /admin/') && str_contains(PublicLock::robots(false), 'Sitemap: https://traversence.com/sitemap.php'));
$t('the website copy\'s robots.txt is the locked text', (string) @file_get_contents("$b/website/robots.txt") === PublicLock::robots(true));
$t('the property defaults to the domain property', PublicLock::property() === 'sc-domain:traversence.com');
$t('Google\'s step links to its sitemaps page for the property', str_starts_with(PublicLock::link('google'), 'https://search.google.com/search-console/sitemaps?resource_id=sc-domain%3Atraversence.com'));
$t('Bing\'s step links to its sitemaps page', PublicLock::link('bing') === 'https://www.bing.com/webmasters/sitemaps?siteUrl=https%3A%2F%2Ftraversence.com%2F');

// launch gate 6 part 1 (#747) first: while page-shell prints noindex on every page, Release waits
$shellF = "$b/app/ui/page-shell.php"; $shell = (string) file_get_contents($shellF);
file_put_contents($shellF, "<?php\n?>\n  <meta name=\"robots\" content=\"noindex\">\n");
$t('before #747: not ready, and why', PublicLock::ready()[0] === false && str_contains(PublicLock::ready()[1], '#747'));
$t('before #747: Release refused, still locked', (function () { try { PublicLock::release(7, 'Jason'); return false; } catch (RuntimeException) { return PublicLock::locked(); } })());
file_put_contents($shellF, "<?php\n?>\n  <?= tv_robots_meta() ?>\n");   // as #747 leaves it: the lock decides
$t('after #747: ready', PublicLock::ready()[0] === true);

// release
$r = PublicLock::release(7, 'Jason');
$t('release: reads released', PublicLock::locked() === false);
$t('release: a fresh request is open', $lockNow() === 'open', $lockNow());
$t('released: an ordinary page has no robots meta', $meta() === 'none');
$t('release: robots.txt says open', (string) file_get_contents("$b/website/robots.txt") === PublicLock::robots(false));
$t('release with no keys: both engines wait as a guided step', array_key_exists('ok', $r['google'] ?? []) && $r['google']['ok'] === null && $r['bing']['ok'] === null && $r['bing']['how'] === 'hand', $r);
$t('release twice: refused, nothing changed', (function () { try { PublicLock::release(7, 'Jason'); return false; } catch (RuntimeException) { return PublicLock::locked() === false; } })());
PublicLock::markDone('google', true, 'Jason');
$t('I\'ve submitted it: Google marked submitted by hand', PublicLock::state()['submit']['google']['ok'] === true && PublicLock::state()['submit']['google']['how'] === 'hand');
PublicLock::markDone('google', false, 'Jason');
$t('its Undo: back to a step', PublicLock::state()['submit']['google']['ok'] === null);
$t('a made-up engine is refused', (function () { try { PublicLock::markDone('yahoo', true, 'J'); return false; } catch (InvalidArgumentException) { return true; } })());
$stg = $run('putenv("STAGING=1"); putenv("BING_WEBMASTER_API_KEY=k"); require "$b/app/lib/PublicLock.php"; echo json_encode(PublicLock::submit());');   // a fresh request: Staging::here() is read once a request
$s = json_decode($stg, true) ?: [];
$t('on staging nothing is sent, even with a key: held', ($s['bing']['ok'] ?? null) === false && str_contains((string) ($s['bing']['note'] ?? ''), 'staging'), $stg);

// the FAQ follows the state
$faq = fn () => $run('$_SERVER["REQUEST_URI"] = "/faq.php"; ob_start(); require "$b/app/ui/search-lock.php"; $md = file_get_contents("$b/app/ui/faq.md"); $i = strpos($md, "### Can search engines find Traversence?"); $blk = substr($md, $i, strpos($md, "\n### ", $i + 5) - $i); $keep = []; foreach (explode("\n", $blk) as $l) { if (preg_match("/^\\{(lock|open)\\} /", $l, $m)) { if (($m[1] === "lock") !== TV_SEARCH_LOCK) continue; $l = substr($l, strlen($m[0])); } $keep[] = $l; } echo implode("\n", $keep);');
$t('released: the FAQ says Yes', str_contains($faq(), "\nYes. The public pages") && !str_contains($faq(), 'Not yet.'), $faq());
$t('faq.php drops the other state\'s line', str_contains((string) file_get_contents("$b/website/faq.php"), "if (preg_match('/^\\{(lock|open)\\} /', \$line, \$lm))"));

// the Undo
PublicLock::restore(7, 'Jason');
$t('Put the lock back: reads locked', PublicLock::locked() === true);
$t('Put the lock back: a fresh request is locked', $lockNow() === 'locked');
$t('Put the lock back: robots.txt says not open', (string) file_get_contents("$b/website/robots.txt") === PublicLock::robots(true));
$t('locked again: the FAQ says Not yet', str_contains($faq(), 'Not yet.') && !str_contains($faq(), "\nYes."));
$h = PublicLock::state()['history'];
$t('history: release then put back, with who', count($h) === 2 && $h[0]['do'] === 'restore' && $h[1]['do'] === 'release' && $h[0]['by'] === 'Jason', $h);
$t('locked: the submission isn\'t offered', (function () { try { PublicLock::markDone('bing', true, 'J'); return false; } catch (RuntimeException) { return true; } })());

file_put_contents($shellF, $shell);
$t('tv_robots_meta keeps its signature for #747', str_contains((string) file_get_contents("$b/app/ui/search-lock.php"), 'function tv_robots_meta(): string'));

// the services: their own free entries, generated, with the way to the release action
require_once "$b/app/lib/Database.php"; require "$b/app/lib/OutsideServices.php";
foreach (['searchconsole' => 'Google Search Console', 'bingwebmaster' => 'Bing Webmaster Tools'] as $k => $n) {
    $t($n . ': its own entry, free', str_starts_with((string) (OutsideServices::COMPANIES[$k][0] ?? ''), $n) && (OutsideServices::COMPANIES[$k][2] ?? '') === 'Free ($0).');
    $t($n . ': In our admin links to the release', (OutsideServices::ADMIN[$k][0][1] ?? '') === '/admin/config/branding');
    $t($n . ': a sign-in page and a kind', isset(OutsideServices::LOGIN[$k]) && (OutsideServices::KINDS[$k] ?? []) === ['search']);
}
$t('Search Console\'s API host is its own', (OutsideServices::HOSTS['searchconsole'][0] ?? '') === 'searchconsole.googleapis.com' && str_contains((string) file_get_contents("$b/app/lib/PublicLock.php"), 'https://searchconsole.googleapis.com/webmasters/v3/sites/'));
$t('without a database the account is unknown, not guessed', PublicLock::account(null) === ['', '']);

// the console: greyed for anyone but the Founder
$c = (string) file_get_contents("$b/app/admin/public-lock-console.php");
$t('console: the Founder check beside Access::can', str_contains($c, 'Access::can(PublicLock::ACTION') && str_contains($c, '!Access::isFounder()'));
$t('console: every button greyed with the reason', str_contains($c, "\$off = \$can ? '' : ' disabled title=\"' . \$e(\$why) . '\"'") && str_contains($c, "\$relOff = !\$can ? \$off : (\$ready ? '' : ' disabled title=\"' . \$e(\$notReady) . '\"')"));
$t('console: shows the account and offers a different one', str_contains($c, 'PublicLock::account($pdo)') && str_contains($c, 'A different account?'));
$t('console: release and its Undo confirm first', str_contains($c, "'Release the public lock'") && str_contains($c, "'Put the lock back'") && substr_count($c, "'Release the public lock? ") === 1);
$t('manifests: Branding & SEO draws it', str_contains((string) file_get_contents("$b/app/admin/manifests.php"), "'branding' => \$W('Branding & SEO', 'sparkle', [['html', 'tv_admin_mod_publiclock']])"));
@unlink("$b/app/storage/public-lock.json");
echo "\n$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
