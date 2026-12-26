# #2372 R3c: the business and change-of-customer states, the FAQ and the Terms of purchase (build record, 2026-12-26)

Builder (R3c): session_01CXLi5gwJmaEojA7Qs9LXho. Moves on #2372: start 23359 (it misnames the session; 23360 corrects it); the split 23362. Read on
Sync 2026-12-26 16:26 UTC (03e8bdb). Nothing is claimed or written yet: this file is the plan and what the reads found, so each next
session builds straight away. Read `handoffs/2372-cart-build.md`, `-r1-build.md`, `-r3-build.md`, `-r3a2a-build.md`, `-r3a2b-build.md`
and PR #3023's `-r3b-build.md` first.

## The split (R6: the reads alone took most of one session)
- **R3c-1, release `cart-business-r3c1-2372`:** the business cart on acting-as, its checkout (#bizcart #bizbilling #bizreview #bizdone) and
  the change of customer (#switchacct #switched #switchreview #switchfree #undone). Map `handoffs/2372-map.json` (release-send lays over
  only that name: R3a-2a's lesson). Zipped only after R3b-1 (PR #3023, cart-page.php and go-codes.php) is live and byte-checked.
- **R3c-2, release `cart-terms-r3c2-2372`:** the Terms of purchase (website/terms.php) and the FAQ entries (22367; R16), after R3c-1 is live
  so every word is true when it lands.
- **#cancelled** is drawn in round 33 among R3c's states, but R3b-1 builds it with the result states (`memberDone`, PR #3023). R3c-1 checks
  it renders for a business order (the card named is the business's) and builds nothing for it unless R3b-1 says otherwise.

## R3c-1: what to build (each with its source)
Live today (R3a-2a, `app/ui/cart-page.php` `tv_cart_page`): a business's cart opens at `?for=listing:<id>` (Billing::canManage), and its
Check out is greyed. R1's `CartMove` (accounts, plan, move, undo) is live but refuses while `CartHold::on()` is false.

1. **The cart follows acting-as** (ADR 22350 (3); CTO 22352 (a); 0154's note: "acting as a business shows that business's cart").
   The holder is `listing:<entity id>` when `Roles::current()` is kind `org` with `scope.entity` and `Billing::canManage` is true; else
   the person. Keep `?for=listing:<id>` working by switching: the page's "Switch to X's cart" link POSTs `/user/api/context.php`
   `{context: "entity:<id>"}` (the one switcher, the same call context-switcher.php makes) and reloads `/qr/cart.php`, not the business
   dashboard. Never a Steward, Admin or `preview:business` context (22350 (2); CTO 22352 (c)).
2. **The acting band** (#bizcart…#switchreview): "Acting as **Brew House** · Owner" with Switch (back to yourself through the same
   switcher, `{context: "member"}`), amber from brand.md's Grounded Amber #8f5600 (round 19). The role word is `Roles::current()['sub']`.
3. **#bizcart:** title "Cart N · Brew House", the line "Paid from Brew House's wallet. Only people who handle its billing see this cart."
   Check out enabled (today greyed) once R3b-1's Place order is live.
4. **#bizbilling:** the business's wallet only (0154's note, 0166 §6a): the live `wallet` action sends `type` but no `id`; check
   CartLines::wallet takes the holder from the session and pass the listing id. "A new card · Kept in Brew House's wallet for the
   renewals". "Billed to" is the business's address; tax "from Brew House's billing address".
5. **#bizreview / #switchreview:** "Brew House's order"; R3b-1's quote for the holder; renewals "on Brew House's Mastercard ··1881";
   "held while its domains register" when there are two or more domains (editorial director 22365 (8)).
6. **#bizdone:** "Thank you. Brew House's order is being set up." Receipt line: "Once it's charged, Brew House's receipt goes to <billing
   email> and its Orders." With no billing email (there's no field: R1's open point), "Brew House's receipt goes to <owner email>. Add a
   billing email" linking its billing settings (round 18; CFO 22353 (e)). Then "Check out Personal Plus next" when the person's own cart
   still has items (member advocate 22363 (3), 22374).
7. **#switchacct (Customer → Change):** "Check out as · your accounts"; each account from `CartMove::accounts` with its role word and
   "N of your M items can move here" (content editor 22367 (3)); greyed with "Nothing in this cart can move here: <why>" (CartMove::NOTHING).
   The fit list per item comes from `CartMove::plan` (move ✓, merge "already in X's cart, so we won't add it twice", stay ✕ with its why,
   a pack whose adapter price says `waits` as ⚠ "waits until X has a plan; it's on Free, so nothing is charged for it now. Add a plan").
   The domain line: ", registered to Brew House: the name belongs to the business, not to you. Non-refundable once registered. Keep it in
   my cart" (22375 (1), 22376). Storage: "for Brew House's Gallery, not yours, on its Core Partner plan: $3.07 to Jan 9, then $5.95/month"
   (Billing's figure, 22367 (1)). The hint "These three move into Brew House's cart, next to its own. Brew House's billing team will see
   them and their order. Nothing is lost, and you can move them back." (22365 (4), privacy 22359). "Paying from another login? Sign out
   and sign in with it. This cart stays on your account." (22367 (5)). The summary follows the chosen account (22360, 22366). Focus on
   the chosen account (22377).
   - **Keep it in my cart** has no backend in CartMove (move takes everything that can move). Ask R1's owner (the CTO's area) for an
     `except` list on `CartMove::move`, or build it in R3c-1 with its own Tier 4. Not a page-only trick.
   - The promo line when it doesn't apply: "Your code WELCOME10 is for personal accounts, so it won't apply to Pine Ridge's order. It stays
     with your own cart." (22378 (4)); from move()'s `promo.why`.
8. **Check out as <account>:** `CartMove::move` then the switcher's POST, then reload into #switched (CTO 22352 (a)).
9. **#switched:** the notice "Garage sale, samrivera-photos.com and +50 GB storage are now in Brew House's cart, priced for its account.
   Personal Plus is waiting in your own cart." with Undo, focused (22365 (6), 22377); old → new for each of move()'s `prices`; promo kept
   or dropped with its why (CFO 22353 (b)).
10. **#undone:** `CartMove::undo`, then the switcher back to the person, reload, and the notice at the top, focused: "… are back in your
    cart, at your prices." (22377, 22379). Undo refused once an order is placed shows move/undo's own words.
11. **The locks** (CTO 22352 (d)): Change greyed from Place order on, with the reason (`CartHold::locked`).
12. **The endpoint:** a new `website/api/cart-move.php` (actions `accounts` with the per-item fit, `move`, `undo`), so R3c-1 doesn't share
    go-codes.php with R3b. Members only; CSRF as go-codes.php; refused while `CartHold::on()` is false, and the Change link greyed with
    "pay on today's checkout" like Place order.
13. **Tests:** `tools/cart-tests/test_cart_move_page.php` on test_cart_hold's stand-in: accounts list (greyed, Steward never listed), the
    fit list (move, merge, stay, waits), move and undo through the endpoint, refused while off, acting-as holder, each `id="tvc-…"` once.
    Renders of every state at 1280 and 390 with the site's own scripts (tv-ask.js), sent to the session manager with each difference from
    round 33 named, before gates.

## R3c-2: the Terms of purchase (website/terms.php `#buying`, `#plans`)
Each point is drafted from what's ruled; the ADR manager (session_01CXLi5hGiKqAZHjw8avKjVP) is asked to check each (move on #2372 after
this file) before it's written. Nothing here is new policy unless the check says so; those go to the session manager as open points.
1. **Payment** (`#buying`, today "Your card is charged when you tap Pay, the full amount at once"): in the cart, the whole order is held
   on your card (one authorization), and charged once when everything is set up: in full, or for the part you keep after removing an
   item that couldn't be set up. If nothing can be set up, or you cancel, the hold is released and nothing is charged. Sources: Jason
   20812, 20854, 20865, 20898; the CFO 22321-22325; handoffs/2372-cart-build.md "The money design".
2. **The release words:** "The hold is released by your bank. It usually leaves your statement within 10 business days, but your bank
   decides." (CFO 22335-22336; R1's RELEASE_ALL/RELEASE_WORDS.)
3. **Domains:** held while registering, charged once registered, non-refundable once registered, said before payment (Jason 20743, 20755).
   A domain bought for a business is registered to that business, with your WHOIS privacy setting (22350, privacy 22359).
4. **Packs bought mid-period:** charged for the rest of the plan's current period, then on the plan's schedule (CFO 22353 (d); 0108;
   Billing::previewAddon). Today's line says "billed at full price on your plan's schedule": the ADR manager to say whether 22353 (d)
   settles the change or it's open.
5. **Waits for a plan:** a pack for an account on Free or a trial isn't charged until it has a plan (0154 Built; CFO 22353 (d)).
6. **Renewals that need confirming** (plan and pack renewals held, 20880, 20895): held, then charged once confirmed; released if not.
7. **Buying for a business** (change of customer): the items become the business's, its billing team sees them, it pays from its own
   wallet, the receipt goes to its billing email (owner fallback) (CFO 22353 (a), (e); privacy 22359; 0166 §6a).
8. **Sales tax:** GO Codes only, from the billing address (CFO 20740, QuickBooks AST). The live `[Sales tax on plans: confirm with
   counsel]` placeholder stays as it is: counsel's, not ours.
- The mockup links "Terms of purchase" to `/terms.php#plans` and `#go-codes`: keep both anchors.

## The FAQ (R3c-2; R16)
- "Can I check out as my business instead of myself?" (the content editor, 22367 (7)); its wording was "in the panel reply", which isn't
  in the record: draft from 22350, 22352, 22353 and round 33's words, and have the content editor check it.
- Check `faq.php#` anchors before rewording; R3a-2a's 0140 (one list per account, Switch to a business's cart) changes with acting-as:
  update it in R3c-1 (words stay true in the same release).

## What the system learned
- A ticket's reviews and rulings live in the site's queue, and `releases/queue-moves.json` keeps only the last 400 moves. Older moves
  (22340-22380 here) come from the file's history through the GitHub API (`commits?path=releases/queue-moves.json&until=…`, then
  `contents?ref=`), since the clone is shallow. Suggest: queue.py gets a `show <id> --moves a-b` that reads the export's history.
- A reviewer's "wording in the panel reply" (22367 (7)) never reached the record. A review that supplies words puts them in its body.
- Reading one ticket's design rounds, three builders' hand-offs and the live code fills half of a session. Size UI releases on a
  money ticket for that read, not only for the code (R3's lesson again).
