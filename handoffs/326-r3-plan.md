# #326 place-funnel r3: plan (planning only, no build yet)

Builder session_01CXLi5imAPMMRUdmEC5BENW, 2026-12-30. Support ticket 326 (TRV-20261230-00012), start move 962.
Rulings this plan carries out (support moves): 712 (clusters uncapped), 736 (computed zones plus curated themes), 741
(Option A: keep the stored Cluster tier and its Community guides; "nearby" by drive time 15/30/60 by density), 855
(the only human decision is whether a hub has support; everything else placed by code). Follow-ups folded in: 897/902
(tests for MAX_S and a waiting merge taking no slot; a time bound on waitsOn before the first move), 944 (syncTowns once
at the end of a run). Read against live code at the mirror's `e51eebd` (Sync 2026-12-30 21:42 UTC).

## What's there (R3: cited, not reinvented)

| Piece | Where | What r3 does with it |
|---|---|---|
| Five tiers, route `/[hub]/[zone]/[town]` | 0013, 0042 | Unchanged (Option A). |
| Zone geography = regions.md's towns, by hand | `app/data/zone-towns.php` → `PlaceResolver` (r1) | Replaced as geography by the adopted computed snapshot (r3d). The file stays: it becomes the 15 themes' curated town lists. |
| The 15 zones as `geo_hubs` rows | r2c migration `2026-12-30_ancient_america_zones.sql` (14 planned + #1 Borderlands) | Kept, same ids and slugs; become themes in place (r3c). |
| Area guide per zone | `place_guides` key `geo_hub:<id>`, page `/hub/?geo=<slug>` (0131 tier 3, `Guides::place`) | Same key, same URL, now the theme's guide: nothing is re-keyed or moved. |
| Topic tree | `Topics.php` (topics, topic_places, topic_relations; 0133, 0164 R15); 0170 §2 "Topics and experiences live in a second tree" | Each theme is backed by a topic (kind `route` for a corridor, `subject` for a theme); content attaches through it. |
| Drive times | `TravelLegs.php` (0146 §7): openrouteservice free plan (OSM data), stored in `travel_legs`, never on a page view, stops at `ors_matrix_daily`, else straight line marked "about" | Reused for town-to-town "nearby". No new outside service. |
| Picks' reach | `Guides::REACH` = cluster 25 mi, town 10 mi (0131 §3 "a community's 20 minutes") | Replaced by each town's band minutes from `town_nearby`. |
| Population per ZIP | `zip_coordinates.population` (2020 Census, 0042 amendment) | Density needs land area too: one free Census file (below). |
| The cleanup | `PlaceCleanup` (r2c/r2d): ledger, backup, Undo, lock, events, 15-min backstop, `forgetPages` | Adopting a snapshot is a cleanup run (same ledger and Undo). |
| Zone suggester, adopted by the IT Manager's lane, CTO Tier 4 before live, redirects checked, names curated | 0170 §5 Amendment and the CMO's conditions (1)–(3) | Built here (r3b), within those conditions. |

## 1. How zones are computed (r3b, by code, no hand lists: R28, 0170 §5 Amendment "the suggester is code, not AI")

Inputs, all ours: the hub's towns (`micro_clusters` with their anchors, `anchors`), each ZIP's point, county and
population (`zip_coordinates`), drive minutes between anchors (`travel_legs`, §3), and tourism pull from what we hold:
landmarks and outdoor places (`Landmarks::visibleSql()`, R33), lodging/recreation listings' share, and
`place_profile`'s seasonal-homes share (0043's figures). Economy: the ACS commute/industry figures already in
`place_profile`.

