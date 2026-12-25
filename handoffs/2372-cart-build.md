# #2372 cart and checkout: the build hand-off (from the Cart/Shop session, 2026-12-25)

This hand-off is for the three Build sessions of #2372. Read it, then CLAUDE.md, the builder playbook and decisions/0154's note.
The design is round 33 of `design/2372-cart/cart-mockup.html` (about 35 states, linked from its top strip), and it's approved:
all nine design reviewers passed it (moves 22359-22380 for the change of customer; 20935 for the earlier rounds). The PM's
Planning Go is recorded on #2372. Jason's go for Build is move 22405, in his own words: "Build waits for your go: GO".
Don't ask him again (R0). His ~14:50 UTC ruling: all the work runs at once, not one release after another.

## Order and rules
- R1, R2 and R3 are built at the same time, each in its own session. Claim at function level (`checkout.py claim <path>::<fn>`).
  R1's handover waits until #2415 release 2 (the void-after-partial-capture probe step, PR #2944) is live.
  R2's and R3's handovers wait until R1 is live. R2 and R3 build on R1's interfaces as set out below.
- The gates on each release: Release & QA's build gate, and Tier 4 from the CTO (session_01CXLi5hT79qEYe9Kewj454P) and the CFO
  (session_01CXLi5kBbLr8WzVJkKrC5iu), because money moves. They're recorded as `queue.py record 2372 decision --gate build|tier4
  --verdict go --sha <zip sha256>`. Hand over on a claude/ PR as releases/handover/<stem>.zip and .json. release-send.yml merges it.
  Never run send.py yourself, and never merge a release PR.
- Every charge, capture, void or wallet write goes through `QuickBooksPay::guardReal()` / `testHere()` (R29). Tests use the
  sandbox stand-in pattern of tools/order-tests/qb-probe.php (a local PHP server for Intuit, its own MariaDB database).
- Tell the session manager (session_01CXLi5i9BvotZMgLbweXvpN) when you start, when a release is live, and when something blocks you.

## The money design (it's ruled; don't reopen it)
- **One holder per cart, one account per checkout, one card and one order** (Jason 20812, 20854; the 0154 note).
- **One authorization for the order's full amount** (capture:false), **captured once**: in full, or for the rest after the buyer
  removes a failed item. Otherwise it's voided. The amount must be final before capture, since a second capture is refused (sandbox
  43369: 400 PMT-4000). Never void a partly captured charge: the issuer releases the remainder (the CTO's 22321, the CFO's
  22322-22325, Intuit's answer 22335). 21614's per-item fallback is dropped.
- **Held items:** any item that needs confirming is held. That's domains, plus plan and pack renewals (20880, 20895).
  Nothing starts until the capture.
- **The window:** 2 minutes. The system extends it by itself, up to 10 minutes at most (20865, 20898), and the limit is never shown.
  The buyer gets "Keep trying and email me". When time's up, the hold is voided, nothing is charged, everything stays in the cart,
  and the name isn't held. A failed item is never charged. A transaction never waits on a person (21597), and a registration
  can't be processed if it's declined (21611). The no-person system paths are the CFO's 21601-21603, agreed by the CTO.
- **Release wording, on every release line** (#partial's remainder, #timeout, #cancelled, #regfail, #emailnone, the renewal
  emails, 21603's lapse): "The rest of the hold is released by your bank. It usually leaves your statement within 10 business
  days, but your bank decides." Never "at once" (22335, 22336).
- **The void fee** is unconfirmed. It doesn't block. Reports read the actual fees from deposits, and a fee with no sale opens a
  ticket by code (22324).

## Change of customer at checkout (Jason 2026-12-25; mockup #switchacct, #switched, #switchreview, #switchfree, #undone)
- Change on the Customer step lists only the person's own accounts that they can pay for (0055, `Billing::canManage`; 20727).
  It never lists a Steward or Admin context.
- "Check out as <account>" switches acting-as through the one switcher (`tv_acting`, context-switcher.php; ADR 22350, CTO).
  Then the cart reloads.
- What can move, per item kind (ADR 22350):
  - Plans have a kind, user or listing (`CartPlans::add` refuses across kinds).
  - The QR plan and a Pro month are for a person only.
  - Storage and AI packs go to any account, with that account's plan. They're prorated to its period: Dec 24 to Jan 9 on $5.95
    is $3.07, and Review shows the prorated amount and the renewal date. On Free or a trial they show "Waits for a plan", with
    Add a plan, are not charged and are not in the total (CFO).
  - Domains go to any account. The registrant becomes that account and is shown before Place order. The WHOIS privacy setting
    is kept, and Undo reverts it before anything is registered (privacy).
  - GO Codes for a business need 20740 point 7 (a business's GO Code order in QrIssue, through guardReal) in R1.
    Without it, GO Codes stay in the person's cart.
- The move, all in one transaction (CTO):
  - Both carts are locked in holder-id order, and canManage is re-checked on both inside it.
  - Prices are read again, and old → new is shown for any that change.
  - It gets a move id, with a compare-and-set Undo.
  - A duplicate domain becomes one line ("so we won't add it twice").
  - A second plan of the same kind is refused and stays put with its packs.
  - Ineligible rows stay, with their reason.
  - An account with nothing that can move is listed greyed: "Nothing in this cart can move here" plus the reason.
- Money (CFO): the new account's wallet, billing address and tax address apply. A promo is re-checked: it stays if valid, else
  it's dropped with a line saying why, never silently. No order exists before Place order. The receipt goes to the business's
  billing email (owner fallback), and the email goes to the person and the billing email.
- The locks (CTO): from Place order on, grey out Change, line edits, quantities, More time from another context, and removals
  other than the failed-item prompt. Undo is refused once the order is placed, with the reason. The order is bound to its
  holder at Place order.
- After a business's order, offer "Check out Personal Plus next" when the person's own cart still has items (member advocate).

## The three releases
- **R1, the money core (switched off on the live site until R3):**
  - the one-order hold, capture and void through guardReal/testHere
  - the window and its retries
  - the change-customer move, with Undo and the locks
  - 20740 point 7
  - test_cart_hold (every path: full capture, partial capture, void on cancel, void on timeout, a declined card, network
    error or no answer, a move and its Undo, a duplicate domain, a refused plan, the promo re-check)
  Interfaces R2 and R3 build on (R1 names them in its first record on #2372):
  - an item-adapter contract per held kind (confirm, cancel, status)
  - the order states (held, confirming, captured, partial, voided, timed out)
  - the move API (eligibility per account, then move, then undo)
- **R2, the adapters:**
  - domains through Name.com (AccountDomains), with the registrant and the WHOIS privacy setting
  - held plan and pack renewals
  - prorated packs, and "Waits for a plan"
  - each adapter's tests against R1's contract
- **R3, what people see:**
  - the cart and the stepped checkout (Customer, Billing, Shipping, Review), the result states and the two emails (each item's
    direct link to where it's used), as round 33 draws them, at 1280 and 390
  - the FAQ entries (R16; the content editor's wording in 22367 for changing the customer)
  - the Terms of purchase update
  - then the switch on, and the first live orders read back as the production check (CTO)
  The cart page today is website/qr/cart.php (`CartPlans::groups/add/remove/pay`); the Shop is website/shop/.

## Where the records are
- #2372's thread: Planning (ADR 20827; CTO 21576; CFO 21569, 21580-21589); design rounds 1-33; the build notes from every review.
- #2415: the sandbox probe. Its results are 43369, refused 42838; release 2 is PR #2944.
- decisions/0154's note (one holder), and decisions/0098's note of 2026-12-25 (QuickBooks' holds).

## What the system learned
- A handover PR carries only its pair, handoffs/ and tools/<area>-tests/. A decision note for the same work goes in its own PR.
- `queue.py` reads the exported queue: after a stage move, dispatch gauge-requests.yml before claiming.
- live-read verify prints only counts. To read a record: read=rows, table=control_ticket_sessions, order_id=<id>, to_log=true.
- The site's .env loader keeps the first value per name.
