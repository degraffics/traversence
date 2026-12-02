# team-agent-07: Schema & Migration Guards (24), its schema step

Built and tested, **not sent**: it goes after agent 02's fix (`handoffs/team-agent-02-fix/`), whose release summary it reads
and whose TeamRunner.php it is built on. Row 07 of `handoffs/team-agents-rules.md`.

Written by the release line, not from the batch's draft (`research/ai-results/w5-agent-steps/agent-07-schema.md`): the draft
read `app/migrations/*.sql` from disk (migrations are deleted once run, and the runner is on staging) and set the tier
through `GaugeTasks::edit`, which takes no tier.

- `build/app/lib/TeamRunner.php`: the fix's file plus `schema` in BUILT, a line in `applies()`, a branch in `run()` and
  in `accept()`, `schemaFor()` and `schemaFrom()`. The rules fingerprint is the same (`built-keeps.php`, 6).
- `build/app/migrations/2026-12-02_team_agent_07_level.sql`: schema-guards gets Staff, no department (the rule list's
  table for waves 2 to 4), only while it has no level. `release.json` carries its `data_reason`.
- `build/app/ui/faq.md`: the fix's file plus one staff entry.

Its limit: it judges from live's release summary (file names and verbs, never SQL), which reaches staging once a night,
so its proposal comes after the release was taken in. Tier 5 for the data verbs is what `TeamRunner::tier()` gives.

Tests: `TV_BENCH=1 STAGING=1 php tools/team-tests/team-schema-db.php <root>` (36, no `site_releases` table);
`php tools/team-tests/agent-level.php <root>/app <migration> schema-guards staff '' schema` (8; it resets the bench).

To send: after the fix is on staging or live, check `build/app/lib/TeamRunner.php` differs from the fix's only by schema's
lines, zip `build/` (release.json and app/), `send.py` with `--allow-pending` for what isn't verified yet.

**2026-12-02, code-only:** the level migration is gone from `build/` (the session manager's call (b)): the level comes with `handoffs/team-levels-waves-2-4/`. Its first send, #354, carried the migration and was held (the site reads an UPDATE as the data territory); this build replaces it (`"replaces": ["#354"]`).

**2026-12-02 05:22 UTC: live as #354**, as first sent (with its level migration, which ran first; it was not held after all). The code-only build here was never sent and isn't needed.
