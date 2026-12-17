| file | failure mode | today's route (call or line) | proposed route | why |
|---|---|---|---|---|
| _errors/404.php | none found | NOBODY | NOBODY | no failure path in this file |
| _errors/404.php | bootstrap or tv_not_found() fatal | NOBODY (PHP fatal log) | TICKET | system fault that stays down |
| ai/index.php | Database::connection() fails (top of file) | NOBODY (uncaught fatal) | ALARM (trip) | site database down stops the page |
| ai/index.php | Topics/Guides/AiCredits/AiAssist::mine DB or read error (outside try) | NOBODY (uncaught) | ALARM (trip) | page can't load for members |
| ai/index.php | AiAssist::ask throws non-InvalidArgument (AI provider down) | NOBODY (catch Throwable, error_log) | TICKET | outside service down, stays down |
| ai/index.php | Consent::set fails on turn_on | NOBODY (catch Throwable, error_log) | TICKET | system fault that stays down |
| ai/index.php | AI Assist turned off / empty or over-long ask | NOBODY (InvalidArgumentException shown) | NOBODY | expected user error |
| ai/index.php | POST with bad CSRF token | NOBODY (POST ignored silently) | NOBODY | expected; form resubmits |
| ai/index.php | Credits used up or plan not funded | NOBODY (shown on page) | NOBODY | expected; plan step is the member's |
| ai/index.php | Signed out, or topic not found | NOBODY (page shows sign-in or list) | NOBODY | expected user state |
| business/api.php | Not signed in | NOBODY (401 reply) | NOBODY | expected auth refusal |
| business/api.php | Path not a business tool | NOBODY (404 reply) | NOBODY | expected user error |
| business/api.php | No role on business (wall) | NOBODY (log SECURITY, 403) | NOBODY | security refusal, logged |
| business/api.php | Bad JSON body or CSRF failure | NOBODY (Response::jsonBody / requireCsrf) | NOBODY | expected user error |
| business/api.php | Team/Clients RuntimeException or InvalidArgument | NOBODY (returned to caller) | NOBODY | expected user error |
| business/api.php | Role lacks quotes edit (quote_defaults) | NOBODY (403 reply) | NOBODY | expected refusal |
| business/api.php | checkout/marketplace/storefront/trust/policies: non-listed throwable (no outer catch in branch) | NOBODY (uncaught fatal) | ALARM (trip) | money and sales flow stops |
| business/api.php | BusinessData::open($id) fails (outer catch Throwable) | NOBODY (error_log, 500) | ALARM (trip) | business's data unreachable, stops all tools |
| business/api.php | Wall refused (BusinessData::refused) | NOBODY (log SECURITY, 403) | NOBODY | security refusal, logged |
| business/api.php | Tool throws other Throwable (outer catch) | NOBODY (error_log, 500) | TICKET | system fault that stays down |
| business/api.php | Audit::log fails on white_glove change | NOBODY (outer Throwable) | TICKET | audit trail broken, stays down |
| business/api.php | Tool file or tool key missing | NOBODY (404 reply) | TICKET | code fault, stays down |
| business/files.php | Not signed in | NOBODY (401 exit) | NOBODY | expected auth refusal |
| business/files.php | No role on business | NOBODY (log SECURITY, 403) | NOBODY | security refusal, logged |
| business/files.php | Quotes view/edit refused | NOBODY (403 exit or JSON error) | NOBODY | expected refusal |
| business/files.php | BusinessData::open($id) fails (uncaught) | NOBODY (uncaught fatal) | ALARM (trip) | customer files unreachable, stops the flow |
| business/files.php | BizFiles::get or send fails (S3 down) | NOBODY (uncaught fatal) | TICKET | outside service down, stays down |
| business/files.php | remove: Audit::log fails after removal | NOBODY (not caught by InvalidArgument catch) | TICKET | audit broken, stays down |
| business/files.php | remove: file not found or bad id | NOBODY (Response::error) | NOBODY | expected user error |
| business/files.php | GET for missing file | NOBODY (404 exit) | NOBODY | expected user error |
| business/files.php | Upload attempted here (POST multipart) | NOBODY (410 reply) | NOBODY | expected; uploads go through api/upload.php |
| business/index.php | none found | NOBODY | NOBODY | no failure path in this file |
| business/pay-connect.php | Not signed in | NOBODY (redirect to login) | NOBODY | expected auth refusal |
| business/pay-connect.php | State mismatch on callback | NOBODY (log SECURITY, flash) | NOBODY | security refusal, logged |
| business/pay-connect.php | Provider returned error to user | NOBODY (flash) | NOBODY | expected user choice |
| business/pay-connect.php | MarketPay::finishConnect fails (token exchange) | NOBODY (catch Throwable, error_log, flash) | TICKET | outside provider down, stays down |
| business/pay-connect.php | MarketCheckout::connect or upsert DB error | NOBODY (catch Throwable, flash) | TICKET | system fault that stays down |
| business/pay-connect.php | MarketPay::available false (provider not set up) | NOBODY (flash) | TICKET | config fault, stays down |
| business/pay-connect.php | Plan does not allow card checkout / no billing role | NOBODY (flash) | NOBODY | expected refusal |
| business/pay-connect.php | Database::connection() or tv_biz_context fails | NOBODY (uncaught) | ALARM (trip) | payments connection down |
| business/router.php | Fatal mid-page (shutdown handler) | NOBODY (log + echo notice; no Database/ControlLedger reach) | TICKET | page stops part way, stays down |
| business/router.php | Team::listingsOf throws | NOBODY (swallowed by catch {}) | TICKET | list silently empty |
| business/router.php | tv_biz_context DB error | NOBODY (uncaught) | ALARM (trip) | business portal can't open |
| business/router.php | Not signed in | NOBODY (redirect) | NOBODY | expected auth refusal |
| business/router.php | No role on business (403 page) | NOBODY (log SECURITY) | NOBODY | security refusal, logged |
| business/router.php | Module refused by plan or role | NOBODY (shown on page) | NOBODY | expected refusal |
| business/router.php | BusinessData::open fails | NOBODY (log, shows "can't be reached") | ALARM (trip) | business data unreachable, stops tools |
| business/router.php | Roles::setCurrent fails | NOBODY (swallowed) | TICKET | account menu marker wrong, stays down |
| business/router.php | Customers, BizFiles, ListingActions, PlatformCounts, SupportAccess, MemberPosts errors (swallowed or uncaught) | NOBODY (catch + error_log, or uncaught) | TICKET | counts or sections silently missing, stays down |
| business/router.php | Quote terms save or load error (catch) | NOBODY (error_log only) | TICKET | terms missing, stays down |
| business/router.php | Quote dispute packet not this business's | NOBODY (403/404 text) | NOBODY | expected refusal |
| claim.php | Database::connection() fails | NOBODY (uncaught) | ALARM (trip) | claiming and add flow stops |
| claim.php | Claims::ready false (not switched on) | NOBODY (message shown) | NOBODY | expected state |
| claim.php | Listing not found | NOBODY (message shown) | NOBODY | expected user error |
| claim.php | Claims::holding/mine/missing or PlaceScope::notABusiness DB error | NOBODY (uncaught) | TICKET | system fault, stays down |
| claim.php | ClientOrders::byToken or IntakeStager::leafCategories error | NOBODY (uncaught) | TICKET | system fault, stays down |
| claim.php | Not signed in | NOBODY (sign-in card) | NOBODY | expected auth refusal |
| claim.php | Claim held or taken by another | NOBODY (on-hold or taken card) | NOBODY | expected state, not an error |
| claim.php | Missing email, phone or age | NOBODY (prompts shown) | NOBODY | expected user error |
| claim.php | Document upload fails | NOBODY (handled by claim.js calls, not this file) | NOBODY | expected user error; API route is outside this file |
| community/group.php | Community::ready false | NOBODY (shows Group not found) | TICKET | feature down, stays down |
| community/group.php | Community::group throws | NOBODY (error_log, shows not found) | TICKET | system fault, stays down |
| community/group.php | Admin check DB error | NOBODY (swallowed by catch) | TICKET | admin tools silently hidden |
| community/group.php | Place lookup error | NOBODY (swallowed by catch) | TICKET | place link missing, stays down |
| community/group.php | GroupGrowth::tags, parent lookup, welcomePost DB error | NOBODY (uncaught) | TICKET | page section fails, stays down |
| community/group.php | tv_explore_hero or tv_engage_bar error | NOBODY (uncaught) | TICKET | page part fails, stays down |
| community/group.php | Group hidden or missing | NOBODY (404 page) | NOBODY | expected user state |
| community/group.php | Client fetch fails (charter, posts, join) | NOBODY ("Not available yet." or TvAsk message) | TICKET | API down, stays down |
| community/group.php | Join, post, report or help refused by the API | NOBODY (TvAsk message) | NOBODY | expected user error |
| community/index.php | Community index page or API fails (client) | NOBODY ("Not available yet.") | TICKET | feature down, stays down |
| community/index.php | Charter template fetch fails (silent return) | NOBODY (silent) | TICKET | form silently not filled |
| community/index.php | Create group refused by API | NOBODY (TvAsk message) | NOBODY | expected user error |
| community/index.php | Network failure on create | NOBODY ("Couldn't reach the site") | NOBODY | user can retry; no harm |
| community/index.php | Email not confirmed | NOBODY (notice shown) | NOBODY | expected user state |
| community/index.php | Not signed in | NOBODY (sign-in link) | NOBODY | expected auth refusal |
| community/index.php | tv_page_start render error | NOBODY (uncaught) | TICKET | system fault, stays down |
| dashboard.php | none found | NOBODY | NOBODY | no failure path beyond redirect |
| data-deletion.php | tv_page_start render error | NOBODY (uncaught) | TICKET | system fault, stays down |
| data-deletion.php | Bad or odd ?closed= or ?done= query | NOBODY (escaped, shown) | NOBODY | expected user input, no harm |