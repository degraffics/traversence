| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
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