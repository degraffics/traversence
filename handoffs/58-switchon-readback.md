# Support #58: the cart's switch-on, production read-back (for the CTO)

Release `cart-switchon-58`. Every read goes through `.github/workflows/live-read.yml` (Run workflow), which signs in only as the test
Executive (or reads signed out) and presses nothing. No real money moves (R29): no order is placed on live from here. A charge happens only
when a real buyer presses Place order, and it goes through `QuickBooksPay::guardReal()` as before.

Run these once the release shows Live and byte-checked in `deliveries/cart-switchon-58.json`.

| # | live-read input | What it reads | Expected |
|---|---|---|---|
| 1 | `read: verify`, `pages: /qr/cart.php,/terms.php,/faq.php` | the cart signed out; the Terms; the FAQ (1280 and 390) | `/qr/cart.php`: the new cart (round 33's guest cart or empty cart, with Check out), never "Buying opens soon", no sideways scroll at 390. `/terms.php`: **v2026.2**, in effect today, with #cart right after #buying and "non-refundable once registered" (it publishes on the first look after the switch, so this read is itself that look). `/faq.php`: entries 0140-0180 under GO Codes and short links, none beginning "Coming with the new cart". |
| 2 | `read: verify`, `pages: /qr/cart.php?look=classic` | the old page | still there (the classic checkout) |
| 3 | `read: meta`, `table: cart_holds` | its columns | the table exists (made by the first sweep or place after the switch), with `kept_until` and `kept_key` |
| 4 | `read: rows`, `table: content_templates` | the newest rows | the Terms' template marked `update:v2026.2` and v2026.2 published. If it shows **held** instead, a ticket "Terms of Use v2026.2 is ready but held" is open: a person's unpublished edits blocked it, and the Content templates editor publishes it by hand (0142 §1) |
| 5 | `read: support` | the Support list | no new `cart-hold-*` or `legal-update-*` ticket (`cart-hold-sweep`, `cart-hold-close-*`, `cart-hold-settled-*`) |
| 6 | `read: report` | /api/report.php | no new fatal errors in the cart, CartHold, CartCheckout, CartMove or LegalTexts |

A member's Place order on live is the first real buyer's. It's not done from a session. If the CFO wants one end to end before buyers, it's a
person's check with a test account on QuickBooks' sandbox card (`testHere()`), never a real card.

**If any read is wrong:** send `cart-switchoff-58` (handoffs/58-switchon/wayback/: ON = false and the five FAQ entries as they were). Orders
already placed are still finished by the sweep and their buyers told once. v2026.2 of the Terms stays published once it is (a person republishes
v2026.1's words as v2026.3, R3c-2's way back).
