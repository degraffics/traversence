# The agent pipeline: one plan, built right from the start (2026-12-11)

Jason, 2026-12-11 ~00:45 UTC: "Make the plan for pipeline with every need and function for agents, sessions, tools, and
procedures addressed based on building to be right from the jump. Then implement, run, measure, adjust to make what didn't
work with that will make it work." And: "I want these agents working correctly."

The plan is built on a verified map of the pipeline as it is: `handoffs/pipeline-map-2026-12-11.md`. That map gives every
stage's owner, trigger, records, check and failure path; the state of every link today, with evidence; 19 silent failure
modes (S1–S19); and 12 blind spots. File and line references below are the map's (live mirror, Sync ec77d13).

## 1. What "working correctly" means (the measures)

Every ticket goes intake → Planning gate → approvals → design (when it changes a page) → plan → draft → check → apply →
staging → Live → byte check → verify → Done. Each step is done by its role's agent call. A session acts only on an open
help request. It's measured from the site's own records, never GitHub's run status:

| Measure | Source | Today (2026-12-10) |
|---|---|---|
| Tickets reaching Done through the agent flow | control_log "Task #N done" + StepLedger | 1 (#42) |
| Agent-sent releases live | releases/inbox commits by the apply call | 4 |
| Steps by agent / escalation / substitution | build-requests.json `steps` | 2,711 / 96 / 246 (84.7% agent) |
| Time in each stage (median, oldest) | stage moves | not measured yet (C5) |
| Open help requests and their age | build-requests.json `help` | 13 |
| Usage | session costs + task-call costs | ~38% of the week (Jason, 23:15 UTC) |

The targets are Jason's to set. **Suggested:** Done through the agent flow rising every day; substitution under 5% of
steps; no stage with work waiting and nothing produced for longer than its watch limit; a help request answered within the
hour.

## 2. The stage contract

For each stage: its owner and agent call, the record that proves it, its failure path and its watch. A stage missing any
of the four is a plan item below.

| Stage | Owner (agent call) | Proof (record) | On failure | Watch (liveness) |
|---|---|---|---|---|
| Intake | system / sessions / Founder | the ticket row | n/a | meta-ticket growth (C5) |
| Planning gate | PM scope call | gate fields set | asked → answerer (B4) | open questions by age (C5) |
| Approvals | tier's approve call | "Tier N review: pass/changes" | changes → done, back to owner | approvals waiting by tier (C5) |
| Design | designer mockup call; reviewer call | mockup at 1280/390; review verdicts | changes → next round (B1, B2); no page → code (B3) | design rounds per ticket (C5) |
| Plan | PM collect call | scope + brief | asked → answerer (B4) | Ready with no plan (C5) |
| Draft | the site's fast lane, batch as fallback | "Fast draft … sent" / batch answer | why it fell back is recorded (A1) | fast vs batch share, answers per hour (C5) |
| Draft check | DraftCheck (code) | pass / questions / redraft | redraft at once; 2 real faults → help | pass rate, time to pass (C5) |
| Apply | PM apply call → send.py → land.py | zip in main's inbox | failed with why; never "done" unlanded (A4) | last apply, Ready-with-pass waiting (C5) |
| Staging → Live | site + before-and-after | release state | withdrawn → back to Building (B6) | stuck on staging (exists) |
| Byte check | ReleaseWatch | "Live, byte-checked" | GitHub unread → ticket (C1) | unread minutes, unchecked releases (C1) |
| Verify | PM verify call | outcome done | own fail → agent's next step; can't observe yet → wait (B7) | Confirmation age (C5) |
| Done | GaugeTasks::advance (code) | cleared_at | n/a | Done per day (C5) |
| Help → session | hourly help session (now); COO rule in code (D1) | answer record | escalates by tier | help age (C5) |

## 3. The build, in dependency order

### Procedures that apply to every item
- **One pipeline change at a time.** No two releases touching the pipeline's files (TaskCall, GaugeTasks, QueueDispatch,
  DraftCheck, TeamRunner, ReleaseWatch, StepLedger, tools/pm-task, the workflows) are in flight together.
- **Proven before it goes live.** Every pipeline release runs the full pipeline test set on MariaDB (tools/pm-task,
  batch-tests, queue-tests, queue-dispatch-tests, step-ledger, returns-checks, task-call), and from C6 on, the canary ticket
  on staging. Its handoff names the stage measure that will show it worked.
- **Measured after it goes live.** The item is done only when its measure moves on the live records.
- **Usage.** Session work is lean: one item or group per session, under about 150k context, its cost reported.
- **Limits are Thresholds settings**, each with a suggested default and its reason, ruled at Tier 4 (Jason, 2026-12-10).

### Phase A: unblock delivery, and let agents fix their own pipeline
Built by lean sessions, one at a time. These block the agents, so agents can't build them.

