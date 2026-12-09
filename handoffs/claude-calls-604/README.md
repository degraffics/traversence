# Hand-off: tickets #604 / #605 (queue moves 1159, 1160)

**Release 1 is Live: #443 (2026-12-09 15:19 UTC), tickets moved to implementation.** Source: `releases/inbox/claude-calls-604-605.zip`
(its `release.json` says what changed); tests `tools/batch-tests/batchrun_run_test.php <BatchRun.php>` and `claudecalls_test.php`.

## What the system learned
- Work-queue ticket ids are not move numbers: moves 1159/1160 are tickets **#604/#605** (`site-audit/results/build-requests.json`).
- `send.py` compares against the mirror's working tree: edit a copy, never the mirror's files in place (restore it with `git checkout -- sync-app`). It also blocks while another release's delivery isn't verified live: run `deliveries.py verify --mirror …` first.
- The Claude card is the runtime gauge `o-claude`, read in `ControlGauges::reading` (now from `ClaudeCalls::reading`); call log table `ai_call_log`; one step after every call: `ClaudeCalls::after()`.
- BatchRun keeps #441's `late()` rule; past it: one alarm (`batch:late:<id>`), one incident, hourly looks, ends after `KEEP_DAYS` 28.

## Next: release 2 under #604 (CEO message 2026-12-09 15:14 UTC; the "Added…" part of item 2 in research/discussions/2026-12-09-batch-stall-and-scheduler.md)
(a) collect before draft: a batch draft carries the ticket's files from the live mirror, fingerprinted, plus the applicable rules; no draft for a ticket with an empty Brief or no Done when (all saved drafts in research/ai-results/site-draft-*/ say "I can't see the repository").
(b) check before apply in site code ($0): fixed answer format, ticket unchanged, files unchanged since fingerprint, in scope, Tier 4 routing, budget; each result recorded on the ticket.
(c) review-first setting, ON: a passing draft waits for the CEO role's review (a record on the ticket) before `TaskCall` starts the apply.
Start with `BatchRun::submitDraft`, `AuditClock::batch`/`batchPayload`, `TaskCall`; claim with `checkout.py --ticket 604`; report Live to the CEO session.
