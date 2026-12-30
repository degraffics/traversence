<?php
// app/lib/Scheduler.php — our scheduled scripts (app/scripts/*_tick.php, ai_worker.php) and their cron jobs in cPanel,
// set from System Configuration → Scheduled tasks through the cPanel API (CPanel::api2, module Cron). Each script
// records its own runs (run() at its top), so the page shows when each last ran and whether it worked, whether or not
// cPanel can be reached from here. Cron runs on the server's clock.
declare(strict_types=1);

require_once __DIR__ . '/AdminTables.php';
require_once __DIR__ . '/CPanel.php';

final class Scheduler
{
    /** Our jobs: key (its script, app/scripts/<key>.php) => [name, what it does, the preset it starts on, how late is "late" in minutes]. A daily
     * job's "late" is a day plus two hours (1560), never less than its own schedule: seven daily jobs said Late hours before they were
     * due (2026-11-24, Scheduled tasks on live). */
    public const JOBS = [
        'control_tick' => ['The System Control Board\'s watch', 'Every 5 minutes: takes out and puts back the maintenance windows set ahead, and catches what goes quiet (W0 Indexer, a crawler run that never reported, a site job that stopped or never finished) as alarms on the board, and emails a warning left unacknowledged a day (decisions/0171 §5).', '5min', 30],
        'team_audit_tick' => ['The Team\'s daily audit', 'Daily on the live site, $0 (no AI): tallies the corrections made through the Work queue by error type and by the role or step that made them, opens one ticket "Make this a check or rule" for a type corrected twice, and reopens a done one when its type returns (item 9, #612; the PM\'s status report shows the tally). On the staging copy, while the Team\'s runner is switched on, the Operations & Reconciliation Manager also reads Site health\'s findings, late or failed jobs and open alarms, opens one Audit ticket per new finding, and a day later confirms it or clears it as noise (decisions/0179\'s Piece 2); then it runs the test ticket of each active Team role whose last one hasn\'t passed (TeamVet, #2110), so no role waits on a press.', 'daily', 1560],
        'founder_mail_tick' => ['Email to the Founder', 'Every 10 minutes on the live site: today\'s daily batch and the session manager\'s messages, each emailed once to the Founder through the site\'s own email (FounderMail, Notify). Logs every check ("Nothing to send" when quiet).', '10min', 60],
        'batch_tick' => ['The batches\' look', 'Every minute on the live site, $0 (no AI of its own): looks again at each Message Batch the site sent (BatchRun, decisions/0182 release 1), at 1, 2, 4… minutes up to every 10, for three hours; at the end it saves the answers to research/ai-results/ on main and records the cost and the result on the ticket; a failure or timeout is an incident carrying the API\'s own error line, never a retry.', 'minute', 15],
        'queue_drain_tick' => ['The Work queue\'s drain', 'Every 5 minutes on the live site (the backstop: decisions/0182 Settled 1), $0 (no AI): checks again each Planning ticket a role has, or nobody has, at most once an hour, and moves it to Building (Ready to Run) once its Pre-Build Scope Gate passes (Tier 1 or 2, still missing nothing, no guard\'s check open, no Tier 4 or 5 hold, no real money); offers each Ready to Run ticket to the session manager at most once an hour (build-requests.json), since the site can\'t start a build session itself (Jason, 2026-12-03; QueueDispatch).', '5min', 60],
        'team_tick' => ['The Team\'s runner', 'Every 5 minutes, the backstop (decisions/0182 Settled 1), on the live site and on staging, while its switch is on (on by default): takes one ticket from the Work queue, does one step for one working role within its tier (a Tier 1–2 role acts; a Tier 4 review is recorded as that role\'s verdict; a Founder ruling is never answered), logs it, and stops. Each ticket\'s own events (dispatched, recorded on) run its step at once; this catches what no event reached. It logs every run on live (not QUIET).', '5min', 60],
        'ai_worker' => ['AI worker', 'Reads queued AI jobs: scanned business cards now, menus and brochures with the Studio.', 'minute', 15],
        'standing_tick' => ['Notices of action', 'Moves notices whose 24 hours ran out (page loads do it too, every few minutes).', '10min', 60],
        'sales_tick' => ['Lead scores', 'Scores the listings worth a call and gives new listings in a territory to its rep.', 'hourly', 180],
        'files_tick' => ['Files to the file store', 'Moves files still on the server into their owners\' folders in the file store (Cloudflare R2), a batch at a time: files from before (decisions/0124), and any upload the store didn\'t take at the time, which waits on the server and is tried again here (decisions/0163\'s source map: file storage, else uploads wait).', '10min', 60],
        'work_orders_tick' => ['Work order reminders', 'Asks vendors for an update: a work order not accepted by 9:00 am the next business day, 24 hours before its must-have time, and at it.', 'hourly', 180],
        'guide_finds_tick' => ['Find it and guide drafts', 'Looks up the names a guide mentions that we don\'t have yet (our crawler first, then web search with Claude) and sends what it confirms through the listings pipeline, which publishes the ready ones; links names once they\'re listed. And drafts one guide a run with Claude (asked-for ones first, then unwritten city and community guides), published by its score. And, while the Live events template is set running, looks for one place\'s upcoming events.', '15min', 60],
        'listings_tick' => ['Listings pipeline', 'Matches the crawler\'s waiting listings again, merges the ones we already have and publishes the ready ones by rule, without anyone opening Review.', '15min', 60],
        'guide_live_tick' => ['Guide weather and roads', 'Keeps each guide\'s weather (National Weather Service) and Arizona\'s road work (AZ 511) fresh ahead of visitors, so a guide never waits on them.', '15min', 60],
        'got_it_tick' => ['Did it arrive?', 'Reminds a client to tell us they have their order (that completes it), 72 hours after the last of it shipped or was ready for pickup, once.', 'hourly', 180],
        'qb_orders_tick' => ['QuickBooks invoices on orders', 'Reads the QuickBooks invoice each open order names (one made here, or one made by hand and linked by its number) and records any payment QuickBooks shows that isn\'t on the order yet, so the order moves on by itself (M1b). Writes nothing to QuickBooks.', 'hourly3', 180],
        'pay_wait_tick' => ['Payment reminders', 'Reminds a client who chose wire or check and hasn\'t given a confirmation code (and tells support): 2 hours after, 9:00 am the next business day, and 4 pm with the other ways to pay. And a fail-safe for the cart\'s held orders (#2372, CartHold::sweep), behind the cart\'s own minute job (cart_hold_tick).', '15min', 60],
        'cart_hold_tick' => ['The cart\'s held orders', 'Every minute (support #58; the CTO\'s 22613): an order its buyer left is ended at its window\'s end (CartHold::sweep): extended by itself while an item is still being confirmed, else voided, nothing charged, everything still in the cart. A void Intuit didn\'t answer is sent again after 1, 2, 5, 15 and 60 minutes, then hourly (the CFO\'s 21603). Nothing to do while the new cart is switched off.', 'minute', 5],
        'services_tick' => ['Services & usage', 'The service register\'s upkeep (today\'s caps recorded once; watching Railway and the sync, when it\'s switched on), and the month\'s report on the 1st by email (decisions/0133, 0163). The 50/75/95% warnings are Pulse cases.', 'hourly3', 180],
        'takedowns_tick' => ['Takedowns and the guide audit', 'Hides what someone asked us to take down once 24 hours pass without a person deciding (a protected reason hides it at once), and draws the quarterly sample of published guides to audit (decisions/0133).', '10min', 60],
        'heritage_tick' => ['Heritage catalog', 'Reads each guide\'s place (the Library of Congress\'s records the crawler found, its dossier and research) into vetted facts for the heritage catalog and the guides\' "Walking in the footsteps" chapter, files them in the Topic index, keeps topic summaries current and researches the most asked-for thin topics.', 'hourly3', 180],
        'ladder_report' => ['Weekly ladder report', 'Weekly on the live site, $0 (no AI): files one dated report of counts only for the pilot\'s success ladder (decisions/0181): visitors, taps per listing, invites, claims and multipliers partnered, for the seven days before. No names or private data.', 'weekly', 10140],
        'daily_report' => ['Daily report', 'Emails the Founder one report a day at 5 am Arizona time (Stream settings): every open Pulse case with a button to its step, and the system status. It checks each hour and sends once the hour comes.', 'hourly2', 180],
        'market_tick' => ['Marketplace check', 'Asks sellers "Still available?" of every post that\'s due, and takes off the ones asked at the last check that nobody confirmed (decisions/0135 §8). Closes offers nobody answered in 7 days and reminds a trade\'s other side to confirm (§4).', 'daily', 1560],
        'mail_sync' => ['Mailboxes in Pulse', 'Reads every connected mailbox (ours by IMAP, outside ones by IMAP, POP or Microsoft\'s Graph) into its readers\' Pulse inbox, and keeps read state in step (decisions/0172 §4.7). A refused password becomes a Reconnect message in Pulse.', '5min', 60],
        'mail_keep' => ['Mailboxes: keep 90 days', 'Our working copy of connected mailboxes keeps the last 90 days for search and threading; the mailbox itself keeps everything (decisions/0172 §4.7).', 'daily', 1560],
        'pulse_followup' => ['Pulse: follow-ups', 'Brings back, unread and on top, each item someone flagged to follow up once its time comes, and tells them (decisions/0172, Flags and tags in Pulse).', '10min', 60],
        'booking_remind' => ['Booking reminders', 'Reminds customers a day before a stay or rental and 2 hours before check-in, once each (decisions/0172 §2.5).', '15min', 60],
        'listing_messages_tick' => ['Messages left on unclaimed listings', 'Paces visitors\' requests to unclaimed listings\' emails (the 10-day notice, paused ones resumed), deletes unconfirmed guest emails after 48 hours and expires messages never claimed after 90 days, telling their senders (decisions/0172 §3.3).', 'hourly4', 120],
        'support_tick' => ['The Support queue\'s clock', 'Every 5 minutes on the live site, $0 (no AI): the time allowed in each status (decisions/0184 §2) — a ticket past it escalates one tier with a thread line; a Resolved one closes on the third day; Pending · Requester reply gets its reminder at 2 days and closes at 7; Pending · Scheduled date resumes on its date; Pending · Other ticket resumes once that ticket is closed — and a reply whose email was held is tried again with a growing wait (10, 20, 40, 80, 160 minutes), then gives up and escalates (SupportQueue::tick, support step 5 r5).', '5min', 30],
        'notify_release' => ['Quiet hours: held email', 'Sends the email that waited for someone\'s quiet hours once they end (decisions/0172, the one dispatcher). Messages already read in their Pulse aren\'t emailed.', '10min', 60],
        'notice_digest' => ['Notices by email: weekly digest', 'Sends each person who chose a weekly email of their notices one email of the week\'s notices, through Amazon SES (decisions/0137 §6, §8). Runs daily; each person gets one every 7 days.', 'daily', 1560],
        'ses_setup_tick' => ['Email sending setup', 'Sets up Amazon SES by itself (decisions/0137 §8): the sending domains, their DNS records through the cPanel API, bounce reports, the check with AWS, asking for production access, and one test once live. Does nothing once the setup is done.', '15min', 60],
        'domains_tick' => ['Businesses\' domains', 'Checks businesses\' own domains on their storefronts (decisions/0139 §3): DNS and the certificate for the ones waiting, live ones once a day, and renews domains bought through us two weeks before they run out.', '15min', 60],
        'billing_tick' => ['Plans and renewals', 'Renews what\'s due on the card on file, retries declined cards, ends trials and sends the reminders.', 'daily', 1560],
        'region_tick' => ['Sign-up region check', 'Keeps the EU/EEA/UK address ranges for the sign-up check fresh (decisions/0027): downloads DB-IP\'s free country file (CC BY 4.0) once a month; daily it only checks.', 'daily', 1560],
        'guide_ondemand_tick' => ['Guides on demand', 'Carries on guides a searcher asked for after they leave, writes the ones waiting for the allowance (most asked first), and writes each first look in full once its deeper research is in (decisions/0147).', '5min', 30],
        'journeys_tick' => ['Suggested journeys', 'Builds each live guide\'s suggested journeys from its own places by rules (no AI), three guides a run, again weekly or when the guide changes; asks openrouteservice once for a town\'s travel times and keeps them (decisions/0146).', 'hourly4', 180],
        'supabase_keepalive' => ['Supabase keep-alive', 'One tiny read a day so the free Supabase project doesn\'t pause (decisions/0164 §5.2). Under Supabase\'s own switch, not the master: it gathers nothing and costs nothing.', 'daily', 1560],
        'page_read_tick' => ['Pages waiting to be read', 'Pages whose reading had to stop are read into facts by the AI that AI use routes "Read a public page into facts" to (decisions/0164 §2.3; gap review P1-1). Shipped off: it runs only while automation, W3 and that feature are on. Not set up in cPanel by itself.', 'hourly4', 300],
        'vectors_tick' => ['Vector index', 'Public listings\' text turned into vectors on Supabase for semantic search (decisions/0164 §5.2). Shipped off: it runs only while automation, W3, Supabase and AI use\'s "vector index" are on. Not set up in cPanel by itself.', 'hourly5', 300],
        'identity_recheck_tick' => ['Identity recheck', 'Live listings checked against each other (decisions/0164 §6.1): exact twins merged by themselves with Undo, variations vetted, the rest to "The engine needs a person". Shipped off: it runs only while automation, W2 and its task are on. Not set up in cPanel by itself: add it here, in a quiet hour.', 'daily', 1560],
        'data_cleanup_tick' => ['Data cleanup', 'A pass for every rule of Insights → Data cleanup, once a day, so what the crawler made stays in line with today\'s rules. Shipped off: it does nothing until its daily pass is switched on there, and only while automation is on. Not set up in cPanel by itself: add it here when it\'s wanted.', 'daily', 1560],
        'landmark_photos_tick' => ['Landmark and place photos', 'Looks on Wikimedia Commons for a free photo of each shown landmark that has none (taken nearby and named for it), 20 an hour, then of the parks, monuments, visitor centres and historic sites on our cards (15 an hour, never a place kept private), and keeps the best with its credit and licence. One with none found is looked at again after 30 days.', 'hourly5', 180],
        'like_watch_tick' => ['Like checks', 'Looks at the last hour\'s likes: takes machine likes (perfectly timed, or more likes than views) off the count, reports groups of new accounts and guests to Safety in Pulse, and deletes like records older than 30 days.', 'hourly5', 180],
        'earned_storage_tick' => ['Earned storage', 'Counts each member\'s qualifying followers and friends who joined, and adds the storage they\'ve earned: 1 GB per 500 followers and per friend, up to 25 GB, 5 GB a month at most (decisions/0154 §7).', 'daily', 1500],
        'moments_tick' => ['Moments', 'Ends posts whose 3 or 7 days are up (deletes them and their photos and videos, unless kept or waiting on a report), tells people a day before, lets go of uploads never posted, and releases reported posts\' held copies after their 90 days (decisions/0153).', 'hourly6', 180],
        'guest_tick' => ['Guests\' 30 days', 'Deletes the hashed connections behind guests\' likes after 30 days (decisions/0009); the likes stay in the counts.', 'daily', 1560],
        'vault_digest_tick' => ['Vault email summaries', 'Sends the vault\'s hourly and daily email summaries to whoever chose them (the vault\'s Emails), only when something happened. Alerts about devices, recovery words and locks always go at once.', 'hourly6', 180],
        'releases_tick' => ['Releases', 'Publishes a release when its scheduled time comes, and moves live releases on a step (members, then everyone) once their hours have passed clean, inside the release window (System Configuration → Releases). A failed check pauses it and emails whoever approved it. Watches releases too: a Live release\'s 3-way sync started and byte-checked, a stuck or self-withdrawn one made a Work-queue ticket.', '10min', 60],
        'staging_carry_tick' => ['Staging refresh, carried on', 'Works through a staging refresh on the server once one is started (System Configuration → Staging, or the weekly Staging refresh), so the page needn\'t stay open. Does nothing when no refresh is running.', 'minute', 15],
        'audit_clock_tick' => ['Site audit clock', 'Asks GitHub to run the site audit\'s checks when their hour comes (the code checks at 7:00 and 19:00 UTC, the browser checks and paths at 9:00, the search probe at 10:00), because GitHub\'s own schedule skips them when it\'s busy (decisions/0145). Site health in Pulse says when one hasn\'t run in 26 hours. Does nothing on staging.', 'hourly6', 180],
        'staging_tick' => ['Staging refresh (stopped)', 'The weekly copy of live over staging stopped with decisions/0165: staging catches up from live instead, keeping its own work. Start staging over is a button on System Configuration → Staging. It does nothing now and can be removed.', 'weekly', 10140],
        'staging_push_tick' => ['Staging: live\'s changes pushed', 'Sends each change on the live site to staging within a minute (live\'s outbox), for the rows staging didn\'t touch; a row both changed goes on the conflicts list (decisions/0165 §3). Does nothing until Keep staging caught up is switched on (System Configuration → Staging).', 'minute', 15],
        'staging_night_tick' => ['Staging: the nightly full pass', 'Every night (2:13 am Arizona): every row\'s fingerprint against staging\'s base, which finds a missed push, a delete the database cascaded and a change made outside the code; copies again the reference tables live changed (decisions/0165 §3). Does nothing until Keep staging caught up is on.', 'nightly', 1560],
        'staging_scope_tick' => ['Staging: the nightly pass, scoped', 'The nightly full pass\'s own code over a few tables, at once, when a verify waits on the night (#372, decisions/0183 §6): every row\'s fingerprint against staging\'s base for the tables asked (the five smallest kept tables by default). Does nothing (and logs nothing) until a verify asks; the night\'s full pass stays the audit.', '5min', 60],
        'qb_probe_tick' => ['QuickBooks: the sandbox check, run when asked', 'Runs QuickBooks\' behaviour checks against Intuit\'s sandbox only (#2415; decisions/0173\'s note of 2026-12-25): a hold, partial and single capture, void, Request-Id, a saved card, two holds in one order and several open at once, with Intuit\'s raw answers posted to the asking ticket. Once per asking record (a question or decision record that starts with the ask words, QbProbe::ASK), never on a schedule; refuses before any call unless the sandbox keys and the sandbox company are in place (QuickBooksPay::guardSandbox). Writes no order, ledger, wallet or book row, and never touches production. Does nothing (and logs nothing) until asked; never on staging.', '15min', 60],
        'team_vet_tick' => ['The Team\'s test, run at once', 'The Team\'s daily test (team_audit_tick\'s test tickets) at once, when a verify waits on it (#2110, decisions/0183 §6): on the staging copy, the test ticket of each active role that hasn\'t passed (TeamVet::runAll only), 30 seconds a run until none is left; live passes the ask to staging and records staging\'s tally as its run. Does nothing (and logs nothing) until a verify asks; the nightly audit stays the audit. The results reach live at the next Publish.', '5min', 60],
        'frontier_tick' => ['The index\'s upkeep (W0)', 'Keeps W0 Indexer\'s frontier in order (decisions/0164 §1.4): sites not decided yet classified by the machine (a tribal nation\'s set aside for a person), places\' own websites ranked first, junk seen often made a skip rule, URLs never read in six months kept as their hash, its size recorded for the pre-flight. Database only: no outside call, so it runs whatever the switches say.', 'hourly7', 180],
        'preflight_tick' => ['Pre-flight', 'Runs every pre-flight test (System Configuration → Pre-flight) each night at 2 am Arizona time, and within 15 minutes of a .env change: real, free, read-only tests of every service, setting, workflow and task, red lines to Pulse ("Pre-flight"). It never starts, pauses or changes anything.', '15min', 60],
        'system_start_tick' => ['Start the system, carried on', 'Works through Start the system (System Configuration → Automation) once it\'s pressed: the keys, watching, the switch-on check, Railway\'s schedule, the master switch, then each workflow and new task one at a time behind its gate (decisions/0163 §10). Does nothing until it\'s pressed, and never on staging.', '10min', 120],
        'staging_publish_tick' => ['Staging: Publish, carried on', 'Works through a Publish of staging on the server once it\'s started (the site manager), a step at a time, so the page can close; starts a scheduled one at its time after a fresh preview (decisions/0165 §4). Does nothing when none is running.', 'minute', 15],
        'dispatch_fast' => ['The scheduler: Fast', 'Every minute, under its own lock (ticket #608, Dispatcher): woken work first, then the critical jobs (the control watch, the batch look, the queue drain, the release and staging watches, the Founder\'s mail, the Team\'s runner, mailboxes), fastest first within a 50-second budget. While it measures (its first release) it only plans each run and records it; the jobs\' own lines still run them.', 'minute', 5],
        'dispatch_routine' => ['The scheduler: Routine', 'Every 15 minutes, under its own lock (ticket #608, Dispatcher): digests, reminders, photos, moments, guides and the other upkeep, fastest first with ageing so none waits for ever. While it measures it only plans each run and records it.', '15min', 30],
        'scheduler_call' => ['The one scheduler call', 'Every minute, once switched over (ticket #1200; decisions/0183 §9): the one cron line that runs the scheduler\'s Fast jobs, then its Routine jobs, then at night its Heavy jobs, each due job in turn in one process within one budget, each run recorded under its own job, in place of a cron line per job. Switch to it, and back, on this page.', 'minute', 5],
        'dispatch_heavy' => ['The scheduler: Heavy', 'Every 10 minutes from 1 to 5 am Arizona, under its own lock (ticket #608, Dispatcher): the nightly jobs one after another (staging\'s nightly pass, the Team\'s audit, the big tidy-ups). While it measures it only plans each run and records it.', 'window', 1560],
    ];

