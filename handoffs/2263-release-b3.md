# #2263 Release B3: Verify by code reads every check an item names (fix to B2, #835): hand-off, 2026-12-23

From session_01CXLi5hKE9UEWBqGFG79WQk (builder). Found by TRV-20261218-00002's proof: `releases/support-moves.json` move 236 (call
sv-proof-manual-2263c, run https://github.com/degraffics/traversence/actions/runs/51458188787) gave 8 Go whose evidence was only
"read, no sideways scroll", and a No-go on item 8 read on the bare page.

## Where it lives
B3 changes no site file. It is the GitHub side of Verify by code (`support-live-read.yml`'s `ticket` job), so it is live once its PR is on
`main`. There is no zip and no send.py delivery.

## What changed
- `tools/page-audit/support_verify.py`:
  - `item_plan` splits each item into its condition and its checks:
    - The condition is the page with its query. A `<qualifying>`, `<ticket>` or `<id>` placeholder is filled with the ticket under verification; any other placeholder is Unread. The condition also has who reads it (Founder, test Executive, signed out) and its widths. "Same" takes the item before's condition.
    - The checks: on a selector, its words, opening words, words it never holds, item count, disabled, enabled and title; on the page, quoted words; "scrollWidth <= N"; and the tests the item names. A bare `page.php` is found under `tools/*-tests/`. When there are several, it narrows to the one whose text names the page.
  - A check it can't map, a condition it can't set (another ticket's state, the Founder's login) or a placeholder it can't fill is Unread, with the reason.
  - `judge_item`: Go only when every named check was read and passed. The page opening at 1280 and 390 is listed as "layout only". A layout failure is still a No-go.
  - `ticket_items` keeps a page's query.
  - `summary_line`: the job prints "recorded: move N, verdicts …" and writes it to the run's summary.
- `tools/page-audit/live-read-dw.mjs`:
  - `evalChecks` runs an item's selector checks in the browser. A check comes back `ok: null` (not read) when the element is missing, every match is empty, there is no control, or the selector is bad.
  - `fileOf` keeps the query.
  - `live-read.mjs` puts the checks on each page's log line.
- `support-live-read.yml`: comments only (what a red run means).

## Tests
- `tools/support-step5-tests/test_support_verify_ticket.py`: 14/14. It covers a hollow Go becoming Unread, the query carried and its placeholder filled, a condition the code can't set, words scoped to their selector, ticket 2's items as sent, and the summary line.
- `tools/support-step5-tests/b3_checks.mjs`: 23/23 (Chromium, 1280 and 390, on a local page with `?ticket=2`).
- `tools/verify-reads-tests/live-read-dw.test.mjs`: 10/10. `tools/page-audit/test_verifier_*.py`: pass.

## Ticket 2 by the new rule (dry run on the items sent in run 51458045645)
Every item is Unread, and each names what it couldn't read:
- Items 1 and 6 read as the Founder.
- Items 2, 3 and 4 have conditions the code can't set: a ticket at Planning, a file held by another ticket, all files held.
- Item 5 is a manual check (its test gate.php runs).
- Item 7: "every control" is no selector, and margins are a style check.
- Item 8: the status-line checks are read; "the source" is not read.
- Item 9 is prose.

To be verified by code, those items need selectors, quoted words or tests, and conditions the test Executive can read.

## What the system learned
- A verdict built from "the page opened" is hollow. Judge per named check, and treat a check the code can't map as Unread with its words, never as passed.
- The site sends each item's page bare (`SupportRun::verifyPages` strips the query). The item's own text is the source of its condition, so the code takes it from there.
- A section-label match on prose ("lists 5 items" matched the admin label "Items") read `/admin/market/items` for item 1. Ticket items now read only the paths they write and the site's pages.
- "Every <sel>" over zero elements, or over only empty ones, is vacuous. It is not read, never a pass (item 8's status lines are empty until an action).
- A done-when written as prose can't be verified by code. Suggest a change to decisions/0184 §3: a Done-when item names a selector with quoted words, or a test, and a condition the test Executive can read.

## B4 (2026-12-24): a check read through the test the item names
Asked for by the session manager acting as Project Manager. Rule agreed: a check counts as read through a test only when the item names that
test, and the evidence is that test's own PASS line for the check. The PM recorded the per-item test paths on ticket 2 (support move 238,
PR #2824). The item wording is unchanged.
- `support_verify.py`:
  - `_proofs` turns each `(tools/…-tests/<file>: <PASS line words>[; <file>: <words>])` into a `bytest` check on the words before it. Such a check is
    Go on a PASS line holding the words, No-go on a FAIL line holding them, and Unread when the test didn't run or no line says them. The test's other lines don't count.
  - A shared tail ("A (t), B (t) … is refused") goes on each proved piece.
  - `item_plan`'s `runs` holds the tests to run. A test that proves a check runs for its lines only; it is a whole-test check only when the item names it as a test.
- `donewhen.run_tests` keeps each test's output (`output`).
- `support-live-read.yml` ticket job: setup-node and `pw-install.sh`, so a named `.mjs` test runs.
- Tests: `test_support_verify_ticket.py` 16/16.
- Dry run on the live mirror (77116c0), with no live read from here:
  - Go: items 5, 6 and 8.
  - Unread: items 1, 2, 3, 4, 7 and 9, on the bare checks the PM left uncovered (#du-pre's 5 items, both buttons disabled for a held file, the linked ticket, item 7's title/margins, item 9), and on item 7's layout read, which comes from the live read.
- Learned: page.mjs takes `<root>/app` and runs page.php itself, so `run_tests`' copy of the mirror is enough. A test that matches by PASS-line words must not also count as a whole test, or one unrelated FAIL in it turns every item that names it No-go.
