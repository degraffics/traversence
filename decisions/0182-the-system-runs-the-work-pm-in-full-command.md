# 0182: The system runs the work; the PM is in full command and calls sessions for tasks

Status: **accepted** (Jason, 2026-12-04 ~01:35 UTC, to the CEO, after discussing it: "I want to see this pushed through and
I will try it live and respond"). It was worked out in conversation from his direction at ~01:10 UTC ("write this for the
system to manage, and how the PM calls sessions for specific tasks. Move rules, recurring processes, and reporting to the
system... Consider this the most important concept we need fleshed out and built asap"). Where the sections below and
the "Settled" list differ, the Settled list governs. The discussion log is
`research/discussions/2026-12-04-system-runs-the-work.md`.

## Settled with Jason (governs)

1. **Speed.** Every step runs on its event: a fetched batch answer is applied at once, and a recorded approval starts
   the next step at once. A 5-minute backstop catches only what no event reached ("action triggers, 5 mins checks,
   nothing should sit unnecessarily"). Stall times by priority: P1 1 hour, P2 4 hours, everything else 12 hours at most.
2. **Spending.** The PM spends only inside the limits already set, every call counted on its ticket: task sessions on
   Claude Max (about $10 an hour per session, R6), the Batch API at $50 a month (0180:306), the platform's $40 AI cap
   (0180:389). Its charter line "never spends; every step is $0" becomes "spends only inside the set limits".
   **Replaced by 0183 §4 and §5 (2026-12-12):** the session's "about $10 an hour" gives way to real capacity (the plan's
   rate-limit signal at 85%, the real API balance, a reserve floor, earmarks) and guard rails that trip on harm.
3. **Approvals.** The PM approves Tiers 1–2 itself. For Tiers 3–5 it obtains the approval: it asks the area's manager,
   the executive or the Founder (a Decision Brief), chases on events and at the backstop, and acts the moment the
   approval is recorded. An approved plan authorizes its whole chain (R3a).
4. **Task sessions** start through GitHub Actions (`claude-code-action` on the Max token), with the PM's brief and a
   limit on turns, time and cost per task.
5. **Rules** are generated in this repo (`rules.json`) from CLAUDE.md and the decisions, and read by the site and by
   `send.py`.
6. **Progress** is seen on the Work queue page (/admin/config/work-queue) and on each ticket's timeline. The page shows
   what's moving now, what's waiting on approval, what's stuck, what's done today and spend against each limit. The PM
   answers questions in its conversation from the records. Jason gets only Tier 5 Decision Briefs, live-harm alerts and
   the daily digest.
7. **Accuracy.** The PM moves a stage only on evidence (tests, Live, byte-check). On every event it reconciles each
   ticket against reality (a stage with no activity, Live without a byte-check, an answer not applied) and fixes or
   raises the mismatch at once.

## Why

Long-lived sessions are the weak point. On 2026-12-03 and 12-04 they broke the same rules again after each hand-off
(Tier 5 only, suggest-never-invent, silence, batch-first). They handed off at 320k–735k context instead of 200k, and
seven session-manager generations ran in about 36 hours. The session chain reached the platform's lineage limit (depth 7
of 8). Their lessons lived in prose that the next session didn't read (review of 2026-12-04, summarized in
`handoffs/ceo-2026-12-04.md`). The site, meanwhile, already holds the queue, the PM's gate, its records and its incidents
in code, and those behave the same every time.

## What's already set (cited, not invented)

- The routing rule, cheapest first (0180, note to §6, Jason 2026-11-27): (1) code and templates, $0; (2) the API for
  focused calls, batched when it can wait; (3) sessions (Claude Max) only for multi-step reasoning and build work.
  `TeamRunner::STEP_AI` holds each step's order.
- The PM (8) owns every ticket from intake to Confirmation. It gates Planning → Building in code and offers ready tickets
  through `build-requests.json` (`QueueDispatch`, live; 0179 "Building: the Project Manager moves tickets by itself").
  Today "the site can't start a Claude session: the session manager picks the ticket up" (QueueDispatch.php header).
  **That sentence is the gap this decision closes.**
- Every session documents its work on its ticket: `record()` with start, end, results, incidents (#200 r2).
- The escalation flow (0180, note of 2026-12-02): agent → PM help request → COO approves by rule → a session → the
  release comes back on the same ticket.
- Batch for drafting (0180 §6 note; `tools/batch/batch.py`; $50 a month of API credit, Jason 2026-12-03).
- A Claude Code workflow already runs in GitHub Actions on the Max plan's token (`.github/workflows/claude.yml`,
  `anthropics/claude-code-action`, `CLAUDE_CODE_OAUTH_TOKEN`).

## The decision

### 1. The system is the memory and the manager; a session is a task call

A session has no standing role, no successor and no hand-off. The PM starts it for one task on one ticket. It gets
everything it needs in a **Task Brief**, does the task, records the result on the ticket and ends. Continuity lives in
the ticket (its records, History, batch answers and release), never in a session's context. When a session fails, the PM
records why and starts a fresh task call; nothing has to be handed off.

