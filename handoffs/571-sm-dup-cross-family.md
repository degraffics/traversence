# #571 sm-dup-cross-family (builder record)

Builder: session_01CXLi5k3xT11pe27JioNsbJ (start move 3527). Support ticket #571 (move 3511), the CTO's Tier IV ruling (move 3508) on #565's
finding (move 3503). Built on Sync 2027-01-01 13:39 UTC (f594af6; release #964, #567 sm-diagnosing-late-priority, live: its `clock_started`
line in `SupportQueue::tick` kept). Handover: `releases/handover/sm-dup-cross-family.zip`, sha256 `e4fb596f73d6147635d9aa0d8ae83e83fec3286981c5ac86e87f8b7163cea4f6` (PR #3160). The 0184 §5 note goes in its own PR with the tier4 Go (a handover PR holds only its pair, handoffs and tests).

## The live shape before (live-read.yml, numbers only; runs kept)

| What | Live | Run |
|---|---|---|
| "possible duplicate of" thread lines (the duplicate check's No-go) | 706 | 53142625038 |
| "Answered by code" tasks | 0 | 53141174434 |
| "another finding" in thread words (text search; no Related line exists yet) | 3 | 53142107899 |

## What it does, condition by condition (move 3508)

| Condition | Where | Test (`no_dead_ends.php`) |
|---|---|---|
| (1) System channel only, both families by `SupportSettle::family`; other channels and a System ticket with no key keep today's check | `SupportSettle::crossFamily` | 3508 (1): the split; an Agent ticket (r6 (2)), an Audit, a member's and a keyless System ticket unchanged |
| (2) A cross-family match is a line "Related (another finding): TRV-…" (its own line, after the duplicate line, so `pureDup` still reads the two Diagnostic lines), and the duplicate half is Go | `SupportQueue::diagnose` | 3508 (2): Related named, Go, the Diagnostic Done, no decide task, the next Diagnosing step queued; r6 (2), the stray "#N" and build-job-end-2056 now Related |
| (3) Same-family matches keep today's No-go (naming only them) and #953/#962's merge by code | `diagnose` (the No-go line reads the same-family list) | 3508 (3): a same-family match beside a cross-family one is merged by code, its decide task Done, the other family on the Related line |
| (4) By code in diagnose's duplicate half, tested | as above | the above |
| (5) Undo by reverting; the tick reports `dup_related` | `SupportSettle::relatedCount`, `SupportQueue::tick` | 3508 (5): counted, the tick reports it |

Staff words: the Related line and FAQ `0186-support-related-another-finding.md`; renders at 1280 and 390 in `handoffs/571-dup-cross-family/`
(`dup_shots.php`/`.mjs` extended, 24/24). The 0184 §5 note ("later still") follows in its own PR.

## Tests (live mirror f594af6 with the zip laid over; MariaDB, PHP 8.3; each test on a fresh tree and database)

no_dead_ends 152/152 (145 before, 4 failed: the changed r6 (2) checks and the new section), session_door 124/124 (124/124 before),
settle_by_code 71/71, settle_work 54/54, run_cap 22/22, queue_turn 62/62; every other support-step5 test the same before and after
(build_job_retry and build-job-retry-test are timing-flaky both ways). map_check Go.

## What the system learned

- A test harness that shares one database and one tree across a suite leaves files and tables that make later tests fail both before and
  after: each support-step5 test is run on a fresh copy and a fresh database for a before/after comparison.
- The 390 thread folds older lines inside its section: a render must open the thread section before reading a line that isn't among the newest.
