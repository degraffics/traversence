# #489 r2: hand-off (builder session_01CXLi5hWMcbEnEB5Vqq2XrG, past 150k context)

State: PR #3135 carries zip 018164b36b80a745ff0299b0ac4ce20f4e0874be71d0be79f1cd6b541562a0ee (r1). Design is set to
changes-needed and the Privacy & 0066 Guard gave it a No-go (support move 2699): read 2699 in full first, and the CTO's advisory 2689.
Built on mirror d22095e (Sync 2027-01-01 06:49 UTC). Claims held by session_01CXLi5hWMcbEnEB5Vqq2XrG until ~10:44 UTC:
Nations.php, SearchIndex.php, crawler/IntakeStager.php, website/api/ingest.php, ListingIdentity.php::publicPlace,
staging-tables.php, FAQ 0500. Renew or re-claim them for the new session (checkout.py).

## r2 to build (session manager's list, from 2699)
(a) Other writers put raw points back into listings the guard emptied: the Geocoder (the census batch, and locateOne through the
    public api/locate.php, which also returns the raw point to the visitor) and crawler/Refresh.php setPoint('site'). Route every
    point write through Nations::guardEntity, or put the guard inside the point-writing functions (CTO advisory 2689).
(b) Existing raw points stay in entities, and about 11 pages read them directly (listing/view.php's map, link and geo, VCard,
    UniversalSearch directions, search_listings, discovery, api/place, Trips, JourneyPlan, Nexus, ListingLocation). Make the walk
    run guardEntity on existing rows, not only hide them in search: backed up first (the hold row is the backup, written before the
    entity update, in one transaction), safe twice, with a data_reason (release.json) and an Undo (restore from nation_held_points).
(c) Nations::machinePoint: only a 'verified' listing counts as the owner's; 'claimed-unverified' follows the pin rule.
(d) Nations::guardEntity: REPLACE INTO must never overwrite an earlier held raw point (keep the first, or keep a history).
    The r1 test "a re-crawl's new point on the land is held in its place" asserts the old behaviour: change it.
FAQ 0500: use the Guard's words from 2699.

## How to run the tests here
MariaDB: `apt-get update && apt-get install -y mariadb-server`, `mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld`,
`mysqld_safe --user=mysql &`, then create lv_main and user tv/tv (grant all). The hook refuses running test-db-start.sh.
App dir: the mirror's sync-app (lib/ and data/, sparse) with build/app laid over. Then
`DB_HOST=127.0.0.1 DB_DATABASE=lv_main DB_USERNAME=tv DB_PASSWORD=tv php tools/identity-tests/nations-guard-489-db.php <app>`,
`python3 tools/identity-tests/nations-guard-489-paths.py handoffs/489-nations-guard/build`, and variants-db.php (6 bench-only
failures are the same on live). Rebuild the zip with `zip -X -D -r` from build/, update release.json (scope, tests, evidence,
data_reason), handoffs/489-map.json (map_check.py --mirror --zip), then `release_send.py preflight --mirror <mirror>`.

## What the system learned
- A guard on one write path isn't enough when other writers (Geocoder, Refresh) rewrite the same column: guard at the column's
  writers, or in one function they all call. Grep every `UPDATE entities SET latitude` before calling a point guarded.
- "Hidden in search" isn't "not shown": check every reader of the column (grep `latitude` in website/ and app/) before you
  choose read-side only.
