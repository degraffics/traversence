# Hand-off: #393 sm-zip-centre-point (support move 1303)

Session `session_01CXLi5gv5bmxqRcsPX2tdmS`, 2027-01-01. Branch `claude/zip-centre-point`. Built on mirror 9fdb91c
(Sync: 2027-01-01 04:27 UTC). Zip `releases/handover/zip-centre-point.zip`; map `handoffs/393-zip-centre-point-map.json`.

## The fault
`CrawlerIngest::upsertEntity` stores `fallbackCoordinates` (the ZIP's middle) as a new listing's point when a find has none.
`ListingIdentity` read stored points as the listing's own, so a ZIP centre off every nation's land cleared containment
(`publicPlace`), and two listings at one ZIP's middle were "near" (`relate`, within `branch_m`), which made a squashed name at
one phone same and exact. Shown on the mirror alone: `variants-db.php zipcentre` 2 of 8, `nozip` 0 of 1.

## The fix (ListingIdentity only; the ticket's "mark fallback points as approximate")
- `zipCentre()`: `Geocoder::APPROX`'s rule in PHP (within 0.0002 degrees of any zip_coordinates row for the ZIP).
- `load()`: such a point reads as none (`lat`/`lng` null, `approx` true); a read that fails keeps the points, one ticket
  `identity-zip-centre`.
- `publicPlace()`: every point goes to `Nations::at` first, a ZIP's middle included (one on a nation's land holds: Guard
  No-go move 2390, fixed in the second build); then ZIP-centre points are set aside, and with no point of its own left the pair
  holds (Guard 1278); a read that fails holds with `identity-public-place`.
- CrawlerIngest still stores the middle (map, Geocoder's work list): not storing it would take listings off the map.

## Tests (a fresh DB every run)
    mariadb < tools/release-b-tests/schema.sql && mariadb < handoffs/339-r2/bench.sql && php tools/identity-tests/variants-db.php <mirror sync-app + zip app/>   # 99 ok (zipcentre 12/12)
    php tools/identity-tests/variants.php <same>   # 90 ok

## What the system learned
- Setting a weak point aside is for clearing only: it must still be read where it can hold (Guard move 2390).
- A stored point isn't always a listing's own: the site already names the ZIP's middle "no point of its own"
  (`Geocoder::APPROX`), and every check that clears something on a point has to read that rule too.
- Follow-up (not built, to ticket): `upsertEntity`'s update path writes the ZIP's middle over a stored point when a re-crawl
  carries none, unless geocode's source is a person or the Census (`Geocoder`'s header says a point the crawler read from the
  site is never changed).
