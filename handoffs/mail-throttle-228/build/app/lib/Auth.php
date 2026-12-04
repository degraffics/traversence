<?php

declare(strict_types=1);

/**
 * Auth.php
 *
 * Core identity logic shared by every endpoint in api/auth/*.php.
 * Deliberately framework-free — plain PDO, matching Database.php.
 *
 * Runs against the LIVE production `users` table (not a table this
 * schema creates — see traversence_schema.sql Section 2 and
 * schema/migrations/003_alter_users.sql). Real columns: id (INT(10)
 * UNSIGNED), email, password_hash, role ENUM('admin','business_owner'),
 * created_at, plus display_name/email_verified_at/is_admin/trust_score/
 * is_suspended/home_cluster_id/updated_at added by migration 003.
 *
 * `is_admin` is a STORED column, independent of `role` — this
 * deliberately decouples admin permission from the role enum, so
 * `role` can later gain a "resident" value without affecting who has
 * admin access. `role` is backfilled into `is_admin` once by migration
 * 003; going forward the two are set independently.
 *
 * Verification/password-reset tokens are routed exclusively through the
 * generic `email_confirmations` table (action_type: registration /
 * password_reset / ownership_change / claim), not per-purpose columns on
 * `users` — this is the single mechanism for all account security
 * actions platform-wide, per the spec (Section 4).
 */
