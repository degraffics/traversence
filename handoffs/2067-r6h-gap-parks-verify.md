# #2067 r6h: a gate skip is parked; a live-read gap parks the verify (hand-off, 2026-12-17)

Release #739, Live and byte-checked (sync f44c560): `wq2067-r6h.zip` (built on Sync 2026-12-17 23:29 UTC, 38ea6f7): `app/lib/TaskCall.php`, FAQ 0196. Test `tools/deciding-pm-tests/r6h_2067_db.php` 13/13
on the build; it fails on live (`TaskCall::GAP` undefined). r6d, r6c, r6b, r6 pass unchanged; pm-run 106/106.

- Live counted every call pm-task.yml's gate skipped (#2067 r6g) as a failed call: `outcome` read "asked" only for scope/collect/mockup calls that recorded a question.
  `skippedByGate` now parks it (a decision record, no failure, incident or help request).
- `liveGap`/`gapIn`: the open "Live-read gap (#2067 r6g): <page>…" until a record starting "Live-read gap closed (#2067 r6g)". `start()` refuses a verify while it is open, so
  `Corrections::reverify`, `resume` and every other start are capped. `onVerifyUnread` opens it on the 2nd unread of the same page (pages named in its decision record).
- (3) the verify's judging step on the Batch lane is r6i. Gate.py's page regex now drops trailing punctuation as the site's does.

## What the system learned
- A new outcome word is a promise to every reader of outcomes: r6g's "asked" on a verify was read as a failure by the one reader that mattered, and no test crossed the two sides.
- A cap belongs where every start passes (`start()`), not at one caller; reverify needed no change of its own.
