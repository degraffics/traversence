# tools/place-tests/

The index of this folder, moved here from the root README to keep it a short map (CLAUDE.md "Keep this file lean"). Keep it current when files are added, moved or removed.

## Index (moved from the root README, 2026-11-28)

Places' tests: `wdqs.php` (Wikidata within its limits: one query at a time, its Retry-After honoured by every caller, answers kept 7 days; 15 checks on a real MySQL or MariaDB; `census-backup.php` (decisions/0175's note: the Census geocoder's backup: a connection failure hands the batch to the worker, its answers placed by the same rules, any other hold waits; 15 checks))

`place-cleanup-pages.php` (#326 r2d: a place cleanup run and its Undo forget every page cache of places (`guides:kids2:`, picks, essentials, journeys, guide paths, the towns' sync, with `hub:` and `guides:count2:`) and nothing else, and every PageCache key in the tree is classed; 9 checks, SQLite).

`town-nearby.php` (#326 r3a: Nearby by drive time, 15, 30 or 60 minutes by density within 10 miles; held openrouteservice legs over the straight-line estimate, "about"; exclusions; the hour's cache; fill's pacing (3 a run, under half the day's asks, a place once a month); the picks' reach; the page's wiring; the picks widening when too few are within the band; the cursor (batches, the stop place, one write a run); 51 checks, SQLite). `place-cleanup-limits.php` (#326 r3a, moves 902: a merge that waits takes no slot, MAX_S between moves, the waits time-bounded before the first move; 9 checks, SQLite).

`zone-suggester.php` (#326 r3b: ZoneSuggester, code not AI (0170 §5 Amendment): pull (people, landmarks people can see, lodging, seasonal homes), seeds spaced 30/45/90 drive minutes by density band, every town to its nearest seed, counties whole unless far apart or holding two seeds, held openrouteservice legs over the estimate, nations' land inside a zone as the nation's own and the Guard's step on a name (0066), working names, slugs and `hub_aa:` keys, versioned snapshots only when zones differ, the diff against today's zones, a failure as a ticket, nothing moved, the page's wiring; 40 checks, SQLite).