`ZoneSuggester::suggest($pdo, $hubId)`, deterministic, parameters in the Thresholds register (never in code):
1. **Pull** per town = population + tourism weight (landmarks, lodging share, seasonal homes), normalised per hub.
2. **Seeds**: towns in pull order, a town becoming a seed only if no seed is within `zone_seed_min` drive minutes
   (proposed 90 rural / 45 middle / 30 dense, by the seed's density band, §3), so metros make compact zones and the
   rural plateau wide ones.
3. **Membership**: every town joins the seed with the fewest drive minutes; ties go to the seed in its county, then the
   larger pull. Counties stay whole unless their towns are farther apart than `zone_county_split` minutes (Coconino,
   Gila), as PlaceResolver already settles shared counties today.
4. **Nations' land** (0066, 0170 CMO (2)–(3)): a boundary never follows or names a nation; a zone that overlaps a
   nation's land carries that land as the nation's own named land inside it, with the Privacy & 0066 Guard's step.
5. **Name**: code proposes "<seed town> area" as a working name only; the name is curated (0170 CMO (1): never taken
   from CBSAs, tourism regions or a nation): an Editorial Director (12) + CMO (7) task on the ticket, not Jason.
6. **Slug** keyed by the seed anchor (`<town>-<st>`, e.g. `albuquerque-nm`), so a re-run keeps a zone's address while
   its seed holds; a slug that would collide with an existing geo_hubs slug (the 15) gets `-area`.

Saved as a **named, versioned snapshot** (`zone_snapshots`: hub, version, params, status suggested/adopted/undone,
reasons per zone and per town; `zone_members`: snapshot, zone key, cluster id, why). Suggested snapshots are read-only
previews; adoption is the IT Manager's lane (0170 §5 Amendment), the CTO's Tier 4 recorded before live (zones are
routes, territory 3). Filterable by zone or state on the hub page (736 (1)).

## 2. How the 15 become themes without breaking `/hub/?geo=` or their guides (r3c, then r3d)

- **In place, nothing moved:** each of the 15 `geo_hubs` rows gets `role = 'theme'` (new column, guarded with
  `information_schema`, R34) and a `topic_id` (a topic made for it, kind `subject`, or `route` for a corridor). Id, slug,
  name, description and its `place_guides` row (`geo_hub:<id>`) are unchanged, so every `/hub/?geo=<slug>` link, every
  guide, every journey or link pointing at it keeps working, and 0170's "a zone a person drew is never changed by the
  team" holds: the drawn ones are kept exactly as drawn, as themes.
- **Its towns become touch points:** `zone-towns.php`'s list for that zone seeds `theme_links` rows (target `town`), so
  the theme page lists the same towns it lists today. That list is curation of a theme, not geography (R28's "places
  come from sources" applies to geography; flagged for the ADR manager).
- **Many to many** (736 (2)): `theme_links` (theme geo_hub id, target type listing | guide | story | journey | landmark
  | link | town, target id or key, optional anchor town id, weight, source curated | engine, added_by, added_at). A
  guide, story, listing or link attaches to a theme, to a town anchor, or both; themes span zones and states.
- **Geography switches only on adoption (r3d):** until a computed snapshot is adopted the 15 stay the geography too, so
  no town is ever without a zone. On adoption, one PlaceCleanup run moves each `micro_clusters.geo_hub_id` to its
  computed zone (ledger, backup, Undo per run), `PlaceResolver` reads the adopted snapshot instead of `zone-towns.php`,
  the `/[hub]/[zone]/[town]` nested route's old zone segment 301s to the town's new zone (`geo_redirects`: old path,
  new path, snapshot), and the redirects are checked before live (0170 §5 Amendment).
- **Support** (855): a zone has no support step of its own; it shows the hub's. Ancient America has support, so every
  computed zone under it does. The 15's "Coming soon" goes with them becoming themes (0170 §2: open or planned is
  support, never what's shown).

## 3. Drive-time "nearby" (r3a; 741, with its two open items proposed for the CTO)

- **(a) Density bands:** people per square mile per town = sum of its ZIPs' `population` / sum of their land area.
  Land area comes from the Census 2020 ZCTA Gazetteer (`ALAND_SQMI`; public domain, one free download, loaded like the
  2020 population was) into `zip_coordinates.land_sqmi`. Bands, proposed by code and adopted by the CTO: **dense ≥ 1,000
  /sq mi → 15 min; middle 100–999 → 30 min; rural < 100 → 60 min** (`nearby_band_dense`, `nearby_band_rural` in the
  Thresholds register). Code prints the hub's distribution at those cuts so the CTO adopts or moves them.
- **(b) Drive time without a paid API (R36):** `TravelLegs` (openrouteservice free plan, already registered, stops at
  its limit and never bills) for anchor-to-anchor drive matrices, one town at a time, only for anchors within a
  straight-line prefilter (band minutes × 1 mile); without it, `minutes = straight miles × 1.3 road factor ÷ band speed`
  (dense 25 mph, middle 40, rural 55), marked "about". Building routing on our OSM copy was weighed and rejected: our
  copy holds places, not a road graph, and routing on Bluehost isn't possible.
- **Cached, event-driven (R38):** `town_nearby` (town, near town, minutes, source ors | est, computed_at), filled by a
  `Scheduler::JOBS` job woken by events (a town created, merged or moved; the end of a PlaceCleanup run), a little at a
  time under the matrix budget; never on a page view. A town with no row yet uses the estimate until filled.
- **Used by:** the Community guide's and City guide's picks (`Guides::REACH` 25/10 mi → the town's band minutes), the
  town page's "Nearby" line, and the Concentric Taxonomy Fallback's "adjacent cluster" step. Care keeps "the nearest,
  however far" (`CARE_REACH`).
- **Cost:** $0 (free plan; within `ors_matrix_daily`). No paid call, so no CFO gate unless that changes.

## 4. What a visitor sees (R17, R18; mockups at 1280 and 390 go to the design gate per release)

- **Town (City/Community guide), r3a:** under Getting there, a line "Nearby, within a 30-minute drive" (the band's
  minutes, "about" when estimated, "© OpenStreetMap contributors" where ORS times show), then the near towns as cards
  with their minutes, nearest first. At 390 the cards run edge to edge (`tv-bleed`), one column, no sideways scroll.
- **Hub page, r3c:** two ways in, "By place" (computed zones; one filter dropdown: zone or state) and "By theme" (the
  15 and later themes, as cards with kind "Theme" or "Corridor" and how many towns and states they touch). At 390 the
  two are a two-option switch above one list.
- **Theme page (same `/hub/?geo=<slug>`), r3c:** the header (kind Theme/Corridor, title, the states it spans, Link), the
  existing Area guide's story, "Towns on this theme" (touch points, each to its town), and what's attached; no listing
  pool of its own beyond its towns'. Nations' land shown as the nation's own named land (0066, 0058 §26).
- **Zone page (computed), r3d:** the Area guide header, its towns with counts, "Themes here" chips; filterable by state.
- **Admin, r3b:** Taxonomy & clusters gains "Zones (suggested)": the snapshot's zones, their towns, reasons and the diff
  against today's geography, read-only, with Adopt for the IT Manager's lane (greyed with the reason for others, R14).

## 5. Releases (each a go/no-go; each one session under 200k)

| Release | Scope | Visible? | Gates |
|---|---|---|---|
| **r3a** | Drive-time nearby (§3): `zip_coordinates.land_sqmi` + Gazetteer load (migration, safe twice); `TownNearby` (bands, ORS/estimate, `town_nearby`, event job); `Guides::REACH` → band minutes; the town page's Nearby line; FAQ entry (R16). Follow-ups: tests for MAX_S and a waiting merge taking no slot (902); waitsOn time-bounded before the first move (if MAX_S passes with nothing done, the run stops with `more = 0` and the waits stay for the event or the backstop, so no wake without progress); `Guides::syncTowns($pdo, true)` once at the end of a run that changed something, `guides:towns-synced` no longer forgotten (944). | Town page line | planning, design (390 + 1280), build (Release & QA), tier4 (CTO: bands and estimate, 741 (a)(b)) |
| **r3b** | `ZoneSuggester` + `zone_snapshots`/`zone_members`, admin preview (read-only), first suggestion for Ancient America; no move. | Admin only | planning, design, build, tier4 |
| **r3c** | Themes in place: `geo_hubs.role`, `topic_id`, `theme_links` seeded from zone-towns.php; theme page at the same URL; hub page "By place / By theme". Geography unchanged. | Hub and theme pages | planning, design, build, tier4, Privacy & 0066 Guard step |
| **r3d** | Adoption: one PlaceCleanup run to the adopted snapshot (ledger, Undo), PlaceResolver on the snapshot, `geo_redirects` 301s checked before live, zone page, state/zone filter; zone names' Editorial + CMO task. | Zone pages | planning, design, build, tier4 (territories 2 and 3), redirects check |
| **r3e** | Attaching content to a theme and/or a town anchor (editor drawer, R14) and the engine's suggested links; zone suggestions for the other hubs (0170 §5 Amendment). | Editor drawer | planning, design, build, tier4 |

## 6. Dated notes to add (in r3a's docs PR, each citing ticket 326 and its move)

- **0042, note (2026-12-30, #326 moves 712 and 741):** "Clusters are uncapped (Jason, move 712): the 50,000 ceiling, the
  5-town cap and the platform spec §2's '3–5 towns' are replaced. A town joins the cluster whose anchor (its largest
  town) is within 20 miles, measured from the anchor; within 20 miles of two anchors, the nearer; one town, one cluster.
  'Nearby' is no longer a distance: it's computed at view time by drive time, 15, 30 or 60 minutes by population density
  (Jason, move 741, Option A; the stored Cluster tier and its Community guides are kept). The 20 miles is only the join
  radius. The Concentric Fallback's adjacent cluster is a town within its band's minutes." (712's note on 0042 was owed
  to r2's docs PR and isn't in 0042 yet; this carries it.)
- **0131 §3, Suggest a change to 0131 (carrying out Jason's move 741):** "Picks' proximity: 'a community's 20 minutes'
  becomes each town's band (15, 30 or 60 minutes' drive by density, `town_nearby`); a city's own town and a region's
  whole zone unchanged; Care stays the nearest, however far."
- **0043, note:** "Ancient America's 15 drawn zones are themes (Jason, move 736): each keeps its Area guide at the same
  address as the theme's guide (story, towns it touches, what's attached; no listing pool of its own). Computed zones get
  Area guides by this ADR's Geo-Hub row. A Theme/Corridor row is added to the level table."
- **0170, note (2026-12-30, #326 moves 736, 741, 855):** "§2's 'each zone the ZIPs of its towns (regions.md)' and the
  §5 Amendment's 'a zone a person drew (Ancient America's 15…) is never changed by the team' are carried out this way, on
  Jason's ruling: the 15 become curated themes and corridors, kept exactly as drawn (names, stories, town lists; a change
  to one still goes to him); the geography of every hub, Ancient America included, comes from the zone suggester's
  adopted snapshot, versioned, with redirects and Undo. A hub's support is the only human decision (move 855): a zone has
  no opening step of its own. The topic tree (§2) holds the themes; content attaches to a theme and/or a town anchor."
- **regions.md, note:** the 15 zones' table is the themes' curated record from r3c; geography from the adopted snapshot.
- **0048:** none expected (its review order, hub then zones then towns, applies to computed zones unchanged); pending
  the ADR manager's answer.

## ADR manager's check (session_01CXLi5hGiKqAZHjw8avKjVP, 2026-12-30 21:53 UTC): Go, recorded on #326

Set: computed zones (736, 0170's Amendment, R28); themes (736, 0170's topic tree, regions.md's Thematic Messaging
Overlay 2026-09-24); 741 and 712; R36, R28, R38; 855. Conflicts needing dated notes: 0170 ("never changed by the team"),
0043's Geo-Hub "narrative corridor" row, 0042 (50k, 5 towns, 20 mi), 0131 (20 min): all in §6. **Must keep:** zone 8's
name "Gila Country & Copper Corridor", never "Apache Stronghold"; 0131's `/hub/?geo=<slug>` with every old slug
resolving (§2: kept in place, they land on the theme, as the ADR manager suggests); regions.md's `hub_aa:` namespace
(internal keys of computed zones use it: `hub_aa:geo_<seed>`). 712's 20-mile grouping stays apart from 741's drive-time
"nearby" (§6's 0042 note). 0048 sets no names, slugs or URLs. Open for the CTO: the snapshot design and zone/state
filter, where an old geo= lands, the density thresholds, the drive-time method (741 (b)).

## 7. Open for the ADR manager / CTO (not decided here)

1. Themes as topics (`Topics`, kind subject/route) rather than a third tree: proposed, to keep 0170's "two trees".
2. The 15's town lists as theme curation, not geography (R28): proposed.
3. Band cuts (1,000 / 100 per sq mi) and band speeds/road factor: proposed by code, adopted at r3a's Tier 4 (741 (a)(b)).
4. The ZCTA Gazetteer as a new data source (public domain, free): a line in the source register / OutsideServices.

What the system learned (planning): the 712 note on 0042 was never written (r2's docs PR didn't carry it); r3a's docs
PR carries it. `Guides::REACH` is in miles while 0131 says minutes: the drive-time band closes that mismatch.