    /**
     * R38 (Jason, 2026-12-03; decisions/0182 Settled 1; ticket #692): every job in JOBS is either ours or an outside service's.
     * INTERNAL jobs act on their event (Dispatcher::wake(job): the next Fast run starts it within the minute; releases_tick also on the
     * ping from git, the verdict and the sync, within seconds); their timer is only the backstop for what no event reached. OUTSIDE
     * jobs call a service we don't run: each is paced inside that service's limit (its cadence and batch), never hammering it, and
     * Dispatcher's back-off sets one aside after two failures in a row. A job listed in neither map is internal and timer-only.
     * kind() reads this; the test tools/scheduler-tests/r38_kinds_test.php holds every JOBS key to one of them.
     */
    public const OUTSIDE = [
        'batch_tick' => ['Anthropic Message Batches', 'one status read per batch', 'looks at 1, 2, 4… minutes up to every 10, for three hours, then stops'],
        'ai_worker' => ['Claude (Anthropic API)', 'the site\'s AI cap, every call counted (R36)', 'each queued job once, within the cap; no retry loop'],
        'files_tick' => ['Cloudflare R2', 'R2\'s request rate', 'a batch a run, every 10 minutes'],
        'guide_finds_tick' => ['our crawler, then web search with Claude', 'the AI cap and the search provider\'s rate', 'names a run, every 15 minutes, crawler first'],
        'guide_live_tick' => ['National Weather Service, AZ 511', 'each service\'s fair-use rate', 'a guide at a time, every 15 minutes, cached until it is stale'],
        'qb_orders_tick' => ['QuickBooks', 'QuickBooks\' per-minute API throttle', 'one read per open order, 3 times an hour; never moves money (R29)'],
        'cart_hold_tick' => ['QuickBooks Payments (Intuit)', 'Intuit\'s request throttle', 'only orders past their window or with a void due, at most 50 a run; a void with no answer again at 1, 2, 5, 15, 60 minutes, then hourly (the CFO\'s 21603), never every run; never moves money in a test (R29)'],
        'qb_probe_tick' => ['QuickBooks Payments\' sandbox (Intuit)', 'Intuit\'s sandbox request throttle', 'about 30 calls one after another, once per asking record and one ask a run (#2415); the sandbox only, never production (R29)'],
        'services_tick' => ['Railway, GitHub (the sync)', 'each service\'s API rate', 'a look 3 times an hour, only while watching is switched on'],
        'heritage_tick' => ['Library of Congress', 'its public API\'s rate', 'a place at a time, 3 times an hour'],
        'mail_sync' => ['mailboxes (IMAP, POP, Microsoft Graph)', 'each provider\'s connection and request limits', 'one connection per mailbox every 5 minutes; a refused password stops that mailbox until Reconnect'],
        'ses_setup_tick' => ['Amazon SES, DNS through the cPanel API', 'AWS\'s and cPanel\'s API rates', 'a step per run, every 15 minutes, and nothing once set up'],
        'domains_tick' => ['DNS and certificate checks, the registrar', 'DNS\'s and the registrar\'s rate', 'waiting domains each run (15 minutes), live ones once a day'],
        'billing_tick' => ['the card processor', 'its API rate', 'once a day, each due plan once; a declined card retried on its own schedule, never in a loop'],
        'region_tick' => ['DB-IP\'s free country file', 'one download a month (CC BY 4.0)', 'daily it only checks, the download once a month'],
        'guide_ondemand_tick' => ['Claude (Anthropic API)', 'the allowance and the AI cap', 'most asked first, within the allowance, every 5 minutes'],
        'journeys_tick' => ['openrouteservice', 'its free tier\'s daily and per-minute limits', 'three guides a run, 4 times an hour; one ask per town, then kept'],
        'supabase_keepalive' => ['Supabase', 'one tiny read', 'once a day'],
        'page_read_tick' => ['Claude (Anthropic API)', 'the AI cap', 'a few pages an hour, only while its switches are on'],
        'vectors_tick' => ['Supabase', 'its free tier', 'a batch an hour, only while its switches are on'],
        'landmark_photos_tick' => ['Wikimedia Commons', 'its API etiquette (low rate, a named client)', '20 an hour, then 15 an hour for cards, never a place twice'],
        'audit_clock_tick' => ['GitHub Actions', 'the API rate and 1,000 dispatches an hour', 'one dispatch when a check\'s hour comes'],
        'notice_digest' => ['Amazon SES', 'SES\'s send rate and the account\'s quota', 'once a day, each person once every 7 days'],
        'vault_digest_tick' => ['Amazon SES', 'SES\'s send rate and the account\'s quota', 'hourly, only when something happened'],
        'preflight_tick' => ['every connected service (read-only tests)', 'each service\'s rate', 'nightly, and within 15 minutes of a .env change, one test per service'],
    ];

