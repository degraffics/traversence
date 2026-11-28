# Wave 1's Permissions levels (2026-11-28)

The Founder's ruling, through the session manager: "Ive set the rules for agents can't you turn on their permissions based on
what I've already approved". Tickets: Agent online 02 to 05 (wave 1).

- **Release:** `team-wave1-levels.zip`, one migration (`app/migrations/2026-11-28_team_wave1_levels.sql`): 22 Staff · Engineering,
  16 Staff · Operations, 11 Manager · Engineering, 3 Executive · Operations. 8 keeps its level. Written only while a role has no
  level; one logbook line each, "given under the Founder's ruling of 2026-11-28", never as his press.
- **Test:** `php tools/team-tests/wave1-levels.php <root>/app <the migration>`: 10 of 10 on MariaDB.
- **Way back:** clear the role's `acts_level` and `acts_dept`.
- **Waves 2 to 4:** each agent's release gives its own role's level (`handoffs/team-agents-rules.md`, the last table).
