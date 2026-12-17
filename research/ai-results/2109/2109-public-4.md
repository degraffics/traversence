| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| index.php | DB error on stats query | NOBODY: catch → error_log (line "index.php stats") | NOBODY | page degrades to no stats; no visitor harm |
| index.php | Home groups/events/journeys/gallery/businesses query fails | NOBODY: error_log per block ("home groups/events/journeys/gallery/businesses") | TICKET | feed silently empty; system fault that stays down |
| index.php | Blocks::zone fails | NOBODY: error_log("home zone") | TICKET | editable zone missing; system fault |
| index.php | Stock library fails | NOBODY: error_log("home stock") | NOBODY | falls back to no photo; cosmetic |
| index.php | Acting bar / context switcher throws | NOBODY: error_log("acting bar") | TICKET | account bar lost on every page; repeats |
| index.php | Database::connection() fails entirely | NOBODY: caught per block, page renders empty | ALARM (trip) | whole site's data dark; stops visitor flow |
| join.php | Invite token invalid/expired | NOBODY: shows "isn't here" page | NOBODY | expected user error |
| join.php | Wrong password / passwords differ / missing checkbox | NOBODY: RuntimeException shown inline | NOBODY | expected user error |
| join.php | Auth::register or claim PDOException | NOBODY: error_log("join:") + generic message | TICKET | account creation failing repeatedly is a system fault |
| join.php | Clients::claim fails mid-flow | NOBODY: error_log only on PDOException | TICKET | person stuck, system fault; a person step may also apply (PULSE) |
| journeys/compose.php | Redirect | NOBODY | NOBODY | no failure path |
| journeys/index.php | Redirect | NOBODY | NOBODY | no failure path |
| journeys/suggested.php | Journey or guide place not found | NOBODY: 404 page | NOBODY | expected |
| journeys/suggested.php | Guides/JourneyPlan DB error (uncaught) | NOBODY: uncaught exception, 500 | TICKET | uncaught fault stays down |
| journeys/suggested.php | Engage bar/comments error | NOBODY | TICKET | page broken for visitors; system fault |
| journeys/view.php | Journeys not ready or not visible | NOBODY: 404 | NOBODY | expected |
| journeys/view.php | Journeys::view counter write fails | NOBODY | NOBODY | analytics only |
| journeys/view.php | Uncaught DB error in media/comments/listings | NOBODY: uncaught 500 | TICKET | page down; system fault |
| journeys/view.php | Links::resolve error | NOBODY: swallowed (catch Throwable) | NOBODY | degrades to plain text |
| listing/api/claim.php | Claims not ready | NOBODY: 503 response | TICKET | feature off; system fault if unexpected |
| listing/api/claim.php | Claim start/confirm/add_start SMTP send failure | NOBODY: 500 "couldn't send the email" + error_log | ALARM (trip if mail is down for all) | person cannot claim; repeated outside-service failure |
| listing/api/claim.php | Missing prerequisites (email, phone, age) | NOBODY: 428 with needs message | PULSE | person's step to take |
| listing/api/claim.php | Uncaught Throwable | NOBODY: error_log + 500 | TICKET | system fault stays down |
| listing/api/claim.php | Held claim / invalid input | NOBODY | NOBODY | expected user error |
| listing/api/evidence.php | Not owner / not signed in | NOBODY: 401/403 | NOBODY | expected |
| listing/api/evidence.php | Identity query fails (uncaught, only InvalidArgument caught) | NOBODY: uncaught 500 | TICKET | system fault |
| listing/api/leave.php | Messaging not ready | NOBODY: 503 | TICKET | feature off; system fault |
| listing/api/leave.php | Throttled | NOBODY: 429 | NOBODY | expected |
| listing/api/leave.php | Uncaught DB/mail error | NOBODY: uncaught 500 | TICKET | visitor's message lost; system fault |
| listing/api/referral/confirm.php | Invalid/expired/already confirmed token | NOBODY: 404/410/409 | NOBODY | expected |
| listing/api/referral/confirm.php | PDO error (uncaught) | NOBODY: uncaught 500 | TICKET | system fault |
| listing/api/update-metadata.php | Not owner, frozen, invalid field, too long | NOBODY: 403/423/422 | NOBODY | expected user error |
| listing/api/update-metadata.php | Claims::queueChange or writeField fails | NOBODY: uncaught 500 | TICKET | owner's edit lost; system fault |
| listing/api/verify/tier1.php | Retired endpoint | NOBODY: 410 | NOBODY | intentional |
| listing/api/vouch.php | Not owner / self-vouch / tier too low | NOBODY: 403/422 | NOBODY | expected |
| listing/api/vouch.php | Duplicate vouch | NOBODY: 409 | NOBODY | expected |
| listing/api/vouch.php | Verification::checkVoucherThreshold throws | NOBODY: uncaught 500 | TICKET | system fault |
| listing/businessportal.php | Not signed in | NOBODY: redirect to login | NOBODY | expected |
| listing/businessportal.php | Claims/Team query fails (uncaught) | NOBODY: uncaught 500 | TICKET | owner's portal down |
| listing/businessportal.php | Ask-hidden InvalidArgument | NOBODY: 422 | NOBODY | expected user error |
| listing/confirm-referral.php | Missing token / network error | NOBODY: client message | NOBODY | expected user error |
| listing/confirm-referral.php | Server returns error | NOBODY: client shows message | NOBODY | expected; API fault covered in confirm.php row |
| listing/confirm.php | Invalid/expired link | NOBODY: "link not working" page | NOBODY | expected; offers resend |
| listing/confirm.php | ListingMessages::confirm or askTeam throws | NOBODY: error_log("listing confirm help") + message | TICKET | guest messages stuck; system fault |
| listing/location.php | Listing not found | NOBODY: "isn't there" text | NOBODY | expected |
| listing/location.php | Pin/address save fails | NOBODY: JS error message from API | TICKET | server fault repeats; uncaught path in ListingLocation |
| listing/requests.php | Bad or missing token | NOBODY: "not complete" page | NOBODY | expected |
| listing/requests.php | Stop/resume/spam throws | NOBODY: error_log("listing requests page") + message | TICKET | system fault stays down |
| listing/requests.php | Spam report reaches Safety team | NOBODY (ListingMessages::reportSpam) | PULSE | a person (Safety) must decide |
| listing/view.php | Listing DB error | NOBODY: error_log, "could not load" page | ALARM (trip) | public listing page dark for visitors |
| listing/view.php | Session/ListingActions/Hours helpers throw (uncaught) | NOBODY: uncaught 500 | TICKET | system fault stays down |
| listing/view.php | Engage/journeys/shop/gallery/videos blocks | NOBODY: error_log per block | TICKET | section missing; repeated fault |
| listing/view.php | Listing not found / hidden | NOBODY: 404-style page | NOBODY | expected |
| listing/view.php | Closed/possibly-closed signal | NOBODY (banner) | NOBODY | content, not failure |
| login.php | Already signed in | NOBODY: redirect | NOBODY | expected |
| login.php | Wrong password / unconfirmed / closing account | NOBODY: inline message | NOBODY | expected user error |
| login.php | Network error or CSRF fetch fails (JS catch) | NOBODY: "Something went wrong" message | NOBODY | visitor can retry; server fault shows as ALARM on API side |
| login.php | Captcha widget fails to load | NOBODY | TICKET | sign-in blocked; system fault |
| login.php | Email send fails for check-your-email | NOBODY: resend message | ALARM (trip) | account creation and sign-in confirmations blocked for all |
| market/cart.php | Not signed in | NOBODY: redirect | NOBODY | expected |
| market/cart.php | Marketplace not ready | NOBODY: "Buying opens once…" | TICKET | feature off; system fault |
| market/cart.php | Item unavailable / sold out / qty limit | NOBODY: $why shown | NOBODY | expected |
| market/cart.php | Test purchase not allowed | NOBODY: $why | NOBODY | expected |
| market/cart.php | Gateway script fails to load | NOBODY: inline "didn't load" message | ALARM (trip) | payments down for a business |
| market/cart.php | Stripe/Square/mock_pay API error | NOBODY: TvAsk message | ALARM (trip) | live money path failing |
| market/cart.php | KindCheckout InvalidArgument (dates) | NOBODY: shown inline | NOBODY | expected user error |
| market/cart.php | Uncaught MarketCheckout error on page | NOBODY: uncaught 500 | ALARM (trip) | checkout dark; money flow |
| market/download.php | Token invalid, used up or expired | NOBODY: 404 page | NOBODY | expected |
| market/download.php | File missing from storage | NOBODY: 404 "ask the seller" | TICKET | paid goods unavailable; system fault |
| market/download.php | Store::redirect or KindCheckout::download throws | NOBODY: uncaught 500 | ALARM (trip) | paid buyers can't get what they bought |