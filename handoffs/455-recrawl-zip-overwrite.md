# Hand-off: #455 sm-recrawl-zip-overwrite (support move 2385)

Session `session_01CXLi5ipKeF1k45JH4zjsqe`, 2027-01-01. Branch `claude/recrawl-zip-overwrite`. Built on mirror 3dca22e
(Sync: 2027-01-01 05:32 UTC). Zip `releases/handover/recrawl-zip-overwrite.zip`; map `handoffs/455-recrawl-zip-overwrite-map.json`.

## The fault
`CrawlerIngest::upsertEntity`'s update path (an unclaimed listing found again by its hash) wrote `$lat/$lon` every time; with
no point in the find they were `fallbackCoordinates` (the ZIP's middle), so a point of its own was overwritten, unless the
geocode source was a person or the Census. Shown on live's code: `recrawl-point.php` 12 of 16.

## The fix (CrawlerIngest only)
- `hasOwnPoint()`: the stored point is not `Geocoder::APPROX` (the one rule, as SQL). A read that fails answers true (keep).
- `isOwnPoint()`: the find's point is both halves and not within 0.0002 degrees of its ZIP's middle. A read that fails answers false.
- The update keeps latitude/longitude (leaves them out of the UPDATE) for a person's or the Census's point (as before), or for a
  point of its own when the find brings none of its own. A stored middle or none is still replaced as before.
- `offNationsLand()` (Privacy & 0066 Guard No-go, move 2596): a point is kept only when `Nations::at` says it is off every
  nation's land and `nation_shapes` has rows; on the land, not loaded, or unreadable, the write is live's (a precise point on
  the land is never held by this path). `ListingIdentity` is unchanged (variants-db 99/99).
- FAQ 2270: one added passage, with the nation's-land exception (words changed).

## Tests (a fresh DB every run)
    php tools/crawler-ingest-tests/recrawl-point.php <mirror sync-app + zip app/>   # 16 ok (12/16 on live)
    php tools/identity-tests/variants-db.php <same>   # 99 ok;  php tools/identity-tests/variants.php <same>   # 90 ok

## What the system learned
- Keeping a value is a write too: on a nation's land, keeping a precise point is what 0066 forbids, so a keep reads
  `Nations::at` with the shapes loaded (Guard move 2596), as every pin path does (`Nations::pin`).
- A write path that fills a gap (the ZIP's middle for the map) must not fill over a value that isn't a gap: every writer of
  `entities.latitude/longitude` reads `Geocoder::APPROX` before writing a weaker point.
- Open (not built): a re-crawl whose ZIP changed keeps its old point of its own; Geocoder only re-places APPROX points, so a
  moved business's stale point waits for the crawler's own point or a person. Worth a ticket if moves are seen.
