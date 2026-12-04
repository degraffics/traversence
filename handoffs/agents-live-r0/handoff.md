# 0182 release 0: the agents work the live Work queue (#297)

Ticket #297 ("0182 release 0: prove the system runs"). Jason, 2026-12-04 ~02:45 UTC (queue move 996): "by 9pm I want the
agents and system in control". He OKed sessions writing the agent changes directly.

## What it changes (agents-live-r0.zip)
- `TeamRunner`: team_tick runs on live against the live queue (blocked('live') and the script's staging-only exit removed).
  It keeps the switch `team_runner`, the GET_LOCK, a ticket at most once an hour, and Undo. `onEvent($id)` runs one ticket's
  step at once, guarded against re-entry (`$busy`). A person's answer skips the hour's wait.
- `QueueDispatch::dispatch` and `::record` call `onEvent` for that ticket. The drain runs `gateRun` only, so the backstop
  owns the agents' steps. `openHelp()` returns open help requests.
- Steps act within their tier. `STEP_AT` is 'act' for every step except `brief` (Tier 5 words) and `release-watch`.
  `acts()` and `actOn()` accept the role's own proposal as the role: never on a person's ticket or a Resolution, and on a
  Tier 5 ticket only a tier4-* review. A Tier 4 review is also recorded on the ticket ("decision", "Tier 4 verdict, <role>…").
  `Releases::tier4Review` doesn't read that as a release pass.
- The gate step on live also needs `QueueDispatch::scope()` clear (the Pre-Build Scope Gate).
- A stall's session ask becomes the PM's help request (a "question" record that starts "Help request"). `report()`
  carries it as "help". At most 10 leftover asks are converted per run.
- Stall by priority (0182 Settled 1): P1 1 h, P2 4 h, else 12 h. `STALL_DAYS` is dropped (`--drops`, Jason's Settled 1).
- The daily audit stays on staging.

## Not in this zip
- `Scheduler.php` (team_tick and queue_drain_tick at '5min', team_tick's words, team_tick out of QUIET) is ready in
  `followup-scheduler/`. #286 (site-batch-286.zip) holds that file's claim, so it goes as a second zip on #286's live copy.
  Until then team_tick runs every 10 minutes on live too.
- The live switch `team_runner` defaults to Off. Nothing acts on live until it reads Everyone (System Configuration →
  Switches).

## Tests
`tools/team-tests/runner-live.php` (35 checks: the Scheduler checks pass with the follow-up's Scheduler.php),
`tools/queue-dispatch-tests/dispatch.php` 51/51, `silence.php` 49/49, `team-pm.php`, and the team-*-db rule checks, moved
from 'propose' to 'act'.

## Tier 4
Release & QA Engineering Lead, batch msgbatch_01AqHe4LDxiWNfHoai9wAZAN ($0.065): CHANGES. Fixes 1, 2 and 5 are made.
3 is answered (the verdict's words never match a release pass). 4: every step but gate already checks open proposals.
6: the fingerprint clear was named in the brief Jason OKed. The answer is in `research/ai-results/0182-releases/rqa-r0/`.

## What the system learned
- A rule that lives only in a constant (STEP_AT, STALL_DAYS) is part of the tree's fingerprint. Changing it clears the
  Founder's tree approval and the ceiling reads Planning. Steps that should act at once need 'act' in the planning column.
- Events recorded inside a run must never start a second run in the same request: a static guard, not the MySQL lock,
  because GET_LOCK is re-entrant for the same connection.
