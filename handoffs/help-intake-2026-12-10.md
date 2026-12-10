# Help intake, 2026-12-10

By the help-request intake session (session_01CXLi5kYAMWii7zhB46V5T4), on Jason's direction of 2026-12-10 ~14:32 UTC (#628 move 2002): all open help requests pulled in at once, reviewed, made non-redundant, grouped with one plan per kind, and ordered. Nothing was built. The machine-readable plan that later sessions take work from is `releases/help-plan.json`.

## Sources

- `site-audit/results/build-requests.json at 2026-12-10T14:25:26.144Z (76 requests with help)`: every request's full words, stage, gate, priority and lane.
- The live code: `degraffics/traverse-3way-sync Sync 2026-12-10 13:49 UTC` (`sync-app/lib/TaskCall.php`, `TeamRunner.php`, `DraftCheck.php`).
- The ticket records: `releases/queue-moves.json` and its history on main (moves 1576-2002, 2026-12-10 01:36-14:33 UTC), the release records in `deliveries/releases/` (#462-#498).
- Live reads (`live-read.yml`, read=rows, table=control_ticket_sessions; logs deleted once read): the escalation rows (47 rows) and the 00:45-00:55 UTC task-call rows. The rows API returns ids and labels only; the bodies came from the queue moves. The 00:05-00:15 UTC failures of #10, #43, #47 were not reached and are marked unverified.

## What the 76 requests are

| Kind of request | Requests | Tickets |
|---|---|---|
| The stall step's ask, recorded because a verify call was refused ("not built yet") | 94 | 68 |
| Escalation after 2 or more failed task calls | 14 | 10 |
| One failed task call ("not retried") | 6 | 6 |
| The stall step's ask from before the refusal was written into it (run #41; cut short in the file) | 1 | 1 |
| The stall step's ask, recorded because the ticket was not Ready to run | 1 | 1 |
| The stall step's ask, refused because another help request was open | 1 | 1 |

29 tickets carry more than one request (duplicates): #3, #4, #8, #10, #14, #43, #47, #48, #81, #82, #89, #99, #162, #200, #201, #222, #224, #226, #237, #252, #280, #284, #366, #367, #370, #372, #373, #374, #637. A ticket's second stall request came when its new Unstick ticket (#760-#831) was opened (one question per Unstick ticket); the Unstick tickets themselves duplicate their parents and are #756's to stop. Repeated escalation requests on one ticket (#10, #43, #47, #48) are one escalation counted again at each failure.

## Cleared or changed by today's releases (checked against the live mirror and the records)

- **#467** (live): an approved draft answers the ticket's open stall requests (DraftCheck::reviewed, DraftCheck.php 853-858); it reaches only tickets with an approved draft, and a stall request raised after the approval (#367's, run #2516) stays open.
- **#468** (live): failures count only task calls, not the batch's outage incidents: the remaining escalations are task-call ones (G3).
- **#471, #494** (live): Confirmation tickets get verify calls: #42 and #744 got theirs; both failed on their evidence (G11, G12).
- **#487** (live): the briefs say where the live mirror is: cleared the cause of 42-261210091511 ("mirror unreadable").
- **#490** (live): #42's code; **#366** (Tier 4 review of #42) is done: the review is recorded on #42 (move 1803).
- **#495, #496** (live): drafts carry the code they name, and unclassed staging tables go back: the causes of #6's and #21's returns.
- **#477** (live): test accounts sign in on staging: part of #284.
- **#497 pm-pipeline-628** (planned at 14:24 UTC, **not live**): verify reads the Alarms, Scheduled tasks, Thresholds and Switches pages; apply waits for held files and applies by code. It clears #843's apply failure and gives #367, #667 and #744 the pages their verify needs (G7, G12). Nothing in G1 is cleared by it.
- **#498** (live): the step ledger (agent, escalation, substitution) measures the sessions this plan starts.

## The plan, in order

Ordered by how many tickets each fix clears, then priority and launch impact, then age. A group with a tier goes to that tier first and is never given to a build session first. A ticket is in one primary group (its real obstacle) and in G1 as well when its request came from the stall step.

| Order | Group | Tickets | Tier | Size |
|---|---|---|---|---|
| 1 | **G1** Stall help requests that ask for a verify call on a ticket that is not Live | 70 | none | one session (under 200k): two library files and one data fix |
| 2 | **G2** Planning tickets whose gate needs a goal, a decision, an owner or Done when: no agent call performs those steps | 17 | none | two sessions: release 1 goal, decision and owner; release 2 Done when and the gate move |
| 3 | **G5** Money: tickets that price, charge, credit, record or spend real money: the CFO's Tier 4 review first | 12 | Tier 4 (CFO, decisions/0178, 0180 §4.1); Tier 5 for #43 and #28 (new spend, R36) and for any money moved (§4.1 hard money line) | no build session; the CFO's reviews, then the tickets' own releases |
| 4 | **G4** Design gate: a mockup at 1280 and 390, and its approval, wait on a step no agent performs | 11 | none | two sessions: the designer call; the no-page rule in DesignGate |
| 5 | **G3** Escalation latch: a ticket's failure count never resets and counts plan-step and machinery failures | 10 | Tier 4 (COO/CTO): changes how decisions/0182 §2.4 counts. Prior Ruling Check: it repairs §2.4's intent (a ticket's own failed calls); precedent: the CEO's ruling on #678 within the COO/CTO lane (move 2000). Tier 5 only if the check fails. | one session for the counting change (with #678 and #822), then one short session per escalated ticket that still has an obstacle |
| 6 | **G8** Answered from the records: incidents, a vague ask, and work already done | 6 | none | no build session; the PM's records (one short session if a live read is needed) |
| 7 | **G6** Rule changes: suggested amendments to settled decisions, and the legal texts | 5 | Tier 5 (Founder ruling; decisions/0180 §2-3) | no build session; the ADR manager's check and briefs |
| 8 | **G7** Staging's nightly full pass: one cause, four tickets waiting on one event | 4 | none | one session after #497 is live and the nightly run of 2026-12-11 09:13 UTC has finished |
| 9 | **G9** Tier 4 reviews waiting on an executive | 2 | Tier 4 (0180 §3-4) | no build session; two executive reviews |
| 10 | **G10** Order page sections that are inline in a 318 KB page: split first | 2 | none | one session |
| 11 | **G11** #42's verify needs one decision note | 1 | none | one short session (docs only) |
| 12 | **G12** #744's switch-over from measuring to running | 1 | Tier 3 (its lane manager, per its hold; a live switch with a way back) | no build session until the switch is decided; then one verify |
| 13 | **G13** An alarm ticket that doesn't say which alarm | 1 | none | one session |

### 1. G1: Stall help requests that ask for a verify call on a ticket that is not Live

**Tickets:** #3, #4, #6, #8, #10, #11, #13, #14, #15, #16, #19, #21, #28, #41, #43, #46, #47, #48, #51, #81, #82, #84, #85, #86, #87, #89, #90, #99, #106, #107, #113, #138, #139, #162, #191, #193, #195, #199, #200, #201, #214, #218, #220, #222, #224, #226, #237, #252, #259, #260, #263, #264, #265, #273, #276, #278, #280, #284, #311, #366, #367, #370, #372, #373, #374, #603, #637, #711, #717, #839

**Cause.** TeamRunner::stall's session rung calls askHelp(), which answers every "session" ask by TaskCall::start($id, 'verify') (TeamRunner.php 2674-2676). TaskCall::start refuses a verify call outside Implementation/Confirmation ("not built yet ... #369", TaskCall.php 122-123) and TaskCall::decide refuses any call while a help request is open (TaskCall.php 144-149), so the refusal is recorded as an open "Help request (the Project Manager ...)" question that no role answers (TeamRunner.php 2678). It repeats once per new Unstick ticket (TeamRunner.php 1867-1868: "one question per Unstick ticket"), which is why 24 tickets carry two: the second came with the Unstick tickets #760-#831. The open request then holds the ticket's own calls: #367's verify was refused "waiting on the Project Manager's help request".

**Verified.** verified in the live mirror (Sync 2026-12-10 13:49 UTC); the empty ask on 12 second requests ("for a session):  (no task call") is unverified: the team_runs rows (e.g. run #1985) were not read; their proposal's "ask" is empty.

**Fix.** In askHelp, pick the call by the ticket's stage and state, never verify by default: Planning with no plan -> collect (the plan step); Building with a fetched answer -> apply; Implementation/Confirmation -> verify; when no call fits, record nothing and leave the gate's missing parts to their agent steps (G2, G4). In TaskCall::state/decide, only a failure's help request ("Help request: task call ..." / "(escalation)") holds calls; a stall request never does. One open stall request per ticket (no second for a new Unstick ticket; with #756 no Unstick of an Unstick). Data fix (backed up, Undo, data_reason): the open stall requests of 2026-12-04..10 answered as "Help intake G1: refused verify call, superseded by the stage-routed call".

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** one session (under 200k): two library files and one data fix.
**Files.** `app/lib/TeamRunner.php::askHelp,stallFor`; `app/lib/TaskCall.php::decide,state`; `app/migrations/<date>-answer-stall-help.sql (data_reason, safe twice)`.
**Decisions.** decisions/0182 §2 and §2.4; decisions/0180 §5-6 (the PM's stall step); R5 (data fix backed up, Undo); R38 (events).
**Existing tickets (build there, not new ones).** #756 (no Unstick of an Unstick); #735 (one stall flag per period); #160 (agents: code-first jobs and the escalation flow).

**Done when.** build-requests.json shows no help entry ending "(no task call: not built yet ...)", "not Ready to run" or "waiting on the Project Manager's help request"; a live read of control_ticket_sessions searched "not built yet" finds no row newer than the release; the next stall on a Planning ticket records a collect call, not a question; tests in tools/queue-dispatch-tests cover the routing.

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 2. G2: Planning tickets whose gate needs a goal, a decision, an owner or Done when: no agent call performs those steps

**Tickets:** #46, #51, #82, #85, #86, #89, #106, #107, #138, #191, #200, #220, #222, #224, #237, #264, #711  
**Also touches:** #41, #81, #84, #87, #90, #99, #139, #162, #193, #199, #214, #226, #252, #259, #260, #263, #265, #273, #280, #284, #603, #637, #717

**Cause.** Their gate is missing fields (GaugeTasks::gate: a goal, a decision attached, someone to have it, Done when). TaskCall::KINDS has only collect, apply and verify (TaskCall.php 42; the CEO's verified gap, #628 move 1990 point 3), so nothing fills them and the stall step escalates instead (G1). Jason ruled 2026-12-10 (move 1990, 3) that agents process any ticket in their role, with no queue filter.

**Verified.** verified: TaskCall::KINDS in the live mirror; each ticket's missing fields are from its own help text ("Its gate still needs").

**Fix.** Build #160's gate step as an agent call (code first, then the batch API): the goal from the goals list (#750), the decision attached through the ADR manager's check (R20; "No decision applies" stated with its search), the owner from the lane (TeamRoster::LANES), Done when drafted from the ticket's words and its decision; then TeamRunner's gate step moves it to Building. Proposals within the PM's lane apply by rule (0180 §2); a ticket the check can't settle opens one help request with what is missing.

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** two sessions: release 1 goal, decision and owner; release 2 Done when and the gate move.
**Files.** `app/lib/TaskCall.php::KINDS,briefFrom (a "gate" kind) or app/lib/TeamRunner.php (gate step)`; `app/lib/GaugeTasks.php::gate`; `.github/workflows/pm-task.yml (brief kind)`.
**Decisions.** decisions/0182 §2; decisions/0180 §2, §5; R3/R20 (ADR manager check); R5 (goal = Launch Checklist item).
**Existing tickets (build there, not new ones).** #160; #750 (every open ticket under a goal); #191 (Launch Checklist).

**Done when.** Each ticket here shows a goal, a decision (or "No decision applies") and an owner on the Work queue, and moves to Building by the gate step with no session; build-requests.json "hold" no longer says "Still missing: a goal".

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 3. G5: Money: tickets that price, charge, credit, record or spend real money: the CFO's Tier 4 review first

**Tickets:** #15, #19, #28, #43, #90, #99, #162, #195, #214, #218, #252, #839

**Cause.** Each touches the Money and billing territory or spends: payments and credits (#15 Money section, #19 credit terms granted by Jason, #90 Plans and the Shop buyable, #252 overselling, #839 checkout flapping), books (#195 Bookkeeper, #214 expenses Jason paid, #162 billing tickets, #218 entity facts and the sealed EIN), or new spend (#43 Gemini on the paid tier, #28 app-store apps, #99 guides inside the $40 cap). Their help requests are G1's refused verify call; the step they actually wait on is a money ruling no session may make.

**Verified.** classified from each ticket's words and lane; #839's hold already says "Real money: ... keeps its person's check (0180 §4.1, 0178)".

**Fix.** The CFO records a Tier 4 review with its Prior Ruling Check on each (0178; 0180 §4.1); anything that changes a billing rule, moves real money or adds spend without revenue (R36: #43, #28) goes to Jason as a Decision Brief through the CEO. Only then does the ticket rejoin G2 or the draft pipeline. No build session before the ruling.

**Tier.** Tier 4 (CFO, decisions/0178, 0180 §4.1); Tier 5 for #43 and #28 (new spend, R36) and for any money moved (§4.1 hard money line)

**Size.** no build session; the CFO's reviews, then the tickets' own releases.
**Decisions.** decisions/0178; decisions/0180 §4.1; R29 (no test moves real money); R36.
**Existing tickets (build there, not new ones).** #727, #757, #759 (money paths, their Unstick tickets #883-#885).

**Done when.** Each ticket carries a recorded CFO Tier 4 verdict (or a sent Founder brief), and its next step is named on it.

**Back to the PM.** The CFO's verdict is recorded on the ticket as a "decision"; the open help request is answered citing it; its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 4. G4: Design gate: a mockup at 1280 and 390, and its approval, wait on a step no agent performs

**Tickets:** #81, #84, #87, #139, #193, #199, #201, #226, #265, #280, #284  
**Also touches:** #162

**Cause.** The gate asks "a mockup at 1280 and 390 from the UI/UX designer (27)" and "design approval from the Project Manager (8)" (DesignGate), and no agent call makes a mockup or approves one (same gap as G2; QueueTruth.php 129-134: 63 tickets waiting on design). Several here name no page a visitor or staff member sees (#81 the path checker, #226 a cache, #265 an audit report, #280 the before-and-after check), so the design gate may be asked where it does not apply (unverified: how DesignGate decides that a ticket reaches a page was not read).

**Verified.** verified from each ticket's gate text; the no-page reading of each ticket is from its words, not from DesignGate's code.

**Fix.** An agent call for the UI/UX designer (27): screenshots of the live page at 1280 and 390 (live-read) with the change marked, recorded with queue.py design mockup; the PM's approval by rule when the Design reviewer passes (R7). DesignGate asks for a mockup only when the ticket names a page (as #756 does for the privacy check).

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** two sessions: the designer call; the no-page rule in DesignGate.
**Files.** `app/lib/DesignGate.php`; `app/lib/TaskCall.php (a "design" kind)`; `tools/page-audit/live-read.mjs (read only)`.
**Decisions.** decisions/0058 §11 (1280 and 390); R7 (Design reviewer); decisions/0182 §2.
**Existing tickets (build there, not new ones).** #756 (no check on a ticket that names no surface); #160.

**Done when.** The tickets here either carry a mockup and approval recorded by agents, or show "page: none" with no design need; none stalls on design.

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 5. G3: Escalation latch: a ticket's failure count never resets and counts plan-step and machinery failures

**Tickets:** #10, #14, #42, #43, #47, #48, #194, #370, #372, #373  
**Also touches:** #367, #667, #744, #843, #864

**Cause.** TaskCall::failures() counts every PM task-call incident on the ticket, ever (TaskCall.php 160-165), and outcome() raises one for every non-done call, collect calls included (TaskCall.php 302-310); at 2 the ticket is escalated for good and no apply or verify call starts (decide, TaskCall.php 149; the CEO verified it on #22, move 1920). Failures that were the machinery's, not the ticket's, count the same: the live mirror unreadable (42-261210091511, fixed by release #487), send blocked by another release's claim (22-261210081422, #822), a verify that could not yet see its event (367-261210045852, 667-261210054002, #678), the plan-step loop (#628). The help text promises "the COO approves by rule, then a session takes it"; no code performs the COO step (#160).

**Verified.** verified in the live mirror for the counting and the escalation text; the 00:05-00:15 UTC failures of #10, #43, #47 (calls 10-261210001002, 43-261210001504, 47-261210000501) predate the queue-moves window and were not read (live read of control_ticket_sessions shows 100 rows from 00:45 UTC on); their causes are unverified.

**Fix.** Count failures since the ticket's last fix or answered escalation, apply/verify only (collect failures stay in collect_fails), and not the machinery-typed ones (Corrections types mirror-unreadable, apply-send-blocked; #678's "wait" verdict; #822). An "answer" to an escalation restarts the count. Until #160 builds the COO's rule, the escalated tickets go to sessions under the escalation flow, one per ticket, after the per-ticket obstacle below is named on the ticket.

**Tier.** Tier 4 (COO/CTO): changes how decisions/0182 §2.4 counts. Prior Ruling Check: it repairs §2.4's intent (a ticket's own failed calls); precedent: the CEO's ruling on #678 within the COO/CTO lane (move 2000). Tier 5 only if the check fails.

**Size.** one session for the counting change (with #678 and #822), then one short session per escalated ticket that still has an obstacle.
**Files.** `app/lib/TaskCall.php::failures,collectFailures,state,outcome,helpWords`.
**Decisions.** decisions/0182 §2.4; decisions/0180 note of 2026-12-02 (escalation flow).
**Existing tickets (build there, not new ones).** #678 (verify "wait"); #822 (send blocked by a held file); #160; release #497 pm-pipeline-628 (planned, not live at 14:24 UTC).

**Done when.** Each escalated ticket's next apply or verify call starts by itself after the release (a "Called a task session" record), and build-requests.json carries no "(escalation)" help on it; a machinery-typed failure on a test ticket raises no escalation (unit test in tools/).

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 6. G8: Answered from the records: incidents, a vague ask, and work already done

**Tickets:** #41, #276, #278, #311, #366, #603

**Cause.** #366 asks for the Tier 4 review of #42, which is recorded on #42 (move 1803, pass, with its Prior Ruling Check) and #42 is live as release #490: done. #603 (collect 22 paid batch answers with task calls held) was written for 2026-12-04/05's outage; task calls run since and answers are applied (moves 1607, 1834): likely done (unverified: ai_batches rows 1-22 not read). #276 and #278 are incident records whose lesson is the knowledge (R0) and which miss "what should happen instead". #311 "Status report" misses who it is for and what it answers. #41 "Your cleanup, visual fixes, purge lists" has no Done when or decision.

**Verified.** #366 verified from move 1803 and release #490; the rest from their words.

**Fix.** The PM (Tier 1-2) closes #366 with its evidence; checks and closes #603 with a live read; turns #276 and #278 into their checks or decision notes and closes them (R0); asks #311's and #41's owner the missing words on the ticket, or withdraws them as unclear.

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** no build session; the PM's records (one short session if a live read is needed).
**Decisions.** decisions/0180 §5; R0; R20.
**Existing tickets (build there, not new ones).** #618 (Consolidated into / withdrawn with reason).

**Done when.** Each is closed, withdrawn with its reason, or carries the missing words; none has an open help request.

**Back to the PM.** The PM's "answer" record closes each help request.

### 7. G6: Rule changes: suggested amendments to settled decisions, and the legal texts

**Tickets:** #113, #259, #260, #263, #273

**Cause.** "Suggest a change to 0180 / 0181 §2 / 0145 and 0179" (#259, #260, #263, #273) amend settled ADRs, and #113 publishes the Terms and Seller Agreement (policy). 0180 §2 puts an amendment to a settled ADR or new policy at Tier 5. The stall step asked a session for them (G1).

**Verified.** classified from the tickets' words; 0180 §2 read in this repo.

**Fix.** The ADR manager checks each against the decisions, faq.md and Terms/Privacy (R20) and answers "already set: <source>" or "open"; the open ones go to Jason as one Decision Brief each, through the CEO, in priority order; the closed ones are withdrawn citing the source.

**Tier.** Tier 5 (Founder ruling; decisions/0180 §2-3)

**Size.** no build session; the ADR manager's check and briefs.
**Decisions.** decisions/0180 §2-3; R20.
**Existing tickets (build there, not new ones).** #696 (one roster and one escalation line).

**Done when.** Each ticket shows the ADR manager's result and either a sent brief or a withdrawal with its source.

**Back to the PM.** The ADR manager's answer is recorded on the ticket ("answer"), which answers its help request.

### 8. G7: Staging's nightly full pass: one cause, four tickets waiting on one event

**Tickets:** #367, #372, #667, #843

**Cause.** Release #469 (#367) put COLLATE on a binary MD5 hash and failed on live MySQL (alarm 2061, error 1253; CEO incident move 1626); release #473 (#667) converts each side first and is Live. Since then: #367's and #667's verify calls failed only because the nightly pass had not run (outcomes moves 1620, 1633); tonight's run 66800 (09:13 UTC) was still open at 11:05 (move 1894); #843's approved r2 draft failed at apply because the call read an OLD block as whole lines (843-261210132838; release #497's why: all six OLD blocks match once); #372 aligns the same columns by migration and may be superseded by #473 (unverified).

**Verified.** verified from the queue moves 1594-1969 and release records #469, #473, #497; the 09:13 run's end after 11:05 was not read.

**Fix.** Release #497 (pm-pipeline-628: verify reads the Alarms and Scheduled tasks pages; apply by code with apply_draft.py) goes live; #843's apply runs again; #678's "wait" verdict lets #367 and #667 wait for the next nightly run without a failure; after it, one verify each. #372 is checked against #473/#843: if nothing is left, it is consolidated into #843 (#618's Consolidated into, History kept).

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** one session after #497 is live and the nightly run of 2026-12-11 09:13 UTC has finished.
**Files.** `app/lib/StagingSync.php (read only)`; `tools/pm-task/apply_draft.py`.
**Decisions.** decisions/0165 (staging); decisions/0182 §2.4-2.5.
**Existing tickets (build there, not new ones).** #678; #830 (Unstick of #367); release #497.

**Done when.** job_runs for staging_night_tick after the release shows ok=1 with alarm 2061 cleared; #367, #667, #843 confirmed by verify calls; #372 confirmed or consolidated.

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 9. G9: Tier 4 reviews waiting on an executive

**Tickets:** #637, #717

**Cause.** #637 is the Tier 4 review of #373 (queue truth's three conditions); #717 (three authenticity guides) is held "Tier 4 review: it touches a high-risk territory". The stall step asked a session for both (G1); the step is an executive's Prior Ruling Check.

**Verified.** from the tickets' words and holds.

**Fix.** The CTO/COO records #637's review on #373; the Editorial Director's executive (CMO/CEO) records #717's, with 0066 checked for nations' names (R33).

**Tier.** Tier 4 (0180 §3-4)

**Size.** no build session; two executive reviews.
**Decisions.** decisions/0180 §3-4; decisions/0066 (R33).

**Done when.** Each carries a recorded Tier 4 verdict with its Prior Ruling Check.

**Back to the PM.** The verdict ("decision") answers the help request.

### 10. G10: Order page sections that are inline in a 318 KB page: split first

**Tickets:** #14, #48

**Cause.** #48's collect call failed: the Files and versions and Shipping sections are inline template and CSS in client-order.php with no function to name, and it asked to split them into partials first (48-261210013502, move 1583); #14's plan left client-order.php out for the same reason (move 1674).

**Verified.** from the outcomes in releases/queue-moves.json moves 1583 and 1674.

**Fix.** A follow-up ticket moves the two sections of client-order.php into partial files (no change in what renders, byte-compared before and after); then #48's and #14's drafts can name them.

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** one session.
**Files.** `website/admin/client-order.php (or its real path)`; `new partials`.
**Decisions.** decisions/0129; R3.

**Done when.** The partials are live with the page unchanged at 1280 and 390; #48's next collect call sets a plan.

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 11. G11: #42's verify needs one decision note

**Tickets:** #42

**Cause.** #42's verify call (42-261210110457) found release #490 live and #284's case working, and failed only because decisions/0162 has no note recording the change (outcome, move 1904; the call was right to fail on its Done when).

**Verified.** verified from the call's outcome record.

**Fix.** Add the note to decisions/0162 in this repo (what changed, release #490, its date), merged to main; then one verify call (after G3, or as the escalation session).

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** one short session (docs only).
**Files.** `decisions/0162-*.md`.
**Decisions.** decisions/0162; R2.

**Done when.** #42 confirmed by its verify call or by the escalation session against the note on main.

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

### 12. G12: #744's switch-over from measuring to running

**Tickets:** #744

**Cause.** #744's verify (744-261210110458) failed correctly: the dispatcher is live but in its "measure" mode, the cron lines still run the jobs, and no Thresholds settings exist for its budget and timeouts (outcome, move 1901; release #491 "still measuring").

**Verified.** verified from the call's outcome and the CEO's evidence (move 1895).

**Fix.** Its lane manager decides the switch to "run" (with the cron lines removed and the Thresholds set), then the switch is made through Switches with its Undo and a verify follows.

**Tier.** Tier 3 (its lane manager, per its hold; a live switch with a way back)

**Size.** no build session until the switch is decided; then one verify.
**Files.** `app/lib/Dispatcher.php, app/lib/Scheduler.php (read only)`.
**Decisions.** decisions/0180 §1; R35 (Scheduler::JOBS).

**Done when.** Switches shows the dispatcher on "run", the cron lines gone, and staging_night_tick runs closed by Dispatcher::start; #744 confirmed.

**Back to the PM.** The lane manager's decision answers the help request.

### 13. G13: An alarm ticket that doesn't say which alarm

**Tickets:** #864

**Cause.** #864 "Alarm: W3 Sources and the place store stays down" names the part, not the open alarm key; the collect call failed asking for it (864-261210103803, move 1873); the next plan guessed and its draft was returned twice (moves 1918, 1962: live crawl_runs is ok).

**Verified.** verified from the call outcomes; the open akey is live state and was not read.

**Fix.** Alarm-raised tickets (releases #484, #486) carry the alarm's key and its said line in their words; for #864 the PM adds the open akey from a live read of the Alarms page.

**Tier.** None: within the lanes that own it (Jason's rulings of 2026-12-10, #628 moves 1990-1991).

**Size.** one session.
**Files.** `app/lib/ControlAlarms.php (ticket words)`; `app/lib/GaugeTasks.php`.
**Decisions.** decisions/0171 §7; decisions/0182 §2.
**Existing tickets (build there, not new ones).** #892 (Bluehost alarm, same shape).

**Done when.** #864's ticket names its akey and line; its next draft passes review.

**Back to the PM.** Each covered ticket gets an "answer" record citing this group and the release that cleared it, which sets its open help requests answered (TaskCall::state counts only unanswered ones); its task-call failures count from that release's Live time (group G3), so the next call starts clean; the session messages the PM lane on #628 with the count cleared.

## Every request, reviewed

"Tried" is what the agent did; the reason it failed is its group's cause unless the note says more. All 76 are still open except #366 (done, closed by G8).

| Ticket | Stage | P | Requests | Tried | Gate still needs | Groups | Note |
|---|---|---|---|---|---|---|---|
| #3 No Undo on any alarm's acknowledgement: "Seen by …, <time>" as its sta… | building | 3 | 2 | stall step asked a session; askHelp tried a verify call | its release named | G1 | plan set (3-261210062503, move 1652); in the draft loop |
| #4 Diagnose: a step-by-step process in Diagnostics, from one item's depen… | building | 3 | 2 | stall step asked a session; askHelp tried a verify call | its release named | G1 | plan set (move 1594); in the draft loop |
| #6 The Ledger tab in Modules: one row per paid account, its cap, spend, b… | building | 3 | 1 | stall step asked a session; askHelp tried a verify call | its release named | G1 | plan set (move 1650); drafts r2/r3 returned on OutsideServices::COMPANIES shape (moves 1727, 1742); release #495 (live) now carries the definition |
| #8 Request a fix's follow-through: its check runs when the fix goes live,… | building | 3 | 2 | stall step asked a session; askHelp tried a verify call | its release named | G1 | plan set (move 1781); draft r2 returned (ControlGauges::detail null, move 1774) |
| #10 A load batch the server answers 503 is retried after a pause, never fa… | building | 2 | 4 | stall step asked a session; askHelp tried a verify call; 2 escalation request(s) after repeated failed calls | its release named | G3, G1 | escalated: 6 failed calls by 01:00 UTC (causes unread) |
| #11 The ledger's receipt counts: "/api/crawl/loads: received 100, accounte… | building | 3 | 1 | stall step asked a session; askHelp tried a verify call | its release named | G1 | in the draft loop |
| #13 The :17 crowd: spread the hourly jobs over more minutes, and Scheduler… | building | 3 | 1 | stall step asked a session; askHelp tried a verify call | its release named | G1 | plan set (move 1711) |
| #14 M2b: how an order goes: two legs on 0101's fields, a shipping work ord… | building | 3 | 3 | stall step asked a session; askHelp tried a verify call; 1 escalation request(s) after repeated failed calls | its release named | G3, G1, G10 | plan set (moves 1581, 1674) but escalated |
| #15 M3: the Money section: Outstanding with aging, Take a payment across o… | building | 3 | 1 | stall step asked a session; askHelp tried a verify call | its release named | G5, G1 |  |
| #16 M4: Place an order, guided, the archived E-Commerce orders page retire… | building | 3 | 1 | stall step asked a session; askHelp tried a verify call | its release named | G1 | in the draft loop |
| #19 M7: credit terms, Net 15 / Net 30, granted by Jason | building | 3 | 1 | stall step asked a session; askHelp tried a verify call | its release named | G5, G1 |  |
| #21 A vendor's default category from QuickBooks, once confirmed in the san… | building | 3 | 1 | stall step asked a session; askHelp tried a verify call | its release named | G1 | plan set (move 1651); draft r3 returned for guessing QuickBooksPay's API (move 1806); release #495 now carries it |
| #28 App store apps | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | Done when, someone to have it (Take it) | G5, G1 |  |
| #41 Your cleanup, visual fixes, purge lists | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | Done when, a decision attached (or "No decision applies"), someone to have it (Take it) | G8, G1, G2 |  |
| #42 The migration runner: a data migration is never cleared as already the… | confirmation | 2 | 1 | 1 escalation request(s) after repeated failed calls |  | G3, G11 | release #490 live; verify failed only on the missing 0162 note |
| #43 Gemini on the paid tier | building | 3 | 3 | stall step asked a session; askHelp tried a verify call; 2 escalation request(s) after repeated failed calls | its release named | G5, G1, G3 | escalated: 6 failed calls by 00:15 UTC (causes unread); new spend |
| #46 Attach a document to a task | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a decision attached (or "No decision applies"), someone to have it (Take it) | G2, G1 |  |
| #47 M3's first fix: the order tests green again | building | 2 | 4 | stall step asked a session; askHelp tried a verify call; a task call ran and failed; 2 escalation request(s) after repeated failed calls | its release named | G3, G1 | escalated: 8 failed calls (causes unread) |
| #48 The order page at 390: Files and versions, Shipping | building | 3 | 5 | stall step asked a session; askHelp tried a verify call; 2 escalation request(s) after repeated failed calls | its release named | G3, G1, G10 | collect asked to split client-order.php |
| #51 Audit cron callers of Access::can() (it returns true with no staff ses… | planning | 2 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when, a decision attached (or "No decision applies"), someone to have it (Take it) | G2, G1 |  |
| #81 The promise check: every outbound message kind tested in the path chec… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #82 Repair the path checker: the sign-in selector and the staff two-step (… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G2, G1 |  |
| #84 Layout shift: the shared 0.212, then the directory, hub, login and /tr… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #85 Contrast and focus (C.6) | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G2, G1 |  |
| #86 Get Local's filter at around 10,000 rows (C.7) | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G2, G1 |  |
| #87 The site's stylesheet built once with the tailwindcss CLI, in place of… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #89 New paths in paths.mjs: each 1A town, the Shop, plan-buy and Marketpla… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G2, G1 |  |
| #90 Plans and the Shop buyable end to end: the QR plan and the Maps add-on… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G5, G1, G2 |  |
| #99 Guides in rings: the zone, the ~13 cluster guides, then 1A's towns, in… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G5, G1, G2 |  |
| #106 Mail: SES_MODE into the Service register, DKIM verified on both domain… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G2, G1 |  |
| #107 Capacity: one test of many visitors at once on staging, W0 paced in bu… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G2, G1 |  |
| #113 Legal texts: the Terms and Seller Agreement reviewed, then published (… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G6, G1 |  |
| #138 The weekly ladder report, counts only: visitors, taps per listing, inv… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it) | G2, G1 |  |
| #139 The multiplier kit: a live enhanced page, a prototype store, GO Codes,… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, someone to have it (Take it), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #162 Billing issues as investigated tickets | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, Done when, someone to have it (Take it), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G5, G1, G2, G4 |  |
| #191 Launch Checklist: each executive sets its launch items from its role, … | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G2, G1 |  |
| #193 No re-approval presses for work Jason already approved: a rules change… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies"), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #194 The approval matrix: one ironclad table of who can propose and approve… | planning | 4 | 1 | 1 escalation request(s) after repeated failed calls |  | G3 | planning; 2 failed calls on 2026-12-04; rule change |
| #195 Project: the Bookkeeper module, standalone to industry standard first,… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G5, G1 |  |
| #199 Notices to Jason only when he must act, carrying only what he needs to… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies"), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #200 Sessions only for building and judgement calls: one-shot Builders per … | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G2, G1 |  |
| #201 Needs Founder only with a complete brief, one at a time, one Decide bu… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a design review from the UI/UX reviewer (the UI/UX manager, R7), design approval from the Project Manager (8) | G4, G1 |  |
| #214 Operating-expense register, release 1: log the expenses Jason paid per… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G5, G1, G2 |  |
| #218 Traversence's identity: TRVGO LLC entity facts and the sealed EIN | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies"), a design review from the UI/UX reviewer (the UI/UX manager, R7), a design review from the Simplicity Guardian (15), a design review from the Editorial Director (12), a design review from the Editor (26), a design review from the Staff Views adv | G5, G1 | its help came from "not Ready to run" |
| #220 Vector index: alarm says 'Behind', not 'Down'; find why it fills at 8 … | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G2, G1 |  |
| #222 S02: Email revert does not force a password reset | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G2, G1 |  |
| #224 S05: Search ?removed= staff block is a GET with no CSRF | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G2, G1 |  |
| #226 S09: Tag cards keep serving hidden or held things from cache | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #237 S25: Staging CSP report endpoint writes the Held ledger unauthenticate… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G2, G1 |  |
| #252 M19: Seats and rental dates can be oversold | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies") | G5, G1, G2 |  |
| #259 Suggest a change to 0180 (batch, line 407): six batch specifics | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when | G6, G1, G2 |  |
| #260 Suggest a change to 0181 §2: park blocked tickets and plan the next 2-… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when | G6, G1, G2 |  |
| #263 Suggest a change to 0145/0179: the learning loop | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when | G6, G1, G2 |  |
| #264 Suggest a change to tools/batch/batch.py: warn or refuse when a job's … | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when | G2, G1 |  |
| #265 Stray pages: the audit report of orphan, duplicate and stray pages (pa… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when, a decision attached (or "No decision applies"), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #273 Suggest a change to 0180: mark the 32-role appendix superseded by G1 (… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when | G6, G1, G2 |  |
| #276 Incident: Accuracy: the CEO said the IT Manager (11) was on standby (~… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | none | G8, G1 |  |
| #278 Incident: Tier escalation: the CEO asked Jason to OK a delivery-record… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | none | G8, G1 |  |
| #280 Before-and-after check: a section missing from the live manifest is ne… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies"), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 |  |
| #284 Immediate actions: live harms first (raw JSON on a staging admin URL; … | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, a decision attached (or "No decision applies"), a mockup at 1280 and 390 from the UI/UX designer (27) (design before build), design approval from the Project Manager (8) | G4, G1, G2 | part 2 (test accounts on staging) cleared by release #477 (move 1743); part 1 (raw JSON on a staging admin URL) not checked |
| #311 Status report | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a decision attached (or "No decision applies") | G8, G1 |  |
| #366 Tier 4 review of task #42: The migration runner: a data migration is n… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, Done when, a decision attached (or "No decision applies"), someone to have it (Take it) | G8, G1 | done: the review is on #42 (move 1803) |
| #367 Staging's nightly full pass fails 3 nights running: illegal mix of col… | confirmation | 2 | 2 | stall step asked a session; askHelp tried a verify call; a task call ran and failed | every step is confirmed (it moves by itself) | G7, G1, G3 | fix live (#473); verify waits on the nightly run |
| #370 Work queue: completed work moves out, each phase shown as its own grou… | building | 2 | 5 | stall step asked a session; askHelp tried a verify call; 1 escalation request(s) after repeated failed calls | its release named | G3, G1 | plan set (move 1595) but escalated |
| #372 Staging collation done right: align the compared columns' collation (m… | building | 2 | 2 | stall step asked a session; askHelp tried a verify call; 1 escalation request(s) after repeated failed calls | its release named | G3, G1, G7 | plan set (move 1692) but escalated; may be superseded by #473 |
| #373 Queue truth (#434): its 3 Tier 4 conditions: Undo for approve, R3a nev… | building | 2 | 2 | stall step asked a session; askHelp tried a verify call; 1 escalation request(s) after repeated failed calls | its release named | G3, G1 | plan set (move 1693) but escalated |
| #374 A release never publishes before its Tier 4 review is recorded | building | 2 | 2 | stall step asked a session; askHelp tried a verify call | its release named | G1 | plan set (move 1710) |
| #603 Collect the 22 paid batch answers with task calls held: (1) register t… | planning | 4 | 1 | stall step asked a session; askHelp tried a verify call | a goal, Done when, a decision attached (or "No decision applies") | G8, G1, G2 |  |
| #637 Tier 4 review of task #373: Queue truth (#434): its 3 Tier 4 condition… | planning | 2 | 2 | stall step asked a session; askHelp tried a verify call | a goal, Done when, a decision attached (or "No decision applies") | G9, G1, G2 |  |
| #667 Fix #367's release #469: StagingSync passTable's COLLATE on the MD5 ha… | confirmation | 4 | 1 | a task call ran and failed |  | G7, G3 | same as #367 |
| #711 Decision tree panel's wording matches 0180's V12 roster and 0182 | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call |  | G2, G1 |  |
| #717 Three authenticity guides and their FAQ entries live before Jan 1: Nat… | planning | 3 | 1 | stall step asked a session; askHelp tried a verify call |  | G9, G1, G2 |  |
| #744 One scheduler dispatcher replaces the cron lines, with priority classe… | confirmation | 4 | 1 | a task call ran and failed |  | G12, G3 | verify failed correctly: still measuring |
| #839 Alarm: Checkout and payments keeps flapping | planning | 1 | 1 | stall step asked a session; askHelp tried a verify call | none | G5, G1 | hold: real money (0180 §4.1, 0178) |
| #843 Alarm: Staging: the nightly full pass stays down | building | 4 | 1 | a task call ran and failed |  | G7, G3 | r2 approved (move 1961); apply failed on the call's reading of an OLD block (#497 fixes) |
| #864 Alarm: W3 Sources and the place store stays down | building | 4 | 1 | a task call ran and failed |  | G13, G3 | needs the open alarm key |

## What the system learned

- A stall ask always tried a verify call, so every stalled ticket short of Live turned into a question nobody answers, and that question then held the ticket's own calls. One routing fix (G1) clears 70 of 76 tickets' requests; it becomes a check: no help request may record a refusal its own code produced (tests with G1).
- Escalation counted every failure ever, machinery's included, and nothing reset it (G3). The count is a measure of the ticket, so it must exclude what the system itself got wrong.
- Most of what the stall step asked sessions for is a field no agent fills (goal, decision, owner, Done when, mockup) or a tier's ruling (money, rules). Those go to the agent step (G2, G4) or to the tier (G5, G6, G9), never to a build session.
- The live rows API returns ids and labels for a search; a body needs a second read by id (up to 8). Search by call id, not words (#628 move 1999).

## Taking work from the plan

A session takes the lowest "order" whose state is "open" and whose tier is null (a tiered group goes to its tier first); it claims the group by setting state to "taken: <session>" on main, works to its done_check, records "answer" on each covered ticket, sets state "done: <release>" and messages the PM on #628.
