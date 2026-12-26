# #2372 R3a-1: the cart-lines backend (build record, 2026-12-25)

Builder: session_01CXLi5kkNZwXmshVyL7G3MP. Start: move 22593. QrIssue.php claims released for R1's handover: move 22611.
Built on the live mirror (Sync 2026-12-25 14:45 UTC), with R1's zip (`releases/handover/cart-hold-r1-2372.zip`, PR #2959) laid
under it for app/lib/QrIssue.php.

## State
- **Live:** release #886 (`cart-lines-r3a1-2372-2`), byte-checked, Sync 2026-12-26 14:21 UTC. Claims are returned.
- **Gates on sha 40641cfd:** Release & QA's build Go, from another session, and Tier 4 from the CTO and the CFO.
- **The first send, #885 (PR #2968, sha 87c86311), withdrew itself on staging** at "Migrations only add". The migration's comment
  "(its change line)" matched the add-only check's regex, which also reads comments. The -2 resend rewords that comment only.
- **For R3a-2:**
  - `tokensNeeded` still counts a domain group whose names were all registered elsewhere (one unused token; the CTO).
  - R1's `CartHoldGoCodes::price` accepts a code that's saved for later. Before the switch on, `place()` must take its lines from
    `CartLines::lines()` (Release & QA).

## What it does (each with its source)
- **One list and one subtotal per holder:** `CartLines::lines(PDO, uid, holder, ?o, ?promo)`. It covers plans, packs, domains,
  one-offs and GO Codes, with the line key `plan:<id>` or `code:<id>`. The tax note reads "on GO Codes, from the billing address".
  Sources: round 33 #cart; the 0154 note (one holder).
- **Saved for later and Move to cart:** `saved_at` on `cart_plans` and `qr_issued`. A saved line is out of the list, the count,
  the total and checkout (`QrIssue::cart`, `CartPlans::groups`). Moving a plan to the cart beside another plan of its kind is
  refused, with "Remove it first". Source: round 33 #saved.
