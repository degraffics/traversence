# Support #58 (Work #2372): the cart's switch-on (build record)

Builder (switch-on): session_01CXLi5jvy1ohgSPRfe8jafQ. Plan: handoffs/2372-r3-build.md item 5. Built on Sync a3be618 (2026-12-29 23:17 UTC).

## The six conditions, on the live mirror (support moves 490, 491, and this build's record)
1. The CFO's tax invoice (R3b-3, #895): met. CartHold::KEEP_S and kept_key reuse, plus CartCheckout::TAX_TRIES and reuse_only.
2. The CTO's window_max email (23419/23420, in #895): met. stepLocked's unpriced branch closes through close() and settled(), once.
3. Release & QA's R3a-1 item: met. CartCheckout::quote takes CartLines::lines; place() passes only those lines to CartHold::place.
4. The Terms' v2026.2 by code on CartHold::on() (R3c-2): met. #897 is live and byte-checked (LegalTexts.php 758c000c…, legal-seed.php 8c0dc39f…).
5. The top-bar cart icon and /qr/cart.php: met. header.php shows #tv-cart to everyone (not gated, so no change); tv_cart_new is true on on().
6. The guest path (R3a-2b): met. cart-page.php has #guest…#gdone, with QrIssue::checkout and payCard through guardReal.

## The release: cart-switchon-58 (zip sha256 9551cd5f3b20252e57dc5a86ae54174883b6e3e1b9443f16d5d6fc6454297725)
- CartHold::ON = true.
- CartHold::sweep used to return at once whenever the switch was off. Now it returns at once only when the switch is off and cart_holds was
  never made. So the way back never leaves an order placed while the switch was on held on a buyer's card.
- FAQ 0140-0180: "Coming with the new cart" is removed. 0150's "Until placing is switched on…" is removed.
- Tests: the new tools/cart-tests/test_cart_switchon.php 21/0 (it runs the way back itself, 9/0). hold 92/0, checkout 63/0, lines 85/0,
  emails 42/0, move_page 33/0. The way back's tree passes all five too. The existing tests' switched-off checks now follow CartHold::ON.
- Way back: cart-switchoff-58, in handoffs/58-switchon/wayback/ (ON = false and the five FAQ entries as live has them).
- The CTO's production read-back: handoffs/58-switchon-readback.md (live-read.yml only, test accounts, no real money).

## What the system learned
- A switch that gates the sweep strands what was placed while it was on. Gate a backstop on its table being there, not on the switch.
- checkout.py reads a class constant change as the file's "(top)": claim `path::(top),<const>`, or zipcheck blocks it.

## Waits on the sweep release (2026-12-30 ~02:00 UTC)
The CTO gave Tier 4 No-go on 9551cd5f (support move 534). Two of the CTO's conditions from 22613 aren't built yet: a wake at window_until (or a
fast sweep), and voids retried on the 21603 backoff. A fresh builder builds those as their own CartHold release first. Then cart-switchon-58 is
rebuilt on top, from handoffs/58-switchon/wip (re-apply ON = true and the sweep's first line to the new CartHold.php, then re-run
test_cart_switchon). PR #3035 stays open. My claims are returned.

## Rebuilt on #898 (2026-12-30 ~14:40 UTC; builder session_01CXLi5hQzejAarYPsTXUcFZ)
cart-sweep-58 went live as #898, byte-checked, Sync bfd14ef. The rebuild starts from that live CartHold.php. It sets ON = true and makes
the sweep's first line run while cart_holds exists. It adds the CTO's ruling of move 545: `SWEEP_BUDGET_S` = 20 s, measured in real time.
Once that time is spent, a run starts no further order, and the rest wait for the next minute's cart_hold_tick. FAQ 0140, 0150, 0170 and
0180 are as before. 0160 now comes from live, so it keeps #898's sentence, with "Coming…" removed. The way back keeps the budget and sets
ON = false. Its 0160 is live's.
New zip sha256 02a4b87b6801f6fb9ad2ddd2fa890951cde37336ac987350986e8f1701d7ac81. Tests pass on the release and on the way back (release.json's evidence).
test_cart_sweep's budget section uses the stand-in's new `slow_ms` setting (qb-hold-standin.php).

### What the system learned
- A sweep's budget can't be tested against the test's clock (CartHold::$now): it reads real time. A slow stand-in plus a short budget
  ($sweepBudgetS) tests it in seconds.
- The cart tests need website/ in the mirror. Without it, test_cart_checkout and move_page fail on live as it is too.
