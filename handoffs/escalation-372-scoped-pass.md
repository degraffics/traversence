# Escalation on #372: the nightly pass's scoped stand-in (2026-12-12)

Session `session_01CXLi5iu2QavVDjsUTFn69H`, Escalation role on #372, reporting to the CEO (session_01CXLi5iu2QavVDjsUTFn69H, then session_01CXLi5hpqNJZse4MQtAsD3b).

## What was asked

Why #372's verify wait wasn't set after releases #587/#588. Then the CEO redirected, on the Founder's word via the prior CEO: #372 must not wait for tonight. decisions/0183 §6 (move 10369) says Confirm runs the job at once. So #372's Done when is proved on a scoped run of the same code, and the night's full pass stays the audit after Done (move 10459's pattern).

## What shipped (both in `main`, live and byte-checked)

| Release | Zip | Ticket | What |
|---|---|---|---|
| #592 (live 19:46) | `scoped-pass-372.zip` | #1126 | New job `staging_scope_tick` (routine, QUIET, not on staging, `app/scripts/staging_scope_tick.php`) runs `StagingSync::passTable` over the asked tables, by default the 5 kept tables with the fewest base rows. It does nothing unless asked. Its note says `Scoped pass: … stg_base read by index PRIMARY …`. `Dispatcher::STAND_IN` maps `staging_night_tick` to it. `TaskCall::jobWait` asks for and wakes it instead of holding a heavy job "Delayed on a named event", and counts its finished run. |
| #595 (live 20:34) | `scoped-pass-372-r2.zip` | #372 | `TaskCall::standInRuns` puts the stand-in's latest run since this Confirmation on the verify brief. That run stands for the night's. A night run or alarm from before Confirmation is not this Confirmation's. |

Test: `tools/staging-tests/scoped-pass.php <app>` on MariaDB, 33/33. Dispatch tests r1–r3 are unchanged. The e2e chain test had no new failures: its 5 flow r3 checks fail the same way on live's copy.

## Where it stands

- Before #595 (19:48): with #592 live, #372's verify started at once on the scoped run. Verify 372-261212194807 failed. It judged "runs clean" on the Dec 12 night's alarm "its run never finished", which is #367's and from before this Confirmation. #595 fixes the brief.
- After #595 went live (20:34): no verify on #372 by 20:46. The week's usage was at about 93%, and agent calls stop at 95%. The CEO's plan is that the re-verify runs after Tuesday's reset if the cap holds it. Nothing for a session to do until then.
- Claims returned. No open zips.

## What the system learned

- A failed verify near the usage cap got no automatic move to Building and no rework apply for 10+ minutes. The CEO moved it by hand (recorded on #372, move 10883).
- A stage move to Building on a ticket whose named release is live bounces straight back (`GaugeTasks::advance`: Building to Implementation to Confirmation; move 10838). The route is one `queue.py batch` with `stage <id> building` and `release <id> <new zip>`, which holds it at Implementation so `checkout.py` accepts the claim (move 10872).
- A verify must be told which run stands for a heavy job's. Without it, the call reads any old alarm of that job and fails on it. This is now in the brief (`standInRuns`).
- `send.py`'s chain test runs on the live mirror alone. A zip built on a pending release that touches the pipeline fails there, so wait for that release to be live and synced, then build on the mirror.
- The scoped-pass test drops `lv_main` when it ends. Re-create it before `send.py`'s e2e step on the same local MariaDB.
