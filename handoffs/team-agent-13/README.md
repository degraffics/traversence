# team-agent-13: Front-End Content Writers (26), its content step

Row 13 of `handoffs/team-agents-rules.md`. Code only (its role, `content-editor`, already held a level). Built on agent 12's release.

- `build/app/lib/TeamContent.php`: the earlier draft's library (`research/ai-results/ready/team-data-and-content`), with
  `SLUG` set to the live slug `content-editor` (the draft said `content-writers`).
- `build/app/lib/TeamRunner.php`: agent 12's file plus `content` in BUILT and three wiring points (applies, run, accept).
  The draft's regions were whole old functions and were not used. The rules fingerprint is the same (`built-keeps.php`, 6).
- `build/app/ui/faq.md`: agent 12's file plus one staff entry.

Tests: from the site root, `php tools/team-tests/team-content-tests.php` (23, no database);
`STAGING=1 php tools/team-tests/team-content-db.php <root>` (19).