final class Auth
{
    // Password hashing: ARGON2ID where the PHP build supports it,
    // falling back to BCRYPT on hosts without the Argon2 extension
    // (some shared-hosting PHP builds omit it).
    private static function hashAlgo(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    private static function hashPassword(string $plain): string
    {
        return password_hash($plain, self::hashAlgo());
    }

    /**
     * Shared password strength policy, enforced server-side everywhere a
     * password is set or changed (registration, password-change,
     * password-reset). Client-side checklists (user/dashboard.php,
     * reset-password.php) exist purely for UX feedback — they are not a
     * security boundary, so the server independently enforces the exact
     * same rules rather than trusting whatever the client already
     * checked. "Special character" is deliberately any non-alphanumeric
     * character, not a fixed whitelist — the examples given (@ $ ! % *
     * ? &) are illustrative, not exhaustive, so a valid but unlisted
     * symbol (e.g. #, -, _) still satisfies the requirement.
     *
     * @throws InvalidArgumentException with a specific, user-facing
     *         message identifying which requirement wasn't met
     */
    private static function assertPasswordMeetsRequirements(string $password): void
    {
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Password must be at least 8 characters.');
        }
        if (!preg_match('/[A-Z]/', $password)) {
            throw new InvalidArgumentException('Password must include at least one uppercase letter.');
        }
        if (!preg_match('/[a-z]/', $password)) {
            throw new InvalidArgumentException('Password must include at least one lowercase letter.');
        }
        if (!preg_match('/[0-9]/', $password)) {
            throw new InvalidArgumentException('Password must include at least one number.');
        }
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            throw new InvalidArgumentException('Password must include at least one special character.');
        }
    }

    // ------------------------------------------------------------------
    // Registration
    // ------------------------------------------------------------------

    /**
     * @return array{id:int,email:string,verification_token:string} newly created user + confirmation token
     * @throws InvalidArgumentException on validation failure (caller maps to 4xx)
     * @throws RuntimeException on duplicate email
     */
    public static function register(string $email, string $password, ?string $displayName = null): array
    {
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid email address is required.');
        }
        self::assertPasswordMeetsRequirements($password);

        $pdo = Database::connection();

        $existing = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $existing->execute(['email' => $email]);
        if ($existing->fetch() !== false) {
            // Deliberately vague — do not confirm/deny account existence to the caller.
            throw new RuntimeException('Unable to complete registration with the provided details.');
        }

        $userId = Database::transaction(function (PDO $pdo) use ($email, $password, $displayName): int {
            $stmt = $pdo->prepare(
                'INSERT INTO users (email, password_hash, display_name, created_at, updated_at)
                 VALUES (:email, :password_hash, :display_name, NOW(), NOW())'
            );
            $stmt->execute([
                'email'         => $email,
                'password_hash' => self::hashPassword($password),
                'display_name'  => $displayName,
            ]);
            return (int) $pdo->lastInsertId();
        });
        // NOTE: `role` is deliberately left unset in the INSERT above,
        // falling through to the live table's existing default
        // ('business_owner'). This is a placeholder, not a confirmed
        // decision — the `role` enum has no "plain resident" value yet,
        // and whether that needs to change is an open product question
        // (spec Section 15/16). Revisit this INSERT once resolved.

        // the Terms shown on the sign-up page, recorded (decisions/0142 §2); never stops a sign-up
        require_once __DIR__ . '/Acceptance.php'; Acceptance::signup(Database::connection(), $userId);

        $token = self::issueEmailConfirmation($userId, 'registration', 1440);   // the link lasts a day (Jason, 2026-11-05)

        return ['id' => $userId, 'email' => $email, 'verification_token' => $token];
    }

    // ------------------------------------------------------------------
    // Email confirmation (registration verification, password reset, etc.)
    // ------------------------------------------------------------------

    /**
     * Creates a fresh confirmation token for the given user/action and
     * returns it. The caller is responsible for actually sending the
     * email — kept separate so tests/CLI tools can issue tokens without
     * a mailer configured.
     */
    public static function issueEmailConfirmation(int $userId, string $actionType, int $ttlMinutes = 60): string
    {
        $validActions = ['registration', 'password_reset', 'ownership_change', 'claim'];
        if (!in_array($actionType, $validActions, true)) {
            throw new InvalidArgumentException('Invalid confirmation action type.');
        }

        $token = bin2hex(random_bytes(32));
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO email_confirmations (user_id, action_type, token, expires_at, created_at)
             VALUES (:user_id, :action_type, :token, DATE_ADD(NOW(), INTERVAL :ttl MINUTE), NOW())'
        );
        $stmt->execute([
            'user_id'     => $userId,
            'action_type' => $actionType,
            'token'       => $token,
            'ttl'         => $ttlMinutes,
        ]);

        return $token;
    }

    /**
     * Confirms a token for the given action type. Returns the user_id on
     * success. Throws on missing/expired/already-used token.
     */
    public static function confirmEmailToken(string $token, string $actionType): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, user_id, expires_at, confirmed_at FROM email_confirmations
             WHERE token = :token AND action_type = :action_type LIMIT 1'
        );
        $stmt->execute(['token' => $token, 'action_type' => $actionType]);
        $row = $stmt->fetch();

        if ($row === false) {
            throw new RuntimeException('Invalid or unknown confirmation token.');
        }
        if ($row['confirmed_at'] !== null) {
            throw new RuntimeException('This confirmation link has already been used.');
        }
        if (strtotime($row['expires_at']) < time()) {
            throw new RuntimeException('This confirmation link has expired.');
        }

        Database::transaction(function (PDO $pdo) use ($row, $actionType) {
            $pdo->prepare('UPDATE email_confirmations SET confirmed_at = NOW() WHERE id = :id')
                ->execute(['id' => $row['id']]);

            if ($actionType === 'registration') {
                $pdo->prepare('UPDATE users SET email_verified_at = NOW(), updated_at = NOW() WHERE id = :id')
                    ->execute(['id' => $row['user_id']]);
                TrustScore::adjustUserTrust($pdo, (int) $row['user_id'], TrustScore::USER_EMAIL_VERIFIED);
            }
        });

        return (int) $row['user_id'];
    }

    // ------------------------------------------------------------------
    // Login / logout / session identity
    // ------------------------------------------------------------------

    /**
     * @return array current user row (password_hash stripped)
     * @throws RuntimeException on invalid credentials or suspended account
     */
    public static function attemptLogin(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT id, email, password_hash, display_name, role, is_admin, is_suspended, session_version, email_verified_at
             FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // Same generic error whether the email doesn't exist or the password
        // is wrong — avoids leaking which emails are registered.
        $invalidCredentials = static function (): never {
            throw new RuntimeException('Invalid email or password.');
        };

        if ($user === false) {
            $invalidCredentials();
        }
        if (!password_verify($password, $user['password_hash'])) {
            $invalidCredentials();
        }
        // confirm the email before signing in (decisions/0014; Jason, 2026-11-05): the sign-in page offers the link again
        if ($user['email_verified_at'] === null) {
            throw new RuntimeException('Confirm your email first: open the link we sent you. No email? Send it again below.', 4030);
        }
        if ((int) $user['is_suspended'] === 1) {
            throw new RuntimeException('Access to this account is revoked for now. We emailed you what happened, how to recover, and a link to ask for a review; to get that link again, go to /user/notice.php.');   // decisions/0079
        }

        // closing (decisions/0091): not signed in; the person chooses Restore or Keep closed first
        require_once __DIR__ . '/AccountDeletion.php';
        if (AccountDeletion::ready($pdo) && AccountDeletion::closing($pdo, (int) $user['id'])) {
            AccountDeletion::holdForRestore((int) $user['id']);
            throw new RuntimeException('This account is closing. Restore it, or keep it closed.', 4090);
        }

        // Rehash transparently if the algorithm/cost has changed since this
        // hash was created (e.g. PHP version upgrade on the host).
        if (password_needs_rehash($user['password_hash'], self::hashAlgo())) {
            $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
                ->execute(['hash' => self::hashPassword($password), 'id' => $user['id']]);
        }

        session_regenerate_id(true); // prevent session fixation across the privilege boundary
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['logged_in_at'] = time();
        $_SESSION['session_version'] = (int) $user['session_version']; // see class doc-comment on session invalidation
        try { require_once __DIR__ . '/SignInLinks.php'; SignInLinks::afterSignIn($pdo, (int) $user['id']); } catch (Throwable) {}   // "I already have an account": link the waiting sign-in (decisions/0090)

        unset($user['password_hash'], $user['session_version']);
        $user['email_verified'] = $user['email_verified_at'] !== null;
        $user['is_admin'] = (bool) $user['is_admin']; // stored column — see users table note
        unset($user['email_verified_at']);

        return $user;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function currentUserId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function currentUser(): ?array
    {
        $userId = self::currentUserId();
        if ($userId === null) {
            return null;
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT id, email, display_name, home_cluster_id, role, is_admin, session_version, email_verified_at, created_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();
        if ($user === false) {
            // User was deleted/suspended mid-session — treat as logged out.
            self::logout();
            return null;
        }

        // Session invalidation check (Section 20.1 email-revert flow, and
        // as standard practice on password change): if this session's
        // stored session_version no longer matches the live DB value,
        // this session has been force-invalidated elsewhere (e.g. an
        // email-revert click on another device) — treat as logged out.
        if ((int) ($_SESSION['session_version'] ?? -1) !== (int) $user['session_version']) {
            self::logout();
            return null;
        }

        $user['email_verified'] = $user['email_verified_at'] !== null;
        $user['is_admin'] = (bool) $user['is_admin']; // stored column — see users table note
        unset($user['email_verified_at'], $user['session_version']);
        return $user;
    }

    /**
     * Call at the top of any endpoint that requires an authenticated
     * session. Ends the request with a 401 JSON response if not logged in.
     */
    public static function requireAuth(): array
    {
        $user = self::currentUser();
        if ($user === null) {
            Response::error('Authentication required.', 401, 'unauthenticated');
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireAuth();
        if (empty($user['is_admin'])) {
            Response::error('Admin access required.', 403, 'forbidden');
        }
        require_once __DIR__ . '/TwoStep.php';
        TwoStep::gate(Database::connection(), $user, true);   // decisions/0097
        return $user;
    }

    /**
     * Invalidates every OTHER active session for this user (see class
     * doc-comment on the session_version pattern). The current request's
     * own $_SESSION is NOT updated here — call this, then either log the
     * current session out too (email-revert case) or refresh
     * $_SESSION['session_version'] locally if this session should stay
     * valid (not currently used that way anywhere, but supported).
     */
    public static function bumpSessionVersion(PDO $pdo, int $userId): void
    {
        $pdo->prepare('UPDATE users SET session_version = session_version + 1, updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $userId]);
    }

    /**
     * Re-verifies the current password and, if correct, sets a new one.
     * Also bumps session_version (standard practice: a password change
     * should invalidate other active sessions), then refreshes the
     * CURRENT session's stored version so the user isn't logged out of
     * the session they just used to make this change.
     *
     * @throws RuntimeException if the current password is incorrect
     */
    public static function changeCurrentPassword(PDO $pdo, int $userId, string $currentPassword, string $newPassword): void
    {
        self::assertPasswordMeetsRequirements($newPassword);

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        if ($row === false || !password_verify($currentPassword, $row['password_hash'])) {
            throw new RuntimeException('Current password is incorrect.');
        }

        Database::transaction(function (PDO $pdo) use ($userId, $newPassword) {
            $pdo->prepare('UPDATE users SET password_hash = :hash, session_version = session_version + 1, updated_at = NOW() WHERE id = :id')
                ->execute(['hash' => self::hashPassword($newPassword), 'id' => $userId]);
        });
        try { require_once __DIR__ . '/TwoStep.php'; TwoStep::forgetDevices(Database::connection(), $userId); } catch (Throwable) {}   // a new password: every trusted browser asks again (decisions/0097)

        // Refresh this session's own version so the user stays logged in
        // on the device/browser they just used to change the password.
        $refreshed = $pdo->prepare('SELECT session_version FROM users WHERE id = :id');
        $refreshed->execute(['id' => $userId]);
        $_SESSION['session_version'] = (int) $refreshed->fetchColumn();
    }

    // ------------------------------------------------------------------
    // Password reset
    // ------------------------------------------------------------------

    /**
     * True when this account already has 3 or more password-reset links
     * issued in the last hour (the same hourly figure resend-confirmation.php
     * uses, decisions/0014). Counted from email_confirmations, so no new
     * table. Used by requestPasswordReset() to stop mail-bombing of one inbox.
     */
    private static function passwordResetCapReached(PDO $pdo, int $userId): bool
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM email_confirmations
             WHERE user_id = :user_id
               AND action_type = 'password_reset'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn() >= 3;
    }

    /**
     * Always appears to succeed to the caller, regardless of whether the
     * email exists — prevents account enumeration via the reset flow.
     * Returns the token only when a matching account was found, so the
     * calling endpoint can send the email; returns null otherwise (still
     * responds success to the client either way).
     *
     * At most 3 reset links per account per hour: at the cap this also
     * returns null, so a capped request is indistinguishable from an
     * unknown address (no enumeration).
     */
    public static function requestPasswordReset(string $email): ?string
    {
        $email = strtolower(trim($email));
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if ($user === false) {
            return null;
        }

        if (self::passwordResetCapReached($pdo, (int) $user['id'])) {
            return null;
        }

        return self::issueEmailConfirmation((int) $user['id'], 'password_reset', ttlMinutes: 30);
    }

    public static function resetPassword(string $token, string $newPassword): void
    {
        self::assertPasswordMeetsRequirements($newPassword);
        $userId = self::confirmEmailToken($token, 'password_reset');

        $pdo = Database::connection();
        $pdo->prepare('UPDATE users SET password_hash = :hash, session_version = session_version + 1, updated_at = NOW() WHERE id = :id')
            ->execute(['hash' => self::hashPassword($newPassword), 'id' => $userId]);
        try { require_once __DIR__ . '/TwoStep.php'; TwoStep::forgetDevices($pdo, $userId); } catch (Throwable) {}   // decisions/0097
        // session_version bump above now actually invalidates other active
        // sessions (Section 20.1's session_version mechanism, added after
        // this comment was originally written as a known gap) — the
        // person resetting a forgotten password isn't logged in anywhere,
        // so there's no "current session" to preserve here, unlike
        // Auth::changeCurrentPassword(). The client should call
        // /api/auth/login.php fresh afterward.
    }
}
