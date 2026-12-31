# #322 C2e plan: Assign as an offer for payment (Jason move 656 (c))

Built on Sync 60b6f22 (2026-12-31 03:31 UTC). (b) "Onto their plan" is already live (C2b; OwnCodes::assign 'plan',
ShortCodes::memberDynamic/listingDynamic; CFO 672: no comp, no entry). C2e builds only (c). The cart is live
(CartHold::ON = true), so the offer rides the normal cart: CartHold place → one capture via QuickBooksPay
holdCharge/captureHold (guardReal, R29) → the adapter's fulfil().

## Two offer kinds (staff pick one)
- **One-time price**: staff enter the amount; the CFO sets the floor and ceiling (proposed $5–$500) and how it's booked
  (proposed: a GO Code sale, taxable, under QuickBooksPay::ITEM_NAME, like bought GO Codes; CFO round 11).
- **Start the QR plan** (a person) / **Core and up** (a business): no price of ours; the plan's own price
  (Billing::PLANS, $14.95/mo QR). The code goes onto the plan once the plan is paid, as (b) then.

## What the customer sees
1. Email (Mailer, ORDERS, site mail, $0 R36; test accounts get nothing): "Traversence is offering you trvgo.us/<word>",
   what it opens, the price or plan, the offer's last day, one button "See the offer".
2. Offer page `/qr/offer.php?o=<token>` (signed in as the recipient or a business's billing manager; else sign-in and
   back; a wrong account says whose offer it is and offers "ask our team", R26): the code, its word, where it opens, the
   price, last day. Buttons: **Add to cart** (one-time: the offer line; plan: the plan line + the offer line, which
   "waits for the plan" like a pack); **No thanks** (declines, with Undo while the offer is open).
3. The normal cart and checkout. After the capture, the code is theirs: the "You're all set" email (CartHoldEmails)
   lists it with its link to My codes / the business's codes.

## What staff see (market/codes, drawer of one of our codes)
- Assign → How → **Offer it for a price** (no longer greyed): kind, amount (one-time), last day (default 14 days, at
  most 60), reason. Behind market/codes.assign; amount bounds checked on the server.
- The drawer's state line: "Offered to <account> for $X until <date>" with **Withdraw** (✎ amount/date while not in a
  cart); "In <account>'s cart"; "Sold to <account>, order #N" with ↗ the order (Refund… there, CFO and Jason's
  approval, 0178 §1). **No Undo on a sale** (R23): taking it back after a refund is a ledger reversal written by the
  refund, not a button here.
- The ledger (own_code_log, INSERT only): offer, withdrawn, declined, expired, sale (order id, cents).

## States (own_code_offers row; the code stays ours until paid)
offered → (in_cart) → paid (ownership moves in fulfil(), one transaction with the ledger 'sale' row; the code's row
locked FOR UPDATE) · offered → expired (own_codes_tick, the day after its last day; a line still in a cart is refused
at checkout with its words, nothing held or charged) · offered → withdrawn (staff) · offered → declined (customer).
One open offer per code; while it's open, Assign (grant/plan) and a second offer are refused with why. A capture
that comes after an expiry or withdrawal can't happen: price() refuses the line before the hold.

## Code
- `OwnCodeOffers.php` (new): make/withdraw/decline/expire/view; `CartHoldOwnCode.php` (new): adapter kind
  `own_code_offer` (cart_plans owner_type 'oneoff' for a person; the business's group for a listing), price() reads the
  live offer, fulfil() calls `OwnCodes::assign(…, 'offer')` → a 'sale' grant row.
- OwnCodes HOW['offer'] un-greyed; assign() accepts 'offer' only from the adapter (paid); tick expires offers.
- Migration: `own_code_offers` (guarded CREATE), safe twice. FAQ 0136 (R16).

## Tests (tools/trvgo-tests/offers.php, MariaDB; payments stubbed through QuickBooksPay::testHere, no real money)
offer each kind; bounds refused; second offer refused; decline + Undo; withdraw; expiry by the tick; wrong account;
add to cart → place → capture (stub) → owner changed, ledger sale row, offer paid; void/time-out → still ours, still
offered; expired line refused at place (nothing held); plan kind: plan + offer line, fulfil order plan-first; no Undo
on a sale; grep: no charge path outside CartHold. Renders: offer page, staff Assign and drawer, at 390 and 1280.

## For the CFO (Tier 4)
Floor/ceiling of a one-time price; tax and QuickBooks item; offer default and longest term; booked as revenue on
capture (a GO Code sale), no comp memo.
