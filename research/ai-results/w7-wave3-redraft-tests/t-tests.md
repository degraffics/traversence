tools/auth-tests/password-reset-cap-tests.php
```php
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
```

tools/auth-tests/resend-account-cap-tests.php
```php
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
```

tools/security-tests/claim-locations-status-tests.php
```php
<?php
// Static: the 'locations' case must check claim status before reading siblings. No database needed.
$src = file_get_contents(__DIR__ . '/../../sync-storage/listing/api/claim.php');
$fail = 0;
$check = function (bool $ok, string $msg) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $msg . "\n"; if (!$ok) $fail++; };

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

$start = strpos($src, "case 'locations':");
$end = strpos($src, "case 'add_locations':");
$check($start !== false && $end !== false && $end > $start, "locations case found");
$case = substr($src, (int) $start, (int) $end - (int) $start);

$owner = strpos($case, "(int) \$c['user_id'] !== \$uid");
$status = strpos($case, "\$c['status']");
$sib = strpos($case, 'Claims::siblings');
$check($owner !== false, 'owner check kept');
$check($status !== false && $sib !== false && $status < $sib, 'status checked before siblings are read');
$check($owner !== false && $status !== false && $owner < $status, 'owner check comes first');
$check(preg_match("/in_array\(\(string\) \\\$c\['status'\], \['managed', 'verified', 'on_hold'\], true\)/", $case) === 1, 'open set is exactly managed, verified, on_hold');
$check(substr_count($case, "Response::error('Claim not found.', 404, 'not_found')") === 2, 'same 404 text on both refusals');
$check(!preg_match('/withdrawn|declined/', code_only($case)), 'no closed statuses allowed by name');
exit($fail ? 1 : 0);
```