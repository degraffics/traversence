| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| api/auth/apple.php | failures inside SocialAuth::endpoint('apple') (SocialAuth.php not attached) | NOBODY (unseen in this file) | ALARM if Apple sign-in stops; else NOBODY | Failure path is delegated; route not visible here |
| api/auth/change-password.php | wrong method or CSRF | NOBODY (Response::requireMethod / requireCsrf) | NOBODY | Expected user or client error |
| api/auth/change-password.php | missing current or new password | NOBODY (422 validation_error) | NOBODY | Expected user error |
| api/auth/change-password.php | throttled | NOBODY (429, AuthThrottled catch) | NOBODY | Expected refusal |
| api/auth/change-password.php | DB error in AuthThrottle or Auth::changeCurrentPassword (PDOException is a RuntimeException) | NOBODY (caught line "catch RuntimeException" → 401 incorrect_password) | ALARM | DB outage shown as wrong password; live harm to member |
| api/auth/change-password.php | notification mail fails | NOBODY (error_log in catch Throwable) | TICKET | Notice only; password already changed; system fault that stays down |
| api/auth/email/confirm-change.php | wrong method or CSRF | NOBODY (requireMethod / requireCsrf) | NOBODY | Expected |
| api/auth/email/confirm-change.php | missing new_email or code | NOBODY (422) | NOBODY | Expected user error |
| api/auth/email/confirm-change.php | OTP wrong or expired, or DB error inside StepUpAuth::verify (RuntimeException → 400) | NOBODY (400 otp_verification_failed) | ALARM for DB error; NOBODY for wrong code | Split: outage masked as bad code |
| api/auth/email/confirm-change.php | email taken at commit, or PDOException in transaction (caught as RuntimeException → 409) | NOBODY (409 email_taken) | PULSE for taken; ALARM for DB error | Taken is a person's step; DB error masked |
| api/auth/email/confirm-change.php | notice mail to new or old address fails | NOBODY (error_log) | TICKET | Notice only; change already saved |
| api/auth/email/request-change.php | wrong method or CSRF, or missing or invalid fields | NOBODY (422 / requireCsrf) | NOBODY | Expected |
| api/auth/email/request-change.php | throttled | NOBODY (429) | NOBODY | Expected refusal |
| api/auth/email/request-change.php | wrong current password | NOBODY (401 incorrect_password) | NOBODY | Expected user error |
| api/auth/email/request-change.php | address already in use | NOBODY (409 email_taken) | NOBODY | Expected user error |
| api/auth/email/request-change.php | DB error on password SELECT or email check (uncaught, no try) | NOBODY (uncaught, no route shown) | ALARM | Blocks a member's change; live harm |
| api/auth/email/request-change.php | StepUpAuth::issue throws (500 otp_issue_failed) | NOBODY (error_log + Response::error) | ALARM | Stops the flow |
| api/auth/email/request-change.php | OTP mail fails (500 email_send_failed) | NOBODY (error_log + Response::error) | ALARM | Stops the flow; member can't verify |
| api/auth/email/revert.php | wrong method, missing token or email | NOBODY (422 / requireMethod) | NOBODY | Expected |
| api/auth/email/revert.php | unknown, used, or expired token | NOBODY (404 / 409 / 410) | NOBODY | Expected user error |
| api/auth/email/revert.php | metadata missing revert_to_email (500 malformed_token) | NOBODY (error_log + 500) | TICKET | Data fault that stays down |
| api/auth/email/revert.php | wrong confirm email | NOBODY (403 email_mismatch) | NOBODY | Expected; deliberate |
| api/auth/email/revert.php | revert target now used by another account (409 email_in_use) | NOBODY (error_log + 409) | PULSE | Account can't be restored; person must contact support |
| api/auth/email/revert.php | non-23000 PDOException in transaction | NOBODY (rethrown, uncaught) | ALARM | Compromised-account recovery blocked |
| api/auth/facebook.php | failures inside SocialAuth::endpoint('facebook') (not attached) | NOBODY (unseen) | ALARM if Facebook sign-in stops; else NOBODY | Failure path delegated |
| api/auth/google.php | GoogleAuth::enabled() false | NOBODY (redirect to login?google=off) | TICKET | Config fault that stays down |
| api/auth/google.php | Google token or keys fail, service unreachable (RuntimeException → redirect to login?google=error) | NOBODY (error_log + session error) | ALARM | Outside service down stops sign-in |
| api/auth/google.php | user cancels at Google (?error=) | NOBODY (redirect cancelled) | NOBODY | Expected user action |
| api/auth/google.php | non-RuntimeException escapes finish, finishIdToken or signIn | NOBODY (uncaught) | ALARM | Sign-in stops |
| api/auth/google.php | Connect-from-Privacy link fails | NOBODY (session flash) | NOBODY | Shown to person on page |
| api/auth/google.php | create() RuntimeException (409 google_signup_failed) | NOBODY (409) | NOBODY | Expected; message shown |
| api/auth/google.php | invite accept, age confirm, or consent save fails | NOBODY (error_log) | TICKET | Side step; sign-up completes |
| api/auth/google.php | missing or wrong JSON, age not 18+, region refuse or ask | NOBODY (400/422/451) | NOBODY | Expected |
| api/auth/login.php | wrong method or CSRF, missing email or password | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/login.php | captcha rejected | NOBODY (400 captcha) | NOBODY | Expected user error |
| api/auth/login.php | captcha service down (Captcha::verify throws) | NOBODY (400 captcha, same path) | ALARM | Outside service down stops sign-in |
| api/auth/login.php | throttled | NOBODY (429) | NOBODY | Expected refusal |
| api/auth/login.php | wrong password or no account | NOBODY (401 invalid_credentials) | NOBODY | Expected user error |
| api/auth/login.php | DB error inside attemptLogin (PDOException caught as RuntimeException → 401) | NOBODY (401 invalid_credentials) | ALARM | DB outage shown as wrong password |
| api/auth/login.php | AuthThrottle DB error (uncaught) | NOBODY (uncaught) | ALARM | Sign-in stops for everyone |
| api/auth/login.php | closing (4090) or unconfirmed (4030) | NOBODY (409 / 403) | NOBODY | Expected flow states |
| api/auth/logout.php | Auth::logout throws (uncaught) | NOBODY (uncaught) | TICKET | Session fault that stays down |
| api/auth/microsoft.php | failures inside SocialAuth::endpoint('microsoft') (not attached) | NOBODY (unseen) | ALARM if Microsoft sign-in stops; else NOBODY | Failure path delegated |
| api/auth/password/request-reset.php | wrong method or CSRF, missing email | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/password/request-reset.php | captcha rejected | NOBODY (400 captcha) | NOBODY | Expected user error |
| api/auth/password/request-reset.php | captcha service down | NOBODY (400 captcha, same path) | ALARM | Outside service stops reset |
| api/auth/password/request-reset.php | Auth::requestPasswordReset throws (uncaught) | NOBODY (uncaught) | ALARM | Reset flow stops |
| api/auth/password/request-reset.php | reset mail fails | NOBODY (error_log, same response) | ALARM | Member can't reset; live harm |
| api/auth/password/reset.php | wrong method or CSRF, missing token or password | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/password/reset.php | weak password (InvalidArgument 422) or invalid or expired token (RuntimeException 410) | NOBODY (422 / 410) | NOBODY | Expected user error |
| api/auth/password/reset.php | DB error inside resetPassword (masked as 410 invalid_token) | NOBODY (410 invalid_token) | ALARM | Outage shown as bad link |
| api/auth/register.php | wrong method or CSRF, missing fields, not 18+ | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/register.php | captcha rejected or service down | NOBODY (400 captcha) | NOBODY (rejected); ALARM (down) | Split by cause |
| api/auth/register.php | region ask or refuse | NOBODY (422 / 451) | NOBODY | Expected |
| api/auth/register.php | RegionGate::check throws (uncaught) | NOBODY (uncaught) | ALARM | Sign-up stops |
| api/auth/register.php | InvalidArgument 422 or RuntimeException 409 (email taken, generic) | NOBODY | NOBODY | Expected user error |
| api/auth/register.php | DB error inside Auth::register (PDOException caught as RuntimeException → 409) | NOBODY (409 registration_failed) | ALARM | Outage masked as registration failure |
| api/auth/register.php | invite accept, age confirm, consent, home save fails | NOBODY (error_log) | TICKET | Side step; account exists |
| api/auth/register.php | verification mail fails | NOBODY (error_log; 201 returned) | ALARM | New member can't verify; flow stops |
| api/auth/resend-confirmation.php | wrong method or CSRF, bad email | NOBODY (422 / requireCsrf) | NOBODY | Expected |
| api/auth/resend-confirmation.php | session or account cap (429) | NOBODY (429) | NOBODY | Expected refusal |
| api/auth/resend-confirmation.php | DB, issue or mail fails (caught Throwable, error_log) | NOBODY (error_log; generic success) | ALARM | Member can't get a link; flow stops |
| api/auth/session.php | wrong method | NOBODY (requireMethod) | NOBODY | Expected |
| api/auth/session.php | session_start fails (@-suppressed) | NOBODY (silent) | TICKET | Session fault that stays down |
| api/auth/session.php | Auth::currentUser throws (uncaught) | NOBODY (uncaught) | ALARM | Every signed-in page breaks |
| api/auth/session.php | home_location lookup fails | NOBODY (error_log; null) | TICKET | Degraded; page still works |
| api/auth/session.php | admin_access lookup fails | NOBODY (error_log; false) | TICKET | Degraded presentation only |
| api/auth/setup.php | wrong method or CSRF, no session or expired (401) | NOBODY (401 expired) | NOBODY | Expected |
| api/auth/setup.php | invalid country, ZIP, or too long | NOBODY (422) | NOBODY | Expected user error |
| api/auth/setup.php | country save PDOException (503 not_ready) | NOBODY (error_log + 503) | ALARM | Member's save fails; DB write down |
| api/auth/setup.php | cluster lookup PDOException | NOBODY (error_log) | TICKET | Search home area missing; system fault |
| api/auth/setup.php | Consent::set throws (uncaught) | NOBODY (uncaught) | TICKET | Choice not saved; system fault |
| api/auth/verify-email.php | wrong method or CSRF, missing token | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/verify-email.php | invalid or expired token (410) | NOBODY (410 invalid_token) | NOBODY | Expected user error |
| api/auth/verify-email.php | sign-in or lookup fails (error_log, still success) | NOBODY (error_log) | TICKET | Confirmed but not signed in; system fault |
| api/auth/verify-email.php | session_regenerate_id fails (uncaught in try, logged) | NOBODY (error_log) | TICKET | Session fault that stays down |