    /** The event that starts an internal job at once (R38). Others have Dispatcher::wake(job) and their timer as the backstop. */
    public const EVENTS = [
        'support_tick' => 'each status change acts at once in SupportQueue::apply (a closed ticket resumes the tickets waiting on it in the same call; a reply is delivered or held in the same call); the clock only does what time alone changes (a status past its time allowed, 2 and 7 days, a date, a held email\'s growing wait), so its 5 minutes is the schedule itself',
        'releases_tick' => 'a build landing in git, a verdict on main and a 3-way sync each ping /api/releases-pull.php, which takes, advances and byte-checks within seconds (a ping under a minute after the last still advances, #692)',
        'queue_drain_tick' => 'a ticket reaching Planning or Ready to Run (decisions/0182 Settled 1); the 5 minutes is the backstop',
        'team_tick' => 'a ticket moving to a role (decisions/0182 Settled 1); the 5 minutes is the backstop',
        'staging_scope_tick' => 'a verify waiting on the nightly pass (Dispatcher::askScoped)',
        'team_vet_tick' => 'a verify waiting on the Team\'s daily test (Dispatcher::askStandIn)',
        'staging_carry_tick' => 'a staging refresh being started',
        'staging_publish_tick' => 'a Publish of staging being started',
        'system_start_tick' => 'Start the system being pressed',
    ];

