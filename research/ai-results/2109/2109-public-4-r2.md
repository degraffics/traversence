| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| index.php | stats query DB error | NOBODY (catch, error_log) | NOBODY | page still renders without stats; not live harm |
| index.php | acting bar / context-switcher throws | NOBODY (catch, error_log 'acting bar') | TICKET | system fault, page keeps running; stays down until fixed |
| index.php | Community/LiveEvents/Journeys/Gallery/business feed query fails | NOBODY (catch, error_log 'home …') | TICKET | feed section silently empty while DB fails; system fault that stays down |
| index.php | Blocks::zone fails | NOBODY (catch, error_log 'home zone') | TICKET | system fault, zone missing until fixed |
| index.php | stock library fails | NOBODY (catch, error_log 'home stock') | NOBODY | degrades to invitation/icons; cosmetic |
| index.php | Database::connection() throws | NOBODY (caught, $hm_pdo = null) | ALARM | home page loses every live section; visitor harm, site down |
| join.php | invite lookup or Clients::get DB error | NOBODY (uncaught, page fails 500) | ALARM | visitor/client cannot claim place; live harm |
| join.php | invalid token | NOBODY (shows "isn't here") | NOBODY | expected user error |
| join.php | password mismatch, missing checkbox, existing account | NOBODY (RuntimeException shown) | NOBODY | expected user error |
| join.php | Auth::register / Clients::claim PDOException | NOBODY (error_log, generic message) | PULSE | a person must retry or ask for new invite; their step |
| join.php | CSRF expired | NOBODY (shown as message) | NOBODY | expected user error |
| journeys/compose.php | none found | NOBODY | NOBODY | no failure path in this file |
| journeys/index.php | none found | NOBODY | NOBODY | no failure path in this file |
| journeys/suggested.php | JourneyPlan/Guides lookup throws | NOBODY (uncaught 500) | TICKET | system fault on public page; stays down |
| journeys/suggested.php | journey missing or not live | NOBODY (404 page) | NOBODY | expected; not found |
| journeys/suggested.php | tv_count_item fails | NOBODY (uncaught) | NOBODY | counter only |
| journeys/view.php | Journeys::get/visible DB error | NOBODY (uncaught 500) | ALARM | published journey down for visitors; site harm |
| journeys/view.php | Journeys::view counter write fails | NOBODY (uncaught) | NOBODY | counter only |
| journeys/view.php | Links::resolve / GuideLinks fail | NOBODY (try/catch swallowed at Links; GuideLinks uncaught) | TICKET | page degrades, system fault stays down |
| journeys/view.php | not found / not visible | NOBODY (404) | NOBODY | expected |
| listing/api/claim.php | Claims not ready | NOBODY (503 to caller) | TICKET | feature off until migration run; system fault |
| listing/api/claim.php | needs (email, phone, age) | NOBODY (428 to caller) | PULSE | the person must confirm email/phone/age |
| listing/api/claim.php | InvalidArgumentException | NOBODY (422) | NOBODY | bad input |
| listing/api/claim.php | DomainException missing prerequisites | NOBODY (428 needs) | PULSE | person's step |
| listing/api/claim.php | Throwable (DB, SMTP) | NOBODY (error_log, 500 to caller) | TICKET | SMTP or DB fault stays down; live claims blocked |
| listing/api/claim.php | email resend 429 | NOBODY | NOBODY | expected throttle |
| listing/api/evidence.php | Identity/owner query DB error | NOBODY (uncaught 500) | TICKET | owner-only tool; system fault |
| listing/api/evidence.php | not owner / bad action | NOBODY (403/422) | NOBODY | expected user error |
| listing/api/leave.php | ListingMessages not ready | NOBODY (503) | TICKET | feature off; system fault |
| listing/api/leave.php | AuthThrottled | NOBODY (429) | NOBODY | expected throttle |
| listing/api/leave.php | InvalidArgumentException | NOBODY (422) | NOBODY | bad input |
| listing/api/leave.php | leave/reply DB or mail error (uncaught) | NOBODY (500) | TICKET | visitor's message lost, system fault |
| listing/api/referral/confirm.php | DB error on referral lookup/update | NOBODY (uncaught 500) | TICKET | referral flow broken, stays down |
| listing/api/referral/confirm.php | invalid, already confirmed, expired token | NOBODY (404/409/410) | NOBODY | expected user error |
| listing/api/update-metadata.php | DB error on owner query | NOBODY (uncaught 500) | TICKET | owner edits fail, system fault |
| listing/api/update-metadata.php | SearchIndex reindex throws | NOBODY (swallowed) | TICKET | search stale; system fault |
| listing/api/update-metadata.php | validation, frozen, forbidden | NOBODY (422/423/403) | NOBODY | expected user error |
| listing/api/verify/tier1.php | retired endpoint | NOBODY (410) | NOBODY | no failure path in this file |
| listing/api/vouch.php | DB error on voucher/target lookup | NOBODY (uncaught 500) | TICKET | vouching broken, system fault |
| listing/api/vouch.php | duplicate vouch PDOException | NOBODY (409) | NOBODY | expected |
| listing/api/vouch.php | validation/eligibility | NOBODY (403/409/422) | NOBODY | expected user error |
| listing/businessportal.php | Claims/Team/query DB error | NOBODY (uncaught 500) | TICKET | owner dashboard down; system fault |
| listing/businessportal.php | ask_hidden InvalidArgument | NOBODY (422) | NOBODY | bad input |
| listing/businessportal.php | not signed in | NOBODY (redirect to login) | NOBODY | expected |
| listing/confirm-referral.php | none found | NOBODY | NOBODY | no failure path in this file (client-side error text only) |
| listing/confirm.php | ListingMessages::confirm throws | NOBODY (uncaught) | TICKET | confirm page broken; system fault |
| listing/confirm.php | help form Throwable | NOBODY (error_log, message) | TICKET | team-request lost; system fault |
| listing/confirm.php | expired or bad link | NOBODY (shown) | NOBODY | expected user error |
| listing/location.php | ListingLocation::get DB error | NOBODY (uncaught 500) | TICKET | page down; system fault |
| listing/location.php | map tiles/Leaflet fail to load | NOBODY (client message) | NOBODY | visitor sees message; not system fault |
| listing/location.php | listing not found | NOBODY | NOBODY | expected |
| listing/requests.php | ListingMessages::fromToken DB error | NOBODY (uncaught) | TICKET | opt-out links broken; system fault |
| listing/requests.php | Throwable on stop/spam | NOBODY (error_log, message) | ALARM | a visitor's stop/spam request fails and mail keeps going; live harm to members |
| listing/requests.php | invalid token | NOBODY | NOBODY | expected user error |
| listing/view.php | main listing query error | NOBODY (caught, error_log, "could not load") | ALARM | public listing down for visitors; live harm |
| listing/view.php | SuggestionActions/ListingActions/Hours/Confidence errors | NOBODY (uncaught or swallowed) | TICKET | page partly broken; system fault |
| listing/view.php | session read failure | NOBODY (@session_start) | NOBODY | degrades to guest view |
| listing/view.php | not found / hidden | NOBODY | NOBODY | expected |
| login.php | tv_google_session / SignInLinks throws | NOBODY (uncaught) | TICKET | sign-in page broken; system fault |
| login.php | captcha/session fetch fails in JS | NOBODY (shows "Something went wrong") | ALARM | members cannot sign in; live harm |
| login.php | wrong password, unconfirmed, closing | NOBODY (API error shown) | NOBODY | expected user error |
| login.php | staff ID with no password | NOBODY (redirect) | NOBODY | expected |
| market/cart.php | MarketCheckout/KindCheckout DB error | NOBODY (uncaught 500) | ALARM | checkout down; money flow stopped |
| market/cart.php | KindCheckout InvalidArgument | NOBODY (kErr shown) | NOBODY | bad dates, expected |
| market/cart.php | gateway not connected / item not buyable | NOBODY (why shown) | NOBODY | expected |
| market/cart.php | not signed in | NOBODY (redirect) | NOBODY | expected |
| market/cart.php | payment script (Stripe/Square) fails to load | NOBODY (TvAsk message) | ALARM | buyers cannot pay; money harm |
| market/cart.php | market-pay.php post fails | NOBODY (message shown) | PULSE | buyer or seller must retry or act on the order |
| market/download.php | KindCheckout::download DB error | NOBODY (uncaught, 404 page) | TICKET | paid buyer cannot get file; system fault |
| market/download.php | file missing from storage | NOBODY (404 message "ask the seller") | PULSE | seller must re-upload the file; their step |
| market/download.php | expired or used-up link | NOBODY (404 why) | NOBODY | expected user error |