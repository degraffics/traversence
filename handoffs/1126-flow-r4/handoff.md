# #1126 release 4: cost and flow (2026-12-12)

Build session: session_01CXLi5gjoxjsiyXjcniFLww, started by the CEO. Start record: move 10411 (its id is corrected by move 10412).
Built on Sync 2026-12-12 12:34 UTC (`a7a70bb`, release #577 in it). Sent as `flow-r4-1126.zip` (`build/`), in main via PR #2307 (`a65a0ac`).
Release record: move 10437.

## What r4 does
- **#1200's Critical stall (the CEO, 12:52 UTC).** When a collect call ends done, `TaskCall::outcome` now starts the apply at once
  (`onReady`). On live nothing started it, so #1200 sat Ready to run from 12:32 UTC. Move 10430 set it Critical again, and its apply
  started (move 10436).
- **Proving set never stale.** `QueueReview::outsideSet` reads main's copy now (`DocsRepo::now`, at most once in 20 s) before it
  refuses a call.
- **(d) Prompt caching.**
  - `AiClient::cacheable` puts one breakpoint at the end of the system prompt. It never uses the automatic top-level breakpoint: that
    would pay the write premium on a unique question.
  - `BatchRun::build` caches the shared system prompt.
  - Cache reads (0.05× on Opus 5.5 and Sonnet 5.5, else 0.1×) and writes (1.25×) are in the cost.
  - Each call's `cache_read_input_tokens` is recorded in `ai_jobs.tokens_cached`, added by migration
    `2026-12-12_ai_jobs_cache_tokens_1126.sql`.
  - Not built: the fan-out that waits for the first response.
- **(c), (e) `app/lib/FlowMeasures.php`.**
  - Cost per Done, by kind and model.
  - Daily trends, and spinning: Done not rising while cost per Done isn't falling, or a repeated-failure trip.
  - Each ticket's priority, stage and condition: Moving, Delayed for capacity, or Escalated (a help request or a guard pause).
  - A condition ledger (`control_ticket_conditions`), so a stage's time is work time.
  - Each priority × stage has an expected time. It starts from 0183's seeds and becomes the measured norm once 5 stages finish (spans
    under 60 s don't count).
  - Conditions table 3.
  - `watch()` runs after every outcome (`FlowGuard::sweep`) and when Operations opens:
    - a stage or condition past its time trips `guard:s:<id>:<stage|cond>` to the COO's lane and pauses nothing;
    - spinning trips `guard:s:spin` and settles by itself;
    - only stages and conditions entered after `flow:watch_from` (its first run) are tripped.
- **Operations → Costs** (https://traversence.com/admin/config/costs) has five folds: API balance, Cost per Done, Daily trends,
  Flow (every open ticket), Expected times.

## Tests
- e2e step 'flow r4', 15 cases. Live: 29/30 steps, 14 failing. Build: 30/30.
- The chain test needs MariaDB. The live mirror has no `app/migrations`, so r3's migration must be copied into the test root.
  See this session's method: rsync sync-app, then copy `handoffs/1126-flow-r3/build/app/migrations`.

## Left for r5 (a fresh session, under 200k)
- (f) PRE-STAGE at send.
- (g) BEFORE saves its expectations; AFTER checks them on live. Confirm runs a Done-when's job at once (move 10369).
- (h) The ticket, agent and gate controls (move 10357).
- Claims: `faq.md` by section; check-in on the byte check; the stale-base refusal. Each gives Delayed a reason (`delayed:claim`,
  `delayed:event` in `FlowMeasures::CONDS`; `conditions()` reads only capacity, help and the guard today).
- Code-only steps keep moving when plan usage is out (note item 8, a chain case).
- Priority raised and lowered by code on evidence (note item 1).

## What the system learned
- **A plan call that ends must start the build on that event.** The scope, mockup and design calls re-dispatched; collect didn't. A
  Critical ticket waited for the hourly offer.
- **The zip check reads delivery records, which go stale.** `flow-r3` still read pending after it was live. Run
  `deliveries.py verify --mirror …` before sending a release that builds on one that has just gone live.
- **`lastInsertId` must be read before any other query.** A `SHOW COLUMNS` in between resets it.
- **Norms from instant code moves would trip everything.** Spans under a minute are left out. The watch starts from its own first
  run, so the open backlog is shown, never mass-tripped.
- **A release going live moved multi-release #1126 to Confirmation**, and its verify judged the stale Done when of 2026-12-11.
  - It was set back to Building (incident, move 10417).
  - Its Done when was updated to 0183's items (moves 10424–10426).
  - The session took the ticket so agent calls don't run on it.
  - The cause (a named release going live moves its ticket, with no notion of later releases) is still open: r5 or a ticket.

## r4b (13:10 UTC), and the next session's first steps
- Release #578 (flow-r4) withdrew itself on staging: its migration ran on the main database, where `ai_jobs` doesn't exist
  (`Database::t` puts it in another). It was resent as `flow-r4b-1126.zip` (PR #2309, `2ad086a`) without the migration: `AiClient::hasCached`
  adds `tokens_cached` itself, in `ai_jobs`' own database.
- In the same PR, `tools/pm-task/outcome.py evidence()` makes an apply that runs out of turns, or ends with no RESULT line, done when its
  zip reached releases/inbox on main. Cause: #1200's apply 1200-261212125405 (move 10442) was judged failed after building and landing.
- This session handed off at its context limit with r4b on its way to staging, not yet live. The next session:
  1. follows `flow-r4b-1126` to Live and the byte check, and runs `checkout.py release-live`;
  2. records the result on #1126 and sends the CEO one line;
  3. if #1126 moves to Confirmation on r4b's live, sets it back to Building (incident, as move 10417);
  4. then builds r5 per the list above, in a fresh session.
- **What the system learned:** a migration for a table must find the table's database first (R34; `DataMove::GROUPS` and
  `Database::t`). The chain test's single database hid it, so a release's checks on staging were the first to run it there.
