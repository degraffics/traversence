QUESTIONS:
- Need the staging-tables classification file app/lib/staging-tables.php carried (R14 requires the new auth_throttle table to be classed there in the same release); it was not given, so I cannot write an exact OLD block for it. Please add it as a file for the redraft.

PLAN:
Cannot produce CHANGES yet. Reason: the new table auth_throttle must be classed in app/lib/staging-tables.php in the same release (R14, decisions/0165 §3), or the zip check blocks the release. That file is not in the draftable set, and an edit needs an exact OLD block from it.

Intended design, so the redraft is quick once the file is carried:
- AuthThrottle (app/lib/AuthThrottle.php) with check(), fail(), clear() and cooldown(). Its table is keyed by a one-way HMAC of kind+key, with a count and window start, as decisions/0052.
- The limits become Thresholds::GATES keys (auth_login_email_max 8, auth_login_ip_max 30, auth_window_min 15, auth_pw_max 5, guest_code_tries 12, resend_cooldown_min 10, resend_day_max 5), each marked "Tier 4 to confirm". Because Thresholds.php is not in scope, the redraft needs it in FILES.
- Migration 755_auth_throttle.sql uses CREATE TABLE IF NOT EXISTS, which is safe to run twice.
- login.php: check before attemptLogin, fail on 401, clear on success, 429 'too_many'; drop the stale TODO.
- change-password.php and request-change.php: a shared 'pw' bucket per user id.
- GuestInquiries::byCode: replace gq_tries with AuthThrottle on IP hash plus code-hash prefix.
- ListingMessages::resendConfirm: cooldown per code and a per-address daily cap.
- leave.php: map throttle errors to 429.

Assumes: Thresholds::get($pdo, string $key) returns int|float for a 'number' gate (shown in the reference).
Assumes: Auth::attemptLogin throws RuntimeException on bad credentials (shown in the reference).
Assumes: Response::error(message, status, code, extra) accepts an extra array (shown in the reference).

FILES:

CHANGES:
