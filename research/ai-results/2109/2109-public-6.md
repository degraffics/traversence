| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| q.php | DB error loading business entity (PDO throws on prepare/execute) | NOBODY: uncaught, page errors out | ALARM | live site-wide page fault, visitor-facing |
| q.php | BusinessData::open or BizQuotes::byToken throws | NOBODY: caught, error_log('q.php: ...') | TICKET | system fault, page shows not-found, stays down |
| q.php | Mailer::send fails on approve/decline | NOBODY: caught, error_log('q.php tell:') | TICKET | owner not told; system fault that stays down |
| q.php | Approve/decline/proof write fails (non-InvalidArgument throwable) | NOBODY: not caught by InvalidArgumentException catch, uncaught | ALARM | money/customer flow stopped; trip if it blocks approval |
| q.php | CSRF mismatch / expired form | NOBODY: InvalidArgumentException shown to user | NOBODY | expected user error |
| q.php | Bad input (name too short, code invalid) | NOBODY: InvalidArgumentException shown | NOBODY | expected user error |
| q.php | BizFiles::forQuote fails | NOBODY: uncaught | TICKET | system fault, proof section breaks |
| q.php | Invalid token / unknown business | NOBODY: not-found page | NOBODY | expected user error |
| q.php | Customer's proof decision or approval needs a person to act | NOBODY | PULSE | the business must act on the answer |
| q-file.php (linked) | not in attached set | n/a | n/a | n/a |
| qr/cart.php | Checkout or payment API error (Go.go rejects) | NOBODY: error shown in TvAsk, no server log | ALARM | visitor money flow stops |
| qr/cart.php | QrIssue::cart or CartPlans::groups throws | NOBODY: swallowed (catch Throwable) | TICKET | cart count silently wrong; system fault |
| qr/cart.php | Plan/pack purchase fails after card taken | NOBODY: client error only | ALARM | money taken without codes; trip if it stops a flow |
| qr/cart.php | Promo or card-form errors | NOBODY: message shown | NOBODY | expected user error |
| qr/cart.php | Status fetch fails on load | NOBODY: "items.innerHTML" error text | ALARM | page unusable, visitor/member harm |
| qr/index.php | api/qr.php preview fails or network down | NOBODY: "Couldn't draw it" message | TICKET | system fault that stays down |
| qr/index.php | Logo upload fails (TvUpload) | NOBODY: TvAsk message | NOBODY | expected user error (size/type) |
| qr/index.php | Add to cart / create fails | NOBODY: TvAsk message | ALARM | money flow stops if persistent |
| qr/index.php | Fix save fails | NOBODY: TvAsk message | NOBODY | expected user error |
| qr/index.php | Dynamic code create fails | NOBODY: TvAsk message | NOBODY | expected user error (plan not active) |
| qr/index.php | bootstrap/QrIssue/page-shell include fails | NOBODY: fatal, uncaught | ALARM | site-wide page down |
| qr/manage.php | QrIssue::byToken or claim throws | NOBODY: uncaught | TICKET | system fault, codes unreachable |
| qr/manage.php | Waiting order never becomes paid (refresh fails) | NOBODY: retry in 15s, no record | PULSE | customer may need to confirm payment; then TICKET if system |
| qr/manage.php | Card form for pending order fails | NOBODY: Go.cardForm error | ALARM | payment blocked |
| qr/manage.php | Dynamic plan buy fails | NOBODY: TvAsk message | ALARM | money flow stops |
| qr/manage.php | Stats or switch on/off fails | NOBODY: TvAsk message | TICKET | system fault if persistent |
| qr/manage.php | Expired or wrong order link | NOBODY: banner | NOBODY | expected user error |
| register.php | tv_google_session or GoogleAuth::pending throws | NOBODY: uncaught fatal | ALARM | sign-up blocked site-wide for social |
| register.php | Captcha::widget or register API fails | NOBODY: status text shown | TICKET | system fault stays down |
| register.php | Registration API 5xx or network | NOBODY: "Something went wrong" | TICKET | system fault stays down |
| register.php | Wrong input, age not checked, ask_home | NOBODY: API error message | NOBODY | expected user error |
| register.php | Expired social sign-up | NOBODY: message shown | NOBODY | expected user error |
| reset-password.php | Session fetch fails (csrf) | NOBODY: JS catch, "Something went wrong" | TICKET | system fault stays down |
| reset-password.php | Reset API fails | NOBODY: status text | NOBODY | expected (bad or expired token) |
| reset-password.php | Token missing | NOBODY: message | NOBODY | expected user error |
| shop/domains.php | Roles::current throws | NOBODY: swallowed | TICKET | wrong account context; system fault |
| shop/domains.php | domains view fails | NOBODY: uncaught | TICKET | page down for members |
| shop/domains.php | Not signed in | NOBODY: sign-in prompt | NOBODY | expected user state |
| shop/index.php | Billing::allowance or Roles::current throws | NOBODY: swallowed (catch Throwable) | TICKET | shop shows wrong plan; system fault |
| shop/index.php | CartPlans::groups or QrIssue::cart throws | NOBODY: swallowed | TICKET | cart count wrong |
| shop/index.php | Add to cart (cart: link) fails | NOBODY: TvAsk message | ALARM | purchase flow stops |
| shop/index.php | Billing::ready false / DB down | NOBODY: page renders with empty plans | ALARM | sales blocked, live harm |
| sitemap.php | Staging check or DB error on count | NOBODY: swallowed (catch Throwable) | TICKET | sitemap silently empty; SEO fault stays down |
| sitemap.php | Listing query or ListingSafety throws | NOBODY: error_log in outer catch | TICKET | stays down |
| sitemap.php | Search lock on | NOBODY: empty index | NOBODY | intended behavior |
| stg-enter.php | Releases::verify fails / bad or expired link | NOBODY: 403 page | NOBODY | expected user/link error |
| stg-enter.php | Link reused (stg_bar_used insert fails) | NOBODY: "used already" message | NOBODY | expected user error; table failure would be TICKET |
| stg-enter.php | Test account lookup throws | NOBODY: error_log only | TICKET | staging fault, stays down |
| stg-enter.php | Own account not on staging | NOBODY: 403 page | NOBODY | expected for staging state |
| takedown.php | Takedowns::file throws unexpectedly | NOBODY: uncaught (only InvalidArgument/Runtime caught) | ALARM | takedown legal/safety request lost |
| takedown.php | Captcha verify fails | NOBODY: InvalidArgumentException message | NOBODY | expected user error |
| takedown.php | Describe or facts query fails | NOBODY: swallowed (facts) or uncaught (describe) | TICKET | page content fault |
| takedown.php | Bad form (expired csrf, missing reason) | NOBODY: message | NOBODY | expected user error |
| terms.php | LegalTexts::live throws | NOBODY: error_log only, falls back to draft text | TICKET | published terms wrong; legal text stays down |
| terms.php | tv_page_start or css fails | NOBODY: fatal | ALARM | site page down |
| trip/index.php | user/trips/trip.php fails (require) | NOBODY: fatal | ALARM | shared trip page down |
| two-step.php | TwoStep::send fails (email) | NOBODY: message shown | TICKET | staff can't sign in; stays down |
| two-step.php | TwoStep::check throws unexpected | NOBODY: message shown | TICKET | system fault stays down |
| two-step.php | Wrong or expired code | NOBODY: exception message | NOBODY | expected user error |
| two-step.php | Staff locked out (no code arrives) | NOBODY | PULSE | staff person must act; escalate to TICKET if repeated |
| vendor.php | Vendors::byLink or workOrders query throws | NOBODY: uncaught | TICKET | vendor page down, stays down |
| vendor.php | Vendors::emailLink fails | NOBODY: error_log, message shown | TICKET | stays down |
| vendor.php | Vendor new-link quota hit | NOBODY: message | NOBODY | expected limit |
| vendor.php | Expired or unknown link | NOBODY: 404/410 page | NOBODY | expected user error |
| verify-email.php | api/auth/verify-email.php fails (5xx or network) | NOBODY: fail() text shown | TICKET | system fault stays down |
| verify-email.php | setup.php save fails | NOBODY: TvAsk message | TICKET | consent not saved; system fault |
| verify-email.php | Expired or used token | NOBODY: fail() with Sign-in link | NOBODY | expected user error |
| verify-email.php | Questions flow skipped | NOBODY | NOBODY | intended |
| verify-listing.php | VerifyRequests::decide throws unexpectedly | NOBODY: uncaught (only InvalidArgument caught) | TICKET | verification stuck; system fault |
| verify-listing.php | VerifyRequests::open throws | NOBODY: uncaught | TICKET | page down |
| verify-listing.php | Invalid or used token | NOBODY: message | NOBODY | expected user error |
| verify-listing.php | Empty or missing note | NOBODY: message | NOBODY | expected user error |
| wo.php | WorkOrders::byToken or DB error | NOBODY: uncaught | ALARM | vendor page down, live work stopped |
| wo.php | Store::redirect or file read fails | NOBODY: 404 text "file isn't here" | TICKET | file missing; system fault stays down |
| wo.php | vendorMove fails (non-runtime) | NOBODY: error_log, message | ALARM | production handoff blocked |
| wo.php | Vendor new-link email fails | NOBODY: error_log, message | TICKET | stays down |
| wo.php | Expired or closed link | NOBODY: message and help box | NOBODY | expected user state |
| wo.php | Vendor cost not set (preview) | NOBODY: display text | PULSE | our team must set cost before send |