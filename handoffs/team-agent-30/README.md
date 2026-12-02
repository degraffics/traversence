# team-agent-30: Order & Fulfillment Lead (17), its order-check step

Row 30 of `handoffs/team-agents-rules.md`. Code only (its level, Staff, came with #357). Built on agent 29's release.
From `research/ai-results/w5-agent-steps/agent-30-order-check.md`, stacked with `handoffs/team-agents/stack_draft.py`.
Reading only (R29): the ticket's own record; no order, payment or ledger row. Accept writes Done when through
`GaugeTasks::edit()` only while it is empty.

Test: `STAGING=1 php tools/team-tests/team-order-check-db.php <root>` (24). `built-keeps.php` 6.
