# Support #326 r3b: brief for the next builder (from session_01CXLi5imAPMMRUdmEC5BENW, the r3a builder)

The r3a builder's context passed the 200k hand-off point, so r3b starts in a fresh session (R6). r3a is in main (PR #3064, Release
place-funnel-r3a; hand-off `handoffs/326-r3a.md`). Docs PR #3063 (the 0042 and 0131 notes) waits for Jason: decisions/ is person-only, so
don't try any other way to merge it.

## The ask (planning Go, move 988)

Build r3b of `handoffs/326-r3-plan.md` (§1 and §5):
- `ZoneSuggester`, code and not AI (0170 §5 Amendment);
- `zone_snapshots` and `zone_members`, created in code live keeps (map_check refuses a table created only by a migration);
- a read-only preview on Taxonomy & clusters, "Zones (suggested)", with the diff against today's geography;
- a first suggestion for Ancient America.

Nothing moves: adoption is r3d. Parameters are constants until PR #3065 (rules-no-dialogs-prose) is in, then the Thresholds register. Nations'
land follows 0066 and 0170's CMO conditions (2)–(3). Names are working names only ("<seed town> area"); the curated name is an Editorial
Director + CMO step (0170 CMO (1)).

Gates:
1. Send the PM (session_01CXLi5i9BvotZMgLbweXvpN) renders of the preview at 390 and 1280 before handover.
2. Release & QA.
3. A fresh CTO.

Record `start` on support ticket 326 first (`support_move.py record --ticket 326 start …`).

## What the r3a builder learned (saves a session)

- **Mirror:** `degraffics/traverse-3way-sync`, sparse (`sync-app/`, `sync-storage/hub|admin|api|js|css|directory/`). Build from a copy: zipcheck
  compares the zip against the mirror's working tree, so editing the mirror in place makes it say "unchanged".
- **Live code to build on:**
  - `PlaceResolver` reads the zones from `app/data/zone-towns.php` (regions.md's towns), with counties from `zip_coordinates`.
  - `TravelLegs` holds drive legs (openrouteservice free plan, `travel_legs`), and `TownNearby` (r3a) has the density per town and
    `reachMiles`. The suggester's drive minutes come from these.
  - `Guides::place` and `PlaceScope` give towns and clusters their points.
  - `Landmarks::visibleSql()` is the landmarks pull (R33).
  - `place_profile` holds the ACS figures (seasonal homes, commute).
- **The admin page:** `website/admin/cluster-tools.php`, which is where Taxonomy & clusters renders today (`PlaceCleanup::look`, the ledger).
  Check `app/admin/manifests.php` for its section key (`local/taxonomy`).
- **Release checks that refused r3a, and how they were fixed:**
  - R24: any file in the zip whose text contains `confirm(` is flagged. `Thresholds.php` lines 130–140 do, so r3a kept it out (PR #3065 is
    the fix).
  - FAILURE-IS-A-TICKET: every `error_log` in a catch needs a ticket event beside it (`SupportIntake::receive('system', …)`, or
    `PlaceCleanup::ticketEvent`). A silent `catch (Throwable) {}` passes.
  - The map's `public_page.quote` must come from decisions/0114. r1–r3a used "Pages outside a section** (FAQ, Privacy, Terms, the 404, our
    own pages)".
  - `new[]` items: `search.over` must be `["decisions/","tools/",".github/","live mirror"]`, and `search.found` holds plain `path[:line]`
    entries.
  - The `anchors` table: `"where": "migration", "migration": "app/migrations/2027-02-13_anchors_outside.sql"`. `micro_clusters` is
    `live-db`.
  - A handover PR carries only its pair, handoffs/ and tools/<area>-tests/. Decision notes go in a separate PR, which a person merges.
- **Don't add a job to `Scheduler::OUTSIDE`** unless the whole job is an outside call: Dispatcher backs an outside job off after two failures.
- **Test harness:** SQLite stand-ins, as in `tools/place-tests/town-nearby.php` and `place-cleanup-auto.php`. Use the real `Database` class
  (`TravelLegs` requires it). Run tests through `donewhen.py tests --zip … --mirror … --test …`, then `release_send.py preflight`, then
  `zipcheck.py … --session <you>`.
- **Renders:** a PHP harness with `tv_theme_tokens()` and the page's own `<style>`, screenshotted with Playwright at 390 and 1280
  (deviceScaleFactor 2). Check scrollWidth = 390 and 3px edges. r3a's are in `handoffs/326-r3a/`.
