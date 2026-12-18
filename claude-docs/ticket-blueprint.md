<!-- Exported from the Claude Doc https://claude.ai/artifact/KX4buBpoff2pzRL5ohV2T9 (rev 51), 2026-12-18. The repo is the authority from now on (Jason, 2026-12-18; decisions/0184 §8): the Claude Doc is a working view, and a change agreed there is written here the same day. Parts 1-4 below are the reshaped blueprint; the earlier (2026-12-17) text follows in full as "Earlier text, kept" (R3), with what each part replaced marked. -->

# A ticket, start to finish

Dec 17, 2026 · @Jason

Every request becomes a support-queue ticket and moves through set statuses to Closed. When resolving it means changing the site, that work runs through a separate change process with a gate at every stage. Reshaped 2026-12-18 to the approved support-queue concept (decisions/0184, `claude-docs/support-queue-design.md`). The repo copy is `claude-docs/ticket-blueprint.md`.

**Two layers:**

1. **The ticket's life:** Incoming, Diagnosing, Evaluating, Resolving, Verifying, Resolved, Closed, plus Escalated and Pending at any point. Every ticket goes through these.
2. **The change process:** Planning, Design, Build, Package, Release. It runs inside Resolving, only for tasks that change the site, and each stage must pass its gate before the next begins.

**Rules for every step:** only code changes a status, on the event that moves it. Every change and action writes a line to the ticket's thread. Every process has set parameters and a go/no-go result. A status held past its time allowed escalates one tier.

# Part 1. The ticket's life

## 1. Incoming

- **What happens:** the request arrives and becomes one ticket, with its Ticket # (TRV-YYYYMMDD-NNNNN), Channel, Category, Area and Badge set at intake.
- **Channels:** Founder, Staff, Customer, Business, Audit, System, Agent. Most arrive from buttons, actions and form submits with predefined data. The channel must supply the category and area; if it can't, the channel's form is fixed.
- **One problem, one ticket:** a repeat adds to the open ticket. **An alert escalates the ticket it affects; it never opens a new one.**
- **Leaves when:** an owner picks it up (Diagnosing). Jason owns tickets for now.

## 2. Diagnosing

- **What happens:** find the cause and confirm the category and area. A correction is recorded with its reason.
- **Action:** Diagnose (code first; an agent or Batch reads what code gathers).
- **Go:** cause and area found (Evaluating). **No-go:** a duplicate or already settled (Closed, citing the source), or it can't be reproduced (Pending · Requester reply).

## 3. Evaluating

- **What happens:** review the diagnosis and decide the tasks that will resolve it, from the category's playbook. Each task has an owner, a defined action and a Done when written as a check (page, account, element, expected value).
- **Applies the decision tree** (Step 2 below, kept), which sets who decides, at what tier, and whether a ruling is needed.
- **Go:** tasks set (Resolving). **No-go:** a ruling is needed above this tier (Escalated).

## 4. Resolving

- **What happens:** the tasks are carried out, each by firing its action from the ticket and getting its go/no-go result back in the thread.
- **Task types:** Reply, Correct data, Change setting, or a site change. A site change runs the change process in Part 2.
- **Go:** every task is done (Verifying). **No-go:** a task fails; it's re-run or re-planned, with the reason in the thread.

## 5. Verifying

- **What happens:** a fixed code procedure checks each Done-when item on live, by its page, account, element and expected value. An environment pre-check runs first.
- **Result:** each item is Go with its evidence, or No-go naming the item and why. "Couldn't check" (the environment) escalates; it doesn't fail the ticket.
- **Who:** the procedure, which reports a confirmed result as standard: Go or No-go with its evidence. A result without evidence is never a Go. The builder never verifies its own work. *[Replaced 2026-12-18: "Until it has passed 10 tickets correctly, Jason or a session running the same procedure confirms."]*
- **Go:** Resolved. **No-go:** back to Resolving, with the failed item named.

## 6. Resolved

