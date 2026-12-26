# #2372 R1, the money core: the build record (Builder R1, session_01CXLi5gc5NqXuyhHwawr1of, 2026-12-25)

Read with `handoffs/2372-cart-build.md` (the order, the rules, the ruled money design). R1's start record on #2372 is move 22587; it names
the interfaces below for R2 and R3.

## State
- Built on Sync 2026-12-25 14:45 UTC (re-checked against 16:10: the files R1 carries are unchanged on live).
- Release `cart-hold-r1-2372`: app/lib/CartHold.php, CartMove.php, CartHoldGoCodes.php (new); QuickBooksPay.php, QrIssue.php,
  Scheduler.php, staging-tables.php, app/scripts/pay_wait_tick.php (changed). Switched off on live: `CartHold::ON = false`, no page calls it.
- Test: `php tools/cart-tests/test_cart_hold.php <root>` (root = the live mirror's app/ with the zip over it; local MariaDB; the Intuit
  stand-in tools/cart-tests/qb-hold-standin.php in sandbox mode, reaching nobody): 63 passed, 0 failed.
- Handover: waits on two file clashes the zip check names (QrIssue.php with R3a-1's claim, staging-tables.php with #2529 r5a's), both
  holders asked. #2415 release 2 (PR #2944) is merged.
- Gates still to come: Release & QA's build gate, then Tier 4 from the CTO and the CFO, each on the zip's sha256.

## Live (2026-12-25 20:12 UTC)
- cart-hold-r1-2372-2 is live: PR #2959 merged (9f93b1d), zip sha256 99186420bfb08644d7af0a55cd8a0557c6d5e36f1f3c6d2dc2cb148480389dfc,
  Sync 20:12 UTC; all 8 files byte-identical on the mirror. Gates: Release & QA build Go (move 22704), Tier 4 Go from the CFO and the CTO.
  Switched off (CartHold::ON = false) until R3. R2 and R3a-1 rebase on this live copy.
- Last change before live: every failure CartHold can't settle opens a ticket (CartHold::ticketEvent, SupportIntake::receive('system', …));
  holdAnswer keeps Intuit's answer as the exception's previous. Ticket details carry order and charge ids only, never card data (the CFO).
- Open, minor (Release & QA): an order taxed with no taxable line is captured as "partial"; any later hold, even a declined one, blocks
  Undo; the sweep's 50 can fill with retries of an old invoice's void. Before ON (R3): the CTO's Dispatcher wake at window_until and the
  backoff for both voids.

## Rework r2: built (Builder R1 r2, session_01CXLi5iyMburNTsZTP9xTEf; start move 22651)
- Release `cart-hold-r1-2372-2` (releases/handover/cart-hold-r1-2372-2.zip and .json on PR #2959; the r1 pair removed). The same nine files.
  Built on Sync 19:01 UTC, and none of R1's files changed since 16:10.
- test_cart_hold: 88 passed, 0 failed, with a test for each of the nine fixes (the "fix N" lines). The stand-in now answers the accounting paths
  (query, customer, item, invoice with 8.6% on TAX lines, invoice/{id}, send, void, payment), refuse_capture and temp_capture, and PMT-6000 on a
  void of a captured charge (sandbox 43648). qb-probe: 81 passed, with the same 2 failures that need app/admin and app/ui.
- What changed for R3: place()'s bill must carry street, city, state, zip and the tax Review showed; it's 422 without the address and 409 when
  the tax differs. An adapter's price() may return `taxable` (default false) and `item` (its QuickBooks product). RELEASE_ALL is for a full
  void or timeout; RELEASE_WORDS only for a partial capture. cancel() is 409 while a capture was sent. CartMove::lock(pdo, holder) is the
  cart's lock row.
- Zip f89635b5 (after the gates on eef31571): the CFO's r2 Tier 4 fix (the kept lines' invoice carries their own tax as charged, invoiceFor's
  $taxCents, so the capture equals the figure pressed; a failed void of the replaced invoice is retried by the sweep, cart_holds.invoice_void);
  Release & QA's should-fixes (a 2xx with an unknown status on a capture or void is 503; place()'s authorization under the hold's lock).
  test_cart_hold 92 passed. Open, minor (Release & QA): Undo is refused after any later hold, even a declined one; tax on an order with no
  taxable line is only logged.
- The staging-tables.php clash with #2534: the zip check reads both OWN and MONEY as the file's top, so whichever lands second rebuilds
  (allow_pending support-site-share-2534, the session manager's 19:02).
- The CFO's point 3 is done here: a Payment on the invoice at capture (recordCardPayment, the captured amount). The CTO's Dispatcher wake and
  21603's backoff are still R3's, before ON.

## Rework r2: three No-gos on zip 05db0be8 (CFO, CTO, Release & QA move 22620); the next R1 session builds these
Source of the build tree: the zip on this branch (releases/handover/cart-hold-r1-2372.zip); rebuild every file on the newest sync first.
Claims are this session's until 20:15 UTC: re-claim under the new session (checkout.py claim … --release cart-hold-r1-2372-2).
1. Tax on the server (CFO 1): place() makes the order's QuickBooks invoice (QuickBooksPay::invoiceFor, AST from the billing address,
   taxable lines only: GO Codes TAX; plans, packs, domains NON; adapter price() returns 'taxable'), and refuses with old → new (409)
   when the page's `tax_cents` differs (cancelUnpaid voids the invoice). bill gains street/city/state/zip. The stand-in needs the
   accounting paths (query, customer, item, invoice, invoice/{id}, send, void): tax 8.6% on TAX lines.
