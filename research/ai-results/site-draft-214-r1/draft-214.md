I can't give a correct change from the files provided, so there are no CHANGES. The register has to be classed in `app/lib/staging-tables.php` (R14), which I wasn't given, and the Thresholds rule for limits needs `app/lib/Thresholds.php`, also not given. Nothing else about the design blocks.

PLAN:
- Add `app/lib/OperatingExpenses.php`: `ensure()` creates `operating_expenses` and `operating_expenses_log`. The table has vendor, paid_on, amount_micros, category, receipt_ref, paid_by (default 'Jason (personal)'), source_note, uid, who, at, tz and status (logged|void). `add()`, `void()` (Undo, with a reason, logged), `list()`, `totalsByCategory(array $months)`, `toLog()`. No QuickBooks call, no money moves.
- `toLog()` takes the known-expense checklist (Claude Max, Railway, Name.com, Fly.io, Bluehost) from commercial.md §5 and removes the vendors already logged. I can't see the file, so the seed is a constant in the class.
- Add `app/migrations/2026-12-10_operating_expenses.sql` with the same CREATE TABLE IF NOT EXISTS statements. It is safe to run twice and uses no DELIMITER (R11, R34).
- Add a read-only `expenses` block, month => category => usd, to `Bookkeeper::spendByMonth`'s return, so the expense schedule is fed. Existing keys are unchanged.
- Add a fold 'Operating expenses paid personally' to `tv_admin_mod_money`: the add form, the 'left to log' list, category totals, and Void with a reason. It reuses `form()`/`table()`. Posts use a new `bk_do` branch gated by REVIEW.
- Limits: `OperatingExpenses` has no size or count limits of its own. Field lengths are schema widths, and the amount rule matches the existing `Bookkeeper::addEntry` regex.
- Assumes: `Database::t` returns a backticked table name, as given in the reference. `OperatingExpenses` does not use it, since it makes its own tables.
- Assumes: `tv_admin_fold` has the signature used elsewhere in the console: title, summary, tone, '', body, open.
- Tests (tools/bookkeeper-tests/test_operating_expenses.py) and faq.md are for the applying session.

FILES:

CHANGES:

QUESTIONS:
- `app/lib/staging-tables.php` (needed to class `operating_expenses` and `operating_expenses_log` under R14) and `app/lib/Thresholds.php` (needed to confirm no limit key is required) are not among the files given. Please carry them so I can add the staging-table lines.
