# #2372 R3c-1: the business cart on acting-as, and the change of customer (build record, 2026-12-26)

Builder (R3c-1): session_01CXLi5gizr6fPMjVfLHQnAV. Release `cart-business-r3c1-2372`. Start move 23366. Plan: handoffs/2372-r3c-build.md (PR #3024).
Built on Sync 03e8bdb with R3b-1's cart-page.php (PR #3023, handoffs/2372-r3b1/wip) under it. **Not zipped:** R3b-1 and R3b-2 go live
first; then cart-page.php is re-patched from the live copy (`patch_cart_page.py`, every anchor checked once) and fetched again before the zip (R10).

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
4. **The bottom bar at 390** is tall and dark in every checkout state: the page shell's inline `#tvc-bar{…}` rule (an id rule) beats the
   cart's `.tvc .bar`, and with R3b-1's `flex-direction:column` it stands ~334px. Not R3c's code; sent to R3b-1.
5. **#switchreview** is #bizreview after a move (the same Customer line with Change).
6. **The storage line's words** come from R2's adapter note, not the drawing's fixed text.
7. **The serif "Checkout" heading** (round 33) had been lost on the live page: the shell's h1 rule beat R3a-2b's styles. R3c-1 adds
   `.tvc .cohd h1` with the site's heading font, scoped to the cart (PM, 2026-12-26).
8. **map_check:** one No-go, and it stays as it is: qr_issued. Its CREATE predates the delivery log, so live code, the zip and the delivered
   migrations have none (the only CREATE in git is a test fixture). Release & QA (2026-12-26): keep the row; no fake CREATE or migration name.
   It waits on the map rule ticketed at move 23389 (a table in live's app/lib/staging-tables.php, line 83, counts as 'live-db'). The handover's
   release.json carries the same evidence, and the PM orders the map rule or this release first. CartCheckout (R3b-1) passes once live.

## What the system learned
- The site's bootstrap treats a "HeadlessChrome" user agent without a cookie as a machine (no session), so a render harness signs in under
  a browser UA. Suggest: the page probes share render-router.php's login.
- A patch script with each anchor checked once is how a release that sits on another unreleased release stays rebuildable from the live copy.
