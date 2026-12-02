# team-wave-4: agents 31 to 42, one release

Jason, 2026-12-02 (decisions/0179's note, order 3): one coherent release per feature; agents 31 to 42 go as one.
Rows 31 to 42 of `handoffs/team-agents-rules.md`: tier4-eng, tier4-data, tier4-mission, tier4-money, triage-accounting,
billing-check, triage-marketing, triage-sales, brand, seo, onboarding, retention. Code only. Built on agent 30's release.
`handoffs/team-agent-31/`, `-32/`, `-33/` hold the first three as they were prepared one by one; this build has all twelve.

Changed from the drafts: `logChecks()` (one logbook line per check: the logbook keeps 400 characters a line); a new
ticket's why at most 380; Prior Ruling Checks read answered Resolution tickets from the table (`priorRulingsIn`,
`priorRulingsOn`, `priorRulingsMoney`); an agent's own ticket (`CIO_SOURCE`, `ONB_SOURCE`, `RETENTION_SOURCE`) is never
reviewed or stepped again.

Tests: `built-keeps.php <new> <agent 30's> <the twelve steps>` (6) and `tools/team-tests/team-<step>-db.php` for each.
