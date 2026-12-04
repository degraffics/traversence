# Discussion draft: the system runs the work; sessions are task calls the PM makes

Status: **became decisions/0182 (accepted 2026-12-04)**; was a discussion with Jason (he said 2026-12-04: "It is not a decision yet we are conversational discuss this. Once we form our thoughts and agree we can write it as a decision and issue a ticket."). Started (Jason, 2026-12-04 ~01:10 UTC, to the CEO: "write this for the system to manage, and how the PM calls
sessions for specific tasks. Move rules, recurring processes, and reporting to the system, so it doesn't tax usage and is
localized and consistent in a way that sessions fail to be. Consider this the most important concept we need fleshed out
and built asap."). Drafted by the CEO (session_01CXLi5ikaekh9wqHbiZfE3e). It is his stated direction, so it is the ruling
(R20); the wording below is the CEO's design for it, checked against what's set (R3), and goes to the ADR check before
it reads `accepted`.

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
5. **Confirm (code).** `ReleaseWatch` and the before-and-after check judge the release, and the PM moves the ticket. The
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

## Build order (each one ticket, drafted by batch, applied by a task call once §2 exists)

1. **Batch on the record** (move 879, widened): `batch.yml` plus records on the ticket.
2. **The PM calls a session**: the Task Brief, the `pm-task` dispatch, `pm-task.yml`, and results back to the ticket.
   Starts with the task kind **apply**.
3. **Rules in the system**: `system_rules` generated from CLAUDE.md and the decisions, scoped into the brief, and "rule
   without a check" tickets.
4. **Recurring jobs out of sessions**: delivery verify and release-live on the Live event, event-driven stall (move 902),
   Tier 4 review as batch.
5. **Reporting**: the Work-queue page (#282) and the digest read task calls, batch jobs and incidents.
6. **Retire the session manager.**

Until release 2 is live, the session manager starts task-scoped Builders by hand with the same brief format, one task
each, and archives each when its task ends.

## Open (for the ADR check, not Jason)

- Whether task calls run on the Max token (plan usage, 0180 §6 (3)) or the API key (the $50 a month credit). Default:
  the Max token, per 0180 §6; the per-task caps bound it either way.
- Whether `system_rules` lives on the site or as a generated file in this repo that the site reads. Default: generated
  in this repo (`rules.json`), read by the site and by `send.py`, so both apply the same list.

## Discussion log

**2026-12-04 ~01:25 UTC, Jason, on the CEO's seven adjustments to the PM:**
- "speed is important, action triggers, 5 mins checks, nothing should sit unnecessarily." Every step runs on its event.
  The backstop sweep runs every 5 minutes, not 10. A fetched batch answer goes to apply the moment it lands, not "within a day".
- "We've set spend limits, so allowances, review and confirm." The PM spends inside the limits already set, with no new
  allowance. What's set: sessions on Claude Max (0180 header line 11; R6: about $10 an hour per session, then stopped);
  the Batch API at $50 a month (0180:306, Jason 2026-12-03, "A"); the platform's $40 AI cap (`Thresholds::ai_month_usd`,
  0180:389); the CEO's $20. The agents' separate $40 isn't built (0180:10). The `never: spends` line in
  `TeamRunner::CHARTERS` and "every step is $0" have to change to "spends only inside these limits, every call counted".
- "the tier process allows PM to get approvals for t3-5 as well the direct t1 and 2 levels, so authorized decisions allow
  PM to keep things moving." The PM approves Tiers 1–2 itself. For Tiers 3–5 it obtains the approval: it asks the area's
  manager, the executive, or the Founder through a Decision Brief, chases it on the event and at the backstop, and acts
  the moment it is recorded. An approved plan authorizes its whole chain (R3a), so nothing waits for a second approval.

**2026-12-04 ~01:30 UTC, Jason: "Settled."** He settled the two open parts on the CEO's defaults:
(1) a task session starts through GitHub Actions (`claude-code-action` on the Max token), with the PM's brief and a limit
on turns, time and cost per task; (2) the rules list is generated in this repo (`rules.json`) from CLAUDE.md and the
decisions, and read by the site and by `send.py`, so both apply the same list.
