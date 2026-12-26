# #2372 R3c-2: the Terms of purchase and the business-checkout FAQ (build record, 2026-12-26)

Builder (R3c-2): session_01CXLi5i44MZh8GgKMLEH8sR. Release `cart-terms-r3c2-2372`, map `handoffs/2372-r3c2-map.json`. Plan:
`handoffs/2372-r3c-build.md` (PR #3024); the ADR manager's check 23365 (all eight points already set). Read on the mirror at 03e8bdb.

## What's built (in `2372-r3c2/build/`, the site's real paths; `build/site.diff` against 03e8bdb)
- **app/lib/legal-seed.php:** the Terms' `buying` Payment line (a guest is charged at Pay; signed in, the cart's order is held, see
  #cart), a new section `cart` "Ordering from your cart" right after `buying` (the hold and its one capture; released when nothing can
  be set up, on cancel or past the window of 10 minutes at most, with the CFO's release words; domains held, charged once registered,
  non-refundable once registered, said before payment, a business's registered to it with WHOIS privacy on; renewals that need
  confirming; buying for a business), and `plans` Prices (full price kept; a pack added mid-period charged for the rest of that
  period; a pack on Free or a trial waits for a plan). Sales tax untouched (point 8). Anchors #buying, #plans, #go-codes kept.
- **app/lib/LegalTexts.php:** `UPDATES` (v2026.2: terms, needs acceptance, switch `CartHold::on`) and `update()`, called from `live()`:
  once CartHold is switched on, the reworded sections replace the published words they were written over (sha1 of each), `cart` is
  added, and v2026.2 is published that day, needs acceptance (condition (b)). Held, once, as one support ticket (component `legal`)
  for the Content templates editor, when a section was changed since or the draft holds unpublished edits: a person's words are
  never published for them. Why by code and not the editor by hand: the words must turn true the moment the hold does (R0, R38);
  LAUNCH (#113) is the precedent. CTO's Tier 4 to confirm.
- **app/ui/faq/080-go-codes-and-short-links/0180-can-i-check-out-as-my-business-instead-of-myself.md** (22367 (7)), "Coming with the new
  cart", from 22350, 22352, 22353, 22359, 22363, 22375, 22378 and round 33's words. The content editor to check it (its words were
  never in the record). No existing entry reworded (0140's switch line is R3c-1's).
- terms.php isn't changed: v2026.1 is published, so its own text is only the fallback (condition (a)).

## Tests
- `tools/legal-tests/update.php` (new, 28 checks on MariaDB): off (v2026.1 stays, nothing saved), on (v2026.2 live today, needs
  acceptance, every other section exactly as v2026.1, the Done-when words), safe twice, an editor's unpublished draft (held, one
  ticket), a changed and published `buying` (held), a site set up with the new words (nothing new). `launch.php`: 42 passed.
- Run: `php tools/legal-tests/update.php handoffs/2372-r3c2/build/app <mirror sync-app> <git show 03e8bdb:sync-app/lib/legal-seed.php>`.
- Renders (outside the site's shell): `2372-r3c2/terms-1280.png`, `-390.png`, `faq-1280.png`, `-390.png`; no sideways scroll at 390.

## Handover (2026-12-26, after R3b-3 and R3c-1 went live, Release #894)
- `releases/handover/cart-terms-r3c2-2372.zip` built on Sync 19:41 UTC (0fd078f; LegalTexts.php and legal-seed.php unchanged since
  03e8bdb). Preflight passed; zip check clean; map check Go. Gates: Release & QA build, CTO Tier 4 (publishing by code), CFO Tier 4
  (wording), content editor (FAQ 0180).
- Wording after review (one rezip, sha256 261450bc…): the CFO's Renewals fix ("we email you"); the content editor's move 23480 (Payment: codes issued as a guest on payment, signed in when the order is set up and then charged; FAQ 0180 in short paragraphs).
- Changes since the build above, from the preflight's rules: a held update opens its ticket before it's marked (if the ticket can't
  open, the next look tries again); a failed update in live() is a ticket too, and the page keeps the version in effect.
- After Live: live-read /terms.php (v2026.1 until `CartHold::ON` is switched on; then v2026.2 with "non-refundable once registered",
  Done-when 20795, read with the switch-on release) and /faq.php for 0180. Re-acceptance of a "needs acceptance" version isn't built
  yet (0142, "Not yet"): the flag is kept.

## What the system learned
- A legal text's change that depends on a feature switch can't be written as an edit to the page or a hand publish without being
  untrue for a while; `LegalTexts::UPDATES` ties the version to its switch. Suggest a change to decisions/0142 §1: "a version that
  describes a switched feature is published by code when the switch turns on, held for the editor if anyone's words are in the way".
