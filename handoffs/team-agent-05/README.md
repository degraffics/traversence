# Agent 05: Chief Operating Officer (3), the tier4-ops step

Ticket: "Agent online 05 (wave 1): Chief Operating Officer (3)". From `research/ai-results/w5-agent-steps/agent-05-tier4-ops.md`,
stacked on agent 04's file. It matches its row (05).

- `app/lib/TeamRunner.php`: `BUILT`, `applies()`, `run()`, `accept()`, new `tier4OpsFor()`, `priorRulings()`, `tier4OpsWords()`.
- `app/ui/faq.md`: one entry. Tests: `built-keeps.php` 6; `STAGING=1 php tools/team-tests/team-tier4-ops-db.php <root>` 20.
- Its zip must also carry `app/lib/ItManager.php` only if agent 04 isn't live yet when it is sent (it calls it); send after agent 04.