    /** 'outside' for a job that calls a service we don't run, else 'internal' (R38). */
    public static function kind(string $job): string { return isset(self::OUTSIDE[$job]) ? 'outside' : 'internal'; }

    /** For an outside job [service, limit, pacing]; for an internal one [event or '' (timer is the backstop)]. */
    public static function pacing(string $job): array { return self::OUTSIDE[$job] ?? [self::EVENTS[$job] ?? '']; }

    /** Jobs that set themselves up in cPanel (sync()), on their usual schedule, with no one opening cPanel (Jason, 2026-10-28):
     *  every new job goes here. One removed on the Scheduled tasks page stays removed. */
    public const AUTO = ['control_tick', 'batch_tick', 'founder_mail_tick', 'queue_drain_tick', 'team_tick', 'team_audit_tick', 'moments_tick', 'earned_storage_tick', 'guide_ondemand_tick', 'journeys_tick', 'landmark_photos_tick', 'like_watch_tick', 'guest_tick', 'region_tick', 'work_orders_tick', 'pay_wait_tick', 'cart_hold_tick', 'got_it_tick', 'qb_orders_tick', 'guide_finds_tick', 'guide_live_tick', 'listings_tick', 'services_tick', 'heritage_tick', 'takedowns_tick', 'daily_report', 'ladder_report', 'market_tick', 'notice_digest', 'notify_release', 'support_tick', 'listing_messages_tick', 'mail_sync', 'mail_keep', 'pulse_followup', 'booking_remind', 'ses_setup_tick', 'domains_tick', 'staging_carry_tick', 'staging_push_tick', 'staging_night_tick', 'staging_scope_tick', 'team_vet_tick', 'qb_probe_tick', 'staging_publish_tick', 'releases_tick', 'vault_digest_tick', 'audit_clock_tick', 'system_start_tick', 'frontier_tick', 'preflight_tick', 'files_tick', 'sales_tick', 'billing_tick', 'dispatch_fast', 'dispatch_routine', 'dispatch_heavy', 'scheduler_call'];

    /** Jobs whose pace a decision sets, kept at their preset by keepPace() (decisions/0182 Settled 1: the Team's backstop every 5 minutes;
     *  #628, Jason 2026-12-09 "cut out anything that waits"). The cause it fixes: sync() only ever added a missing line and never
     *  re-timed one, so live's lines kept an old spread (team_tick and queue_drain_tick read every 24 minutes, live read of Scheduled tasks
     *  2026-12-09 22:40 UTC) while JOBS said '5min'. A person's Change on the Scheduled tasks page stands (job_setup 'changed'), and
     *  a Remove stays removed. */
    /** Jobs whose cron line is held at its pace whatever job_setup says, and put back when it is missing (#614, #1324, #1382): a line
     *  that drifted (founder_mail_tick read every 16 minutes, last ran 6 days before) or was taken out stopped Tier 5 briefs, held email and vendor
     *  reminders for days, and a 'changed' or 'removed' mark kept keepPace() from ever correcting it. Put-backs are logged on the Control board. */
    public const CRITICAL = ['founder_mail_tick', 'notify_release', 'work_orders_tick', 'scheduler_call', 'cart_hold_tick'];   // cart_hold_tick (#58): a left order's card hold ends within a minute of its window   // scheduler_call (#20480): its line read every 15 minutes, not every minute, and nothing put it back
    public const PACED = ['team_tick', 'queue_drain_tick', 'qb_orders_tick', 'services_tick', 'heritage_tick', 'listing_messages_tick', 'journeys_tick', 'landmark_photos_tick', 'like_watch_tick', 'moments_tick', 'vault_digest_tick', 'audit_clock_tick', 'frontier_tick', 'founder_mail_tick', 'notify_release', 'work_orders_tick', 'scheduler_call', 'cart_hold_tick'];

    /** Tests only: fn(string $fn, array $args): array stands in for cPanel's Cron module (listcron, add_line, edit_line, remove_line). */
    public static $cpanel = null;

    /** One call to cPanel's Cron module (or the tests' stand-in). */
    private static function cron(string $fn, array $args = [])
    {
        return self::$cpanel !== null ? (self::$cpanel)($fn, $args) : CPanel::api2('Cron', $fn, $args);
    }

    private static function cpanelReady(): bool { return self::$cpanel !== null || CPanel::ready(); }

    /** Schedules to choose from: key => [label, minute, hour, day, month, weekday]. */
    public const PRESETS = [
        'minute' => ['Every minute', '*', '*', '*', '*', '*'],
        '5min' => ['Every 5 minutes', '*/5', '*', '*', '*', '*'],
        '10min' => ['Every 10 minutes', '*/10', '*', '*', '*', '*'],
        '15min' => ['Every 15 minutes', '*/15', '*', '*', '*', '*'],
        'hourly' => ['Every hour (at :17)', '17', '*', '*', '*', '*'],
        'hourly2' => ['Every hour (at :02)', '2', '*', '*', '*', '*'],
        'hourly3' => ['Every hour (at :07)', '7', '*', '*', '*', '*'],
        'hourly4' => ['Every hour (at :27)', '27', '*', '*', '*', '*'],
        'hourly5' => ['Every hour (at :37)', '37', '*', '*', '*', '*'],
        'hourly6' => ['Every hour (at :47)', '47', '*', '*', '*', '*'],
        'hourly7' => ['Every hour (at :52)', '52', '*', '*', '*', '*'],
        '6hours' => ['Every 6 hours', '17', '*/6', '*', '*', '*'],
        'daily' => ['Every day at 6:13 am', '13', '6', '*', '*', '*'],
        'nightly' => ['Every night at 2:13 am', '13', '2', '*', '*', '*'],
        'weekly' => ['Every Sunday at 3:13 am', '13', '3', '*', '*', '0'],
        'window' => ['Every 10 minutes from 1 to 5 am', '*/10', '1-4', '*', '*', '*'],
    ];

    public static function ensure(PDO $pdo): void
    {
        AdminTables::make($pdo, ['job_runs' => '(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, job VARCHAR(40) NOT NULL, started_at DATETIME NOT NULL,
            finished_at DATETIME DEFAULT NULL, ok TINYINT(1) DEFAULT NULL, note VARCHAR(255) NOT NULL DEFAULT \'\', KEY idx_job_runs (job, id))',
            'job_setup' => '(job VARCHAR(40) NOT NULL PRIMARY KEY, state VARCHAR(10) NOT NULL, at DATETIME NOT NULL)']);
    }

