<?php
// The Team and Control pages say ruling 1 (decisions/0179, 2026-11-28), never "waits for the batch" for every release; words only
// (from the batch's draft, research/ai-results/w4-agents-and-queue/team-page-words.md, verified by the release line).
// Run: php tools/team-tests/ruling1-words.php <dir holding team-console.php and control-console.php>  (exit 0 = pass)
declare(strict_types=1);

$root = rtrim($argv[1] ?? (dirname(__DIR__, 2) . '/handoffs/team-page-words/build/app/admin'), '/') . '/';
$team = (string) file_get_contents($root . 'team-console.php');
$ctrl = (string) file_get_contents($root . 'control-console.php');
$fail = 0;
$check = function (bool $ok, string $what) use (&$fail): void { echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n"; if (!$ok) $fail++; };

foreach (['team-console.php' => $team, 'control-console.php' => $ctrl] as $f => $src) {
    $check($src !== '', $f . ' read');
    $check(@token_get_all($src) !== [], $f . ' tokenises');
    $check(!str_contains($src, 'Brief A'), $f . ' has no "Brief A" sentence');
}
// gone
$check(!str_contains($team, 'until then, in the batch the Founder approves'), 'Tier 1 no longer waits for the batch');
$check(!str_contains($team, 'until then, in the batch.'), 'Tier 2 no longer waits for the batch');
$check(!str_contains($team, 'With rule 2 on, it'), 'no "With rule 2 on" gate on Tier 1/2');
$check(!str_contains($ctrl, "' waiting for your OK'"), 'batch head no longer says every release waits for an OK');
$check(!str_contains($ctrl, 'Only the Founder approves the batch (decisions/0179 rule 1)'), 'old Approve-the-batch title gone');
// present
$check(str_contains($team, 'It goes live once its checks pass'), 'Tier 1 goes live on passing checks');
$check(str_contains($team, 'It too goes live once those checks pass (Jason, 2026-11-28)'), 'Tier 2 goes live on passing checks');
$check(substr_count($team, 'data_reason') === 2, 'Tier 1 and Tier 2 name the data_reason exception');
$check(str_contains($team, 'approving the daily batch (only data changes that take content off the site wait for it)'), 'Always-the-Founder\'s line scoped');
$check(str_contains($ctrl, "' in it not live yet'"), 'batch head states fact only');
$check(str_contains($ctrl, 'A release goes live once its checks pass; only a data change that takes content off the site (a data_reason migration) or a high-risk Tier 4 review waits for you.'), 'batch note states ruling 1');
// words only: no new PHP functions, no logic tokens changed in the edited function's signature
$check(substr_count($ctrl, 'function tv_cb_wq_batch(PDO $pdo, array $active): string') === 1, 'tv_cb_wq_batch signature unchanged');
$check(substr_count($team, 'function ') === 1, 'team-console.php still one function');

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
