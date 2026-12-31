# sm-beforeafter-screens (support move 1252): before-and-after stops committing signed-in screens

Found by the Privacy & 0066 Guard (move 1251). `beforeafter.yml` committed `site-audit/results/beforeafter/screens/<release>/`:
253 JPEGs taken signed in, 85 of them admin pages, in a public repository. Its verdicts also quoted the signed-in pages
(a drift block's before and after are lines of the page: listing names, a crawler finding's text; a layout block names the
controls; an error quotes the console or a request).

## What changed (PR on top of #3091's sealed-upload)

- `beforeafter.yml`: `ba-screens.mjs --out ba-shots/screens`, inside `ba-shots/`, which goes only in the sealed `ba-after-<release>`
  artifact; the full verdict goes there too (`ba-verdict-full.json`). The commit step adds only `<release>.json` and `audit.json`,
  each passed through `tools/page-audit/ba_public.py` first.
- `tools/page-audit/ba_public.py`: the committed verdict keeps the verdict, counts, each finding's rule, account, page, size and
  pass/fail, and our own words (the rule's sentence, Done-when, named changes, design colours); a page's words become "(sealed)";
  `screens` becomes `screens_sealed` (a count). Idempotent; a file with nothing to remove is left byte for byte.
- Round 2 (Release & QA's No-go, move 1261): design findings are sealed too. Their examples were the page's (a contrast sample's
  text, `.env` setup lines among them; a table finding's raw admin HTML). Only the standard, the count (`N more`), the palette's new
  hex colours and the reading grade stay, and the resend fast path's quote of a withdrawn release's first finding is sealed the same
  way. Two more checks: the design reduction itself, and no committed verdict holding a design sample or HTML.
- Round 3 (the Guard's No-go, move 1262): a contrast sample keeps its ratio and colours (`3.93:1 #8a7355 on #f7efdc: (sealed)`),
  its text sealed; a table's markup and any other example sealed whole; `fast.line` takes the same old→new map as the notes. The
  committed verdicts were re-cleaned from their originals (5d017ee) so the ratios came back. The scan of every committed verdict
  JSON fails on any HTML or contrast-sample text outside the ticket's own Done-when words.
- The 253 screens are `git rm`ed and the 411 committed verdicts (and `audit.json`) cleaned with it. **The old commits still hold
  them**: scrubbing history rewrites a public repository's history and is Jason's decision (forks and caches keep them anyway).
- `tools/beforeafter-screens-tests/test_no_committed_screens.py`: fails on any workflow that commits a screen or an image.

## Readers of the screens

- The site's `BeforeAfter::screen` (live code, `sync-app/lib/BeforeAfter.php`; its test `tools/design-gate-tests/screens.php`) read a
  verdict's `screens` paths from GitHub for a release's card and ticket fold. New verdicts list none (`screens_sealed` instead), so the
  fold draws nothing; old paths are gone from the tree. Repointing it to the sealed artifact needs a site release (the server would have
  to hold LIVE_READ_KEY and download the artifact within its one day): a separate ticket, not this machinery fix.
- `tools/page-audit/ba-screens.mjs` is the only writer; `beforeafter.mjs`'s readers of old verdicts (`priorSkips`, `priorMissed`,
  `fastPath`) read notes and rule/who/page/size, which the cleaning keeps.

## What the system learned

A workflow that commits into a folder can commit whatever a step leaves there: the check is now in code (the test above), not a
reviewer's eye, and a verdict that quotes a page is page data, so it is reduced before it is committed.
