# tools/place-tests/

The index of this folder, moved here from the root README to keep it a short map (CLAUDE.md "Keep this file lean"). Keep it current when files are added, moved or removed.

## Index (moved from the root README, 2026-11-28)

Places' tests: `wdqs.php` (Wikidata within its limits: one query at a time, its Retry-After honoured by every caller, answers kept 7 days; 15 checks on a real MySQL or MariaDB; `census-backup.php` (decisions/0175's note: the Census geocoder's backup: a connection failure hands the batch to the worker, its answers placed by the same rules, any other hold waits; 15 checks))

`place-cleanup-pages.php` (#326 r2d: a place cleanup run and its Undo forget every page cache of places (`guides:kids2:`, picks, essentials, journeys, guide paths, the towns' sync, with `hub:` and `guides:count2:`) and nothing else, and every PageCache key in the tree is classed; 9 checks, SQLite).
