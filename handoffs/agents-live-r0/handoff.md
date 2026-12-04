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

## State at 04:02 UTC (deadline 04:00)
- Live: #425 (agents-live-r0, 03:04) and #427 (ba-retake-noitem, 03:54: a lost wait's verdict is retaken; a busy check lock is said).
- Not live: #426 (agents-live-r0-switch: team_runner on by default). It passed its after look at 03:08 and #427 is live, but
  at 04:02 it was still not published, so no agent acts on the live queue yet. A live read of #426's record and its
  `site_release_settings` keys is needed (an existing item, a `ba:426` entry, or `ba-retake:426`).
- Ready, not sent: #293 (release 3, `handoffs/pm-command-293/`, Release & QA PASS on #293) with the 5-minute Scheduler lines
  and the four pm_* tables in staging-tables.php. Both are built on #286's copies and wait for #286 to be live and synced.
- Not done: confirming one real ticket moved by an agent on the live queue (it needs #426 live).

## What the system learned (2026-12-04)
- A release's before-and-after wait (`ba:<id>`) can vanish undecided, and nothing re-read the verdict already on main.
  `retake()` now covers a release with no item (#427). Why the entry vanished isn't known yet (#218).
- releases_tick's pace and the ping both run `advance()`. A silent `[]` hid which path stopped. A busy lock now says itself.
- A session can't read live-read's artifacts here (their blob host is blocked). Live facts come from a session that can, or
  from a check that commits its answer to the repository.
