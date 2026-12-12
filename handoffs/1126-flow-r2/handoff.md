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
