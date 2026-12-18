# 0183: The operating model: four code-checked stages, flow on real capacity, guard rails on harm

Status: **accepted** (Jason, 2026-12-12, to the CEO: "yes", to writing this decision from his rulings of 2026-12-11 and 12
and running the sweep of older rules). Written by the ADR manager (a session mirroring the role, R0) under ticket #1126.
Its content is Jason's rulings, all recorded on the Work queue: #1126 moves 10329, 10332, 10354, 10355, 10356, 10357 and
10358; #1136 moves 7899, 7967, 9285, 10043 and 10078. Where this decision and an older rule differ, this one governs; each
older rule it replaces is marked "Replaced by 0183 §x (2026-12-12)" in its own file, its text kept (R3).

**What is live and what #1126 is still building** is marked in each section: **Live** names the release or code that
carries it; **Building (#1126)** is set here as the rule but not yet enforced by code. Until a Building item is live, the
nearest live behaviour holds and nobody works around the gap by hand (§1.4).

Builds on:
- **0179:** publish authority; rule 2's before-and-after check (replaced here by §2's BEFORE and AFTER checks).
- **0180:** the five tiers, the roster, the routing rule "cheapest first", the hard money line and the Batch API's $50 a month.
- **0181:** the Launch Checklist and the Jan 1 gates (unchanged); its one slot a day and the batch figures (replaced).
- **0182:** the system runs the work; sessions are task calls; the PM moves stages on evidence (unchanged, refined by §2).
- **0163:** Operations: one view of services, workflows and spend (its allocations are §4's earmarks).
- **0165:** staging as safe mode. **0066:** nations' land. CLAUDE.md R0, R3a, R29, R36, R38.

## Context

Between 2026-12-10 and 12 the system held work on numbers nobody had measured: a running cap of 3 gate calls
(`gate_calls_running_max`), a 75% weekly stop read from an estimate (it paused every agent for ten hours while the real
reading was 48%, #1117), stall-born Unstick tickets (213 of 537 open, #1126 r1's count). Jason ruled on each in turn. This
decision gathers those rulings into one operating model, so every agent, session and gate follows the same rules.

## Decision

### 1. Principles

1. **Only Tier 5 reaches the Founder** (#1136 move 7899; CLAUDE.md R0, R20). Every agent and session is already authorized
   for its ticket's work; nothing approved is re-approved.
2. **Sessions mirror the agents** (#1136 move 7967). A session given a role on a ticket acts exactly as that role's system
   agent (`TaskCall`): the same authority, steps and records (start, decision, question, end, with its role and cost).
3. **No arbitrary numbers hold work back** (Jason, 2026-12-12 ~10:35 UTC, move 10332, verbatim: "I dont want arbitrary
   numbers holding back work. Work should flow as cheap and as fast as possible always."). Work is limited only by real
   capacity (§4) and by guard rails that trip on harm (§5). Each step takes the cheapest route and model that does it well.
4. **Ticket, agent and gate are independent layers that mesh** (move 10357). The ticket is what needs doing (goal, scope,
   Done when, decisions); the agent has its role's protocols; the gate checks that both are in the right stage. None is ever
   altered to get around an obstacle: an obstacle gets a resolution (rework within protocol, or an escalation recorded as
   "Escalation done: …", §7). Changing any of the three is its own recorded change by its owner, with a reason.

### 2. The four stages and their code-checked gates (move 10356; refines R3a)

Only code moves a ticket between stages. Setting the terms, building, reviewing and verifying are separate calls; the
builder never reviews or verifies its own work.

| Stage | What happens | Exit gate (checked by code) |
|---|---|---|
| **Plan** | The ADR manager's check (R3, R20); scope (the `in_scope` files and plan); goal; Done when, each item written as a check marked **pre-stage**, **staging** or **live**; the decisions it rests on; its kind group (scope, area, release type, §3) | All set, else it holds with the reason. **The terms lock at exit**: a change after it is a recorded change by the ticket's owner (§1.4) |
| **Build** | The builder agent, on the cheapest model that does the work, with a cached prompt prefix (§4.6); builds for the whole kind group where it can | **PRE-STAGE:** only in-scope files; the named tests pass on the newest live copy; the chain test (`e2e_chain_test.php`) and the zip check pass. A failure reworks in the same call |
| **Implement** | On staging, the **BEFORE check** records what was and what should be, and saves the expectations; the harm checks (access, 0066, server errors, the phone layout); the staging Done-when items; the agent reviews by tier (never by the builder) | A pass publishes by itself (0179's note of 2026-11-28 "publish the moment the check passes", kept) |
| **Confirm** | On live, at once, the **AFTER audit** against the saved expectations; live-only Done-when items wait for their named events | **Done is set by code, only on a pass.** A failure means rollback or rework, with the reason |

The BEFORE check also checks that the release meets its ticket (move 10355): it changes only files in `in_scope` (anything
else is refused, or the scope is widened first at Plan); its staging Done-when checks pass; and the harm checks hold, as
now. Checks that can only be seen on live are named and carried to the AFTER audit, which confirms them and triggers the
daily audit (move 10354 (3)).

- **Live:** stage moves by code only (0182 §2.5; `QueueDispatch`, `PmCommand`); the Planning gate's goal, Done when and
  decisions (`TaskCall::mayGate`); the narrowed before-and-after check on staging and publish on pass (0179's notes of
  2026-11-28); Roll back; the chain test and zip check.
- **Building (#1126):** scope as a Plan exit condition and the BEFORE check's scope refusal; Done-when items marked by stage;
  the PRE-STAGE gate; the saved expectations and the AFTER audit on live; Done set only on the AFTER pass.

### 3. Flow

- **Events, not timers** (R38). A step waits only on a real check or real capacity, never on a clock. *Live* (0182 §1).
- **Dispatch order:** expedited (the Founder's recorded direction, `queue.py expedite`, #1136), then live harm, then
  priority, then due date, then oldest. *Expedite is live; the full order is Building (#1126).*
- **Kind groups:** tickets are grouped by scope, area and release type (move 10354 (1)), so one build call and one release
  can serve a group. *Building (#1126, r2's backlog step).*
- **Parallel releases on staging, published in order** (0179's 2026-12-02 order 1). *Not yet built*; releases go one at a
  time until it is.

### 4. Capacity and money (moves 10329, 10332, 10354 (4); #1136 moves 10043, 10078)

1. **The plan's rate-limit signal and the Founder's reading.** A Claude call's own weekly rate-limit status, or Jason's
   dated reading of his plan's usage, stops new calls at **85%** (Jason, 2026-12-12 ~01:22 UTC: "Raise it to 85%. That
   should allow us to prove agents are functional"). The CEO may raise it to **95%** only if 85% would halt the proving
   work (~04:20 UTC: "If you need to bump 85% up to 95% … I authorize it"), Undo back to 85. An estimate is a gauge, never a
   stop (#1117). *Live: the stop on a real signal (#1117), its threshold at 85 (#1136). Building (#1126): `UsageMeter`'s
   comment and fallback still say 75.*
2. **The real API balance** is the Founder's dated console reading minus the spend logged since, promotional credit spent
   first (it expires 2026-12-27), then purchased credit. *Building (#1126).*
3. **A reserve floor** under the balance, **$2** by default, never spent. *Building (#1126).*
4. **Earmarks are read from each service's allocation**, never asked of the Founder: the site AI's `ai_month_usd`, the
   Batch API's cap (`BatchRun`, $50 a month, 0180), and any other per-service budget on Operations (0163). When the
   allocations add up to more than the balance, a ticket opens in the CFO's lane and spend goes by priority. *Building
   (#1126).*
5. **Short of capacity means Delayed.** The ticket keeps its stage, state and release; it isn't counted as a failure, opens
   no help request, rework or Unstick ticket, and resumes by itself in priority order on the event that frees capacity. A
   delayed ticket never makes another ticket, task or state fail (move 10329). *Live: #1126 r1, release #572
   (`TaskCall::resumeDelayed`, `UsageMeter::capacityWhy`).*
6. **Prompt caching** on every repeated prefix (fixed tools, rules and decisions first, then a cache breakpoint), with
   `cache_read_input_tokens` recorded per call; a fan-out waits for the first response so the rest read the cache.
   *Building (#1126).*

There is no cap on calls running at once and no spend-per-hour limit (move 10332, which replaced that part of move 10329).
*Live: the running caps removed by #1014 (release #526) and #1126 r1.*

### 5. Guard rails trip on harm, not volume (move 10332)

A guard rail trips on: a runaway loop; repeated failure (§7's two in a stage); a call or ticket costing more than **2×** its
kind's measured norm; spend reaching the reserve floor or another service's earmark; live harm. A trip pauses **only the
offender** (that call, ticket or kind), records why on its ticket, and opens a ticket for the cause. Nothing else stops.
*Live: `TaskCall::KINDS` max turns and minutes (a stuck call ends), MAX_FAILS (2), automatic rollback on a failed live check
(0180). Building (#1126): the cost-norm, floor and earmark trips.*

### 6. Claims (check-out and check-in)

- Only in-scope files are claimed, at the start of Build (`checkout.py`). Shared files are claimed by part: `faq.md` by
  section or anchor, code by function.
- A claim is held through Build, PRE-STAGE, staging and review, and checked in by itself once the release is live and
  byte-checked (`checkout.py release-live`).
- A failed Confirm's rework re-claims first, from the newest live copy.
- A claim is returned at once on escalation, on withdrawal, or when a call ends without a release.
- A clash means Delayed (§4.5) or joining the holder's kind group, in priority order; never a forced write.
- PRE-STAGE re-reads the newest live copy and refuses a stale base. The AFTER audit re-checks the saved expectations of
  earlier releases on the same files, so a later release can't silently undo an earlier one.
- Claim-to-live time is measured per release, with a guard rail (§5) on outliers.
- *Live: file claims, the 12-hour lapse (R6, `QueueDispatch`), check-in by `release-live`. Building (#1126): claims by
  section and function, the automatic check-in on the byte check, the stale-base refusal, the earlier releases' re-check,
  claim-to-live time.*

### 7. Escalation (0182 §2.4, refined)

An escalation starts on: two failures in one stage; a guard-rail trip; a lost call; a gate held with no way forward. Code
clears what it can first. The escalation role (a session mirroring the agent, §1.2) clears what needs judgement, within the
ticket's terms (§1.4), and records "Escalation done: …" on the ticket. A Tier 5 question goes to the CEO, then to the
Founder as a Decision Brief (R20). *Live: help request → escalation (0182). Building (#1126): the "Escalation done" record and
the lost-call and held-gate triggers.*

### 8. Learning (move 10329; R0 "the system builds its own knowledge")

Every failure cause becomes a chain-test case or a check that **fails on the old code and passes on the fix**. Rules change
only by "Suggest a change to <decision>: …" backed by measured facts (R3), decided by its tier.

### 9. Measures (move 10358)

Daily on Operations, read by trend, not against fixed numbers: Done per day (rising); cost per Done (falling); repeat
failure causes (zero); escalations (rising, then falling); first-time-right; rollbacks; guard-rail trips; queue size. When
Done per day stops rising, cost per Done stops falling, a cause repeats or escalations keep rising, the system is
**spinning**: spend on that area pauses, the cause is found, and the CEO tells the Founder in one line (Jason: growing pains
are expected only while we are growing, "never spinning expensive wheels with no results"). *Building (#1126).*
*"The CEO tells the Founder in one line" is replaced by the note of 2026-12-12 (afternoon), item 7 (move 10368): spinning
goes to its lane, Operations and the digest, never to the Founder.*

### 10. Sessions vs agents

- A builder session is started only for pipeline or machinery work the agents can't yet do, or for an escalation (§7).
- On the cheapest model that does the work.
- No subagents.
- It hands off at 200k context, at a handoff point (R6).

### 11. The Founder's lane

A change from Jason enters **expedited** (§3); its Plan is written from his direction, cited, and only a Tier 5 question
goes back to him. *Live: `queue.py expedite` (#1136).*

### 12. Data and safety gates (already live, unchanged)

Backups before data changes and Undo (R5, R11); the access check and 0066's held names on every page the BEFORE check looks
at (0179, R33); no test moves real money (R29, `QuickBooksPay::guardReal()`).

### 13. The backbone (live, unchanged)

The 3-way sync (R10), the site's byte check on every release (`ReleaseWatch`), and `main` as the one copy (R2).

### 14. The front-end hold

Visitor-facing releases wait at **Ready to publish** (`Releases::agentGate`'s hold) until the back-end batches show no
rollbacks; then a first front-end batch goes. Only the Founder lifts the hold. *Building (#1126: the switch, flipped by the
CEO; the hold stays until Jason lifts it).*

## Note of 2026-12-12 (afternoon): the map of priority, stage and condition

Written by the ADR manager under ticket #1199, on the CEO's call (Jason, 2026-12-12: "document all of this"). Sources: the
CEO's and the Founder's records on #1126, moves 10359 to 10384, and on #1200 (moves 10372 to 10381). Each item is marked
**Live** (with what carries it) or **Being built (#1126)**; the nearest live behaviour holds until then (§1.4).

**1. Three separate fields on every ticket** (move 10384: "Priority … stage … and condition … are separate fields").
- **Priority.** **Critical:** live harm now, or a Founder test. **Urgent:** blocks a Launch Checklist item or other
  tickets. **Due:** has a date, and rises to Urgent as the date nears. **Routine:** everything else. Code raises a priority
  on evidence (a live alarm makes its ticket Critical; a near due date makes it Urgent) and lowers it when the harm is gone.
  *Live: the four levels (`queue.py priority`, #609). Being built (#1126): the definitions as checks, raised and lowered by
  code.*
- **Stage:** Plan, Build, Implement, Confirm, Done (§2); moved by code only. *Live (§2).*
- **Condition:** **Moving**; **Delayed**, with its reason (capacity, a claim, or a named event); **Escalated** (§7).
  *Live: Delayed on capacity (§4.5, release #572). Being built (#1126): condition as its own field, with the claim and
  named-event reasons and Escalated.*

**2. What each priority may take in each stage** (move 10384, from the CEO's proposal of 12:08 UTC). Minutes, Critical /
Urgent / Due / Routine:

| Step | Critical | Urgent | Due | Routine |
|---|---|---|---|---|
| Accept (the PM takes it) | under 1, on the state event | 15 | (queue order, §3) | (queue order, §3) |
| Plan | 5 | 15 | 60 | 240 |
| Build, to PRE-STAGE | 15 | 30 | 120 | 480 |
| Implement | 15 | 30 | 120 | 480 |
| Confirm | 5 | 15 | 60 | 240 |
| Start to Done | about 45 | about 2 h | before its date | within 1 day |

These are seeds, replaced by measured norms as they come in. They are the **most time allowed, never a hold on ready
work**: a step goes the moment its check passes (§1.3, R38). *Being built (#1126).*

**3. The conditions** (move 10384: "each condition has its entry trigger, its exit event and an expected duration").

| Condition | Enters on | Leaves on | Expected time |
|---|---|---|---|
| Moving | a stage's call starts | its exit gate passes (next stage) or another condition starts | the stage's time in table 2 |
| Delayed: capacity | §4's real capacity is short (§4.5) | the event that frees it | measured norm (no seed) |
| Delayed: claim | another release holds an in-scope file or part (§6) | the holder checks in (live and byte-checked) | the holder's claim-to-live norm (§6) |
| Delayed: named event | a step that only a named event can verify (a live-only Done-when item) | that event | measured norm (no seed) |
| Escalated | §7's triggers | "Escalation done: …" recorded | Critical 30 min; Urgent 2 h; Due and Routine 1 day |

Time in a condition is measured apart from the stage's time, with its own guard rail (§5) to its lane. *Being built
(#1126).*

**4. The Critical state starts the work** (moves 10376 and 10377). Jason, ~11:51 UTC: "the moment we discuss work and I
authorize it as critical I dont want any stalls or waiting around actions. The PM should immediately accept a critical
ticket and start its processing"; ~11:53 UTC: the trigger is the Critical state itself. Any ticket entering Critical,
whoever sets it, is taken by the PM on that event and its first call starts at once: no drain tick, backstop or timer
between. *Live: release #575 (critical-now-1126.zip, live 12:06 UTC; `QueueDispatch`, `QueueTruth`, `TaskCall`; move 10380).*

**5. Per-stage timing** (move 10379). From acceptance to live and Done, every ticket's timing is recorded per stage
(accepted; each call's start and end; PRE-STAGE; staging; reviews; publish; live; the AFTER audit; Done) and shown on
Operations per ticket and per stage against its norm (tables 2 and 3). A stage past its norm trips the guard rail (§5) to
its lane. #1200 is the first measured run. *Being built (#1126).*

**6. Confirm never waits on a schedule** (move 10369: "everything is action-triggered"). The AFTER audit triggers the
scheduled job a Done-when depends on to run at once (the Scheduler's own run path, safe twice) and verifies its result as
the event. Only a job that can't safely run on demand holds the ticket, Delayed on a named event with its reason. *Being
built (#1126).*

**7. No operational reports to the Founder** (move 10368: reporting operational events to him "folds him back into the
system"). Spinning (§9), escalations and guard-rail trips are handled and recorded by their tier (the COO's lane for flow,
the CFO's for money, the CTO's for releases) and shown on Operations and in the daily digest [Replaced by 0184 §7 note]; only a Tier 5 ruling reaches
him (§1.1). Replaces §9's "the CEO tells the Founder in one line". *Live as the rule from move 10368; the Operations and
digest view, being built (#1126).*

**8. Work never stops for usage.** Only steps that make a Claude call wait on capacity (Delayed, §4.5); code-only steps
(checks, staging, publish, the sync, the byte check, the AFTER audit's code checks) carry on. The API balance (§4.2–4.4) and
the plan's usage (§4.1) are separate pools: one running short delays only the calls that draw on it. (Set in the CEO's
brief for this note; no separate queue move.) *Live: Delayed on capacity (§4.5). Being built (#1126): code-only steps
continuing past a capacity wait, and the two pools read apart.*

**9. One scheduler call.** The cron jobs run as one sequential dispatcher call that runs each due job in turn and records
each run, in place of the separate cPanel cron lines (Jason, 2026-12-12: "cron jobs were supposed to be consolidated into a
sequential single call"; move 10370). #744 built the `Dispatcher` and it is live in measure mode (release #450); #1200, the
Founder's Critical test (move 10372: "this is the work I want us to use to input a ticket and have the system process it
from start to finish as a critical ticket and to be done now"), finishes the switch-over
(`handoffs/2026-12-10-sched-dispatch-744.md`, "Next"). *Live: measure mode (#744). Being built (#1200): the switch-over.*

**10. PRE-STAGE, BEFORE and AFTER** (moves 10355 and 10356; §2). PRE-STAGE closes Build. The BEFORE check on staging
records what was and what should be, and saves those expectations; the AFTER audit runs on live against them. *Being
built (#1126; §2's Building list).*

**11. Claims, refined** (§6): `faq.md` claimed by section; check-in at live plus the byte check; a failed Confirm's rework
re-claims first; a stale base is refused at PRE-STAGE. *Live: file claims and check-in by `release-live`. Being built
(#1126): section claims, check-in on the byte check, the rework's re-claim, the stale-base refusal.*

## What this replaces (each marked in its own file)

| Older rule | Where | Replaced by |
|---|---|---|
| A cap on gate calls running at once (`gate_calls_running_max`) | 0182, note of 2026-12-10 | §1.3, §4 |
| "Spends only inside the set limits … about $10 an hour per session (R6)" | 0182 Settled 2 | §4, §5 |
| "At most one release slot a day until 0181's gates pass" | 0180, the roster note | §3 (already lifted by 0181's note of 2026-11-28) |
| A session over about $10 in an hour is stopped | CLAUDE.md R6; playbook §R6 | §5 (2× its kind's norm, a runaway loop) |
| The weekly stop at 75% | handoffs/2026-12-11-a0-caps-usage-1014.md; `UsageMeter` (code: #1126) | §4.1 (85%) |
| Batch at most $5 a submit and $15 a day (suggestion) | 0181, note of 2026-12-03 | §4.4 (the $50 a month earmark) |
| §9's "the CEO tells the Founder in one line" when the system is spinning | this decision, §9 (marked) | Note of 2026-12-12 (afternoon), item 7 |
| The before-and-after check on staging as the release's only look | 0179 rule 2 and its notes; 0182 §2.5; CLAUDE.md R20 | §2 (BEFORE on staging, AFTER on live) |

The $5-a-submit and $25-a-week batch figures were already withdrawn by 0180's note of 2026-12-03 ($50 a month).

## Consequences

- No number holds work unless it is real capacity, money set aside, or a measured norm (§4, §5).
- Every stage gate is code; a session can't move a ticket, and a gate's failure produces a resolution, never an edit.
- #1126 builds the items marked Building, each release with a chain-test case that fails on live and passes on the build.

## Note, 2026-12-17: the ticket blueprint is the reference (Jason)

Jason, 2026-12-17 ~17:4x UTC (relayed by the senior CEO): "yes, send it with that order". The blueprint "A ticket, start to finish" ([the live doc](https://claude.ai/artifact/KX4buBpoff2pzRL5ohV2T9); the repo's copy is `claude-docs/ticket-blueprint.md`) is the reference that every ticket, agent and session follows, from request to Done. Its gaps are built in this order, and no later stage starts while an earlier one is open:

- **A. Machinery:** the verifier starts its own live read; the runaway guard rail trips on the offender; the two-pool rule; every role active; terms locked at the Plan gate; the plan-slot gap.
- **B. The catcher:** ControlSensor widened to every path behind TicketGuard, then the readiness lines, then browser error reporting (#2109).
- **C. Intake routes:** the routes listed in the blueprint's Step 1.
- **D. The rule/FAQ mismatches,** and a code check for each step that holds a ticket when the step is skipped.

The trial is scored through Dec 23 on three measures: first-time-right at 70% or better, Jason's requests live within their expected time, and the open queue falling.

## Note, 2026-12-18: converted to the support queue (Jason; decisions/0184)

Jason, 2026-12-18: a **support queue** replaces the development Work queue as the place every request is taken in and
managed ([0184](0184-the-support-queue.md); `claude-docs/support-queue-design.md`). This note converts this decision in
place; no text above is deleted (R3).

**Kept unchanged:** §1 (principles), the tiers (0180), §4 capacity and Delayed (§4.5), §5 guard rails, §6 claims (extended by
0184 §4: parts reserved at plan approval, locked at Build start, controlled from a "Claim files" task), §7 escalation, §8
learning, §9 measures, §12 to §14.

**Converted:**

| Here | Now |
|---|---|
| "Work queue", "ticket" as a development item | A support-queue ticket; development is one kind of resolution task (0184 §1) |
| §2's four stages Plan, Build, Implement, Confirm, moved by code | **[Replaced by 0184 §3 (2026-12-18)]** Planning, Design, Build, Package, Release, Verifying; each a go/no-go with evidence. Only code moves a status (0184 §2) |
| §2's BEFORE check on staging and AFTER audit on live | **[Replaced by 0184 §3]** the staging look is retired; checks move to Design, Build, Release's smoke check and Verifying |
| Stage (Plan..Done) and condition (Moving, Delayed, Escalated) as fields (note of 2026-12-12, item 1) | **[Replaced by 0184 §2]** one **status** of nine; Delayed kept, mapped to Pending or a capacity wait |
| Time allowed per stage (note, item 2) | Seeds kept; now per status (0184 §2) |
| "Done is set by code, only on a pass" | Resolved is set by code, only on a Verifying Go (and a delivered Reply) |

The blueprint (`claude-docs/ticket-blueprint.md`) carries the same conversion and keeps its decision tree.
