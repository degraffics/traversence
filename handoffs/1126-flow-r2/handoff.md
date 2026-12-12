# #1126 release 2: the backlog cleaned, the stall said on its ticket, the switch (2026-12-12)

Built on the live copy (Sync 2026-12-12 10:46 UTC, `11d354b`, r1 live in it). Sent as `flow-r2-1126.zip` (`build/`). Direction: Jason's
moves 10329 and 10332 on #1126; this session's start record is move 10352.

## r1
`flow-r1-1126.zip` (release #572) went live at 10:44:57 UTC and was byte-checked (sync `11d354b`). Its claims were returned at 10:49 UTC.

## What r2 does
- **(f) The backlog's clean** (`QueueReview::cleanBacklog`, key `backlog-1126`). It runs once from the Team's run, right after
  `consolidateMeta`. The tables are copied first. Every open Unstick or privacy-check ticket is consolidated into its root, or into the
  ticket its root went into. When the root is closed, the ticket is retired as History instead. A privacy check is carried onto its
  root as a History line, because the 0066 check is done at the release's review (R33). Tickets with the same title go into the oldest
  (#1138 into #767). A ticket with a release in flight or in the draft loop is kept: #767 is at Confirmation with
  `release-767-rings.zip`, so it stays open. The counts before and after, and the open tickets grouped into like kinds (area · pages,
  site code, tooling or not yet planned; `search_index_state` `backlog_groups`), are recorded on #1126. Undo:
  `queue.py undo-review 1126 backlog-1126`.
- **The stall step** says a stall on the ticket itself: a 'stall' run ("Said the stall on the ticket…") and a History line, once per
  stage. It opens no Unstick ticket. If the ticket stays idle as long again, the Project Manager's question follows, once per saying.
  `unstick()` is no longer called. It is kept because the zip check blocks its removal until the removal's Prior Ruling Check is
  recorded (R3).
- **(g) The switch**: one move with one Undo, flipped by the CEO, never a build session:
  - `queue.py switch 1126 open` empties `releases/proving-set.json` (its list is kept under "was") in the same commit as the move.
  - On the site, the move lifts every proving-set review pause and reads the set as empty at once. It also turns on
    `Releases::FRONT_HOLD`: an agent's visitor-facing release stops at Vetted ("ready to publish") once its reviews pass, and goes live
    only on Jason's Publish.
  - `undo` puts it all back. `front-off` lifts only the front-end hold, on Jason's word. `front-on` is its Undo.
  - Monitoring is not touched.
- e2e: new step 'flow r2' (12 cases). Live: 26/27 steps, 8 flow r2 checks fail. Build: 27/27. meta-loop.php 63/63, with its
  session-ask case updated. stall-route.php 17/17.

## Left for r3 (a fresh session; the CEO's (a)–(e))
- **(a) The real API balance.** Blocked: the site can't see it (move 10353, sent to the CEO). Anthropic has no balance endpoint.
  `/v1/organizations/analytics/cost` gives spend before credits and needs an admin key the site doesn't have. Needed from Jason,
  through the CEO:
  1. The console's figures as a dated reading: promotional credit left and its expiry (Dec 27), purchased credit left, and whether
     auto-reload is on. The site then subtracts its own logged spend (`ai_call_log`, `ai_batches`) since the reading, as `UsageMeter`
     does for the plan.
  2. Optionally `ANTHROPIC_ADMIN_KEY`.
  3. The reserve floor and the earmarks.

  Agent task calls run on the Max plan (`pm-task.yml`), not the API balance. The balance covers the site's own AI and the batch.
- **(b) Guard rails** that trip on harm. Planned in a new `app/lib/FlowGuard.php`:
  - A runaway loop: the same kind called on a ticket again and again with no stage move.
  - Repeated failures of a kind across tickets.
  - A call costing more than 2× its kind's median cost per done call, or a ticket costing more than 2× the median per-ticket total.
    The cost comes from the outcome's "(cost $x)"; the kind and model come from the "Called a task session (kind, call X) … model M"
    record.
  - The floor or an earmark reached, once (a) is answered.

  A trip stores `guard:t:<id>` or `guard:k:<kind>` in `site_release_settings`, records why on the offender, and opens one ticket.
  `TaskCall::start` refuses with "paused: guard rail …", which is not a capacity wait, so it is never Delayed. The guard lifts when its
  ticket closes.
- **(c)** Cost per Done by call kind and model step, from the same records, and the cheapest step that passes each kind.
- **(d)** Prompt caching on the site's own Claude calls (`AiClient::post`, `BatchRun`): fixed tools, rules and decisions first, then a
  `cache_control` breakpoint, with nothing variable before it. Fan out only after the first response. Record
  `cache_read_input_tokens` in `ai_call_log` (a new column, add-only migration). Task calls run in claude-code-action, which caches
  itself.
- **(e)** Spend by kind on Operations (`app/lib/Operations.php`).
- When (a)–(g) are live and the chain test passes: one line to the CEO (`@parent`) with the backlog counts before and after. Before
  (export, 10:40 UTC): 536 open = 213 Unstick + 19 privacy + 304 real. After: read #1126's "The backlog's clean … ran" line.

## What the system learned
- A duplicate can't be made today (`GaugeTasks::add` returns the open ticket with the same title), so #767/#1138 predate that check.
  The clean is the only path that merges them, and a test makes one by renaming.
- `$x ?? 'default'` treats a null column as missing; a test of "is NULL" must compare with `=== null`.
- Removing a function nothing calls any more is still a drop to the zip check (R3). Keep it, or record its Prior Ruling Check first.
- A release that changes `Releases.php` waits for any other in-flight release on that file (#379's `access-cron-379.zip`) to go live
  and sync, then rebuilds on it.

## The CEO's directions received 10:41–11:06 UTC (for r3 and after; each recorded on #1126)
- **(a) unblocked (10:41).** Record Jason's console reading of about 10:15 UTC by migration, with `data_reason` and an Undo:
  - promotional credit $24.63 of $100, expiring 2026-12-27 14:12 UTC;
  - purchased credit $12.92;
  - auto-reload off.

  Subtract the logged spend since that reading. Add a reading field so Jason can enter a new one in seconds. No admin key. The floor is
  a setting with a default of $2. No earmarks until Jason names one.
- **Earmarks (10:44).** Earmarks are the allocations the system already knows: `ai_month_usd`, BatchRun's cap, and the per-service
  budgets under 0163. Show them against the real balance on Operations. If together they exceed the balance, a guard-rail ticket goes to
  the CFO lane, and the balance is spent by priority. Kind groups also use scope (`in_scope` and the plan); `groupKey` already does.
  No ticket starts without its scope, goal, Done when and decisions.
- **The checks (10:44–10:59).** These are the four stages:
  - **Pre-stage, at send.** The zip holds only `in_scope` files, the Done-when tests pass on live, and the chain test and zip check
    pass. A failure goes back to the same apply call.
  - **BEFORE, on staging.** It records "what was" and "what should be" (scope, the Done-when expectations, no harm), stored with the
    release.
  - **Live.**
  - **AFTER, on live confirmation.** It runs at once against exactly the BEFORE's stored expectations and feeds site-audit. The
    staging look is never counted as the AFTER.

  Chain cases are needed for an out-of-scope file and for a failing Done-when, both caught pre-stage.
- **The governing principle (11:06).** Ticket, agent and gate are independent layers:
  1. A ticket's terms lock at its Plan gate; only the plan's owner changes them.
  2. Only code moves a stage, and only on a passed gate; a queue move can't set a stage.
  3. Set, build, review and verify are always different calls.
  4. A gate failure leads only to rework or to "Escalation done: …".

  Add a chain case for each.

## The send (session_01CXLi5mHNdXy2b8WTkhwETY, 2026-12-12 11:12–12:10 UTC)
- **Why #571 (access-cron-379.zip, #379) sat on staging.** Its before-and-after look passed at 10:53 UTC, but the verdict listed 17
  visitor views as "(not compared)". Each had been refused before and after alike (the sign-in page, a 404). `compare()` skipped
  them before marking them compared. `Releases::agentGate` (A7) then held an admin-only change (Access.php, Releases.php::can) for
  a Design review and a COO review, and no call for them ever started.
- **Fixed at the cause.** `tools/page-audit/beforeafter.mjs` counts an identical refusal as compared; a different refusal is listed
  as changed (PR #2296; `tools/piece3-tests/compare-visitor.test.mjs` cases 7–8).
- **#379's zip resent unchanged** as `access-cron-379-b.zip`, replacing #571 (PR #2298). It became release #573, Live 11:45 UTC,
  with `visitor_changed: []`, synced 11:46 UTC (`47ad8f3`). A zip named under "replaces" no longer holds its resend at check-out
  or at the zip check (`checkout.replaced_names`; `test_r14_claims.py::test_replaced_release_claim_never_clashes`).
- **r2 live.** Release #574 went Live at 11:54 UTC, synced 11:55 UTC (`a41d069`) and was byte-checked; its claims were returned.
  The backlog's clean ran at 12:00 UTC: open 534 → 352. Unstick went 213 → 43, privacy 19 → 7, and real stayed 302 → 302. 164 tickets
  were consolidated, 18 retired and 40 kept (a release or draft in flight), in 66 like kinds. Undo:
  `queue.py undo-review 1126 backlog-1126`.
- **r2 rebuilt** on #573's `Releases.php::can` and sent (PR #2301). send.py's chain test now copies `sync-app/admin`: lib requires
  `Access.php` since #573, and without it every pipeline send failed. e2e: 27/27.
- The chain test needs MariaDB in the container: `apt-get install -y mariadb-server`, `mysqld_safe &`, a user, then
  `CREATE DATABASE lv_main`; send.py with `DB_HOST=127.0.0.1 DB_DATABASE=lv_main DB_USERNAME=… DB_PASSWORD=…`.

## r3 onward (the CEO's brief to this session, step 2; each a fresh session sized under 200k, R6)
All of it is already set in **decisions/0183** (the operating model, merged 11:25 UTC): cite its sections, don't re-decide.
- **r3: money (0183 §4.2–4.4, §5).**
  - (a) The balance: a migration records Jason's reading (promotional $24.63, expiring 2026-12-27 14:12 UTC; purchased $12.92;
    auto-reload off; read ~10:15 UTC), with `data_reason` and an Undo. Logged spend since then (`ai_call_log`, `ai_batches`) is
    subtracted, promotional first. A reading field lets Jason enter a new one in seconds. The floor is a Thresholds setting,
    default $2. Earmarks are read from each service's allocation (`ai_month_usd`, BatchRun's cap, the Operations/0163 budgets).
    When they add up to more than the balance, a ticket goes to the CFO lane.
  - (b) `FlowGuard` (planned in the r2 hand-off above): runaway loop, repeated failure, a call or ticket costing more than 2× its
    kind's norm, the floor or an earmark reached. A trip pauses only the offender.
- **r4: cost (0183 §4.6, §9).**
  - (c) Cost per Done by kind and model step, and the cheapest step that passes.
  - (d) Prompt caching in `AiClient::post` and `BatchRun`, with a `cache_read_input_tokens` column.
  - (e) Spend by kind against the allocations, and the daily trend measures (move 10358), on Operations.
- **r5: gates (0183 §2, §1, §7).**
  - (f) PRE-STAGE at send: in-scope files only, the Done-when tests pass on live, the chain test and zip check pass. A failure
    goes back to the same call.
  - (g) BEFORE stores its expectations with the release; AFTER on live is audited against them.
  - (h) Terms lock at Plan; only code moves a stage; set, build, review and verify are separate calls; a gate failure leads only
    to rework or "Escalation done: …".

  Chain cases are needed for each, including an out-of-scope file and a failing Done-when caught pre-stage.

## What the system learned (this send)
- A refusal the same before and after is a compared view. "Unknown is never none" must not turn a known, unchanged refusal into a
  change (`compare-visitor.test.mjs`).
- A resend's replaced release holds nothing against it (`test_r14_claims.py`).
- The chain test's copy of the site must hold every folder lib requires (`send.py`, `app/admin`).
