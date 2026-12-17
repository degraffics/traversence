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
