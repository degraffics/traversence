# team-agent-02-fix: the release watch can see releases

Agent 02 (Staging & Release Workers, 22) went live as #349 with a step that does nothing: `releaseFor()` read
`site_releases`, which staging never has (decisions/0165 §3: live's release record is Never copied), and the Team's runner
runs on staging only. The bench it was tested on had the table. Harmless, useless, reported to the session manager.

## The Tier 4 decision (IT lane)

- **Decided by:** the session manager, for the IT Manager, 2026-12-02 (its message to the release line).
- **Decision:** option (A). Live writes a read-only release summary, with no private data, that the copy to staging carries.
- **Why:** the step needs a release's state and its checks' verdicts and nothing else; a summary of exactly that opens no
  fence. Staging still reads nothing from git (`StagingGate::ANSWERS['github']` stays `hold`) and calls nothing outside.
- **Stays closed:** option (B), reading `site_releases` on staging (moving it out of Never) or reading release records from
  git on staging. Neither is done here; either needs its own decision.

## What it is

- `Releases::ensure()` makes `release_summaries` (id, zip_name, state, checks, migrations, live_at, updated_at).
- `Releases::save()` calls `summarize()`: on live only, one row per release: each check as `[name, true|false|null]`, never
  its detail; each migration as `[file name, [verbs]]` from `ReleaseKind::writes`, never its SQL (read once from the
  release's kept files, kept after they're gone). A failure is logged and never stops the save.
- `staging-tables.php`: `release_summaries` in `FOLLOWS` (copied from live on the night by `StagingSync::followTables`,
  never carried by Publish).
- `TeamRunner::releaseFor()` reads `release_summaries`. "Not finished within an hour" is judged by the summary's own clock
  (its newest `updated_at`), not the time now, so a look that was still going when the copy was made is never called stuck.

## Limits

- The copy is nightly (`staging_night_tick`, 2:13 am Arizona): a proposal can come up to a day after the release stopped.
- Only releases saved after this is live have a summary.
- For agent 07 (schema): the summary carries each migration's file name and verbs, not its SQL text (an INSERT's values
  can hold private data). Its step can tell "only adds" from "updates, deletes, drops, renames, truncates or alters a
  column" from the verbs; it cannot quote the SQL.

## Tests

- `tools/team-tests/release-summary.php <root>`: 18 checks as live, 3 with `STAGING=1`, on MariaDB.
- `TV_BENCH=1 STAGING=1 php tools/team-tests/team-release-watch-db.php <root>`: 37 checks, the bench part with no
  `site_releases` table.
- `built-keeps.php`: the fingerprint, STEPS, STEP_AT and costs are the live ones (BUILT unchanged: no new step).
