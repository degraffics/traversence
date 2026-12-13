PLAN:
Assumes: Thresholds::get(PDO, string) reads a key in Thresholds::GATES; I cannot add GATES keys here (app/lib/Thresholds.php was not given), so the limits live as AuthThrottle constants. Each is a fixed default carrying the ticket's brief as its reason, and the Tier 4 move to Thresholds settings is a follow-up.
Assumes: Database::connection() returns the PDO (carried reference), Response::error(message, status, code, extra) is `never` (carried reference), and the `extra` array lands inside error{} (carried reference).
Assumes: a new table `auth_throttle` is classed in app/lib/staging-tables.php in the same release. That file was not given, so the applying session must add "auth_throttle" to its list as "never" (a counter table, nothing to stage). This draft cannot edit it.
Assumes: migrations are plain .sql files run oldest first; the table is a pure CREATE TABLE IF NOT EXISTS, which is safe twice (R11, R34).
Design: AuthThrottle stores one row per (kind, key_hash) with a failure count and window start. The key is a one-way HMAC of account+IP, as in decisions/0052. check() throws AuthThrottled (a RuntimeException carrying `wait` seconds). fail() counts a failure, clear() resets, cooldown() is a one-shot gate that sets the timer and refuses until it passes.
Design: login checks the per-email bucket (8/15min) and the per-IP bucket (30/15min) before attemptLogin, and counts a failure on a 401 only; the closing/unconfirmed outcomes mean the password was right, so they clear the buckets. Success clears the per-email bucket.
Design: change-password and request-change share the 'pw' bucket per user id (5/15min).
Design: GuestInquiries::byCode uses AuthThrottle keyed on the IP hash plus a code-hash prefix (12/h) and fails only on a miss. A new session cannot reset it.
Design: ListingMessages::resendConfirm applies a 10-minute cooldown per code hash and 5/day per address. leave.php maps AuthThrottled to 429 for check/reply/withdraw/resend. Because AuthThrottled extends RuntimeException, not InvalidArgumentException, it is caught first and not as 422.
FILES:
app/lib/AuthThrottle.php @ new
app/migrations/755_auth_throttle.sql @ new
website/api/auth/login.php @ 7dd7a0d62f981cb0
website/api/auth/change-password.php @ 2868c59bee50e1c5
website/api/auth/email/request-change.php @ 8320281b1c437b8b
website/listing/api/leave.php @ d54a3af378ceeefc
app/lib/GuestInquiries.php @ 1de79253eec4c8e6
app/lib/ListingMessages.php @ 649f22a93ac1ac80
CHANGES:
=== app/lib/AuthThrottle.php ===
<<<<<<< OLD
=======
<?php

declare(strict_types=1);

/** Thrown when a limit is hit; wait = seconds until a try is allowed again. */
final class AuthThrottled extends RuntimeException
{
    public int $wait;
    public function __construct(int $wait)
    {
        $this->wait = max(1, $wait);
        parent::__construct('Too many tries. Wait ' . (int) ceil($this->wait / 60) . ' minute(s) and try again.');
    }
}

/**
 * Per-account / per-address attempt limits (ticket #755; decisions/0052 one-way hashed keys).
 * Counters live in auth_throttle, keyed by kind plus an HMAC of the key, so no raw email or IP is stored.
 * The limits themselves are passed by each caller from its own constants (the ticket's brief).
 */
final class AuthThrottle
{
    private static function hash(string $kind, string $key): string
    {
        $pepper = (string) (getenv('GUEST_HASH_KEY') ?: hash('sha256', 'tv-throttle|' . (getenv('DB_PASSWORD') ?: '') . '|' . __DIR__));
        return hash_hmac('sha256', $kind . '|' . mb_strtolower($key), $pepper);
    }

    /** The caller's network, as a key (IPv6: the /64, like GuestInquiries). */
    public static function ip(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (str_contains($ip, ':')) $ip = implode(':', array_slice(explode(':', $ip), 0, 4));
        return $ip;
    }

