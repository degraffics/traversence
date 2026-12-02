# team-levels-waves-2-4: the levels of waves 2 to 4 in one release

The session manager's call (b), 2026-12-02: a level given inside each agent's own release holds that release for the
Founder every time (the site reads an UPDATE as the data territory, `Releases::rule2`). So, as wave 1's #347 did, one
release gives the 21 roles in the last table of `handoffs/team-agents-rules.md` their listed levels, under Jason's
delegation of 2026-11-28 20:15 UTC (decisions/0180 §2's note), and every agent's own release is code only.

- `build/app/migrations/2026-12-02_team_waves_2_4_levels.sql`: generated from that table (`levels.json` is the same list
  for the test). Each role only while it has no level; a role already holding one keeps it (content-editor does).
- Test: `php tools/team-tests/levels-waves.php <root>/app <the migration> handoffs/team-levels-waves-2-4/levels.json`
  (13 checks on MariaDB; it resets the bench).
- It may wait for the Founder's batch: tell the session manager if it does (they notify him once).
