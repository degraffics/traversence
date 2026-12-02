# team-agent-32: Chief Information Officer (6), its tier4-data step

Row 32 of `handoffs/team-agents-rules.md`. Code only (its level came with #357). Built on agent 31's release.
From `research/ai-results/w5-agent-steps/agent-32-tier4-data.md`, stacked with `handoffs/team-agents/stack_draft.py`.
Changed from the draft: it uses the file's `priorRulingsIn` and `proposedBefore`; the new ticket's why is short (the queue
keeps 400 characters) and its checks are logbook lines; `tier4EngFor` and `tier4OpsFor` skip a review's own ticket
(`CIO_SOURCE`).

Test: `STAGING=1 php tools/team-tests/team-tier4-data-db.php <root>` (27). `built-keeps.php` 6.
