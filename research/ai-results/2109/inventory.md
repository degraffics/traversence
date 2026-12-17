# #2109 Incident inventory

Batches msgbatch_016UKy98XpwcFfhhpBDRDoQG (first pass), msgbatch_01ATmYEDZwZwBLtNim4REaNs (full paths), msgbatch_01YHY2Sxz3RNPxkwrHyjz9FD and msgbatch_0174mXi5R114PSzUMSxy6UPo and msgbatch_01GbQdswDS6G9cCT9KHveqFr (the files the first two cut off, and api/client-error.php added at Sync 19:37). Haiku on the Batch lane (tools/batch, --max-usd, ticket 2109), chunked by area (public, admin, user, api, api-auth, api-crawl, api-admin, api-video), about $0.29 in all. Read from the live mirror (traverse-3way-sync `sync-storage/`, every .php outside vendor/). Each answer file `2109-<area>-<n>*.md` beside this one is the model's raw table; each row's route reason is its last column.

**Coverage: 342 of 342 pages and endpoints, 1928 failure modes.** Every file has at least one row (a file with no failure path says 'none found').

| route | today | proposed |
|---|---|---|
| ALARM | 5 | 301 |
| TICKET | 1 | 799 |
| PULSE | 1 | 43 |
| NOBODY | 1919 | 784 |
| ? | 2 | 1 |

## Verified by code (CEO, 2026-12-17)

The batch read each file alone, so it misses one central route. `app/lib/Database.php`'s shutdown hook sends a 5xx or fatal error to `ControlSensor::note`. On the three critical duties' paths (search, sign-in, payments: `ControlSensor::PARTS`), 3 or more server errors in 5 minutes raise an ALARM. About 73 rows below are server errors on those paths and are ALARM today, not NOBODY. Server errors on every other path are noted nowhere, and handled failures (caught, logged, returned as JSON) reach no one. The independent verifier's 5 spot-checks of rows against the code all matched (move 17862).

## Gaps: no one hears today, should be routed (1136)

| file | failure mode | today | proposed | why |
|---|---|---|---|---|
| _errors/404.php | bootstrap or tv_not_found() fatal | NOBODY (PHP fatal log) | TICKET | system fault that stays down |
| admin/api.php | Control board start/shutdown/check fails with a real fault | NOBODY (catch InvalidArgumentException/RuntimeException returns error to caller) | PULSE (only if a person must act) / ALARM if it stops a flow | live harm is shown by the board; caller-only error hides fault |
| admin/api.php | Export/download (`readfile`) file missing | NOBODY (filesize/readfile warning, no handler) | TICKET | system fault, file absent |
| admin/api.php | Uncaught Throwable (DB down, code bug) | NOBODY (error_log + Response::error 500 at `catch (Throwable)`) | TICKET | system fault that stays down; log alone is not routed |
| admin/api/cards.php | Not staff / CardScan not ready | NOBODY (Response::error 403/503) | NOBODY (503 part → TICKET) | expected for 403; migration missing is a fault |
| admin/api/category-add.php | DB insert fails (PDOException) | NOBODY (uncaught, 500 by PHP) | TICKET | system fault, uncaught |
| admin/api/comms.php | Check/test sender fails (mail auth) | NOBODY (422 to caller, 'Check failed') | PULSE | a person must fix credentials; mail-route down |
| admin/api/comms.php | MS keys / mailbox read throws | NOBODY (catch Throwable, error_log, 500 to caller) | TICKET | system fault stays down |
| admin/api/comms.php | Notify::one / body fails after message | NOBODY (inside try, returns 500) | TICKET | system fault |
| admin/api/costs.php | Costing not ready | NOBODY (409) | TICKET | migration not run is a system fault |
| admin/api/costs.php | PDOException on save | NOBODY (error_log, 500) | TICKET | system fault stays down |
| admin/api/data.php | Edit log table missing (edit refused, log_missing) | NOBODY (500 to caller) | TICKET | edit-log down blocks all edits; a system fault that stays down |
| admin/api/env-setting.php | EnvSettings write fails (RuntimeException) | NOBODY (error_log, 409) | TICKET | .env not writable is a system fault that stays down |
| admin/api/env-setting.php | Name.com still refuses (act) | NOBODY (409 'still_refused') | PULSE | a person must act (name.com account) |
| admin/api/find.php | A list tool throws | NOBODY (catch Throwable, continue) | TICKET | a tool that keeps failing is hidden from search |
| admin/api/find.php | Decisions/FAQ file missing | NOBODY (@include, empty) | TICKET | a missing shipped file is a system fault |
| admin/api/find.php | SourceIndex read fails | NOBODY (error_log, swallowed) | TICKET | repeated silent loss of a search section |
| admin/api/listings-bulk.php | Unexpected Throwable | NOBODY (error_log, 500) | TICKET | system fault, no route |
| admin/api/move-files.php | Move batch throws | NOBODY (error_log, 500 to caller) | TICKET | files stuck on server; storage fault stays down |
| admin/api/move-files.php | Not admin / S3 not set up | NOBODY (403/409) | TICKET (S3 not set up is a fault) | stays down until keys added |
| admin/api/nexus.php | Non-validation RuntimeException or PDOException | NOBODY (uncaught, PHP 500) | TICKET | uncaught system fault |
| admin/api/nexus.php | Not staff / Nexus not ready / unknown action | NOBODY (403/409/422) | NOBODY (409 → TICKET) | expected; migration missing is a fault |
| admin/api/people.php | Access log write fails | NOBODY (Standing::logAccess, uncaught or 400) | TICKET | a failed audit log of member access is a fault; reveal should not proceed |
| admin/api/people.php | Not signed in / not staff / Standing not ready | NOBODY (401/403/503) | NOBODY (503 → TICKET) | expected; migration missing is a fault |
| admin/api/pulse.php | Daily report send throws | NOBODY (uncaught, PHP 500) | TICKET | report not sent: system fault |
| admin/api/pulse.php | Mailbox forward/block/case fails | NOBODY (422) | PULSE | a person's step to retry |
| admin/api/pulse.php | Not staff / CSRF / Pulse not ready | NOBODY (403/409) | NOBODY (409 → TICKET) | expected; migration missing is a fault |
| admin/api/pulse.php | Task send refused (mail paused) | NOBODY (RuntimeException → 422) | PULSE | a person must tell the teammate; mail path down |
| admin/api/pulse.php | Unexpected Throwable | NOBODY (uncaught) | TICKET | system fault, uncaught |
| admin/api/rebuild.php | Apply/undo throws Throwable | NOBODY (error_log, 500) | TICKET | a half-applied rebuild is live harm: ALARM |
| admin/api/rebuild.php | Not staff / Nexus not ready / no plan | NOBODY (403/503/422) | NOBODY (503 → TICKET) | expected; migration missing is a fault |
| admin/api/rebuild.php | Site read (Rebuild::read) fails or times out | NOBODY (422 invalid if InvalidArgument; Throwable → 500 to caller) | TICKET | external site down or timeout stays down |
| admin/api/sales.php | Not staff / Sales not ready | NOBODY (403/503) | NOBODY (503 → TICKET) | expected; migration missing is a fault |
| admin/api/sales.php | Unexpected Throwable | NOBODY (uncaught) | TICKET | system fault, uncaught |
| admin/api/vault-ext.php | Vault unexpected error (Throwable) | NOBODY (error_log, 500 to caller) | ALARM | vault is a money/credential store; a failing vault stops a flow |
| admin/api/vault.php | Code email send fails (Mailer) | NOBODY (uncaught or 500 to caller) | PULSE | the person cannot finish sign-in; they must retry or ask |
| admin/api/vault.php | Extension zip missing | NOBODY (404 HTML) | TICKET | shipped file absent: system fault |
| admin/api/vault.php | Unexpected Throwable | NOBODY (error_log, 500) | ALARM | vault down blocks staff access to credentials |
| admin/api/vendors.php | PDOException on save | NOBODY (error_log, 500) | TICKET | system fault stays down |
| admin/api/vendors.php | Vendor link email fails (emailLink) | NOBODY (uncaught Throwable → PHP 500) | TICKET | vendors not emailed: system fault |
| admin/auto-imports.php | Missing required file | NOBODY (page says 'Missing on the server') | TICKET | shipped file absent: system fault |
| admin/auto-imports.php | Suppress or quickApprove throws | NOBODY (caught Throwable, flash to user) | TICKET | publish pipeline fault shown only to one admin |
| admin/chamber-builder.php | Source add/save fails server-side | NOBODY (always returns success, nothing saved) | TICKET | silent fake success is a fault, route to Work queue |
| admin/claims.php | Claim action throws Throwable | NOBODY (error_log, flash 'Something went wrong') | PULSE | a claim a person must decide stays stuck |
| admin/claims.php | Claim document missing (streamDocument) | NOBODY (no handler) | TICKET | stored proof file absent |
| admin/claims.php | Claims not ready (migration missing) | NOBODY (page message) | TICKET | migration missing is a system fault |
| admin/client-order.php | Costing / VendorOrders / Clients calls throw on render | NOBODY: caught only for Clients auto-connect (error_log); others fatal to shutdown echo | TICKET | system fault that stays down |
| admin/client-order.php | GO Code issue (QrIssue::issueShort) fails on render | NOBODY: uncaught in page render; shutdown handler echoes message | TICKET | system fault; codes stay unissued |
| admin/client-order.php | QuickBooks call fails on invoice/payment/refund | NOBODY: QuickBooksPay errors bubble to catch, flashed | ALARM (trip) | money path; stops a flow |
| admin/client-order.php | QuickBooks read on page open fails | NOBODY: ClientOrders::readQuickBooks call not wrapped; fatal goes to shutdown handler (echo only) | ALARM (warning) | money visibility; shutdown handler shows page, no route |
| admin/client-order.php | client's complaint (problem feedback) unanswered | NOBODY: shown on page only | PULSE | a person's step: resolve the ticket |
| admin/client-order.php | migration not run (ClientOrders::ready false) | NOBODY: prints 'Run migration' message | TICKET | system fault that stays down |
| admin/client-order.php | older ClientOrders.php lib (method missing) | NOBODY: prints message on page | TICKET | deployment fault that stays down until fixed |
| admin/client-order.php | page fatal part way (uncaught exception/E_ERROR) | NOBODY: register_shutdown_function logs and echoes banner | TICKET | system fault; staff told on page but nothing routed |
| admin/client-order.php | payment record write fails | NOBODY: ClientOrders::recordPayment inside try, PDOException logged | ALARM (trip) | money stops being recorded; live money harm |
| admin/client-order.php | proof/file storage (S3) outage | NOBODY: upload error goes to browser only | TICKET | system fault that stays down; team must see it |
| admin/client-order.php | ready flag false (Products::ready) | NOBODY: page shows migration message | TICKET | system fault that stays down |
| admin/client-order.php | refund / credit request queued for Jason | NOBODY: Orders::requestRefund, flash only | PULSE | a person's step (Jason's OK) already routed via Pulse in lib; keep |
| admin/client-order.php | send email fails after link created | NOBODY: ClientOrders::$mailed false, RuntimeException flashed | ALARM (warning) | live client harm: client never gets order; ask person to resend. Also PULSE step for team (copy link) |
| admin/client-order.php | work order created but vendor email not sent (outside_wo) | NOBODY: RuntimeException rethrown with 'order is processed' message | PULSE | person must send work order |
| admin/client-order.php | work order vendor email fails | NOBODY: WorkOrders::tellVendor sets _unsent, shown as notice with Send again | PULSE | a person must press Send again; expected |
| admin/cluster-tools.php | Census fetch/parse/apply throws (pop_census) | NOBODY (catch Throwable → $notice) | ALARM | population feed failing affects place pages; trip only if it stops a flow |
| admin/cluster-tools.php | CrawlQueue::seed or Subgroups::scan throws (non-InvalidArgument) | NOBODY (uncaught in c_ block → exception handler) | TICKET | system fault that stays down |
| admin/cluster-tools.php | Place profile import throws (pp_import) | NOBODY (catch Throwable → $notice) | TICKET | system fault that stays down |
| admin/cluster-tools.php | Recluster apply throws mid-merge (recluster_apply) | NOBODY (catch Throwable → $notice) | TICKET | data-moving fault; the merge needs a person |
| admin/cluster-tools.php | Suspect-ZIP query fails (PDO) | NOBODY (exception handler) | TICKET | system fault |
| admin/cluster-tools.php | Uncaught exception on page | NOBODY (set_exception_handler echoes message only) | TICKET | system fault that stays down |
| admin/content-template.php | Claude/AI call fails during Try it | NOBODY (error_log; flash) | ALARM | AI feature down blocks guide writing; trip if it stops the guide job |
| admin/content-template.php | Guides::tryTemplate / Preview throws PDOException or other Throwable | NOBODY (error_log only, flash "That didn't work") | TICKET | system fault; logged only today |
| admin/crawler-review.php | Geocoder::setPoint or SearchIndex failure | NOBODY (SearchIndex swallowed; Geocoder uncaught) | TICKET | system fault |
| admin/crawler-review.php | Other Throwable in POST switch (not caught; only InvalidArgumentException) | NOBODY (uncaught → exception path) | TICKET | system fault |
| admin/crawler-review.php | Review pass AutoImport::advance throws | NOBODY (error_log 'review pass') | TICKET | system fault that stays down |
| admin/crawler-review.php | Suggestions/Sources/Tags query failure | NOBODY (catch Throwable silently for stagedTotal) | TICKET | silent swallow hides a stuck count |
| admin/crawler.php | Bulk NPI/IRS/Recreation load stuck | NOBODY (text "loading now or stopped") | TICKET | system fault that stays down |
| admin/crawler.php | Retry-failed requeue throws | NOBODY (catch Throwable → 0) | TICKET | silent swallow; failed jobs stay failed |
| admin/crawler.php | Stats/queries fail (one() returns null) | NOBODY (swallowed, shows zeros or "not yet") | TICKET | worker status may be wrong with no signal |
| admin/crawler.php | Worker not heard from (stale heartbeat) | NOBODY (page text "Quiet" + fix steps only) | ALARM | crawler down is a system fault that stops flows; unverified whether ControlAlarms already raises it |
| admin/ecommerce.php | Checkout/QuickBooks check fails (checkQuickBooks) | NOBODY (flash) | ALARM | money path; QuickBooks down can stop orders |
| admin/ecommerce.php | billing_tick.json missing or stale | NOBODY (page text "hasn't run yet") | ALARM | renewals and dunning stop: money |
| admin/experiences.php | Experiences::review / suggest throws non-InvalidArgument | NOBODY (uncaught → exception) | TICKET | system fault |
| admin/geocode.php | Geocoder Throwable | NOBODY (error_log, generic message) | TICKET | system fault |
| admin/geocode.php | Geocoder::run RuntimeException (Census down) | NOBODY (JSON error to page, log none) | TICKET | outside service down, stays down; map points stop |
| admin/guide-edit.php | AI unavailable: AiClient::allow refused | NOBODY (page text "Not written now", job retries) | ALARM | AI off or capped; live guides stop being written |
| admin/guide-edit.php | Draft write throws non-Runtime (PDOException or AI failure) | NOBODY (error_log; generic flash) | TICKET | system fault; AI down case covered by ALARM below |
| admin/guide-edit.php | Guide link/find job throws | NOBODY (flash error) | TICKET | system fault |
| admin/helper.php | Helper::approveGroup / doRecommended / act throws Throwable | NOBODY (error_log; note text) | TICKET | system fault; leaves items stuck |
| admin/helper.php | Helper::queues or staged query fails (uncaught) | NOBODY (exception page) | TICKET | system fault |
| admin/how-guides.php | Database::connection() throws | NOBODY (uncaught, PHP error log) | TICKET | System fault that stays down |
| admin/how-guides.php | HowGuides::ready false (migration not run) | NOBODY ("Not set up yet" card) | TICKET | Setup fault stays down |
| admin/how-guides.php | HowGuides::refresh or other non-InvalidArgument error | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Applied-from-evidence list or stats throw | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Batch build (do=build) throws, JSON returned | NOBODY (client shows "Stopped", retry) | TICKET | Repeats until fixed |
| admin/identities.php | Conflict/reach list query fails (catch) | NOBODY (error_log only) | TICKET | Staff lists silently empty |
| admin/identities.php | Identity::build/card/record throws | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Identity::ready false (migration not run) | NOBODY ("Not set up yet" card) | TICKET | Setup fault stays down |
| admin/identities.php | IdentityJobs::look/queue throws | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Search query fails (try/catch) | NOBODY (error_log only, "identities search") | TICKET | Search stays broken, not seen |
| admin/index.php | require of router.php fails | NOBODY (PHP fatal) | TICKET | Deploy/file fault stays down |
| admin/insights.php | "Waiting for you" counts throw | NOBODY (swallowed, return) | TICKET | Hides what needs a person |
| admin/insights.php | Daily/top/total queries throw (uncaught) | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/insights.php | PlatformCounts::ready false (migration) | NOBODY (shows note) | TICKET | Setup fault stays down |
| admin/insights.php | Trips::resolve / pulled data fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/insights.php | count_me markBrowser throws | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/insights.php | names() label lookup throws | NOBODY (swallowed, catch Throwable) | TICKET | Silent wrong labels |
| admin/journeys.php | Journeys::ready false (migration) | NOBODY (red note) | TICKET | Setup fault stays down |
| admin/journeys.php | Journeys::setHidden/setEditorial throws (non-Invalid) | NOBODY (uncaught, 500) | ALARM | A hide that fails leaves harmful journey public |
| admin/journeys.php | Manage list / counts query fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/journeys.php | Trips::hideGuide throws | NOBODY (uncaught) | ALARM | Failed hide leaves guide public |
| admin/landmarks.php | Landmarks::add throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/landmarks.php | Landmarks::ready false (migration) | NOBODY (503 page) | TICKET | Setup fault stays down |
| admin/landmarks.php | SearchIndex::refreshLandmark after approve/add fails | NOBODY (error_log only) | TICKET | Stale search, no live harm |
| admin/landmarks.php | SearchIndex::refreshLandmark after hide fails | NOBODY (error_log only) | ALARM | Hidden place still in search |
| admin/landmarks.php | queue/counts/status query fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/landmarks.php | review() hide throws | NOBODY (uncaught) | ALARM | Sensitive place stays shown |
| admin/listing-add.php | AddBusiness::create throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-add.php | Duplicate found, not forced | NOBODY (shows "Already listed?") | PULSE | A person must decide duplicate |
| admin/listing-add.php | IdentityJobs::look throws | NOBODY (error_log, listing still created) | TICKET | Lookup never runs, no live harm |
| admin/listing-edit.php | Aliases::set or office_address write fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-edit.php | Hide: IntakeStager::setSuppressed throws | NOBODY (uncaught) | ALARM | Listing stays visible after Remove |
| admin/listing-edit.php | Hide: SearchIndex::indexListings fails | NOBODY (swallowed, catch Throwable) | ALARM | Removed listing still in search |
| admin/listing-edit.php | Leaflet CDN down (map won't load) | NOBODY (no handler) | TICKET | Outside service down |
| admin/listing-edit.php | ListingCategories::set fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-edit.php | Mark closed: SuggestionActions::markClosed throws | NOBODY (uncaught) | ALARM | Closed business shows as open |
| admin/listing-edit.php | Nexus fetch fails in page | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-intake.php | Crawl API fails or times out (client) | NOBODY (red text in status) | TICKET | Crawler fault stays down |
| admin/listing-intake.php | Merge or approve save fails after partial write | NOBODY (error beside buttons) | ALARM | Partial merge can hide live data |
| admin/listing-new.php | AddBusiness::fromSuggestion throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listings.php | AutoImport::exhausted loop fails | NOBODY (swallowed) | TICKET | "Need you" count reads 0 |
| admin/listings.php | Bulk merge/nexus API fails after partial write | NOBODY (popup error) | ALARM | Hidden listings with no links |
| admin/listings.php | Count query $q() fails | NOBODY (swallowed, returns 0) | TICKET | Shows 0 for real problems |
| admin/listings.php | Embedded tool iframe fails to load | NOBODY (blank section) | TICKET | Tool down stays down |
| admin/listings.php | find-listing API fails | NOBODY (empty results, no message) | TICKET | Search broken, not reported |
| admin/listings.php | session.php CSRF fetch fails | NOBODY (bulk action errors) | TICKET | System fault stays down |
| admin/listings.php | tv_admin_counts throws | NOBODY (swallowed, counts empty) | TICKET | Dashboard shows zeros silently |
| admin/login.php | Code email fails to send (checkPassword mail_error) | NOBODY (shown on page) | TICKET | Mail outage locks staff out |
| admin/login.php | Other Throwable in sign-in | NOBODY (error_log, generic message) | TICKET | System fault stays down |
| admin/login.php | StaffLogin::ready false (migration) | NOBODY (message on page) | TICKET | Setup fault stays down |
| admin/login.php | StaffMailHelp::request throws | NOBODY (generic message, error_log) | TICKET | Request lost, system fault |
| admin/logs.php | Log query fails (catch Throwable) | NOBODY (swallowed, shows "Nothing logged") | TICKET | Unreadable log looks empty |
| admin/manifest.php | Orders/Shipments queries throw | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/nations.php | Nations::ready false (migration) | NOBODY (503 page) | TICKET | Setup fault stays down |
| admin/nations.php | Nations::save throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/nations.php | Open-places query fails (catch PDOException) | NOBODY (swallowed, counts missing) | TICKET | Silent wrong counts |
| admin/nexus.php | DB error on Nexus::create/update/remove (PDOException, not InvalidArgumentException) | NOBODY: catch only InvalidArgumentException, uncaught, PHP error page | TICKET | system fault, stays down; not a visitor-facing flow |
| admin/nexus.php | IntakeStager::existingListing fails for ?from= | NOBODY: uncaught | TICKET | system fault |
| admin/nexus.php | Nexus::get / Nexus::members / suggestions DB failure on page load | NOBODY: no try, uncaught | TICKET | system fault, page stays down |
| admin/order.php | Orders::requestRefund/requestCredit queueing fails | NOBODY: caught, flash | PULSE | a person must act (Jason's OK) once queued; failure needs his step |
| admin/order.php | QuickBooks check fails (ClientOrders::fromQuickBooks / QuickBooksPay::paid) | NOBODY: caught, flash | ALARM | money state unknown; stops payment flow |
| admin/order.php | Work order cancel fails (Throwable inside stop_wo loop) | NOBODY: appended to message | TICKET | vendor not notified; system fault, stays down |
| admin/order.php | payment/refund/chargeback action throws (catch Throwable, line `catch (Throwable $ex)`) | NOBODY: flash error only | ALARM | refund or money action failing is money harm; trip if it stops the flow |
| admin/people.php | People & roles API/team load fails in browser (fetch error) | NOBODY: shows message in box | TICKET | system fault stays down |
| admin/people.php | Standing::tick / board throws on page load | NOBODY: uncaught | TICKET | system fault |
| admin/products.php | Products::save PDOException (not RuntimeException) | NOBODY: uncaught 500 | TICKET | system fault |
| admin/promotions.php | CSV export (leadCodes) fails | NOBODY: uncaught | TICKET | system fault |
| admin/promotions.php | Promotions::issueGoCode / kitScan / kitGrantTrial fails | NOBODY: flash, PDOException logged only (error_log) | TICKET | system fault; PDO errors swallowed to log |
| admin/promotions.php | kit page leave-behind QR (Promotions::kitLeave) fails | NOBODY: uncaught, 500 | TICKET | system fault |
| admin/quickbooks.php | QuickBooks connect callback fails (QuickBooksPay::connect throws) | NOBODY: flash error only | ALARM | payments cannot be taken; stops buying flow |
| admin/quickbooks.php | log file unreadable / mask errors | NOBODY: silent | TICKET | system fault, stays down |
| admin/quickbooks.php | mode switch (setMode) fails | NOBODY: flash | ALARM | switching checkout mode is live payment path |
| admin/quickbooks.php | monthly stats query fails | NOBODY: error_log only (Throwable swallowed) | TICKET | swallowed system fault |
| admin/quickbooks.php | stillConnected / disconnect check fails | NOBODY: flash | ALARM | money connection state unknown |
| admin/rebuild.php | IntakeStager::existingListing or Nexus::get fails | NOBODY: uncaught | TICKET | system fault |
| admin/rebuild.php | Rebuild API read/apply fails | NOBODY: JS shows message | TICKET | system fault stays down; apply partial needs a person (PULSE if partial) |
| admin/recreation.php | RecBulk::search fails | NOBODY: uncaught | TICKET | system fault |
| admin/recreation.php | RecBulk::setHidden fails | NOBODY: uncaught | TICKET | system fault |
| admin/reports.php | Reports::decide throws PDOException | NOBODY: uncaught (only InvalidArgumentException caught) | TICKET | system fault; reports stay unhandled |
| admin/reports.php | Reports::open fails | NOBODY: uncaught | TICKET | system fault |
| admin/resource-guides.php | ResourceGuides::check fails (outside source down) | NOBODY: flash "not found" | TICKET | outside service down, stays down |
| admin/resource-guides.php | saveEntry/check/delete throws Throwable | NOBODY: logged error_log, flash | TICKET | system fault swallowed to log |
| admin/review-item.php | Identity::card / freshMatch fails | NOBODY: caught Throwable, silent | TICKET | swallowed system fault |
| admin/review-item.php | fillGaps/approve/reject throws non-InvalidArgument | NOBODY: uncaught | TICKET | system fault |
| admin/router.php | Workflow::seed fails on every load | NOBODY: uncaught | TICKET | system fault |
| admin/router.php | item page include fails | NOBODY: uncaught | TICKET | system fault |
| admin/router.php | tv_admin_board_light query fails | NOBODY: caught Throwable, returns '' | ALARM | board light hides trips; the control board itself is the alarm surface |
| admin/safety.php | Standing::tick / board fails | NOBODY: uncaught | TICKET | system fault; hides reviews needing decision |
| admin/safety.php | people.php lift/uphold fetch fails | NOBODY: TvAsk.say message | PULSE | a person's decision did not save; they must retry |
| admin/safety.php | tv_admin_counts throws | NOBODY: caught, zero counts | TICKET | swallowed system fault |
| admin/sales.php | Sales::funnel / ready fails | NOBODY: uncaught | TICKET | system fault |
| admin/sales.php | duplicate prospect found on add | NOBODY: shows match list | PULSE | a person decides same vs different |
| admin/search-demand.php | CrawlTargets::queue fails with non-InvalidArgument | NOBODY: uncaught | TICKET | system fault |
| admin/search-demand.php | SearchDemand::funnel / lacking query fails | NOBODY: uncaught | TICKET | system fault |
| admin/search-index.php | batch build throws | NOBODY: Response::error to JS, error_log | TICKET | search index stays stale, system fault |
| admin/search-learning.php | Learning::run throws | NOBODY: Throwable caught, flash | TICKET | system fault, stays down |
| admin/search-learning.php | q1 queries fail | NOBODY: caught, empty list | TICKET | swallowed system fault |
| admin/search-misses.php | CategoryAlso::set RuntimeException | NOBODY: `Response::error(...503)` | TICKET | setup gap stays down |
| admin/search-misses.php | DB connection fails at top | NOBODY: `Database::connection()` uncaught, PHP fatal | TICKET | system fault, stays down |
| admin/search-misses.php | SearchDrafts::refresh or approve fails | NOBODY: falls to generic Throwable catch | TICKET | nightly drafts failing silently |
| admin/search-misses.php | Suggestion flags migration missing | NOBODY: `Response::error(...503)` | TICKET | setup gap stays down |
| admin/search-misses.php | `search_outcomes` missing on page | NOBODY: `$ready=false`, page note only | TICKET | setup gap stays down |
| admin/search-misses.php | counts or area query fails on page | NOBODY: `$err` shown, `error_log` | TICKET | page left blank |
| admin/search-misses.php | editor Throwable (any `do`) | NOBODY: `error_log` + 500 in outer catch | TICKET | unexpected fault, must be seen |
| admin/search-misses.php | meaning/frame/rule write fails | NOBODY: generic Throwable catch | TICKET | system fault |
| admin/search-misses.php | meanings / senses / edits / drafts / category_terms migration missing | NOBODY: 503 `not_configured` | TICKET | setup gap stays down |
| admin/search-misses.php | sit_test: search_terms read fails | NOBODY: `catch (Throwable) {}` swallows | TICKET | silent read loss |
| admin/search-misses.php | situation save or publish DB error | NOBODY: generic Throwable catch | TICKET | system fault |
| admin/search-oversight.php | DB read fails in `$q1` helper | NOBODY: `catch (Throwable) { return []; }` | TICKET | empty lists hide the fault |
| admin/search-oversight.php | People::user lookup fails | NOBODY: uncaught | TICKET | system fault |
| admin/search-oversight.php | guide source not found on re-check | NOBODY: flash "hidden until fixed" | TICKET | a guide number stays hidden |
| admin/search-oversight.php | incomplete report scope or query throws | NOBODY: uncaught | TICKET | system fault |
| admin/search-oversight.php | re-check runs past time limit | NOBODY: `set_time_limit(150)` only | TICKET | work stops silently |
| admin/search-oversight.php | report exceeds time limit | NOBODY: `set_time_limit(90)` | TICKET | report silently fails |
| admin/search-oversight.php | resource check throws mid-run | NOBODY: uncaught in POST loop | TICKET | system fault |
| admin/search.php | `tv_admin_counts` throws | NOBODY: `catch (Throwable) {}`, badges zero | TICKET | silent zeros hide work |
| admin/settings.php | AI section (AiClient load or read) throws | NOBODY: whole block `catch (Throwable) {}` | TICKET | AI status silently missing |
| admin/settings.php | AI spend at cap | NOBODY: red pill only | ALARM | money cap stops AI requests |
| admin/settings.php | DB version query fails | NOBODY: "Not reachable" text | TICKET | system fault |
| admin/settings.php | Google check counters fail | NOBODY: inside same catch | TICKET | silent loss |
| admin/settings.php | Move-files check or move request fails | NOBODY: page text "Couldn't check" | TICKET | move stuck |
| admin/settings.php | S3 CORS rule missing or unreadable | NOBODY: text only | TICKET | uploads need the rule |
| admin/settings.php | S3 bucket check fails | NOBODY: red pill, `checkBucket` returns false | TICKET | uploads may fail |
| admin/settings.php | database update table or column missing | NOBODY: `hasTable`/`hasCol` return false, red "Run it" | TICKET | setup gap stays down |
| admin/settings.php | privacy or required keys not set | NOBODY: red pill | TICKET | setup gap stays down |
| admin/settings.php | sessions folder not writable | NOBODY: text note | TICKET | people signed out early |
| admin/settings.php | tv-env-edit.js missing | NOBODY: script tag 404 | TICKET | edit buttons dead |
| admin/settings.php | web-search counters read fails | NOBODY: `catch (Throwable) {}` | TICKET | silent loss of stop line |
| admin/setup.php | completeSetup non-Runtime error (DB) | NOBODY: uncaught | TICKET | system fault |
| admin/setup.php | migration missing (StaffLogin not ready) | NOBODY: `$s = null` | TICKET | setup gap stays down |
| admin/setup.php | setup code email fails | NOBODY: `$err` shown | TICKET | staff can't finish setup |
| admin/short-codes.php | list query fails | NOBODY: uncaught | TICKET | system fault |
| admin/short-codes.php | short_codes table not set up | NOBODY: page note | TICKET | setup gap stays down |
| admin/short-codes.php | staffOff fails to switch off a misused code | NOBODY: flash error; `catch (Throwable)` | ALARM | live harm: code stays active |
| admin/short-codes.php | staffOn fails | NOBODY: flash error | TICKET | system fault |
| admin/sitemap.php | bridge page missing | NOBODY: red "page missing" pill | TICKET | broken menu link |
| admin/sitemap.php | file unreadable | NOBODY: `@file_get_contents` returns false, silent | TICKET | map silently incomplete |
| admin/sitemap.php | folder missing or unreadable | NOBODY: `RecursiveDirectoryIterator` throws uncaught | TICKET | system fault |
| admin/sitemap.php | section points at missing item | NOBODY: red "not a section" pill | TICKET | broken menu link |
| admin/sitemap.php | tool or function missing | NOBODY: red pill | TICKET | broken menu link |
| admin/sources.php | DB error during POST (non-InvalidArgument) | NOBODY: uncaught, 500 | TICKET | system fault |
| admin/sources.php | Sources.php missing | NOBODY: page text | TICKET | setup gap stays down |
| admin/sources.php | harvest or pause fails | NOBODY: uncaught or flash | TICKET | system fault |
| admin/sources.php | offRegion query fails | NOBODY: uncaught | TICKET | system fault |
| admin/sources.php | source rules table not set up | NOBODY: flash | TICKET | setup gap stays down |
| admin/sources.php | sources table not set up | NOBODY: page notice | TICKET | setup gap stays down |
| admin/staff-levels.php | Workspaces::levelOf or opens throws | NOBODY: uncaught | TICKET | system fault |
| admin/staff-levels.php | setLevel fails | NOBODY: `$err` shown | TICKET | level not saved, access wrong |
| admin/staff-levels.php | staff_accounts not set up | NOBODY: "No staff logins yet" text | TICKET | setup gap stays down |
| admin/staff-profile.php | DB connection fails at page start | NOBODY: `Database::connection()` uncaught, 500 page | ALARM | Site database is a duty; trip if it stops the admin |
| admin/staff-profile.php | Member/avatar query fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | Swallowed fault, no record |
| admin/staff-profile.php | Pulse cases query fails | NOBODY: `catch (Throwable) { $theirs = [] }` | TICKET | Swallowed fault shows false "No open cases" |
| admin/staff-profile.php | Save UPDATE fails | NOBODY: `catch (Throwable $x)` shows message only | TICKET | System fault that stays down |
| admin/staff-profile.php | `Pulse::items` or `Workspaces::levelOf/opens` throws | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/staff-profile.php | `StaffLogin::log` fails after UPDATE | NOBODY: same catch, row saved but unlogged | TICKET | Silent audit gap needs fixing |
| admin/staff.php | Setup link not emailed (`mailed` empty) | NOBODY: link shown once on page | PULSE | Owner must hand the link over |
| admin/staff.php | `CPanelMail::suspend` fails on End access | NOBODY: caught, note shown | PULSE | Owner must suspend the mailbox in cPanel |
| admin/staff.php | `EnvSettings::set` (Orders email) fails | NOBODY: caught, text shown in `$set` | TICKET | Config write fault stays down |
| admin/staff.php | `Qr::svg`, `setupUrl`, `history`, `memberAdmins` query fails | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/staff.php | `StaffLogin::create/reset` DB failure | NOBODY: PDOException uncaught (not RuntimeException) | TICKET | System fault that stays down |
| admin/staff.php | `app_nudge_off` INSERT fails | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/staff.php | `requestMemberLink` email send fails | NOBODY: RuntimeException flash | TICKET | Mail service down stays down |
| admin/staff.php | `tidy` UPDATE/DELETE fails | NOBODY: PDOException uncaught | TICKET | System fault that stays down |
| admin/staff.php | cPanel mailbox creation fails (outside service down) | NOBODY: RuntimeException flash only | TICKET | Outside service down, stays down |
| admin/stories.php | `Stories::get/all` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/stories.php | `Stories::save` / `unpublish` DB failure | NOBODY: non-InvalidArgument exception uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | `Journeys::staffCan` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | `NpiBulk::STATES` / `Suggestions::FIELDS` class not loaded (no require) | NOBODY: fatal error on form render | TICKET | Code fault, stays down until fixed |
| admin/suggestion.php | `SuggestionActions::get` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | `createPlace` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | `merge` fails midway (other is hidden, link not moved) | NOBODY: non-InvalidArgument exception uncaught | TICKET | Half-done merge needs a fix |
| admin/vendors.php | `VendorOrders::listing` DB failure | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/vendors.php | `VendorOrders::updateJob` / `addJob` / `order` UPDATE DB failure | NOBODY: Throwable caught, message shown | TICKET | System fault that stays down |
| admin/vendors.php | `match4over` or `import4over` DB failure | NOBODY: Throwable caught into `$err` | TICKET | System fault hidden as a message |
| admin/vendors.php | `recentOrders` query fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | Swallowed fault, empty dropdown |
| admin/w.php | Pulse board, stream or settings render throws | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/w.php | Pulse critical count query fails | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/w.php | `StaffLogin::inSession` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/w.php | `tv_admin_dashboard` throws | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| ai/index.php | AiAssist::ask throws non-InvalidArgument (AI provider down) | NOBODY (catch Throwable, error_log) | TICKET | outside service down, stays down |
| ai/index.php | Consent::set fails on turn_on | NOBODY (catch Throwable, error_log) | TICKET | system fault that stays down |
| ai/index.php | Database::connection() fails (top of file) | NOBODY (uncaught fatal) | ALARM (trip) | site database down stops the page |
| ai/index.php | Topics/Guides/AiCredits/AiAssist::mine DB or read error (outside try) | NOBODY (uncaught) | ALARM (trip) | page can't load for members |
| api/admin/client-order.php | Database error inside setField/setLineField/reorder (PDOException) | NOBODY (error_log + 500 "That didn't save") | TICKET | Repeated DB fault is a system fault; one failed save is user-visible |
| api/admin/client-order.php | Database::connection() throws before try block | NOBODY (uncaught, line 13) | ALARM | Order/money flow stops; trip |
| api/admin/client-order.php | Uncaught Throwable (TypeError, bug) | NOBODY (error_log, 500) | TICKET | Code fault that stays down |
| api/admin/client-order.php | customer: lookup query fails (PDOException) | NOBODY (error_log + 500) | TICKET | System fault |
| api/admin/client-order.php | wo_link: WorkOrders::handLink fails | NOBODY (Throwable catch, error_log, 500) | TICKET | Vendor link can't be handed out; stays down |
| api/admin/intake/_common.php | Database::connection() or canUseIntake DB error (uncaught, line 13) | NOBODY (no catch in file) | TICKET | Admin tool down; not visitor or money |
| api/admin/intake/_common.php | json_encode fails in intake_json (invalid UTF-8, empty 200 body) | NOBODY (no check, line 25) | TICKET | Silent bad response; system fault |
| api/admin/intake/candidates.php | IntakeStager::listRows DB error (uncaught) | NOBODY (no catch) | TICKET | Review queue down; system fault |
| api/admin/intake/candidates.php | Outcome lookup DB error (swallowed) | NOBODY (catch, error_log, line 17) | TICKET | Swallowed system fault |
| api/admin/intake/candidates.php | leafCategories DB error (uncaught) | NOBODY | TICKET | System fault that stays down |
| api/admin/intake/clusters.php | Throwable from IntakeClusters (DB or bug) | NOBODY (error_log, 500, line 27) | TICKET | System fault that stays down |
| api/admin/intake/crawl.php | ListingExtractor or IntakeStager::stage throws | NOBODY (error_log, recordRun, 500, line 49) | TICKET | Staging fault stays down |
| api/admin/intake/crawl.php | PHP timeout or fatal at set_time_limit(150) | NOBODY (no handler in file) | TICKET | Crawl stalls; system fault |
| api/admin/intake/crawl.php | Recent-crawl check DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/crawl.php | SiteFetcher throws (target site or network down) | NOBODY (intake_fail 422 "Crawl failed") | TICKET | Outside service down and stays down; crawler's own fault |
| api/admin/intake/crawl.php | SourceIndex::keepRead throws | NOBODY (swallowed, error_log, line 57) | TICKET | Swallowed system fault |
| api/admin/intake/crawl.php | createSource DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/crawl.php | recordRun throws inside failure branch (uncaught) | NOBODY | TICKET | System fault |
| api/admin/intake/existing.php | existingListing DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/review.php | DEFAULT_GEO_HUB_SLUG config missing (Throwable) | NOBODY (error_log, 500, message returned) | TICKET | Config fault stays down |
| api/admin/intake/review.php | Database::connection() throws (line 10, outside try) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/review.php | Other Throwable from IntakeStager (DB or bug) | NOBODY (error_log, 500, line 22) | TICKET | System fault stays down |
| api/ai-assist.php | AI Assist write fails (Throwable) | NOBODY: error_log + 500 to caller | TICKET | system fault that stays down |
| api/auth/apple.php | failures inside SocialAuth::endpoint('apple') (SocialAuth.php not attached) | NOBODY (unseen in this file) | ALARM if Apple sign-in stops; else NOBODY | Failure path is delegated; route not visible here |
| api/auth/change-password.php | DB error in AuthThrottle or Auth::changeCurrentPassword (PDOException is a RuntimeException) | NOBODY (caught line "catch RuntimeException" → 401 incorrect_password) | ALARM | DB outage shown as wrong password; live harm to member |
| api/auth/change-password.php | notification mail fails | NOBODY (error_log in catch Throwable) | TICKET | Notice only; password already changed; system fault that stays down |
| api/auth/email/confirm-change.php | OTP wrong or expired, or DB error inside StepUpAuth::verify (RuntimeException → 400) | NOBODY (400 otp_verification_failed) | ALARM for DB error; NOBODY for wrong code | Split: outage masked as bad code |
| api/auth/email/confirm-change.php | email taken at commit, or PDOException in transaction (caught as RuntimeException → 409) | NOBODY (409 email_taken) | PULSE for taken; ALARM for DB error | Taken is a person's step; DB error masked |
| api/auth/email/confirm-change.php | notice mail to new or old address fails | NOBODY (error_log) | TICKET | Notice only; change already saved |
| api/auth/email/request-change.php | DB error on password SELECT or email check (uncaught, no try) | NOBODY (uncaught, no route shown) | ALARM | Blocks a member's change; live harm |
| api/auth/email/request-change.php | OTP mail fails (500 email_send_failed) | NOBODY (error_log + Response::error) | ALARM | Stops the flow; member can't verify |
| api/auth/email/request-change.php | StepUpAuth::issue throws (500 otp_issue_failed) | NOBODY (error_log + Response::error) | ALARM | Stops the flow |
| api/auth/email/revert.php | metadata missing revert_to_email (500 malformed_token) | NOBODY (error_log + 500) | TICKET | Data fault that stays down |
| api/auth/email/revert.php | non-23000 PDOException in transaction | NOBODY (rethrown, uncaught) | ALARM | Compromised-account recovery blocked |
| api/auth/email/revert.php | revert target now used by another account (409 email_in_use) | NOBODY (error_log + 409) | PULSE | Account can't be restored; person must contact support |
| api/auth/facebook.php | failures inside SocialAuth::endpoint('facebook') (not attached) | NOBODY (unseen) | ALARM if Facebook sign-in stops; else NOBODY | Failure path delegated |
| api/auth/google.php | Google token or keys fail, service unreachable (RuntimeException → redirect to login?google=error) | NOBODY (error_log + session error) | ALARM | Outside service down stops sign-in |
| api/auth/google.php | GoogleAuth::enabled() false | NOBODY (redirect to login?google=off) | TICKET | Config fault that stays down |
| api/auth/google.php | invite accept, age confirm, or consent save fails | NOBODY (error_log) | TICKET | Side step; sign-up completes |
| api/auth/google.php | non-RuntimeException escapes finish, finishIdToken or signIn | NOBODY (uncaught) | ALARM | Sign-in stops |
| api/auth/login.php | AuthThrottle DB error (uncaught) | NOBODY (uncaught) | ALARM | Sign-in stops for everyone |
| api/auth/login.php | DB error inside attemptLogin (PDOException caught as RuntimeException → 401) | NOBODY (401 invalid_credentials) | ALARM | DB outage shown as wrong password |
| api/auth/login.php | captcha service down (Captcha::verify throws) | NOBODY (400 captcha, same path) | ALARM | Outside service down stops sign-in |
| api/auth/logout.php | Auth::logout throws (uncaught) | NOBODY (uncaught) | TICKET | Session fault that stays down |
| api/auth/microsoft.php | failures inside SocialAuth::endpoint('microsoft') (not attached) | NOBODY (unseen) | ALARM if Microsoft sign-in stops; else NOBODY | Failure path delegated |
| api/auth/password/request-reset.php | Auth::requestPasswordReset throws (uncaught) | NOBODY (uncaught) | ALARM | Reset flow stops |
| api/auth/password/request-reset.php | captcha service down | NOBODY (400 captcha, same path) | ALARM | Outside service stops reset |
| api/auth/password/request-reset.php | reset mail fails | NOBODY (error_log, same response) | ALARM | Member can't reset; live harm |
| api/auth/password/reset.php | DB error inside resetPassword (masked as 410 invalid_token) | NOBODY (410 invalid_token) | ALARM | Outage shown as bad link |
| api/auth/register.php | DB error inside Auth::register (PDOException caught as RuntimeException → 409) | NOBODY (409 registration_failed) | ALARM | Outage masked as registration failure |
| api/auth/register.php | RegionGate::check throws (uncaught) | NOBODY (uncaught) | ALARM | Sign-up stops |
| api/auth/register.php | captcha rejected or service down | NOBODY (400 captcha) | NOBODY (rejected); ALARM (down) | Split by cause |
| api/auth/register.php | invite accept, age confirm, consent, home save fails | NOBODY (error_log) | TICKET | Side step; account exists |
| api/auth/register.php | verification mail fails | NOBODY (error_log; 201 returned) | ALARM | New member can't verify; flow stops |
| api/auth/resend-confirmation.php | DB, issue or mail fails (caught Throwable, error_log) | NOBODY (error_log; generic success) | ALARM | Member can't get a link; flow stops |
| api/auth/session.php | Auth::currentUser throws (uncaught) | NOBODY (uncaught) | ALARM | Every signed-in page breaks |
| api/auth/session.php | admin_access lookup fails | NOBODY (error_log; false) | TICKET | Degraded presentation only |
| api/auth/session.php | home_location lookup fails | NOBODY (error_log; null) | TICKET | Degraded; page still works |
| api/auth/session.php | session_start fails (@-suppressed) | NOBODY (silent) | TICKET | Session fault that stays down |
| api/auth/setup.php | Consent::set throws (uncaught) | NOBODY (uncaught) | TICKET | Choice not saved; system fault |
| api/auth/setup.php | cluster lookup PDOException | NOBODY (error_log) | TICKET | Search home area missing; system fault |
| api/auth/setup.php | country save PDOException (503 not_ready) | NOBODY (error_log + 503) | ALARM | Member's save fails; DB write down |
| api/auth/verify-email.php | session_regenerate_id fails (uncaught in try, logged) | NOBODY (error_log) | TICKET | Session fault that stays down |
| api/auth/verify-email.php | sign-in or lookup fails (error_log, still success) | NOBODY (error_log) | TICKET | Confirmed but not signed in; system fault |
| api/blocks.php | SitePages::save non-validation failure (uncaught Throwable) | NOBODY: uncaught, PHP error page | TICKET | system fault |
| api/categories.php | DB or any Throwable | NOBODY: error_log + 500 JSON (line: catch \Throwable) | TICKET | public read stays down; no money |
| api/choices.php | DB unavailable (Throwable swallowed line 7) | NOBODY: swallowed | TICKET | silent fault; choices fall back to cookie only |
| api/client-error.php | `ControlSensor::browser` throws or fails to write | NOBODY: `catch (Throwable $x) {}` | TICKET | System fault hidden from the board; the reporter must still answer 204 |
| api/client-error.php | `Database::connection()` returns null | NOBODY: `if ($pdo)` skips the report silently | TICKET | System fault that stays down; the beacon loses reports with no trace |
| api/client-order.php | PDOException on pay | NOBODY: error_log + 500 to caller | ALARM | money: customer may be charged |
| api/comment-act.php | engagement not switched on | NOBODY: 503 | TICKET | system off but should be on |
| api/content-tags.php | DB error (no catch for PDOException) | NOBODY: uncaught | TICKET | system fault |
| api/count.php | any Throwable (analytics) | NOBODY: error_log, always 204 | TICKET | counts lost silently; repeated = system fault |
| api/crawl/_auth.php | CRAWLER_API_TOKEN not configured | NOBODY (error_log + Response::error 503, line 12) | TICKET | system misconfig that stays down; no visitor harm |
| api/crawl/_auth.php | Database::connection() throws (DB down) | NOBODY (uncaught, line 9) | ALARM | site database is a listed duty; stops every crawl endpoint |
| api/crawl/_auth.php | check=1 query fails | NOBODY (uncaught, line 22) | TICKET | the board's own check of the endpoint fails; system fault |
| api/crawl/_auth.php | migration not run (CrawlQueue::tableExists false) | NOBODY (Response::error 503, line 26) | TICKET | setup fault that stays down until migrated |
| api/crawl/commoncrawl.php | GET PageCache::get / urlmap read throws | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/commoncrawl.php | GET hosts/read query throws | NOBODY (caught, error_log, line ~37) | TICKET | swallowed DB fault; repeats every run |
| api/crawl/commoncrawl.php | POST SourceIndex::storeMore throws | NOBODY (uncaught) | TICKET | pages read but not kept; repeats |
| api/crawl/commoncrawl.php | POST Sources::addLinked throws (discovered sites) | NOBODY (uncaught) | TICKET | new sites lost; system fault |
| api/crawl/commoncrawl.php | POST urlmap: PageCache::put throws | NOBODY (uncaught) | TICKET | map never kept; repeats |
| api/crawl/geocode.php | Census geocoder down (RuntimeException) | NOBODY (error_log, returns waits:true, line ~23) | TICKET | outside service down; batch waits, no visitor harm |
| api/crawl/geocode.php | Other Throwable (PDOException, etc.) | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/geocode.php | batch exceeds time limit (set_time_limit 240) | NOBODY (PHP timeout, no response) | TICKET | repeated timeout is a system fault |
| api/crawl/geocode.php | takeAnswers throws RuntimeException | NOBODY (caught as "Census didn't answer", misreported) | TICKET | a site fault reported as the Census's; stays down |
| api/crawl/guides.php | HowGuides::complete DB error | NOBODY (uncaught) | TICKET | finished guides lost; repeats |
| api/crawl/guides.php | HowGuides::ready or lease DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/guides.php | how_guides not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down until migrated |
| api/crawl/heritage.php | Heritage::ready or leaseLoc DB error | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/heritage.php | completeLoc DB error | NOBODY (uncaught) | TICKET | catalog records lost; repeats |
| api/crawl/identity.php | identity_jobs not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/identity.php | lease or complete DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/index.php | Frontier::beat, off, settings or work DB error | NOBODY (uncaught) | TICKET | the whole indexer stops; system fault |
| api/crawl/index.php | Frontier::found or pages throws | NOBODY (caught, 500 store_failed) | TICKET | records not stored; repeats |
| api/crawl/index.php | Frontier::ready false (migration not run) | NOBODY (Response::error 503, line 17) | TICKET | setup fault stays down until migrated |
| api/crawl/index.php | Frontier::receipt throws | NOBODY (uncaught) | TICKET | batch stored but unconfirmed; repeats |
| api/crawl/index.php | kind about: Sources::describe or sweep throws | NOBODY (caught, 500 store_failed) | TICKET | batch refused; worker keeps resending; system fault |
| api/crawl/irs.php | Other Throwable (save or finish) | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/irs.php | file changed shape (DomainException) | NOBODY (422 returned, nothing written) | PULSE | a person must check the new file shape |
| api/crawl/irs.php | irs bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/jobs.php | CrawlQueue::lease or OpenPlaces::attach DB error | NOBODY (uncaught) | TICKET | no crawl jobs handed out; system fault |
| api/crawl/landmarks.php | Nations::ready false (boundaries not kept) | NOBODY (returns note, line ~21) | TICKET | boundaries silently dropped; stays down |
| api/crawl/landmarks.php | Throwable (save, finish, shape) | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/landmarks.php | landmarks not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/learn.php | Learning::run throws | NOBODY (caught, error_log) | TICKET | learning pass fails every run; system fault |
| api/crawl/learn.php | learning tables not ready | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/learn.php | tier2Next or tier2Result DB error | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/loads.php | OpenLoads::recheck throws after reply is sent (fastcgi path) | NOBODY (error_log only; reply already sent) | TICKET | recheck silently lost; repeats |
| api/crawl/loads.php | Thresholds::get fails | NOBODY (caught by outer Throwable) | TICKET | system fault stays down |
| api/crawl/loads.php | Throwable in any branch | NOBODY (error_log + 500, line ~58) | TICKET | loads refused; repeats |
| api/crawl/loads.php | open loads not ready (migration) | NOBODY (Response::error 503, line 13) | TICKET | setup fault stays down |
| api/crawl/npi.php | Throwable in batch or finish | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/npi.php | npi bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/places.php | GET listing query DB error | NOBODY (uncaught) | TICKET | no checks handed out; system fault |
| api/crawl/places.php | Identity::add or recompute throws | NOBODY (caught, error_log) | TICKET | Google link lost; system fault |
| api/crawl/places.php | POST per-result DB error (put, select) | NOBODY (uncaught) | TICKET | results lost; repeats |
| api/crawl/places.php | WorkflowSettings throws (silent fallback to 35) | NOBODY (swallowed, line ~44) | TICKET | a wrong line silently used; stays down |
| api/crawl/places.php | closed-suggestion insert fails | NOBODY (uncaught) | TICKET | a person's Closed? item never created; system fault |
| api/crawl/rec.php | Throwable in batch or finish | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/rec.php | rec bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/refresh.php | complete DB error | NOBODY (uncaught) | TICKET | refresh results lost; repeats |
| api/crawl/refresh.php | lease DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | no refreshes handed out; system fault |
| api/crawl/results.php | CrawlQueue::complete DB or staging error | NOBODY (caught, 500, error_log) | TICKET | candidates lost; system fault |
| api/crawl/results.php | CrawlQueue::fail DB error | NOBODY (caught, 500 "Could not stage") | TICKET | job failure not recorded; repeats |
| api/crawl/service.php | CrawlService::ready false (not set up) | NOBODY (returns note) | TICKET | setup fault stays down |
| api/crawl/service.php | Operations::recordWorkerKeys throws | NOBODY (caught, 500) | TICKET | key report lost; system fault |
| api/crawl/service.php | plan or report DB error | NOBODY (caught, 500, error_log) | TICKET | worker run cannot be planned or recorded; repeats |
| api/crawl/sources.php | LocalWords::refresh throws | NOBODY (caught, error_log) | TICKET | words stop refreshing; stays down |
| api/crawl/sources.php | SecondTier::judgeTerms throws (Claude down) | NOBODY (uncaught) | TICKET | outside service down; terms not judged |
| api/crawl/sources.php | SecondTier::recordExtracts throws | NOBODY (uncaught) | TICKET | extract cost not counted; system fault |
| api/crawl/sources.php | SourceIndex::next, toDescribe, or SecondTier reads throw on GET | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/sources.php | SourceIndex::store throws | NOBODY (uncaught) | TICKET | page reads lost; repeats |
| api/crawl/sources.php | Sources::addLinked throws (outlinks) | NOBODY (caught, error_log) | TICKET | new sites lost; system fault |
| api/crawl/sources.php | Sources::describe or sweep throws (about) | NOBODY (uncaught) | TICKET | site calls stall; repeats |
| api/crawl/sources.php | Sources::sweep throws on GET | NOBODY (caught, error_log) | TICKET | register stops deciding; system fault |
| api/crawl/sources.php | storePage throws (scan) | NOBODY (uncaught) | TICKET | scan places lost; repeats |
| api/crawl/targets.php | crawl_targets not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/targets.php | lease or complete DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/usage.php | SearchIndex::state or setState DB error | NOBODY (uncaught) | TICKET | usage not counted; allowance may overrun; system fault |
| api/crawl/usage.php | Thresholds::get or recordFound throws | NOBODY (uncaught) | TICKET | allowance cannot be read; system fault |
| api/crawl/usage.php | monthly allowance reached (allow 0 at stop line) | NOBODY (allow 0 returned) | ALARM | money: running out of budget trips at once (0171 §7) |
| api/crawl/usage.php | search index not ready | NOBODY (returns allow 0 silently) | TICKET | search stops with no alarm; system fault |
| api/crawl/verify.php | Verify::$problems rows set aside | NOBODY (returned in response only) | TICKET | listings stuck, nobody told; repeats |
| api/crawl/verify.php | Verify::complete DB or other Throwable (POST) | NOBODY (caught, 500, error_log) | TICKET | verification lost; repeats |
| api/crawl/verify.php | Verify::lease DB error (GET) | NOBODY (caught, 500, error_log) | TICKET | no listings handed out; system fault |
| api/csp-report.php | CSP record fails (Throwable) | NOBODY: error_log, 204 | TICKET | reports lost; fault stays down |
| api/domains.php | AccountDomains not ready | NOBODY: 503 | TICKET | system not set up |
| api/domains.php | accounts() Team lookup throws | NOBODY: error_log, empty list | TICKET | silent fault |
| api/domains.php | payment/Name.com refusal (RuntimeException, 402) | NOBODY: 402/422 to caller | PULSE | a person must pay or fix card |
| api/engage.php | Engage not ready | NOBODY: 503 | TICKET | feature off unexpectedly |
| api/engage.php | trip-plan GET throws (inner catch swallowed) | NOBODY: swallowed | TICKET | silent |
| api/engage.php | uncaught Throwable | NOBODY: uncaught | TICKET | system fault |
| api/go-codes.php | PDOException during order/pay | NOBODY: error_log + 500 to caller | ALARM | money may be taken |
| api/go-codes.php | QrIssue not ready | NOBODY: 503 | TICKET | system fault |
| api/go-codes.php | QuickBooks refresh fails | NOBODY: as exception | ALARM | money path |
| api/group-act.php | Community not ready | NOBODY: 503 | TICKET | feature off |
| api/guest-inquiry.php | not configured | NOBODY: 503 | TICKET | feature off |
| api/guide-build.php | PDOException / Throwable | NOBODY: error_log + 500 | TICKET | system fault |
| api/guide-live.php | any part fails | NOBODY: error_log per part, degrades to empty | TICKET | silent degradation (weather/roads) |
| api/guide-live.php | whole request Throwable | NOBODY: error_log, empty answer | TICKET | system fault |
| api/guide-paths.php | read fails (Throwable) | NOBODY: error_log + 500 | TICKET | audit read down |
| api/health.php | each part fails | NOBODY: error reported inside JSON | TICKET | monitoring itself silent if unread |
| api/health.php | jobs/Scheduler failure | NOBODY: jobs_error field only | ALARM | scheduled jobs silent = live harm risk |
| api/health.php | ledger/consistency errors | NOBODY: error in JSON | TICKET | system fault |
| api/held-hashes.php | read fails | NOBODY: error_log + 500 | TICKET | system fault |
| api/hero-media.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/ingest.php | CRAWLER_API_TOKEN unset | NOBODY: error_log + 503 | TICKET | misconfigured; all crawler input refused |
| api/ingest.php | default geo-hub missing | NOBODY: error_log + 503 | TICKET | misconfigured |
| api/ingest.php | held-while-paused path throws | NOBODY: uncaught | TICKET | system fault |
| api/ingest.php | per-record Throwable | NOBODY: error_log, result 207 | TICKET | repeated = system fault |
| api/journeys.php | Journeys not ready | NOBODY: 503 | TICKET | feature off |
| api/journeys.php | places/people/listings lookup fails | NOBODY: uncaught | TICKET | system fault |
| api/listing-confidence.php | Throwable reading scores | NOBODY: uncaught; cards show no ring | TICKET | silent |
| api/listing-confirm.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/locate.php | geocoder throws | NOBODY: error_log, ok:false | TICKET | silent |
| api/market-pay.php | PDO error during place/pay | NOBODY: uncaught | ALARM | money path |
| api/market-pay.php | gateway refuses (RuntimeException) | NOBODY: 502 to caller | PULSE | seller/buyer must act |
| api/market-pay.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/market-pay.php | square charge lost id (lock wait) | NOBODY: 422 "being paid" | ALARM | possible double charge |
| api/market-webhook.php | DB not ready | NOBODY: 503 | ALARM | payments not recorded |
| api/market-webhook.php | bad signature | NOBODY: error_log + 400 | ALARM | forged payment events; security |
| api/market-webhook.php | confirmAndMark throws | NOBODY: error_log, 500 (gateway retries) | ALARM | payment not recorded |
| api/market.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/message-paths.php | Notify read fails | NOBODY: error_log, empty list | TICKET | checker blind |
| api/ms-mail.php | Microsoft exchange fails | NOBODY: error_log, redirect with message | PULSE | staff must reconnect mailbox |
| api/ms-mail.php | not configured | NOBODY: redirect message | TICKET | owner must set keys |
| api/nearby_hubs.php | DB or query fails | NOBODY: error_log + 500 JSON | TICKET | public hub picker down |
| api/open-places.php | OpenPlaces::near throws | NOBODY: error_log, empty items | TICKET | silent |
| api/open-places.php | crawl hook fails | NOBODY: error_log | TICKET | silent |
| api/order-proof.php | Store redirect fails | NOBODY: uncaught | TICKET | system fault |
| api/out.php | any Throwable | NOBODY: error_log, 204 | TICKET | counts lost silently |
| api/pin.php | Roles::log throws | NOBODY: swallowed | TICKET | audit silent |
| api/place.php | any Throwable | NOBODY: error_log + 500 | TICKET | public place lookup down |
| api/places.php | save fails (Throwable) | NOBODY: error_log + 500 | TICKET | system fault |
| api/plans.php | Billing not ready | NOBODY: 503 | TICKET | system off |
| api/plans.php | Billing::ready false (plans closed) | NOBODY: 503 `not_ready` | TICKET if it stays down | System fault once plans should be open |
| api/plans.php | PDO error during change/start | NOBODY: error_log + 500 | ALARM | money path; customer may be charged |
| api/plans.php | PDOException in `Billing::current` or `plans_view` | NOBODY: caught, `error_log`, 500 | ALARM | Payer's plan state unreadable |
| api/plans.php | PDOException in `Billing::start` after gateway charge | NOBODY: caught, `error_log`, 500 | ALARM | Money may be taken with no record |
| api/plans.php | Payment gateway (QuickBooksPay) down on start/card/change | NOBODY: RuntimeException → 400 | ALARM | Payments down: a trip, stops checkout |
| api/plans.php | Promotions::check DB error in promoIn/code | NOBODY: caught PDOException, 500 | ALARM | Codes and quotes stop |
| api/plans.php | `Billing::canManage` DB error (before try) | NOBODY: uncaught, global handler only | ALARM | Blocks every plan action (money flow stops) |
| api/plans.php | `Plan::starts` / MarketBiz constants fault in plans_includes | NOBODY: uncaught | TICKET | Page can't show plan features |
| api/plans.php | `Promotions::redeem` fails after start | NOBODY: caught, `error_log` | ALARM | Promo use unrecorded, money effect |
| api/plans.php | `QuickBooksPay::tokenUrl()` config missing (TypeError/Error) | NOBODY: `Error` not caught, fatal | TICKET | Page can't render; system fault |
| api/qb-webhook.php | DB connect fails | NOBODY: error_log, 503 | ALARM | QuickBooks payments unrecorded |
| api/qb-webhook.php | bad signature | NOBODY: 401 | ALARM | forged or misconfigured verifier |
| api/qb-webhook.php | order check fails | NOBODY: error_log, 500 retried by QuickBooks | ALARM | paid order not issued |
| api/qb-webhook.php | refund/credit memo fails | NOBODY: error_log | ALARM | refund not recorded |
| api/qr.php | issued code lookup fails | NOBODY: error_log + 500 (fail()) | TICKET | system fault |
| api/queue-pull.php | claims check fails | NOBODY: error_log | TICKET | silent |
| api/queue-pull.php | git look fails | NOBODY: error_log + 500 | TICKET | queue stale; not live harm |
| api/queue-read.php | export fails | NOBODY: error_log + 500 | TICKET | audit read down |
| api/release-bar.php | pull/upload fails (RuntimeException) | NOBODY: 422 | PULSE | a person must fix the build |
| api/release-bar.php | staging summary fails | NOBODY: error_log, stg null | TICKET | silent |
| api/releases-pull.php | before-and-after / pace / watch throws | NOBODY: error_log | TICKET | release watch silent |
| api/releases-pull.php | git look stops | NOBODY: error_log + 500 | TICKET | builds not taken; not live harm |
| api/report.php | Report build fails | NOBODY: error_log + 500 | TICKET | audit read down |
| api/search.php | SearchIndex refresh / cache fails | NOBODY: swallowed or uncaught | TICKET | silent degradation |
| api/search.php | any Throwable | NOBODY: error_log + 500 | ALARM | public search down = site harm |
| api/search_listings.php | Category/zip/city lookup PDO fault | NOBODY: outer catch, `fail(500)` | ALARM | Search can't centre; visitors blocked |
| api/search_listings.php | Concepts (meaning) lookup throws | NOBODY: `error_log('search_listings meaning: …')` | TICKET | Typed-word meaning lost; stays down until fixed |
| api/search_listings.php | DB error in main search (outer try) | NOBODY: `error_log('search_listings.php: …')` + `fail(500)` | ALARM | Public directory search is down; visitor harm, trip |
| api/search_listings.php | Facets query fails | NOBODY: facets `catch` → `error_log`, `$facets = null` | TICKET | Degraded filters; system fault that stays down |
| api/search_listings.php | Map-pins query fails | NOBODY: outer catch, `fail(500)` | ALARM | Map view down for visitors |
| api/search_listings.php | Sibling-category query fails | NOBODY: silent `catch (Throwable) {}` | TICKET | Shared-name kinds silently dropped |
| api/search_listings.php | SourceIndex (read places) throws | NOBODY: `error_log('search_listings.php read: …')`, `$read = []` | TICKET | Missing "places read" section; system fault |
| api/search_listings.php | category_terms table missing | NOBODY: silent catch, `$termCats = []` | TICKET | Missing migration stays down |
| api/send-crawler.php | Database::connection fails (line `$pdo = …`) | NOBODY: uncaught | TICKET | Founder tool down |
| api/send-crawler.php | SourceIndex::sendCrawler throws | NOBODY: uncaught in file | TICKET | Founder's request silently fails |
| api/send-crawler.php | ZIP/lat-lon place lookup fails | NOBODY: `catch` → `error_log('send-crawler place: …')` | TICKET | Falls to "no town"; system fault |
| api/ses-events.php | DB insert or SesMail::event throws | NOBODY: `error_log('ses-events: …')`, 500 (SNS retries) | TICKET | Bounces not recorded; mail keeps going to bad addresses |
| api/ses-events.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Bounce handling down |
| api/ses-events.php | Signing cert fetch fails (curl false) | NOBODY: `tv_sns_valid` returns false → 403 | TICKET | All bounces rejected until fixed |
| api/ses-events.php | Subscription confirm curl fails | NOBODY: `curl_exec` unchecked; echoes "confirmed" | TICKET | Subscription never confirmed |
| api/ses-events.php | Topic config empty (SesMail::state) | NOBODY: every message 403 "Unknown topic" | TICKET | Bounces all lost; stays down |
| api/ses-inbound.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Inbound handling down |
| api/ses-inbound.php | SesInbound::received throws | NOBODY: `error_log('ses-inbound: …')`, 500 | TICKET | Inbound mail to Pulse lost |
| api/ses-inbound.php | Subscription confirm curl fails | NOBODY: `curl_exec` unchecked | TICKET | Inbound mail never starts |
| api/short.php | ShortCodes::forPage throws or DB fault | NOBODY: uncaught | TICKET | Share buttons broken; not live harm |
| api/spell.php | Database::connection fails | NOBODY: `catch (Throwable) {}`, `$pdo = null` | TICKET | Spelling degraded silently; stays down |
| api/spell.php | Spelling::check or ItemKinds::fit throws | NOBODY: uncaught | TICKET | Form help breaks |
| api/staging-updates.php | DbUpdates::autoRun throws or times out (240s) | NOBODY: uncaught / killed | TICKET | Staging updates stuck |
| api/staging-updates.php | One migration fails | NOBODY: returned in JSON `failed` only | PULSE | A person must act on it |
| api/stg-bar.php | Live site returns non-JSON or bot-check loop | NOBODY: 502 after 2 tries | TICKET | Stays down; system fault |
| api/stg-bar.php | Live site unreachable (curl code 0) | NOBODY: `Response::error(…, 502)` | TICKET | Staff bar dead until fixed |
| api/stg-bar.php | RELEASE_BAR_KEY missing (verify fails) | NOBODY: reported as bar_expired | TICKET | Misconfig reads as expiry |
| api/stg-csp.php | StagingGate::record throws | NOBODY: uncaught | TICKET | Held ledger misses CSP reports |
| api/stock.php | Adopt: source fetch fails (RuntimeException) | NOBODY: `Response::error(…, 422)` | TICKET | Source down; system fault |
| api/stock.php | Gallery/RecordFiles/DB throws (mine, record, docs_album) | NOBODY: uncaught | TICKET | Member's picker breaks |
| api/stock.php | Library not ready | NOBODY: empty items + note | TICKET | Migration missing stays down |
| api/stock.php | discover() sources down | NOBODY: no route; notes only | TICKET | Found-photo section dead |
| api/suggest.php | DB fault or PlaceScope throws | NOBODY: `error_log('suggest.php: …')`, 500 | ALARM | Search box type-ahead dead for visitors |
| api/suggest.php | Hubs/geo_hubs query fails | NOBODY: `error_log('suggest.php regions: …')` | TICKET | Region suggestions missing |
| api/suggestion.php | DB fault in Suggestions::create | NOBODY: not caught (only InvalidArgumentException) | TICKET | Visitor's suggestion lost |
| api/suggestion.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Visitor suggestions down |
| api/tag-card.php | ContentTags::card or DB fault | NOBODY: `error_log('tag-card: …')`, 503 | TICKET | Preview cards broken; not money |
| api/tags.php | Database::connection fails (before any try) | NOBODY: uncaught | TICKET | Picker down |
| api/tags.php | Tags::suggest throws | NOBODY: uncaught | TICKET | @ picker breaks |
| api/trips.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Trips down |
| api/trips.php | Guide held by automated check | NOBODY: status 'held' returned only | PULSE | Person must review the held guide |
| api/trips.php | Other Throwable | NOBODY: `error_log`, rollback, 500 | TICKET | Stays down; system fault |
| api/trips.php | PDOException on save | NOBODY: `error_log('api/trips: …')`, rollback, 422 | TICKET | Member's trip edit lost |
| api/twilio-webhook.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Claim texts stop |
| api/twilio-webhook.php | Signature mismatch (e.g. wrong APP_URL) | NOBODY: 403 "Bad signature" | TICKET | Every real text would fail; config fault |
| api/twilio-webhook.php | TwilioVerify::inbound throws | NOBODY: `error_log`, reply text to sender | TICKET | Claim codes stuck; system fault |
| api/upgrade.php | Offer throws | NOBODY: `error_log('api/upgrade.php: …')`, 500 | TICKET | Upgrade sheet dead |
| api/upload-act.php | Workflow or DB throws | NOBODY: uncaught | TICKET | Staff can't answer upload thread |
| api/upload.php | PDOException saving | NOBODY: `error_log`, generic 409 | ALARM | Member's upload lost; stops flow |
| api/upload.php | PHP fatal, OOM or timeout | NOBODY: shutdown handler `error_log` + JSON 500 | TICKET | Uploads breaking repeatedly |
| api/upload.php | Piece upload hits PHP limits | NOBODY: client gets no answer | TICKET | Large uploads silently fail |
| api/upload.php | Storage (S3/pieces) down (RuntimeException) | NOBODY: `error_log`, `Response::error(…, 409)` | ALARM | Members' uploads stop; trip |
| api/vault-ext.php | Any other Throwable | NOBODY: `error_log('vault-ext …')`, 500 | TICKET | Extension broken; system fault |
| api/vault-ext.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Extension down |
| api/vault-ext.php | Reveal email/log step fails | NOBODY: falls into Throwable → 500 | TICKET | Password reveal unlogged |
| api/vault-lock.php | lockByLink DB fault | NOBODY: uncaught; vault stays unlocked | ALARM | Security lock failed; member's risk |
| api/vcard.php | VCard::listingCard throws | NOBODY: uncaught | TICKET | Contact card download broken |
| api/video/_auth.php | Required file missing (bootstrap, VideoJobs, Store, ControlLedger) | NOBODY: fatal error, no handler in this file | TICKET | deploy fault that stays down |
| api/video/_auth.php | VIDEO_WORKER_TOKEN unset | NOBODY: `error_log` then `Response::error(...503)` | TICKET | system config fault that stays down until fixed |
| api/video/_auth.php | `ControlLedger::begin()` throws | NOBODY: uncaught, no handler in this file | TICKET | board's own fault, can't self-alarm; needs a person |
| api/video/_auth.php | `Database::connection()` throws | NOBODY: uncaught exception, no handler in this file | ALARM | DB down hits the site's databases duty (trip) |
| api/video/_auth.php | `VideoJobs::ready()` false (tables missing) | NOBODY: `Response::error(...503)` | TICKET | system fault that stays down until the migration runs |
| api/video/jobs.php | `VideoJobs::lease()` throws | NOBODY: uncaught, no handler in this file | TICKET | jobs not leasing and staying down; DB root cause is in _auth.php row |
| api/video/results.php | `Response::jsonBody()` or `VideoJobs::result()` throws other Throwable | NOBODY: `error_log` then 500 in catch (line `error_log('api/video/results.php: ...')`) | TICKET | worker's result lost and not retried by the system; repeats mean a fault |
| api/wire-card.php | DB fault (uncaught) | NOBODY: uncaught | ALARM | Wire payments blocked; money |
| api/wire-card.php | wireCard returns null (GD/PNG failure) | NOBODY: 404 "Not here." | ALARM | Client can't see wire details; money |
| business/api.php | Audit::log fails on white_glove change | NOBODY (outer Throwable) | TICKET | audit trail broken, stays down |
| business/api.php | BusinessData::open($id) fails (outer catch Throwable) | NOBODY (error_log, 500) | ALARM (trip) | business's data unreachable, stops all tools |
| business/api.php | Tool file or tool key missing | NOBODY (404 reply) | TICKET | code fault, stays down |
| business/api.php | Tool throws other Throwable (outer catch) | NOBODY (error_log, 500) | TICKET | system fault that stays down |
| business/api.php | checkout/marketplace/storefront/trust/policies: non-listed throwable (no outer catch in branch) | NOBODY (uncaught fatal) | ALARM (trip) | money and sales flow stops |
| business/files.php | BizFiles::get or send fails (S3 down) | NOBODY (uncaught fatal) | TICKET | outside service down, stays down |
| business/files.php | BusinessData::open($id) fails (uncaught) | NOBODY (uncaught fatal) | ALARM (trip) | customer files unreachable, stops the flow |
| business/files.php | remove: Audit::log fails after removal | NOBODY (not caught by InvalidArgument catch) | TICKET | audit broken, stays down |
| business/pay-connect.php | Database::connection() or tv_biz_context fails | NOBODY (uncaught) | ALARM (trip) | payments connection down |
| business/pay-connect.php | MarketCheckout::connect or upsert DB error | NOBODY (catch Throwable, flash) | TICKET | system fault that stays down |
| business/pay-connect.php | MarketPay::available false (provider not set up) | NOBODY (flash) | TICKET | config fault, stays down |
| business/pay-connect.php | MarketPay::finishConnect fails (token exchange) | NOBODY (catch Throwable, error_log, flash) | TICKET | outside provider down, stays down |
| business/router.php | BusinessData::open fails | NOBODY (log, shows "can't be reached") | ALARM (trip) | business data unreachable, stops tools |
| business/router.php | Customers, BizFiles, ListingActions, PlatformCounts, SupportAccess, MemberPosts errors (swallowed or uncaught) | NOBODY (catch + error_log, or uncaught) | TICKET | counts or sections silently missing, stays down |
| business/router.php | Fatal mid-page (shutdown handler) | NOBODY (log + echo notice; no Database/ControlLedger reach) | TICKET | page stops part way, stays down |
| business/router.php | Quote terms save or load error (catch) | NOBODY (error_log only) | TICKET | terms missing, stays down |
| business/router.php | Roles::setCurrent fails | NOBODY (swallowed) | TICKET | account menu marker wrong, stays down |
| business/router.php | Team::listingsOf throws | NOBODY (swallowed by catch {}) | TICKET | list silently empty |
| business/router.php | tv_biz_context DB error | NOBODY (uncaught) | ALARM (trip) | business portal can't open |
| claim.php | Claims::holding/mine/missing or PlaceScope::notABusiness DB error | NOBODY (uncaught) | TICKET | system fault, stays down |
| claim.php | ClientOrders::byToken or IntakeStager::leafCategories error | NOBODY (uncaught) | TICKET | system fault, stays down |
| claim.php | Database::connection() fails | NOBODY (uncaught) | ALARM (trip) | claiming and add flow stops |
| community/group.php | Admin check DB error | NOBODY (swallowed by catch) | TICKET | admin tools silently hidden |
| community/group.php | Client fetch fails (charter, posts, join) | NOBODY ("Not available yet." or TvAsk message) | TICKET | API down, stays down |
| community/group.php | Community::group throws | NOBODY (error_log, shows not found) | TICKET | system fault, stays down |
| community/group.php | Community::ready false | NOBODY (shows Group not found) | TICKET | feature down, stays down |
| community/group.php | GroupGrowth::tags, parent lookup, welcomePost DB error | NOBODY (uncaught) | TICKET | page section fails, stays down |
| community/group.php | Place lookup error | NOBODY (swallowed by catch) | TICKET | place link missing, stays down |
| community/group.php | tv_explore_hero or tv_engage_bar error | NOBODY (uncaught) | TICKET | page part fails, stays down |
| community/index.php | Charter template fetch fails (silent return) | NOBODY (silent) | TICKET | form silently not filled |
| community/index.php | Community index page or API fails (client) | NOBODY ("Not available yet.") | TICKET | feature down, stays down |
| community/index.php | tv_page_start render error | NOBODY (uncaught) | TICKET | system fault, stays down |
| data-deletion.php | tv_page_start render error | NOBODY (uncaught) | TICKET | system fault, stays down |
| directory/classic.php | Categories query fails (DB error) | NOBODY (catch Throwable, error_log, line 27) | TICKET | Page still works with "All Categories"; system fault that stays down |
| directory/classic.php | Leaflet or markercluster CDN fails to load | NOBODY (loadAsset rejects, shown as map-note text) | TICKET | Outside service down; map only, search still works |
| directory/classic.php | OSM tile server down | NOBODY (no handler, browser shows blank tiles) | TICKET | Outside service down; map cosmetic |
| directory/classic.php | Search returns success:false | NOBODY (thrown, shown to visitor) | ALARM (trip) | Same flow as above |
| directory/classic.php | Uncaught JS error in page script | NOBODY (browser console only) | TICKET | Not seen by server; a page fault that stays down |
| directory/classic.php | fetchPins fails | NOBODY (setMapNote message) | TICKET | Map pins only; list still works |
| directory/classic.php | nearby_hubs.php fails | NOBODY ("Unable to load places right now") | TICKET | Radius town list lost; system fault |
| directory/classic.php | place.php narrow fails | NOBODY (getNarrowView catch sets view null, line ~ renderPlacesStrip) | TICKET | Secondary chips lost; system fault |
| directory/classic.php | place.php states fails | NOBODY (visible "States are unavailable") | TICKET | Landing state picker lost; system fault, ZIP still works |
| directory/classic.php | place.php towns fails | NOBODY (catch, view null) | TICKET | Town list lost; system fault |
| directory/classic.php | place.php?zip lookup fails or ZIP not found | NOBODY ("Lookup failed" / "could not find that ZIP") | NOBODY (lookup failure: TICKET) | Expected bad ZIP is NOBODY; a lookup outage is a system fault: TICKET |
| directory/classic.php | search_listings.php fetch fails or returns non-JSON | NOBODY (visible "We couldn't load results", console.error) | ALARM (trip) | Visitor's core search stops; live harm |
| directory/classic.php | suggest.php fails | NOBODY (catch closes list, "fail quietly") | TICKET | Optional feature down; should surface when it stays down |
| directory/index.php | Auth::currentUser or IntakeStager throws | NOBODY (catch Throwable, sendCrawler=false, line ~17) | TICKET | Admin tool hidden silently; system fault that stays down |
| directory/index.php | Bootstrap or app-shell fails before output | NOBODY (uncaught in this file; Database shutdown only if reached) | ALARM (trip) | Whole page down; live harm |
| directory/index.php | Facets or listing JSON parse error | NOBODY (caught, message shown) | ALARM (trip) | Same flow as search |
| directory/index.php | Leaflet CDN fails | NOBODY (pins catch, map-note text) | TICKET | Outside service; map only |
| directory/index.php | Suggestions or links lookup fail in list render | NOBODY (renders without it) | TICKET | Silent degradation that stays down |
| directory/index.php | nearby_hubs or place lookups fail | NOBODY (message in container or ignored) | TICKET | Secondary features; system fault that stays down |
| directory/index.php | random_bytes fails for csrf token | NOBODY (uncaught; no handler in file) | ALARM (trip) | Page fatal for everyone; live harm |
| directory/index.php | search_listings.php fetch fails or success:false | NOBODY (inline error text in list) | ALARM (trip) | Core search stops; live harm |
| discovery/index.php | /api/place.php fails (client) | NOBODY (`.catch(function(){})`) | TICKET | place adoption silently fails |
| discovery/index.php | DB connect fails | NOBODY (outer catch, `error_log('discovery: ')`) | ALARM | visitor page loses all data |
| discovery/index.php | Journeys::hero/feed/topContributors throws (overview) | NOBODY (uncaught, PHP fatal) | ALARM | overview page 500s |
| discovery/index.php | Map open: TvMap missing | NOBODY (polls `setTimeout(open,200)` forever) | TICKET | map never opens |
| discovery/index.php | PlaceScope/UniversalSearch throws | NOBODY (outer catch) | ALARM | place lost for visitor |
| discovery/index.php | StockLibrary::forSlot throws | NOBODY (`error_log('dv card photos (stock)')`) | TICKET | stock photos missing |
| discovery/index.php | Trip planner save: API fails | NOBODY (TvAsk.say) | TICKET | save fails for member |
| discovery/index.php | dv_card_photos query fails | NOBODY (`error_log('dv card photos …')`) | TICKET | photos missing |
| discovery/index.php | dv_guides throws | NOBODY (catch, `error_log('discovery guides')`) | TICKET | guides silently missing |
| discovery/index.php | dv_hero_photos / dv_park_states throws | NOBODY (catch returns []) | TICKET | hero or state list empty |
| discovery/index.php | dv_outdoors / dv_points throws | NOBODY (catch returns []) | TICKET | outdoors silently empty |
| discovery/index.php | dv_parks / dv_landmark_cards throws | NOBODY (catch, error_log or silent) | TICKET | parks silently empty |
| discovery/index.php | hubs `status` column missing | NOBODY (inner catch fallback query) | TICKET | schema drift hidden |
| discovery/index.php | hubs query fails, fallback also fails | NOBODY (outer catch) | ALARM | page renders empty |
| email-revert.php | auth-nav include fails | NOBODY (uncaught, PHP fatal) | ALARM | page 500s |
| email-revert.php | revert endpoint down or network error | NOBODY (catch, "Something went wrong") | ALARM | member's account-security recovery blocked |
| email/stop.php | Database::connection() throws | NOBODY (uncaught) | ALARM | unsubscribe flow broken |
| email/stop.php | Notify::fromStop throws | NOBODY (uncaught) | ALARM | unsubscribe flow broken |
| email/stop.php | Notify::stop write fails on POST | NOBODY (uncaught) | ALARM | person's opt-out not saved |
| email/unsubscribe.php | SesMail::fromToken / unsubscribe throws | NOBODY (uncaught) | ALARM | opt-out not saved |
| email/unsubscribe.php | SesMail::ready false | NOBODY (shows "isn't valid") | ALARM | opt-out silently broken |
| experiences/view.php | Experiences::ready/get throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Experiences::staffCan throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | GuideLinks::linkify or engage bar throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Journeys::get/author/media throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Links::resolve fails | NOBODY (catch, placeUrl '') | TICKET | place link silently lost |
| experiences/view.php | RecBulk::get throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | business listing query fails | NOBODY (uncaught) | ALARM | page 500s |
| faq.php | Switches::on throws | NOBODY (catch, switch off) | TICKET | switch fault hidden |
| faq.php | TV_SEARCH_LOCK constant missing | NOBODY (uncaught) | ALARM | page 500s |
| faq.php | faq_load parses malformed input | NOBODY (empty topics) | TICKET | content gone silently |
| faq.php | tv_faq_markdown empty or file unreadable | NOBODY (`@file_get_contents` suppresses) | TICKET | content gone silently |
| forgot-password.php | /api/auth/session.php fails | NOBODY (catch, "Something went wrong") | ALARM | member cannot reset password |
| forgot-password.php | API error with no message | NOBODY (shows "sent" text) | TICKET | error reads as success |
| forgot-password.php | Captcha::widget throws | NOBODY (uncaught, before form) | ALARM | form gone |
| forgot-password.php | request-reset.php network or 5xx | NOBODY (catch) | ALARM | member cannot reset password |
| gallery/album.php | $_SESSION csrf missing | NOBODY (empty token, later 403) | TICKET | owner's actions break |
| gallery/album.php | Gallery::album / canView throws | NOBODY (uncaught) | ALARM | album page 500s |
| gallery/album.php | GalleryModes::decorate, mark, albumItems throws | NOBODY (uncaught) | ALARM | album page 500s |
| gallery/album.php | MemberProfile::get throws | NOBODY (uncaught) | ALARM | page 500s |
| gallery/album.php | Store::on() false (S3 not set) | NOBODY (local file path) | TICKET | storage misconfigured |
| gallery/album.php | watermarkText throws (owner view) | NOBODY (uncaught) | ALARM | owner page 500s |
| gallery/api.php | Gallery::ensure throws (before try) | NOBODY (uncaught, shutdown JSON, logged) | ALARM | every gallery action breaks |
| gallery/api.php | RuntimeException (409) from DB or storage | NOBODY (`error_log('gallery: ')`) | TICKET | system fault hidden as user error |
| gallery/api.php | memory or time limit hit | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/api.php | unexpected Throwable (PDOException) | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/drop.php | Database::connection or guestAlbum throws | NOBODY (uncaught) | ALARM | guest photos down for visitors |
| gallery/drop.php | GUEST_HASH_KEY env missing | NOBODY (default secret used) | TICKET | weak guest key |
| gallery/drop.php | MemberProfile::get throws | NOBODY (catch, owner blank) | TICKET | owner name missing |
| gallery/drop.php | POST shutdown (memory, time) | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/index.php | Gallery::items, mark, albums, sharedWith throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | Gallery::sync or syncBusiness throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | GalleryCatalogs::of or documents throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | GalleryUses::forItems throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | RecordFiles::clientArt throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | docs_album API fails (client) | NOBODY (TvAsk.say) | TICKET | document upload broken |
| gallery/index.php | tv_stock_gallery_tab throws | NOBODY (uncaught) | ALARM | tab 500s |
| gallery/join.php | Gallery::join throws non-InvalidArgument | NOBODY (uncaught) | ALARM | invitation cannot be accepted |
| gallery/m.php | Gallery::item or canSee throws | NOBODY (uncaught, HTML 500) | ALARM | photos broken for visitors |
| gallery/m.php | GalleryModes::counted throws | NOBODY (uncaught) | TICKET | download count lost |
| gallery/m.php | GalleryModes::watermarked fails (GD) | NOBODY (uncaught) | TICKET | client photos missing |
| gallery/m.php | S3 unset and local file missing | NOBODY (404 text) | ALARM | visitors' photos missing |
| gallery/m.php | S3::presign throws (credentials) | NOBODY (uncaught) | ALARM | photos missing for visitors |
| guide/how.php | GuideLinks::linkify throws | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/how.php | HowGuides::get throws | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/how.php | engage bar or comments throws | NOBODY (uncaught) | ALARM | page 500s |
| guide/how.php | situations query fails | NOBODY (catch, help blank) | TICKET | help line silently lost |
| guide/personal.php | trip.php throws (delegated) | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/resources.php | ResourceGuides::ready false | NOBODY (shows "Guide not found") | TICKET | guides vanish silently |
| guide/resources.php | engage bar or linkify throws | NOBODY (uncaught) | ALARM | page 500s |
| guide/resources.php | guide or guideByArea throws | NOBODY (uncaught) | ALARM | resource page 500s |
| hub/build.php | Guides::place throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/build.php | Notify me POST fails | NOBODY (TvAsk.say) | TICKET | ask lost |
| hub/build.php | OnDemand::ready false | NOBODY (RuntimeException shown) | TICKET | build feature down |
| hub/build.php | Weather::stored throws | NOBODY (catch, silent) | TICKET | weather silently missing |
| hub/build.php | start POST fails or build status failed | NOBODY (say text shown) | TICKET | build stuck for visitors |
| hub/build.php | status polling drops (40 retries) | NOBODY (stops silently) | TICKET | build never reports |
| hub/build.php | townFor PDOException | NOBODY (`error_log('hub/build')`, generic msg) | ALARM | visitors can't ask for a guide |
| hub/index.php | /api/guide-live.php fails: NWS alerts hidden | NOBODY (client `unwait`, alerts never drawn) | ALARM | severe-weather alerts not shown to visitors |
| hub/index.php | /api/guide-live.php: weather missing | NOBODY (link to NWS shown) | TICKET | weather service down |
| hub/index.php | Community::directory or GroupGrowth::about throws | NOBODY (catch, []) | TICKET | groups silently missing |
| hub/index.php | Dossier::facts or Heritage::creditsFor throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Guides::indexable throws (before page) | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Guides::picks, landmarks, essentials, stripTowns throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Guides::syncTowns or fromQuery throws | NOBODY (`error_log`, "could not load" page) | ALARM | place guide down for visitors |
| hub/index.php | HelpFind::block throws | NOBODY (catch, `error_log`) | TICKET | help block missing |
| hub/index.php | JourneyPlan::forPlace throws | NOBODY (catch, []) | TICKET | suggested journeys missing |
| hub/index.php | LiveEvents::forPlace throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | PageCache::remember inner query throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | QuickBooksPay::staffHere throws (preview) | NOBODY (uncaught) | TICKET | preview only |
| hub/index.php | RecBulk::near throws | NOBODY (catch, outdoors blank) | TICKET | outdoors silently missing |
| hub/index.php | Roads511::roadsIn throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Stories::published throws | NOBODY (catch, null) | TICKET | story silently missing |
| hub/index.php | Weather::stored throws (server) | NOBODY (catch, silent) | TICKET | weather silently missing |
| hub/index.php | hub_neighbours PDO throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | hub_profile throws | NOBODY (catch, `error_log`, null) | TICKET | Living here missing |
| hub/index.php | hub_resources / ResourceGuides throws | NOBODY (uncaught) | ALARM | essentials 500 |
| hub/index.php | hub_support throws | NOBODY (catch, []) | TICKET | support list missing |
| hub/index.php | roads (AZ 511) unavailable | NOBODY (roads block stays hidden) | TICKET | outside service down |
| hub/index.php | tv_explore_hero throws | NOBODY (uncaught) | ALARM | page 500s |
| index.php | Blocks::zone fails | NOBODY (catch, error_log 'home zone') | TICKET | system fault, zone missing until fixed |
| index.php | Community/LiveEvents/Journeys/Gallery/business feed query fails | NOBODY (catch, error_log 'home …') | TICKET | feed section silently empty while DB fails; system fault that stays down |
| index.php | Database::connection() throws | NOBODY (caught, $hm_pdo = null) | ALARM | home page loses every live section; visitor harm, site down |
| index.php | acting bar / context-switcher throws | NOBODY (catch, error_log 'acting bar') | TICKET | system fault, page keeps running; stays down until fixed |
| join.php | Auth::register / Clients::claim PDOException | NOBODY (error_log, generic message) | PULSE | a person must retry or ask for new invite; their step |
| join.php | invite lookup or Clients::get DB error | NOBODY (uncaught, page fails 500) | ALARM | visitor/client cannot claim place; live harm |
| journeys/suggested.php | JourneyPlan/Guides lookup throws | NOBODY (uncaught 500) | TICKET | system fault on public page; stays down |
| journeys/view.php | Journeys::get/visible DB error | NOBODY (uncaught 500) | ALARM | published journey down for visitors; site harm |
| journeys/view.php | Links::resolve / GuideLinks fail | NOBODY (try/catch swallowed at Links; GuideLinks uncaught) | TICKET | page degrades, system fault stays down |
| listing/api/claim.php | Claims not ready | NOBODY (503 to caller) | TICKET | feature off until migration run; system fault |
| listing/api/claim.php | DomainException missing prerequisites | NOBODY (428 needs) | PULSE | person's step |
| listing/api/claim.php | Throwable (DB, SMTP) | NOBODY (error_log, 500 to caller) | TICKET | SMTP or DB fault stays down; live claims blocked |
| listing/api/claim.php | needs (email, phone, age) | NOBODY (428 to caller) | PULSE | the person must confirm email/phone/age |
| listing/api/evidence.php | Identity/owner query DB error | NOBODY (uncaught 500) | TICKET | owner-only tool; system fault |
| listing/api/leave.php | ListingMessages not ready | NOBODY (503) | TICKET | feature off; system fault |
| listing/api/leave.php | leave/reply DB or mail error (uncaught) | NOBODY (500) | TICKET | visitor's message lost, system fault |
| listing/api/referral/confirm.php | DB error on referral lookup/update | NOBODY (uncaught 500) | TICKET | referral flow broken, stays down |
| listing/api/update-metadata.php | DB error on owner query | NOBODY (uncaught 500) | TICKET | owner edits fail, system fault |
| listing/api/update-metadata.php | SearchIndex reindex throws | NOBODY (swallowed) | TICKET | search stale; system fault |
| listing/api/vouch.php | DB error on voucher/target lookup | NOBODY (uncaught 500) | TICKET | vouching broken, system fault |
| listing/businessportal.php | Claims/Team/query DB error | NOBODY (uncaught 500) | TICKET | owner dashboard down; system fault |
| listing/confirm.php | ListingMessages::confirm throws | NOBODY (uncaught) | TICKET | confirm page broken; system fault |
| listing/confirm.php | help form Throwable | NOBODY (error_log, message) | TICKET | team-request lost; system fault |
| listing/location.php | ListingLocation::get DB error | NOBODY (uncaught 500) | TICKET | page down; system fault |
| listing/requests.php | ListingMessages::fromToken DB error | NOBODY (uncaught) | TICKET | opt-out links broken; system fault |
| listing/requests.php | Throwable on stop/spam | NOBODY (error_log, message) | ALARM | a visitor's stop/spam request fails and mail keeps going; live harm to members |
| listing/view.php | SuggestionActions/ListingActions/Hours/Confidence errors | NOBODY (uncaught or swallowed) | TICKET | page partly broken; system fault |
| listing/view.php | main listing query error | NOBODY (caught, error_log, "could not load") | ALARM | public listing down for visitors; live harm |
| login.php | captcha/session fetch fails in JS | NOBODY (shows "Something went wrong") | ALARM | members cannot sign in; live harm |
| login.php | tv_google_session / SignInLinks throws | NOBODY (uncaught) | TICKET | sign-in page broken; system fault |
| market/cart.php | MarketCheckout/KindCheckout DB error | NOBODY (uncaught 500) | ALARM | checkout down; money flow stopped |
| market/cart.php | market-pay.php post fails | NOBODY (message shown) | PULSE | buyer or seller must retry or act on the order |
| market/cart.php | payment script (Stripe/Square) fails to load | NOBODY (TvAsk message) | ALARM | buyers cannot pay; money harm |
| market/download.php | KindCheckout::download DB error | NOBODY (uncaught, 404 page) | TICKET | paid buyer cannot get file; system fault |
| market/download.php | file missing from storage | NOBODY (404 message "ask the seller") | PULSE | seller must re-upload the file; their step |
| market/index.php | Card or page-shell render fatal | NOBODY: fatal | ALARM | Marketplace page down |
| market/index.php | Saves query PDOException | NOBODY: uncaught | TICKET | Saved state lost, no money |
| market/index.php | `Market::categories` / `Market::browse` DB error | NOBODY: uncaught | ALARM | Marketplace down for every visitor |
| market/index.php | `Market::count` / `MarketBiz::count` DB error | NOBODY: uncaught | ALARM | Page breaks for visitors |
| market/index.php | `Market::ready` false (migration not run) | NOBODY: empty grid, "runs by itself" | TICKET if it stays down | System fault, page empty |
| market/index.php | `Market::setting` / `outCount` throws (post-cap check) | NOBODY: swallowed | TICKET | Cap gate silently skipped |
| market/index.php | `MarketBiz::browse` / `ready` DB error | NOBODY: uncaught | ALARM | Businesses' items vanish from site |
| market/item.php | `Inform::disclosure` throws | NOBODY: `catch (Throwable)` swallowed | ALARM | Required seller disclosure omitted |
| market/item.php | `MarketBiz::get` / `canSee` DB error | NOBODY: uncaught | ALARM | Item page down |
| market/item.php | `MarketBiz::ready` false | NOBODY: shows "isn't up" | TICKET if it stays down | System fault hides all items |
| market/item.php | `MarketCheckout::buyable` / `available` error | NOBODY: uncaught | ALARM | Buy flow stops |
| market/item.php | `MarketOffers::forItem` DB error | NOBODY: uncaught | ALARM | Offer flow stops |
| market/item.php | `StorePolicies::box` / `MarketRules::notice` error | NOBODY: uncaught | ALARM | Policies and notices not shown before sale |
| market/order.php | Policy snapshot JSON bad | NOBODY: skipped silently | TICKET | Policies under which order was placed lost |
| market/order.php | `KindCheckout::tickets` / `downloads` DB error | NOBODY: uncaught | ALARM | Paid tickets or files unavailable |
| market/order.php | `MarketBiz::get` for download item fails | NOBODY: uncaught | TICKET | Name missing, file still reachable |
| market/order.php | `MarketCheckout::instructions` / `money` fault | NOBODY: uncaught | ALARM | Buyer can't pay (direct way) |
| market/order.php | `MarketCheckout::ready` false | NOBODY: 404 "isn't here" | TICKET if it stays down | System fault shows buyer no order |
| market/order.php | `MarketPay::subscription` throws | NOBODY: swallowed, "ask business" | ALARM | Recurring charge state unknown |
| market/order.php | `byToken` DB error | NOBODY: uncaught | ALARM | Buyer can't see paid order |
| market/order.php | `confirmAndMark` throws after return from gateway | NOBODY: `catch (Throwable)`, `error_log` | ALARM | Paid order shows unpaid; money unclear |
| market/order.php | `onTeam` / `Market::isStaff` DB error | NOBODY: uncaught | ALARM | Order access wrongly refused |
| market/rules.php | RULES table malformed | NOBODY: fatal | TICKET | System fault |
| market/rules.php | `Database::connection` throws | NOBODY: swallowed, null passed to check | TICKET | Rules check degrades silently |
| market/rules.php | `MarketRules::check` / `forCatalog` throws | NOBODY: uncaught | TICKET | Info page down, no money |
| market/ticket.php | Check-in API write fails | NOBODY: TvAsk message | ALARM | Entry blocked at live event |
| market/ticket.php | `KindCheckout::ticket` DB error | NOBODY: uncaught | ALARM | Door can't validate tickets |
| market/ticket.php | `MarketBiz::entity` / `ItemKinds::facts` DB error | NOBODY: uncaught | TICKET | Event details missing, ticket still valid |
| market/ticket.php | `MarketCheckout::get` fails | NOBODY: uncaught | ALARM | Ticket can't be validated |
| market/ticket.php | `Qr::svg` fails | NOBODY: uncaught | ALARM | Ticket can't be shown at door |
| market/view.php | Client `tvMarketPost` message fails (network or 5xx, JS line ~"send") | NOBODY (`TvAsk.say` error shown to user) | ALARM (trip) if 5xx; NOBODY if 4xx | Visitor message can't reach seller; 5xx stops the flow |
| market/view.php | Client note report: session or engage fetch fails (JS) | NOBODY (error shown; `.catch` absent, so silent stall) | TICKET | Report silently lost; system fault |
| market/view.php | Client offer send fails (JS "offer") | NOBODY (error shown, button re-enabled) | ALARM (trip) if 5xx; NOBODY if 4xx | Money-adjacent offer lost; 5xx stops the flow |
| market/view.php | DB connection fails at `Database::connection()` (line 15) | NOBODY (uncaught exception; Database shutdown handler only if its path reaches it) | ALARM (trip) | Visitor page can't load; stops the flow |
| market/view.php | Engage bar include or `tv_engage_bar()` fails (line 62) | NOBODY (uncaught) | TICKET | Page renders without engage bar; system fault |
| market/view.php | Photo file missing or broken image | NOBODY (browser broken image) | TICKET | Stays broken until a person fixes the record |
| market/view.php | `Market::photos()` / `Market::seller()` DB error (lines 25–26) | NOBODY (uncaught) | ALARM (trip) | Page can't render its core content |
| market/view.php | `Market::ready()` / `Market::get()` DB error (line 16) | NOBODY (uncaught) | ALARM (trip) | Post page down for visitors |
| market/view.php | `MarketOffers::forPost/trades/notesAbout` DB error (lines 31–36) | NOBODY (uncaught) | TICKET | Offers or seller notes missing; the page still works |
| market/view.php | `MarketOffers::ready()` false (line 30) | NOBODY (offers section hidden silently) | TICKET | Offers feature unavailable with no owner |
| market/view.php | `admin_access` staff check query fails (line 19) | NOBODY (`catch (Throwable) {}`, swallowed) | TICKET | System fault, page degrades to non-staff view and stays down |
| market/view.php | `json_decode` of `fields` invalid (line 37) | NOBODY (`?: []` swallowed) | TICKET | Bad stored data; should be found and fixed |
| market/view.php | `tv_market_js()` or `link-button.js` missing | NOBODY (buttons inert) | TICKET | Stays down until deploy fixed |
| media.php | Object missing in S3 | NOBODY (browser gets S3 404) | TICKET | Persistent missing photo needs a person |
| media.php | `S3::presign()` throws (creds, bucket, clock) (line 13) | NOBODY (uncaught, 500 to visitor) | ALARM (trip) | Photos broken for visitors; live harm |
| media.php | `S3_PUBLIC_BASE` malformed, redirect goes nowhere | NOBODY (301 sent) | TICKET | Stays broken until config fixed |
| media.php | `Store::on()` false (S3 not configured) | NOBODY (404 returned to every photo) | TICKET | System config down; all photos 404 and stay down |
| nexus.php | Website value invalid URL | NOBODY (link rendered as-is) | TICKET | Bad stored data; visitor gets broken link |
| nexus.php | `Nexus::bySlug()` DB error (line 12) | NOBODY (uncaught) | ALARM (trip) | Org pages down for visitors |
| nexus.php | `Nexus::get()` parent missing (line 22) | NOBODY (parent link dropped) | TICKET | Broken hierarchy data stays wrong |
| nexus.php | `Nexus::members()` / `Nexus::all()` DB error (lines 20, 23) | NOBODY (uncaught) | ALARM (trip) | Locations list can't render |
| nexus.php | `Nexus::ready()` false (line 12) | NOBODY (404 "isn't listed") | TICKET | Feature unavailable; looks like missing org |
| order.php | QuickBooks / Go script blocked (outside service down) | NOBODY (client-side; no server signal) | ALARM (trip) | Card payment stops; no server sees it today |
| order.php | `/api/order-proof.php` fetch fails | NOBODY (broken image, client-side) | TICKET | System fault; stays down |
| order.php | `/api/wire-card.php` image fails | NOBODY (broken image, client-side) | ALARM (trip) | Client cannot see wire details; money |
| order.php | `Collateral::onOrder` or render-time DB error | NOBODY (uncaught) | ALARM (trip) | Page stops rendering |
| order.php | `Products::ready` or `ClientOrders::byToken` DB error (top of page, outside try) | NOBODY (uncaught; Database.php shutdown only if its path is reached) | ALARM (trip) | Client order page stops; money and approvals blocked |
| order.php | `QrIssue::allowOrder` / `QrIssue::owned` failure | NOBODY (uncaught) | ALARM (trip) | GO Code downloads blocked |
| order.php | `Shipments::mode` / `ClientOrders::shipping` exception at render | NOBODY (uncaught) | ALARM (trip) | Page stops rendering |
| order.php | `approve` invoice / tax / QuickBooks failure | NOBODY (`error_log` + generic flash) | ALARM (trip) | Order cannot be invoiced; money |
| order.php | `choosePay` / `reportPay` DB error | NOBODY (`error_log` + generic flash) | ALARM (trip) | Payment cannot be recorded; money |
| order.php | `confirmReceived` DB error | NOBODY (generic flash) | TICKET | System fault; stays down until fixed |
| order.php | `decideProof` PDOException | NOBODY (`error_log` + generic flash) | ALARM (trip) | Client cannot approve proofs; flow stopped |
| order.php | `problem()` fails to record or open ticket | NOBODY (generic flash claims "We have it") | ALARM (trip) | Client's problem report may be lost; member harm |
| order.php | `reorder` `askReorder` failure | NOBODY (uncaught or generic flash) | ALARM (trip) | Reorder lost; money |
| order.php | `wireSendCode` email/outside service down | NOBODY (generic flash) | ALARM (trip) | Client blocked from wire details; money |
| our-approach.php | `tv_page_start` / page-shell error (uncaught) | NOBODY (uncaught) | ALARM (trip) | Visitor page down |
| pages/form.php | Captcha service down (`Captcha::verify` RuntimeException) | NOBODY (400 to caller, same path as rejection) | ALARM (trip) | All visitor forms blocked; visitor harm |
| pages/form.php | DB error in `SitePages::ensure` or connection | NOBODY (uncaught) | ALARM (trip) | Visitor messages cannot be taken |
| pages/form.php | Lead to Customers fails inside `submit` | NOBODY (unknown path; returns to caller) | ALARM (trip) | Lead lost; visitor harm |
| pages/form.php | `SitePages::submit` PDOException (not caught by RuntimeException catch) | NOBODY (uncaught; visitor sees generic failure) | ALARM (trip) | Visitor's message lost |
| pages/sitemap.php | DB error in `SitePages::all` (uncaught) | NOBODY (broken XML served) | TICKET | System fault; SEO stays down |
| pages/sitemap.php | `SitePages::url` or date parse failure | NOBODY (uncaught) | TICKET | System fault; stays down |
| pages/view.php | `Blocks::zone` failure | NOBODY (uncaught or partial page) | TICKET | Page partly missing; system fault |
| pages/view.php | `Captcha::widget()` failure | NOBODY (uncaught) | ALARM (trip) | Contact form stops; visitor harm |
| pages/view.php | `IntakeStager::canUseIntake` throws (staff check) | NOBODY (uncaught) | TICKET | Staff cannot see drafts; system fault |
| pages/view.php | `SitePages::bySlug` DB error (uncaught) | NOBODY (uncaught) | ALARM (trip) | Public page down; visitor harm |
| pages/view.php | `admin_access` query error swallowed (`catch (Throwable) {}`) | NOBODY (silent) | TICKET | Staff check fails silently; system fault |
| place/landmark.php | Map or maps-send script fails | NOBODY: client-side, no report | TICKET | Stays down; visitor-facing tool |
| place/landmark.php | Nation rules missing on sovereign land | NOBODY: falls back to generic text silently | ALARM | Visitor could be sent onto land without a checked welcome; live harm |
| place/landmark.php | `Guides::lineAbout` fails | NOBODY: uncaught | TICKET | System fault; guide quote missing |
| place/landmark.php | `Landmarks::pairs` / `outing` throws | NOBODY: `catch (Throwable)` then `error_log` (`pairs ...`) | TICKET | Swallowed; sections vanish with no owner |
| place/landmark.php | `Landmarks::story` throws | NOBODY: uncaught, `$story = ...` | TICKET | System fault; story-only page stays down |
| place/landmark.php | `Nations::byShape` / `Nations::label` fails | NOBODY: uncaught | TICKET | System fault; nation notice broken |
| place/landmark.php | `PlaceFinder::wantAbout` fails | NOBODY: uncaught, line `PlaceFinder::wantAbout` | TICKET | System fault; description never written |
| place/landmark.php | `tv_engage_bar` / `tv_featured_in` / `tv_engage_comments` fails | NOBODY: uncaught | TICKET | System fault; component stays down |
| place/landmark.php | `zip_coordinates` query fails | NOBODY: uncaught `$st->execute` | TICKET | System fault; distance line missing |
| place/recreation.php | Map fetch to `/api/search.php` fails | NOBODY: client-side `.then` chain, no report | TICKET | Stays down; visitor-facing tool |
| place/recreation.php | `PlaceScope::publicName` throws | NOBODY: inside the same silent catch | TICKET | Swallowed; wrong or missing town name |
| place/recreation.php | `RecBulk::get` DB error | NOBODY: uncaught | TICKET | System fault; page stays down |
| place/recreation.php | `loaded_at` null or bad | NOBODY: `date('M Y', strtotime(...))` | TICKET | Data fault; shows a wrong "updated" date |
| place/recreation.php | `micro_clusters` query fails | NOBODY: `catch (Throwable) { $near = null; }` | TICKET | Swallowed; "near" context lost silently |
| place/recreation.php | `tv_featured_in` / `tv_engage_comments` fails | NOBODY: uncaught | TICKET | System fault; component stays down |
| plans.php | Billing::PLANS / Billing::allowance() throws on list view | NOBODY (uncaught, list `foreach`) | ALARM | Plan list fails for members |
| plans.php | Billing::ready() false | NOBODY (`$allowed` false; shows "Only the owner…") | TICKET | System fault that stays down; the message wrongly blames the user |
| plans.php | Billing::selfTrialWhyNot() throws | NOBODY (uncaught, `if ($type === 'user' && …)`) | ALARM | Blocks the page for personal plans |
| plans.php | Bootstrap or lib require fails (missing file) | NOBODY (fatal before any output) | ALARM | Whole site page down |
| plans.php | Card declined on renewal (`past_due`) | NOBODY (text on page only) | PULSE | Person must update the card |
| plans.php | Database::connection() throws on page load | NOBODY (uncaught; `$pdo = Database::connection()`) | ALARM | Member's plan page down, money flow stopped |
| plans.php | EarnedStorage not ready | NOBODY (shows "Coming within the hour") | TICKET | Stays down past the hour; system fault |
| plans.php | EarnedStorage::recount() throws | NOBODY (caught, `error_log('earned recount…')`) | TICKET | Repeats daily, stays down; system fault |
| plans.php | EarnedStorage::status() throws (not in try) | NOBODY (uncaught, `$es = EarnedStorage::status`) | ALARM | Blocks the page for personal plans |
| plans.php | Go.call to /api/plans.php fails with 5xx or timeout on start/card/change | NOBODY (error shown in `[data-err]`) | ALARM | Money path broken for members |
| plans.php | Initial `api({action:'status'})` fails (no catch) | NOBODY (unhandled; page stays blank) | TICKET | System fault that stays down |
| plans.php | Intuit card script blocked or fails to load (Go.cardForm) | NOBODY (not handled in file) | ALARM | Outside service down; payments stop |
| plans.php | Quote call in action() fails (no catch on `Go.call(...).then`) | NOBODY (unhandled rejection; panel stays empty) | ALARM | Blocks the sale |
| plans.php | Stale pack key (`V.packs` lookup undefined) | NOBODY (uncaught JS TypeError on `pk.name`) | TICKET | Code fault |
| plans.php | TvAsk or Go helper missing (JS error on stop, add, or pack click) | NOBODY (uncaught JS) | TICKET | Code fault that stays down |
| plans.php | `$mine` query fails (`entities` list) | NOBODY (uncaught, `$mine->execute`) | ALARM | Member cannot reach any plan page |
| privacy.php | Choices card fails to load (`data-choices-card`) | NOBODY: client-side "Loading your choices…" stays | TICKET | Stays down; consent control unusable |
| privacy.php | Draft banner shown live | NOBODY: `tv_placeholder_banner` renders regardless | TICKET | Content fault; no owner is told |
| privacy.php | `LegalTexts::live` throws | NOBODY: `catch` then `error_log('privacy page...')`, falls back to draft | ALARM | Public legal page shows the draft text; visitor rights misstated |
| privacy.php | `tv_page_start` / page shell fails | NOBODY: uncaught | TICKET | System fault; page stays down |
| promo.php | `$_SESSION['tv_go_promo']` not set | NOBODY: silent, cart lacks promo | ALARM | Customer loses a promised discount; money |
| promo.php | `Auth::currentUser` throws | NOBODY: uncaught | TICKET | System fault; page shows wrong sign-in state |
| promo.php | `Promotions::byCode` DB error | NOBODY: uncaught | ALARM | Stops the GO Code offer flow; money |
| promo.php | `Promotions::targets` returns bad data | NOBODY: no check | TICKET | Data fault; wrong buttons shown |
| promo.php | `entities` query fails | NOBODY: uncaught `$st->execute` | ALARM | Breaks listing claim and plan path; money |
| q-file.php | `BizFiles::send` fails mid-stream (S3 down) | NOBODY: uncaught | ALARM | Stops proof delivery; money |
| q-file.php | `BizQuotes::byToken` throws | NOBODY: same silent catch | ALARM | Customer locked out of quote proof; money |
| q-file.php | `BusinessData::open` throws | NOBODY: `catch` then `error_log`, returns 404 | ALARM | Customer can't see proof; masks outage as "not here"; money |
| q.php | APP_SECRET/DB_PASSWORD unset (csrf key fallback 'tv') | NOBODY: silent fallback | TICKET | weak key, system fault that stays down |
| q.php | BizQuotes/BizFiles throws a non-InvalidArgument error | NOBODY: not caught by catch(InvalidArgumentException); fatal | ALARM | visitor's approval/payment flow stops |
| q.php | BusinessData::open or byToken throws | NOBODY: catch logs via error_log (q.php try block) | TICKET | system fault, page shows not-found, staying down |
| q.php | DB connect/lookup of owner fails | NOBODY: Database::connection() uncaught in q.php, PHP fatal | ALARM | public page down for visitors |
| q.php | Mailer::send fails in $tell | NOBODY: caught, error_log only (q.php tell) | TICKET | business not told, system fault that stays down |
| q.php | proof/file decision write fails | NOBODY: not caught by InvalidArgumentException catch | ALARM | customer's approval lost, money-adjacent flow |
| qr/cart.php | Qr::TYPES / page-shell render fails | NOBODY: uncaught fatal | TICKET | page down, system fault |
| qr/cart.php | QrIssue::cart or CartPlans::groups throws | NOBODY: swallowed by catch (Throwable) | ALARM | cart count/checkout blocked, money flow |
| qr/cart.php | client checkout, pay or domain call fails (JS Go.go) | NOBODY: shown via TvAsk.say to the user | ALARM | payment failure on live money flow; route to ALARM if the API failure rate trips |
| qr/index.php | /api/qr.php preview fails (fetch catch) | NOBODY: msg shown "Couldn't draw it" | TICKET | system fault that stays down |
| qr/index.php | QrIssue or go-codes render fails | NOBODY: uncaught fatal | TICKET | page down, system fault |
| qr/manage.php | Dynamic QR list fails | NOBODY: planBox text shows error | TICKET | system fault stays down |
| qr/manage.php | Go.status() fails | NOBODY: shown in #go-mine text | TICKET | system fault stays down |
| qr/manage.php | QrIssue::byToken or claim throws | NOBODY: uncaught fatal | ALARM | buyer cannot reach codes they paid for |
| qr/manage.php | refresh poll fails | NOBODY: retried every 15s, silent | TICKET | payment status stuck, system fault |
| register.php | Captcha::widget fails or network error | NOBODY: "Something went wrong" | TICKET | sign-up blocked, system fault |
| register.php | tv_google_session or GoogleAuth::pending throws | NOBODY: uncaught fatal | ALARM | sign-up blocked for every new user |
| reset-password.php | session.php fetch fails | NOBODY: caught, generic message | TICKET | reset blocked, stays down |
| shop/domains.php | Roles::current throws | NOBODY: swallowed (catch Throwable) | TICKET | falls back to member scope silently, system fault |
| shop/domains.php | tv_domains_view render fails | NOBODY: uncaught fatal | ALARM | domain sales page down |
| shop/index.php | Billing::canManage/planPrice/oneMonthWhyNot throws | NOBODY: uncaught fatal | ALARM | Shop page down, sales lost |
| shop/index.php | Billing::ready / allowance / CartPlans throws | NOBODY: swallowed (catch Throwable) | ALARM | plan prices and cart counts wrong, money flow |
| shop/index.php | QrIssue::cart throws | NOBODY: swallowed | ALARM | cart count wrong at checkout |
| shop/index.php | tv_nonce or cart JS Go.go fails | NOBODY: TvAsk.say to user | ALARM | add-to-cart fails on live sales |
| sitemap.php | Staging::here or DB connect fails | NOBODY: uncaught fatal | TICKET | search indexing broken, stays down |
| sitemap.php | listing/guide/journey queries fail | NOBODY: caught, error_log (sitemap catch) | TICKET | partial sitemap, system fault stays down |
| stg-enter.php | DB error in TestAccounts or session | NOBODY: error_log only (catch) | TICKET | staging entry broken, staff-only, stays down |
| stg-enter.php | Database::readEnv / connection fails | NOBODY: uncaught fatal | TICKET | staging only, system fault |
| takedown.php | Takedowns::describe / facts query throws | NOBODY: swallowed (catch $e) | TICKET | takedown form broken, system fault |
| takedown.php | Takedowns::file DB failure | NOBODY: caught only InvalidArgument/RuntimeException; PDOException fatal | ALARM | a legal takedown request lost; safety/legal duty |
| terms.php | LegalTexts::live throws | NOBODY: error_log, falls back to draft text | TICKET | legal page shows draft text, system fault stays down |
| terms.php | tv_page_start render fails | NOBODY: uncaught fatal | ALARM | legal page down, EULA link for Intuit |
| trip/index.php | trip.php fails (includes its own handling) | NOBODY: uncaught; no handler here | TICKET | shared trip page down |
| two-step.php | DB connection fails | NOBODY: uncaught fatal | ALARM | staff admin locked out |
| two-step.php | TwoStep::send fails | NOBODY: error shown to staff | TICKET | staff sign-in blocked, stays down |
| user/accounts.php | Account switch POST fails | NOBODY: `TvAsk.say` message only | TICKET | Stays down; switching blocked |
| user/accounts.php | Both `entities` queries fail | NOBODY: both `catch (PDOException) {}` | TICKET | Swallowed; listings silently missing |
| user/accounts.php | Context switch POST fails | NOBODY: `TvAsk.say` message only | TICKET | Stays down; switching blocked |
| user/accounts.php | `Roles::current` / `contexts` throws | NOBODY: uncaught | TICKET | System fault; account page stays down |
| user/accounts.php | `StaffLogin::otherAccount` throws | NOBODY: `catch` then `error_log('accounts...')` | TICKET | Swallowed; staff link missing |
| user/api/bell.php | Staff count: PageCache read fails | NOBODY (`catch` → empty, `$n` stays null) | TICKET | System fault, cache is silent |
| user/api/bell.php | Staff count: `tv_pulse_bell_n` / `Pulse::items` fails | NOBODY (`error_log` then `$n = 0`) | TICKET | Wrong count of 0 hides critical items |
| user/api/bell.php | Uncaught DB failure at `Database::connection()` | NOBODY (no catch in file) | ALARM | Breaks every signed-in page's bell |
| user/api/bell.php | `BizMessages::personUnread` / `staffUnread` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down, count stays 0 |
| user/api/bell.php | `BizMessages::ready` false (migration not run) | NOBODY (counts silently skipped) | TICKET | Feature off with no signal |
| user/api/bell.php | `GuestInquiries.php` missing | NOBODY (`is_file` skip) | TICKET | Deploy fault, silent |
| user/api/bell.php | `GuestInquiries::staffUnread` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down |
| user/api/bell.php | `MemberPulse::needs` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down |
| user/api/bell.php | `Notify::unreadForBell` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down |
| user/api/bell.php | `People::tableExists` / `People::waiting` throws | NOBODY (`error_log` line "bell people") | TICKET | Stays down, missing count |
| user/api/business-messages.php | Guest questions not switched on | NOBODY (503) | TICKET | Deploy fault |
| user/api/business-messages.php | `BizMessages::answerAsk` DB failure | NOBODY (uncaught) | PULSE | Person's ask answer not saved; they must retry |
| user/api/business-messages.php | `BizMessages::personSend` / `bizReply` DB failure | NOBODY (uncaught, no call in file) | ALARM | Messages between people and businesses stop |
| user/api/business-messages.php | `BizMessages::ready` false (migration not run) | NOBODY (`Response::error` 503, top of file) | TICKET | Deploy fault, stays down |
| user/api/business-messages.php | `BizMessages::setMute` DB failure | NOBODY (uncaught) | PULSE | Person's mute not saved |
| user/api/business-messages.php | `GuestInquiries::bizReply` email fails | NOBODY (uncaught, no call in file) | ALARM | Visitor's question goes unanswered |
| user/api/business-messages.php | `Reports::ready` false / `Reports::file` throws | NOBODY (503 / uncaught) | TICKET | Stays down; report lost |
| user/api/business-messages.php | `sendOffer` / `sendAsk` fails | NOBODY (uncaught) | PULSE | Business must redo its step |
| user/api/comms.php | Staff setting check fails | NOBODY (`catch (Throwable) {}` swallowed) | TICKET | Staff channels silently missing |
| user/api/comms.php | `Notify::setChannel` / `setQuiet` / `setDigest` DB failure | NOBODY (uncaught) | PULSE | Person's preference not saved, retry |
| user/api/comms.php | `Notify::settings` throws (GET) | NOBODY (uncaught) | TICKET | Settings page empty |
| user/api/comms.php | `Roles::contexts` throws (GET) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | Community tables not ready | NOBODY (503, top of file) | TICKET | Deploy fault |
| user/api/community.php | Grow parts not ready | NOBODY (503 on POST default, silent empty on GET) | TICKET | Feature off with no signal |
| user/api/community.php | `Community::directory` DB failure | NOBODY (uncaught) | ALARM | Members can't find groups |
| user/api/community.php | `Community::reportQueue` / `growPart` / `Community::members` throws | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `GroupGrowth.php` / `GroupChapters.php` missing | NOBODY (fatal, uncaught) | TICKET | Deploy fault |
| user/api/community.php | `MemberVerification::consented` throws (directory) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `Reports::routeReady` false | NOBODY (silently routes to Traversence) | TICKET | Routing fault unseen |
| user/api/community.php | `Team::listingsOf` throws (start form) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `admin_access` lookup swallowed | NOBODY (`catch (Throwable) {}`) | TICKET | Admin rights silently off |
| user/api/community.php | `chapter_*`, `welcome`, `tags`, `place_*` fails | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `code_make` / `code_off` fails | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `create` fails (incl. `MemberVerification::accept`) | NOBODY (uncaught) | ALARM | Member's action stops |
| user/api/community.php | `help` (`askHelp`) fails | NOBODY (uncaught) | PULSE | Person's request lost, must resend |
| user/api/community.php | `invite` email send fails (inside GroupGrowth::invite) | NOBODY (`skipped` list, no call) | TICKET | Invites silently not sent |
| user/api/community.php | `join` fails on DB error | NOBODY (uncaught) | ALARM | Member can't join |
| user/api/community.php | `post` fails on DB error | NOBODY (uncaught) | ALARM | Members can't post |
| user/api/community.php | `remove_post` / `report_decide` fails | NOBODY (uncaught) | PULSE | Moderator's step not done |
| user/api/community.php | `report` (kind unsafe) fails in `Reports::file` | NOBODY (uncaught) | ALARM | Danger report not received |
| user/api/community.php | `report` (other) fails in `Reports::file` | NOBODY (uncaught) | TICKET | Stays down |
| user/api/consent.php | Consent tables not ready | NOBODY (503) | TICKET | Deploy fault |
| user/api/consent.php | `Consent::all` throws (GET) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/consent.php | `Consent::set` DB failure | NOBODY (uncaught) | PULSE | Person's consent not saved, must retry |
| user/api/consent.php | `MemberVerification::status` throws | NOBODY (uncaught, in `$extra`) | TICKET | Stays down |
| user/api/context.php | Grant/revoke DB error (`PDOException`) | NOBODY (500, `error_log`) | TICKET | Stays down |
| user/api/context.php | `Roles::current` throws (every request) | NOBODY (500, `error_log` in Throwable catch) | ALARM | Breaks every member's context |
| user/api/context.php | `Roles::team` / `Roles::contexts` fails (GET) | NOBODY (500, `error_log`) | TICKET | Stays down |
| user/api/context.php | `StaffLogin::switchTo` fails | NOBODY (500, `error_log`) | TICKET | Stays down |
| user/api/delete-account.php | APP_URL unset (restore link broken) | NOBODY: silent empty string | TICKET | System config fault |
| user/api/delete-account.php | AccountDeletion::run/close throws non-Runtime error | NOBODY: uncaught | ALARM (trip) | Deletion half-done; member's data state at risk |
| user/api/delete-account.php | Database::connection() throws (site DB down) | NOBODY: uncaught, Database.php shutdown only if reached | ALARM (trip) | Member can't close or delete account; DB is a live duty |
| user/api/delete-account.php | goodbye or closing email fails (AccountDeletion::mail) | NOBODY: not shown in file (assumed swallowed) | TICKET | System fault that stays down |
| user/api/links.php | Consent::ready/active throws (DB) | NOBODY: uncaught | ALARM (trip) | Blocks linking for members |
| user/api/links.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Linking (and feeds) down for all members |
| user/api/links.php | Links table missing (503) | NOBODY: `Response::error` 503 | TICKET | Migration not run; stays down until fixed |
| user/api/links.php | Links::feed/all/states non-InvalidArgument error | NOBODY: uncaught (catch only InvalidArgument) | TICKET | Feed query fault, stays down |
| user/api/mailboxes.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Mail in Pulse down for members |
| user/api/mailboxes.php | Mailboxes not ready (503) | NOBODY: 503 to caller | TICKET | Update hasn't run; stays down |
| user/api/mailboxes.php | connect bad credentials / reconnect password wrong | NOBODY: 422 or 500 | PULSE | Person must re-enter password |
| user/api/mailboxes.php | from_msg Notify::one/body fails | NOBODY: Throwable → 500 | TICKET | System fault |
| user/api/mailboxes.php | send fails (SMTP down) | NOBODY: Throwable → error_log + 500 | ALARM (trip) | Member's outgoing mail stopped |
| user/api/mailboxes.php | syncFor fails against outside mail server (GET) | NOBODY: Throwable → error_log + 500 | TICKET | Outside service down, stays down |
| user/api/marketing.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Marketing settings down for members |
| user/api/marketing.php | Marketing table missing (503) | NOBODY: 503 | TICKET | Migration not run |
| user/api/marketing.php | sharesReady false (503) | NOBODY: 503 | TICKET | Migration not run |
| user/api/marketing.php | subscribe/unsubscribe/setMaster throws | NOBODY: uncaught | ALARM (trip) | Opt-out may not be saved: consent harm |
| user/api/marks.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Pulse marks down for all users |
| user/api/marks.php | PulseMarks::ready false | NOBODY: `ready` flag in GET only | TICKET | Feature not switched on; system fault |
| user/api/marks.php | Throwable (DB or other) | NOBODY: error_log + 500 | TICKET | Marks don't save; system fault, stays down |
| user/api/marks.php | from_msg Notify body fails | NOBODY: Throwable → 500 | TICKET | System fault |
| user/api/member-profile.php | MemberProfile::get throws on GET (outside try) | NOBODY: uncaught | ALARM (trip) | Member can't see own profile; DB fault |
| user/api/member-profile.php | photo storage write fails | NOBODY: error_log + 500 | TICKET | System fault, stays down |
| user/api/member-profile.php | save/publish/frame/remove throws non-Invalid (DB) | NOBODY: error_log + 500 | ALARM (trip) | Member's profile edits lost; DB fault |
| user/api/notice.php | DB error on POST actions (non-InvalidArgument) | NOBODY: uncaught fatal | ALARM | Member's notice actions stop; Database.php shutdown counted only if reached, not shown |
| user/api/notice.php | GET DB error (`Standing::current`/`history`) | NOBODY: uncaught, no try on GET path | ALARM | Member can't see their notice of action; stops a flow |
| user/api/notice.php | Standing tables not set up (`Standing::ready` false) | NOBODY: `Response::error` 503, line 12 | TICKET | System fault that stays down until configured |
| user/api/notice.php | `resend` email send fails (outside email/SES down) | NOBODY: uncaught, `Standing::resendLink` | TICKET | Email service outage that stays down; the member can't get a link |
| user/api/notices.php | DB error in `prefs`/`delivery`/`emailOn` (GET) | NOBODY: uncaught fatal | TICKET | Settings page down, system fault |
| user/api/notices.php | DB error in `setPref`/`setDelivery` | NOBODY: uncaught fatal | TICKET | Preference saves fail; system fault |
| user/api/notices.php | `Notices::ready` false (GET) | NOBODY: returned as `ready:false` | TICKET | System not ready is a fault, not a user error |
| user/api/people.php | Address Book table missing | NOBODY: 503, line 19 | TICKET | Unconfigured system fault that stays down |
| user/api/people.php | Consent or contacts DB read fails (`contact_check`) | NOBODY: uncaught | TICKET | System fault, not a user step |
| user/api/people.php | Contact save/add/update without consent | NOBODY: 428 `needs_consent` | PULSE | Person must activate the Address Book |
| user/api/people.php | Contacts tables not ready | NOBODY: 503, `contacts`/`contact_*` | TICKET | System fault that stays down |
| user/api/people.php | DB down for any action (messages, book) | NOBODY: uncaught fatal | ALARM | Members' messaging and Address Book stop; live harm |
| user/api/people.php | Groups tables not ready | NOBODY: 503, `groups` view | TICKET | System fault that stays down |
| user/api/people.php | `invite` email/SMS send fails | NOBODY: uncaught in `People::invite` | TICKET | Outside messaging down, stays down |
| user/api/people.php | `report_thread` filing fails (DB/other) | NOBODY: uncaught in `Reports::file` | TICKET | Reports can't be filed; system fault |
| user/api/people.php | `report_thread` reporting not switched on | NOBODY: 503, `Reports::ready` false | TICKET | System fault that stays down |
| user/api/post-media.php | DB error in `media`/`get` | NOBODY: uncaught fatal | ALARM | Member photos and videos stop loading; live harm |
| user/api/post-media.php | Local file missing for `serve` | NOBODY: falls through to 404 | TICKET | Broken storage; system fault |
| user/api/post-media.php | R2 store down or signed link fails in `serve` | NOBODY: `serve` falls through to 404 | TICKET | Media store outage that stays down |
| user/api/post-media.php | `Journeys::staffCan` DB error | NOBODY: uncaught fatal | TICKET | Staff review path broken; system fault |
| user/api/posts.php | Any Throwable (e.g. DB down) | NOBODY: `error_log` then 500 | ALARM | Posts feed down; live harm to members. Database shutdown handler counted only if reached, not shown |
| user/api/posts.php | Posts not switched on | NOBODY: 503, line 21 | TICKET | Feature should be on; stays down |
| user/api/posts.php | Reports not ready on `report` | NOBODY: uncaught in `Reports::file` | TICKET | Reports can't be filed; system fault |
| user/api/posts.php | RuntimeException with other or zero code | NOBODY: 500 returned, not logged | TICKET | Unclassified system fault; stays down |
| user/api/profile.php | DB error on `Profile::save` (non-InvalidArgument) | NOBODY: uncaught fatal | TICKET | Saves fail; system fault, not member harm |
| user/api/profile.php | `Profile::get` DB error (GET) | NOBODY: uncaught fatal | TICKET | Profile page down; system fault |
| user/api/pulse-act.php | Block not applied (People::block fails) | NOBODY: Throwable → 500, `error_log` only | ALARM | Member may still be reached by blocked sender |
| user/api/pulse-act.php | Database::connection() fails | NOBODY: uncaught, outside the try, fatal | TICKET | System fault; no route reaches it |
| user/api/pulse-act.php | Forward email send fails (Mailer down) | NOBODY: Throwable → 500 | TICKET | Outside service down, stays down |
| user/api/pulse-act.php | Reply send fails (People::send / BizMessages) | NOBODY: Throwable → 500 | PULSE | Sender must resend; show the step |
| user/api/pulse-act.php | Report not reaching support inbox | NOBODY: Throwable → 500, `error_log` only | ALARM | Customer's harm report lost |
| user/api/pulse-msg.php | Bell query fails | NOBODY: Throwable → 500, `error_log` | TICKET | System fault |
| user/api/pulse-msg.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/pulse-msg.php | Notify::body or routeOf throws | NOBODY: Throwable → 500 | TICKET | System fault; message can't open |
| user/api/pulse-msg.php | Notify::ready false (bell silently empty) | NOBODY: swallowed, returns empty list | TICKET | Stays down, invisible to staff |
| user/api/pulse-views.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/pulse-views.php | PulseViews::ready false | NOBODY: returns `ready: false` to page | TICKET | Stays down, no one told |
| user/api/pulse-views.php | Save or delete DB error | NOBODY: Throwable → 500, `error_log` | TICKET | System fault |
| user/api/pulse.php | Any source (needs, stream, decorate) fails | NOBODY: Throwable → 500 "isn't available" | TICKET | Whole member Pulse down, only logged |
| user/api/pulse.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/push.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/push.php | Non-Runtime exception (e.g. PDOException) | NOBODY: not caught, uncaught fatal | TICKET | System fault |
| user/api/push.php | Push not set up (`WebPush::ready` false) | NOBODY: 503 to caller | TICKET | Stays down, no route |
| user/api/push.php | Push service down (WebPush RuntimeException) | NOBODY: 503, `error_log`; text says "Our team has been told" but no call made | TICKET | Claims a route that doesn't exist; system fault |
| user/api/qr.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/qr.php | Non-Runtime exception in list, create or stats | NOBODY: not caught, uncaught fatal | TICKET | System fault |
| user/api/qr.php | QR codes not ready (`ShortCodes::ready` false) | NOBODY: 503 to caller | TICKET | Stays down, no route |
| user/api/restore-account.php | byToken or closing() DB error | NOBODY (uncaught PDOException) | TICKET | system fault; no harm yet |
| user/api/restore-account.php | restore() DB error (non-Runtime) | NOBODY (uncaught) | TICKET | system fault; account stays closed |
| user/api/restore-account.php | run() DB error partway through deletion | NOBODY (uncaught; partial delete unhandled) | ALARM (trip) | member data half-deleted; the closing flow stops |
| user/api/saved-searches.php | any DB error in try (Throwable) | NOBODY (error_log, then 500) | TICKET | system fault; the catch swallows it, so it never reaches the board |
| user/api/saved-searches.php | migration table missing (503 not_configured) | NOBODY (Response::error 503) | TICKET | deploy fault that stays down until the migration runs |
| user/api/sign-ins.php | unlink() DB error | NOBODY (uncaught PDOException) | TICKET | system fault; the link stays as it was |
| user/api/staff-link.php | DB error (non-Runtime) in confirm or unlink | NOBODY (uncaught PDOException) | TICKET | system fault; the link is not changed |
| user/dashboard.php | Business insights `Marketing::counts` throws | NOBODY (caught, empty array) | TICKET | Insights silently empty; fault stays down |
| user/dashboard.php | DB down: `Database::connection()` throws | NOBODY (uncaught; Database.php shutdown only if it reaches it) | ALARM (trip) | Member dashboard fails to load; live harm |
| user/dashboard.php | Email change send fails (outside mail service) | NOBODY (error shown to caller) | ALARM (trip) | Blocks email change and verification |
| user/dashboard.php | Fetch hangs (no timeout) | NOBODY | TICKET | Stuck UI; system fault |
| user/dashboard.php | Iframe embeds (market, domains, journeys) fail | NOBODY (no handler) | TICKET | Fault stays down; no money or page lost |
| user/dashboard.php | Places hubs fetch fails | NOBODY (`.catch` empty) | TICKET | Region picker empty; fault stays down |
| user/dashboard.php | Preview/business bo queries throw | NOBODY (caught, `{}`) | TICKET | Summary card silently blank |
| user/dashboard.php | Referrals / marketing / consent / team API down | NOBODY (message shown) | TICKET | Persistent fault; user sees error |
| user/dashboard.php | Session API (`/api/auth/session.php`) fails on init | NOBODY (unhandled promise) | TICKET | CSRF missing; forms break; fault stays down |
| user/dashboard.php | `Community::mine` throws | NOBODY (uncaught) | TICKET | Groups section only; fault stays down |
| user/dashboard.php | `Gallery::sync/items/albums` throws | NOBODY (caught, `error_log`) | TICKET | Gallery degrades; fault stays down |
| user/dashboard.php | `Links::tableExists` / `needsOpenNotice` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 for every member |
| user/dashboard.php | `ListingActions` / `PlatformCounts` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 in the business view |
| user/dashboard.php | `MemberPosts::ready/defaultAudience` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 for members |
| user/dashboard.php | `MemberProfile::ready/get` throws | NOBODY (uncaught) | ALARM (trip) | Profile section breaks the page |
| user/dashboard.php | `Roles::current` / `Roles::contexts` throw | NOBODY (uncaught) | ALARM (trip) | Page 500 |
| user/dashboard.php | `Roles::staffLogin` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 on every visit |
| user/dashboard.php | `admin_access` COUNT query fails | NOBODY (uncaught `query`) | ALARM (trip) | Page 500; blocks the member's account |
| user/dashboard.php | `admin_access` user check fails | NOBODY (uncaught `prepare/execute`) | ALARM (trip) | Page 500; blocks the member's account |
| user/dashboard.php | `listing_access` count fails | NOBODY (try/catch sets false) | TICKET | Swallowed; wrong role label stays down |
| user/dashboard.php | `tv_biz_rail` / business portal require fails | NOBODY (uncaught) | ALARM (trip) | Business page 500 |
| user/dashboard.php | `tv_pulse_head` / `tv_pulse_list` render throws | NOBODY (uncaught) | ALARM (trip) | Dashboard default view 500 |
| user/dashboard.php | context-switcher `tv_acting_bar` throws | NOBODY (caught, `error_log`) | TICKET | Header degraded; system fault stays down |
| user/delete-account.php | DB connection fails | NOBODY: uncaught at `Database::connection()`; Database.php shutdown only if its failure path reaches it | ALARM | Site-wide DB outage; trip |
| user/delete-account.php | Deletion fails partway (server side, not in this file) | NOBODY: not visible in this file; route unknown in AccountDeletion.php | ALARM | Half-deleted account is privacy and data harm; trip |
| user/delete-account.php | `/api/auth/session.php` down or network error | NOBODY: catch sets "Something went wrong" | TICKET | Endpoint down is a system fault; user offline stays NOBODY |
| user/delete-account.php | `AccountDeletion::blockers()` or `summary()` throws | NOBODY: uncaught, page 500 | TICKET | System fault that stays down |
| user/domains/index.php | Registrar API down, renewal dates unavailable (inside domains-view, not attached) | NOBODY: route not in attached files | ALARM | Money at risk if a domain lapses; trip |
| user/domains/index.php | `tv_domains_view()` throws (DB, wallet read) | NOBODY: uncaught, page 500 | TICKET | System fault that stays down |
| user/domains/index.php | `tv_page_start` / `tv_go_head` / page-shell error | NOBODY: uncaught | TICKET | Shared UI fault stays down |
| user/experiences/index.php | Journeys query fails | NOBODY: `catch (Throwable) {}` swallows; picker silently empty | TICKET | Silent loss of a feature; must be seen |
| user/experiences/index.php | Listing or place lookup prepare/execute fails (`pickedL` loop) | NOBODY: uncaught | TICKET | System fault that stays down |
| user/experiences/index.php | `/api/journeys.php` autocomplete fails (place or listings) | NOBODY: client `.catch(function () {})` swallows | TICKET | Member can't finish posting; system fault |
| user/experiences/index.php | `Experiences::get()`, `links()`, `mine()` DB error | NOBODY: uncaught | TICKET | System fault that stays down |
| user/experiences/index.php | `Experiences::ready()` false (migration not applied) | NOBODY: message "not switched on yet" only | TICKET | Feature down until fixed; system fault |
| user/experiences/index.php | `Experiences::ready()` or `staffCan()` throws | NOBODY: uncaught | TICKET | System fault that stays down |
| user/experiences/index.php | `Experiences::save()` DB or other exception | NOBODY: not caught (only InvalidArgumentException caught), page 500 | TICKET | System fault that stays down; ALARM if DB outage |
| user/experiences/index.php | `tv-ai-assist.js` missing or fails to load | NOBODY: `@filemtime` suppressed, `if (window.TvAi)` guard | TICKET | Missing asset is a system fault |
| user/journeys/compose.php | Journey read DB error (`Journeys::get`, `canEdit`) | NOBODY: uncaught exception | TICKET | system fault, stays down |
| user/journeys/compose.php | Journeys not ready (migration not run) | NOBODY: redirect to /user/journeys/ (`Journeys::ready` check) | TICKET | system fault that stays down |
| user/journeys/compose.php | Listing-name lookup DB error (`SELECT FROM entities`) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/compose.php | Photo tag update DB error (`updatePhoto`, `removePhoto`) | NOBODY: uncaught from inner loop | TICKET | system fault, stays down |
| user/journeys/compose.php | Save DB error (`Journeys::save`, non-InvalidArgument) | NOBODY: uncaught; outer catch misses it | TICKET | system fault, stays down |
| user/journeys/index.php | Become: DB or AgeGate/MemberVerification error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/index.php | Co-author invite accept/decline DB error (`Journeys::respond`) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/index.php | Invites / mine / blockers DB error on render | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/index.php | Journeys not ready | NOBODY: page text "not switched on yet" | TICKET | system fault, stays down |
| user/market/index.php | Market not ready (db update not run) | NOBODY: "opens once its database update has run" text | TICKET | system fault, stays down |
| user/market/index.php | `Market::mine` / `buying` / `outCount` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/market/index.php | `Market::setting('person_cap')` missing → cap 0 (blocks all posting) | NOBODY: silent, Post button greyed | TICKET | silent fault stops every seller |
| user/market/index.php | `MarketCheckout::forBuyer` / cartCount error (business orders) | NOBODY: uncaught; file-exists guard only | TICKET | money-related, stays down |
| user/market/index.php | `MarketOffers` read DB error (forUser, waiting, openCounts) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/notice.php | "I'll follow these steps" confirm fails (POST notice.php) | NOBODY: `msg.textContent` only | ALARM | member's enforcement clock keeps running, access could be revoked wrongly |
| user/notice.php | Resend review link email fails / outage | NOBODY: generic message | TICKET | email outage stays down |
| user/notice.php | Review request fails | NOBODY: message shown | PULSE | member's step not recorded, must retry |
| user/notice.php | Standing not ready | NOBODY: "There's nothing here yet" | TICKET | system fault, stays down |
| user/notice.php | `Standing::byToken` / `current` / `history` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/orders.php | Email verified check DB error | NOBODY: caught, returns false silently | TICKET | silent fault hides artwork |
| user/orders.php | Reorder: `askReorder` / `Collateral::get` DB error | NOBODY: error_log, generic flash | TICKET | client request lost, stays down |
| user/orders.php | `ClientOrders::forMember` DB error | NOBODY: uncaught | TICKET | member's orders invisible, stays down |
| user/orders.php | `Collateral::forClient` / `files` error | NOBODY: uncaught or empty | TICKET | system fault, stays down |
| user/post.php | MemberPosts not ready | NOBODY: page renders empty target | TICKET | system fault, stays down |
| user/post.php | `MemberPosts::get` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/post.php | `People::user` error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | Block / unblock / disconnect POST fails (people.php) | NOBODY: `msg.textContent` only | ALARM | block not applied: safety harm |
| user/profile.php | Blocked check DB error (`People::blocked`) | NOBODY: uncaught, blocked viewer may see profile | ALARM | safety: a blocked person can see the profile |
| user/profile.php | Channel fill fails (`fillChannel`) | NOBODY: error_log only | TICKET | repeats silently, stays down |
| user/profile.php | Gallery / albums read DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | Hero media read error (`HeroMedia::slides`) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | Journeys::cardsFor DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | Privacy setting read fails (`People::settings`) → private profile shown open | NOBODY: photos and details shown | ALARM | privacy leak to non-connections |
| user/profile.php | Profile tables missing (`tableExists` false) | NOBODY: "Profile not found" | TICKET | system fault, stays down |
| user/profile.php | Team badge query error | NOBODY: caught Throwable, silent | TICKET | silent fault, no badge |
| user/profile.php | Verified badge check DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | `MemberProfile::public` / `get` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/restore-account.php | Closing record DB error (`byToken`, `closing`) | NOBODY: uncaught or "link expired" text | TICKET | system fault, stays down |
| user/restore-account.php | Restore POST fails while deletion proceeds | NOBODY: status text only | ALARM | member's account could be deleted for good |
| user/staff-link.php | Link POST fails (server error) | NOBODY: TvAsk message | TICKET | server fault stays down |
| user/staff-link.php | `StaffLogin::isStaffUser` / `memberLinkFor` DB error | NOBODY: uncaught or "link has expired" | TICKET | system fault, stays down |
| user/transfer.php | `Billing::current` fails (plan text omitted) | NOBODY: caught, plan line missing | TICKET | consent text incomplete, silent |
| user/transfer.php | `Roles::setCurrent` fails after accept | NOBODY: caught, silent | TICKET | silent fault, role not switched |
| user/transfer.php | `Team::transfer` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/trips/index.php | Trips not ready | NOBODY: "Trips arrive with the next site update" text | TICKET | system fault, stays down |
| user/trips/index.php | `Trips::mine` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/trips/index.php | `Trips::stops` DB error for one trip | NOBODY: uncaught | TICKET | system fault, stays down |
| user/trips/trip.php | Guide author lookup (`People::user`) error | NOBODY: falls back to "A contributor" | TICKET | silent fault |
| user/trips/trip.php | Guide held for word check | NOBODY: `TvAsk.say` held message | PULSE | author must edit and republish |
| user/trips/trip.php | JourneyPlan lookup error | NOBODY: caught Throwable, silent | TICKET | silent fault, no suggestions |
| user/trips/trip.php | Share link not revoked when owner turns it off | NOBODY: link still opens | ALARM | owner's privacy choice not applied |
| user/trips/trip.php | Shared view shows a private place (`private` flag missing) | NOBODY: stop shown publicly | ALARM | privacy leak to link holders |
| user/trips/trip.php | `Trips::guide` / `byToken` DB error | NOBODY: 404-style "not shared" page | TICKET | system fault shown as missing |
| user/trips/trip.php | `Trips::plan` / `Hours` error | NOBODY: uncaught | TICKET | system fault, stays down |
| vendor.php | Vendors::byLink or workOrders throws | NOBODY: uncaught fatal | TICKET | vendor page down, system fault |
| vendor.php | new-link email fails | NOBODY: error_log, shown as generic | TICKET | vendor cannot get link, stays down |
| verify-email.php | verify-email API fails (fetch catch) | NOBODY: fail() message shown | TICKET | verification blocked for users, stays down |
| verify-listing.php | VerifyRequests::open throws | NOBODY: uncaught fatal | TICKET | admin verify link broken, stays down |
| verify-listing.php | decide DB write fails | NOBODY: not caught (not InvalidArgument); fatal | TICKET | verification lost, admin must retry |
| wo.php | WorkOrders::byToken or DB fails | NOBODY: uncaught fatal | ALARM | vendor work order unreachable, production stops |
| wo.php | file download (Store::redirect) fails | NOBODY: 404 text shown | TICKET | file missing, stays down |
| wo.php | renewLink email fails | NOBODY: error_log, generic message | TICKET | vendor cannot get new link |
| wo.php | vendorMove DB failure | NOBODY: error_log, generic message | ALARM | vendor accept/ship state lost, production flow |

## Every row

| file | failure mode | today | proposed | why |
|---|---|---|---|---|
| _errors/404.php | bootstrap or tv_not_found() fatal | NOBODY (PHP fatal log) | TICKET | system fault that stays down |
| _errors/404.php | none found | NOBODY | NOBODY | no failure path in this file |
| admin/adminportal.php | none found | NOBODY | NOBODY | no failure path in this file |
| admin/api.php | Control board start/shutdown/check fails with a real fault | NOBODY (catch InvalidArgumentException/RuntimeException returns error to caller) | PULSE (only if a person must act) / ALARM if it stops a flow | live harm is shown by the board; caller-only error hides fault |
| admin/api.php | Export/download (`readfile`) file missing | NOBODY (filesize/readfile warning, no handler) | TICKET | system fault, file absent |
| admin/api.php | Not staff (no access) | NOBODY (Response::error 403, api.php `if (!$ok)`) | NOBODY | expected user error |
| admin/api.php | Staging, releases, identity, preflight action throws | NOBODY (outer catch; caught and returned as error) | NOBODY | expected user error; system faults stay in caller |
| admin/api.php | Team decision/ceiling run throws RuntimeException | NOBODY (Response::error 422) | NOBODY | expected user error, shown to caller |
| admin/api.php | Uncaught Throwable (DB down, code bug) | NOBODY (error_log + Response::error 500 at `catch (Throwable)`) | TICKET | system fault that stays down; log alone is not routed |
| admin/api.php | Unknown admin tool / bad path | NOBODY (Response::error 404) | NOBODY | expected user error |
| admin/api.php | Workflow save/publish/create throws | NOBODY (outer catch, Response::error) | NOBODY | expected user error |
| admin/api/cards.php | Card read job fails after retry | NOBODY (no alarm; retry button only) | TICKET | system fault stays down |
| admin/api/cards.php | Image file missing | NOBODY (404 exit) | NOBODY | expected missing photo |
| admin/api/cards.php | Not staff / CardScan not ready | NOBODY (Response::error 403/503) | NOBODY (503 part → TICKET) | expected for 403; migration missing is a fault |
| admin/api/cards.php | Save/read throws InvalidArgument/Runtime | NOBODY (Response::error 400) | NOBODY | expected user error |
| admin/api/category-add.php | DB insert fails (PDOException) | NOBODY (uncaught, 500 by PHP) | TICKET | system fault, uncaught |
| admin/api/category-add.php | Name too short, group missing, CSRF/staff refused | NOBODY (validation/403) | NOBODY | expected user errors |
| admin/api/comms.php | Check/test sender fails (mail auth) | NOBODY (422 to caller, 'Check failed') | PULSE | a person must fix credentials; mail-route down |
| admin/api/comms.php | MS keys / mailbox read throws | NOBODY (catch Throwable, error_log, 500 to caller) | TICKET | system fault stays down |
| admin/api/comms.php | Not signed in / CSRF / permission refused | NOBODY (403 / requireCsrf) | NOBODY | expected |
| admin/api/comms.php | Notify::one / body fails after message | NOBODY (inside try, returns 500) | TICKET | system fault |
| admin/api/costs.php | Costing not ready | NOBODY (409) | TICKET | migration not run is a system fault |
| admin/api/costs.php | Not staff / not POST / CSRF | NOBODY (403/405) | NOBODY | expected |
| admin/api/costs.php | PDOException on save | NOBODY (error_log, 500) | TICKET | system fault stays down |
| admin/api/data.php | Conflict on concurrent edit | NOBODY (409) | NOBODY | expected |
| admin/api/data.php | DB rejects change (PDOException) | NOBODY (error_log, 422) | NOBODY | expected per-row rejection; logged |
| admin/api/data.php | Edit log table missing (edit refused, log_missing) | NOBODY (500 to caller) | TICKET | edit-log down blocks all edits; a system fault that stays down |
| admin/api/data.php | Unknown table / row / bad input | NOBODY (404/422) | NOBODY | expected user errors |
| admin/api/env-setting.php | EnvSettings write fails (RuntimeException) | NOBODY (error_log, 409) | TICKET | .env not writable is a system fault that stays down |
| admin/api/env-setting.php | Name.com still refuses (act) | NOBODY (409 'still_refused') | PULSE | a person must act (name.com account) |
| admin/api/env-setting.php | Not admin / CSRF / permission | NOBODY (403) | NOBODY | expected |
| admin/api/find-listing.php | Nexus lookup fails | NOBODY (swallowed by catch Throwable) | NOBODY | non-critical lookup; search still returns |
| admin/api/find-listing.php | Not staff / query too short | NOBODY (403 / empty) | NOBODY | expected |
| admin/api/find.php | A list tool throws | NOBODY (catch Throwable, continue) | TICKET | a tool that keeps failing is hidden from search |
| admin/api/find.php | Decisions/FAQ file missing | NOBODY (@include, empty) | TICKET | a missing shipped file is a system fault |
| admin/api/find.php | Not staff | NOBODY (403) | NOBODY | expected |
| admin/api/find.php | SourceIndex read fails | NOBODY (error_log, swallowed) | TICKET | repeated silent loss of a search section |
| admin/api/listings-bulk.php | Not staff / bad IDs / merge refused | NOBODY (403/422) | NOBODY | expected user errors |
| admin/api/listings-bulk.php | Unexpected Throwable | NOBODY (error_log, 500) | TICKET | system fault, no route |
| admin/api/move-files.php | Move batch throws | NOBODY (error_log, 500 to caller) | TICKET | files stuck on server; storage fault stays down |
| admin/api/move-files.php | Not admin / S3 not set up | NOBODY (403/409) | TICKET (S3 not set up is a fault) | stays down until keys added |
| admin/api/nexus.php | Non-validation RuntimeException or PDOException | NOBODY (uncaught, PHP 500) | TICKET | uncaught system fault |
| admin/api/nexus.php | Not staff / Nexus not ready / unknown action | NOBODY (403/409/422) | NOBODY (409 → TICKET) | expected; migration missing is a fault |
| admin/api/people.php | Access log write fails | NOBODY (Standing::logAccess, uncaught or 400) | TICKET | a failed audit log of member access is a fault; reveal should not proceed |
| admin/api/people.php | Member not found / why missing | NOBODY (404/400) | NOBODY | expected user errors |
| admin/api/people.php | Not signed in / not staff / Standing not ready | NOBODY (401/403/503) | NOBODY (503 → TICKET) | expected; migration missing is a fault |
| admin/api/people.php | Standing::open or restore throws | NOBODY (catch → 400 to caller) | NOBODY | the moderation action was refused; caller sees it |
| admin/api/pulse.php | Daily report send throws | NOBODY (uncaught, PHP 500) | TICKET | report not sent: system fault |
| admin/api/pulse.php | Mailbox forward/block/case fails | NOBODY (422) | PULSE | a person's step to retry |
| admin/api/pulse.php | Not staff / CSRF / Pulse not ready | NOBODY (403/409) | NOBODY (409 → TICKET) | expected; migration missing is a fault |
| admin/api/pulse.php | Task send refused (mail paused) | NOBODY (RuntimeException → 422) | PULSE | a person must tell the teammate; mail path down |
| admin/api/pulse.php | Unexpected Throwable | NOBODY (uncaught) | TICKET | system fault, uncaught |
| admin/api/pulse.php | Vendor/4OVER parse or import invalid | NOBODY (RuntimeException → 422) | NOBODY | expected user error |
| admin/api/rebuild.php | Apply/undo throws Throwable | NOBODY (error_log, 500) | TICKET | a half-applied rebuild is live harm: ALARM |
| admin/api/rebuild.php | Not staff / Nexus not ready / no plan | NOBODY (403/503/422) | NOBODY (503 → TICKET) | expected; migration missing is a fault |
| admin/api/rebuild.php | Site read (Rebuild::read) fails or times out | NOBODY (422 invalid if InvalidArgument; Throwable → 500 to caller) | TICKET | external site down or timeout stays down |
| admin/api/sales.php | Log/territory/field invalid | NOBODY (400) | NOBODY | expected user errors |
| admin/api/sales.php | Not staff / Sales not ready | NOBODY (403/503) | NOBODY (503 → TICKET) | expected; migration missing is a fault |
| admin/api/sales.php | Unexpected Throwable | NOBODY (uncaught) | TICKET | system fault, uncaught |
| admin/api/vault-ext.php | Origin not the extension / bad token | NOBODY (403/401) | NOBODY | expected auth refusal |
| admin/api/vault-ext.php | Vault unexpected error (Throwable) | NOBODY (error_log, 500 to caller) | ALARM | vault is a money/credential store; a failing vault stops a flow |
| admin/api/vault.php | Code email send fails (Mailer) | NOBODY (uncaught or 500 to caller) | PULSE | the person cannot finish sign-in; they must retry or ask |
| admin/api/vault.php | Extension zip missing | NOBODY (404 HTML) | TICKET | shipped file absent: system fault |
| admin/api/vault.php | Lock link invalid/replaced | NOBODY (HTML message) | NOBODY | expected user error |
| admin/api/vault.php | Not staff / not allowed | NOBODY (403) | NOBODY | expected |
| admin/api/vault.php | Unexpected Throwable | NOBODY (error_log, 500) | ALARM | vault down blocks staff access to credentials |
| admin/api/vendors.php | Not staff / CSRF / vendor not found | NOBODY (403/404/422) | NOBODY | expected |
| admin/api/vendors.php | PDOException on save | NOBODY (error_log, 500) | TICKET | system fault stays down |
| admin/api/vendors.php | Vendor link email fails (emailLink) | NOBODY (uncaught Throwable → PHP 500) | TICKET | vendors not emailed: system fault |
| admin/auto-imports.php | Missing required file | NOBODY (page says 'Missing on the server') | TICKET | shipped file absent: system fault |
| admin/auto-imports.php | Session expired / CSRF | NOBODY (flash message) | NOBODY | expected user error |
| admin/auto-imports.php | Suppress or quickApprove throws | NOBODY (caught Throwable, flash to user) | TICKET | publish pipeline fault shown only to one admin |
| admin/chamber-builder.php | Source add/save fails server-side | NOBODY (always returns success, nothing saved) | TICKET | silent fake success is a fault, route to Work queue |
| admin/chamber-builder.php | Unknown action / JSON parse fail | NOBODY (no handling; returns success JSON regardless) | NOBODY | prototype page; no real failure path |
| admin/claims.php | CSRF expired / bad input | NOBODY (flash, InvalidArgument) | NOBODY | expected user errors |
| admin/claims.php | Claim action throws Throwable | NOBODY (error_log, flash 'Something went wrong') | PULSE | a claim a person must decide stays stuck |
| admin/claims.php | Claim document missing (streamDocument) | NOBODY (no handler) | TICKET | stored proof file absent |
| admin/claims.php | Claims not ready (migration missing) | NOBODY (page message) | TICKET | migration missing is a system fault |
| admin/client-order.php | CSRF token expired | NOBODY: RuntimeException 'This page had expired' | NOBODY | expected user error |
| admin/client-order.php | Costing / VendorOrders / Clients calls throw on render | NOBODY: caught only for Clients auto-connect (error_log); others fatal to shutdown echo | TICKET | system fault that stays down |
| admin/client-order.php | DB error on POST action (PDOException) | NOBODY: catch (Throwable) at error_log('client-order: ...'), then generic flash | NOBODY | expected handling; error shown to staff, logged. Not live harm alone |
| admin/client-order.php | GET redirect to backoffice path fails (header already sent) | NOBODY: header() call unchecked | NOBODY | cosmetic; no harm |
| admin/client-order.php | GO Code issue (QrIssue::issueShort) fails on render | NOBODY: uncaught in page render; shutdown handler echoes message | TICKET | system fault; codes stay unissued |
| admin/client-order.php | QuickBooks call fails on invoice/payment/refund | NOBODY: QuickBooksPay errors bubble to catch, flashed | ALARM (trip) | money path; stops a flow |
| admin/client-order.php | QuickBooks read on page open fails | NOBODY: ClientOrders::readQuickBooks call not wrapped; fatal goes to shutdown handler (echo only) | ALARM (warning) | money visibility; shutdown handler shows page, no route |
| admin/client-order.php | admin auth refused (tv_admin_require / tv_crawler_require_admin) | NOBODY: handled by auth helpers, redirect | NOBODY | expected user error |
| admin/client-order.php | client's complaint (problem feedback) unanswered | NOBODY: shown on page only | PULSE | a person's step: resolve the ticket |
| admin/client-order.php | double press of Add form | NOBODY: 'pressed_twice' short-circuit | NOBODY | handled, no fault |
| admin/client-order.php | invalid id / not a client order | NOBODY: page message 'That isn't an order built for a client' | NOBODY | expected user error |
| admin/client-order.php | migration not run (ClientOrders::ready false) | NOBODY: prints 'Run migration' message | TICKET | system fault that stays down |
| admin/client-order.php | older ClientOrders.php lib (method missing) | NOBODY: prints message on page | TICKET | deployment fault that stays down until fixed |
| admin/client-order.php | page fatal part way (uncaught exception/E_ERROR) | NOBODY: register_shutdown_function logs and echoes banner | TICKET | system fault; staff told on page but nothing routed |
| admin/client-order.php | payment record write fails | NOBODY: ClientOrders::recordPayment inside try, PDOException logged | ALARM (trip) | money stops being recorded; live money harm |
| admin/client-order.php | proof/file storage (S3) outage | NOBODY: upload error goes to browser only | TICKET | system fault that stays down; team must see it |
| admin/client-order.php | ready flag false (Products::ready) | NOBODY: page shows migration message | TICKET | system fault that stays down |
| admin/client-order.php | refund / credit request queued for Jason | NOBODY: Orders::requestRefund, flash only | PULSE | a person's step (Jason's OK) already routed via Pulse in lib; keep |
| admin/client-order.php | release-before-payment refused (not admin) | NOBODY: RuntimeException flashed | NOBODY | expected authorization refusal |
| admin/client-order.php | send email fails after link created | NOBODY: ClientOrders::$mailed false, RuntimeException flashed | ALARM (warning) | live client harm: client never gets order; ask person to resend. Also PULSE step for team (copy link) |
| admin/client-order.php | upload fails (proof, file, label) | NOBODY: TvUpload client-side reports; server rejection not routed | NOBODY | expected user error (size/type); no system fault |
| admin/client-order.php | user input refused (bad amount, wrong email, missing reason) | NOBODY: RuntimeException caught, message flashed | NOBODY | expected user error |
| admin/client-order.php | work order created but vendor email not sent (outside_wo) | NOBODY: RuntimeException rethrown with 'order is processed' message | PULSE | person must send work order |
| admin/client-order.php | work order vendor email fails | NOBODY: WorkOrders::tellVendor sets _unsent, shown as notice with Send again | PULSE | a person must press Send again; expected |
| admin/cluster-tools.php | CSRF mismatch on POST | NOBODY (ct_flash / RuntimeException) | NOBODY | expected session expiry |
| admin/cluster-tools.php | Census fetch/parse/apply throws (pop_census) | NOBODY (catch Throwable → $notice) | ALARM | population feed failing affects place pages; trip only if it stops a flow |
| admin/cluster-tools.php | Cluster edit InvalidArgumentException (bad zip, coords, name) | NOBODY (ct_flash) | NOBODY | expected user input error |
| admin/cluster-tools.php | Crawl-queue Census URL/key missing (census_key empty) | NOBODY (form validation, required) | NOBODY | expected user error |
| admin/cluster-tools.php | CrawlQueue::seed or Subgroups::scan throws (non-InvalidArgument) | NOBODY (uncaught in c_ block → exception handler) | TICKET | system fault that stays down |
| admin/cluster-tools.php | Missing library files on upload | NOBODY (renders "files missing" page, http 500, no log) | NOBODY | expected deploy-time user error, shown to admin |
| admin/cluster-tools.php | Place profile import throws (pp_import) | NOBODY (catch Throwable → $notice) | TICKET | system fault that stays down |
| admin/cluster-tools.php | Recluster apply throws mid-merge (recluster_apply) | NOBODY (catch Throwable → $notice) | TICKET | data-moving fault; the merge needs a person |
| admin/cluster-tools.php | Suspect-ZIP query fails (PDO) | NOBODY (exception handler) | TICKET | system fault |
| admin/cluster-tools.php | Uncaught exception on page | NOBODY (set_exception_handler echoes message only) | TICKET | system fault that stays down |
| admin/content-template.php | Claude/AI call fails during Try it | NOBODY (error_log; flash) | ALARM | AI feature down blocks guide writing; trip if it stops the guide job |
| admin/content-template.php | Guides::tryTemplate / Preview throws PDOException or other Throwable | NOBODY (error_log only, flash "That didn't work") | TICKET | system fault; logged only today |
| admin/content-template.php | Template save/try/duplicate throws RuntimeException | NOBODY (flash shown) | NOBODY | user-facing expected error |
| admin/content-template.php | Templates not migrated | NOBODY (renders "Not ready" notice) | NOBODY | expected setup state |
| admin/crawler-review.php | Action InvalidArgumentException (stale id, bad point) | NOBODY (tv_crawler_flash) | NOBODY | expected user error |
| admin/crawler-review.php | Geocoder::setPoint or SearchIndex failure | NOBODY (SearchIndex swallowed; Geocoder uncaught) | TICKET | system fault |
| admin/crawler-review.php | Other Throwable in POST switch (not caught; only InvalidArgumentException) | NOBODY (uncaught → exception path) | TICKET | system fault |
| admin/crawler-review.php | Review pass AutoImport::advance throws | NOBODY (error_log 'review pass') | TICKET | system fault that stays down |
| admin/crawler-review.php | Suggestions/Sources/Tags query failure | NOBODY (catch Throwable silently for stagedTotal) | TICKET | silent swallow hides a stuck count |
| admin/crawler.php | Bulk NPI/IRS/Recreation load stuck | NOBODY (text "loading now or stopped") | TICKET | system fault that stays down |
| admin/crawler.php | Retry-failed requeue throws | NOBODY (catch Throwable → 0) | TICKET | silent swallow; failed jobs stay failed |
| admin/crawler.php | Stats/queries fail (one() returns null) | NOBODY (swallowed, shows zeros or "not yet") | TICKET | worker status may be wrong with no signal |
| admin/crawler.php | Worker not heard from (stale heartbeat) | NOBODY (page text "Quiet" + fix steps only) | ALARM | crawler down is a system fault that stops flows; unverified whether ControlAlarms already raises it |
| admin/data-crawler.php | tv_admin_counts throws | NOBODY (catch Throwable, empty) | NOBODY | non-critical badge count |
| admin/data-crawler.php | tv_admin_require denies | NOBODY (auth gate) | NOBODY | expected auth refusal |
| admin/data.php | API errors (rows, row, update) | NOBODY (client shows error text in editor or count) | NOBODY | expected user-visible error; edit failures are user actions |
| admin/data.php | Not admin / not signed in | NOBODY (401/403 page) | NOBODY | expected auth refusal |
| admin/ecommerce.php | Billing trial/end/stop throws | NOBODY (flash) | NOBODY | expected user input error; billing run failure below |
| admin/ecommerce.php | Checkout/QuickBooks check fails (checkQuickBooks) | NOBODY (flash) | ALARM | money path; QuickBooks down can stop orders |
| admin/ecommerce.php | Grant / check QB / dismiss throws | NOBODY (flash, tv_crawler_flash type error) | NOBODY | operator-visible; no alarm |
| admin/ecommerce.php | Migrations not run (Orders::ready false) | NOBODY (notice) | NOBODY | setup state |
| admin/ecommerce.php | billing_tick.json missing or stale | NOBODY (page text "hasn't run yet") | ALARM | renewals and dunning stop: money |
| admin/experiences.php | Experiences::review / suggest throws non-InvalidArgument | NOBODY (uncaught → exception) | TICKET | system fault |
| admin/experiences.php | Migration missing | NOBODY (text) | NOBODY | setup state |
| admin/experiences.php | Staff not allowed (403/401) | NOBODY | NOBODY | expected auth refusal |
| admin/geocode.php | CSRF mismatch | NOBODY (403 JSON) | NOBODY | expected session expiry |
| admin/geocode.php | Geocoder Throwable | NOBODY (error_log, generic message) | TICKET | system fault |
| admin/geocode.php | Geocoder::run RuntimeException (Census down) | NOBODY (JSON error to page, log none) | TICKET | outside service down, stays down; map points stop |
| admin/guide-edit.php | AI unavailable: AiClient::allow refused | NOBODY (page text "Not written now", job retries) | ALARM | AI off or capped; live guides stop being written |
| admin/guide-edit.php | Draft write throws non-Runtime (PDOException or AI failure) | NOBODY (error_log; generic flash) | TICKET | system fault; AI down case covered by ALARM below |
| admin/guide-edit.php | Guide link/find job throws | NOBODY (flash error) | TICKET | system fault |
| admin/guide-edit.php | Guides::save / draft / factcheck RuntimeException | NOBODY (tv_crawler_flash error) | NOBODY | expected user error |
| admin/helper.php | CSRF mismatch | NOBODY (403 JSON or note) | NOBODY | expected session expiry |
| admin/helper.php | Helper::approveGroup / doRecommended / act throws Throwable | NOBODY (error_log; note text) | TICKET | system fault; leaves items stuck |
| admin/helper.php | Helper::queues or staged query fails (uncaught) | NOBODY (exception page) | TICKET | system fault |
| admin/helper.php | InvalidArgumentException from act (stale item) | NOBODY (note text) | NOBODY | expected user error |
| admin/helper.php | Undo with nothing to undo | NOBODY (note) | NOBODY | expected user error |
| admin/how-guides.php | CSRF token mismatch | NOBODY (flash + redirect) | NOBODY | Expected user error |
| admin/how-guides.php | Database::connection() throws | NOBODY (uncaught, PHP error log) | TICKET | System fault that stays down |
| admin/how-guides.php | Guide id not found | NOBODY ("That guide is gone") | NOBODY | Expected, bad link |
| admin/how-guides.php | HowGuides save/decide/request throws InvalidArgumentException | NOBODY (catch, flash) | NOBODY | Bad input |
| admin/how-guides.php | HowGuides::ready false (migration not run) | NOBODY ("Not set up yet" card) | TICKET | Setup fault stays down |
| admin/how-guides.php | HowGuides::refresh or other non-InvalidArgument error | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Applied-from-evidence list or stats throw | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Batch build (do=build) throws, JSON returned | NOBODY (client shows "Stopped", retry) | TICKET | Repeats until fixed |
| admin/identities.php | Batch build: CSRF mismatch (json 403) | NOBODY (json error) | NOBODY | Expected, stale page |
| admin/identities.php | Conflict/reach list query fails (catch) | NOBODY (error_log only) | TICKET | Staff lists silently empty |
| admin/identities.php | Identity::build/card/record throws | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Identity::ready false (migration not run) | NOBODY ("Not set up yet" card) | TICKET | Setup fault stays down |
| admin/identities.php | IdentityJobs::look/queue throws | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/identities.php | Search query fails (try/catch) | NOBODY (error_log only, "identities search") | TICKET | Search stays broken, not seen |
| admin/identities.php | know() InvalidArgumentException | NOBODY (flash) | NOBODY | Bad input |
| admin/identities.php | unapply() InvalidArgumentException | NOBODY (flash) | NOBODY | Bad input |
| admin/index.php | require of router.php fails | NOBODY (PHP fatal) | TICKET | Deploy/file fault stays down |
| admin/insights.php | "Waiting for you" counts throw | NOBODY (swallowed, return) | TICKET | Hides what needs a person |
| admin/insights.php | Daily/top/total queries throw (uncaught) | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/insights.php | Not an admin | NOBODY (tv_crawler_require_admin refuses) | NOBODY | Expected auth refusal |
| admin/insights.php | PlatformCounts::ready false (migration) | NOBODY (shows note) | TICKET | Setup fault stays down |
| admin/insights.php | Trips::resolve / pulled data fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/insights.php | count_me markBrowser throws | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/insights.php | names() label lookup throws | NOBODY (swallowed, catch Throwable) | TICKET | Silent wrong labels |
| admin/journeys.php | CSRF mismatch | NOBODY (flash) | NOBODY | Expected, stale page |
| admin/journeys.php | Hide/restore/publish InvalidArgumentException | NOBODY (flash) | NOBODY | Bad input or no reason |
| admin/journeys.php | Journeys::ready false (migration) | NOBODY (red note) | TICKET | Setup fault stays down |
| admin/journeys.php | Journeys::setHidden/setEditorial throws (non-Invalid) | NOBODY (uncaught, 500) | ALARM | A hide that fails leaves harmful journey public |
| admin/journeys.php | Manage list / counts query fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/journeys.php | Not signed in or not staff | NOBODY (401/403 page) | NOBODY | Expected auth refusal |
| admin/journeys.php | Trips::hideGuide throws | NOBODY (uncaught) | ALARM | Failed hide leaves guide public |
| admin/landmarks.php | CSRF mismatch | NOBODY (flash) | NOBODY | Expected, stale page |
| admin/landmarks.php | Landmarks::add throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/landmarks.php | Landmarks::ready false (migration) | NOBODY (503 page) | TICKET | Setup fault stays down |
| admin/landmarks.php | Not staff or not signed in | NOBODY (401/403 page) | NOBODY | Expected auth refusal |
| admin/landmarks.php | SearchIndex::refreshLandmark after approve/add fails | NOBODY (error_log only) | TICKET | Stale search, no live harm |
| admin/landmarks.php | SearchIndex::refreshLandmark after hide fails | NOBODY (error_log only) | ALARM | Hidden place still in search |
| admin/landmarks.php | queue/counts/status query fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/landmarks.php | review() InvalidArgumentException (approve needs Editor, missing nation page) | NOBODY (flash) | NOBODY | Bad input |
| admin/landmarks.php | review() hide throws | NOBODY (uncaught) | ALARM | Sensitive place stays shown |
| admin/listing-add.php | AddBusiness::create throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-add.php | CSRF mismatch or AddBusiness::clean InvalidArgument | NOBODY (flash, form kept) | NOBODY | Bad input |
| admin/listing-add.php | Duplicate found, not forced | NOBODY (shows "Already listed?") | PULSE | A person must decide duplicate |
| admin/listing-add.php | IdentityJobs::look throws | NOBODY (error_log, listing still created) | TICKET | Lookup never runs, no live harm |
| admin/listing-add.php | tv_listing_staff_require refuses | NOBODY (refused) | NOBODY | Expected auth refusal |
| admin/listing-edit.php | Aliases::set or office_address write fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-edit.php | Hide: IntakeStager::setSuppressed throws | NOBODY (uncaught) | ALARM | Listing stays visible after Remove |
| admin/listing-edit.php | Hide: SearchIndex::indexListings fails | NOBODY (swallowed, catch Throwable) | ALARM | Removed listing still in search |
| admin/listing-edit.php | Leaflet CDN down (map won't load) | NOBODY (no handler) | TICKET | Outside service down |
| admin/listing-edit.php | Listing id not found | NOBODY ("Listing not found") | NOBODY | Expected, bad link |
| admin/listing-edit.php | ListingCategories::set fails | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-edit.php | Mark closed: SuggestionActions::markClosed throws | NOBODY (uncaught) | ALARM | Closed business shows as open |
| admin/listing-edit.php | Nexus API call fails (client) | NOBODY (TvAsk message) | NOBODY | Shown to staff, they retry |
| admin/listing-edit.php | Nexus fetch fails in page | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-edit.php | Save refused (InvalidArgumentException) | NOBODY (flash, form kept) | NOBODY | Bad input |
| admin/listing-intake.php | Candidates/existing/review API fails (client) | NOBODY (shown to staff) | NOBODY | Staff retries the step |
| admin/listing-intake.php | Clusters API fails | NOBODY (inline message) | NOBODY | Staff retries |
| admin/listing-intake.php | Crawl API fails or times out (client) | NOBODY (red text in status) | TICKET | Crawler fault stays down |
| admin/listing-intake.php | Merge or approve save fails after partial write | NOBODY (error beside buttons) | ALARM | Partial merge can hide live data |
| admin/listing-intake.php | Not an admin | NOBODY (refused) | NOBODY | Expected auth refusal |
| admin/listing-intake.php | localStorage draft unavailable | NOBODY (swallowed) | NOBODY | Only loses unsaved draft |
| admin/listing-new.php | AddBusiness::fromSuggestion throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/listing-new.php | CSRF mismatch or duplicate check InvalidArgument | NOBODY (flash) | NOBODY | Expected user error |
| admin/listing-new.php | Suggestion already became a listing | NOBODY (message) | NOBODY | Expected |
| admin/listing-new.php | Suggestion id not found | NOBODY ("That suggestion is gone") | NOBODY | Expected, bad link |
| admin/listings.php | AutoImport::exhausted loop fails | NOBODY (swallowed) | TICKET | "Need you" count reads 0 |
| admin/listings.php | Bulk merge/nexus API fails after partial write | NOBODY (popup error) | ALARM | Hidden listings with no links |
| admin/listings.php | Bulk merge/nexus rejects (bad choice) | NOBODY (popup message) | NOBODY | Expected user error |
| admin/listings.php | Count query $q() fails | NOBODY (swallowed, returns 0) | TICKET | Shows 0 for real problems |
| admin/listings.php | Embedded tool iframe fails to load | NOBODY (blank section) | TICKET | Tool down stays down |
| admin/listings.php | find-listing API fails | NOBODY (empty results, no message) | TICKET | Search broken, not reported |
| admin/listings.php | session.php CSRF fetch fails | NOBODY (bulk action errors) | TICKET | System fault stays down |
| admin/listings.php | tv_admin_counts throws | NOBODY (swallowed, counts empty) | TICKET | Dashboard shows zeros silently |
| admin/listings.php | tv_listing_staff_require refuses | NOBODY (refused) | NOBODY | Expected auth refusal |
| admin/login.php | CSRF expired | NOBODY (error shown) | NOBODY | Expected, stale page |
| admin/login.php | Can't-get-email request submitted (StaffMailHelp::request) | PULSE (owners' Pulse case) | PULSE | Owners must call back |
| admin/login.php | Code email fails to send (checkPassword mail_error) | NOBODY (shown on page) | TICKET | Mail outage locks staff out |
| admin/login.php | Other Throwable in sign-in | NOBODY (error_log, generic message) | TICKET | System fault stays down |
| admin/login.php | StaffLogin::ready false (migration) | NOBODY (message on page) | TICKET | Setup fault stays down |
| admin/login.php | StaffMailHelp::request throws | NOBODY (generic message, error_log) | TICKET | Request lost, system fault |
| admin/login.php | Wrong or expired code | NOBODY (error message) | NOBODY | Expected user error |
| admin/login.php | Wrong staff ID or password | NOBODY (error message) | NOBODY | Expected user error |
| admin/logs.php | Log query fails (catch Throwable) | NOBODY (swallowed, shows "Nothing logged") | TICKET | Unreadable log looks empty |
| admin/logs.php | Not admin or staff | NOBODY (tv_admin_require refuses) | NOBODY | Expected auth refusal |
| admin/logs.php | Search matches nothing | NOBODY ("Nothing logged that matches") | NOBODY | Expected |
| admin/manifest.php | Not an admin | NOBODY (tv_crawler_require_admin refuses) | NOBODY | Expected auth refusal |
| admin/manifest.php | Order not found, not a client order, or Shipments not ready | NOBODY (404 text) | NOBODY | Expected, bad link |
| admin/manifest.php | Orders/Shipments queries throw | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/manifest.php | Pack id not found | NOBODY (404 text) | NOBODY | Expected, bad link |
| admin/nations.php | CSRF mismatch or saving without Editor | NOBODY (flash) | NOBODY | Expected user error |
| admin/nations.php | Nations::ready false (migration) | NOBODY (503 page) | TICKET | Setup fault stays down |
| admin/nations.php | Nations::save InvalidArgumentException | NOBODY (flash, redirect) | NOBODY | Bad input |
| admin/nations.php | Nations::save throws non-Invalid | NOBODY (uncaught) | TICKET | System fault stays down |
| admin/nations.php | Not staff or not signed in | NOBODY (401/403 page) | NOBODY | Expected auth refusal |
| admin/nations.php | Open-places query fails (catch PDOException) | NOBODY (swallowed, counts missing) | TICKET | Silent wrong counts |
| admin/nexus.php | DB error on Nexus::create/update/remove (PDOException, not InvalidArgumentException) | NOBODY: catch only InvalidArgumentException, uncaught, PHP error page | TICKET | system fault, stays down; not a visitor-facing flow |
| admin/nexus.php | IntakeStager::existingListing fails for ?from= | NOBODY: uncaught | TICKET | system fault |
| admin/nexus.php | Nexus tables missing (ready false) | NOBODY: shows migration note | NOBODY | expected setup state |
| admin/nexus.php | Nexus::get / Nexus::members / suggestions DB failure on page load | NOBODY: no try, uncaught | TICKET | system fault, page stays down |
| admin/nexus.php | missing/expired CSRF | NOBODY: throws InvalidArgumentException, shown as flash | NOBODY | expected user error (stale session) |
| admin/order.php | Orders::get returns null | NOBODY: "no order" page | NOBODY | expected bad id |
| admin/order.php | Orders::ready false | NOBODY: prints "Run migration" | NOBODY | setup state |
| admin/order.php | Orders::requestRefund/requestCredit queueing fails | NOBODY: caught, flash | PULSE | a person must act (Jason's OK) once queued; failure needs his step |
| admin/order.php | QuickBooks check fails (ClientOrders::fromQuickBooks / QuickBooksPay::paid) | NOBODY: caught, flash | ALARM | money state unknown; stops payment flow |
| admin/order.php | Work order cancel fails (Throwable inside stop_wo loop) | NOBODY: appended to message | TICKET | vendor not notified; system fault, stays down |
| admin/order.php | payment/refund/chargeback action throws (catch Throwable, line `catch (Throwable $ex)`) | NOBODY: flash error only | ALARM | refund or money action failing is money harm; trip if it stops the flow |
| admin/people.php | People & roles API/team load fails in browser (fetch error) | NOBODY: shows message in box | TICKET | system fault stays down |
| admin/people.php | Standing::tick / board throws on page load | NOBODY: uncaught | TICKET | system fault |
| admin/people.php | none further | none | none | none |
| admin/people.php | teamPost / post() error | NOBODY: TvAsk.say message | NOBODY | expected user error (bad email, not allowed) |
| admin/products.php | Products::ready false | NOBODY: migration note | NOBODY | setup state |
| admin/products.php | Products::save PDOException (not RuntimeException) | NOBODY: uncaught 500 | TICKET | system fault |
| admin/products.php | Products::save RuntimeException | NOBODY: flash error | NOBODY | expected bad input |
| admin/promotions.php | CSV export (leadCodes) fails | NOBODY: uncaught | TICKET | system fault |
| admin/promotions.php | Promotions::issueGoCode / kitScan / kitGrantTrial fails | NOBODY: flash, PDOException logged only (error_log) | TICKET | system fault; PDO errors swallowed to log |
| admin/promotions.php | kit page leave-behind QR (Promotions::kitLeave) fails | NOBODY: uncaught, 500 | TICKET | system fault |
| admin/promotions.php | non-admin attempt (canMake false) | NOBODY: flash | NOBODY | expected auth refusal |
| admin/quickbooks.php | Intuit returns error param on connect | NOBODY: flash | NOBODY | user declined or expired auth |
| admin/quickbooks.php | QuickBooks connect callback fails (QuickBooksPay::connect throws) | NOBODY: flash error only | ALARM | payments cannot be taken; stops buying flow |
| admin/quickbooks.php | log file unreadable / mask errors | NOBODY: silent | TICKET | system fault, stays down |
| admin/quickbooks.php | mode switch (setMode) fails | NOBODY: flash | ALARM | switching checkout mode is live payment path |
| admin/quickbooks.php | monthly stats query fails | NOBODY: error_log only (Throwable swallowed) | TICKET | swallowed system fault |
| admin/quickbooks.php | stillConnected / disconnect check fails | NOBODY: flash | ALARM | money connection state unknown |
| admin/rebuild.php | IntakeStager::existingListing or Nexus::get fails | NOBODY: uncaught | TICKET | system fault |
| admin/rebuild.php | Nexus not ready | NOBODY: no check (uses Nexus::ready only for nx) | NOBODY | setup state |
| admin/rebuild.php | Rebuild API read/apply fails | NOBODY: JS shows message | TICKET | system fault stays down; apply partial needs a person (PULSE if partial) |
| admin/recreation.php | CSRF expired | NOBODY: flash | NOBODY | expected user error |
| admin/recreation.php | RecBulk::search fails | NOBODY: uncaught | TICKET | system fault |
| admin/recreation.php | RecBulk::setHidden fails | NOBODY: uncaught | TICKET | system fault |
| admin/reports.php | Reports::decide throws PDOException | NOBODY: uncaught (only InvalidArgumentException caught) | TICKET | system fault; reports stay unhandled |
| admin/reports.php | Reports::open fails | NOBODY: uncaught | TICKET | system fault |
| admin/resource-guides.php | InvalidArgumentException on bad input | NOBODY: flash | NOBODY | expected user error |
| admin/resource-guides.php | ResourceGuides::check fails (outside source down) | NOBODY: flash "not found" | TICKET | outside service down, stays down |
| admin/resource-guides.php | saveEntry/check/delete throws Throwable | NOBODY: logged error_log, flash | TICKET | system fault swallowed to log |
| admin/review-item.php | Identity::card / freshMatch fails | NOBODY: caught Throwable, silent | TICKET | swallowed system fault |
| admin/review-item.php | fillGaps/approve/reject throws non-InvalidArgument | NOBODY: uncaught | TICKET | system fault |
| admin/review-item.php | row not found | NOBODY: "already decided" page | NOBODY | expected |
| admin/router.php | Workflow::seed fails on every load | NOBODY: uncaught | TICKET | system fault |
| admin/router.php | item page include fails | NOBODY: uncaught | TICKET | system fault |
| admin/router.php | tv_admin_board_light query fails | NOBODY: caught Throwable, returns '' | ALARM | board light hides trips; the control board itself is the alarm surface |
| admin/router.php | unknown module or section | NOBODY: 404 page or redirect | NOBODY | expected bad URL |
| admin/safety.php | Standing::tick / board fails | NOBODY: uncaught | TICKET | system fault; hides reviews needing decision |
| admin/safety.php | people.php lift/uphold fetch fails | NOBODY: TvAsk.say message | PULSE | a person's decision did not save; they must retry |
| admin/safety.php | tv_admin_counts throws | NOBODY: caught, zero counts | TICKET | swallowed system fault |
| admin/sales.php | Sales::funnel / ready fails | NOBODY: uncaught | TICKET | system fault |
| admin/sales.php | duplicate prospect found on add | NOBODY: shows match list | PULSE | a person decides same vs different |
| admin/sales.php | sales API log/field save fails | NOBODY: message in panel | NOBODY | expected user error on duplicate or bad input; server fault logged only |
| admin/search-demand.php | Crawl target bad input | NOBODY: flash | NOBODY | expected user error |
| admin/search-demand.php | CrawlTargets::queue fails with non-InvalidArgument | NOBODY: uncaught | TICKET | system fault |
| admin/search-demand.php | SearchDemand::funnel / lacking query fails | NOBODY: uncaught | TICKET | system fault |
| admin/search-index.php | batch build throws | NOBODY: Response::error to JS, error_log | TICKET | search index stays stale, system fault |
| admin/search-index.php | migration missing | NOBODY: 503 / page note | NOBODY | setup state |
| admin/search-index.php | not authorised / bad CSRF | NOBODY: 403 JSON | NOBODY | expected auth refusal |
| admin/search-learning.php | Learning not ready | NOBODY: migration note | NOBODY | setup state |
| admin/search-learning.php | Learning::run throws | NOBODY: Throwable caught, flash | TICKET | system fault, stays down |
| admin/search-learning.php | adminSet throws | NOBODY: flash | NOBODY | expected bad status input; DB fault caught and shown |
| admin/search-learning.php | q1 queries fail | NOBODY: caught, empty list | TICKET | swallowed system fault |
| admin/search-misses.php | CategoryAlso::set RuntimeException | NOBODY: `Response::error(...503)` | TICKET | setup gap stays down |
| admin/search-misses.php | DB connection fails at top | NOBODY: `Database::connection()` uncaught, PHP fatal | TICKET | system fault, stays down |
| admin/search-misses.php | InvalidArgumentException in editor | NOBODY: 422 in catch | NOBODY | expected bad input |
| admin/search-misses.php | POST CSRF expired | NOBODY: `Response::error(...'csrf')` | NOBODY | expected user error |
| admin/search-misses.php | SearchDrafts::refresh or approve fails | NOBODY: falls to generic Throwable catch | TICKET | nightly drafts failing silently |
| admin/search-misses.php | Suggestion flags migration missing | NOBODY: `Response::error(...503)` | TICKET | setup gap stays down |
| admin/search-misses.php | `search_outcomes` missing on page | NOBODY: `$ready=false`, page note only | TICKET | setup gap stays down |
| admin/search-misses.php | counts or area query fails on page | NOBODY: `$err` shown, `error_log` | TICKET | page left blank |
| admin/search-misses.php | editor Throwable (any `do`) | NOBODY: `error_log` + 500 in outer catch | TICKET | unexpected fault, must be seen |
| admin/search-misses.php | meaning/frame/rule write fails | NOBODY: generic Throwable catch | TICKET | system fault |
| admin/search-misses.php | meanings / senses / edits / drafts / category_terms migration missing | NOBODY: 503 `not_configured` | TICKET | setup gap stays down |
| admin/search-misses.php | micro_clusters or Links lookup fails | NOBODY: `catch (Throwable) {}` | NOBODY | cosmetic label only |
| admin/search-misses.php | not signed in or not admin | NOBODY: `Response::error('Admin only.', 403)` | NOBODY | expected refusal |
| admin/search-misses.php | search text under 2 letters | NOBODY: `Response::error(...422)` | NOBODY | expected user error |
| admin/search-misses.php | sit_test: search_terms read fails | NOBODY: `catch (Throwable) {}` swallows | TICKET | silent read loss |
| admin/search-misses.php | situation save or publish DB error | NOBODY: generic Throwable catch | TICKET | system fault |
| admin/search-oversight.php | DB read fails in `$q1` helper | NOBODY: `catch (Throwable) { return []; }` | TICKET | empty lists hide the fault |
| admin/search-oversight.php | POST CSRF mismatch | NOBODY: silently redirects | NOBODY | expected user error |
| admin/search-oversight.php | People::user lookup fails | NOBODY: uncaught | TICKET | system fault |
| admin/search-oversight.php | ResourceGuides not set up | NOBODY: page note | NOBODY | expected until set up |
| admin/search-oversight.php | guide source not found on re-check | NOBODY: flash "hidden until fixed" | TICKET | a guide number stays hidden |
| admin/search-oversight.php | incomplete report scope or query throws | NOBODY: uncaught | TICKET | system fault |
| admin/search-oversight.php | not admin | NOBODY: `tv_crawler_require_admin` | NOBODY | expected refusal |
| admin/search-oversight.php | re-check runs past time limit | NOBODY: `set_time_limit(150)` only | TICKET | work stops silently |
| admin/search-oversight.php | report exceeds time limit | NOBODY: `set_time_limit(90)` | TICKET | report silently fails |
| admin/search-oversight.php | resource check throws mid-run | NOBODY: uncaught in POST loop | TICKET | system fault |
| admin/search.php | `tv_admin_counts` throws | NOBODY: `catch (Throwable) {}`, badges zero | TICKET | silent zeros hide work |
| admin/search.php | not admin | NOBODY: `tv_admin_require` | NOBODY | expected refusal |
| admin/settings.php | AI section (AiClient load or read) throws | NOBODY: whole block `catch (Throwable) {}` | TICKET | AI status silently missing |
| admin/settings.php | AI spend at cap | NOBODY: red pill only | ALARM | money cap stops AI requests |
| admin/settings.php | DB version query fails | NOBODY: "Not reachable" text | TICKET | system fault |
| admin/settings.php | EnvSettings edit not allowed | NOBODY: button disabled with reason | NOBODY | expected refusal |
| admin/settings.php | Google check counters fail | NOBODY: inside same catch | TICKET | silent loss |
| admin/settings.php | Move-files check or move request fails | NOBODY: page text "Couldn't check" | TICKET | move stuck |
| admin/settings.php | S3 CORS rule missing or unreadable | NOBODY: text only | TICKET | uploads need the rule |
| admin/settings.php | S3 bucket check fails | NOBODY: red pill, `checkBucket` returns false | TICKET | uploads may fail |
| admin/settings.php | database update table or column missing | NOBODY: `hasTable`/`hasCol` return false, red "Run it" | TICKET | setup gap stays down |
| admin/settings.php | not admin | NOBODY: `tv_admin_require` | NOBODY | expected refusal |
| admin/settings.php | privacy or required keys not set | NOBODY: red pill | TICKET | setup gap stays down |
| admin/settings.php | sessions folder not writable | NOBODY: text note | TICKET | people signed out early |
| admin/settings.php | tv-env-edit.js missing | NOBODY: script tag 404 | TICKET | edit buttons dead |
| admin/settings.php | web-search counters read fails | NOBODY: `catch (Throwable) {}` | TICKET | silent loss of stop line |
| admin/setup.php | CSRF expired | NOBODY: RuntimeException shown | NOBODY | expected user error |
| admin/setup.php | StaffLogin not ready or token unknown | NOBODY: "This link doesn't work" | NOBODY | expected for bad link |
| admin/setup.php | completeSetup non-Runtime error (DB) | NOBODY: uncaught | TICKET | system fault |
| admin/setup.php | migration missing (StaffLogin not ready) | NOBODY: `$s = null` | TICKET | setup gap stays down |
| admin/setup.php | setup code email fails | NOBODY: `$err` shown | TICKET | staff can't finish setup |
| admin/setup.php | work email invalid | NOBODY: RuntimeException shown | NOBODY | expected user error |
| admin/setup.php | wrong code or password too short | NOBODY: RuntimeException shown | NOBODY | expected user error |
| admin/short-codes.php | POST CSRF mismatch | NOBODY: silently redirects | NOBODY | expected user error |
| admin/short-codes.php | list query fails | NOBODY: uncaught | TICKET | system fault |
| admin/short-codes.php | no matches | NOBODY: "None match" text | NOBODY | expected |
| admin/short-codes.php | short_codes table not set up | NOBODY: page note | TICKET | setup gap stays down |
| admin/short-codes.php | staffOff fails to switch off a misused code | NOBODY: flash error; `catch (Throwable)` | ALARM | live harm: code stays active |
| admin/short-codes.php | staffOn fails | NOBODY: flash error | TICKET | system fault |
| admin/sitemap.php | bridge page missing | NOBODY: red "page missing" pill | TICKET | broken menu link |
| admin/sitemap.php | cron script header missing | NOBODY: "run by hand" text | NOBODY | cosmetic only |
| admin/sitemap.php | file unreadable | NOBODY: `@file_get_contents` returns false, silent | TICKET | map silently incomplete |
| admin/sitemap.php | folder missing or unreadable | NOBODY: `RecursiveDirectoryIterator` throws uncaught | TICKET | system fault |
| admin/sitemap.php | not admin | NOBODY: `tv_admin_require` | NOBODY | expected refusal |
| admin/sitemap.php | section points at missing item | NOBODY: red "not a section" pill | TICKET | broken menu link |
| admin/sitemap.php | tool or function missing | NOBODY: red pill | TICKET | broken menu link |
| admin/sources.php | DB error during POST (non-InvalidArgument) | NOBODY: uncaught, 500 | TICKET | system fault |
| admin/sources.php | POST CSRF expired | NOBODY: InvalidArgumentException flash | NOBODY | expected user error |
| admin/sources.php | Sources.php missing | NOBODY: page text | TICKET | setup gap stays down |
| admin/sources.php | bad web address or invalid input | NOBODY: flash | NOBODY | expected user error |
| admin/sources.php | harvest or pause fails | NOBODY: uncaught or flash | TICKET | system fault |
| admin/sources.php | offRegion query fails | NOBODY: uncaught | TICKET | system fault |
| admin/sources.php | source rules table not set up | NOBODY: flash | TICKET | setup gap stays down |
| admin/sources.php | sources table not set up | NOBODY: page notice | TICKET | setup gap stays down |
| admin/staff-levels.php | POST CSRF expired | NOBODY: `$err` shown | NOBODY | expected user error |
| admin/staff-levels.php | Workspaces::levelOf or opens throws | NOBODY: uncaught | TICKET | system fault |
| admin/staff-levels.php | not admin | NOBODY: `tv_admin_require` | NOBODY | expected refusal |
| admin/staff-levels.php | not owner (view only) | NOBODY: text note | NOBODY | expected refusal |
| admin/staff-levels.php | setLevel fails | NOBODY: `$err` shown | TICKET | level not saved, access wrong |
| admin/staff-levels.php | staff_accounts not set up | NOBODY: "No staff logins yet" text | TICKET | setup gap stays down |
| admin/staff-profile.php | DB connection fails at page start | NOBODY: `Database::connection()` uncaught, 500 page | ALARM | Site database is a duty; trip if it stops the admin |
| admin/staff-profile.php | Expired CSRF on save | NOBODY: RuntimeException caught into `$err` | NOBODY | Expected user error |
| admin/staff-profile.php | Member/avatar query fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | Swallowed fault, no record |
| admin/staff-profile.php | Not signed in or wrong role | NOBODY: `tv_admin_require($pdo)` redirects | NOBODY | Expected user error |
| admin/staff-profile.php | Pulse cases query fails | NOBODY: `catch (Throwable) { $theirs = [] }` | TICKET | Swallowed fault shows false "No open cases" |
| admin/staff-profile.php | Save UPDATE fails | NOBODY: `catch (Throwable $x)` shows message only | TICKET | System fault that stays down |
| admin/staff-profile.php | Staff id not found | NOBODY: `$s = null` shows "No staff login here" | NOBODY | Expected user error |
| admin/staff-profile.php | `Pulse::items` or `Workspaces::levelOf/opens` throws | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/staff-profile.php | `StaffLogin::log` fails after UPDATE | NOBODY: same catch, row saved but unlogged | TICKET | Silent audit gap needs fixing |
| admin/staff.php | Expired CSRF | NOBODY: RuntimeException → `tv_crawler_flash` error | NOBODY | Expected user error |
| admin/staff.php | Name or email invalid (InvalidArgumentException) | NOBODY: not a RuntimeException, so uncaught 500 | NOBODY | Expected user error; should be caught and shown |
| admin/staff.php | Non-owner attempts owner action | NOBODY: RuntimeException flash "Only an owner" | NOBODY | Expected auth refusal |
| admin/staff.php | Own login end attempted | NOBODY: RuntimeException flash | NOBODY | Expected refusal |
| admin/staff.php | Setup link not emailed (`mailed` empty) | NOBODY: link shown once on page | PULSE | Owner must hand the link over |
| admin/staff.php | Staff tables not migrated (`ready` false) | NOBODY: shows migration note | NOBODY | Setup state, not a fault |
| admin/staff.php | Wrong current password or invalid code (app add) | NOBODY: RuntimeException flash | NOBODY | Expected user error |
| admin/staff.php | `CPanelMail::suspend` fails on End access | NOBODY: caught, note shown | PULSE | Owner must suspend the mailbox in cPanel |
| admin/staff.php | `EnvSettings::set` (Orders email) fails | NOBODY: caught, text shown in `$set` | TICKET | Config write fault stays down |
| admin/staff.php | `Qr::svg`, `setupUrl`, `history`, `memberAdmins` query fails | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/staff.php | `StaffLogin::create/reset` DB failure | NOBODY: PDOException uncaught (not RuntimeException) | TICKET | System fault that stays down |
| admin/staff.php | `app_nudge_off` INSERT fails | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/staff.php | `requestMemberLink` email send fails | NOBODY: RuntimeException flash | TICKET | Mail service down stays down |
| admin/staff.php | `tidy` UPDATE/DELETE fails | NOBODY: PDOException uncaught | TICKET | System fault that stays down |
| admin/staff.php | cPanel mailbox creation fails (outside service down) | NOBODY: RuntimeException flash only | TICKET | Outside service down, stays down |
| admin/stories.php | Admin check refuses | NOBODY: `tv_crawler_require_admin` | NOBODY | Expected auth refusal |
| admin/stories.php | Expired CSRF | NOBODY: InvalidArgumentException flash | NOBODY | Expected user error |
| admin/stories.php | Place-search fetch fails (JS) | NOBODY: shows "No place by that name." | NOBODY | Client-side; message misleading but not harm |
| admin/stories.php | Publish without checklist or source | NOBODY: InvalidArgumentException flash | NOBODY | Expected user error |
| admin/stories.php | Unknown place key | NOBODY: "Unknown place." text | NOBODY | Expected user error |
| admin/stories.php | `Stories::get/all` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/stories.php | `Stories::save` / `unpublish` DB failure | NOBODY: non-InvalidArgument exception uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | Expired CSRF | NOBODY: InvalidArgumentException flash | NOBODY | Expected user error |
| admin/suggestion.php | Suggestion id not found or already handled | NOBODY: "gone" / "already handled" text | NOBODY | Expected user error |
| admin/suggestion.php | Visitor thank-you email fails (in SuggestionActions, not visible here) | NOBODY: not visible in this file | NOBODY | Not seen in this file; check SuggestionActions |
| admin/suggestion.php | `Journeys::staffCan` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | `NpiBulk::STATES` / `Suggestions::FIELDS` class not loaded (no require) | NOBODY: fatal error on form render | TICKET | Code fault, stays down until fixed |
| admin/suggestion.php | `SuggestionActions::get` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | `apply`/`createPlace` validation error | NOBODY: InvalidArgumentException flash | NOBODY | Expected user error |
| admin/suggestion.php | `createPlace` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/suggestion.php | `merge` fails midway (other is hidden, link not moved) | NOBODY: non-InvalidArgument exception uncaught | TICKET | Half-done merge needs a fix |
| admin/vendors.php | Expired CSRF | NOBODY: RuntimeException caught into `$err` | NOBODY | Expected user error |
| admin/vendors.php | New job with no client order chosen | NOBODY: RuntimeException caught | NOBODY | Expected user error |
| admin/vendors.php | Pasted 4OVER text doesn't parse | NOBODY: Throwable caught, message shown | NOBODY | Expected user error |
| admin/vendors.php | Pasted project not matched to a client order | NOBODY: counted as "skipped" | NOBODY | Expected; the person picks in preview |
| admin/vendors.php | Vendor tables not migrated | NOBODY: shows migration note | NOBODY | Setup state, not a fault |
| admin/vendors.php | `VendorOrders::listing` DB failure | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/vendors.php | `VendorOrders::updateJob` / `addJob` / `order` UPDATE DB failure | NOBODY: Throwable caught, message shown | TICKET | System fault that stays down |
| admin/vendors.php | `match4over` or `import4over` DB failure | NOBODY: Throwable caught into `$err` | TICKET | System fault hidden as a message |
| admin/vendors.php | `recentOrders` query fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | Swallowed fault, empty dropdown |
| admin/w.php | Pulse board, stream or settings render throws | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| admin/w.php | Pulse critical count query fails | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/w.php | Role does not open this workspace | NOBODY: "Not part of your role" page | NOBODY | Expected auth refusal |
| admin/w.php | Tool URL blocked for this role | NOBODY: section silently skipped | NOBODY | Expected role limit |
| admin/w.php | Unknown workspace key | NOBODY: redirect to /admin/ | NOBODY | Expected user error |
| admin/w.php | `StaffLogin::inSession` DB failure | NOBODY: uncaught | TICKET | System fault that stays down |
| admin/w.php | `tv_admin_dashboard` throws | NOBODY: uncaught, 500 | TICKET | System fault that stays down |
| ai/index.php | AI Assist turned off / empty or over-long ask | NOBODY (InvalidArgumentException shown) | NOBODY | expected user error |
| ai/index.php | AiAssist::ask throws non-InvalidArgument (AI provider down) | NOBODY (catch Throwable, error_log) | TICKET | outside service down, stays down |
| ai/index.php | Consent::set fails on turn_on | NOBODY (catch Throwable, error_log) | TICKET | system fault that stays down |
| ai/index.php | Credits used up or plan not funded | NOBODY (shown on page) | NOBODY | expected; plan step is the member's |
| ai/index.php | Database::connection() fails (top of file) | NOBODY (uncaught fatal) | ALARM (trip) | site database down stops the page |
| ai/index.php | POST with bad CSRF token | NOBODY (POST ignored silently) | NOBODY | expected; form resubmits |
| ai/index.php | Signed out, or topic not found | NOBODY (page shows sign-in or list) | NOBODY | expected user state |
| ai/index.php | Topics/Guides/AiCredits/AiAssist::mine DB or read error (outside try) | NOBODY (uncaught) | ALARM (trip) | page can't load for members |
| api/admin/client-order.php | Auth::requireAuth refused | NOBODY (line 14) | NOBODY | Expected auth refusal |
| api/admin/client-order.php | Body not valid JSON | NOBODY (Response::jsonBody, line 18) | NOBODY | Expected user error |
| api/admin/client-order.php | CSRF token mismatch / expired page | NOBODY (Response::error 403, line 17) | NOBODY | Expected user error |
| api/admin/client-order.php | Database error inside setField/setLineField/reorder (PDOException) | NOBODY (error_log + 500 "That didn't save") | TICKET | Repeated DB fault is a system fault; one failed save is user-visible |
| api/admin/client-order.php | Database::connection() throws before try block | NOBODY (uncaught, line 13) | ALARM | Order/money flow stops; trip |
| api/admin/client-order.php | Field/line validation fails (RuntimeException or InvalidArgumentException from ClientOrders) | NOBODY (422 in catch) | NOBODY | Expected bad input |
| api/admin/client-order.php | Method not POST | NOBODY (Response::error 405, line 16) | NOBODY | Expected user error |
| api/admin/client-order.php | Not our team (canUseIntake false) | NOBODY (Response::error 403, line 15) | NOBODY | Expected auth refusal |
| api/admin/client-order.php | Uncaught Throwable (TypeError, bug) | NOBODY (error_log, 500) | TICKET | Code fault that stays down |
| api/admin/client-order.php | Unknown "do" action | NOBODY (422) | NOBODY | Expected user error |
| api/admin/client-order.php | customer: lookup query fails (PDOException) | NOBODY (error_log + 500) | TICKET | System fault |
| api/admin/client-order.php | customer: past client not found | NOBODY (422) | NOBODY | Expected user error |
| api/admin/client-order.php | wo_link: WorkOrders::handLink fails | NOBODY (Throwable catch, error_log, 500) | TICKET | Vendor link can't be handed out; stays down |
| api/admin/client-order.php | wo_link: work order not found (RuntimeException) | NOBODY (422) | NOBODY | Expected user error |
| api/admin/intake/_common.php | Auth::requireAuth refused | NOBODY (line 12) | NOBODY | Expected auth refusal |
| api/admin/intake/_common.php | Body not JSON (400) | NOBODY (intake_fail) | NOBODY | Expected user error |
| api/admin/intake/_common.php | CSRF mismatch (403) | NOBODY (intake_fail) | NOBODY | Expected user error |
| api/admin/intake/_common.php | Database::connection() or canUseIntake DB error (uncaught, line 13) | NOBODY (no catch in file) | TICKET | Admin tool down; not visitor or money |
| api/admin/intake/_common.php | Method not POST (405) | NOBODY (intake_fail) | NOBODY | Expected user error |
| api/admin/intake/_common.php | Not admin (403) | NOBODY (line 14) | NOBODY | Expected auth refusal |
| api/admin/intake/_common.php | json_encode fails in intake_json (invalid UTF-8, empty 200 body) | NOBODY (no check, line 25) | TICKET | Silent bad response; system fault |
| api/admin/intake/candidates.php | IntakeStager::listRows DB error (uncaught) | NOBODY (no catch) | TICKET | Review queue down; system fault |
| api/admin/intake/candidates.php | Outcome lookup DB error (swallowed) | NOBODY (catch, error_log, line 17) | TICKET | Swallowed system fault |
| api/admin/intake/candidates.php | Row id not found / no longer waiting (no outcome) | NOBODY (empty rows returned) | NOBODY | Expected; page shows empty |
| api/admin/intake/candidates.php | Shared guard refuses (see _common.php rows) | NOBODY | NOBODY | Expected |
| api/admin/intake/candidates.php | leafCategories DB error (uncaught) | NOBODY | TICKET | System fault that stays down |
| api/admin/intake/clusters.php | GET panel: InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/clusters.php | POST attach/create/rename/move: InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/clusters.php | Shared guard or CSRF refusal (inside try) | NOBODY (intake_fail) | NOBODY | Expected |
| api/admin/intake/clusters.php | Throwable from IntakeClusters (DB or bug) | NOBODY (error_log, 500, line 27) | TICKET | System fault that stays down |
| api/admin/intake/clusters.php | Unknown action | NOBODY (intake_fail 422) | NOBODY | Expected user error |
| api/admin/intake/crawl.php | ListingExtractor or IntakeStager::stage throws | NOBODY (error_log, recordRun, 500, line 49) | TICKET | Staging fault stays down |
| api/admin/intake/crawl.php | No pages fetched from site | NOBODY (422 with log) | NOBODY | Target site issue; user retries |
| api/admin/intake/crawl.php | No purposes, or "Other" note too short | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/crawl.php | PHP timeout or fatal at set_time_limit(150) | NOBODY (no handler in file) | TICKET | Crawl stalls; system fault |
| api/admin/intake/crawl.php | Recent-crawl check DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/crawl.php | Same site crawled within 60 s (429) | NOBODY (intake_fail 429) | NOBODY | Expected user action |
| api/admin/intake/crawl.php | Shared guard or CSRF refusal | NOBODY | NOBODY | Expected |
| api/admin/intake/crawl.php | SiteFetcher throws (target site or network down) | NOBODY (intake_fail 422 "Crawl failed") | TICKET | Outside service down and stays down; crawler's own fault |
| api/admin/intake/crawl.php | SourceIndex::keepRead throws | NOBODY (swallowed, error_log, line 57) | TICKET | Swallowed system fault |
| api/admin/intake/crawl.php | createSource DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/crawl.php | normalizeStartUrl InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/crawl.php | recordRun throws inside failure branch (uncaught) | NOBODY | TICKET | System fault |
| api/admin/intake/existing.php | Listing doesn't exist (404) | NOBODY (intake_fail 404) | NOBODY | Expected user error |
| api/admin/intake/existing.php | Missing listing id | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/existing.php | Shared guard refusal | NOBODY | NOBODY | Expected |
| api/admin/intake/existing.php | existingListing DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/review.php | DEFAULT_GEO_HUB_SLUG config missing (Throwable) | NOBODY (error_log, 500, message returned) | TICKET | Config fault stays down |
| api/admin/intake/review.php | Database::connection() throws (line 10, outside try) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/review.php | Merge target id missing | NOBODY (intake_fail 422) | NOBODY | Expected user error |
| api/admin/intake/review.php | Missing proposed-listing id | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/review.php | Other Throwable from IntakeStager (DB or bug) | NOBODY (error_log, 500, line 22) | TICKET | System fault stays down |
| api/admin/intake/review.php | Shared guard or CSRF refusal | NOBODY | NOBODY | Expected |
| api/admin/intake/review.php | Unknown action | NOBODY (intake_fail 422) | NOBODY | Expected user error |
| api/admin/intake/review.php | approve/merge/reject InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/ai-assist.php | AI Assist write fails (Throwable) | NOBODY: error_log + 500 to caller | TICKET | system fault that stays down |
| api/ai-assist.php | bad input (InvalidArgumentException) | NOBODY: 400 | NOBODY | expected user error |
| api/ai-assist.php | not signed in / consent off | NOBODY: 401/403 | NOBODY | expected user error |
| api/art-file.php | not signed in / not owner / not photo | NOBODY: 401/404/415 | NOBODY | expected user error |
| api/art-file.php | photo unreadable (Store::local empty, too big) | NOBODY: 404 to caller | NOBODY | expected user error (file-level) |
| api/auth/apple.php | failures inside SocialAuth::endpoint('apple') (SocialAuth.php not attached) | NOBODY (unseen in this file) | ALARM if Apple sign-in stops; else NOBODY | Failure path is delegated; route not visible here |
| api/auth/change-password.php | DB error in AuthThrottle or Auth::changeCurrentPassword (PDOException is a RuntimeException) | NOBODY (caught line "catch RuntimeException" → 401 incorrect_password) | ALARM | DB outage shown as wrong password; live harm to member |
| api/auth/change-password.php | missing current or new password | NOBODY (422 validation_error) | NOBODY | Expected user error |
| api/auth/change-password.php | notification mail fails | NOBODY (error_log in catch Throwable) | TICKET | Notice only; password already changed; system fault that stays down |
| api/auth/change-password.php | throttled | NOBODY (429, AuthThrottled catch) | NOBODY | Expected refusal |
| api/auth/change-password.php | wrong method or CSRF | NOBODY (Response::requireMethod / requireCsrf) | NOBODY | Expected user or client error |
| api/auth/email/confirm-change.php | OTP wrong or expired, or DB error inside StepUpAuth::verify (RuntimeException → 400) | NOBODY (400 otp_verification_failed) | ALARM for DB error; NOBODY for wrong code | Split: outage masked as bad code |
| api/auth/email/confirm-change.php | email taken at commit, or PDOException in transaction (caught as RuntimeException → 409) | NOBODY (409 email_taken) | PULSE for taken; ALARM for DB error | Taken is a person's step; DB error masked |
| api/auth/email/confirm-change.php | missing new_email or code | NOBODY (422) | NOBODY | Expected user error |
| api/auth/email/confirm-change.php | notice mail to new or old address fails | NOBODY (error_log) | TICKET | Notice only; change already saved |
| api/auth/email/confirm-change.php | wrong method or CSRF | NOBODY (requireMethod / requireCsrf) | NOBODY | Expected |
| api/auth/email/request-change.php | DB error on password SELECT or email check (uncaught, no try) | NOBODY (uncaught, no route shown) | ALARM | Blocks a member's change; live harm |
| api/auth/email/request-change.php | OTP mail fails (500 email_send_failed) | NOBODY (error_log + Response::error) | ALARM | Stops the flow; member can't verify |
| api/auth/email/request-change.php | StepUpAuth::issue throws (500 otp_issue_failed) | NOBODY (error_log + Response::error) | ALARM | Stops the flow |
| api/auth/email/request-change.php | address already in use | NOBODY (409 email_taken) | NOBODY | Expected user error |
| api/auth/email/request-change.php | throttled | NOBODY (429) | NOBODY | Expected refusal |
| api/auth/email/request-change.php | wrong current password | NOBODY (401 incorrect_password) | NOBODY | Expected user error |
| api/auth/email/request-change.php | wrong method or CSRF, or missing or invalid fields | NOBODY (422 / requireCsrf) | NOBODY | Expected |
| api/auth/email/revert.php | metadata missing revert_to_email (500 malformed_token) | NOBODY (error_log + 500) | TICKET | Data fault that stays down |
| api/auth/email/revert.php | non-23000 PDOException in transaction | NOBODY (rethrown, uncaught) | ALARM | Compromised-account recovery blocked |
| api/auth/email/revert.php | revert target now used by another account (409 email_in_use) | NOBODY (error_log + 409) | PULSE | Account can't be restored; person must contact support |
| api/auth/email/revert.php | unknown, used, or expired token | NOBODY (404 / 409 / 410) | NOBODY | Expected user error |
| api/auth/email/revert.php | wrong confirm email | NOBODY (403 email_mismatch) | NOBODY | Expected; deliberate |
| api/auth/email/revert.php | wrong method, missing token or email | NOBODY (422 / requireMethod) | NOBODY | Expected |
| api/auth/facebook.php | failures inside SocialAuth::endpoint('facebook') (not attached) | NOBODY (unseen) | ALARM if Facebook sign-in stops; else NOBODY | Failure path delegated |
| api/auth/google.php | Connect-from-Privacy link fails | NOBODY (session flash) | NOBODY | Shown to person on page |
| api/auth/google.php | Google token or keys fail, service unreachable (RuntimeException → redirect to login?google=error) | NOBODY (error_log + session error) | ALARM | Outside service down stops sign-in |
| api/auth/google.php | GoogleAuth::enabled() false | NOBODY (redirect to login?google=off) | TICKET | Config fault that stays down |
| api/auth/google.php | create() RuntimeException (409 google_signup_failed) | NOBODY (409) | NOBODY | Expected; message shown |
| api/auth/google.php | invite accept, age confirm, or consent save fails | NOBODY (error_log) | TICKET | Side step; sign-up completes |
| api/auth/google.php | missing or wrong JSON, age not 18+, region refuse or ask | NOBODY (400/422/451) | NOBODY | Expected |
| api/auth/google.php | non-RuntimeException escapes finish, finishIdToken or signIn | NOBODY (uncaught) | ALARM | Sign-in stops |
| api/auth/google.php | user cancels at Google (?error=) | NOBODY (redirect cancelled) | NOBODY | Expected user action |
| api/auth/login.php | AuthThrottle DB error (uncaught) | NOBODY (uncaught) | ALARM | Sign-in stops for everyone |
| api/auth/login.php | DB error inside attemptLogin (PDOException caught as RuntimeException → 401) | NOBODY (401 invalid_credentials) | ALARM | DB outage shown as wrong password |
| api/auth/login.php | captcha rejected | NOBODY (400 captcha) | NOBODY | Expected user error |
| api/auth/login.php | captcha service down (Captcha::verify throws) | NOBODY (400 captcha, same path) | ALARM | Outside service down stops sign-in |
| api/auth/login.php | closing (4090) or unconfirmed (4030) | NOBODY (409 / 403) | NOBODY | Expected flow states |
| api/auth/login.php | throttled | NOBODY (429) | NOBODY | Expected refusal |
| api/auth/login.php | wrong method or CSRF, missing email or password | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/login.php | wrong password or no account | NOBODY (401 invalid_credentials) | NOBODY | Expected user error |
| api/auth/logout.php | Auth::logout throws (uncaught) | NOBODY (uncaught) | TICKET | Session fault that stays down |
| api/auth/microsoft.php | failures inside SocialAuth::endpoint('microsoft') (not attached) | NOBODY (unseen) | ALARM if Microsoft sign-in stops; else NOBODY | Failure path delegated |
| api/auth/password/request-reset.php | Auth::requestPasswordReset throws (uncaught) | NOBODY (uncaught) | ALARM | Reset flow stops |
| api/auth/password/request-reset.php | captcha rejected | NOBODY (400 captcha) | NOBODY | Expected user error |
| api/auth/password/request-reset.php | captcha service down | NOBODY (400 captcha, same path) | ALARM | Outside service stops reset |
| api/auth/password/request-reset.php | reset mail fails | NOBODY (error_log, same response) | ALARM | Member can't reset; live harm |
| api/auth/password/request-reset.php | wrong method or CSRF, missing email | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/password/reset.php | DB error inside resetPassword (masked as 410 invalid_token) | NOBODY (410 invalid_token) | ALARM | Outage shown as bad link |
| api/auth/password/reset.php | weak password (InvalidArgument 422) or invalid or expired token (RuntimeException 410) | NOBODY (422 / 410) | NOBODY | Expected user error |
| api/auth/password/reset.php | wrong method or CSRF, missing token or password | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/register.php | DB error inside Auth::register (PDOException caught as RuntimeException → 409) | NOBODY (409 registration_failed) | ALARM | Outage masked as registration failure |
| api/auth/register.php | InvalidArgument 422 or RuntimeException 409 (email taken, generic) | NOBODY | NOBODY | Expected user error |
| api/auth/register.php | RegionGate::check throws (uncaught) | NOBODY (uncaught) | ALARM | Sign-up stops |
| api/auth/register.php | captcha rejected or service down | NOBODY (400 captcha) | NOBODY (rejected); ALARM (down) | Split by cause |
| api/auth/register.php | invite accept, age confirm, consent, home save fails | NOBODY (error_log) | TICKET | Side step; account exists |
| api/auth/register.php | region ask or refuse | NOBODY (422 / 451) | NOBODY | Expected |
| api/auth/register.php | verification mail fails | NOBODY (error_log; 201 returned) | ALARM | New member can't verify; flow stops |
| api/auth/register.php | wrong method or CSRF, missing fields, not 18+ | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/auth/resend-confirmation.php | DB, issue or mail fails (caught Throwable, error_log) | NOBODY (error_log; generic success) | ALARM | Member can't get a link; flow stops |
| api/auth/resend-confirmation.php | session or account cap (429) | NOBODY (429) | NOBODY | Expected refusal |
| api/auth/resend-confirmation.php | wrong method or CSRF, bad email | NOBODY (422 / requireCsrf) | NOBODY | Expected |
| api/auth/session.php | Auth::currentUser throws (uncaught) | NOBODY (uncaught) | ALARM | Every signed-in page breaks |
| api/auth/session.php | admin_access lookup fails | NOBODY (error_log; false) | TICKET | Degraded presentation only |
| api/auth/session.php | home_location lookup fails | NOBODY (error_log; null) | TICKET | Degraded; page still works |
| api/auth/session.php | session_start fails (@-suppressed) | NOBODY (silent) | TICKET | Session fault that stays down |
| api/auth/session.php | wrong method | NOBODY (requireMethod) | NOBODY | Expected |
| api/auth/setup.php | Consent::set throws (uncaught) | NOBODY (uncaught) | TICKET | Choice not saved; system fault |
| api/auth/setup.php | cluster lookup PDOException | NOBODY (error_log) | TICKET | Search home area missing; system fault |
| api/auth/setup.php | country save PDOException (503 not_ready) | NOBODY (error_log + 503) | ALARM | Member's save fails; DB write down |
| api/auth/setup.php | invalid country, ZIP, or too long | NOBODY (422) | NOBODY | Expected user error |
| api/auth/setup.php | wrong method or CSRF, no session or expired (401) | NOBODY (401 expired) | NOBODY | Expected |
| api/auth/verify-email.php | invalid or expired token (410) | NOBODY (410 invalid_token) | NOBODY | Expected user error |
| api/auth/verify-email.php | session_regenerate_id fails (uncaught in try, logged) | NOBODY (error_log) | TICKET | Session fault that stays down |
| api/auth/verify-email.php | sign-in or lookup fails (error_log, still success) | NOBODY (error_log) | TICKET | Confirmed but not signed in; system fault |
| api/auth/verify-email.php | wrong method or CSRF, missing token | NOBODY (requireMethod / 422) | NOBODY | Expected |
| api/blocks.php | CSRF token stale | NOBODY: 403 | NOBODY | expected user error |
| api/blocks.php | SitePages::save non-validation failure (uncaught Throwable) | NOBODY: uncaught, PHP error page | TICKET | system fault |
| api/blocks.php | not staff / wrong zone | NOBODY: 403/422 | NOBODY | expected user error |
| api/blocks.php | save/publish throws RuntimeException | NOBODY: 422 | NOBODY | expected user error |
| api/booking-act.php | Bookings::act refused | NOBODY: 422 | NOBODY | expected user error |
| api/booking-act.php | no session | NOBODY: 401 | NOBODY | expected user error |
| api/categories.php | DB or any Throwable | NOBODY: error_log + 500 JSON (line: catch \Throwable) | TICKET | public read stays down; no money |
| api/choices.php | DB unavailable (Throwable swallowed line 7) | NOBODY: swallowed | TICKET | silent fault; choices fall back to cookie only |
| api/choices.php | unknown tool | NOBODY: 422 | NOBODY | expected user error |
| api/client-error.php | Body over 4096 bytes | NOBODY: skipped by `if (strlen($raw) <= 4096)` | NOBODY | Expected bad input from a browser |
| api/client-error.php | Browser-side harm on a payment or booking page | NOBODY: report row only, no alarm raised | ALARM | Live harm to a visitor or money; should stop the flow if it trips |
| api/client-error.php | Flood above 60/min (`BROWSER_PER_MIN`) | NOBODY: capped inside `ControlSensor::browser` (not shown) | NOBODY | Designed cap; a cap hit is noise, not a fault |
| api/client-error.php | Malformed JSON or missing/wrong-type `what`/`page` | NOBODY: skipped by the `is_array` / `is_string` check | NOBODY | Expected bad input |
| api/client-error.php | Request method not POST | NOBODY: `http_response_code(405)`, `exit` | NOBODY | Expected client error, no harm |
| api/client-error.php | Same cause 3+ times in an hour | TICKET: one ticket via `ControlSensor::browser` behind the ticket guard (not shown) | TICKET | Already correct |
| api/client-error.php | `ControlSensor::browser` throws or fails to write | NOBODY: `catch (Throwable $x) {}` | TICKET | System fault hidden from the board; the reporter must still answer 204 |
| api/client-error.php | `Database::connection()` returns null | NOBODY: `if ($pdo)` skips the report silently | TICKET | System fault that stays down; the beacon loses reports with no trace |
| api/client-order.php | PDOException on pay | NOBODY: error_log + 500 to caller | ALARM | money: customer may be charged |
| api/client-order.php | RuntimeException (refused pay, amount differs) | NOBODY: 400 | NOBODY | expected user error |
| api/client-order.php | bad order token | NOBODY: 404 | NOBODY | expected user error |
| api/comment-act.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/comment-act.php | engagement not switched on | NOBODY: 503 | TICKET | system off but should be on |
| api/content-tags.php | DB error (no catch for PDOException) | NOBODY: uncaught | TICKET | system fault |
| api/content-tags.php | RuntimeException refused | NOBODY: 400 | NOBODY | expected user error |
| api/count.php | any Throwable (analytics) | NOBODY: error_log, always 204 | TICKET | counts lost silently; repeated = system fault |
| api/count.php | bad metric / bot | NOBODY: ignored | NOBODY | expected input |
| api/crawl/_auth.php | CRAWLER_API_TOKEN not configured | NOBODY (error_log + Response::error 503, line 12) | TICKET | system misconfig that stays down; no visitor harm |
| api/crawl/_auth.php | Database::connection() throws (DB down) | NOBODY (uncaught, line 9) | ALARM | site database is a listed duty; stops every crawl endpoint |
| api/crawl/_auth.php | Missing or wrong token | NOBODY (Response::error 401, line 18) | NOBODY | expected auth refusal |
| api/crawl/_auth.php | check=1 query fails | NOBODY (uncaught, line 22) | TICKET | the board's own check of the endpoint fails; system fault |
| api/crawl/_auth.php | migration not run (CrawlQueue::tableExists false) | NOBODY (Response::error 503, line 26) | TICKET | setup fault that stays down until migrated |
| api/crawl/commoncrawl.php | GET PageCache::get / urlmap read throws | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/commoncrawl.php | GET hosts/read query throws | NOBODY (caught, error_log, line ~37) | TICKET | swallowed DB fault; repeats every run |
| api/crawl/commoncrawl.php | GET or POST with bad crawl id | NOBODY (422 / empty answer) | NOBODY | expected input error |
| api/crawl/commoncrawl.php | POST SourceIndex::storeMore throws | NOBODY (uncaught) | TICKET | pages read but not kept; repeats |
| api/crawl/commoncrawl.php | POST Sources::addLinked throws (discovered sites) | NOBODY (uncaught) | TICKET | new sites lost; system fault |
| api/crawl/commoncrawl.php | POST host not a read source | NOBODY (422) | NOBODY | expected refusal |
| api/crawl/commoncrawl.php | POST state not one of ours | NOBODY (422, line ~50) | NOBODY | expected input error |
| api/crawl/commoncrawl.php | POST urlmap: PageCache::put throws | NOBODY (uncaught) | TICKET | map never kept; repeats |
| api/crawl/commoncrawl.php | Wrong method or bad JSON body | NOBODY (Response::requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/geocode.php | Census geocoder down (RuntimeException) | NOBODY (error_log, returns waits:true, line ~23) | TICKET | outside service down; batch waits, no visitor harm |
| api/crawl/geocode.php | Other Throwable (PDOException, etc.) | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/geocode.php | answers_b64 not valid base64 | NOBODY (400 JSON, line ~19) | NOBODY | expected bad input |
| api/crawl/geocode.php | batch exceeds time limit (set_time_limit 240) | NOBODY (PHP timeout, no response) | TICKET | repeated timeout is a system fault |
| api/crawl/geocode.php | takeAnswers throws RuntimeException | NOBODY (caught as "Census didn't answer", misreported) | TICKET | a site fault reported as the Census's; stays down |
| api/crawl/guides.php | HowGuides::complete DB error | NOBODY (uncaught) | TICKET | finished guides lost; repeats |
| api/crawl/guides.php | HowGuides::ready or lease DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/guides.php | bad id or pages (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/guides.php | how_guides not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down until migrated |
| api/crawl/heritage.php | Heritage::ready or leaseLoc DB error | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/heritage.php | completeLoc DB error | NOBODY (uncaught) | TICKET | catalog records lost; repeats |
| api/crawl/heritage.php | key not a valid place key | NOBODY (422) | NOBODY | expected input error |
| api/crawl/identity.php | identity_jobs not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/identity.php | job_id invalid or wrong state (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/identity.php | lease or complete DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/index.php | ControlLedger::touched throws | NOBODY (swallowed) | NOBODY | board note only; stored data unaffected |
| api/crawl/index.php | Frontier::beat, off, settings or work DB error | NOBODY (uncaught) | TICKET | the whole indexer stops; system fault |
| api/crawl/index.php | Frontier::found or pages throws | NOBODY (caught, 500 store_failed) | TICKET | records not stored; repeats |
| api/crawl/index.php | Frontier::ready false (migration not run) | NOBODY (Response::error 503, line 17) | TICKET | setup fault stays down until migrated |
| api/crawl/index.php | Frontier::receipt throws | NOBODY (uncaught) | TICKET | batch stored but unconfirmed; repeats |
| api/crawl/index.php | Preflight::takeTestAsk throws | NOBODY (swallowed, line ~29) | NOBODY | optional pre-flight ask; retried next check-in |
| api/crawl/index.php | Staging::here() (write refused) | NOBODY (423) | NOBODY | intended refusal on staging |
| api/crawl/index.php | bad key, kind, or too many rows | NOBODY (400 / 413) | NOBODY | expected input error |
| api/crawl/index.php | kind about: Sources::describe or sweep throws | NOBODY (caught, 500 store_failed) | TICKET | batch refused; worker keeps resending; system fault |
| api/crawl/irs.php | Other Throwable (save or finish) | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/irs.php | file changed shape (DomainException) | NOBODY (422 returned, nothing written) | PULSE | a person must check the new file shape |
| api/crawl/irs.php | irs bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/irs.php | missing file name | NOBODY (422) | NOBODY | expected input error |
| api/crawl/jobs.php | CrawlQueue::lease or OpenPlaces::attach DB error | NOBODY (uncaught) | TICKET | no crawl jobs handed out; system fault |
| api/crawl/jobs.php | wrong method | NOBODY (requireMethod) | NOBODY | expected client error |
| api/crawl/landmarks.php | Nations::ready false (boundaries not kept) | NOBODY (returns note, line ~21) | TICKET | boundaries silently dropped; stays down |
| api/crawl/landmarks.php | Throwable (save, finish, shape) | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/landmarks.php | landmarks not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/landmarks.php | missing file name | NOBODY (422) | NOBODY | expected input error |
| api/crawl/learn.php | Learning::run throws | NOBODY (caught, error_log) | TICKET | learning pass fails every run; system fault |
| api/crawl/learn.php | learning tables not ready | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/learn.php | tier2Next or tier2Result DB error | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/learn.php | unknown task | NOBODY (422) | NOBODY | expected input error |
| api/crawl/loads.php | OpenLoads::recheck throws after reply is sent (fastcgi path) | NOBODY (error_log only; reply already sent) | TICKET | recheck silently lost; repeats |
| api/crawl/loads.php | Thresholds::get fails | NOBODY (caught by outer Throwable) | TICKET | system fault stays down |
| api/crawl/loads.php | Throwable in any branch | NOBODY (error_log + 500, line ~58) | TICKET | loads refused; repeats |
| api/crawl/loads.php | dataset paused (off) | NOBODY (paused:true returned) | NOBODY | intended pause |
| api/crawl/loads.php | open loads not ready (migration) | NOBODY (Response::error 503, line 13) | TICKET | setup fault stays down |
| api/crawl/loads.php | unknown dataset, release, or key | NOBODY (422) | NOBODY | expected input error |
| api/crawl/npi.php | Throwable in batch or finish | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/npi.php | missing file name | NOBODY (422) | NOBODY | expected input error |
| api/crawl/npi.php | npi bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/places.php | GET listing query DB error | NOBODY (uncaught) | TICKET | no checks handed out; system fault |
| api/crawl/places.php | Identity::add or recompute throws | NOBODY (caught, error_log) | TICKET | Google link lost; system fault |
| api/crawl/places.php | POST per-result DB error (put, select) | NOBODY (uncaught) | TICKET | results lost; repeats |
| api/crawl/places.php | WorkflowSettings throws (silent fallback to 35) | NOBODY (swallowed, line ~44) | TICKET | a wrong line silently used; stays down |
| api/crawl/places.php | closed-suggestion insert fails | NOBODY (uncaught) | TICKET | a person's Closed? item never created; system fault |
| api/crawl/places.php | wrong method or bad JSON | NOBODY (requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/rec.php | Throwable in batch or finish | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/rec.php | missing file name | NOBODY (422 via Response::error) | NOBODY | expected input error |
| api/crawl/rec.php | rec bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/refresh.php | complete DB error | NOBODY (uncaught) | TICKET | refresh results lost; repeats |
| api/crawl/refresh.php | entity_id invalid (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/refresh.php | lease DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | no refreshes handed out; system fault |
| api/crawl/results.php | CrawlQueue::complete DB or staging error | NOBODY (caught, 500, error_log) | TICKET | candidates lost; system fault |
| api/crawl/results.php | CrawlQueue::fail DB error | NOBODY (caught, 500 "Could not stage") | TICKET | job failure not recorded; repeats |
| api/crawl/results.php | job state wrong (InvalidArgumentException) | NOBODY (409) | NOBODY | expected conflict |
| api/crawl/service.php | CrawlService::ready false (not set up) | NOBODY (returns note) | TICKET | setup fault stays down |
| api/crawl/service.php | Operations::recordWorkerKeys throws | NOBODY (caught, 500) | TICKET | key report lost; system fault |
| api/crawl/service.php | neither start nor report sent | NOBODY (422) | NOBODY | expected input error |
| api/crawl/service.php | plan or report DB error | NOBODY (caught, 500, error_log) | TICKET | worker run cannot be planned or recorded; repeats |
| api/crawl/service.php | start or report invalid (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/sources.php | LocalWords::refresh throws | NOBODY (caught, error_log) | TICKET | words stop refreshing; stays down |
| api/crawl/sources.php | SecondTier::judgeTerms throws (Claude down) | NOBODY (uncaught) | TICKET | outside service down; terms not judged |
| api/crawl/sources.php | SecondTier::recordExtracts throws | NOBODY (uncaught) | TICKET | extract cost not counted; system fault |
| api/crawl/sources.php | SourceIndex::next, toDescribe, or SecondTier reads throw on GET | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/sources.php | SourceIndex::store returns -1 (handed back) | NOBODY (answers handed_back; nothing changed) | NOBODY | intended; worker resends |
| api/crawl/sources.php | SourceIndex::store throws | NOBODY (uncaught) | TICKET | page reads lost; repeats |
| api/crawl/sources.php | Sources::addLinked throws (outlinks) | NOBODY (caught, error_log) | TICKET | new sites lost; system fault |
| api/crawl/sources.php | Sources::describe or sweep throws (about) | NOBODY (uncaught) | TICKET | site calls stall; repeats |
| api/crawl/sources.php | Sources::sweep throws on GET | NOBODY (caught, error_log) | TICKET | register stops deciding; system fault |
| api/crawl/sources.php | storePage throws (scan) | NOBODY (uncaught) | TICKET | scan places lost; repeats |
| api/crawl/sources.php | wrong method or bad JSON | NOBODY (requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/targets.php | crawl_targets not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/targets.php | lease or complete DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/targets.php | target_id invalid (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/usage.php | SearchIndex::state or setState DB error | NOBODY (uncaught) | TICKET | usage not counted; allowance may overrun; system fault |
| api/crawl/usage.php | Thresholds::get or recordFound throws | NOBODY (uncaught) | TICKET | allowance cannot be read; system fault |
| api/crawl/usage.php | monthly allowance reached (allow 0 at stop line) | NOBODY (allow 0 returned) | ALARM | money: running out of budget trips at once (0171 §7) |
| api/crawl/usage.php | search index not ready | NOBODY (returns allow 0 silently) | TICKET | search stops with no alarm; system fault |
| api/crawl/usage.php | web search engine off or no engine | NOBODY (allow 0) | NOBODY | intended switch-off |
| api/crawl/usage.php | wrong method or bad JSON | NOBODY (requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/verify.php | Verify::$problems rows set aside | NOBODY (returned in response only) | TICKET | listings stuck, nobody told; repeats |
| api/crawl/verify.php | Verify::complete DB or other Throwable (POST) | NOBODY (caught, 500, error_log) | TICKET | verification lost; repeats |
| api/crawl/verify.php | Verify::lease DB error (GET) | NOBODY (caught, 500, error_log) | TICKET | no listings handed out; system fault |
| api/crawl/verify.php | row_id invalid or wrong state (InvalidArgumentException) | NOBODY (409) | NOBODY | expected conflict |
| api/csp-report.php | CSP record fails (Throwable) | NOBODY: error_log, 204 | TICKET | reports lost; fault stays down |
| api/csp-report.php | wrong method / unknown page | NOBODY: 405 / dropped | NOBODY | expected input |
| api/domains.php | AccountDomains not ready | NOBODY: 503 | TICKET | system not set up |
| api/domains.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/domains.php | accounts() Team lookup throws | NOBODY: error_log, empty list | TICKET | silent fault |
| api/domains.php | payment/Name.com refusal (RuntimeException, 402) | NOBODY: 402/422 to caller | PULSE | a person must pay or fix card |
| api/engage.php | Engage not ready | NOBODY: 503 | TICKET | feature off unexpectedly |
| api/engage.php | like/comment refused (RuntimeException 428/429/401) | NOBODY: 428/429/401 | NOBODY | expected user flow |
| api/engage.php | trip-plan GET throws (inner catch swallowed) | NOBODY: swallowed | TICKET | silent |
| api/engage.php | uncaught Throwable | NOBODY: uncaught | TICKET | system fault |
| api/go-codes.php | PDOException during order/pay | NOBODY: error_log + 500 to caller | ALARM | money may be taken |
| api/go-codes.php | QrIssue not ready | NOBODY: 503 | TICKET | system fault |
| api/go-codes.php | QuickBooks refresh fails | NOBODY: as exception | ALARM | money path |
| api/go-codes.php | RuntimeException/InvalidArgumentException | NOBODY: 400 | NOBODY | expected user error |
| api/group-act.php | Community not ready | NOBODY: 503 | TICKET | feature off |
| api/group-act.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/guest-inquiry.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/guest-inquiry.php | not configured | NOBODY: 503 | TICKET | feature off |
| api/guide-build.php | PDOException / Throwable | NOBODY: error_log + 500 | TICKET | system fault |
| api/guide-build.php | RuntimeException refused | NOBODY: 422 | NOBODY | expected user error |
| api/guide-live.php | any part fails | NOBODY: error_log per part, degrades to empty | TICKET | silent degradation (weather/roads) |
| api/guide-live.php | whole request Throwable | NOBODY: error_log, empty answer | TICKET | system fault |
| api/guide-paths.php | HEALTH_TOKEN missing / wrong | NOBODY: 503/401 | NOBODY | expected auth refusal |
| api/guide-paths.php | read fails (Throwable) | NOBODY: error_log + 500 | TICKET | audit read down |
| api/health.php | each part fails | NOBODY: error reported inside JSON | TICKET | monitoring itself silent if unread |
| api/health.php | jobs/Scheduler failure | NOBODY: jobs_error field only | ALARM | scheduled jobs silent = live harm risk |
| api/health.php | ledger/consistency errors | NOBODY: error in JSON | TICKET | system fault |
| api/held-hashes.php | not staging / bad token | NOBODY: 404/401 | NOBODY | expected refusal |
| api/held-hashes.php | read fails | NOBODY: error_log + 500 | TICKET | system fault |
| api/hero-media.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/hero-media.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/ingest.php | CRAWLER_API_TOKEN unset | NOBODY: error_log + 503 | TICKET | misconfigured; all crawler input refused |
| api/ingest.php | bad token | NOBODY: 401 | NOBODY | expected refusal |
| api/ingest.php | default geo-hub missing | NOBODY: error_log + 503 | TICKET | misconfigured |
| api/ingest.php | held-while-paused path throws | NOBODY: uncaught | TICKET | system fault |
| api/ingest.php | per-record Throwable | NOBODY: error_log, result 207 | TICKET | repeated = system fault |
| api/journeys.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/journeys.php | Journeys not ready | NOBODY: 503 | TICKET | feature off |
| api/journeys.php | places/people/listings lookup fails | NOBODY: uncaught | TICKET | system fault |
| api/listing-confidence.php | Throwable reading scores | NOBODY: uncaught; cards show no ring | TICKET | silent |
| api/listing-confirm.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/listing-confirm.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/locate.php | geocoder throws | NOBODY: error_log, ok:false | TICKET | silent |
| api/locate.php | rate limit / no id | NOBODY: ok:false | NOBODY | expected |
| api/market-pay.php | PDO error during place/pay | NOBODY: uncaught | ALARM | money path |
| api/market-pay.php | gateway refuses (RuntimeException) | NOBODY: 502 to caller | PULSE | seller/buyer must act |
| api/market-pay.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/market-pay.php | square charge lost id (lock wait) | NOBODY: 422 "being paid" | ALARM | possible double charge |
| api/market-webhook.php | DB not ready | NOBODY: 503 | ALARM | payments not recorded |
| api/market-webhook.php | bad signature | NOBODY: error_log + 400 | ALARM | forged payment events; security |
| api/market-webhook.php | confirmAndMark throws | NOBODY: error_log, 500 (gateway retries) | ALARM | payment not recorded |
| api/market.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/market.php | not ready | NOBODY: 503 | TICKET | feature off |
| api/message-paths.php | Notify read fails | NOBODY: error_log, empty list | TICKET | checker blind |
| api/message-paths.php | bad/missing HEALTH_TOKEN | NOBODY: 503/401 | NOBODY | expected refusal |
| api/ms-mail.php | Microsoft exchange fails | NOBODY: error_log, redirect with message | PULSE | staff must reconnect mailbox |
| api/ms-mail.php | not configured | NOBODY: redirect message | TICKET | owner must set keys |
| api/nearby_hubs.php | DB or query fails | NOBODY: error_log + 500 JSON | TICKET | public hub picker down |
| api/open-places.php | OpenPlaces::near throws | NOBODY: error_log, empty items | TICKET | silent |
| api/open-places.php | crawl hook fails | NOBODY: error_log | TICKET | silent |
| api/order-proof.php | Store redirect fails | NOBODY: uncaught | TICKET | system fault |
| api/order-proof.php | proof missing | NOBODY: 404 | NOBODY | expected (file gone) — review if client-facing |
| api/out.php | any Throwable | NOBODY: error_log, 204 | TICKET | counts lost silently |
| api/pin.php | InvalidArgumentException | NOBODY: 422 | NOBODY | expected user error |
| api/pin.php | Roles::log throws | NOBODY: swallowed | TICKET | audit silent |
| api/pin.php | listing not found | NOBODY: 404 | NOBODY | expected |
| api/place.php | any Throwable | NOBODY: error_log + 500 | TICKET | public place lookup down |
| api/place.php | invalid input | NOBODY: 400 | NOBODY | expected |
| api/place.php | no place near coords | NOBODY: 404 | NOBODY | expected |
| api/places.php | limit / not found / CSRF | NOBODY: 422/404/403 | NOBODY | expected user error |
| api/places.php | save fails (Throwable) | NOBODY: error_log + 500 | TICKET | system fault |
| api/plans.php | Billing not ready | NOBODY: 503 | TICKET | system off |
| api/plans.php | Billing refusal | NOBODY: 400 | NOBODY | expected user error |
| api/plans.php | Billing::ready false (plans closed) | NOBODY: 503 `not_ready` | TICKET if it stays down | System fault once plans should be open |
| api/plans.php | Card declined or bad token | NOBODY: RuntimeException → 400 | NOBODY | Expected user error (person retries) |
| api/plans.php | Change, cancel, addon, remove with no plan | NOBODY: InvalidArgumentException → 400 | NOBODY | Expected user error |
| api/plans.php | Not owner or billing manager | NOBODY: 403 | NOBODY | Expected refusal |
| api/plans.php | Not signed in | NOBODY: `Response::error` 401 | NOBODY | Expected user state |
| api/plans.php | PDO error during change/start | NOBODY: error_log + 500 | ALARM | money path; customer may be charged |
| api/plans.php | PDOException in `Billing::current` or `plans_view` | NOBODY: caught, `error_log`, 500 | ALARM | Payer's plan state unreadable |
| api/plans.php | PDOException in `Billing::start` after gateway charge | NOBODY: caught, `error_log`, 500 | ALARM | Money may be taken with no record |
| api/plans.php | Payment gateway (QuickBooksPay) down on start/card/change | NOBODY: RuntimeException → 400 | ALARM | Payments down: a trip, stops checkout |
| api/plans.php | Promo code invalid or wrong type | NOBODY: InvalidArgumentException → 400 | NOBODY | Expected user error |
| api/plans.php | Promotions::check DB error in promoIn/code | NOBODY: caught PDOException, 500 | ALARM | Codes and quotes stop |
| api/plans.php | Request not POST or CSRF fails | NOBODY: `Response::requireMethod` / `requireCsrf` | NOBODY | Client error |
| api/plans.php | Self-trial already used / not personal | NOBODY: InvalidArgumentException → 400 | NOBODY | Expected user error |
| api/plans.php | Trial code used on paid plan / wrong account type | NOBODY: InvalidArgumentException → 400 | NOBODY | Expected user error |
| api/plans.php | Unknown action | NOBODY: InvalidArgumentException → 400 | NOBODY | Client error |
| api/plans.php | `Billing::canManage` DB error (before try) | NOBODY: uncaught, global handler only | ALARM | Blocks every plan action (money flow stops) |
| api/plans.php | `Plan::starts` / MarketBiz constants fault in plans_includes | NOBODY: uncaught | TICKET | Page can't show plan features |
| api/plans.php | `Promotions::redeem` fails after start | NOBODY: caught, `error_log` | ALARM | Promo use unrecorded, money effect |
| api/plans.php | `QuickBooksPay::tokenUrl()` config missing (TypeError/Error) | NOBODY: `Error` not caught, fatal | TICKET | Page can't render; system fault |
| api/qb-webhook.php | DB connect fails | NOBODY: error_log, 503 | ALARM | QuickBooks payments unrecorded |
| api/qb-webhook.php | bad signature | NOBODY: 401 | ALARM | forged or misconfigured verifier |
| api/qb-webhook.php | order check fails | NOBODY: error_log, 500 retried by QuickBooks | ALARM | paid order not issued |
| api/qb-webhook.php | refund/credit memo fails | NOBODY: error_log | ALARM | refund not recorded |
| api/qr.php | drawing fails (RuntimeException) | NOBODY: shown as text | NOBODY | expected input |
| api/qr.php | issued code lookup fails | NOBODY: error_log + 500 (fail()) | TICKET | system fault |
| api/qr.php | rate limit / not yours | NOBODY: 429/404/402 | NOBODY | expected |
| api/queue-pull.php | claims check fails | NOBODY: error_log | TICKET | silent |
| api/queue-pull.php | git look fails | NOBODY: error_log + 500 | TICKET | queue stale; not live harm |
| api/queue-pull.php | too soon | NOBODY: 429 | NOBODY | expected |
| api/queue-read.php | HEALTH_TOKEN off / bad | NOBODY: 503/401 | NOBODY | expected refusal |
| api/queue-read.php | export fails | NOBODY: error_log + 500 | TICKET | audit read down |
| api/release-bar.php | bar expired / bad sig | NOBODY: 401 | NOBODY | expected |
| api/release-bar.php | pull/upload fails (RuntimeException) | NOBODY: 422 | PULSE | a person must fix the build |
| api/release-bar.php | staging summary fails | NOBODY: error_log, stg null | TICKET | silent |
| api/releases-pull.php | before-and-after / pace / watch throws | NOBODY: error_log | TICKET | release watch silent |
| api/releases-pull.php | git look stops | NOBODY: error_log + 500 | TICKET | builds not taken; not live harm |
| api/report.php | Report build fails | NOBODY: error_log + 500 | TICKET | audit read down |
| api/search.php | InvalidArgument/presets | NOBODY: 422/empty | NOBODY | expected |
| api/search.php | SearchIndex refresh / cache fails | NOBODY: swallowed or uncaught | TICKET | silent degradation |
| api/search.php | any Throwable | NOBODY: error_log + 500 | ALARM | public search down = site harm |
| api/search_listings.php | Bad input (q/category/zip too long) | NOBODY: `fail(400)` | NOBODY | Expected user error |
| api/search_listings.php | Category/zip/city lookup PDO fault | NOBODY: outer catch, `fail(500)` | ALARM | Search can't centre; visitors blocked |
| api/search_listings.php | Concepts (meaning) lookup throws | NOBODY: `error_log('search_listings meaning: …')` | TICKET | Typed-word meaning lost; stays down until fixed |
| api/search_listings.php | DB error in main search (outer try) | NOBODY: `error_log('search_listings.php: …')` + `fail(500)` | ALARM | Public directory search is down; visitor harm, trip |
| api/search_listings.php | Facets query fails | NOBODY: facets `catch` → `error_log`, `$facets = null` | TICKET | Degraded filters; system fault that stays down |
| api/search_listings.php | Map-pins query fails | NOBODY: outer catch, `fail(500)` | ALARM | Map view down for visitors |
| api/search_listings.php | Name-check query fails (asName) | NOBODY: silent catch | NOBODY | Falls back to guessing; harmless |
| api/search_listings.php | Sibling-category query fails | NOBODY: silent `catch (Throwable) {}` | TICKET | Shared-name kinds silently dropped |
| api/search_listings.php | SourceIndex (read places) throws | NOBODY: `error_log('search_listings.php read: …')`, `$read = []` | TICKET | Missing "places read" section; system fault |
| api/search_listings.php | Spell offers (UniversalSearch) fails | NOBODY: `catch` → `$offers = []` | NOBODY | Optional extra; no user step |
| api/search_listings.php | Unreadable hours | NOBODY: `Hours::parse`, treated as not open | NOBODY | By design |
| api/search_listings.php | category_terms table missing | NOBODY: silent catch, `$termCats = []` | TICKET | Missing migration stays down |
| api/search_listings.php | listing_confidence check fails | NOBODY: silent catch | NOBODY | Expected before migration |
| api/send-crawler.php | Database::connection fails (line `$pdo = …`) | NOBODY: uncaught | TICKET | Founder tool down |
| api/send-crawler.php | No town resolvable | NOBODY: `Response::error(…, 422, 'no_town')` | NOBODY | Expected user error |
| api/send-crawler.php | Not Founder / CSRF fail | NOBODY: `Response::error(…, 403)` / `requireCsrf` | NOBODY | Expected refusal |
| api/send-crawler.php | SourceIndex::sendCrawler throws | NOBODY: uncaught in file | TICKET | Founder's request silently fails |
| api/send-crawler.php | ZIP/lat-lon place lookup fails | NOBODY: `catch` → `error_log('send-crawler place: …')` | TICKET | Falls to "no town"; system fault |
| api/ses-events.php | DB insert or SesMail::event throws | NOBODY: `error_log('ses-events: …')`, 500 (SNS retries) | TICKET | Bounces not recorded; mail keeps going to bad addresses |
| api/ses-events.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Bounce handling down |
| api/ses-events.php | Non-POST or not an SNS message | NOBODY: `http_response_code(405/400)` | NOBODY | Expected |
| api/ses-events.php | Signing cert fetch fails (curl false) | NOBODY: `tv_sns_valid` returns false → 403 | TICKET | All bounces rejected until fixed |
| api/ses-events.php | Subscription confirm curl fails | NOBODY: `curl_exec` unchecked; echoes "confirmed" | TICKET | Subscription never confirmed |
| api/ses-events.php | Topic config empty (SesMail::state) | NOBODY: every message 403 "Unknown topic" | TICKET | Bounces all lost; stays down |
| api/ses-events.php | Unknown topic or bad signature | NOBODY: `403` echo | NOBODY | Expected for forged calls |
| api/ses-inbound.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Inbound handling down |
| api/ses-inbound.php | Non-POST or not SNS | NOBODY: 405/400 | NOBODY | Expected |
| api/ses-inbound.php | Notification not a received mail | NOBODY: echo 'not received mail' | NOBODY | Expected |
| api/ses-inbound.php | SesInbound::received throws | NOBODY: `error_log('ses-inbound: …')`, 500 | TICKET | Inbound mail to Pulse lost |
| api/ses-inbound.php | Subscription confirm curl fails | NOBODY: `curl_exec` unchecked | TICKET | Inbound mail never starts |
| api/ses-inbound.php | Unknown topic or bad signature | NOBODY: 403 echo | NOBODY | Expected for forged calls |
| api/short.php | Not POST | NOBODY: `Response::requireMethod` | NOBODY | Expected |
| api/short.php | Page not shareable | NOBODY: `Response::error(…, 400)` | NOBODY | Expected user error |
| api/short.php | Rate limit hit (120/hour) | NOBODY: `Response::error(…, 429)` | NOBODY | Expected |
| api/short.php | ShortCodes::forPage throws or DB fault | NOBODY: uncaught | TICKET | Share buttons broken; not live harm |
| api/spell.php | Database::connection fails | NOBODY: `catch (Throwable) {}`, `$pdo = null` | TICKET | Spelling degraded silently; stays down |
| api/spell.php | Not signed in | NOBODY: `Response::error(…, 401)` | NOBODY | Expected |
| api/spell.php | Spelling::check or ItemKinds::fit throws | NOBODY: uncaught | TICKET | Form help breaks |
| api/staging-updates.php | DbUpdates::autoRun throws or times out (240s) | NOBODY: uncaught / killed | TICKET | Staging updates stuck |
| api/staging-updates.php | Not staging / bad token | NOBODY: 404 / `Response::error(…, 401)` | NOBODY | Expected |
| api/staging-updates.php | One migration fails | NOBODY: returned in JSON `failed` only | PULSE | A person must act on it |
| api/stg-bar.php | Bar cookie missing or expired | NOBODY: `Response::error(…, 401, 'bar_expired')` | NOBODY | Expected; user re-opens |
| api/stg-bar.php | Live site returns non-JSON or bot-check loop | NOBODY: 502 after 2 tries | TICKET | Stays down; system fault |
| api/stg-bar.php | Live site unreachable (curl code 0) | NOBODY: `Response::error(…, 502)` | TICKET | Staff bar dead until fixed |
| api/stg-bar.php | Non-bar POST (no header) | NOBODY: `Response::error(…, 403)` | NOBODY | Expected |
| api/stg-bar.php | Not staging | NOBODY: 404 | NOBODY | Expected |
| api/stg-bar.php | RELEASE_BAR_KEY missing (verify fails) | NOBODY: reported as bar_expired | TICKET | Misconfig reads as expiry |
| api/stg-csp.php | Malformed report body | NOBODY: `$r = []`, no record | NOBODY | Harmless |
| api/stg-csp.php | Not staging or not POST | NOBODY: 404 | NOBODY | Expected |
| api/stg-csp.php | Not viewing-authenticated | NOBODY: 401 | NOBODY | Expected |
| api/stg-csp.php | StagingGate::record throws | NOBODY: uncaught | TICKET | Held ledger misses CSP reports |
| api/stg-probe.php | .env unreadable | NOBODY: `@file` → `[]`, shown as "missing" | NOBODY | Diagnostic only |
| api/stg-probe.php | Not staging / bad token | NOBODY: 404 / 401 | NOBODY | Expected |
| api/stock.php | Adopt: invalid input (InvalidArgumentException) | NOBODY: `Response::error(…, 422)` | NOBODY | Expected user error |
| api/stock.php | Adopt: source fetch fails (RuntimeException) | NOBODY: `Response::error(…, 422)` | TICKET | Source down; system fault |
| api/stock.php | Authentic slot refused | NOBODY: `Response::error(…, 403)` | NOBODY | Expected |
| api/stock.php | CSRF fail (POST) | NOBODY: `requireCsrf` | NOBODY | Expected |
| api/stock.php | Gallery/RecordFiles/DB throws (mine, record, docs_album) | NOBODY: uncaught | TICKET | Member's picker breaks |
| api/stock.php | Library not ready | NOBODY: empty items + note | TICKET | Migration missing stays down |
| api/stock.php | Not signed in | NOBODY: `Response::error(…, 401)` | NOBODY | Expected |
| api/stock.php | Record refused (RecordFiles::canOrders) | NOBODY: `Response::error(…, 403)` | NOBODY | Expected |
| api/stock.php | discover() sources down | NOBODY: no route; notes only | TICKET | Found-photo section dead |
| api/suggest.php | DB fault or PlaceScope throws | NOBODY: `error_log('suggest.php: …')`, 500 | ALARM | Search box type-ahead dead for visitors |
| api/suggest.php | Hubs/geo_hubs query fails | NOBODY: `error_log('suggest.php regions: …')` | TICKET | Region suggestions missing |
| api/suggest.php | Query too long or ZIP too long | NOBODY: 400 | NOBODY | Expected |
| api/suggest.php | Short query (<2 chars) | NOBODY: `respond([])` | NOBODY | Expected |
| api/suggest.php | didYouMean fails | NOBODY: `$dym = null` | NOBODY | Optional |
| api/suggest.php | hubs.status column missing | NOBODY: nested fallback query | NOBODY | Fallback works |
| api/suggestion.php | DB fault in Suggestions::create | NOBODY: not caught (only InvalidArgumentException) | TICKET | Visitor's suggestion lost |
| api/suggestion.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Visitor suggestions down |
| api/suggestion.php | Honeypot filled | NOBODY: returns id 0 | NOBODY | By design |
| api/suggestion.php | Invalid input (InvalidArgumentException) | NOBODY: `Response::error(…, 422)` | NOBODY | Expected user error |
| api/suggestion.php | Suggestions not ready | NOBODY: `Response::error(…, 503)` | NOBODY | Expected until switched on |
| api/tag-card.php | Card not found | NOBODY: 404 | NOBODY | Expected |
| api/tag-card.php | ContentTags::card or DB fault | NOBODY: `error_log('tag-card: …')`, 503 | TICKET | Preview cards broken; not money |
| api/tag-card.php | Unknown or malformed ref | NOBODY: `Response::error(…, 404)` | NOBODY | Expected |
| api/tags.php | Database::connection fails (before any try) | NOBODY: uncaught | TICKET | Picker down |
| api/tags.php | Links::resolve InvalidArgumentException | NOBODY: caught, redirect `/` | NOBODY | Expected |
| api/tags.php | Tags::suggest throws | NOBODY: uncaught | TICKET | @ picker breaks |
| api/tags.php | Unknown go target | NOBODY: redirect to `/` | NOBODY | Expected |
| api/trips.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Trips down |
| api/trips.php | Guest calls a saving action | NOBODY: `Response::error(…, 401, 'account')` | NOBODY | Expected |
| api/trips.php | Guide held by automated check | NOBODY: status 'held' returned only | PULSE | Person must review the held guide |
| api/trips.php | Other Throwable | NOBODY: `error_log`, rollback, 500 | TICKET | Stays down; system fault |
| api/trips.php | PDOException on save | NOBODY: `error_log('api/trips: …')`, rollback, 422 | TICKET | Member's trip edit lost |
| api/trips.php | Trip refused (not addable, RuntimeException) | NOBODY: `Response::error(…, 422)` | NOBODY | Expected |
| api/trips.php | Trips not ready | NOBODY: `Response::error(…, 503)` | NOBODY | Expected until release |
| api/trips.php | Unknown action or bad stop | NOBODY: 400 | NOBODY | Expected user error |
| api/twilio-webhook.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Claim texts stop |
| api/twilio-webhook.php | Not POST, or staging | NOBODY: 405 / 503 | NOBODY | Expected |
| api/twilio-webhook.php | Signature mismatch (e.g. wrong APP_URL) | NOBODY: 403 "Bad signature" | TICKET | Every real text would fail; config fault |
| api/twilio-webhook.php | TwilioVerify::inbound throws | NOBODY: `error_log`, reply text to sender | TICKET | Claim codes stuck; system fault |
| api/twilio-webhook.php | Verify not switched on | NOBODY: 503 | NOBODY | Expected until keys set |
| api/upgrade.php | Offer throws | NOBODY: `error_log('api/upgrade.php: …')`, 500 | TICKET | Upgrade sheet dead |
| api/upgrade.php | Unknown feature | NOBODY: `Response::error(…, 422)` | NOBODY | Expected |
| api/upload-act.php | CSRF fail | NOBODY: `requireCsrf` | NOBODY | Expected |
| api/upload-act.php | Invalid act (InvalidArgumentException) | NOBODY: `Response::error(…, 422)` | NOBODY | Expected |
| api/upload-act.php | Not signed in or not staff | NOBODY: 401 / 403 | NOBODY | Expected |
| api/upload-act.php | Workflow or DB throws | NOBODY: uncaught | TICKET | Staff can't answer upload thread |
| api/upload.php | Not POST, not signed in, or CSRF fail | NOBODY: 405 / 401 / 403 | NOBODY | Expected |
| api/upload.php | PDOException saving | NOBODY: `error_log`, generic 409 | ALARM | Member's upload lost; stops flow |
| api/upload.php | PHP fatal, OOM or timeout | NOBODY: shutdown handler `error_log` + JSON 500 | TICKET | Uploads breaking repeatedly |
| api/upload.php | Piece upload hits PHP limits | NOBODY: client gets no answer | TICKET | Large uploads silently fail |
| api/upload.php | Refused (size, type, upgrade) | NOBODY: `Response::error(…, 422)` | NOBODY | Expected user error |
| api/upload.php | Storage (S3/pieces) down (RuntimeException) | NOBODY: `error_log`, `Response::error(…, 409)` | ALARM | Members' uploads stop; trip |
| api/vault-ext.php | Any other Throwable | NOBODY: `error_log('vault-ext …')`, 500 | TICKET | Extension broken; system fault |
| api/vault-ext.php | Bad or revoked token | NOBODY: `InvalidArgumentException` → 401 | NOBODY | Expected |
| api/vault-ext.php | Database::connection fails (before try) | NOBODY: uncaught | TICKET | Extension down |
| api/vault-ext.php | Not POST or bad JSON | NOBODY: 405 / `jsonBody` error | NOBODY | Expected |
| api/vault-ext.php | Reveal email/log step fails | NOBODY: falls into Throwable → 500 | TICKET | Password reveal unlogged |
| api/vault-ext.php | Reveal refused (wrong site) | NOBODY: 401 via InvalidArgumentException | NOBODY | Expected |
| api/vault-ext.php | Wrong Origin | NOBODY: `Response::error(…, 403)` | NOBODY | Expected |
| api/vault-lock.php | Stale link | NOBODY: message shown | NOBODY | Expected |
| api/vault-lock.php | lockByLink DB fault | NOBODY: uncaught; vault stays unlocked | ALARM | Security lock failed; member's risk |
| api/vcard.php | Listing unavailable | NOBODY: 404 text | NOBODY | Expected |
| api/vcard.php | Save-count fails | NOBODY: `error_log('vcard count: …')` | NOBODY | Counts only |
| api/vcard.php | VCard::listingCard throws | NOBODY: uncaught | TICKET | Contact card download broken |
| api/video/_auth.php | Missing or wrong token | NOBODY: `Response::error(...401)` | NOBODY | expected refusal |
| api/video/_auth.php | Required file missing (bootstrap, VideoJobs, Store, ControlLedger) | NOBODY: fatal error, no handler in this file | TICKET | deploy fault that stays down |
| api/video/_auth.php | VIDEO_WORKER_TOKEN unset | NOBODY: `error_log` then `Response::error(...503)` | TICKET | system config fault that stays down until fixed |
| api/video/_auth.php | `ControlLedger::begin()` throws | NOBODY: uncaught, no handler in this file | TICKET | board's own fault, can't self-alarm; needs a person |
| api/video/_auth.php | `Database::connection()` throws | NOBODY: uncaught exception, no handler in this file | ALARM | DB down hits the site's databases duty (trip) |
| api/video/_auth.php | `VideoJobs::ready()` false (tables missing) | NOBODY: `Response::error(...503)` | TICKET | system fault that stays down until the migration runs |
| api/video/jobs.php | Non-GET method | NOBODY: `Response::requireMethod('GET')` | NOBODY | expected user error |
| api/video/jobs.php | `Store::on()` false or `VideoJobs::paused()` true | NOBODY: returns `paused: true`, no log | NOBODY | intentional pause, not a fault |
| api/video/jobs.php | `VideoJobs::lease()` throws | NOBODY: uncaught, no handler in this file | TICKET | jobs not leasing and staying down; DB root cause is in _auth.php row |
| api/video/jobs.php | `limit` non-numeric | NOBODY: `(int)` cast, silent | NOBODY | bad input, harmless default |
| api/video/results.php | Bad values (e.g. non-numeric `w`) raise InvalidArgumentException | NOBODY: returns 404 `not_found` (wrong code) | NOBODY | expected user error; code 404 should be 400 |
| api/video/results.php | Body not JSON or not array | NOBODY: `Response::error(...400)` | NOBODY | expected user error |
| api/video/results.php | Non-POST method | NOBODY: `Response::requireMethod('POST')` | NOBODY | expected user error |
| api/video/results.php | `InvalidArgumentException` (unknown video id) | NOBODY: `Response::error(...404)` | NOBODY | expected user error |
| api/video/results.php | `Response::jsonBody()` or `VideoJobs::result()` throws other Throwable | NOBODY: `error_log` then 500 in catch (line `error_log('api/video/results.php: ...')`) | TICKET | worker's result lost and not retried by the system; repeats mean a fault |
| api/wire-card.php | DB fault (uncaught) | NOBODY: uncaught | ALARM | Wire payments blocked; money |
| api/wire-card.php | Products not ready, bad token, or not pending | NOBODY: 404 | NOBODY | Expected |
| api/wire-card.php | wireCard returns null (GD/PNG failure) | NOBODY: 404 "Not here." | ALARM | Client can't see wire details; money |
| business/api.php | Audit::log fails on white_glove change | NOBODY (outer Throwable) | TICKET | audit trail broken, stays down |
| business/api.php | Bad JSON body or CSRF failure | NOBODY (Response::jsonBody / requireCsrf) | NOBODY | expected user error |
| business/api.php | BusinessData::open($id) fails (outer catch Throwable) | NOBODY (error_log, 500) | ALARM (trip) | business's data unreachable, stops all tools |
| business/api.php | No role on business (wall) | NOBODY (log SECURITY, 403) | NOBODY | security refusal, logged |
| business/api.php | Not signed in | NOBODY (401 reply) | NOBODY | expected auth refusal |
| business/api.php | Path not a business tool | NOBODY (404 reply) | NOBODY | expected user error |
| business/api.php | Role lacks quotes edit (quote_defaults) | NOBODY (403 reply) | NOBODY | expected refusal |
| business/api.php | Team/Clients RuntimeException or InvalidArgument | NOBODY (returned to caller) | NOBODY | expected user error |
| business/api.php | Tool file or tool key missing | NOBODY (404 reply) | TICKET | code fault, stays down |
| business/api.php | Tool throws other Throwable (outer catch) | NOBODY (error_log, 500) | TICKET | system fault that stays down |
| business/api.php | Wall refused (BusinessData::refused) | NOBODY (log SECURITY, 403) | NOBODY | security refusal, logged |
| business/api.php | checkout/marketplace/storefront/trust/policies: non-listed throwable (no outer catch in branch) | NOBODY (uncaught fatal) | ALARM (trip) | money and sales flow stops |
| business/files.php | BizFiles::get or send fails (S3 down) | NOBODY (uncaught fatal) | TICKET | outside service down, stays down |
| business/files.php | BusinessData::open($id) fails (uncaught) | NOBODY (uncaught fatal) | ALARM (trip) | customer files unreachable, stops the flow |
| business/files.php | GET for missing file | NOBODY (404 exit) | NOBODY | expected user error |
| business/files.php | No role on business | NOBODY (log SECURITY, 403) | NOBODY | security refusal, logged |
| business/files.php | Not signed in | NOBODY (401 exit) | NOBODY | expected auth refusal |
| business/files.php | Quotes view/edit refused | NOBODY (403 exit or JSON error) | NOBODY | expected refusal |
| business/files.php | Upload attempted here (POST multipart) | NOBODY (410 reply) | NOBODY | expected; uploads go through api/upload.php |
| business/files.php | remove: Audit::log fails after removal | NOBODY (not caught by InvalidArgument catch) | TICKET | audit broken, stays down |
| business/files.php | remove: file not found or bad id | NOBODY (Response::error) | NOBODY | expected user error |
| business/index.php | none found | NOBODY | NOBODY | no failure path in this file |
| business/pay-connect.php | Database::connection() or tv_biz_context fails | NOBODY (uncaught) | ALARM (trip) | payments connection down |
| business/pay-connect.php | MarketCheckout::connect or upsert DB error | NOBODY (catch Throwable, flash) | TICKET | system fault that stays down |
| business/pay-connect.php | MarketPay::available false (provider not set up) | NOBODY (flash) | TICKET | config fault, stays down |
| business/pay-connect.php | MarketPay::finishConnect fails (token exchange) | NOBODY (catch Throwable, error_log, flash) | TICKET | outside provider down, stays down |
| business/pay-connect.php | Not signed in | NOBODY (redirect to login) | NOBODY | expected auth refusal |
| business/pay-connect.php | Plan does not allow card checkout / no billing role | NOBODY (flash) | NOBODY | expected refusal |
| business/pay-connect.php | Provider returned error to user | NOBODY (flash) | NOBODY | expected user choice |
| business/pay-connect.php | State mismatch on callback | NOBODY (log SECURITY, flash) | NOBODY | security refusal, logged |
| business/router.php | BusinessData::open fails | NOBODY (log, shows "can't be reached") | ALARM (trip) | business data unreachable, stops tools |
| business/router.php | Customers, BizFiles, ListingActions, PlatformCounts, SupportAccess, MemberPosts errors (swallowed or uncaught) | NOBODY (catch + error_log, or uncaught) | TICKET | counts or sections silently missing, stays down |
| business/router.php | Fatal mid-page (shutdown handler) | NOBODY (log + echo notice; no Database/ControlLedger reach) | TICKET | page stops part way, stays down |
| business/router.php | Module refused by plan or role | NOBODY (shown on page) | NOBODY | expected refusal |
| business/router.php | No role on business (403 page) | NOBODY (log SECURITY) | NOBODY | security refusal, logged |
| business/router.php | Not signed in | NOBODY (redirect) | NOBODY | expected auth refusal |
| business/router.php | Quote dispute packet not this business's | NOBODY (403/404 text) | NOBODY | expected refusal |
| business/router.php | Quote terms save or load error (catch) | NOBODY (error_log only) | TICKET | terms missing, stays down |
| business/router.php | Roles::setCurrent fails | NOBODY (swallowed) | TICKET | account menu marker wrong, stays down |
| business/router.php | Team::listingsOf throws | NOBODY (swallowed by catch {}) | TICKET | list silently empty |
| business/router.php | tv_biz_context DB error | NOBODY (uncaught) | ALARM (trip) | business portal can't open |
| claim.php | Claim held or taken by another | NOBODY (on-hold or taken card) | NOBODY | expected state, not an error |
| claim.php | Claims::holding/mine/missing or PlaceScope::notABusiness DB error | NOBODY (uncaught) | TICKET | system fault, stays down |
| claim.php | Claims::ready false (not switched on) | NOBODY (message shown) | NOBODY | expected state |
| claim.php | ClientOrders::byToken or IntakeStager::leafCategories error | NOBODY (uncaught) | TICKET | system fault, stays down |
| claim.php | Database::connection() fails | NOBODY (uncaught) | ALARM (trip) | claiming and add flow stops |
| claim.php | Document upload fails | NOBODY (handled by claim.js calls, not this file) | NOBODY | expected user error; API route is outside this file |
| claim.php | Listing not found | NOBODY (message shown) | NOBODY | expected user error |
| claim.php | Missing email, phone or age | NOBODY (prompts shown) | NOBODY | expected user error |
| claim.php | Not signed in | NOBODY (sign-in card) | NOBODY | expected auth refusal |
| community/group.php | Admin check DB error | NOBODY (swallowed by catch) | TICKET | admin tools silently hidden |
| community/group.php | Client fetch fails (charter, posts, join) | NOBODY ("Not available yet." or TvAsk message) | TICKET | API down, stays down |
| community/group.php | Community::group throws | NOBODY (error_log, shows not found) | TICKET | system fault, stays down |
| community/group.php | Community::ready false | NOBODY (shows Group not found) | TICKET | feature down, stays down |
| community/group.php | Group hidden or missing | NOBODY (404 page) | NOBODY | expected user state |
| community/group.php | GroupGrowth::tags, parent lookup, welcomePost DB error | NOBODY (uncaught) | TICKET | page section fails, stays down |
| community/group.php | Join, post, report or help refused by the API | NOBODY (TvAsk message) | NOBODY | expected user error |
| community/group.php | Place lookup error | NOBODY (swallowed by catch) | TICKET | place link missing, stays down |
| community/group.php | tv_explore_hero or tv_engage_bar error | NOBODY (uncaught) | TICKET | page part fails, stays down |
| community/index.php | Charter template fetch fails (silent return) | NOBODY (silent) | TICKET | form silently not filled |
| community/index.php | Community index page or API fails (client) | NOBODY ("Not available yet.") | TICKET | feature down, stays down |
| community/index.php | Create group refused by API | NOBODY (TvAsk message) | NOBODY | expected user error |
| community/index.php | Email not confirmed | NOBODY (notice shown) | NOBODY | expected user state |
| community/index.php | Network failure on create | NOBODY ("Couldn't reach the site") | NOBODY | user can retry; no harm |
| community/index.php | Not signed in | NOBODY (sign-in link) | NOBODY | expected auth refusal |
| community/index.php | tv_page_start render error | NOBODY (uncaught) | TICKET | system fault, stays down |
| dashboard.php | none found | NOBODY | NOBODY | no failure path beyond redirect |
| data-deletion.php | Bad or odd ?closed= or ?done= query | NOBODY (escaped, shown) | NOBODY | expected user input, no harm |
| data-deletion.php | tv_page_start render error | NOBODY (uncaught) | TICKET | system fault, stays down |
| directory/classic.php | Categories query fails (DB error) | NOBODY (catch Throwable, error_log, line 27) | TICKET | Page still works with "All Categories"; system fault that stays down |
| directory/classic.php | Geolocation denied or unavailable | NOBODY (message shown) | NOBODY | Expected user choice |
| directory/classic.php | Leaflet or markercluster CDN fails to load | NOBODY (loadAsset rejects, shown as map-note text) | TICKET | Outside service down; map only, search still works |
| directory/classic.php | Missing/invalid auth or CSRF (not in file) | none found | NOBODY | No auth path in this file |
| directory/classic.php | OSM tile server down | NOBODY (no handler, browser shows blank tiles) | TICKET | Outside service down; map cosmetic |
| directory/classic.php | Search returns success:false | NOBODY (thrown, shown to visitor) | ALARM (trip) | Same flow as above |
| directory/classic.php | Uncaught JS error in page script | NOBODY (browser console only) | TICKET | Not seen by server; a page fault that stays down |
| directory/classic.php | fetchPins fails | NOBODY (setMapNote message) | TICKET | Map pins only; list still works |
| directory/classic.php | filemtime fails on cache-bust | NOBODY (@ suppression, returns 0) | NOBODY | Harmless; cache busting only |
| directory/classic.php | nearby_hubs.php fails | NOBODY ("Unable to load places right now") | TICKET | Radius town list lost; system fault |
| directory/classic.php | place.php narrow fails | NOBODY (getNarrowView catch sets view null, line ~ renderPlacesStrip) | TICKET | Secondary chips lost; system fault |
| directory/classic.php | place.php states fails | NOBODY (visible "States are unavailable") | TICKET | Landing state picker lost; system fault, ZIP still works |
| directory/classic.php | place.php towns fails | NOBODY (catch, view null) | TICKET | Town list lost; system fault |
| directory/classic.php | place.php?zip lookup fails or ZIP not found | NOBODY ("Lookup failed" / "could not find that ZIP") | NOBODY (lookup failure: TICKET) | Expected bad ZIP is NOBODY; a lookup outage is a system fault: TICKET |
| directory/classic.php | search_listings.php fetch fails or returns non-JSON | NOBODY (visible "We couldn't load results", console.error) | ALARM (trip) | Visitor's core search stops; live harm |
| directory/classic.php | suggest.php fails | NOBODY (catch closes list, "fail quietly") | TICKET | Optional feature down; should surface when it stays down |
| directory/index.php | Auth::currentUser or IntakeStager throws | NOBODY (catch Throwable, sendCrawler=false, line ~17) | TICKET | Admin tool hidden silently; system fault that stays down |
| directory/index.php | Bootstrap or app-shell fails before output | NOBODY (uncaught in this file; Database shutdown only if reached) | ALARM (trip) | Whole page down; live harm |
| directory/index.php | Crawler sent without a town chosen | NOBODY (TvAsk validation) | NOBODY | Expected user error |
| directory/index.php | Facets or listing JSON parse error | NOBODY (caught, message shown) | ALARM (trip) | Same flow as search |
| directory/index.php | Geolocation denied or unavailable | NOBODY (message) | NOBODY | Expected user choice |
| directory/index.php | Leaflet CDN fails | NOBODY (pins catch, map-note text) | TICKET | Outside service; map only |
| directory/index.php | Suggestions or links lookup fail in list render | NOBODY (renders without it) | TICKET | Silent degradation that stays down |
| directory/index.php | links.php or people.php fail (favorites) | NOBODY (j() swallows, returns {}) | NOBODY | Favorites fall back to none; low harm, signed-in state unknown |
| directory/index.php | nearby_hubs or place lookups fail | NOBODY (message in container or ignored) | TICKET | Secondary features; system fault that stays down |
| directory/index.php | random_bytes fails for csrf token | NOBODY (uncaught; no handler in file) | ALARM (trip) | Page fatal for everyone; live harm |
| directory/index.php | search_listings.php fetch fails or success:false | NOBODY (inline error text in list) | ALARM (trip) | Core search stops; live harm |
| directory/index.php | send-crawler.php fails (admin) | NOBODY (TvAsk.say shows message) | NOBODY | Admin error returned to caller; expected |
| discovery/index.php | "Load more" landmarks fetch fails | NOBODY (TvAsk.say to visitor) | NOBODY | visitor retries |
| discovery/index.php | /api/place.php fails (client) | NOBODY (`.catch(function(){})`) | TICKET | place adoption silently fails |
| discovery/index.php | ?view, ?near, ?state, ?town invalid | NOBODY (ignored, defaults) | NOBODY | expected user input |
| discovery/index.php | DB connect fails | NOBODY (outer catch, `error_log('discovery: ')`) | ALARM | visitor page loses all data |
| discovery/index.php | Journeys::hero/feed/topContributors throws (overview) | NOBODY (uncaught, PHP fatal) | ALARM | overview page 500s |
| discovery/index.php | Map open: TvMap missing | NOBODY (polls `setTimeout(open,200)` forever) | TICKET | map never opens |
| discovery/index.php | PlaceScope/UniversalSearch throws | NOBODY (outer catch) | ALARM | place lost for visitor |
| discovery/index.php | StockLibrary::forSlot throws | NOBODY (`error_log('dv card photos (stock)')`) | TICKET | stock photos missing |
| discovery/index.php | Trip planner save: API fails | NOBODY (TvAsk.say) | TICKET | save fails for member |
| discovery/index.php | Trip planner save: not signed in | NOBODY (TvJoin) | NOBODY | expected |
| discovery/index.php | dv_card_photos query fails | NOBODY (`error_log('dv card photos …')`) | TICKET | photos missing |
| discovery/index.php | dv_guides throws | NOBODY (catch, `error_log('discovery guides')`) | TICKET | guides silently missing |
| discovery/index.php | dv_hero_photos / dv_park_states throws | NOBODY (catch returns []) | TICKET | hero or state list empty |
| discovery/index.php | dv_outdoors / dv_points throws | NOBODY (catch returns []) | TICKET | outdoors silently empty |
| discovery/index.php | dv_parks / dv_landmark_cards throws | NOBODY (catch, error_log or silent) | TICKET | parks silently empty |
| discovery/index.php | hubs `status` column missing | NOBODY (inner catch fallback query) | TICKET | schema drift hidden |
| discovery/index.php | hubs query fails, fallback also fails | NOBODY (outer catch) | ALARM | page renders empty |
| discovery/index.php | no place, no zip/geo permission | NOBODY (shows place picker) | NOBODY | expected |
| email-revert.php | auth-nav include fails | NOBODY (uncaught, PHP fatal) | ALARM | page 500s |
| email-revert.php | no token in URL | NOBODY (client message "No revert token") | NOBODY | expected |
| email-revert.php | revert endpoint down or network error | NOBODY (catch, "Something went wrong") | ALARM | member's account-security recovery blocked |
| email-revert.php | wrong confirm email / bad or expired token | NOBODY (API error shown) | NOBODY | expected user error |
| email/stop.php | Database::connection() throws | NOBODY (uncaught) | ALARM | unsubscribe flow broken |
| email/stop.php | Notify::fromStop throws | NOBODY (uncaught) | ALARM | unsubscribe flow broken |
| email/stop.php | Notify::stop write fails on POST | NOBODY (uncaught) | ALARM | person's opt-out not saved |
| email/stop.php | always-sent message (can = false) | NOBODY (shows info) | NOBODY | by design |
| email/stop.php | invalid or missing token | NOBODY (shows "isn't valid") | NOBODY | expected user error |
| email/unsubscribe.php | SesMail::fromToken / unsubscribe throws | NOBODY (uncaught) | ALARM | opt-out not saved |
| email/unsubscribe.php | SesMail::ready false | NOBODY (shows "isn't valid") | ALARM | opt-out silently broken |
| email/unsubscribe.php | invalid token | NOBODY (shows "isn't valid") | NOBODY | expected user error |
| email/unsubscribe.php | one-click POST without List-Unsubscribe field | NOBODY (falls to HTML page) | NOBODY | mail app ignores HTML |
| experiences/index.php | none found | NOBODY | NOBODY | no failure path in this file |
| experiences/view.php | Experiences::ready/get throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Experiences::staffCan throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | GuideLinks::linkify or engage bar throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Journeys::get/author/media throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | Journeys::media has no image | NOBODY (shows no image) | NOBODY | expected |
| experiences/view.php | Links::resolve fails | NOBODY (catch, placeUrl '') | TICKET | place link silently lost |
| experiences/view.php | RecBulk::get throws | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | business listing query fails | NOBODY (uncaught) | ALARM | page 500s |
| experiences/view.php | unknown id, unpublished, not owner | NOBODY (404 page) | NOBODY | expected |
| faq.php | Switches::on throws | NOBODY (catch, switch off) | TICKET | switch fault hidden |
| faq.php | TV_SEARCH_LOCK constant missing | NOBODY (uncaught) | ALARM | page 500s |
| faq.php | faq_load parses malformed input | NOBODY (empty topics) | TICKET | content gone silently |
| faq.php | search matches nothing | NOBODY (shows "No questions match") | NOBODY | expected |
| faq.php | tv_faq_markdown empty or file unreadable | NOBODY (`@file_get_contents` suppresses) | TICKET | content gone silently |
| forgot-password.php | /api/auth/session.php fails | NOBODY (catch, "Something went wrong") | ALARM | member cannot reset password |
| forgot-password.php | API error with no message | NOBODY (shows "sent" text) | TICKET | error reads as success |
| forgot-password.php | Captcha::widget throws | NOBODY (uncaught, before form) | ALARM | form gone |
| forgot-password.php | captcha fails | NOBODY (shows captcha message) | NOBODY | expected user error |
| forgot-password.php | request-reset.php network or 5xx | NOBODY (catch) | ALARM | member cannot reset password |
| gallery/album.php | $_SESSION csrf missing | NOBODY (empty token, later 403) | TICKET | owner's actions break |
| gallery/album.php | Gallery::album / canView throws | NOBODY (uncaught) | ALARM | album page 500s |
| gallery/album.php | Gallery::cover returns none | NOBODY (no hero) | NOBODY | expected |
| gallery/album.php | GalleryModes::decorate, mark, albumItems throws | NOBODY (uncaught) | ALARM | album page 500s |
| gallery/album.php | MemberProfile::get throws | NOBODY (uncaught) | ALARM | page 500s |
| gallery/album.php | Store::on() false (S3 not set) | NOBODY (local file path) | TICKET | storage misconfigured |
| gallery/album.php | album not visible or not found | NOBODY (404 text) | NOBODY | expected |
| gallery/album.php | watermarkText throws (owner view) | NOBODY (uncaught) | ALARM | owner page 500s |
| gallery/api.php | Gallery::ensure throws (before try) | NOBODY (uncaught, shutdown JSON, logged) | ALARM | every gallery action breaks |
| gallery/api.php | InvalidArgumentException | NOBODY (422 JSON) | NOBODY | expected user input |
| gallery/api.php | Response::requireCsrf fails | NOBODY (403 JSON) | NOBODY | stale page, expected |
| gallery/api.php | RuntimeException (409) from DB or storage | NOBODY (`error_log('gallery: ')`) | TICKET | system fault hidden as user error |
| gallery/api.php | business gallery forbidden | NOBODY (403 JSON) | NOBODY | expected |
| gallery/api.php | memory or time limit hit | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/api.php | not signed in | NOBODY (401 JSON) | NOBODY | expected |
| gallery/api.php | unexpected Throwable (PDOException) | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/api.php | unknown action | NOBODY (422 JSON) | NOBODY | expected |
| gallery/drop.php | Database::connection or guestAlbum throws | NOBODY (uncaught) | ALARM | guest photos down for visitors |
| gallery/drop.php | GUEST_HASH_KEY env missing | NOBODY (default secret used) | TICKET | weak guest key |
| gallery/drop.php | MemberProfile::get throws | NOBODY (catch, owner blank) | TICKET | owner name missing |
| gallery/drop.php | POST shutdown (memory, time) | NOBODY (shutdown JSON, error_log) | TICKET | repeated server stop |
| gallery/drop.php | guest key invalid or album off | NOBODY (404 page) | NOBODY | expected |
| gallery/drop.php | over 60 a day / file rejected | NOBODY (uploader message) | NOBODY | expected user error |
| gallery/index.php | Gallery::items, mark, albums, sharedWith throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | Gallery::sync or syncBusiness throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | GalleryCatalogs::of or documents throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | GalleryUses::forItems throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | RecordFiles::clientArt throws | NOBODY (uncaught) | ALARM | gallery page 500s |
| gallery/index.php | business gallery forbidden | NOBODY (403 text) | NOBODY | expected |
| gallery/index.php | docs_album API fails (client) | NOBODY (TvAsk.say) | TICKET | document upload broken |
| gallery/index.php | not signed in | NOBODY (redirect to login) | NOBODY | expected |
| gallery/index.php | pick album not contributable, bad tab or cat | NOBODY (ignored) | NOBODY | expected |
| gallery/index.php | tv_stock_gallery_tab throws | NOBODY (uncaught) | ALARM | tab 500s |
| gallery/join.php | Gallery::join throws non-InvalidArgument | NOBODY (uncaught) | ALARM | invitation cannot be accepted |
| gallery/join.php | invitation used, expired or bad | NOBODY (InvalidArgument message page) | NOBODY | expected user error |
| gallery/join.php | not signed in | NOBODY (redirect to login) | NOBODY | expected |
| gallery/m.php | Gallery::item or canSee throws | NOBODY (uncaught, HTML 500) | ALARM | photos broken for visitors |
| gallery/m.php | GalleryModes::counted throws | NOBODY (uncaught) | TICKET | download count lost |
| gallery/m.php | GalleryModes::watermarked fails (GD) | NOBODY (uncaught) | TICKET | client photos missing |
| gallery/m.php | S3 unset and local file missing | NOBODY (404 text) | ALARM | visitors' photos missing |
| gallery/m.php | S3::presign throws (credentials) | NOBODY (uncaught) | ALARM | photos missing for visitors |
| gallery/m.php | canDownload denies | NOBODY (403 with reason) | NOBODY | expected |
| gallery/m.php | canSee denies | NOBODY (403 text) | NOBODY | expected |
| gallery/m.php | item missing, not ready, wrong kind | NOBODY (404 text) | NOBODY | expected |
| guide/how.php | GuideLinks::linkify throws | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/how.php | HowGuides::get throws | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/how.php | engage bar or comments throws | NOBODY (uncaught) | ALARM | page 500s |
| guide/how.php | guide id missing or unpublished | NOBODY (404 page) | NOBODY | expected |
| guide/how.php | situations query fails | NOBODY (catch, help blank) | TICKET | help line silently lost |
| guide/how.php | step source index missing | NOBODY (source link omitted) | NOBODY | expected |
| guide/personal.php | id invalid | NOBODY (trip.php shows not found) | NOBODY | expected |
| guide/personal.php | trip.php throws (delegated) | NOBODY (uncaught) | ALARM | guide page 500s |
| guide/resources.php | ResourceGuides::ready false | NOBODY (shows "Guide not found") | TICKET | guides vanish silently |
| guide/resources.php | engage bar or linkify throws | NOBODY (uncaught) | ALARM | page 500s |
| guide/resources.php | guide or guideByArea throws | NOBODY (uncaught) | ALARM | resource page 500s |
| guide/resources.php | no entries verified yet | NOBODY (shows "Nothing checked") | NOBODY | expected |
| guide/resources.php | parse_url host missing | NOBODY (shows "its site") | NOBODY | cosmetic |
| guide/resources.php | unknown id or area, draft | NOBODY (404 page) | NOBODY | expected |
| hub/build.php | Guides::place throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/build.php | Notify me POST fails | NOBODY (TvAsk.say) | TICKET | ask lost |
| hub/build.php | OnDemand::ready false | NOBODY (RuntimeException shown) | TICKET | build feature down |
| hub/build.php | Weather::stored throws | NOBODY (catch, silent) | TICKET | weather silently missing |
| hub/build.php | automation paused | NOBODY (paused text shown) | NOBODY | by design |
| hub/build.php | signed-out notify without email | NOBODY (TvAsk prompt) | NOBODY | expected |
| hub/build.php | start POST fails or build status failed | NOBODY (say text shown) | TICKET | build stuck for visitors |
| hub/build.php | status polling drops (40 retries) | NOBODY (stops silently) | TICKET | build never reports |
| hub/build.php | townFor PDOException | NOBODY (`error_log('hub/build')`, generic msg) | ALARM | visitors can't ask for a guide |
| hub/build.php | townFor no match | NOBODY (shows message) | NOBODY | expected user input |
| hub/index.php | /api/guide-live.php fails: NWS alerts hidden | NOBODY (client `unwait`, alerts never drawn) | ALARM | severe-weather alerts not shown to visitors |
| hub/index.php | /api/guide-live.php: weather missing | NOBODY (link to NWS shown) | TICKET | weather service down |
| hub/index.php | Community::directory or GroupGrowth::about throws | NOBODY (catch, []) | TICKET | groups silently missing |
| hub/index.php | Dossier::facts or Heritage::creditsFor throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Guides::indexable throws (before page) | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Guides::picks, landmarks, essentials, stripTowns throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Guides::syncTowns or fromQuery throws | NOBODY (`error_log`, "could not load" page) | ALARM | place guide down for visitors |
| hub/index.php | HelpFind::block throws | NOBODY (catch, `error_log`) | TICKET | help block missing |
| hub/index.php | JourneyPlan::forPlace throws | NOBODY (catch, []) | TICKET | suggested journeys missing |
| hub/index.php | LiveEvents::forPlace throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | PageCache::remember inner query throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | QuickBooksPay::staffHere throws (preview) | NOBODY (uncaught) | TICKET | preview only |
| hub/index.php | RecBulk::near throws | NOBODY (catch, outdoors blank) | TICKET | outdoors silently missing |
| hub/index.php | Roads511::roadsIn throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | Stories::published throws | NOBODY (catch, null) | TICKET | story silently missing |
| hub/index.php | Weather::stored throws (server) | NOBODY (catch, silent) | TICKET | weather silently missing |
| hub/index.php | essentials entry with no phone | NOBODY (entry filtered) | NOBODY | expected |
| hub/index.php | hub_neighbours PDO throws | NOBODY (uncaught) | ALARM | page 500s |
| hub/index.php | hub_profile throws | NOBODY (catch, `error_log`, null) | TICKET | Living here missing |
| hub/index.php | hub_resources / ResourceGuides throws | NOBODY (uncaught) | ALARM | essentials 500 |
| hub/index.php | hub_support throws | NOBODY (catch, []) | TICKET | support list missing |
| hub/index.php | missing place params | NOBODY (redirect to /discovery/) | NOBODY | expected |
| hub/index.php | place not found | NOBODY (404 page) | NOBODY | expected |
| hub/index.php | roads (AZ 511) unavailable | NOBODY (roads block stays hidden) | TICKET | outside service down |
| hub/index.php | tv_explore_hero throws | NOBODY (uncaught) | ALARM | page 500s |
| index.php | Blocks::zone fails | NOBODY (catch, error_log 'home zone') | TICKET | system fault, zone missing until fixed |
| index.php | Community/LiveEvents/Journeys/Gallery/business feed query fails | NOBODY (catch, error_log 'home …') | TICKET | feed section silently empty while DB fails; system fault that stays down |
| index.php | Database::connection() throws | NOBODY (caught, $hm_pdo = null) | ALARM | home page loses every live section; visitor harm, site down |
| index.php | acting bar / context-switcher throws | NOBODY (catch, error_log 'acting bar') | TICKET | system fault, page keeps running; stays down until fixed |
| index.php | stats query DB error | NOBODY (catch, error_log) | NOBODY | page still renders without stats; not live harm |
| index.php | stock library fails | NOBODY (catch, error_log 'home stock') | NOBODY | degrades to invitation/icons; cosmetic |
| join.php | Auth::register / Clients::claim PDOException | NOBODY (error_log, generic message) | PULSE | a person must retry or ask for new invite; their step |
| join.php | CSRF expired | NOBODY (shown as message) | NOBODY | expected user error |
| join.php | invalid token | NOBODY (shows "isn't here") | NOBODY | expected user error |
| join.php | invite lookup or Clients::get DB error | NOBODY (uncaught, page fails 500) | ALARM | visitor/client cannot claim place; live harm |
| join.php | password mismatch, missing checkbox, existing account | NOBODY (RuntimeException shown) | NOBODY | expected user error |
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
| listing/api/claim.php | DomainException missing prerequisites | NOBODY (428 needs) | PULSE | person's step |
| listing/api/claim.php | InvalidArgumentException | NOBODY (422) | NOBODY | bad input |
| listing/api/claim.php | Throwable (DB, SMTP) | NOBODY (error_log, 500 to caller) | TICKET | SMTP or DB fault stays down; live claims blocked |
| listing/api/claim.php | email resend 429 | NOBODY | NOBODY | expected throttle |
| listing/api/claim.php | needs (email, phone, age) | NOBODY (428 to caller) | PULSE | the person must confirm email/phone/age |
| listing/api/evidence.php | Identity/owner query DB error | NOBODY (uncaught 500) | TICKET | owner-only tool; system fault |
| listing/api/evidence.php | not owner / bad action | NOBODY (403/422) | NOBODY | expected user error |
| listing/api/leave.php | AuthThrottled | NOBODY (429) | NOBODY | expected throttle |
| listing/api/leave.php | InvalidArgumentException | NOBODY (422) | NOBODY | bad input |
| listing/api/leave.php | ListingMessages not ready | NOBODY (503) | TICKET | feature off; system fault |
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
| listing/confirm.php | expired or bad link | NOBODY (shown) | NOBODY | expected user error |
| listing/confirm.php | help form Throwable | NOBODY (error_log, message) | TICKET | team-request lost; system fault |
| listing/location.php | ListingLocation::get DB error | NOBODY (uncaught 500) | TICKET | page down; system fault |
| listing/location.php | listing not found | NOBODY | NOBODY | expected |
| listing/location.php | map tiles/Leaflet fail to load | NOBODY (client message) | NOBODY | visitor sees message; not system fault |
| listing/requests.php | ListingMessages::fromToken DB error | NOBODY (uncaught) | TICKET | opt-out links broken; system fault |
| listing/requests.php | Throwable on stop/spam | NOBODY (error_log, message) | ALARM | a visitor's stop/spam request fails and mail keeps going; live harm to members |
| listing/requests.php | invalid token | NOBODY | NOBODY | expected user error |
| listing/view.php | SuggestionActions/ListingActions/Hours/Confidence errors | NOBODY (uncaught or swallowed) | TICKET | page partly broken; system fault |
| listing/view.php | main listing query error | NOBODY (caught, error_log, "could not load") | ALARM | public listing down for visitors; live harm |
| listing/view.php | not found / hidden | NOBODY | NOBODY | expected |
| listing/view.php | session read failure | NOBODY (@session_start) | NOBODY | degrades to guest view |
| login.php | captcha/session fetch fails in JS | NOBODY (shows "Something went wrong") | ALARM | members cannot sign in; live harm |
| login.php | staff ID with no password | NOBODY (redirect) | NOBODY | expected |
| login.php | tv_google_session / SignInLinks throws | NOBODY (uncaught) | TICKET | sign-in page broken; system fault |
| login.php | wrong password, unconfirmed, closing | NOBODY (API error shown) | NOBODY | expected user error |
| market/cart.php | KindCheckout InvalidArgument | NOBODY (kErr shown) | NOBODY | bad dates, expected |
| market/cart.php | MarketCheckout/KindCheckout DB error | NOBODY (uncaught 500) | ALARM | checkout down; money flow stopped |
| market/cart.php | gateway not connected / item not buyable | NOBODY (why shown) | NOBODY | expected |
| market/cart.php | market-pay.php post fails | NOBODY (message shown) | PULSE | buyer or seller must retry or act on the order |
| market/cart.php | not signed in | NOBODY (redirect) | NOBODY | expected |
| market/cart.php | payment script (Stripe/Square) fails to load | NOBODY (TvAsk message) | ALARM | buyers cannot pay; money harm |
| market/download.php | KindCheckout::download DB error | NOBODY (uncaught, 404 page) | TICKET | paid buyer cannot get file; system fault |
| market/download.php | expired or used-up link | NOBODY (404 why) | NOBODY | expected user error |
| market/download.php | file missing from storage | NOBODY (404 message "ask the seller") | PULSE | seller must re-upload the file; their step |
| market/index.php | Card or page-shell render fatal | NOBODY: fatal | ALARM | Marketplace page down |
| market/index.php | Home-town origin lookup throws | NOBODY: swallowed | NOBODY | Falls back to newest, no harm |
| market/index.php | Invalid sort, kind, per, page, near | NOBODY: sanitized to defaults | NOBODY | Expected user input |
| market/index.php | Journeys place-search fetch fails (JS) | NOBODY: `catch(){}` | NOBODY | Visitor sees no suggestions |
| market/index.php | Load-more fetch fails (JS) | NOBODY: TvAsk message | NOBODY | Visitor told, retries |
| market/index.php | Saves query PDOException | NOBODY: uncaught | TICKET | Saved state lost, no money |
| market/index.php | `Market::categories` / `Market::browse` DB error | NOBODY: uncaught | ALARM | Marketplace down for every visitor |
| market/index.php | `Market::count` / `MarketBiz::count` DB error | NOBODY: uncaught | ALARM | Page breaks for visitors |
| market/index.php | `Market::place` throws (bad place key) | NOBODY: `catch (Throwable)` swallowed | NOBODY | Expected bad input |
| market/index.php | `Market::ready` false (migration not run) | NOBODY: empty grid, "runs by itself" | TICKET if it stays down | System fault, page empty |
| market/index.php | `Market::setting` / `outCount` throws (post-cap check) | NOBODY: swallowed | TICKET | Cap gate silently skipped |
| market/index.php | `MarketBiz::browse` / `ready` DB error | NOBODY: uncaught | ALARM | Businesses' items vanish from site |
| market/item.php | Add to cart: 401 | NOBODY: redirect to login | NOBODY | Expected |
| market/item.php | Add to cart: network or server error | NOBODY: TvAsk message | NOBODY | Member told |
| market/item.php | Item missing or team can't see | NOBODY: 404 page | NOBODY | Expected |
| market/item.php | Message, quote, offer send fails (server) | NOBODY: client shows error text | NOBODY | Member retries; server side in its own file |
| market/item.php | Offer amount empty | NOBODY: client message | NOBODY | Expected user error |
| market/item.php | Photo missing | NOBODY: icon shown | NOBODY | Cosmetic |
| market/item.php | `Inform::disclosure` throws | NOBODY: `catch (Throwable)` swallowed | ALARM | Required seller disclosure omitted |
| market/item.php | `MarketBiz::get` / `canSee` DB error | NOBODY: uncaught | ALARM | Item page down |
| market/item.php | `MarketBiz::ready` false | NOBODY: shows "isn't up" | TICKET if it stays down | System fault hides all items |
| market/item.php | `MarketCheckout::buyable` / `available` error | NOBODY: uncaught | ALARM | Buy flow stops |
| market/item.php | `MarketOffers::forItem` DB error | NOBODY: uncaught | ALARM | Offer flow stops |
| market/item.php | `StorePolicies::box` / `MarketRules::notice` error | NOBODY: uncaught | ALARM | Policies and notices not shown before sale |
| market/order.php | Cancel, sub_cancel, returned API error | NOBODY: TvAsk message | NOBODY | Expected refusals (already paid, used) |
| market/order.php | Download link used or expired | NOBODY: shows message | NOBODY | Expected |
| market/order.php | Not signed in | NOBODY: redirect | NOBODY | Expected |
| market/order.php | Policy snapshot JSON bad | NOBODY: skipped silently | TICKET | Policies under which order was placed lost |
| market/order.php | `KindCheckout::tickets` / `downloads` DB error | NOBODY: uncaught | ALARM | Paid tickets or files unavailable |
| market/order.php | `MarketBiz::get` for download item fails | NOBODY: uncaught | TICKET | Name missing, file still reachable |
| market/order.php | `MarketCheckout::instructions` / `money` fault | NOBODY: uncaught | ALARM | Buyer can't pay (direct way) |
| market/order.php | `MarketCheckout::ready` false | NOBODY: 404 "isn't here" | TICKET if it stays down | System fault shows buyer no order |
| market/order.php | `MarketPay::subscription` throws | NOBODY: swallowed, "ask business" | ALARM | Recurring charge state unknown |
| market/order.php | `byToken` DB error | NOBODY: uncaught | ALARM | Buyer can't see paid order |
| market/order.php | `confirmAndMark` throws after return from gateway | NOBODY: `catch (Throwable)`, `error_log` | ALARM | Paid order shows unpaid; money unclear |
| market/order.php | `onTeam` / `Market::isStaff` DB error | NOBODY: uncaught | ALARM | Order access wrongly refused |
| market/rules.php | Empty or over-long item name | NOBODY: no result or truncated | NOBODY | Expected user input |
| market/rules.php | RULES table malformed | NOBODY: fatal | TICKET | System fault |
| market/rules.php | `Database::connection` throws | NOBODY: swallowed, null passed to check | TICKET | Rules check degrades silently |
| market/rules.php | `MarketRules::check` / `forCatalog` throws | NOBODY: uncaught | TICKET | Info page down, no money |
| market/ticket.php | Already checked in / order not paid | NOBODY: status shown | NOBODY | Expected |
| market/ticket.php | Check-in API write fails | NOBODY: TvAsk message | ALARM | Entry blocked at live event |
| market/ticket.php | Code not found | NOBODY: 404 | NOBODY | Expected |
| market/ticket.php | Team lacks check-in permission | NOBODY: no button | NOBODY | Expected |
| market/ticket.php | `KindCheckout::ticket` DB error | NOBODY: uncaught | ALARM | Door can't validate tickets |
| market/ticket.php | `MarketBiz::entity` / `ItemKinds::facts` DB error | NOBODY: uncaught | TICKET | Event details missing, ticket still valid |
| market/ticket.php | `MarketCheckout::get` fails | NOBODY: uncaught | ALARM | Ticket can't be validated |
| market/ticket.php | `Qr::svg` fails | NOBODY: uncaught | ALARM | Ticket can't be shown at door |
| market/view.php | Client `tvMarketPost` message fails (network or 5xx, JS line ~"send") | NOBODY (`TvAsk.say` error shown to user) | ALARM (trip) if 5xx; NOBODY if 4xx | Visitor message can't reach seller; 5xx stops the flow |
| market/view.php | Client empty message or empty offer amount | NOBODY (inline prompt) | NOBODY | Expected user error |
| market/view.php | Client note report: session or engage fetch fails (JS) | NOBODY (error shown; `.catch` absent, so silent stall) | TICKET | Report silently lost; system fault |
| market/view.php | Client offer send fails (JS "offer") | NOBODY (error shown, button re-enabled) | ALARM (trip) if 5xx; NOBODY if 4xx | Money-adjacent offer lost; 5xx stops the flow |
| market/view.php | DB connection fails at `Database::connection()` (line 15) | NOBODY (uncaught exception; Database shutdown handler only if its path reaches it) | ALARM (trip) | Visitor page can't load; stops the flow |
| market/view.php | Engage bar include or `tv_engage_bar()` fails (line 62) | NOBODY (uncaught) | TICKET | Page renders without engage bar; system fault |
| market/view.php | Not signed in, Message or Offer clicked | NOBODY (login link shown) | NOBODY | Expected user state |
| market/view.php | Photo file missing or broken image | NOBODY (browser broken image) | TICKET | Stays broken until a person fixes the record |
| market/view.php | Post not found or not visible (line 20) | NOBODY (404 page) | NOBODY | Expected: sold, removed or bad id |
| market/view.php | `Market::photos()` / `Market::seller()` DB error (lines 25–26) | NOBODY (uncaught) | ALARM (trip) | Page can't render its core content |
| market/view.php | `Market::ready()` / `Market::get()` DB error (line 16) | NOBODY (uncaught) | ALARM (trip) | Post page down for visitors |
| market/view.php | `MarketOffers::forPost/trades/notesAbout` DB error (lines 31–36) | NOBODY (uncaught) | TICKET | Offers or seller notes missing; the page still works |
| market/view.php | `MarketOffers::ready()` false (line 30) | NOBODY (offers section hidden silently) | TICKET | Offers feature unavailable with no owner |
| market/view.php | `admin_access` staff check query fails (line 19) | NOBODY (`catch (Throwable) {}`, swallowed) | TICKET | System fault, page degrades to non-staff view and stays down |
| market/view.php | `json_decode` of `fields` invalid (line 37) | NOBODY (`?: []` swallowed) | TICKET | Bad stored data; should be found and fixed |
| market/view.php | `tv_count_item()` fails (line 47) | NOBODY | NOBODY | Counts only; must not break the page |
| market/view.php | `tv_market_js()` or `link-button.js` missing | NOBODY (buttons inert) | TICKET | Stays down until deploy fixed |
| media.php | Object missing in S3 | NOBODY (browser gets S3 404) | TICKET | Persistent missing photo needs a person |
| media.php | `S3::presign()` throws (creds, bucket, clock) (line 13) | NOBODY (uncaught, 500 to visitor) | ALARM (trip) | Photos broken for visitors; live harm |
| media.php | `S3_PUBLIC_BASE` malformed, redirect goes nowhere | NOBODY (301 sent) | TICKET | Stays broken until config fixed |
| media.php | `Store::on()` false (S3 not configured) | NOBODY (404 returned to every photo) | TICKET | System config down; all photos 404 and stay down |
| media.php | `Store::publicKey()` rejects path or key null | NOBODY (404 returned) | NOBODY | Expected bad input |
| nexus.php | Client `currentLocation` unset or invalid | NOBODY (returns, order kept) | NOBODY | Expected; visitor declined location |
| nexus.php | Client `link-button` or `data-out` analytics fail | NOBODY | NOBODY | Not a visitor flow |
| nexus.php | Location with no lat/lon | NOBODY (sorted last; data-lat empty) | NOBODY | Expected for missing geocode |
| nexus.php | Location with no phone or address | NOBODY (Call or Directions hidden) | NOBODY | Expected data gap |
| nexus.php | Slug not found or blank | NOBODY (404 page) | NOBODY | Expected user error |
| nexus.php | Website value invalid URL | NOBODY (link rendered as-is) | TICKET | Bad stored data; visitor gets broken link |
| nexus.php | `Nexus::bySlug()` DB error (line 12) | NOBODY (uncaught) | ALARM (trip) | Org pages down for visitors |
| nexus.php | `Nexus::get()` parent missing (line 22) | NOBODY (parent link dropped) | TICKET | Broken hierarchy data stays wrong |
| nexus.php | `Nexus::members()` / `Nexus::all()` DB error (lines 20, 23) | NOBODY (uncaught) | ALARM (trip) | Locations list can't render |
| nexus.php | `Nexus::ready()` false (line 12) | NOBODY (404 "isn't listed") | TICKET | Feature unavailable; looks like missing org |
| nexus.php | `tv_count_item` function absent (line 25) | NOBODY (guarded by function_exists) | NOBODY | Counts only |
| order.php | CSRF mismatch on POST | NOBODY (RuntimeException → flash) | NOBODY | Expected user error (expired page) |
| order.php | Draft order opened by client | NOBODY (`$o = null`) | NOBODY | Expected; not sent yet |
| order.php | Link invalid or unknown token | NOBODY ("This link doesn't work") | NOBODY | Expected user error |
| order.php | QuickBooks / Go script blocked (outside service down) | NOBODY (client-side; no server signal) | ALARM (trip) | Card payment stops; no server sees it today |
| order.php | Session flash lost | NOBODY | NOBODY | Cosmetic |
| order.php | Staff POST on real order | NOBODY (`STAFF_VIEW_MSG` flash) | NOBODY | Expected refusal |
| order.php | `/api/order-proof.php` fetch fails | NOBODY (broken image, client-side) | TICKET | System fault; stays down |
| order.php | `/api/wire-card.php` image fails | NOBODY (broken image, client-side) | ALARM (trip) | Client cannot see wire details; money |
| order.php | `Collateral::onOrder` or render-time DB error | NOBODY (uncaught) | ALARM (trip) | Page stops rendering |
| order.php | `Products::ready` or `ClientOrders::byToken` DB error (top of page, outside try) | NOBODY (uncaught; Database.php shutdown only if its path is reached) | ALARM (trip) | Client order page stops; money and approvals blocked |
| order.php | `QrIssue::allowOrder` / `QrIssue::owned` failure | NOBODY (uncaught) | ALARM (trip) | GO Code downloads blocked |
| order.php | `Shipments::mode` / `ClientOrders::shipping` exception at render | NOBODY (uncaught) | ALARM (trip) | Page stops rendering |
| order.php | `approve` invoice / tax / QuickBooks failure | NOBODY (`error_log` + generic flash) | ALARM (trip) | Order cannot be invoiced; money |
| order.php | `approve` without agree tick | NOBODY (flash) | NOBODY | Expected user error |
| order.php | `choosePay` / `reportPay` DB error | NOBODY (`error_log` + generic flash) | ALARM (trip) | Payment cannot be recorded; money |
| order.php | `confirmReceived` DB error | NOBODY (generic flash) | TICKET | System fault; stays down until fixed |
| order.php | `decideProof` PDOException | NOBODY (`error_log` + generic flash) | ALARM (trip) | Client cannot approve proofs; flow stopped |
| order.php | `decideProof` bad proof id | NOBODY (RuntimeException → flash) | NOBODY | Expected user error |
| order.php | `problem()` fails to record or open ticket | NOBODY (generic flash claims "We have it") | ALARM (trip) | Client's problem report may be lost; member harm |
| order.php | `reorder` `askReorder` failure | NOBODY (uncaught or generic flash) | ALARM (trip) | Reorder lost; money |
| order.php | `reorder` when order not complete | NOBODY (flash) | NOBODY | Expected user error |
| order.php | `seen` beacon DB error | NOBODY (`error_log('order seen')`) | NOBODY | Analytics only; no harm |
| order.php | `setPromo` DB error | NOBODY (generic flash) | NOBODY | Cosmetic; client can retry |
| order.php | `wireCheckCode` wrong or expired code | NOBODY (flash) | NOBODY | Expected user error |
| order.php | `wireSendCode` email/outside service down | NOBODY (generic flash) | ALARM (trip) | Client blocked from wire details; money |
| our-approach.php | `tv_page_start` / page-shell error (uncaught) | NOBODY (uncaught) | ALARM (trip) | Visitor page down |
| pages/form.php | Captcha rejected | NOBODY (400 to caller) | NOBODY | Expected user error |
| pages/form.php | Captcha service down (`Captcha::verify` RuntimeException) | NOBODY (400 to caller, same path as rejection) | ALARM (trip) | All visitor forms blocked; visitor harm |
| pages/form.php | DB error in `SitePages::ensure` or connection | NOBODY (uncaught) | ALARM (trip) | Visitor messages cannot be taken |
| pages/form.php | Invalid JSON body | NOBODY (`Response::jsonBody` error) | NOBODY | Expected user error |
| pages/form.php | Lead to Customers fails inside `submit` | NOBODY (unknown path; returns to caller) | ALARM (trip) | Lead lost; visitor harm |
| pages/form.php | Non-POST request | NOBODY (`Response::error` 405) | NOBODY | Expected user error |
| pages/form.php | Page not found or removed (404) | NOBODY (`Response::error` 404) | NOBODY | Expected |
| pages/form.php | Validation or rate limit (InvalidArgument / RuntimeException) | NOBODY (400 to caller) | NOBODY | Expected user error |
| pages/form.php | `SitePages::submit` PDOException (not caught by RuntimeException catch) | NOBODY (uncaught; visitor sees generic failure) | ALARM (trip) | Visitor's message lost |
| pages/sitemap.php | DB error in `SitePages::all` (uncaught) | NOBODY (broken XML served) | TICKET | System fault; SEO stays down |
| pages/sitemap.php | `SitePages::url` or date parse failure | NOBODY (uncaught) | TICKET | System fault; stays down |
| pages/view.php | Client POST to `/pages/form.php` fails | NOBODY (visitor sees "didn't send") | NOBODY | Visitor is told; expected to retry |
| pages/view.php | Page missing, draft, or hidden to visitor | NOBODY (`tv_not_found`) | NOBODY | Expected |
| pages/view.php | `Blocks::zone` failure | NOBODY (uncaught or partial page) | TICKET | Page partly missing; system fault |
| pages/view.php | `Captcha::widget()` failure | NOBODY (uncaught) | ALARM (trip) | Contact form stops; visitor harm |
| pages/view.php | `IntakeStager::canUseIntake` throws (staff check) | NOBODY (uncaught) | TICKET | Staff cannot see drafts; system fault |
| pages/view.php | `SitePages::bySlug` DB error (uncaught) | NOBODY (uncaught) | ALARM (trip) | Public page down; visitor harm |
| pages/view.php | `admin_access` query error swallowed (`catch (Throwable) {}`) | NOBODY (silent) | TICKET | Staff check fails silently; system fault |
| pages/view.php | `tvCaptcha` JS missing | NOBODY (client-side) | NOBODY | Form still submits without token; server refuses |
| pages/view.php | `tv_count_item` failure | NOBODY (unknown) | NOBODY | Analytics only |
| place/landmark.php | DB error in `Landmarks::get` | NOBODY: uncaught, no ControlAlarms call | TICKET | System fault; one page stays down, no flow stopped |
| place/landmark.php | Image or Wikipedia link broken | NOBODY: no check | NOBODY | Expected external decay; no action |
| place/landmark.php | Map or maps-send script fails | NOBODY: client-side, no report | TICKET | Stays down; visitor-facing tool |
| place/landmark.php | Nation rules missing on sovereign land | NOBODY: falls back to generic text silently | ALARM | Visitor could be sent onto land without a checked welcome; live harm |
| place/landmark.php | Unknown or hidden id | NOBODY: 404 page | NOBODY | Expected user case |
| place/landmark.php | `Guides::lineAbout` fails | NOBODY: uncaught | TICKET | System fault; guide quote missing |
| place/landmark.php | `Landmarks::pairs` / `outing` throws | NOBODY: `catch (Throwable)` then `error_log` (`pairs ...`) | TICKET | Swallowed; sections vanish with no owner |
| place/landmark.php | `Landmarks::story` throws | NOBODY: uncaught, `$story = ...` | TICKET | System fault; story-only page stays down |
| place/landmark.php | `Nations::byShape` / `Nations::label` fails | NOBODY: uncaught | TICKET | System fault; nation notice broken |
| place/landmark.php | `PlaceFinder::wantAbout` fails | NOBODY: uncaught, line `PlaceFinder::wantAbout` | TICKET | System fault; description never written |
| place/landmark.php | `tv_engage_bar` / `tv_featured_in` / `tv_engage_comments` fails | NOBODY: uncaught | TICKET | System fault; component stays down |
| place/landmark.php | `zip_coordinates` query fails | NOBODY: uncaught `$st->execute` | TICKET | System fault; distance line missing |
| place/recreation.php | Map fetch to `/api/search.php` fails | NOBODY: client-side `.then` chain, no report | TICKET | Stays down; visitor-facing tool |
| place/recreation.php | No coordinates | NOBODY: `$hasPt` hides map and directions | NOBODY | Expected data gap |
| place/recreation.php | Unknown id | NOBODY: 404 page | NOBODY | Expected user case |
| place/recreation.php | `PlaceScope::publicName` throws | NOBODY: inside the same silent catch | TICKET | Swallowed; wrong or missing town name |
| place/recreation.php | `RecBulk::get` DB error | NOBODY: uncaught | TICKET | System fault; page stays down |
| place/recreation.php | `loaded_at` null or bad | NOBODY: `date('M Y', strtotime(...))` | TICKET | Data fault; shows a wrong "updated" date |
| place/recreation.php | `micro_clusters` query fails | NOBODY: `catch (Throwable) { $near = null; }` | TICKET | Swallowed; "near" context lost silently |
| place/recreation.php | `tv_featured_in` / `tv_engage_comments` fails | NOBODY: uncaught | TICKET | System fault; component stays down |
| plans.php | Billing::PLANS / Billing::allowance() throws on list view | NOBODY (uncaught, list `foreach`) | ALARM | Plan list fails for members |
| plans.php | Billing::canManage() false (not owner, bad or non-numeric `?listing=`) | NOBODY (`$allowed` false) | NOBODY | Expected user error |
| plans.php | Billing::ready() false | NOBODY (`$allowed` false; shows "Only the owner…") | TICKET | System fault that stays down; the message wrongly blames the user |
| plans.php | Billing::selfTrialWhyNot() throws | NOBODY (uncaught, `if ($type === 'user' && …)`) | ALARM | Blocks the page for personal plans |
| plans.php | Bootstrap or lib require fails (missing file) | NOBODY (fatal before any output) | ALARM | Whole site page down |
| plans.php | Card declined on renewal (`past_due`) | NOBODY (text on page only) | PULSE | Person must update the card |
| plans.php | Database::connection() throws on page load | NOBODY (uncaught; `$pdo = Database::connection()`) | ALARM | Member's plan page down, money flow stopped |
| plans.php | EarnedStorage not ready | NOBODY (shows "Coming within the hour") | TICKET | Stays down past the hour; system fault |
| plans.php | EarnedStorage::recount() throws | NOBODY (caught, `error_log('earned recount…')`) | TICKET | Repeats daily, stays down; system fault |
| plans.php | EarnedStorage::status() throws (not in try) | NOBODY (uncaught, `$es = EarnedStorage::status`) | ALARM | Blocks the page for personal plans |
| plans.php | Free-week `try` request fails | NOBODY (error callback `function () {}`) | NOBODY | Expected (already used, or user error) |
| plans.php | Go.call to /api/plans.php fails with 5xx or timeout on start/card/change | NOBODY (error shown in `[data-err]`) | ALARM | Money path broken for members |
| plans.php | Go.call('/api/plans.php') returns an error message (validation, declined, auth) | NOBODY (`api()` error handler shows `x.message` in `[data-err]`) | NOBODY | Expected user error, shown to user |
| plans.php | Initial `api({action:'status'})` fails (no catch) | NOBODY (unhandled; page stays blank) | TICKET | System fault that stays down |
| plans.php | Intuit card script blocked or fails to load (Go.cardForm) | NOBODY (not handled in file) | ALARM | Outside service down; payments stop |
| plans.php | Not signed in | NOBODY (`if (!$me)` redirect to login) | NOBODY | Expected user state |
| plans.php | Promotions::clean / bad or unknown promo code | NOBODY (`api({action:'code'})`, `d.promo` null clears field) | NOBODY | Expected user error |
| plans.php | Quote call in action() fails (no catch on `Go.call(...).then`) | NOBODY (unhandled rejection; panel stays empty) | ALARM | Blocks the sale |
| plans.php | Stale pack key (`V.packs` lookup undefined) | NOBODY (uncaught JS TypeError on `pk.name`) | TICKET | Code fault |
| plans.php | TvAsk or Go helper missing (JS error on stop, add, or pack click) | NOBODY (uncaught JS) | TICKET | Code fault that stays down |
| plans.php | `$mine` query fails (`entities` list) | NOBODY (uncaught, `$mine->execute`) | ALARM | Member cannot reach any plan page |
| privacy.php | Choices card fails to load (`data-choices-card`) | NOBODY: client-side "Loading your choices…" stays | TICKET | Stays down; consent control unusable |
| privacy.php | Draft banner shown live | NOBODY: `tv_placeholder_banner` renders regardless | TICKET | Content fault; no owner is told |
| privacy.php | `LegalTexts::live` throws | NOBODY: `catch` then `error_log('privacy page...')`, falls back to draft | ALARM | Public legal page shows the draft text; visitor rights misstated |
| privacy.php | `tv_page_start` / page shell fails | NOBODY: uncaught | TICKET | System fault; page stays down |
| promo.php | Unknown or ended code | NOBODY: "can't find" or "ended" page | NOBODY | Expected user case |
| promo.php | `$_SESSION['tv_go_promo']` not set | NOBODY: silent, cart lacks promo | ALARM | Customer loses a promised discount; money |
| promo.php | `Auth::currentUser` throws | NOBODY: uncaught | TICKET | System fault; page shows wrong sign-in state |
| promo.php | `Promotions::byCode` DB error | NOBODY: uncaught | ALARM | Stops the GO Code offer flow; money |
| promo.php | `Promotions::targets` returns bad data | NOBODY: no check | TICKET | Data fault; wrong buttons shown |
| promo.php | `entities` query fails | NOBODY: uncaught `$st->execute` | ALARM | Breaks listing claim and plan path; money |
| q-file.php | File not shared or wrong quote | NOBODY: 404 | NOBODY | Expected access rule |
| q-file.php | Malformed `t` or `f` | NOBODY: 404 "isn't here" | NOBODY | Expected user error |
| q-file.php | `BizFiles::send` fails mid-stream (S3 down) | NOBODY: uncaught | ALARM | Stops proof delivery; money |
| q-file.php | `BizQuotes::byToken` throws | NOBODY: same silent catch | ALARM | Customer locked out of quote proof; money |
| q-file.php | `BusinessData::open` throws | NOBODY: `catch` then `error_log`, returns 404 | ALARM | Customer can't see proof; masks outage as "not here"; money |
| q.php | APP_SECRET/DB_PASSWORD unset (csrf key fallback 'tv') | NOBODY: silent fallback | TICKET | weak key, system fault that stays down |
| q.php | BizQuotes/BizFiles throws a non-InvalidArgument error | NOBODY: not caught by catch(InvalidArgumentException); fatal | ALARM | visitor's approval/payment flow stops |
| q.php | BusinessData::open or byToken throws | NOBODY: catch logs via error_log (q.php try block) | TICKET | system fault, page shows not-found, staying down |
| q.php | CSRF mismatch on POST | NOBODY: InvalidArgumentException caught, shown as $err | NOBODY | expected user error (expired form) |
| q.php | DB connect/lookup of owner fails | NOBODY: Database::connection() uncaught in q.php, PHP fatal | ALARM | public page down for visitors |
| q.php | Mailer::send fails in $tell | NOBODY: caught, error_log only (q.php tell) | TICKET | business not told, system fault that stays down |
| q.php | approve/decline/code input invalid | NOBODY: InvalidArgumentException caught (q.php catch) | NOBODY | expected user error |
| q.php | proof/file decision write fails | NOBODY: not caught by InvalidArgumentException catch | ALARM | customer's approval lost, money-adjacent flow |
| qr/cart.php | Qr::TYPES / page-shell render fails | NOBODY: uncaught fatal | TICKET | page down, system fault |
| qr/cart.php | QrIssue::cart or CartPlans::groups throws | NOBODY: swallowed by catch (Throwable) | ALARM | cart count/checkout blocked, money flow |
| qr/cart.php | client checkout, pay or domain call fails (JS Go.go) | NOBODY: shown via TvAsk.say to the user | ALARM | payment failure on live money flow; route to ALARM if the API failure rate trips |
| qr/cart.php | not logged in, guest checkout | NOBODY: none, guest flow valid | NOBODY | expected |
| qr/index.php | /api/qr.php preview fails (fetch catch) | NOBODY: msg shown "Couldn't draw it" | TICKET | system fault that stays down |
| qr/index.php | QrIssue or go-codes render fails | NOBODY: uncaught fatal | TICKET | page down, system fault |
| qr/index.php | free-limit or invalid input | NOBODY: API error message shown | NOBODY | expected user error |
| qr/index.php | logo upload fails (TvUpload.send) | NOBODY: TvAsk.say to user | NOBODY | expected user error (too big, wrong type) |
| qr/manage.php | Dynamic QR list fails | NOBODY: planBox text shows error | TICKET | system fault stays down |
| qr/manage.php | Go.status() fails | NOBODY: shown in #go-mine text | TICKET | system fault stays down |
| qr/manage.php | QrIssue::byToken or claim throws | NOBODY: uncaught fatal | ALARM | buyer cannot reach codes they paid for |
| qr/manage.php | expired or wrong order link | NOBODY: banner shown | NOBODY | expected user error |
| qr/manage.php | refresh poll fails | NOBODY: retried every 15s, silent | TICKET | payment status stuck, system fault |
| register.php | Captcha::widget fails or network error | NOBODY: "Something went wrong" | TICKET | sign-up blocked, system fault |
| register.php | expired social sign-up | NOBODY: message shown | NOBODY | expected user error |
| register.php | register API returns error (bad password, age) | NOBODY: statusEl message | NOBODY | expected user error |
| register.php | tv_google_session or GoogleAuth::pending throws | NOBODY: uncaught fatal | ALARM | sign-up blocked for every new user |
| reset-password.php | reset token expired or invalid | NOBODY: API message shown | NOBODY | expected user error |
| reset-password.php | session.php fetch fails | NOBODY: caught, generic message | TICKET | reset blocked, stays down |
| reset-password.php | weak password | NOBODY: checklist shown | NOBODY | expected user error |
| shop/domains.php | Roles::current throws | NOBODY: swallowed (catch Throwable) | TICKET | falls back to member scope silently, system fault |
| shop/domains.php | not signed in | NOBODY: login prompt shown | NOBODY | expected |
| shop/domains.php | tv_domains_view render fails | NOBODY: uncaught fatal | ALARM | domain sales page down |
| shop/index.php | Billing::canManage/planPrice/oneMonthWhyNot throws | NOBODY: uncaught fatal | ALARM | Shop page down, sales lost |
| shop/index.php | Billing::ready / allowance / CartPlans throws | NOBODY: swallowed (catch Throwable) | ALARM | plan prices and cart counts wrong, money flow |
| shop/index.php | QrIssue::cart throws | NOBODY: swallowed | ALARM | cart count wrong at checkout |
| shop/index.php | tv_nonce or cart JS Go.go fails | NOBODY: TvAsk.say to user | ALARM | add-to-cart fails on live sales |
| sitemap.php | Staging::here or DB connect fails | NOBODY: uncaught fatal | TICKET | search indexing broken, stays down |
| sitemap.php | listing/guide/journey queries fail | NOBODY: caught, error_log (sitemap catch) | TICKET | partial sitemap, system fault stays down |
| sitemap.php | part unknown | NOBODY: empty urlset | NOBODY | expected user error |
| stg-enter.php | DB error in TestAccounts or session | NOBODY: error_log only (catch) | TICKET | staging entry broken, staff-only, stays down |
| stg-enter.php | Database::readEnv / connection fails | NOBODY: uncaught fatal | TICKET | staging only, system fault |
| stg-enter.php | Releases::verify bad or expired link | NOBODY: fail() 403 page | NOBODY | expected user error |
| stg-enter.php | link already used (stg_bar_used insert) | NOBODY: fail() 403 | NOBODY | expected |
| takedown.php | CSRF expired | NOBODY: message shown | NOBODY | expected user error |
| takedown.php | Captcha::verify fails | NOBODY: caught as RuntimeException, shown as message | NOBODY | expected user error |
| takedown.php | Takedowns::describe / facts query throws | NOBODY: swallowed (catch $e) | TICKET | takedown form broken, system fault |
| takedown.php | Takedowns::file DB failure | NOBODY: caught only InvalidArgument/RuntimeException; PDOException fatal | ALARM | a legal takedown request lost; safety/legal duty |
| terms.php | LegalTexts::live throws | NOBODY: error_log, falls back to draft text | TICKET | legal page shows draft text, system fault stays down |
| terms.php | tv_page_start render fails | NOBODY: uncaught fatal | ALARM | legal page down, EULA link for Intuit |
| trip/index.php | trip.php fails (includes its own handling) | NOBODY: uncaught; no handler here | TICKET | shared trip page down |
| two-step.php | DB connection fails | NOBODY: uncaught fatal | ALARM | staff admin locked out |
| two-step.php | TwoStep::check wrong code | NOBODY: exception message shown | NOBODY | expected user error |
| two-step.php | TwoStep::send fails | NOBODY: error shown to staff | TICKET | staff sign-in blocked, stays down |
| user/accounts.php | Account switch POST fails | NOBODY: `TvAsk.say` message only | TICKET | Stays down; switching blocked |
| user/accounts.php | Both `entities` queries fail | NOBODY: both `catch (PDOException) {}` | TICKET | Swallowed; listings silently missing |
| user/accounts.php | Context switch POST fails | NOBODY: `TvAsk.say` message only | TICKET | Stays down; switching blocked |
| user/accounts.php | Not signed in | NOBODY: 303 to login | NOBODY | Expected |
| user/accounts.php | Search with no matches | NOBODY: hides rows | NOBODY | Expected |
| user/accounts.php | `Roles::current` / `contexts` throws | NOBODY: uncaught | TICKET | System fault; account page stays down |
| user/accounts.php | `StaffLogin::otherAccount` throws | NOBODY: `catch` then `error_log('accounts...')` | TICKET | Swallowed; staff link missing |
| user/api/bell.php | Not signed in | NOBODY (`Response::error` 401, line 2 guard) | NOBODY | Expected user state |
| user/api/bell.php | Staff count: PageCache read fails | NOBODY (`catch` → empty, `$n` stays null) | TICKET | System fault, cache is silent |
| user/api/bell.php | Staff count: `tv_pulse_bell_n` / `Pulse::items` fails | NOBODY (`error_log` then `$n = 0`) | TICKET | Wrong count of 0 hides critical items |
| user/api/bell.php | Uncaught DB failure at `Database::connection()` | NOBODY (no catch in file) | ALARM | Breaks every signed-in page's bell |
| user/api/bell.php | `BizMessages::personUnread` / `staffUnread` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down, count stays 0 |
| user/api/bell.php | `BizMessages::ready` false (migration not run) | NOBODY (counts silently skipped) | TICKET | Feature off with no signal |
| user/api/bell.php | `GuestInquiries.php` missing | NOBODY (`is_file` skip) | TICKET | Deploy fault, silent |
| user/api/bell.php | `GuestInquiries::staffUnread` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down |
| user/api/bell.php | `MemberPulse::needs` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down |
| user/api/bell.php | `Notify::unreadForBell` throws | NOBODY (`$try` → `error_log`) | TICKET | Stays down |
| user/api/bell.php | `People::tableExists` / `People::waiting` throws | NOBODY (`error_log` line "bell people") | TICKET | Stays down, missing count |
| user/api/business-messages.php | Bad GET (no inbox/with/biz) | NOBODY (400) | NOBODY | Expected user error |
| user/api/business-messages.php | Bad input (`InvalidArgumentException`) | NOBODY (422 catch) | NOBODY | Expected user error |
| user/api/business-messages.php | Guest questions not switched on | NOBODY (503) | TICKET | Deploy fault |
| user/api/business-messages.php | Not signed in | NOBODY (`Response::error` 401) | NOBODY | Expected user state |
| user/api/business-messages.php | Not your listing (`staffOf`) | NOBODY (403) | NOBODY | Expected user error |
| user/api/business-messages.php | Wrong method / missing CSRF | NOBODY (`requireMethod`, `requireCsrf`) | NOBODY | Expected user or attack error |
| user/api/business-messages.php | `BizMessages::answerAsk` DB failure | NOBODY (uncaught) | PULSE | Person's ask answer not saved; they must retry |
| user/api/business-messages.php | `BizMessages::personSend` / `bizReply` DB failure | NOBODY (uncaught, no call in file) | ALARM | Messages between people and businesses stop |
| user/api/business-messages.php | `BizMessages::ready` false (migration not run) | NOBODY (`Response::error` 503, top of file) | TICKET | Deploy fault, stays down |
| user/api/business-messages.php | `BizMessages::setMute` DB failure | NOBODY (uncaught) | PULSE | Person's mute not saved |
| user/api/business-messages.php | `GuestInquiries::bizReply` email fails | NOBODY (uncaught, no call in file) | ALARM | Visitor's question goes unanswered |
| user/api/business-messages.php | `Reports::ready` false / `Reports::file` throws | NOBODY (503 / uncaught) | TICKET | Stays down; report lost |
| user/api/business-messages.php | `sendOffer` / `sendAsk` fails | NOBODY (uncaught) | PULSE | Business must redo its step |
| user/api/comms.php | Bad kind/channel/quiet (`InvalidArgumentException`) | NOBODY (422) | NOBODY | Expected user error |
| user/api/comms.php | Not signed in | NOBODY (401) | NOBODY | Expected user state |
| user/api/comms.php | Staff setting check fails | NOBODY (`catch (Throwable) {}` swallowed) | TICKET | Staff channels silently missing |
| user/api/comms.php | Wrong method / missing CSRF | NOBODY (`requireMethod`, `requireCsrf`) | NOBODY | Expected |
| user/api/comms.php | `Notify::setChannel` / `setQuiet` / `setDigest` DB failure | NOBODY (uncaught) | PULSE | Person's preference not saved, retry |
| user/api/comms.php | `Notify::settings` throws (GET) | NOBODY (uncaught) | TICKET | Settings page empty |
| user/api/comms.php | `Roles::contexts` throws (GET) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | Community tables not ready | NOBODY (503, top of file) | TICKET | Deploy fault |
| user/api/community.php | Grow parts not ready | NOBODY (503 on POST default, silent empty on GET) | TICKET | Feature off with no signal |
| user/api/community.php | Not signed in (POST) | NOBODY (401) | NOBODY | Expected |
| user/api/community.php | Unknown action | NOBODY (422 `bad_action`) | NOBODY | Expected |
| user/api/community.php | Unknown group (GET ?id) | NOBODY (422) | NOBODY | Expected user error |
| user/api/community.php | `Community::directory` DB failure | NOBODY (uncaught) | ALARM | Members can't find groups |
| user/api/community.php | `Community::reportQueue` / `growPart` / `Community::members` throws | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `GroupGrowth.php` / `GroupChapters.php` missing | NOBODY (fatal, uncaught) | TICKET | Deploy fault |
| user/api/community.php | `MemberVerification::consented` throws (directory) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `Reports::routeReady` false | NOBODY (silently routes to Traversence) | TICKET | Routing fault unseen |
| user/api/community.php | `Team::listingsOf` throws (start form) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `admin_access` lookup swallowed | NOBODY (`catch (Throwable) {}`) | TICKET | Admin rights silently off |
| user/api/community.php | `chapter_*`, `welcome`, `tags`, `place_*` fails | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `code_make` / `code_off` fails | NOBODY (uncaught) | TICKET | Stays down |
| user/api/community.php | `create` fails (incl. `MemberVerification::accept`) | NOBODY (uncaught) | ALARM | Member's action stops |
| user/api/community.php | `help` (`askHelp`) fails | NOBODY (uncaught) | PULSE | Person's request lost, must resend |
| user/api/community.php | `invite` email send fails (inside GroupGrowth::invite) | NOBODY (`skipped` list, no call) | TICKET | Invites silently not sent |
| user/api/community.php | `join` closed / wrong code / charter version | NOBODY (422 `InvalidArgumentException`) | NOBODY | Expected user error |
| user/api/community.php | `join` fails on DB error | NOBODY (uncaught) | ALARM | Member can't join |
| user/api/community.php | `post` fails on DB error | NOBODY (uncaught) | ALARM | Members can't post |
| user/api/community.php | `remove_post` / `report_decide` fails | NOBODY (uncaught) | PULSE | Moderator's step not done |
| user/api/community.php | `report` (kind unsafe) fails in `Reports::file` | NOBODY (uncaught) | ALARM | Danger report not received |
| user/api/community.php | `report` (other) fails in `Reports::file` | NOBODY (uncaught) | TICKET | Stays down |
| user/api/consent.php | Consent tables not ready | NOBODY (503) | TICKET | Deploy fault |
| user/api/consent.php | Missing CSRF / wrong method | NOBODY (`requireCsrf`, `requireMethod`) | NOBODY | Expected |
| user/api/consent.php | Not signed in | NOBODY (401) | NOBODY | Expected |
| user/api/consent.php | Unknown tool or bad input | NOBODY (422 `bad_request`) | NOBODY | Expected user error |
| user/api/consent.php | `Consent::all` throws (GET) | NOBODY (uncaught) | TICKET | Stays down |
| user/api/consent.php | `Consent::set` DB failure | NOBODY (uncaught) | PULSE | Person's consent not saved, must retry |
| user/api/consent.php | `MemberVerification::status` throws | NOBODY (uncaught, in `$extra`) | TICKET | Stays down |
| user/api/context.php | Grant/revoke DB error (`PDOException`) | NOBODY (500, `error_log`) | TICKET | Stays down |
| user/api/context.php | Grant/revoke forbidden or no context | NOBODY (422) | NOBODY | Expected user error |
| user/api/context.php | Missing CSRF / wrong method / unknown request | NOBODY (`requireCsrf`, `requireMethod`, 422) | NOBODY | Expected |
| user/api/context.php | Not signed in | NOBODY (401) | NOBODY | Expected |
| user/api/context.php | Switch to role not held (`setCurrent`) | NOBODY (422) | NOBODY | Expected |
| user/api/context.php | `Roles::current` throws (every request) | NOBODY (500, `error_log` in Throwable catch) | ALARM | Breaks every member's context |
| user/api/context.php | `Roles::team` / `Roles::contexts` fails (GET) | NOBODY (500, `error_log`) | TICKET | Stays down |
| user/api/context.php | `StaffLogin::switchTo` fails | NOBODY (500, `error_log`) | TICKET | Stays down |
| user/api/delete-account.php | APP_URL unset (restore link broken) | NOBODY: silent empty string | TICKET | System config fault |
| user/api/delete-account.php | AccountDeletion::run/close throws RuntimeException (blocked 409) | NOBODY: `Response::error` 409 | NOBODY | Expected refusal |
| user/api/delete-account.php | AccountDeletion::run/close throws non-Runtime error | NOBODY: uncaught | ALARM (trip) | Deletion half-done; member's data state at risk |
| user/api/delete-account.php | Database::connection() throws (site DB down) | NOBODY: uncaught, Database.php shutdown only if reached | ALARM (trip) | Member can't close or delete account; DB is a live duty |
| user/api/delete-account.php | confirm not "DELETE" | NOBODY: `Response::error` 422 | NOBODY | Expected user error |
| user/api/delete-account.php | goodbye or closing email fails (AccountDeletion::mail) | NOBODY: not shown in file (assumed swallowed) | TICKET | System fault that stays down |
| user/api/delete-account.php | not POST / CSRF fails | NOBODY: `requireMethod`/`requireCsrf` | NOBODY | Expected |
| user/api/delete-account.php | not signed in | NOBODY: `requireAuth` | NOBODY | Expected |
| user/api/delete-account.php | session older than 15 min (reauth 403) | NOBODY: `Response::error` 403 | NOBODY | Expected user state |
| user/api/links.php | Consent::ready/active throws (DB) | NOBODY: uncaught | ALARM (trip) | Blocks linking for members |
| user/api/links.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Linking (and feeds) down for all members |
| user/api/links.php | Links table missing (503) | NOBODY: `Response::error` 503 | TICKET | Migration not run; stays down until fixed |
| user/api/links.php | Links::feed/all/states non-InvalidArgument error | NOBODY: uncaught (catch only InvalidArgument) | TICKET | Feed query fault, stays down |
| user/api/links.php | Links::set InvalidArgumentException | NOBODY: 422 `bad_target` | NOBODY | Expected bad input |
| user/api/links.php | bad type / unknown action | NOBODY: 422 | NOBODY | Expected user error |
| user/api/links.php | link without consent (428) | NOBODY: 428 JSON prompt | NOBODY | Expected; prompt shown in UI |
| user/api/links.php | signed-out GET list/feed or POST | NOBODY: 401 | NOBODY | Expected |
| user/api/mailboxes.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Mail in Pulse down for members |
| user/api/mailboxes.php | Mailboxes not ready (503) | NOBODY: 503 to caller | TICKET | Update hasn't run; stays down |
| user/api/mailboxes.php | approve/decline by non-manager, bad act or mail id | NOBODY: InvalidArgument 422 | NOBODY | Expected |
| user/api/mailboxes.php | connect bad credentials / reconnect password wrong | NOBODY: 422 or 500 | PULSE | Person must re-enter password |
| user/api/mailboxes.php | from_msg Notify::one/body fails | NOBODY: Throwable → 500 | TICKET | System fault |
| user/api/mailboxes.php | not signed in / nothing to do | NOBODY: 401/422 | NOBODY | Expected |
| user/api/mailboxes.php | send fails (SMTP down) | NOBODY: Throwable → error_log + 500 | ALARM (trip) | Member's outgoing mail stopped |
| user/api/mailboxes.php | syncFor fails against outside mail server (GET) | NOBODY: Throwable → error_log + 500 | TICKET | Outside service down, stays down |
| user/api/marketing.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Marketing settings down for members |
| user/api/marketing.php | Marketing table missing (503) | NOBODY: 503 | TICKET | Migration not run |
| user/api/marketing.php | Marketing::share throws InvalidArgument | NOBODY: uncaught (no catch) | NOBODY | Expected bad input; add catch |
| user/api/marketing.php | business not linked (422) / no entity id (422) | NOBODY: 422 | NOBODY | Expected |
| user/api/marketing.php | insights for non-staff (403) | NOBODY: 403 | NOBODY | Expected |
| user/api/marketing.php | sharesReady false (503) | NOBODY: 503 | TICKET | Migration not run |
| user/api/marketing.php | subscribe/unsubscribe/setMaster throws | NOBODY: uncaught | ALARM (trip) | Opt-out may not be saved: consent harm |
| user/api/marks.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Pulse marks down for all users |
| user/api/marks.php | PulseMarks::ready false | NOBODY: `ready` flag in GET only | TICKET | Feature not switched on; system fault |
| user/api/marks.php | PulseMarks::set InvalidArgument | NOBODY: 422 | NOBODY | Expected bad input |
| user/api/marks.php | Throwable (DB or other) | NOBODY: error_log + 500 | TICKET | Marks don't save; system fault, stays down |
| user/api/marks.php | bad tag name/colour/scope | NOBODY: 422 | NOBODY | Expected |
| user/api/marks.php | from_msg Notify body fails | NOBODY: Throwable → 500 | TICKET | System fault |
| user/api/marks.php | not signed in | NOBODY: 401 | NOBODY | Expected |
| user/api/member-profile.php | MemberProfile::get throws on GET (outside try) | NOBODY: uncaught | ALARM (trip) | Member can't see own profile; DB fault |
| user/api/member-profile.php | not signed in / CSRF fails | NOBODY: 401 / requireCsrf | NOBODY | Expected |
| user/api/member-profile.php | photo storage write fails | NOBODY: error_log + 500 | TICKET | System fault, stays down |
| user/api/member-profile.php | save/publish/frame/remove throws non-Invalid (DB) | NOBODY: error_log + 500 | ALARM (trip) | Member's profile edits lost; DB fault |
| user/api/member-profile.php | save/useUpload/frame throws InvalidArgument | NOBODY: 422 | NOBODY | Expected bad input or foreign upload |
| user/api/notice.php | Bad id/text in confirm/review (`InvalidArgumentException`) | NOBODY: 400, catch block | NOBODY | Expected user error |
| user/api/notice.php | DB error on POST actions (non-InvalidArgument) | NOBODY: uncaught fatal | ALARM | Member's notice actions stop; Database.php shutdown counted only if reached, not shown |
| user/api/notice.php | GET DB error (`Standing::current`/`history`) | NOBODY: uncaught, no try on GET path | ALARM | Member can't see their notice of action; stops a flow |
| user/api/notice.php | GET while signed out | NOBODY: `Response::error` 401, GET branch | NOBODY | Expected user state |
| user/api/notice.php | Malformed JSON body | NOBODY: `Response::jsonBody()` | NOBODY | Expected user error |
| user/api/notice.php | Missing/bad CSRF token | NOBODY: `Response::requireCsrf()` | NOBODY | Expected user/client error |
| user/api/notice.php | Standing tables not set up (`Standing::ready` false) | NOBODY: `Response::error` 503, line 12 | TICKET | System fault that stays down until configured |
| user/api/notice.php | Unknown `do` | NOBODY: 400, default case | NOBODY | Expected user/client error |
| user/api/notice.php | `confirm` without sign-in | NOBODY: 401, `do=confirm` case | NOBODY | Expected user state |
| user/api/notice.php | `resend` email send fails (outside email/SES down) | NOBODY: uncaught, `Standing::resendLink` | TICKET | Email service outage that stays down; the member can't get a link |
| user/api/notice.php | `review` with invalid/expired token | NOBODY: 404, `Standing::byToken` null | NOBODY | Expected; the page offers resend |
| user/api/notice.php | `review` without token or sign-in | NOBODY: 401, `do=review` case | NOBODY | Expected user state |
| user/api/notices.php | Bad kind or delivery value | NOBODY: 422, catch block | NOBODY | Expected user error |
| user/api/notices.php | DB error in `prefs`/`delivery`/`emailOn` (GET) | NOBODY: uncaught fatal | TICKET | Settings page down, system fault |
| user/api/notices.php | DB error in `setPref`/`setDelivery` | NOBODY: uncaught fatal | TICKET | Preference saves fail; system fault |
| user/api/notices.php | Missing CSRF | NOBODY: `Response::requireCsrf` | NOBODY | Expected client error |
| user/api/notices.php | Signed out | NOBODY: 401, line 14 | NOBODY | Expected user state |
| user/api/notices.php | Wrong method on POST | NOBODY: `Response::requireMethod` | NOBODY | Expected client error |
| user/api/notices.php | `Notices::ready` false (GET) | NOBODY: returned as `ready:false` | TICKET | System not ready is a fault, not a user error |
| user/api/people.php | Address Book table missing | NOBODY: 503, line 19 | TICKET | Unconfigured system fault that stays down |
| user/api/people.php | Connect/send/block etc. refused (`InvalidArgumentException`) | NOBODY: 422, catch block | NOBODY | Expected user error (blocked, not connected, etc.) |
| user/api/people.php | Consent or contacts DB read fails (`contact_check`) | NOBODY: uncaught | TICKET | System fault, not a user step |
| user/api/people.php | Contact save/add/update without consent | NOBODY: 428 `needs_consent` | PULSE | Person must activate the Address Book |
| user/api/people.php | Contacts tables not ready | NOBODY: 503, `contacts`/`contact_*` | TICKET | System fault that stays down |
| user/api/people.php | DB down for any action (messages, book) | NOBODY: uncaught fatal | ALARM | Members' messaging and Address Book stop; live harm |
| user/api/people.php | Groups tables not ready | NOBODY: 503, `groups` view | TICKET | System fault that stays down |
| user/api/people.php | Missing CSRF | NOBODY: `Response::requireCsrf` | NOBODY | Expected client error |
| user/api/people.php | Profile view for unavailable person | NOBODY: 422 via `InvalidArgumentException` | NOBODY | Expected user error |
| user/api/people.php | Signed out | NOBODY: 401, line 20 | NOBODY | Expected user state |
| user/api/people.php | Unknown action | NOBODY: 422, `bad_action` | NOBODY | Expected client error |
| user/api/people.php | Unknown view | NOBODY: 422, `bad_view` | NOBODY | Expected client error |
| user/api/people.php | `invite` email/SMS send fails | NOBODY: uncaught in `People::invite` | TICKET | Outside messaging down, stays down |
| user/api/people.php | `report_thread` filing fails (DB/other) | NOBODY: uncaught in `Reports::file` | TICKET | Reports can't be filed; system fault |
| user/api/people.php | `report_thread` reporting not switched on | NOBODY: 503, `Reports::ready` false | TICKET | System fault that stays down |
| user/api/post-media.php | DB error in `media`/`get` | NOBODY: uncaught fatal | ALARM | Member photos and videos stop loading; live harm |
| user/api/post-media.php | Local file missing for `serve` | NOBODY: falls through to 404 | TICKET | Broken storage; system fault |
| user/api/post-media.php | Media id not found | NOBODY: 404 via `$no()` | NOBODY | Expected user/client error |
| user/api/post-media.php | Post not visible to viewer | NOBODY: 404 via `$no()` | NOBODY | Expected; access refused |
| user/api/post-media.php | Posts not switched on | NOBODY: 404 via `$no()` | NOBODY | Intentional off; not a fault |
| user/api/post-media.php | R2 store down or signed link fails in `serve` | NOBODY: `serve` falls through to 404 | TICKET | Media store outage that stays down |
| user/api/post-media.php | Unposted media viewed by non-uploader | NOBODY: 404 via `$no()` | NOBODY | Expected; access refused |
| user/api/post-media.php | `Journeys::staffCan` DB error | NOBODY: uncaught fatal | TICKET | Staff review path broken; system fault |
| user/api/post-media.php | `held=1` by non-staff | NOBODY: 404 via `$no()` | NOBODY | Expected; access refused |
| user/api/posts.php | Any Throwable (e.g. DB down) | NOBODY: `error_log` then 500 | ALARM | Posts feed down; live harm to members. Database shutdown handler counted only if reached, not shown |
| user/api/posts.php | Bad body, audience, window (`InvalidArgumentException`) | NOBODY: 422, catch | NOBODY | Expected user error |
| user/api/posts.php | Human check required (RuntimeException 428) | NOBODY: 428 `human_check` | NOBODY | Shown inline to the person to answer now |
| user/api/posts.php | Missing CSRF | NOBODY: `Response::requireCsrf` | NOBODY | Expected client error |
| user/api/posts.php | Post not visible or deleted (GET `?id`) | NOBODY: 404 | NOBODY | Expected; post ended or not shared |
| user/api/posts.php | Posts not switched on | NOBODY: 503, line 21 | TICKET | Feature should be on; stays down |
| user/api/posts.php | Rate limited (RuntimeException 429) | NOBODY: 429 `too_many` | NOBODY | Expected; the person retries later |
| user/api/posts.php | Reports not ready on `report` | NOBODY: uncaught in `Reports::file` | TICKET | Reports can't be filed; system fault |
| user/api/posts.php | RuntimeException with other or zero code | NOBODY: 500 returned, not logged | TICKET | Unclassified system fault; stays down |
| user/api/posts.php | Signed out (write or viewer GET) | NOBODY: 401, `$need()` | NOBODY | Expected user state |
| user/api/posts.php | Unknown GET request | NOBODY: 400, line 46 | NOBODY | Expected client error |
| user/api/posts.php | Unknown POST action | NOBODY: 400, line 67 | NOBODY | Expected client error |
| user/api/profile.php | DB error on `Profile::save` (non-InvalidArgument) | NOBODY: uncaught fatal | TICKET | Saves fail; system fault, not member harm |
| user/api/profile.php | Invalid profile fields (`InvalidArgumentException`) | NOBODY: 422, catch | NOBODY | Expected user error |
| user/api/profile.php | Missing CSRF or wrong method | NOBODY: `requireCsrf` / `requireMethod` | NOBODY | Expected client error |
| user/api/profile.php | Signed out | NOBODY: 401, line 12 | NOBODY | Expected user state |
| user/api/profile.php | `Profile::get` DB error (GET) | NOBODY: uncaught fatal | TICKET | Profile page down; system fault |
| user/api/pulse-act.php | Block not applied (People::block fails) | NOBODY: Throwable → 500, `error_log` only | ALARM | Member may still be reached by blocked sender |
| user/api/pulse-act.php | Database::connection() fails | NOBODY: uncaught, outside the try, fatal | TICKET | System fault; no route reaches it |
| user/api/pulse-act.php | Forward email cap hit | NOBODY: RuntimeException → 429 | NOBODY | Expected limit |
| user/api/pulse-act.php | Forward email send fails (Mailer down) | NOBODY: Throwable → 500 | TICKET | Outside service down, stays down |
| user/api/pulse-act.php | Missing or bad CSRF token | NOBODY: `Response::requireCsrf()` | NOBODY | Expected user error |
| user/api/pulse-act.php | Not signed in | NOBODY: `Response::error(401)` at `$me === null` | NOBODY | Expected user state |
| user/api/pulse-act.php | Reply send fails (People::send / BizMessages) | NOBODY: Throwable → 500 | PULSE | Sender must resend; show the step |
| user/api/pulse-act.php | Report not reaching support inbox | NOBODY: Throwable → 500, `error_log` only | ALARM | Customer's harm report lost |
| user/api/pulse-act.php | Unknown `do` or bad input | NOBODY: InvalidArgumentException → 422 | NOBODY | Expected user error |
| user/api/pulse-msg.php | Bell query fails | NOBODY: Throwable → 500, `error_log` | TICKET | System fault |
| user/api/pulse-msg.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/pulse-msg.php | Message not found or not theirs | NOBODY: 404 | NOBODY | Expected user error |
| user/api/pulse-msg.php | Not signed in | NOBODY: `Response::error(401)` | NOBODY | Expected user state |
| user/api/pulse-msg.php | Notify::body or routeOf throws | NOBODY: Throwable → 500 | TICKET | System fault; message can't open |
| user/api/pulse-msg.php | Notify::ready false (bell silently empty) | NOBODY: swallowed, returns empty list | TICKET | Stays down, invisible to staff |
| user/api/pulse-msg.php | markRead fails | NOBODY: Throwable → 500 | NOBODY | Cosmetic; retry is harmless |
| user/api/pulse-views.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/pulse-views.php | Invalid name, filters, or someone else's view | NOBODY: InvalidArgumentException → 422 | NOBODY | Expected user error |
| user/api/pulse-views.php | Not signed in or missing CSRF | NOBODY: 401 / requireCsrf | NOBODY | Expected user error |
| user/api/pulse-views.php | PulseViews::ready false | NOBODY: returns `ready: false` to page | TICKET | Stays down, no one told |
| user/api/pulse-views.php | Save or delete DB error | NOBODY: Throwable → 500, `error_log` | TICKET | System fault |
| user/api/pulse.php | Any source (needs, stream, decorate) fails | NOBODY: Throwable → 500 "isn't available" | TICKET | Whole member Pulse down, only logged |
| user/api/pulse.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/pulse.php | Not signed in | NOBODY: 401 | NOBODY | Expected user state |
| user/api/push.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/push.php | Invalid subscription | NOBODY: InvalidArgumentException → 422 | NOBODY | Expected user error |
| user/api/push.php | Missing CSRF or unknown action | NOBODY: requireCsrf / 422 | NOBODY | Expected user error |
| user/api/push.php | Non-Runtime exception (e.g. PDOException) | NOBODY: not caught, uncaught fatal | TICKET | System fault |
| user/api/push.php | Push not set up (`WebPush::ready` false) | NOBODY: 503 to caller | TICKET | Stays down, no route |
| user/api/push.php | Push service down (WebPush RuntimeException) | NOBODY: 503, `error_log`; text says "Our team has been told" but no call made | TICKET | Claims a route that doesn't exist; system fault |
| user/api/qr.php | Database::connection() fails | NOBODY: uncaught, outside the try | TICKET | System fault |
| user/api/qr.php | Non-Runtime exception in list, create or stats | NOBODY: not caught, uncaught fatal | TICKET | System fault |
| user/api/qr.php | Not signed in, missing CSRF, or unknown action | NOBODY: requireAuth / requireCsrf / 400 | NOBODY | Expected user error |
| user/api/qr.php | QR codes not ready (`ShortCodes::ready` false) | NOBODY: 503 to caller | TICKET | Stays down, no route |
| user/api/qr.php | Validation or plan limit (RuntimeException) | NOBODY: 400 | NOBODY | Expected user error |
| user/api/referrals.php | DB error on pending/confirmed/sent query | NOBODY (uncaught PDOException; no alarm call) | TICKET | system fault; read-only dashboard, no money or member harm |
| user/api/referrals.php | not signed in | NOBODY (require_auth middleware) | NOBODY | expected auth refusal |
| user/api/referrals.php | wrong method (not GET) | NOBODY (Response::requireMethod) | NOBODY | expected user error |
| user/api/restore-account.php | CSRF token missing or bad | NOBODY (requireCsrf) | NOBODY | expected user error |
| user/api/restore-account.php | byToken or closing() DB error | NOBODY (uncaught PDOException) | TICKET | system fault; no harm yet |
| user/api/restore-account.php | confirmation email fails after deletion | NOBODY (AccountDeletion::mail, no alarm) | TICKET | system fault; the member gets no confirmation, no data harm |
| user/api/restore-account.php | deletion blocked (RuntimeException, 409) | NOBODY (Response::error 409) | NOBODY | expected block shown to the person |
| user/api/restore-account.php | expired link or account not closing | NOBODY (Response::error 403) | NOBODY | expected user error |
| user/api/restore-account.php | malformed JSON body | NOBODY (jsonBody) | NOBODY | expected user error |
| user/api/restore-account.php | restore() DB error (non-Runtime) | NOBODY (uncaught) | TICKET | system fault; account stays closed |
| user/api/restore-account.php | restore() refused (RuntimeException, 409) | NOBODY (Response::error 409) | NOBODY | shown to the person, who can retry |
| user/api/restore-account.php | run() DB error partway through deletion | NOBODY (uncaught; partial delete unhandled) | ALARM (trip) | member data half-deleted; the closing flow stops |
| user/api/restore-account.php | unknown action | NOBODY (Response::error 400) | NOBODY | expected user error |
| user/api/restore-account.php | wrong method (not POST) | NOBODY (requireMethod) | NOBODY | expected user error |
| user/api/saved-searches.php | 20-search limit reached | NOBODY (Response::error 422) | NOBODY | expected user error |
| user/api/saved-searches.php | CSRF missing or bad | NOBODY (requireCsrf) | NOBODY | expected user error |
| user/api/saved-searches.php | any DB error in try (Throwable) | NOBODY (error_log, then 500) | TICKET | system fault; the catch swallows it, so it never reaches the board |
| user/api/saved-searches.php | empty query on save | NOBODY (Response::error 422) | NOBODY | expected user error |
| user/api/saved-searches.php | migration table missing (503 not_configured) | NOBODY (Response::error 503) | TICKET | deploy fault that stays down until the migration runs |
| user/api/saved-searches.php | not signed in | NOBODY (Response::error 401) | NOBODY | expected auth refusal |
| user/api/saved-searches.php | unknown action | NOBODY (Response::error 422) | NOBODY | expected user error |
| user/api/saved-searches.php | wrong method on POST route | NOBODY (requireMethod) | NOBODY | expected user error |
| user/api/sign-ins.php | CSRF missing or bad | NOBODY (requireCsrf) | NOBODY | expected user error |
| user/api/sign-ins.php | malformed JSON body | NOBODY (jsonBody) | NOBODY | expected user error |
| user/api/sign-ins.php | not signed in | NOBODY (Auth::requireAuth) | NOBODY | expected auth refusal |
| user/api/sign-ins.php | unknown provider | NOBODY (Response::error 400) | NOBODY | expected user error |
| user/api/sign-ins.php | unlink() DB error | NOBODY (uncaught PDOException) | TICKET | system fault; the link stays as it was |
| user/api/sign-ins.php | wrong method (not POST) | NOBODY (requireMethod) | NOBODY | expected user error |
| user/api/staff-link.php | CSRF missing or bad | NOBODY (requireCsrf) | NOBODY | expected user error |
| user/api/staff-link.php | DB error (non-Runtime) in confirm or unlink | NOBODY (uncaught PDOException) | TICKET | system fault; the link is not changed |
| user/api/staff-link.php | bad or expired token, or unlink refused (RuntimeException) | NOBODY (Response::error 400 in catch) | NOBODY | expected user error |
| user/api/staff-link.php | malformed JSON body | NOBODY (jsonBody) | NOBODY | expected user error |
| user/api/staff-link.php | no unlink or confirm given | NOBODY (Response::error 400 default) | NOBODY | expected user error |
| user/api/staff-link.php | not signed in | NOBODY (Auth::requireAuth) | NOBODY | expected auth refusal |
| user/api/staff-link.php | staff account trying to link | NOBODY (Response::error 400) | NOBODY | expected user error |
| user/api/staff-link.php | wrong method (not POST) | NOBODY (requireMethod) | NOBODY | expected user error |
| user/dashboard.php | Business insights `Marketing::counts` throws | NOBODY (caught, empty array) | TICKET | Insights silently empty; fault stays down |
| user/dashboard.php | Business redirect with no entity id | NOBODY (`empty` guard) | NOBODY | Expected branch |
| user/dashboard.php | DB down: `Database::connection()` throws | NOBODY (uncaught; Database.php shutdown only if it reaches it) | ALARM (trip) | Member dashboard fails to load; live harm |
| user/dashboard.php | Email change send fails (outside mail service) | NOBODY (error shown to caller) | ALARM (trip) | Blocks email change and verification |
| user/dashboard.php | Entity metadata `json_decode` bad value | NOBODY (falls back to raw string) | NOBODY | Tolerated by design |
| user/dashboard.php | Fetch hangs (no timeout) | NOBODY | TICKET | Stuck UI; system fault |
| user/dashboard.php | Iframe embeds (market, domains, journeys) fail | NOBODY (no handler) | TICKET | Fault stays down; no money or page lost |
| user/dashboard.php | Not logged in (`Auth::currentUser()` null) | NOBODY (redirect to /login.php) | NOBODY | Expected; no fault |
| user/dashboard.php | Places hubs fetch fails | NOBODY (`.catch` empty) | TICKET | Region picker empty; fault stays down |
| user/dashboard.php | Places save / load fails | NOBODY (message shown) | NOBODY | Shown to user; expected retry |
| user/dashboard.php | Preview/business bo queries throw | NOBODY (caught, `{}`) | TICKET | Summary card silently blank |
| user/dashboard.php | Referrals / marketing / consent / team API down | NOBODY (message shown) | TICKET | Persistent fault; user sees error |
| user/dashboard.php | Session API (`/api/auth/session.php`) fails on init | NOBODY (unhandled promise) | TICKET | CSRF missing; forms break; fault stays down |
| user/dashboard.php | Staff unlink / Connect or Disconnect fails | NOBODY (`TvAsk.say`) | NOBODY | Shown to user; expected retry |
| user/dashboard.php | Wrong current password / bad email code | NOBODY (message shown) | NOBODY | Expected user error |
| user/dashboard.php | `Community::mine` throws | NOBODY (uncaught) | TICKET | Groups section only; fault stays down |
| user/dashboard.php | `Gallery::sync/items/albums` throws | NOBODY (caught, `error_log`) | TICKET | Gallery degrades; fault stays down |
| user/dashboard.php | `Links::tableExists` / `needsOpenNotice` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 for every member |
| user/dashboard.php | `ListingActions` / `PlatformCounts` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 in the business view |
| user/dashboard.php | `MemberPosts::ready/defaultAudience` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 for members |
| user/dashboard.php | `MemberProfile::ready/get` throws | NOBODY (uncaught) | ALARM (trip) | Profile section breaks the page |
| user/dashboard.php | `Roles::current` / `Roles::contexts` throw | NOBODY (uncaught) | ALARM (trip) | Page 500 |
| user/dashboard.php | `Roles::staffLogin` throws | NOBODY (uncaught) | ALARM (trip) | Page 500 on every visit |
| user/dashboard.php | `admin_access` COUNT query fails | NOBODY (uncaught `query`) | ALARM (trip) | Page 500; blocks the member's account |
| user/dashboard.php | `admin_access` user check fails | NOBODY (uncaught `prepare/execute`) | ALARM (trip) | Page 500; blocks the member's account |
| user/dashboard.php | `listing_access` count fails | NOBODY (try/catch sets false) | TICKET | Swallowed; wrong role label stays down |
| user/dashboard.php | `tv_biz_rail` / business portal require fails | NOBODY (uncaught) | ALARM (trip) | Business page 500 |
| user/dashboard.php | `tv_pulse_head` / `tv_pulse_list` render throws | NOBODY (uncaught) | ALARM (trip) | Dashboard default view 500 |
| user/dashboard.php | context-switcher `tv_acting_bar` throws | NOBODY (caught, `error_log`) | TICKET | Header degraded; system fault stays down |
| user/delete-account.php | Blockers exist | NOBODY: list shown to user (`$blocks`) | NOBODY | The user's own step, already shown on page; not a system fault |
| user/delete-account.php | DB connection fails | NOBODY: uncaught at `Database::connection()`; Database.php shutdown only if its failure path reaches it | ALARM | Site-wide DB outage; trip |
| user/delete-account.php | Deletion fails partway (server side, not in this file) | NOBODY: not visible in this file; route unknown in AccountDeletion.php | ALARM | Half-deleted account is privacy and data harm; trip |
| user/delete-account.php | Not signed in | NOBODY: redirect to login (`Auth::currentUser()` null) | NOBODY | Expected |
| user/delete-account.php | Session older than 15 min | NOBODY: sign-in button shown | NOBODY | Expected |
| user/delete-account.php | `/api/auth/session.php` down or network error | NOBODY: catch sets "Something went wrong" | TICKET | Endpoint down is a system fault; user offline stays NOBODY |
| user/delete-account.php | `/user/api/delete-account.php` returns `ok:false` (wrong confirm, etc.) | NOBODY: message in `#da-status` | NOBODY | Expected user error |
| user/delete-account.php | `AccountDeletion::blockers()` or `summary()` throws | NOBODY: uncaught, page 500 | TICKET | System fault that stays down |
| user/domains/index.php | Not signed in | NOBODY: redirect (302) | NOBODY | Expected |
| user/domains/index.php | Registrar API down, renewal dates unavailable (inside domains-view, not attached) | NOBODY: route not in attached files | ALARM | Money at risk if a domain lapses; trip |
| user/domains/index.php | `tv_domains_view()` throws (DB, wallet read) | NOBODY: uncaught, page 500 | TICKET | System fault that stays down |
| user/domains/index.php | `tv_page_start` / `tv_go_head` / page-shell error | NOBODY: uncaught | TICKET | Shared UI fault stays down |
| user/experiences/index.php | CSRF mismatch (`hash_equals`) | NOBODY: InvalidArgumentException, message shown | NOBODY | Expected (stale session) |
| user/experiences/index.php | Edit of an experience not theirs or unknown id | NOBODY: `$edit` set to null silently | NOBODY | Expected; no harm |
| user/experiences/index.php | Journeys query fails | NOBODY: `catch (Throwable) {}` swallows; picker silently empty | TICKET | Silent loss of a feature; must be seen |
| user/experiences/index.php | Listing or place lookup prepare/execute fails (`pickedL` loop) | NOBODY: uncaught | TICKET | System fault that stays down |
| user/experiences/index.php | Not signed in | NOBODY: redirect (302) | NOBODY | Expected |
| user/experiences/index.php | Place not picked from list | NOBODY: `TvAsk.say` prompt | NOBODY | Expected user error |
| user/experiences/index.php | Under 18, or age gate not confirmed | NOBODY: InvalidArgumentException, message shown | NOBODY | Expected user error |
| user/experiences/index.php | `/api/journeys.php` autocomplete fails (place or listings) | NOBODY: client `.catch(function () {})` swallows | TICKET | Member can't finish posting; system fault |
| user/experiences/index.php | `Experiences::get()`, `links()`, `mine()` DB error | NOBODY: uncaught | TICKET | System fault that stays down |
| user/experiences/index.php | `Experiences::ready()` false (migration not applied) | NOBODY: message "not switched on yet" only | TICKET | Feature down until fixed; system fault |
| user/experiences/index.php | `Experiences::ready()` or `staffCan()` throws | NOBODY: uncaught | TICKET | System fault that stays down |
| user/experiences/index.php | `Experiences::remove()` non-owner or non-deletable (non-InvalidArgument throw) | NOBODY: uncaught | NOBODY | Expected refusal; TICKET if unexpected exception |
| user/experiences/index.php | `Experiences::save()` DB or other exception | NOBODY: not caught (only InvalidArgumentException caught), page 500 | TICKET | System fault that stays down; ALARM if DB outage |
| user/experiences/index.php | `Experiences::save()` bad input | NOBODY: InvalidArgumentException, form re-shown | NOBODY | Expected user error |
| user/experiences/index.php | `tv-ai-assist.js` missing or fails to load | NOBODY: `@filemtime` suppressed, `if (window.TvAi)` guard | TICKET | Missing asset is a system fault |
| user/journeys/compose.php | AI Assist script fails to load | NOBODY: script tag fails silently | NOBODY | non-critical UI |
| user/journeys/compose.php | CSRF / expired session on POST | NOBODY: InvalidArgumentException shown in `$errors` | NOBODY | expected user error |
| user/journeys/compose.php | Editorial publish not allowed (no publish role) | NOBODY: `$canPublish` false, button text changes | NOBODY | expected |
| user/journeys/compose.php | Invalid input on save (title missing, etc.) | NOBODY: `catch (InvalidArgumentException)` re-renders form | NOBODY | expected user error |
| user/journeys/compose.php | Journey id not found | NOBODY: HTTP 404 (`Journeys::get`) | NOBODY | expected |
| user/journeys/compose.php | Journey read DB error (`Journeys::get`, `canEdit`) | NOBODY: uncaught exception | TICKET | system fault, stays down |
| user/journeys/compose.php | Journeys not ready (migration not run) | NOBODY: redirect to /user/journeys/ (`Journeys::ready` check) | TICKET | system fault that stays down |
| user/journeys/compose.php | Leaflet map CDN fails (client) | NOBODY: no handler, map stays hidden | NOBODY | non-critical UI |
| user/journeys/compose.php | Listing-name lookup DB error (`SELECT FROM entities`) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/compose.php | Not a contributor / not staff | NOBODY: redirect (`Journeys::contributor`) | NOBODY | expected access rule |
| user/journeys/compose.php | Not signed in | NOBODY: redirect to login (`Auth::currentUserId`) | NOBODY | expected |
| user/journeys/compose.php | Photo tag update DB error (`updatePhoto`, `removePhoto`) | NOBODY: uncaught from inner loop | TICKET | system fault, stays down |
| user/journeys/compose.php | Photo tag update refused (`updatePhoto`) | NOBODY: caught into `$errors` | NOBODY | expected user error |
| user/journeys/compose.php | Photo upload fails (TvUpload, client side) | NOBODY: `TvAsk.say` message, photos stay picked | NOBODY | expected user retry |
| user/journeys/compose.php | Place/listing/co-author type-ahead API down (client) | NOBODY: `.catch` swallowed in places lookup | NOBODY | non-critical UI |
| user/journeys/compose.php | Save DB error (`Journeys::save`, non-InvalidArgument) | NOBODY: uncaught; outer catch misses it | TICKET | system fault, stays down |
| user/journeys/compose.php | Save fetch network error (client) | NOBODY: `.catch` shows message, buttons re-enabled | NOBODY | client-side, user retries |
| user/journeys/index.php | Become: DB or AgeGate/MemberVerification error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/index.php | Become: age / verify / bio invalid | NOBODY: InvalidArgumentException → `$msg` | NOBODY | expected user error |
| user/journeys/index.php | CSRF expired on POST | NOBODY: `$msg` shown | NOBODY | expected |
| user/journeys/index.php | Co-author invite accept/decline DB error (`Journeys::respond`) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/index.php | Delete journey not owned / refused | NOBODY: `$msg` shown | NOBODY | expected |
| user/journeys/index.php | Invites / mine / blockers DB error on render | NOBODY: uncaught | TICKET | system fault, stays down |
| user/journeys/index.php | Journeys not ready | NOBODY: page text "not switched on yet" | TICKET | system fault, stays down |
| user/journeys/index.php | Not signed in | NOBODY: redirect to login | NOBODY | expected |
| user/market/index.php | Market not ready (db update not run) | NOBODY: "opens once its database update has run" text | TICKET | system fault, stays down |
| user/market/index.php | Not signed in | NOBODY: redirect to login | NOBODY | expected |
| user/market/index.php | Photo upload fails (TvUpload, market_photo) | NOBODY: file input cleared, no message | NOBODY | expected user retry |
| user/market/index.php | Post / act / payhow fetch fails (client) | NOBODY: `TvAsk.say` bad message, button re-enabled | NOBODY | user retries |
| user/market/index.php | Post refused (cap reached, under 18, bad fields) | NOBODY: `TvAsk.say` message | NOBODY | expected |
| user/market/index.php | Test post by non-staff / isStaff error | NOBODY: test box hidden | NOBODY | expected |
| user/market/index.php | `Market::mine` / `buying` / `outCount` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/market/index.php | `Market::setting('person_cap')` missing → cap 0 (blocks all posting) | NOBODY: silent, Post button greyed | TICKET | silent fault stops every seller |
| user/market/index.php | `MarketCheckout::forBuyer` / cartCount error (business orders) | NOBODY: uncaught; file-exists guard only | TICKET | money-related, stays down |
| user/market/index.php | `MarketOffers` read DB error (forUser, waiting, openCounts) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/notice.php | "I'll follow these steps" confirm fails (POST notice.php) | NOBODY: `msg.textContent` only | ALARM | member's enforcement clock keeps running, access could be revoked wrongly |
| user/notice.php | Invalid or stale token | NOBODY: "link isn't valid any more" | NOBODY | expected |
| user/notice.php | Resend review link email fails / outage | NOBODY: generic message | TICKET | email outage stays down |
| user/notice.php | Review request fails | NOBODY: message shown | PULSE | member's step not recorded, must retry |
| user/notice.php | Session/csrf fetch fails (client) | NOBODY: error message from `post()` | NOBODY | user retries |
| user/notice.php | Standing not ready | NOBODY: "There's nothing here yet" | TICKET | system fault, stays down |
| user/notice.php | `Standing::byToken` / `current` / `history` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/orders.php | Email verified check DB error | NOBODY: caught, returns false silently | TICKET | silent fault hides artwork |
| user/orders.php | Reorder: `askReorder` / `Collateral::get` DB error | NOBODY: error_log, generic flash | TICKET | client request lost, stays down |
| user/orders.php | Reorder: not your piece / CSRF expired | NOBODY: RuntimeException → flash message | NOBODY | expected |
| user/orders.php | Reorder: piece not found (`$c` null) | NOBODY: TypeError caught, logged, generic flash | NOBODY | rare, logged; retry works |
| user/orders.php | `ClientOrders::forMember` DB error | NOBODY: uncaught | TICKET | member's orders invisible, stays down |
| user/orders.php | `Collateral::forClient` / `files` error | NOBODY: uncaught or empty | TICKET | system fault, stays down |
| user/post.php | MemberPosts not ready | NOBODY: page renders empty target | TICKET | system fault, stays down |
| user/post.php | Not visible to viewer (`canSee` false) | NOBODY: shows "Post" | NOBODY | expected |
| user/post.php | `MemberPosts::get` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/post.php | `People::user` error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/post.php | tv-moments.js fails to load (client) | NOBODY: "Loading…" stays | NOBODY | non-critical UI |
| user/profile.php | Block / unblock / disconnect POST fails (people.php) | NOBODY: `msg.textContent` only | ALARM | block not applied: safety harm |
| user/profile.php | Blocked check DB error (`People::blocked`) | NOBODY: uncaught, blocked viewer may see profile | ALARM | safety: a blocked person can see the profile |
| user/profile.php | Channel fill fails (`fillChannel`) | NOBODY: error_log only | TICKET | repeats silently, stays down |
| user/profile.php | Connect / request contact POST fails | NOBODY: message shown | NOBODY | expected, user retries |
| user/profile.php | Gallery / albums read DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | Hero media read error (`HeroMedia::slides`) | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | Journeys::cardsFor DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | Privacy setting read fails (`People::settings`) → private profile shown open | NOBODY: photos and details shown | ALARM | privacy leak to non-connections |
| user/profile.php | Profile tables missing (`tableExists` false) | NOBODY: "Profile not found" | TICKET | system fault, stays down |
| user/profile.php | Snap / link-button script fails to load | NOBODY: no handler | NOBODY | non-critical UI |
| user/profile.php | Team badge query error | NOBODY: caught Throwable, silent | TICKET | silent fault, no badge |
| user/profile.php | Verified badge check DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/profile.php | `MemberProfile::public` / `get` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/restore-account.php | "Delete it now" fails or accidental | NOBODY: confirm gate, then status text | NOBODY | expected, member chose it |
| user/restore-account.php | Closing record DB error (`byToken`, `closing`) | NOBODY: uncaught or "link expired" text | TICKET | system fault, stays down |
| user/restore-account.php | Expired or invalid token | NOBODY: "link has expired" | NOBODY | expected |
| user/restore-account.php | Restore POST fails while deletion proceeds | NOBODY: status text only | ALARM | member's account could be deleted for good |
| user/restore-account.php | Session fetch fails (client) | NOBODY: "Something went wrong" text | NOBODY | user retries |
| user/staff-link.php | Link POST fails (server error) | NOBODY: TvAsk message | TICKET | server fault stays down |
| user/staff-link.php | Link POST refused by server (a wrong link) | NOBODY: TvAsk message | NOBODY | expected |
| user/staff-link.php | Link expired or wrong account | NOBODY: explanatory text | NOBODY | expected |
| user/staff-link.php | Not signed in | NOBODY: redirect to login | NOBODY | expected |
| user/staff-link.php | `StaffLogin::isStaffUser` / `memberLinkFor` DB error | NOBODY: uncaught or "link has expired" | TICKET | system fault, stays down |
| user/transfer.php | Accept/decline refused (RuntimeException) | NOBODY: `$err` shown | NOBODY | expected |
| user/transfer.php | Request expired or cancelled | NOBODY: status text | NOBODY | expected |
| user/transfer.php | `Billing::current` fails (plan text omitted) | NOBODY: caught, plan line missing | TICKET | consent text incomplete, silent |
| user/transfer.php | `Roles::setCurrent` fails after accept | NOBODY: caught, silent | TICKET | silent fault, role not switched |
| user/transfer.php | `Team::transfer` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/trips/index.php | Not signed in (guest) | NOBODY: device trip shown by JS | NOBODY | expected |
| user/trips/index.php | Remove stop / rename / delete / put back POST fails | NOBODY: `TvAsk.say` message, busy reset | NOBODY | user retries |
| user/trips/index.php | Trips not ready | NOBODY: "Trips arrive with the next site update" text | TICKET | system fault, stays down |
| user/trips/index.php | Undo after remove fails | NOBODY: `TvAsk.say` message | NOBODY | user retries |
| user/trips/index.php | `Trips::mine` DB error | NOBODY: uncaught | TICKET | system fault, stays down |
| user/trips/index.php | `Trips::stops` DB error for one trip | NOBODY: uncaught | TICKET | system fault, stays down |
| user/trips/trip.php | Delete trip fails | NOBODY: `TvAsk.say` message | NOBODY | user retries |
| user/trips/trip.php | Guide author lookup (`People::user`) error | NOBODY: falls back to "A contributor" | TICKET | silent fault |
| user/trips/trip.php | Guide held for word check | NOBODY: `TvAsk.say` held message | PULSE | author must edit and republish |
| user/trips/trip.php | Guide not found or withdrawn | NOBODY: HTTP 404 "Guide not found" | NOBODY | expected |
| user/trips/trip.php | JourneyPlan lookup error | NOBODY: caught Throwable, silent | TICKET | silent fault, no suggestions |
| user/trips/trip.php | Map (Leaflet CDN) fails to load | NOBODY: message in map box, list still shown | NOBODY | non-critical UI |
| user/trips/trip.php | Not owned / not signed in on own page | NOBODY: redirect or 404 | NOBODY | expected |
| user/trips/trip.php | Publish / withdraw / share / stop-edit POST fails | NOBODY: `TvAsk.say` message | NOBODY | user retries |
| user/trips/trip.php | Share link not revoked when owner turns it off | NOBODY: link still opens | ALARM | owner's privacy choice not applied |
| user/trips/trip.php | Shared view shows a private place (`private` flag missing) | NOBODY: stop shown publicly | ALARM | privacy leak to link holders |
| user/trips/trip.php | `Trips::guide` / `byToken` DB error | NOBODY: 404-style "not shared" page | TICKET | system fault shown as missing |
| user/trips/trip.php | `Trips::plan` / `Hours` error | NOBODY: uncaught | TICKET | system fault, stays down |
| vendor.php | Vendors::byLink or workOrders throws | NOBODY: uncaught fatal | TICKET | vendor page down, system fault |
| vendor.php | link expired or request limit reached | NOBODY: message shown | NOBODY | expected user error |
| vendor.php | new-link email fails | NOBODY: error_log, shown as generic | TICKET | vendor cannot get link, stays down |
| verify-email.php | expired or used token | NOBODY: fail() message shown | NOBODY | expected user error |
| verify-email.php | verify-email API fails (fetch catch) | NOBODY: fail() message shown | TICKET | verification blocked for users, stays down |
| verify-listing.php | VerifyRequests::open throws | NOBODY: uncaught fatal | TICKET | admin verify link broken, stays down |
| verify-listing.php | decide DB write fails | NOBODY: not caught (not InvalidArgument); fatal | TICKET | verification lost, admin must retry |
| verify-listing.php | decide with bad or expired token | NOBODY: InvalidArgumentException shown | NOBODY | expected user error |
| wo.php | CSRF expired on POST | NOBODY: message shown | NOBODY | expected user error |
| wo.php | WorkOrders::byToken or DB fails | NOBODY: uncaught fatal | ALARM | vendor work order unreachable, production stops |
| wo.php | expired link or closed order | NOBODY: message and help box shown | NOBODY | expected user error |
| wo.php | file download (Store::redirect) fails | NOBODY: 404 text shown | TICKET | file missing, stays down |
| wo.php | renewLink email fails | NOBODY: error_log, generic message | TICKET | vendor cannot get new link |
| wo.php | vendorMove DB failure | NOBODY: error_log, generic message | ALARM | vendor accept/ship state lost, production flow |