| # | Item | Map ref | Tier |
|---|---|---|---|
| A1 | Release #524 live (fast lane with no daily cut-off; why a draft fell back is recorded on the ticket). Move pm_draft's limits and the 10% reserve into the Thresholds register, next to the AI cap's month-to-date | S1, S2, fix 1–2 | 2; the values are Tier 4 to confirm |
| A2 | G32: a task call's claim is kept until its outcome; the "was silent" label fixed | S5, fix 3 (#1031) | 2 |
| A3 | A path for tools-only tickets: a plan may name tools/ and .github/; their apply lands on main with no site release | S14, fix 4 | Suggest a change to 0182 §2.1–2.2 (this plan's approval decides it) |
| A4 | G33: land.py commits and lands a zip nobody pushed | fix 5 (#1032) | 2 |
| A5 | Lost task calls: no outcome past the kind's time → machinery "call-lost", not counted, one retry. Claude Max limits and action errors become machinery too | S4, S15, fix 11 | 2 |
| A6 | Stop the meta-ticket loop: privacy and stall steps skip each other's tickets; an Unstick or check ticket inherits its parent's gate. Then consolidate the 196 meta tickets into their roots (with Undo) | S7, fix 10 | code 2; the clean-up 3 (PM, with Undo) |
| A7 | Effect-based review replaces the agents' fence (Jason's ruling, #1014 move 6005): an apply is stopped only by the Team's front:<id> hold; an agent release whose after look changes no visitor-facing page publishes on its checks; one that does holds on staging for the Design reviewer's and its Tier 4 executive's records, then publishes, or is withdrawn on "changes"; never to the Founder (Tier 5 territory by tier). Release #527 (a7-effect-review-1014.zip), PR #2230. **Done when live**: see handoffs/2026-12-11-a7-effect-review-1014.md | cause: #767, #1031, #1033 fenced since #510 | 5 (ruled) |
| A7b | The hold starts its reviews: an agent release held for its visitor-facing reviews starts the design-review call and the Tier 4 executive's approve call on its ticket by itself (today it names the records and waits) | A7's follow-on | 2 |

**Exit check for Phase A:** fast drafts flow again (records hourly); an apply call lands a release live with no session;
no new meta tickets for 24 hours; open tickets back under ~300.

### Phase B: the Planning and design gates have an answerer for every question
Built by the agents through the pipeline (A3 lets them). Sessions step in only on help requests.

| # | Item | Map ref | Tier |
|---|---|---|---|
| B1 | G31: a review asking for changes is a done call | fix 6 (#1030) | 2 |
| B2 | G34: re-reviews check only what they asked for and what changed | fix 7 (#1033) | 3 |
| B3 | "Changes no page" decided by code (no page path in the words → notpage, with Undo) | S6, fix 8 | 3 |
| B4 | An answerer for call questions: each open "asked" question goes to its role's call, within that role's authority; Tier 5 goes to a Decision Brief. R5's link question is answered "already set" (Jason's ruling 3) | S6, fix 9 | 3; R5's wording is Jason's (G18) |
| B5 | High-risk drafts at Building get their Tier 4 executive's review call, and the hold says why | S13, fix 12 | 4 |
| B6 | Withdrawn release → back to Building; data fix for #149, #169 | S8, fix 13 | 2 |
| B7 | Verify "wait until <event>" (#678, already ruled) | fix 14 | ruled |
| B8 | Design auto-approval and tests: verify S18 first, then fix | S18, fix 23 | 3 |
| B9 | **Done needs a passing verify:** GaugeTasks::advance closes a ticket only when its last verify outcome after the release went live is done, not on the byte check alone. #21 and #370 were closed at 21:21 UTC on 2026-12-10 with failed verifies; they return to Confirmation (data fix, with Undo). Found 2026-12-11 (move 5275) | new | 2 |

**Exit check:** no "asked" question older than an hour without its answerer's call; design rounds settle within 2; tickets
move Planning → Building without a session.

### Phase C: the pipeline sees itself
Built by the agents.

| # | Item | Map ref |
|---|---|---|
| C1 | ReleaseWatch alarms: GitHub unread for N minutes; a release about to leave the window unchecked; never mark a release with tickets as done unchecked | S9–S11, fix 15 |
| C2 | Moves window guard: never drop moves the site hasn't applied; the pull drains until empty | S12, fix 16 |
| C3 | Mirror checkout in scope and collect calls | fix 17 (#891) |
| C4 | Claims holds said on the ticket; keep a fast draft's paid answer when its save fails; export the hold of the current stage | S16, S3, S19, fixes 19, 24, 25 |
| C5 | **Stage watch:** for each stage, work waiting and nothing produced for longer than its limit (Thresholds) → an alarm → a ticket (item 5 machinery). The liveness gauges of the map's §4 shown on the Work-queue page | §4, fix 20 |
| C6 | **Canary:** one test ticket run through every stage on staging, daily and before every pipeline release; an alarm names the stage where it stops | new |
| C7 | Throughput: drafts per run as a Thresholds value | fix 18 (Tier 4 value) |

**Exit check:** every stage has a watch; the canary passes daily; a break is alarmed within its watch limit, not found by
hand.

### Phase D: escalation without the CEO
| # | Item | Map ref | Tier |
|---|---|---|---|
| D1 | The escalation flow in code: help request → the COO's rule (a launch gate within budget is automatic; money goes to the CFO) → a session started by the hourly help task with the request's brief → the release back on the same ticket. Replaces the manual intake rounds | S17, fix 21 | 4 (COO/CFO by rule) |

**Exit check:** help requests answered within the hour with no CEO action; escalation latency on the Work-queue page.

### Tier decisions waiting (not code)
G5 money (CFO Tier 4, then Jason), G6 Tier 5 briefs, G7 nightly pass, G9 Tier 4 reviews, G12 #744's switch (Tier 3), G19
security (Tier 4), #21's sandbox 401 (Jason confirms the keys are set: check which Intuit app issued the connection's token), R5's wording (Jason). These are on his office list.

## 4. Run, measure, adjust
- **Run:** the agents work the queue continuously; the hourly help session answers help requests.
- **Measure:** a short report from the records twice a day: the table in §1 plus each stage's flow. Every phase's exit
  check is read from the records.
- **Adjust:** a stage that misses its watch, or an exit check that fails, gets its cause verified from the records and goes
  into this plan as an item in order. It's built under the same procedures. Nothing is fixed outside the plan.

## 5. What the CEO does differently
- Plans from the map, not from failures; the map is updated with each item.
- Starts a session only for a Phase A item, an approved plan item that agents can't yet build, or a help request.
- Reports usage with every status.
- Never reports progress that the records don't show.
