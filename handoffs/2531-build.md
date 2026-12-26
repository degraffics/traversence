# #2531: support queue release 7 of 7, replies and drafts (built and live, 2026-12-26)

**Live** as Release #869, byte-checked at Sync 2026-12-26 01:06 UTC (traverse-3way-sync 44e8c4b). Zip `support-reply-drafts-2531.zip`, sha256 26cb7621…54fe2f0,
built on Sync 00:18 UTC (71fe201), handover PR #2976. Plan `2531-plan.md`; map `2531-map.json`; record `2531-release/release.json`. #2549 is folded in.
Gates on that sha: ADR Go with six conditions (move 22482), Planning Go (PM), design approved on #2487 (22429), build Go (Release & QA, 22868), Tier 4 Go with
the Prior Ruling Check for the drops `rpclose`, `rpopen` (CTO, 22867). The PM ruled the phone keeps r4b's bottom sheet (22800).

## What it does
- **A held reply is edited, then sent (22274).** `SupportQueue::replyHeld()` puts `privacy()`'s refusal in the words drawn. `api/support.php` answers it as
  `reply_held` with nothing sent or written, and no flag gets past it. The box keeps Send off (`aria-disabled`, and it says why when pressed) until the words change.
- **Reply and Record are two actions (P2, audit item 6).** `tv_support_reply_box` and `tv_support_record_box` replace r4b's one composer; each opens with who will see it.
  `SupportQueue::note()` writes one thread line, sent to nobody, and moves nothing (never a wait on Jason). "They replied to us" is kept as its own box,
  "They replied another way" (`inbound()`, unchanged), on a ticket waiting for the member.
- **Drafts (`website/js/tv-draft.js`, `TvDraft`; 22268, 22274).**
  - One draft per login, ticket and box, on the device only.
  - Replies, and Record on a restricted ticket, last until the tab closes; others last 7 days.
  - A draft is gone when sent or thrown away, or when its login next opens the ticket after it has closed.
  - Never kept: password, one-time code, card, hidden or `data-no-draft` fields.
  - #2530's Create ticket form uses the same calls (`setTab`, `meta`).
- **#2549 (CTO 22847, 22848):** with no `access()`, the API refuses every act on a ticket as private, and the ticket page shows only the private line. Before, live
  passed the API and gave a PHP fatal on the page.
- FAQ 0135 (new) and 0020 (kept true).

## Tests
`tools/support-step5-tests/support-reply-drafts.php` (51) and `support-reply-drafts.mjs` (90, 1280 and 390): the Done-when, both run from `<root>/app` alone.
`r4b.mjs` (49) now tests the Reply box; `r4b.php` reads the page as the Project Manager since #2525. Not run: PHP 8.0, MySQL 5.7, `b1_actions` (needs root), the live site.

## Open
- The live read (`live-read` support) of a ticket at 1280 and 390 is the Verify step's: Reply and Record what someone said as two buttons, no Respond composer.
- **The page reads `j.data` but live's `Response::success` writes fields at the top** (found 2026-12-25, given to #2528): the page's other buttons still show
  their fallback words, and the tests' stubs (`api.php`, the old r4b stub) wrap answers in `data`. The new boxes read either.
- 3a (#2527) builds on 44e8c4b next, in `tv_support_ticket_page` and the API's top (told by message).
- A closed ticket's drafts go only when the same login opens it again; another device's copy stays until its 7 days or tab end.

## What the system learned
- **A review run as an agent inside the builder's session is not a gate** (incident 22838): send the sha to the reviewer's own session, which records it.
- **A test named by the ticket's Done-when must match it by file name:** `support-reply-drafts-test` finds only `support-reply-drafts.*` (hyphens), and the release
  check runs it with `<root>/app` as its only argument, within 120 s. Write the test to take that one argument from the start.
- **Test against the real response shape.** A stub that wraps answers in `data` hid that the live page never showed its own messages; load the site's own
  `Response.php` in an endpoint test, as `support-reply-drafts.php` does.
- **A script inline in the page binds only what comes before it.** The phone's ⋯ menu sits after the boxes, so its buttons did nothing until the openers were
  delegated from `document`. Bind openers by delegation.
- **Inside `position:fixed`, `offsetParent` is null, and a closed `<details>` still reports a box.** Test visibility with `getClientRects()` and the details' `open`.
- **zipcheck's `--drops` takes bare names** (`rpclose,rpopen`), not `file:name`.
- **A whole-file claim blocks function-level work:** build new beside it as adds, and change the held functions only once they're returned.
- **Returning a claim is by file path:** `checkout.py release <file>` returns every function claimed in it; claim back what you keep.
- **A held release keeps its rebase cheap:** rebase on each Sync as it lands, and prove the only new lines are the other release's (compare the two diffs).
