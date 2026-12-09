I can't draft the code changes yet. The ticket gives me the intent but none of the artifacts I'd need, and writing a migration against guessed schema would be worse than useless on a production DB.

What I cannot know from the ticket:
- The table and column names. "The compared columns" in StagingSync is not identified: which staging table, which live table, which columns are joined or compared.
- The current collations on each side. #433 added a per-query COLLATE to fix a "mixed collation" error, which tells me the two sides differ, but not which is utf8mb4_unicode_ci already and which is not (e.g. utf8mb4_general_ci vs unicode_ci, or utf8mb4_0900_ai_ci on MySQL 8).
- The StagingSync source, so I can't write the exact removal of #433's COLLATE clause or show the surrounding query.
- Which index StagingSync is supposed to use, so I can't write the EXPLAIN check against a real index name.
- The DB engine and version (MySQL 5.7 vs 8 vs MariaDB), which changes the information_schema columns and the ALTER syntax.
- The repo's migration conventions (file location, naming, runner, whether R34's guard has a house helper), and which other columns or tables share these columns and could be affected by the change.

Plan, for the session to apply once those are supplied:

1. Inspect first (read-only). For the staging and live tables, query `information_schema.COLUMNS` for `COLLATION_NAME`, `CHARACTER_SET_NAME`, `COLUMN_TYPE`, `IS_NULLABLE`, `COLUMN_DEFAULT`, `COLUMN_COMMENT` on each compared column. Run `SHOW INDEX` on both tables and capture the current `EXPLAIN` of the StagingSync query as the "before" evidence.
2. Choose the direction of alignment. The ticket says utf8mb4_unicode_ci on both sides. Confirm that doesn't change comparison semantics for the live table's existing data (e.g. accent or case handling that other code relies on) before altering it. If the live side is the one changing, check for unique indexes that could start colliding under a looser collation. This needs a duplicate-check query run before the ALTER.
3. Migration, idempotent per R34. For each column, select `COLLATION_NAME` from `information_schema.COLUMNS` and only run `ALTER TABLE ... MODIFY COLUMN <same type/null/default/comment> ... COLLATE utf8mb4_unicode_ci` when it differs. Preserve the full existing column definition exactly, since MODIFY replaces it. A second run finds nothing to change and exits cleanly. Do not use a blanket `CONVERT TO CHARACTER SET` on the whole table unless inspection shows every column should change.
4. Code change. Remove the per-query COLLATE from #433 in StagingSync so both sides compare natively and the index is usable. Ship this in the same release as the migration, and only after the migration has run, because removing the COLLATE first reintroduces the original error. #433 stays live until then, as the ticket says.
5. Verification, matching "Done when". Run the migration twice on a copy of production data and record that the second run is a no-op. Capture `EXPLAIN` of the StagingSync query after the change and confirm the intended index appears in `key` (not a full scan). Run the nightly full pass and confirm it completes without the collation error.

Risks to flag for the session: the ALTER rebuilds the table and may lock it, so schedule it outside the nightly window and check table size first. If the staging table is large, consider doing it with the repo's online-DDL approach if one exists.

Send me the StagingSync query, the two table definitions (`SHOW CREATE TABLE`), the DB version, and an example of an existing migration, and I'll produce the exact migration file and the code diff.