- **Pack quantity:** `CartLines::qty`, 1 to 20. 0 is refused ("press Remove"). Source: round 33 #cart −/+.
- **Remove with Undo:** `removed_at` keeps the line, never money. A GO Code's logo is never deleted (R31; the CTO).
  - `CartLines::UNDO_HOURS` is 24 (the CTO's ruling). After that, the purge takes the line on the next read.
  - Undo is refused beside a plan of the same kind, or when the same domain has been added again.
  - Re-adding a removed line brings it back: packs in `CartPlans::add`, one-offs in `OneOffs::add*`, and domains, where
    `AccountDomains::liveLine` stops a removed line counting as "in your cart already".
  - Sources: the "Patio Wi-Fi removed. Undo" line; 0154 (Undo is for adds and moves only).
- **Price at add:** `cart_plans.unit_cents`.
  - A line from before R3a-1 records today's price at its first read.
  - When the price has changed, the line says "The price went from $4.95 to $5.95 a month since you added it." The total uses
    today's price.
  - R1's move records the new price with `CartLines::reprice(PDO, key, cents)`.
  - Source: round 33 #issues.
- **Domain re-check:** `AccountDomains::stillFree`, one Name.com availability call per name, asked at most once every 10
  minutes per line (`checked_at`).
  - A taken name: `gone_why` on its line, out of the total and of what checkout pays (`CartPlans::pay` skips it), with
    `find` set for "Find another".
  - No answer from Name.com changes nothing. When sales are off, nothing is asked.
  - Sources: round 33 #issues; R38.
- **The holder's wallet:** `CartLines::wallet`. It reads `Wallet::cards`, so the test wallet is used whenever the system is
  testing. Each card: pick `wallet:<id>` and `new`, the same names as `AccountDomains::setCartCard`. An expired card is listed,
  marked, and never picked first, with an Update link. It only reads. Source: round 33 #billing.
- **Locks:** while R1's `CartHold::locked()` is truthy, every line action is refused and `can` is all false.
- **Endpoint** (`website/api/go-codes.php`): status carries `lines`. New actions: `lines`, `line_save`, `line_unsave`,
  `line_qty`, `line_remove` (returns `removed: {key, name}`), `line_undo` and `wallet`. Each takes `key` and the holder
  (`type`, `id`); a business's cart is checked with `Billing::canManage`. Existing actions are unchanged, except that `remove`
  and `plan_remove` now keep the line for Undo.
- **Migration** `app/migrations/2027-04-01_cart_lines.sql`: seven columns, add-only, guarded with `information_schema`, safe
  to run twice (R11, R34). Until it has run, `CartLines::ready` is false and the cart works exactly as before (tested).
- **FAQ** (R16): `app/ui/faq/080-go-codes-and-short-links/0140-…`, written as "Coming with the new cart". It says "for one
  day" (the CTO's 24 hours).

## Files (zip paths)
- New: app/lib/CartLines.php; app/migrations/2027-04-01_cart_lines.sql; the FAQ file.
- Changed:
  - app/lib/CartPlans.php: add, remove, groups, pay; added lines, unitNow, priceAtAdd, domainLines.
  - app/lib/QrIssue.php: remove, cart; added restore, setSaved, saved, lastRemoved, purgeRemoved, lines. Built on R1's copy.
  - app/lib/AccountDomains.php: addToCart, renewToCart; added stillFree, liveLine.
  - app/lib/OneOffs.php: addProMonth, addKeep4k.
  - website/api/go-codes.php.

## Tests
- `tools/cart-tests/test_cart_lines.php <root>` on local MariaDB, in mock mode (no Intuit, no Name.com): **54 passed, 0 failed**,
  on the mirror with R1's zip and this build laid over it.
- R1's `tools/cart-tests/test_cart_hold.php` on the same tree: **64 passed, 0 failed**.
- Not yet tested:
  - The endpoint's new actions through HTTP. They were only linted (`php -l`). R3a-2 presses them from the pages.
  - The page at 390. R3a-1 has no page.

## Still to do before the handover
- `release.json`: ticket 2372, `high_risk` true (a migration and money paths). Its scope is the files above. Its tests are
  test_cart_lines.php and test_cart_hold.php.
- The map: `handoffs/2372-map.json`, needed because it's an endpoint release. Check it with `map_check.py`.
- `git pull`, then `python3 tools/page-audit/release_send.py preflight`.
- Gates: Release & QA (build), then the CTO's and the CFO's Tier 4, each recorded on the zip's sha.
- Tell Cart/Shop and the session manager when it's live.

## What the system learned
- **release-send's test tree** is main with the zip moved aside and only the PR's `tools/<area>-tests/` laid over (no
  `handoffs/`, no `app/migrations/`). A test that needs its release's migration keeps a byte-identical copy beside it. Suggest:
  donewhen passes the zip's path to the test.
- **The add-only check reads a migration's comments.** Keep the words DROP, RENAME, MODIFY and CHANGE (followed by a word) out
  of them. Suggest: the zip check runs the same regex before handover.
- **Times the code compares are written from PHP's clock in tests, never the database's `NOW()`.** The two can sit in different
  zones.
- **The build gate must come from a session other than the builder's.** release-send enforces this, so an agent the builder
  starts doesn't count.
- One release's call into another's code must match the signature that code actually has. R1 called
  `CartLines::reprice(pdo, key, cents)`, a signature I had proposed but not yet written. Agree an interface by signature in the
  first message, and read the other release's zip before writing yours. A check could compare the cross-release calls in the
  zips on the same ticket before either handover.
- A function-level claim still blocks another release's zip at file level (the zip check). Where two releases on one ticket
  touch one file, the order is set by which hands over first, not by the plan's order. Planning should name that file and its
  order.