    // ---- a script's own run --------------------------------------------------------------------------------------------

    /** Called at the top of a scheduled script: records the run, and at the end whether it finished and what it said. */
    public static function run(string $job): void
    {
        try {
            $pdo = Database::connection();
            self::ensure($pdo);
            $pdo->prepare('INSERT INTO ' . Database::t('job_runs') . ' (job, started_at) VALUES (?, NOW())')->execute([$job]);
            $id = (int) $pdo->lastInsertId();
            if (random_int(1, 50) === 1) $pdo->prepare('DELETE FROM ' . Database::t('job_runs') . ' WHERE job = ? AND started_at < NOW() - INTERVAL 14 DAY')->execute([$job]);
        } catch (Throwable $e) { error_log('scheduler: ' . $e->getMessage()); self::missed($job, $e->getMessage()); return; }   // the job still runs, unrecorded: its miss is kept for the health report
        try { self::sync($pdo); } catch (Throwable $e) { error_log('scheduler sync: ' . $e->getMessage()); }   // any running job sets up new ones (hourly at most)
        if (in_array($job, self::PACED, true)) { try { self::keepPace($pdo, $job); } catch (Throwable $e) { error_log('scheduler pace: ' . $e->getMessage()); } }   // its own run puts its line at its pace (one read once it's there)
        ob_start();
        register_shutdown_function(function () use ($pdo, $id) {
            $out = (string) ob_get_clean();
            echo $out;
            $e = error_get_last();
            $bad = $e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
            $lines = array_values(array_filter(array_map('trim', explode("\n", $out))));
            $note = $bad ? 'Stopped: ' . $e['message'] : (string) end($lines);
            try { $pdo->prepare('UPDATE ' . Database::t('job_runs') . ' SET finished_at = NOW(), ok = ?, note = ? WHERE id = ?')->execute([$bad ? 0 : 1, mb_substr($note, 0, 255), $id]); } catch (Throwable) {}
        });
        // a job that gathers or creates content skips while automation is paused, or all its workflows are (System
        // Configuration → Automation; Jason, 2026-11-14): recorded as a run that worked and said why, never a failure
        try {
            require_once __DIR__ . '/Automation.php';
            if (($w = Automation::job($pdo, $job)) !== null) { echo 'Paused: ' . $w . "\n"; exit(0); }
        } catch (Throwable $e) { error_log('scheduler automation: ' . $e->getMessage()); }
    }

    /** Where a start that couldn't be recorded is kept (the server's own folder, never synced): the database refused it. */
    public static function missFile(): string { return __DIR__ . '/../storage/scheduler-missed.json'; }

    /**
     * A start the database refused (2026-11-23: some jobs didn't start on a minute when others did; "Too many connections"
     * is the usual cause on shared hosting): kept, the last 200, for /api/health.php's jobs section, so the daily report
     * shows it without anyone reading the server's error log. Never throws.
     */
    public static function missed(string $job, string $why): void
    {
        try {
            $f = self::missFile(); if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true);
            $h = @fopen($f, 'c+'); if (!$h) return;
            if (flock($h, LOCK_EX)) {
                $all = json_decode((string) stream_get_contents($h), true); if (!is_array($all)) $all = [];
                $all[] = ['job' => $job, 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'why' => mb_substr(preg_replace('/\s+/', ' ', $why), 0, 160)];
                $all = array_slice($all, -200);
                ftruncate($h, 0); rewind($h); fwrite($h, json_encode($all, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); fflush($h); flock($h, LOCK_UN);
            }
            fclose($h);
        } catch (Throwable $x) {}
    }

    /** The starts the database refused: [[job, at (UTC), why]], oldest first. */
    public static function misses(): array
    {
        $all = @json_decode((string) @file_get_contents(self::missFile()), true);
        return is_array($all) ? $all : [];
    }

