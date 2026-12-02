# getlocal-10mi: Get Local opens a chosen place within 10 mi

The UI/UX manager, 2026-12-02, on the gate 1 ticket "Get Local: a chosen town opens within any distance, not 10 mi (0053)"
(task-seed-10, item 3). `website/directory/index.php` from the live copy (Sync 2026-12-02 13:07 UTC), two lines: `:332`
starts at 10 mi, not 250, when the address names no radius; `:372` `onLocationChanged` takes the chosen place's radius
(10, set by `location-scope.js` `applyLocation`). Test: `node tools/place-tests/getlocal-10mi.cjs <build index.php>` with
`LIVE=<mirror>/sync-storage/directory/index.php`: before 2 of 8, after 8 of 8, at 390 and 1280.
