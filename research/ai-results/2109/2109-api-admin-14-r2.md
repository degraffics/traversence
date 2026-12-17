| file | failure mode | today's route (call or line) | proposed route | why |
|---|---|---|---|---|
| api/admin/client-order.php | Database::connection() throws before try block | NOBODY (uncaught, line 13) | ALARM | Order/money flow stops; trip |
| api/admin/client-order.php | Auth::requireAuth refused | NOBODY (line 14) | NOBODY | Expected auth refusal |
| api/admin/client-order.php | Not our team (canUseIntake false) | NOBODY (Response::error 403, line 15) | NOBODY | Expected auth refusal |
| api/admin/client-order.php | Method not POST | NOBODY (Response::error 405, line 16) | NOBODY | Expected user error |
| api/admin/client-order.php | CSRF token mismatch / expired page | NOBODY (Response::error 403, line 17) | NOBODY | Expected user error |
| api/admin/client-order.php | Body not valid JSON | NOBODY (Response::jsonBody, line 18) | NOBODY | Expected user error |
| api/admin/client-order.php | Field/line validation fails (RuntimeException or InvalidArgumentException from ClientOrders) | NOBODY (422 in catch) | NOBODY | Expected bad input |
| api/admin/client-order.php | Database error inside setField/setLineField/reorder (PDOException) | NOBODY (error_log + 500 "That didn't save") | TICKET | Repeated DB fault is a system fault; one failed save is user-visible |
| api/admin/client-order.php | wo_link: work order not found (RuntimeException) | NOBODY (422) | NOBODY | Expected user error |
| api/admin/client-order.php | wo_link: WorkOrders::handLink fails | NOBODY (Throwable catch, error_log, 500) | TICKET | Vendor link can't be handed out; stays down |
| api/admin/client-order.php | customer: past client not found | NOBODY (422) | NOBODY | Expected user error |
| api/admin/client-order.php | customer: lookup query fails (PDOException) | NOBODY (error_log + 500) | TICKET | System fault |
| api/admin/client-order.php | Unknown "do" action | NOBODY (422) | NOBODY | Expected user error |
| api/admin/client-order.php | Uncaught Throwable (TypeError, bug) | NOBODY (error_log, 500) | TICKET | Code fault that stays down |
| api/admin/intake/_common.php | Auth::requireAuth refused | NOBODY (line 12) | NOBODY | Expected auth refusal |
| api/admin/intake/_common.php | Database::connection() or canUseIntake DB error (uncaught, line 13) | NOBODY (no catch in file) | TICKET | Admin tool down; not visitor or money |
| api/admin/intake/_common.php | Not admin (403) | NOBODY (line 14) | NOBODY | Expected auth refusal |
| api/admin/intake/_common.php | Method not POST (405) | NOBODY (intake_fail) | NOBODY | Expected user error |
| api/admin/intake/_common.php | CSRF mismatch (403) | NOBODY (intake_fail) | NOBODY | Expected user error |
| api/admin/intake/_common.php | Body not JSON (400) | NOBODY (intake_fail) | NOBODY | Expected user error |
| api/admin/intake/_common.php | json_encode fails in intake_json (invalid UTF-8, empty 200 body) | NOBODY (no check, line 25) | TICKET | Silent bad response; system fault |
| api/admin/intake/candidates.php | Shared guard refuses (see _common.php rows) | NOBODY | NOBODY | Expected |
| api/admin/intake/candidates.php | IntakeStager::listRows DB error (uncaught) | NOBODY (no catch) | TICKET | Review queue down; system fault |
| api/admin/intake/candidates.php | Outcome lookup DB error (swallowed) | NOBODY (catch, error_log, line 17) | TICKET | Swallowed system fault |
| api/admin/intake/candidates.php | Row id not found / no longer waiting (no outcome) | NOBODY (empty rows returned) | NOBODY | Expected; page shows empty |
| api/admin/intake/candidates.php | leafCategories DB error (uncaught) | NOBODY | TICKET | System fault that stays down |
| api/admin/intake/clusters.php | GET panel: InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/clusters.php | POST attach/create/rename/move: InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/clusters.php | Unknown action | NOBODY (intake_fail 422) | NOBODY | Expected user error |
| api/admin/intake/clusters.php | Shared guard or CSRF refusal (inside try) | NOBODY (intake_fail) | NOBODY | Expected |
| api/admin/intake/clusters.php | Throwable from IntakeClusters (DB or bug) | NOBODY (error_log, 500, line 27) | TICKET | System fault that stays down |
| api/admin/intake/crawl.php | Shared guard or CSRF refusal | NOBODY | NOBODY | Expected |
| api/admin/intake/crawl.php | normalizeStartUrl InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/crawl.php | No purposes, or "Other" note too short | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/crawl.php | Same site crawled within 60 s (429) | NOBODY (intake_fail 429) | NOBODY | Expected user action |
| api/admin/intake/crawl.php | Recent-crawl check DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/crawl.php | createSource DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/crawl.php | SiteFetcher throws (target site or network down) | NOBODY (intake_fail 422 "Crawl failed") | TICKET | Outside service down and stays down; crawler's own fault |
| api/admin/intake/crawl.php | No pages fetched from site | NOBODY (422 with log) | NOBODY | Target site issue; user retries |
| api/admin/intake/crawl.php | ListingExtractor or IntakeStager::stage throws | NOBODY (error_log, recordRun, 500, line 49) | TICKET | Staging fault stays down |
| api/admin/intake/crawl.php | recordRun throws inside failure branch (uncaught) | NOBODY | TICKET | System fault |
| api/admin/intake/crawl.php | SourceIndex::keepRead throws | NOBODY (swallowed, error_log, line 57) | TICKET | Swallowed system fault |
| api/admin/intake/crawl.php | PHP timeout or fatal at set_time_limit(150) | NOBODY (no handler in file) | TICKET | Crawl stalls; system fault |
| api/admin/intake/existing.php | Missing listing id | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/existing.php | Listing doesn't exist (404) | NOBODY (intake_fail 404) | NOBODY | Expected user error |
| api/admin/intake/existing.php | existingListing DB error (uncaught) | NOBODY (no catch) | TICKET | System fault |
| api/admin/intake/existing.php | Shared guard refusal | NOBODY | NOBODY | Expected |
| api/admin/intake/review.php | Shared guard or CSRF refusal | NOBODY | NOBODY | Expected |
| api/admin/intake/review.php | Missing proposed-listing id | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/review.php | approve/merge/reject InvalidArgumentException | NOBODY (intake_fail 422) | NOBODY | Expected bad input |
| api/admin/intake/review.php | Merge target id missing | NOBODY (intake_fail 422) | NOBODY | Expected user error |
| api/admin/intake/review.php | Unknown action | NOBODY (intake_fail 422) | NOBODY | Expected user error |
| api/admin/intake/review.php | DEFAULT_GEO_HUB_SLUG config missing (Throwable) | NOBODY (error_log, 500, message returned) | TICKET | Config fault stays down |
| api/admin/intake/review.php | Other Throwable from IntakeStager (DB or bug) | NOBODY (error_log, 500, line 22) | TICKET | System fault stays down |
| api/admin/intake/review.php | Database::connection() throws (line 10, outside try) | NOBODY (no catch) | TICKET | System fault |