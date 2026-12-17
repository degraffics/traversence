# #2109 Incident inventory (Batch msgbatch_016UKy98XpwcFfhhpBDRDoQG, Haiku, $0.12)

Pages and endpoints with rows: 305 of 341 · failure modes: 1468

| route | today | proposed |
|---|---|---|
| ALARM | 2 | 218 |
| TICKET | 1 | 627 |
| PULSE | 1 | 45 |
| NOBODY | 1462 | 576 |
| ? | 2 | 2 |

## Verified by code (CEO, 2026-12-17)

The batch read each file alone, so it missed one central route. `app/lib/Database.php`'s shutdown hook sends a 5xx or fatal error to `ControlSensor::note`. On the three critical duties' paths (search, sign-in, payments: `ControlSensor::PARTS`), 3 or more server errors in 5 minutes raise an ALARM. That covers about 94 rows below (file cells are short names, so this count is approximate) on those paths: their server-error modes are ALARM today, not NOBODY. Server errors on every other path are noted nowhere, and their handled failures (caught, logged, returned as JSON) reach no one, which this inventory's NOBODY count reflects.

## Gaps: no one hears today, should be routed (888)

| file | failure mode | today | proposed | why |
|---|---|---|---|---|
| how-guides.php | HowGuides::save/refresh throws other Throwable (DB error) | NOBODY (uncaught; no catch for non-InvalidArgument, request 500s) | TICKET | system fault that stays down |
| how-guides.php | Database::connection() fails | NOBODY (uncaught fatal) | ALARM | site-wide DB outage, trip |
| identities.php | Identity::buildKind throws during batch (DB error) | NOBODY (JSON `{error}` only from uncaught path; fetch shows "Stopped") | TICKET | build job failing and staying down |
| identities.php | Identity::know throws non-InvalidArgument | NOBODY (uncaught, 500) | TICKET | system fault |
| identities.php | Identity::build / IdentityJobs::look throws | NOBODY (uncaught) | TICKET | system fault |
| identities.php | Found-search SQL fails (line `error_log('identities search…')`) | NOBODY (logged, empty results) | TICKET | fault that stays down, logged only |
| identities.php | Lists query fails (line `error_log('admin/identities.php…')`) | NOBODY (logged, lists blank) | TICKET | fault that stays down, logged only |
| identities.php | SourceIndex::about throws in card | NOBODY (uncaught) | TICKET | system fault |
| index.php | router.php missing/fails | NOBODY (uncaught) | ALARM | whole admin dashboard down |
| insights.php | PlatformCounts::ready false | NOBODY (inline notice) | TICKET | tracking table missing, stays down |
| insights.php | PlatformCounts / ListingActions query throws | NOBODY (uncaught on most queries) | TICKET | system fault |
| insights.php | Admin counts tv_admin_counts throws | NOBODY (`catch (Throwable) { return; }`) | TICKET | menu count failing, stays down |
| insights.php | Search-term held/SQL throws | NOBODY (uncaught) | TICKET | system fault |
| journeys.php | Journeys::ready/managed false (needsSql) | NOBODY (inline notice) | TICKET | migration missing, stays down |
| journeys.php | Journeys::setEditorial/setHidden/remove throws non-InvalidArgument | NOBODY (uncaught, 500) | TICKET | system fault |
| journeys.php | Trips::hideGuide throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| landmarks.php | Landmarks::ready false | NOBODY (503 "Not set up yet") | TICKET | migration missing, stays down |
| landmarks.php | Landmarks::review/add throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| landmarks.php | SearchIndex::refreshLandmark throws | NOBODY (`error_log('landmarks reindex')`, swallowed) | TICKET | search index stale, stays down |
| landmarks.php | Landmarks::queue/counts query fails | NOBODY (uncaught) | TICKET | system fault |
| listing-add.php | AddBusiness::duplicates/create throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| listing-add.php | IdentityJobs::look throws | NOBODY (`error_log('listing-add look')`, listing still added) | TICKET | crawler job fault that stays down |
| listing-edit.php | setSuppressed / entity_metadata write / Aliases::set throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| listing-edit.php | ListingCategories::set throws | NOBODY (uncaught) | TICKET | system fault |
| listing-edit.php | Nexus API / SearchIndex reindex throws | NOBODY (`catch (Throwable) {}` swallowed) | TICKET | search not updated, stays down |
| listing-intake.php | Review API review.php throws non-validation | NOBODY (shows error beside buttons) | TICKET | system fault that stays down |
| listing-intake.php | Clusters API throws | NOBODY (shown in panel) | TICKET | system fault |
| listing-new.php | Suggestion emailed / AddBusiness::fromSuggestion throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| listing-new.php | Duplicate check throws | NOBODY (uncaught) | TICKET | system fault |
| listings.php | tv_admin_counts throws | NOBODY (`catch (Throwable) {}`, counts zero) | TICKET | overview counts wrong, stays down |
| listings.php | $q() count queries fail | NOBODY (`catch (Throwable) { return 0; }`) | TICKET | stays down, silent zeros |
| listings.php | AutoImport::exhausted throws / crawler_raw_index read | NOBODY (`catch (Throwable) {}`) | TICKET | crawler backlog unknown, stays down |
| listings.php | Embedded tool iframe fails to load | NOBODY (browser only) | TICKET | tool down, stays down |
| login.php | StaffLogin not ready | NOBODY (renders "Run migration" text) | TICKET | migration missing, stays down |
| login.php | Staff login backend throws non-RuntimeException (DB, mail) | NOBODY (`error_log('staff login')`, generic message) | ALARM | staff cannot sign in, trip |
| login.php | Help request (StaffMailHelp) fails | NOBODY (error shown) | PULSE | a person must answer the owners' case |
| login.php | Code email not delivered | NOBODY (resend offered) | PULSE | a staff member needs a new way in |
| logs.php | Log query fails (`catch (Throwable) {}`) | NOBODY (shows "Nothing logged") | TICKET | audit log unreadable, stays down |
| manifest.php | Orders/Shipments query throws | NOBODY (uncaught, 500) | TICKET | shipping papers unavailable, stays down |
| nations.php | Nations::ready false | NOBODY (503 "Run migration") | TICKET | migration missing, stays down |
| nations.php | Nations::save throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| nations.php | Open-places query (PDOException) | NOBODY (`catch (PDOException) {}`, counts absent) | TICKET | silent, stays down |
| nexus.php | Database::connection() throws | NOBODY (uncaught, no call wraps it) | ALARM | Site-wide DB outage stops the page |
| nexus.php | Nexus::ready false (migration not run) | NOBODY (shows text at page level) | TICKET | System fault, stays down until migration runs |
| nexus.php | Nexus::create/link throws non-InvalidArgument (DB) | NOBODY (uncaught by the catch) | TICKET | System fault in a write that stays down |
| nexus.php | Nexus::get/members/suggestions DB error | NOBODY (uncaught) | ALARM | Breaks the page for admins; live harm low, so trip only if it stops a flow: keep NOBODY-to-TICKET; choose TICKET |
| nexus.php | tv_crawler_require_admin / IntakeStager::existingListing fails | NOBODY (uncaught) | TICKET | System fault that stays down |
| order.php | Database::connection() throws | NOBODY (uncaught) | ALARM | Site-wide DB outage; stops checkout admin and payments |
| order.php | Orders::ready false | NOBODY (page text only) | TICKET | System fault until migration runs |
| order.php | Orders::requestRefund/refund/fix throws (DB or QB) | NOBODY (catch Throwable, flash only) | ALARM | Money path failing; trip if it stops refunds |
| order.php | QuickBooksPay::paid / ClientOrders::fromQuickBooks outside service down | NOBODY (caught, flash text) | ALARM | Outside service down blocks payment checks: live money harm |
| order.php | Cancel of work order WorkOrders::cancel throws | NOBODY (caught, appended to message) | TICKET | Vendor not told; system fault that stays down |
| order.php | Chargeback/cancel DB error | NOBODY (caught, flash) | ALARM | Money record may be wrong |
| order.php | QrIssue::issueShort fails while rendering codes | NOBODY (uncaught in render) | TICKET | System fault; codes display broken |
| people.php | Database::connection() / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| people.php | Standing::tick / Standing::board throws | NOBODY (uncaught; tv_admin_counts wrapped) | TICKET | System fault in notices |
| people.php | Standing action (warn/revoke) DB error | NOBODY (JSON error to client) | ALARM | Access revocation may not apply |
| people.php | Team roles fetch (/user/api/context.php) fails | NOBODY (shows text in team box) | TICKET | System fault that stays down |
| products.php | Database::connection() throws | NOBODY (uncaught) | ALARM | Site-wide outage; blocks client orders |
| products.php | Products::ready false | NOBODY (page text) | TICKET | Migration not run; stays down |
| products.php | Products::save PDOException (not RuntimeException) | NOBODY (uncaught; 500) | TICKET | System fault in a write |
| promotions.php | Database::connection() throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| promotions.php | Promotions::issueGoCode / kitMakeCodes fails (DB or QR) | NOBODY (caught; error_log for PDO, flash) | TICKET | Code issuance broken and stays down |
| promotions.php | kitGrantTrial (Billing) fails | NOBODY (caught, flash) | ALARM | Trial/billing money path |
| promotions.php | Kit leave page: PNG/QR generation fails | NOBODY (empty image silently) | TICKET | Printable claim QR missing; system fault |
| promotions.php | CSV export: leadCodes DB error | NOBODY (uncaught, partial CSV) | TICKET | System fault in export |
| quickbooks.php | Database::connection() / tv_crawler_require_admin fails | NOBODY (uncaught) | ALARM | Site-wide outage; payments admin dead |
| quickbooks.php | QuickBooksPay::connect fails (OAuth callback) | NOBODY (caught, flash) | ALARM | Buying can't open; live money harm |
| quickbooks.php | QuickBooksPay::stillConnected / disconnect throws | NOBODY (caught, flash) | ALARM | Connection state uncertain; money path |
| quickbooks.php | Order-count query fails | NOBODY (error_log only, shows zeros) | TICKET | Health numbers wrong; system fault |
| quickbooks.php | Log file unreadable | NOBODY (silent "No calls logged") | TICKET | Health check blind; system fault |
| quickbooks.php | QuickBooksPay::setMode throws | NOBODY (caught, flash) | ALARM | Mode switch can change live checkout |
| rebuild.php | tv_crawler_require_admin / Database throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| rebuild.php | Website read (crawler) outside site down or timeout | NOBODY (API error shown to person via JS) | TICKET | Outside source down that stays down |
| rebuild.php | Apply plan DB error mid-way | NOBODY (error shown, partial state) | TICKET | System fault; partial apply needs undo |
| recreation.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| recreation.php | RecBulk::ready false | NOBODY (page text) | TICKET | Migration not run; stays down |
| recreation.php | RecBulk::setHidden DB error | NOBODY (uncaught after POST) | TICKET | Hidden place may stay visible; system fault |
| reports.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| reports.php | Reports::open DB error | NOBODY (uncaught) | TICKET | System fault in moderation queue |
| reports.php | Reports::decide DB error (remove/restore) | NOBODY (uncaught; not InvalidArgument) | ALARM | Harmful post may stay live; live harm |
| reports.php | Reports::ready / Community::ready false | NOBODY (page text) | TICKET | Migration not run |
| resource-guides.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| resource-guides.php | ResourceGuides::check fails (outside source down, timeout) | NOBODY (flash "not found") | TICKET | Outside service down; entries stay hidden |
| resource-guides.php | saveEntry / saveGuide DB error | NOBODY (caught Throwable, flash, error_log) | TICKET | System fault in write |
| resource-guides.php | Situations query fails | NOBODY (swallowed by empty catch) | TICKET | Silent failure hides situation tags |
| review-item.php | Database / IntakeStager::oneRow throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| review-item.php | AutoImport::evaluate throws | NOBODY (uncaught) | TICKET | System fault in review |
| review-item.php | Identity::card / fromIntake throws | NOBODY (uncaught) | TICKET | System fault in what-we-know panel |
| review-item.php | freshMatch throws | NOBODY (swallowed by catch) | TICKET | Duplicate check silently skipped; system fault |
| review-item.php | Approve or fillGaps DB error (non-InvalidArgument) | NOBODY (uncaught) | ALARM | Listing write failed; review queue stalls |
| review-item.php | Reject DB error | NOBODY (uncaught) | TICKET | System fault in write |
| router.php | Database::connection / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage; all admin down |
| router.php | Workflow::seed fails | NOBODY (uncaught) | TICKET | System fault that stays down |
| router.php | tv_admin_board_light fails | NOBODY (swallowed, returns '') | TICKET | Board light silently missing; system fault |
| router.php | Item page require fails (missing file) | NOBODY (fatal) | TICKET | System fault |
| safety.php | Database / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| safety.php | tv_admin_counts fails | NOBODY (swallowed) | TICKET | Badge counts silently zero |
| safety.php | Standing::tick / board DB error | NOBODY (uncaught) | TICKET | Notices and reviews not shown; system fault |
| safety.php | Decide (lift/uphold) API fails | NOBODY (TvAsk message only) | ALARM | Lift of a revocation may not apply |
| sales.php | Database / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| sales.php | Sales::ready false | NOBODY (page text) | TICKET | Migration not run |
| sales.php | Sales::funnel DB error | NOBODY (uncaught) | TICKET | System fault in dashboard |
| sales.php | Sales::log / invite save fails (API) | NOBODY (error text to staff) | TICKET | Logged follow-up lost; system fault |
| sales.php | Claim invite email send fails (outside mail) | NOBODY (API error to staff) | ALARM | Outside mail service down blocks claim invites |
| sales.php | Card scanner or StaffLogin throws | NOBODY (uncaught) | TICKET | System fault in tool |
| sales.php | BUSINESS_POSTAL_ADDRESS missing | NOBODY (text note) | TICKET | Config fault blocks email sends |
| search-demand.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| search-demand.php | SearchDemand::funnel / lacking DB error | NOBODY (uncaught) | TICKET | System fault in report |
| search-demand.php | CrawlTargets::queue DB error | NOBODY (uncaught after POST) | TICKET | Crawler target not queued |
| search-demand.php | Migration not run | NOBODY (page text) | TICKET | Stays down until migration |
| search-index.php | Batch build fails (DB or code) | NOBODY (Response 500 to page, error_log) | TICKET | Search index stays stale; system fault |
| search-index.php | Database connection throws | NOBODY (uncaught) | ALARM | Site-wide outage; search dies |
| search-index.php | Migration not run | NOBODY (JSON/text) | TICKET | Stays down until migration |
| search-learning.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| search-learning.php | Learning::run throws (outside sources, time limit) | NOBODY (caught, flash) | TICKET | Scoring stalls; system fault |
| search-learning.php | Learning::adminSet fails | NOBODY (caught, flash) | TICKET | Hold not saved; system fault |
| search-learning.php | q1 queries fail | NOBODY (swallowed by catch, empty arrays) | TICKET | Silent empty page; system fault |
| search-learning.php | Migration not run | NOBODY (page text) | TICKET | Stays down until migration |
| search-misses.php | Database::connection() throws at load | NOBODY: uncaught, bootstrap error page | ALARM (trip) | Admin page down; live site may be affected |
| search-misses.php | UniversalSearch::search / suggest throws in 'find' or 'analyze' | NOBODY: catch Throwable, error_log, Response 500 | TICKET | Search core fault that stays down; visitors' search same code |
| search-misses.php | Missing WordSenses.php in analyze | NOBODY: is_file guard, silently skipped | TICKET | Missing file is a deploy fault; should stay visible |
| search-misses.php | Migration not run (search_meanings, search_senses, search_edits, search_drafts, suggestion flags) | NOBODY: Response 503 'not_configured' | TICKET | System fault that stays down until a person runs the migration |
| search-misses.php | Meaning/sense/rule save DB write fails | NOBODY: caught by Throwable block, error_log, 500 | TICKET | Stays down until fixed; not a visitor harm |
| search-misses.php | SearchEdits::save / undo / SearchDrafts::approve throws | NOBODY: Throwable catch, 500 | TICKET | System fault, staff-facing |
| search-misses.php | SearchDrafts::refresh (nightly-linked) fails | NOBODY: Throwable catch, 500 to admin | TICKET | Learning job stalls; needs owner |
| search-misses.php | CategoryAlso::set RuntimeException (migration missing) | NOBODY: Response 503 | TICKET | Same as migration missing |
| search-misses.php | Situations::adminSave / adminAddPhrase throws (not InvalidArgument) | NOBODY: Throwable catch, 500 | TICKET | System fault, staff-facing |
| search-misses.php | Search outcomes table read fails on counts | NOBODY: catch in $ready block, error_log, shown on page | TICKET | Stays down; page shows error |
| search-misses.php | Outcomes tables missing (`search_outcomes`) | NOBODY: $ready=false, banner shown | TICKET | Migration not run |
| search-misses.php | SearchDrafts::count / draft list read fails at page load | NOBODY: uncaught or swallowed depending on call | TICKET | Stays down |
| search-misses.php | Thresholds/ fetch of zip_coordinates in centerOf fails | NOBODY: uncaught inside try, reaches Throwable 500 | TICKET | System fault, preview broken |
| search-oversight.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Admin page down; same DB as live site |
| search-oversight.php | ResourceGuides::check fails for one/all (page read, HTTP) | NOBODY: returns ok/bad, flash 'not found on their source' | TICKET | Stays down; numbers hidden until fixed; live harm if wrong phone shown (consider ALARM for phone numbers) |
| search-oversight.php | ResourceGuides::check throws (exception, not return) | NOBODY: uncaught in POST, 500 | ALARM (trip) | Can break resource numbers live; stops re-check flow |
| search-oversight.php | set_time_limit exceeded during re-check batch | NOBODY: request dies, partial results | TICKET | Stays down on repeat |
| search-oversight.php | Situations::incomplete throws (report) | NOBODY: uncaught | TICKET | Report stays down |
| search-oversight.php | UniversalSearch::scopePlace throws | NOBODY: uncaught | TICKET | System fault |
| search-oversight.php | q1() query failure (any of 7 queries) | NOBODY: caught, returns [] silently | TICKET | Silent empty report hides faults |
| search-oversight.php | Migration missing (ResourceGuides, search_learned) | NOBODY: notice text on page | TICKET | System fault that stays down |
| search.php | tv_admin_counts throws | NOBODY: swallowed (catch Throwable {}) | TICKET | Badges silently zero; stays down |
| search.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Admin hub down |
| settings.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Admin down; live DB shared |
| settings.php | AiClient require / capability read fails | NOBODY: whole AI block swallowed (catch Throwable {}) | TICKET | Settings rows silently missing |
| settings.php | AWS checkBucket fails / S3 unreachable | NOBODY: returns [false, msg] shown as text | ALARM (warning→trip if storage down) | S3 holds member and order files; live harm |
| settings.php | S3::corsOk throws | NOBODY: swallowed to null | TICKET | Uploads may fail; stays down |
| settings.php | AI monthBy / monthUsd / AI jobs query fails | NOBODY: swallowed | TICKET | Spend cap blind |
| settings.php | AI cap reached (AiClient) | NOBODY: shown as red pill only | ALARM (trip) | Stops AI requests; stops a flow |
| settings.php | Web-search / Places state read fails | NOBODY: swallowed | TICKET | Stays down |
| settings.php | Migration missing (each dbRows check) | NOBODY: red 'Run it' pill | TICKET | System fault that stays down; the same site pages/orders may break (the orders migration = ALARM) |
| settings.php | Move-files POST fails midway (api) | NOBODY: JS shows message, partial move kept | TICKET | Files stuck on server; stays down |
| settings.php | getenv / sessions dir not writable | NOBODY: text note only | ALARM (warning) | Sessions may end early for members |
| setup.php | StaffLogin::ready false (migration missing) | NOBODY: link treated as invalid | TICKET | System fault |
| setup.php | sendSetupCode fails (SMTP down) | NOBODY: err shown on first visit; resend fails silently to user | TICKET | Stays down; staff can't set up; email outage may need ALARM if sign-in blocked |
| setup.php | Non-RuntimeException thrown in completeSetup/setEmail | NOBODY: uncaught 500 | TICKET | System fault |
| setup.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Login path down |
| short-codes.php | Database::connection / ShortCodes::ready throws | NOBODY: uncaught | ALARM (trip) | Short links (live, printed codes) may be down |
| short-codes.php | Migration missing (short_codes) | NOBODY: notice text | TICKET | Stays down; live short links fail (consider ALARM) |
| short-codes.php | Listing query fails | NOBODY: uncaught | TICKET | Stays down |
| sitemap.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Admin down |
| sitemap.php | Scan of deep dir throws (RecursiveIterator) | NOBODY: uncaught | TICKET | Page stays down |
| sitemap.php | Modules::module / Modules::archive missing key | NOBODY: uncaught | TICKET | Stays down; config fault |
| sitemap.php | Bridge target page missing | NOBODY: shown as 'page missing' pill | TICKET | Stays down; admin menu broken |
| sitemap.php | Tool/function missing | NOBODY: pill 'tool missing' | TICKET | Same |
| sources.php | Sources.php file missing | NOBODY: shows 'missing on server' text | TICKET | Deploy fault that stays down |
| sources.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Admin down; crawler sources feed the live directory |
| sources.php | Sources::harvest throws (non-Invalid) | NOBODY: uncaught, 500 | TICKET | Harvest stalls; stays down |
| sources.php | Sources::offPause / offRegion DB failure | NOBODY: uncaught | ALARM (warning) | Pausing wrong sources affects crawler/listings; stops a flow |
| sources.php | Sources::rulesReady false (migration missing) | NOBODY: flash message | TICKET | System fault that stays down |
| sources.php | Sources::tableExists false (migration) | NOBODY: notice text | TICKET | Stays down |
| sources.php | OutsideServices::serviceOfHost throws | NOBODY: uncaught | TICKET | Stays down |
| sources.php | Sources::rules / lastFacts throws | NOBODY: uncaught | TICKET | Stays down |
| staff-levels.php | StaffLogin::ready false | NOBODY: shows 'no staff logins yet' | TICKET | Hides a migration fault |
| staff-levels.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Admin down; staff access rules live |
| staff-levels.php | StaffLogin::setLevel throws (invalid level, DB) | NOBODY: caught Throwable, err shown | NOBODY for invalid level; TICKET for DB failure | Split: user input vs system |
| staff-levels.php | Workspaces::levelOf / opens throws on bad staff row | NOBODY: uncaught | TICKET | Stays down; access rules wrong (consider ALARM if it blocks login) |
| staff-profile.php | DB error loading staff (StaffLogin::get) | NOBODY: uncaught, page 500 | TICKET | system fault, stays down |
| staff-profile.php | Profile UPDATE fails (DB) | NOBODY: caught in try, $err shown | TICKET | system fault, not a user error |
| staff-profile.php | StaffLogin::log fails after save | NOBODY: inside try, shows $err after save succeeded | TICKET | audit write lost, fault stays down |
| staff-profile.php | Member/avatar lookup fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | silent swallow hides a fault |
| staff-profile.php | Open-cases query fails (pulse_marks) | NOBODY: `catch (Throwable) { $theirs = [] }` | TICKET | silent swallow hides a fault |
| staff-profile.php | Pulse::items fails | NOBODY: no catch, uncaught | TICKET | system fault, stays down |
| staff-profile.php | Migration not run (`$has` false) | NOBODY: inline notice | TICKET | system fault stays down |
| staff.php | Migration not run (`StaffLogin::ready` false) | NOBODY: inline echo | TICKET | system fault stays down |
| staff.php | CPanelMail::create fails (outside service down) | NOBODY: RuntimeException flash, mailbox not made | TICKET | outside service down, stays down |
| staff.php | Setup email not delivered (`mailed` empty) | NOBODY: shown once on screen | PULSE | a person must hand over the link |
| staff.php | CPanelMail::suspend fails on end | NOBODY: caught, note on screen | TICKET | outside service failure, stays down |
| staff.php | EnvSettings::set fails (Orders email) | NOBODY: caught, message in $set | TICKET | system config fault, stays down |
| staff.php | Member-link confirmation email fails | NOBODY: RuntimeException flash | TICKET | outside mail down, stays down |
| staff.php | Non-Runtime DB exception in POST handler | NOBODY: not caught (only RuntimeException); Database.php shutdown not verified | TICKET | system fault, stays down |
| staff.php | Tidy: DB exception (PDOException, not RuntimeException) | NOBODY: uncaught | TICKET | system fault, stays down |
| staff.php | app_nudge_off INSERT fails | NOBODY: uncaught PDOException | TICKET | system fault, stays down |
| staff.php | Recent-activity history query fails | NOBODY: uncaught | TICKET | system fault, stays down |
| staff.php | QR generation throws | NOBODY: uncaught | TICKET | system fault, stays down |
| stories.php | Migration not run (`Stories::ready` false) | NOBODY: inline text | TICKET | system fault stays down |
| stories.php | Stories::save DB error | NOBODY: only InvalidArgumentException caught; PDOException uncaught | TICKET | system fault stays down |
| stories.php | Stories::get DB error | NOBODY: uncaught | TICKET | system fault stays down |
| stories.php | Stories::html fails on a stored body | NOBODY: uncaught in preview | TICKET | system fault stays down |
| stories.php | Community place search fetch fails (JS) | NOBODY: no error handler, list stays empty | TICKET | system fault stays down |
| suggestion.php | createPlace held (sensitive name or Editor approval) | NOBODY: flash says "held" | PULSE | an Editor must decide |
| suggestion.php | Thank-you email to visitor fails | NOBODY: inside SuggestionActions::apply, not shown | TICKET | silent failure, stays down |
| suggestion.php | SuggestionActions::get / apply DB error | NOBODY: uncaught PDOException | TICKET | system fault stays down |
| suggestion.php | Journeys::staffCan DB error | NOBODY: uncaught | TICKET | system fault stays down |
| vendors.php | Migration not run (VendorOrders::ready false) | NOBODY: inline notice | TICKET | system fault stays down |
| vendors.php | Save/update/import/addJob DB error | NOBODY: caught Throwable, $err shown | TICKET | system fault stays down |
| vendors.php | listing() / vendors() DB error | NOBODY: uncaught | TICKET | system fault stays down |
| vendors.php | recentOrders query fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | silent swallow hides a fault |
| w.php | StaffLogin::inSession or Workspaces::opens DB error | NOBODY: uncaught | TICKET | system fault stays down |
| w.php | Dashboard section (tv_admin_dashboard) throws | NOBODY: uncaught, whole page fails | TICKET | system fault stays down |
| w.php | Pulse board / Pulse::items / settings throws | NOBODY: uncaught | TICKET | system fault stays down |
| w.php | Area check (allowsArea) DB error | NOBODY: uncaught | TICKET | system fault stays down |
| admin/api.php | Unhandled Throwable (DB down, bug) | NOBODY, error_log + Response::error('Something went wrong') | TICKET | System fault; should not be swallowed silently |
| admin/api.php | Preflight background work() dies mid-run | NOBODY (no handler on work()); resumes via preflight_tick | TICKET | System fault that stays down |
| admin/api.php | Control board ControlLog/ControlAlarms error | NOBODY, caught as RuntimeException → 422 | ALARM | Live control state may be wrong; needs alarm |
| admin/api.php | Staging refresh/setup fails | NOBODY, RuntimeException → 422 | TICKET | System fault that stays down |
| admin/api/cards.php | Card scanner tables missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/cards.php | Save/retry DB exception | NOBODY, caught → Response::error(400) | TICKET | System fault; wrong status code hides it |
| admin/api/category-add.php | Insert PDOException | NOBODY, uncaught → PHP fatal | TICKET | Uncaught system fault |
| admin/api/comms.php | Check/test mail fails | NOBODY, Response::error (check_failed 422) | PULSE | A person must fix mail settings |
| admin/api/comms.php | Unexpected Throwable | NOBODY, error_log + 500 | TICKET | System fault that stays down |
| admin/api/comms.php | Mailbox read fails | NOBODY (InvalidArgument/Throwable) | PULSE | Person must reconnect mailbox |
| admin/api/costs.php | Not ready / save fails | NOBODY, error_log + 500 on PDOException | TICKET | System fault that stays down |
| admin/api/data.php | Edit log table missing | NOBODY, 500 'log_missing' | TICKET | Audit fails closed; system fault |
| admin/api/env-setting.php | .env write fails (RuntimeException) | NOBODY, 409 'not_written' + error_log | TICKET | System fault that stays down |
| admin/api/env-setting.php | Name.com still refuses (409) | NOBODY | PULSE | A person must act at Name.com |
| admin/api/find-listing.php | DB error on search | NOBODY, uncaught → fatal | TICKET | Uncaught system fault |
| admin/api/find.php | Table/list error in records loop | NOBODY, Throwable → continue | TICKET | Silent loss of search results |
| admin/api/find.php | SourceIndex error | NOBODY, error_log | TICKET | System fault that stays down |
| admin/api/listings-bulk.php | Unexpected Throwable | NOBODY, error_log + 500 | TICKET | System fault that stays down |
| admin/api/move-files.php | S3 not set up (409) | NOBODY | PULSE | A person must set AWS keys |
| admin/api/move-files.php | Move throws (500) | NOBODY, error_log + 500 | TICKET | Files stay on server; system fault |
| admin/api/nexus.php | Nexus migration missing (409) | NOBODY | TICKET | System fault that stays down |
| admin/api/people.php | Standing migration missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/pulse.php | Pulse not ready (409) | NOBODY | TICKET | System fault that stays down |
| admin/api/pulse.php | Task notify fails (not sent) | NOBODY, RuntimeException → 422 | PULSE | The person must tell teammate themselves |
| admin/api/pulse.php | Mailbox forward/case throws | NOBODY | PULSE | Person's step on mail |
| admin/api/rebuild.php | Nexus migration missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/rebuild.php | Site read fails (Throwable) | NOBODY, error_log + 500 | PULSE | Person re-enters or fixes site URL |
| admin/api/sales.php | Sales migration missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/sales.php | Uncaught DB error in list | NOBODY, fatal | TICKET | Uncaught system fault |
| admin/api/vault-ext.php | Unexpected Throwable | NOBODY, error_log + 500 | ALARM | Vault is sensitive; live harm if reveal fails |
| admin/api/vault.php | Code email send fails (Mailer throws) | NOBODY, Throwable → 500 | TICKET | System fault that stays down |
| admin/api/vault.php | Unexpected Throwable | NOBODY, error_log + 500 | ALARM | Vault access broken; money/data harm |
| admin/api/vendors.php | Vendor link email fails | NOBODY, RuntimeException → 422 | PULSE | Person must resend the link |
| admin/api/vendors.php | Save PDOException | NOBODY, 500 | TICKET | System fault that stays down |
| admin/auto-imports.php | Missing required file | NOBODY, page text only | TICKET | Missing deploy file stays down |
| admin/chamber-builder.php | Live crawl "run" is fake (logs only) | NOBODY, returns success | TICKET | Misleading; system fault never reported |
| admin/chamber-builder.php | Source save not persisted | NOBODY, returns success message | TICKET | Silent data loss |
| admin/claims.php | Claims migration missing | NOBODY, page text | TICKET | System fault that stays down |
| admin/claims.php | Unexpected Throwable on POST | NOBODY, error_log + flash | PULSE | A person must review the failed decision |
| admin/claims.php | Document stream fails | NOBODY | PULSE | Person must find the document another way |
| cluster-tools.php | Missing DB column/table (population, place_profile, subgroups, crawl queue) | NOBODY (RuntimeException shown in notice) | TICKET | system fault; needs migration run |
| cluster-tools.php | Uncaught Throwable in page body | NOBODY (set_exception_handler echoes error only) | TICKET | system fault; Pulse/ALARM not reached |
| cluster-tools.php | Census fetch/parse fails (ZipPopulation::fetch) | NOBODY (caught Throwable, notice shown) | ALARM (warning) | outside service down, data load stalls |
| cluster-tools.php | PlaceProfile::import fails | NOBODY (caught, notice) | TICKET | system fault that stays down |
| cluster-tools.php | Recluster apply fails mid-merge | NOBODY (caught, notice shown; partial data possible) | ALARM (trip) | live data moved; stops a flow |
| cluster-tools.php | Geo-hub query or Subgroups/ClusterAdmin query fails (unguarded PDO) | NOBODY (exception handler) | TICKET | system fault |
| cluster-tools.php | Worker token/env check unreadable (file_get_contents) | NOBODY (shown as problem text) | TICKET | worker misconfigured, stays down |
| content-template.php | Template not found / ContentTemplates::ready false | NOBODY (page message) | TICKET | system fault if migration missing |
| content-template.php | Try it: Claude/AI call fails, cost spent | NOBODY (caught Throwable, error_log, flash) | ALARM (warning) | outside service down |
| content-template.php | DB error during save/restore (PDOException) | NOBODY (error_log, generic flash) | TICKET | system fault that stays down |
| content-template.php | Save of a live template writes bad spec | NOBODY | PULSE | a person must check the template |
| crawler-review.php | Bulk approve fails (AutoImport::quickApprove throws) | NOBODY (flash via InvalidArgumentException only; other Throwable uncaught) | TICKET | system fault |
| crawler-review.php | AutoImport::advance throws on each load | NOBODY (error_log "review pass") | TICKET | pipeline stuck, stays down |
| crawler-review.php | Listing payload JSON invalid (skipped silently) | NOBODY (continue) | TICKET | pipeline data bad, stays down |
| crawler-review.php | Tags::decide / SearchIndex update fails | NOBODY (swallowed for SearchIndex; Throwable uncaught for Tags) | TICKET | system fault |
| crawler-review.php | Suggestions::waiting / Sources query fails | NOBODY (uncaught, page 500) | TICKET | system fault |
| crawler.php | Worker not checking in (last heard stale) | NOBODY (shown as "Quiet" card only) | ALARM (trip) | crawler down; stops its flow |
| crawler.php | Retry-failed POST, requeueFailed throws | NOBODY (swallowed, count 0) | TICKET | system fault |
| crawler.php | Stats/bulk-load queries fail | NOBODY (one() returns null, swallowed) | TICKET | system fault that stays down |
| crawler.php | Bulk NPI/IRS/Rec load stuck (running, no finish) | NOBODY (text only) | TICKET | stays down, system fault |
| data-crawler.php | tv_admin_counts throws | NOBODY (swallowed) | TICKET | system fault |
| data.php | Table list / rows / update API fails | NOBODY (JS shows error text) | TICKET | system fault if persistent |
| ecommerce.php | Orders/QuickBooks checkout data query fails | NOBODY (uncaught, page error) | TICKET | system fault |
| ecommerce.php | QuickBooks check fails (Orders::checkQuickBooks) | NOBODY (flash error) | ALARM (warning) | outside service down, refunds unrecorded |
| ecommerce.php | Subscription trial/end/stop fails (Billing) | NOBODY (flash error) | ALARM (trip) | money; stops billing flow |
| ecommerce.php | Billing tick never ran (billing_tick.json missing) | NOBODY (text "hasn't run yet") | ALARM (trip) | renewals and card retries stop; money |
| experiences.php | Experiences migration not run | NOBODY (page message) | TICKET | system fault |
| experiences.php | Suggest run fails (Experiences::suggest throws) | NOBODY (uncaught, not InvalidArgumentException) | TICKET | system fault |
| experiences.php | Queue query fails | NOBODY (uncaught) | TICKET | system fault |
| geocode.php | Census geocoder down (RuntimeException) | NOBODY (JSON error to browser) | ALARM (warning) | outside service down, map points stall |
| geocode.php | Batch crashes with Throwable | NOBODY (error_log, generic JSON) | TICKET | system fault |
| guide-edit.php | Claude draft call fails or cap reached | NOBODY (flash "not written now"; queued for guide job) | ALARM (warning) | outside service down; guide stays draft |
| guide-edit.php | Fact check AI failure | NOBODY (flash/exception) | ALARM (warning) | outside service down |
| guide-edit.php | Guides migration not run | NOBODY (page message) | TICKET | system fault |
| guide-edit.php | Guide page rendering uncaught DB error | NOBODY | TICKET | system fault |
| helper.php | Act fails with DB error (Throwable) | NOBODY (error_log, note text) | TICKET | system fault |
| helper.php | Approve-group batch throws | NOBODY (JSON 500 to JS; stops with message) | TICKET | system fault |
| helper.php | Queue query fails (Helper::queues/next) | NOBODY (uncaught) | TICKET | system fault |
| helper.php | Listing approval hits duplicate/data conflict | NOBODY (note) | PULSE | a person must decide |
| ai-assist.php | AiAssist/DB failure (Throwable) | NOBODY (error_log + 500) | TICKET | system fault; member is shown a retry message |
| art-file.php | file unreadable or too big (Store::local '') | NOBODY (exit 404) | TICKET | missing stored file is a system fault that stays down |
| art-file.php | DB or Store failure (uncaught) | NOBODY (uncaught, PHP error) | TICKET | uncaught fault; no handler here |
| blocks.php | PDO/DB failure during save or publish | NOBODY (uncaught; no try for non-Runtime) | TICKET | system fault; leaves editors unable to save |
| blocks.php | SitePages::save throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| booking-act.php | DB or Bookings failure (uncaught) | NOBODY (uncaught) | TICKET | system fault |
| categories.php | DB failure | NOBODY (error_log, 500 JSON) | TICKET | public dropdown broken and stays down |
| choices.php | DB unavailable (caught, $pdo null) | NOBODY (Throwable swallowed) | TICKET | consent choices degrade silently; system fault |
| choices.php | Consent::set fails | NOBODY (uncaught) | TICKET | system fault; choice not kept |
| client-order.php | PDOException during pay | NOBODY (error_log, 500 to client) | ALARM | live money at risk; trip if it stops payments |
| comment-act.php | Engage not ready | NOBODY (503) | TICKET | feature down and stays down |
| comment-act.php | DB failure in act (uncaught) | NOBODY (uncaught) | PULSE | a person's step: reply or report not sent; decide by owner |
| content-tags.php | DB failure in remove | NOBODY (uncaught) | TICKET | system fault |
| count.php | any DB or write failure | NOBODY (error_log, 204 always) | TICKET | analytics silently losing counts; system fault that stays down |
| csp-report.php | DB failure | NOBODY (error_log, 204) | TICKET | security-report loss, stays down |
| domains.php | DB not ready (503) | NOBODY (Response::error 503) | TICKET | domains down and stays down |
| domains.php | Name.com / wallet call fails (RuntimeException, uncaught Throwable in accounts()) | NOBODY (422 to caller; accounts() logs) | ALARM | money and domain renewals at risk; trip if renewals stop |
| domains.php | renew_now charge but Name.com not renewed | NOBODY (message to member, "our team is on it") | PULSE | a team step: renewal needs a person |
| engage.php | Engage not ready (503) | NOBODY | TICKET | feature down and stays down |
| engage.php | Captcha/LikeGuard misconfigured (uncaught) | NOBODY | TICKET | system fault |
| engage.php | comment/report DB failure (uncaught) | NOBODY | TICKET | system fault |
| engage.php | Reports::file failure | NOBODY (uncaught) | PULSE | a report from a person not filed; needs a person to resend |
| engage.php | guide live trip counts query fails | NOBODY (uncaught) | TICKET | system fault |
| go-codes.php | QrIssue not ready (503) | NOBODY | TICKET | stays down |
| go-codes.php | PDOException during checkout/pay | NOBODY (error_log, 500 to caller) | ALARM | money; trip if payments stop |
| go-codes.php | refresh / QuickBooks call fails | NOBODY (uncaught → PDO branch only) | ALARM | payment confirmation down; trip if orders stop |
| group-act.php | Community not ready (503) | NOBODY | TICKET | stays down |
| group-act.php | GroupNotices DB failure (uncaught) | NOBODY | PULSE | a moderator's decision (report, join) not recorded |
| guest-inquiry.php | GuestInquiries not ready (503) | NOBODY | TICKET | stays down |
| guest-inquiry.php | create/reply DB failure (uncaught) | NOBODY | PULSE | a guest's question lost; a person must answer it |
| guide-build.php | OnDemand not ready (503) | NOBODY | TICKET | stays down |
| guide-build.php | PDOException / Throwable in step | NOBODY (error_log, 500) | TICKET | guide builds failing and stay down |
| guide-build.php | watch/notify failure | NOBODY (500) | PULSE | a visitor's "tell me when ready" lost |
| guide-live.php | top-level Throwable | NOBODY (error_log, empty payload) | TICKET | weather/roads down and stays down |
| guide-paths.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | audit off; system config |
| guide-paths.php | Throwable in build | NOBODY (error_log, 500) | TICKET | audit broken, stays down |
| health.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | monitoring off and stays down |
| health.php | each part fails (Scheduler, ledger, consistency) | NOBODY (captured into payload, jobs_error etc.) | TICKET | the health read itself is the monitor; a failing part stays down |
| held-hashes.php | HEALTH_TOKEN missing or bad token | NOBODY | TICKET (missing) / NOBODY (bad) | config off is a fault; refusal expected |
| held-hashes.php | HeldNames read failure | NOBODY (error_log, 500) | TICKET | stays down |
| hero-media.php | not ready (503) | NOBODY | TICKET | stays down |
| hero-media.php | DB failure (uncaught) | NOBODY | TICKET | system fault |
| ingest.php | CRAWLER_API_TOKEN unset (503) | NOBODY (error_log, 503) | TICKET | crawler intake stopped and stays down |
| ingest.php | DEFAULT_GEO_HUB_SLUG missing (503) | NOBODY (error_log) | TICKET | stays down: every record refused |
| ingest.php | per-record Throwable | NOBODY (error_log, 207 per record) | TICKET | a batch of finds lost, stays down if repeated |
| ingest.php | AutoImport pause path failure | NOBODY (uncaught) | TICKET | finds lost while paused |
| journeys.php | Journeys not ready (503) | NOBODY | TICKET | stays down |
| journeys.php | DB failure in feed/places/people (uncaught) | NOBODY | TICKET | system fault |
| listing-confidence.php | DB failure | NOBODY (uncaught) | TICKET | rings missing and stay down |
| listing-confirm.php | not ready (503) | NOBODY | TICKET | stays down |
| listing-confirm.php | DB failure | NOBODY (uncaught) | TICKET | system fault |
| locate.php | Geocoder failure | NOBODY (error_log, {ok:false}) | TICKET | pins never placed and stay down |
| market-pay.php | Market not ready (503) | NOBODY | TICKET | stays down |
| market-pay.php | gateway charge/mock failure (RuntimeException → 502) | NOBODY (error to caller) | ALARM | live card payments; trip if gateway stops |
| market-pay.php | PDOException during square_pay | NOBODY (uncaught) | ALARM | money; orders may be unmarked |
| market-webhook.php | bad signature (400) | NOBODY (error_log SECURITY) | TICKET | possible attack; security owner must look |
| market-webhook.php | confirmAndMark / DB failure (500, event forgotten) | NOBODY (error_log, retry by gateway) | ALARM | paid orders not marked; trip if repeated |
| market-webhook.php | market not ready (503) | NOBODY | ALARM | gateway events dropped while payments run |
| market.php | Market not ready (503) | NOBODY | TICKET | stays down |
| market.php | DB failure (uncaught) | NOBODY | TICKET | system fault |
| message-paths.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | check off, stays down |
| message-paths.php | DB failure (caught, messages empty) | NOBODY (error_log) | TICKET | promise check silently reads nothing |
| ms-mail.php | MsGraphMail not ready (redirect) | NOBODY (message to user) | TICKET | Microsoft mail sign-in stays down |
| ms-mail.php | token exchange failure (Throwable) | NOBODY (error_log, message to user) | PULSE | staff must reconnect a mailbox |
| nearby_hubs.php | DB failure (caught) | NOBODY (error_log, 500 JSON) | TICKET | hub pills down and stay down |
| open-places.php | OpenPlaces failure (caught, empty) | NOBODY (error_log) | TICKET | outside layer down, stays down |
| open-places.php | crawl kick failure | NOBODY (error_log) | TICKET | town never queued |
| order-proof.php | file missing on disk (404) | NOBODY (plain text) | TICKET | stored proof missing, stays down |
| order-proof.php | DB or Store failure (uncaught) | NOBODY | TICKET | system fault |
| out.php | any failure (caught) | NOBODY (error_log, 204) | TICKET | listing action counts lost, stays down |
| pin.php | movePin/address failure (uncaught non-InvalidArg) | NOBODY | PULSE | a staff or owner's pin change not saved |
| place.php | DB failure (caught at top, 500) | NOBODY (error_log, 500 JSON) | TICKET | place lookup down and stays down |
| place.php | hub_for_county / town / cluster query failures (caught) | NOBODY (returns null) | TICKET | location pickers silently wrong |
| places.php | DB failure (caught, 500) | NOBODY (error_log) | TICKET | saved places down and stay down |
| plans.php | Billing not ready (503) | NOBODY | TICKET | plans down and stay down |
| plans.php | PDOException during start/change/card (500) | NOBODY (error_log; "if charged, we'll email") | ALARM | billing; trip if charges fail |
| plans.php | Billing::start charge succeeded but DB failed | NOBODY | ALARM | money with no plan; trip |
| qb-webhook.php | DB unavailable (503) | NOBODY (error_log; QuickBooks retries) | ALARM | payments not recorded; trip if repeated |
| qb-webhook.php | bad signature (401) | NOBODY (QuickBooksPay::logWebhook) | TICKET | possible attack; security owner must look |
| qb-webhook.php | checkPaid / fetch failure (caught, 500 to QB) | NOBODY (error_log; QB retries) | ALARM | paid orders not issued; trip if stays down |
| qb-webhook.php | refund record failure | NOBODY (error_log only) | PULSE | a refund needs a person to check it by hand |
| qr.php | Qr draw failure (Throwable → 500) | NOBODY (error_log) | TICKET | QR drawing broken and stays down |
| queue-pull.php | git look fails (500) | NOBODY (error_log, 500) | TICKET | the Work queue stops reading git and stays down |
| queue-pull.php | claims check fails (caught) | NOBODY (error_log) | TICKET | a returned claim never kicks the PM |
| queue-read.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | queue read off and stays down |
| queue-read.php | export failure (500) | NOBODY (error_log) | TICKET | stays down |
| release-bar.php | staging setup missing / bad signature (401) | NOBODY | NOBODY (bad sig) / TICKET (setup missing) | refusal expected; setup gap is a fault |
| release-bar.php | Throwable in stg actions or upload (uncaught) | NOBODY | TICKET | release tooling broken |
| releases-pull.php | git look stops (500) | NOBODY (error_log; response carries it) | TICKET | builds stop arriving and stay down |
| releases-pull.php | BeforeAfter.advance / pace / ReleaseWatch throws (caught) | NOBODY (error_log) | TICKET | live release not moved or byte-checked |
| report.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | report off and stays down |
| report.php | Report::build failure (500) | NOBODY (error_log) | TICKET | stays down |
| search.php | any query failure (Throwable → 500) | NOBODY (error_log, JSON error) | TICKET | search down and stays down |
| search.php | SearchIndex refresh fails (uncaught) | NOBODY | TICKET | stale index stays down |
| search.php | SearchDemand / TownCrawl kick failure (caught) | NOBODY (error_log) | TICKET | demand not recorded, stays down |
| search.php | pins query failure (uncaught in pins block, caught at top) | NOBODY (500) | TICKET | map pins down |
| search_listings.php | DB error in main try (any Throwable) | NOBODY: error_log + fail(500) (catch block) | ALARM (trip if search down) | site search down is live harm to visitors |
| search_listings.php | Zip/city lookup query fails | NOBODY: falls to outer catch, error_log | ALARM | search outage path |
| search_listings.php | Category group/leaf query fails inside try | NOBODY: catch (Throwable) {} | TICKET | silent degradation that stays down |
| search_listings.php | Hours read fails (open=now loop) | NOBODY: query throws to outer catch → 500 | ALARM | search outage |
| search_listings.php | Concepts::kinds / term lookup fails | NOBODY: error_log('search_listings meaning') / catch {} | TICKET | degraded meaning that stays down |
| search_listings.php | Name-check or source_facts query fails | NOBODY: catch (Throwable) {} | TICKET | system fault, stays down |
| search_listings.php | Map view query fails | NOBODY: outer catch → 500 | ALARM | search outage |
| search_listings.php | Facets query fails | NOBODY: catch, error_log, facets=null | TICKET | facets missing until fixed |
| search_listings.php | SourceIndex (read) fails | NOBODY: error_log, read=[] | TICKET | optional feature stays down |
| search_listings.php | Hours/meta/zip-coordinate reads for cards fail | NOBODY: outer catch → 500 | ALARM | search outage |
| send-crawler.php | Place lookup from zip/lat fails | NOBODY: error_log('send-crawler place') | TICKET | geo lookup broken, stays down |
| send-crawler.php | SourceIndex::sendCrawler throws | NOBODY: uncaught, falls to global handler | TICKET | crawler request fails, stays down |
| ses-events.php | Unknown topic / bad signature | NOBODY: 403 | ALARM | a reachable endpoint rejecting SNS may mean mail-feedback is broken; trip if repeats |
| ses-events.php | Cert or subscribe URL fetch fails (curl) | NOBODY: pem false → returns false → 403 | TICKET | bounce handling stays down |
| ses-events.php | Subscription confirm fails | NOBODY: curl result ignored, 'confirmed' echoed | TICKET | subscription may never confirm |
| ses-events.php | DB or SesMail::event throws | NOBODY: error_log, 500 (SNS retries) | TICKET | bounces lost until fixed; SNS retry gives time |
| ses-inbound.php | Unknown topic / bad signature | NOBODY: 403 | ALARM | inbound mail stops silently |
| ses-inbound.php | Subscription confirm fails | NOBODY: result ignored | TICKET | inbound never works |
| ses-inbound.php | SesInbound::received throws | NOBODY: error_log, 500 | PULSE | a message a person may need to read |
| short.php | DB or ShortCodes fault (uncaught) | NOBODY: uncaught, no handler here | TICKET | shares break, stays down |
| spell.php | Database connect fails | NOBODY: caught, $pdo=null | TICKET | spelling degraded, stays down |
| spell.php | Spelling::check / ItemKinds::fit throws | NOBODY: uncaught, global handler | TICKET | helper fault, stays down |
| staging-updates.php | Migration fails (DbUpdates::autoRun) | NOBODY: returned in failed map, uncaught exceptions to handler | PULSE | a person must act on the failed migration |
| stg-bar.php | Live site unreachable / bad JSON (502) | NOBODY: Response::error 502 | TICKET | staging control stays down |
| stg-bar.php | Bot-check 409 loop | NOBODY: break, then 502 | TICKET | stays down |
| stg-probe.php | Unreadable .env (@file) | NOBODY: silently empty | TICKET | staging auth check misleads |
| stock.php | Library not ready | NOBODY: empty success with note | TICKET | migration missing, stays down |
| stock.php | Gallery/RecordFiles/find/discover throws | NOBODY: uncaught, global handler | TICKET | picker broken, stays down |
| suggest.php | DB or query fault (500) | NOBODY: error_log, 500 | ALARM | search suggestions are the search box; outage |
| suggest.php | Regions query fails | NOBODY: error_log only | TICKET | places missing, stays down |
| suggestion.php | Not ready (503) | NOBODY | TICKET | feature off by mistake would stay down |
| suggestion.php | Create throws non-InvalidArgument | NOBODY: uncaught, global handler | TICKET | visitor feedback lost |
| tag-card.php | DB or ContentTags fault (503) | NOBODY: error_log, 503 | TICKET | cards broken, stays down |
| tags.php | Tags not ready (503) | NOBODY | TICKET | stays down |
| tags.php | Tags::suggest throws | NOBODY: uncaught | TICKET | picker broken, stays down |
| trips.php | Trips not ready (503) | NOBODY | TICKET | stays down until migration |
| trips.php | PDOException in a write | NOBODY: rollback, error_log, 422 | TICKET | a data write fails; person retries, system fault stays down |
| trips.php | Unexpected Throwable | NOBODY: rollback, error_log, 500 | TICKET | system fault, stays down |
| trips.php | Guide publish held by check | NOBODY: status returned | PULSE | a person must review the held guide |
| twilio-webhook.php | Verify not switched on (503) | NOBODY | TICKET | stays down until keys set |
| twilio-webhook.php | Bad signature (403) | NOBODY | ALARM | could be an attack or Twilio config break; live verify stops |
| twilio-webhook.php | TwilioVerify::inbound throws | NOBODY: error_log, sends apology reply | TICKET | claims stuck, stays down |
| upgrade.php | Offer throws (500) | NOBODY: error_log, 500 | TICKET | upgrade sheet broken, stays down |
| upload-act.php | UploadThreads::act throws non-InvalidArgument | NOBODY: uncaught, global handler | PULSE | staff action on an upload failed; a person must act |
| upload.php | PDOException on finish | NOBODY: error_log, 409 | TICKET | saves fail, stays down |
| upload.php | RuntimeException from Uploads | NOBODY: error_log, 409 | TICKET | uploads fail for system reasons |
| upload.php | Process stopped (OOM/timeout) in shutdown | NOBODY: error_log + JSON 500 | TICKET | repeated OOM is a system fault |
| vault-ext.php | Vault throws (500) | NOBODY: error_log, 500 | ALARM | vault unusable for owner; live-harm-adjacent (money/passwords) |
| vault-lock.php | Lock throws (uncaught) | NOBODY: global handler | ALARM | a failed emergency lock is a security harm |
| vcard.php | Count write fails | NOBODY: error_log, card still sent | TICKET | stats stay wrong until fixed |
| vcard.php | VCard::listingCard throws | NOBODY: uncaught | TICKET | contact card broken, stays down |
| wire-card.php | ClientOrders or Products fault | NOBODY: uncaught, global handler | PULSE | a client's payment details can't show; a person must act |
| client-order.php | PDOException on setField/setLineField/reorder (DB write fails) | NOBODY: error_log, 500 'That didn't save' (catch RuntimeException branch) | TICKET | system fault; stays down blocks every edit |
| client-order.php | Other Throwable in setField/reorder (uncaught bug) | NOBODY: error_log, 500 (catch Throwable) | TICKET | system fault that stays down |
| client-order.php | 'wo_link': WorkOrders::handLink fails (DB or other error) | NOBODY: Throwable → 500 | TICKET | system fault; vendor link can't be sent |
| client-order.php | 'customer': DB query fails (PDOException on prepare/execute) | NOBODY: error_log, 500 | TICKET | system fault that stays down |
| _common.php | Database::connection() fails during canUseIntake (every intake endpoint) | NOBODY: uncaught, PHP fatal 500 (no handler) | TICKET | system fault; all intake endpoints down |
| candidates.php | IntakeStager::listRows DB failure | NOBODY: uncaught, fatal 500 | TICKET | system fault; review queue unreadable |
| candidates.php | 'outcome' lookup fails (try/catch Throwable) | NOBODY: error_log, swallowed; page gets dead end | TICKET | system fault; hides what happened to the row |
| candidates.php | IntakeStager::leafCategories fails (categories=1) | NOBODY: uncaught, fatal 500 | TICKET | system fault that stays down |
| existing.php | IntakeStager::existingListing DB failure | NOBODY: uncaught, fatal 500 | TICKET | system fault that stays down |
| clusters.php | GET panel: IntakeClusters::panel throws Throwable | NOBODY: error_log, intake_fail 500 | TICKET | system fault that stays down |
| clusters.php | attach/create/rename/move: other Throwable (DB) | NOBODY: error_log, intake_fail 500 | TICKET | system fault that stays down |
| review.php | DEFAULT_GEO_HUB_SLUG config missing | NOBODY: error_log, message echoed to caller 500 | TICKET | config fault; every approval blocked |
| review.php | Other Throwable in approve/merge/reject (DB) | NOBODY: error_log, intake_fail 500 | TICKET | system fault that stays down |
| crawl.php | Source DB insert (createSource) or recent-crawl query fails | NOBODY: uncaught, fatal 500 | TICKET | system fault that stays down |
| crawl.php | ListingExtractor or IntakeStager::stage fails for every crawl | NOBODY: error_log, recordRun, intake_fail 500 | TICKET | system fault; every crawl fails to stage |
| crawl.php | SourceIndex::keepRead fails | NOBODY: error_log, swallowed; register not updated | TICKET | system fault; register silently stale |
| crawl.php | Crawl runs past set_time_limit(150) | NOBODY: PHP fatal timeout; no record written | TICKET | system fault; crawl lost with no trace |
| apple.php, facebook.php, microsoft.php | provider or SocialAuth error (not in attached code) | NOBODY (delegated to SocialAuth::endpoint, not attached) | ALARM | sign-in outage stops members; verify in SocialAuth |
| change-password.php | DB error in AuthThrottle or changeCurrentPassword (uncaught) | NOBODY (uncaught; Database shutdown only if reached) | TICKET | system fault stays down |
| change-password.php | security notice email fails | NOBODY (error_log) | TICKET | security notice lost; system fault |
| email/request-change.php | DB error in password check or uniqueness query (uncaught) | NOBODY | TICKET | system fault stays down |
| email/request-change.php | StepUpAuth::issue fails (500) | NOBODY (error_log + 500) | TICKET | member blocked; system fault |
| email/request-change.php | OTP email send fails (500) | NOBODY (error_log + 500) | ALARM | member cannot finish the change |
| email/confirm-change.php | DB error in transaction (uncaught) | NOBODY | TICKET | system fault stays down |
| email/confirm-change.php | new-address notice fails | NOBODY (error_log) | TICKET | notice lost; system fault |
| email/confirm-change.php | old-address revert notice fails | NOBODY (error_log) | ALARM | only undo path for a hijacked account |
| email/revert.php | malformed metadata (500) | NOBODY (error_log + 500) | TICKET | bad data row; system fault |
| email/revert.php | revert blocked by email conflict (409) | NOBODY (error_log + Response::error) | ALARM | compromised-account recovery failing |
| email/revert.php | DB error or non-23000 PDOException (rethrown) | NOBODY (uncaught) | ALARM | recovery path down |
| facebook/google/microsoft/apple (google.php) | Google disabled or keys missing | NOBODY (redirect to login?google=off) | TICKET | sign-in option down; system fault |
| google.php | Google unreachable or token rejected | NOBODY (RuntimeException → login flash) | ALARM | members cannot sign in via Google |
| google.php | RegionGate::check throws (uncaught) | NOBODY | TICKET | system fault |
| google.php | invite accept fails | NOBODY (error_log) | TICKET | member not linked to inviter |
| google.php | AgeGate or Consent save fails | NOBODY (error_log) | TICKET | compliance record missing |
| login.php | captcha provider down or verify fails (400) | NOBODY (Response::error) | ALARM | blocks every sign-in |
| login.php | DB down or AuthThrottle DB error (uncaught) | NOBODY (Database shutdown only if reached) | ALARM | sign-in stops |
| logout.php | Auth::logout fails (uncaught) | NOBODY | TICKET | system fault |
| password/request-reset.php | captcha provider down (400) | NOBODY (Response::error) | ALARM | members cannot reset password |
| password/request-reset.php | DB error in requestPasswordReset (uncaught) | NOBODY | ALARM | reset flow down |
| password/request-reset.php | reset email send fails | NOBODY (error_log) | ALARM | member locked out, silent |
| password/reset.php | DB error (uncaught) | NOBODY | ALARM | reset flow down |
| register.php | captcha provider down (400) | NOBODY (Response::error) | ALARM | blocks all sign-up |
| register.php | DB error in Auth::register (uncaught) | NOBODY | ALARM | sign-up stops |
| register.php | verification email fails | NOBODY (error_log, "logged for follow-up") | ALARM | new member cannot verify |
| register.php | invite, age, consent or home_country save fails | NOBODY (error_log) | TICKET | record missing; system fault |
| resend-confirmation.php | DB or mail error (Throwable, error_log) | NOBODY (error_log; generic reply) | ALARM | member never gets link |
| session.php | DB error in Auth::currentUser (uncaught) | NOBODY | ALARM | session state broken site-wide |
| session.php | home_location or admin_access lookup fails | NOBODY (error_log, degrades) | TICKET | degraded; system fault |
| session.php | session_start fails (@-suppressed) | NOBODY (silent) | TICKET | system fault |
| setup.php | country save fails (503) | NOBODY (error_log + 503) | TICKET | answers not saved; system fault |
| setup.php | cluster lookup fails | NOBODY (error_log) | TICKET | home search scope missing |
| setup.php | Consent::set fails (uncaught) | NOBODY | TICKET | consent record missing |
| verify-email.php | confirmEmailToken DB error (uncaught) | NOBODY | ALARM | verification stops |
| verify-email.php | auto sign-in or AccountDeletion check fails | NOBODY (error_log) | TICKET | member must sign in manually; system fault |
| _auth.php | DB connection fails (Database::connection) | NOBODY (uncaught; Database.php shutdown) | ALARM | site database down; visitors affected |
| _auth.php | CRAWLER_API_TOKEN not configured (503) | NOBODY (error_log + Response::error) | TICKET | system fault, stays down until set |
| _auth.php | ?check=1 query fails (SELECT 1) | NOBODY (uncaught) | ALARM | same database as the site |
| _auth.php | crawl_jobs table missing (503) | NOBODY (Response::error) | TICKET | migration not run; stays down |
| _auth.php | ControlLedger::begin fails | NOBODY (uncaught) | TICKET | board's own fault; stays down |
| commoncrawl.php | Sources::ensureJudge / SourceIndex::ensure DB error | NOBODY (uncaught) | ALARM | site database |
| commoncrawl.php | GET hosts query fails (line in try) | NOBODY (error_log 'commoncrawl hosts') | TICKET | crawler read; stays down |
| commoncrawl.php | Sources::addLinked / SourceIndex::storeMore throws | NOBODY (uncaught) | TICKET | worker write fails; stays down |
| commoncrawl.php | urlmap write (PageCache::put) fails | NOBODY (uncaught) | TICKET | stays down |
| geocode.php | Census geocoder didn't answer (RuntimeException) | NOBODY (error_log, returns waits:true) | TICKET | batch waits; stays down if repeated |
| geocode.php | other Throwable (DB, Geocoder bug) | NOBODY (uncaught; no catch) | TICKET | system fault |
| geocode.php | CrawlQueue::paused read fails | NOBODY (uncaught) | TICKET | stays down |
| guides.php | how_guides table not set up | NOBODY (note returned, no error) | TICKET | migration not run |
| guides.php | HowGuides::complete / lease DB error | NOBODY (uncaught; catch only InvalidArgumentException) | TICKET | worker write fails |
| heritage.php | Heritage not ready | NOBODY (returns places: []) | TICKET | migration not run; silent |
| heritage.php | completeLoc / leaseLoc DB error | NOBODY (uncaught; InvalidArgument catch only) | TICKET | worker write fails |
| identity.php | identity_jobs not set up | NOBODY (note returned) | TICKET | migration not run |
| identity.php | IdentityJobs lease/complete DB error | NOBODY (uncaught) | TICKET | stays down |
| index.php | frontier DB update not run (503) | NOBODY (Response::error) | TICKET | migration not run |
| index.php | batch store throws (found/pages/about) | NOBODY (error_log, 500 store_failed) | TICKET | stays down if repeated; worker resends |
| index.php | Preflight::takeTestAsk fails | NOBODY (swallowed) | TICKET | test batch never asked; silent |
| index.php | Automation::pausedHosts / Sources::toDescribe throws (GET) | NOBODY (uncaught) | TICKET | stays down |
| irs.php | irs_bulk not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| irs.php | file changed shape (DomainException) | NOBODY (Response::error 'shape'; load held) | PULSE | a person must check the new file |
| irs.php | any other Throwable (500) | NOBODY (error_log, 500) | TICKET | stays down; worker retries |
| jobs.php | CrawlQueue::lease DB error | NOBODY (uncaught) | TICKET | crawler work stops |
| jobs.php | OpenPlaces::attach fails | NOBODY (uncaught) | TICKET | stays down |
| landmarks.php | landmarks not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| landmarks.php | nations migration not run | NOBODY (note returned, saved 0) | TICKET | boundaries lost silently |
| landmarks.php | Nations::saveShape / finishShapes throws | NOBODY (uncaught; caught by Throwable 500) | TICKET | stays down |
| landmarks.php | Landmarks batch / finish throws | NOBODY (error_log, 500) | TICKET | worker retries |
| learn.php | learning tables not set up | NOBODY (note returned, empty tasks) | TICKET | migration not run |
| learn.php | Learning::run throws (GET) | NOBODY (error_log, continues) | TICKET | learning stalls; stays down |
| learn.php | tier2Next / tier2Result throws | NOBODY (uncaught) | TICKET | stays down |
| loads.php | open loads not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| loads.php | OpenLoads::batch / finish throws (500) | NOBODY (error_log, 500) | TICKET | worker resends batch |
| loads.php | recheck after reply throws (fastcgi path) | NOBODY (uncaught after reply sent) | TICKET | stays down; logged only |
| loads.php | geofabrik probe or batch DB error | NOBODY (caught Throwable, 500) | TICKET | stays down |
| npi.php | npi_bulk not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| npi.php | NpiBulk batch / finish throws (500) | NOBODY (error_log, 500) | TICKET | worker resends |
| places.php | Google Places check fails (outside service down) | NOBODY (results ignored; no call written) | TICKET | stays down; worker retries |
| places.php | Google monthly allowance reached (via usage.php) | NOBODY (allow 0, silent) | ALARM | money: paid allowance trip |
| places.php | identity link write fails | NOBODY (error_log 'places identity') | TICKET | stays down |
| places.php | DB error in GET query or per-result SELECT | NOBODY (uncaught on GET; per-row continues) | TICKET | worker check stops |
| places.php | privacy check (ListingSafety) throws | NOBODY (uncaught) | TICKET | must not send a shelter; stops |
| rec.php | rec_places not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| rec.php | RecBulk batch / finish throws (500) | NOBODY (error_log, 500) | TICKET | worker resends |
| refresh.php | Refresh::lease DB error | NOBODY (uncaught) | TICKET | stays down |
| refresh.php | Refresh::complete other Throwable | NOBODY (uncaught) | TICKET | stays down |
| results.php | CrawlQueue::fail throws | NOBODY (uncaught) | TICKET | stays down |
| results.php | CrawlQueue::complete / IntakeStager throws (500) | NOBODY (error_log, 500) | TICKET | candidates lost until resend |
| service.php | crawl service not set up | NOBODY (note returned) | TICKET | migration not run |
| service.php | Operations::recordWorkerKeys throws | NOBODY (caught Throwable, 500) | TICKET | key list not kept |
| service.php | CrawlService::report / plan throws (500) | NOBODY (error_log, 500) | TICKET | stays down; run not recorded |
| sources.php | Sources::sweep fails (GET) | NOBODY (error_log, continues) | TICKET | register not judged; stays down |
| sources.php | SecondTier::judgeTerms throws | NOBODY (uncaught) | TICKET | stays down |
| sources.php | SourceIndex::store returns -1 (nothing read) | NOBODY (handed_back: true) | TICKET | repeated handbacks mean a stuck source |
| sources.php | store / storePage throws | NOBODY (uncaught) | TICKET | worker resends |
| sources.php | LocalWords::refresh fails | NOBODY (error_log) | TICKET | visitor-path words stale; stays down |
| sources.php | Sources::addLinked (outlinks) fails | NOBODY (error_log 'sources outlinks') | TICKET | stays down |
| sources.php | SecondTier extract allowance exceeded | NOBODY (allowance 0) | ALARM | money: paid extraction budget trip |
| targets.php | crawl_targets not set up | NOBODY (note returned) | TICKET | migration not run |
| targets.php | CrawlTargets lease / complete throws | NOBODY (uncaught) | TICKET | stays down |
| usage.php | search_index not ready | NOBODY (returns allow 0, no error) | TICKET | silent; allowance unknown |
| usage.php | web-search monthly stop reached (allow 0) | NOBODY (returns allow 0 silently) | ALARM | money: paid allowance trip |
| usage.php | Thresholds lookup fails | NOBODY (uncaught; spread default) | TICKET | stays down |
| verify.php | row set aside (Verify::$problems) | NOBODY (returned in GET set_aside list) | TICKET | listing stuck; stays down |
| verify.php | Verify::lease fails (GET 500) | NOBODY (error_log, 500) | TICKET | stays down |
| verify.php | Verify::complete throws (POST 500) | NOBODY (error_log, 500) | TICKET | worker resends |
| _auth.php | `Database::connection()` throws (DB down) | NOBODY: uncaught exception, PHP error log only (`$pdo = Database::connection()`) | ALARM (trip) | Stops all video worker traffic; Database.php's handler isn't shown, so unconfirmed |
| _auth.php | `VIDEO_WORKER_TOKEN` not set | NOBODY: `error_log` + 503 (`not_configured`) | TICKET | System misconfiguration that stays down until someone sets it |
| _auth.php | `ControlLedger::begin` fails | NOBODY: no handling shown in this file | TICKET | Board loses its reading; system fault |
| _auth.php | `VideoJobs::ready` returns false (tables missing) | NOBODY: 503 (`not_configured`) | TICKET | Migration not run; stays down until fixed |
| _auth.php | `VideoJobs::ready` throws (DB error) | NOBODY: uncaught exception | ALARM (trip) | Every worker endpoint fails; stops video flow |
| _auth.php | Required file missing (bootstrap, VideoJobs, Store, ControlLedger) | NOBODY: fatal error, logged by PHP | TICKET | Deploy fault that stays down |
| jobs.php | `VideoJobs::paused()` throws | NOBODY: uncaught exception | TICKET | System fault that stays down |
| jobs.php | `Store::on()` false (returns paused) | NOBODY: silent `paused: true` reply | TICKET | Store down stays down; the board should see it |
| jobs.php | `VideoJobs::lease()` throws (DB error) | NOBODY: uncaught exception | ALARM (trip) | Worker gets no jobs; member videos stop processing |
| results.php | `VideoJobs::result` throws (DB or storage error) | NOBODY: `error_log` + 500 (`server_error`) | ALARM (trip) | Finished video not recorded, so it never reaches members; stops flow |
| ai/index.php | DB connection fails (Database::connection) | NOBODY (uncaught, outside try) | ALARM | Live harm: page down for members; stops the AI flow. |
| ai/index.php | AiAssist::ask throws non-validation error (AI provider down, DB) | NOBODY (catch, error_log 'ai assist:') | TICKET | System fault that stays down; the member sees a retry message. |
| ai/index.php | Consent::set fails on turn_on | NOBODY (caught, generic message, error_log) | TICKET | System fault staying down blocks opt-in. |
| ai/index.php | Topics/Guides/Heritage/AiCredits read fails | NOBODY (uncaught on page load) | ALARM | Live page down for visitors/members; a trip if it blocks the page. |
| business/api.php | BusinessData::open throws (business DB unreachable) | NOBODY (caught as RuntimeException or Throwable → "Something went wrong", error_log line 'business api') | ALARM | Live harm: a business cannot run its tools; trip stops its data flow. |
| business/api.php | Uncaught Throwable other than wall refusal | NOBODY (500 + error_log) | TICKET | System fault that stays down; no visitor page down. |
| business/files.php | BusinessData::open fails | NOBODY (uncaught) | ALARM | Business data unreachable; live harm to its team. |
| business/files.php | BizFiles::get/send throws (S3 down) | NOBODY (uncaught) | ALARM | Customer proofs/files unavailable; live harm to business and customers. |
| business/files.php | Remove: other Throwable | NOBODY (uncaught) | TICKET | System fault staying down. |
| business/index.php | require router.php fails | NOBODY (uncaught) | ALARM | Whole portal entry down for businesses. |
| business/pay-connect.php | MarketPay::finishConnect or MarketCheckout::connect throws | NOBODY (error_log 'pay-connect', flash error) | PULSE | A person must retry/reconnect their Stripe or Square account. |
| business/pay-connect.php | MarketPay::available false (provider not configured) | NOBODY (flash message) | TICKET | System config fault staying down blocks all connections. |
| business/router.php | Shutdown fatal (E_ERROR etc.) | NOBODY (error_log + inline notice) | ALARM | Business page stopped mid-render for owners; live harm to portal users. |
| business/router.php | Business DB open fails | NOBODY (caught; error_log 'business portal', inline message) | ALARM | Business data unreachable for its team; trip stops tool flow. |
| business/router.php | Team::listingsOf / Roles calls throw | NOBODY (caught silently, empty list) | TICKET | System fault staying down hides businesses; no alarm. |
| business/router.php | Market 360 / other module render throws uncaught | NOBODY (uncaught; shutdown handler catches fatal) | ALARM | Portal page down for business owners. |
| claim.php | ClaimS/VerifyRequests/AddBusiness lookups throw, claims not ready | NOBODY ("Claiming isn't switched on yet") | TICKET | System fault staying down blocks claiming; no visitor harm. |
| claim.php | Uncaught DB error in page render | NOBODY (uncaught) | ALARM | Public page down for visitors and claimants. |
| claim.php | PlaceScope::notABusiness throws | NOBODY (uncaught) | TICKET | System fault staying down. |
| community/group.php | Community::ready or group() throws | NOBODY (caught, error_log 'group page', shows Group not found) | ALARM | Live harm: public group pages look missing to visitors. |
| community/group.php | Admin check query fails | NOBODY (caught silently) | TICKET | System fault staying down; wrong permission view. |
| community/group.php | GroupGrowth::tags or parent lookup throws | NOBODY (uncaught when grow ready) | TICKET | System fault staying down; page partly broken. |
| community/group.php | Uncaught page error | NOBODY (uncaught) | ALARM | Public group page down. |
| community/index.php | Page shell fails | NOBODY (uncaught) | ALARM | Public community directory down. |
| community/index.php | Client JS fetch fails (API down) | NOBODY ("Not available yet." text) | ALARM | Visitors see no groups; live harm to discovery. |
| data-deletion.php | page-shell fails | NOBODY (uncaught) | ALARM | Public page required by Facebook; a compliance-link outage. |
| directory/classic.php | Categories query throws (DB down) | NOBODY: catch, error_log('directory/index.php categories') | TICKET | System fault that stays down; the page degrades silently |
| directory/classic.php | `routes.php` tv_route fails or missing | NOBODY: uncaught, fatal to caller | TICKET | Fault in site code; not user input |
| directory/classic.php | `security-headers.php`, `brand.php`, `header.php`, `footer.php` include fails | NOBODY: uncaught, fatal | TICKET | System fault; page down, needs an owner |
| directory/classic.php | Browser: `/api/place.php` or `search_listings.php` fails | NOBODY: client shows "Search unavailable" / "Lookup failed" | ALARM (trip if the search is down) | Visitor cannot find businesses: live harm to a visitor; the page's own error is only shown to them |
| directory/classic.php | `/api/place.php?action=narrow` or `towns` fails | NOBODY: fetchNarrow throws / view=null, strip hidden | TICKET | Navigation chips vanish for every visitor while down |
| directory/classic.php | Listing fetch: non-JSON or HTTP error | NOBODY: thrown into catch, error card shown | ALARM | Core search down for visitors: live harm; the error card is the only signal |
| directory/index.php | Auth/Access/IntakeStager load fails | NOBODY: caught, `$sendCrawler = false` | TICKET | Admin tool silently disabled; system fault that stays down |
| directory/index.php | `tv_section_rail` or `tv_app_start` throws | NOBODY: uncaught, fatal | ALARM | Whole directory page down for visitors |
| directory/index.php | `/api/search_listings.php` returns error or non-JSON | NOBODY: `.catch` sets results to message | ALARM | Visitors cannot search: live harm; trip if stays down |
| directory/index.php | `/api/send-crawler.php` fails | NOBODY: TvAsk.say shows error to Jason | PULSE | Jason's step to retry or act on the crawler |
| directory/index.php | `tv-pager.js` or `link-button.js` 404 | NOBODY: script fails silently | TICKET | Page loses paging or link buttons for all visitors |
| directory/index.php | Browser JS error in `search()` before fetch | NOBODY: uncaught in promise, page stays "Loading…" | TICKET | Systemic front-end fault; needs an owner |
| discovery/index.php | Database::connection() throws | NOBODY (try/catch, error_log 'discovery:') | ALARM (trip) | Page renders degraded for visitors: live harm |
| discovery/index.php | hubs query fails, fallback query also fails | NOBODY (nested catch, rethrows to outer catch) | TICKET | System fault that stays down |
| discovery/index.php | SearchIndex::ready/state throws | NOBODY (outer catch, error_log) | ALARM (trip) | Search is a listed live duty |
| discovery/index.php | dv_points query fails | NOBODY (catch, returns []) | TICKET | System fault, stays down |
| discovery/index.php | dv_guides query/Guides throws | NOBODY (catch, error_log) | TICKET | System fault |
| discovery/index.php | dv_outdoors / RecBulk throws | NOBODY (catch) | TICKET | System fault |
| discovery/index.php | dv_na_story / Stories throws | NOBODY (catch, falls back to built-in text) | TICKET | Content source down |
| discovery/index.php | dv_parks query fails | NOBODY (catch, returns []) | TICKET | System fault |
| discovery/index.php | dv_park_cards query fails | NOBODY (catch, error_log 'dv parks') | TICKET | System fault |
| discovery/index.php | dv_card_photos own/landmark/stock lookup fails | NOBODY (catch, error_log) | TICKET | Photos missing, stays down |
| discovery/index.php | dv_landmark_cards Landmarks query fails | NOBODY (catch, error_log, returns []) | TICKET | System fault |
| discovery/index.php | dv_hero_photos fails | NOBODY (catch, error_log, returns []) | TICKET | System fault |
| discovery/index.php | dv_park_states queries fail | NOBODY (catch, empty counts) | TICKET | System fault |
| discovery/index.php | dv_region_cards / journey counts fail | NOBODY (catch, no stats) | TICKET | System fault |
| discovery/index.php | Experiences::feed throws (not in try) | NOBODY (uncaught; 500 page) | ALARM (trip) | Experiences page broken for visitors |
| discovery/index.php | Journeys::feed/hero/topContributors throws (outside try) | NOBODY (uncaught; 500 page) | ALARM (trip) | Main page broken |
| discovery/index.php | /api/place.php fetch fails (location JS) | NOBODY (catch, silent) | TICKET | Place lookup down, stays down |
| email-revert.php | include auth-nav.php fails | NOBODY (uncaught; 500) | ALARM (trip) | Page down, members locked out of undo |
| email-revert.php | revert fetch network error or 500 | NOBODY (catch, generic message) | TICKET | Undo path broken, stays down |
| email/stop.php | Database::connection() throws | NOBODY (uncaught) | ALARM (trip) | Stop-link broken: member harm |
| email/stop.php | Notify::fromStop or Notify::stop throws | NOBODY (uncaught) | TICKET | Opt-out not honoured, stays down |
| email/unsubscribe.php | SesMail::ready false | NOBODY (shows "not valid") | TICKET | System fault, stays down |
| email/unsubscribe.php | SesMail::fromToken throws | NOBODY (uncaught) | ALARM (trip) | Unsubscribe broken: mail compliance |
| email/unsubscribe.php | SesMail::unsubscribe throws | NOBODY (uncaught) | ALARM (trip) | Opt-out not honoured |
| experiences/view.php | Experiences::ready false or get() throws | NOBODY (shows 404 page) | TICKET | System fault shown as not found |
| experiences/view.php | Links::resolve throws | NOBODY (catch, no link) | TICKET | System fault |
| experiences/view.php | listing, RecBulk, Journeys queries throw (outside try) | NOBODY (uncaught; 500) | ALARM (trip) | Public page broken |
| experiences/view.php | GuideLinks / engage UI throws | NOBODY (uncaught) | ALARM (trip) | Public page broken |
| faq.php | tv_faq_markdown empty or unreadable | NOBODY (empty FAQ shown) | TICKET | Content missing, stays down |
| faq.php | Switches::on throws | NOBODY (catch, switch off) | TICKET | System fault |
| faq.php | page shell (tv_page_start) fails | NOBODY (uncaught) | ALARM (trip) | Public page down |
| forgot-password.php | tv_google_session or Auth throws | NOBODY (uncaught) | ALARM (trip) | Members can't reset password |
| forgot-password.php | session.php fetch fails (CSRF token) | NOBODY (catch, generic message) | ALARM (trip) | Reset flow down for members |
| forgot-password.php | request-reset.php fetch fails | NOBODY (catch, generic message) | ALARM (trip) | Reset flow down |
| gallery/album.php | Gallery::canView or album/items query throws | NOBODY (uncaught) | ALARM (trip) | Member albums down |
| gallery/album.php | MemberProfile / People lookup throws | NOBODY (uncaught) | TICKET | System fault |
| gallery/album.php | session CSRF token missing | NOBODY (empty string) | TICKET | Security fault, stays down |
| gallery/api.php | fatal, memory or time limit (shutdown handler) | NOBODY (logged, JSON 500 to caller) | TICKET | Repeated stops are a system fault |
| gallery/api.php | Gallery::ensure or uncaught exception | NOBODY (shutdown JSON "stopped") | ALARM (trip) | Gallery writes down for members |
| gallery/api.php | RuntimeException (409, storage or rule) | NOBODY (logged, message to caller) | TICKET | Storage or rule faults stay down |
| gallery/drop.php | MemberProfile::get throws | NOBODY (swallowed, owner name blank) | TICKET | System fault |
| gallery/drop.php | Gallery::guestAlbum throws | NOBODY (uncaught) | TICKET | Guest uploads down, stays down |
| gallery/drop.php | POST stopped (memory, time) | NOBODY (logged, JSON 500) | TICKET | System fault |
| gallery/index.php | Gallery::sync or items/catalog queries throw | NOBODY (uncaught) | ALARM (trip) | Member gallery down |
| gallery/index.php | GalleryCatalogs, RecordFiles, GalleryUses throws | NOBODY (uncaught) | ALARM (trip) | Gallery page down |
| gallery/join.php | Gallery::join DB error (not InvalidArgument) | NOBODY (uncaught) | PULSE | Member needs owner to re-invite: their step |
| gallery/m.php | file missing on disk and S3 off | NOBODY (404 text) | TICKET | Storage down, stays down |
| gallery/m.php | Store::on false or Store::key null for public photo | NOBODY (404 text) | ALARM (trip) | Public photos not showing: visitor harm |
| gallery/m.php | S3::presign throws | NOBODY (uncaught) | ALARM (trip) | Photos don't load for visitors |
| gallery/m.php | GalleryModes::watermarked fails | NOBODY (uncaught) | TICKET | System fault |
| gallery/m.php | GalleryModes::counted DB error | NOBODY (uncaught) | TICKET | Download counts lost, stays down |
| guide/how.php | HowGuides::get throws | NOBODY (uncaught) | ALARM (trip) | Public guide page down |
| guide/how.php | situations query fails | NOBODY (catch, no help line) | TICKET | System fault |
| guide/how.php | engage bar or GuideLinks throws | NOBODY (uncaught) | ALARM (trip) | Public page broken |
| guide/personal.php | require of trip.php fails | NOBODY (uncaught) | ALARM (trip) | Personal guides all down |
| guide/resources.php | ResourceGuides::ready false | NOBODY (shows "Guide not found") | TICKET | System fault shown as not found |
| guide/resources.php | guide()/guideByArea throws | NOBODY (uncaught) | ALARM (trip) | Public guide down |
| guide/resources.php | tv_count_item fails | NOBODY (uncaught) | TICKET | Counts lost, stays down |
| hub/build.php | PDOException | NOBODY (logged, generic message) | TICKET | Database fault, stays down |
| hub/build.php | other Throwable in setup | NOBODY (logged, generic message) | TICKET | System fault |
| hub/build.php | Guides::place or Guides::get throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Guide page broken |
| hub/build.php | Weather::stored throws | NOBODY (catch, no weather) | TICKET | System fault |
| hub/build.php | build step fails (status failed) | NOBODY (note shown, retry offered) | TICKET | Builds failing, stays down |
| hub/build.php | notify POST fails | NOBODY (TvAsk message) | TICKET | Visitor's request lost, stays down |
| hub/index.php | DB or Guides error in setup try | NOBODY (logged, "could not load" page) | ALARM (trip) | Place guides down for visitors |
| hub/index.php | Guides::essentials, picks, landmarks, next queries throw | NOBODY (uncaught) | ALARM (trip) | Page broken |
| hub/index.php | hub_profile / PlaceProfile throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | hub_support query throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | ResourceGuides::guideByArea throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Who-to-call block breaks page |
| hub/index.php | RecBulk::near throws | NOBODY (catch, blank) | TICKET | System fault |
| hub/index.php | LiveEvents::forPlace throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Page broken |
| hub/index.php | JourneyPlan::forPlace throws | NOBODY (catch, no journeys) | TICKET | System fault |
| hub/index.php | Community or GroupGrowth throws | NOBODY (catch, blank) | TICKET | System fault |
| hub/index.php | HelpFind::block throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | Weather::stored or forecast (guide-live) fails | NOBODY (placeholders removed) | TICKET | Forecast down, stays down |
| hub/index.php | weather alerts fetch fails | NOBODY (alerts hidden, silent) | ALARM (trip) | Safety alerts unseen by visitors |
| hub/index.php | road conditions fetch fails | NOBODY (roads hidden) | TICKET | System fault |
| index.php | Home groups/events/journeys/gallery/businesses query fails | NOBODY: error_log per block ("home groups/events/journeys/gallery/businesses") | TICKET | feed silently empty; system fault that stays down |
| index.php | Blocks::zone fails | NOBODY: error_log("home zone") | TICKET | editable zone missing; system fault |
| index.php | Acting bar / context switcher throws | NOBODY: error_log("acting bar") | TICKET | account bar lost on every page; repeats |
| index.php | Database::connection() fails entirely | NOBODY: caught per block, page renders empty | ALARM (trip) | whole site's data dark; stops visitor flow |
| join.php | Auth::register or claim PDOException | NOBODY: error_log("join:") + generic message | TICKET | account creation failing repeatedly is a system fault |
| join.php | Clients::claim fails mid-flow | NOBODY: error_log only on PDOException | TICKET | person stuck, system fault; a person step may also apply (PULSE) |
| journeys/suggested.php | Guides/JourneyPlan DB error (uncaught) | NOBODY: uncaught exception, 500 | TICKET | uncaught fault stays down |
| journeys/suggested.php | Engage bar/comments error | NOBODY | TICKET | page broken for visitors; system fault |
| journeys/view.php | Uncaught DB error in media/comments/listings | NOBODY: uncaught 500 | TICKET | page down; system fault |
| listing/api/claim.php | Claims not ready | NOBODY: 503 response | TICKET | feature off; system fault if unexpected |
| listing/api/claim.php | Claim start/confirm/add_start SMTP send failure | NOBODY: 500 "couldn't send the email" + error_log | ALARM (trip if mail is down for all) | person cannot claim; repeated outside-service failure |
| listing/api/claim.php | Missing prerequisites (email, phone, age) | NOBODY: 428 with needs message | PULSE | person's step to take |
| listing/api/claim.php | Uncaught Throwable | NOBODY: error_log + 500 | TICKET | system fault stays down |
| listing/api/evidence.php | Identity query fails (uncaught, only InvalidArgument caught) | NOBODY: uncaught 500 | TICKET | system fault |
| listing/api/leave.php | Messaging not ready | NOBODY: 503 | TICKET | feature off; system fault |
| listing/api/leave.php | Uncaught DB/mail error | NOBODY: uncaught 500 | TICKET | visitor's message lost; system fault |
| listing/api/referral/confirm.php | PDO error (uncaught) | NOBODY: uncaught 500 | TICKET | system fault |
| listing/api/update-metadata.php | Claims::queueChange or writeField fails | NOBODY: uncaught 500 | TICKET | owner's edit lost; system fault |
| listing/api/vouch.php | Verification::checkVoucherThreshold throws | NOBODY: uncaught 500 | TICKET | system fault |
| listing/businessportal.php | Claims/Team query fails (uncaught) | NOBODY: uncaught 500 | TICKET | owner's portal down |
| listing/confirm.php | ListingMessages::confirm or askTeam throws | NOBODY: error_log("listing confirm help") + message | TICKET | guest messages stuck; system fault |
| listing/location.php | Pin/address save fails | NOBODY: JS error message from API | TICKET | server fault repeats; uncaught path in ListingLocation |
| listing/requests.php | Stop/resume/spam throws | NOBODY: error_log("listing requests page") + message | TICKET | system fault stays down |
| listing/requests.php | Spam report reaches Safety team | NOBODY (ListingMessages::reportSpam) | PULSE | a person (Safety) must decide |
| listing/view.php | Listing DB error | NOBODY: error_log, "could not load" page | ALARM (trip) | public listing page dark for visitors |
| listing/view.php | Session/ListingActions/Hours helpers throw (uncaught) | NOBODY: uncaught 500 | TICKET | system fault stays down |
| listing/view.php | Engage/journeys/shop/gallery/videos blocks | NOBODY: error_log per block | TICKET | section missing; repeated fault |
| login.php | Captcha widget fails to load | NOBODY | TICKET | sign-in blocked; system fault |
| login.php | Email send fails for check-your-email | NOBODY: resend message | ALARM (trip) | account creation and sign-in confirmations blocked for all |
| market/cart.php | Marketplace not ready | NOBODY: "Buying opens once…" | TICKET | feature off; system fault |
| market/cart.php | Gateway script fails to load | NOBODY: inline "didn't load" message | ALARM (trip) | payments down for a business |
| market/cart.php | Stripe/Square/mock_pay API error | NOBODY: TvAsk message | ALARM (trip) | live money path failing |
| market/cart.php | Uncaught MarketCheckout error on page | NOBODY: uncaught 500 | ALARM (trip) | checkout dark; money flow |
| market/download.php | File missing from storage | NOBODY: 404 "ask the seller" | TICKET | paid goods unavailable; system fault |
| market/download.php | Store::redirect or KindCheckout::download throws | NOBODY: uncaught 500 | ALARM (trip) | paid buyers can't get what they bought |
| market/index.php | Database::connection() throws | NOBODY: uncaught, page 500s (line `$pdo = Database::connection();`) | ALARM | visitor-facing site page down; a trip stops nothing, so ALARM as a warning-then-trip |
| market/index.php | Market::ready false (migration not run) | NOBODY: shows "Coming" notice, no log | TICKET | system fault that stays down until migration runs |
| market/index.php | Market::browse / MarketBiz::browse / count throws | NOBODY: uncaught, page 500 | ALARM | visitor's marketplace grid down |
| market/index.php | Market::setting / outCount throws (post button) | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | silent fault; button state wrong, no visitor harm |
| market/index.php | Saved-state query fails | NOBODY: uncaught, page 500 | ALARM | grid page fails for signed-in visitors |
| market/item.php | MarketBiz::ready/get/browse throws | NOBODY: uncaught, 500 | ALARM | item page down for visitors |
| market/item.php | MarketCheckout::buyable/available throws | NOBODY: uncaught, 500 | ALARM | buy path breaks; money-adjacent |
| market/item.php | MarketOffers::forItem throws | NOBODY: uncaught, 500 | ALARM | offer flow down |
| market/item.php | Inform::disclosure throws | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | legal disclosure missing: system fault that must be fixed |
| market/order.php | confirmAndMark (gateway return) throws | NOBODY: `error_log` only (`catch (Throwable $x)`) | ALARM | buyer paid but order may show unpaid; money harm |
| market/order.php | Subscription read via gateway fails | NOBODY: error_log, shows "Ask the business" | TICKET | gateway fault that stays down |
| market/order.php | KindCheckout tickets/downloads throws | NOBODY: uncaught, 500 | ALARM | buyer cannot reach tickets or downloads they paid for |
| market/rules.php | MarketRules::check DB connection fails | NOBODY: returns null connection, check runs without DB | TICKET | check runs with degraded rules; system fault |
| market/ticket.php | KindCheckout::ticket / MarketCheckout::get throws | NOBODY: uncaught, 500 | ALARM | ticket holder at the door cannot show a ticket |
| market/ticket.php | Qr::svg fails | NOBODY: uncaught, 500 | TICKET | renders no code; system fault that stays down |
| market/view.php | Market::ready / get throws | NOBODY: uncaught, 500 | ALARM | post page down for visitors |
| market/view.php | Staff admin_access query fails | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | staff visibility silently lost |
| market/view.php | Market::photos / seller / moreFrom throws | NOBODY: uncaught, 500 | ALARM | post page fails |
| market/view.php | MarketOffers / trades / notesAbout throws | NOBODY: uncaught, 500 | ALARM | offer section breaks on live post |
| media.php | S3::presign throws | NOBODY: uncaught, 500 | ALARM | every public photo on the site fails |
| nexus.php | Nexus::ready / bySlug throws | NOBODY: uncaught, 500 | ALARM | organization page down |
| nexus.php | Nexus::members / all throws | NOBODY: uncaught, 500 | ALARM | organization locations unreachable |
| order.php | ClientOrders / Orders reads throw | NOBODY: uncaught, 500 | ALARM | client cannot see or pay their order |
| order.php | Non-Runtime exception in POST | NOBODY: error_log then "Something went wrong" flash | ALARM | client action failed on a paying order |
| order.php | Reorder Collateral error | NOBODY: caught via generic catch, logged | TICKET | reorder path broken, staying down |
| our-approach.php | page-shell fails | NOBODY: uncaught, 500 | ALARM | trust page down; site-wide shell failure |
| pages/form.php | SitePages::submit throws (non-Invalid/Runtime) | NOBODY: uncaught, 500, visitor message lost | ALARM | a visitor's lead is lost |
| pages/form.php | Database unavailable | NOBODY: uncaught, 500 | ALARM | all forms lose messages |
| pages/sitemap.php | SitePages::all throws | NOBODY: uncaught, empty or 500 XML | TICKET | search indexing broken, system fault |
| pages/view.php | IntakeStager / admin check throws | NOBODY: swallowed (`catch (Throwable) {}`) for admin query; IntakeStager uncaught | TICKET | staff preview silently denied |
| pages/view.php | Page render fails | NOBODY: uncaught, 500 | ALARM | a live public page down |
| pages/view.php | Captcha widget fails | NOBODY: uncaught | TICKET | forms lose their check |
| place/landmark.php | Landmarks::story / get throws | NOBODY: uncaught, 500 | ALARM | landmark page down |
| place/landmark.php | Pairs / outing throws | NOBODY: caught, logged via error_log | TICKET | related-places section silently missing |
| place/landmark.php | PlaceFinder::wantAbout fails | NOBODY: uncaught, 500 | TICKET | description generation fault; page still wanted |
| place/landmark.php | Zip coordinates query fails | NOBODY: uncaught, 500 | ALARM | place page down |
| place/landmark.php | Nations lookup throws | NOBODY: uncaught, 500 | ALARM | tribal-land notice missing: legal risk, page down |
| place/recreation.php | RecBulk::get throws | NOBODY: uncaught, 500 | ALARM | place page down |
| place/recreation.php | Nearest-town query fails | NOBODY: swallowed (`catch (Throwable) { $near = null; }`) | TICKET | location context silently lost |
| place/recreation.php | Featured-in / engage bar throws | NOBODY: uncaught, 500 | ALARM | place page down |
| plans.php | Billing::ready / allowance throws | NOBODY: uncaught, 500 | ALARM | owners cannot see or manage their plan |
| plans.php | Card declined or past_due | NOBODY: page text only | PULSE | the person must update the card |
| plans.php | EarnedStorage::recount throws | NOBODY: error_log only | TICKET | daily count stuck; system fault |
| privacy.php | LegalTexts::live throws | NOBODY: error_log, falls back to draft text | TICKET | legal page serving draft text; must be fixed |
| promo.php | Promotions::byCode throws | NOBODY: uncaught, 500 | ALARM | offer page and codes down |
| promo.php | Biz lookup fails | NOBODY: uncaught, 500 | ALARM | claim/plan links down for a mail-out code |
| q-file.php | BusinessData::open or BizQuotes throws | NOBODY: swallowed to $f = null, then 404 | ALARM | business customer cannot open proof; money/work blocked |
| q-file.php | BizFiles::send fails | NOBODY: uncaught | TICKET | file transfer broken, system fault |
| q.php | DB error loading business entity (PDO throws on prepare/execute) | NOBODY: uncaught, page errors out | ALARM | live site-wide page fault, visitor-facing |
| q.php | BusinessData::open or BizQuotes::byToken throws | NOBODY: caught, error_log('q.php: ...') | TICKET | system fault, page shows not-found, stays down |
| q.php | Mailer::send fails on approve/decline | NOBODY: caught, error_log('q.php tell:') | TICKET | owner not told; system fault that stays down |
| q.php | Approve/decline/proof write fails (non-InvalidArgument throwable) | NOBODY: not caught by InvalidArgumentException catch, uncaught | ALARM | money/customer flow stopped; trip if it blocks approval |
| q.php | BizFiles::forQuote fails | NOBODY: uncaught | TICKET | system fault, proof section breaks |
| q.php | Customer's proof decision or approval needs a person to act | NOBODY | PULSE | the business must act on the answer |
| qr/cart.php | Checkout or payment API error (Go.go rejects) | NOBODY: error shown in TvAsk, no server log | ALARM | visitor money flow stops |
| qr/cart.php | QrIssue::cart or CartPlans::groups throws | NOBODY: swallowed (catch Throwable) | TICKET | cart count silently wrong; system fault |
| qr/cart.php | Plan/pack purchase fails after card taken | NOBODY: client error only | ALARM | money taken without codes; trip if it stops a flow |
| qr/cart.php | Status fetch fails on load | NOBODY: "items.innerHTML" error text | ALARM | page unusable, visitor/member harm |
| qr/index.php | api/qr.php preview fails or network down | NOBODY: "Couldn't draw it" message | TICKET | system fault that stays down |
| qr/index.php | Add to cart / create fails | NOBODY: TvAsk message | ALARM | money flow stops if persistent |
| qr/index.php | bootstrap/QrIssue/page-shell include fails | NOBODY: fatal, uncaught | ALARM | site-wide page down |
| qr/manage.php | QrIssue::byToken or claim throws | NOBODY: uncaught | TICKET | system fault, codes unreachable |
| qr/manage.php | Waiting order never becomes paid (refresh fails) | NOBODY: retry in 15s, no record | PULSE | customer may need to confirm payment; then TICKET if system |
| qr/manage.php | Card form for pending order fails | NOBODY: Go.cardForm error | ALARM | payment blocked |
| qr/manage.php | Dynamic plan buy fails | NOBODY: TvAsk message | ALARM | money flow stops |
| qr/manage.php | Stats or switch on/off fails | NOBODY: TvAsk message | TICKET | system fault if persistent |
| register.php | tv_google_session or GoogleAuth::pending throws | NOBODY: uncaught fatal | ALARM | sign-up blocked site-wide for social |
| register.php | Captcha::widget or register API fails | NOBODY: status text shown | TICKET | system fault stays down |
| register.php | Registration API 5xx or network | NOBODY: "Something went wrong" | TICKET | system fault stays down |
| reset-password.php | Session fetch fails (csrf) | NOBODY: JS catch, "Something went wrong" | TICKET | system fault stays down |
| shop/domains.php | Roles::current throws | NOBODY: swallowed | TICKET | wrong account context; system fault |
| shop/domains.php | domains view fails | NOBODY: uncaught | TICKET | page down for members |
| shop/index.php | Billing::allowance or Roles::current throws | NOBODY: swallowed (catch Throwable) | TICKET | shop shows wrong plan; system fault |
| shop/index.php | CartPlans::groups or QrIssue::cart throws | NOBODY: swallowed | TICKET | cart count wrong |
| shop/index.php | Add to cart (cart: link) fails | NOBODY: TvAsk message | ALARM | purchase flow stops |
| shop/index.php | Billing::ready false / DB down | NOBODY: page renders with empty plans | ALARM | sales blocked, live harm |
| sitemap.php | Staging check or DB error on count | NOBODY: swallowed (catch Throwable) | TICKET | sitemap silently empty; SEO fault stays down |
| sitemap.php | Listing query or ListingSafety throws | NOBODY: error_log in outer catch | TICKET | stays down |
| stg-enter.php | Test account lookup throws | NOBODY: error_log only | TICKET | staging fault, stays down |
| takedown.php | Takedowns::file throws unexpectedly | NOBODY: uncaught (only InvalidArgument/Runtime caught) | ALARM | takedown legal/safety request lost |
| takedown.php | Describe or facts query fails | NOBODY: swallowed (facts) or uncaught (describe) | TICKET | page content fault |
| terms.php | LegalTexts::live throws | NOBODY: error_log only, falls back to draft text | TICKET | published terms wrong; legal text stays down |
| terms.php | tv_page_start or css fails | NOBODY: fatal | ALARM | site page down |
| trip/index.php | user/trips/trip.php fails (require) | NOBODY: fatal | ALARM | shared trip page down |
| two-step.php | TwoStep::send fails (email) | NOBODY: message shown | TICKET | staff can't sign in; stays down |
| two-step.php | TwoStep::check throws unexpected | NOBODY: message shown | TICKET | system fault stays down |
| two-step.php | Staff locked out (no code arrives) | NOBODY | PULSE | staff person must act; escalate to TICKET if repeated |
| vendor.php | Vendors::byLink or workOrders query throws | NOBODY: uncaught | TICKET | vendor page down, stays down |
| vendor.php | Vendors::emailLink fails | NOBODY: error_log, message shown | TICKET | stays down |
| verify-email.php | api/auth/verify-email.php fails (5xx or network) | NOBODY: fail() text shown | TICKET | system fault stays down |
| verify-email.php | setup.php save fails | NOBODY: TvAsk message | TICKET | consent not saved; system fault |
| verify-listing.php | VerifyRequests::decide throws unexpectedly | NOBODY: uncaught (only InvalidArgument caught) | TICKET | verification stuck; system fault |
| verify-listing.php | VerifyRequests::open throws | NOBODY: uncaught | TICKET | page down |
| wo.php | WorkOrders::byToken or DB error | NOBODY: uncaught | ALARM | vendor page down, live work stopped |
| wo.php | Store::redirect or file read fails | NOBODY: 404 text "file isn't here" | TICKET | file missing; system fault stays down |
| wo.php | vendorMove fails (non-runtime) | NOBODY: error_log, message | ALARM | production handoff blocked |
| wo.php | Vendor new-link email fails | NOBODY: error_log, message | TICKET | stays down |
| wo.php | Vendor cost not set (preview) | NOBODY: display text | PULSE | our team must set cost before send |
| user/accounts.php | listing-name query fails (PDOException) | NOBODY (inner catch, falls back to plain query) | TICKET if fallback also fails | system fault that stays down |
| user/accounts.php | fallback query fails | NOBODY (empty catch) | TICKET | repeated silent failure hides a DB fault |
| user/api/bell.php | People::waiting throws | NOBODY (error_log) | TICKET | system fault stays down, bell silently wrong |
| user/api/bell.php | BizMessages/Notify count throws | NOBODY (`$try`, error_log) | TICKET | same, repeats per request |
| user/api/bell.php | staff PageCache/tv_pulse_bell_n throws | NOBODY (catch, returns 0) | TICKET | returns false zero, hides real alerts |
| user/api/business-messages.php | library not ready (503) | NOBODY (Response::error) | TICKET | site setup missing, stays down until fixed |
| user/api/business-messages.php | Reports::file fails for a reported message | NOBODY (uncaught, falls to global handler) | PULSE for the reporter only if user must act; else TICKET | unreported abuse is live harm: ALARM |
| user/api/comms.php | Notify::settings or setChannel throws non-Invalid exception | NOBODY (uncaught) | TICKET | system fault |
| user/api/context.php | PDOException on switch | NOBODY (returns 500 to caller, error_log) | TICKET if it repeats | system fault that stays down |
| user/api/context.php | StaffLogin::switchTo fails | NOBODY (uncaught Throwable, 500 to caller) | TICKET | system fault |
| user/api/delete-account.php | mail send fails after deletion | NOBODY (AccountDeletion::mail swallow, not visible here) | TICKET | a required notice never sent |
| user/api/delete-account.php | run() fails mid-deletion (partial) | NOBODY (uncaught, no shutdown handler reached) | ALARM (trip: stops deletion flow) | data half-deleted is live harm; Database.php shutdown only counts if its failure path reaches it, not shown here |
| user/api/mailboxes.php | Mailboxes::syncFor fails | NOBODY (uncaught Throwable, 500 to caller) | TICKET | a mailbox fails to sync and stays down |
| user/api/notice.php | Standing::confirm/askReview throws non-Invalid | NOBODY (uncaught) | PULSE (the member must act on their notice) | a person's step |
| user/api/push.php | WebPush::test / subscribe RuntimeException | NOBODY (503 to caller, error_log) | TICKET | push broken for everyone stays down |
| user/api/push.php | push send failure (in WebPush, not shown) | NOBODY | TICKET | system fault |
| user/api/pulse-act.php | PulseAct::report/ block throws generic Throwable | NOBODY (500 to caller, error_log) | TICKET | system fault; a report that doesn't file is live harm, so ALARM if Reports::file failed |
| user/api/pulse.php | MemberPulse::stream throws | NOBODY (500 "isn't available", error_log) | TICKET | Pulse down for everyone |
| user/api/qr.php | ShortCodes not ready | NOBODY (503 to caller) | TICKET | setup missing |
| user/api/referrals.php | DB error on query | NOBODY (uncaught; no catch) | TICKET | system fault |
| user/api/saved-searches.php | any PDOException | NOBODY (error_log, generic 500) | TICKET | system fault; the catch-all hides the cause |
| user/dashboard.php | Roles::current / contexts throws | NOBODY (uncaught; blank page) | TICKET | page down for signed-in people |
| user/dashboard.php | Gallery::sync fails | NOBODY (catch, error_log, empty gallery) | TICKET | silent wrong content |
| user/delete-account.php | blockers/summary query fails | NOBODY (uncaught) | TICKET | page down |
| user/domains/index.php | tv_domains_view throws | NOBODY (uncaught) | TICKET | Domains page down |
| user/experiences/index.php | Experiences not ready | NOBODY (inline message) | TICKET | setup missing |
| user/experiences/index.php | journeys query fails | NOBODY (empty catch) | TICKET | silent |
| compose.php | Journeys::save throws non-InvalidArgument (DB error) | NOBODY: uncaught, page 500 (no handler in this file) | TICKET | system fault; Database shutdown handler only reached if the error is fatal, not a caught path |
| compose.php | Per-photo updatePhoto/removePhoto DB error | NOBODY: uncaught, 500 | TICKET | system fault, not a person's step |
| compose.php | Journeys::get / media / detailed DB error on load | NOBODY: uncaught, 500 | TICKET | system fault that stays down |
| compose.php | Listing names query (entities) fails | NOBODY: uncaught | TICKET | system fault |
| index.php | Become contributor: AgeGate::confirm / MemberVerification::accept throws non-InvalidArgument | NOBODY: uncaught, 500 | TICKET | system fault |
| index.php | Journeys::become DB error | NOBODY: uncaught, 500 | TICKET | system fault |
| index.php | Journeys::mine / invites / blockers DB error | NOBODY: uncaught | TICKET | system fault |
| index.php | Author lookup for listing-posted journey fails | NOBODY: uncaught | TICKET | system fault |
| market/index.php | Market::mine / buying / categories / setting DB error | NOBODY: uncaught, 500 | TICKET | system fault |
| market/index.php | MarketOffers::forUser / waiting / openCounts DB error | NOBODY: uncaught | TICKET | system fault |
| market/index.php | MarketCheckout::forBuyer DB error | NOBODY: uncaught | ALARM (trip, sits on money/orders page) | live money surface |
| notice.php | Standing::byToken / current / history DB error | NOBODY: uncaught, 500 | PULSE for the member (their notice cannot show) plus TICKET | a person's notice is missing; system fault |
| notice.php | notice API (/user/api/notice.php) fails | NOBODY: msg text only | NOBODY (5xx → TICKET) | the action is the member's step; a failed confirm leaves the deadline, so PULSE |
| notice.php | Confirm deadline passes while API down | NOBODY | PULSE | member must act before due_at |
| orders.php | ClientOrders::forMember DB error | NOBODY: uncaught | TICKET | system fault |
| orders.php | Collateral::forClient DB error | NOBODY: caught in verification only, else uncaught | TICKET | system fault |
| orders.php | Reorder DB/PDO error | NOBODY: error_log + generic flash | TICKET | system fault; error_log is not routing |
| post.php | MemberPosts::get / canSee DB error | NOBODY: uncaught | TICKET | system fault |
| post.php | People::user DB error | NOBODY: uncaught | TICKET | system fault |
| profile.php | People table missing / People::user DB error | NOBODY: "Profile not found" | TICKET | system fault shown as not found hides it |
| profile.php | People::relation DB error | NOBODY: uncaught | TICKET | system fault |
| profile.php | Staff team-badge query fails | NOBODY: swallowed (`catch Throwable {}`) | TICKET | system fault swallowed; should surface |
| profile.php | Journeys::cardsFor DB error | NOBODY: uncaught | TICKET | system fault |
| profile.php | Gallery / MemberPosts::fillChannel error | NOBODY: fillChannel logs via error_log; gallery uncaught | TICKET | system fault |
| profile.php | People API (/user/api/people.php) fails (block/connect) | NOBODY: msg text | NOBODY (5xx → TICKET) | expected user error; a failed block is harm, so ALARM if repeated |
| restore-account.php | AccountDeletion::byToken / closing DB error | NOBODY: uncaught | ALARM (trip: a closing account can't be restored or deleted; live harm to a member) | money/data surface, stays down |
| restore-account.php | Restore API fails | NOBODY: "Something went wrong" | PULSE (member's own step) plus TICKET on 5xx | member must act again |
| staff-link.php | StaffLogin::memberLinkFor DB error | NOBODY: uncaught | TICKET | system fault |
| staff-link.php | Link API fails | NOBODY: TvAsk.say | NOBODY (5xx → TICKET) | expected user error |
| transfer.php | Team::transfer DB error | NOBODY: uncaught | TICKET | system fault |
| transfer.php | Team::answerTransfer DB error (not RuntimeException) | NOBODY: uncaught | TICKET | system fault; also PULSE for the person whose offer is stuck |
| transfer.php | Roles::setCurrent fails | NOBODY: swallowed `catch Throwable {}` | TICKET | system fault swallowed |
| transfer.php | Billing::current fails | NOBODY: swallowed | TICKET | money-adjacent fault swallowed; ALARM if billing stays down |
| trips/index.php | Trips::mine DB error | NOBODY: uncaught | TICKET | system fault |
| trips/index.php | Trips::stops DB error | NOBODY: uncaught | TICKET | system fault |
| trips/index.php | Trips API (rename/remove/delete) fails | NOBODY: TvAsk.say err | NOBODY (5xx → TICKET) | expected user error |
| trips/trip.php | Trips::own / byToken / guide DB error | NOBODY: 404 "not found" (hides the fault) | TICKET | system fault shown as missing |
| trips/trip.php | Trips::plan / stops DB error | NOBODY: uncaught | TICKET | system fault |
| trips/trip.php | JourneyPlan::forPlace throws | NOBODY: swallowed `catch Throwable` | TICKET | system fault swallowed |
| trips/trip.php | Hours::clock / timezone bad | NOBODY: uncaught DateTimeZone error | TICKET | system fault |
| trips/trip.php | Guide held by check | NOBODY: message tells user to change words | PULSE (the author's step to edit and republish) | a person's step |
| trips/trip.php | Guide withdrawn/hidden with DB error on count (tv_count_item) | NOBODY: uncaught | TICKET | system fault |

## Every row

| file | failure mode | today | proposed | why |
|---|---|---|---|---|
| how-guides.php | Not set up (HowGuides::ready false) | NOBODY (renders "Not set up yet" card) | NOBODY | expected setup state shown to staff |
| how-guides.php | CSRF mismatch on POST | NOBODY (flash + redirect) | NOBODY | expected user error (stale session) |
| how-guides.php | HowGuides::save/request/decide throws InvalidArgumentException | NOBODY (flash error, line `catch (InvalidArgumentException $ex)`) | NOBODY | expected bad input |
| how-guides.php | HowGuides::save/refresh throws other Throwable (DB error) | NOBODY (uncaught; no catch for non-InvalidArgument, request 500s) | TICKET | system fault that stays down |
| how-guides.php | Database::connection() fails | NOBODY (uncaught fatal) | ALARM | site-wide DB outage, trip |
| how-guides.php | Guide page link target missing (id gone) | NOBODY (renders "That guide is gone") | NOBODY | expected state |
| identities.php | Identity::ready false | NOBODY (renders "Not set up yet") | NOBODY | setup state |
| identities.php | CSRF mismatch, JSON build request | NOBODY (403 JSON) | NOBODY | expected user error |
| identities.php | Identity::buildKind throws during batch (DB error) | NOBODY (JSON `{error}` only from uncaught path; fetch shows "Stopped") | TICKET | build job failing and staying down |
| identities.php | Identity::know throws non-InvalidArgument | NOBODY (uncaught, 500) | TICKET | system fault |
| identities.php | Identity::build / IdentityJobs::look throws | NOBODY (uncaught) | TICKET | system fault |
| identities.php | Found-search SQL fails (line `error_log('identities search…')`) | NOBODY (logged, empty results) | TICKET | fault that stays down, logged only |
| identities.php | Lists query fails (line `error_log('admin/identities.php…')`) | NOBODY (logged, lists blank) | TICKET | fault that stays down, logged only |
| identities.php | SourceIndex::about throws in card | NOBODY (uncaught) | TICKET | system fault |
| identities.php | Nothing with that number (`$rec` null) | NOBODY (message shown) | NOBODY | expected user error |
| index.php | router.php missing/fails | NOBODY (uncaught) | ALARM | whole admin dashboard down |
| insights.php | PlatformCounts::ready false | NOBODY (inline notice) | TICKET | tracking table missing, stays down |
| insights.php | PlatformCounts / ListingActions query throws | NOBODY (uncaught on most queries) | TICKET | system fault |
| insights.php | Trips::resolve or RecBulk/Links lookup throws | NOBODY (`catch (Throwable) {}` in names()) | NOBODY | non-critical label fallback, swallowed |
| insights.php | Admin counts tv_admin_counts throws | NOBODY (`catch (Throwable) { return; }`) | TICKET | menu count failing, stays down |
| insights.php | Search-term held/SQL throws | NOBODY (uncaught) | TICKET | system fault |
| journeys.php | Not staff (403/401 page) | NOBODY | NOBODY | expected auth refusal |
| journeys.php | Journeys::ready/managed false (needsSql) | NOBODY (inline notice) | TICKET | migration missing, stays down |
| journeys.php | POST invalid action or missing reason (InvalidArgumentException) | NOBODY (session flash) | NOBODY | expected user error |
| journeys.php | Journeys::setEditorial/setHidden/remove throws non-InvalidArgument | NOBODY (uncaught, 500) | TICKET | system fault |
| journeys.php | Trips::hideGuide throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| journeys.php | CSRF mismatch | NOBODY (InvalidArgumentException flash) | NOBODY | expected user error |
| landmarks.php | Landmarks::ready false | NOBODY (503 "Not set up yet") | TICKET | migration missing, stays down |
| landmarks.php | Not staff / not signed in | NOBODY (403/401) | NOBODY | expected auth refusal |
| landmarks.php | Landmarks::review/add throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| landmarks.php | SearchIndex::refreshLandmark throws | NOBODY (`error_log('landmarks reindex')`, swallowed) | TICKET | search index stale, stays down |
| landmarks.php | Landmarks::queue/counts query fails | NOBODY (uncaught) | TICKET | system fault |
| landmarks.php | Bad input (approve without Editor, missing evidence URL) | NOBODY (flash) | NOBODY | expected user error |
| listing-add.php | Staff refused (tv_listing_staff_require) | NOBODY | NOBODY | expected auth refusal |
| listing-add.php | CSRF mismatch or bad clean input (InvalidArgumentException) | NOBODY (flash) | NOBODY | expected user error |
| listing-add.php | AddBusiness::duplicates/create throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| listing-add.php | IdentityJobs::look throws | NOBODY (`error_log('listing-add look')`, listing still added) | TICKET | crawler job fault that stays down |
| listing-edit.php | Listing not found | NOBODY (page says "not found") | NOBODY | expected state |
| listing-edit.php | IntakeStager::adminSave InvalidArgument | NOBODY (flash, form kept) | NOBODY | expected bad input |
| listing-edit.php | setSuppressed / entity_metadata write / Aliases::set throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| listing-edit.php | ListingCategories::set throws | NOBODY (uncaught) | TICKET | system fault |
| listing-edit.php | Nexus API / SearchIndex reindex throws | NOBODY (`catch (Throwable) {}` swallowed) | TICKET | search not updated, stays down |
| listing-edit.php | PageCache::forget throws | NOBODY (uncaught) | NOBODY | cache miss self-heals; make swallowed-safe |
| listing-intake.php | Staff refused | NOBODY (tv_crawler_require_admin) | NOBODY | expected auth refusal |
| listing-intake.php | Intake site fetch fails (SiteFetcher, in api) | NOBODY (returned to caller as error) | NOBODY | outside site down; caller sees it |
| listing-intake.php | Client-side crawl request fails (`api()` reject) | NOBODY (shows error text in `li-crawl-status`) | NOBODY | caller sees it |
| listing-intake.php | Review API review.php throws non-validation | NOBODY (shows error beside buttons) | TICKET | system fault that stays down |
| listing-intake.php | Clusters API throws | NOBODY (shown in panel) | TICKET | system fault |
| listing-new.php | Suggestion gone or already a listing | NOBODY (message) | NOBODY | expected state |
| listing-new.php | Suggestion emailed / AddBusiness::fromSuggestion throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| listing-new.php | Duplicate check throws | NOBODY (uncaught) | TICKET | system fault |
| listings.php | tv_admin_counts throws | NOBODY (`catch (Throwable) {}`, counts zero) | TICKET | overview counts wrong, stays down |
| listings.php | $q() count queries fail | NOBODY (`catch (Throwable) { return 0; }`) | TICKET | stays down, silent zeros |
| listings.php | AutoImport::exhausted throws / crawler_raw_index read | NOBODY (`catch (Throwable) {}`) | TICKET | crawler backlog unknown, stays down |
| listings.php | Listings & places staff refused | NOBODY (tv_listing_staff_require) | NOBODY | expected auth refusal |
| listings.php | Embedded tool iframe fails to load | NOBODY (browser only) | TICKET | tool down, stays down |
| login.php | StaffLogin not ready | NOBODY (renders "Run migration" text) | TICKET | migration missing, stays down |
| login.php | Bad password / wrong code (RuntimeException) | NOBODY (inline error) | NOBODY | expected user error |
| login.php | Staff login backend throws non-RuntimeException (DB, mail) | NOBODY (`error_log('staff login')`, generic message) | ALARM | staff cannot sign in, trip |
| login.php | Help request (StaffMailHelp) fails | NOBODY (error shown) | PULSE | a person must answer the owners' case |
| login.php | Code email not delivered | NOBODY (resend offered) | PULSE | a staff member needs a new way in |
| logs.php | Not staff (tv_admin_require) | NOBODY | NOBODY | expected auth refusal |
| logs.php | Log query fails (`catch (Throwable) {}`) | NOBODY (shows "Nothing logged") | TICKET | audit log unreadable, stays down |
| manifest.php | Not a client order, or Shipments not ready | NOBODY (404 text) | NOBODY | expected state |
| manifest.php | Staff refused (tv_crawler_require_admin) | NOBODY | NOBODY | expected auth refusal |
| manifest.php | Orders/Shipments query throws | NOBODY (uncaught, 500) | TICKET | shipping papers unavailable, stays down |
| manifest.php | Pack or dest not found | NOBODY (404) | NOBODY | expected state |
| nations.php | Nations::ready false | NOBODY (503 "Run migration") | TICKET | migration missing, stays down |
| nations.php | Not staff / not signed in | NOBODY (403/401) | NOBODY | expected auth refusal |
| nations.php | Saving without Editor (InvalidArgumentException) | NOBODY (flash) | NOBODY | expected user error |
| nations.php | Nations::save throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| nations.php | Open-places query (PDOException) | NOBODY (`catch (PDOException) {}`, counts absent) | TICKET | silent, stays down |
| nations.php | Nation id not found | NOBODY (form shows empty/blank) | NOBODY | expected state |
| nexus.php | Database::connection() throws | NOBODY (uncaught, no call wraps it) | ALARM | Site-wide DB outage stops the page |
| nexus.php | Nexus::ready false (migration not run) | NOBODY (shows text at page level) | TICKET | System fault, stays down until migration runs |
| nexus.php | CSRF mismatch on POST | NOBODY (InvalidArgumentException caught, flash) | NOBODY | Expected user error (expired session) |
| nexus.php | Nexus::create/update/remove invalid input | NOBODY (catch InvalidArgumentException, flash) | NOBODY | Expected user error |
| nexus.php | Nexus::create/link throws non-InvalidArgument (DB) | NOBODY (uncaught by the catch) | TICKET | System fault in a write that stays down |
| nexus.php | Nexus::get/members/suggestions DB error | NOBODY (uncaught) | ALARM | Breaks the page for admins; live harm low, so trip only if it stops a flow: keep NOBODY-to-TICKET; choose TICKET |
| nexus.php | tv_crawler_require_admin / IntakeStager::existingListing fails | NOBODY (uncaught) | TICKET | System fault that stays down |
| order.php | Database::connection() throws | NOBODY (uncaught) | ALARM | Site-wide DB outage; stops checkout admin and payments |
| order.php | Orders::ready false | NOBODY (page text only) | TICKET | System fault until migration runs |
| order.php | CSRF mismatch | NOBODY (RuntimeException caught, flash) | NOBODY | Expected user error |
| order.php | Refund/credit amount invalid ($cents) | NOBODY (caught, flash) | NOBODY | Expected user error |
| order.php | Orders::requestRefund/refund/fix throws (DB or QB) | NOBODY (catch Throwable, flash only) | ALARM | Money path failing; trip if it stops refunds |
| order.php | QuickBooksPay::paid / ClientOrders::fromQuickBooks outside service down | NOBODY (caught, flash text) | ALARM | Outside service down blocks payment checks: live money harm |
| order.php | Cancel of work order WorkOrders::cancel throws | NOBODY (caught, appended to message) | TICKET | Vendor not told; system fault that stays down |
| order.php | Chargeback/cancel DB error | NOBODY (caught, flash) | ALARM | Money record may be wrong |
| order.php | Order not found (?id unknown) | NOBODY (renders "no order" text) | NOBODY | Expected user error |
| order.php | QrIssue::issueShort fails while rendering codes | NOBODY (uncaught in render) | TICKET | System fault; codes display broken |
| people.php | Database::connection() / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| people.php | Standing::tick / Standing::board throws | NOBODY (uncaught; tv_admin_counts wrapped) | TICKET | System fault in notices |
| people.php | Standing action (warn/revoke) DB error | NOBODY (JSON error to client) | ALARM | Access revocation may not apply |
| people.php | Member lookup with no match / bad id | NOBODY (JSON error, "No one by that name") | NOBODY | Expected user error |
| people.php | Team grant add with unknown email | NOBODY (JSON error to form) | NOBODY | Expected user error |
| people.php | Team roles fetch (/user/api/context.php) fails | NOBODY (shows text in team box) | TICKET | System fault that stays down |
| products.php | Database::connection() throws | NOBODY (uncaught) | ALARM | Site-wide outage; blocks client orders |
| products.php | Products::ready false | NOBODY (page text) | TICKET | Migration not run; stays down |
| products.php | Products::save RuntimeException (bad input) | NOBODY (caught, flash, form kept) | NOBODY | Expected user error |
| products.php | Products::save PDOException (not RuntimeException) | NOBODY (uncaught; 500) | TICKET | System fault in a write |
| promotions.php | Database::connection() throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| promotions.php | Promotions::issueGoCode / kitMakeCodes fails (DB or QR) | NOBODY (caught; error_log for PDO, flash) | TICKET | Code issuance broken and stays down |
| promotions.php | kitGrantTrial (Billing) fails | NOBODY (caught, flash) | ALARM | Trial/billing money path |
| promotions.php | Kit leave page: PNG/QR generation fails | NOBODY (empty image silently) | TICKET | Printable claim QR missing; system fault |
| promotions.php | CSV export: leadCodes DB error | NOBODY (uncaught, partial CSV) | TICKET | System fault in export |
| promotions.php | canMake false / unknown action / expired session | NOBODY (caught, flash) | NOBODY | Expected user error |
| quickbooks.php | Database::connection() / tv_crawler_require_admin fails | NOBODY (uncaught) | ALARM | Site-wide outage; payments admin dead |
| quickbooks.php | QuickBooksPay::connect fails (OAuth callback) | NOBODY (caught, flash) | ALARM | Buying can't open; live money harm |
| quickbooks.php | Intuit state mismatch / expired connect | NOBODY (flash) | NOBODY | Expected user error (expired sign-in) |
| quickbooks.php | QuickBooksPay::stillConnected / disconnect throws | NOBODY (caught, flash) | ALARM | Connection state uncertain; money path |
| quickbooks.php | Order-count query fails | NOBODY (error_log only, shows zeros) | TICKET | Health numbers wrong; system fault |
| quickbooks.php | Log file unreadable | NOBODY (silent "No calls logged") | TICKET | Health check blind; system fault |
| quickbooks.php | QB env mode switch with no keys (configured false) | NOBODY (flash) | NOBODY | Expected user error (keys not added yet) |
| quickbooks.php | QuickBooksPay::setMode throws | NOBODY (caught, flash) | ALARM | Mode switch can change live checkout |
| rebuild.php | tv_crawler_require_admin / Database throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| rebuild.php | Nexus::ready false / no nexus found | NOBODY (silent null) | NOBODY | Expected user error (bad link) |
| rebuild.php | Website read (crawler) outside site down or timeout | NOBODY (API error shown to person via JS) | TICKET | Outside source down that stays down |
| rebuild.php | Apply plan DB error mid-way | NOBODY (error shown, partial state) | TICKET | System fault; partial apply needs undo |
| rebuild.php | Invalid URL entered | NOBODY (JS error text) | NOBODY | Expected user error |
| recreation.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| recreation.php | RecBulk::ready false | NOBODY (page text) | TICKET | Migration not run; stays down |
| recreation.php | RecBulk::setHidden DB error | NOBODY (uncaught after POST) | TICKET | Hidden place may stay visible; system fault |
| recreation.php | CSRF expired | NOBODY (flash) | NOBODY | Expected user error |
| reports.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| reports.php | Reports::open DB error | NOBODY (uncaught) | TICKET | System fault in moderation queue |
| reports.php | Reports::decide DB error (remove/restore) | NOBODY (uncaught; not InvalidArgument) | ALARM | Harmful post may stay live; live harm |
| reports.php | Reports::ready / Community::ready false | NOBODY (page text) | TICKET | Migration not run |
| reports.php | CSRF or invalid decision | NOBODY (flash) | NOBODY | Expected user error |
| resource-guides.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| resource-guides.php | ResourceGuides::check fails (outside source down, timeout) | NOBODY (flash "not found") | TICKET | Outside service down; entries stay hidden |
| resource-guides.php | saveEntry / saveGuide DB error | NOBODY (caught Throwable, flash, error_log) | TICKET | System fault in write |
| resource-guides.php | Situations query fails | NOBODY (swallowed by empty catch) | TICKET | Silent failure hides situation tags |
| resource-guides.php | CSRF expired | NOBODY (flash) | NOBODY | Expected user error |
| review-item.php | Database / IntakeStager::oneRow throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| review-item.php | AutoImport::evaluate throws | NOBODY (uncaught) | TICKET | System fault in review |
| review-item.php | Identity::card / fromIntake throws | NOBODY (uncaught) | TICKET | System fault in what-we-know panel |
| review-item.php | freshMatch throws | NOBODY (swallowed by catch) | TICKET | Duplicate check silently skipped; system fault |
| review-item.php | Approve or fillGaps DB error (non-InvalidArgument) | NOBODY (uncaught) | ALARM | Listing write failed; review queue stalls |
| review-item.php | Reject DB error | NOBODY (uncaught) | TICKET | System fault in write |
| review-item.php | Missing category / no answer chosen | NOBODY (inline error) | NOBODY | Expected user error |
| router.php | Database::connection / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage; all admin down |
| router.php | Workflow::seed fails | NOBODY (uncaught) | TICKET | System fault that stays down |
| router.php | Unknown module or section (404) | NOBODY (404 page) | NOBODY | Expected user error (bad URL) |
| router.php | Module section not allowed (canSection false) | NOBODY (shows "ask an owner") | NOBODY | Expected user error (auth refused) |
| router.php | tv_admin_board_light fails | NOBODY (swallowed, returns '') | TICKET | Board light silently missing; system fault |
| router.php | Item page require fails (missing file) | NOBODY (fatal) | TICKET | System fault |
| safety.php | Database / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| safety.php | tv_admin_counts fails | NOBODY (swallowed) | TICKET | Badge counts silently zero |
| safety.php | Standing::tick / board DB error | NOBODY (uncaught) | TICKET | Notices and reviews not shown; system fault |
| safety.php | Decide (lift/uphold) API fails | NOBODY (TvAsk message only) | ALARM | Lift of a revocation may not apply |
| sales.php | Database / tv_admin_require throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| sales.php | Sales::ready false | NOBODY (page text) | TICKET | Migration not run |
| sales.php | Sales::funnel DB error | NOBODY (uncaught) | TICKET | System fault in dashboard |
| sales.php | Sales::log / invite save fails (API) | NOBODY (error text to staff) | TICKET | Logged follow-up lost; system fault |
| sales.php | Claim invite email send fails (outside mail) | NOBODY (API error to staff) | ALARM | Outside mail service down blocks claim invites |
| sales.php | Card scanner or StaffLogin throws | NOBODY (uncaught) | TICKET | System fault in tool |
| sales.php | Field add: duplicate found | NOBODY (shown, user decides) | NOBODY | Expected user path |
| sales.php | BUSINESS_POSTAL_ADDRESS missing | NOBODY (text note) | TICKET | Config fault blocks email sends |
| search-demand.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| search-demand.php | SearchDemand::funnel / lacking DB error | NOBODY (uncaught) | TICKET | System fault in report |
| search-demand.php | CrawlTargets::queue DB error | NOBODY (uncaught after POST) | TICKET | Crawler target not queued |
| search-demand.php | Invalid target input | NOBODY (flash) | NOBODY | Expected user error |
| search-demand.php | Migration not run | NOBODY (page text) | TICKET | Stays down until migration |
| search-index.php | Batch build fails (DB or code) | NOBODY (Response 500 to page, error_log) | TICKET | Search index stays stale; system fault |
| search-index.php | Database connection throws | NOBODY (uncaught) | ALARM | Site-wide outage; search dies |
| search-index.php | Bad kind or CSRF or not admin | NOBODY (Response 4xx) | NOBODY | Expected user error (auth refused) |
| search-index.php | Migration not run | NOBODY (JSON/text) | TICKET | Stays down until migration |
| search-learning.php | Database / tv_crawler_require_admin throws | NOBODY (uncaught) | ALARM | Site-wide outage |
| search-learning.php | Learning::run throws (outside sources, time limit) | NOBODY (caught, flash) | TICKET | Scoring stalls; system fault |
| search-learning.php | Learning::adminSet fails | NOBODY (caught, flash) | TICKET | Hold not saved; system fault |
| search-learning.php | q1 queries fail | NOBODY (swallowed by catch, empty arrays) | TICKET | Silent empty page; system fault |
| search-learning.php | Migration not run | NOBODY (page text) | TICKET | Stays down until migration |
| search-learning.php | Invalid status or CSRF | NOBODY (flash) | NOBODY | Expected user error |
| search-misses.php | Database::connection() throws at load | NOBODY: uncaught, bootstrap error page | ALARM (trip) | Admin page down; live site may be affected |
| search-misses.php | Editor JSON: invalid/missing `change` in edit_read | NOBODY: Response::error 422 'Nothing to try.' | NOBODY | Expected user error |
| search-misses.php | Editor JSON: bad words, unknown W, bad season/place | NOBODY: Response::error 422 | NOBODY | Expected user error |
| search-misses.php | Editor JSON: CSRF token mismatch | NOBODY: Response::error 403 'csrf' | NOBODY | Expected user error (expired session) |
| search-misses.php | Editor JSON: non-admin caller | NOBODY: Response::error 403 'forbidden' | NOBODY | Expected auth refusal |
| search-misses.php | UniversalSearch::search / suggest throws in 'find' or 'analyze' | NOBODY: catch Throwable, error_log, Response 500 | TICKET | Search core fault that stays down; visitors' search same code |
| search-misses.php | Missing WordSenses.php in analyze | NOBODY: is_file guard, silently skipped | TICKET | Missing file is a deploy fault; should stay visible |
| search-misses.php | Migration not run (search_meanings, search_senses, search_edits, search_drafts, suggestion flags) | NOBODY: Response 503 'not_configured' | TICKET | System fault that stays down until a person runs the migration |
| search-misses.php | Meaning/sense/rule save DB write fails | NOBODY: caught by Throwable block, error_log, 500 | TICKET | Stays down until fixed; not a visitor harm |
| search-misses.php | SearchEdits::save / undo / SearchDrafts::approve throws | NOBODY: Throwable catch, 500 | TICKET | System fault, staff-facing |
| search-misses.php | SearchDrafts::refresh (nightly-linked) fails | NOBODY: Throwable catch, 500 to admin | TICKET | Learning job stalls; needs owner |
| search-misses.php | CategoryAlso::set RuntimeException (migration missing) | NOBODY: Response 503 | TICKET | Same as migration missing |
| search-misses.php | Situations::adminSave / adminAddPhrase throws (not InvalidArgument) | NOBODY: Throwable catch, 500 | TICKET | System fault, staff-facing |
| search-misses.php | Search outcomes table read fails on counts | NOBODY: catch in $ready block, error_log, shown on page | TICKET | Stays down; page shows error |
| search-misses.php | Outcomes tables missing (`search_outcomes`) | NOBODY: $ready=false, banner shown | TICKET | Migration not run |
| search-misses.php | Links::resolve fails for area label | NOBODY: swallowed (catch Throwable {}) | NOBODY | Cosmetic fallback to raw key |
| search-misses.php | micro_clusters query fails for area list | NOBODY: swallowed | NOBODY | Dropdown just empty; low impact, but log it (TICKET if persistent) |
| search-misses.php | SearchDrafts::count / draft list read fails at page load | NOBODY: uncaught or swallowed depending on call | TICKET | Stays down |
| search-misses.php | Thresholds/ fetch of zip_coordinates in centerOf fails | NOBODY: uncaught inside try, reaches Throwable 500 | TICKET | System fault, preview broken |
| search-misses.php | Client fetch (browse, analyze) network down | NOBODY: JS catch shows 'Couldn't read it' | NOBODY | Visitor/staff retry; transient |
| search-misses.php | Session/CSRF in JS post (expired) | NOBODY: toast with error message | NOBODY | Expected user error |
| search-oversight.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Admin page down; same DB as live site |
| search-oversight.php | tv_crawler_require_admin refusal | NOBODY: guard exits | NOBODY | Expected auth refusal |
| search-oversight.php | ResourceGuides::check fails for one/all (page read, HTTP) | NOBODY: returns ok/bad, flash 'not found on their source' | TICKET | Stays down; numbers hidden until fixed; live harm if wrong phone shown (consider ALARM for phone numbers) |
| search-oversight.php | ResourceGuides::check throws (exception, not return) | NOBODY: uncaught in POST, 500 | ALARM (trip) | Can break resource numbers live; stops re-check flow |
| search-oversight.php | set_time_limit exceeded during re-check batch | NOBODY: request dies, partial results | TICKET | Stays down on repeat |
| search-oversight.php | Situations::incomplete throws (report) | NOBODY: uncaught | TICKET | Report stays down |
| search-oversight.php | Unknown area slug / no place | NOBODY: report shows 'Nothing incomplete' | NOBODY | Expected user input |
| search-oversight.php | UniversalSearch::scopePlace throws | NOBODY: uncaught | TICKET | System fault |
| search-oversight.php | q1() query failure (any of 7 queries) | NOBODY: caught, returns [] silently | TICKET | Silent empty report hides faults |
| search-oversight.php | Migration missing (ResourceGuides, search_learned) | NOBODY: notice text on page | TICKET | System fault that stays down |
| search-oversight.php | Area name resolve fails (Links::resolve) | NOBODY: returns raw key | NOBODY | Cosmetic |
| search-oversight.php | Flash message write | NOBODY: none | NOBODY | Cosmetic |
| search.php | tv_admin_require refusal | NOBODY: guard | NOBODY | Expected auth refusal |
| search.php | tv_admin_counts throws | NOBODY: swallowed (catch Throwable {}) | TICKET | Badges silently zero; stays down |
| search.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Admin hub down |
| settings.php | Database::connection() throws | NOBODY: uncaught | ALARM (trip) | Admin down; live DB shared |
| settings.php | tv_admin_require refusal | NOBODY | NOBODY | Expected auth refusal |
| settings.php | AiClient require / capability read fails | NOBODY: whole AI block swallowed (catch Throwable {}) | TICKET | Settings rows silently missing |
| settings.php | AWS checkBucket fails / S3 unreachable | NOBODY: returns [false, msg] shown as text | ALARM (warning→trip if storage down) | S3 holds member and order files; live harm |
| settings.php | S3::corsOk throws | NOBODY: swallowed to null | TICKET | Uploads may fail; stays down |
| settings.php | AI monthBy / monthUsd / AI jobs query fails | NOBODY: swallowed | TICKET | Spend cap blind |
| settings.php | AI cap reached (AiClient) | NOBODY: shown as red pill only | ALARM (trip) | Stops AI requests; stops a flow |
| settings.php | Web-search / Places state read fails | NOBODY: swallowed | TICKET | Stays down |
| settings.php | Migration missing (each dbRows check) | NOBODY: red 'Run it' pill | TICKET | System fault that stays down; the same site pages/orders may break (the orders migration = ALARM) |
| settings.php | EnvSettings write (Change here) fails | NOBODY: returned to JS | NOBODY | Expected or caller-visible; log |
| settings.php | Move-files POST fails midway (api) | NOBODY: JS shows message, partial move kept | TICKET | Files stuck on server; stays down |
| settings.php | Staff check: Access::can refusal | NOBODY: button disabled | NOBODY | Expected |
| settings.php | getenv / sessions dir not writable | NOBODY: text note only | ALARM (warning) | Sessions may end early for members |
| setup.php | StaffLogin::ready false (migration missing) | NOBODY: link treated as invalid | TICKET | System fault |
| setup.php | Invalid/expired/used setup token | NOBODY: 'link doesn't work' | NOBODY | Expected user error |
| setup.php | Wrong setup code / weak password / mismatch (RuntimeException) | NOBODY: err shown | NOBODY | Expected user error |
| setup.php | sendSetupCode fails (SMTP down) | NOBODY: err shown on first visit; resend fails silently to user | TICKET | Stays down; staff can't set up; email outage may need ALARM if sign-in blocked |
| setup.php | Non-RuntimeException thrown in completeSetup/setEmail | NOBODY: uncaught 500 | TICKET | System fault |
| setup.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Login path down |
| short-codes.php | Database::connection / ShortCodes::ready throws | NOBODY: uncaught | ALARM (trip) | Short links (live, printed codes) may be down |
| short-codes.php | staffOff/staffOn throws (non-Throwable-safe) | NOBODY: flash shows message | NOBODY | Expected; message shown |
| short-codes.php | Migration missing (short_codes) | NOBODY: notice text | TICKET | Stays down; live short links fail (consider ALARM) |
| short-codes.php | Listing query fails | NOBODY: uncaught | TICKET | Stays down |
| short-codes.php | Staff session CSRF mismatch on POST | NOBODY: silently ignored, redirect | NOBODY | Expected user error (no feedback; low) |
| sitemap.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Admin down |
| sitemap.php | tv_admin_require refusal | NOBODY | NOBODY | Expected |
| sitemap.php | Unreadable file in scan (file_get_contents false) | NOBODY: @ suppressed, empty string | NOBODY | Cosmetic map |
| sitemap.php | Scan of deep dir throws (RecursiveIterator) | NOBODY: uncaught | TICKET | Page stays down |
| sitemap.php | Modules::module / Modules::archive missing key | NOBODY: uncaught | TICKET | Stays down; config fault |
| sitemap.php | Bridge target page missing | NOBODY: shown as 'page missing' pill | TICKET | Stays down; admin menu broken |
| sitemap.php | Tool/function missing | NOBODY: pill 'tool missing' | TICKET | Same |
| sources.php | tv_crawler_require_admin refusal | NOBODY | NOBODY | Expected |
| sources.php | Sources.php file missing | NOBODY: shows 'missing on server' text | TICKET | Deploy fault that stays down |
| sources.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Admin down; crawler sources feed the live directory |
| sources.php | CSRF mismatch on POST | NOBODY: InvalidArgumentException flash | NOBODY | Expected user error |
| sources.php | Sources::add with bad URL | NOBODY: InvalidArgumentException flash | NOBODY | Expected user error |
| sources.php | Sources::setRules / offRuleAdd bad input | NOBODY: InvalidArgumentException flash | NOBODY | Expected user error |
| sources.php | Sources::harvest throws (non-Invalid) | NOBODY: uncaught, 500 | TICKET | Harvest stalls; stays down |
| sources.php | Sources::offPause / offRegion DB failure | NOBODY: uncaught | ALARM (warning) | Pausing wrong sources affects crawler/listings; stops a flow |
| sources.php | Sources::rulesReady false (migration missing) | NOBODY: flash message | TICKET | System fault that stays down |
| sources.php | Sources::tableExists false (migration) | NOBODY: notice text | TICKET | Stays down |
| sources.php | OutsideServices::serviceOfHost throws | NOBODY: uncaught | TICKET | Stays down |
| sources.php | Sources::rules / lastFacts throws | NOBODY: uncaught | TICKET | Stays down |
| staff-levels.php | StaffLogin::ready false | NOBODY: shows 'no staff logins yet' | TICKET | Hides a migration fault |
| staff-levels.php | Database::connection throws | NOBODY: uncaught | ALARM (trip) | Admin down; staff access rules live |
| staff-levels.php | tv_admin_require refusal | NOBODY | NOBODY | Expected |
| staff-levels.php | Non-owner POST / bad CSRF | NOBODY: ignored (form hidden), or RuntimeException err | NOBODY | Expected user error |
| staff-levels.php | StaffLogin::setLevel throws (invalid level, DB) | NOBODY: caught Throwable, err shown | NOBODY for invalid level; TICKET for DB failure | Split: user input vs system |
| staff-levels.php | Workspaces::levelOf / opens throws on bad staff row | NOBODY: uncaught | TICKET | Stays down; access rules wrong (consider ALARM if it blocks login) |
| staff-levels.php | Access denied for a staff member who should open a workspace | NOBODY: silently omitted from list | NOBODY | Intended refusal; visible only on the list |
| staff-profile.php | DB error loading staff (StaffLogin::get) | NOBODY: uncaught, page 500 | TICKET | system fault, stays down |
| staff-profile.php | Staff id not found / no staff login | NOBODY: inline "No staff login here" | NOBODY | expected user error |
| staff-profile.php | CSRF expired on save | NOBODY: throw caught, $err shown | NOBODY | expected user error |
| staff-profile.php | Profile UPDATE fails (DB) | NOBODY: caught in try, $err shown | TICKET | system fault, not a user error |
| staff-profile.php | StaffLogin::log fails after save | NOBODY: inside try, shows $err after save succeeded | TICKET | audit write lost, fault stays down |
| staff-profile.php | Member/avatar lookup fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | silent swallow hides a fault |
| staff-profile.php | Open-cases query fails (pulse_marks) | NOBODY: `catch (Throwable) { $theirs = [] }` | TICKET | silent swallow hides a fault |
| staff-profile.php | Pulse::items fails | NOBODY: no catch, uncaught | TICKET | system fault, stays down |
| staff-profile.php | Migration not run (`$has` false) | NOBODY: inline notice | TICKET | system fault stays down |
| staff-profile.php | Invalid availability value | NOBODY: silently defaults to 'in' | NOBODY | expected user error |
| staff-profile.php | Viewer not allowed to edit | NOBODY: edit form hidden | NOBODY | expected auth refusal |
| staff.php | Migration not run (`StaffLogin::ready` false) | NOBODY: inline echo | TICKET | system fault stays down |
| staff.php | CSRF expired | NOBODY: RuntimeException → tv_crawler_flash | NOBODY | expected user error |
| staff.php | Non-owner attempts owner action | NOBODY: RuntimeException flash ("Only an owner…") | NOBODY | expected auth refusal |
| staff.php | Bad name/email/role input | NOBODY: RuntimeException flash | NOBODY | expected user error |
| staff.php | CPanelMail::create fails (outside service down) | NOBODY: RuntimeException flash, mailbox not made | TICKET | outside service down, stays down |
| staff.php | Setup email not delivered (`mailed` empty) | NOBODY: shown once on screen | PULSE | a person must hand over the link |
| staff.php | CPanelMail::suspend fails on end | NOBODY: caught, note on screen | TICKET | outside service failure, stays down |
| staff.php | EnvSettings::set fails (Orders email) | NOBODY: caught, message in $set | TICKET | system config fault, stays down |
| staff.php | Member-link confirmation email fails | NOBODY: RuntimeException flash | TICKET | outside mail down, stays down |
| staff.php | Non-Runtime DB exception in POST handler | NOBODY: not caught (only RuntimeException); Database.php shutdown not verified | TICKET | system fault, stays down |
| staff.php | Tidy: DB exception (PDOException, not RuntimeException) | NOBODY: uncaught | TICKET | system fault, stays down |
| staff.php | app_nudge_off INSERT fails | NOBODY: uncaught PDOException | TICKET | system fault, stays down |
| staff.php | Recent-activity history query fails | NOBODY: uncaught | TICKET | system fault, stays down |
| staff.php | QR generation throws | NOBODY: uncaught | TICKET | system fault, stays down |
| staff.php | Authenticator code wrong | NOBODY: RuntimeException flash | NOBODY | expected user error |
| stories.php | Migration not run (`Stories::ready` false) | NOBODY: inline text | TICKET | system fault stays down |
| stories.php | CSRF expired | NOBODY: InvalidArgumentException flash | NOBODY | expected user error |
| stories.php | Save validation (checklist, source missing) | NOBODY: InvalidArgumentException flash, input kept | NOBODY | expected user error |
| stories.php | Stories::save DB error | NOBODY: only InvalidArgumentException caught; PDOException uncaught | TICKET | system fault stays down |
| stories.php | Stories::get DB error | NOBODY: uncaught | TICKET | system fault stays down |
| stories.php | Unknown place key | NOBODY: inline "Unknown place." | NOBODY | expected user error |
| stories.php | Stories::html fails on a stored body | NOBODY: uncaught in preview | TICKET | system fault stays down |
| stories.php | Community place search fetch fails (JS) | NOBODY: no error handler, list stays empty | TICKET | system fault stays down |
| stories.php | Not admin | NOBODY: tv_crawler_require_admin refusal | NOBODY | expected auth refusal |
| suggestion.php | Missing or unknown id | NOBODY: inline "That suggestion is gone." | NOBODY | expected user error |
| suggestion.php | Already handled | NOBODY: inline notice | NOBODY | expected user error |
| suggestion.php | Kind with no one-step action | NOBODY: inline notice | NOBODY | expected user error |
| suggestion.php | CSRF expired | NOBODY: InvalidArgumentException flash | NOBODY | expected user error |
| suggestion.php | diff/pair/apply/merge validation | NOBODY: InvalidArgumentException flash or inline | NOBODY | expected user error |
| suggestion.php | createPlace validation | NOBODY: InvalidArgumentException flash | NOBODY | expected user error |
| suggestion.php | createPlace held (sensitive name or Editor approval) | NOBODY: flash says "held" | PULSE | an Editor must decide |
| suggestion.php | Thank-you email to visitor fails | NOBODY: inside SuggestionActions::apply, not shown | TICKET | silent failure, stays down |
| suggestion.php | SuggestionActions::get / apply DB error | NOBODY: uncaught PDOException | TICKET | system fault stays down |
| suggestion.php | Journeys::staffCan DB error | NOBODY: uncaught | TICKET | system fault stays down |
| vendors.php | Migration not run (VendorOrders::ready false) | NOBODY: inline notice | TICKET | system fault stays down |
| vendors.php | CSRF expired | NOBODY: throw caught, $err shown | NOBODY | expected user error |
| vendors.php | Save/update/import/addJob DB error | NOBODY: caught Throwable, $err shown | TICKET | system fault stays down |
| vendors.php | Bad total, date or pasted text | NOBODY: caught Throwable, $err shown | NOBODY | expected user error |
| vendors.php | parse4over malformed paste | NOBODY: caught, $err shown | NOBODY | expected user error |
| vendors.php | Pasted project matches no client order | NOBODY: counted as "skipped" in message | NOBODY | expected user error |
| vendors.php | New job with no client order chosen | NOBODY: RuntimeException, $err shown | NOBODY | expected user error |
| vendors.php | listing() / vendors() DB error | NOBODY: uncaught | TICKET | system fault stays down |
| vendors.php | recentOrders query fails | NOBODY: `catch (Throwable) {}` swallowed | TICKET | silent swallow hides a fault |
| w.php | Unknown workspace key | NOBODY: redirect to /admin | NOBODY | expected user error |
| w.php | Role doesn't open this workspace | NOBODY: inline "Not part of your role" | NOBODY | expected auth refusal |
| w.php | StaffLogin::inSession or Workspaces::opens DB error | NOBODY: uncaught | TICKET | system fault stays down |
| w.php | Dashboard section (tv_admin_dashboard) throws | NOBODY: uncaught, whole page fails | TICKET | system fault stays down |
| w.php | Pulse board / Pulse::items / settings throws | NOBODY: uncaught | TICKET | system fault stays down |
| w.php | Area check (allowsArea) DB error | NOBODY: uncaught | TICKET | system fault stays down |
| w.php | Section not built yet ("Coming") | NOBODY: informational card | NOBODY | intended state, not a fault |
| admin/adminportal.php | none realistic (header redirect) | NOBODY | NOBODY | No failure path |
| admin/api.php | Staff check fails (403) | NOBODY, Response::error('Staff only.') | NOBODY | Expected user error |
| admin/api.php | Route not matched (404) | NOBODY, Response::error('Not an admin tool.') | NOBODY | Expected bad request |
| admin/api.php | Workflow publish/save fails (RuntimeException) | NOBODY, caught at bottom, Response::error($e->getMessage()) | NOBODY | Expected user error (bad input) |
| admin/api.php | Unhandled Throwable (DB down, bug) | NOBODY, error_log + Response::error('Something went wrong') | TICKET | System fault; should not be swallowed silently |
| admin/api.php | Preflight run/start fails (RuntimeException) | NOBODY, Response::error(422) | NOBODY | Expected user error |
| admin/api.php | Preflight background work() dies mid-run | NOBODY (no handler on work()); resumes via preflight_tick | TICKET | System fault that stays down |
| admin/api.php | Control board ControlLog/ControlAlarms error | NOBODY, caught as RuntimeException → 422 | ALARM | Live control state may be wrong; needs alarm |
| admin/api.php | Staging refresh/setup fails | NOBODY, RuntimeException → 422 | TICKET | System fault that stays down |
| admin/api.php | Releases publish/download fails | NOBODY, RuntimeException → 422 | NOBODY | Expected user error (refused step) |
| admin/api.php | Identity reveal refused (403) | NOBODY, Response::error | NOBODY | Expected auth refusal |
| admin/api.php | Team ceiling/tree change refused | NOBODY, Response::error 403 | NOBODY | Expected auth refusal |
| admin/api/cards.php | Not staff (403) | NOBODY | NOBODY | Expected auth refusal |
| admin/api/cards.php | Card scanner tables missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/cards.php | Image read failure (missing file, 404) | NOBODY, http_response_code 404 | NOBODY | Expected missing input |
| admin/api/cards.php | Save/retry DB exception | NOBODY, caught → Response::error(400) | TICKET | System fault; wrong status code hides it |
| admin/api/category-add.php | Not staff / bad name / no group | NOBODY | NOBODY | Expected user error |
| admin/api/category-add.php | Insert PDOException | NOBODY, uncaught → PHP fatal | TICKET | Uncaught system fault |
| admin/api/comms.php | Check/test mail fails | NOBODY, Response::error (check_failed 422) | PULSE | A person must fix mail settings |
| admin/api/comms.php | Unexpected Throwable | NOBODY, error_log + 500 | TICKET | System fault that stays down |
| admin/api/comms.php | Mailbox read fails | NOBODY (InvalidArgument/Throwable) | PULSE | Person must reconnect mailbox |
| admin/api/costs.php | Not ready / save fails | NOBODY, error_log + 500 on PDOException | TICKET | System fault that stays down |
| admin/api/costs.php | Invalid cost input | NOBODY, 422 | NOBODY | Expected user error |
| admin/api/data.php | Unknown table/row (404) | NOBODY | NOBODY | Expected bad input |
| admin/api/data.php | Edit log table missing | NOBODY, 500 'log_missing' | TICKET | Audit fails closed; system fault |
| admin/api/data.php | DB rejects update (PDOException) | NOBODY, 422 with DB text | NOBODY | Expected user error (bad value) |
| admin/api/data.php | Optimistic conflict (409) | NOBODY | NOBODY | Expected user conflict |
| admin/api/env-setting.php | Invalid value | NOBODY, 422 | NOBODY | Expected user error |
| admin/api/env-setting.php | .env write fails (RuntimeException) | NOBODY, 409 'not_written' + error_log | TICKET | System fault that stays down |
| admin/api/env-setting.php | Name.com still refuses (409) | NOBODY | PULSE | A person must act at Name.com |
| admin/api/find-listing.php | DB error on search | NOBODY, uncaught → fatal | TICKET | Uncaught system fault |
| admin/api/find.php | Table/list error in records loop | NOBODY, Throwable → continue | TICKET | Silent loss of search results |
| admin/api/find.php | SourceIndex error | NOBODY, error_log | TICKET | System fault that stays down |
| admin/api/listings-bulk.php | Invalid ids / merge refused | NOBODY, 422 | NOBODY | Expected user error |
| admin/api/listings-bulk.php | Unexpected Throwable | NOBODY, error_log + 500 | TICKET | System fault that stays down |
| admin/api/move-files.php | S3 not set up (409) | NOBODY | PULSE | A person must set AWS keys |
| admin/api/move-files.php | Move throws (500) | NOBODY, error_log + 500 | TICKET | Files stay on server; system fault |
| admin/api/nexus.php | Nexus migration missing (409) | NOBODY | TICKET | System fault that stays down |
| admin/api/nexus.php | Invalid action | NOBODY, 422 | NOBODY | Expected bad input |
| admin/api/people.php | Member not found / why missing | NOBODY, 404/400 | NOBODY | Expected user error |
| admin/api/people.php | Standing migration missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/people.php | Standing::decide or open fails | NOBODY, RuntimeException → 400 | NOBODY | Expected refusal; a person's step |
| admin/api/pulse.php | Pulse not ready (409) | NOBODY | TICKET | System fault that stays down |
| admin/api/pulse.php | Vendor/mail action refused (422) | NOBODY | NOBODY | Expected user error |
| admin/api/pulse.php | Task notify fails (not sent) | NOBODY, RuntimeException → 422 | PULSE | The person must tell teammate themselves |
| admin/api/pulse.php | Mailbox forward/case throws | NOBODY | PULSE | Person's step on mail |
| admin/api/rebuild.php | Nexus migration missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/rebuild.php | Site read fails (Throwable) | NOBODY, error_log + 500 | PULSE | Person re-enters or fixes site URL |
| admin/api/rebuild.php | Plan expired / undo missing | NOBODY, 422 | NOBODY | Expected user error |
| admin/api/sales.php | Sales migration missing (503) | NOBODY | TICKET | System fault that stays down |
| admin/api/sales.php | Invalid lead/log input (400) | NOBODY | NOBODY | Expected user error |
| admin/api/sales.php | Uncaught DB error in list | NOBODY, fatal | TICKET | Uncaught system fault |
| admin/api/vault-ext.php | Bad origin / token (401/403) | NOBODY | NOBODY | Expected auth refusal |
| admin/api/vault-ext.php | Unexpected Throwable | NOBODY, error_log + 500 | ALARM | Vault is sensitive; live harm if reveal fails |
| admin/api/vault.php | Lock link invalid | NOBODY, shows message | NOBODY | Expected user error |
| admin/api/vault.php | Code email send fails (Mailer throws) | NOBODY, Throwable → 500 | TICKET | System fault that stays down |
| admin/api/vault.php | Unexpected Throwable | NOBODY, error_log + 500 | ALARM | Vault access broken; money/data harm |
| admin/api/vendors.php | Vendor link email fails | NOBODY, RuntimeException → 422 | PULSE | Person must resend the link |
| admin/api/vendors.php | Save PDOException | NOBODY, 500 | TICKET | System fault that stays down |
| admin/auto-imports.php | Missing required file | NOBODY, page text only | TICKET | Missing deploy file stays down |
| admin/auto-imports.php | POST action throws | NOBODY, flash message | NOBODY | Expected user error shown on page |
| admin/chamber-builder.php | Live crawl "run" is fake (logs only) | NOBODY, returns success | TICKET | Misleading; system fault never reported |
| admin/chamber-builder.php | Source save not persisted | NOBODY, returns success message | TICKET | Silent data loss |
| admin/claims.php | Claims migration missing | NOBODY, page text | TICKET | System fault that stays down |
| admin/claims.php | Claim action fails (InvalidArgument) | NOBODY, flash | NOBODY | Expected user error |
| admin/claims.php | Unexpected Throwable on POST | NOBODY, error_log + flash | PULSE | A person must review the failed decision |
| admin/claims.php | Document stream fails | NOBODY | PULSE | Person must find the document another way |
| cluster-tools.php | Required lib files missing on server | NOBODY (renders "files missing" page, 500, no ControlAlarms call) | TICKET | system fault that stays down |
| cluster-tools.php | Missing DB column/table (population, place_profile, subgroups, crawl queue) | NOBODY (RuntimeException shown in notice) | TICKET | system fault; needs migration run |
| cluster-tools.php | Uncaught Throwable in page body | NOBODY (set_exception_handler echoes error only) | TICKET | system fault; Pulse/ALARM not reached |
| cluster-tools.php | Census fetch/parse fails (ZipPopulation::fetch) | NOBODY (caught Throwable, notice shown) | ALARM (warning) | outside service down, data load stalls |
| cluster-tools.php | PlaceProfile::import fails | NOBODY (caught, notice) | TICKET | system fault that stays down |
| cluster-tools.php | Recluster apply fails mid-merge | NOBODY (caught, notice shown; partial data possible) | ALARM (trip) | live data moved; stops a flow |
| cluster-tools.php | Bad CSRF / expired session on POST | NOBODY (flash/notice) | NOBODY | expected user error |
| cluster-tools.php | Bad cluster edit input (InvalidArgumentException) | NOBODY (flash) | NOBODY | expected user error |
| cluster-tools.php | Geo-hub query or Subgroups/ClusterAdmin query fails (unguarded PDO) | NOBODY (exception handler) | TICKET | system fault |
| cluster-tools.php | Admin not signed in / not admin | NOBODY (401/403 page) | NOBODY | expected |
| cluster-tools.php | Worker token/env check unreadable (file_get_contents) | NOBODY (shown as problem text) | TICKET | worker misconfigured, stays down |
| content-template.php | Not signed in / not admin | NOBODY (tv_crawler_require_admin) | NOBODY | expected |
| content-template.php | Template not found / ContentTemplates::ready false | NOBODY (page message) | TICKET | system fault if migration missing |
| content-template.php | Save/preview/try validation error (InvalidArgumentException) | NOBODY (flash) | NOBODY | expected user error |
| content-template.php | Try it: Claude/AI call fails, cost spent | NOBODY (caught Throwable, error_log, flash) | ALARM (warning) | outside service down |
| content-template.php | DB error during save/restore (PDOException) | NOBODY (error_log, generic flash) | TICKET | system fault that stays down |
| content-template.php | Save of a live template writes bad spec | NOBODY | PULSE | a person must check the template |
| crawler-review.php | Not admin | NOBODY (tv_crawler_require_admin) | NOBODY | expected |
| crawler-review.php | Bulk approve fails (AutoImport::quickApprove throws) | NOBODY (flash via InvalidArgumentException only; other Throwable uncaught) | TICKET | system fault |
| crawler-review.php | AutoImport::advance throws on each load | NOBODY (error_log "review pass") | TICKET | pipeline stuck, stays down |
| crawler-review.php | Listing payload JSON invalid (skipped silently) | NOBODY (continue) | TICKET | pipeline data bad, stays down |
| crawler-review.php | Visitor suggestion geocode point not in US | NOBODY (InvalidArgumentException flash) | NOBODY | expected user error |
| crawler-review.php | Tags::decide / SearchIndex update fails | NOBODY (swallowed for SearchIndex; Throwable uncaught for Tags) | TICKET | system fault |
| crawler-review.php | Suggestions::waiting / Sources query fails | NOBODY (uncaught, page 500) | TICKET | system fault |
| crawler-review.php | Review link to missing sg row | NOBODY (InvalidArgumentException flash) | NOBODY | expected |
| crawler.php | Worker not checking in (last heard stale) | NOBODY (shown as "Quiet" card only) | ALARM (trip) | crawler down; stops its flow |
| crawler.php | Retry-failed POST, requeueFailed throws | NOBODY (swallowed, count 0) | TICKET | system fault |
| crawler.php | Stats/bulk-load queries fail | NOBODY (one() returns null, swallowed) | TICKET | system fault that stays down |
| crawler.php | Bulk NPI/IRS/Rec load stuck (running, no finish) | NOBODY (text only) | TICKET | stays down, system fault |
| crawler.php | Not admin | NOBODY | NOBODY | expected |
| data-crawler.php | Not admin | NOBODY (tv_admin_require) | NOBODY | expected |
| data-crawler.php | tv_admin_counts throws | NOBODY (swallowed) | TICKET | system fault |
| data.php | Not signed in / not admin | NOBODY (401/403 page) | NOBODY | expected |
| data.php | Table list / rows / update API fails | NOBODY (JS shows error text) | TICKET | system fault if persistent |
| data.php | Admin update conflicts or bad value | NOBODY (message in editor) | NOBODY | expected user error |
| ecommerce.php | Orders/QuickBooks checkout data query fails | NOBODY (uncaught, page error) | TICKET | system fault |
| ecommerce.php | Grant GO Code fails (QrIssue::grant throws) | NOBODY (flash error) | NOBODY | caller sees error; no harm to visitor |
| ecommerce.php | QuickBooks check fails (Orders::checkQuickBooks) | NOBODY (flash error) | ALARM (warning) | outside service down, refunds unrecorded |
| ecommerce.php | Subscription trial/end/stop fails (Billing) | NOBODY (flash error) | ALARM (trip) | money; stops billing flow |
| ecommerce.php | Billing tick never ran (billing_tick.json missing) | NOBODY (text "hasn't run yet") | ALARM (trip) | renewals and card retries stop; money |
| ecommerce.php | Orders inbox dismiss fails | NOBODY (flash) | NOBODY | minor, user retries |
| ecommerce.php | Not admin / tests hidden | NOBODY | NOBODY | expected |
| experiences.php | Experiences migration not run | NOBODY (page message) | TICKET | system fault |
| experiences.php | Not staff / not signed in | NOBODY (403/401) | NOBODY | expected |
| experiences.php | Review action invalid (InvalidArgumentException) | NOBODY (flash) | NOBODY | expected user error |
| experiences.php | Suggest run fails (Experiences::suggest throws) | NOBODY (uncaught, not InvalidArgumentException) | TICKET | system fault |
| experiences.php | Queue query fails | NOBODY (uncaught) | TICKET | system fault |
| geocode.php | Not admin | NOBODY (tv_crawler_require_admin) | NOBODY | expected |
| geocode.php | Batch CSRF failure | NOBODY (JSON 403) | NOBODY | expected |
| geocode.php | Census geocoder down (RuntimeException) | NOBODY (JSON error to browser) | ALARM (warning) | outside service down, map points stall |
| geocode.php | Batch crashes with Throwable | NOBODY (error_log, generic JSON) | TICKET | system fault |
| guide-edit.php | Not admin | NOBODY | NOBODY | expected |
| guide-edit.php | Guide save/link/pick validation error | NOBODY (flash) | NOBODY | expected user error |
| guide-edit.php | Claude draft call fails or cap reached | NOBODY (flash "not written now"; queued for guide job) | ALARM (warning) | outside service down; guide stays draft |
| guide-edit.php | Fact check AI failure | NOBODY (flash/exception) | ALARM (warning) | outside service down |
| guide-edit.php | Guides migration not run | NOBODY (page message) | TICKET | system fault |
| guide-edit.php | Guide page rendering uncaught DB error | NOBODY | TICKET | system fault |
| helper.php | Not admin / session expired | NOBODY (403 JSON or note) | NOBODY | expected |
| helper.php | Act invalid input (InvalidArgumentException) | NOBODY (note) | NOBODY | expected user error |
| helper.php | Act fails with DB error (Throwable) | NOBODY (error_log, note text) | TICKET | system fault |
| helper.php | Approve-group batch throws | NOBODY (JSON 500 to JS; stops with message) | TICKET | system fault |
| helper.php | Undo fails | NOBODY (note) | NOBODY | user can retry |
| helper.php | Queue query fails (Helper::queues/next) | NOBODY (uncaught) | TICKET | system fault |
| helper.php | Listing approval hits duplicate/data conflict | NOBODY (note) | PULSE | a person must decide |
| ai-assist.php | not signed in | NOBODY (Response::error 401) | NOBODY | expected user error |
| ai-assist.php | AI Assist consent off | NOBODY (Response::error 403) | NOBODY | expected user choice |
| ai-assist.php | bad input (InvalidArgumentException) | NOBODY (catch → 400) | NOBODY | expected user error |
| ai-assist.php | AiAssist/DB failure (Throwable) | NOBODY (error_log + 500) | TICKET | system fault; member is shown a retry message |
| ai-assist.php | AI spend/credits run out | NOBODY (AiCredits state; no alarm) | NOBODY | expected limit, shown to member |
| art-file.php | not signed in / not owner / not found | NOBODY (exit 401/404) | NOBODY | expected user error |
| art-file.php | file unreadable or too big (Store::local '') | NOBODY (exit 404) | TICKET | missing stored file is a system fault that stays down |
| art-file.php | not a photo (415) | NOBODY | NOBODY | expected bad input |
| art-file.php | DB or Store failure (uncaught) | NOBODY (uncaught, PHP error) | TICKET | uncaught fault; no handler here |
| blocks.php | bad zone / not allowed | NOBODY (Response::error 422/403) | NOBODY | expected user error |
| blocks.php | CSRF stale | NOBODY (403) | NOBODY | expected user error |
| blocks.php | RuntimeException from save/publish | NOBODY (catch → 422) | NOBODY | expected validation |
| blocks.php | PDO/DB failure during save or publish | NOBODY (uncaught; no try for non-Runtime) | TICKET | system fault; leaves editors unable to save |
| blocks.php | SitePages::save throws non-InvalidArgument | NOBODY (uncaught) | TICKET | system fault |
| booking-act.php | not signed in / bad CSRF | NOBODY | NOBODY | expected user error |
| booking-act.php | InvalidArgumentException (not theirs, paid) | NOBODY (422) | NOBODY | expected user error |
| booking-act.php | DB or Bookings failure (uncaught) | NOBODY (uncaught) | TICKET | system fault |
| categories.php | DB failure | NOBODY (error_log, 500 JSON) | TICKET | public dropdown broken and stays down |
| choices.php | DB unavailable (caught, $pdo null) | NOBODY (Throwable swallowed) | TICKET | consent choices degrade silently; system fault |
| choices.php | Consent::set fails | NOBODY (uncaught) | TICKET | system fault; choice not kept |
| choices.php | unknown tool / bad CSRF | NOBODY (422 / 403) | NOBODY | expected user error |
| client-order.php | token invalid / staff view | NOBODY (404 / 403) | NOBODY | expected user error |
| client-order.php | PDOException during pay | NOBODY (error_log, 500 to client) | ALARM | live money at risk; trip if it stops payments |
| client-order.php | RuntimeException (refused pay, amount differs) | NOBODY (400) | NOBODY | expected user error |
| comment-act.php | not signed in / age check / bad CSRF | NOBODY | NOBODY | expected user error |
| comment-act.php | Engage not ready | NOBODY (503) | TICKET | feature down and stays down |
| comment-act.php | DB failure in act (uncaught) | NOBODY (uncaught) | PULSE | a person's step: reply or report not sent; decide by owner |
| content-tags.php | not signed in / RuntimeException refused | NOBODY (401 / 400) | NOBODY | expected user error |
| content-tags.php | DB failure in remove | NOBODY (uncaught) | TICKET | system fault |
| count.php | any DB or write failure | NOBODY (error_log, 204 always) | TICKET | analytics silently losing counts; system fault that stays down |
| count.php | bad metric / bot | NOBODY (ignored) | NOBODY | expected |
| csp-report.php | DB failure | NOBODY (error_log, 204) | TICKET | security-report loss, stays down |
| csp-report.php | malformed report | NOBODY (skipped) | NOBODY | expected bad input |
| domains.php | DB not ready (503) | NOBODY (Response::error 503) | TICKET | domains down and stays down |
| domains.php | Name.com / wallet call fails (RuntimeException, uncaught Throwable in accounts()) | NOBODY (422 to caller; accounts() logs) | ALARM | money and domain renewals at risk; trip if renewals stop |
| domains.php | renew_now charge but Name.com not renewed | NOBODY (message to member, "our team is on it") | PULSE | a team step: renewal needs a person |
| domains.php | InvalidArgumentException | NOBODY | NOBODY | expected user error |
| engage.php | like guard RuntimeException (428/429) | NOBODY (checks answered) | NOBODY | expected limit |
| engage.php | Engage not ready (503) | NOBODY | TICKET | feature down and stays down |
| engage.php | Captcha/LikeGuard misconfigured (uncaught) | NOBODY | TICKET | system fault |
| engage.php | comment/report DB failure (uncaught) | NOBODY | TICKET | system fault |
| engage.php | Reports::file failure | NOBODY (uncaught) | PULSE | a report from a person not filed; needs a person to resend |
| engage.php | guide live trip counts query fails | NOBODY (uncaught) | TICKET | system fault |
| go-codes.php | QrIssue not ready (503) | NOBODY | TICKET | stays down |
| go-codes.php | PDOException during checkout/pay | NOBODY (error_log, 500 to caller) | ALARM | money; trip if payments stop |
| go-codes.php | refresh / QuickBooks call fails | NOBODY (uncaught → PDO branch only) | ALARM | payment confirmation down; trip if orders stop |
| go-codes.php | RuntimeException / InvalidArgument | NOBODY (400) | NOBODY | expected user error |
| group-act.php | Community not ready (503) | NOBODY | TICKET | stays down |
| group-act.php | GroupNotices DB failure (uncaught) | NOBODY | PULSE | a moderator's decision (report, join) not recorded |
| guest-inquiry.php | GuestInquiries not ready (503) | NOBODY | TICKET | stays down |
| guest-inquiry.php | create/reply DB failure (uncaught) | NOBODY | PULSE | a guest's question lost; a person must answer it |
| guest-inquiry.php | InvalidArgument | NOBODY (422) | NOBODY | expected user error |
| guide-build.php | OnDemand not ready (503) | NOBODY | TICKET | stays down |
| guide-build.php | PDOException / Throwable in step | NOBODY (error_log, 500) | TICKET | guide builds failing and stay down |
| guide-build.php | watch/notify failure | NOBODY (500) | PULSE | a visitor's "tell me when ready" lost |
| guide-live.php | any part fails (weather, roads, strip) | NOBODY (error_log; that part empty) | NOBODY | page already degrades; could be TICKET if weather stays down |
| guide-live.php | top-level Throwable | NOBODY (error_log, empty payload) | TICKET | weather/roads down and stays down |
| guide-paths.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | audit off; system config |
| guide-paths.php | bad token (401) | NOBODY | NOBODY | expected auth refusal |
| guide-paths.php | Throwable in build | NOBODY (error_log, 500) | TICKET | audit broken, stays down |
| health.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | monitoring off and stays down |
| health.php | bad token (401) | NOBODY | NOBODY | expected refusal |
| health.php | each part fails (Scheduler, ledger, consistency) | NOBODY (captured into payload, jobs_error etc.) | TICKET | the health read itself is the monitor; a failing part stays down |
| held-hashes.php | not staging (404) | NOBODY | NOBODY | expected |
| held-hashes.php | HEALTH_TOKEN missing or bad token | NOBODY | TICKET (missing) / NOBODY (bad) | config off is a fault; refusal expected |
| held-hashes.php | HeldNames read failure | NOBODY (error_log, 500) | TICKET | stays down |
| hero-media.php | not ready (503) | NOBODY | TICKET | stays down |
| hero-media.php | DB failure (uncaught) | NOBODY | TICKET | system fault |
| hero-media.php | InvalidArgument | NOBODY (422) | NOBODY | expected |
| ingest.php | CRAWLER_API_TOKEN unset (503) | NOBODY (error_log, 503) | TICKET | crawler intake stopped and stays down |
| ingest.php | bad bearer token (401) | NOBODY | NOBODY | expected refusal |
| ingest.php | DEFAULT_GEO_HUB_SLUG missing (503) | NOBODY (error_log) | TICKET | stays down: every record refused |
| ingest.php | per-record Throwable | NOBODY (error_log, 207 per record) | TICKET | a batch of finds lost, stays down if repeated |
| ingest.php | AutoImport pause path failure | NOBODY (uncaught) | TICKET | finds lost while paused |
| journeys.php | Journeys not ready (503) | NOBODY | TICKET | stays down |
| journeys.php | DB failure in feed/places/people (uncaught) | NOBODY | TICKET | system fault |
| journeys.php | InvalidArgument | NOBODY (422) | NOBODY | expected |
| listing-confidence.php | DB failure | NOBODY (uncaught) | TICKET | rings missing and stay down |
| listing-confidence.php | not ready | NOBODY (empty list) | NOBODY | page shows no ring: expected |
| listing-confirm.php | not ready (503) | NOBODY | TICKET | stays down |
| listing-confirm.php | DB failure | NOBODY (uncaught) | TICKET | system fault |
| listing-confirm.php | InvalidArgument | NOBODY (422) | NOBODY | expected |
| locate.php | Geocoder failure | NOBODY (error_log, {ok:false}) | TICKET | pins never placed and stay down |
| locate.php | rate limit (20/hour) | NOBODY (ok:false) | NOBODY | expected limit |
| market-pay.php | Market not ready (503) | NOBODY | TICKET | stays down |
| market-pay.php | gateway charge/mock failure (RuntimeException → 502) | NOBODY (error to caller) | ALARM | live card payments; trip if gateway stops |
| market-pay.php | PDOException during square_pay | NOBODY (uncaught) | ALARM | money; orders may be unmarked |
| market-pay.php | cancel / returned / checkin failures | NOBODY (422) | NOBODY | expected user error |
| market-webhook.php | bad signature (400) | NOBODY (error_log SECURITY) | TICKET | possible attack; security owner must look |
| market-webhook.php | confirmAndMark / DB failure (500, event forgotten) | NOBODY (error_log, retry by gateway) | ALARM | paid orders not marked; trip if repeated |
| market-webhook.php | market not ready (503) | NOBODY | ALARM | gateway events dropped while payments run |
| market.php | Market not ready (503) | NOBODY | TICKET | stays down |
| market.php | DB failure (uncaught) | NOBODY | TICKET | system fault |
| market.php | InvalidArgument | NOBODY (422) | NOBODY | expected |
| message-paths.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | check off, stays down |
| message-paths.php | bad token (401) | NOBODY | NOBODY | expected refusal |
| message-paths.php | DB failure (caught, messages empty) | NOBODY (error_log) | TICKET | promise check silently reads nothing |
| ms-mail.php | MsGraphMail not ready (redirect) | NOBODY (message to user) | TICKET | Microsoft mail sign-in stays down |
| ms-mail.php | token exchange failure (Throwable) | NOBODY (error_log, message to user) | PULSE | staff must reconnect a mailbox |
| ms-mail.php | state mismatch | NOBODY | NOBODY | expected (stale link) |
| nearby_hubs.php | DB failure (caught) | NOBODY (error_log, 500 JSON) | TICKET | hub pills down and stay down |
| nearby_hubs.php | bad input | NOBODY (defaults) | NOBODY | expected |
| open-places.php | bad kind/point (422) | NOBODY | NOBODY | expected |
| open-places.php | OpenPlaces failure (caught, empty) | NOBODY (error_log) | TICKET | outside layer down, stays down |
| open-places.php | crawl kick failure | NOBODY (error_log) | TICKET | town never queued |
| order-proof.php | order not found / not allowed | NOBODY (404) | NOBODY | expected |
| order-proof.php | file missing on disk (404) | NOBODY (plain text) | TICKET | stored proof missing, stays down |
| order-proof.php | DB or Store failure (uncaught) | NOBODY | TICKET | system fault |
| out.php | any failure (caught) | NOBODY (error_log, 204) | TICKET | listing action counts lost, stays down |
| pin.php | listing gone (404) | NOBODY | NOBODY | expected |
| pin.php | movePin/address failure (uncaught non-InvalidArg) | NOBODY | PULSE | a staff or owner's pin change not saved |
| pin.php | InvalidArgument | NOBODY (422) | NOBODY | expected |
| place.php | DB failure (caught at top, 500) | NOBODY (error_log, 500 JSON) | TICKET | place lookup down and stays down |
| place.php | hub_for_county / town / cluster query failures (caught) | NOBODY (returns null) | TICKET | location pickers silently wrong |
| place.php | unknown ZIP / invalid input (404/400) | NOBODY | NOBODY | expected |
| places.php | not signed in (Auth::requireAuth) | NOBODY | NOBODY | expected |
| places.php | DB failure (caught, 500) | NOBODY (error_log) | TICKET | saved places down and stay down |
| places.php | limit / validation | NOBODY (422) | NOBODY | expected |
| plans.php | Billing not ready (503) | NOBODY | TICKET | plans down and stay down |
| plans.php | PDOException during start/change/card (500) | NOBODY (error_log; "if charged, we'll email") | ALARM | billing; trip if charges fail |
| plans.php | Billing::start charge succeeded but DB failed | NOBODY | ALARM | money with no plan; trip |
| plans.php | RuntimeException/InvalidArgument (400) | NOBODY | NOBODY | expected |
| qb-webhook.php | DB unavailable (503) | NOBODY (error_log; QuickBooks retries) | ALARM | payments not recorded; trip if repeated |
| qb-webhook.php | bad signature (401) | NOBODY (QuickBooksPay::logWebhook) | TICKET | possible attack; security owner must look |
| qb-webhook.php | checkPaid / fetch failure (caught, 500 to QB) | NOBODY (error_log; QB retries) | ALARM | paid orders not issued; trip if stays down |
| qb-webhook.php | refund record failure | NOBODY (error_log only) | PULSE | a refund needs a person to check it by hand |
| qr.php | not issued / not yours (404) | NOBODY | NOBODY | expected |
| qr.php | RuntimeException (400/402) | NOBODY | NOBODY | expected |
| qr.php | rate limit (429) | NOBODY | NOBODY | expected |
| qr.php | Qr draw failure (Throwable → 500) | NOBODY (error_log) | TICKET | QR drawing broken and stays down |
| queue-pull.php | git look fails (500) | NOBODY (error_log, 500) | TICKET | the Work queue stops reading git and stays down |
| queue-pull.php | claims check fails (caught) | NOBODY (error_log) | TICKET | a returned claim never kicks the PM |
| queue-pull.php | too soon (429) | NOBODY | NOBODY | expected |
| queue-read.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | queue read off and stays down |
| queue-read.php | bad token (401) | NOBODY | NOBODY | expected |
| queue-read.php | export failure (500) | NOBODY (error_log) | TICKET | stays down |
| release-bar.php | staging setup missing / bad signature (401) | NOBODY | NOBODY (bad sig) / TICKET (setup missing) | refusal expected; setup gap is a fault |
| release-bar.php | bar expired (401) | NOBODY | NOBODY | expected |
| release-bar.php | Releases RuntimeException (422) | NOBODY | NOBODY | expected |
| release-bar.php | Throwable in stg actions or upload (uncaught) | NOBODY | TICKET | release tooling broken |
| releases-pull.php | git look stops (500) | NOBODY (error_log; response carries it) | TICKET | builds stop arriving and stay down |
| releases-pull.php | BeforeAfter.advance / pace / ReleaseWatch throws (caught) | NOBODY (error_log) | TICKET | live release not moved or byte-checked |
| releases-pull.php | too soon (429) | NOBODY | NOBODY | expected |
| report.php | HEALTH_TOKEN missing (503) | NOBODY | TICKET | report off and stays down |
| report.php | bad token (401) | NOBODY | NOBODY | expected |
| report.php | Report::build failure (500) | NOBODY (error_log) | TICKET | stays down |
| search.php | any query failure (Throwable → 500) | NOBODY (error_log, JSON error) | TICKET | search down and stays down |
| search.php | SearchIndex refresh fails (uncaught) | NOBODY | TICKET | stale index stays down |
| search.php | count / lacking / opened beacons fail (caught) | NOBODY (swallowed) | NOBODY | analytics beacons; loss is tolerable |
| search.php | SearchDemand / TownCrawl kick failure (caught) | NOBODY (error_log) | TICKET | demand not recorded, stays down |
| search.php | pins query failure (uncaught in pins block, caught at top) | NOBODY (500) | TICKET | map pins down |
| search_listings.php | DB error in main try (any Throwable) | NOBODY: error_log + fail(500) (catch block) | ALARM (trip if search down) | site search down is live harm to visitors |
| search_listings.php | Bad input: q/category/city/zip too long | NOBODY: fail(400) | NOBODY | expected user error |
| search_listings.php | Zip/city lookup query fails | NOBODY: falls to outer catch, error_log | ALARM | search outage path |
| search_listings.php | Unknown category slug | NOBODY: categoryUnknown, matches nothing | NOBODY | expected user input |
| search_listings.php | Category group/leaf query fails inside try | NOBODY: catch (Throwable) {} | TICKET | silent degradation that stays down |
| search_listings.php | Hours read fails (open=now loop) | NOBODY: query throws to outer catch → 500 | ALARM | search outage |
| search_listings.php | Concepts::kinds / term lookup fails | NOBODY: error_log('search_listings meaning') / catch {} | TICKET | degraded meaning that stays down |
| search_listings.php | Name-check or source_facts query fails | NOBODY: catch (Throwable) {} | TICKET | system fault, stays down |
| search_listings.php | Map view query fails | NOBODY: outer catch → 500 | ALARM | search outage |
| search_listings.php | MAX_PINS truncation | NOBODY: truncated flag in response | NOBODY | expected limit |
| search_listings.php | Facets query fails | NOBODY: catch, error_log, facets=null | TICKET | facets missing until fixed |
| search_listings.php | Did-you-mean / spell offers fail | NOBODY: catch, offers=[] | NOBODY | optional helper, degrades quietly |
| search_listings.php | SourceIndex (read) fails | NOBODY: error_log, read=[] | TICKET | optional feature stays down |
| search_listings.php | Confidence table missing | NOBODY: confSql='' | NOBODY | expected pre-migration state |
| search_listings.php | Hours/meta/zip-coordinate reads for cards fail | NOBODY: outer catch → 500 | ALARM | search outage |
| send-crawler.php | Not founder / CSRF / method refused | NOBODY: Response::error 403/405 | NOBODY | expected auth refusal |
| send-crawler.php | Place lookup from zip/lat fails | NOBODY: error_log('send-crawler place') | TICKET | geo lookup broken, stays down |
| send-crawler.php | No town resolved (422) | NOBODY | NOBODY | expected user error |
| send-crawler.php | SourceIndex::sendCrawler throws | NOBODY: uncaught, falls to global handler | TICKET | crawler request fails, stays down |
| ses-events.php | Non-SNS or wrong method body | NOBODY: 400/405 | NOBODY | expected bad input |
| ses-events.php | Unknown topic / bad signature | NOBODY: 403 | ALARM | a reachable endpoint rejecting SNS may mean mail-feedback is broken; trip if repeats |
| ses-events.php | Cert or subscribe URL fetch fails (curl) | NOBODY: pem false → returns false → 403 | TICKET | bounce handling stays down |
| ses-events.php | Subscription confirm fails | NOBODY: curl result ignored, 'confirmed' echoed | TICKET | subscription may never confirm |
| ses-events.php | DB or SesMail::event throws | NOBODY: error_log, 500 (SNS retries) | TICKET | bounces lost until fixed; SNS retry gives time |
| ses-inbound.php | Unknown topic / bad signature | NOBODY: 403 | ALARM | inbound mail stops silently |
| ses-inbound.php | Subscription confirm fails | NOBODY: result ignored | TICKET | inbound never works |
| ses-inbound.php | SesInbound::received throws | NOBODY: error_log, 500 | PULSE | a message a person may need to read |
| short.php | Rate limit hit (429) | NOBODY | NOBODY | expected user error |
| short.php | Unknown page (400) | NOBODY | NOBODY | expected input error |
| short.php | DB or ShortCodes fault (uncaught) | NOBODY: uncaught, no handler here | TICKET | shares break, stays down |
| spell.php | Not signed in (401) | NOBODY | NOBODY | expected |
| spell.php | Database connect fails | NOBODY: caught, $pdo=null | TICKET | spelling degraded, stays down |
| spell.php | Spelling::check / ItemKinds::fit throws | NOBODY: uncaught, global handler | TICKET | helper fault, stays down |
| staging-updates.php | Not staging / bad token (401) | NOBODY | NOBODY | expected auth refusal |
| staging-updates.php | Migration fails (DbUpdates::autoRun) | NOBODY: returned in failed map, uncaught exceptions to handler | PULSE | a person must act on the failed migration |
| stg-bar.php | Bar expired / not signed (401) | NOBODY | NOBODY | expected |
| stg-bar.php | Live site unreachable / bad JSON (502) | NOBODY: Response::error 502 | TICKET | staging control stays down |
| stg-bar.php | Bot-check 409 loop | NOBODY: break, then 502 | TICKET | stays down |
| stg-csp.php | Not staging / bad pass (401) | NOBODY | NOBODY | expected |
| stg-csp.php | StagingGate::record fails | NOBODY: uncaught, global handler | NOBODY | reports are best-effort |
| stg-probe.php | Token mismatch (401) | NOBODY | NOBODY | expected |
| stg-probe.php | Unreadable .env (@file) | NOBODY: silently empty | TICKET | staging auth check misleads |
| stock.php | Not signed in (401) | NOBODY | NOBODY | expected |
| stock.php | Forbidden slot / record refused (403) | NOBODY | NOBODY | expected |
| stock.php | Bad record / action (422) | NOBODY | NOBODY | expected user error |
| stock.php | StockLibrary adopt fails (InvalidArgument/Runtime) | NOBODY: 422 to caller | NOBODY | expected refusal |
| stock.php | Library not ready | NOBODY: empty success with note | TICKET | migration missing, stays down |
| stock.php | Gallery/RecordFiles/find/discover throws | NOBODY: uncaught, global handler | TICKET | picker broken, stays down |
| suggest.php | Query too short | NOBODY: empty list | NOBODY | expected |
| suggest.php | Invalid length (400) | NOBODY | NOBODY | expected input |
| suggest.php | DB or query fault (500) | NOBODY: error_log, 500 | ALARM | search suggestions are the search box; outage |
| suggest.php | Regions query fails | NOBODY: error_log only | TICKET | places missing, stays down |
| suggest.php | Did-you-mean fails | NOBODY: caught | NOBODY | optional |
| suggestion.php | Bot honeypot filled | NOBODY: fake ok | NOBODY | intended |
| suggestion.php | Not ready (503) | NOBODY | TICKET | feature off by mistake would stay down |
| suggestion.php | Invalid input (422) | NOBODY | NOBODY | expected |
| suggestion.php | Create throws non-InvalidArgument | NOBODY: uncaught, global handler | TICKET | visitor feedback lost |
| tag-card.php | Bad ref / unknown (404) | NOBODY | NOBODY | expected |
| tag-card.php | DB or ContentTags fault (503) | NOBODY: error_log, 503 | TICKET | cards broken, stays down |
| tags.php | Place redirect resolve fails | NOBODY: caught, goes to / | NOBODY | degrades to home |
| tags.php | Tags not ready (503) | NOBODY | TICKET | stays down |
| tags.php | Tags::suggest throws | NOBODY: uncaught | TICKET | picker broken, stays down |
| trips.php | Trips not ready (503) | NOBODY | TICKET | stays down until migration |
| trips.php | Guest sign-in refused (401) | NOBODY | NOBODY | expected |
| trips.php | Refused action / bad input (400/422, RuntimeException) | NOBODY: 422 to caller | NOBODY | expected |
| trips.php | Journey not found (404) | NOBODY | NOBODY | expected |
| trips.php | PDOException in a write | NOBODY: rollback, error_log, 422 | TICKET | a data write fails; person retries, system fault stays down |
| trips.php | Unexpected Throwable | NOBODY: rollback, error_log, 500 | TICKET | system fault, stays down |
| trips.php | Guide publish held by check | NOBODY: status returned | PULSE | a person must review the held guide |
| twilio-webhook.php | Not POST / staging (405/503) | NOBODY | NOBODY | expected |
| twilio-webhook.php | Verify not switched on (503) | NOBODY | TICKET | stays down until keys set |
| twilio-webhook.php | Bad signature (403) | NOBODY | ALARM | could be an attack or Twilio config break; live verify stops |
| twilio-webhook.php | TwilioVerify::inbound throws | NOBODY: error_log, sends apology reply | TICKET | claims stuck, stays down |
| upgrade.php | Bad feature (422) | NOBODY | NOBODY | expected |
| upgrade.php | Offer throws (500) | NOBODY: error_log, 500 | TICKET | upgrade sheet broken, stays down |
| upload-act.php | Not signed in / staff only (401/403) | NOBODY | NOBODY | expected |
| upload-act.php | Invalid action (422) | NOBODY | NOBODY | expected |
| upload-act.php | UploadThreads::act throws non-InvalidArgument | NOBODY: uncaught, global handler | PULSE | staff action on an upload failed; a person must act |
| upload.php | Sign-in / CSRF refused (401/403) | NOBODY | NOBODY | expected |
| upload.php | Bad input / refused (422/409 InvalidArgument) | NOBODY: 422 to caller | NOBODY | expected |
| upload.php | PDOException on finish | NOBODY: error_log, 409 | TICKET | saves fail, stays down |
| upload.php | RuntimeException from Uploads | NOBODY: error_log, 409 | TICKET | uploads fail for system reasons |
| upload.php | Process stopped (OOM/timeout) in shutdown | NOBODY: error_log + JSON 500 | TICKET | repeated OOM is a system fault |
| vault-ext.php | Wrong origin / bad token (403/401) | NOBODY | NOBODY | expected auth refusal |
| vault-ext.php | Bad action (400) | NOBODY | NOBODY | expected |
| vault-ext.php | Reveal of password refused (InvalidArgument) | NOBODY: 401 to caller | NOBODY | expected; entries already logged |
| vault-ext.php | Vault throws (500) | NOBODY: error_log, 500 | ALARM | vault unusable for owner; live-harm-adjacent (money/passwords) |
| vault-lock.php | Bad or replaced link | NOBODY: HTML message | NOBODY | expected |
| vault-lock.php | Lock throws (uncaught) | NOBODY: global handler | ALARM | a failed emergency lock is a security harm |
| vcard.php | Listing not found (404) | NOBODY | NOBODY | expected |
| vcard.php | Count write fails | NOBODY: error_log, card still sent | TICKET | stats stay wrong until fixed |
| vcard.php | VCard::listingCard throws | NOBODY: uncaught | TICKET | contact card broken, stays down |
| wire-card.php | Order not found / not pending (404) | NOBODY | NOBODY | expected |
| wire-card.php | ClientOrders or Products fault | NOBODY: uncaught, global handler | PULSE | a client's payment details can't show; a person must act |
| client-order.php | Auth::requireAuth() fails (no session) | NOBODY: bootstrap rejects the request | NOBODY | expected user state |
| client-order.php | Not an admin (canUseIntake false) | NOBODY: Response::error 403 | NOBODY | expected user error |
| client-order.php | Not POST | NOBODY: Response::error 405 | NOBODY | expected user error |
| client-order.php | CSRF token expired or missing | NOBODY: Response::error 403 'csrf' | NOBODY | expected user error |
| client-order.php | Invalid JSON body | NOBODY: Response::jsonBody (assumed to error) | NOBODY | expected user error |
| client-order.php | Unknown 'do' action | NOBODY: throw RuntimeException → 422 | NOBODY | expected user error |
| client-order.php | Field/line validation (InvalidArgumentException or RuntimeException from ClientOrders) | NOBODY: 422 to caller | NOBODY | expected user error |
| client-order.php | PDOException on setField/setLineField/reorder (DB write fails) | NOBODY: error_log, 500 'That didn't save' (catch RuntimeException branch) | TICKET | system fault; stays down blocks every edit |
| client-order.php | Other Throwable in setField/reorder (uncaught bug) | NOBODY: error_log, 500 (catch Throwable) | TICKET | system fault that stays down |
| client-order.php | 'wo_link': work order not found | NOBODY: throw RuntimeException → 422 | NOBODY | expected user error |
| client-order.php | 'wo_link': WorkOrders::handLink fails (DB or other error) | NOBODY: Throwable → 500 | TICKET | system fault; vendor link can't be sent |
| client-order.php | 'customer': no past client found | NOBODY: RuntimeException → 422 | NOBODY | expected user error |
| client-order.php | 'customer': DB query fails (PDOException on prepare/execute) | NOBODY: error_log, 500 | TICKET | system fault that stays down |
| _common.php | Database::connection() fails during canUseIntake (every intake endpoint) | NOBODY: uncaught, PHP fatal 500 (no handler) | TICKET | system fault; all intake endpoints down |
| _common.php | Request body not JSON | NOBODY: intake_fail 400 | NOBODY | expected user error |
| _common.php | Missing/wrong CSRF or non-POST on write | NOBODY: intake_fail 403/405 | NOBODY | expected user error |
| candidates.php | IntakeStager::listRows DB failure | NOBODY: uncaught, fatal 500 | TICKET | system fault; review queue unreadable |
| candidates.php | 'outcome' lookup fails (try/catch Throwable) | NOBODY: error_log, swallowed; page gets dead end | TICKET | system fault; hides what happened to the row |
| candidates.php | IntakeStager::leafCategories fails (categories=1) | NOBODY: uncaught, fatal 500 | TICKET | system fault that stays down |
| candidates.php | Row id not found / no longer waiting | NOBODY: empty rows returned | NOBODY | expected state |
| existing.php | Missing or invalid entity_id | NOBODY: intake_fail 422 | NOBODY | expected user error |
| existing.php | Listing doesn't exist | NOBODY: intake_fail 404 | NOBODY | expected user error |
| existing.php | IntakeStager::existingListing DB failure | NOBODY: uncaught, fatal 500 | TICKET | system fault that stays down |
| clusters.php | GET panel: IntakeClusters::panel throws Throwable | NOBODY: error_log, intake_fail 500 | TICKET | system fault that stays down |
| clusters.php | attach/create/rename/move: InvalidArgumentException | NOBODY: intake_fail 422 | NOBODY | expected user error |
| clusters.php | attach/create/rename/move: other Throwable (DB) | NOBODY: error_log, intake_fail 500 | TICKET | system fault that stays down |
| clusters.php | Unknown action | NOBODY: intake_fail 422 | NOBODY | expected user error |
| review.php | approve/merge/reject: InvalidArgumentException | NOBODY: intake_fail 422 | NOBODY | expected user error |
| review.php | Missing id or merge target | NOBODY: intake_fail 422 | NOBODY | expected user error |
| review.php | DEFAULT_GEO_HUB_SLUG config missing | NOBODY: error_log, message echoed to caller 500 | TICKET | config fault; every approval blocked |
| review.php | Other Throwable in approve/merge/reject (DB) | NOBODY: error_log, intake_fail 500 | TICKET | system fault that stays down |
| crawl.php | Double-tap within 60 s | NOBODY: intake_fail 429 | NOBODY | expected user error |
| crawl.php | URL invalid (normalizeStartUrl) | NOBODY: intake_fail 422 | NOBODY | expected user error |
| crawl.php | No purpose checked / 'Other' note too short | NOBODY: intake_fail 422 | NOBODY | expected user error |
| crawl.php | Source DB insert (createSource) or recent-crawl query fails | NOBODY: uncaught, fatal 500 | TICKET | system fault that stays down |
| crawl.php | SiteFetcher throws (outside site down/timeout) | NOBODY: recordRun logs error on source, intake_fail 'Crawl failed' | NOBODY | external site state; admin sees it, run is recorded |
| crawl.php | No pages fetched from site | NOBODY: intake_json 422 with log | NOBODY | external site state; admin sees it |
| crawl.php | ListingExtractor or IntakeStager::stage fails for every crawl | NOBODY: error_log, recordRun, intake_fail 500 | TICKET | system fault; every crawl fails to stage |
| crawl.php | SourceIndex::keepRead fails | NOBODY: error_log, swallowed; register not updated | TICKET | system fault; register silently stale |
| crawl.php | Crawl runs past set_time_limit(150) | NOBODY: PHP fatal timeout; no record written | TICKET | system fault; crawl lost with no trace |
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
| _auth.php | DB connection fails (Database::connection) | NOBODY (uncaught; Database.php shutdown) | ALARM | site database down; visitors affected |
| _auth.php | CRAWLER_API_TOKEN not configured (503) | NOBODY (error_log + Response::error) | TICKET | system fault, stays down until set |
| _auth.php | bad or missing token (401) | NOBODY (Response::error 'unauthenticated') | NOBODY | expected refusal |
| _auth.php | ?check=1 query fails (SELECT 1) | NOBODY (uncaught) | ALARM | same database as the site |
| _auth.php | crawl_jobs table missing (503) | NOBODY (Response::error) | TICKET | migration not run; stays down |
| _auth.php | ControlLedger::begin fails | NOBODY (uncaught) | TICKET | board's own fault; stays down |
| commoncrawl.php | Sources::ensureJudge / SourceIndex::ensure DB error | NOBODY (uncaught) | ALARM | site database |
| commoncrawl.php | GET hosts query fails (line in try) | NOBODY (error_log 'commoncrawl hosts') | TICKET | crawler read; stays down |
| commoncrawl.php | bad or non-CC crawl id (422 'Which crawl?') | NOBODY (Response::error) | NOBODY | bad input |
| commoncrawl.php | state not one of ours (422) | NOBODY (Response::error) | NOBODY | bad input |
| commoncrawl.php | host not a source we read (422) | NOBODY (Response::error) | NOBODY | bad input |
| commoncrawl.php | Sources::addLinked / SourceIndex::storeMore throws | NOBODY (uncaught) | TICKET | worker write fails; stays down |
| commoncrawl.php | urlmap write (PageCache::put) fails | NOBODY (uncaught) | TICKET | stays down |
| geocode.php | Census geocoder didn't answer (RuntimeException) | NOBODY (error_log, returns waits:true) | TICKET | batch waits; stays down if repeated |
| geocode.php | other Throwable (DB, Geocoder bug) | NOBODY (uncaught; no catch) | TICKET | system fault |
| geocode.php | answers_b64 not valid base64 (400) | NOBODY (Response::json 400) | NOBODY | bad input |
| geocode.php | CrawlQueue::paused read fails | NOBODY (uncaught) | TICKET | stays down |
| guides.php | how_guides table not set up | NOBODY (note returned, no error) | TICKET | migration not run |
| guides.php | HowGuides::complete / lease DB error | NOBODY (uncaught; catch only InvalidArgumentException) | TICKET | worker write fails |
| guides.php | bad id or page data (InvalidArgumentException, 422) | NOBODY (Response::error 'bad_request') | NOBODY | bad input |
| guides.php | error text over 250 chars | NOBODY (mb_substr truncates, no error) | NOBODY | cosmetic |
| heritage.php | Heritage not ready | NOBODY (returns places: []) | TICKET | migration not run; silent |
| heritage.php | key not a valid place (422) | NOBODY (Response::error) | NOBODY | bad input |
| heritage.php | completeLoc / leaseLoc DB error | NOBODY (uncaught; InvalidArgument catch only) | TICKET | worker write fails |
| identity.php | identity_jobs not set up | NOBODY (note returned) | TICKET | migration not run |
| identity.php | job_id unknown or wrong state (InvalidArgumentException) | NOBODY (Response::error 422) | NOBODY | bad input |
| identity.php | IdentityJobs lease/complete DB error | NOBODY (uncaught) | TICKET | stays down |
| identity.php | error field over 250 chars | NOBODY (truncated) | NOBODY | cosmetic |
| index.php | frontier DB update not run (503) | NOBODY (Response::error) | TICKET | migration not run |
| index.php | Staging mode (423) | NOBODY (Response::error) | NOBODY | expected: safe copy |
| index.php | bad key or kind (400) | NOBODY (Response::error) | NOBODY | bad input |
| index.php | batch over 500 records (413) | NOBODY (Response::error) | NOBODY | bad input |
| index.php | batch store throws (found/pages/about) | NOBODY (error_log, 500 store_failed) | TICKET | stays down if repeated; worker resends |
| index.php | ControlLedger::touched fails | NOBODY (swallowed) | NOBODY | board note only |
| index.php | Preflight::takeTestAsk fails | NOBODY (swallowed) | TICKET | test batch never asked; silent |
| index.php | Automation::pausedHosts / Sources::toDescribe throws (GET) | NOBODY (uncaught) | TICKET | stays down |
| irs.php | irs_bulk not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| irs.php | file changed shape (DomainException) | NOBODY (Response::error 'shape'; load held) | PULSE | a person must check the new file |
| irs.php | missing file name (422) | NOBODY (Response::error) | NOBODY | bad input |
| irs.php | any other Throwable (500) | NOBODY (error_log, 500) | TICKET | stays down; worker retries |
| jobs.php | CrawlQueue::lease DB error | NOBODY (uncaught) | TICKET | crawler work stops |
| jobs.php | OpenPlaces::attach fails | NOBODY (uncaught) | TICKET | stays down |
| jobs.php | wrong method (requireMethod) | NOBODY (Response::requireMethod) | NOBODY | bad input |
| landmarks.php | landmarks not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| landmarks.php | nations migration not run | NOBODY (note returned, saved 0) | TICKET | boundaries lost silently |
| landmarks.php | Nations::saveShape / finishShapes throws | NOBODY (uncaught; caught by Throwable 500) | TICKET | stays down |
| landmarks.php | Landmarks batch / finish throws | NOBODY (error_log, 500) | TICKET | worker retries |
| landmarks.php | missing file (422) | NOBODY (Response::error) | NOBODY | bad input |
| learn.php | learning tables not set up | NOBODY (note returned, empty tasks) | TICKET | migration not run |
| learn.php | Learning::run throws (GET) | NOBODY (error_log, continues) | TICKET | learning stalls; stays down |
| learn.php | tier2Next / tier2Result throws | NOBODY (uncaught) | TICKET | stays down |
| learn.php | unknown task (422) | NOBODY (Response::error) | NOBODY | bad input |
| loads.php | open loads not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| loads.php | unknown dataset or missing release/town (422) | NOBODY (Response::error) | NOBODY | bad input |
| loads.php | OpenLoads::batch / finish throws (500) | NOBODY (error_log, 500) | TICKET | worker resends batch |
| loads.php | recheck after reply throws (fastcgi path) | NOBODY (uncaught after reply sent) | TICKET | stays down; logged only |
| loads.php | geofabrik probe or batch DB error | NOBODY (caught Throwable, 500) | TICKET | stays down |
| npi.php | npi_bulk not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| npi.php | missing file (422) | NOBODY (Response::error) | NOBODY | bad input |
| npi.php | NpiBulk batch / finish throws (500) | NOBODY (error_log, 500) | TICKET | worker resends |
| places.php | Google Places check fails (outside service down) | NOBODY (results ignored; no call written) | TICKET | stays down; worker retries |
| places.php | Google monthly allowance reached (via usage.php) | NOBODY (allow 0, silent) | ALARM | money: paid allowance trip |
| places.php | listing Google lists CLOSED_PERMANENTLY | PULSE (suggestions row, Review 'Closed?') | PULSE | a person checks before closing |
| places.php | identity link write fails | NOBODY (error_log 'places identity') | TICKET | stays down |
| places.php | DB error in GET query or per-result SELECT | NOBODY (uncaught on GET; per-row continues) | TICKET | worker check stops |
| places.php | privacy check (ListingSafety) throws | NOBODY (uncaught) | TICKET | must not send a shelter; stops |
| rec.php | rec_places not ready (503) | NOBODY (Response::error) | TICKET | migration not run |
| rec.php | missing file (422) | NOBODY (Response::error) | NOBODY | bad input |
| rec.php | RecBulk batch / finish throws (500) | NOBODY (error_log, 500) | TICKET | worker resends |
| refresh.php | Refresh::lease DB error | NOBODY (uncaught) | TICKET | stays down |
| refresh.php | bad entity or website (InvalidArgumentException, 422) | NOBODY (Response::error) | NOBODY | bad input |
| refresh.php | Refresh::complete other Throwable | NOBODY (uncaught) | TICKET | stays down |
| refresh.php | paused | NOBODY (returns empty list) | NOBODY | expected |
| results.php | job_id in wrong state (InvalidArgumentException, 409) | NOBODY (Response::error 'job_state') | NOBODY | expected conflict |
| results.php | CrawlQueue::fail throws | NOBODY (uncaught) | TICKET | stays down |
| results.php | CrawlQueue::complete / IntakeStager throws (500) | NOBODY (error_log, 500) | TICKET | candidates lost until resend |
| results.php | candidate fails ADR 0044 guardrail | NOBODY (IntakeStager holds it) | NOBODY | by design |
| service.php | crawl service not set up | NOBODY (note returned) | TICKET | migration not run |
| service.php | Operations::recordWorkerKeys throws | NOBODY (caught Throwable, 500) | TICKET | key list not kept |
| service.php | plan or report malformed (InvalidArgumentException, 422) | NOBODY (Response::error) | NOBODY | bad input |
| service.php | CrawlService::report / plan throws (500) | NOBODY (error_log, 500) | TICKET | stays down; run not recorded |
| sources.php | Sources::sweep fails (GET) | NOBODY (error_log, continues) | TICKET | register not judged; stays down |
| sources.php | SecondTier::judgeTerms throws | NOBODY (uncaught) | TICKET | stays down |
| sources.php | SourceIndex::store returns -1 (nothing read) | NOBODY (handed_back: true) | TICKET | repeated handbacks mean a stuck source |
| sources.php | store / storePage throws | NOBODY (uncaught) | TICKET | worker resends |
| sources.php | LocalWords::refresh fails | NOBODY (error_log) | TICKET | visitor-path words stale; stays down |
| sources.php | Sources::addLinked (outlinks) fails | NOBODY (error_log 'sources outlinks') | TICKET | stays down |
| sources.php | missing host or facts (no validation) | NOBODY (stored or ignored) | NOBODY | bad input |
| sources.php | SecondTier extract allowance exceeded | NOBODY (allowance 0) | ALARM | money: paid extraction budget trip |
| targets.php | crawl_targets not set up | NOBODY (note returned) | TICKET | migration not run |
| targets.php | bad target_id or input (InvalidArgumentException, 422) | NOBODY (Response::error) | NOBODY | bad input |
| targets.php | CrawlTargets lease / complete throws | NOBODY (uncaught) | TICKET | stays down |
| usage.php | search_index not ready | NOBODY (returns allow 0, no error) | TICKET | silent; allowance unknown |
| usage.php | web-search monthly stop reached (allow 0) | NOBODY (returns allow 0 silently) | ALARM | money: paid allowance trip |
| usage.php | daily or paced share used up (allow 0) | NOBODY (normal pacing) | NOBODY | expected pacing |
| usage.php | engine not in list (silently blanked) | NOBODY (set to '') | NOBODY | bad input |
| usage.php | Thresholds lookup fails | NOBODY (uncaught; spread default) | TICKET | stays down |
| verify.php | row set aside (Verify::$problems) | NOBODY (returned in GET set_aside list) | TICKET | listing stuck; stays down |
| verify.php | Verify::lease fails (GET 500) | NOBODY (error_log, 500) | TICKET | stays down |
| verify.php | row_id wrong state (InvalidArgumentException, 409) | NOBODY (Response::error 'row_state') | NOBODY | expected conflict |
| verify.php | Verify::complete throws (POST 500) | NOBODY (error_log, 500) | TICKET | worker resends |
| verify.php | paused | NOBODY (returns empty list) | NOBODY | expected |
| _auth.php | `Database::connection()` throws (DB down) | NOBODY: uncaught exception, PHP error log only (`$pdo = Database::connection()`) | ALARM (trip) | Stops all video worker traffic; Database.php's handler isn't shown, so unconfirmed |
| _auth.php | `VIDEO_WORKER_TOKEN` not set | NOBODY: `error_log` + 503 (`not_configured`) | TICKET | System misconfiguration that stays down until someone sets it |
| _auth.php | Bearer token wrong or missing | NOBODY: 401 (`Response::error`) | NOBODY | Expected auth refusal |
| _auth.php | `ControlLedger::begin` fails | NOBODY: no handling shown in this file | TICKET | Board loses its reading; system fault |
| _auth.php | `VideoJobs::ready` returns false (tables missing) | NOBODY: 503 (`not_configured`) | TICKET | Migration not run; stays down until fixed |
| _auth.php | `VideoJobs::ready` throws (DB error) | NOBODY: uncaught exception | ALARM (trip) | Every worker endpoint fails; stops video flow |
| _auth.php | Required file missing (bootstrap, VideoJobs, Store, ControlLedger) | NOBODY: fatal error, logged by PHP | TICKET | Deploy fault that stays down |
| jobs.php | `VideoJobs::paused()` throws | NOBODY: uncaught exception | TICKET | System fault that stays down |
| jobs.php | `Store::on()` false (returns paused) | NOBODY: silent `paused: true` reply | TICKET | Store down stays down; the board should see it |
| jobs.php | `VideoJobs::lease()` throws (DB error) | NOBODY: uncaught exception | ALARM (trip) | Worker gets no jobs; member videos stop processing |
| jobs.php | Wrong HTTP method | NOBODY: `Response::requireMethod('GET')` → 405 | NOBODY | Expected user/client error |
| jobs.php | `limit` non-numeric or out of range | NOBODY: `(int)` cast, no error | NOBODY | Expected bad input; handled by cast |
| results.php | Redundant token recheck | NOBODY: unreachable (`_auth.php` already exits on failure) | NOBODY | No failure path; dead check |
| results.php | Wrong HTTP method | NOBODY: `Response::requireMethod('POST')` → 405 | NOBODY | Expected user/client error |
| results.php | Body not JSON or not an array | NOBODY: 400 (`Response::error`) | NOBODY | Expected bad input |
| results.php | Unknown job id (`InvalidArgumentException`) | NOBODY: 404 (`not_found`) | NOBODY | Expected bad input |
| results.php | `VideoJobs::result` throws (DB or storage error) | NOBODY: `error_log` + 500 (`server_error`) | ALARM (trip) | Finished video not recorded, so it never reaches members; stops flow |
| results.php | Worker reports `ok: false` with an error | NOBODY: handled as a valid result in `VideoJobs::result` | NOBODY | Expected job outcome, not a fault |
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
| directory/classic.php | Categories query throws (DB down) | NOBODY: catch, error_log('directory/index.php categories') | TICKET | System fault that stays down; the page degrades silently |
| directory/classic.php | `routes.php` tv_route fails or missing | NOBODY: uncaught, fatal to caller | TICKET | Fault in site code; not user input |
| directory/classic.php | `security-headers.php`, `brand.php`, `header.php`, `footer.php` include fails | NOBODY: uncaught, fatal | TICKET | System fault; page down, needs an owner |
| directory/classic.php | `filemtime` on CSS missing | NOBODY: `@` suppressed, returns 0 | NOBODY | Harmless; cache-buster only |
| directory/classic.php | Browser: `/api/place.php` or `search_listings.php` fails | NOBODY: client shows "Search unavailable" / "Lookup failed" | ALARM (trip if the search is down) | Visitor cannot find businesses: live harm to a visitor; the page's own error is only shown to them |
| directory/classic.php | Browser: Leaflet/tile CDN blocked | NOBODY: loadAsset rejects, map note shows message | NOBODY | Third-party outage; visitor sees the message, list still works |
| directory/classic.php | Browser: geolocation denied/timeout | NOBODY: message shown | NOBODY | Expected user choice |
| directory/classic.php | Bad ZIP typed | NOBODY: "Enter a 5-digit ZIP." | NOBODY | Expected user error |
| directory/classic.php | ZIP not found / lookup fails | NOBODY: message in msg span | NOBODY | Expected user error; the lookup failing is API-side |
| directory/classic.php | `/api/suggest.php` fails | NOBODY: `.catch` closes list quietly | NOBODY | Suggestions are optional; a visitor loses only type-ahead (consider TICKET if it stays down) |
| directory/classic.php | `/api/nearby_hubs.php` fails | NOBODY: "Unable to load places right now." | NOBODY | Optional panel; visitor sees the message |
| directory/classic.php | `/api/place.php?action=narrow` or `towns` fails | NOBODY: fetchNarrow throws / view=null, strip hidden | TICKET | Navigation chips vanish for every visitor while down |
| directory/classic.php | Saved search restore: bad sessionStorage JSON | NOBODY: caught, returns null | NOBODY | Harmless |
| directory/classic.php | Map pins fetch fails | NOBODY: setMapNote shows message | NOBODY | Visitor sees the note; cards still show |
| directory/classic.php | Listing fetch: non-JSON or HTTP error | NOBODY: thrown into catch, error card shown | ALARM | Core search down for visitors: live harm; the error card is the only signal |
| directory/classic.php | Claim URL route null | NOBODY: buttons omitted | NOBODY | Designed fallback |
| directory/index.php | Auth/Access/IntakeStager load fails | NOBODY: caught, `$sendCrawler = false` | TICKET | Admin tool silently disabled; system fault that stays down |
| directory/index.php | `tv_section_rail` or `tv_app_start` throws | NOBODY: uncaught, fatal | ALARM | Whole directory page down for visitors |
| directory/index.php | `$_SESSION` random_bytes failure | NOBODY: uncaught | NOBODY | Extremely rare; fatal to caller only (consider ALARM if it recurs) |
| directory/index.php | `/user/api/links.php` or `people.php` fails (favorites) | NOBODY: `j()` returns {}, favorites empty | NOBODY | Visitor sees "Sign in"/empty; optional feature |
| directory/index.php | `/api/search_listings.php` returns error or non-JSON | NOBODY: `.catch` sets results to message | ALARM | Visitors cannot search: live harm; trip if stays down |
| directory/index.php | Search API returns `needs_filter` | NOBODY: resets to browse | NOBODY | Expected flow |
| directory/index.php | Map JSON fetch fails (`view=map`) | NOBODY: `.catch` writes message to #dr-mapnote | NOBODY | Visitor sees note; list still works |
| directory/index.php | Leaflet CDN load fails | NOBODY: note shows error | NOBODY | Third-party; visitor informed |
| directory/index.php | Filter faceting `facets` missing | NOBODY: `facets` stays null | NOBODY | Degrades to empty Refine lists |
| directory/index.php | `/api/send-crawler.php` fails | NOBODY: TvAsk.say shows error to Jason | PULSE | Jason's step to retry or act on the crawler |
| directory/index.php | Crawler: town/region not chosen | NOBODY: TvAsk message | NOBODY | Expected user error |
| directory/index.php | `/user/api/...` favorites not signed in | NOBODY: message "Sign in" | NOBODY | Expected |
| directory/index.php | Nearby/area search with bad coordinates | NOBODY: not validated client-side; server returns error | NOBODY | Expected user error; server decides |
| directory/index.php | Geolocation refused | NOBODY: TvAsk.say message | NOBODY | Expected user choice |
| directory/index.php | `tv-pager.js` or `link-button.js` 404 | NOBODY: script fails silently | TICKET | Page loses paging or link buttons for all visitors |
| directory/index.php | Browser JS error in `search()` before fetch | NOBODY: uncaught in promise, page stays "Loading…" | TICKET | Systemic front-end fault; needs an owner |
| discovery/index.php | Database::connection() throws | NOBODY (try/catch, error_log 'discovery:') | ALARM (trip) | Page renders degraded for visitors: live harm |
| discovery/index.php | hubs query fails, fallback query also fails | NOBODY (nested catch, rethrows to outer catch) | TICKET | System fault that stays down |
| discovery/index.php | SearchIndex::ready/state throws | NOBODY (outer catch, error_log) | ALARM (trip) | Search is a listed live duty |
| discovery/index.php | PlaceScope::resolve returns null or bad place | NOBODY (place stays null, cold start) | NOBODY | Expected: unknown place |
| discovery/index.php | ?view= unknown or ?near malformed | NOBODY (defaults to overview) | NOBODY | Expected user input |
| discovery/index.php | dv_points query fails | NOBODY (catch, returns []) | TICKET | System fault, stays down |
| discovery/index.php | dv_guides query/Guides throws | NOBODY (catch, error_log) | TICKET | System fault |
| discovery/index.php | dv_outdoors / RecBulk throws | NOBODY (catch) | TICKET | System fault |
| discovery/index.php | dv_na_story / Stories throws | NOBODY (catch, falls back to built-in text) | TICKET | Content source down |
| discovery/index.php | dv_parks query fails | NOBODY (catch, returns []) | TICKET | System fault |
| discovery/index.php | dv_park_cards query fails | NOBODY (catch, error_log 'dv parks') | TICKET | System fault |
| discovery/index.php | dv_card_photos own/landmark/stock lookup fails | NOBODY (catch, error_log) | TICKET | Photos missing, stays down |
| discovery/index.php | dv_landmark_cards Landmarks query fails | NOBODY (catch, error_log, returns []) | TICKET | System fault |
| discovery/index.php | dv_hero_photos fails | NOBODY (catch, error_log, returns []) | TICKET | System fault |
| discovery/index.php | dv_park_states queries fail | NOBODY (catch, empty counts) | TICKET | System fault |
| discovery/index.php | dv_region_cards / journey counts fail | NOBODY (catch, no stats) | TICKET | System fault |
| discovery/index.php | Experiences::feed throws (not in try) | NOBODY (uncaught; 500 page) | ALARM (trip) | Experiences page broken for visitors |
| discovery/index.php | Journeys::feed/hero/topContributors throws (outside try) | NOBODY (uncaught; 500 page) | ALARM (trip) | Main page broken |
| discovery/index.php | /api/place.php fetch fails (location JS) | NOBODY (catch, silent) | TICKET | Place lookup down, stays down |
| discovery/index.php | /api/search.php fails (map/planner) | NOBODY (TvAsk message to visitor) | NOBODY | Visitor sees message; retry is theirs |
| email-revert.php | include auth-nav.php fails | NOBODY (uncaught; 500) | ALARM (trip) | Page down, members locked out of undo |
| email-revert.php | revert API returns wrong email / expired token | NOBODY (error message shown) | NOBODY | Expected user error |
| email-revert.php | revert fetch network error or 500 | NOBODY (catch, generic message) | TICKET | Undo path broken, stays down |
| email-revert.php | no token in URL | NOBODY (message shown) | NOBODY | Expected user error |
| email/stop.php | Database::connection() throws | NOBODY (uncaught) | ALARM (trip) | Stop-link broken: member harm |
| email/stop.php | invalid or unknown token | NOBODY (not-found message) | NOBODY | Expected user error |
| email/stop.php | Notify::fromStop or Notify::stop throws | NOBODY (uncaught) | TICKET | Opt-out not honoured, stays down |
| email/stop.php | notice type always sent (can = false) | NOBODY (info message) | NOBODY | Expected |
| email/unsubscribe.php | SesMail::ready false | NOBODY (shows "not valid") | TICKET | System fault, stays down |
| email/unsubscribe.php | SesMail::fromToken throws | NOBODY (uncaught) | ALARM (trip) | Unsubscribe broken: mail compliance |
| email/unsubscribe.php | SesMail::unsubscribe throws | NOBODY (uncaught) | ALARM (trip) | Opt-out not honoured |
| email/unsubscribe.php | invalid token or one-click with bad token | NOBODY (not-found text) | NOBODY | Expected user error |
| experiences/index.php | none (301 redirect only) | n/a | n/a | No failure path |
| experiences/view.php | Experiences::ready false or get() throws | NOBODY (shows 404 page) | TICKET | System fault shown as not found |
| experiences/view.php | experience not published, not owner/staff | NOBODY (404) | NOBODY | Expected |
| experiences/view.php | Links::resolve throws | NOBODY (catch, no link) | TICKET | System fault |
| experiences/view.php | listing, RecBulk, Journeys queries throw (outside try) | NOBODY (uncaught; 500) | ALARM (trip) | Public page broken |
| experiences/view.php | GuideLinks / engage UI throws | NOBODY (uncaught) | ALARM (trip) | Public page broken |
| faq.php | tv_faq_markdown empty or unreadable | NOBODY (empty FAQ shown) | TICKET | Content missing, stays down |
| faq.php | Switches::on throws | NOBODY (catch, switch off) | TICKET | System fault |
| faq.php | page shell (tv_page_start) fails | NOBODY (uncaught) | ALARM (trip) | Public page down |
| forgot-password.php | tv_google_session or Auth throws | NOBODY (uncaught) | ALARM (trip) | Members can't reset password |
| forgot-password.php | session.php fetch fails (CSRF token) | NOBODY (catch, generic message) | ALARM (trip) | Reset flow down for members |
| forgot-password.php | request-reset.php fetch fails | NOBODY (catch, generic message) | ALARM (trip) | Reset flow down |
| forgot-password.php | captcha rejected | NOBODY (message shown) | NOBODY | Expected user error |
| forgot-password.php | signed in already | NOBODY (redirect) | NOBODY | Expected |
| gallery/album.php | album not found, or viewer not allowed | NOBODY (404 page) | NOBODY | Expected for private/unlisted |
| gallery/album.php | Gallery::canView or album/items query throws | NOBODY (uncaught) | ALARM (trip) | Member albums down |
| gallery/album.php | MemberProfile / People lookup throws | NOBODY (uncaught) | TICKET | System fault |
| gallery/album.php | session CSRF token missing | NOBODY (empty string) | TICKET | Security fault, stays down |
| gallery/album.php | no cover photo | NOBODY (no cover shown) | NOBODY | Expected |
| gallery/api.php | fatal, memory or time limit (shutdown handler) | NOBODY (logged, JSON 500 to caller) | TICKET | Repeated stops are a system fault |
| gallery/api.php | Gallery::ensure or uncaught exception | NOBODY (shutdown JSON "stopped") | ALARM (trip) | Gallery writes down for members |
| gallery/api.php | not signed in, album not found, not allowed | NOBODY (JSON error) | NOBODY | Expected |
| gallery/api.php | InvalidArgumentException (validation) | NOBODY (422 message) | NOBODY | Expected user error |
| gallery/api.php | RuntimeException (409, storage or rule) | NOBODY (logged, message to caller) | TICKET | Storage or rule faults stay down |
| gallery/api.php | CSRF check fails or unknown action | NOBODY (error JSON) | NOBODY | Expected |
| gallery/drop.php | guest album not found or guest uploads off | NOBODY (404 page) | NOBODY | Expected, owner's choice |
| gallery/drop.php | daily guest limit reached | NOBODY (uploader refuses) | NOBODY | Expected |
| gallery/drop.php | MemberProfile::get throws | NOBODY (swallowed, owner name blank) | TICKET | System fault |
| gallery/drop.php | Gallery::guestAlbum throws | NOBODY (uncaught) | TICKET | Guest uploads down, stays down |
| gallery/drop.php | POST stopped (memory, time) | NOBODY (logged, JSON 500) | TICKET | System fault |
| gallery/drop.php | upload fails on guest's network | NOBODY (button re-enabled, no message) | NOBODY | Guest has no account; retry is theirs |
| gallery/index.php | not signed in | NOBODY (redirect) | NOBODY | Expected |
| gallery/index.php | business gallery not manageable | NOBODY (403 page) | NOBODY | Expected |
| gallery/index.php | Gallery::sync or items/catalog queries throw | NOBODY (uncaught) | ALARM (trip) | Member gallery down |
| gallery/index.php | GalleryCatalogs, RecordFiles, GalleryUses throws | NOBODY (uncaught) | ALARM (trip) | Gallery page down |
| gallery/index.php | docs_album fetch or upload fails | NOBODY (TvAsk message) | NOBODY | Member sees the message, retries |
| gallery/index.php | empty tabs or catalogs | NOBODY (empty-state copy) | NOBODY | Expected |
| gallery/join.php | not signed in | NOBODY (redirect) | NOBODY | Expected |
| gallery/join.php | invitation used, expired or invalid | NOBODY (message shown) | NOBODY | Expected user error |
| gallery/join.php | Gallery::join DB error (not InvalidArgument) | NOBODY (uncaught) | PULSE | Member needs owner to re-invite: their step |
| gallery/m.php | item not found, not ready, wrong kind | NOBODY (404 text) | NOBODY | Expected |
| gallery/m.php | canSee or canDownload denies | NOBODY (403 text) | NOBODY | Expected |
| gallery/m.php | file missing on disk and S3 off | NOBODY (404 text) | TICKET | Storage down, stays down |
| gallery/m.php | Store::on false or Store::key null for public photo | NOBODY (404 text) | ALARM (trip) | Public photos not showing: visitor harm |
| gallery/m.php | S3::presign throws | NOBODY (uncaught) | ALARM (trip) | Photos don't load for visitors |
| gallery/m.php | GalleryModes::watermarked fails | NOBODY (uncaught) | TICKET | System fault |
| gallery/m.php | GalleryModes::counted DB error | NOBODY (uncaught) | TICKET | Download counts lost, stays down |
| guide/how.php | HowGuides::get throws | NOBODY (uncaught) | ALARM (trip) | Public guide page down |
| guide/how.php | id missing or guide not published | NOBODY (404) | NOBODY | Expected |
| guide/how.php | situations query fails | NOBODY (catch, no help line) | TICKET | System fault |
| guide/how.php | engage bar or GuideLinks throws | NOBODY (uncaught) | ALARM (trip) | Public page broken |
| guide/personal.php | id missing or trip not published | NOBODY (trip.php decides) | NOBODY | Expected |
| guide/personal.php | require of trip.php fails | NOBODY (uncaught) | ALARM (trip) | Personal guides all down |
| guide/resources.php | ResourceGuides::ready false | NOBODY (shows "Guide not found") | TICKET | System fault shown as not found |
| guide/resources.php | guide()/guideByArea throws | NOBODY (uncaught) | ALARM (trip) | Public guide down |
| guide/resources.php | id or area unknown, or not live | NOBODY (404) | NOBODY | Expected |
| guide/resources.php | no verified entries | NOBODY (note shown) | NOBODY | Expected |
| guide/resources.php | tv_count_item fails | NOBODY (uncaught) | TICKET | Counts lost, stays down |
| hub/build.php | OnDemand not ready | NOBODY (message shown) | NOBODY | Expected: switch off |
| hub/build.php | townFor finds nothing | NOBODY (message shown) | NOBODY | Expected user input |
| hub/build.php | PDOException | NOBODY (logged, generic message) | TICKET | Database fault, stays down |
| hub/build.php | other Throwable in setup | NOBODY (logged, generic message) | TICKET | System fault |
| hub/build.php | Guides::place or Guides::get throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Guide page broken |
| hub/build.php | Weather::stored throws | NOBODY (catch, no weather) | TICKET | System fault |
| hub/build.php | build step fails (status failed) | NOBODY (note shown, retry offered) | TICKET | Builds failing, stays down |
| hub/build.php | paused build (queued) | NOBODY (info shown) | NOBODY | Expected by design |
| hub/build.php | notify POST fails | NOBODY (TvAsk message) | TICKET | Visitor's request lost, stays down |
| hub/build.php | browser notification denied | NOBODY (silent) | NOBODY | Expected |
| hub/index.php | DB or Guides error in setup try | NOBODY (logged, "could not load" page) | ALARM (trip) | Place guides down for visitors |
| hub/index.php | place not found | NOBODY (404) | NOBODY | Expected |
| hub/index.php | no place params | NOBODY (redirect to discovery) | NOBODY | Expected |
| hub/index.php | Guides::essentials, picks, landmarks, next queries throw | NOBODY (uncaught) | ALARM (trip) | Page broken |
| hub/index.php | hub_profile / PlaceProfile throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | hub_support query throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | ResourceGuides::guideByArea throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Who-to-call block breaks page |
| hub/index.php | RecBulk::near throws | NOBODY (catch, blank) | TICKET | System fault |
| hub/index.php | LiveEvents::forPlace throws (outside try) | NOBODY (uncaught) | ALARM (trip) | Page broken |
| hub/index.php | JourneyPlan::forPlace throws | NOBODY (catch, no journeys) | TICKET | System fault |
| hub/index.php | Community or GroupGrowth throws | NOBODY (catch, blank) | TICKET | System fault |
| hub/index.php | HelpFind::block throws | NOBODY (catch, error_log) | TICKET | System fault |
| hub/index.php | Weather::stored or forecast (guide-live) fails | NOBODY (placeholders removed) | TICKET | Forecast down, stays down |
| hub/index.php | weather alerts fetch fails | NOBODY (alerts hidden, silent) | ALARM (trip) | Safety alerts unseen by visitors |
| hub/index.php | road conditions fetch fails | NOBODY (roads hidden) | TICKET | System fault |
| hub/index.php | preview requested by non-staff | NOBODY (shows public guide) | NOBODY | Expected |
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
| market/index.php | Database::connection() throws | NOBODY: uncaught, page 500s (line `$pdo = Database::connection();`) | ALARM | visitor-facing site page down; a trip stops nothing, so ALARM as a warning-then-trip |
| market/index.php | Market::ready false (migration not run) | NOBODY: shows "Coming" notice, no log | TICKET | system fault that stays down until migration runs |
| market/index.php | Market::place / placeCenter throws | NOBODY: caught and swallowed (`catch (Throwable) { $place = ''; }`) | NOBODY | degrades to unfiltered search; expected-ish, logged nowhere |
| market/index.php | Market::browse / MarketBiz::browse / count throws | NOBODY: uncaught, page 500 | ALARM | visitor's marketplace grid down |
| market/index.php | Market::setting / outCount throws (post button) | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | silent fault; button state wrong, no visitor harm |
| market/index.php | Saved-state query fails | NOBODY: uncaught, page 500 | ALARM | grid page fails for signed-in visitors |
| market/index.php | Bad ?near= / ?sort= / ?page= input | NOBODY: input clamped or ignored | NOBODY | expected user error |
| market/index.php | Places API fetch fails (browser JS) | NOBODY: `.catch(function () {})` | NOBODY | client-side suggestion only; no harm |
| market/item.php | Bad or missing id / not visible | NOBODY: 404 page | NOBODY | expected user error |
| market/item.php | MarketBiz::ready/get/browse throws | NOBODY: uncaught, 500 | ALARM | item page down for visitors |
| market/item.php | MarketCheckout::buyable/available throws | NOBODY: uncaught, 500 | ALARM | buy path breaks; money-adjacent |
| market/item.php | MarketOffers::forItem throws | NOBODY: uncaught, 500 | ALARM | offer flow down |
| market/item.php | Inform::disclosure throws | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | legal disclosure missing: system fault that must be fixed |
| market/item.php | tv_count_item fails | NOBODY: no catch, depends on helper | NOBODY | counts only |
| market/order.php | Order not found / not owner | NOBODY: 404 or redirect | NOBODY | expected user error |
| market/order.php | confirmAndMark (gateway return) throws | NOBODY: `error_log` only (`catch (Throwable $x)`) | ALARM | buyer paid but order may show unpaid; money harm |
| market/order.php | Subscription read via gateway fails | NOBODY: error_log, shows "Ask the business" | TICKET | gateway fault that stays down |
| market/order.php | KindCheckout tickets/downloads throws | NOBODY: uncaught, 500 | ALARM | buyer cannot reach tickets or downloads they paid for |
| market/order.php | Cancel / returned POST API error | NOBODY: JS shows error text only | NOBODY | expected refusal; the API logs |
| market/rules.php | MarketRules::check DB connection fails | NOBODY: returns null connection, check runs without DB | TICKET | check runs with degraded rules; system fault |
| market/rules.php | Blank or long q input | NOBODY: mb_substr clamp, empty result | NOBODY | expected user input |
| market/ticket.php | Ticket code not found | NOBODY: 404 page | NOBODY | expected user error |
| market/ticket.php | KindCheckout::ticket / MarketCheckout::get throws | NOBODY: uncaught, 500 | ALARM | ticket holder at the door cannot show a ticket |
| market/ticket.php | Qr::svg fails | NOBODY: uncaught, 500 | TICKET | renders no code; system fault that stays down |
| market/ticket.php | Check-in API refused (already used) | NOBODY: JS error text | NOBODY | expected refusal |
| market/view.php | Market::ready / get throws | NOBODY: uncaught, 500 | ALARM | post page down for visitors |
| market/view.php | Staff admin_access query fails | NOBODY: swallowed (`catch (Throwable) {}`) | TICKET | staff visibility silently lost |
| market/view.php | Market::photos / seller / moreFrom throws | NOBODY: uncaught, 500 | ALARM | post page fails |
| market/view.php | MarketOffers / trades / notesAbout throws | NOBODY: uncaught, 500 | ALARM | offer section breaks on live post |
| market/view.php | Post not visible / not found | NOBODY: 404 | NOBODY | expected user error |
| market/view.php | Note report API fails | NOBODY: TvAsk message only | NOBODY | expected or logged by API |
| media.php | Store::publicKey null or S3 off | NOBODY: 404 | NOBODY | expected for bad path |
| media.php | S3::presign throws | NOBODY: uncaught, 500 | ALARM | every public photo on the site fails |
| nexus.php | Nexus::ready / bySlug throws | NOBODY: uncaught, 500 | ALARM | organization page down |
| nexus.php | Unknown slug | NOBODY: 404 | NOBODY | expected user error |
| nexus.php | Nexus::members / all throws | NOBODY: uncaught, 500 | ALARM | organization locations unreachable |
| order.php | Order token invalid or draft | NOBODY: "link doesn't work" | NOBODY | expected user error |
| order.php | ClientOrders / Orders reads throw | NOBODY: uncaught, 500 | ALARM | client cannot see or pay their order |
| order.php | Proof decision / approve RuntimeException | NOBODY: flash message | NOBODY | expected user error |
| order.php | Non-Runtime exception in POST | NOBODY: error_log then "Something went wrong" flash | ALARM | client action failed on a paying order |
| order.php | ClientOrders::seen fails | NOBODY: swallowed and logged | NOBODY | analytics only |
| order.php | Reorder Collateral error | NOBODY: caught via generic catch, logged | TICKET | reorder path broken, staying down |
| order.php | Staff view / CSRF mismatch | NOBODY: flash error | NOBODY | expected user error |
| our-approach.php | page-shell fails | NOBODY: uncaught, 500 | ALARM | trust page down; site-wide shell failure |
| pages/form.php | Captcha fails | NOBODY: Response::error 400 | NOBODY | expected user error |
| pages/form.php | Form page not found | NOBODY: 404 | NOBODY | expected user error |
| pages/form.php | SitePages::submit throws (non-Invalid/Runtime) | NOBODY: uncaught, 500, visitor message lost | ALARM | a visitor's lead is lost |
| pages/form.php | Database unavailable | NOBODY: uncaught, 500 | ALARM | all forms lose messages |
| pages/sitemap.php | SitePages::all throws | NOBODY: uncaught, empty or 500 XML | TICKET | search indexing broken, system fault |
| pages/view.php | Page not found or draft | NOBODY: not-found page | NOBODY | expected |
| pages/view.php | IntakeStager / admin check throws | NOBODY: swallowed (`catch (Throwable) {}`) for admin query; IntakeStager uncaught | TICKET | staff preview silently denied |
| pages/view.php | Page render fails | NOBODY: uncaught, 500 | ALARM | a live public page down |
| pages/view.php | Captcha widget fails | NOBODY: uncaught | TICKET | forms lose their check |
| pages/view.php | Form submit JS network error | NOBODY: message shown to visitor | NOBODY | visitor retries; user-visible |
| place/landmark.php | Landmarks::story / get throws | NOBODY: uncaught, 500 | ALARM | landmark page down |
| place/landmark.php | Unknown id | NOBODY: 404 page | NOBODY | expected user error |
| place/landmark.php | Pairs / outing throws | NOBODY: caught, logged via error_log | TICKET | related-places section silently missing |
| place/landmark.php | PlaceFinder::wantAbout fails | NOBODY: uncaught, 500 | TICKET | description generation fault; page still wanted |
| place/landmark.php | Zip coordinates query fails | NOBODY: uncaught, 500 | ALARM | place page down |
| place/landmark.php | Nations lookup throws | NOBODY: uncaught, 500 | ALARM | tribal-land notice missing: legal risk, page down |
| place/recreation.php | RecBulk::get throws | NOBODY: uncaught, 500 | ALARM | place page down |
| place/recreation.php | Nearest-town query fails | NOBODY: swallowed (`catch (Throwable) { $near = null; }`) | TICKET | location context silently lost |
| place/recreation.php | Unknown id | NOBODY: 404 | NOBODY | expected user error |
| place/recreation.php | Featured-in / engage bar throws | NOBODY: uncaught, 500 | ALARM | place page down |
| plans.php | Billing::ready / allowance throws | NOBODY: uncaught, 500 | ALARM | owners cannot see or manage their plan |
| plans.php | Not logged in | NOBODY: redirect to login | NOBODY | expected |
| plans.php | Not allowed (canManage false) | NOBODY: shows explanation | NOBODY | expected user error |
| plans.php | Plans API error (Go.call) | NOBODY: `$('err')` shows message | NOBODY | refusal shown to user; API logs |
| plans.php | Card declined or past_due | NOBODY: page text only | PULSE | the person must update the card |
| plans.php | EarnedStorage::recount throws | NOBODY: error_log only | TICKET | daily count stuck; system fault |
| privacy.php | LegalTexts::live throws | NOBODY: error_log, falls back to draft text | TICKET | legal page serving draft text; must be fixed |
| promo.php | Promotions::byCode throws | NOBODY: uncaught, 500 | ALARM | offer page and codes down |
| promo.php | Unknown or ended code | NOBODY: friendly message | NOBODY | expected user error |
| promo.php | Biz lookup fails | NOBODY: uncaught, 500 | ALARM | claim/plan links down for a mail-out code |
| q-file.php | Bad t format | NOBODY: 404 | NOBODY | expected user error |
| q-file.php | BusinessData::open or BizQuotes throws | NOBODY: swallowed to $f = null, then 404 | ALARM | business customer cannot open proof; money/work blocked |
| q-file.php | File not owned by quote or not shared | NOBODY: 404 | NOBODY | expected |
| q-file.php | BizFiles::send fails | NOBODY: uncaught | TICKET | file transfer broken, system fault |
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
| user/accounts.php | StaffLogin::otherAccount throws | NOBODY (catch, error_log) | NOBODY | non-fatal, page still renders |
| user/accounts.php | listing-name query fails (PDOException) | NOBODY (inner catch, falls back to plain query) | TICKET if fallback also fails | system fault that stays down |
| user/accounts.php | fallback query fails | NOBODY (empty catch) | TICKET | repeated silent failure hides a DB fault |
| user/accounts.php | not signed in | NOBODY (303 to login) | NOBODY | expected |
| user/api/bell.php | People::waiting throws | NOBODY (error_log) | TICKET | system fault stays down, bell silently wrong |
| user/api/bell.php | BizMessages/Notify count throws | NOBODY (`$try`, error_log) | TICKET | same, repeats per request |
| user/api/bell.php | staff PageCache/tv_pulse_bell_n throws | NOBODY (catch, returns 0) | TICKET | returns false zero, hides real alerts |
| user/api/business-messages.php | library not ready (503) | NOBODY (Response::error) | TICKET | site setup missing, stays down until fixed |
| user/api/business-messages.php | Reports::file fails for a reported message | NOBODY (uncaught, falls to global handler) | PULSE for the reporter only if user must act; else TICKET | unreported abuse is live harm: ALARM |
| user/api/business-messages.php | BizMessages::personSend/bizReply throws RuntimeException | NOBODY (uncaught, only InvalidArgumentException caught) | NOBODY | surfaces as 500 to caller; add to error log is enough |
| user/api/comms.php | Notify::settings or setChannel throws non-Invalid exception | NOBODY (uncaught) | TICKET | system fault |
| user/api/context.php | PDOException on switch | NOBODY (returns 500 to caller, error_log) | TICKET if it repeats | system fault that stays down |
| user/api/context.php | Roles::grant RuntimeException | NOBODY (422 to caller) | NOBODY | expected user error |
| user/api/context.php | StaffLogin::switchTo fails | NOBODY (uncaught Throwable, 500 to caller) | TICKET | system fault |
| user/api/delete-account.php | AccountDeletion::run blocked (RuntimeException) | NOBODY (409 to caller) | NOBODY | expected |
| user/api/delete-account.php | mail send fails after deletion | NOBODY (AccountDeletion::mail swallow, not visible here) | TICKET | a required notice never sent |
| user/api/delete-account.php | run() fails mid-deletion (partial) | NOBODY (uncaught, no shutdown handler reached) | ALARM (trip: stops deletion flow) | data half-deleted is live harm; Database.php shutdown only counts if its failure path reaches it, not shown here |
| user/api/mailboxes.php | Mailboxes::syncFor fails | NOBODY (uncaught Throwable, 500 to caller) | TICKET | a mailbox fails to sync and stays down |
| user/api/mailboxes.php | send() fails for a real message | NOBODY (500 with message) | NOBODY | person sees error and retries |
| user/api/marks.php | PulseMarks::set throws non-Invalid | NOBODY (500 to caller, error_log) | NOBODY | person retries; not system-wide |
| user/api/notice.php | Standing::confirm/askReview throws non-Invalid | NOBODY (uncaught) | PULSE (the member must act on their notice) | a person's step |
| user/api/notices.php | Notices::setPref throws non-Invalid | NOBODY (uncaught) | NOBODY | expected or retry |
| user/api/push.php | WebPush::test / subscribe RuntimeException | NOBODY (503 to caller, error_log) | TICKET | push broken for everyone stays down |
| user/api/push.php | push send failure (in WebPush, not shown) | NOBODY | TICKET | system fault |
| user/api/pulse-act.php | forward email over daily cap (RuntimeException) | NOBODY (429 to caller) | NOBODY | expected limit |
| user/api/pulse-act.php | PulseAct::report/ block throws generic Throwable | NOBODY (500 to caller, error_log) | TICKET | system fault; a report that doesn't file is live harm, so ALARM if Reports::file failed |
| user/api/pulse.php | MemberPulse::stream throws | NOBODY (500 "isn't available", error_log) | TICKET | Pulse down for everyone |
| user/api/qr.php | ShortCodes::create RuntimeException | NOBODY (400 to caller) | NOBODY | expected user error |
| user/api/qr.php | ShortCodes not ready | NOBODY (503 to caller) | TICKET | setup missing |
| user/api/referrals.php | DB error on query | NOBODY (uncaught; no catch) | TICKET | system fault |
| user/api/restore-account.php | restore() RuntimeException | NOBODY (409 to caller) | NOBODY | expected |
| user/api/restore-account.php | session/regenerate fails | NOBODY (uncaught) | NOBODY | rare, person retries |
| user/api/saved-searches.php | any PDOException | NOBODY (error_log, generic 500) | TICKET | system fault; the catch-all hides the cause |
| user/api/sign-ins.php | SignInLinks::unlink throws | NOBODY (uncaught) | NOBODY | person retries |
| user/api/staff-link.php | confirmMemberLink RuntimeException | NOBODY (400 to caller) | NOBODY | expected (bad token) |
| user/dashboard.php | Roles::current / contexts throws | NOBODY (uncaught; blank page) | TICKET | page down for signed-in people |
| user/dashboard.php | Gallery::sync fails | NOBODY (catch, error_log, empty gallery) | TICKET | silent wrong content |
| user/dashboard.php | tv_acting_bar throws | NOBODY (catch, error_log) | NOBODY | cosmetic |
| user/dashboard.php | referrals fetch fails | NOBODY (JS shows error text) | NOBODY | page still usable |
| user/delete-account.php | blockers/summary query fails | NOBODY (uncaught) | TICKET | page down |
| user/domains/index.php | tv_domains_view throws | NOBODY (uncaught) | TICKET | Domains page down |
| user/experiences/index.php | Experiences::save throws non-Invalid | NOBODY (uncaught) | NOBODY | person sees error page |
| user/experiences/index.php | Experiences not ready | NOBODY (inline message) | TICKET | setup missing |
| user/experiences/index.php | journeys query fails | NOBODY (empty catch) | TICKET | silent |
| compose.php | Journeys table not ready (migration not run) | NOBODY: redirect to /user/journeys/ (line `!Journeys::ready`) | NOBODY | expected state, page explains it |
| compose.php | Session/auth missing | NOBODY: redirect to login | NOBODY | expected user state |
| compose.php | CSRF mismatch / expired session | NOBODY: InvalidArgumentException shown inline | NOBODY | expected user error |
| compose.php | Journeys::save throws InvalidArgumentException (bad title, etc.) | NOBODY: shown in $errors | NOBODY | expected user input error |
| compose.php | Journeys::save throws non-InvalidArgument (DB error) | NOBODY: uncaught, page 500 (no handler in this file) | TICKET | system fault; Database shutdown handler only reached if the error is fatal, not a caught path |
| compose.php | Per-photo updatePhoto fails with InvalidArgument | NOBODY: appended to $errors | NOBODY | expected input error |
| compose.php | Per-photo updatePhoto/removePhoto DB error | NOBODY: uncaught, 500 | TICKET | system fault, not a person's step |
| compose.php | Journeys::get / media / detailed DB error on load | NOBODY: uncaught, 500 | TICKET | system fault that stays down |
| compose.php | Listing names query (entities) fails | NOBODY: uncaught | TICKET | system fault |
| compose.php | Journey not editable by user (canEdit false) | NOBODY: redirect to view | NOBODY | expected auth refusal |
| compose.php | Photo upload fails (client, TvUpload) | NOBODY: TvAsk.say message in browser only | NOBODY | expected user error (bad file); server outage goes to TICKET via api/upload.php |
| compose.php | Place/listing type-ahead API fails (api/journeys.php) | NOBODY: `.catch` absent on places, silent | NOBODY | non-critical UI; could be TICKET if repeated |
| compose.php | Map tiles / Leaflet CDN unavailable | NOBODY: no handler, map just doesn't render | NOBODY | outside service, cosmetic |
| compose.php | Save ok but flash/redirect fails | NOBODY | NOBODY | nothing to route |
| compose.php | Co-author / pin / AI assist script load fails | NOBODY: silent | NOBODY | cosmetic |
| index.php | Journeys not ready | NOBODY: notice text | NOBODY | expected state |
| index.php | Become contributor: AgeGate::confirm / MemberVerification::accept throws non-InvalidArgument | NOBODY: uncaught, 500 | TICKET | system fault |
| index.php | Journeys::become/respond/remove InvalidArgument | NOBODY: $msg shown | NOBODY | expected user error |
| index.php | Journeys::become DB error | NOBODY: uncaught, 500 | TICKET | system fault |
| index.php | Journeys::mine / invites / blockers DB error | NOBODY: uncaught | TICKET | system fault |
| index.php | Co-author invitation accept/decline without age confirmation | NOBODY: no check, Journeys::respond decides | NOBODY | expected user refusal |
| index.php | Delete journey by non-owner | NOBODY: InvalidArgument shown | NOBODY | expected auth refusal |
| index.php | Author lookup for listing-posted journey fails | NOBODY: uncaught | TICKET | system fault |
| market/index.php | Market not ready | NOBODY: notice text | NOBODY | expected state, self-heals within the hour |
| market/index.php | Market::mine / buying / categories / setting DB error | NOBODY: uncaught, 500 | TICKET | system fault |
| market/index.php | MarketOffers::forUser / waiting / openCounts DB error | NOBODY: uncaught | TICKET | system fault |
| market/index.php | MarketCheckout::forBuyer DB error | NOBODY: uncaught | ALARM (trip, sits on money/orders page) | live money surface |
| market/index.php | Edit of post not owned / removed | NOBODY: $edit set null | NOBODY | expected auth refusal |
| market/index.php | Post at cap (out count >= cap) | NOBODY: button disabled | NOBODY | expected limit |
| market/index.php | Client post/act API fails (tvMarketPost) | NOBODY: TvAsk.say shows message | NOBODY | expected user error; server 5xx should be TICKET |
| market/index.php | Photo upload fails | NOBODY: file reset silently | NOBODY | expected; outage is api/upload.php's |
| market/index.php | Test-post checkbox for non-staff | NOBODY | NOBODY | expected |
| notice.php | Standing::ready false | NOBODY: "nothing here yet" | NOBODY | expected state |
| notice.php | Standing::byToken / current / history DB error | NOBODY: uncaught, 500 | PULSE for the member (their notice cannot show) plus TICKET | a person's notice is missing; system fault |
| notice.php | Invalid or expired token | NOBODY: message shown | NOBODY | expected user error |
| notice.php | notice API (/user/api/notice.php) fails | NOBODY: msg text only | NOBODY (5xx → TICKET) | the action is the member's step; a failed confirm leaves the deadline, so PULSE |
| notice.php | Confirm deadline passes while API down | NOBODY | PULSE | member must act before due_at |
| orders.php | Products not ready | NOBODY: empty list | NOBODY | expected state |
| orders.php | ClientOrders::forMember DB error | NOBODY: uncaught | TICKET | system fault |
| orders.php | Collateral::forClient DB error | NOBODY: caught in verification only, else uncaught | TICKET | system fault |
| orders.php | Reorder with item not owned | NOBODY: RuntimeException shown | NOBODY | expected refusal |
| orders.php | Reorder DB/PDO error | NOBODY: error_log + generic flash | TICKET | system fault; error_log is not routing |
| orders.php | Art file download link broken | NOBODY | NOBODY | expected user-facing |
| post.php | MemberPosts not ready | NOBODY: "A post" page | NOBODY | expected state |
| post.php | MemberPosts::get / canSee DB error | NOBODY: uncaught | TICKET | system fault |
| post.php | Post ended or not shared with viewer | NOBODY: shows not available | NOBODY | expected |
| post.php | People::user DB error | NOBODY: uncaught | TICKET | system fault |
| profile.php | People table missing / People::user DB error | NOBODY: "Profile not found" | TICKET | system fault shown as not found hides it |
| profile.php | People::relation DB error | NOBODY: uncaught | TICKET | system fault |
| profile.php | Blocked viewer | NOBODY: profile hidden | NOBODY | expected refusal |
| profile.php | Private profile | NOBODY: shows private notice | NOBODY | expected |
| profile.php | Staff team-badge query fails | NOBODY: swallowed (`catch Throwable {}`) | TICKET | system fault swallowed; should surface |
| profile.php | Journeys::cardsFor DB error | NOBODY: uncaught | TICKET | system fault |
| profile.php | Gallery / MemberPosts::fillChannel error | NOBODY: fillChannel logs via error_log; gallery uncaught | TICKET | system fault |
| profile.php | People API (/user/api/people.php) fails (block/connect) | NOBODY: msg text | NOBODY (5xx → TICKET) | expected user error; a failed block is harm, so ALARM if repeated |
| profile.php | Link API check fails (csrf) | NOBODY: csrf stays null, submit 403 | NOBODY | expected session error |
| restore-account.php | Token expired or closing not found | NOBODY: "link expired" | NOBODY | expected |
| restore-account.php | AccountDeletion::byToken / closing DB error | NOBODY: uncaught | ALARM (trip: a closing account can't be restored or deleted; live harm to a member) | money/data surface, stays down |
| restore-account.php | Restore API fails | NOBODY: "Something went wrong" | PULSE (member's own step) plus TICKET on 5xx | member must act again |
| staff-link.php | Link token invalid or wrong account | NOBODY: message | NOBODY | expected |
| staff-link.php | StaffLogin::memberLinkFor DB error | NOBODY: uncaught | TICKET | system fault |
| staff-link.php | Link API fails | NOBODY: TvAsk.say | NOBODY (5xx → TICKET) | expected user error |
| transfer.php | Transfer not found or not mine | NOBODY: message | NOBODY | expected |
| transfer.php | Team::transfer DB error | NOBODY: uncaught | TICKET | system fault |
| transfer.php | Team::answerTransfer RuntimeException | NOBODY: $err shown | NOBODY | expected |
| transfer.php | Team::answerTransfer DB error (not RuntimeException) | NOBODY: uncaught | TICKET | system fault; also PULSE for the person whose offer is stuck |
| transfer.php | Roles::setCurrent fails | NOBODY: swallowed `catch Throwable {}` | TICKET | system fault swallowed |
| transfer.php | Billing::current fails | NOBODY: swallowed | TICKET | money-adjacent fault swallowed; ALARM if billing stays down |
| trips/index.php | Trips not ready | NOBODY: "arrive with next update" | NOBODY | expected state |
| trips/index.php | Trips::mine DB error | NOBODY: uncaught | TICKET | system fault |
| trips/index.php | Trips::stops DB error | NOBODY: uncaught | TICKET | system fault |
| trips/index.php | Trips API (rename/remove/delete) fails | NOBODY: TvAsk.say err | NOBODY (5xx → TICKET) | expected user error |
| trips/index.php | Undelete after 30 days | NOBODY: error shown | NOBODY | expected |
| trips/trip.php | Trip not found / not owned / not shared | NOBODY: 404 page | NOBODY | expected refusal |
| trips/trip.php | Trips::own / byToken / guide DB error | NOBODY: 404 "not found" (hides the fault) | TICKET | system fault shown as missing |
| trips/trip.php | Trips::plan / stops DB error | NOBODY: uncaught | TICKET | system fault |
| trips/trip.php | JourneyPlan::forPlace throws | NOBODY: swallowed `catch Throwable` | TICKET | system fault swallowed |
| trips/trip.php | Hours::clock / timezone bad | NOBODY: uncaught DateTimeZone error | TICKET | system fault |
| trips/trip.php | Leaflet CDN or OSM tiles unavailable | NOBODY: inline message, list still shows | NOBODY | outside service, degraded; list remains |
| trips/trip.php | Trips API (move/stay/share/publish) fails | NOBODY: TvAsk.say (5xx → TICKET) | NOBODY | expected user error; a stop "held" for a check is a PULSE step |
| trips/trip.php | Guide held by check | NOBODY: message tells user to change words | PULSE (the author's step to edit and republish) | a person's step |
| trips/trip.php | Share link turned off by owner | NOBODY | NOBODY | expected |
| trips/trip.php | Guide withdrawn/hidden with DB error on count (tv_count_item) | NOBODY: uncaught | TICKET | system fault |
