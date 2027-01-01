# #489 sm-ingest-nations-guard: build record

Ticket: support #489 (key sm-ingest-nations-guard), from the Privacy & 0066 Guard's move 2612 on #455. Builder: CTO,
session_01CXLi5hWMcbEnEB5Vqq2XrG. Built on the mirror's Sync: 2027-01-01 05:32 UTC (3dca22e). Zip:
`releases/handover/nations-guard-489.zip` (its `release.json` says what and why). `build/` holds the zip's files.

Measured on live first (live-read rows, numbers only): 140 rows in nation_shapes; 15,695 listings in search_index. A live
read can't run a boundary test, so the count of listings on a nation's land comes from the release's own walk:
`search_index_state` keys `nations_walk1_moved` and `nations_walk1_hidden` (read=rows table=search_index_state).

Tests: `tools/identity-tests/nations-guard-489-db.php <app>` (MariaDB), `tools/identity-tests/nations-guard-489-paths.py <root>`,
and `tools/identity-tests/variants-db.php <app>` (one test changed to Guard 2612's rule).

## What the system learned
- A live read can count rows but can't test a point against a boundary; a count that needs code is measured by the release's own
  walk and recorded in a state row a live read can fetch.
- `live_read_words.py` deletes the log when it reads it: save its whole output the first time (a filtered read loses the numbers).
- An expect check's `page` is the start of the file name (`rows-…`), not the width alone.
- Open, for its own ticket: listings' stored raw points from before this release are kept (search hides them); any page that reads
  `entities.latitude` directly (the listing page's map) wasn't checked here.