### 2. How the PM calls a session

1. **Route (code, $0).** When a ticket is ready, `TeamRunner::route()` picks the cheapest step that can do it:
   code → batch (drafting, review, diagnosis from collected facts) → a session task. A session task is chosen only
   for steps that need the repository and tools: **apply** (a fetched batch answer onto the live mirror, tests,
   `send.py`), **verify** (a live check after Live), **collect** (gather logs and files into a batch prompt).
   Drafting is never a session task.
2. **Brief (code, $0).** The PM writes the Task Brief from the ticket, in a fixed format:
   - its id, goal and Done when;
   - its scope (the paths it may touch, from its plan) and the batch answer to apply;
   - the rules that apply (§3, only these, each with its source);
   - its limits: max turns, minutes and dollars, set per task kind;
   - what it must leave behind: the records it writes, the release it sends, its result line.
3. **Dispatch (event, R38).** The PM sends a `repository_dispatch` of type `pm-task` with the brief, the same way
   `AuditClock::dispatch` already asks GitHub. A new workflow, `.github/workflows/pm-task.yml`, runs
   `claude-code-action` headless with the brief as its prompt. It runs on the Max token (0180 §6 (3)), with
   `--max-turns` and a job timeout, one task per run, and a concurrency group per ticket.
4. **Report (code).** The task call writes `queue.py record` lines as it works (start, files, release, result, end with
   cost). The workflow posts its outcome to the ticket. A timeout, refusal or failed check becomes an `incident` record
   and the PM's help request, never a retry loop. Two failed calls on one ticket send it to the escalation flow.
5. **Confirm (code).** `ReleaseWatch` and the before-and-after check judge the release, and the PM moves the ticket
   **[Replaced by 0183 §2 (2026-12-12): the BEFORE check on staging and the AFTER audit on live judge it; code moves the
   stage]**. The
   session never moves stages (R0; 2026-12-03 ruling that machinery sessions never lane or route).

### 3. Rules live in the system, scoped and enforced

