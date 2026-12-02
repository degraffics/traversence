# team-agent-29: Customer Support Specialists (18), its support step

Row 29 of `handoffs/team-agents-rules.md`. Code only (its level, Staff, came with #357). Built on agent 28's release.
From `research/ai-results/w5-agent-steps/agent-29-support.md`, stacked with `handoffs/team-agents/stack_draft.py`.
Its limits: it works only on reports in the Customer Service lane (`TeamRoster::lane`); the friction words and answers
(`SUPPORT_FRICTION`) are a first reading for the Customer Service Manager to edit; Accept writes the words to the
logbook, nothing is sent.

Test: `STAGING=1 php tools/team-tests/team-support-db.php <root>` (20). `built-keeps.php` 6.
