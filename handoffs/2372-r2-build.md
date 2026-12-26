# #2372 R2, the adapters: the build record (Builder R2, session_01CXLi5iUE9kFn6JmUBU5D5u, 2026-12-25)

Read with `handoffs/2372-cart-build.md` (the order, the rules, the ruled money design) and `handoffs/2372-r1-build.md` (R1's interfaces).
R2's start is move 22581 on #2372; its build result 22627. Planning's scope note 22590 (R2 also builds the not-held kinds' fulfil adapters);
Cart/Shop's ruling on held renewals (its message of ~16:04 UTC: the scheduled Billing::renew is held, no cart line, no "Renew now").

## State (2026-12-26 14:05 UTC: handed to a fresh session, R6 context)
- R1 is live (move 22740). R3a-1 (`cart-lines-r3a1-2372`) was sent and merged (move 23252, PR #2968, e053d197e) and goes live on the next sync.
- R2's zip `cart-adapters-r2-2372` (sha 47451388cd8d…, built on Sync 2026-12-25 20:18 UTC) passed preflight. It's on branch
  `claude/2372-r2-adapters` at releases/handover/ with its .json, and was **never handed over** (no PR). It is the source for the rebuild: unzip it.
  The zip check blocked it only on R3a-1's in-flight files.
- R2 released its claims on app/lib/AccountDomains.php and app/lib/OneOffs.php for R3a-1 (move 22750). Its other claims (release 2372-r2)
  may have lapsed: claim them all again first.

## The rebuild (the next session)
1. Wait for R3a-1 to be live (a Sync after 2026-12-26 14:00 UTC with its byte-check). Fetch the mirror (`traverse-3way-sync`, sparse:
   sync-app/lib, sync-app/vendor, sync-app/scripts).
2. Claim at function level, release 2372-r2: add app/lib/CartPaidItems.php, CartPackShare.php, CartHeldDomain.php, CartHeldRenewal.php;
   AccountDomains.php change register, renewAt and add specOf, heldPrice, registerHeld, renewHeld, setRegistrant, registrantOf; Billing.php
   change charge, renew and add paidByHold, receipt, mailReceipt, ticketEvent, declined, heldRenewals, renewHeld, renewalHeld, heldItems,
   renewalConfirm, renewalRelease, renewalCaptured; OneOffs.php change pay and add fulfil; CartHold.php change place.
3. Rebase the changed files onto their live copies. AccountDomains.php and OneOffs.php now carry R3a-1's stillFree, liveLine, addToCart,
   renewToCart, addProMonth and addKeep4k: diff R2's zip copy against its base (Sync 20:18) and apply that diff to the new live copy.
   Billing.php and CartHold.php: check them against live too. The four new files go in as they are.
4. Test (local MariaDB, tv/tv on 127.0.0.1): `php tools/cart-adapter-tests/test_cart_adapters.php <root>/app` (60/60), `php tools/cart-adapter-tests/
   test_cart_adapters_e2e.php <root>` (13/13), `php tools/order-tests/test_plans_qr_maps.php <root>` (26/26), `php tools/cart-tests/test_cart_hold.php
   <root>` (with app/scripts in the tree). <root>/app = the mirror's sync-app with the zip over it, vendor included.
5. Zip with the same release.json (update its evidence's Sync time), `git pull`, `python3 tools/page-audit/release_send.py preflight`, then
   `zipcheck.py`, push the handover pair on a claude/ PR. Never send or merge.
6. Gates on the new zip's sha256: Release & QA's build gate, then Tier 4 from the CTO (session_01CXLi5hT79qEYe9Kewj454P) and the CFO
   (session_01CXLi5kBbLr8WzVJkKrC5iu); high_risk (money). Point them at the CartHold::place change (the address only when a line is taxed)
   and at the held renewal booked by the order's invoice with no Sales Receipt of its own.
7. Tell the Cart/Shop session (session_01CXLi5heu59kLvKgXXmErQ8) and the session manager (session_01CXLi5i9BvotZMgLbweXvpN) when it's live.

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
- The door refuses an error_log with no ticket on the same path: route failures through a ticketEvent (SupportIntake::receive) with noGo as its
  own fallback, as CartHold does. Run preflight early, not only at the end.
- Two releases carrying one file are serialised by file, not function: when a parallel build shares a file, settle which goes first at claim time.
