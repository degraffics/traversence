<?php
// POST {email} -> {ok}: sends the confirmation link again (decisions/0014; Jason, 2026-11-05). Says the same whether or
// not the address has an account, and sends nothing for one that's already confirmed. At most 3 a session per hour,
// and at most 3 an hour per account (counted from the registration rows already in email_confirmations).
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/lib/Mailer.php';

/**
 * True when this account already has 3 or more 'registration' confirmation rows created in the last hour.
 * Counts what Auth::issueEmailConfirmation() already writes; no new table, no new Auth method.
 */
function resendAccountCapReached(PDO $pdo, int $userId): bool
{
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM email_confirmations
         WHERE user_id = ? AND action_type = 'registration' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
    );
    $st->execute([$userId]);
    return (int) $st->fetchColumn() >= 3;
}

Response::requireMethod('POST');
Response::requireCsrf();

$email = strtolower(trim((string) (Response::jsonBody()['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Response::error('Enter your email address.', 422, 'validation_error');
$t = array_values(array_filter((array) ($_SESSION['tv_resend'] ?? []), fn ($x) => (int) $x > time() - 3600));
if (count($t) >= 3) Response::error('We\'ve sent it a few times already. Check your spam folder, or try again in an hour.', 429, 'too_many');
$t[] = time(); $_SESSION['tv_resend'] = $t;

$said = 'If that address has an account waiting to be confirmed, we\'ve sent the link again. It works for 24 hours.';
try {
    $pdo = Database::connection();
    $st = $pdo->prepare('SELECT id, email_verified_at FROM users WHERE email = ? LIMIT 1'); $st->execute([$email]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if ($u && $u['email_verified_at'] === null && !resendAccountCapReached($pdo, (int) $u['id'])) {
        $token = Auth::issueEmailConfirmation((int) $u['id'], 'registration', 1440);
        $url = rtrim(getenv('APP_URL') ?: '', '/') . '/verify-email.php?token=' . urlencode($token);
        Mailer::send($email, 'Confirm your Traversence account',
            "Here's your link to confirm your email address:\n{$url}\n\nIt works for 24 hours. After it, two quick questions and you can sign in.\n\n"
            . "If you didn't create this account, you can ignore this email.");
    }
} catch (Throwable $e) { error_log('resend confirmation: ' . $e->getMessage()); }
Response::success(['message' => $said]);
