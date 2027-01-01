# Support #409 r3f: zone follow-ups after #326 r3e (session_01CXLi5mEcSWgTceNep6HNcn, start moves 1763, 1764)

Built on live mirror aacfe3a (Sync: 2027-01-01 00:02 UTC; r3e live as release #938). Handover pair `releases/handover/place-funnel-r3f.{zip,json}`:
`app/lib/ZoneSuggester.php`, `app/lib/PlaceCleanup.php`, `app/lib/PlaceResolver.php`. Claims: checkout.py, change, all three (ticket 409).

## What changed

1. **Cursors (#409, sm-zone-open-cursors, move 1666).** `ZoneSuggester::one()` / `cell()`: a row or a value, the cursor closed after the
   read; every single-row read in the class goes through them (30 sites, the chained `$pdo->query(...)` ones too). PlaceCleanup (3 sites) and
   PlaceResolver (3, one inside a loop of executes) close theirs inline. Loops read to their end and fetchAll() are unchanged.
2. **Earlier refusals kept (the CTO's 1722 advisory, move 1742).** `namesGiven()`: a task with no `<address> = <name>` line at all (prose
   only, e.g. a later Done task the pick-up adopts) no longer writes `zone_naming.refused`; Admin Zones keeps showing the earlier reasons.
   A task that brings lines still replaces them with its own.
3. **A zone in use whose address holds a nation's word (#413, sm-zone-nation-slug, move 1746).** Live read first (live-read.yml rows,
   geo_hubs, numbers only; each run's log deleted by live_read_words.py): 15 geo_hubs rows, 0 with role 'zone'. No zone is in use on live,
   so none can be caught; nothing to plan with the Guard now. A test pins the fail-closed line (address and name blanked, the nation named).
   If adopted zones ever include one, the Guard decides how it is named (e.g. a new address through the 301 forwarding), as 1746 says.

No staff-facing or visitor-facing words changed (no page file in the zip), so no renders and no FAQ entry (R16).

Tests (repo root, mirror aacfe3a full tree with the zip laid over): zone-guard 252 ok (7 new: the cursor probe and its control, the cursor
lint over the three files, two for 1722, one for 1746; 4 fail on the live copy, the 1746 pin and the probe's control pass on both),
zone-adopt 49, zone-suggester 48, place-resolver 45, zone-visible 38, 0 failed. The same under Xdebug 3.2 in its default develop mode
(zone-guard with `ZONE_GUARD_XDEBUG=on`, which skips its XDEBUG_MODE=off re-run). php -n can't run here (pdo_sqlite is a shared extension).

## What the system learned

- The data API's rows list carries only `_pk`, `_label`, `_status`, `_updated`: an `expect` pattern on another column (slug) never matches,
  so an "absent" check on it passes on nothing. Count with a column filter (`column=value`) and read `total` instead.
- `live_read_words.py` deletes the log on its first read: save its `--json` output before filtering it, or the run must be repeated.
- Xdebug 3.2 doesn't keep a caught exception's frame locals the way 3.5 did on the runner, so the r3d2b2 lock didn't reproduce here; the
  probe test reproduces it directly (a statement held mid-read locks SQLite's DROP TABLE) with or without Xdebug.
