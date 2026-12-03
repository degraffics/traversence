# Work-queue #184: the standalone Bookkeeper (Back-Office → Money reports)

Builder session_01CXLi5ko7WTb5aDi9sdHvVa, 2026-12-03. One release, `bookkeeper.zip` (release record in `deliveries/releases/` once taken).

- **State:** sent (built on Sync 2026-12-03 06:40 UTC, 7b4b544). Tier 4 by 0180 §4 (it reads money): the CFO's (4) review recorded before live.
- **What:** `/admin/backoffice/money` replaces the Money reports bridge with a read-only Bookkeeper: Standalone/connected line;
  this month's spend by service against the register's caps; money in and out by month; flagged items for the Accounting Manager
  (statuses with a note, who, when, history, action log). See `build/release.json` for each behaviour's source.
- **The ~$9.60:** no provider usage feed exists (0163 §7), so the provider's figure is recorded as a reconciliation entry and the
  difference is flagged "Unattributed"; nothing hard-coded.
- **Tests:** `tools/bookkeeper-tests/bookkeeper.php` (55 checks, MariaDB). Screens at 390 and 1280 in `screens/`.
- **Follow-up suggestion (not built):** open flags raised as Work-queue tickets in the Accounting lane (ADR manager's note: "mismatches go to the Accounting Manager as tickets") — a ticket of its own.
