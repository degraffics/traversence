# #1126 release 3: money and guard rails (2026-12-12)

The build session was session_01CXLi5ia5PWB3298BSYRCDB, started by the CEO. Its start record is move 10385. It was built on Sync
2026-12-12 12:07 UTC (`205e07a`). It was then rebuilt on critical-now-b-1126.zip (release #576), which changes `TaskCall::send`, once
that release was live. The release is sent as `flow-r3-1126.zip` (`build/`). It covers 0183 §4.2–4.4 and §5.

## What r3 does

### (a) `app/lib/ApiBalance.php`
- **The balance.** It is Jason's dated console reading minus the spend logged since: `ai_jobs.cost_micros`, plus `ai_batches` cost (or
  its reserve until the batch settles).
  - The promotional credit is spent first, until it expires. After that it counts $0, and later spend comes off the purchased credit.
- **The first reading** is recorded by `app/migrations/2026-12-12_api_balance_reading_1126.sql`:
  - promotional $24.63, expiring 2026-12-27 14:12 UTC;
  - purchased $12.92;
  - auto-reload off;
  - read at 10:15 UTC.

  The migration is safe to run twice, and its Undo is in the file.
- **New readings.** Jason enters a new reading on Thresholds & gates → API balance (`#api-balance`, in `app/admin/sections.php`).
  It counts at once.
- **The floor** is `api_floor_usd`, $2 by default.
  - At the floor, `AiClient::allow` and `BatchRun::send` refuse with the reason.
  - A ticket opens in the CFO's lane (`accounting-manager`) and closes by itself once the balance is above the floor.
- **Earmarks** come from the allocations the system already holds: `ai_month_usd` and `BatchRun::CAP_USD`, each counting what's left
  this month.
  - When the earmarks are over the balance above the floor, one CFO-lane ticket opens. Nothing is stopped.
  - With today's figures, this ticket opens on the first site AI call after go-live: $90 of allocations against about $35 above the
    floor.

### (b) `app/lib/FlowGuard.php`
- **What trips it:**
  - a runaway loop: one kind of call at one stage, more than 2× the measured calls per ticket and at least `guard_loop_calls` (6),
    counted again from a lift;
  - a repeated failure: a kind failing on `guard_kind_fails` (3) tickets in a row. Machinery failures and a verify's verdict don't
    count;
  - a call costing more than `guard_cost_x` (2×) its kind's median per done call;
  - a ticket costing more than 2× the done tickets' median.

  A norm needs 5 records before anything trips on it.
- **What a trip does.** It pauses only the offender, stored as `guard:t:<id>` or `guard:k:<kind>` in `site_release_settings`.
  - It records why on the offender.
  - It opens one ticket in the COO's lane (`project-manager`), never the Founder's.
- **How the pause shows.** `TaskCall::start` refuses with "paused: guard rail …". This happens before `decide`. It is never Delayed,
  counted, or turned into a help request.
- **How it lifts.** The pause lifts when the cause's ticket closes. `FlowGuard::sweep` checks for this after every call outcome
  (`TaskCall::onRecord`), and `start` checks again.

### Tests
- e2e step 'flow r3', with 13 cases:
  - live: all 13 fail, 28/29 steps;
  - build: 29/29.
- These pass the same on live and build: usage-meter, gate-calls, design-calls, stall-route, fastlane, task-call-test.

## Left for r4 and r5 (fresh sessions, each under 200k context)
- **r4: cost (0183 §4.6, §9)**
  - (c) Cost per Done by kind and model. `FlowGuard::calls()` and `outcomes()` already give the kind, model, status and cost of every
    call over 30 days; build on them.
  - (d) Prompt caching in `AiClient::post` and `BatchRun`, with a `cache_read_input_tokens` column.
  - (e) Operations: spend by kind against the allocations, with the balance and earmarks from `ApiBalance::report`; the daily trends
    (move 10358, corrected by 10368: to the lanes, never the Founder); stage timing per ticket against each stage's measured norm
    (move 10379), with Delayed and Escalated time counted apart.
- **r5: gates (0183 §2, §1, §6, §7)**
  - (f) PRE-STAGE at send.
  - (g) BEFORE saves its expectations, and AFTER on live checks against them. Confirm runs a Done-when's scheduled job at once
    (move 10369).
  - (h) The ticket, agent and gate controls (move 10357).
  - Claims: `faq.md` claimed by section; check-in at live plus the byte check; a stale base refused.
- **Also, from the Founder:**
  - when plan usage is out, code-only steps keep moving (a chain case);
  - Delayed and Escalated are conditions, separate from priority and stage, with each priority×stage's expected time (move 10384).
- **The CEO's scope note (12:07–12:10 UTC).**
  - Each ticket has three separate fields:
    - priority: Critical, Urgent, Due or Routine;
    - stage: Plan, Build, Implement, Confirm or Done;
    - condition: Moving; Delayed, with its reason (capacity, a claim or a named event); or Escalated.
  - Each priority×stage gets an expected time. It is seeded from 0183's table, then replaced by measured norms.
  - Each condition gets its entry trigger, its exit event and its expected duration.
  - All of it is shown on Operations. A breach is a guard-rail trip to its lane (`FlowGuard::trip`).
  - This is code only. The 0183 map is written by the ADR manager on #1199: read 0183 as that session updates it. It fits r4 (e)'s
    stage timing.

## What the system learned
- **A guard on "repeated failure of a kind" must leave out a verify's verdict.** A failed verify is how Confirm sends work back to
  rework. Counting it paused every verify in the chain test (#13, #10).
- **A loop count needs a restart point.** After a guard lifts with the stage unchanged, the old calls still count, so it re-trips at
  once. The count now runs from the last "Guard rail lifted".
- **The guard check goes before `decide`.** Otherwise a ticket whose calls were refused for another reason never trips it.
- **`batchrun_test.php` cases 2–3** fail the same on live and on the build. They are stale text checks, not this release.
