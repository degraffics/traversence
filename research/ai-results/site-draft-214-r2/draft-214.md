PLAN:
- Cannot produce a correct change set from what was given. The check sent the last draft back because FILES named no file with its fingerprint; that happens when there are no CHANGES, and the cause is that the pieces below are missing, not that the fingerprint format was wrong.
- Blocking gap 1: app/ui/faq/ is a directory listing (a list of subfolders, no file text). It is not a file I can edit; faq.md is written by the applying session and is not part of this draft.
- Blocking gap 2: app/lib/staging-tables.php (R14) is not given, yet the new table operating_expenses and its log table must be classed there in the same release; I cannot write an OLD block for a file I cannot see.
- Blocking gap 3: the "expense schedule" (commercial.md §5, brought forward) is not given: no file, class or function is named that renders it. The Done-when check (a test expense raises its category total and the month's total on the expense schedule) needs a consumer, and Bookkeeper::spendByMonth feeding an "expenses block" has none I can point at.
- Blocking gap 4: the list of known expenses seeded from commercial.md §5 (Claude Max, Railway, Name.com, Fly.io, Bluehost: vendor, usual amount, category) is a fact only commercial.md holds; it is not given.
- Assumes: tv_admin_fold(string $title, string $summary, string $tone, string $x, string $body, bool $open) as used in app/admin/bookkeeper-console.php; Access::can returns [bool, string]; Auth::currentUserId() returns ?int.
- Assumes: Bookkeeper::clean is private, so OperatingExpenses needs its own copy or Bookkeeper::clean must be made public (a change to Bookkeeper::clean's visibility).
- Assumes: Thresholds::get / Thresholds GATES: limits such as max amount, max receipt-reference length and note length must be Thresholds settings (R-limits), but app/lib/Thresholds.php is not given.

FILES:

CHANGES:

QUESTIONS:
- Please give app/lib/staging-tables.php (to class operating_expenses and its log table, R14) and app/lib/Thresholds.php (to add the register's limits as gated settings).
- Where is the expense schedule rendered or computed, and from what function does it read per-month category totals (commercial.md §5, brought forward)? Without it the "feeds the expense schedule" check cannot be met.
- What are the known expenses to seed the 'still to log' checklist (vendor, expected amount if any, category for Claude Max, Railway, Name.com, Fly.io, Bluehost) as commercial.md §5 states them?
