| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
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