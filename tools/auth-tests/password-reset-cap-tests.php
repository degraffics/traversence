<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$src = file_get_contents($root . '/sync-app/lib/Auth.php');
$fail = 0;
function check(string $name, bool $ok): void {
    global $fail;
    echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . PHP_EOL;
    if (!$ok) { $fail++; }
}

// Source with //, # and /* */ comments removed (strings and code kept).
function code_only(string $src): string {
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) { continue; }
            $out .= $t[1];
        } else {
            $out .= $t;
        }
    }
    return $out;
}

check('cap helper exists', (bool) preg_match('/private static function passwordResetCapReached\(PDO \$pdo, int \$userId\): bool/', $src));
check('helper counts password_reset rows for the user', (bool) preg_match("/action_type = 'password_reset'/", $src) && str_contains($src, 'user_id = :user_id'));
check('helper uses a one-hour window', str_contains($src, 'INTERVAL 1 HOUR'));
check('cap is 3', (bool) preg_match('/fetchColumn\(\) >= 3/', $src));

// Isolate requestPasswordReset's body.
preg_match('/function requestPasswordReset\(.*?\n    }\n/s', $src, $m);
$body = $m[0] ?? '';
$capPos = strpos($body, 'passwordResetCapReached');
$issuePos = strpos($body, 'issueEmailConfirmation');
check('requestPasswordReset checks the cap', $capPos !== false);
check('cap check comes before issuing a token', $capPos !== false && $issuePos !== false && $capPos < $issuePos);
check('capped path returns null', (bool) preg_match('/passwordResetCapReached[^\n]*\n\s*return null;/', $body));

// Helper sits above the method docblock.
$helperPos = strpos($src, 'function passwordResetCapReached');
$methodPos = strpos($src, 'function requestPasswordReset');
check('helper is above requestPasswordReset', $helperPos !== false && $methodPos !== false && $helperPos < $methodPos);

// No new table, no response text change.
check('no CREATE TABLE added', !str_contains($src, 'CREATE TABLE'));
$ep = file_get_contents($root . '/sync-storage/api/auth/password/request-reset.php');
check('response text unchanged', str_contains($ep, 'If an account exists for that email, a password reset link has been sent.'));

// PHP 8.0 only: no readonly, enum, or first-class callable syntax added.
check('no readonly/enum added', !preg_match('/\b(readonly\s+(class|\$|public|private)|enum\s+\w+)/', code_only($src)));

exit($fail === 0 ? 0 : 1);
