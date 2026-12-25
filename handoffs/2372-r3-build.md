# #2372 R3 (what people see): the build hand-off (2026-12-25)

From R3's first session (session_01CXLi5k9Di97XKCgHKqDY9d). Nothing was built or claimed. This file is the plan and what the
reads found, so the next session starts building straight away. Read `handoffs/2372-cart-build.md` first.

## Where R3 stands (moves on #2372)
- 22582: R3 started. 22583: the split was proposed. 22585: the PM approved it, as R3a, R3b, R3c, then the switch on.
- 22586: a backend gap was found in R3a. 22589: R3a was split again into R3a-1 and R3a-2, agreed by the Cart/Shop session
  (design owner). Nothing in round 33 is dropped: the item actions are Jason's first ask for #2372.
- The order, each in its own session and release:
  1. **R3a-1:** the cart-lines backend.
  2. **R3a-2:** the cart and stepped checkout pages, plus the guest flow.
  3. **R3b:** placing, the result states and the two emails.
  4. **R3c:** the business and change-of-customer states on R1's move API, the FAQ (22367) and the Terms of purchase.
  5. The switch on and the CTO's production read-back, once R3c is live.
- Who's who:
  - R1 (money core): session_01CXLi5gc5NqXuyhHwawr1of. It was asked on 2026-12-25 to post on #2372 its order states, an
    endpoint per buyer action (Place order, Keep trying and email me, Finish without it, Cancel order, remove the failed item),
    the move API's shape and the email fields.
  - R2 (adapters): session_01CXLi5iUE9kFn6JmUBU5D5u.
  - Design and Planning: the Cart/Shop session, session_01CXLi5heu59kLvKgXXmErQ8.
  - Session manager and PM: session_01CXLi5i9BvotZMgLbweXvpN.

## R3a-1: the cart-lines backend (the next session's build)
Live code read on the mirror: `sync-storage/qr/cart.php` (169 lines), `sync-app/lib/CartPlans.php` (142) and
`sync-storage/api/go-codes.php` (actions: status, create, fix, remove, promo, unpromo, checkout, pay, cancel, plan_add,
plan_remove, plans_pay, pro_month_add, refresh). It has none of what round 33's cart draws:
1. **Saved for later** (`#saved`, Move to cart, with a count in the header). There's no table and no action.
2. **Quantity −/+ on a pack.** `CartPlans::add` only stacks, with `ON DUPLICATE KEY ... LEAST(qty + VALUES(qty), 20)`.
   There's no way to set or lower it.
3. **Remove with Undo** (the "Patio Wi-Fi removed. Undo" line). `remove` and `plan_remove` delete the row. Undo covers adds and
   moves only (0154): a removed line is kept so it can come back, never money.
4. **Prices re-read, old → new** (`#issues`: "The price went from $4.95 to $5.95 a month since you added it"). `cart_plans`
   keeps no price at add.
5. **The domain re-check** (`#issues`: "Someone registered this domain while it was in your cart, so it's not in your total.
   Find another"). The cart read has no availability check. R2 owns Name.com (AccountDomains): agree the check's call with R2.
6. **One list and one subtotal per holder.** Today the GO Codes (QrIssue cart) and the plan lines (`CartPlans::groups`) are two
   lists with two totals. The sales-tax row reads "on GO Codes, from the billing address".
7. **The holder's wallet for the whole order** (Billing: Default, Expired with Update, A new card kept for the renewals). Only
   domains have `cart_card` today. This comes from R1's checkout, so take R1's names, never new ones.

Rules for it:
- Migrations as R34 says (guarded with `information_schema`, no `IF NOT EXISTS` inside `ALTER`; find the table's database
  first, `DataMove::GROUPS`). They must be safe twice.
- R1's move API moves these same lines. Agree the row shape with R1 before writing, and claim at function level
  (`checkout.py claim <path>::<fn>`).
- Tests go in `tools/cart-tests/` (R1 creates the folder), using the sandbox pattern of `tools/order-tests/qb-probe.php`.

## R3a-2: the pages (after R3a-1)
- Round 33's states:
  - member: `#cart #issues #empty #billing #declined #shipping #shipaddr #review`
  - guest: `#gcart #guest #guest-err #gbilling #greview #gdone`
- The mockup's markup for them is at about lines 236-660 of `design/2372-cart/cart-mockup.html`, and its CSS at lines 9-235.
- Build notes to apply: the editorial director's 22375 (three wording notes), the cognitive-load reviewer's 22376 (the domain
  line) and the content editor's 22378.
- Place order calls R1's endpoint. Shipping shows only when something is printed or made; otherwise it reads "Not needed" and
  is skipped.
- Pages follow R14, R17, R23, R24 and R30. Every money call goes through guardReal/testHere (R29).
- The design gate checks the built pages against the mockup at 1280 and 390.

## What the system learned
- A mockup's controls can carry behaviour that no release owns. Planning's split named the money core (R1), the adapters (R2)
  and the pages (R3), but not the cart's own line actions (save for later, set quantity, remove with Undo, price at add).
  A check could compare a mockup's buttons against the live API's actions at Planning. Suggest a change to 0184 §3's Planning
  stage: list each drawn control's backend action, or the release that builds it.
- Size a UI release by its drawn states and the backend they need, not by "what people see". Round 33's 33 states plus the
  missing line actions were three to four releases, not one.
