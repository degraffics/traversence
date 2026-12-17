# #2035: the deciding PM — the build's record and the next release's hand-off

Ticket #2035 (Jason's rulings of 2026-12-16, queue move 13497, through the CEO). Builder session_01CXLi5hwwzgdM6g2VC6LDJq.

## Release 1 (this build): Part 1, triage — sent as `deciding-pm-2035.zip`, built on Sync: 2026-12-16 15:37 UTC

Site (`app/lib`): `DecidingPm.php` (new: `flip()` on/undo of the stage dispatch's switch `pm_task_calls`, its state kept in
`control_queue_apply` as `pm-2035-N`; `note()` a quiet decision record), `GaugeTasks.php::fromGit` (the `deciding_pm` move, refused
from a task call), `QueueReview.php::apply` (a plan's `notes`: each verdict recorded once per key, counted), `app/ui/faq.md` (staff entry).
Docs repo: `.github/workflows/pm-run.yml` (read → triage (matrix, 2 at once) → the executives' review → one apply), `tools/pm-run/triage.py`,
`pm-task.yml`'s proving-set gate retired (always ok), `queue.py pm 2035 on|undo`, `switch 1126 open|undo` refused, `releases/proving-set.json`
marked retired (kept).

**Live**: release #605, Live 15:49 UTC; Sync 2026-12-16 15:50 UTC, all 4 files byte-match. Merged in main as 7afd3f10f (PR #2357).
`queue.py pm 2035 on` (move 13807) applied on live: "The deciding PM is on (pm-2035-1)". Triage runs (both applied on live, checked
through live-read rows of control_gauge_task_git):
- pm-run 49838208633 (2 batches, move 13809): 57 tickets, 44 do / 5 merge / 7 close / 0 done / 1 tier5, spot-check 5/5, $0.46.
- pm-run 49841708566 (the rest, move 13817): 334 tickets, 235 do / 30 merge / 45 close / 5 done / 19 tier5, spot-check 7/9, $2.92.
  Site: 22 consolidated, 5 done, 12 retired, 281 kept, 334 verdicts recorded (the apply's exemptions kept in-flight and Critical ones open).
- 391 tickets is every ticket the live Work queue table lists open (live-read's queue-review); the ~1,052 of the CEO's 14:15 count include
  tickets outside its open sections (On hold, the proving-set holds #2030 is lifting). A later run (`batches=0`) takes any ticket not yet
  decided, so tickets that come back into the open sections are triaged then.
- Tier 5 for the CEO's Decision Briefs: #1160, #113, #124, #127, #131, #134, #135, #702, #703, #705, #706, #739, #748, #749, #758, #1136,
  #1164, #1169, #1321, #1322 (questions in each run's summary.json).
Undo: `queue.py pm 2035 undo`; each run `queue.py undo-review 2035 triage-2035-<run id>`.

## Release 2 (built): Part 2, delivery — sent as `deciding-pm-2035-r2.zip`, built on Sync: 2026-12-16 16:27 UTC

Builder session_01CXLi5jJQ62XvMtjGv4YzKG. Site: `DecidingPm.php` (`DELIVER`, `delivers()`, `capacity()`, `WAIT`/`AGAIN`, `waiting()`, `resume()`,
`measures()`, `verdictOf()`), `TaskCall.php` (`pmDelivers()`; `onLive` and `onReviewHold` go on for a delivered ticket while `pm_task_calls`
is off), `QueueDispatch.php::drain` (`DecidingPm::resume` beside `resumeDelayed`), `health.php` (`claude_capacity`), `operations-console.php`
(`tv_ops_flow`: "The deciding PM's trial" fold beside Cost per Done), `faq.md`. Docs: `pm-run.yml` (inputs `mode`, `tickets`, `groups`; the
read job's capacity step with `HEALTH_TOKEN` (health.php is locked, 0145 §1); the `deliver` job, max-parallel 1), `triage.py` (`capacity`,
`do-groups`, `deliver-brief`, `result`), tests: `tools/pm-run/test_triage.py` (10), `tools/deciding-pm-tests/deciding_pm_r2_db.php` (22 on
MariaDB), release 1's DB test still 21/21, send.py's e2e chain test passed.

**Live**: release #608, Live 17:01 UTC; Sync 2026-12-16 17:03 UTC, all 6 files byte-match. Docs in main: PRs #2364 (cdebb6049), #2365.
First delivery run: not started by this session (its dispatch waits for an OK in the session's permission prompt); start it with Run
workflow → PM run, mode `deliver`, groups `1` (https://github.com/degraffics/traversence/actions/workflows/pm-run.yml).
Undo: the release's own Undo on the site; a deliver run's plan records stay as History.

Decision recorded (R38): the reviews due on staging and the verifier after Live start on the delivered ticket's own events (agentGate's
hold, the Live and byte check), as task calls, not as jobs waiting inside the run: a job waiting for Live would be a timer.

## Release 3a (built): route by "should use, because", the plan step, no dropped joins — sent as `deciding-pm-2035-r3.zip`, built on Sync: 2026-12-16 17:03 UTC

Builder session_01CXLi5h92xuQr6ZNh1oyPSn, on the CEO's order of release 3. Site: `DecidingPm.php` (`STEPS`, `step()`, `choose()` (pure),
`line()`, `route()`, `capacity()`'s `routes`, `joins()`/`joinDue()`/`lastCall()`, `plans()`, `resume()` runs joins + plans + the waiting
run; `PLAN`, `JOIN`), `TaskCall.php::start` (its lane is the PM's route while the PM is on; "route: X, because Y" in the Called record and
the Delayed wait), `health.php` (`?part=claude_capacity`), `faq.md`. Docs: `pm-run.yml` (the small health part with the token as Bearer and
the HTTP status kept; `triage.py routes` gates the read and records the routes on #2035; the deliver job's build route; the new `plan` job:
one PM call per group on the session route, a "PM plan (#2035): route: batch" record per ticket for the site's scope call, or the wait),
`triage.py` (`route`, `routes`, `planned`, `planning`, `plan_groups`, `plan-brief`, `do-groups --plans`). Tests: `deciding_pm_r3_db.php`
39/39 (MariaDB), r2 22/22, r1 21/21, `test_triage.py` 15. PR #2368, 606163e0e in main.
First deliver run (49854467975, 17:05 UTC): delivered nothing; health.php's full report gave no answer three times (curl -sf hides the
status), so the run recorded a capacity wait (move 13870). Fixed by the part above; start the next deliver run once #r3 is Live.
Not done here: a direct API performer for any step (the chooser knows the route; none is wired, so it is never chosen and the because says
so); the Batch route for triage and the executives' review (their because says "no Batch performer"; the GitHub runner has no API key and
the site has no triage job kind).

## Release 3b (next session): #2031's guard-as-state

1. **#2031's build** (branch `claude/wq2031-one-ticket-per-cause`, 33f3ca4cb; `handoffs/2026-12-16-wq2031-build/` on that branch): a
   guard's trip is a state on its ticket, never a new ticket. Its 8 lib files (BeforeAfter, FlowGuard, GaugeTasks, QueueReview, Releases,
   TeamRunner, TicketGuard (new), staging-tables) and the migration were built on Sync 15:05 UTC: rebuild each changed file's hunks on the
   newest live copies (#605 and #608 changed GaugeTasks.php and QueueReview.php since), run tools/ticket-guard-tests (DB test +
   spawn_paths.py, on that branch) and the e2e chain test (it fails 7 checks on live without any zip: compare), release.json names 2035.
2. TeamRunner's $0 stage steps stay on (the CEO's call); revisit once 3b is live.
3. Read the deliver and plan runs after 3a is live (#2035's records "PM run … routes", "PM plan run …"); fix what they show.

## Release 3b (built): #2031's guard-as-state, sent as `guard-as-state-2035-r3b.zip`, built on Sync: 2026-12-16 17:38 UTC

Builder session_01CXLi5jtiahr1N65ifMy22u. Release 3a's defect came first. The CEO's deliver run 49861950941 got HTTP 401 from
health.php three times because the run's `HEALTH_TOKEN` was empty. pm-run.yml now falls back to CHECK_ACCOUNTS' health_token, as
gauge-requests.mjs and stray-folders.yml do (PR #2370, de2309346).
Site: #2031's build (branch `claude/wq2031-one-ticket-per-cause`), 3-way merged from its base (Sync 15:05 UTC) onto the 17:38 copies with
no conflicts. GaugeTasks::add's guard and QueueReview::escalationRuns' `cause:` runs went onto #605/#608's copies; BeforeAfter, FlowGuard,
Releases, TeamRunner and staging-tables are unchanged on live since. TicketGuard.php and the ticket_guard migration are new, and faq.md has
a staff entry. One change on top of the build: TicketGuard::say writes a quiet record (DecidingPm::note), so the guard's own lines start no
Team step, PM event or task call. TeamRunner's $0 stage steps stay on.
**Live**: release #616 (guard-as-state-2035-r3b4.zip), Live 19:03 UTC; Sync 2026-12-16 19:07 UTC, 8 of 8 lib files byte-match (the migration is live per the release record). It took three sends. #610 was withdrawn because its before look read the Work queue mid-load; fixed in design-rules.mjs, which now waits for aria-busy parts (PR #2374). #612 was withdrawn on a 406 from staging's CSP endpoint, seen only by an after look that waited when the reused before look hadn't. #616 had a fresh before look; faq.md was already live through #613's copy.
PRs #2372, #2374, #2376, #2380. The deliver run after the token fix (49863476884) planned 5 Money tickets ($0.20) and built #199 ($0.79), but its send was blocked on faq.md behind this release; re-run its send now that #616 is live.
Tests: ticket-guard 34/34, spawn_paths, meta-loop 63, guard-tests 4/4, deciding-pm r1 21, r2 22, r3 39, team-flow-db and
team-tier4-data-db (its accept check now expects no review ticket). The e2e chain test fails the same 7 checks as live alone does.

## Release 3c (built): the PM owns Confirmation; a delivery without a release is taken again

Builder session_01CXLi5m7YXoRR89rsJ1iL5J. Site: `DecidingPm.php` (`verifyVerdict()` (pure: "Verify: pass" / "fails" / "waits on: <event>"),
`lastVerifier()`, `condition()`, `liveRelease()`, `owns()`, `byteChecked()`, `confirmOne()`, `confirm()` on the drain via `resume()`,
`onRecord()`, `unconfirm()` through `flip('unconfirm:<id>')`; `CONFIRM`, `CONDITION`, `OPEN_STAGES`, `CONFIRM_PLAN`), `TaskCall::onRecord`
(a verifier's record or a byte check calls `DecidingPm::onRecord`), `TeamRunner::stallFor` (a ticket on its condition is never stalled),
`faq.md` (staff entry "Who closes a ticket once its change is live?"). Docs: `triage.py` (`delivery()`, `retake_by()`: a delivery that
ended question/refused/failed with no release is taken again: at once for send.py's held files or a claim, after its answer otherwise; at
most 3), `pm-run.yml` (on a re-take: the earlier run's claims released, the earlier question answered), `queue.py pm <id> unconfirm`,
the test MariaDB from ECR Public in pm-run and pm-task (Docker Hub 429). Tests: `deciding_pm_r3c_db.php` 41/41, r1 21, r2 22, r3 39,
meta-loop 63, review-pause 13, ticket-guard all pass, `test_triage.py` 18; the e2e chain fails the same 7 as live alone.
**Live**: #622 (deciding-pm-2035-r3c.zip) Live 20:07 UTC, Sync 20:08, 4/4 byte-match; #623 (r3c2: a ticket a session shipped without
moving its stages, as #2029 at Planning) Live 20:26, Sync 20:28, byte-checked by the site. PRs #2390, #2393, #2394, #2396, #2399, #2402.
On live (rows read through live-read, logs deleted): #2029 Done 20:45:04 UTC ("runs-line-2029.zip is live and byte-checked, and its
verifier passed"); #2032 and #2034 carry their conditions ("a real usage hold", "a live batch of 10+ jobs sharing files"); #2030 "not
closed: its verifier found it failing".
Deliver run 49884048086: planned #57, delivered #284 (nav-json-284.zip, #620 Live) without its FAQ entry (faq.md held by #748's zips;
its question is move 14018). #199: re-taken by 49893288187 (answer and plan recorded), stopped on its own earlier run's FounderMail.php
claim (freed by hand, and pm-run now frees it itself); 49900417000 failed twice on Docker Hub's 429; after the ECR fix, deliver run
49902506275 built and sent founder-notices-199.zip ($0.64; release #628 on staging 21:15 UTC). Its reviews and verify start on their own
events; the PM closes it on its verifier's pass.

## Next (3d)

1. **faq.md serialises every release** (0161 §7: add-only, shared): every zip carrying it waits for every other pending one; a builder in
   a run drops its entry (R16) rather than wait (#284). Suggest a change to 0161 §7: an add-only faq.md entry rides as its own file
   (e.g. `app/ui/faq.d/<ticket>.md` merged at read), so entries never block each other. #284's entry is still owed.
2. See #628 (#199) to Live and its verify; then the next deliver run (groups 1), one at a time while any carries faq.md.

## Release 3d (built): Confirmation by records; the FAQ one file per entry; #284's entry

Builder session_01CXLi5h7zhtBojY2UynbWkz, on the CEO's brief of 2026-12-16 ~21:20 UTC.
- **r3d1** (deciding-pm-2035-r3d1.zip, release #629 Live 21:33 UTC, Sync ccb4c0d byte-match; PR #2406): #113 sat at Planning with #617
  live and its verifier's pass (move 14045) because that record says "release #617" in lower case and `DecidingPm::liveRelease` read only
  "Release #N". It now reads the ticket's records in order: its named zip when Live, the release its verifier names (any case), the newest
  Live release whose release.json named it (wqticket). `condition()` holds at any open stage (#747/#748's "waits on"). The PM's done_how
  still matches #186's `QueueTruth::DONE_VERIFIED`. Test `deciding_pm_r3d_db.php` 22/22 (9 fail on the old copy); r1/r2/r3/r3c pass.
- **r3d2** (the FAQ): each of faq.md's 629 entries is its own file, `app/ui/faq/<NNN>-<topic>/<NNNN>-<question>.md` (topic line in
  `topic.md`), put together by `app/ui/faq-source.php` (`tv_faq_markdown`) for faq.php, the admin's find and `AdrCheck::faq`; faq.md keeps
  only its format note, and an entry still added there is read after the files (a question already in a file is skipped). Anchors and
  answers identical (`tools/faq-tests/faq_split_test.php`). New entries: #284's (an admin link that can't open) and "Where do FAQ entries
  go?"; "Who closes a ticket" reworded for r3d1. Docs: `faq_split.py` (split / assemble / new), the zip check blocks a new entry in
  faq.md and counts a question in a live entry file as kept, audit.py and reach.py read the files, send.py refuses a zip over 400 files,
  R16 and the playbook updated, triage.py's brief. "Suggest a change to 0161 §7" recorded on #2035 (move 14064).
  Sent as faq-entries-2035-r3d2.zip (653 files): **not taken** (the site takes at most 400), withdrawn; sent again in two parts:
  r3d2a (#630, the reader + 3 topics, Live 21:55 UTC, Sync db78e4f, 355/355 byte-match) and r3d2b (#631, the other 10 topics + the
  readers, Live 22:11 UTC, Sync ee04794, 298/298 byte-match). https://traversence.com/faq.php shows 631 questions; anchors kept.

## Next (3e)

1. Check #113 closed on live (the drain or its next record; its Done names legal-texts-113b.zip) and #747/#748 show their condition.
2. Start the next deliver run (groups 1): faq.md no longer serialises deliveries once r3d2b is live.

## Release 3e (built): the sketch step by its mockup; a delivered ticket at Planning to Confirmation

Builder session_01CXLi5jtXBEF2QpVdcbL2Go, on the CEO's 3e brief (~22:20 UTC).
- **Item 0, #113's close (live evidence, read through live-read):** r3d1 works. Its confirm ran on #113 at 21:45 UTC
  (control_ticket_sessions 26613): "its verifier passed it (record 26589) and release #617 is Live and byte-checked; it closes once its
  1 open step is confirmed". That step is 151, the Public UI/UX Designers' pre-build "Draw the flow screen by screen … before it's built"
  (TeamRunner::flowFrom, 2026-12-10). Nobody confirms it after the build, though its mockups were recorded. #199 (#628) and #284 (#620)
  had no verifier record. They are delivered tickets left at Planning: GaugeTasks::advance's moves start at Building and a verify call is
  refused before Implementation (#369), so their verify never started. #284 also has the same open sketch step (252); #199 has no step.
- **Site** (`deciding-pm-2035-r3e.zip`, PR #2412): `DecidingPm::sketchSteps` confirms an open pre-build sketch step by the ticket's latest
  mockup record (control_design_reviews), once its release is Live. It isn't used on a step whose confirm asks a Tier 4 review, or when no
  mockup is recorded. It runs in confirmOne and on the move. `deliveredLive` / `advanceDelivered` handle a PM-delivered ticket at Planning
  whose own release went Live after its delivery and is byte-checked (and isn't one part of more): it moves to Confirmation (History,
  note, Undo `queue.py pm <id> unconfirm`, never moved again on that release) and `TaskCall::onLive` starts its verify. This runs on the
  byte check's event (onRecord), with `joins()` as the backstop. The FAQ's "Who closes a ticket" entry is updated.
- **Docs:** `tools/deciding-pm-tests/deciding_pm_r3e_db.php` passes 28/28 on MariaDB (13 fail on the live copy); r1/r2/r3/r3c/r3d pass.
  `live-read.mjs` rows accepts `column=value` (e.g. `task_id=113`: a ticket's steps, which no text search finds). deliveries r3d2a/r3d2b
  are verified live: their stale "pending" records blocked the FAQ file.
- **Item 1, deliver run 49919170511:** it ran cleanly: planned #153 ($0.14) and delivered #185 + #735 as queue-truth-735.zip ($0.55,
  release #632). Each run plans only one group of the 110 tickets still missing scope or Done when (`groups=1`).

What the system learned: a step the system adds "before it's built" needs its own evidence after the build, or it holds the close for
good. The mockup record is that evidence. A run that builds and sends never moves stages, so the stage machine and the verify gate (#369)
must take their cue from the release's Live and byte check, not from a stage a session moved.

**Live**: #633 (deciding-pm-2035-r3e.zip), Live 22:58 UTC; Sync 6ccd41f (22:59 UTC), 2/2 byte-match. PRs #2412 and this hand-off's.
The first drain after Live, at 23:30 UTC (records 26744-26749, read through live-read):
- #113 is **Done**: step 151 was confirmed by design record 2022 (the six mockups), then "legal-texts-113b.zip is live and byte-checked,
  and its verifier passed (record 26589)".
- #284 is at Confirmation: step 252 was confirmed by design record 686, and verify call 284-261216233002 started.
- #199 is at Confirmation: its verify waits for its Done when's daily run and starts at 2026-12-17 21:32 UTC (TaskCall::verifyWait, #13).
Seen on the way: the drain didn't run at 23:00 or 23:15 UTC. The one scheduler call (cron every 15 min) ran out of its fast lane's
budget: team_tick took 40 s and batch_tick was stopped at its 45 s limit ("Fast: Ran 2, 8 to the next run"). So the drain, the backstop
for every PM join and close, waited 45 minutes. Machinery, for the session manager.

## Next (3f)

1. Read #284's verify outcome (call 284-261216233002) and #199's on 2026-12-17 after 21:32 UTC: each closes on its pass.
2. The next deliver run (groups 1) once #632 (queue-truth-735, on staging since 22:40 UTC) is Live.
3. The drain's starvation in the one scheduler call's fast lane, for the session manager (above).

## (kept) The CEO's brief for 3c
### Next release (3c): the deciding PM owns Confirmation for every ticket (the CEO, 2026-12-16 18:59 and 19:17 UTC)

0. **Confirmation owner.** A session can't set Done; only the site's verify call closes a ticket. With `pm_task_calls` off, that call
   runs only for PM-delivered tickets (`TaskCall::pmDelivers`), so a ticket shipped by a session (#2029 now; #2032 and #2034 once their
   events happen) sits in Confirmation for good. The deciding PM closes ANY ticket to Done once it has a live release (Live plus the byte
   check) and a passing verifier record (role verifier, e.g. move 13977). Put it on the drain beside `DecidingPm::joins`, on the events,
   with no timer (R38). A verify that waits on an event is recorded as a condition on the ticket, never as a stall. Tests: happy path,
   no verifier record, a failing verify, a release not yet live, and Undo.
1. TeamRunner's $0 stage steps stay on until #186 shows the queue's true state; then the CEO decides.
2. #199's send: the deliver run's zip lived only on its runner, so deliver run 49882474355 (`tickets=199`) builds it again; read its
   records on #199 and #2035. Then start the next deliver run (groups 1), one at a time: two runs that both carry faq.md block each other.
   **Found:** run 49882474355 skipped #199 as "delivered already". Its first delivery ended on a question, with no release, but the
   delivered mark stays, so no deliver run takes it again and `DecidingPm::joins` only restarts reviews and verifies. Fix in 3c beside
   item 0: a delivery that ended without a release (a question, or send.py blocked) is open to the next deliver run, and its question
   is answered on the event that clears it (here: the blocking zip's Live). Next deliver run (groups 1) dispatched after it.

## Release 3 (the original list, kept)

1. **#2031's build** (branch `claude/wq2031-one-ticket-per-cause`, 33f3ca4cb; `handoffs/2026-12-16-wq2031-build/`): a guard's trip is a
   state on its ticket, never a new ticket. Rebuild its GaugeTasks/QueueReview changes on the live copies (after #608).
2. **The plan step for Do tickets whose scope or Done when is missing** (`do-groups` skips them, said in its `skipped=` line): one PM call
   per group fills them (queue.py goal/done-when/plan) before the builder, or one question.
3. **The Batch lane for pm-run's judging calls** (triage, the executives' review): while `claude_capacity.ok` is false, route them through
   `tools/batch/batch.py` (#2032's lane) instead of waiting; the builder still waits (a session step).
4. TeamRunner's $0 stage steps (gate, stall, sequence) are still on: the CEO decides whether they go off with the delivery run.
5. Read the first deliver runs' results on #2035 and Operations' trial fold; fix what they show.

## Release 2's original brief (kept)

0. **Capacity first (the CEO, 2026-12-16 15:37 UTC, on #2032, Jason's own request):** pm-run.yml's PM and executive calls go through
   the same capacity check as task calls, `UsageMeter::capacityWhy` (the week stop and Claude's own hold), and use #2032's Batch lane
   during a usage hold. Never bypass it. Release 1 doesn't check this: the site doesn't expose `capacityWhy` (health.php's
   `claude_week` carries only the week stop), and `UsageMeter.php`/`TaskCall.php` are claimed by #2032 (session_01CXLi5iLst3anfJEs8iHMJS).
   Build it after #2032 is live, on its live copies, with claims through checkout.py. pm-run's read job asks the site (a read-only
   endpoint or health.php field giving capacityWhy and the Batch lane's state). When held, it routes the calls to the Batch lane, or
   records the wait on #2035 as a state (not a ticket) and starts again on the hold's reset event.
1. **Delivery run** (`pm-run.yml` mode `deliver`): for the Do tickets (their notes `PM triage (#2035): Do — … team: …`), one PM run per
   ticket or group: plan → builder call (the existing apply brief, send.py path unchanged) → Design reviewer call only if `design` →
   Tier 4 call only if `tier4` → verifier after Live and the byte check. All within the run (jobs of one workflow), never queue hand-offs.
   The site may start it with `repository_dispatch pm-run` (TaskCall's dispatch path, AuditClock::askGitHub) on a Do ticket's event.
2. **The trial's measures on Operations, beside sessions'**: triage accuracy (the spot-check's agreed/sampled from each run's
   `summary.json`, and later reversals by Undo), Done on live with a passing verify, cost per Done (the runs' `cost` lines on #2035),
   zero session rescues, time to Done. FlowMeasures.php is the likely home (read it first).
3. **#2031's build** (branch `claude/wq2031-one-ticket-per-cause`, 33f3ca4cb; `handoffs/2026-12-16-wq2031-build/`): a guard's trip is a
   state on its ticket, never a new ticket. Rebuild its GaugeTasks/QueueReview changes on the live copies after this release.
4. TeamRunner's $0 stage steps (gate, stall, sequence) are still on: decide with the CEO whether they go off with the delivery run.

## What the system learned
- A held release needs its reviews found the same way it was held: two readings of "which area" (agentGate's with #374's ticket-tier,
  reviewsDue's without) left #632 held for a review nobody was asked for. One function each (holdArea, tier4Exec) now.
- A release's git record lags its live row: `noteFromCheck` saves the DB only. Read the live row (`live-read.yml` rows site_releases <id>)
  before concluding a release "never got" a step.
- A ticket with several releases bounces back to Confirmation on its earlier Live release, so the next release can't be claimed on it.

- A release carries at most 400 files (Releases::MAX_FILES): a bigger zip passes send.py and the merge, then the site says "not taken". send.py now refuses it; split into parts, each naming the next in "more".
- A verifier's record is free text: read the words it uses in any case ("release #617"), and find a ticket's release by its records (its rel, its release.json's ticket), not one phrase.
- PHP's \\R without /u splits a UTF-8 character at its 0x85 byte: split text by \\r\\n|\\n|\\r when lines are put back together.

- A ticket's stage isn't proof of where its work is: a session can ship a release that names a ticket and never move it (#2029 sat at
  Planning with #604 live and verified). Confirmation reads the evidence (the release's own ticket, its byte check, the verifier's
  record that names it), not the stage alone.
- The History lines say "answered:", "reported a result:" (QueueDispatch::RECORD_KINDS), not the record kind's own word: a reader of
  live-read's history matches the label.
- A delivery's builder claims its files on its runner; when its zip never leaves the runner, the claim outlives it and blocks the
  ticket's own next delivery. A re-take frees them.
- live-read's `rows` with ids ("26560,26561") reads whole rows (bodies), where a search gives only labels.

- `QueueDispatch::record` starts a Team step, a PM event and TaskCall::onRecord on every record: a bulk write of verdicts through it
  would start the very loops being retired, so bulk notes go in quietly (`DecidingPm::note`).
- `TaskCall::start` itself doesn't read the switch; its callers do (`on()`), so the switch is the one off point for every stage call.
- `send.py` puts the mirror back from its own commit after zipping: keep the build's files outside the mirror (the zip folder).
- `health.php` is locked (HEALTH_TOKEN, decisions/0145 §1): a workflow reading it sends `X-Health-Token` from the secret of that name.
- send.py's e2e chain test needs `DB_DATABASE=lv_main` and a running MariaDB beside DB_HOST/DB_USERNAME/DB_PASSWORD; in a cloud session
  `apt-get install mariadb-server` and `mysqld_safe &` give one.
- A workflow's secret that reads as empty in the log (`HEALTH_TOKEN: ` with no `***`) isn't set in this repo: the site's health token
  lives in CHECK_ACCOUNTS (health_token), and every workflow reading health.php falls back to it.
- A guard's own line on a ticket is a quiet record (DecidingPm::note), never QueueDispatch::record: a record is an event that starts the
  ticket's next steps, and a guard line that starts steps can feed the loop it is guarding against.
- The resend fast path reuses the withdrawn release's before look: a change to how the look reads a page (design-rules.mjs) makes before
  and after unequal until a fresh before look is taken (#612). A zip with the same bytes as a withdrawn one is "already in": change release.json.

## Release 3f (built): always on — the PM's runs start on events; the drain's own slot; the session help request; queue truth

Builder session_01CXLi5jMrSpMt5DHWggtSNt, on the CEO's 3f brief (Jason's moves 13497, 13860, 14087: "Have the PM agent always on so it
always moves the queue along"). Agents aren't sessions: the runs are pm-run.yml, site-dispatched; a session is only an escalation.
- **Site** (`pm-always-on-2035-r3f.zip`, PR #2414): `DecidingPm::kick()` asks repository_dispatch pm-run (AuditClock::askGitHub) for the
  next work (`work()`: untriaged open tickets → triage, batches 0; else Do tickets not delivered → deliver, groups 1, triage.py's dispatch
  order) unless a run is queued or running (`AuditClock::active('pm-run.yml')`, GitHub's own list, leaving out the run whose outcome it
  reads; the run state in search_index_state `deciding_pm_run` as the fallback). Events: a run's outcome on #2035 (`onRecord` → `outcome()`),
  a new ticket (`QueueTruth::onNew`), Critical (`QueueTruth::set`), expedite, "Escalation done" (any record). Backstop: `resume()` on the
  drain when no ask or outcome came in PmCommand::BACKSTOP_MINUTES. Capacity short → a WAIT on #2035; `rerun()` asks again once it frees.
  A run that ended with the same work waiting unchanged trips `guard:pm:spin` (FlowGuard, COO lane, one cause ticket) and no run is asked
  for that same work until it changes (no count); the change settles it.
  `liveVerify()`: a release's byte check (ReleaseWatch's outcome record) starts the verify for ANY ticket the release names (moved to
  Confirmation, a session's left-over name cleared, with Undo `queue.py pm <id> unconfirm`); `liveVerifies()` is the drain's backstop,
  one at a time while no PM task call is out. `TaskCall::onLive($pm)`. `helpRequest()`: a PM record "route: session, because …" opens ONE
  help request on the ticket ("Waiting on a session", the CEO's lane), never a ticket; `choose()` names in-run calls `agent`.
  `Dispatcher::FIRST` = queue_drain_tick: it takes Fast's first slot (team_tick 40 s + batch_tick 45 s starved it at 23:00 and 23:15).
  Queue truth: `QueueTruth::condition` reads `rel_live` (the zip Live, or the newest Live release whose release.json named the ticket and
  no named zip still on its way: control-console's tv_cb_wq_records) as "Waiting on its verify", never "going live"; `settle()`: a row
  with the stalled flag is "Stalled", never "In progress", and its chip is dropped. #2033 was already Done on live (23:33 UTC).
- **Docs:** pm-run.yml records an outcome on #2035 when a run takes nothing or its read fails (the chain never stops silently), accepts
  the `agent` route; triage.py route tuple and the deliver brief's escalation line; tests `deciding_pm_r3f_db.php` 38/38 (the four end-to-end
  cases: a run ending starts the next, a capacity wait resumes, a run that changes nothing trips the guard, Live starts its verify),
  r1/r2/r3/r3c/r3d/r3e pass (r3's route words and r3e's "not the PM's" case updated for 3f), dispatch r1 48/48 (the drain first),
  test_triage 18.

**Live**: pm-always-on-2035-r3f.zip, Sync 586cf94 (2026-12-17 00:03 UTC), 7/7 files byte-match the build. PRs #2414 and this
hand-off's. The first run with no person: pm-run 49938532250 (repository_dispatch, 00:09 UTC).

What the system learned: a run posts its outcome while it still runs, so "is a run going" must leave out the run whose outcome it is
reading (AuditClock::active's $except), or the chain stops at its own last outcome. A run that finds nothing must still post an
outcome, or the event chain ends silently. An arrow fn in PHP captures by value: a test's counter read through one never moves.

## Next (3g): the CEO's additions of 2026-12-16 ~23:41–23:50 UTC (Jason's direction, recorded on #2035), in this order
1. **Kick on every ticket change** (Jason): every change to a ticket's stage, status, condition or obstacle (set, cleared or changed) calls
   `DecidingPm::kick`: condition records, holds/unholds, answers, a verifier's or reviewer's verdict, a claim freed, a release state change
   (staged, withdrawn, Live), a capacity hold lifting, a guard trip or clear. Hook the shared writers (QueueDispatch::record,
   GaugeTasks' stage setter, the condition setter, Releases' state), not each caller. 3f already kicks on a run's outcome, a new ticket,
   Critical, expedite and "Escalation done"; QueueDispatch.php and GaugeTasks.php were held by #735 (#632) during 3f.
2. **One overdue-expectation check** (Jason, ~00:09 UTC: "Also the absence of an expected change should as well"; it replaces the
   stopped check below): a ticket whose expected change doesn't come within its expected time (0183's note of 2026-12-12: each stage and
   condition's expected duration and exit event; FlowGuard's per-kind norms, no fixed caps) is a kick for that ticket: no verify after
   Live, no outcome after a run, no staging after a send, no review recorded, a watched condition's event overdue. The PM acts (re-route,
   retry, escalate by tier), recorded as a state on the ticket (guard-as-state, #616), never a new ticket. It runs on the drain's
   backstop slot (the only timer, R38). **Result vs time** (Jason, ~00:10 UTC): each step names its expected result (the ticket's next
   state or record) and its expected time; the kick fires when (a) the time passes without the result, or (b) the step ends without its
   result (a run "done" that changed nothing, Live with no verify verdict, a verify with no verdict, a review call with no record).
   "Result vs time" is recorded per step kind and role. **Where it's shown** (the CEO, 00:15 UTC, recorded on #2035): the System
   Control Board (https://traversence.com/admin/config/control, the menu's "Board"), its "Is it delivering?" view (TV_CB_VIEWS 'deliver'
   in control-console.php): result vs time per step kind and role against 0183's expectations, Done per day, the trial's measures beside
   sessions', guard trips and escalations by lane, each linked to its ticket. Money stays on Costs (tv_ops_flow's cost parts, 0163 §2);
   flow figures tv_ops_flow shows on Costs today move to the Board view, not duplicated. No new admin page; name sections by menu label. It covers the stopped check: **The stopped check (R0)**: an open ticket with no move since its last event, no Tier 5 brief and no watched condition naming the event
   it waits on is a "stopped" fault: the check kicks the PM for it and records it on Operations. The PM never stops on an obstacle: it
   picks a route that clears it (agent, Batch, code, a Tier 3–4 lane, a session help request); the only stop is a Tier 5 Decision Brief.
3. **A Tier 4 "changes" verdict after Done reopens** the ticket into the PM's order, its steps as the Done-when delta (Undo kept); reopen
   #2033 with it (the CFO's review, move 14094: Batch and the site's AI counted together against the Console's $109, the max lowered to
   109, January's figure stated, the stale $50 wording fixed, suggested changes to 0180 and 0183 §4.4).
4. **Every step record carries who** (role plus run or session id), **what** (step and outcome), **where** (link), **when** (the actual
   time) and **why** (rule or ruling), added once in the shared writer (queue.py record / QueueDispatch::record), not per caller.
5. **The audit's path to the PM** (the CEO's check): confirm on live that a Work ticket opened from a confirmed Audit finding
   (GaugeTasks::auditOpen) fires QueueTruth::onNew's kick (it goes through GaugeTasks::add, so it should); that pm-run's triage and
   deliver read Audit-born tickets (work() and triage.py take ticket type 'work' only: Audit tickets needing a Work decision are not
   read); and which of the audit's stage moves were task calls (dead while pm_task_calls is off).

## Release 3g-1 (built): one PM run at a time; a Tier 4 "changes" verdict after Done reopens

Builder session_01CXLi5hpdDrRwxFW4HGQWBJ, on the CEO's 3g list (items 0 and 3; Jason's moves 14097, 14102, 14104; the CFO's 14094).
- **Site** (`deciding-pm-2035-r3g1.zip`, release #635, PR #2418): `DecidingPm::RUN_END` ("PM run <id> ended (#2035)") is a run's only
  end (`outcome()`, the run left out of the active check); a RUN_LINE result (a plan, a group, the read's "nothing to take") is a step:
  `kick()` with the run still counted as going. `kick()` takes `GET_LOCK('deciding_pm_kick')` (two events at once asked two runs).
  `T4_CHANGES` on a Done ticket → `reopen()`: Planning, nobody holding it, `REOPENED` Do verdict (work() counts deliveries after it),
  the verdict's next steps appended to Done when (`changesSteps()`), one reopen per verdict (control_queue_apply act 'reopen');
  Undo `queue.py pm <id> unconfirm`; a verdict recorded before Live: `queue.py pm <id> reopen` (`reopenLatest()`). `liveVerify()` leaves
  a ticket moved back to an open stage since its release's Live by anyone but the PM (#2035 was pulled to Confirmation at ~00:38 UTC on
  3f's release after it was moved back to Building for 3g). FAQ 2900 reworded (the run's end), 2910 new (a "changes" review after Done).
- **Docs:** pm-run.yml's `end` job (needs all jobs, always()); queue.py `pm <id> reopen`; tests `deciding_pm_r3g_db.php` 28/28,
  r3f's two outcome lines now followed by end records (38/38), r3e 28, r3c 41, r3 39, r2 22, r1 21, test_triage 18.
  queue_truth_db's 3 failures are there without this build too (the live copy fails them the same way).

**Live**: release #635 Live 00:56:40 UTC; Sync 5b1790f (2026-12-17 00:58 UTC), 3/3 files byte-match the build. `queue.py pm 2033 reopen`
sent as move 14143 (the CFO's move 14094's verdict).

What the system learned: a workflow whose jobs each post a result has no single "done" moment unless one job says so: a run's end
is its own record, never inferred from the last result seen. A deliberate move back to an open stage after a Live is new work; the
verify backstop must read stage moves since the Live, or it undoes the move on the old release.

## Release 3g-2 item 0 (built): a release held for its reviews is never left with nobody on it

Session session_01CXLi5kGn8st51gbYp1rQ9X, 2026-12-17 01:05–02:00 UTC. Release #636 (`deciding-pm-2035-r3g2.zip`, PR #2420), Live and
byte-checked (sync 7b7e78b). Then #632 (`queue-truth-735.zip`) went Live by itself at 01:47:51 UTC, byte-checked (sync 4742f3e):
its Project Manager Tier 4 review passed at 01:47:48 (a review call the fix started); nothing pushed by hand (move 10357).
- **#632's cause (live reads, `live-read.yml` rows):** its after look passed at 22:43:15 (run 49923256846); `agentGate` then held it
  ("touches ticket-tier": #735 is Tier 3, #374) for the Project Manager's Tier 4 review; `agenthold:632` set, `ba:632` cleared,
  `visitor:632 = []`. Nobody was on that review: `Releases::reviewsDue` read the territory alone (never ticket-tier), so no review
  was due and no release-review call could start; `TaskCall::onReviewHold` refused a ticket the PM hadn't delivered while
  `pm_task_calls` is off; `DecidingPm::joins` looks only at delivered tickets. The git record (`deliveries/releases/…632…json`) stopped
  at 22:40:16 because `Releases::noteFromCheck` writes the DB only; the live row had the hold line.
- **Fix:** `Releases::holdArea` / `tier4Exec` (one reading for rule2, agentGate, tier4Gate, reviewsDue); `TaskCall::pmOn` (the PM owns
  every held release's reviews while on); `DecidingPm::heldReviews` (from `joins`, so the drain's `resume()`): a held release's due
  review with no call going starts, else why not is said on its ticket once a day (JOIN). Tests:
  `tools/deciding-pm-tests/deciding_pm_r3g2_db.php` 17/17; r2's onReviewHold case updated to the new rule; r3–r3g, piece3 ruling1
  unchanged; e2e chain at its live baseline (the same 9 failures without the zip).
- **pm-run 49940076198:** its deliver builder for #47 hit `--max-turns 120` (error_max_turns); already covered: r3c's re-take ran #47
  again in pm-run 49941374887 (00:53 UTC). Not changed.

## Next (3g-2b): items 1 and 4, on #632's live copies (now Live and byte-checked)

**Blocked first by a machinery issue, sent to the CEO:** #2035 can't be taken for a new release. Each of its Live releases advances it
Building → Confirmation again (GaugeTasks::advance on its named, Live release), so `checkout.py claim` and `queue.py release` refuse
("ticket #2035 is at confirmation"). Moves 14169, 14188 (worked once, a window of seconds), 14229 and 14241 moved it back; the export
never showed Building again. Either a fresh ticket for 3g-2b, or advance leaving a ticket a person moved back with a reason.

Design (not built), files `PmCommand.php`, `QueueDispatch.php`, `DecidingPm.php`, `QueueReview.php`, `GaugeTasks.php` (live = #632's):
- Item 1: `PmCommand::onEvent` calls `DecidingPm::kick($pdo, 'a change on #<id>: ' . $why)` after its steer/reconcile, except when
  `$why` is the 5-minute backstop (resume() kicks then). Once per request (a static flag): `fromGit` applies many moves in one request,
  and `kick()` reads GitHub's run list (`AuditClock::active`) — polite outside (R38). In `kick()`, an ask younger than `ASK_GRACE_S`
  with no outcome counts as going before GitHub is asked.
- Item 4: `control_ticket_sessions` gains `who_id`, `link`, `why_ref` (add-only, `ensureRecords`); a pure `QueueDispatch::fiveW()`
  (role from the session's name when not given; who_id from "pm-run N", "session_…", "call …"; link from `$x['link']` or the body's
  first URL; why from `$x['why']` or the body's first R-rule, `decisions/NNNN §`, or "move N"; at from `$x['at']` when it is a real past
  time within 30 days, else UTC_TIMESTAMP()), and one `QueueDispatch::insertRecord()` that `record()`, `DecidingPm::note`,
  `DecidingPm::helpRequest` and QueueReview's two result inserts all use (every writer). `GaugeTasks::fromGit` passes the move's own
  `at` (when it happened, not when the site applied it).

## Next (3g-2 onward): what's left of the 3g list
- **3g-2: items 1 and 4.** Their single hook points are `PmCommand::onEvent` (every record via `QueueDispatch::record`, and every
  stage move via `GaugeTasks::setStage` → `pmEvent`) and `QueueDispatch::record` itself. All three files are in #735's release #632
  (`queue-truth-735.zip`), staged since 22:40 UTC and not Live at 01:00 UTC. Its log stops at "Put on staging; its checks passed",
  and it never got the after look that #634 and #635 got. Build on its live copies once it lands. Item 1: `PmCommand::onEvent` calls
  `DecidingPm::kick($pdo, $why)` (it already skips when nothing waits or a run is going). Releases' state changes and guard trips
  already write records. Item 4: `QueueDispatch::record` adds who/what/where/when/why once, with actual times only.
- **3g-3: item 2, result vs time:** one check on the drain's backstop slot (`DecidingPm::resume` is already called from
  `QueueDispatch` drain line ~292), recorded as a state on the ticket (guard-as-state). Each step's expected result and time come from
  0183's note of 2026-12-12 and FlowGuard's per-kind norms.
- **3g-4: items 5 and 6.** The audit's path is a live read: which of GaugeTasks::auditOpen's stage moves were task calls, dead while
  pm_task_calls is off. Item 6 puts the flow figures on the Board's "Is it delivering?" view (TV_CB_VIEWS 'deliver' in
  control-console.php), moved from tv_ops_flow and not copied. Money stays on Costs. Design review at 1280 and 390.
