# #2372 R3b: member Place order and the result states (build record, 2026-12-26)

Builder (R3b): session_01CXLi5hzMMY6Lma6gannJS6. Moves on #2372: start 23350; the split 23354. Built on Sync 2026-12-26 16:26 UTC (03e8bdb).
The session handed off before the release for context (R6): the code is written and lints, two existing suites pass on it, and what's
left is listed below. The next session (Builder R3b-1, then R3b-2) starts here.

## The split (move 23354)
- **R3b-1, release `cart-placing-r3b1-2372`:** a member's Place order and round 33's #placing #neterr #unknown #done #resolving #regfail
  #timeout #cancelled #regdone #partial. Claims (until 21:15 UTC, re-claim under the next session): website/api/go-codes.php,
  app/ui/cart-page.php, app/lib/CartCheckout.php (new; claimed `--change`, re-claim as `--add`), and the FAQ
  app/ui/faq/080-go-codes-and-short-links/0160-what-happens-after-i-place-an-order-in-the-new-cart.md (not written yet).
- **R3b-2:** the two emails (#emailok #emailnone) on `CartHold::$onSettled`. They must be live before the switch on: #resolving promises them.

## What's written (handoffs/2372-r3b1/wip/: the three files at their zip paths, and r3b1.diff against 03e8bdb)
- **app/lib/CartCheckout.php (new)** moves no money. Every hold, capture and void stays in R1's CartHold.
  - `quote(pdo, uid, holder, o)`: Review's lines come from `CartLines::lines()`, never from the page (Release & QA's R3a-1 note).
    Each line is priced by its own adapter's `quote()`, with its note (registrant, WHOIS privacy, a prorated pack, "Waits for a plan").
    The kind comes from the cart_plans item. A domain's ref is its domain_cart id (`owner_id`). Setup lines are skipped, since
    CartPackShare puts the setup in the pack's price. Lines that are out, waiting or have a why are listed with their words and never held.
    R2's adapter files are loaded at the top.
  - `place(..., sent {key: cents}, tax|null, source, bill, key)`: the page's prices are checked against the quote. A change returns
    `changed` with a fresh quote. Then `CartHold::place`:
    - its 409 "The tax changed … → $X" is read back as `result: tax`, so Review shows the order's real tax and the buyer presses again;
    - 402 is `declined` (TvCart.declined); 503 is `unavailable` (#neterr). Nothing is held in any of these.
    - An open order on the cart is returned, never a second one.
  - `view(uid, id)`: `CartHold::view`, stepped first while the order is open (R1: the page steps it while the buyer waits). It gives
    the page each item's group, its direct link (`/qr/`, `AccountDomains::tabUrl`, `Billing::link`), the kept total (kept lines plus their
    own tax), `slow` (a held item still confirming after `SLOW_S` = 20 s), the window's end, keep_trying, and R1's release words.
- **website/api/go-codes.php:** the actions `hold_quote`, `hold_place`, `hold_view`, `hold_keep`, `hold_remove_failed` and `hold_cancel`.
  They're for members only and refused while `CartHold::on()` is false.
- **app/ui/cart-page.php:**
  - cfg `hold` gives the holder's open order, which is shown on load.
  - Review is quoted from the server (`qmini`). `sums()` uses the quote and the invoice's tax.
  - `placeBtn` draws Place order, the busy "Placing your order…", Try again, and Check now with "Still waiting? Ask our team".
  - `placeMember` keeps one key per press: a network failure keeps the key, so Try again is the same order.
  - `watch` polls `hold_view` every 2.5 s while the order is open (5 s while unanswered), then reads the cart again.
  - `memberDone` draws the result states. `finhd` is shared with the guest's done, so `tvc-fin` appears once in the page.
  - Cancel order goes through `TvAsk.gate`. The new CSS is `.prog`, `.spin`, `.notice.wait` and `.ok2`.
  - Greyed with LATER exactly as today while CartHold is off.

## Tests so far
- `php -l` is clean on all three files.
- `tools/cart-tests/test_cart_hold.php`: 92 passed, 0 failed.
- `test_cart_lines.php`: 85 passed, 0 failed, on the mirror with these files over it. Local MariaDB came from apt; start it with
  `service mariadb start` and add user tv/tv.
- The root is a scratch folder with `app` → sync-app and `website` → sync-storage. The mirror needs `git sparse-checkout set sync-app
  sync-storage/qr sync-storage/api sync-storage/js sync-storage/css`.

