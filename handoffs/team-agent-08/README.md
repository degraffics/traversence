# team-agent-08: Privacy & Decision 0066 Guards (25), its privacy step

Built and tested, **not sent**: it goes after agent 07 (`handoffs/team-agent-07/`), whose TeamRunner.php it is built on.
Row 08 of `handoffs/team-agents-rules.md`. From the batch's draft (`research/ai-results/w5-agent-steps/agent-08-privacy.md`),
stacked with `handoffs/team-agents/stack_draft.py`, plus one line the draft lacked: the step never takes its own check
ticket (its words name privacy, so it would have proposed a check of the check).

- `build/app/lib/TeamRunner.php`: agent 07's file plus privacy's code. The rules fingerprint is the same (`built-keeps.php`, 6).
- `build/app/migrations/2026-12-02_team_agent_08_level.sql`: privacy-guards gets Staff, no department, only while it has no level.
- `build/app/ui/faq.md`: agent 07's file plus one staff entry.

It reads the ticket's own record, the queue and the reach map only (tables staging has); it never reads a held name.

Tests: `STAGING=1 php tools/team-tests/team-privacy-db.php <root>` (23);
`php tools/team-tests/agent-level.php <root>/app <migration> privacy-guards staff '' privacy` (8; it resets the bench, so
run wave 1's levels migration again before the other agents' tests).

**2026-12-02, code-only:** the level migration is gone from `build/` (the session manager's call (b)): the level comes with `handoffs/team-levels-waves-2-4/`. 
