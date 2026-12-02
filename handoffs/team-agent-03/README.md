# Agent 03: Operations & Policy Director (16), the policy step

Ticket: "Agent online 03 (wave 1): Operations & Policy Director (16)". From `research/ai-results/w5-agent-steps/agent-03-policy.md`,
stacked on agent 02's file with `handoffs/team-agents/stack_draft.py`. It matches its row (03).

- `app/lib/TeamRunner.php`: `BUILT`, `applies()`, `run()`, `accept()`, new `policyFor()` and `policyFrom()`.
- `app/ui/faq.md`: one entry. Tests: `built-keeps.php` 6; `STAGING=1 php tools/team-tests/team-policy-db.php <root>` 21.
- Send only after agent 02 (#349) has its before look; rebuild on the live copy if 02 is live and synced by then.
