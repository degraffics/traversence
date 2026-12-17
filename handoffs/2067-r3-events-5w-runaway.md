# #2067 r3: one kick path, one 5W writer, a runaway path guard, review on hold, withdrawn re-send

Builder session_01CXLi5jYuxNibaFXLN8BqnR, 2026-12-17. The CEO's brief: Jason's moves 14096, 14097 and 14102, and the blueprint "A ticket, start to finish" (rules; Steps 9, 12, 14).

## r3a: `wq2067-r3a.zip`, release #707 (Live 17:47:43 UTC, Sync 17:49 b339e4d, all 9 files byte-match), PR #2548

- **One kick path** (`DecidingPm::onChange`). It is reached from `PmCommand::onEvent` (every stage move and every record), from `GaugeTasks` (a close, a
  withdrawal, a batch of queue moves at the end of `fromGit`) and from `DecidingPm::onRecord`'s own events (an answer, "Escalation done", a watch ended,
  a rework, a reopen, claims returned). `resume()` no longer kicks on time: the absence of a change is r4's overdue event (`ExpectedTime::check`). The
  5-minute pass (`PmCommand::backstop`) never kicks (`NO_KICK`). In a web request, later changes ride on the request's first ask (`$coalesce`, with a
  shutdown `flush` when the first kick asked nothing). A command-line job kicks on each change. `kick()` no longer asks a second parallel run for the
  same waiting work: `free = min(slots - going, ids - going)`.
- **One 5W writer** (`QueueDispatch::insertRecord`, `fiveW`). New add-only columns on `control_ticket_sessions`:
  - `who_id`: the role and the session, run or call ("Builder · session_…");
  - `stage` and `stage_s`: the ticket's stage and the seconds into it;
  - `link` and `why_ref`: the rule or decision cited.

  The `role` column keeps the writer's own value, because readers key on `verifier` and `project-manager`. Cost is kept on any record when given, and
  read from an outcome's or result's words. An end's cost is only what its writer gives, since `UsageMeter::costs` counts it as spend. `DecidingPm`
  (note, helpRequest, run questions), `QueueReview` (2 results) and `ExpectedTime` (escalation) no longer insert records themselves.
  `r3_2067_db.php` fails if any file but `QueueDispatch.php` does.
- **Runaway path** (`FlowGuard::pathOf`, `pathStart`, `pathPaused`; 0183 §5). The path is the two frames above `TaskCall::start`. More than
  `guard_path_calls` (20) calls of one kind within `guard_path_minutes` (30) trips `guard:p:<hash>`: one cause ticket in the COO's lane, and only that
  path's calls of that kind are paused. Closing the cause ticket lifts the pause and resets the count (`gpc:<hash>`). `QueueReview::escalationRuns`
  lets the cause ticket's calls run. The 13:26 UTC pattern (88 approve calls in 42 minutes) stops at 21 calls. The ordinary rate (19 calls in 86
  minutes) never trips.
- **Review on hold**: a `release-review` call starts while a session holds the ticket and never takes its place (#682 / #752). A free ticket is
  still taken, so a rework waits for the review (the e2e chain's review r7). Another call's hold still waits.

## r3b: `wq2067-r3b.zip`, release #708 (on staging 18:0x UTC), PR #2550

r3b was held until pm-run 50111505547's claim on `Releases.php` (#193, release #705) ended.
- **No self-review**: `Releases::builders` reads the sessions and runs that named the zip on the ticket ("Being fixed in <zip>") or claimed its files.
  `agentReviews` and `tier4Review` skip those reviewers' records (`isOwn`).
- **Withdrawn re-send** (`Releases::recheckOf`): the same blob, re-sent after its release was withdrawn, is made again as a new release. This happens
  at most twice per blob (`gr:<sha>`), and the release log and the answer both say so.

## Tests

- `tools/deciding-pm-tests/r3_2067_db.php`: 27/27. On the live copy, 16 fail (6 of 22 checks run pass), including the 13:26 pattern.
- `tools/deciding-pm-tests/r3b_2067_db.php`: 6/6. On the live copy, 3 fail.
- `deciding_pm_r3f_db.php` was updated: no time-based kick, and the next change asks. `deciding_pm_r3g_db.php` was updated: turning the PM on is a
  change that kicks.
- Every deciding-pm, queue, queue-dispatch, pipeline-repairs, control-board and release test fails the same checks with and without these zips. The
  e2e chain fails the same 7 checks as the live copy.

## Proven on live, and what's still to see

- **(2) proven**: row 32453 (17:54:55 UTC, a deciding-PM note on #2035) carries `who_id` "project-manager · system", `stage` "confirmation" and
  `stage_s` 16776. Checked with live-read run `rows control_ticket_sessions 32453`.
- **(1) to see**: a "PM run asked (#2035): … on a change on #N: a stage move / a … record / N queue moves applied" line, the first time a change comes
  while no run goes.
- **(3) to see**: no trip at the ordinary rate. Any trip reads "Guard rail: a runaway path of <kind> calls (<path>)" on one cause ticket.
- **(4) to see**: the next release held for review while a session holds its ticket gets "Called a task session (release-review …)" at the hold.
- **(5) to see**: the next unchanged re-send of a withdrawn release shows "the same build as release #N, which was withdrawn: checked again".

## What the system learned

- Running the repo's PHP test folders against a real mirror path is not safe. Some tests write into the app folder they're given (19 lib files in
  the mirror were overwritten). One test (`tools/pause-tests/helpfind.php`, given the wrong arguments) copied a filesystem into `/tmp` until the disk
  filled, and MariaDB stopped. Run tests on a throwaway copy. A sweep that compares fail counts on the build and on live must first check that the
  database is up: with it down, both sides read the same and the sweep says nothing.
- A guard that counts per ticket can't see a path that touches many tickets once each. Runaways are measured where they start (the caller), not where
  they land.
- Making every change a kick showed that `kick()` could ask a second parallel run for the same one waiting ticket. The new events surfaced an old
  over-ask.
- A review call that takes the ticket's session slot can't run while a session holds it. A side call (a review) must not need the slot, but must still
  keep the slot when the ticket is free, because the rework ordering depends on it. The e2e chain caught this.
- A function-level claim by a PM run on the same file (`Releases.php` for #193) is a watched condition. Splitting the release (r3a without that file)
  kept the rest moving.
