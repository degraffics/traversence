# #2110: the Team's test tickets run at once for a verify (2026-12-17)

Builder session `session_01CXLi5k42g8UDaWzS3izP4g`. Assigned by the CEO (session_01CXLi5hHQFMD1MvbchdbjAU) on move 17970's finding.

## What was asked

`team_audit_tick` is heavy and had no scoped stand-in in `Dispatcher::STAND_IN`, which held only `staging_night_tick => staging_scope_tick`. So 0183 note 6's run-at-once path (`TaskCall::jobWait`) couldn't run it. The role tests (`TeamVet::runAll`, release #711) waited for staging's Heavy window. The senior CEO's ruling: never wait for a timer.

## What this release does (`team-vet-standin-2110.zip`)

| Behaviour | Source |
|---|---|
| New job `team_vet_tick` (routine, QUIET, '5min', runs on live and on staging). It runs `TeamVet::runAll` only. The findings audit and the corrections' tally stay in the nightly `team_audit_tick`. | decisions/0183 §6 (move 10369, "Confirm runs the job at once"); #372's stand-in pattern (`staging_scope_tick`); move 17970's suggestion |
| `Dispatcher::STAND_IN['team_audit_tick'] = 'team_vet_tick'`, plus `STAND_IN_WHAT` (what each stand-in runs, said in a verify's wait and brief) | the same |
| `Dispatcher::askStandIn($pdo, $job)`: the nightly pass is asked through `askScoped` as before. Any other stand-in is asked as `ask:<job>` in `site_release_settings`, keeping its first moment, and woken. | the same |
| Live's half (`TeamVet::standInLive`) passes the ask to the staging copy's database and wakes `team_vet_tick` there through `StagingSync::pairs`, the way `staging_scope_tick` reaches staging. Once staging answers, it records live's run: `Scoped pass: on the staging copy: Test tickets: N active roles: P passed, F not passed (slugs), U not run, C can't be tested (…)`. That is the run `jobWait` counts. | 0183 §6; R26 (never a dead end): staging not set up, its own jobs off, or no answer within an hour is recorded as `Not run: …` with the way forward |
| Staging's half (`TeamVet::standInStaging`) runs `runAll` signed as "the test run at once (team_vet_tick)". It gets a 30 s budget per run, under the Fast run's 45 s kill timer, and skips roles already tested since the ask. While roles are left, the job wakes itself, so the next Fast run carries on. When none are left, the tally is kept as `done:team_vet_tick` for live. | #2110's runAll (release #711); safe twice: a passed role isn't run again, and a second ask starts a new pass |
| FAQ 0950: a check that needs the results sooner runs the tests at once, and staging's results show on live after its next Publish | R16 |

Releases: #717 (`team-vet-standin-2110.zip`) withdrew itself at the staging check on the Done when's "/admin/config/team shows 'Passed'". Only the tests' run can make that true. #722 (`-2`, with `done_when_live`, no other change) went live at 20:31 UTC and was byte-checked in Sync 20:37. `TaskCall::jobWait` and `standInRuns` still needed one caller change (`askScoped` → `askStandIn`) and their words. #2067 r6b held the change claim, released it and asked that this go as its own follow-up, so it is `team-vet-standin-2110-r2.zip` (built on Sync 20:39). The guarded form in `handoffs/team-vet-standin-2110/taskcall-2110.patch` was the offer to fold it in; r2 carries it unguarded, since #722 is live.

## How team_settings vet:* reach live (asked)

They reach live only at a Publish of staging. `app/lib/staging-tables.php:45` classes `team_settings` as `records`: "catch-up brings live's changes in; Publish merges staging's into live". No other path is set, so none is added here (R3). On live, the counts are in the stand-in's run note (`job_runs`, job `team_vet_tick`), readable with `live-read.yml` `read=rows table=job_runs order_id=team_vet_tick`, and `read=rows table=team_settings order_id=vet:` shows live's copy as of the last Publish.

## Tests

- `tools/team-vet-tests/standin_2110.php <app>` (MariaDB, plus stubs for staging's half). It fails on the live mirror (7 of 7: no stand-in) and passes on the build plus the TaskCall patch (35 of 35).
- `tools/staging-tests/scoped-pass.php`: 33 of 33. Its "heavy job with no stand-in" example moved from `team_audit_tick` to `region_tick`.
- `tools/dispatch-tests/r1–r3`: 48, 26 and 43 passing, the same as on live. `tools/team-vet-tests/runall_stub.php`: PASS.

## What the system learned

- The run-at-once path covered only heavy jobs with a stand-in, and adding a stand-in for a staging-only job needs a live-to-staging hand-off. Live's `jobWait` reads live's `job_runs`, and the staging copy can't write to live. The answer goes through staging's own `site_release_settings` (class `never`, so catch-up never overwrites it), read from live through `StagingSync::pairs`.
- A woken routine job run by the Fast class gets the Fast kill timer (45 s), not Routine's 300 s (`Dispatcher::tick`, `start`). A stand-in that does real work must budget itself and carry on in its next run.
- `jobWait` fires only for a Done when that names a job by its key or title. #2110's Done when named pages only, so no stand-in could be asked from it. Its Done when now names `team_audit_tick`.
- Checkout's change claim on a shared function (`TaskCall::jobWait`) held by a long build blocks a one-line caller change. A guarded patch (`method_exists`) lets either release land first.

## r3 (2026-12-17, Builder `session_01CXLi5ib6Q1gkBncnAetWWy`): the PM verify's two fails at 22:07 UTC (move 18459)

**Live: release #774** (`team-vet-2110-r3-8.zip`, PR #2650), published 08:41 UTC on 2026-12-18 after its release check passed (191 views); its 5 files are byte-identical in Sync 08:44 UTC (bcbb65e). The way there: #732, #735 and #750 withdrew on /admin/crawler-review.php's 40–60 s load, which #2157 fixed (release #760: at most 100 cards a kind; 2,820 sources had drawn 3,400+); #738 withdrew on a staging outage (ticket move 18943); #764 and #767 withdrew on Leaflet's own colours on /directory/, which #2192 stopped counting (PR #2642); #769's look was incomplete because this test reached localhost's socket instead of the check's database (PR #2649). Earlier note: Release #732 (`team-vet-2110-r3.zip`, PR #2592) and its unchanged resend #735 (`-2`, PR #2601) each withdrew themselves on the same block: `/admin/crawler-review.php` timed out at 390 on staging (45 s `page.goto` "load") for the executive and ops-staff. That page loads none of r3's files, and both before looks opened it. Question recorded on #2110 (move 18747); after two withdrawals, the PM decides the next step (blueprint Step 8).

| Fail | Cause found | r3's fix |
|---|---|---|
| (1) team_vet_tick: "Not run: the staging copy didn't answer within 60 minutes" | Staging runs only the cron lines `Scheduler::syncStaging` gave it when "Staging runs its own jobs" was pressed (live's lines of that moment). Its `job_setup` follows live only at a refresh (last 21+ days ago). A job made since, such as `team_vet_tick` (#722), has no line there, so the wake on staging's `dispatch_state` never starts anything. | `TeamVet::runOnStaging`: live's half runs the staging copy's own `app/scripts/team_vet_tick.php` (staging's folder and `.env`) in a clean environment (no `DB_*` from live's `putenv`; marked `TV_STANDIN_CHILD`; 20 s budget; 38 s kill), so the ask is answered in the same run. Staging's switch still governs it. An old ask left on staging is moved to the new moment. A role not passed gets its own ticket (`failTickets`, numbers in the run note). |
| (2) /admin/config/team: no "Test ticket" column the verifier can read | The roles sit in folded layer groups, and a phone's column label is CSS `::before`, not page text. | A `test` column, "Test ticket: Passed / Not passed / Not run yet / none (…)", with the words in the cell. The kit's group `open` flag (admin-kit.js) opens the working layers when the page opens; standby stays folded. Each layer's line adds "Test tickets: P of N passed". On live, `TeamVet::last` reads staging's newer `vet:*` rows read-only (`results()`), so results show before Publish. |

Done when rewritten (move 18557, `--why`) so the verifier can read every clause (#2067 r6b). Named test: `tools/team-vet-tests/standin_2110_r3.php`: 21/21 on the build, 18/21 fail on today's live copy. Its Part C runs the real staging script from live's process and checks that the run lands in staging's database, not live's. `standin_2110.php` 35/35, `scoped-pass` 33/33, `runall_stub` PASS.

### What the system learned

- A job added after "Staging runs its own jobs" was pressed never runs on staging: `syncStaging` snapshots live's cron lines, and nothing adds later ones (staging has no cPanel key, and the one-call switch leaves staging's copies as they are). Any live-to-staging hand-off that waits on staging's scheduler can wait forever. This is now stated in `team_vet_tick.php` and `TeamVet::standInLive`. Suggest a change to decisions/0165 §1: staging's lines are re-synced whenever live's job list changes.
- `Database::loadEnv` `putenv`s live's settings into the process, and a `.env` never overrides a variable already set. A child process started from live inherits them, so a staging script run from live would connect to live's database unless its environment is clean. `runOnStaging` passes an explicit environment, and the test proves it.
- A verifier reading page text never sees a phone's column labels (`td[data-l]::before`) or a folded group's rows. A Done when about per-row words needs the words in the cell and the group open.
- A release check's "Doesn't open now" block on a page the release doesn't load (crawler-review at 390) withdrew this release twice. Whether that page is slow on staging is unproven from a session; it needs a staging read.
- A named test that needs a database must read DB_HOST, DB_USERNAME and DB_PASSWORD from the environment (beforeafter.yml's tests step: 127.0.0.1, tv/tv). On localhost's socket it can't run in the check, the look is incomplete, and the release waits on a person's review.
- A release can be blocked by pages it never touches. reach.py's name match put crawler-review in every admin-kit.js look, and the check judged it on someone else's slowness (an unbounded 2,820-card list) and a third-party map's colours. Each such block got its own ticket and fix (#2157, #2192, and the intake for the release-check fix), not a resend loop.