- **What happens:** the requester is told. The Reply is Go only once delivered (by the site's email and in their account inbox); a bounce or failure escalates.
- **Leaves when:** the requester confirms, or 3 days pass (Closed). "Not fixed" sends it back to Diagnosing.

## 7. Closed

Finished. It reopens only if the same problem is reported again.

## At any point: Escalated and Pending

- **Escalated:** the decision tree moves the ticket up a tier for a decision or help; the badge shows the new tier (for example Critical III to Critical IV). It returns to its status when the higher tier acts. Past its time, it rises again. Tier V is Jason, by a four-part Decision Brief answered with a button.
- **Pending · action:** waiting on a named action. The sub-classes are Requester reply (reminder at 2 days, closed at 7), Other ticket (linked), Outside service (named) and Scheduled date. It returns by itself when the action is done.

# Part 2. The change process (inside Resolving)

Each stage has one job and a gate. A release receives valid, ready files; problems are designed and built out before release, and Verifying catches the unexpected.

## A. Planning

- **Does:** runs the decision tree; cites the decisions it rests on; settles governance (lane, tier, high-risk territory, the Prior Ruling Check); obtains any ruling, including Tier V; sets the scope and the files touched; writes each Done-when item as a defined check.
- **Claims:** on approval, the parts it will change (by function or section) are **reserved** through a Claim files task.
- **Gate:** every decision settled and cited, and no open governance question. Nothing enters Design with a ruling pending. Go also requires an integration map: the path end to end (for an admin page: manifests, router, section render, endpoint, library, tables); the data and structures it reads and writes, and where they live on live versus in the repo (for example, migrations run at release and aren't kept on live); the existing tools and functions it reuses, cited; the new tools and functions it needs, each built before Design; and, for each Done-when, the tool and account that will run it on live. A Done-when with no tool to run it is a No-go at Planning (Jason, 2026-12-18 ~17:25 UTC).

## B. Design

- **Does:** the mockup at 1280 and 390, every state (empty, error, recovery), wording, brand, simplicity, what each account type sees, and privacy and held names on every surface.
- **Gate:** design approved, plus the Tier IV sign-off if a high-risk territory is touched. Design confirms the integration map before it passes.

## C. Build

- **Does:** claims become **locked**. The builder works from the newest live copy, renders the changed pages at 1280 and 390 against the approved mockup, runs the named tests and access tests, checks migrations run twice safely, and attaches the evidence.
- **Gate:** every test passes, and the evidence is in the package. Build confirms the integration map before it passes.

## D. Package

- **Does:** the code check at the door: files in scope, nothing removed, tests and evidence present, approvals present, built on the newest live copy.
- **Gate:** accepted, or refused at the door with the reason. Nothing invalid reaches staging.

## E. Release

- **Does:** its one job: the package lands on staging, which confirms the environment is up (wait and retry, or alert and escalate), apply the files, run migrations, smoke-check that the changed pages load without a server error, publish, sync, byte check. Access and held-names checks still block.
- **Gate:** live and byte-checked, and the claims return automatically. A failed smoke check rolls back automatically.
- **Then:** the ticket moves to Verifying.

**Exception: the direct upload.** For a rare urgent fix, Jason uploads files directly. It bypasses staging and Verifying, is logged as a delivery so the sync keeps it, is byte-checked, and is recorded on its ticket (who, why, files) with a backup and Undo. It never skips the code check's refusals (dropped files, secrets, bootstrap-super-admin.php), and the ticket still goes to Verifying afterwards. Fallback of the Release step (Jason, 2026-12-18 ~16:00 UTC): the direct upload is the Release step's fallback, started from its ticket (the ticket number comes with it, never typed). It is used only when the normal release path can't carry the fix: staging is down or "couldn't check", the fix is to the release path itself, staging can't reproduce the issue, or a known-good file is being restored after a sync revert or failed rollback. It sends either the ticket's package (already through the door) or files uploaded manually ("we should have manual upload as an option to push files when these events are triggered"), both through the same refusals. Every use opens a linked ticket to fix whatever forced the bypass. The emailed step-up code was removed on Jason's ruling of 2026-12-18 ~15:45 UTC ("uneccessary. I am logged in and this gate is not needed.").

# Part 3. Rules that apply throughout

- **Every process has set parameters:** trigger, inputs, steps, who runs it, limits, a go/no-go output with its evidence, and what happens on failure. Every action reports a confirmed result as standard: Go or No-go with its evidence (what was checked, how, and the raw proof, such as the page read, a screenshot or the record). A result without evidence is never a Go. They are written in `claude-docs/support-queue-actions.md` (14 actions).
- **No dead ends (Jason, 2026-12-18 ~18:20 UTC):** every No-go, "couldn't check" and time-exceeded result names its next step, with an owner and a time: rework with the gap named, Pending with its sub-class, or escalate with the route. A result with no next step is refused by code (playbook_check, the gate tools). This is R26 (never a dead end) extended to process.
- **Only Tier V reaches Jason, on its ticket (Jason, 2026-12-18 ~18:30 UTC):** the escalation to Tier V notifies him (the site's push and email, R19) and he acts on the ticket page like any owner. Tiers I to IV decide and record on the ticket; the daily summary is not his channel and nothing waits on it. The Decision Brief is the ticket's escalation content, not a separate message (decisions/0184 §7 note).
- **Two rules enforced by code (Jason, 2026-12-18; decisions/0184 §5 note, ticket #2276):** NEW-NEEDS-SEARCH (anything new cites an R3 search first; a new item whose kind already exists is refused) and FAILURE-IS-A-TICKET (a failure enters through intake as a ticket, or is a task or escalation on its ticket; a log line alone is a dead end). Entries in releases/rules.json, listed in claude-docs/rules-enforcement.md.
- **Code runs the processes, and agents use those tools.** Agent logic is added one agent at a time, later. Sessions start only from a task, with the ticket, the task, the expected result and their limits; a session's result posts to the thread.
- **File claims are a task on the ticket,** with these controls: release part, release all, lock to reserve, transfer, extend and add part. Each is guarded and logged. A reservation can be taken by higher priority; a lock never can. Claims expire with their stage.
- **The thread is the record:** every status change, action, reply and ruling, timestamped, with its agent.

**Time allowed per status** (Critical / Urgent / Due / Routine):

| Status | Time allowed |
|---|---|
| Incoming | 1 min / 15 min / 4 h / 1 day |
| Diagnosing | 15 min / 1 h / 4 h / 1 day |
| Evaluating | 15 min / 1 h / 4 h / 1 day |
| Resolving | 45 min / 2 h / by due date / 1 day |
| Escalated | 30 min / 2 h / 1 day / 1 day |
| Verifying | 5 min / 15 min / 1 h / 4 h |
| Resolved | 3-day confirmation window |

# Part 4. How we know it works

- **Success comes in three steps.** First it works: a ticket goes from start to finish fast and accurately, without the system breaking. Then it's consistent: every ticket goes the same way. Then it's productive. Each manual task is replaced by an autonomous agent that proves it is reliable and productive. *[Replaces the 2026-12-18 six-measure list.]*
- **Until the queue page is built:** tickets are made with the existing tools, one session per task is started from its ticket, and the gates are applied by hand and recorded.
- **Done-when items** use the fixed form in the design: page, account, width, element, expected value, stage.
- **The repo is the source of truth:** `claude-docs` and decisions/0184. The Claude Doc is a working view of it.

# Where this stands (2026-12-18)

- [x] Concept approved; old agent pipeline switched off; governance converted (PR #2668: decision 0184, the action catalogue)
- [ ] Release-path fixes (step 3): r1 is live as release #784, byte-checked and independently verified 2026-12-18 ~15:30 UTC; r2, the direct upload page, is being built
- [ ] Mockup of the queue and ticket page (step 4)
- [ ] Build the page as a direct release, then define the migration map and migrate (step 5)
- [ ] Remove the old Work queue page (step 6)

---

# Earlier text, kept (2026-12-17, with the 2026-12-18 conversion marks)

Everything below is the blueprint as exported on 2026-12-17. Its decision tree (Step 2), intake routes (Step 1), incident inventory, roles, escalation, audit and gap tables are **kept and still apply**; Phases 1–4 are **replaced** by Part 2 above and Done by Resolved. Where it says Work queue, read support queue.

## The earlier text: A ticket, start to finish

Dec 17, 2026 · @Jason

This is the blueprint every ticket, agent and session must follow, from request to Done. It sets out how the system must work. Where today’s system falls short, the gap is listed at the end with its fix. The rules come from the tiers and ADRs (decisions 0180, 0183), CLAUDE.md and Jason’s rulings.

*Diagram: Only a change that passes on live reaches Done (a ticket's path · the stages and the two loops back to Build)*

> **Converted to the support queue, 2026-12-18 (Jason; decisions/0184, 0183's note).** The decision tree (Step 2), the tiers,
> intake (Step 1), escalation (Step 12), the audit (Step 13) and the time-allowed seeds are kept. Phases 1–4 (Plan, Build,
> Implement, Confirm) and "Done" are **replaced** (text kept below, marked) by the stages and statuses here:
>
> | Old (below) | Now |
> |---|---|
> | Work queue; every request a ticket | Support queue; a ticket is the request, development is one task kind |
> | Phase 1 Plan (Steps 4–5) | Planning (ADR and governance check, rulings, scope, Done-when as defined checks, files reserved) then Design (mockup at 1280 and 390, approved) |
> | Phase 2 Build (Steps 6–7) | Build (render against the mockup, tests, evidence), then Package (code check at the door) |
> | Phase 3 Implement (Steps 8–10), BEFORE check, staging look | Release: environment pre-check, apply, smoke check, publish, sync, byte check; auto-rollback on a failed smoke check. The staging before-and-after look is retired |
> | Phase 4 Confirm (Step 11), AFTER audit, Done | Verifying: a go/no-go per Done-when item with evidence; Resolved (needs a delivered Reply); then Closed |
> | Stage plus condition (Moving, Delayed, Escalated) | One status: Incoming, Diagnosing, Evaluating, Resolving, Escalated, Pending · action (Requester reply, Other ticket, Outside service, Scheduled date), Verifying, Resolved, Closed |
> | Priority | Badge: priority plus tier I–V, e.g. Critical III |
> | Step 3 "do, merge, close, done, Tier 5" | Diagnosing and Evaluating set the category, area and tasks; the same verdicts apply |
>
> Time allowed per status is in 0184 §2; the old table below is its seed. Actions: `claude-docs/support-queue-actions.md`.

## The rules every step follows

- **The Work queue is the only lane.** Every request becomes a ticket, and every action is recorded on it. **[Converted 2026-12-18: the support queue; 0184.]**
- **The tiers and the ADRs are the framework.** Each role checks and handles requests under its own explicit rules. Code does the routine work, agents support it, and the executives and Jason decide.
- **Every request has an expected response.** Each step names who is asked, what they must return and the time allowed. A missing or invalid answer ends the call, is recorded, and goes back to the PM.
- **Events, not timers.** Each step starts the moment the step before it passes.
- **The builder never checks its own work.** Only code moves a stage, and only a pass on live sets Done.
- **Only Tier 5 reaches Jason**, and nothing approved is approved twice.

# Phase 0: Intake (Steps 1–3)

## Step 1. Every request enters the queue

Every request becomes one ticket, whoever or whatever it comes from.

| From | How it enters | Ticket |
| --- | --- | --- |
| Jason | *Create new ticket*, or his direction through the CEO | Work, expedited |
| Staff | *Add a task* | Work, Audit or Resolution |
| Sessions and agents | A `new` move with its source, through intake | Work |
| Customers and members | A Pulse case marked as a site defect, or the same friction reported 3 or more times | Work, linked to the case; critical becomes Critical, alert becomes Urgent |
| Privacy, accessibility, legal and 0066 requests | Their own intake, with a deadline | Work, or Resolution for a ruling |
| The system | An alarm that stays down or flaps, pre-flight, a release or sync fault, a failing scheduled job, a guard-rail trip, repeated corrections, a failed order record, a security or sending alarm, the site down from outside, a checklist item or review coming due | Work; Critical when it is live harm |
| The audit | A confirmed finding (Step 13) | Audit, then Work or Resolution |

- **One problem, one ticket.** A guard keeps one open ticket per cause and adds repeats to it. A source opening more than 20 tickets in an hour is paused, and one ticket opens about it.
- **Each ticket records** its words, its source, its priority (Critical, Urgent, Due or Routine) and, for a customer, the case it came from.
- **When it is Done**, the customer’s case gets a reply.

### What the incident inventory found (#2109)

The sweep read 305 of the site’s 341 pages and endpoints and found 1,468 ways they can fail. Today 1,462 of those reach nobody. Only 2 raise an alarm, 1 opens a ticket and 1 opens a Pulse case. 888 of them should reach someone. The rest are ordinary user errors that the page already explains. [Full inventory](https://github.com/degraffics/traversence/blob/main/research/ai-results/2109/inventory.md)

The 888 fall into a few patterns, so the fix is a few central catchers, not 888 separate routes:

| Pattern | About | Route it must take |
| --- | --- | --- |
| An error nothing catches; the page shows a server error | 340 | One central catcher: every server error opens or updates one ticket per cause, through the ticket guard |
| An error written only to the log file | 200 | The same catcher reads logged errors; a repeating one opens a ticket |
| An error caught and silently dropped | 90 | Code reports it to the catcher instead of dropping it |
| A feature not set up, such as a missing table or migration | 60 | A pre-flight line for each readiness check, which opens a ticket while it stays red |
| The database down | 25 | A Critical alarm that trips at once |
| A failure a person must act on for a customer | 42 | A Pulse case, linked to a ticket when the cause is a defect |
| Errors in visitors’ browsers | not counted: none are reported today | Browser error reporting to the same catcher |

The areas most affected are sign-in and accounts (about 70), email (about 80), the crawler and workers (about 75), and orders and payments (about 60). Counts overlap where one failure fits two areas.

*Checked in the code:* the site’s central shutdown hook raises an alarm only for server errors on search, sign-in and payment pages. That covers about 94 of the failure modes, and everything else reaches no one. The first step of the central catcher is to widen that hook to every page and endpoint.

## Step 2. The decision tree

Every ticket answers these questions in order before any work starts. The answers set who decides.

1. **Is it already set?** The ADR check: the decisions, 0066, CLAUDE.md, `faq.md`, and the Terms and Privacy pages, with the file and section cited. If it is already met, the ticket is merged or closed with the citation. If it carries out a set rule, it goes ahead as implementation. A change to a rule is written as “Suggest a change to \<decision>: …”, never applied as decided.
2. **Whose lane is it?** Exactly one of the seven middle managers: Project Manager, Customer Service, Accounting, IT, Editorial, Marketing or Sales. Each lane’s roles must be active. A standby role passes the work up to the next active role.
3. **What tier is it?**
   - **Tier 1, autonomous polish:** unit tests and minor bug fixes; copy, typos, the FAQ, formatting; layout polish, the 390 phone layout, contrast, spacing, clearer labels. *Decided by* the lane’s operational specialists, within their lane and the active fence. *Goes live* by itself once staging’s checks pass, and appears in the daily summary [Replaced by 0184 §7 note] with Undo and Roll back.
   - **Tier 2, standard operations and growth:** safe functional updates; internal tools; additive database changes (a new table, column or index); billing-code and workflow bug fixes that change no price, charge, refund, payout or ledger rule; crawler reliability fixes within the $0 cap; regional guides, listing enrichment, campaigns, SEO and taxonomy; UI, onboarding steps and clutter reduction outside the protected areas. *Decided by* the specialists, under their department manager. The Accounting Manager or IT Manager verifies billing and crawler fixes, and a billing fix also needs the Tier 4 review before live. *Goes live* as Tier 1 does, within the reach fence.
   - **Tier 3, middle-management triage:** hand-offs between lanes, multi-file changes, workflow redesigns outside the protected areas, recurring audit problems, support and onboarding edge cases. *Decided by* the lane’s manager, who resolves it, runs the Tier 2 work, or routes it up.
   - **Tier 4, executive suite:** reviews every change in a high-risk territory, authorizes boundary adjustments and guides Tier 3. *Decided by* the CEO, COO, CFO, CTO, CIO or CMO.
4. **Does it touch a high-risk territory?** Money, major data changes, public addresses, nations’ land, privacy, mission, or a deadlock. If so, the territory’s Tier 4 executive must review it before live.
5. **The Prior Ruling Check (Tier 4).** Does the change strictly implement, enforce or repair an existing ADR?
   - Yes: it stays in Tiers 2–4, recorded and shown in the daily summary [Replaced by 0184 §7 note].
   - No: it goes to Tier 5 if it amends or overrides an ADR or a ruling, creates new policy, takes an irreversible action that no ADR allows, is a deadlock between executives, or moves real money.
   - Nothing cited settles it: Tier 5.
6. **Tier 5.** The CEO answers within its authority, or sends Jason a 4-part Decision Brief. His ruling is recorded as a decision, and the work resumes.

## Step 3. The PM accepts and triages

- **Starts on:** the ticket’s arrival. A Critical ticket is taken at once. The rest go in order: expedited, live harm, priority, due date, oldest.
- **The PM decides one verdict:** do, merge, close (with its reason), done (with the release cited) or Tier 5. The lane’s Tier 4 executive spot-checks the closes before they apply. Every close is listed in the digest with an Undo.
- **Result:** a *do* ticket gets its expected time, by priority, and goes to Step 4.

# Phase 1: Plan (Steps 4–5) **[Replaced 2026-12-18: Planning and Design, 0184 §3]**

## Step 4. The PM writes the plan

The deciding PM writes every plan itself. The lane’s roles support it, each within its own purview. There is no separate planning agent.

1. **The PM reads the ticket** and runs the decision tree (Step 2). It names the lane, the tier and any high-risk territory, and cites the ADRs.
2. **The PM writes the terms:** the goal; the in-scope files; the Done when, each item marked pre-stage, staging or live; and the decisions it rests on.
3. **The PM asks the lane’s roles** for their part. Each returns a proposal on the ticket, which the PM takes or answers with its reason.
4. **The PM chooses each later step’s route** (code, the API, Batch or a session) and records why.
5. **If something isn’t set,** the PM records one precise question in the ticket’s thread. It goes to the role with authority at that tier. The ticket waits as Delayed, not failed.

**Roles that support the plan:**

| Role | Supports the plan with | When |
| --- | --- | --- |
| The lane’s manager (Project Manager, Customer Service, Accounting, IT, Editorial, Marketing or Sales) | Triage: the tier, the territories touched, and the checks its specialists must record | Every ticket in its lane |
| Operations & Policy Director | The operating procedure and time limit that apply, from the routing policy | Every ticket |
| Project Manager | Priority, from what the ticket depends on and what waits on it; never over a priority a person set | Every ticket |
| Cognitive Load & Simplicity Guardian | Trimming the scope or a heavy screen: one screen, one clear next action | Anything people see |
| Public UI/UX Designers | The wireframe or flow, in the brand’s tokens | Anything people see |
| Front-End Content Writers | Goal, scope and Done when for an FAQ, words, guide or listing ticket | Editorial tickets |
| Editorial Director | The editorial checks: the FAQ, the words, 390, one next action, held names | Editorial lane |
| Schema & Migration Guards | The migration’s tier: adds only (Tier 2), or changes or deletes data (high-risk) | Any migration |
| Privacy & 0066 Guards | The privacy and held-names check, and every surface that could expose them | Any page or data change |
| Order & Fulfillment Lead | The order’s checks: proof, work order, fulfilment. Read only | Order tickets |
| Finance, Tax & Billing Ops | Tax, sandbox isolation and billing accuracy. Read only | Money tickets |
| Brand & Campaign Strategists; SEO, Taxonomy & Funnel Analysts | Brand, campaign, SEO and funnel checks, from privacy-safe counts | Marketing lane |
| Merchant Onboarding Specialists; Partnerships & Retention Leads | The next step for a claim, lead, partner or retention case | Sales lane |
| Executive Translator & Briefing Lead | The plain words of a Resolution’s brief | Tier 5 tickets |

## Step 5. The plan is reviewed

| Review | Who | Returns | Time |
| --- | --- | --- | --- |
| High-risk territory | The territory’s Tier 4 executive: CFO (money), CIO (data, privacy, internal systems), CTO (anything reaching customers), CMO (marketing, editorial, mission), COO (the PM’s and Customer Service lanes) | “Tier 4 review: pass, changes or tier 5, and why”, after the Prior Ruling Check | 20 min |
| Anything people see | UI/UX designer: a mockup at 1280 and 390 showing every state | The mockup, or one question | 25 min |
| The mockup | UI/UX reviewer, Simplicity Guardian, Editor, Release & QA Engineering Lead, Privacy & 0066 Guards, Editorial Director, and the advocates whose account types see the page | Pass, or changes listed, from each | 15 min, up to 3 rounds |

**Gate (code):** all set, then the terms lock and the ticket moves to Build.

# Phase 2: Build (Steps 6–7) **[Replaced: Build and Package, 0184 §3]**

## Step 6. Build

| Who | Does | Returns | Time |
| --- | --- | --- | --- |
| System Architect | Writes the build brief from the locked plan: the files, the approach, and the named tests for each Done-when item | The build brief | Within the PM’s run |
| Build & QA Sessions (builder) | Claims the in-scope files, builds from the newest live copy, writes and runs the named tests, sends the release with its tests to `main` | “RESULT: pass” with the release, or “RESULT: fail” with the reason | 45 min |

The release can’t be sent with failing or missing tests. Short capacity means Delayed, and the build resumes by itself.

## Step 7. Pre-stage check: Build’s exit gate (code)

This gate allows only in-scope files, requires the named tests committed and passing, and requires the chain test and zip check to pass. A fail goes back to Step 6 in the same call.

# Phase 3: Implement (Steps 8–10) **[Replaced: Release; the staging look is retired, 0184 §3]**

## Step 8. Staging checks (code)

The release lands on staging within a minute.

- **The BEFORE check** records what the site does now and what it should do after, and saves those expectations.
- **Harm checks** cover access, nations’ land, server errors and the phone at 390.
- **The staging Done-when items** are checked.

**Staging & Release Workers** run this pipeline. When a release stops (a failed check, or a look that didn’t finish), they propose the next step: send again, withdraw, or roll back by the rules. A fail goes back to Step 6. After two withdrawals, the PM splits, rescopes or closes the ticket.

## Step 9. Staging review

| Who | When | Returns | Time |
| --- | --- | --- | --- |
| Design reviewer | Visitors see the change | The before and after looks compared against 0058 and R17 at 1280 and 390: “Design review of release #N: pass, changes or tier 5” | 20 min |
| The territory’s Tier 4 executive | High-risk change | “Tier 4 review of release #N: pass, changes or tier 5”, with the Prior Ruling Check | 20 min |

*Changes* goes back to Step 6. *Tier 5* goes to the decision tree’s question 6.

## Step 10. Publish (code): Implement’s exit

The release publishes the moment every check and review passes. The 3-way sync runs, the site byte-checks every file, and the file claims are returned.

# Phase 4: Confirm (Step 11) **[Replaced: Verifying, 0184 §3]**

## Step 11. The audit team confirms on live

The audit is ticket-oriented, so the PM leads it. The PM owns every ticket, Audit tickets included, and it owns the Confirm stage: it calls the audit team, reads each member’s result, and decides what happens next. The members do the checking, apart from the builders and reviewers. Only the team’s pass sets Done. In the worst case (a member can’t judge, or its role is on standby), the ticket stays at Confirm as Escalated, and the PM routes it to the next active role above. It is never set Done unverified.

| Member | What it confirms | How | Returns |
| --- | --- | --- | --- |
| AFTER audit (code) | Live matches the expectations saved at Step 8 | Re-runs the BEFORE check’s views on live. Live-only items run when their own event happens, and the scheduled job a Done when depends on is run at once | Pass or fail for each expectation |
| Verifier | Each Done-when item | Reads the pages each Done when names and records what it saw; changes nothing. A page it can’t read is re-read twice, then goes to the verifier’s lane, never passed unread | “Verify: pass” or “fail”, with what it saw |
| Account advocates (Guest, Member, New member, Business owner, Staff views and the rest) | The change as each account type sees it | Walk their paths at 1280 and 390 | Pass, or a finding |
| Privacy & 0066 Guards | Nothing private or held is exposed | Check every surface the release touches | Pass, or a finding |
| Operations & Reconciliation Manager | Health and drift after the release | Runs the daily health and drift audit that the AFTER audit starts | Pass, or an Audit ticket |

- **Pass:** code sets **Done**, and a customer’s case gets its reply.
- **Fail:** rework at Step 6, or roll back first if leaving it causes harm (money, data, privacy, nations’ land, a broken page).
- **A finding the release didn’t cause** opens an Audit ticket (Step 13). It never blocks this ticket.

# Throughout every phase (Steps 12–14)

## Step 12. Escalation

- **Starts on:** two failures in a stage, a guard-rail trip, a lost call, a held gate, or a ticket past its expected time.
- **The escalation role** clears it within the ticket’s terms and records “Escalation done: …”. Time allowed: Critical 30 min, Urgent 2 h, others 1 day.
- **Guard rails** pause only the offender. Nothing else stops.

## Step 13. The audit keeps watching

The site audit, the account advocates, and Privacy & 0066 Guards watch live, independently of releases. A finding opens an Audit ticket (Found), gets a second look on staging (Diagnosing), and either is cleared as noise or is confirmed. A confirmed finding opens a Work ticket (“Fix: …”) or a Resolution (“Decide: …”), which starts at Step 1. The audit never blocks a release. Only the access rule and 0066’s held names block.

## Step 14. Record and learn

- **Every ticket records** each call’s start, decision, question and end, with its role, cost and stage timings.
- **Every failure cause** becomes a check that fails on the old code and passes on the fix.
- **Measured daily:** Done per day, first-time-right, cost per Done, repeat causes, open queue, and Jason’s requests live.

## Sessions follow the same steps

A session given a role on a ticket acts exactly as that role’s agent. It has the same authority and the same steps, and it keeps the same records on the ticket. It never moves a stage, reviews its own work or works off-queue. Sessions build only what agents can’t yet do, or handle an escalation. A session hands off at 200k context, at a handoff point.

## Time allowed

These are ceilings, not waits.

| Step | Critical | Urgent | Due | Routine |
| --- | --- | --- | --- | --- |
| Accept (Step 3) | under 1 min | 15 min | queue order | queue order |
| Plan (Steps 4–5) | 5 min | 15 min | 60 min | 4 h |
| Build (Steps 6–7) | 15 min | 30 min | 2 h | 8 h |
| Staging to live (Steps 8–10) | 15 min | 30 min | 2 h | 8 h |
| Confirm (Step 11) | 5 min | 15 min | 60 min | 4 h |
| Request to Done | about 45 min | about 2 h | before its date | within 1 day |

## Open work tied to this blueprint

| Ticket | What it settles |
| --- | --- |
| #2109 Incident inventory | Done: 888 failure modes that reach nobody today, in 7 patterns (Step 1). Next: verify the central handlers’ coverage in the code, then build the central catcher, the readiness pre-flight lines and browser error reporting |
| #2110 Every role active | Each standby role switched on through its test ticket; any role that fails is fixed on its ticket |
| #2067 | The verifier able to start its own live read, so no check waits on a session |
| Guard rail for runaway loops | A loop of repeated calls pauses only that path (0183 §5), with a test that fails on the 13:26 pattern |
| Two-pool rule | Work on the Batch lane (API credit) runs while the plan’s usage is held (0183 note 8) |

## What must change to reach this blueprint

| Gap today | Fix | Where it stands |
| --- | --- | --- |
| Customers’ Pulse cases, privacy, accessibility, legal and 0066 requests, security and sending alarms, the site down from outside, video worker, checklist and review items have no route into the queue | Build each route in Step 1 | Set when Jason confirms them in discussion (his agreed direction is the ruling), then ticketed |
| Site failures mostly reach no one. The inventory (#2109) found 1,468 failure modes across 305 of 341 pages and endpoints. Today 6 reach an alarm, ticket or Pulse case, plus server errors on search, sign-in and payments (the central sensor, about 94 modes). Server errors anywhere else, and handled failures, reach no one. | Route 888 modes: 627 to a ticket, 218 to an alarm, 45 to a Pulse case. The other 576 are expected user errors and stay with the visitor. First step: widen the central sensor from the 3 critical duties to every path. | Inventory done: research/ai-results/2109/inventory.md. The fixes are to be ticketed through the ADR manager’s check. |
| 7 rules don’t match the code: staff-task approval, contact-page reports, advocates’ tickets, the CIO review ticket, the simplicity veto, the SMS cap ticket, business owners’ support tickets | Correct the FAQ or build the route, whichever the rules intend | To ticket |
| Most roles are on standby, so lane decisions pass upward | Every role is active (Jason’s ruling, 2026-12-17). Each is switched on through its test ticket, and a role whose test fails is fixed on its ticket, never left off | Check the Team page |
| Plan’s scope gate, the saved expectations, and Done set by the AFTER audit | Building | #1126, #2067 |
| An expected time on every ticket, with an overdue ticket prompting the PM | Live today | #2067 r4 (release #688) |
| The verifier reads the pages each Done when names | Live today | #2067 r2j (release #689) |
| The PM reads Audit tickets; the audit’s stage moves run as code | Building | #2067 r5 |
| Three delivery runs at once | Built, set to one at a time until 70% of releases pass on the first try | #752 |
