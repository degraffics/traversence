PLAN:
Assumes: DraftCheck::classed already matches FOLLOWS_LIKE entries as ready PCRE regexes (no LIKE-to-regex conversion, no preg_quote on a pattern), as the ticket's Brief states and the live code shows.
Assumes: DraftCheck::check (refuses a draft whose tablesIn tables are not classed), DraftCheck::tablesIn and DraftCheck::classed already enforce the ticket's rule, tested at tools/batch-tests/draftcheck_test.php:255; no new behaviour is needed.
Change only a doc comment on DraftCheck::classed that states how it matches, so the % / _ question does not recur.
The apply session adds the test in tools/batch-tests/draftcheck_test.php: a table matching a FOLLOWS_LIKE regex is classed, and a table with % or _ in its name is judged by its quoted name (preg_quote'd) and by the regex only. Tests are the apply session's, not changed here.
No question blocks: the earlier concern about str_replace on a preg_quote'd pattern does not apply, since classed() has no such conversion.

FILES:
app/lib/DraftCheck.php @ eee14c613b4041e9

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
    /** Pure: whether staging's register (its live text, plus what the draft adds to it) classes a table: its name quoted, or a FOLLOWS_LIKE pattern. */
=======
    /**
     * Pure: whether staging's register (its live text, plus what the draft adds to it) classes a table: its name quoted, or a FOLLOWS_LIKE pattern.
     * A quoted name is matched literally (preg_quote, so "_" or "%" in a name are plain characters). A FOLLOWS_LIKE entry is a ready PCRE
     * regex ('/^wf_/' style) applied to the table name as written: there is no LIKE-to-regex conversion, so "%" and "_" are never wildcards here (#890).
     */
>>>>>>> NEW
