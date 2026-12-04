<?php
// Usage: php tools/security-tests/email-revert-collision.php [path/to/revert.php]
declare(strict_types=1);

$path = $argv[1] ?? __DIR__ . '/../../sync-storage/api/auth/email/revert.php';
$src = @file_get_contents($path);
if ($src === false) { fwrite(STDERR, "cannot read $path\n"); exit(2); }

$fail = 0;
function check(bool $ok, string $msg): void {
    global $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $msg . "\n";
    if (!$ok) { $fail++; }
}

$sel  = preg_match('/SELECT\s+id\s+FROM\s+users\s+WHERE\s+email\s*=\s*:email\s+AND\s+id\s*(<>|!=)\s*:id/i', $src, $m, PREG_OFFSET_CAPTURE);
$selPos  = $sel ? $m[0][1] : PHP_INT_MAX;
$updConf = strpos($src, 'UPDATE email_confirmations SET confirmed_at');
$updUser = strpos($src, 'UPDATE users SET email');
$bump    = strpos($src, 'Auth::bumpSessionVersion');
$txn     = strpos($src, 'Database::transaction(');

check($sel === 1, 'collision SELECT on users.email excluding self exists');
check($txn !== false && $selPos > $txn, 'collision SELECT runs inside the transaction');
check($updConf !== false && $selPos < $updConf, 'collision check precedes token consumption');
check($updUser !== false && $selPos < $updUser, 'collision check precedes email UPDATE');
check($bump !== false && $selPos < $bump, 'collision check precedes session bump');
check((bool) preg_match('/FOR UPDATE/i', $src), 'collision SELECT locks with FOR UPDATE');
check((bool) preg_match("/409\\s*,\\s*'email_in_use'/", $src), "conflict returns 409 'email_in_use'");
check(strpos($src, "'23000'") !== false, 'SQLSTATE 23000 race mapped to conflict');
check((bool) preg_match('/throw\s+\$e\s*;/', $src), 'other PDO errors rethrown');

// R3: existing behaviour retained
check(strpos($src, "hash_equals(\$revertToEmail, \$confirmEmail)") !== false, 'second-factor email check kept');
check($updConf !== false && $updUser !== false && $bump !== false, 'all three original writes kept');
check(strpos($src, "'already_used'") !== false && strpos($src, "'expired'") !== false, 'token state checks kept');

// No exception/DB text to users
check(!preg_match('/Response::(error|success)\([^;]*getMessage\(/s', $src), 'no exception text in responses');

// PHP 8.0 compatibility (no 8.1+ syntax)
check(!preg_match('/\breadonly\b|\benum\s+\w+|\(\.\.\.\)/', $src), 'no PHP 8.1+ syntax');

$lint = shell_exec('php -l ' . escapeshellarg($path) . ' 2>&1');
check(is_string($lint) && strpos($lint, 'No syntax errors') !== false, 'php -l clean');

echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