- **One rules table** on the site (`system_rules`). Each rule has its id (R#, decision §), one line of text, its source
  and date, its scope (all, a role, a task kind, an area or path) and its check (the code or test that enforces it, or
  "none yet"). It is generated from CLAUDE.md's R-lines and the decisions' dated notes, not typed twice. A rule replaced
  by a later note is marked replaced, so a stale line can't be served.
- **The brief carries only the rules in scope** for its task, so no session reads 764 lines to find what applies.
- **A rule without a check is a gap the PM tickets.** A rule broken twice gets a check before it gets more words. The
  checks run in `send.py`, CI and the pipeline, so they hold whatever the session read.
- New rules enter only from a decision or Jason's dated words, through the ADR check. A session never writes a rule.

### 4. Recurring processes move to code and workflows

Each of these leaves the session manager and becomes an event-driven job (R38), recording on its ticket:

| Process | Moves to |
|---|---|
| Batch submit, poll with backoff, fetch, blank-check, cost | `batch.yml`, run by the PM's batch request; records on the ticket (merges the ticket of move 879) |
| Delivery verify and `checkout.py release-live` after each Live | the Live event's workflow (#667's event step) |
| Sync start and byte-check | already `ReleaseWatch` (#403/#404) |
| Stall (12 h) and silent claims | `QueueDispatch` / `TeamRunner` on events; the timer only for silence (move 902) |
| Session usage, cost and loops | gone: task calls have max turns, a timeout and a per-task cost cap |
| Tier 4 reviews (CIO, CFO…) | batch review jobs whose verdict is recorded on the ticket; a session task only if the review needs the tools |

### 5. Reporting comes from the system

The Work queue page (#282) and the daily digest are built from the records: each ticket's stage, its task calls, batch
jobs with their cost, incidents per rule, and spend per ticket and month. Jason sees progress there, not in session
chat. Decision Briefs (Tier 5) are sent by the site (`queue.py brief … send`, GaugeTasks). Only the CEO session talks
with Jason, and it reads from the same records.

### 6. What stays a session

The CEO, as Jason's conversation, and nothing standing beyond it. The session manager retires once §2 and §4 are live:
its last task is to hand its open items to tickets. Builder and reviewer sessions stop being started by hand.

## Build order (each one ticket, drafted by batch; applied by a task call once release 2 is live, by the one applier until then)

1. **Batch on the record:** `batch.yml`, so batch jobs are submitted, polled with backoff and fetched with no session,
   and each submit and fetch (with its cost and answer) is recorded on its ticket. This widens move 879.
2. **The PM calls a session:** the Task Brief, the `pm-task` dispatch, `pm-task.yml` and results back to the ticket.
   Task kinds: apply, verify, collect; scope and approve added by the note of 2026-12-10 (Jason's ruling 3).
3. **The PM in full command:** charter changes per Settled 2, 3 and 7. Event triggers and the 5-minute backstop; stall
   times by priority; obtaining and chasing approvals at Tiers 3–5; reconciliation; spending inside the set limits.
   This covers moves 900 and 902.
4. **Rules in the system:** `rules.json` generated from CLAUDE.md and the decisions, scoped into each brief, read by
   `send.py`, with a ticket opened for any rule that has no check.
5. **Recurring jobs out of sessions:** delivery verify and `release-live` on the Live event (#667), and Tier 4 reviews as
   batch jobs.
6. **Progress:** the Work queue page (#282) and each ticket's timeline, the PM's conversation answering from the
   records, and the daily digest.
7. **Retire the session manager:** its open items become tickets.

**Note (Jason, 2026-12-04 ~02:35 UTC, "A", on the CEO's brief after consulting the Dec 3 CEO): the bootstrap and the order.**
(1) **Bootstrap rule, until release 3 is live (then it closes by itself):** Tier 3–4 verdicts (the CFO, the Release & QA
Lead, any Tier 4 role) run as batch review jobs, each written from that role's `TeamRunner::CHARTERS` text. The one
applier session submits them mechanically, as the system's hands, and the verdict is recorded on the ticket as that role's.
This is the one exception to "no session submits batches". (2) **Release 0 comes first:** the site reports the
`team_runner` switch state (read from the site, never assumed), and one test ticket runs end to end on staging (PM gate →
Tier 4 batch verdict → publish on pass → sync). Nothing ships on "the system will approve" until that has passed once.
(3) **Tier 4 reviews as batch jobs** move from build step 5 into step 1. (4) **#410:** the existing verdict event is
re-fired, with no hand publish. If it still holds, a read-only look names the gate (`Releases::agentGate` or the event),
and the cause becomes a P1 code fix. (5) **No session does an agent's job.** What an agent can't do yet waits, visibly, on
the Work-queue page. The session review of #286 (5f0ace80) is advisory only. (6) **No session chains.** Jason opens the next
CEO himself, and the CEO hands off under 200k.

**Note (Jason, 2026-12-04 ~17:25 UTC, "A"): the decision tree follows approved decisions.** The decision tree is brought in
line with decisions/0180 V12 (the roster: the IT Manager retired; the Release & QA Engineering Lead and the Data & Trust
Governance Lead added, each with a charter in `TeamRunner::CHARTERS`; eight middle managers) and with this decision's
Settled list (spending inside the set limits, the PM obtaining Tier 3–5 approvals, task calls and batch, publish on pass,
no daily batch, each row's columns saying what the step really does). A rule change that carries out a decision Jason has
accepted keeps his tree approval: the panel names the decision and lists the rules that changed, and the fingerprint
moves with it. Only a rule change that no accepted decision covers clears the approval and returns the agents to
Planning. Changing a fence (the stage ceiling or the reach) stays his press.

**Note (Jason, 2026-12-04 22:12 UTC, "Yes"): the PM's confirm checks read the live site themselves.** A task call at
Confirm may run `live-read.yml` (the test account, read-only, the named admin pages, kept one day) without Jason's call.
Releases already go live by themselves once their checks pass (R5, Settled 4); R7's "live-site actions only on Jason's
call" covers only a session acting on the live site by hand (pressing the live admin's buttons, changing live records
outside a release). A read is not an action. (Wording approved by Jason, 2026-12-04.)

**Note (Jason's ruling 3, 2026-12-10, #628 moves 1990 and 1993; carried out by release gate-calls-628): agents process any ticket under
their role.** The session task kinds are apply, verify, collect, scope and approve (`TaskCall::KINDS`, `TeamRunner::SESSION_TASKS`).
A **scope** call is the Project Manager's: on a Planning ticket whose gate misses its goal, Done when or decision, it does the ADR
manager's check (R3, R20), fills those from the ticket's words and the decisions they cite (`queue.py goal`, `done-when`, `adr`; only the
running scope call may, `TaskCall::mayGate`), or records one precise question; the owner stays the PM's single-owner lock. An
**approve** call is the tier's role (Tier 3 the lane manager, Tier 4 the executive over it, the CFO for money; `PmCommand::approverFor`),
with the Prior Ruling Check, and records "<role> Tier N review: pass|changes|tier 5 — …": a pass is the approval (`PmCommand::approve`),
changes a help request, tier 5 the Founder's Decision Brief, which the CEO takes to Jason (R20). Both start on the ticket's hold
(`QueueDispatch::gateRun`, the drain and every dispatch, R38) and on the stall step; at most `gate_calls_running_max` run at once
(Thresholds, Tier 4 to confirm) **[Replaced by 0183 §1.3 and §4 (2026-12-12): no cap on calls running at once; removed in code by
#1014, release #526]**. A done call that left its gate unfilled with no question, or gave no verdict, failed; failures are
counted per kind since the last resolution and go help request → escalation as §2.4. Neither ever moves money (R29) or a stage.
