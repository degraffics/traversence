# #322 C2d: our codes' ledger, end dates, uncounted admin opens (release trvgo-claim-c2d)

Ticket: support #322 (claim-onboarding). Builder session_01CXLi5koR7uZJNL9bo15hAX (start: move 745). Built on Sync
2026-12-30 17:08 UTC (ecf5084, C2c live as Release #905), checked byte for byte again before zipping.

- **The ledger** (CFO move 663): `OwnCodeLedger`, table `own_code_log` (made by `ready()` the first time, CREATE TABLE IF
  NOT EXISTS, no migration; `_log` so staging copies it like the other logs). Only INSERTs: grant, reversal (Undo, `refers`
  the grant), notice, expired, count_adjust. `assign()` writes the owner change and the grant row in one transaction and no
  longer writes `payload.assigned`; `assigned($c, $pdo)` reads the open grant (C2b/C2c payload grants still read, and
  recorded as they were when taken back). The test greps the whole app for UPDATE/DELETE/REPLACE/TRUNCATE of the table.
- **End dates: coming** (Release & QA's No-go, move 783: words stay true). Built (the grant's `ends_on`, `OwnCodes::tick`,
  `tell()`), but `OwnCodes::END_DATES` is false: Assign shows Ends as a list with "End dates (coming)" greyed with its
  reason, and the server refuses an end date with `ENDS_COMING`. Nothing promises a notice. The **follow-up release**
  (after #326 r2 is live, session manager's ruling) adds `own_codes_tick` to Scheduler JOBS and AUTO
  (`scheduler-foldin.diff`), the job's script (`app/scripts/own_codes_tick.php`, kept out of this zip), Notify's
  `code.grant` kind, the FAQ 0136 words, and turns END_DATES on, with its test.
- **Comp memo**: each free grant records list $14.95 a month (`Billing::PLANS` qr_plan), forgone from/to, "non-cash
  promotional grant, no journal entry"; onto their plan: no comp (CFO 672).
- **Uncounted opens** (Jason, move 742): the drawer's Open it and Safety → Short codes' links carry `?src=admin`; checks use
  `?src=test`; the router counts neither. The drawer's Counting line says "Opens from this page aren't counted".
  **Take off known test visits** (filled in on trvgo.us/claim: 2026-12-30, 1 scan, 1 typed) lowers that day's rows and
  `short_codes.scans`, recorded with the rows it changed; Undo puts back exactly those. Both lock the code's row first
  and read the open adjustment under it, so two Undos at once put the visits back once (Release & QA 783; tested on two
  connections). Nobody has pressed it on live yet:
  someone with market/codes.edit does, once this is live (https://traversence.com/admin/market/codes).
- **Database down** (CTO 723): trvgo.us/claim 302s to /claim.php (query kept), never "isn't active".
- **Offer greyed** (CFO 672): `HOW` carries a third part, why it can't be chosen; admin-kit's `pick()` greys an option with
  a fourth part, in the list and its pop-up (generic). `ShortCodes::listingDynamic` is on live (tested).
- **staging wording** (R&QA nit, move 666): already fixed in C2c (`target()` says "kept by trvgo.us itself"); now tested.
- FAQ 0110 updated. Tests: `tools/trvgo-tests/ledger.php` (MariaDB + router, database up and down: 60),
  `own-codes.php` (96), `claim-word.php`, `word-codes.php` (49). Renders: `drawer-1280.png`, `drawer-390.png` (no sideways
  scroll), from tools.php's own get()/act() output.

## Follow-up: Scheduler.php
`app/lib/Scheduler.php` JOBS and AUTO are claimed by #326 r2. The session manager ruled: no fold-in; a small follow-up
release after r2 is live (above).

## What the system learned
- A map's new table needs a delivered migration or code live keeps; a table made by code with a `_log` name is classed for
  staging by FOLLOWS_LIKE with no edit to staging-tables.php.
- zipcheck attributes comment lines above a JS function to the function before it (esc), so claim both.
- word-codes.php leaves a storefront named `claim` in the test database; run ledger.php (which resets) before reusing it.
- A feature built ahead of the job that runs it must ship switched off in its words too (R7): a constant the UI and
  server both read keeps them in step.
