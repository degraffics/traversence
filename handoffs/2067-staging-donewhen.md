# #2067 r2f: the staging Done-when gate (hand-off, 2026-12-17)

Ticket #2067 (Builder). Release zip `releases/inbox/done-when-gate-2067.zip`, PR #2469 merged into `main` (b664bac).

## What changed
- **Site** (the zip): `BeforeAfter::ask` sends the release's ticket's Done when in the dispatch payload (`done_when`,
  `BeforeAfter::doneWhen` via `wqticket:<id>`); `BeforeAfter::verdict` reads `done_misses`; `Releases::checkedByAdvocates`
  sends a block with Done-when misses back through `agentBack` (withdrawn, "Release #N withdrawn: its Done when isn't met on
  staging: … Back to the agent", the rework call's brief) instead of an Audit ticket; `GaugeTasks::report` carries
  `done_when` into `build-requests.json`. FAQ 3010 (team).
- **Tools** (this repo): `tools/page-audit/donewhen.py` (the Done when read into checks: a clause naming a page, by path or an
  admin label from `manifests.php`, and quoted words it shows, placeholders cut at `<`; a named test under `tools/*-tests/`,
  run `php <test> <root>/app` on the mirror with the zip laid over it; everything else stays for the verify on live);
  `reach.py` merges them into `ba-expected.json` (`done_when`, `done_tests`, `done_live`); `beforeafter.yml` passes
  `DONE_WHEN` and runs the tests; `beforeafter.mjs compare --tests` blocks on a failed one, lists every item in the verdict's
  `done_when` (`where: staging|live`, `ok`) and the misses in `done_misses`; `send.py` refuses a page release whose ticket's
  Done when has nothing checkable on staging unless release.json names `done_when` checks or `done_when_live`.
- Tests: `tools/piece3-tests/donewhen-2067.test.mjs` (21) and `donewhen-2067.php` (10, MariaDB) reproduce #6/#665,
  #14/#666, #3/#667, #43/#668.

## What the system learned
- A gate that reads only what the builder chooses to write is no gate: `done_when` was optional in release.json, so four
  releases in a row reached live with nothing of their ticket checked. The source of truth (the ticket) now travels with
  the check itself, from the site, not from the session.
- Done-when words are written for people; the parse takes only what is unambiguous (a page plus quoted words, or a test name)
  and leaves the rest for live, so it never blocks on prose. Words in brackets and "no 'x'" make no check.
- A Done when that names nothing checkable ("Order #12 reads right") is caught at send, where the builder knows which page
  and words prove it.

## Confirmed
- Release #672 Live, byte-checked (2026-12-17, "Delivery done-when-gate-2067: live (release #672, byte-checked)").
- The next release, #673, ran its after look with its ticket's Done when: `site-audit/results/beforeafter/673.json` lists 6
  `done_when` items with their results (all `where: live`, since none named a page path with quoted words or a test, so
  all stay for the verify). `build-requests.json` now carries `done_when` on all 337 open tickets.
- `pipeline.php`'s 2 failures (the two-hour late ticket) predate this change (same on the unchanged mirror).

## Next (Suggest a change to the Planning gate's Done when, for the Project Manager)
- #673's Done when named its page as "promotions.php" and its words without quotes, so nothing was checked on staging. A
  Done when written as "/admin/<module>/<section> shows '<words>'" or "<name>-test passes" is checked before publish.
