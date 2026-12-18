<?php
// The live smoke check never counts a redirect to sign-in as "pages answer" (ticket #2271, 2026-12-18; the blank Support page of releases
// #789-#791 passed because /admin/backoffice/support answered 302 to sign-in): Releases::smokeItem() judges each page's answer.
// Run: php smoke-signin-2271.php <app dir or Releases.php>   (the method is lifted and run on its own)
$f = $argv[1] ?? ''; if (is_dir($f)) $f .= '/lib/Releases.php';
$src = file_get_contents($f) or exit("FAIL: can't read $f\n");
preg_match('/    public static function smokeItem\(array \$answers, string \$host(?:, string \$read = \'\')?\): array\n    \{.*?\n    \}\n/s', $src, $m) or exit("FAIL: smokeItem() not found\n");
eval('class RelStub { ' . $m[0] . ' }');
$bad = 0; $t = function (string $what, bool $ok) use (&$bad) { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $bad++; };
$ans = fn (array ...$a) => array_map(fn ($x) => $x + [2 => '', 3 => ''], $a);
$login = 'https://traversence.com/admin/login.php?next=%2Fadmin%2Fbackoffice%2Fsupport';

$r = RelStub::smokeItem($ans(['/', 200], ['/faq.php', 200]), 'traversence.com');
$t('every page answered: a pass', $r[1] === true && $r[0] === 'Pages answer' && str_contains($r[2], '2 pages answered'));
$r = RelStub::smokeItem($ans(['/admin/backoffice/support', 302, '', $login]), 'traversence.com');
$t('a redirect to sign-in is "couldn\'t check" (null), never a pass', $r[1] === null && str_contains($r[2], 'sign-in') && str_contains($r[2], '/admin/backoffice/support (302)'));
$r = RelStub::smokeItem($ans(['/', 200], ['/admin/backoffice/support', 302, '', '/admin/login.php']), 'traversence.com');
$t('one gated page among answered ones is still null, and says how many answered', $r[1] === null && str_contains($r[2], '1 other page answered'));
$r = RelStub::smokeItem($ans(['/admin/x', 302, '', $login], ['/y', 500]), 'traversence.com');
$t('a server error outranks a sign-in redirect: false', $r[1] === false && str_contains($r[2], '/y (500)'));
$r = RelStub::smokeItem($ans(['/a', 301, '', '/faq.php']), 'traversence.com');
$t('a redirect elsewhere (not a sign-in) still answered', $r[1] === true);
$r = RelStub::smokeItem($ans(['/admin/z', 401], ['/admin/w', 403]), 'traversence.com');
$t('401/403 on admin pages: couldn\'t check', $r[1] === null && str_contains($r[2], '2 pages'));
$r = RelStub::smokeItem($ans(['/q', 403]), 'traversence.com');
$t('403 on a public page is an answer', $r[1] === true);
$r = RelStub::smokeItem($ans(['/', 0], ['/faq.php', 0]), 'traversence.com');
$t('nothing reached: null', $r[1] === null && str_contains($r[2], 'couldn\'t reach'));
$r = RelStub::smokeItem($ans(['/', 200], ['/faq.php', 0]), 'traversence.com');
$t('some pages gave no answer: false', $r[1] === false && str_contains($r[2], '1 gave no answer'));
$r = RelStub::smokeItem($ans(['/p.php', 200, '<b>Fatal error</b>: x']), 'traversence.com');
$t('a fatal in the body: false', $r[1] === false);
$t('checks() uses it and fetch() keeps the Location header', substr_count($src, 'self::smokeItem(') === 2 && str_contains($src, 'CURLOPT_HEADERFUNCTION') && !str_contains($src, "[\$code, \$body] = self::fetch("));
exit($bad ? 1 : 0);
