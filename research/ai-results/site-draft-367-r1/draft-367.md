PLAN:
I cannot draft this fix from what I was given. The only file supplied is app/lib/StagingSync.php, and it is marked as new, meaning it does not exist yet. The failing statement at line 608 is therefore not visible to me, and neither is any schema or migration.

Without the real file I would be inventing the query and the table and column names. An OLD block must match existing text exactly and occur once, and I have no existing text to match. R3 also forbids inventing what is already there.

What I would do once I can see the code:
- Find the comparison at StagingSync.php:608 and the two columns it joins or filters on (one utf8mb4_general_ci, the other utf8mb4_unicode_ci).
- Write a migration that aligns those columns to one collation. It must be safe to run twice (R11), so it checks information_schema before running ALTER TABLE. It cannot use DELIMITER, procedures or IF NOT EXISTS inside ALTER TABLE (R34).
- Alternatively, if the mix comes from a table I should not alter, add an explicit COLLATE to the compared expression at line 608.
- Add a check that reports any mixed collations across the compared columns. It must not be placed under app/ or website/ as a test file (R11).
- Keep the code PHP 8.0 compatible (R37).

FILES:
(none: no changes can be drafted yet)

CHANGES:
(none)

QUESTIONS:
- Is app/lib/StagingSync.php really a new file? The ticket cites an uncaught PDOException at line 608, so it should already exist. Please supply its current contents, with its fingerprint.
- Which two tables and columns are compared at line 608, and which collation should be the standard (utf8mb4_unicode_ci or utf8mb4_general_ci)?
- Where do migrations live, and what is the naming and numbering convention, so I can write one that runs oldest first?
- Where should the mixed-collation check live (an existing health or alarm check, or a new one), given that alarm 2061 must clear on its next good run?
- Is it acceptable to ALTER the production-adjacent staging tables' collation, or should the fix be an explicit COLLATE in the query?
