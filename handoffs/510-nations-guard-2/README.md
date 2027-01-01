# #510 sm-nations-guard-2: build record

Ticket: support #510 (key sm-nations-guard-2), the follow-ups after #489 (nations-guard-489, live): moves 2691, 2750, 2766,
2833 (the ticket), 2822 (the Guard's Go) and 2823 (the CTO's). Builder: CTO, session_01CXLi5gqXGWcx1DvnNPv5ja. Built on the
mirror's Sync: 2027-01-01 08:55 UTC (e8448f6; none of its files changed from d13d138). Zip: `releases/handover/nations-guard-510.zip` (its `release.json` says what
and why). `build/` holds the zip's files; `renders/` the admin page and the map card at 1280 and 390.

## The walk's numbers on live (live-read rows, numbers only)
`search_index_state` has no `nations_walk1*` row yet (the read worked: its total was read; every key's pattern and a plain
`nations_walk1` match failed at 1280 and 390). So #489's walk (SearchIndex::refresh) hasn't recorded a run on live:
moved, hidden and failed ids are not there to count. Runs 53111270230 (a wrong pattern), 53111841120 and 53112287937; their
logs were deleted by live_read_words.py; deleting the runs themselves was refused to this session (left for the session manager).

## Tests
MariaDB as in handoffs/489-nations-guard/handoff-r2.md; app dir = mirror sync-app with build/app over it; root = mirror
(sync-app as app/, sync-storage as website/, with sync-storage/discovery checked out) with build/ over it.
`php tools/identity-tests/nations-guard-510-db.php <app>` 37/37 (on live: (0)'s rollback throws "There is no active transaction", and (1) fails);
`python3 tools/identity-tests/nations-guard-510-paths.py <root>` 27/27 (0/27 on live);
nations-guard-489-db 85/85 (its CLI undoHold cases now pass the Guard's Go), 489-paths 47/47, recrawl-point 17/17 (its (f)
changed: upsertEntity now holds the point on the land itself), variants-db 99/0, census-backup 14/15 (same as live).
Drop the nations tables between test files (they share lv_main).

## For the ADR manager: Suggest a change to decisions/0066 (not applied)
Suggest a change to decisions/0066: a listing's verified owner's own pin on a nation's land is the owner's publication, not a
public-source find, so code doesn't move it (Nations::machinePoint already leaves 'verified' listings and PERSON_SOURCES alone,
and FAQ 0500 says "a pin our team or the business's verified owner sets isn't moved by code"). 0066 doesn't say this yet;
its authorization line covers only public sources. Proposed wording: "On a nation's land, a point the listing's verified owner
(or our team) set is theirs and is kept; only machine-found points follow the pin rule." Decided at its tier (the Guard, Tier 4).

## r3 (R&Q No-go 3037 + 3040)
Block 1: holdReady runs no DDL inside a transaction (above). Block 2: map-view.js::backToList claimed (the card words' line
sits in it by the claim's function map). upsertEntity's one-transaction wrap is left for sm-nations-guard-3: block 1's fix
is in holdReady and doesn't touch upsertEntity.

## What the system learned
- A `CREATE TABLE IF NOT EXISTS` commits the open transaction in MariaDB even when the table exists (R&Q 3037, live since
  #489): never run DDL in a transaction; read the table with a SELECT and create it only outside one (Nations::holdReady).
  My first fix (make it before guardNow's own transaction) missed the callers that already hold one (ingest, intake).
- Putting the guard in the writer (upsertEntity) changes old tests' expectations on the land (recrawl-point (f)): grep the tests
  that name the function before calling a change safe.
- live-read rows returns `_pk`/`_label` (the first string column), not the columns by name: an expect pattern on a key/value
  table matches `"<key>","_label":"<value>"`.
- tv-ask.js turns a `data-tv-status` paragraph into a "Success:" notice: an error banner is plain `role="status"` text.
