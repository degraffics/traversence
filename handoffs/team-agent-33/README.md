# team-agent-33: Chief Marketing Officer (7), its tier4-mission step

Row 33 of `handoffs/team-agents-rules.md`. Code only (its level came with #357). Built on agent 32's release.
From `research/ai-results/w5-agent-steps/agent-33-tier4-mission.md`, stacked with `handoffs/team-agents/stack_draft.py`.
Changed from the draft: `priorRulingsOn` reads answered Resolution tickets from the table (not `GaugeTasks::queue()`,
which keeps only 7 days of answered ones); it uses the file's `proposedBefore`; Accept writes one logbook line per line.

Test: `STAGING=1 php tools/team-tests/team-tier4-mission-db.php <root>` (22). `built-keeps.php` 6.
