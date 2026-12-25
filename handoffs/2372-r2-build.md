# #2372 R2, the adapters: the build record (Builder R2, session_01CXLi5iUE9kFn6JmUBU5D5u, 2026-12-25)

Read with `handoffs/2372-cart-build.md` (the order, the rules, the ruled money design) and `handoffs/2372-r1-build.md` (R1's interfaces).
R2's start is move 22581 on #2372; its build result 22627. Planning's scope note 22590 (R2 also builds the not-held kinds' fulfil adapters);
Cart/Shop's ruling on held renewals (its message of ~16:04 UTC: the scheduled Billing::renew is held, no cart line, no "Renew now").

## State
- Built on Sync 2026-12-25 20:18 UTC (R1 live, move 22740). Release `cart-adapters-r2-2372` handed over as releases/handover/
  cart-adapters-r2-2372.zip and .json on branch `claude/2372-r2-adapters`; its sha256 is in the handover record on #2372.
- Release files: app/lib/CartPaidItems.php, CartPackShare.php, CartHeldDomain.php, CartHeldRenewal.php (new); Billing.php, OneOffs.php,
  AccountDomains.php, CartHold.php (changed; CartHold::place only: the billing address asked for only when a line is taxed, since a scheduled
  renewal has none and R1's sessions were inactive). All claimed at function level (`checkout.py`, release 2372-r2).
- R3a-1 (session_01CXLi5kkNZwXmshVyL7G3MP) also changes AccountDomains (stillFree, liveLine, addToCart, renewToCart): it rebases on this.
- Gates: Release & QA's build gate, then Tier 4 from the CTO (session_01CXLi5hT79qEYe9Kewj454P) and the CFO
  (session_01CXLi5kBbLr8WzVJkKrC5iu), each on the zip's sha256. high_risk: true (money). release-send merges; never send or merge.

## What R2 does
- Adapters on R1's `CartHoldAdapter`, registered by kind and by item (CartHold looks the item up first): `plan` (and each paid plan key),
  `pack` (each add-on), `oneoff` (pro_month, keep_4k), `domain` (domain_purchase, domain_renewal), `plan_renewal` (pack_renewal: packs ride
  with their plan's one hold). A place line's `ref` is the cart_plans id, a domain's the domain_cart id, a renewal's its subscription_charges row.
- Not held (CartPaidItems): fulfil runs Billing's own start / changePlan / addAddon inside `Billing::paidByHold($hold, fn)`, which records each
  charge as paid by the captured hold (charge_id = the hold's, receipt_id `hold-<id>`): no second card call, no receipt of its own. A new plan
  renews on the hold's wallet card (`cart_holds.card_id`). One-offs share `OneOffs::fulfil` with `OneOffs::pay` (extracted, unchanged behaviour).
- Packs (CartPackShare::price): on a paid plan prorated with `Billing::previewAddon` (Dec 24 to Jan 9 on $5.95 = $3.07), renewing with it; with
  a plan for that account in the same cart, a full period from today; on Free or a trial "Waits for a plan" (cents 0, left out by CartHold).
- Domains (CartHeldDomain, held): confirm registers (or renews) at Name.com before the capture, key `tv-hold-<hold>-<domain>` (a retry is the
  same registration); a refusal is failed with Name.com's words, no answer is pending; a price above the held amount fails, nothing registered.
  Review's note names the registrant (the business for a listing) and the WHOIS privacy setting. CartMoveAware: `moved` sets the registrant to
  the new account (privacy kept), `unmoved` restores it. `cancel` after a done item records Needs attention on the domain (R1 calls cancel on
  every held item at a timeout or cancel).
- AccountDomains: `register` takes the WHOIS privacy setting from the line (default on) and an idempotency key; `renewAt` a key; new `specOf`,
  `heldPrice`, `registerHeld`, `renewHeld`, `setRegistrant`, `registrantOf`; mock `DOMAINS_MOCK_SLOW` for the no-answer path.
- The scheduled renewal (Billing::renew → renewHeld, only when `CartHold::on()`): the plan and its packs held on the plan's wallet card through
  `CartHold::place(..., ['wallet' => id], ...)`, `renewalConfirm` extends the period, the capture runs `renewalCaptured` (booked by the order's QuickBooks invoice and
  card payment, so no Sales Receipt of its own; the email then); released = `renewalRelease` puts the period back, Needs attention on the order and the "Released" email with
  `Billing::RELEASE_LINE`; a decline (402) follows RETRY_DAYS (`declined`, the old branch extracted); no answer returns retry. Off: as before.

## Tests
- `php tools/cart-adapter-tests/test_cart_adapters.php <app>` (live lib + R2; stub contract if CartHold isn't there): 60/60.
- `php tools/cart-adapter-tests/test_cart_adapters_e2e.php <root>` (needs R1's tools/cart-tests/qb-hold-standin.php on main): 13/13 —
  one hold for a domain and a prorated pack captured once, a refused domain removed and the rest captured (partial), the held renewal on the
  wallet card, switched off = charged as before, every money call to the stand-in only.
- `tools/order-tests/test_plans_qr_maps.php`: 26/26. R1's test_cart_hold on live + R2: 91 passed (its one failure reads app/scripts, not in the sparse tree).
- Not run: `tools/domains-tests/domains.php` needs app/migrations/2027-03-10_account_domains_wallet.sql, which the mirror doesn't carry.

## What the system learned
- R1's lookup is by item first, then kind: register both, or a line from R3 that names the item misses its adapter.
- Billing::charge's early return on a paid req_key, and a static "paid by" context, let every existing Billing path run under an order's one
  capture without a second charge: reuse beats a parallel no-charge copy of start/changePlan/addAddon.
- A blobless sparse clone of the mirror fetches a blob per file on `git grep`/`ls-tree -l`: use `git ls-tree --name-only`, and `gc.auto 0`.
- The mirror carries no app/migrations: a test needing a migration's schema writes its tables from the code's columns.
- R1's live place() asks for a billing address and the page's tax on every order; a saved-card order with no person (the renewal) needs the
  address only when something is taxed. A contract change found by running the real class, not the stub: test against the live class early.
- CartHold books an order by its QuickBooks invoice and card payment; anything paid through a hold must not write its own Sales Receipt.
