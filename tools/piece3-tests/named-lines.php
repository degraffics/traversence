<?php
// The drops a release named (queue move 185; the CEO's Tier 3 review, 2026-12-03): BeforeAfter::namedLines turns the
// verdict's "named" list (beforeafter.mjs's compare, release.json's also_changes {page, why, fewer, at_least}) into the
// sentences kept on the release's card and in the daily summary's record. Only well-formed entries above their floor are
// said; one line per page and kind; at most five; the release's reason cleaned of markup and control characters.
// Run: php tools/piece3-tests/named-lines.php <app>   (<app>: a copy of app/ holding lib/BeforeAfter.php)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/BeforeAfter.php')) { fwrite(STDERR, "usage: php named-lines.php <app>\n"); exit(2); }
require_once $app . '/lib/BeforeAfter.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$one = ['who' => 'executive', 'page' => '/admin/config/control', 'size' => 'desktop', 'kind' => 'rows', 'before' => 241, 'after' => 216, 'at_least' => 200, 'why' => 'Needs Founder: empty-brief tickets move to the closed Backlog (#201)'];
$l = BeforeAfter::namedLines([$one]);
$t('a named drop above its floor: one sentence', count($l) === 1 && $l[0] === 'Before-and-after check: fewer rows on /admin/config/control (241 before, 216 after; at least 200), named by the release: Needs Founder: empty-brief tickets move to the closed Backlog (#201).', $l);
$t('the same page and kind at another width or account: said once', count(BeforeAfter::namedLines([$one, ['size' => 'phone'] + $one, ['who' => 'ops-staff'] + $one])) === 1);
$t('another kind on the same page: its own line', count(BeforeAfter::namedLines([$one, ['kind' => 'cards'] + $one])) === 2);
foreach ([['kind' => 'totals'], ['page' => 'https://traversence.com/admin/config/control'], ['page' => '/a"onclick'], ['at_least' => 0], ['after' => 150], ['after' => 0], ['after' => 241], ['why' => " \t "]] as $bad)
    $t('not said: ' . json_encode($bad), BeforeAfter::namedLines([$bad + $one]) === [], BeforeAfter::namedLines([$bad + $one]));
$t('not a list entry: skipped', BeforeAfter::namedLines(['x', null, 3]) === []);
$l = BeforeAfter::namedLines([['why' => "<b>moved</b>\nto Backlog"] + $one]);
$t('its reason without markup or line breaks', strpos($l[0], '<') === false && strpos($l[0], "\n") === false && str_contains($l[0], 'moved'), $l);
$t('a long reason kept to 200 characters', mb_strlen(BeforeAfter::namedLines([['why' => str_repeat('a', 500)] + $one])[0]) < 330);
$many = []; for ($i = 0; $i < 9; $i++) $many[] = ['page' => '/admin/p' . $i] + $one;
$t('at most five lines', count(BeforeAfter::namedLines($many)) === 5);
echo "\n$pass of " . ($pass + $fail) . " checks pass\n"; exit($fail ? 1 : 0);