2. Each line keeps its own tax (CFO 2): cart_hold_items.tax_cents, allotted from the invoice's tax over taxable lines only; capture
   = kept lines + their own tax (a removed $15.99 domain leaves the GO Code's $0.41). Test that case. On a partial capture, replace
   the invoice with one of the kept lines before the capture, and capture its total (never above held_cents).
3. A definite capture refusal (CTO; QA 3): on 402, readHold; AUTHORIZED → clear capture_sent, then void (fresh row); CAPTURED → captured;
   else keep. Test: a refused capture voids once and charges nothing.
4. PMT-6000 is "temporary" (CTO; sandbox 43648): holdAnswer treats it as 503 (read back, retry). Test it.
5. cancel() refuses while capture_sent = 1, with the reason (QA 1): never "cancelled" and then charged.
6. One order per cart (QA 2): place() takes cart_locks FOR UPDATE for the holder (CartMove's lock row) around locked() and the INSERT;
   undo() checks for a later order inside its locks.
7. A void on a partly captured charge refused in code, and tested (sandbox 43648: PMT-6000, capture stays).
8. Words (CFO 4): a full void or timeout says "The hold is released by your bank. It usually leaves your statement within 10 business
   days, but your bank decides."; "The rest of the hold…" only for a partial capture (RELEASE_WORDS vs a new RELEASE_ALL).
9. Should-fix: the sweep returns at once while CartHold::on() is false (QA 5); hold_unanswered wording for a wallet card; a merged
   domain's cart line put back as it was (keep the whole cart_plans row in the log).
Before ON (R3, its own Tier 4; not R1): a Payment on the order's invoice at capture (QuickBooksPay::recordCardPayment with the
captured amount; CFO 3) — cheap once item 1 makes the invoice, so do it in r2; the window's end on a Dispatcher wake at window_until
with pay_wait_tick as the fail-safe, and 21603's backoff for an unanswered void (CTO).

## The interfaces (R2 and R3 build on these)
- `CartHoldAdapter` (CartHold.php), one per line kind, registered with `CartHold::adapt(kind, adapter)`: `held()`, `price(pdo, line, holder)`
  → `['cents', 'note', 'waits']` (`waits` non-empty: not charged, not in the total), `confirm(pdo, item, hold)` and `status(...)` →
  `['state' => done|pending|failed, 'why']`, `cancel(...)` (nothing registered, no name held), `fulfil(...)` (after the one capture; takes the
  line out of the cart; a throw is retried by the sweep). R1 ships `go_code` (CartHoldGoCodes.php). Kind names CartMove uses: `plan`, `pack`,
  `oneoff`, `domain`, `go_code`.
- Order states (`cart_holds.state`, `CartHold::STATES`): held, confirming, captured, partial, voided, timed_out. Items: waiting, confirming,
  done, failed, removed, cancelled.
- `CartHold::place(pdo, uid, holder, lines, source, bill, key)`: lines `[{kind, ref, title, cents}]` as Review showed them (priced again;
  a change refuses, 409, old → new); source `['token']` or `['wallet' => card id]`; bill `['name', 'email', 'tax_cents']` (Review's tax).
  `step`, `removeFailed`, `keepTrying`, `cancel`, `view` (with `release`: the release words when they apply), `locked(holder)` (R3 greys
  Change, line edits, quantities and removals), `sweep` (on each place and in pay_wait_tick). `CartHold::$onSettled`: R3's emails, once per hold.
- `CartMove::accounts(pdo, uid, from)`, `plan(...)`, `move(pdo, uid, from, to, promo)` → `move_id, moved, stayed (why), merged (why),
  prices (old → new), promo (kept or why)`, `undo(pdo, uid, move_id)`. R3 switches acting-as through the one switcher (tv_acting) and reloads.

## Open, for the named owner
- Planning (Cart/Shop): which release builds the not-held kinds' `fulfil` adapters (a new plan paid by the order instead of Billing::start's
  own charge, packs on a paid plan, Pro month, Keep in 4K). Proposed: R2, beside its held ones (asked in 22587).
- The business billing email has no field: the owner's email is used (the ruled fallback). A field would be a Suggest a change to 0166 §6a.
- decisions/0098 §Collection still reads "Pay upon order approval, no holds"; its note of 2026-12-25 records the holds. The text change goes
  in its own docs PR (a handover PR carries only its pair, handoffs/ and tests).

## What the system learned
- A function-level claim doesn't stop the zip check's file-level block: two releases carrying one file wait on each other whatever functions
  they claim (zipcheck `in_flight`, #270). Parallel builds on one ticket (R1 with R3a-1) need the order of their shared files settled when
  they claim, not at the handover.
- A new table needs its class in app/lib/staging-tables.php in the same release (zip check R14); that file's top is often claimed whole.
- QuickBooksPay::httpRetry already tries each call twice on a 5xx, so "one resend" after no answer is four calls; a stand-in test that
  counts down "no answer" calls must count both.
- `TestAccounts::isTestUser` needs the `test_records` table to exist before it reads `users.is_test`; a test database without it makes every
  account read as real.
- Intuit's void is by the original Request-Id (txn-requests/{rid}/void), so a hold that got no answer can still be voided at the window's end
  without its charge id; and a hold whose capture was sent is never voided, only read back and finished (the one-capture rule).
