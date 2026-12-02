# Agent 02: Staging & Release Workers (22), the release-watch step

Ticket: "Agent online 02 (wave 1): Staging & Release Workers (22)". From the batch's draft
`research/ai-results/w5-agent-steps/agent-02-release-watch.md`, applied to the live TeamRunner.php with
`handoffs/team-agents/apply_draft.py` and verified by the release line. It matches its row (02).

- `app/lib/TeamRunner.php`: `BUILT`, `applies()`, `run()`, `accept()`, and the new `releaseFor()` and `releaseFrom()`.
- `app/ui/faq.md`: one entry.
- Tests: `built-keeps.php` 6; `STAGING=1 TV_BENCH=1 php tools/team-tests/team-release-watch-db.php <root>` 32 (the bench part
  writes one release row and needs the wave 1 levels migration run first); runner.php 85; test-ticket.php 46.
- One fix to the draft: Accept names `/admin/config/releases`.
