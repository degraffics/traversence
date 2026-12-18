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
$t('a page that gave no answer (a timeout) with the others answering: null, never a failure (#2300, 0184 §3)', $r[1] === null && str_contains($r[2], '1 of 2 pages gave no answer') && str_contains($r[2], 'not counted as a failure'));
$r = RelStub::smokeItem($ans(['/', 0], ['/y', 500]), 'traversence.com');
$t('a timeout beside a real server error: still false, naming the error', $r[1] === false && str_contains($r[2], '/y (500)'));
$r = RelStub::smokeItem($ans(['/p.php', 200, '<b>Fatal error</b>: x']), 'traversence.com');
$t('a fatal in the body: false', $r[1] === false);
$t('checks() uses it and fetch() keeps the Location header', substr_count($src, 'self::smokeItem(') === 2 && str_contains($src, 'CURLOPT_HEADERFUNCTION') && !str_contains($src, "[\$code, \$body] = self::fetch("));

$pdo0 = new PDO('sqlite::memory:');
// #2300: a paused live release is re-checked by the tick: a pass lifts the pause, a failure stays paused, capped at RECHECKS
preg_match('/    public static function recheckPaused\(PDO \$pdo, array \$r\): string\n    \{.*?\n    \}\n/s', $src, $m2) or exit("FAIL: recheckPaused() not found\n");
eval('class RelRe { public const RECHECKS = 12; public static array $next = []; public static array $notes = []; public static int $saved = 0; public static int $calls = 0;
  private static function lastWord(array $r): string { return (string) end($r["log"])["msg"]; }
  public static function checks($pdo, array $r, string $w): array { self::$calls++; return self::$next; }
  private static function note(array &$r, string $m, int $by): void { self::$notes[] = $m; }
  private static function save($pdo, array &$r): void { self::$saved++; } private static function record($pdo, array &$r): void {}
' . $m2[0] . ' }');
$rel = fn (array $x = []) => $x + ['id' => 784, 'state' => 'live', 'paused' => 1, 'checks_ok' => false, 'checks' => ['rechecks' => 0], 'log' => [['msg' => 'A check on live failed: Pages answer: Server errors: 1 gave no answer. Paused: Turn off or Roll back is your call.']]];
RelRe::$next = ['ok' => true, 'items' => [], 'first_fail' => '']; $o = RelRe::recheckPaused($pdo0, $rel());
$t('a passing re-check clears the pause and says so', str_contains($o, 'cleared') && RelRe::$saved === 1 && str_contains(RelRe::$notes[0], 'lifted by itself'));
RelRe::$next = ['ok' => false, 'items' => [], 'first_fail' => 'Pages answer: Server errors: /x (500)']; RelRe::$calls = 0; RelRe::$notes = [];
$o = RelRe::recheckPaused($pdo0, $rel());
$t('a real failure stays paused, no note each time', str_contains($o, 'still failing') && RelRe::$notes === []);
RelRe::$calls = 0; RelRe::recheckPaused($pdo0, $rel(['checks' => ['rechecks' => 12]])); $t('after RECHECKS re-checks it stops asking', RelRe::$calls === 0);
RelRe::recheckPaused($pdo0, $rel(['state' => 'vetted'])); $t('a vetted (migrations) pause is never re-checked here', RelRe::$calls === 0);
RelRe::recheckPaused($pdo0, $rel(['log' => [['msg' => 'Not published: its migrations stopped']]])); $t('a pause that is not a live check is left alone', RelRe::$calls === 0);
exit($bad ? 1 : 0);