## Left for R3b-1 (in this order)
1. **A test** `tools/cart-tests/test_cart_checkout.php`. Use test_cart_hold's stand-in and database setup (lines 1-97), plus the cart_lines
   migration copy (tools/cart-tests/2027-04-01_cart_lines.sql), so CartLines::ready is true. Cover:
   - quote from the lines, where a setup line is folded into its pack and a waits/why line is out;
   - place: changed, the tax round trip (null → `tax` → placed), declined, unavailable, and a second press giving the same order;
   - view states: open, slow, failed, captured, partial, voided, timed_out;
   - the endpoint refusing while off;
   - the page check: each `id="tvc-…"` appears once.
2. **Render each state at 1280 and 390** with the site's own scripts (tv-ask.js; R3a-2b's lesson) and fixtures. Send the session manager
   (session_01CXLi5i9BvotZMgLbweXvpN) the screenshots, naming each difference from round 33 (below), before asking for gates.
3. **The FAQ 0160** (R16): what happens after Place order. Cover the hold, Keep trying and email me, removing a failed item, Cancel, and
   the release words.
4. **release.json:** ticket 2372, `high_risk` true (money paths). The scope is the four files. The tests are test_cart_checkout,
   test_cart_hold and test_cart_lines.
5. **The map:** `handoffs/2372-r3b1-map.json` (an endpoint release), checked with map_check.py. Then `git pull` and
   `release_send.py preflight`. Hand over as releases/handover/cart-placing-r3b1-2372.zip/.json on a claude/ PR.
6. **Gates:** Release & QA's build gate, then Tier 4 from the CTO and the CFO, each on the zip's sha.

## Differences from round 33 to name (known now)
- **#resolving "Finish without the domain":** not built. R1 has no call that takes out an item that's still confirming. The CFO's
  "Stopping the registration…" step (20915) needs one in CartHold, as `removePending`. Until then, the buyer has Keep trying and email
  me, and Cancel order. Ask R1's owner (the CTO's area) or build it in R3b-2 with its own Tier 4.
- **Release words:** taken from R1 (`RELEASE_ALL`: "The hold is released by your bank…"), not the drawing's "Your bank releases it;
  …". R1's words were ruled after round 33 (the CFO, 22335-22336).
- **The tax:** with GO Codes in it, a member's first Place order returns the invoice's real tax, and Review asks for a second press. The
  drawing shows the tax on Review already. The CFO should know that each first press makes a QuickBooks invoice, which is voided when
  the tax is only being shown. The guest flow does the same at Continue.
- **The progress list:** it names each item ("X is ready to start"), not the drawing's per-kind words ("Your 50 GB of storage is ready
  to add").
- **regdone and partial:** each item's line reads "X is on" / "is live" / "is yours" with its link. The renewal dates aren't shown yet,
  because the hold item has no `renews`.
- **"Still waiting? Ask our team"** is a mailto to support@traversence.com with the order number. The drawing has no target.

## What the system learned
- **The tax a member sees can only come from an invoice.** QuickBooks' Automated Sales Tax has no quote call, so the order's real tax
  exists only once an invoice is made. place() already makes one and refuses a mismatch (409). Reading that 409 back as the figure gives
  Review the truth without an estimate, but it ties the page to R1's message text. Suggest a change to R1's interface: place() refuses
  with the tax as data (a `CartHoldTaxChanged` exception carrying the cents), not only in words.
- **A sparse mirror clone can't run the suites.** test_cart_hold needs most of app/lib. Clone sync-app whole.

---