    /** The last run of each job: job => row. */
    public static function lastRuns(PDO $pdo): array
    {
        self::ensure($pdo);
        $out = [];
        foreach (array_keys(self::JOBS) as $j) {
            $st = $pdo->prepare('SELECT * FROM ' . Database::t('job_runs') . ' WHERE job = ? ORDER BY id DESC LIMIT 1'); $st->execute([$j]);
            if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $f = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ? AND ok = 0 AND started_at > NOW() - INTERVAL 1 DAY'); $f->execute([$j]);
                $r['fails_today'] = (int) $f->fetchColumn();
                $out[$j] = $r;
            }
        }
        return $out;
    }

    // ---- the cron jobs in cPanel ---------------------------------------------------------------------------------------

    /** Every cron line in cPanel: [line, linekey, minute, hour, day, month, weekday, command]. */
    public static function cronLines(): array
    {
        $out = [];
        foreach (self::cron('listcron') as $r) {
            if (!is_array($r) || !isset($r['command'])) continue;   // the list ends with a count
            $out[] = ['line' => (int) ($r['line'] ?? 0), 'linekey' => (string) ($r['linekey'] ?? ''), 'minute' => (string) $r['minute'], 'hour' => (string) $r['hour'], 'day' => (string) $r['day'],
                'month' => (string) $r['month'], 'weekday' => (string) $r['weekday'], 'command' => (string) $r['command']];
        }
        return $out;
    }

    /** Which cron line runs a job (null when none). */
    public static function lineFor(array $lines, string $job, bool $staging = false): ?array
    {
        foreach ($lines as $l) if (str_contains($l['command'], 'app/scripts/' . $job . '.php') && self::isStagingLine($l) === $staging) return $l;
        return null;
    }

    /** Is this one of staging's own copies (its scripts are in staging's folder)? Live's page and sync() never touch those. */
    public static function isStagingLine(array $l): bool { return str_contains((string) $l['command'], '/staging.trvgo.us/'); }

    // ---- staging's own copies of the jobs (decisions/0165 §1) -----------------------------------------------------------

    /** Jobs that only talk to the outside world, or run staging itself: never copied to staging. */
    /** Jobs that log a run only when they have work (a staging refresh going, live's changes to push, a release waiting):
     *  long quiet isn't a fault, so the site audit doesn't count their silence (Site health D03, 2026-11-18). */
    public const QUIET = ['staging_carry_tick', 'staging_scope_tick' /* logs only when a verify asks a scoped pass (#372) */, 'team_vet_tick' /* logs only when a verify asks the Team's test at once (#2110) */, 'qb_probe_tick' /* logs only when a ticket record asks QuickBooks' sandbox check (#2415) */, 'staging_push_tick', 'releases_tick', 'system_start_tick' /* logs only while Start the system is going (its script: "does nothing (and logs nothing) until the button is pressed"); 2026-11-20, Automation read "last ran 2 days ago … and is late" */];
    /** Jobs kept in the list but no longer run (their description says why): never late. */
    public const RETIRED = ['staging_tick'];
    public const NOT_ON_STAGING = ['support_tick', 'billing_tick', 'founder_mail_tick', 'batch_tick', 'queue_drain_tick', 'ses_setup_tick', 'domains_tick', 'audit_clock_tick', 'staging_tick', 'staging_carry_tick', 'staging_push_tick', 'staging_night_tick', 'staging_scope_tick', 'staging_publish_tick', 'releases_tick', 'qb_probe_tick'];

    /**
     * Staging's copy of each job, in cron through live's cPanel key (staging has none), pointing at staging's folder: they
     * run on staging's data under the gate. Only while "Staging runs its own jobs" is on (shipped off); off takes them out.
     * $scripts: staging's app/scripts folder. Returns [added, removed].
     */
    public static function syncStaging(bool $on, string $scripts): array
    {
        if (!CPanel::ready()) return [[], []];
        $lines = self::cronLines(); $added = []; $gone = [];
        foreach ($lines as $l) if (self::isStagingLine($l) && (!$on || !preg_match('#app/scripts/([a-z0-9_]+)\.php#', $l['command'], $m) || in_array($m[1], self::NOT_ON_STAGING, true))) {
            CPanel::api2('Cron', 'remove_line', ['line' => $l['line'], 'linekey' => $l['linekey']]);
            if (preg_match('#app/scripts/([a-z0-9_]+)\.php#', $l['command'], $m)) $gone[] = $m[1];
            $lines = self::cronLines();
        }
        if (!$on) return [[], $gone];
        $php = trim((string) getenv('CRON_PHP')) ?: '/usr/local/bin/php';
        foreach ($lines as $l) if (preg_match('#^(\S*php\S*)\s+\S*app/scripts/#', $l['command'], $m)) { $php = $m[1]; break; }
        foreach (self::AUTO as $job) {
            if (in_array($job, self::NOT_ON_STAGING, true) || !isset(self::JOBS[$job]) || !self::lineFor($lines, $job)) continue;   // only what live runs
            if (self::lineFor($lines, $job, true)) continue;
            $live = self::lineFor($lines, $job);
            CPanel::api2('Cron', 'add_line', ['command' => $php . ' ' . rtrim($scripts, '/') . '/' . $job . '.php >/dev/null 2>&1', 'minute' => ($at = self::stagingTime($live))['minute'], 'hour' => $at['hour'], 'day' => $at['day'], 'month' => $at['month'], 'weekday' => $at['weekday']]);
            $added[] = $job;
        }
        return [$added, $gone];
    }

    /** Minutes after live's start that staging's copy of a job starts (decisions/0165 §1: staging never costs live its limits;
     *  2026-11-26, the CEO's ruling: live's 6:13 daily jobs missed their start with staging's copies in the same minute against
     *  the database's 25 connections). */
    public const STAGING_OFFSET = 7;

    /** When staging's copy of a job runs: live's time, STAGING_OFFSET minutes later where live's minute is one number (a minute
     *  past :59 carries into the next hour, and past 23:59 into the next day when no day is set; where a day, month or weekday is
     *  set, or the hour is a list, a range or every N hours, it starts STAGING_OFFSET minutes earlier instead, so it never lands on another day or
     *  hour). A minute that isn't one number (every minute, every N minutes, a list) is kept as live's. */
    public static function stagingTime(array $live): array
    {
        $t = ['minute' => (string) $live['minute'], 'hour' => (string) $live['hour'], 'day' => (string) $live['day'], 'month' => (string) $live['month'], 'weekday' => (string) $live['weekday']];
        if (!preg_match('/^\d{1,2}$/', $t['minute'])) return $t;
        $m = (int) $t['minute'] + self::STAGING_OFFSET;
        if ($m < 60) { $t['minute'] = (string) $m; return $t; }
        $anyDay = $t['day'] === '*' && $t['month'] === '*' && $t['weekday'] === '*';
        if ($t['hour'] === '*') { $t['minute'] = (string) ($m - 60); return $t; }   // every hour: past :59 is the next hour's start
        if (preg_match('/^\d{1,2}$/', $t['hour']) && ((int) $t['hour'] < 23 || $anyDay)) { $t['minute'] = (string) ($m - 60); $t['hour'] = (string) (((int) $t['hour'] + 1) % 24); return $t; }
        $t['minute'] = (string) ((int) $t['minute'] - self::STAGING_OFFSET);   // a list, a range or a set day: earlier, never another day
        return $t;
    }

    /** Staging's copies moved to their time (stagingTime) where they still start with live's: the copies made before the offset,
     *  and a live line changed since. Run by sync(), hourly at most; staging's lines only, live's never touched. */
    public static function offsetStaging(): array
    {
        if (!CPanel::ready()) return [];
        $moved = [];
        foreach (self::cronLines() as $l) {
            if (!self::isStagingLine($l) || !preg_match('#app/scripts/([a-z0-9_]+)\.php#', $l['command'], $mm)) continue;
            $lines = self::cronLines(); $live = self::lineFor($lines, $mm[1]); $cur = self::lineFor($lines, $mm[1], true);
            if (!$live || !$cur) continue;
            $at = self::stagingTime($live);
            if ($cur['minute'] === $at['minute'] && $cur['hour'] === $at['hour'] && $cur['day'] === $at['day'] && $cur['month'] === $at['month'] && $cur['weekday'] === $at['weekday']) continue;
            CPanel::api2('Cron', 'edit_line', ['line' => $cur['line'], 'linekey' => $cur['linekey'], 'command' => $cur['command']] + $at);
            $moved[] = $mm[1];
        }
        return $moved;
    }

    /** The command for a job: PHP (the one our other jobs use, else CRON_PHP, else cPanel's usual), the script, output to nowhere (no email each run). */
    public static function command(string $job, array $lines = []): string
    {
        $php = trim((string) getenv('CRON_PHP')) ?: '/usr/local/bin/php';
        foreach ($lines as $l) if (preg_match('#^(\S*php\S*)\s+\S*app/scripts/#', $l['command'], $m)) { $php = $m[1]; break; }
        $script = (realpath(__DIR__ . '/../scripts') ?: __DIR__ . '/../scripts') . '/' . $job . '.php';
        return $php . ' ' . $script . ' >/dev/null 2>&1';
    }

    /**
     * Sets up the AUTO jobs cPanel doesn't have yet, on their usual schedule, through the cPanel API: at most once an hour
     * unless $now. A job removed on the page (or one we set up and someone took out in cPanel) isn't put back. Returns
     * the jobs it added.
     */
    public static function sync(PDO $pdo, bool $now = false): array
    {
        // once an hour at most, for all of it (the cron gap of 2026-11-23: every job's start, about 40 jobs, ai_worker every
        // minute, ran the five upkeep steps below before this guard, up to 300 listings re-scored each time; a pile-up holds
        // the server's processes and database connections, and the next jobs don't start). The upkeep keeps its batch sizes.
        self::ensure($pdo);
        $t = Database::t('job_setup');
        if (!$now) {
            $st = $pdo->query("SELECT at FROM $t WHERE job = '_sync'"); $last = $st ? $st->fetchColumn() : false;
            if ($last && strtotime((string) $last) > time() - 3600) return [];
        }
        $pdo->prepare("REPLACE INTO $t (job, state, at) VALUES ('_sync', 'ran', NOW())")->execute();
        try { require_once __DIR__ . '/../admin/DataMove.php'; DataMove::home($pdo); } catch (Throwable $x) { error_log('identity home: ' . $x->getMessage()); }   // the identity record lives in main (decisions/0133)
        try { require_once __DIR__ . '/Identity.php'; Identity::backfillIntake($pdo, 50); Identity::backfillListings($pdo, 50); require_once __DIR__ . '/crawler/IntakeStager.php'; IntakeStager::tidySources($pdo); require_once __DIR__ . '/ListingConfidence.php'; ListingConfidence::backfill($pdo, 300); ListingConfidence::stillOpenTick($pdo, 300); } catch (Throwable $x) { error_log('intake identities: ' . $x->getMessage()); }   // sightings from before 2026-11-01 get theirs
        try { require_once __DIR__ . '/DbUpdates.php'; DbUpdates::autoRun($pdo); } catch (Throwable $x) { error_log('db updates: ' . $x->getMessage()); }   // new migration files run themselves, at most once an hour
        try { require_once __DIR__ . '/SchemaUpkeep.php'; if (SchemaUpkeep::scanDue()) SchemaUpkeep::scanUnused($pdo); } catch (Throwable $x) { error_log('unused schema: ' . $x->getMessage()); }   // the monthly check for tables and columns no code uses (decisions/0162)
        if (!self::cpanelReady()) return [];
        try { if ($mv = self::offsetStaging()) error_log('staging jobs moved to live + ' . self::STAGING_OFFSET . ' min: ' . implode(', ', $mv)); } catch (Throwable $x) { error_log('staging job offset: ' . $x->getMessage()); }
        foreach (self::PACED as $pj) { try { self::keepPace($pdo, $pj, true); } catch (Throwable $x) { error_log('scheduler pace ' . $pj . ': ' . $x->getMessage()); } }   // hourly: a paced line that drifted is put back
        try { self::autoSwitch($pdo); } catch (Throwable $x) { error_log('scheduler one call: ' . $x->getMessage()); }   // the one call switches itself on (#1200 r2)
        return self::syncLines($pdo);
    }

    /** Is the one scheduler call running the jobs (Dispatcher's mode 'run', #1200)? */
    public static function oneCall(PDO $pdo): bool
    {
        $st = $pdo->query('SELECT state FROM ' . Database::t('job_setup') . " WHERE job = '_dispatch'");
        return $st && (string) $st->fetchColumn() === 'run';
    }

    /** Is this job run by the one scheduler call once switched over (a classed job, or one of the three class lines)? $own:
     *  the jobs kept on their own line (ownLine()), which it never runs. */
    public static function byOneCall(string $job, array $own = []): bool
    {
        require_once __DIR__ . '/Dispatcher.php';
        if (isset($own[$job])) return false;
        return isset(Dispatcher::CLASS_OF[$job]) || in_array($job, ['dispatch_fast', 'dispatch_routine', 'dispatch_heavy'], true);
    }

    /** Jobs kept on their own cron line at the switch, because check() didn't read them ready (job_setup '_own:<job>'): job =>
     *  why ('unmeasured' or 'too long'). They move to the one call by themselves once check() reads them ready (autoSwitch()). (#1200 r2) */
    public static function ownLine(PDO $pdo): array
    {
        $out = [];
        try { foreach ($pdo->query('SELECT job, state FROM ' . Database::t('job_setup') . " WHERE job LIKE '\\_own:%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) $out[substr((string) $k, 5)] = (string) $v; }
        catch (Throwable $e) { error_log('scheduler own lines: ' . $e->getMessage()); }
        return $out;
    }

    /** sync()'s cron lines: each AUTO job cPanel doesn't have yet. Measuring: a line per job, never the one call; switched over
     *  (#1200): only the one call (put back whenever it's missing), never a per-job line for a job it runs. Returns the jobs added. */
    public static function syncLines(PDO $pdo): array
    {
        $t = Database::t('job_setup'); $one = self::oneCall($pdo); $own = $one ? self::ownLine($pdo) : [];
        $known = $pdo->query("SELECT job, state FROM $t")->fetchAll(PDO::FETCH_KEY_PAIR);
        $lines = self::cronLines(); $added = [];
        foreach (self::AUTO as $job) {
            if (!isset(self::JOBS[$job])) continue;
            if ($job === 'scheduler_call' ? !$one : ($one && self::byOneCall($job, $own))) continue;
            if ($job === 'scheduler_call' && !self::lineFor($lines, $job)) unset($known[$job]);   // the one call is always put back
            if (self::lineFor($lines, $job)) { if (!isset($known[$job])) self::mark($pdo, $job, 'added'); continue; }
            if (isset($known[$job])) {
                // removed (or set up and taken out) by a mark alone, for a job that never ran once: put back (#829)
                if (!($known[$job] === 'removed' && self::neverRan($pdo, $job))) continue;   // otherwise left that way
            }
            $p = self::PRESETS[self::JOBS[$job][2]];
            self::cron('add_line', ['command' => self::command($job, $lines), 'minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5]]);
            self::mark($pdo, $job, 'added'); $added[] = $job;
        }
        return $added;
    }

    // ---- the one scheduler call (#1200; decisions/0183 §9) ---------------------------------------------------------------

    /**
     * Switches to the one scheduler call once Dispatcher::check() reads at least one job ready. Adds the scheduler_call line,
     * sets the dispatcher running ('run'), then removes each per-job line of a ready job it runs (and the three class lines),
     * first saving each line's preset in job_setup ('_cron:<job>') for Undo. A job check() doesn't read ready (not measured, or
     * longer than its class's kill timer) stays off the switch: it keeps its own line ('_own:<job>' = its verdict) and the one
     * call never runs it, until it reads ready (autoSwitch() moves it). Staging's copies and the lines of jobs with no class are
     * left as they are. Returns the jobs whose lines were removed. (#1200 r2: the first release waited for every job, and the
     * switch never came on.)
     */
    public static function toDispatcher(PDO $pdo, string $by = 'a person'): array
    {
        require_once __DIR__ . '/Dispatcher.php';
        if (!self::cpanelReady()) throw new RuntimeException('cPanel isn\'t connected, so the cron lines can\'t be changed from here.');
        $c = Dispatcher::check($pdo);
        $notReady = [];
        foreach ($c['jobs'] as $r) if ($r['verdict'] !== 'ready') $notReady[$r['job']] = $r['verdict'];
        if (count($notReady) >= count($c['jobs'])) throw new RuntimeException('No job is ready for the one scheduler call yet: ' . $c['note']);
        $js = Database::t('job_setup');
        $pdo->exec("DELETE FROM $js WHERE job LIKE '\\_own:%'");
        foreach ($notReady as $job => $why) $pdo->prepare("REPLACE INTO $js (job, state, at) VALUES (?, ?, NOW())")->execute(['_own:' . $job, $why === 'not measured' ? 'unmeasured' : 'too long']);   // state holds 10 characters
        $pdo->prepare("REPLACE INTO $js (job, state, at) VALUES ('_dispatch_auto', 'on', NOW())")->execute();
        if (!self::lineFor(self::cronLines(), 'scheduler_call')) {
            $p = self::PRESETS[self::JOBS['scheduler_call'][2]];
            self::cron('add_line', ['command' => self::command('scheduler_call', self::cronLines()), 'minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5]]);
        }
        self::mark($pdo, 'scheduler_call', 'added');
        Dispatcher::setMode($pdo, 'run');
        $gone = [];
        foreach (array_keys(self::JOBS) as $job) {
            if ($job === 'scheduler_call' || !self::byOneCall($job, $notReady)) continue;
            if (self::takeLine($pdo, $job)) $gone[] = $job;
        }
        self::log($pdo, 'Switched to the one scheduler call (by ' . $by . '): ' . count($gone) . ' cron lines removed (' . implode(', ', $gone) . ')'
            . ($notReady ? '; kept on their own line until they read ready: ' . implode(', ', array_keys($notReady)) : '') . '; Undo puts them back.');
        return $gone;
    }

    /** Removes a job's own line, its preset first saved for Undo ('_cron:<job>'). False when it had none. */
    private static function takeLine(PDO $pdo, string $job): bool
    {
        $l = self::lineFor(self::cronLines(), $job); if (!$l) return false;   // read again each time: cPanel renumbers its lines
        $pdo->prepare('REPLACE INTO ' . Database::t('job_setup') . ' (job, state, at) VALUES (?, ?, NOW())')->execute(['_cron:' . $job, self::presetOf($l) ?: self::JOBS[$job][2]]);
        self::cron('remove_line', ['line' => $l['line'], 'linekey' => $l['linekey']]);
        return true;
    }

    /**
     * The one call switches itself on (decisions/0183 §9 set it; #1200 r2, its verify found the switch still off): hourly from
     * sync(), while measuring, once check() reads a job ready, unless a person's Undo stands ('_dispatch_auto' = 'undone'; the
     * page's Switch clears it). Switched on, a job kept on its own line moves over once check() reads it ready. Returns what it
     * did ('' for nothing).
     */
    public static function autoSwitch(PDO $pdo): string
    {
        require_once __DIR__ . '/Dispatcher.php';
        if (!self::cpanelReady()) return '';
        $js = Database::t('job_setup');
        if (!self::oneCall($pdo)) {
            $st = $pdo->query("SELECT state FROM $js WHERE job = '_dispatch_auto'");
            if ($st && (string) $st->fetchColumn() === 'undone') return '';
            if (!array_filter(Dispatcher::check($pdo)['jobs'], fn ($r) => $r['verdict'] === 'ready')) return '';   // nothing ready yet
            $gone = self::toDispatcher($pdo, 'the scheduler, by itself');
            return 'switched: ' . count($gone) . ' lines removed';
        }
        $own = self::ownLine($pdo); if (!$own) return '';
        $moved = [];
        foreach (Dispatcher::check($pdo)['jobs'] as $r) {
            if (!isset($own[$r['job']]) || $r['verdict'] !== 'ready') continue;
            self::takeLine($pdo, $r['job']);
            $pdo->prepare("DELETE FROM $js WHERE job = ?")->execute(['_own:' . $r['job']]);
            $moved[] = $r['job'];
        }
        if ($moved) self::log($pdo, 'Now run by the one scheduler call, its check reading them ready: ' . implode(', ', $moved) . ' (their own lines removed; Undo puts them back).');
        return $moved ? 'moved: ' . implode(', ', $moved) : '';
    }

    /** Undo of toDispatcher(): measuring again, each saved line put back at its saved preset (one already there is left), the
     *  saved records cleared and the scheduler_call line removed. Returns the jobs whose lines were put back. */
    public static function fromDispatcher(PDO $pdo): array
    {
        require_once __DIR__ . '/Dispatcher.php';
        if (!self::cpanelReady()) throw new RuntimeException('cPanel isn\'t connected, so the cron lines can\'t be changed from here.');
        $js = Database::t('job_setup');
        Dispatcher::setMode($pdo, 'measure');
        $pdo->exec("DELETE FROM $js WHERE job LIKE '\\_own:%'");
        $pdo->prepare("REPLACE INTO $js (job, state, at) VALUES ('_dispatch_auto', 'undone', NOW())")->execute();   // a person's Undo stands: no switching back on by itself
        $back = [];
        foreach ($pdo->query("SELECT job, state FROM $js WHERE job LIKE '\\_cron:%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $preset) {
            $job = substr((string) $k, 6);
            if (isset(self::JOBS[$job]) && !self::lineFor(self::cronLines(), $job)) {
                $p = self::PRESETS[$preset] ?? self::PRESETS[self::JOBS[$job][2]];
                self::cron('add_line', ['command' => self::command($job, self::cronLines()), 'minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5]]);
                $back[] = $job;
            }
            $pdo->prepare("DELETE FROM $js WHERE job = ?")->execute([$k]);
        }
        if ($l = self::lineFor(self::cronLines(), 'scheduler_call')) self::cron('remove_line', ['line' => $l['line'], 'linekey' => $l['linekey']]);
        self::log($pdo, 'Back to a cron line per job (Undo of the one scheduler call): ' . count($back) . ' lines put back (' . implode(', ', $back) . ').');
        return $back;
    }

    /** The board's logbook line for a switch (never throws). */
    private static function log(PDO $pdo, string $msg): void
    {
        try { require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'control', '', 'Scheduled tasks: ' . mb_substr($msg, 0, 900), 'system', 'Scheduler (#1200)'); } catch (Throwable $x) { error_log('scheduler log: ' . $x->getMessage()); }
    }

    /** True when a job has no job_runs row ever and the dispatcher never started it (#829). */
    public static function neverRan(PDO $pdo, string $job): bool
    {
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ?'); $st->execute([$job]);
            if ((int) $st->fetchColumn() > 0) return false;
            try {
                $st = $pdo->prepare('SELECT COALESCE(MAX(last_start), 0) FROM ' . Database::t('dispatch_state') . ' WHERE job = ?'); $st->execute([$job]);
                if ((int) $st->fetchColumn() > 0) return false;
            } catch (Throwable $e) {}   // no dispatch_state table yet: the dispatcher never ran it
            return true;
        } catch (Throwable $e) { return false; }
    }

    private static function mark(PDO $pdo, string $job, string $state): void
    {
        try { self::ensure($pdo); $pdo->prepare('REPLACE INTO ' . Database::t('job_setup') . ' (job, state, at) VALUES (?, ?, NOW())')->execute([$job, $state]); } catch (Throwable $e) { error_log('scheduler mark: ' . $e->getMessage()); }
    }

    public static function add(string $job, string $preset): void
    {
        if (!isset(self::JOBS[$job])) throw new InvalidArgumentException('Not one of our jobs.');
        $p = self::PRESETS[$preset] ?? null; if (!$p) throw new InvalidArgumentException('Choose when it runs.');
        $lines = self::cronLines();
        if (self::lineFor($lines, $job)) throw new InvalidArgumentException('It\'s already set up in cPanel.');
        CPanel::api2('Cron', 'add_line', ['command' => self::command($job, $lines), 'minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5]]);
        self::mark(Database::connection(), $job, 'added');
    }

    public static function change(string $job, string $preset): void
    {
        $p = self::PRESETS[$preset] ?? null; if (!$p) throw new InvalidArgumentException('Choose when it runs.');
        $l = self::lineFor(self::cronLines(), $job); if (!$l) throw new InvalidArgumentException('It isn\'t set up in cPanel yet.');
        CPanel::api2('Cron', 'edit_line', ['line' => $l['line'], 'linekey' => $l['linekey'], 'command' => $l['command'], 'minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5]]);
        if (in_array($job, self::PACED, true)) self::mark(Database::connection(), $job, 'changed');   // a person's pace stands: keepPace() leaves it
    }

    /**
     * A PACED job's live cron line at its JOBS preset (#628). Cheap on a job's own run: once its line is at its pace (job_setup
     * 'paced') it reads nothing more; sync() looks again hourly ($look) and puts back a line that drifted. Leaves alone a line a
     * person changed on the page ('changed') or removed ('removed'), and one not set up (sync() adds it). Waits, saying nothing,
     * while cPanel isn't connected. Returns what it did ('' for nothing), also in the board's logbook.
     */
    public static function keepPace(PDO $pdo, string $job, bool $look = false): string
    {
        if (!in_array($job, self::PACED, true) || !isset(self::JOBS[$job])) return '';
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT state, UNIX_TIMESTAMP(at) FROM ' . Database::t('job_setup') . ' WHERE job = ?'); $st->execute([$job]); $row = $st->fetch(PDO::FETCH_NUM) ?: ['', 0]; $state = (string) $row[0];
        $call = $job === 'scheduler_call';
        if ($call && !$look && $state === 'paced' && (time() - (int) $row[1]) >= 600) $look = true;   // the one call looks at its own line every 10 minutes, not each run (#20480; R38: cPanel is read politely)
        $crit = in_array($job, self::CRITICAL, true);
        if ((!$crit && in_array($state, ['removed', 'changed'], true)) || ($state === 'paced' && !$look)) return '';
        if (self::$cpanel === null && !CPanel::ready()) return '';
        $l = self::lineFor(self::cronLines(), $job);
        if (!$l && $crit && $look && !$call && !self::oneCall($pdo)) {   // the one call's missing line is put back by syncLines(), only once switched over   // a critical job's line is put back when missing (hourly look), unless the one call runs it
            $p = self::PRESETS[self::JOBS[$job][2]];
            self::cron('add_line', ['command' => self::command($job, self::cronLines()), 'minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5]]);
            self::mark($pdo, $job, 'paced');
            $msg = self::JOBS[$job][0] . ' (' . $job . '): its cron line was missing, put back ' . strtolower($p[0]) . ' (#614, #1324, #1382).';
            try { require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'control', '', 'Scheduled tasks: ' . $msg, 'system', 'Scheduler::keepPace (#614)'); } catch (Throwable $x) { error_log('scheduler pace log: ' . $x->getMessage()); }
            return $msg;
        }
        if (!$l) return '';
        $want = self::JOBS[$job][2]; $p = self::PRESETS[$want];
        if (self::presetOf($l) === $want) { if ($state !== 'paced' || $call) self::mark($pdo, $job, 'paced'); return ''; }   // the one call's mark carries when it last looked
        $args = ['line' => $l['line'], 'linekey' => $l['linekey'], 'command' => $l['command'], 'minute' => $p[1], 'hour' => $p[2], 'day' => $p[3], 'month' => $p[4], 'weekday' => $p[5]];
        self::$cpanel !== null ? (self::$cpanel)('edit_line', $args) : CPanel::api2('Cron', 'edit_line', $args);
        self::mark($pdo, $job, 'paced');
        $msg = self::JOBS[$job][0] . ' (' . $job . '): its cron line was ' . self::words($l) . ', now ' . strtolower(self::PRESETS[$want][0]) . ' (decisions/0182 Settled 1; #628).';
        try { require_once __DIR__ . '/ControlLog.php'; ControlLog::add($pdo, 'control', '', 'Scheduled tasks: ' . $msg, 'system', 'Scheduler::keepPace (#628)'); } catch (Throwable $x) { error_log('scheduler pace log: ' . $x->getMessage()); }
        if ($call) {   // a drifted one call is a ticket event, never only a log line (#20480): every fast job runs at that line's pace
            try { require_once __DIR__ . '/ControlAlarms.php'; ControlAlarms::raise($pdo, 'scheduler_call_pace', 'job:scheduler_call', 'warning', 'drift', 'The one scheduler call had drifted from every minute', 'Its cron line was ' . self::words($l) . ', so the fast jobs ran at that pace until it was put back.', 'Put back every minute by the scheduler itself; find who or what edited the line in cPanel.'); } catch (Throwable $x) { error_log('scheduler pace alarm: ' . $x->getMessage()); }
        }
        return $msg;
    }

    public static function remove(string $job): void
    {
        $l = self::lineFor(self::cronLines(), $job); if (!$l) throw new InvalidArgumentException('It isn\'t set up in cPanel.');
        CPanel::api2('Cron', 'remove_line', ['line' => $l['line'], 'linekey' => $l['linekey']]);
        self::mark(Database::connection(), $job, 'removed');   // sync() leaves it out from now on
    }

    /** The preset a line matches ('' when it's set to something else). */
    public static function presetOf(array $l): string
    {
        foreach (self::PRESETS as $k => $p) if ([$l['minute'], $l['hour'], $l['day'], $l['month'], $l['weekday']] === array_slice($p, 1)) return $k;
        return '';
    }

    /** A cron schedule in words, as well as can be said. */
    public static function words(array $l): string
    {
        $k = self::presetOf($l);
        return $k !== '' ? self::PRESETS[$k][0] : trim($l['minute'] . ' ' . $l['hour'] . ' ' . $l['day'] . ' ' . $l['month'] . ' ' . $l['weekday']) . ' (cron)';
    }
}
