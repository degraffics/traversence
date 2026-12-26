# #2372 R3a-2a: the cart page (build record, 2026-12-26)

Builder: session_01CXLi5m6jvHCnUDmReK3FF3. Moves on #2372: start 23277; split 23280; handover 23284; the PM's design fixes 23290;
map path 23306. Release `cart-page-r3a2a-2372`, zip sha256 f7e22407bc1e30a35526035f94be37298456780b2d13c6cb49218353281af5a1, PR #3014,
merged by release-send (f35449f64). Built on Sync 2026-12-26 14:37 UTC (65cf139: R1, R3a-1 #886 and R2 #887 live).

## State
- Gates on f7e22407: the build Go (Release & QA), and Tier 4 from the CTO and the CFO. The design approve is 23281, and the PM's
  check of the built page is 23290.
- Live: see #2372's release record and deliveries/cart-page-r3a2a-2372.json (byte-check on the next Sync).
- Claims are under release cart-page-r3a2a-2372 until they are returned at Live.

## What it does (each with its source)
- **The page:** round 33's cart (`#cart #issues #empty #saved`, guest `#gcart`), built in app/ui/cart-page.php:
  - `tv_cart_new(pdo, me)` decides which cart shows, and `tv_cart_page(pdo, me)` draws it.
  - website/qr/cart.php calls them first. It shows the new cart only while `CartHold::on()`, to a test account, or with
    `?look=new`. Everyone else, and `?look=classic`, gets today's page.
  - It reads `status.lines` (CartLines::lines). Its line actions are R3a-1's on /api/go-codes.php (line_save, line_unsave,
    line_qty, line_remove, line_undo, promo, unpromo).
  - Check out goes to `?look=classic#go-checkout` (or `#go-plans-card`) until R3a-2b.
  - A business's cart opens at `?for=listing:<id>` (Billing::canManage); Check out there is greyed with its reason.
- **The phone (390):** a fixed Check out bar, with room left under the list. A GO Code whose picture can't load shows an icon.
  The type is in people's words (Qr::TYPES).
- **CartPlans::tokensNeeded:** a domain group whose names were all registered elsewhere needs no token (R3a-1's note, the CTO).
- **Billing::renewHeld:** the released-renewal email says `CartHold::RELEASE_ALL` (the CFO's 23271). RELEASE_LINE is kept.
- **FAQ 0140:** one list per account, and Switch to a business's cart.

## Accepted differences from the drawings (the PM, 23290)
- The renewal lines have no dates.
- There's no "Yearly: 2 months free" link.
- Share shares the product's Shop or Create page.
- Undo shows only for a removal made on the page.
- Switch to a business's cart is `?for=` (tv_acting stays R3c's).
- The GO Code's colours aren't shown (they aren't in the line data).

## Tests
- tools/cart-tests/test_cart_lines.php: 67/67. It adds tokensNeeded and tv_cart_new (off, ?look=new, a test account,
  ?look=classic, on).
- tools/cart-adapter-tests/test_cart_adapters.php: 61/61. It adds the RELEASE_ALL email check.
- The e2e test: 13/13. test_cart_hold: 92/92. Each new check fails on live.
- The page was rendered with fixture lines at 1280 and 390 (handoffs/2372-r3a2a/*.png).

## For R3a-2b (the stepped checkout, next)
- Round 33's states:
  - member: `#billing #declined #shipping #shipaddr #review`
  - guest: `#guest #guest-err #gbilling #greview #gdone`
  - markup at about design/2372-cart/cart-mockup.html:460-660
- Extend app/ui/cart-page.php in place. Point `tvc-go`/`tvc-gob` at the new steps instead of `?look=classic`.
- The wallet comes from the `wallet` action (CartLines::wallet).
- Place order is R3b's. Its endpoint passes lines from `CartLines::lines()` (Release & QA's R3a-1 note), never a page's list.
- The map must be handoffs/2372-map.json. release-send lays over only that path, though preflight passes any.

## What the system learned
- **Preflight passed a map path that release-send refused (map/no-file).** release.json named handoffs/2372-r3a2a-map.json,
  and overlay_tests lays over only handoffs/<ticket>-map.json. Suggest: send.py's map_problems requires that name (move 23306).
- **The latest DesignGate record on a ticket is the one that counts.** A backend release's `notpage` (R2, 23268) would have let
  a page release through without its own approve. Suggest: a DesignGate record names its release or zip.
- **A mockup's tokens collide with site classes** (`.go` is both the mockup's button and go-codes.php's wrapper). Scope a new
  page's CSS under one root class.
- **The failure-is-a-ticket rule needs `--mirror`.** Without it, rules_check counts every old error_log in a changed file.
  Preflight passes the mirror.
