<?php
// app/lib/Thresholds.php — thresholds and gates (decisions/0133): one table, in System Configuration → Thresholds & gates,
// each value named by what it gates. Some are numbers a director may tune here (stored in search_index_state as
// gate:<key>, with who changed it and when); some live with their feature (the AI switches, kept in ai_features, are
// changed from here through AiClient); some are standards, shown so the whole picture is in one place but changed only by
// a decision. Readers ask Thresholds::get() and fall back to the default when nothing is stored.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class Thresholds
{
    /**
     * key => [what it gates, kind, default, min, max, step, unit, where it is read / what it means].
     * kind: 'number' (tuned here), 'switch' (an AI switch's lowest score, AiClient::SWITCHES), 'rule' (a standard: not tuned here).
     */
    public const GATES = [
        'listing_publishes' => ['A listing publishes', 'rule', 'The readiness rules: a real place (its own website, a registry, two sources, a government page we read, or one source scoring past the line below), a way to reach it with a street address, a category that fits, not listed already', null, null, null, '', 'AutoImport::evaluate (decisions/0076).'],
        'listing_one_source' => ['One source establishes a listing at', 'number', 50, 20, 100, 1, 'score', 'Retired as a gate (decisions/0164 §3.5, §5.4; gap review X2, Release B): a find goes public once it passes the \'real business\' floor and readiness, at its confidence; this number no longer decides anything.'],
        'guide_publish' => ['A guide publishes itself', 'switch', 70, 0, 100, 1, 'score', 'Below it a guide waits as a draft for a person. A name that may mark a protected site, or a closed business, always holds it back.'],
        'guide_ondemand_share' => ['Guides on demand: share of the day\'s AI allowance', 'number', 50, 0, 100, 5, '%', 'A searched place\'s first look is written only while today\'s on-demand spend stays under this share of the daily AI allowance (the AI monthly cap ÷ days in the month); past it, places wait for tomorrow, most asked first (decisions/0147). 0 turns Claude\'s writing off; places still get their journeys and what we hold.'],
        'guide_find_add' => ['Find it adds a listing', 'switch', 80, 0, 100, 1, 'score', 'Retired as a gate (decisions/0164 §3.5, §5.4; gap review X2, Release B): a find goes public once it passes the \'real business\' floor and readiness, at its confidence; this number no longer decides anything.'],
        'category_auto' => ['A category is set without a person', 'number', 80, 60, 99, 1, '% confidence', 'CategoryClassifier (decisions/0024). "Other" never is. Also the line for correcting listings already live.'],
        'category_review' => ['Below this, a person picks the category', 'number', 50, 20, 79, 1, '% confidence', 'CategoryClassifier. Between the two lines the readiness rules decide whether the best fit stands.'],
        'search_publish' => ['Search publishes what it learned (it leads the results)', 'number', 0.80, 0.50, 0.99, 0.01, 'relevance', 'Learning (decisions/0093). Must stay above "may also help".'],
        'search_may_help' => ['Search shows "May also help" under the results', 'number', 0.60, 0.30, 0.95, 0.01, 'relevance', 'Learning (decisions/0093). Below it a mapping keeps learning; one that was shown and falls below it retires.'],
        'heritage_cataloged' => ['A heritage fact is cataloged (and may be told)', 'rule', 'A primary record, or two independent sources, at least one of which our source register lets us keep and show', null, null, null, '', 'Heritage::extract (decisions/0133). The research brief never counts as a source.'],
        'ai_free_asks' => ['Free AI Assist asks a day (members with a paid plan)', 'number', 3, 0, 10, 1, 'asks', 'AiCredits. Then each ask uses a credit. Each ask costs us about 1 to 2 cents.'],
        'ai_cover' => ['The most a member\'s asks may cost in a month', 'number', 0.5, 0.1, 0.9, 0.05, 'share of what their plans pay', 'AiCredits: whatever the credits say, a member\'s AI cost stays under this share of their plans\' monthly price.'],
        // the Work queue's Routine rise (#609, item 8 part 1): its default stands until Tier 4 (COO/CTO) authorizes it ("Suggest a change to 0163")
        'queue_routine_rise_days' => ['A Routine ticket rises into the Due order after', 'number', 7, 1, 60, 1, 'days', 'QueueTruth (the Work queue): Routine is oldest first, rising as it waits; after this many days it is taken with the Due tickets, as if due that day.'],
        'takedown_hours' => ['A takedown request is hidden within', 'rule', '24 hours (at once for a protected reason)', null, null, null, '', 'Takedowns (decisions/0133, the protected-information standard).'],
        'takedown_per_day' => ['Takedown requests one person may send a day', 'number', 5, 1, 20, 1, 'requests', 'Takedowns. Counted by a one-way daily hash, never who.'],
        // paid backups by a director's override (decisions/0163's source map, step 3; PaidOverride): 0 = off
        'po_places_confirm' => ['Paid backup: Google Places confirms a business', 'number', 0, 0, 1000, 10, 'checks a month', 'Off at 0. A director\'s override (decisions/0163, the source map): only when the free sources (its own website, NPI, Tavily, Brave) found nothing, in the second look at a new find (W1) or the identity check of a listing (W2); at most 3 a crawler run, about 3 cents each, counted apart from the Google check and written to the cost ledger. Only Google\'s Maps link is kept, never its details: it raises the find\'s or listing\'s confidence and never counts as a source we keep.'],
        'po_claude_prose' => ['Paid backup: Claude reads pages when Gemini can\'t', 'number', 0.0, 0, 200, 1, 'dollars a month', 'Off at 0. A director\'s override (decisions/0163, the source map): when page reading is on Gemini\'s free tier and Gemini can\'t answer (its day\'s allowance, a hold, no key), Claude (Haiku) reads the waiting pages until this month\'s dollars are used, inside the AI cap. Each call is kept on AI use as the backup.'],
        'places_monthly' => ['Google checks a month (the most)', 'number', 1000, 0, 10000, 100, 'checks', 'The Google Places check (decisions/0085), about 3 cents each. In the service register: it started from the worker\'s GOOGLE_PLACES_MONTHLY on Railway, recorded once, and is the one number now (Release A). The site stops at 90% of it and spreads it over the month; 0 stops the checks (Jason, 2026-11-01).'],
        'audit_share' => ['Guides read in the quarterly audit', 'number', 0.1, 0.05, 0.5, 0.05, 'share of live guides (5 to 40)', 'GuideAudits.'],
        // OpenStreetMap's Overpass (ServiceHealth::osmBudget; Jason, 2026-11-14). Overpass guidance for the public instances (wiki.openstreetmap.org/wiki/Overpass_API; FOSSGIS): about 10,000 queries and 1 GB a day per user. Jason, 2026-11-14: our own is a quarter of it, crawler and site together.
        'osm_daily_crawler' => ['OpenStreetMap queries a day: the crawler (retired)', 'number', 0, 0, 0, 50, 'queries', 'Retired 2026-11-19: we no longer use OpenStreetMap\'s public Overpass servers (its community\'s guidance, community.openstreetmap.org/t/150369, about 50 requests a day for an app; Jason: \"Stop entirely\"). Our own copy (Geofabrik, weekly) is what we read. Held at 0.'],
        'osm_daily_site' => ['OpenStreetMap queries a day: the site (retired)', 'number', 0, 0, 0, 50, 'queries', 'Retired 2026-11-19: we no longer use OpenStreetMap\'s public Overpass servers (its community\'s guidance, community.openstreetmap.org/t/150369, about 50 requests a day for an app; Jason: \"Stop entirely\"). Our own copy (Geofabrik, weekly) is what we read. Held at 0.'],
        'osm_daily_mb' => ['OpenStreetMap downloads a day, crawler and site together', 'number', 250, 10, 1000, 10, 'MB', 'A quarter of the public guidance (about 1 GB), split like the queries (crawler 60%, site 40%).'],
        'osm_cache_days' => ['A town and kind OpenStreetMap answered isn\'t asked again for', 'number', 90, 7, 365, 1, 'days', 'The crawler\'s town-and-kind asks (crawl_osm_asks) and the site\'s nearby spots (open_place_asks). Jason, 2026-11-14: quarterly.'],
        'osm_per_minute_crawler' => ['OpenStreetMap queries a minute at most: the crawler (retired)', 'number', 0, 0, 0, 1, 'a minute', 'Retired 2026-11-19: we no longer use OpenStreetMap\'s public Overpass servers (its community\'s guidance, community.openstreetmap.org/t/150369, about 50 requests a day for an app; Jason: \"Stop entirely\"). Our own copy (Geofabrik, weekly) is what we read. Held at 0.'],
        'osm_per_minute_site' => ['OpenStreetMap queries a minute at most: the site (retired)', 'number', 0, 0, 0, 1, 'a minute', 'Retired 2026-11-19: we no longer use OpenStreetMap\'s public Overpass servers (its community\'s guidance, community.openstreetmap.org/t/150369, about 50 requests a day for an app; Jason: \"Stop entirely\"). Our own copy (Geofabrik, weekly) is what we read. Held at 0.'],
        // Sign-in, current-password and guest-code guessing limits, and the resend cooldown (#755; AuthThrottle). Defaults stand until Tier 4 (CTO) confirms them ("Suggest a change to decisions/0052")
        'auth_login_email_max' => ['Wrong sign-in passwords for one email before a lockout', 'number', 8, 3, 50, 1, 'tries', 'AuthThrottle (#755): further tries, even the right password, are refused (429) with the wait until the lockout ends.'],
        'auth_login_ip_max' => ['Wrong sign-in passwords from one address before a lockout', 'number', 30, 5, 200, 1, 'tries', 'AuthThrottle (#755): counted across all emails from one address.'],
        'auth_pw_max' => ['Wrong current passwords before a lockout (change password, change email)', 'number', 5, 3, 30, 1, 'tries', 'AuthThrottle (#755): change-password.php and request-change.php share one count per account.'],
        'auth_guest_code_max' => ['Wrong guest message codes before a lockout', 'number', 12, 3, 100, 1, 'tries', 'AuthThrottle (#755): leave.php, per address and code, across sessions.'],
        'auth_lock_min' => ['How long a lockout lasts', 'number', 15, 1, 240, 1, 'minutes', 'AuthThrottle (#755): the window the wrong tries are counted in, and the wait shown.'],
        'auth_resend_cooldown_sec' => ['Wait between resends of a confirm link', 'number', 600, 30, 3600, 30, 'seconds', 'ListingMessages::resendConfirm (#755): per message.'],
        'auth_resend_day_max' => ['Resends of a confirm link to one address a day', 'number', 5, 1, 50, 1, 'resends', 'ListingMessages::resendConfirm (#755).'],
        'paid_spread' => ['Google checks and web searches spread evenly through the day', 'number', 1, 0, 1, 1, '1 on, 0 off', 'api/crawl/usage.php (Jason, 2026-11-14): on, a run may use only the day\'s share up to now, so the day\'s allowance lasts until midnight; off, the day\'s share may go in the first runs.'],
        // the service register's caps and paces (decisions/0163 §1, §6: "each cap moves into the register and the old place
        // reads from it"; Release A). Each starts from today's value, found where it was (FOUND) and recorded once.
        'ai_month_usd' => ['Claude: the most the site\'s AI may cost in a month', 'number', 40.0, 0.0, 500.0, 1.0, 'dollars', 'AiClient::capUsd (was AI_MONTHLY_CAP_USD in .env, decisions/0163 §7: $40). Every AI feature stops for the month at it; each feature also has its own runs a day on AI use.'],
        'console_month_usd' => ['Anthropic Console: the account\'s usage limit a month (the site\'s AI and batches together)', 'number', 109.0, 0.0, 500.0, 1.0, 'USD', 'BatchRun::consoleUsd: the usage limit set in Anthropic\'s Console for the one API key the site\'s AI (ai_month_usd) and the Batch API share. Jason set it to 109 USD on 2026-12-16; it stands every month, January 2027 included, until a new Console reading is recorded here (#2033, the CFO\'s Tier 4, move 15172). A batch that would take batches plus the site\'s AI (its spend or its ai_month_usd, whichever is more) past it is refused, so batches never use what the AI is kept; a new reading also lifts a batch hold set by the API\'s own usage-limit refusal.'],
        'batch_month_usd' => ['Claude\'s Batch API: the most batches may cost in a month', 'number', 69.0, 0.0, 109.0, 1.0, 'USD', 'BatchRun::capUsd: the Batch API\'s own month limit, never above the Console limit (console_month_usd); its default is the Console\'s 109 USD less the site\'s AI 40 (#2033, the CFO\'s Tier 4, move 15172; was 50 under decisions/0180\'s note). A submit that would pass it, or take batches plus the site\'s AI past the Console limit, is refused; changing it also lifts a batch hold set by the API\'s own usage-limit refusal.'],
        'ses_month_usd' => ['Amazon SES: the most bulk email may cost in a month', 'number', 10.0, 0.0, 500.0, 1.0, 'dollars', 'SesMail (was SES_MONTHLY_CAP_USD in .env). Bulk mail stops at it; notices and receipts keep going.'],
        'websearch_monthly' => ['Web searches a month (Tavily)', 'number', 0, 0, 1000000, 100, 'searches', 'api/crawl/usage.php (was the worker\'s SEARCH_MONTHLY on Railway; the site\'s number wins now). 0 stops web search.'],
        'websearch_stop_pct' => ['Web search stops at', 'number', 90, 10, 100, 1, '% of the month\'s searches', 'api/crawl/usage.php (was WEBSEARCH_STOP_PCT in .env), and it\'s paced over the month.'],
        'places_stop_pct' => ['Google checks stop at', 'number', 90, 10, 100, 1, '% of the month\'s checks', 'api/crawl/usage.php (was PLACES_STOP_PCT in .env), and they\'re paced over the month.'],
        'start_gate_runs' => ['Start the system: watched until this many good runs', 'number', 2, 1, 50, 1, 'runs', 'Start the system confirms every workflow and task is operational first, then switches them on in order without waiting (Jason, 2026-11-17; decisions/0163 §10.2\'s note). Each one on is then watched by itself until it has had this many good runs, or the hours below have passed: a service issue that holds it, running out of budget, or more than one run in ten failing stops that one alone, with its fixes on the card.'],
        'start_gate_hours' => ['Start the system: or watched for this long', 'number', 6, 1, 168, 1, 'hours', 'The other way out of the watch: this many hours since it came on, clean (no service issue holding it, nothing out of budget, no more than one run in ten failing), even with fewer good runs. Nothing waits for it: the queue has gone on already.'],
        'osm_ramp_days' => ['After a ban lifts, OpenStreetMap stays at half for', 'number', 14, 0, 60, 1, 'days', 'While any OpenStreetMap server has an open ban (ServiceHealth), and this many days after the last one is resolved, the daily queries above are halved.'],
        // Release B (decisions/0163 §8 stage 7, §11): the new services' caps and paces, in the register
        'gemini_daily' => ['Gemini\'s calls a day', 'number', 1000, 0, 1500, 10, 'calls', 'A day\'s pace for Gemini on the paid tier (about 1,000 a day on Flash and Flash-Lite). When it\'s used the work waits until tomorrow; no fallback to Claude (0163 §11).'],
        'gemini_balance_usd' => ['Gemini\'s prepaid balance (paid tier)', 'number', 20.0, 0.0, 1000.0, 1.0, 'dollars', 'What Jason funded on Google Cloud Prepay for Gemini ($20, #43): the most its counted spend may reach in a month (R36: a top-up covers it first). Gemini calls stop, and the work waits, when the month\'s counted spend reaches it; no fallback to Claude. Tier 4 (the CFO) confirms a change here against the real balance.'],
        // caps that were in code (Release A's leftover, 0163 stage 2): now in the register, same numbers
        'osm_site_per_hour' => ['OpenStreetMap asks from the site, an hour (retired)', 'number', 0, 0, 0, 5, 'asks', 'Retired 2026-11-19: we no longer use OpenStreetMap\'s public Overpass servers (its community\'s guidance, community.openstreetmap.org/t/150369, about 50 requests a day for an app; Jason: \"Stop entirely\"). Our own copy (Geofabrik, weekly) is what we read. Held at 0.'],
        'osm_verify_per_hour' => ['OpenStreetMap checks of a find, an hour', 'number', 40, 5, 300, 5, 'asks', 'Deep look\'s checks of a find against OpenStreetMap, an hour, counted with the site\'s asks.'],
        'ors_matrix_daily' => ['openrouteservice travel-time asks a day', 'number', 400, 10, 2500, 10, 'asks', 'Its free plan allows 500 matrix asks a day; this keeps a margin.'],
        'gemini_per_minute' => ['Gemini\'s calls a minute', 'number', 15, 1, 30, 1, 'calls', 'Gemini\'s rate (about 15 a minute); the day\'s calls are also spread through the day.'],
        'gemini_reserve_pct' => ['Gemini held for visitors waiting', 'number', 20, 0, 50, 5, '%', 'Each day\'s share held back for on-demand work (W5, Find it, a search): background work stops before it (0163 §11).'],
        'supabase_rows' => ['Vectors kept in Supabase, at most', 'number', 400000, 0, 2000000, 10000, 'rows', 'Its free tier\'s database (500 MB): the vector index (0164 §5.2) stops adding at this many rows.'],
        'supabase_daily' => ['Supabase writes a day', 'number', 5000, 0, 50000, 100, 'rows', 'The vector index\'s upkeep, paced.'],
        // the worker's per-run ceilings, from the site's plan (0163 §1: "the worker takes its limits from the site's plan")
        'worker_searches_per_run' => ['Web searches a crawler run, at most', 'number', 10, 0, 100, 1, 'searches', 'The month\'s allowance and its pace still apply (usage.php); this is the most one run may make.'],
        'worker_places_per_run' => ['Google checks a crawler run, at most', 'number', 5, 0, 100, 1, 'checks', 'The month\'s allowance and its pace still apply; this is the most one run may make.'],
        'worker_osm_per_run' => ['OpenStreetMap asks a crawler run, at most', 'number', 5, 0, 50, 1, 'asks', 'About 1,500 a day over 288 runs; the daily and per-minute caps still apply.'],
        'load_towns_per_run' => ['Towns loaded a run (open datasets)', 'number', 3, 0, 50, 1, 'towns', 'Overture and Foursquare by town box (stage 8): each town\'s finds go through the one identity check and the recheck before the next.'],
        'geofabrik_days' => ['Geofabrik: a state\'s file every', 'number', 7, 1, 60, 1, 'days', 'OpenStreetMap\'s state extracts (Arizona, New Mexico), downloaded by the Railway worker.'],
        // W0 Indexer (decisions/0164 §1.4's note, Jason 2026-11-17): its batches to the site and its reading, settings not code
        'indexer_found_batch' => ['W0 Indexer: found URLs a batch', 'number', 250, 25, 500, 25, 'URLs', 'api/crawl/index.php: the indexer writes what it finds to the site in batches, so the host sees a few requests, not a stream (the Bluehost bot check). A 409, 413 or slow answer halves it; an hour of clean answers grows it back to this.'],
        'indexer_page_batch' => ['W0 Indexer: read pages a batch', 'number', 25, 5, 100, 5, 'pages', 'Read pages\' answers (status, fingerprint, title) a batch; their links go as found URLs.'],
        'indexer_batch_kb' => ['W0 Indexer: a batch\'s size at most', 'number', 100, 20, 120, 5, 'KB', 'Under ModSecurity\'s usual 128 KB limit on a request without files, wrapped links included.'],
        'indexer_gap_s' => ['W0 Indexer: one batch every, at least', 'number', 10, 2, 120, 1, 'seconds', 'About 1,500 URLs a minute at most. A 409, 413 or slow answer doubles the gap; it comes back down after an hour clean.'],
        'indexer_busy_from' => ['W0 Indexer: busy hours start at', 'number', 9, 0, 23, 1, 'hour (site time)', 'Frontier::settings (#107, B.6): from this hour W0 is paced slower so visitors come first. A suggested default until set from visitor traffic; Tier 4 to confirm. With the end hour below; a window that crosses midnight is allowed; equal hours mean no busy window.'],
        'indexer_busy_to' => ['W0 Indexer: busy hours end at', 'number', 21, 0, 23, 1, 'hour (site time)', 'Frontier::settings (#107, B.6): busy hours run from the start hour up to, not including, this hour. A suggested default until set from visitor traffic; Tier 4 to confirm.'],
        'indexer_busy_gap_x' => ['W0 Indexer: the gap is multiplied by this in busy hours', 'number', 3, 0, 20, 1, 'times', 'Frontier::settings (#107, B.6): in busy hours the gap between batches is indexer_gap_s times this. 0 turns the busy pacing off. Tier 4 to confirm.'],
        'indexer_busy_batch_pct' => ['W0 Indexer: share of a batch kept in busy hours', 'number', 50, 10, 100, 5, '%', 'Frontier::settings (#107, B.6): in busy hours the found and page batches are cut to this share of their size (at least 1). Tier 4 to confirm.'],
        'indexer_batch_max' => ['W0 Indexer: a batch never grows past', 'number', 500, 250, 500, 25, 'URLs', 'The ceiling for found URLs when the site answers fast and clean.'],
        'indexer_per_host' => ['W0 Indexer: pages of one site handed out at a time', 'number', 3, 1, 10, 1, 'pages', 'Spread across sites; each site\'s own pace still holds (1.5 s at least, or its robots.txt Crawl-delay, R18).'],
        'indexer_max_depth' => ['W0 Indexer: links away from a trusted source', 'number', 3, 1, 10, 1, 'links', 'Reading priority (0164 §1.4): URLs further than this from an official or first-party site, or a promoted page, wait (logged, never dropped).'],
        'indexer_link_net' => ['W0 Indexer: links on one page before it\'s flagged', 'number', 2000, 500, 20000, 100, 'links', 'The safety net for a broken page: past this its links are logged over several passes and the page goes to Pulse; nothing is dropped.'],
        'indexer_compress_days' => ['W0 Indexer: a URL never read, kept in full for', 'number', 180, 30, 720, 30, 'days', 'The size guard: after this, a URL never read and not linked from anything promoted keeps only its hash, so it\'s still recognised when found again.'],
        'indexer_frontier_mb' => ['W0 Indexer: the frontier\'s size before Pulse asks', 'number', 1024, 100, 20000, 100, 'MB', 'Bluehost\'s database is shared: past this, Pulse asks. If it outgrows it, the frontier moves to the worker\'s side (Railway or Supabase, 0164 §1.4).'],
        'indexer_month_usd' => ['W0 Indexer: Railway a month, at most', 'number', 5, 1, 25, 1, 'dollars', 'W0\'s budget line (0163 §1): its always-on time on Railway by our count (INDEXER_USD_HOUR in .env, about $0.005 an hour). At it the indexer sleeps until the 1st.'],
        // the pre-flight's query timings (decisions/0163 §10's note; Gemini's review, 2026-11-17): the heaviest queries, timed each night against these
        'pf_ms_radius' => ['Pre-flight: a radius search may take', 'number', 800, 50, 20000, 50, 'ms', 'Listings within 50 miles of a town (the search\'s "near"): past it, the pre-flight\'s line is red, as the data grows.'],
        'pf_ms_rollup' => ['Pre-flight: a zone roll-up may take', 'number', 1500, 50, 30000, 50, 'ms', 'Live listings counted by geo-hub (the hubs\' readiness and counts).'],
        'pf_ms_graph' => ['Pre-flight: a graph walk may take', 'number', 500, 20, 20000, 20, 'ms', 'Two steps out from the best-linked record (0164 §4.4: walks stay small, bounded queries).'],
        'pf_slow_ms' => ['Pre-flight: a check slower than this is marked slow', 'number', 5000, 500, 60000, 500, 'ms', 'Marked on its line in amber with its time, listed by "Show the slow ones" and in the report, to come back to why (Jason, 2026-11-17). Not a failure.'],
        'pf_ms_index' => ['Pre-flight: an index lookup may take', 'number', 100, 5, 5000, 5, 'ms', 'One address in W0\'s frontier by its hash.'],
        'pf_fresh_mins' => ['Start the system: a service line older than this is tested again', 'number', 60, 5, 1440, 5, 'minutes', 'Before Start confirms a workflow or task, the outside services and workers it depends on are tested again when their pre-flight line is older than this, then its source-map needs always (decisions/0171). Lower is fresher and slower.'],
        // the System Control Board's ledger (decisions/0171 §4): every worker call and the records it touched, kept this long
        'control_ledger_days' => ['Control Board: each worker call is kept for', 'number', 90, 7, 400, 1, 'days', 'One row per call to /api/crawl/* and /api/video/*: what it received, stored, updated, sent to Review and refused. Trimmed in small batches.'],
        'control_records_days' => ['Control Board: the records each call touched are kept for', 'number', 30, 1, 400, 1, 'days', 'The ids of the listings and Review items a call stored or changed, so a run opens to what it brought in.'],
        // decisions/0171 §5 and §7 (Jason, 2026-11-18, release 3c): the system tries its own fix first; a trip goes to an admin
        'control_fix_tries' => ['Control Board: the system\'s own tries before a problem is a trip', 'number', 3, 1, 20, 1, 'tries', 'A crash (a server error, a failed run or job, a worker gone quiet) is a Warning while the system tries again by itself. After this many tries, or the time below, whichever comes first, it\'s a Trip: it goes to an admin, the system stops what it holds, and only an admin\'s Resolve clears it. A refusal or running out of budget trips at once.'],
        'w0_block_share' => ['W0: sites blocking us become a warning past this share of the day\'s reads', 'number', 5, 1, 50, 1, '%', 'Sites that refuse W0 are held and shown as one quiet notice. Past this share of the sites read in a day (with 20 read at least), it\'s a warning: that many points at our side (our pace, our address or how we ask).'],
        'control_pulse_ms' => ['Control Board: Pulse is slow when gathering its rows takes longer than', 'number', 2000, 200, 20000, 100, 'ms', 'The middle of its last 20 opens of the admin\'s Pulse. Over it, a warning on the board (never a trip): the fix is the Pulse store, a communications build.'],
        'control_crit_requests' => ['Control Board: a critical duty fails after this many server errors in 5 minutes', 'number', 3, 1, 50, 1, 'requests', 'Search, sign-in and payments (the board\'s sensor): this many visitors\' requests answered with a server error in the watch\'s 5 minutes, or a failed test, is the part failing, which trips at once (it\'s critical). Fewer are kept on the part\'s row as a notice.'],
        'control_fix_minutes' => ['Control Board: the system\'s own time to fix a problem before it\'s a trip', 'number', 60, 5, 1440, 5, 'minutes', 'The other limit on the system\'s own tries: from the first failure, after this long it\'s a Trip even if fewer tries were made (a back-off can wait hours between tries).'],
        'irs_floor_pct' => ['IRS load: keep last month\'s copy when this month\'s rows fall below', 'number', 90, 50, 100, 5, '% of last month', 'A month\'s IRS load that brings fewer rows than this share of last month\'s deletes nothing: last month\'s copy is kept and the load waits for a person (the control board\'s build, 02 row 38b; Jason, 2026-11-21: "Fix in the build"; the number marked des).'],
        'control_slow_factor' => ['Control Board: slow means this many times its usual time', 'number', 3, 1.5, 20, 0.5, '× usual', 'A worker\'s call or a site job is slow when it takes longer than its usual time (the middle of its last 50 calls, or 20 runs) times this, and at least a second for a call or a minute for a job. Slow is a Warning.'],
        // decisions/0171 §2.5 (release 4a; the session manager, 2026-11-18: a setting, not a constant)
        'control_readings_days' => ['Control Board: how long the historian keeps every reading', 'number', 30, 7, 90, 1, 'days', 'Each process\'s readings (its state, and each hour\'s counts) are kept this long for the trends; after that, one row per reading per day is kept 400 days.'],
        'control_maint_hours' => ['Control Board: how long Take out for maintenance keeps a process out', 'number', 2, 1, 72, 1, 'hours', 'A row\'s Take out for maintenance brings the process back by itself after this long (after its check). The Maintenance panel sets any other Back by.'],
        'control_slow_trips' => ['Control Board: no longer used (slow is never a trip)', 'number', 3, 1, 20, 1, 'times', 'Retired (Jason, 2026-11-19: "no dead ends, system fixes first"): a slow call or job is a warning that clears itself and never stops anything. Kept so nothing set earlier is lost.'],
        'control_records_per_call' => ['Control Board: records kept from one call, at most', 'number', 500, 0, 5000, 50, 'records', 'Beyond this, the call keeps the count only. A bulk load of thousands is counted, not listed.'],
        'licence_lookups_daily' => ['Licence lookups a day (a registry)', 'number', 200, 0, 2000, 10, 'lookups', 'Arizona Corporation Commission and New Mexico Secretary of State lookups, a few seconds apart; only where their terms allow it (W14 records the real use).'],
        // the Work queue's drafts and the PM's collect calls (decisions/0163, 0171: limits are settings here, never only in code; Jason 2026-12-10,
        // "Why limit size"; #628). Defaults are the values the code had; each waits on its Tier 4 verdict (the COO with the CTO, decisions/0180 §1).
        // A draft's size has no setting: it carries its files whole while they fit the model's context window (DraftCheck::fits), within the AI cap.
        'draft_max_files' => ['Work queue drafts: files one draft may touch', 'number', 12, 1, 100, 1, 'files', 'DraftCheck::collect and check (#604): a plan naming more is split into tickets. The code\'s value since #604; Tier 4 to confirm (#628).'],
        'draft_change_chars' => ['Work queue drafts: the most a draft\'s changes may hold', 'number', 40000, 1000, 1000000, 1000, 'characters', 'DraftCheck::check (#604): the OLD and NEW text of all its changes together; past it the draft goes back with a question. The code\'s value since #604; Tier 4 to confirm (#628).'],
        'draft_max' => ['Work queue drafts: drafts a ticket may get', 'number', 3, 1, 20, 1, 'drafts', 'DraftCheck::mayDraft (#604): the first and its redrafts, never a loop. The code\'s value since #604; Tier 4 to confirm (#628).'],
        'draft_excerpt_lines' => ['Work queue drafts: a large file\'s first lines carried with its functions', 'number', 40, 0, 1000, 10, 'lines', 'DraftCheck::excerpt (#628): when a draft can\'t carry its files whole, a file is carried as the functions its plan names (path::fn1,fn2) and this many of its first lines (the CEO\'s #628 brief, 2026-12-10); Tier 4 to confirm.'],
        'collect_per_day' => ['Collect calls on one ticket in a day (removed: no limit)', 'number', 0, 0, 0, 1, 'calls', 'Removed (Jason, 2026-12-11, Tier 5, #1014 move 5014: arbitrary caps removed, the caps that prevent harm kept): a pace limit only, nothing reads it now. A collect call starts whenever its ticket has an open "Draft needs" ask a collect can answer; a call that asked its question waits for the answer (TaskCall::decide), and two failed calls go to the escalation flow (decisions/0182 §2.4, kept).'],
        'collect_per_run' => ['Collect calls started in one run of the Team (removed: no limit)', 'number', 0, 0, 0, 1, 'calls', 'Removed (Jason, 2026-12-11, Tier 5, #1014 move 5014: arbitrary caps removed, the caps that prevent harm kept): a pace limit only, nothing reads it now. A run starts every collect call that is due, inside its time budget.'],
        'collect_running_max' => ['Collect calls running at once (removed: no limit)', 'number', 0, 0, 0, 1, 'calls', 'Removed (Jason, 2026-12-11, Tier 5, #1014 move 5014: arbitrary caps removed, the caps that prevent harm kept): a pace limit only, nothing reads it now. The week\'s Claude usage stop (claude_week_stop_pct) is the bound now.'],
        'gate_calls_running_max' => ['Gate calls running at once (removed: no limit)', 'number', 0, 0, 0, 1, 'calls', 'Removed (Jason, 2026-12-11, Tier 5, #1014 move 5014: arbitrary caps removed, the caps that prevent harm kept): a pace limit only, nothing reads it now. The week\'s Claude usage stop (claude_week_stop_pct) is the bound now.'],
        'design_rounds_max' => ['Design: mockup rounds before a help request', 'number', 3, 1, 10, 1, 'rounds', 'TaskCall::roundsLeft (#628 R4, help plan G4): a ticket whose mockups were sent back with changes this many times gets no further mockup call; one help request asks the Project Manager to settle it (decisions/0180 §8, its note of 2026-12-02). Tier 4 to confirm (#628).'],
        'draft_collects' => ['Work queue drafts: tickets\' files read in one run (removed: no limit)', 'number', 0, 0, 0, 1, 'tickets', 'Removed (Jason, 2026-12-11, Tier 5, #1014 move 5014: arbitrary caps removed, the caps that prevent harm kept): a pace limit only, nothing reads it now. A run reads and drafts every ticket that wants a draft, inside its time budget; the AI cap and its reserve bound the cost (R36, kept).'],
        'draft_wait_min' => ['Work queue drafts: a ticket the mirror didn\'t answer for waits', 'number', 30, 1, 1440, 5, 'minutes', 'TeamRunner::draftBatch (#604): not read again for this long while its words are unchanged. The code\'s value since #604; Tier 4 to confirm (#628).'],
        // the week's Claude usage (Jason, 2026-12-11, Tier 5, #1014 move 5014; UsageMeter): agent work stops at a share of the weekly total
        'claude_week_stop_pct' => ['Claude: agent work pauses at this share of the week', 'number', 100, 10, 100, 1, '% of the weekly total', 'UsageMeter (Jason, 2026-12-11, Tier 5, #1014): at it the PM\'s task calls stop starting and new sessions wait for the weekly reset; calls already running finish. It acts only on a real signal (Jason, 2026-12-11: "an arbitrary pause on something that was not actual"): his own reading at or past it, entered within the last 24 hours (Claude this week, above), or a Claude call\'s own weekly rate-limit status (rejected, or a warning at or past it). The estimate from recorded costs is shown and never stops anything. Not a Founder ruling (Jason, 2026-12-13: "this is not a tier5 issue"): the CEO or COO sets it in their lane. Raised from 75 to 85 by his ruling of 2026-12-12 (#1136, Tier 5): "Raise it to 85%. That should allow us to prove agents are functional"; the stored value set by app/migrations/2026-12-12_claude_week_stop_85.sql. Raised to 100 (no stop short of Claude\'s own weekly limit) on his direction of 2026-12-13: "Remove the 95% cap … a good test phase from now until Tuesday reset"; app/migrations/2026-12-13_claude_week_stop_100.sql.'],
        'claude_week_reset_day' => ['Claude: the week resets on', 'number', 3, 0, 7, 1, 'day, UTC (1 Monday … 7 Sunday; 0 not set)', 'Jason\'s account\'s weekly reset: Tuesday 6 pm Phoenix time (no daylight saving), which is Wednesday 01:00 UTC (the CEO, from Jason, 2026-12-11, #1014). Change it here if his reset moves. Not set (0): the week counts from the seven-day reset a call\'s rate-limit status named, else from the earliest cost record of the last seven days (UsageMeter::weekStart).'],
        'claude_week_reset_hour' => ['Claude: the week resets at', 'number', 1, 0, 23, 1, 'hour, UTC', 'With the day above (UsageMeter::weekStart): 1 is 01:00 UTC, 6 pm in Phoenix.'],
        // each call kind's model and effort (#1126; Jason's ruling of 2026-12-12 ~10:35 UTC: "Work should flow as cheap and as fast as possible
        // always"): the cheapest model that does the step well; a starting step, to be measured against real cost per Done. No cap on calls running
        // at once and no spend-per-hour limit: flow is limited only by real capacity (UsageMeter::capacityWhy) and by guard rails on harm.
        'task_tier_apply' => ['Task call model and effort: apply', 'number', 4, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): the cheapest model that does the step well. An apply builds and tests code: Opus, medium.'],
        'task_tier_verify' => ['Task call model and effort: verify', 'number', 3, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): reads the live result against Done when; changes nothing.'],
        'task_tier_collect' => ['Task call model and effort: collect', 'number', 3, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): names the files and writes the build brief; drafts no code.'],
        'task_tier_scope' => ['Task call model and effort: scope', 'number', 3, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): fills the Planning gate from the ticket\'s words and the decisions they cite.'],
        'task_tier_approve' => ['Task call model and effort: approve', 'number', 3, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): a tier review or an answer, within the role\'s authority.'],
        'task_tier_mockup' => ['Task call model and effort: mockup', 'number', 3, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): draws the change in the site\'s CSS at 1280 and 390.'],
        'task_tier_design-review' => ['Task call model and effort: design review', 'number', 3, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): reviews a mockup as each named specialist.'],
        'task_tier_release-review' => ['Task call model and effort: release review', 'number', 3, 1, 5, 1, '1 Haiku, low effort · 2 Sonnet, low · 3 Sonnet, medium · 4 Opus, medium · 5 Opus, high', 'UsageMeter::modelFor (#1126): reviews a held release\'s before-and-after looks as the Design reviewer and its Tier 4 executive.'],
        // the real API balance and the guard rails (#1126 r3; decisions/0183 §4.3, §5; Jason's ruling of 2026-12-12 ~10:35 UTC, move 10332): no fixed
        // number holds work; the floor is money never spent, and a guard rail trips only on harm measured against the system's own records
        'api_floor_usd' => ['Claude API: the reserve floor under the balance', 'number', 2.0, 0.0, 100.0, 0.5, 'dollars', 'ApiBalance (decisions/0183 §4.3: $2 by default): never spent. The balance is your console reading (API balance, above) less the spend logged since; at the floor the site\'s AI and Batch sends wait, and a ticket opens in the CFO\'s lane. A new reading above it lifts the stop at once.'],
        'guard_cost_x' => ['Guard rail: a call or ticket costing more than its kind\'s norm, times', 'number', 2.0, 1.5, 10.0, 0.5, '× the measured norm', 'FlowGuard (decisions/0183 §5: 2×): a task call costing more than this times its kind\'s median cost per done call, or a ticket\'s calls together more than this times the median of the done tickets, pauses that ticket alone and opens a ticket in the COO\'s lane. A norm needs 5 records; until then nothing trips on cost. 0183\'s figure: changed only by a change to 0183.'],
        'guard_loop_calls' => ['Guard rail: a runaway loop, at the least', 'number', 6, 3, 50, 1, 'calls of one kind at one stage', 'FlowGuard (decisions/0183 §5): one kind of call started on a ticket this many times with no stage move, or twice its kind\'s measured calls per ticket when that is more, is a runaway loop: that ticket alone pauses and a ticket opens in the COO\'s lane. A stuck call still ends on its own turns and minutes (TaskCall::KINDS).'],
        'guard_kind_fails' => ['Guard rail: one kind of call failing on this many tickets in a row', 'number', 3, 2, 20, 1, 'tickets', 'FlowGuard (decisions/0183 §5, §7): the same kind of call failing (not the machinery\'s) on this many different tickets in a row pauses that kind alone and opens a ticket in the COO\'s lane; one ticket\'s own two failures already go to its escalation (MAX_FAILS).'],
        // the before-and-after check's sign-ins on staging (#284, 2026-12-10: one dropped connection failed a test account's whole
        // look and withdrew or held #369, #380, #469 and #472). Sent with each look's dispatch (BeforeAfter::ask); suggested
        // defaults, each waits on its Tier 4 verdict on #284 (the CTO, decisions/0180 §1)
        'ba_signin_tries' => ['Before-and-after: a sign-in that can\'t reach staging is tried, in all', 'number', 3, 1, 10, 1, 'tries', 'tools/page-audit/check-kit.mjs reaching() (#284): a dropped or refused connection, a timeout or the host\'s bot check, never a refusal by the site (that\'s an answer, never tried again). Still unreachable: that account\'s views couldn\'t be judged, never "can\'t sign in after".'],
        'ba_signin_wait_s' => ['Before-and-after: between those tries, wait', 'number', 20, 0, 300, 5, 'seconds', 'check-kit.mjs reaching() (#284): long enough for a dropped connection on staging\'s host to clear, short enough to stay inside the look\'s minutes.'],
        'ba_before_looks' => ['Before-and-after: a before look missing a test account\'s sign-in is taken, in all', 'number', 2, 1, 5, 1, 'looks', 'BeforeAfter::step (#284): before the release goes on staging, a before look in which an account couldn\'t sign in in either pass is asked again (its after look can\'t be compared without it); then it goes on as today.'],
    ];

    /**
     * Where each of the register's caps was before it moved here (decisions/0163 §1): gate => [[env|state, its name, in
     * words]]. Until it's recorded, a reader gets that value, so nothing changes the day the register arrives; found()
     * records it once (Operations::seed), and from then the register is the one place.
     */
    public const FOUND = [
        'ai_month_usd' => [['env', 'AI_MONTHLY_CAP_USD', 'AI_MONTHLY_CAP_USD in .env']],
        'ses_month_usd' => [['env', 'SES_MONTHLY_CAP_USD', 'SES_MONTHLY_CAP_USD in .env']],
        'websearch_monthly' => [['state', 'websearch_monthly', 'SEARCH_MONTHLY on Railway, as the worker last sent it']],
        'places_monthly' => [['state', 'places_monthly', 'GOOGLE_PLACES_MONTHLY on Railway, as the worker last sent it']],
        'websearch_stop_pct' => [['env', 'WEBSEARCH_STOP_PCT', 'WEBSEARCH_STOP_PCT in .env']],
        'places_stop_pct' => [['env', 'PLACES_STOP_PCT', 'PLACES_STOP_PCT in .env']],
    ];

    public static function get(PDO $pdo, string $key)
    {
        $g = self::GATES[$key] ?? null;
        if (!$g) return null;
        if ($g[1] === 'rule') return $g[2];
        if ($g[1] === 'switch') { require_once __DIR__ . '/AiClient.php'; return (int) AiClient::feature($pdo, $key)['per_day']; }
        $s = self::stored($pdo, $key);
        if ($s === null && ($f = self::found($pdo, $key)) !== null) $s = ['v' => $f[0]];   // not recorded yet: its old place's value
        return $s !== null ? (is_float($g[2]) ? (float) $s['v'] : (int) $s['v']) : $g[2];
    }

    /** A moved cap's value where it was before (FOUND): [value, where] or null. */
    public static function found(PDO $pdo, string $key): ?array
    {
        foreach (self::FOUND[$key] ?? [] as [$kind, $name, $words]) {
            if ($kind === 'env') { $v = getenv($name); if (($v === false || $v === '') && is_array($_ENV) && isset($_ENV[$name])) $v = (string) $_ENV[$name]; }
            else { try { require_once __DIR__ . '/SearchIndex.php'; $v = SearchIndex::state($pdo, $name); } catch (Throwable $e) { $v = ''; } }
            if ($v !== false && $v !== '' && is_numeric($v) && ($kind === 'env' || (float) $v > 0)) return [(float) $v, $words];
        }
        return null;
    }

    /** Records a moved cap's found value once, as "found" (no person): true when it recorded one. */
    public static function recordFound(PDO $pdo, string $key): bool
    {
        $g = self::GATES[$key] ?? null;
        if (!$g || self::stored($pdo, $key) !== null) return false;
        $f = self::found($pdo, $key);
        $v = $f !== null ? $f[0] : $g[2];
        $v = is_float($g[2]) ? round((float) $v, 2) : (int) round((float) $v);
        $v = max($g[3], min($g[4], $v));
        require_once __DIR__ . '/SearchIndex.php';
        SearchIndex::setState($pdo, 'gate:' . $key, json_encode(['v' => $v, 'by' => 0, 'at' => date('Y-m-d H:i'), 'found' => $f !== null ? $f[1] : 'its default (nothing was set before)']));
        self::$memo[$key] = null; unset(self::$memo[$key]);
        self::log($pdo, $key, null, (string) $v, 0, 'Found: ' . ($f !== null ? $f[1] : 'its default'));
        return true;
    }

    /** The history of a gate's changes, newest first: [[old, new, by, at, note]]. */
    public static function history(PDO $pdo, string $key, int $n = 10): array
    {
        try {
            self::ensureLog($pdo);
            $st = $pdo->prepare('SELECT old_v, new_v, by_id, at, note FROM ' . Database::t('threshold_log') . ' WHERE gate = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $n)));
            $st->execute([$key]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { return []; }
    }

    private static function ensureLog(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        require_once __DIR__ . '/AdminTables.php';
        AdminTables::make($pdo, ['threshold_log' => '(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, gate VARCHAR(40) NOT NULL, old_v VARCHAR(40) NULL, new_v VARCHAR(40) NULL,
            by_id INT UNSIGNED NULL, at DATETIME NOT NULL, note VARCHAR(200) NOT NULL DEFAULT \'\', KEY gate_at (gate, id))']);
        $done = true;
    }

    private static function log(PDO $pdo, string $key, ?string $old, ?string $new, int $uid, string $note = ''): void
    {
        try {
            self::ensureLog($pdo);
            $pdo->prepare('INSERT INTO ' . Database::t('threshold_log') . ' (gate, old_v, new_v, by_id, at, note) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$key, $old, $new, $uid ?: null, date('Y-m-d H:i:s'), mb_substr($note, 0, 200)]);
        } catch (Throwable $e) { error_log('threshold log: ' . $e->getMessage()); }
    }

    /** What's stored for a tuned gate: ['v', 'by', 'at'] or null (the default). */
    private static array $memo = [];

    public static function stored(PDO $pdo, string $key): ?array
    {
        if (array_key_exists($key, self::$memo)) return self::$memo[$key];
        try { require_once __DIR__ . '/SearchIndex.php'; $j = json_decode(SearchIndex::state($pdo, 'gate:' . $key), true); } catch (Throwable $e) { $j = null; }
        return self::$memo[$key] = is_array($j) && isset($j['v']) ? $j : null;
    }

    /** A director changes a gate. Returns the value kept. */
    public static function set(PDO $pdo, string $key, string $value, int $uid)
    {
        $g = self::GATES[$key] ?? throw new InvalidArgumentException('That isn\'t a gate.');
        if ($g[1] === 'rule') throw new InvalidArgumentException('That one is a standard: it changes only by a decision, not here.');
        $value = trim(str_replace(['%', ','], ['', '.'], $value));
        if (!is_numeric($value)) throw new InvalidArgumentException('Enter a number.');
        $v = is_float($g[2]) ? round((float) $value, 2) : (int) round((float) $value);
        if ($v < $g[3] || $v > $g[4]) throw new InvalidArgumentException($g[0] . ': between ' . $g[3] . ' and ' . $g[4] . '.');
        if ($key === 'category_auto' && $v <= (int) self::get($pdo, 'category_review')) throw new InvalidArgumentException('It has to stay above the review line (' . self::get($pdo, 'category_review') . ').');
        if ($key === 'category_review' && $v >= (int) self::get($pdo, 'category_auto')) throw new InvalidArgumentException('It has to stay below the auto line (' . self::get($pdo, 'category_auto') . ').');
        if ($key === 'search_publish' && $v <= (float) self::get($pdo, 'search_may_help')) throw new InvalidArgumentException('Publishing has to stay above "May also help" (' . self::get($pdo, 'search_may_help') . ').');
        if ($key === 'batch_month_usd' && $v > (float) self::get($pdo, 'console_month_usd')) throw new InvalidArgumentException('It can\'t pass the Console limit (console_month_usd, ' . self::get($pdo, 'console_month_usd') . ' USD): record a new Console reading there first.');
        if ($key === 'search_may_help' && $v >= (float) self::get($pdo, 'search_publish')) throw new InvalidArgumentException('"May also help" has to stay below publishing (' . self::get($pdo, 'search_publish') . ').');
        if ($g[1] === 'switch') {
            require_once __DIR__ . '/AiClient.php';
            $f = AiClient::feature($pdo, $key);
            AiClient::setFeature($pdo, $key, ['enabled' => $f['enabled'], 'min_score' => $v], $uid);
        } else {
            require_once __DIR__ . '/SearchIndex.php';
            $was = self::stored($pdo, $key);
            SearchIndex::setState($pdo, 'gate:' . $key, json_encode(['v' => $v, 'by' => $uid, 'at' => date('Y-m-d H:i')]));
            unset(self::$memo[$key]);
            self::log($pdo, $key, $was !== null ? (string) $was['v'] : null, (string) $v, $uid);
        }
        return $v;
    }

    /** Back to its default (a tuned gate). */
    public static function reset(PDO $pdo, string $key, int $uid): void
    {
        $g = self::GATES[$key] ?? throw new InvalidArgumentException('That isn\'t a gate.');
        if ($g[1] === 'rule') return;
        if ($g[1] === 'switch') { self::set($pdo, $key, (string) $g[2], $uid); return; }
        $was = self::stored($pdo, $key);
        if (isset(self::FOUND[$key])) {   // a register cap: Reset goes back to its default, kept (its old place is retired)
            require_once __DIR__ . '/SearchIndex.php';
            SearchIndex::setState($pdo, 'gate:' . $key, json_encode(['v' => $g[2], 'by' => $uid, 'at' => date('Y-m-d H:i'), 'reset' => 1]));
        } else $pdo->prepare('DELETE FROM search_index_state WHERE k = ?')->execute(['gate:' . $key]);
        unset(self::$memo[$key]);
        self::log($pdo, $key, $was !== null ? (string) $was['v'] : null, (string) $g[2], $uid, 'Reset to its default');
    }
}
