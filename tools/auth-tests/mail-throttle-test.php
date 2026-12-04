<?php
// Tickets #228/#229: reset and resend links are capped per account (3 an hour), same answer when capped. Static. Run: php tools/auth-tests/mail-throttle-test.php [mirror root]
$root = $argv[1] ?? __DIR__ . '/../..';
$auth = @file_get_contents("$root/sync-app/lib/Auth.php"); $res = @file_get_contents("$root/sync-storage/api/auth/resend-confirmation.php");
if ($auth === false || $res === false) { fwrite(STDERR, "cannot read files\n"); exit(2); }
$f = 0; function check(bool $ok, string $w): void { global $f; echo ($ok ? 'PASS ' : 'FAIL ') . $w . "\n"; if (!$ok) $f++; }
check(str_contains($auth, 'function recentConfirmations(int $userId, string $actionType, int $seconds): int'), 'Auth::recentConfirmations exists');
check(preg_match("/FROM email_confirmations WHERE user_id = :u AND action_type = :a AND created_at > DATE_SUB\(NOW\(\), INTERVAL :s SECOND\)/", $auth) === 1, 'it counts this account\'s rows of this kind in the window');
$i = strpos($auth, 'function requestPasswordReset'); $b = $i === false ? '' : substr($auth, $i, 1400);
check(preg_match("/recentConfirmations\(\(int\) \\\$user\['id'\], 'password_reset', 3600\) >= 3\) \{\s*return null;/", $b) === 1, 'reset: 3 an hour, then null (same answer as unknown address)');
check(strpos($b, 'recentConfirmations') < strpos($b, 'issueEmailConfirmation'), 'reset: the cap is checked before a link is issued');
check(str_contains($res, "Auth::recentConfirmations((int) \$u['id'], 'registration', 3600) < 3"), 'resend: 3 an hour per account before sending');
check(str_contains($res, "Response::success(['message' => \$said])") && str_contains($res, "'too_many'"), 'resend: same answer, session limit kept (R3)');
foreach (["$root/sync-app/lib/Auth.php", "$root/sync-storage/api/auth/resend-confirmation.php"] as $p) { exec('php -l ' . escapeshellarg($p) . ' 2>&1', $o, $rc); check($rc === 0, 'php -l ' . basename($p)); }
echo $f ? "$f failing\n" : "all passed\n"; exit($f ? 1 : 0);
