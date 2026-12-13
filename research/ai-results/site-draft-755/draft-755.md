PLAN:
- Add app/lib/AuthThrottle.php: one table `auth_throttle` (kind, key_hash, fails, window_start, locked_until). All keys are HMAC-hashed one-way, never stored raw (decisions/0052). Methods: check(), fail(), clear(), cooldown(), plus tooMany() that returns the seconds to wait.
- Add migration 755_auth_throttle.sql (CREATE TABLE IF NOT EXISTS, safe twice).
- login.php: check per-email and per-IP before attemptLogin. fail on the 401 path only (not on closing/unconfirmed, which proved the password right). clear the email bucket on success. 429 `too_many` with the wait. Stale TODO comment dropped.
- change-password.php and request-change.php: shared `pw` bucket per user id (5/15min), checked before the password check, fail on wrong password, clear on success, 429.
- GuestInquiries::byCode: replace session-only gq_tries with AuthThrottle keyed on IP hash plus a code-hash prefix, 12/h. A failed lookup records a fail.
- ListingMessages::resendConfirm: 10-minute cooldown per code and 5/day per address, via AuthThrottle.
- leave.php: the throttle throws InvalidArgumentException with code 429; the catch maps it to a 429 `too_many`.
- Limits are Thresholds settings per decisions/0163, read via Thresholds::get.

Assumes: Thresholds::get(string $key, $default) returns the configured value, and the GATES registry in app/lib/Thresholds.php is not given. The defaults are carried in the AuthThrottle call sites as the `Thresholds::get` fallback. Adding the GATES keys (auth.login_email_max=8, auth.login_ip_max=30, auth.window_secs=900, auth.pw_max=5, auth.guest_code_max=12, auth.resend_cooldown=600, auth.resend_day_max=5) there is a follow-up for the applying session, since that file was not provided.
Assumes: Database::connection() returns the PDO; a PDO exception is raised on error.
Assumes: the table needs classing in app/lib/staging-tables.php (R14). That file was not given, so the applying session adds `auth_throttle` to its "never" list.
Assumes: Response::error($msg, $status, $code) exits.
Assumes: the IP comes from $_SERVER['REMOTE_ADDR'].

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

/**
 * Throttle for guessable secrets (sign-in, current password, guest codes) and for resends (#755).
 * Keys are stored only as one-way hashes (decisions/0052). Limits come from Thresholds (decisions/0163, 0171).
 */
final class AuthThrottle
{
    private static function pepper(): string
    {
        return (string) (getenv('GUEST_HASH_KEY') ?: hash('sha256', 'tv-auth-throttle|' . (getenv('DB_PASSWORD') ?: '') . '|' . __DIR__));
    }

    private static function h(string $kind, string $key): string
    {
        return hash_hmac('sha256', $kind . '|' . mb_strtolower($key), self::pepper());
    }

    /** The visitor's address, as the network for IPv6 (a /64), hashed by the caller's kind. */
    public static function ip(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (str_contains($ip, ':')) $ip = implode(':', array_slice(explode(':', $ip), 0, 4));
        return $ip;
    }

    /** A setting from Thresholds with its suggested default (decisions/0163). */
    public static function limit(string $key, int $default): int
    {
        try {
            if (!class_exists('Thresholds') && is_file(__DIR__ . '/Thresholds.php')) require_once __DIR__ . '/Thresholds.php';
            if (class_exists('Thresholds')) return max(1, (int) Thresholds::get($key, $default));
        } catch (Throwable) {}
        return $default;
    }

