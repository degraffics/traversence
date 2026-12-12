# tools/staging-tests/

The index of this folder, moved here from the root README to keep it a short map (CLAUDE.md "Keep this file lean"). Keep it current when files are added, moved or removed.

## Index (moved from the root README, 2026-11-28)

decisions/0165's tests: `unit.php` (the merge rules, the register of record numbers, the table classes, the gate's scan) and `db.php` (catch-up, renumbering, preview, publish, backward undo and roll back on a real MySQL or MariaDB); `conn-gone.php` (a kept connection the server closed is made again; the stopped copy of 2026-11-26), `mirror-on.php` and `mirror-words.cjs` with `page-router.php` and `mirror-seed.php` (Keep staging caught up says off, turning on, on or didn't turn on; it switches on at the copy's last step; nothing previewed or published from half a copy; at 1280 and 390), `redraw.cjs` (the Staging page's status lines keep their boxes after a press and its redraw; 6 checks at 1280 and 390); `csp-gate.php` (#237: `/api/stg-csp.php` writes the held ledger only for a request that passed the viewing password, `Staging::viewing()`; 9 checks); `scoped-pass.php` (#372 on #1126: the nightly pass's scoped stand-in `staging_scope_tick` and the verify wait that runs it at once; 29 checks on MariaDB)