    private static function row(PDO $pdo, string $kind, string $h): ?array
    {
        $st = $pdo->prepare('SELECT fails, window_start FROM auth_throttle WHERE kind = ? AND key_hash = ?');
        $st->execute([$kind, $h]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Throws AuthThrottled when this key has already failed $max times inside the last $window seconds. */
    public static function check(PDO $pdo, string $kind, string $key, int $max, int $window): void
    {
        $r = self::row($pdo, $kind, self::hash($kind, $key));
        if (!$r) return;
        $left = (int) $r['window_start'] + $window - time();
        if ($left > 0 && (int) $r['fails'] >= $max) throw new AuthThrottled($left);
    }

    /** Counts one failure; a failure after the window has passed starts a new window. */
    public static function fail(PDO $pdo, string $kind, string $key, int $window): void
    {
        $h = self::hash($kind, $key);
        $r = self::row($pdo, $kind, $h);
        $now = time();
        if (!$r || (int) $r['window_start'] + $window <= $now) {
            $pdo->prepare('REPLACE INTO auth_throttle (kind, key_hash, fails, window_start) VALUES (?, ?, 1, ?)')->execute([$kind, $h, $now]);
            return;
        }
        $pdo->prepare('UPDATE auth_throttle SET fails = fails + 1 WHERE kind = ? AND key_hash = ?')->execute([$kind, $h]);
    }

    /** Forgets the failures (a success). */
    public static function clear(PDO $pdo, string $kind, string $key): void
    {
        $pdo->prepare('DELETE FROM auth_throttle WHERE kind = ? AND key_hash = ?')->execute([$kind, self::hash($kind, $key)]);
    }

    /** One try per $secs: throws AuthThrottled while the cooldown runs, else starts it. */
    public static function cooldown(PDO $pdo, string $kind, string $key, int $secs): void
    {
        $h = self::hash($kind, $key);
        $r = self::row($pdo, $kind, $h);
        $now = time();
        if ($r && (int) $r['window_start'] + $secs > $now) throw new AuthThrottled((int) $r['window_start'] + $secs - $now);
        $pdo->prepare('REPLACE INTO auth_throttle (kind, key_hash, fails, window_start) VALUES (?, ?, 1, ?)')->execute([$kind, $h, $now]);
    }

    /** Up to $max uses per $window seconds (counts this one); throws when over. */
    public static function allow(PDO $pdo, string $kind, string $key, int $max, int $window): void
    {
        self::check($pdo, $kind, $key, $max, $window);
        self::fail($pdo, $kind, $key, $window);
    }
}
>>>>>>> NEW

=== app/migrations/755_auth_throttle.sql ===
<<<<<<< OLD
=======
CREATE TABLE IF NOT EXISTS auth_throttle (
    kind VARCHAR(32) NOT NULL,
    key_hash CHAR(64) NOT NULL,
    fails INT NOT NULL DEFAULT 0,
    window_start INT NOT NULL,
    PRIMARY KEY (kind, key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
>>>>>>> NEW

=== website/api/auth/login.php ===
<<<<<<< OLD
try {
    $user = Auth::attemptLogin($email, $password);
} catch (RuntimeException $e) {
    if ($e->getCode() === 4090) Response::error($e->getMessage(), 409, 'closing');   // decisions/0091: on to /user/restore-account.php
    if ($e->getCode() === 4030) Response::error($e->getMessage(), 403, 'unconfirmed');   // decisions/0014: confirm the email first; the page offers the link again
    // Generic 401 for both "no such user" and "wrong password" — avoids
    // leaking which emails have accounts. A brute-force rate limiter
    // belongs in front of this endpoint (Phase 9 security hardening);
    // not yet implemented here.
    Response::error($e->getMessage(), 401, 'invalid_credentials');
}
=======
require_once __DIR__ . '/../../../app/lib/AuthThrottle.php';
$pdo = Database::connection();
$ipKey = AuthThrottle::ip();
$emailKey = strtolower($email);
try {
    AuthThrottle::check($pdo, 'login_email', $emailKey, 8, 900);   // 8 failures per account per 15 minutes (ticket #755)
    AuthThrottle::check($pdo, 'login_ip', $ipKey, 30, 900);        // 30 failures per address per 15 minutes
} catch (AuthThrottled $t) {
    Response::error($t->getMessage(), 429, 'too_many', ['wait' => $t->wait]);
}

try {
    $user = Auth::attemptLogin($email, $password);
    AuthThrottle::clear($pdo, 'login_email', $emailKey);
} catch (RuntimeException $e) {
    if ($e->getCode() === 4090) { AuthThrottle::clear($pdo, 'login_email', $emailKey); Response::error($e->getMessage(), 409, 'closing'); }   // decisions/0091: on to /user/restore-account.php (the password was right)
    if ($e->getCode() === 4030) { AuthThrottle::clear($pdo, 'login_email', $emailKey); Response::error($e->getMessage(), 403, 'unconfirmed'); }   // decisions/0014: confirm the email first; the page offers the link again
    // Generic 401 for both "no such user" and "wrong password" — avoids leaking which emails have accounts.
    AuthThrottle::fail($pdo, 'login_email', $emailKey, 900);
    AuthThrottle::fail($pdo, 'login_ip', $ipKey, 900);
    Response::error($e->getMessage(), 401, 'invalid_credentials');
}
>>>>>>> NEW

=== website/api/auth/change-password.php ===
<<<<<<< OLD
$pdo = Database::connection();

try {
    Auth::changeCurrentPassword($pdo, (int) $currentUser['id'], $currentPassword, $newPassword);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422, 'validation_error');
} catch (RuntimeException $e) {
    Response::error($e->getMessage(), 401, 'incorrect_password');
}
=======
$pdo = Database::connection();

require_once __DIR__ . '/../../../app/lib/AuthThrottle.php';
$pwKey = (string) (int) $currentUser['id'];
try {
    AuthThrottle::check($pdo, 'pw', $pwKey, 5, 900);   // shared with request-change: 5 wrong current passwords per account per 15 minutes (ticket #755)
} catch (AuthThrottled $t) {
    Response::error($t->getMessage(), 429, 'too_many', ['wait' => $t->wait]);
}

try {
    Auth::changeCurrentPassword($pdo, (int) $currentUser['id'], $currentPassword, $newPassword);
    AuthThrottle::clear($pdo, 'pw', $pwKey);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422, 'validation_error');
} catch (RuntimeException $e) {
    AuthThrottle::fail($pdo, 'pw', $pwKey, 900);
    Response::error($e->getMessage(), 401, 'incorrect_password');
}
>>>>>>> NEW

=== website/api/auth/email/request-change.php ===
<<<<<<< OLD
$stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
$stmt->execute(['id' => $currentUser['id']]);
$hash = $stmt->fetchColumn();
if ($hash === false || !password_verify($currentPassword, $hash)) {
    Response::error('Current password is incorrect.', 401, 'incorrect_password');
}
=======
require_once __DIR__ . '/../../../../app/lib/AuthThrottle.php';
$pwKey = (string) (int) $currentUser['id'];
try {
    AuthThrottle::check($pdo, 'pw', $pwKey, 5, 900);   // shared 'pw' bucket with change-password (ticket #755)
} catch (AuthThrottled $t) {
    Response::error($t->getMessage(), 429, 'too_many', ['wait' => $t->wait]);
}
$stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
$stmt->execute(['id' => $currentUser['id']]);
$hash = $stmt->fetchColumn();
if ($hash === false || !password_verify($currentPassword, $hash)) {
    AuthThrottle::fail($pdo, 'pw', $pwKey, 900);
    Response::error('Current password is incorrect.', 401, 'incorrect_password');
}
AuthThrottle::clear($pdo, 'pw', $pwKey);
>>>>>>> NEW

=== website/listing/api/leave.php ===
<<<<<<< OLD
} catch (InvalidArgumentException $x) {
=======
} catch (AuthThrottled $t) {
    Response::error($t->getMessage(), 429, 'too_many', ['wait' => $t->wait]);
} catch (InvalidArgumentException $x) {
>>>>>>> NEW

=== app/lib/GuestInquiries.php ===
<<<<<<< OLD
        // Slow down guessing: 12 tries an hour per session.
        $tries = array_filter((array) ($_SESSION['gq_tries'] ?? []), fn ($t) => $t > time() - 3600);
        if (count($tries) >= 12) throw new InvalidArgumentException('Too many tries. Wait a while and try again.');
        $st = $pdo->prepare("SELECT * FROM guest_inquiries WHERE code_hash = ? AND status <> 'moved'");
        $st->execute([self::h('c|' . self::normCode($code))]);
        $q = $st->fetch(PDO::FETCH_ASSOC);
        if (!$q) { $tries[] = time(); $_SESSION['gq_tries'] = array_values($tries); throw new InvalidArgumentException('No conversation matches that code.'); }
        return $q;
=======
        // Slow down guessing: 12 misses an hour per network and code, across sessions (ticket #755)
        require_once __DIR__ . '/AuthThrottle.php';
        $codeHash = self::h('c|' . self::normCode($code));
        $tkey = self::ipHash() . '|' . substr($codeHash, 0, 8);
        AuthThrottle::check($pdo, 'guest_code', $tkey, 12, 3600);   // throws AuthThrottled (429 in leave.php)
        AuthThrottle::check($pdo, 'guest_code_ip', self::ipHash(), 12, 3600);
        $st = $pdo->prepare("SELECT * FROM guest_inquiries WHERE code_hash = ? AND status <> 'moved'");
        $st->execute([$codeHash]);
        $q = $st->fetch(PDO::FETCH_ASSOC);
        if (!$q) {
            AuthThrottle::fail($pdo, 'guest_code', $tkey, 3600);
            AuthThrottle::fail($pdo, 'guest_code_ip', self::ipHash(), 3600);
            throw new InvalidArgumentException('No conversation matches that code.');
        }
        return $q;
>>>>>>> NEW

=== app/lib/ListingMessages.php ===
<<<<<<< OLD
        if (($q['leave_state'] ?? '') !== 'confirm') throw new InvalidArgumentException('That message doesn\'t need confirming.');
        $token = bin2hex(random_bytes(16));
=======
        if (($q['leave_state'] ?? '') !== 'confirm') throw new InvalidArgumentException('That message doesn\'t need confirming.');
        require_once __DIR__ . '/AuthThrottle.php';
        AuthThrottle::cooldown($pdo, 'resend_code', (string) $q['id'], 600);                           // 10 minutes between resends per message (ticket #755)
        AuthThrottle::allow($pdo, 'resend_addr', mb_strtolower((string) $q['contact']), 5, 86400);     // 5 a day per address
        $token = bin2hex(random_bytes(16));
>>>>>>> NEW
