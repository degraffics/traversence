# team-agent-12: Editorial Director (12), its editorial step

Row 12 of `handoffs/team-agents-rules.md`. Code only (its level, Manager, came with #357). Built on agent 08's release.

- `build/app/lib/EditorialDirector.php`: the earlier draft's library (`research/ai-results/ready/team-editorial-12`), as written.
- `build/app/lib/TeamRunner.php`: agent 08's file plus `editorial` in BUILT and three wiring points (applies, run, accept),
  each loading the library only when asked, as agent 04's does. The draft's own TeamRunner.php was an old whole file and
  was not used. The rules fingerprint is the same (`built-keeps.php`, 6).
- `build/app/ui/faq.md`: agent 08's file plus one staff entry.

Tests: `TRV_LIB=<root>/app/lib php tools/team-tests/team-editorial-tests.php` (36, no database);
`STAGING=1 php tools/team-tests/team-editorial-db.php <root>` (20).