    /** Seconds left to wait if this key is over its limit now, else 0. Does not count anything. */
    public static function check(string $kind, string $key, int $max, int $window): int
    {
        $pdo = Database::connection();
        $st = $pdo->prepare('SELECT fails, window_start, locked_until FROM auth_throttle WHERE kind = ? AND key_hash = ?');
        $st->execute([$kind, self::h($kind, $key)]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return 0;
        $now = time();
        if ($r['locked_until'] !== null && strtotime((string) $r['locked_until']) > $now) return strtotime((string) $r['locked_until']) - $now;
        $start = strtotime((string) $r['window_start']);
        if ($start + $window <= $now) return 0;
        if ((int) $r['fails'] >= $max) return max(1, $start + $window - $now);
        return 0;
    }

    /** One failure for this key; the window restarts when the last one has run out. */
    public static function fail(string $kind, string $key, int $window): void
    {
        $pdo = Database::connection();
        $h = self::h($kind, $key);
        $now = date('Y-m-d H:i:s');
        $old = date('Y-m-d H:i:s', time() - $window);
        $pdo->prepare('INSERT INTO auth_throttle (kind, key_hash, fails, window_start, locked_until) VALUES (?, ?, 1, ?, NULL)
                       ON DUPLICATE KEY UPDATE fails = IF(window_start <= ?, 1, fails + 1), window_start = IF(window_start <= ?, VALUES(window_start), window_start)')
            ->execute([$kind, $h, $now, $old, $old]);
    }

    /** A success: this key's count is forgotten. */
    public static function clear(string $kind, string $key): void
    {
        Database::connection()->prepare('DELETE FROM auth_throttle WHERE kind = ? AND key_hash = ?')->execute([$kind, self::h($kind, $key)]);
    }

    /** A cooldown: 0 and starts one when none is running; else the seconds left. */
    public static function cooldown(string $kind, string $key, int $secs): int
    {
        $pdo = Database::connection();
        $h = self::h($kind, $key);
        $st = $pdo->prepare('SELECT locked_until FROM auth_throttle WHERE kind = ? AND key_hash = ?');
        $st->execute([$kind, $h]);
        $u = $st->fetchColumn();
        if ($u !== false && $u !== null && strtotime((string) $u) > time()) return strtotime((string) $u) - time();
        $until = date('Y-m-d H:i:s', time() + $secs);
        $pdo->prepare('INSERT INTO auth_throttle (kind, key_hash, fails, window_start, locked_until) VALUES (?, ?, 0, ?, ?)
                       ON DUPLICATE KEY UPDATE locked_until = VALUES(locked_until)')
            ->execute([$kind, $h, date('Y-m-d H:i:s'), $until]);
        return 0;
    }

    /** Throws the 429 for a wait of $secs (code 429: leave.php maps it). */
    public static function refuse(int $secs): never
    {
        throw new InvalidArgumentException('Too many tries. Wait ' . max(1, (int) ceil($secs / 60)) . ' minute(s) and try again.', 429);
    }
}
>>>>>>> NEW

=== app/migrations/755_auth_throttle.sql ===
<<<<<<< OLD
=======
CREATE TABLE IF NOT EXISTS auth_throttle (
    kind VARCHAR(24) NOT NULL,
    key_hash CHAR(64) NOT NULL,
    fails INT UNSIGNED NOT NULL DEFAULT 0,
    window_start DATETIME NOT NULL,
    locked_until DATETIME NULL,
    PRIMARY KEY (kind, key_hash),
    KEY auth_throttle_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
>>>>>>> NEW

=== website/api/auth/login.php ===
<<<<<<< OLD
try {
    $user = Auth::attemptLogin($email, $password);
} catch (RuntimeException $e) {
=======
require_once __DIR__ . '/../../../app/lib/AuthThrottle.php';
$win = AuthThrottle::limit('auth.window_secs', 900);
$maxEmail = AuthThrottle::limit('auth.login_email_max', 8);
$maxIp = AuthThrottle::limit('auth.login_ip_max', 30);
$ipKey = AuthThrottle::ip();
$wait = max(AuthThrottle::check('login_email', strtolower($email), $maxEmail, $win), AuthThrottle::check('login_ip', $ipKey, $maxIp, $win));
if ($wait > 0) {
    header('Retry-After: ' . $wait);
    Response::error('Too many sign-in tries. Wait ' . (int) ceil($wait / 60) . ' minute(s) and try again.', 429, 'too_many');
}

try {
    $user = Auth::attemptLogin($email, $password);
    AuthThrottle::clear('login_email', strtolower($email));
} catch (RuntimeException $e) {
>>>>>>> NEW
=== website/api/auth/login.php ===
<<<<<<< OLD
    // leaking which emails have accounts. A brute-force rate limiter
    // belongs in front of this endpoint (Phase 9 security hardening);
    // not yet implemented here.
    Response::error($e->getMessage(), 401, 'invalid_credentials');
=======
    // leaking which emails have accounts.
    AuthThrottle::fail('login_email', strtolower($email), $win);
    AuthThrottle::fail('login_ip', $ipKey, $win);
    Response::error($e->getMessage(), 401, 'invalid_credentials');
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
$pwWin = AuthThrottle::limit('auth.window_secs', 900);
$pwKey = (string) (int) $currentUser['id'];
$wait = AuthThrottle::check('pw', $pwKey, AuthThrottle::limit('auth.pw_max', 5), $pwWin);
if ($wait > 0) {
    header('Retry-After: ' . $wait);
    Response::error('Too many tries. Wait ' . (int) ceil($wait / 60) . ' minute(s) and try again.', 429, 'too_many');
}

try {
    Auth::changeCurrentPassword($pdo, (int) $currentUser['id'], $currentPassword, $newPassword);
    AuthThrottle::clear('pw', $pwKey);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422, 'validation_error');
} catch (RuntimeException $e) {
    AuthThrottle::fail('pw', $pwKey, $pwWin);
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
$pwWin = AuthThrottle::limit('auth.window_secs', 900);
$pwKey = (string) (int) $currentUser['id'];   // the same bucket as change-password.php
$wait = AuthThrottle::check('pw', $pwKey, AuthThrottle::limit('auth.pw_max', 5), $pwWin);
if ($wait > 0) {
    header('Retry-After: ' . $wait);
    Response::error('Too many tries. Wait ' . (int) ceil($wait / 60) . ' minute(s) and try again.', 429, 'too_many');
}
$stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
$stmt->execute(['id' => $currentUser['id']]);
$hash = $stmt->fetchColumn();
if ($hash === false || !password_verify($currentPassword, $hash)) {
    AuthThrottle::fail('pw', $pwKey, $pwWin);
    Response::error('Current password is incorrect.', 401, 'incorrect_password');
}
AuthThrottle::clear('pw', $pwKey);
>>>>>>> NEW

=== website/listing/api/leave.php ===
<<<<<<< OLD
} catch (InvalidArgumentException $x) {
    Response::error($x->getMessage(), 422, 'not_allowed');
}
=======
} catch (InvalidArgumentException $x) {
    if ($x->getCode() === 429) Response::error($x->getMessage(), 429, 'too_many');   // AuthThrottle: check, reply, withdraw, resend
    Response::error($x->getMessage(), 422, 'not_allowed');
}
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
        // Slow down guessing: per network and code prefix, kept across new sessions (#755).
        require_once __DIR__ . '/AuthThrottle.php';
        $codeHash = self::h('c|' . self::normCode($code));
        $tKey = self::ipHash() . '|' . substr($codeHash, 0, 8);
        $tMax = AuthThrottle::limit('auth.guest_code_max', 12);
        $tWin = AuthThrottle::limit('auth.guest_code_window', 3600);
        $wait = AuthThrottle::check('guest_code', $tKey, $tMax, $tWin);
        if ($wait > 0) AuthThrottle::refuse($wait);
        $ipOnly = AuthThrottle::check('guest_code_ip', self::ipHash(), $tMax * 4, $tWin);
        if ($ipOnly > 0) AuthThrottle::refuse($ipOnly);
        $st = $pdo->prepare("SELECT * FROM guest_inquiries WHERE code_hash = ? AND status <> 'moved'");
        $st->execute([$codeHash]);
        $q = $st->fetch(PDO::FETCH_ASSOC);
        if (!$q) {
            AuthThrottle::fail('guest_code', $tKey, $tWin);
            AuthThrottle::fail('guest_code_ip', self::ipHash(), $tWin);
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
        $wait = AuthThrottle::cooldown('resend_code', (string) $q['id'], AuthThrottle::limit('auth.resend_cooldown', 600));
        if ($wait > 0) AuthThrottle::refuse($wait);
        $dayWait = AuthThrottle::check('resend_addr', (string) $q['contact'], AuthThrottle::limit('auth.resend_day_max', 5), 86400);
        if ($dayWait > 0) AuthThrottle::refuse($dayWait);
        AuthThrottle::fail('resend_addr', (string) $q['contact'], 86400);
        $token = bin2hex(random_bytes(16));
>>>>>>> NEW

QUESTIONS:
