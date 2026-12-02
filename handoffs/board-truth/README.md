# The System Control Board's alerts and gauges, made true (the UI/UX manager, 2026-12-02)

Ticket: "Jason can monitor our work and progress on the System Control Board" (https://traversence.com/admin/config/control),
parts 3 (the alerts) and 4 (the gauges). The Builder has parts 1 (the stuck Pre-flight pop-up) and 2 (the queue's truth).
Read from the board itself once (live-read.yml "board", 2026-12-02 15:05 UTC) and from the health report's snapshot
(`site-audit/results/alarms.json` and `jobs.json`, search-probe.yml at 14:47 UTC). The causes are read on the live mirror at
Sync 14:13 UTC.

## 3. The 23 alerts: 1 trip, 1 waiting, 21 warnings

| # | Alert(s) | Count | Cause | Fix and owner |
|---|---|---|---|---|
| A | "… is late" (`joblate:*`): Services & usage, Email sending setup, Businesses' domains, Site audit clock, the index's upkeep (W0), Find it and guide drafts, Guide weather and roads, Landmark and place photos, Listings pipeline, Moments, Did it arrive?, Payment reminders, Lead scores, Work order reminders | 14 | **Too many jobs start in the same minute.** Each job has its own cPanel cron line, and most share two minutes: `*/15` (every quarter hour) and `17 * * * *` (every hour at :17). Staging's copies keep live's minute when it isn't one number (`Scheduler::stagingTime`, `Scheduler.php:244`), so `*/15` starts twice as many. At 14:45 the two jobs at the head of the line ran (`control_tick`, `releases_tick`) and every other `*/15` job last ran at 14:00. Did it arrive?, Payment reminders, Lead scores and Work order reminders, all at :17, haven't started since Dec 1 15:17 UTC. Nothing was recorded as a miss (`Scheduler::run` writes one when the database refuses; only `staging_push_tick` has misses), so the processes never started: the host's limit on processes at once. The health report shows the strain: 80,215 aborted database connects, 88 of 25 per-user connections at the peak, and "MySQL server has gone away" on staging's push. | **Spread the starts** (backend, Builder/IT; gate 4 "scheduled jobs on time for 7 days"). In `Scheduler`, each job's preset minute is offset by a fixed amount from its name (for example `crc32($job) % 15`). `*/15` becomes a list such as `4,19,34,49`, and `17 * * * *` becomes one minute between 0 and 59. Staging's copies move by `STAGING_OFFSET` for list and step minutes as well. `sync()` re-times the existing lines once (`edit_line`, as `offsetStaging` already does). Test: no minute starts more than about 3 jobs, live and staging together. |
| B | Pre-flight: a run stopped at 0 of 193 (`ops:pf:stopped`) | 1 waiting | The nightly run of Nov 29 was interrupted and waits for Continue or Cancel. | The Builder (part 1). |
| C | Staging: the nightly full pass failed (`job:staging_night_tick`) | 1 | `StagingSync.php:605` joins live's key (`utf8mb4_general_ci` on that table) to `stg_base.k` (`utf8mb4_unicode_ci`): "1267 Illegal mix of collations … for operation '='". | Backend, Builder/IT (staging, 0165). Compare in one collation: `b.k = <keySql> COLLATE utf8mb4_unicode_ci` (and `b.tbl`) in that query and in the "what the base has that live no longer does" query below it. Test: a table with a `general_ci` key on MariaDB. |
| D | foursquare_bulk failed (run #2148): `/api/crawl/loads.php` said 503 | trip | The site was out of processes when W1 posted its batch, the same strain as A. The work went back and the next run retries it. | Clears when its next run succeeds once A is fixed. Owner: Data & Content (W1). If it stays after A, raise W1's retry with back-off on 503. |
| E | overture_bulk failed (run #1290): read timed out | 1 | The same strain as A, or Overture's own slowness. | As D. |
| F | `/api/crawl/loads` 100 in, 80 accounted for; `/api/crawl/landmarks` 435 in, 413; `/api/crawl/places` 1 in, 0; `/api/crawl/refresh` 4 in, 5 counted | 4 | Each endpoint's received count and its stored, updated, review and refused counts don't add up. The 503s and timeouts in D and E leave records received but not written. Refresh's "counted more than it received" is a double count. | Data & Content (crawler intake). Each endpoint counts once, after the write commits. One ticket per endpoint after the ADR manager's check. |
| G | 77 sources read regularly outside our region (`w3:offregion`) | 1 | W3 still reads ebi.ac.uk, va.gov, jcis.jp and others every few days. | Data & Content (W3, 0164): pause or drop the out-of-region sources, or accept them with a reason, so the warning stops. |

With A fixed, 14 warnings clear, and D, E and probably F stop recurring: that's 20 of the 23.

## 4. The gauges: "not checked yet" and "No history yet"

The board's 23 runtime gauges all read "not checked yet". The code has a live reading for only two:
`ControlGauges::reading` (`ControlGauges.php:531`) answers `o-told` (trips reach a person) and `o-ir` (Incident Reports
close), and those two show "No trip in the last 24 hours" and "No Incident Report yet" honestly. The other 21 have no
reader, whatever their setup says (14 are marked "probe: true" in `gauges.json`). gauges.py, by its own rule, carries
no readings ("readings are the site's own").

The readings already exist elsewhere. Each gauge needs a reader in `ControlGauges::reading`, in three groups:
1. **From the site's own data** (one release): o-claude, o-places and o-search-cap (each cap's spend against its
   monthly cap), o-renew (billing_tick's last run and its result), o-uptime (the historian's 24-hour uptime, which the
   alarms summary already states as 99%), o-fresh (each copy's last load inside its cadence, from the health report's
   status), o-grow (published listings) and o-complete (listings with an exact map point).
2. **From the checks' results in GitHub**, read the way `gauges.json` is read (cached): o-pages (`rendered.json`),
   o-signin and o-paths (`paths.json`), o-phone (`rendered.json`'s phone rules), o-search (`search-scorecard.json`) and
   o-photos (`photos-shown.json`).
3. **Probes not built yet** (each says "needs a probe" with its date): o-speed, o-near, o-leak, o-pay, o-email and
   o-selfrec.

"No history yet": the trend line is drawn only from stored readings, so it fills in once group 1 and 2 readings are
being taken.
