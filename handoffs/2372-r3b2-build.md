# #2372 R3b-2: the two order emails (build record, 2026-12-26)

Builder (R3b-2): session_01CXLi5iYW8oAwavi8AT4P9c. Start move 23361. Release `cart-emails-r3b2-2372`. Built on Sync 2026-12-26 16:26 UTC (03e8bdb),
in parallel with R3b-1 (session_01CXLi5hmSDwsL9xmyshff7P, PR #3023). No file is shared with R3b-1. Zip only after R3b-1 is live and byte-checked:
then rebuild each file from the newest live copy and fetch again before zipping (R10).

## Scope (claims until 21:33 UTC)
- **app/lib/CartHoldEmails.php (new):** sets `CartHold::$onSettled`. Once per hold, `settled()` sends the result.
  - **captured or partial: #emailok, "You're all set · Order <no>".** It says what was charged, the card and the time (in the buyer's zone from
    their quiet-hours setting, else the site's, labelled: R27). Each item has its direct link (round 26): a plan → Plans, a storage pack → the
    Gallery, a GO Code → its Manage GO Codes link, a domain → its Domains tab. Then the receipt and See your order. A partial names what wasn't
    bought and says `CartHold::RELEASE_WORDS`.
  - **voided or timed out: #emailnone, "Nothing was charged; your cart is waiting · Order <no>".** It says `CartHold::RELEASE_ALL` (the CFO's
    22612 point 4 and 23271), and only when a hold was made (charge_id, as CartHold::view). Then Back to my cart, and Find another name when a
    domain was in it.
  - **No email after the buyer's own Cancel order** (the page says it at once; matched on CartHold::cancel's words, pinned by the test), and
    **none for a plan or pack renewal**: Billing::renewHeld sends its own receipt and release email.
  - **To the buyer and the order's billing email** (a business's, or the owner fallback), once each. The site's own Mailer, as ORDERS (R36).
    Staging keeps it; a test account's address is held ("held: test account"). Each send is an order event; a failed one throws, and
    CartHold::settled opens the ticket.
  - **The receipt adds up or isn't sent** (the PM's design check): it comes from the order's own kept lines and their tax, and it must equal
    captured_cents, or compose() refuses (nothing emailed, CartHold opens the ticket). The renders use the cart's own figures ($32.27).
- **app/lib/CartHold.php (two loads; the CTO's Tier 4):**
  - `settled()` loads CartHoldEmails.php before it marks `settled_told`. A hold that settled with no handler was marked told and its email lost
    for good. A GO-Code-only timeout or cancel never calls an adapter, so builtIn can't be relied on to have loaded it.
  - **Found:** `builtIn()` now loads R2's adapters (CartPaidItems, CartHeldDomain, CartHeldRenewal). An adapter registered before is kept.
    pay_wait_tick's sweep loaded none of them. So a domain's order its buyer left threw in step() ("That item can't be checked out here yet")
    before the timeout check, was never voided, and opened a ticket on every sweep.
- **The FAQ 080/0170** (R16): what emails come after Place order.
- **tools/cart-tests/test_cart_emails.php:** 39 passed, 0 failed. It uses test_cart_hold's stand-in and setup. `RENDER_DIR=<folder>` writes
  round 33's order as HTML and text.
- **The map:** handoffs/2372-r3b2-map.json. map_check is Go with a draft zip.
- The written files are in handoffs/2372-r3b2/wip/ at their zip paths. CartHold.diff is against 03e8bdb.

## Tests on the mirror with this release over it
- test_cart_emails 39/39; test_cart_hold 92/0; test_cart_lines 85/0; test_cart_adapters 61/61; test_cart_adapters_e2e 13/0.
- Every file `php -l` clean, and written for PHP 8.0 (R37).

## Renders (handoffs/2372-r3b2/email{ok,none}-{1280,390}.png; no sideways scroll at 390). Differences from round 33
1. **The release words:** RELEASE_ALL ("The hold is released by your bank. It usually leaves your statement within 10 business days, but your bank
   decides."), not the drawing's "Your bank releases it; …". The CFO's ruling came after round 33.
2. **The receipt is in the email**, line by line with the tax and the total, not "attached": Mailer sends no attachments. QuickBooks' own invoice
   email is separate.
3. **No renewal dates** ("It renews Jan 24 at $10.90/month on Visa ··4242"): a hold item has no `renews` (as on R3b-1's page).
4. **A GO Code has one link,** Open your GO Codes (Manage GO Codes, where the download is), not "Open Garage sale · Download it to print".
5. **Storage has its own line,** "+50 GB storage is added: your Gallery has more room." with Open your Gallery. The drawing folds it into the plan's line.
6. **The order number is the site's own** (Orders::no, "10482"; "S-3" in the sandbox), not "TRV-10482".
7. **The time carries its date** ("7:19 AM MST on Dec 24").
8. **A footer** with support@traversence.com, and a business's emails ("Brew House's order is confirmed"), which round 33 doesn't draw.
9. **See your order** goes to /qr/cart.php?order=<hold id> (&for=listing:<id> for a business). This needs R3b-1's page to open a settled order by
   id. R3b-1's builder agreed (17:45 UTC) and wrote it into handoffs/2372-r3b-build.md for the next R3b-1 session: ?order=<id> goes into cfg
   `hold` when CartHold::view allows this person. Built in R3b-1's handover (PR #3023, session_01CXLi5gt7HUwboz2hVG8PAF, 17:57 UTC). Before the
   zip, check that it's live; if it isn't, the link points to the cart until it is. R3b-2 keeps every public CartHold signature R3b-1 uses.

## Left (in order)
1. R3b-1 live and byte-checked. Then rebuild CartHold.php on the newest live copy, run the five suites again, map_check with the zip, `git pull`
   and `release_send.py preflight`. Hand over as releases/handover/cart-emails-r3b2-2372.zip/.json (ticket 2372, high_risk true).
2. The session manager has the renders. Gates through them: Release & QA's build gate, then Tier 4 from the CTO (CartHold.php) and the CFO (the
   release words, the receipt).

## What the system learned
- **A once-only flag set before its handler is known loses the event.** CartHold::settled sets settled_told whether or not $onSettled is
  callable. A hook a later release fills must be loaded where it fires, not left to callers' includes.
- **Lazy-registered adapters must be loaded by the registry, not by each caller.** The sweep (a cron script) loaded no R2 adapter, and every page
  that did loaded them by hand. A test can only see this by asking `CartHold::has()` before any file loads them.
