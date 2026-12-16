PLAN:
- The error is MySQL 1253: `COLLATE utf8mb4_unicode_ci` on an expression whose character set is `binary` (the MD5 hash and the CAST/literal results). Wrap each expression in `CONVERT(... USING utf8mb4)` before its COLLATE.
- Reading the file as it stands, the CONVERTs are already in the key join, the hash compare and the removed-rows query, so this task's code is mostly done. One compare still has a bare literal: the `b.lh <> ''` in the removed-rows query. It has no COLLATE, so it cannot raise 1253. It is left alone because wrapping it would change nothing and adds risk.
- The `b.k IS NULL` and column-to-column compares need no change. `b.lh` is a CHAR(32) column in the utf8mb4 base table, so `CONVERT(b.lh USING utf8mb4)` is already correct.
- I make no code change. The file shows every COLLATE already preceded by CONVERT. A second pass of wrapping would not fix anything, and I cannot see why live still fails without running it.
- Assumes: the live failure may come from a different build of StagingSync.php than the one given. The file carries a comment dated 2026-12-11 (#367), later than the alarm's 2026-12-10 04:45 UTC, so this file looks like it already includes the fix.
- Assumes: tools/staging-tests/collation.php is written by the applying session, per the brief's rules.

FILES:

CHANGES:

QUESTIONS:
- The given app/lib/StagingSync.php already has CONVERT(... USING utf8mb4) before every COLLATE in passTable (key join, hash compare, removed-rows query). Is the file on live older than this one (did #469's code ship before this change)? If live still runs the old text, the right action is to publish this file as is, not to edit it.
