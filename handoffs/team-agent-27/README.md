# team-agent-27: Public UI/UX Designers (27), its flow step

Row 27 of `handoffs/team-agents-rules.md`. Code only (its level, Staff, came with #357). Built on agent 26's release.
From `research/ai-results/w5-agent-steps/agent-27-flow.md`, placed by hand (`stack_draft.py` stopped: the draft re-typed a
line of the stall branch). One fix: Accept uses the site's `GaugeTasks::stepAdd`; the draft's `addStep` doesn't exist.

Test: `STAGING=1 php tools/team-tests/team-flow-db.php <root>` (27). `built-keeps.php` 6.
