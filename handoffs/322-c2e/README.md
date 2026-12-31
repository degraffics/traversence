# #322 C2e: offer one of our GO Codes for payment (release trvgo-claim-c2e)

Ticket: support #322 (claim-onboarding). Builder session_01CXLi5iYze49sBDDU2DapLB (start: move 1097; plan: move 1098, `plan.md`;
planning Go: move 1099). Jason's move 656 (c). Built on Sync 2026-12-31 03:31 UTC (60b6f22), fetched again before zipping (unchanged).
(b), "onto their plan", was already live from C2b (CFO 672), so this release builds only (c).

- **Built to the CFO's ruling (support move 1100).** Constants in OwnCodeOffers: OFFER_MIN_CENTS 495, OFFER_MAX_CENTS 50000,
  OFFER_TAXABLE true, OFFER_QB_PRODUCT 'GO Code', OFFER_COMP false, OFFER_DAYS_DEFAULT 14, OFFER_DAYS_MIN 1, OFFER_DAYS_MAX 60.
  - A sale passes the code and where it opens. Changing where it opens still needs the QR plan or Core and up, because 0094's fallback
    applies from day one: the code is dynamic, so ShortCodes::canRoute and resolve decide (tested).
  - The plan kind is greyed as coming: the QR plan and Core are trials until recurring billing opens.
  - fulfil() checks the offer again under the lock. A capture after its last day moves nothing and opens a billing ticket for a refund a
    person authorizes.
  - A refund or a lost chargeback brings the code back to us with a reversal row; a dispute pauses it, and a won dispute turns it back on.
    `Orders::takeBack` and `pause` call `OwnCodes::saleBack` and `salePause`, found through the line's cart_hold_items row.
- **Staff** (market/codes, behind market/codes.assign): the action **Offer it for a price** asks for the account, the kind (a one-time price;
  Start their plan is greyed as coming), the price, the last day and why. The code's drawer then shows
  an Offer line (not in their cart yet / in their cart / order going through) and **Withdraw**. Assign and a second offer are refused while
  the offer is open. A sold code's drawer leads with **Sold**, has no Undo (R23, 0178), and links to its order, where refunds are made.
- **Customer:** an email from the site's own mail ($0) links to `/qr/offer.php?o=<id>`. Only that account, or whoever handles the
  business's billing, sees the offer. Anyone else sees "sign in with the account it was sent to, or ask our team", and nothing about the code.
  The page shows the price plus sales tax at checkout, and what owning it gives (it keeps opening its page; changing where it opens needs the
  QR plan). It offers **Add to cart**, **No thanks**, and Undo of No thanks while the offer is open.
- **Cart:** a `cart_plans` oneoff line, item `own_code_offer`, whose owner_id is the offer's ledger row (as a domain's line is). Its adapter,
  `CartHoldOwnCode`, prices it only while the offer is open, taxable on the GO Code product. `fulfil()` → `OwnCodes::sell`: the code's row
  is locked, the offer re-read, and the owner change, the grant row (how `offer`, refers the offer) and the sale row (order, net, tax,
  captured at; refers the grant) are written in one transaction. It is safe to run twice. A void or a time-out leaves the code ours.
- **States** (ledger rows, INSERT only): offer → paid (grant and sale rows) | withdrawn | declined (a reversal is its Undo) | expired;
  sold → back to us (a reversal: refunded or charged back) | paused while a dispute is open.
  An offer reads as expired as soon as its last day passes; own_codes_tick then records the row.
- **FAQ 0136** is updated. `site-audit/pages.md` lists /qr/offer.php.
- **Tests:** `tools/trvgo-tests/offers.php` (83, including the CFO's move 1125: CartHold carries the adapter's QuickBooks item to the invoice line, so the offer is invoiced as 'GO Code', and the late-capture ticket goes to billing; including the CTO's move 1124: Undo of No thanks and Assign under the same code-row lock as an offer, on two connections; the bought email's words; MariaDB + qb-hold-standin on 127.0.0.1, no real money). `own-codes.php` and `ledger.php`
  were updated for Assign's offer wording (Assign never sells). The cart tests pass on the lay-over.
- **Renders** (390, 1280, no sideways scroll), drawn from the code's own output on the test database:
  - `offer-*.png`: the page, another account, the email;
  - `drawer-*.png`: the offer action, an offered code, a sold code.

## What the system learned
- A new cart line kind touches six cart files (groups, rowMine/mine/nameOf, kindOf, the taxed flag, where, the email link), because
  CartLines and CartPlans branch on item names. A registry of line kinds (name, holder, group) beside CartHold::adapt would make the next
  kind a one-file change.
- Stubbing SupportIntake in a test that runs CartHold breaks it: CartHold's failure path loads the real file. Stub its email instead
  (CartHoldEmails::$send).
- donewhen/release checks give trvgo tests TV_TEST_DSN, but cart tests use DB_USERNAME/DB_PASSWORD. A test that needs both harnesses
  should use the cart's.