# R3b-1, session 2 (Builder R3b-1: session_01CXLi5hmSDwsL9xmyshff7P, 2026-12-26; moves: start 23357)
On Sync 03e8bdb (the wip's own base). Claims taken for the four files, release cart-placing-r3b1-2372, until 21:25 UTC.
Handed off at a handoff point for context (R6): the test and the renders are done; the FAQ, release.json, map, zip and gates are left.

## Done
- **tools/cart-tests/test_cart_checkout.php: 46 passed, 0 failed.** test_cart_hold 92/0, test_cart_lines 85/0, on the mirror with
  handoffs/2372-r3b1/wip over it. It uses test_cart_hold's database and stand-in (R29: only 127.0.0.1), plus the cart_lines migration.
- **Three fixes in the wip** (handoffs/2372-r3b1/wip is current; r3b1.diff is against 03e8bdb):
  1. `CartCheckout::place`: a cart with **no GO Code** sent the tax as -1, so its first press was refused "$0.00 → $0.00" and made and
     voided a QuickBooks invoice for nothing. Now the tax is 0 when nothing is taxed, and the order is placed on the first press. The test
     catches the old code.
  2. cart-page.php `review()`: a member's tax row read `CO.order.place`, but `CO.order` is null for a member. That threw a TypeError the
     moment the tax came back, so Review never drew. The render found it.
  3. The tax round trip is now said **on Review**, as a notice beside the total: "Sales tax on your GO Codes is $X, worked out from your
     billing address. Nothing was held or charged yet: look over the new total, then press Place order again." It used to be a green
     "Success:" toast (TvAsk.say has only Success or Error). Also: `.gobtn.busy` had grey text on brown (it took the aria-disabled color),
     and long item titles ("patsgarage.com: 1 year, with WHOIS privacy") are cut to the name in headings and sentences.
- **Renders** of review, tax, placing, neterr, unknown, done, resolving, regfail, timeout, cancelled, regdone and partial, at 1280 and
  390 (full page and screen): handoffs/2372-r3b1/renders/. Nothing scrolls sideways at 390, and there are no console errors.
  The real /qr/cart.php runs with the site's own scripts (tv-ask.js) over the test database. Its API is real for status, wallet and
  quote, and the order's view comes from fixtures made from real CartCheckout::view output. Harness: handoffs/2372-r3b1/render-harness/
  (run `php -S 127.0.0.1:8377 router.php` from website/, `mysql --force cart_hold_test < prep.sql` after each test run, then
  `node shoot.js "" <dir>`). Name.com's sandbox can't be reached from a session, so the domain's Review note is missing in the
  pictures; its price is real.

## The two open points, settled
1. **"Finish without the domain": not in R1, and not added here.** CartHold has only `removeFailed` (failed items) and `cancel` (the
   whole order). A pending item can't be taken out alone. Proposed for the CTO and the CFO: `CartHold::removePending(PDO, int $uid,
   int $holdId, int $itemId): string`. It would run under the hold's lock, be refused once capture_sent, and ask the adapter's status
   once ("Stopping the registration…", the CFO's 20915):
   - **done:** the item is kept, and the buyer is told it went through;
   - **pending or failed:** the adapter cancels it, the item is set to `removed` and its order line to cancelled, the event is recorded,
     then step() captures the rest;
   - **a name that registers after it was removed:** a ticket and the team's alert, never a charge without the buyer's yes.

   It is R1's file and a money path, so it needs its own Tier 4. Build it in R3b-2 or in its own release. Until then, #resolving offers
   Keep trying and email me, Cancel order and Ask our team.

   **Related, for the CTO, in R1 as it is now:** `cancel()` while a domain is still confirming reaches the domain adapter's `cancel()`,
   which acts only on a `done` item. A registration that Name.com finishes after the void is caught by nothing.
2. **A member's tax with GO Codes takes a second press.** The first press makes the order's QuickBooks invoice (Automated Sales Tax has
   no quote call), reads its tax, voids that invoice and holds nothing. The second press places the order. So, for the CFO: each first
   press with a GO Code in the cart makes one invoice that is voided at once. A cart with no GO Code makes none (fix 1). **The page says
   why:** the notice on Review, above. A press while an order is open never makes an invoice (tested).

## Left for R3b-1 (in order)
1. Send the session manager the renders for the design check against round 33. Name these differences:
   - the progress list says "X is ready to start", not round 33's words for each kind;
   - #resolving has no "Finish without …" (point 1);
   - the tax takes a second press, with the notice (point 2);
   - R1's release words are used (the CFO, 22335);
   - "Still waiting? / Ask our team" is a mailto to support@ with the order number;
   - regdone and partial show no renewal dates (the hold item has no `renews`);
   - the bottom bar's "Placing your order…" is greyed, not the busy button.
2. FAQ 0160 (R16), at app/ui/faq/080-go-codes-and-short-links/0160-what-happens-after-i-place-an-order-in-the-new-cart.md (claimed). Cover:
   - the hold, and the tax's second press;
   - Keep trying and email me;
   - removing a failed item;
   - Cancel order;
   - the release words ("coming" while CartHold is off).
3. release.json (ticket 2372, high_risk true), the map handoffs/2372-r3b1-map.json (map_check.py), the zip from the wip,
   `release_send.py preflight`, and the handover on a claude/ PR.
4. Gates: Release & QA's build gate, then Tier 4 from the CTO and the CFO, each on the zip's sha.

## Asked by the parallel builders (17:34 UTC), for the next R3b-1 session
- R3b-2 links the confirmation email to `/qr/cart.php?order=<hold id>`. The page doesn't open that yet: cfg `hold` is only the holder's
  open order. Add it in R3b-1 by reading `?order=<id>` into cfg `hold` when `CartHold::view` allows this person (Billing::canManage). The
  page then shows the settled order through `watch(id)` and `memberDone()`.
- R3c-1 builds on this cart-page.php (the wip here) and hooks into `placeMember`, `watch`, `hact`, `hstate`, `memberDone`, `finhd`, `nm`
  and `names`, `qmini`, `quote` and `sent`. The hold_* actions take the holder (type, id) from the request (`$holder()`, checked by
  canManage), so a business works with acting-as. #cancelled is R3b-1's (`memberDone`).

## What the system learned
- **Render every result state with the real page before the gates.** The member tax row's TypeError passed php -l, both suites and the
  page check, and showed only when the state was drawn.
- **Fixtures must cover the "nothing to work out" case.** An unknown tax sent as -1 refused every untaxed order once. The test now has a
  cart with no GO Code.
- **The render harness is reusable for the cart** (handoffs/2372-r3b1/render-harness/). Its playwright cookie must be set on `/`, or the
  API calls under /api/ never see it.

---

# R3b-1, session 3 (Builder R3b-1: session_01CXLi5gt7HUwboz2hVG8PAF, 2026-12-26; moves: start 23383)
On Sync 03e8bdb. Claims for the four files, release cart-placing-r3b1-2372, until 21:47 UTC. Handed over as
releases/handover/cart-placing-r3b1-2372.zip (sha256 in the PR and on #2372).

## The PM's design check (23379), fixed
1. **The 390 bottom bar.** Its id was `tvc-bar`, which `js/consent.js` owns too: consent's CSS (`#tvc-bar{…}`, `#tvc-bar p{flex:1 1 16rem}`)
   made the cart's bar a dark panel with a 256 px step line (and showed it at 1280 as well), consent's Choices would remove it (line 97),
   and consent's own banner never showed on the cart page (line 105). The bar is now `tvc-dock`. Its step line is one line (`flex:none`,
   nowrap) and reads "Step 4 of 4 · $21.37", never "held" before Place order. The empty "Success:" toast was the press itself: Place order
   greys its own button while placing, and the click then bubbled to the page's greyed-press handler, which said the empty title. The press
   now stops there, a greyed press speaks only with a reason, and while placing or unanswered the button carries one.
