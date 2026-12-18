<?php
// #692 (R38): every Scheduler::JOBS key is internal or outside; each outside job names its service, limit and pacing; each event
// names a real job; the releases endpoint's verdict path isn't held by its once-a-minute look in git (static check of the source).
// Run: php r38_kinds_test.php <root>/app   (or <root>; <root> holds app/ and website/). The publish-within-a-minute call itself is run for real by
// tools/piece3-tests/tickverdict.php (#692's two tests there: an after pass decided in a ping under a minute after the last).
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4); if (!is_file($root . '/app/lib/Scheduler.php')) { fwrite(STDERR, "usage: php r38_kinds_test.php <root>\n"); exit(2); }
putenv('TV_TEST=1');
require_once $root . '/app/lib/Scheduler.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . json_encode($got) : '') . "\n"; } };
$jobs = array_keys(Scheduler::JOBS);
$t('every job has a kind of internal or outside', !array_filter($jobs, fn ($j) => !in_array(Scheduler::kind($j), ['internal', 'outside'], true)));
$t('every outside job is a real job', !array_diff(array_keys(Scheduler::OUTSIDE), $jobs), array_diff(array_keys(Scheduler::OUTSIDE), $jobs));
$t('every event is for a real, internal job', !array_diff(array_keys(Scheduler::EVENTS), $jobs) && !array_filter(array_keys(Scheduler::EVENTS), fn ($j) => Scheduler::kind($j) !== 'internal'));
$bad = array_filter(Scheduler::OUTSIDE, fn ($d) => count($d) !== 3 || count(array_filter($d, fn ($x) => trim((string) $x) === '')) > 0);
$t('every outside job names its service, its limit and its pacing', !$bad, array_keys($bad));
$t('kind(): batch_tick outside, control_tick internal', Scheduler::kind('batch_tick') === 'outside' && Scheduler::kind('control_tick') === 'internal');
$t('pacing(): outside gives 3 parts, internal gives its event', count(Scheduler::pacing('files_tick')) === 3 && str_contains(Scheduler::pacing('releases_tick')[0], 'releases-pull'));
$t('releases_tick is internal with a seconds-fast event', Scheduler::kind('releases_tick') === 'internal' && isset(Scheduler::EVENTS['releases_tick']));
$src = (string) @file_get_contents($root . '/website/api/releases-pull.php');
$t('releases-pull: the minute gate skips only the look in git; advance and the watch run on every ping', $src !== '' && str_contains($src, 'if (empty($tooSoon)) $lines = Releases::asPing') && !preg_match("/< 60\) Response::error/", $src) && strpos($src, 'BeforeAfter::advance($pdo)') < strpos($src, "'too_soon'"));
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
