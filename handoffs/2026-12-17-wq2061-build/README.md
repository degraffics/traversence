# #2061: the deciding PM proven, functional and reliable — the build's record and the next release's hand-off

Ticket #2061 (the CEO's order, move 14248; #2035's remaining work, Jason's rulings on #2035: moves 13497, 13860, 14087, 14096, 14097,
14102, 14104, 14228). Builder session_01CXLi5mHsPUzcdarjQA4yA8, 2026-12-17. Design carried from `handoffs/2026-12-16-wq2035-build/README.md`
("Next (3g-2b)"). Every release here carries `"ticket": 2061`; from r1 on its `release.json` carries `"more"` (#1126 r5), so a part going
live leaves #2061 at Building with no verify call; the last release goes without `"more"`.

## r0 (Live): a ticket moved back stays where its current work is — `wq2061-r0.zip`, release #637

- `GaugeTasks::move`: a Work ticket moved back to Planning or Building has its earlier release cleared before the move (its History says
  which), as `TaskCall::onVerifyFailed` already did (#1136 r14).
- `GaugeTasks::advance`: a release that went live before the ticket's latest move back into its stage (unhold moves skipped) never moves
  it on (`movedBackSince`, pure `isBackAfter`); a claim's pickup can still name that release. Said once on the ticket (`EARLIER_LIVE`).
- Test: `tools/queue-tests/queue-moved-back-2061.php` 22/22 on MariaDB (11 fail on the old live copy); queue-advance and the deciding PM's
  r1–r3g2 DB tests pass; the e2e chain fails the same 7 checks on the live copy without the zip.
- Live 02:21:34 UTC, Sync 2026-12-17 02:23 UTC (edee482), both files byte-match. PR #2422 (9be1105c8) in main.
- Proven on #2061 itself: its r0 Live took it to Confirmation (it had no `"more"`), its verify 2061-261217022314 failed on the parts still
  to come (move 14297), and the move back (14307) held: Building at the 02:32 export.
- Also: `deliveries/queue-truth-1b.json` closed as withdrawn (its own note said so since Dec 10; it had no release record, so
  `deliveries.py verify` never closed it, and the zip check blocked every GaugeTasks.php zip as "in flight").

## r1 (Live): the rescue counter — `wq2061-r1.zip`, release #639

- `app/lib/Rescues.php` (new): `bySession`/`isRescue` (pure: a Claude Code session's move on a ticket; not a PM run, a task call, site code,
  a ticket's creation or a refused move), `ensure` (add-only `rescue TINYINT NULL` on `control_gauge_task_git`, information_schema guard),
  `mark` (marks every unmarked applied move; the first read marks the whole history), `delivered` (a Done on live or on main, not a review's
  close), `streak` (tickets in a row, newest Done first, with no rescue; the last rescued; rescues in 24 h), `line` (the Board's words).
- `GaugeTasks::fromGit` calls `Rescues::mark` after applying its moves. The System Control Board's Work queue draws `Rescues::line` under
  its reading (`tv_cb_workqueue`). `DecidingPm::measures`' own "Session rescues" (Operations) is unchanged.
- Test: `tools/control-board-tests/rescues-2061.php` 20/20 on MariaDB. PR #2424 (1a2102b3b) in main.
- Live (release #639), Sync 2026-12-17 02:47 UTC (5e0e9e6), all 4 files byte-match; the site's byte check recorded it. With `"more"`
  #2061 stayed at Building (02:46 export), no verify call. Its first Board read marks the whole move history, so the count is honest from
  the start: expect 0 now (sessions touched every recent ticket); it rises only as the PM closes tickets alone.

Hand-off point: both releases Live and synced, claims end with their verified Live (checkout.py), #2061 given back at Building (r2 next).

## r2a (Live): the PM run reads the queue directly, with no browser — `wq2061-r2a.zip`, release #642

Builder session_01CXLi5kNCKFPzUS7ktx7zmh. `website/api/queue-read.php` (HEALTH_TOKEN as health.php; 401 without it, checked on live) answers
the queue export live-read.mjs's `queue-review` made, field for field, from `app/lib/QueueRead.php` (tv_cb_wq_sections, each ticket's row, its
newest 15 History lines, VerifyReads::releases). `pm-run.yml`'s read job uses it once at run start; the browser read (pw-install.sh) runs only
if it fails (`triage.py queue-ok`). Tests: `tools/queue-tests/queue-read-2061.php` 14/14, `test_triage.py`. Live 03:04 UTC, Sync 03:06 UTC,
byte-checked. PR #2428 (760d0c2) in main. Proof still to see: the next PM run's read step logs "queue read directly (queue-read.php)".

## r2b (Live): an agent's question goes at once to its answerer — `wq2061-r2b.zip`, release #644

- Why it stalled: `QueueDispatch::record` starts no step on a `question` record, and TaskCall's answer path (answerOpen/answerSweep) returns
  while the stage dispatch is off, so a PM run's question (#34, #755) or a delivery that ended "question" (#47) went nowhere.
- `DecidingPm::questions` routes the PM runs' open questions on the run's step or end record on #2035 (and in `resume()`, the backstop);
  `deliveryQuestion` records a delivery's "question ·" result as its question. `routeQuestion`/`answererOf`: only a session can do it ->
  a session help request carries it (question closed into it); a Tier 5 ticket -> the Founder's Decision Brief; else an answer call
  (TaskCall approve, answer mode) as the executive the question names (COO …), its Tier 3-4 role for a missing decision (`reviewer()`), or
  the PM itself. Each once ("Question #N goes to …", TaskCall::routed). An answer ("Question #N answered by", an answer record) kicks the PM.
- TaskCall: `openAsked` reads the PM runs' questions (as scope); `answerer($pdo, $t, $q)` takes the question's words.
- Tests: `tools/deciding-pm-tests/questions_2061_db.php` 21/21; r3–r3g2, question-verdict.php, stall-route.php as on the live copy.
  Live 03:18 UTC, Sync 03:19 UTC, byte-checked. PR #2430 (b4f1676) in main.

## r2c (Live): verdicts need evidence — `wq2061-r2c.zip`, release #646

- Site: `DecidingPm::alreadyDone` on a delivery's "already ·" result, the older "refused · already done:", or the plan step's
  "PM plan (#2035): already done —": counted only with a commit, a file:line on the live mirror, a passing test or a live-read row and no
  unproven word (`claimCounts`, `evidence`, `UNPROVEN`); counted -> Confirmation (once per claim, Undo `queue.py pm <id> unconfirm`) and its
  verify call; only the verifier's pass closes it. Not counted -> said on the ticket ("PM claim (#2061): not counted …"), left as it was.
- Tools (on main with it): `triage.py ticket-result` gives each ticket its own status from the group's RESULT (already; failed for an
  unproven claim: "#149 … likely fixed"; partial, the rest appended to its Done when by `pm-run.yml`); `delivery()` never re-takes a counted
  claim; the plan and deliver briefs check for already-done first and state the rule; a triage "done" saying "likely" fails its check.
- Tests: `claims_2061_db.php` 17/17, `test_triage.py` 20/20. PR #2432 (11bac1c) in main. Live 03:31 UTC, Sync 03:33 UTC, byte-checked.

Hand-off point: r2a–r2c Live and synced, claims returned, #2061 given back at Building (r2d next).

## Next (r2 onward): what's left of #2061, each its own small release

Order from the CEO's brief:
2. Stall fixes (split if large):
   - an agent question routes at once to its answerer (the PM, a Tier 3–4 lane, or a session help request) and kicks the PM on the answer.
     Where: questions are `QueueDispatch::record(..., 'question', ...)` (TaskCall.php:1654 from a call's QUESTION line; answers mark
     `answered_at` at QueueDispatch.php:395); tests to start from: `tools/queue-dispatch-tests/question-verdict.php`, `stall-route.php`.
   - "already done" checked at the plan step; a ticket found done goes to the verifier and closes on a pass (#82, #89), never re-taken:
     `DecidingPm::plans()` / `tools/pm-run/triage.py plan-brief`, closing through `DecidingPm`'s verifier close (CONFIRM, DecidingPm.php ~870).
   - a tools-only delivery lands on main and closes on its verify (#81): `GaugeTasks::advance`'s `landedOnMain` / `TaskCall::confirmLanding`.
   - the queue read becomes a direct, token-authenticated JSON read with no browser (today ~5 of a run's ~10 minutes go on `pw-install.sh`):
     `pm-run.yml`'s read job and `tools/page-audit/live-read-queue.mjs`; the health part already reads with `HEALTH_TOKEN` as Bearer (r3).
3. Every ticket change kicks the PM (once per request, never from the backstop) and one `QueueDispatch::insertRecord()` used by every writer
   (who/what/where/when/why): the design is in `handoffs/2026-12-16-wq2035-build/README.md` "Next (3g-2b)" items 1 and 4, unchanged.
4. Result vs time on the backstop slot, recorded as a state on the ticket (Jason's moves 14102, 14104).
5. The audit path: the PM reads Audit tickets that need a Work decision; any audit stage move that was a now-dead task call becomes code or
   a PM step. Also: every failed GitHub workflow run recorded on its ticket or for its lane (Jason turned off GitHub's failure emails).

## What the system learned

- A ticket named a release once and kept it after being moved back, so every read of the queue re-applied the old release's Live
  (fixed in r0). The system path (onVerifyFailed) cleared it; the person and session path didn't: one rule now covers both.
- A multi-release ticket must say `"more"` in each part's `release.json`, or its first part's Live takes it to Confirmation and its verify
  judges parts not built yet (#2061 r0, move 14297). send.py could warn when a ticket's Done when names several items and the zip has no
  `"more"`: a suggestion for the next tooling ticket, not built (R5).
- A stage move sent while a task call holds the ticket (move 14285, during verify 2061-261217022314) didn't take; sent again after the call
  ended (14307) it did. The refusal is only in the site's History, never in git: a session can't see it without a live read.
- A delivery record left "pending" for a week blocks every zip on its files: `deliveries.py verify` closes only what has a release record.

## Next for #2061 r2 (from session_01CXLi5kNCKFPzUS7ktx7zmh's hand-off): r2d, then r2e

**r2d, tools-only landing (#81, #89) and rework (#99/#638)** — found, not built:
- `pm-run.yml` sets `CALL: pm-<run id>-<group>`, but `land.py`'s `call_branch()` only accepts `\d{1,9}-\d{12}` (pm-task.yml's call ids), so
  `land.py --from-call` finds no branch for any PM delivery and prints "Nothing to land". Builders also named branches `pm-task-<ticket>`
  (#82, #89) instead of `pm-task-$CALL`. Fix: `call_branch` accepts `pm-\d+-\d{3}`; `--from-call` also tries `pm-task-<id>` for each of the
  group's tickets (env TICKETS: the plan step's `ids`); land only tools/.github/workers paths (as now).
- Counted Done only on main and verified: after landing, record on each ticket the site's evidence, a `release` record by `system · …`
  starting `DraftCheck::ON_MAIN` ("Landed on main: <sha> …"); `GaugeTasks::advance` already moves a tools-only ticket at Building with that
  record to Confirmation (`landedOnMain`, its in_scope must name tools/ .github/ or workers/), then its verify. The record can't come from
  queue.py (its session isn't `system · …`): add a DecidingPm::onRecord step for a delivery result "… landed on main (<sha>) …" that checks
  `DraftCheck::onMain($sha)` and writes the ON_MAIN record, as `TaskCall::landed()` does for pm-task calls. Then delivery() in triage.py
  must not call a tools-only "done" delivered unless landed (else #81/#89 sit forever as "delivered already").
- Rework: `TaskCall::onRecord` already sends a self-withdrawn release ("Release withdrawn: … Withdrawn by itself: <CHECKS_FAILED> … Back at
  Building") to `afterReview` (an apply call): with the PM on, the rework should come back to the PM as a re-take with the findings (the
  delivery's next brief carries them): check #99's History for what happened to #638 (contrast) first.

**r2e**: #118 (a dated event: "go/no-go Dec 31") as a watched condition on its event, never a delivery (the builder's question of
02:22 says so; triage should give such tickets a `watch` verdict); and the CEO's guards (no re-run without new evidence, claims returned at
every run end, a max-turns run after naming its zip done on its evidence, a help request never silently blocking a verify, dispatch
payloads of 10 properties or fewer, keep queue.py's retry, Jason's own requests first in the order).

## What the system learned (r2a–r2c)

- A record kind can be a dead end: `QueueDispatch::record` starts steps only for outcome/result/answer/decision, so a `question` record
  started nothing. The routing now hangs on the run's own step/end records on #2035, plus the drain's backstop.
- TaskCall's old answer machinery was gated on the stage dispatch's switch; turning the stage dispatch off for the deciding PM silently
  turned off question routing too. Machinery a switch retires needs its still-needed parts moved, not only switched off.
- A builder's free text ("likely fixed", "already done: paths.mjs already has the paths") was taken as a verdict. Claims now need evidence the
  code can see, and a counted claim is only a route to the verifier.
- send.py runs the end-to-end chain test for pipeline files; a session needs DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD set for it
  (a local MariaDB: user tv/tv, database lv_main), or the send is refused before anything is written.

## Claims (Live on main): a claim whose holder's work isn't active is released (Jason's direction, move 14443) — PR #2435

Builder session_01CXLi5i8mNftUWyXhFUMz3d. Tools only (lands on main, no zip).
- `checkout.py holder()`: a blocking claim's holder is not active when its release is Live and byte-checked (the claim's own `release`, or
  a zip its session named on the queue that carries the file: `sent_by`, `delivery_state`), withdrawn or replaced, or its PM run ended
  (`gh_run_state`); active when its release is in flight, its run runs (or can't be read), or a session holds it (it lapses by itself).
- `take(free=…)` (checkout.py claim and send.py) releases inactive holders first, keeps them in `checkouts.json` "freed" with who/what/why,
  and `record_freed()` says it on both tickets ("Claim released (#2061, Jason's move 14443): …"). An active holder's refusal names it as a
  watched condition, and `triage.py delivery()` holds the ticket ("watched: <path> held by …") instead of re-taking it.
- Claims end at every run end: `pm-run.yml` releases each group's claims after land.py and the run's (`checkout.py release-run <id>`) plus
  `release-live` in the end job; `pm-task.yml` releases a call's at its end. `release-live` also frees a claim taken with no `--release`.
- Test: `tools/page-audit/test_claims_2061.py` 13/13. **Proven live:** pm-run 49970395989 released #722's TeamRunner.php claim at 03:49
  (moves 14585 on #160, 14586 on #722: "its release wq722-pageless.zip is Live and byte-checked") and delivered `code-first-160.zip`.

## r2d (Live): tools-only landing for PM deliveries, and rework — `wq2061-r2d.zip` (release #650), PR #2438

Live 04:02:40 UTC, Sync 2026-12-17 04:04 UTC (d9311fe), both files byte-match. Hand-off point: claims and r2d Live, claims returned, #2061 given back at Building (r2e next).

- Why: pm-run.yml's `CALL` is `pm-<run>-<group>` but `land.py`'s `call_branch` took only `<id>-<12 digits>`, and #89's builder used
  `pm-task-89`: "Nothing to land" both times, the branches were never pushed, and the work died with the runner (neither branch exists on
  the remote). Triage then called #81/#89 "delivered". #99's `g99.zip` (release #638) withdrew itself at 02:23 on a contrast finding and
  sat "delivered": TaskCall's apply rework doesn't run for a PM-delivered ticket.
- Tools (on main): `land.py` accepts `pm-\d{6,}-\d{3}`, tries `pm-task-<call>` then `pm-task-<ticket>` (env TICKETS), and outputs
  `line=landed on main with no site release (<sha>, branch …)` (or `not landed on main: …`), which pm-run.yml appends to each ticket's
  result. `triage.py delivery()`: a tools-only done with no landing, or a release withdrawn by its checks, is re-taken (up to RETAKE_MAX),
  the findings in its `retake` (the brief: fix that, send `<zip>-2` with `"replaces"`).
- Site (`wq2061-r2d.zip`): `DecidingPm::onRecord` → `landedOnMain` (TaskCall::landed: the site checks main, records "Landed on main:",
  GaugeTasks::advance takes it to Confirmation and its verify; else "Landing not counted: …" once); a self-withdrawn release on a
  PM-delivered ticket kicks the PM (TaskCall's apply rework skipped for it); `work()` counts both as deliver work again (RETAKE_MAX 3);
  `TaskCall::confirmLanding` reads a PM call id. Test: `tools/deciding-pm-tests/landing_2061_db.php` 18/18; every other deciding-pm DB
  test as on the live copy; the e2e chain fails the same 9 checks without the zip. `test_land.py` 21/21, `test_triage.py` 22/22.
- Live cases to watch: #81 and #89 re-taken and landed (their result line carries "landed on main with no site release"), then the
  "Landed on main" record and their verify; #99 re-taken with the contrast findings and sent as `g99-2.zip` replacing `g99.zip`.

## Next: r2e (repeats), not built — the design

1. **An open, routed question blocks a re-take or re-plan until its answer kicks it.** `triage.py`: `delivery()` already waits on an
   unanswered question; the plan step doesn't (#43: plan 14434 asked, plan 14454 re-asked "still open", 14478 planned anyway). Add to
   `do_groups` (the `plans` list) the same check: a ticket whose newest question line after its last plan has no answer line after it is
   skipped "its question waits for its answer". #43's question did not reach the CFO's lane as an answer call (no `PM task call (43-…)`
   move follows 14434 or 14454; the routing record itself is site-only): check `DecidingPm::answererOf` for a money question naming
   "the amount is the Founder's" (it likely went Tier 5 / Founder brief, or the plan run's question wasn't one `questions()` reads).
2. **Umbrella or dated tickets are a watched condition outside the Do set** (#118; the CEO's hold, move 14480: unhold once this lands).
   Proposed form (no new table): a decision "Watched condition (#2061): <event> (<when>); exits on <event>", ended by "Watch ended (#2061):
   …". `DecidingPm::work()` skips a ticket whose newest such record isn't ended; `QueueRead` exports it as `watch` (the 15-line History
   can drop it); `triage.py do_groups` skips it ("watched: …"). The PM sets it when a delivery's question says the Done when is a dated
   event or an umbrella (`ticket-result` → `watch`), never a re-take. Then: `queue.py record 118 decision --note "Watched condition
   (#2061): the Dec 31 go/no-go against 0181's gates; exits on the CEO's go/no-go record"` and `queue.py unhold 118`.
3. **No re-run without new evidence: escalate once.** Two delivery ends in a row on the same kind (question/refused/failed) with only
   answers between them → not re-taken; one escalation (a question record by the PM, routed by r2b) per ticket.
4. **The CEO's other guards:** a max-turns end after the builder named its zip counts as done (`triage.py result`: a zip named in the
   execution file's text); a help request never blocks a verify (`TaskCall`/`DecidingPm` verify start ignores an open help request);
   dispatch payloads of 10 properties or fewer (`DecidingPm::ask` / `TaskCall::$sender` payloads: GitHub's repository_dispatch limit);
   keep `queue.py`'s retry; Jason's own requests (`asked_by` Jason) first in `order_key`.

## What the system learned (claims, r2d)

- A claim taken without `--release` could never be freed by `release-live`, so a builder's claim outlived its Live release by 4 hours and
  blocked another ticket twice; the claim tool now asks whether the holder's work is still going instead of trusting expiry alone.
- A branch name nobody checks is lost work: the brief said `pm-task-$CALL`, the lander accepted only task-call ids, and a ticket-named
  branch was never looked for. The lander now tries every name the brief or a builder uses, and triage counts tools-only work only on main.
- A rework path gated on another mode's machinery (TaskCall's apply) is silently off when the PM owns the ticket; each owner needs its own.

## r2e: repeats, watched conditions, run 49969130394's defects, the CEO's guards, failed runs — `wq2061-r2e.zip`, PR (tools)

Builder session_01CXLi5iBao6s6GKf3Wf2qvN. Site zip (`"more"`: r3 onward) and tools on main with it.
- Repeats (triage.py): an open question that isn't a builder's holds the next plan until an answer (#43: plans 14434, 14454, 14478);
  two deliveries that ended the same way (question/refused/failed) with no new evidence between (an edit of its words, a plan, a person's
  or session's answer, "Escalation done"; an agent's "already set" is none) are not re-taken: ONE "PM escalation (#2061): …" question,
  routed by r2b; never again (QueueRead's `escalated`). #43's money question now reaches the CFO (DecidingPm::MONEY_Q in answererOf,
  TaskCall::answerer names the CFO even on a Tier 5 ticket); the plan's own Tier 5 approval stays separate.
- Watched conditions: "Watched condition (#2061): <event>; exits on …" / "Watch ended (#2061): …" (DecidingPm::WATCH, WATCH_END):
  work() skips it, condition() shows it, its end kicks the PM; QueueRead exports `watch`. triage.py: a Do ticket whose Done when is a
  go/no-go or N green runs (WATCH_LIKE: #118, #700/#712/#713) or an umbrella with no scope is recorded as one (acts.json, record-acts);
  a delivery whose builder said "not a buildable release" becomes one (`ticket-result` → watch, its act).
- Run 49969130394: a ticket taken by a session or another unended run since the read is left alone (`taken`, from main's moves, in
  do-groups and again in the plan and deliver jobs before any write); each ticket its own verdict (its own question in the run decides;
  a group line about #366 only is no verdict for #637/#1144); delivery needs goal, Done when and scope written (`scoped`, else the plan
  step); a review record (#637) goes to its reviewer lane (REVIEW_NOTE question, routed as a Tier 4 ruling), never a builder.
- The CEO's guards: a max-turns call after send.py sent its zip is done on that evidence (`sent_zip`); a help request never blocks a
  verify (TaskCall::decide); AuditClock::askGitHub refuses a payload over 10 properties with its keys; queue.py's retry kept (tested);
  Jason's own requests first (`order_key`, `jason_asked`). The group's #2035 line carries each ticket's verdict (`group-status`).
- Failed runs: `.github/workflows/run-failures.yml` (workflow_run, every workflow by name; a test checks none is missing) records each
  failed/timed-out/unstarted run once on the ticket its name carries (pm-task's run-name now "pm-task #<ticket> …") or its lane's ticket
  (`tools/pm-run/run_failure.py`).
- Tests: `tools/pm-run/test_r2e_2061.py` 7/7 (the live cases), `test_triage.py` 22/22, `tools/deciding-pm-tests/r2e_2061_db.php` 22/22
  on MariaDB; every other deciding-pm, queue-dispatch and queue test as on the live copy.

### r2e on #2067 (#2061's replacement, the CEO's move 14809): sent as `wq2067-r2e-a.zip`, PR #2444 (ebbf27dfe) in main

- Why #2061 closed at 04:05 UTC (the CEO's finding): r2d's release.json had `"more": true`; Releases::take keeps only a string, so
  moreAfter read '' and advance() took r2d as the last part; its confirmed steps stood in for a verify of the Done when, and the
  system's own Done had no Undo (unconfirm undoes only the PM's moves). Root fix in r2e-a: GaugeTasks::advance closes a ticket with a
  Done when only on a passing verify (confirmed steps or a Live never do), `tools/queue-tests/live-never-closes-2067.php` 4/4 (2 fail on
  the live copy: #2061's close reproduced). send.py refuses a non-string "more" at the cause (`more_refused`).
- Also in r2e-a/tools: DecidingPm::questions sweeps every open agent question (LIMIT 20 oldest-first could starve the rest: #1144,
  #1159; check #34 again on live after r2e-a); a zip the deliver job landed on main beats a missing RESULT line (#99, run 49973846330);
  a plan that found a ticket already done is never planned again (#628).
- **Next: r2e-b** (blocked at send by `release-pipeline-280-822-740.zip`, a PM run's pending zip with Releases.php and TaskCall.php):
  once it is Live and synced, rebuild on the live copy: TaskCall::decide (a help request never blocks a verify), TaskCall::answerer
  (a money question's answer call as the CFO on any tier: without it #43's call goes to the Tier 4 approver, not named the CFO) and
  Releases::take (a boolean "more" kept). The edits are in r2e's scratch build; `r2e_2061_db.php` covers them (22/22 with both).
  Then: #118's watched condition on the Dec 31 go/no-go and `queue.py unhold 118` (the CEO's hold, move 14480); #700/#712/#713 watched
  on their paths.mjs runs; the rescue counter (Rescues::streak) carrying #2061's count to #2067 (consolidated/replaces); a front-end
  hold at Ready to publish (0183 §14, release #647) raising a Tier 5 brief on Needs Founder by itself.

### r2e-b on #2067: sent as `wq2067-r2e-b.zip` (Builder session_01CXLi5iC8muUVxibxUdwb5h), built on Sync 634b0e0

- TaskCall::decide: a help request never blocks a verify (an apply still waits). TaskCall::answerer: a money question's answer call is
  the CFO's on any tier (Tier 5 and money-flagged tickets too). Releases::take keeps a boolean, number or list "more" (Releases::moreOf).
- Rescues::streak: a replaced or consolidated ticket is no delivery and its rescues count on its replacement (Rescues::replacedBy:
  merged_into, the new move's "replaces:" result, and the link QueueReview::consolidate now makes for a ticket closed before it was
  replaced). After Live: `queue.py consolidate 2061 2067` makes #2061's link (its new move's result may be cut at 400 characters).
- In place of the README's "front-end hold raises a Tier 5 brief" (Jason lifted the hold: Tier 5 "Lift A", move 14752; the CEO's record
  on #1126, move 14854): QueueReview::flowSwitch 'front-off' publishes every release whose last step is Ready to publish through
  Releases::autoPublish (Releases::publishReady), and the releases tick catches any it missed. Release #647 (#166) should publish on the
  first tick after this is live.
- Tests: `tools/deciding-pm-tests/r2e_b_2067_db.php` 21/21 (sync-app + build), `r2e_2061_db.php` 22/22 (3 fail on the live copy); every
  other deciding-pm and queue test as on the live copy; the e2e chain fails the same 7 checks as the live copy.
- Live as release #656 (05:27 UTC), synced (Sync e36c2d8) and byte-identical; `queue.py consolidate 2061 2067` sent (move 14898; queue.py
  now lets consolidate name a closed ticket, PR #2447). #647 stayed at Ready to publish: `app/scripts/releases_tick.php` exits early
  ("Nothing scheduled or stepping on.") before Releases::tick, so r2e-b2 (`wq2067-r2e-b2.zip`) runs Releases::publishReady every run
  before that exit; r2e_b_2067_db.php now 22/22 (its new check fails on r2e-b alone).
- r2e-b2 Live as release #657 (06:03 UTC), synced 06:05; #647 (#166) went Live at 06:15 UTC by publishReady. Recorded on #1126.

### Next: r2e-c (the CEO's messages, 05:30 and 05:40 UTC): the PM stalled since 04:58 UTC

- Case: pm-run 49979285494's group was #905, whose send was refused by a builder's TaskCall claim; the spin guard tripped (#2068
  "Guard rail: a PM run changed nothing"); the claim's release (05:10) didn't change work()'s sig, so the guard keeps the PM stopped.
- (a) A claim returned (a check-in on files a refused delivery named) counts as progress: it clears spin_sig and kicks the PM (Jason's
  move 14097: an obstacle change triggers the PM). (b) Before taking a group, the PM skips any ticket whose scope overlaps files a builder
  or session claims now, as a watched condition on that claim's end (0183 §5: a guard pauses only the offender, never the whole PM).
  Name #905 and the queue behind it in release.json's why. Then settle #2068 once runs flow, tested on the live case.
- Not done here (next): #118's watched condition and unhold; #700/#712/#713 watched on their paths.mjs runs; r3–r5.

## r2e-c (Live): a claim is an obstacle, never a stop — `wq2067-r2e-c.zip`, release #658

Builder session_01CXLi5k7MbkSyR1LYgzReBc, ticket #2067. The case: no pm-run from 04:58 to 06:42 UTC. pm-run 49979285494's group #905 was
refused at send by session …Bao6's claim on `TaskCall::decide`; the claim came back at 05:10, but #905 already had deliveries, so it sat
outside `DecidingPm::work()`, the signature never changed, and the spinning guard (#2068) held every run, with #757 and the queue behind it.

- Site (`app/lib/DecidingPm.php`, `website/api/queue-pull.php`): `claims()`/`claimsOf()` read the change claims in force from
  `releases/checkouts.json` as the site's paths (sync-app/ -> app/); `held()` (pure) names the first claim of another ticket's holder on a
  file a ticket's scope or refusal names (a path, `Name.php`, `Name::fn`; an ended pm-run's claim holds nothing). `work()` leaves a held
  ticket out of the Do set (said in `work()['held']`) and takes a delivery send.py refused on a claim back in once that claim ends (`:c`
  in its signature, as triage.py's `delivery()` 'again'). `claimsChanged()` (from queue-pull.php) compares the claims with the last read
  (`search_index_state` deciding_pm_claims): a returned claim a refused delivery named clears `spin_sig`/`sig`, says so on #2035
  ("Claim returned (#2067): …"), records "Settled (#2067 r2e-c)" on the guard's cause ticket, settles it, and kicks the PM; any other
  return kicks too; the first read kicks.
- Tools: `triage.py do_groups(held=scope_held)` skips a ticket whose scope an active holder claims (skipped "held"; one
  "PM hold (#2067): not taken now: …" note per holder) and takes the next group; `queue-ping.yml` pings on `releases/checkouts.json` too;
  `pm-run.yml`'s Do-groups step gets `GH_TOKEN` (PR #2451: without it `checkout.holder` read pm-run 49960837285 as "not readable" and
  held 6 tickets on its ended claim of QueueDispatch.php in run 49994301902; that claim lapsed at 06:44).
- Tests: `tools/deciding-pm-tests/claims_2067_db.php` 26/26 on MariaDB (the live case: held, the trip, the return, #2068 settled, the
  queue behind it moves; stops at its first check on the live copy); `tools/pm-run/test_claims_2067.py` 3/3; tools/pm-run 34 passed;
  deciding-pm db, r2, r3, r3c–r3g2, questions, landing, r2e, claims_2061 pass on the build.
- Live 06:39 UTC (release #658), Sync b8ea34b (06:41 UTC), byte-checked (37c414baa). PR #2450 (b91681755) and #2451 in main.
- Proven live: the first queue-pull after Live answered "The deciding PM's deliver run asked (the claims read first (#2067 r2e-c))";
  #2068 closed itself at 06:42:40 ("Done by itself: the waiting work changed, so the deciding PM's runs go on"); pm-run 49994301902
  started by itself at 06:42:42 (6 held, #201 delivered, #866/#1209 planned), and its end asked pm-run 49995187893 at 06:48:52.

### Next (not done here)

- Live harm seen in pm-run 49994301902 (ticket it): the deliver job's result step puts `${{ steps.land.outputs.why }}` into the script
  text (`pm-run.yml` line ~477), so a backtick in land.py's message ran as a command (exit 127) and the result was lost; pass step
  outputs through `env:`. land.py's push of `pm-task-201` was refused ("refusing to allow a GitHub App to create or update workflow"):
  its branch carried pm-run.yml's change merged into main mid-run (PR #2451); land should rebase onto main, never merge it in.
- #201's send was blocked by the zip check on `queue-truth-1b` "not live yet" though r0 closed its delivery as withdrawn: check zipcheck's
  in-flight read.
- As before: #118's watched condition and unhold; #700/#712/#713 watched on their paths.mjs runs; r3–r5.

## What the system learned (r2e-c)

- A guard that keys on "the same work" must see every obstacle that work can wait on: a claim is one, and work() didn't read claims, so
  an obstacle's end was invisible and the guard held the whole PM. Obstacles the work depends on are now inputs to its signature.
- Two lists of "what waits" (the site's work() and triage.py's do_groups) drifted: #905 was a retake for the run and not work for the site.
  The same rule now lives in both (a refused delivery is work again once its claim ends), each tested on #905.
- A holder check that can't read GitHub holds by default: a missing token made an ended run's claim hold 6 tickets. Unreadable means
  "ask with a token", never silently "held".
- A workflow change merged while a run is going reaches that run's land push and is refused (the run's token can't write workflows).

## r2e-d (in main): the PM run's results survive their own messages, and its land push survives a workflow change — PR #2453

Builder session_01CXLi5jpsuSEaGEMEhoZeaQ, ticket #2067 (tools only, no site zip). The case: pm-run 49994301902 delivered #201; the
builder committed `pm-task-201` (db33042), but GitHub refused the App's push ("refusing to allow a GitHub App to create or update workflow
`.github/workflows/pm-run.yml` without `workflows` permission": the branch was made before PR #2451 changed pm-run.yml at 06:47:18, and
the push came at 06:47:34), and the result step, which pasted land.py's message into its script, ran the backticks as a command
(`workflows: command not found`, exit 127), so no result was recorded on #201 or #2035.

- (a) `pm-run.yml`: every step output in a `run:` script now reaches it through `env:` (19 places in 6 steps: read's "Nothing to take",
  triage's and review's checks, deliver's plan and result steps, plan's result). `tools/pm-run/test_workflow_env_2067.py` checks every
  workflow (only run-fixed values may be pasted: run id, repository, matrix, job status, a needed job's result, event name) and replays
  the backtick both ways.
- (b) `tools/pm-task/land.py`: when a branch's workflow files differ from main's, its own commits (`base..tip`, merges left out) are
  cherry-picked onto main's tip before the push (`onto_main`, for tools-only branches in `land_branch` and zip branches in `land`), so
  the branch carries main's workflow files; a branch whose own commits change a workflow is refused with why (the App can't push it; a
  session lands it, R1); the refusal text has no backticks. `test_land.py`: 4 new tests with a pre-receive hook that refuses as GitHub
  does (all 4 fail on the old land.py); 25/25; tools/pm-run and tools/pm-task 110 passed.
- #201's work: never pushed, and the run's artifact holds only the call's transcript (and is out of this session's network), so it can't
  be recovered. #201 is recorded "PM delivery run 49994301902: failed · …" (move 15029), so triage's `delivery()` reads 'again' and the
  PM takes it again normally. Decision recorded on #2067 (move 15030).
- Live (the env fix): pm-run 49997508489 and 49998173240, the first deliver runs with PR #2453, ended green and recorded every ticket's
  result (#998, #1010 "already"; #1031 "question", whose text carries backticks, recorded whole). Neither call left a tools-only branch
  ("Nothing to land"), so the land path's cherry-pick onto main's tip is proven by test_land.py only: the next deliver that commits a
  pm-task branch is its live proof.

## r2e-d, part 2 (Live when its checks pass): a run's question reaches its answerer at any open stage — `wq2067-r2e-d.zip`, PR #2455

The CEO's report (06:58 UTC): since 06:42 none of the run questions on #2033, #34, #43, #1159, #1144, #637 or #757 had a "goes to" or an
answer call. Live rows (live-read rows of `control_ticket_sessions`, by task_id, then by id): `DecidingPm::questions()` ran and
`routeQuestion()` reached `TaskCall::start($id, 'approve', $qid)` every time; start refused it for good, said once a day
("Question #N: answer call not started: …") and never sent:
- #2033 (27196), #637 (27398) and #1144 at Confirmation, #34 (27199) held: "an answer call is for a question asked at Planning or Building";
- #43 (27240, 27266) and #1159 (27245): "waiting on the Project Manager's help request" (decide(): a gate kind waits on any open help request).
- #757 was routed (27650, 27653: "goes to the Founder", Tier 5). The CEO's answer (row 27832, move 14843) is a `decision`, so its questions'
  `answered_at` stays NULL: only an `answer` record closes a ticket's open questions (QueueDispatch::record). Record answers as `answer`.

Fix (app/lib/TaskCall.php): `TaskCall::ANSWER_STAGES` (planning, building, hold, implementation, confirmation): an answer call starts at
every open stage; in answer mode `$s['help'] = 0`, so a help request never holds it (as r2e-b's verify); the help request stays open for
its session. Tests: `tools/deciding-pm-tests/questions_2067_db.php` (the six cases as on live, 15/15; all six fail on the live
TaskCall.php); `questions_2061_db.php` (its refusal case is now a non-Work ticket) and `tools/pipeline-repairs-tests/questions.php` (its
help-request case now asserts the call starts) updated, 21/21 and 37/37; every deciding-pm db test passes; brief-apply, session-records and
tools-only fail the same checks with and without this change (not this zip's).

### Next (not done here)

- #1031's and #201's sends are refused on `deliveries/queue-truth-1b.json` (stale "pending" though withdrawn, naming QueueDispatch.php):
  the zip check's in-flight read keeps a withdrawn release in flight. Ticket and fix it at the cause.
- Watch the answer calls the next sweep starts on the six tickets, and the next deliver that commits a pm-task branch (land.py live).
- As before: #118's watched condition and unhold; #700/#712/#713; r3–r5.

## What the system learned (r2e-d)

- A value pasted into a shell script is code. Every `${{ }}` that isn't fixed by the run itself now goes through env, and a test reads
  every workflow for it: the failure's own message (with backticks) was what broke the step that should have recorded it.
- A branch is checked against main, not against what it changed: GitHub refused the App a branch whose only "workflow change" was main's
  newer copy it lacked. The run's own commits go on main's tip; a run can't be safe from main moving under it any other way.
- A router that hands off to a gate built for another flow inherits that flow's refusals: the answer call's Planning/Building rule and its
  help-request wait were the stage dispatch's, and made the deciding PM's questions unroutable once a ticket moved on. "Said once a day"
  looked like routing to nobody; a refusal that can never clear by itself is a bug, not a wait.
- A row id and a move number are different keys: the report's numbers were moves; the live rows were read by task, then by id.

## What the system learned (r2e)

- A state with no way out but the thing that caused it: the system's own Done (GaugeTasks' $done) had no Undo, and the reopen path
  needed a record queue.py refuses on a closed ticket, so #2061 needed a replacement ticket (#2067).
- A flag of the wrong type is silently dropped: `"more": true` read as no more. The sender now refuses what the receiver would drop.
- "Answered" by an agent that only says "already set" is not new evidence: #118 looped three times on it. Repeats now need new
  evidence and escalate once.
- A sweep that takes the oldest N and can't act on them starves everything newer.
- A replacement ticket made after its original was closed couldn't be linked (consolidate refused a closed ticket), so any measure keyed
  by ticket (the rescue count) restarted on the new one; a closed ticket can now be linked without being reopened or closed again.
- A hold lifted by a ruling left what it held where it was: lifting a hold now releases what it held, at once and again on the tick.
- A catch-up placed in a function the job skips is no catch-up: releases_tick.php exits before Releases::tick when nothing is scheduled.
  A test that calls the function directly can't see the job's early exit; the test now reads the job itself.