2. **regfail's "Remove it and pay".** It doesn't need removePending: it removes a *failed* item, through hold_remove_failed →
   `CartHold::removeFailed` (live, app/lib/CartHold.php:615), and test_cart_checkout runs it (regfail → partial, $5.43 of $23.43).
   removePending is only for #resolving's "Finish without the domain" (a *pending* item), which isn't built; no button calls it (tested).
3. **regfail's $5.00.** The page draws the order's own lines (`V.items`); the render fixture had the GO Code at 500. The fixture and
   prep.sql now use $4.95 (QrIssue::PRICE_CENTS), so every state shows the same lines as Review.

## Also in this session
- `?order=<id>` (R3b-2's ask): the page opens that order when `CartHold::view` allows this person, else the holder's open order.
- FAQ 0160, release.json (high_risk, tier4 cfo and cto), the map handoffs/2372-r3b1-map.json (map_check Go), the zip.
- Tests: test_cart_checkout 52/0 (6 new), test_cart_hold 92/0, test_cart_lines 85/0. All 12 states re-rendered at 1280 and 390.

## What the system learned
- **A page's ids share one namespace with every site script.** `tvc-` was taken by consent.js before the cart used it; the cart's own
  page check only counted ids inside cart-page.php. Suggest a change to the zip check: flag an `id="…"` a release adds that any live
  `website/js/*.js` or `css` already names.
- **A button that greys itself on press must stop its click**, or the page's "greyed press says why" handler reads the same click.
- **A render fixture's prices must come from the real price source**, or the design check flags a price the page never shows.
