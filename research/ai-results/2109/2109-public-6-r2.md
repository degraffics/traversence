| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| q.php | DB connect/lookup of owner fails | NOBODY: Database::connection() uncaught in q.php, PHP fatal | ALARM | public page down for visitors |
| q.php | BusinessData::open or byToken throws | NOBODY: catch logs via error_log (q.php try block) | TICKET | system fault, page shows not-found, staying down |
| q.php | CSRF mismatch on POST | NOBODY: InvalidArgumentException caught, shown as $err | NOBODY | expected user error (expired form) |
| q.php | approve/decline/code input invalid | NOBODY: InvalidArgumentException caught (q.php catch) | NOBODY | expected user error |
| q.php | BizQuotes/BizFiles throws a non-InvalidArgument error | NOBODY: not caught by catch(InvalidArgumentException); fatal | ALARM | visitor's approval/payment flow stops |
| q.php | Mailer::send fails in $tell | NOBODY: caught, error_log only (q.php tell) | TICKET | business not told, system fault that stays down |
| q.php | proof/file decision write fails | NOBODY: not caught by InvalidArgumentException catch | ALARM | customer's approval lost, money-adjacent flow |
| q.php | APP_SECRET/DB_PASSWORD unset (csrf key fallback 'tv') | NOBODY: silent fallback | TICKET | weak key, system fault that stays down |
| qr/cart.php | QrIssue::cart or CartPlans::groups throws | NOBODY: swallowed by catch (Throwable) | ALARM | cart count/checkout blocked, money flow |
| qr/cart.php | Qr::TYPES / page-shell render fails | NOBODY: uncaught fatal | TICKET | page down, system fault |
| qr/cart.php | client checkout, pay or domain call fails (JS Go.go) | NOBODY: shown via TvAsk.say to the user | ALARM | payment failure on live money flow; route to ALARM if the API failure rate trips |
| qr/cart.php | not logged in, guest checkout | NOBODY: none, guest flow valid | NOBODY | expected |
| qr/index.php | QrIssue or go-codes render fails | NOBODY: uncaught fatal | TICKET | page down, system fault |
| qr/index.php | /api/qr.php preview fails (fetch catch) | NOBODY: msg shown "Couldn't draw it" | TICKET | system fault that stays down |
| qr/index.php | logo upload fails (TvUpload.send) | NOBODY: TvAsk.say to user | NOBODY | expected user error (too big, wrong type) |
| qr/index.php | free-limit or invalid input | NOBODY: API error message shown | NOBODY | expected user error |
| qr/manage.php | QrIssue::byToken or claim throws | NOBODY: uncaught fatal | ALARM | buyer cannot reach codes they paid for |
| qr/manage.php | Go.status() fails | NOBODY: shown in #go-mine text | TICKET | system fault stays down |
| qr/manage.php | refresh poll fails | NOBODY: retried every 15s, silent | TICKET | payment status stuck, system fault |
| qr/manage.php | expired or wrong order link | NOBODY: banner shown | NOBODY | expected user error |
| qr/manage.php | Dynamic QR list fails | NOBODY: planBox text shows error | TICKET | system fault stays down |
| register.php | tv_google_session or GoogleAuth::pending throws | NOBODY: uncaught fatal | ALARM | sign-up blocked for every new user |
| register.php | expired social sign-up | NOBODY: message shown | NOBODY | expected user error |
| register.php | register API returns error (bad password, age) | NOBODY: statusEl message | NOBODY | expected user error |
| register.php | Captcha::widget fails or network error | NOBODY: "Something went wrong" | TICKET | sign-up blocked, system fault |
| reset-password.php | session.php fetch fails | NOBODY: caught, generic message | TICKET | reset blocked, stays down |
| reset-password.php | reset token expired or invalid | NOBODY: API message shown | NOBODY | expected user error |
| reset-password.php | weak password | NOBODY: checklist shown | NOBODY | expected user error |
| shop/domains.php | Roles::current throws | NOBODY: swallowed (catch Throwable) | TICKET | falls back to member scope silently, system fault |
| shop/domains.php | tv_domains_view render fails | NOBODY: uncaught fatal | ALARM | domain sales page down |
| shop/domains.php | not signed in | NOBODY: login prompt shown | NOBODY | expected |
| shop/index.php | Billing::ready / allowance / CartPlans throws | NOBODY: swallowed (catch Throwable) | ALARM | plan prices and cart counts wrong, money flow |
| shop/index.php | QrIssue::cart throws | NOBODY: swallowed | ALARM | cart count wrong at checkout |
| shop/index.php | Billing::canManage/planPrice/oneMonthWhyNot throws | NOBODY: uncaught fatal | ALARM | Shop page down, sales lost |
| shop/index.php | tv_nonce or cart JS Go.go fails | NOBODY: TvAsk.say to user | ALARM | add-to-cart fails on live sales |
| sitemap.php | Staging::here or DB connect fails | NOBODY: uncaught fatal | TICKET | search indexing broken, stays down |
| sitemap.php | listing/guide/journey queries fail | NOBODY: caught, error_log (sitemap catch) | TICKET | partial sitemap, system fault stays down |
| sitemap.php | part unknown | NOBODY: empty urlset | NOBODY | expected user error |
| stg-enter.php | Releases::verify bad or expired link | NOBODY: fail() 403 page | NOBODY | expected user error |
| stg-enter.php | link already used (stg_bar_used insert) | NOBODY: fail() 403 | NOBODY | expected |
| stg-enter.php | DB error in TestAccounts or session | NOBODY: error_log only (catch) | TICKET | staging entry broken, staff-only, stays down |
| stg-enter.php | Database::readEnv / connection fails | NOBODY: uncaught fatal | TICKET | staging only, system fault |
| takedown.php | Takedowns::describe / facts query throws | NOBODY: swallowed (catch $e) | TICKET | takedown form broken, system fault |
| takedown.php | Captcha::verify fails | NOBODY: caught as RuntimeException, shown as message | NOBODY | expected user error |
| takedown.php | Takedowns::file DB failure | NOBODY: caught only InvalidArgument/RuntimeException; PDOException fatal | ALARM | a legal takedown request lost; safety/legal duty |
| takedown.php | CSRF expired | NOBODY: message shown | NOBODY | expected user error |
| terms.php | LegalTexts::live throws | NOBODY: error_log, falls back to draft text | TICKET | legal page shows draft text, system fault stays down |
| terms.php | tv_page_start render fails | NOBODY: uncaught fatal | ALARM | legal page down, EULA link for Intuit |
| trip/index.php | trip.php fails (includes its own handling) | NOBODY: uncaught; no handler here | TICKET | shared trip page down |
| two-step.php | TwoStep::send fails | NOBODY: error shown to staff | TICKET | staff sign-in blocked, stays down |
| two-step.php | TwoStep::check wrong code | NOBODY: exception message shown | NOBODY | expected user error |
| two-step.php | DB connection fails | NOBODY: uncaught fatal | ALARM | staff admin locked out |
| vendor.php | Vendors::byLink or workOrders throws | NOBODY: uncaught fatal | TICKET | vendor page down, system fault |
| vendor.php | new-link email fails | NOBODY: error_log, shown as generic | TICKET | vendor cannot get link, stays down |
| vendor.php | link expired or request limit reached | NOBODY: message shown | NOBODY | expected user error |
| verify-email.php | verify-email API fails (fetch catch) | NOBODY: fail() message shown | TICKET | verification blocked for users, stays down |
| verify-email.php | expired or used token | NOBODY: fail() message shown | NOBODY | expected user error |
| verify-listing.php | VerifyRequests::open throws | NOBODY: uncaught fatal | TICKET | admin verify link broken, stays down |
| verify-listing.php | decide with bad or expired token | NOBODY: InvalidArgumentException shown | NOBODY | expected user error |
| verify-listing.php | decide DB write fails | NOBODY: not caught (not InvalidArgument); fatal | TICKET | verification lost, admin must retry |
| wo.php | WorkOrders::byToken or DB fails | NOBODY: uncaught fatal | ALARM | vendor work order unreachable, production stops |
| wo.php | file download (Store::redirect) fails | NOBODY: 404 text shown | TICKET | file missing, stays down |
| wo.php | vendorMove DB failure | NOBODY: error_log, generic message | ALARM | vendor accept/ship state lost, production flow |
| wo.php | expired link or closed order | NOBODY: message and help box shown | NOBODY | expected user error |
| wo.php | renewLink email fails | NOBODY: error_log, generic message | TICKET | vendor cannot get new link |
| wo.php | CSRF expired on POST | NOBODY: message shown | NOBODY | expected user error |