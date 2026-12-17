<?php
// tools/money-review-tests/ai-cap-pools-test.php <build app/lib dir> (#2144): no verify or PM step calls the site's AI pool (the $40 cap): they use the
// plan pool or the Batch API credit. AiClient::allow refuses the PM's features, and no PM/verify file calls AiClient::claudeAsk / claudeMessage under another feature.
declare(strict_types=1);
$lib = rtrim($argv[1] ?? '', '/') . '/lib'; $live = $lib;   // $lib: the build's AiClient; $live: the other files (the live mirror's app/lib)
$ok = 0; $n = 0; $t = function (string $w, bool $c) use (&$ok, &$n) { $n++; if ($c) $ok++; echo ($c ? 'ok   ' : 'FAIL ') . "$w\n"; };
$src = (string) file_get_contents("$lib/AiClient.php");
$t('AiClient::OTHER_POOLS names pm_draft and ticket_pm', (bool) preg_match("/OTHER_POOLS = \[[^\]]*'pm_draft'[^\]]*'ticket_pm'[^\]]*\]/", $src));
$t('allow() checks OTHER_POOLS before the cap and every feature check', ($p = strpos($src, 'in_array($f, self::OTHER_POOLS')) !== false && $p < strpos($src, 'self::overCap($pdo, true)'));
// PM and verify files: any site-pool call (claudeAsk, claudeMessage, post) must be under an OTHER_POOLS feature, i.e. refused first by allow()
$guard = ['BatchRun.php' => "allow(\$pdo, 'pm_draft')", 'TicketIntake.php' => 'allow($pdo, self::AI_FEATURE)', 'AdrCheck.php' => 'allow($pdo, TicketIntake::AI_FEATURE)'];
foreach ($guard as $f => $g) { $s = (string) @file_get_contents("$live/$f"); $t("$f asks allow() first (the PM's feature, refused by the pool rule)", $s !== '' && str_contains($s, $g)); }
foreach (['TaskCall.php', 'VerifyReads.php', 'VerifyRequests.php', 'DecidingPm.php', 'PmCommand.php', 'DraftCheck.php'] as $f) {
    $s = (string) @file_get_contents("$live/$f");
    $t("$f never calls the site's AI pool (claudeAsk / claudeMessage / AiClient::post)", $s === '' || !preg_match('/AiClient::(claudeAsk|claudeMessage|post|claudeRead)\(/', $s));
}
// runtime: allow() refuses them even with the cap far off (uses the real AiClient in a temp copy with stubs)
$dir = sys_get_temp_dir() . '/ai-cap-pools-' . getmypid(); @mkdir($dir);
copy("$lib/AiClient.php", "$dir/AiClient.php");
file_put_contents("$dir/Staging.php", '<?php final class Staging { public static function allow(string $w): bool { return true; } }');
file_put_contents("$dir/Database.php", '<?php final class Database { public static function t(string $t): string { return $t; } public static function connection(): PDO { throw new RuntimeException("none"); } }');
putenv('ANTHROPIC_API_KEY=test');
require "$dir/Database.php"; require "$dir/AiClient.php";
$pdo = new PDO('sqlite::memory:');
foreach (['pm_draft', 'ticket_pm'] as $f) { [$a, $why] = AiClient::allow($pdo, $f); $t("allow('$f') refuses: the plan pool or the Batch API credit", $a === false && str_contains($why, 'plan pool or the Batch API credit')); }
echo "$ok of $n\n"; exit($ok === $n ? 0 : 1);
