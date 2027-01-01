# ba-screen-fold (support #390, move 1260)

**Ticket:** the release card's and the ticket's before-and-after fold drew nothing once screens stayed only in the run's sealed
artifact (PR #3093, sm-beforeafter-screens).

**Release:** `releases/handover/ba-screen-fold.zip` on `claude/ba-screen-fold`, built on Sync: 2027-01-01 04:27 UTC (mirror 9fdb91c).

- `app/lib/BeforeAfter.php`: `verdict()` reads `screens_sealed`; `advance()` keeps the after look's result in counts
  (`keepFold`, `fold`, `foldOf`: verdict, problems, views, sealed, run; never a page's words) beside the screens list;
  `screenHeld()` says whether the site already has a screen's bytes.
- `app/admin/ba-screens.php`: `tv_ba_screens($id, $screens, $fold)` draws a screen only when held; otherwise one line with
  the result in counts and "N screens at 1280 and 390 are in the run's sealed record, for signed-in staff (open the run)".
  Never an empty box, never a broken image, no request to GitHub for a screen main no longer has.
- `app/admin/sections.php`: the card passes the fold. `control-console.php`'s ticket fold goes through `tv_ba_screens_for_zip`.
- FAQ 0880 (before-and-after check): where the screens are.
- A look that couldn't be judged says why where the run knows it (the test accounts that couldn't sign in, by key only)
  and links the run (design review, ticket 390).
- Test: `tools/design-gate-tests/screens.php` (26/26; now also runs with one argument, as a named test runs).

## What the system learned
- A reader of committed artifacts must be changed in the same release that stops committing them, or its fold goes blank:
  PR #3093 named this reader and left it for a ticket. The new test fails if the fold draws nothing from a sealed verdict.
- Releases checked between PR #3093's merge (2026-12-31 18:24 UTC) and this release's Live have no kept fold file, so
  their card shows only the release check line in Checks (as before); releases checked after it show the counts line.
- `tools/design-gate-tests/screens.php` took two arguments, so it couldn't be a release's named test (donewhen.run_tests
  passes one); it now takes either.
