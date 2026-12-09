I can't produce the plan or code changes yet, because I don't have the material they depend on. Here is what's missing and what I'd need to proceed.

**What I can't see**
- `app/lib/StagingSync.php`, so I can't see what line 608 compares, which two columns or expressions are involved, or whether one side is a literal, a join key, or a temp table column.
- The schema for the tables involved. The error names `utf8mb4_general_ci` vs `utf8mb4_unicode_ci`, but nothing tells me which table or column carries which collation, or whether the mismatch is at table, column, or connection level.
- The existing migration conventions (directory, naming, how R34's "safe to run twice" is normally implemented here), the existing check/test harness, and how alarm 2061 is raised and cleared.
- The text of CLAUDE.md R3, R7, R11, R34 and R37. You cited them, but I wasn't given their content, so I won't guess at what they require.
- The ticket Brief is cut off mid-sentence ("one collation across the compared columns (migration, safe twice, R34), or a..."). The alternative fix it was about to name is lost. Scope is also blank.

**Why I'm not drafting code anyway**
Writing a migration blind risks altering the wrong columns on a staging database, and a collation change on a large table can rebuild it and lock it. Writing the fix at line 608 without seeing it risks masking the cause. The ticket itself says to fix at the cause, which means the diagnosis comes first.

**What I'd need to apply this as written**
1. The contents of `StagingSync.php` around line 608 (say, lines 560-660) and whatever builds that query.
2. `SHOW CREATE TABLE` output for each table in that comparison, plus `SHOW VARIABLES LIKE 'collation%'` and `character_set%` from staging, and from production if staging is meant to mirror it.
3. Two or three recent migration files, to copy the idempotency pattern.
4. The existing check/test setup, to see where a "mixed collations" check belongs.
5. The full Brief, including the cut-off alternative.

**The shape the plan will likely take once I have them**
1. Reproduce on staging: run the failing statement, or `information_schema.COLUMNS` filtered to the relevant tables, to confirm exactly which columns disagree.
2. Decide the target collation by what production uses and what the rest of the schema uses. I won't pick `unicode_ci` or `general_ci` without seeing that.
3. Write a migration that converts only the divergent columns, guarded by an `information_schema` check so a second run is a no-op (R34). Check table size and run it off-hours if a rebuild is expected.
4. Add a check that queries `information_schema` for columns in our schema whose collation differs from the expected one, and fails loudly with the table and column names.
5. Verify: run the nightly full pass on staging, then confirm alarm 2061 clears on its next good scheduled run. I can't confirm the alarm clears myself, because that depends on the next scheduled run, which no session can fast-forward.

Send the items above and I'll turn this into exact code and migration text.
