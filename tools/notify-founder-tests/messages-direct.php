<?php
// FounderMail reads the session manager's messages straight from releases/batch.json on main (2026-12-09), not only from
// gauges.json's copy. No database: allMessages() is pure, and DocsRepo::raw() is read through its test hook.
// Run: TV_TEST=1 php messages-direct.php <root>/app
declare(strict_types=1);
$src = rtrim((string) realpath($argv[1] ?? ''), '/'); if (!is_file($src . '/lib/FounderMail.php')) { fwrite(STDERR, "usage: php messages-direct.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $src . '/lib/DocsRepo.php'; require_once $src . '/lib/FounderMail.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got) : '') . "\n"; } };
$ids = fn (array $a) => array_map(fn ($m) => $m['id'] ?? null, $a);
$batch = json_encode(['messages' => [['id' => 'new-1', 'subject' => 'S1', 'body' => 'b'], ['id' => 'both', 'subject' => 'fresh', 'body' => 'b']]]);
$cfg = ['messages' => [['id' => 'both', 'subject' => 'old copy', 'body' => 'b'], ['id' => 'gauges-only', 'subject' => 'S3', 'body' => 'b']]];
$m = FounderMail::allMessages($cfg, $batch);
$t('main\'s message not yet in gauges.json is included', in_array('new-1', $ids($m), true), $ids($m));
$t('gauges.json\'s own messages are kept', in_array('gauges-only', $ids($m), true));
$t('an id in both is once, main\'s copy first', count(array_keys($ids($m), 'both', true)) === 1 && $m[1]['subject'] === 'fresh', $m);
$t('batch.json unreadable (null): gauges.json\'s alone, as before', $ids(FounderMail::allMessages($cfg, null)) === ['both', 'gauges-only']);
$t('batch.json not JSON, or with no messages: gauges.json\'s alone', $ids(FounderMail::allMessages($cfg, '<html>')) === ['both', 'gauges-only'] && $ids(FounderMail::allMessages($cfg, '{"lines":[]}')) === ['both', 'gauges-only']);
$t('entries with no id or not arrays are dropped', $ids(FounderMail::allMessages(['messages' => ['x', ['subject' => 'no id'], ['id' => 'ok']]], null)) === ['ok']);
$t('neither source: nothing', FounderMail::allMessages([], null) === []);
// the read of main's file goes through DocsRepo::raw (kept 10 minutes), the path being releases/batch.json
$seen = [];
DocsRepo::$fake = function ($method, $url) use (&$seen, $batch) { $seen[] = $url; return [200, $batch]; };
DocsRepo::forget('releases/batch.json');
$raw = DocsRepo::raw('releases/batch.json');
$t('DocsRepo::raw reads releases/batch.json from main', $raw === $batch && str_ends_with($seen[0] ?? '', '/degraffics/traversence/main/releases/batch.json'), $seen);
DocsRepo::forget('releases/batch.json');
$t('… and the real batch.json\'s messages all carry an id and subject (what messages() needs)', (function () {
    $d = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/releases/batch.json'), true); if (!is_array($d)) return false;
    foreach ((array) ($d['messages'] ?? []) as $m) if (!preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($m['id'] ?? '')) || trim((string) ($m['subject'] ?? '')) === '') return false;
    return true;
})());
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
