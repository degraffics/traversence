# #649: every GO Code but Wi-Fi is dynamic; the paid gate opens the owner's editing (release go-codes-dynamic)

Ticket: support #649 (key sm-go-codes-dynamic). Builder session_01CXLi5j8NamsMLoAZkX12SK (start: move 5142, plan: move 5161).
Jason's Tier 5 direction (moves 5129, 5133); the ADR manager's reading (move 5134) and 0094's note of 2027-01-02 (PR #3187).
Built on Sync 2027-01-01 23:25 UTC (traverse-3way-sync 3146ab7); every file starts from its live copy.

- **Stored dynamic:** `ShortCodes::issueGo` and `forPage` insert `dynamic = 1`; Wi-Fi has no short code (`QrIssue::DIRECT`).
  Migration `app/migrations/2027-01-02-go-codes-dynamic.sql`: `dynamic = 1` on every row, and a page code for exactly a
  listing's, landmark's or recreation area's page gets its record in its empty payload. UPDATE only, safe twice, `data_reason`.
- **Page codes by record (item 4, record resolution):** `ShortCodes::RECORDS`, `recordOf`, `recordPath`, `recordFor`;
  `resolve` opens the record's page as `recordPath` builds it now, so a new address for listings is one change in code and
  every printed code follows. `forPage` keys by the record (a slug on the address still hands out the one code). 596fw5
  opens `/listing/view.php?id=8807`, tested through the router (php -S), with its stored path out of date too.
- **Staff (market/codes.edit):** the drawer's Repoint and Undo for a shared page's or a member's/business's link code
  (`ShortCodes::staffRepoint`, `staffUndo`, payload history as `OwnCodes::repoint`); a page repoint moves `target_key`
  (left off when another code holds the new page's). A GO Code is changed on its order (Fix, `QrIssue::staffFix`), as now.
- **Owners (the paid gate):** `QrIssue::gateOpen` (QR plan; a business's Core and up), `lockedWhy`; `fix()` opens an issued
  non-Wi-Fi code to its buyer while the gate is open and returns what it held (Undo on Manage GO Codes). Never a guest's, a
  revoked (refunded or charged back) or an our-team-paused code. Manage GO Codes: the pencil per code, greyed with its reason
  when locked (tap says why); "Change what it does" in its details. Members' own links: `canRoute` unchanged except page and
  go kinds never route by owner; the lock says which plan opens it.
- **Words (R16):** FAQ 0020, 0060, 0080, 0137 reworded from a visitor's view; titles (anchors) kept.
- Tests: `tools/trvgo-tests/go-codes-dynamic.php` (MySQL/MariaDB + the router): 50 checks pass. own-codes, claim-word,
  word-codes, ledger and end-dates give the same results on the live mirror and with the zip laid over (their known
  failures are this sandbox's missing data files, not the zip).
- Renders: `page-1280.png`, `page-390.png` from `page.html` (the built `mine()` card with sample state: open, locked, Wi-Fi);
  no sideways scroll at 390. Rendered with sample state; the real run happens on live.

## r3 (CTO Tier 4 No-go, move 5253)
- The drawer hid Repoint and Undo on a sold code (r2), but `market/codes`' act still took a direct POST. It now refuses
  `repoint` and `undo` on exactly the codes whose drawer shows Sold (not ours, `OwnCodeOffers::staffLine` set): "Not changed:
  Sold to … It was sold, so there's no Undo here … Its order: /admin/order.php?id=…" (the reason and the way forward, R14/R26).
- `tools/trvgo-tests/offers.php`: a direct act POST to Repoint and to Undo a sold code is refused and its target stays put:
  85 passed (84/85 with the r2 zip). `go-codes-dynamic.php` 50/50. Built on Sync 2027-01-02 01:58 UTC (4f0d303); the
  other files are r2's, unchanged (live hadn't moved under them). Zip go-codes-dynamic-3 replaces go-codes-dynamic-2.

## Admin's test
- A shared page's code in /admin/market/codes: Changeable says our team changes it, and the record it opens; Repoint
  (a page on our site) and then Undo: back to … on the same drawer.
- A member's link code: Changeable says whether its owner's plan is on; Repoint with Undo.

## Not in this release
- The CFO's weighing of invoice and Terms wording (the QR plan now opens editing of bought codes): no wording changed there.
- commercial.md §1.2's "Static codes can become Dynamic later by adding the QR plan": a docs follow-up with the CFO's view.

## What the system learned
- Hiding a button is not a guard: the act handler repeats the drawer's own test, and the test posts the act directly (r3).
- A page code keyed by the path as shared made one record two codes (with and without a slug); keying by the record is the
  fix, and a record type list (RECORDS) is the one place a new route changes.
- send.py's --check is refused to sessions by the alignment hook, so map_check.py, rules_check.py and zipcheck.py are run
  by hand before the handover; a hotspot claim names the entry as zipcheck prints it (with its quotes).
