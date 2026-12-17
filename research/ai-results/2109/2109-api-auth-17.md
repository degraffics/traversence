| file | failure mode | today's route (call) | proposed route | why |
|---|---|---|---|---|
| apple.php, facebook.php, microsoft.php | provider or SocialAuth error (not in attached code) | NOBODY (delegated to SocialAuth::endpoint, not attached) | ALARM | sign-in outage stops members; verify in SocialAuth |
| change-password.php | wrong current password | NOBODY (Response::error 401) | NOBODY | expected user error |
| change-password.php | too many attempts (429) | NOBODY (AuthThrottle::check) | NOBODY | expected user error |
| change-password.php | missing input or weak password (422) | NOBODY (Response::error) | NOBODY | expected user error |
| change-password.php | DB error in AuthThrottle or changeCurrentPassword (uncaught) | NOBODY (uncaught; Database shutdown only if reached) | TICKET | system fault stays down |
| change-password.php | security notice email fails | NOBODY (error_log) | TICKET | security notice lost; system fault |
| email/request-change.php | wrong current password or throttled | NOBODY (Response::error) | NOBODY | expected user error |
| email/request-change.php | email already in use (409) | NOBODY (Response::error) | NOBODY | expected user error |
| email/request-change.php | DB error in password check or uniqueness query (uncaught) | NOBODY | TICKET | system fault stays down |
| email/request-change.php | StepUpAuth::issue fails (500) | NOBODY (error_log + 500) | TICKET | member blocked; system fault |
| email/request-change.php | OTP email send fails (500) | NOBODY (error_log + 500) | ALARM | member cannot finish the change |
| email/confirm-change.php | wrong or expired code (400) | NOBODY (Response::error) | NOBODY | expected user error |
| email/confirm-change.php | email taken at commit (409) | NOBODY (RuntimeException catch) | NOBODY | expected user error |
| email/confirm-change.php | DB error in transaction (uncaught) | NOBODY | TICKET | system fault stays down |
| email/confirm-change.php | new-address notice fails | NOBODY (error_log) | TICKET | notice lost; system fault |
| email/confirm-change.php | old-address revert notice fails | NOBODY (error_log) | ALARM | only undo path for a hijacked account |
| email/revert.php | unknown, used or expired token (404/409/410) | NOBODY (Response::error) | NOBODY | expected user error |
| email/revert.php | email mismatch (403) | NOBODY (Response::error) | NOBODY | expected user error |
| email/revert.php | malformed metadata (500) | NOBODY (error_log + 500) | TICKET | bad data row; system fault |
| email/revert.php | revert blocked by email conflict (409) | NOBODY (error_log + Response::error) | ALARM | compromised-account recovery failing |
| email/revert.php | DB error or non-23000 PDOException (rethrown) | NOBODY (uncaught) | ALARM | recovery path down |
| facebook/google/microsoft/apple (google.php) | Google disabled or keys missing | NOBODY (redirect to login?google=off) | TICKET | sign-in option down; system fault |
| google.php | Google unreachable or token rejected | NOBODY (RuntimeException → login flash) | ALARM | members cannot sign in via Google |
| google.php | SignInLinks::link fails | NOBODY (session flash) | NOBODY | expected user error (already linked) |
| google.php | GoogleAuth::create fails (409) | NOBODY (Response::error) | NOBODY | expected user error |
| google.php | RegionGate::check throws (uncaught) | NOBODY | TICKET | system fault |
| google.php | invite accept fails | NOBODY (error_log) | TICKET | member not linked to inviter |
| google.php | AgeGate or Consent save fails | NOBODY (error_log) | TICKET | compliance record missing |
| login.php | captcha provider down or verify fails (400) | NOBODY (Response::error) | ALARM | blocks every sign-in |
| login.php | missing input (422) or wrong password (401) | NOBODY (Response::error) | NOBODY | expected user error |
| login.php | throttled (429) | NOBODY (Response::error) | NOBODY | expected user error |
| login.php | unconfirmed (403) or closing account (409) | NOBODY (Response::error) | NOBODY | expected user error; page guides member |
| login.php | DB down or AuthThrottle DB error (uncaught) | NOBODY (Database shutdown only if reached) | ALARM | sign-in stops |
| logout.php | CSRF refused (requireCsrf) | NOBODY (Response::requireCsrf) | NOBODY | expected user error |
| logout.php | Auth::logout fails (uncaught) | NOBODY | TICKET | system fault |
| password/request-reset.php | captcha provider down (400) | NOBODY (Response::error) | ALARM | members cannot reset password |
| password/request-reset.php | empty email (422) | NOBODY (Response::error) | NOBODY | expected user error |
| password/request-reset.php | DB error in requestPasswordReset (uncaught) | NOBODY | ALARM | reset flow down |
| password/request-reset.php | reset email send fails | NOBODY (error_log) | ALARM | member locked out, silent |
| password/reset.php | invalid or expired token (410) | NOBODY (Response::error) | NOBODY | expected user error |
| password/reset.php | weak password (422) | NOBODY (Response::error) | NOBODY | expected user error |
| password/reset.php | DB error (uncaught) | NOBODY | ALARM | reset flow down |
| register.php | captcha provider down (400) | NOBODY (Response::error) | ALARM | blocks all sign-up |
| register.php | under 18 (422) or region refused (451) | NOBODY (Response::error) | NOBODY | policy refusal, expected |
| register.php | invalid input or duplicate email (409/422) | NOBODY (Response::error) | NOBODY | expected user error |
| register.php | DB error in Auth::register (uncaught) | NOBODY | ALARM | sign-up stops |
| register.php | verification email fails | NOBODY (error_log, "logged for follow-up") | ALARM | new member cannot verify |
| register.php | invite, age, consent or home_country save fails | NOBODY (error_log) | TICKET | record missing; system fault |
| resend-confirmation.php | invalid email (422) or session cap (429) | NOBODY (Response::error) | NOBODY | expected user error |
| resend-confirmation.php | DB or mail error (Throwable, error_log) | NOBODY (error_log; generic reply) | ALARM | member never gets link |
| session.php | DB error in Auth::currentUser (uncaught) | NOBODY | ALARM | session state broken site-wide |
| session.php | home_location or admin_access lookup fails | NOBODY (error_log, degrades) | TICKET | degraded; system fault |
| session.php | session_start fails (@-suppressed) | NOBODY (silent) | TICKET | system fault |
| setup.php | not signed in or expired (401) | NOBODY (Response::error) | NOBODY | expected user error |
| setup.php | invalid country or ZIP (422) | NOBODY (Response::error) | NOBODY | expected user error |
| setup.php | country save fails (503) | NOBODY (error_log + 503) | TICKET | answers not saved; system fault |
| setup.php | cluster lookup fails | NOBODY (error_log) | TICKET | home search scope missing |
| setup.php | Consent::set fails (uncaught) | NOBODY | TICKET | consent record missing |
| verify-email.php | blank or invalid token (410/422) | NOBODY (Response::error) | NOBODY | expected user error |
| verify-email.php | confirmEmailToken DB error (uncaught) | NOBODY | ALARM | verification stops |
| verify-email.php | auto sign-in or AccountDeletion check fails | NOBODY (error_log) | TICKET | member must sign in manually; system fault |