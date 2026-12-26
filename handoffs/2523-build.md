# #2523: a support build job's end, as the Batch service reports it, is acted on: re-sent once, then one machinery ticket (built, 2026-12-25)

**Release:** `support-build-retry-2523.zip`, sha256 77be7eff…f2dd (r3: release-send's door asked a ticket at BatchRun::finish's catch, and its fallback is the Work ticket's incident; high_risk and data_reason added), handover PR #2951, built on Sync 04e0394 (14:45 UTC). `app/lib/BatchRun.php`, `SupportRun.php`, `SupportQueue.php`, `ReleaseJob.php`.
Plan `2523-plan.md` (r3); record `2523-release/release.json`. Gates: start (move 22426), ADR Planning GO with conditions (22427), Planning Go (PM, 22422, again for
r3), design notpage (22423), Build Go (Release & QA, 22454), Tier 4 Go (CTO, on the sha). **Live:** merged at 18:58 UTC and carried by Sync 19:01 (d88e6c9). The four files on the mirror are byte-identical to r3's, checked by the builder. The Project Manager recorded it, and #2523 is at Verifying. Claims returned at 19:10. Gates on r3 (77be7eff): Build Go move 22577; Tier 4 Go by the CTO's session.

## What it does
- `BatchRun::finish`: when the service ends a `site:build-rel-st…` batch with nothing to send (errored, expired, canceled, blank), its task is told at once in the
  service's own words (`SupportRun::onBuildAnswer(false, …)`). A succeeded answer goes to ReleaseJob, as before. The status read is the event: the Batch API has no push.
- `SupportRun::buildFailed`: the stop rule. The first failure is re-sent once by code with a new call id. The second stops with its one question and opens ONE
  machinery ticket for the task (`build-job-st<task>`), named once on the thread. A refusal by ReleaseJob, a failed submit and the above all go through it.
- `SupportRun::lostBuilds` (the sweep): the catch-up when an end's event missed its task. It never judges a batch in progress. Nothing is re-sent on a timer.
- `SupportQueue::working()`: holds the clock while the batch is out, up to the service's 24 hours (`BUILD_HOLD_MIN` 1500), so there is no escalation and no decide agent.
  The 0184 §2 note of #2385 (move 21247) already set this. The CTO confirmed no change to §2 is needed.
- The one thread line while it runs: "The build job is running at the Batch service since <time> UTC; …".
- ReleaseJob opens no per-call ticket for a `rel-st` call. Its test_ rule is kept: A5 was not taken (the PM, 14:38).
- Tests: `tools/support-step5-tests/build_job_retry.php` (29), which runs `build_job_finish.php` (4, the real `BatchRun::finish` behind its HTTP and git seams).

## Ticket 6
The fault was not "nothing came back". Call `rel-st581-261225100858` ended at 12:53, after 164 minutes, and its re-send ended at 12:58. ReleaseJob refused both because the
test name lacked `test_`, a name from the PM's task text (support move 348). The PM withdrew #581 and added the build again with `test_markdelivery_migration.php`
(support move 356). **This code did not re-send ticket 6's job:** that job had already ended, been refused and been retried before the code existed, and the new task is the
PM's. How I know: `research/ai-results/site-build-rel-st581-261225100858/cost.json` (`at` 12:53Z) and `…125306/cost.json` (12:58Z), and both answers' `FILE` header for
the test. Ticket 6's next build job is the first to run on this code once it is live. Its thread will say "running at the Batch service since …" while it runs.

## Open
- #581's two per-call machinery tickets (`release-job-2266-rel-st581-…`) stay open for their owner. They were not closed by hand (the PM).
- The CTO's should-fix: `high_risk` and `data_reason` are in release.json since r2.
- Release & QA's condition 2: a row the orphan sweep marks `failed` ("left sending") is re-sent although its first batch may exist at Anthropic: at most about $0.13, and no
  duplicate release, because that batch is never read.
- `batchrun_run_test.php` fails one check on live and on this release alike. It predates this release, and the PM tickets it.
- `Scheduler::JOBS['batch_tick']`'s words ("for three hours … never a retry") are untrue: BatchRun looks hourly past its window. A Work-queue fix, not done here.
- A release job may write a `test_` file over one already on main (DocsRepo): unchanged, noted.
- Claims narrowed at 14:52 UTC to the functions changed (for #2525 and #2529); the DocsRepo claim went with the whole-file release.
- Not run: PHP 8.0, MySQL 5.7, the live site.

## What the system learned
- **Run release-send's own checks before a handover, not only zipcheck.** zipcheck passed r1 and r2. release-send then refused three times, each for something it checks and zipcheck doesn't:
  the note's "built on Sync: <date time> UTC"; a catch that only logs (`rules_check.failure_problems`, which flags the fallback of a fallback too); and a test the
  Done-when names ("build-job-retry-test") with no file of that name. `python3 tools/page-audit/release_send.py preflight` and `failure_problems` on the zip catch them first.
- **A Done-when's test name is a file name.** Name the test file exactly as the Done-when names it, or add a file of that name that runs it.
- **Other builders' claims on the same file block zipcheck even when the functions differ.** When those builds are claims with no zips and other functions,
  `--allow-pending` with their stems lets it pass (Release & QA confirmed it). The handover json's `allow_pending` carries it.
- **Read the answer's files before believing "nothing came back".** `research/ai-results/site-build-<call>/cost.json` has the end time of every build job. Ticket 6's had
  come back twice, and the stall was a refusal at ReleaseJob's door. The brief's premise would have built a timer for a job that had already answered.
- **A path the PM names in a task becomes the release job's path.** ReleaseJob's `test_` rule refused it twice. Name tests `tools/<area>-tests/test_<name>.php` in any build
  task for the site's release job.
- **Every code path that counts "running" must know every call kind.** `working()` and `lostCalls` knew only `st-` calls, so build jobs (`rel-st…`) were neither held nor
  timed out. Grep for `LIKE 'st-%'` when adding a call kind.
- **Act on the outside service's own status, not our clock** (Jason, 2026-12-25). The Batch API has no push. Its status read is the event, and its 24-hour expiry is the only bound.
- **A finding that changes a zip resets every gate on its sha.** Put should-fixes that live in release.json into the next release, and tests (outside the zip) in now.
