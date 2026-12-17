# Piece 3's tests (decisions/0179 rule 2; handoffs/piece3-check.md)

- `beforeafter.test.mjs` with `fixture-router.php`: `beforeafter.mjs` against a small site. It takes two before looks of
  the plain site, then one variant per case. A page made worse in each way must block with its rule: a member opens an
  admin page; a member's own page sends it to sign in; another account's email; a held name (0066); sideways scroll;
  overlap; the main action gone; the navigation gone; a control greyed; fewer cards; an unnamed page changed. A change
  the release names, and a counter that moves on its own, must pass. 19 checks.
  Run: `node tools/piece3-tests/beforeafter.test.mjs`. It needs `php` and Playwright's Chromium. If Node's ES-module
  loader can't find Playwright, link it into a `node_modules` above the repo.
- `fold-real.test.mjs`: the More fold drawn by the live `js/tv-ask.js` (`TV_ASK_JS`, else the mirror beside the repo) at
  1280 and 390: folded tabs read as the same controls, a tab really gone or hidden inside the fold still differs (the
  CTO's Tier 4 on #322's look, 2026-11-27; 7 checks). Run: `node tools/piece3-tests/fold-real.test.mjs`.
- `before-timeout.test.mjs`: `compare()` on its own for a before look that timed out (#323's look): the second before look
  used when it opened; else, on a page the release doesn't reach, drift and layout left out while access, 0066, canaries
  and errors are read; a 500 or a network error as before; the 3rd release in a row a ticket for the IT Manager's lane
  (`priorSkips`). The CTO's Tier 4, 2026-11-27; 12 checks. Run: `node tools/piece3-tests/before-timeout.test.mjs`.
- `reach_test.py`: `reach.py` on a mirror it makes. A class reached through a UI part; a link isn't a load; a comment
  isn't a use; endpoints aren't pages; a page's own helpers; a script by its tag; a release's pages and expected list.
  9 checks. Run: `python3 tools/piece3-tests/reach_test.py`
- `pipeline.php`: P3-2, the site's side, on MariaDB, with GitHub stubbed (`BeforeAfter::$askFn`, `$readFn`). 22 checks:
  - The switch off leaves everything as today.
  - A release waits for its before look, asked with its release, zip and blob.
  - GitHub not reached is asked again. Late is asked again once, then a Work queue ticket, never twice.
  - before-done goes on staging. On staging with its checks passed, the after look is asked.
  - A block withdraws the release and opens its Audit ticket.
  - A held pass, an incomplete look and a spent budget each wait for review. Minutes are counted once.
  - A withdrawn release's wait is dropped. Nothing happens on staging.
  Run: `php tools/piece3-tests/pipeline.php <root>/app`. It resets lv_main.


## Index (moved from the root README, 2026-11-28)

Piece 3's tests (decisions/0179 rule 2; `handoffs/piece3-check.md`; its README): `beforeafter.test.mjs` with `fixture-router.php` (the before-and-after check's four rules on a fixture site, 19 checks), `reach_test.py` (the pages a file reaches, 9 checks), `pipeline.php` (P3-2: the site's side on MariaDB, 22 checks), `held.php` (P3-5: the held names' locked read, 14 checks), `fence_test.py` (P3-6: reach.py's fence and send.py's refusal, 17 checks), `onstates.php` (the check on in every switch state but off, killed off; 7 checks), `closed.php` (a release never asks for its before look of a closed staging: it waits, says so, asks once staging opens; 10 checks) and `compare-closed.test.mjs` (a before look from a closed staging is incomplete, never a block; the four rules unchanged; 10 checks), `plan-sample.test.mjs` (a look's views: the extra member advocates sample, every page under every rule, the busiest release inside 20 minutes a phase; 14 checks), `tickwait.php` (the 10-minute job leaves a release waiting for its before look off staging; no wrong note when its look comes in; 6 checks) and `signin.test.mjs` (an account that alone checks a kind of page failing to sign in makes the look incomplete; 9 checks), `fold-real.test.mjs` (tabs folded under More by the live `js/tv-ask.js` read as the same controls; 7 checks), `before-timeout.test.mjs` (a before look that timed out: the second one used, else drift and layout left out on a page not reached while access is read, the 3rd in a row a ticket; 12 checks); `beforeafter.test.mjs`'s alarm cases (the system's state lines, an alarm's thread, the dashboard's status rows, status lines and notices, are drift only for a release that touches what draws them, 2026-11-26) and its record cases (a list's, table's or card's values are data, never drift; a column or control added still is, 2026-11-26)
- `layout-flip.test.mjs`: a page whose width at 390 comes and goes with its records (#325's block on /admin/crawler-review.php). A miss after is a note, and one ticket per page for the IT lane, never a block, when the second before look (usable) already missed it, or when an earlier verdict noted the page's records widen it (`priorMissed`, page and size, the last 10). This applies only on a page reached through a shared file alone, never one the release draws, never with a stylesheet or the shell. Anything else still blocks. 17 checks.
- `compare-fewer.test.mjs` (move 185; the CEO's Tier 3 review, 2026-12-03): a release names an intended drop in rows, cards or pins on its own page with `also_changes` `{page, why, fewer, at_least}`; above the floor a note in the verdict's `named`, below it, at 0, with no floor or reason, and everything not named still block; the page matched however it's written (full addresses on our sites, a trailing slash, `/index.php`, a `?query` view, an anchor; another site's, or `//host`, never). 33 checks: `node tools/piece3-tests/compare-fewer.test.mjs`.
- `compare-drift-58.test.mjs` (#58, 2026-12-17; release #721, run 50149016455): fewer rows, cards or pins after is looked at on live too (the witness, `dropsOf`), and `liveDrift` reads it table by table (`ba.tables`): live holding fewer than staging did, and staging after at least what live holds, is live's records moving (a note); a release that loses records, a missing or failed witness, or a table live draws differently still blocks. 20 checks (one in Chromium); #721's case fails on the old code.
- **The narrowed check (Jason, 2026-11-28; 0179's note):** `reach_test.py` adds 5 checks (a change inside one function of a shared functions file reaches only its callers' pages; its top-level code, as before). `before-timeout.test.mjs` and `compare-closed.test.mjs` now expect layout, data and drift on a page the release doesn't reach in the verdict's `audit` (for `site-audit/results/beforeafter/audit.json`), never a block; access, canaries and 0066 still block everywhere.
- `ruling1.php` (Jason's ruling 1, 2026-11-28: releases wait for the Founder only when they must): an incomplete after look is asked
  again, 3 looks in all, then the release stays on staging with a ticket for the IT Manager and reaches the Founder as "couldn't be judged"; only a migration
  that changes or removes rows holds as data; the review email says "its checks passed" only when the check passed; the day's minutes spent: no look, no email, it waits until they reset; 42 checks:
  `php ruling1.php <root>/app`.
- `parallel.php`: releases in parallel (Jason, 2026-12-02; 0179's note, order 1), on MariaDB and a live root of its own
  (its own database, `lv_parallel`). 20 checks: one alone as before; one built on another (`built_on`) waits, then
  publishes right after it, rebased, its rollback copy the earlier release's file; a person's Publish then the
  10-minute job; a move on live it isn't built on is refused with its record and one ticket for the IT Manager;
  another file moved some other way; built on a withdrawn release; a name the site never took.
  Run: `php tools/piece3-tests/parallel.php <a copy of app/ in a folder of its own>`.
- **Design before build (queue move 25, 2026-12-03):** `design-rules.test.mjs` (the design rules as code, `design-rules.mjs`, on a page served here at 1280 and 390: emoji, contrast, type size, an off-palette colour and dense words each block when a release adds them and never when they were there before; a long section that doesn't fold at 390; an admin page's own table; compare's rule "design", the audit for a page not reached; 33 checks), `done-when.test.mjs` (release.json's `"done_when"` checks read on the look's own page loads: each must hold, one not read is incomplete, one failing blocks even on a page reach didn't name; reach.py's refusals; 10 checks), `ba-screens.test.mjs` (the before-and-after screens: which pages, 1280 and 390, before and after, small JPEGs, the newest 40 releases kept; 6 checks). Run each with `node tools/piece3-tests/<name>.test.mjs`.
- **#284 (2026-12-10): a sign-in that can't reach staging.** `signin-reach.test.mjs` (25 checks, no browser): a dropped or
  refused connection, a page that navigated while read, a timeout or the host's bot check is staging's network
  (`check-kit.mjs` `transient()`), tried again by `reaching()` (Thresholds `ba_signin_tries`, `ba_signin_wait_s`); still
  unreachable, compare says it couldn't judge that account (incomplete when it alone checks a kind of page the change
  names), never "could sign in before and can't after"; a site that answers and refuses still blocks; the second before
  look stands in for the first (#469). `signin.test.mjs` now 11 checks. `before-retake.php` (11 checks, on MariaDB like
  `ruling1.php`): a before look missing a sign-in in both passes is asked again as a before look, off staging,
  `ba_before_looks` in all, each known by its run; the dispatch carries the sign-in tries and wait.
  Run: `node tools/piece3-tests/signin-reach.test.mjs`; `php tools/piece3-tests/before-retake.php <root>/app`.
- `cause.test.mjs` (ticket #1123; Jason, 2026-11-28 and 2026-12-11): cause, not page, and the resend fast path, `compare()`
  on its own. #528's case (a colour an earlier release introduced, drawn for the first time) goes to the audit with its
  cause and never blocks; the same colour in a line the release adds blocks; access and 0066 block whatever the cause;
  `fastPath()` on the withdrawn release's before looks: resolved passes, still there blocks, not looked at again is
  incomplete. 18 checks. Run: `node tools/piece3-tests/cause.test.mjs`.
- `resend-fast.php` (#1123, the site's side, on MariaDB like `ruling1.php`): the resend fast path asks for no before look
  and sends `reuse` with its after look; a resend that changes another file, a resend of a fast resend, a release withdrawn
  for something else and one that replaces nothing get the full check; a finding the release didn't cause opens one ticket
  in its owner's lane, once; the check is recorded as "Release check (before and after)". 17 checks.
  Run: `php tools/piece3-tests/resend-fast.php <root>/app` (it resets lv_main).
- **The staging Done-when gate (#2067, 2026-12-17; 0183 §2):** `donewhen-2067.test.mjs` (the four releases that went live with an empty `done_when` and failed their verify, #6/#665, #14/#666, #3/#667, #43/#668, from their tickets' own Done-when words: each blocked on staging or refused at send.py; `donewhen.py`'s parse, named tests run on the mirror with the zip laid over it; 21 checks) and `donewhen-2067.php` (the site's side on MariaDB: the payload's `done_when`, `done_misses` sending the release back to its agent with the miss as brief, `GaugeTasks::report`'s `done_when`; 10 checks). Run: `node tools/piece3-tests/donewhen-2067.test.mjs`, `php tools/piece3-tests/donewhen-2067.php <root>/app` (resets lv_main).
