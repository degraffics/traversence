<?php
declare(strict_types=1);
// Static checks for ticket #229: per-account cap on resend-confirmation. Run: php tools/auth-tests/resend-account-cap-tests.php
$root = dirname(__DIR__, 2);
$f = $root . '/sync-storage/api/auth/resend-confirmation.php';
$src = is_file($f) ? (string) file_get_contents($f) : '';
$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ": $name\n"; if (!$ok) $fail++; }

// Source with //, # and /* */ comments removed (strings and code kept).
function code_only(string $src): string {
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t)) {
            if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) continue;
            $out .= $t[1];
        } else {
            $out .= $t;
        }
    }
    return $out;
}

check('endpoint file exists', $src !== '');
check('helper function defined in the endpoint', (bool) preg_match('/function\s+resendAccountCapReached\s*\(\s*PDO\s+\$pdo\s*,\s*int\s+\$userId\s*\)\s*:\s*bool/', $src));
check('counts email_confirmations rows', str_contains($src, 'FROM email_confirmations'));
check('filters by user_id', (bool) preg_match('/user_id\s*=\s*\?/', $src));
check("filters action_type 'registration'", str_contains($src, "action_type = 'registration'"));
check('uses created_at within one hour', (bool) preg_match('/created_at\s*>\s*DATE_SUB\(NOW\(\),\s*INTERVAL 1 HOUR\)/', $src));
check('cap is 3', (bool) preg_match('/fetchColumn\(\)\s*>=\s*3/', $src));
check('cap checked only in the unverified branch', (bool) preg_match('/\$u\s*&&\s*\$u\[\'email_verified_at\'\]\s*===\s*null\s*&&\s*!resendAccountCapReached\(/', $src));
$code = code_only($src);
check('cap checked before a token is issued', strpos($code, 'resendAccountCapReached($pdo, (int)') < strpos($code, 'Auth::issueEmailConfirmation'));
check('session limit kept', str_contains($src, "tv_resend") && str_contains($src, 'count($t) >= 3'));
check('same answer string kept', str_contains($src, "If that address has an account waiting to be confirmed"));
check('success always returned after try', (bool) preg_match('/catch \(Throwable \$e\).*\n\s*Response::success\(\[\'message\' => \$said\]\);/s', $src));
check('no new Auth method required', !str_contains($src, 'Auth::countResend') && !str_contains($src, 'Auth::resendCap'));
check('no exception text echoed to the user', !preg_match('/Response::(error|success)\([^;]*getMessage/', $src));
check('no PHP 8.1+ syntax', !preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', $src));
check('no new table', !preg_match('/CREATE\s+TABLE/i', $src));
exit($fail ? 1 : 0);
