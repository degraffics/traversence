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

## Release 2 sent (draftcheck.zip, ticket #604, 2026-12-09)
`app/lib/DraftCheck.php` (collect, parse, check, record, gate, waiting) plus small edits in BatchRun (checks a settled `site:draft-<n>` answer; a redraft's tag `-r<n>`), TeamRunner (`draftBatch`/`draftJob`), TaskCall (`start` asks `DraftCheck::applyGate`; a pass or "Draft review: approved" record starts the apply), QueueDispatch (`record` passes 'decision' to TaskCall), GaugeTasks (`draft_review` flag in build-requests), Switches (`draft_review_first`, On). Tests: `tools/batch-tests/draftcheck_test.php <lib dir>` (71 checks). The CEO role's review is a ticket record: `queue.py record <id> decision --as "CEO (<session>)" --note "Draft review: approved — …"` (or "Draft review: returned — …" for a redraft); only a role containing "ceo" counts. No Tier 4 review was recorded by this session.
## What the system learned
- `tools/team-tests/pm-acts.php` has two failures on main already (empty-lane, stall flag); not from this release.
- `tools/batch-tests/batchrun_test.php` needs the app's migrations folder next to lib; run it against the whole mirror root.
