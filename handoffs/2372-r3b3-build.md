# #2372 R3b-3: the CFO's condition on R3b-1's tax round trip (build record, 2026-12-26)

Builder (R3b-1, continuing): session_01CXLi5gt7HUwboz2hVG8PAF. Plan: move 23399. Built on Sync 778876a (R3b-1 live as #892).

## Part (b), this release: cart-taxlimit-r3b3-2372
- `CartCheckout::place` counts the cart's orders that `CartHold::place` refused for the tax in the last 10 minutes (each made and voided a
  QuickBooks invoice). At 5 (`TAX_TRIES`), a press on a cart with a GO Code is refused before any invoice: "placing is paused for this cart.
  Try again in about 10 minutes. Nothing was held or charged." The page shows it through its existing error notice (a 400 from the
  endpoint's catch), with no page change. A cart with nothing taxed is never paused.
- FAQ 0160 says so. Tests: test_cart_checkout 58/0 (6 new; they fail on live's CartCheckout), test_cart_hold 92/0, test_cart_lines 85/0.

## Part (a), next: reusing the invoice (the CFO's preference)
CartHold::place keeps a tax-only invoice for 10 minutes instead of voiding it; a second press with the same lines, address and tax uses it,
and any change or the 10 minutes ending voids it (the sweep catches one left). R1's file, a money path: it waits for R3b-2's claim on
CartHold.php (until 21:33 UTC, or its release live), and needs the CTO's and CFO's Tier 4. The limit above stays as the backstop.

## What the system learned
- **A refusal the endpoint already catches needs no page change.** A RuntimeException from CartCheckout reaches the page's own error notice
  with its words, and the page resets the press's key, so a limit can ship in the library alone, without clashing with R3c-1's page patch.

## Part (a), built: cart-taxreuse-r3b3a-2372 (branch claude/2372-r3b3a, on top of (b))
- `CartHold::place`: the tax refusal keeps its order and invoice for `KEEP_S` (600 s), closed with nothing held, the invoice's tax and a
  fingerprint (`kept_key`: holder, card mode, lines, address, name, email). The next press with the same fingerprint and that tax re-opens the
  row under its own key and goes on with the same order and invoice. Any other press, or the sweep after `KEEP_S`, lets it go
  (`dropKept` → `Orders::cancelUnpaid`, which voids the invoice). `ensure()` adds `kept_until` and `kept_key` (information_schema guard).
- `CartCheckout::place`: the limit pauses only presses with the tax unknown (the CFO's note on #3029).
- Tests: test_cart_checkout 60/0, test_cart_hold 93/0 (R1's fix-1 test now expects the invoice kept, then the sweep's void), test_cart_lines 85/0.
- A kept order stays `pending` (unpaid) for up to 10 minutes before it's voided.

## Hand-off (session_01CXLi5gt7HUwboz2hVG8PAF stops here; the PM's order, 18:37 UTC)
PR #3029 now carries part (a) (it contains (b); the branch claude/2372-r3b3 was fast-forwarded to claude/2372-r3b3a). Its limit
pauses only presses with the tax unknown, so a press with the right tax always goes through: this answers Release & QA's No-go
on (b) (move 23418), and test_cart_checkout asserts it ("…but a press that brings the tax shown is never paused").
**The zip on it (e33bd1ba) is built on live 778876a and must not go as is:** R3b-2 (the emails, eb4dffb8, all gates Go) goes first
and also changes CartHold.php. My CartHold.php claim is released.

### Left for the next session (in order)
1. Once R3b-2 is live: refetch the mirror and claim `app/lib/CartHold.php::place,ensure,sweep,stepLocked` (change), plus
   `app/lib/CartCheckout.php::place` and FAQ 0160 (I still hold both; take them over with `--session` or ask the session manager).
2. Re-apply (a) to live's new CartHold.php. The diff is handoffs/2372-r3b3a/wip/app/lib/CartHold.php against live 778876a's copy:
   KEEP_S, the kept_until and kept_key columns in ensure(), the fingerprint and kept lookup before the transaction, the reuse branch
   inside it, the kept close in place of refuse() on the tax refusal, dropKept, and the sweep's first loop.
3. **The CTO's item (moves 23419 and 23420), a switch-on condition:** at window_max, stepLocked's unpriced branch sets
   `settled_told = 1` before close(), so a hold voided at the window's end sends no email. The buyer must get exactly one "released,
   nothing charged" email. Read R3b-2's settled()/onSettled on live first, then let that close reach settled() once. Test it in
   test_cart_hold (one email at window_max, never two).
4. Tests: test_cart_checkout (60/0 on 778876a), test_cart_hold (93/0), test_cart_lines (85/0), plus R3b-2's email test.
5. Rezip with release.json from handoffs/2372-r3b3a/wip (add the CTO's item to its changes), run map_check on
   handoffs/2372-r3b3a-map.json, preflight and zipcheck, and replace releases/handover/cart-taxreuse-r3b3a-2372.* on PR #3029.
6. Gates on the new sha: Release & QA's build gate, then the CTO's and CFO's Tier 4.
