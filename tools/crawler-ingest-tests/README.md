# Crawler ingest tests

- `recrawl-point.php` (support #455, sm-recrawl-zip-overwrite): `CrawlerIngest::upsertEntity`'s update path keeps a
  listing's own point when a re-crawl brings none, lets only the find's own point replace it, never a ZIP's middle
  (`Geocoder::APPROX`), never over a person's or the Census's point; on a nation's land, or with its shapes not loaded, no
  point is kept (live's write), and the identity check still holds there. MariaDB, a fresh bench each run (`tools/release-b-tests/schema.sql`, then
  `handoffs/339-r2/bench.sql`): `php recrawl-point.php <mirror's sync-app with the release's app/ laid over>`.
