# #2372 R3a-2b: the stepped checkout (build record, 2026-12-26)

Builder: session_01CXLi5hDBzZyKB1BMmYAQQx. Moves on #2372: start 23322; handover 23331; the PM's design Go 23332; Tier 4 CTO 23333,
CFO 23334; build Go (Release & QA) 23335; merged by release-send 23337. Release `cart-checkout-r3a2b-2372`, zip sha256
ecca9d5418f8b02938868ba3f102f9a65f0539b84763e88398abf5934c515bff, PR #3020 (7353ac03e). Built on Sync 2026-12-26 15:33 UTC (52b0d89).

## State
- Merged; live on the next Sync (its byte-check is the session manager's). Claims return at Live.

## What it does (each with its source)
- **Checkout on the cart page** (app/ui/cart-page.php, round 33): Check out opens the steps on the address bar (#customer #billing
  #shipping #review #done), with ×/Esc back to the cart, the stepper (Shipping "Not needed" when skipped), the done lines, the summary
  (at 390: Show order summary and a fixed bar "Step N of 4 · total").
- **Member Billing:** the wallet (`wallet` action, CartLines::wallet), an expired card greyed with Update, A new card with its fields;
  "Billed to" from `CartLines::billTo` (the newest order with an address; own cart only), asked only when GO Codes are in the order.
- **Shipping:** only when a line has `ships` (none sold today).
- **Member Review:** the lines and notes, the tax "from your billing address", the total "+ tax", the hold words; **Place order greyed**
  (R3b's) with "pay on today's checkout".
- **Guest:** email → card and address → `checkout` (today's QrIssue order; its invoice gives the tax) → Place order (Go.tokenize, then
  `pay`) → Done. Leaving unpaid cancels the order (cancelMine).
- **Fix:** R3a-2a's promo line (`#tvc-codem`) was `data-tv-status`; tv-ask.js replaced it at load and paint() threw on live.
- FAQ 0150.

## For R3b (Place order for members)
- Hook the member's Place order where `next()` says `LATER` in cart-page.php; take the buyer's choice from `TvCart.choice()` (pick
  `wallet:<id>` or `new` with its card fields to tokenize, the bill address, the shipping). On a decline call `TvCart.declined(label)`.
- Review shows no tax amount for members: place()'s `tax_cents` must come from a server quote (the invoice), then Review shows it.
  Show quote()'s notes there (registrant, WHOIS privacy, Waits for a plan; R2's note).
- The endpoint takes its lines from CartLines::lines() (Release & QA's R3a-1 note).

## Tests
- tools/cart-tests/test_cart_lines.php 85/85 on live + zip (2 new section checks fail on live). Rendered every state at 1280 and 390
  with fixtures (handoffs/2372-r3a2b/*.png); buttons pressed in the rendered page, QB mock.

## What the system learned
- **An SVG `<symbol id>` shares the document's id space.** An icon named `tvc-card` hid the card fields' `#tvc-card`, and `tvc-lock`
  would have broken the cart's lock notice. The test now checks every `id="tvc-…"` appears once. Suggest: zipcheck or the page probe
  flags duplicate ids in a changed page.
- **`data-tv-status` is for server-drawn lines only.** tv-ask.js replaces such an element with its notice box at load, so a script that
  writes into it later gets null. R3a-2a's harness didn't load tv-ask.js, so it never saw it. Render with the site's own scripts.
- **A guest's tax is the order's, not an estimate:** making today's order at Continue gives Review the invoice's real figure; going
  back cancels and remakes it.
