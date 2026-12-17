| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| _errors/404.php | bootstrap or not-found render throws | NOBODY (uncaught; Apache default error page) | NOBODY | Visitor-facing fault with no caller; a site-wide render failure is caught by the business/other shutdown paths, not here. Consider TICKET if repeated. |
| ai/index.php | DB connection fails (Database::connection) | NOBODY (uncaught, outside try) | ALARM | Live harm: page down for members; stops the AI flow. |
| ai/index.php | AiAssist::ask throws non-validation error (AI provider down, DB) | NOBODY (catch, error_log 'ai assist:') | TICKET | System fault that stays down; the member sees a retry message. |
| ai/index.php | AiAssist::ask throws InvalidArgumentException (empty/too long ask, not on, no credits) | NOBODY (shown to user via tv_e) | NOBODY | Expected user error. |
| ai/index.php | Consent::set fails on turn_on | NOBODY (caught, generic message, error_log) | TICKET | System fault staying down blocks opt-in. |
| ai/index.php | Topics/Guides/Heritage/AiCredits read fails | NOBODY (uncaught on page load) | ALARM | Live page down for visitors/members; a trip if it blocks the page. |
| ai/index.php | CSRF mismatch on POST | NOBODY (silently ignored, no message) | NOBODY | Expected user error (stale form); add a visible message, no alarm. |
| ai/index.php | Header redirect after ask fails (headers already sent) | NOBODY (uncaught) | NOBODY | Rare; output-buffer issue, not a visitor harm. |
| business/api.php | Not signed in / not a business / bad path | NOBODY (Response::error 401/403/404, security log on 403) | NOBODY | Expected user error; the 403 is already a security log entry. |
| business/api.php | Role check fails (tv_biz_can refused) | NOBODY (Response::error 403) | NOBODY | Expected refusal by plan/role. |
| business/api.php | BusinessData::open throws (business DB unreachable) | NOBODY (caught as RuntimeException or Throwable → "Something went wrong", error_log line 'business api') | ALARM | Live harm: a business cannot run its tools; trip stops its data flow. |
| business/api.php | BusinessData::refused (wall refusal) | NOBODY (403 + security log) | NOBODY | Security event already logged; expected refusal by design. |
| business/api.php | Uncaught Throwable other than wall refusal | NOBODY (500 + error_log) | TICKET | System fault that stays down; no visitor page down. |
| business/api.php | Payment/checkout/marketplace/trust/policies action throws RuntimeException | NOBODY (422 response) | NOBODY | Expected user error (validation, plan limit). |
| business/api.php | Team/transfer/white_glove RuntimeException | NOBODY (Response::error) | NOBODY | Expected user error. |
| business/files.php | Not signed in or not a business role | NOBODY (401/403 exit) | NOBODY | Expected refusal. |
| business/files.php | BusinessData::open fails | NOBODY (uncaught) | ALARM | Business data unreachable; live harm to its team. |
| business/files.php | BizFiles::get/send throws (S3 down) | NOBODY (uncaught) | ALARM | Customer proofs/files unavailable; live harm to business and customers. |
| business/files.php | remove: InvalidArgumentException | NOBODY (Response::error) | NOBODY | Expected user error. |
| business/files.php | Remove: other Throwable | NOBODY (uncaught) | TICKET | System fault staying down. |
| business/index.php | require router.php fails | NOBODY (uncaught) | ALARM | Whole portal entry down for businesses. |
| business/pay-connect.php | Not signed in | NOBODY (302 to login) | NOBODY | Expected. |
| business/pay-connect.php | State mismatch (CSRF-like) | NOBODY (error_log SECURITY, flash message) | NOBODY | Security event already logged; expected refusal. |
| business/pay-connect.php | Provider OAuth error (user denies) | NOBODY (flash message) | NOBODY | Expected user action. |
| business/pay-connect.php | MarketPay::finishConnect or MarketCheckout::connect throws | NOBODY (error_log 'pay-connect', flash error) | PULSE | A person must retry/reconnect their Stripe or Square account. |
| business/pay-connect.php | MarketPay::available false (provider not configured) | NOBODY (flash message) | TICKET | System config fault staying down blocks all connections. |
| business/router.php | Shutdown fatal (E_ERROR etc.) | NOBODY (error_log + inline notice) | ALARM | Business page stopped mid-render for owners; live harm to portal users. |
| business/router.php | Business DB open fails | NOBODY (caught; error_log 'business portal', inline message) | ALARM | Business data unreachable for its team; trip stops tool flow. |
| business/router.php | Team::listingsOf / Roles calls throw | NOBODY (caught silently, empty list) | TICKET | System fault staying down hides businesses; no alarm. |
| business/router.php | Not on the team (no role) | NOBODY (403 page, security log) | NOBODY | Expected refusal. |
| business/router.php | Market 360 / other module render throws uncaught | NOBODY (uncaught; shutdown handler catches fatal) | ALARM | Portal page down for business owners. |
| business/router.php | Plan or role denies module | NOBODY (greyed page with reason) | NOBODY | Expected plan/role limit. |
| claim.php | ClaimS/VerifyRequests/AddBusiness lookups throw, claims not ready | NOBODY ("Claiming isn't switched on yet") | TICKET | System fault staying down blocks claiming; no visitor harm. |
| claim.php | Listing not found | NOBODY ("wasn't found" page) | NOBODY | Expected user error. |
| claim.php | Uncaught DB error in page render | NOBODY (uncaught) | ALARM | Public page down for visitors and claimants. |
| claim.php | PlaceScope::notABusiness throws | NOBODY (uncaught) | TICKET | System fault staying down. |
| claim.php | Not signed in | NOBODY (sign-in prompt) | NOBODY | Expected. |
| claim.php | Missing email/phone/age confirmation | NOBODY (inline form prompts) | NOBODY | Expected user error. |
| community/group.php | Community::ready or group() throws | NOBODY (caught, error_log 'group page', shows Group not found) | ALARM | Live harm: public group pages look missing to visitors. |
| community/group.php | Group not found / hidden | NOBODY (404 page) | NOBODY | Expected. |
| community/group.php | Admin check query fails | NOBODY (caught silently) | TICKET | System fault staying down; wrong permission view. |
| community/group.php | GroupGrowth::tags or parent lookup throws | NOBODY (uncaught when grow ready) | TICKET | System fault staying down; page partly broken. |
| community/group.php | Uncaught page error | NOBODY (uncaught) | ALARM | Public group page down. |
| community/index.php | Page shell fails | NOBODY (uncaught) | ALARM | Public community directory down. |
| community/index.php | Client JS fetch fails (API down) | NOBODY ("Not available yet." text) | ALARM | Visitors see no groups; live harm to discovery. |
| community/index.php | Start-group POST fails (API) | NOBODY (TvAsk.say "Couldn't reach the site") | NOBODY | Expected retry for user; API fault shows via alarm already. |
| community/index.php | Create group validation error | NOBODY (TvAsk.say error message) | NOBODY | Expected user error. |
| dashboard.php | Header redirect fails | NOBODY (uncaught) | NOBODY | Harmless legacy stub. |
| data-deletion.php | page-shell fails | NOBODY (uncaught) | ALARM | Public page required by Facebook; a compliance-link outage. |
| data-deletion.php | Query-string closed/done values | NOBODY (htmlspecialchars, truncated) | NOBODY | Expected; no failure path. |