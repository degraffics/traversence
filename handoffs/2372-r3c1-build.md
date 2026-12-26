# #2372 R3c-1: the business cart on acting-as, and the change of customer (build record, 2026-12-26)

Builder (R3c-1): session_01CXLi5gizr6fPMjVfLHQnAV. Release `cart-business-r3c1-2372`. Start move 23366. Plan: handoffs/2372-r3c-build.md (PR #3024).
Built on Sync 03e8bdb with R3b-1's handover zip (PR #3023, cart-placing-r3b1-2372.zip, sha c6ad4e28) under it. **Zipped** on Sync ae36704 (R3b-1 #892 and R3b-2 #893 live): releases/handover/cart-business-r3c1-2372.zip, sha256 edc538d7c5706bb98e2e598d7332b7560c97c704193d8ca26c6ea722d4d5962e;
cart-page.php re-patched from the live copy (`patch_cart_page.py`, every anchor once). Preflight passed.

## What's built (handoffs/2372-r3c1/)
- **app/lib/CartMove.php (change, CTO Tier 4):** `plan/fit/move` take `$except` (row keys `domain_cart:12`…): "Keep it in my cart" (22375 (1)).
  A kept row stays with "You're keeping it in your cart." and `kept: true`; a pack whose plan is kept stays with it. New `fit()`: each row's
  move / merge / stay / waits / kept, in the cart's order, with its adapter's note and its price there. `rowKey()`, `KEPT`. Diff: `CartMove.diff`.
- **website/api/cart-move.php (new):** `accounts` (each account with its role word, N of M, greyed with why, and `fit`), `move` (with
  `except`, the session promo re-checked by R1), `undo`. Members only, CSRF as go-codes.php, refused while `CartHold::on()` is false
  ("Changing the customer opens with the new checkout. Until then, pay on today's checkout."). After move/undo it switches acting-as with
  `Roles::setCurrent` (the one switcher's call), never to a Steward, Admin or preview context; if the context isn't held, it falls back to
  `?for=listing:<id>`.
- **app/ui/cart-page.php (patch over R3b-1):** the holder follows acting-as (org context with an entity, not preview, `Billing::canManage`);
  `?for=` still works; the acting band ("Acting as **Brew House** · Owner", Switch → `{context: member}`); "Switch to X's cart" switches
  through /user/api/context.php; the business line under the title; a business's Check out is enabled (Place order greys itself while off);
  the business's wallet only (`wallet` now sends `id`), "Kept in Brew House's wallet…", tax "from Brew House's billing address"; Review
  "Brew House's order", renewals "on Brew House's <card>"; #bizdone "Thank you. Brew House's order is being set up.", the receipt line with
  "Add a billing email" (→ /plans.php?listing=<id>), "Check out <item> next" when your own cart still has items; Customer → **Change**
  (#switchacct): the accounts, the fit list, Keep it in my cart / Move it, the hint, the sign-out line, the summary following the chosen
  account, "Check out as X"; #switched (notice, old → new prices, promo kept or why, Undo, focused) and #undone; Change greyed from Place order
  on and while off, with the reason.
- **FAQ (R16):** 0140 (acting-as: the business's cart under the band, Switch back) and 0150 (Change at Customer). The new "Can I check out
  as my business?" entry stays R3c-2's (plan), with the content editor's check.

## Callers checked
- zipcheck flags `done` (its arguments changed): it is a JS closure inside cart-page.php's own script, with two new optional parameters
  at the end; AccountDomains.php:640 has the word "done" in a comment, not a call. The handover names it (`callers_checked: done`).

## Tests
- `tools/cart-tests/test_cart_move_page.php`: 34/34 (fit, except, move/undo, the endpoint through PHP's own server as a signed-in member,
  acting-as switched, refused while off, each `id="tvc-…"` once). `test_cart_hold.php` 91/92 (the one fail, the sweep's Scheduler row, fails
  the same on live: the mirror's sparse checkout); `test_cart_lines.php` 85/85, both on the tree with this release over R3b-1.
- Renders at 1280 and 390 (`render.mjs` + `render-router.php`: the real /qr/cart.php on the test database, the site's own scripts, only the
  JSON answers stood in): shots/. No page errors, no sideways scroll.

## Differences from round 33 (named for the session manager)
1. **The promo line in #switchfree** isn't shown before the move: CartMove has no promo check without moving. It shows in #switched from
   move()'s `promo.why` ("WELCOME10 was removed: … It stays with your own cart.").
2. **Customer for a business** shows its owner's email (there's no billing-email field: R1's open point); the receipt line always offers
   "Add a billing email".
3. **"Held while its domains register"** (#bizreview, 22365 (8)) isn't added: Review's lines are R3b-1's quote.
4. **The bottom bar:** fixed by R3b-1 (id tvc-dock; tvc-bar was js/consent.js's banner id). Rendered again on its zip: below 768px only.
5. **#switchreview** is #bizreview after a move (the same Customer line with Change).
6. **The storage line's words** come from R2's adapter note, not the drawing's fixed text.
7. **The serif "Checkout" heading** (round 33) had been lost on the live page: the shell's h1 rule beat R3a-2b's styles. R3c-1 adds
   `.tvc .cohd h1` with the site's heading font, scoped to the cart (PM, 2026-12-26).
8. **map_check:** all Go. qr_issued is `where: live-db` (the register rule, #2633, PR #3028: it's in live's app/lib/staging-tables.php).

## Live
- Release #894, byte-checked by the site (sync 4031d6f), 2026-12-26: all five files. Gates on edc538d7: build Go (Release & QA, 23445),
  Tier 4 CTO Go (23440) and CFO Go. PR #3030 merged by release-send. Claims released (checkout.py release-live).

## What the system learned
- A branch built by deleting a scratch copy of a test that is tracked on main loses that test (here test_cart_checkout.php); preflight's
  missing-tests check caught it. Copy a main-only test into the scratch tree, never into the working tree.
- A handover's `callers_checked` is a comma list of function names, not prose: the reason goes in the build record.
- A named test receives `<root>/app` from the staging look (donewhen.run_tests); a test that needs website/ strips it.
- Tests that don't pin DOMAINS_MODE/DOMAIN_SALES_MODE can reach Name.com (test_cart_hold, test_cart_checkout; the CTO's 23440).
- The site's bootstrap treats a "HeadlessChrome" user agent without a cookie as a machine (no session), so a render harness signs in under
  a browser UA. Suggest: the page probes share render-router.php's login.
- A patch script with each anchor checked once is how a release that sits on another unreleased release stays rebuildable from the live copy.
