| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| api/crawl/_auth.php | Database::connection() throws (DB down) | NOBODY (uncaught, line 9) | ALARM | site database is a listed duty; stops every crawl endpoint |
| api/crawl/_auth.php | CRAWLER_API_TOKEN not configured | NOBODY (error_log + Response::error 503, line 12) | TICKET | system misconfig that stays down; no visitor harm |
| api/crawl/_auth.php | Missing or wrong token | NOBODY (Response::error 401, line 18) | NOBODY | expected auth refusal |
| api/crawl/_auth.php | check=1 query fails | NOBODY (uncaught, line 22) | TICKET | the board's own check of the endpoint fails; system fault |
| api/crawl/_auth.php | migration not run (CrawlQueue::tableExists false) | NOBODY (Response::error 503, line 26) | TICKET | setup fault that stays down until migrated |
| api/crawl/commoncrawl.php | GET hosts/read query throws | NOBODY (caught, error_log, line ~37) | TICKET | swallowed DB fault; repeats every run |
| api/crawl/commoncrawl.php | GET PageCache::get / urlmap read throws | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/commoncrawl.php | GET or POST with bad crawl id | NOBODY (422 / empty answer) | NOBODY | expected input error |
| api/crawl/commoncrawl.php | POST urlmap: PageCache::put throws | NOBODY (uncaught) | TICKET | map never kept; repeats |
| api/crawl/commoncrawl.php | POST state not one of ours | NOBODY (422, line ~50) | NOBODY | expected input error |
| api/crawl/commoncrawl.php | POST Sources::addLinked throws (discovered sites) | NOBODY (uncaught) | TICKET | new sites lost; system fault |
| api/crawl/commoncrawl.php | POST host not a read source | NOBODY (422) | NOBODY | expected refusal |
| api/crawl/commoncrawl.php | POST SourceIndex::storeMore throws | NOBODY (uncaught) | TICKET | pages read but not kept; repeats |
| api/crawl/commoncrawl.php | Wrong method or bad JSON body | NOBODY (Response::requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/geocode.php | Census geocoder down (RuntimeException) | NOBODY (error_log, returns waits:true, line ~23) | TICKET | outside service down; batch waits, no visitor harm |
| api/crawl/geocode.php | takeAnswers throws RuntimeException | NOBODY (caught as "Census didn't answer", misreported) | TICKET | a site fault reported as the Census's; stays down |
| api/crawl/geocode.php | Other Throwable (PDOException, etc.) | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/geocode.php | answers_b64 not valid base64 | NOBODY (400 JSON, line ~19) | NOBODY | expected bad input |
| api/crawl/geocode.php | batch exceeds time limit (set_time_limit 240) | NOBODY (PHP timeout, no response) | TICKET | repeated timeout is a system fault |
| api/crawl/guides.php | HowGuides::ready or lease DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/guides.php | HowGuides::complete DB error | NOBODY (uncaught) | TICKET | finished guides lost; repeats |
| api/crawl/guides.php | how_guides not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down until migrated |
| api/crawl/guides.php | bad id or pages (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/heritage.php | Heritage::ready or leaseLoc DB error | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/heritage.php | completeLoc DB error | NOBODY (uncaught) | TICKET | catalog records lost; repeats |
| api/crawl/heritage.php | key not a valid place key | NOBODY (422) | NOBODY | expected input error |
| api/crawl/identity.php | identity_jobs not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/identity.php | lease or complete DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/identity.php | job_id invalid or wrong state (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/index.php | Frontier::ready false (migration not run) | NOBODY (Response::error 503, line 17) | TICKET | setup fault stays down until migrated |
| api/crawl/index.php | Frontier::beat, off, settings or work DB error | NOBODY (uncaught) | TICKET | the whole indexer stops; system fault |
| api/crawl/index.php | Preflight::takeTestAsk throws | NOBODY (swallowed, line ~29) | NOBODY | optional pre-flight ask; retried next check-in |
| api/crawl/index.php | Staging::here() (write refused) | NOBODY (423) | NOBODY | intended refusal on staging |
| api/crawl/index.php | bad key, kind, or too many rows | NOBODY (400 / 413) | NOBODY | expected input error |
| api/crawl/index.php | kind about: Sources::describe or sweep throws | NOBODY (caught, 500 store_failed) | TICKET | batch refused; worker keeps resending; system fault |
| api/crawl/index.php | Frontier::found or pages throws | NOBODY (caught, 500 store_failed) | TICKET | records not stored; repeats |
| api/crawl/index.php | Frontier::receipt throws | NOBODY (uncaught) | TICKET | batch stored but unconfirmed; repeats |
| api/crawl/index.php | ControlLedger::touched throws | NOBODY (swallowed) | NOBODY | board note only; stored data unaffected |
| api/crawl/irs.php | irs bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/irs.php | file changed shape (DomainException) | NOBODY (422 returned, nothing written) | PULSE | a person must check the new file shape |
| api/crawl/irs.php | Other Throwable (save or finish) | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/irs.php | missing file name | NOBODY (422) | NOBODY | expected input error |
| api/crawl/jobs.php | CrawlQueue::lease or OpenPlaces::attach DB error | NOBODY (uncaught) | TICKET | no crawl jobs handed out; system fault |
| api/crawl/jobs.php | wrong method | NOBODY (requireMethod) | NOBODY | expected client error |
| api/crawl/landmarks.php | landmarks not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/landmarks.php | Nations::ready false (boundaries not kept) | NOBODY (returns note, line ~21) | TICKET | boundaries silently dropped; stays down |
| api/crawl/landmarks.php | Throwable (save, finish, shape) | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/landmarks.php | missing file name | NOBODY (422) | NOBODY | expected input error |
| api/crawl/learn.php | learning tables not ready | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/learn.php | Learning::run throws | NOBODY (caught, error_log) | TICKET | learning pass fails every run; system fault |
| api/crawl/learn.php | tier2Next or tier2Result DB error | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/learn.php | unknown task | NOBODY (422) | NOBODY | expected input error |
| api/crawl/loads.php | open loads not ready (migration) | NOBODY (Response::error 503, line 13) | TICKET | setup fault stays down |
| api/crawl/loads.php | Throwable in any branch | NOBODY (error_log + 500, line ~58) | TICKET | loads refused; repeats |
| api/crawl/loads.php | Thresholds::get fails | NOBODY (caught by outer Throwable) | TICKET | system fault stays down |
| api/crawl/loads.php | OpenLoads::recheck throws after reply is sent (fastcgi path) | NOBODY (error_log only; reply already sent) | TICKET | recheck silently lost; repeats |
| api/crawl/loads.php | unknown dataset, release, or key | NOBODY (422) | NOBODY | expected input error |
| api/crawl/loads.php | dataset paused (off) | NOBODY (paused:true returned) | NOBODY | intended pause |
| api/crawl/npi.php | npi bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/npi.php | Throwable in batch or finish | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/npi.php | missing file name | NOBODY (422) | NOBODY | expected input error |
| api/crawl/places.php | GET listing query DB error | NOBODY (uncaught) | TICKET | no checks handed out; system fault |
| api/crawl/places.php | WorkflowSettings throws (silent fallback to 35) | NOBODY (swallowed, line ~44) | TICKET | a wrong line silently used; stays down |
| api/crawl/places.php | POST per-result DB error (put, select) | NOBODY (uncaught) | TICKET | results lost; repeats |
| api/crawl/places.php | Identity::add or recompute throws | NOBODY (caught, error_log) | TICKET | Google link lost; system fault |
| api/crawl/places.php | closed-suggestion insert fails | NOBODY (uncaught) | TICKET | a person's Closed? item never created; system fault |
| api/crawl/places.php | wrong method or bad JSON | NOBODY (requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/rec.php | rec bulk not ready (migration) | NOBODY (Response::error 503, line 10) | TICKET | setup fault stays down |
| api/crawl/rec.php | Throwable in batch or finish | NOBODY (error_log + 500) | TICKET | batches refused; repeats |
| api/crawl/rec.php | missing file name | NOBODY (422 via Response::error) | NOBODY | expected input error |
| api/crawl/refresh.php | lease DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | no refreshes handed out; system fault |
| api/crawl/refresh.php | complete DB error | NOBODY (uncaught) | TICKET | refresh results lost; repeats |
| api/crawl/refresh.php | entity_id invalid (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/results.php | CrawlQueue::fail DB error | NOBODY (caught, 500 "Could not stage") | TICKET | job failure not recorded; repeats |
| api/crawl/results.php | CrawlQueue::complete DB or staging error | NOBODY (caught, 500, error_log) | TICKET | candidates lost; system fault |
| api/crawl/results.php | job state wrong (InvalidArgumentException) | NOBODY (409) | NOBODY | expected conflict |
| api/crawl/service.php | CrawlService::ready false (not set up) | NOBODY (returns note) | TICKET | setup fault stays down |
| api/crawl/service.php | Operations::recordWorkerKeys throws | NOBODY (caught, 500) | TICKET | key report lost; system fault |
| api/crawl/service.php | plan or report DB error | NOBODY (caught, 500, error_log) | TICKET | worker run cannot be planned or recorded; repeats |
| api/crawl/service.php | start or report invalid (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/service.php | neither start nor report sent | NOBODY (422) | NOBODY | expected input error |
| api/crawl/sources.php | Sources::sweep throws on GET | NOBODY (caught, error_log) | TICKET | register stops deciding; system fault |
| api/crawl/sources.php | SourceIndex::next, toDescribe, or SecondTier reads throw on GET | NOBODY (uncaught) | TICKET | system fault stays down |
| api/crawl/sources.php | storePage throws (scan) | NOBODY (uncaught) | TICKET | scan places lost; repeats |
| api/crawl/sources.php | Sources::describe or sweep throws (about) | NOBODY (uncaught) | TICKET | site calls stall; repeats |
| api/crawl/sources.php | SecondTier::judgeTerms throws (Claude down) | NOBODY (uncaught) | TICKET | outside service down; terms not judged |
| api/crawl/sources.php | SourceIndex::store returns -1 (handed back) | NOBODY (answers handed_back; nothing changed) | NOBODY | intended; worker resends |
| api/crawl/sources.php | SourceIndex::store throws | NOBODY (uncaught) | TICKET | page reads lost; repeats |
| api/crawl/sources.php | SecondTier::recordExtracts throws | NOBODY (uncaught) | TICKET | extract cost not counted; system fault |
| api/crawl/sources.php | LocalWords::refresh throws | NOBODY (caught, error_log) | TICKET | words stop refreshing; stays down |
| api/crawl/sources.php | Sources::addLinked throws (outlinks) | NOBODY (caught, error_log) | TICKET | new sites lost; system fault |
| api/crawl/sources.php | wrong method or bad JSON | NOBODY (requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/targets.php | crawl_targets not set up | NOBODY (returns note, line 10) | TICKET | setup fault stays down |
| api/crawl/targets.php | lease or complete DB error | NOBODY (uncaught; only InvalidArgumentException caught) | TICKET | system fault stays down |
| api/crawl/targets.php | target_id invalid (InvalidArgumentException) | NOBODY (422) | NOBODY | expected input error |
| api/crawl/usage.php | search index not ready | NOBODY (returns allow 0 silently) | TICKET | search stops with no alarm; system fault |
| api/crawl/usage.php | Thresholds::get or recordFound throws | NOBODY (uncaught) | TICKET | allowance cannot be read; system fault |
| api/crawl/usage.php | SearchIndex::state or setState DB error | NOBODY (uncaught) | TICKET | usage not counted; allowance may overrun; system fault |
| api/crawl/usage.php | monthly allowance reached (allow 0 at stop line) | NOBODY (allow 0 returned) | ALARM | money: running out of budget trips at once (0171 §7) |
| api/crawl/usage.php | web search engine off or no engine | NOBODY (allow 0) | NOBODY | intended switch-off |
| api/crawl/usage.php | wrong method or bad JSON | NOBODY (requireMethod / jsonBody) | NOBODY | expected client error |
| api/crawl/verify.php | Verify::lease DB error (GET) | NOBODY (caught, 500, error_log) | TICKET | no listings handed out; system fault |
| api/crawl/verify.php | Verify::$problems rows set aside | NOBODY (returned in response only) | TICKET | listings stuck, nobody told; repeats |
| api/crawl/verify.php | Verify::complete DB or other Throwable (POST) | NOBODY (caught, 500, error_log) | TICKET | verification lost; repeats |
| api/crawl/verify.php | row_id invalid or wrong state (InvalidArgumentException) | NOBODY (409) | NOBODY | expected conflict |