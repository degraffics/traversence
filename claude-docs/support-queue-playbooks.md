<!-- Machine-readable twin: releases/support-queue-playbooks.json (edit the JSON; checked by tools/page-audit/playbook_check.py, tested by tools/playbook-tests/). Documents only, 2026-12-18; ticket #2272; decisions/0184 §8. -->

# Support queue: playbooks

Dec 18, 2026. Jason, 2026-12-18: "evaluation and mapping, etc are tasks so we need a very clear way to establish and manage these by code (Playbook) and response expectations" and "we outline process for each agent or phase so it doesnt cost usage." A playbook is that outline, as data. Code reads it, runs what it can, and only the steps marked **session** call a session or agent.

## What a playbook is

One playbook per category (0184 §1: Issue, Request, Question, Correction, Account, Billing, Report, Decision, Alert). Only **Issue** is drafted here; Request and Question come next (0184 §8). A playbook is an ordered list of steps. Each step is one task from the action catalogue (`claude-docs/support-queue-actions.md`) with:

| Field | Meaning |
|---|---|
| Action | One of the 14 in the catalogue (Diagnose, Plan, Build, Release, Verify, Reply, Correct data…) |
| Owner | Code, or a role from the 0180 roster (with its number and TeamRunner step where one exists), or "session as <role>" (R0: a session acts exactly as the role's agent) |
| Trigger | The status it runs in, and the step before it |
| Tool | Must be in `tools/page-audit/check-tools.json`, or a file in the repo, or live code, or listed **to build** |
| Output | Fixed fields, Go or No-go, and the evidence (what was checked, how, the raw proof; a result with no evidence is never a Go, 0184 §5) |
| Time allowed | Per priority Critical / Urgent / Due / Routine, inside the status's allowance (0184 §2); the steps in one status add up to no more than it |
| On No-go | What code does with a No-go: close, rework, pend, Decision Brief or escalate |
| On time exceeded | Always escalate one tier (0184 §2; 0183 §7) |

**Every plan step starts with the R3 reuse search** (git grep over decisions/, tools/, .github/ and the live mirror, cited) as an input, and returns `reuse[]` cited and, for each `new[]`, the search that found nothing; the check refuses a plan step without both.

**The check** (`python3 tools/page-audit/playbook_check.py`) refuses a step with no tool, no output check, no time, an action not in the catalogue, or an owner not on the roster; it lists every "to build" tool as a gap. Steps that use live code (not in this repo) are listed "not checked here".

## The Issue playbook, walked with Jason's example

**The ticket:** geo-hub listings are populated outside their area gate. The crawler assigns hubs that aren't activated or released, and no front-end or back-end route can fix them. (Hubs move Planned, Seeding, Opening budget, Soft open, Open; a director moves each stage: decisions/0164, "A new state's hub". Admin pages come only from `app/admin/manifests.php`: R14.)

Times below are Critical / Urgent / Due / Routine, in minutes or hours. **Code only** means no session and no agent cost.

### Diagnosing (allowed 15 min / 1 h / 4 h / 1 day)

| Step | Who | How | Must return | By when | What code does with it |
|---|---|---|---|---|---|
| **d1** ADR and duplicate check. **Code only** | `TicketGuard` and the ADR manager (accountable: Project Manager, 8, step `gate`) | Live code (not in this repo) | No duplicate; "already set" with the file and section cited, or "open". Evidence: the citations | 1 min / 5 / 20 / 60 | Duplicate: merged. Already set: Closed with the citation (0184 §2). Else on to d2 |
| **d2** Find the cause in the data | **Session as** Data & Ingestion Quality Specialist (V12 role; no number in this repo, no TeamRunner step) | **Tool to build:** a read-only hub data diagnosis | The hub and its stage; how many listings are assigned to a hub that is not Open (ids, first 50); the crawler run or rule that assigned them; whether any admin route can edit the assignment (none, or named). Evidence: the query result | 12 min / 45 / 3 h 20 / 20 h | Go: on to d3. No-go: escalate one tier with what was tried |
| **d3** Confirm category and area. **Code only** | `SupportQueue` Diagnostic (live, r4a) | Moves the status | Category and area confirmed (area is a module/section in the manifests) | 1 min / 5 / 20 / 60 | Status to Evaluating |

### Evaluating (allowed 15 min / 1 h / 4 h / 1 day)

| Step | Who | How | Must return | By when | What code does with it |
|---|---|---|---|---|---|
| **e1** Prior Ruling Check | **Session as** Chief Information Officer (6, step `tier4-data`; a data change is the CIO's) | Repo's queue tooling | "Implements, enforces or repairs ADR n", cited; or "goes to Tier V" | 4 min / 15 / 1 h / 5 h | No-go (a true Tier V ruling): the ADR manager first, then the CEO's Decision Brief (R20); nothing enters Design with a ruling pending |
| **e2** Plan: scope, Done-when, integration map, claims | **Session as** Project Manager (8, step `gate`) | `map_check.py` | Scope and files; every Done-when as page, account, width, element, expected value, stage, tool; a map that passes `map_check.py`; parts reserved; each new tool named, built before Design | 9 min / 40 / 2 h 50 / 18 h 20 | No-go: Pending (a missing ruling or undefined item). A Done-when with no tool is a No-go (0184 §3's note) |

### Resolving (allowed 45 min / 2 h / by the due date / 1 day)

| Step | Who | How | Must return | By when | What code does with it |
|---|---|---|---|---|---|
| **r0** Fix the cause: the crawler assigns only Open hubs | **Session as** Build & QA Sessions (21) | Full change process (Build, Package, Release) with its own integration map (`map_check.py`); **tool to build:** the crawler change (`workers/crawler/`) with named tests | Tests pass: only Open hubs are assigned; a listing outside every Open hub is held unassigned, never forced into the nearest hub (0164, R28). Evidence: test output, map, package | 12 min / 40 / 6 h 40 / 6 h 40 | Rework; two failures escalate. May run as a child ticket: this ticket waits Pending · Other ticket |
| **r1** Build the two missing tools, only while they don't exist | **Session as** Build & QA Sessions (21; no TeamRunner step) | **Tools to build:** the **hub audit check** (read-only, recurring) and a **data-correction action with backup and Undo** | Named tests pass; evidence attached | 10 min / 25 / 2 h / 5 h | Rework; two failures escalate. A child ticket may carry it: this ticket waits Pending · Other ticket |
| **r2** Package, release, byte check. **Code only** | `send.py`, Releases, ReleaseWatch (accountable: Release & QA Engineering Lead) | `smoke` (check-tools.json) | Zip accepted; changed pages load; live and byte-checked | 10 min / 25 / 2 h / 5 h | A failed smoke check rolls back and returns to Resolving with the reason |
| **r3** Correct the existing listings' hub assignment (after r0, so it stays corrected). **Code only** | The data-correction action, called by the CIO (6) | **Tool to build** (same as r1) | Backup id; before and after per listing; the after-value read back equals the corrected one; Undo offered | 5 min / 25 / 5 h / 5 h | No-go: restore the backup; escalate on two failures. Data fixes go live once their checks pass, backed up, with Undo, in the digest (R5) |

### Verifying (allowed 5 min / 15 min / 1 h / 4 h)

| Step | Who | How | Must return | By when | What code does with it |
|---|---|---|---|---|---|
| **v1** Verify. **Code only** | The fixed Verify procedure (accountable: Operations & Reconciliation Manager, 23, step `audit`) | **Tool to build:** the hub audit check, read on live | Listings shown publicly in a hub that is not Open: 0, and still 0 on the next recurring run. Each Done-when Go or No-go with evidence | 3 min / 10 / 45 / 3 h | Go: on to v2. No-go: back to Resolving, the gap named. "Couldn't check": Escalated |
| **v2** Delivered reply. **Code only** | `SupportQueue` reply via `Notify::send` (accountable: Customer Support Specialists, 18, step `support`) | `live_read: support` | Delivered by the site's email and the requester's inbox; recorded in the thread | 1 min / 3 / 10 / 30 | Go: Resolved (never without a delivered reply, 0184 §5). A bounce escalates |

Any step past its time escalates one tier, and a No-go that isn't listed above escalates too (0184 §2; 0183 §7). Only a true Tier V question reaches Jason, as a Decision Brief through the CEO (R20).

## What doesn't exist yet (the gaps the check lists)

0. **The crawler fix itself** (r0): the crawler assigning only Open hubs, with its named tests.

1. **A read-only hub data diagnosis** (d2): lists listings whose hub is not Open, the run that assigned them, and the routes that could change it.
2. **A data-correction action with backup first and an Undo** (r1, r3): the Correct data action's tool for this kind of fix.
3. **The hub audit check** (r1, v1): a read-only recurring check that no listing is public in a hub that is not Open. It also keeps the finding as the system's knowledge (R0) so the same fault is caught next time.

Two more tools are live code that this repo can't confirm: `TicketGuard` with the ADR manager (d1) and `SupportQueue` Diagnostic (d3).

## Where the numbers come from

Statuses and times: decisions/0184 §2. Steps and failure rules: the catalogue (`releases/support-queue-actions.json`). Roles, numbers and TeamRunner steps: decisions/0180's appendix and its V12 note, `handoffs/team-agents-rules.md`. The five V12 roles have no number in this repo; the check accepts them by name. Step times are mine to set within those allowances; Jason or the PM adjusts them in the JSON.
