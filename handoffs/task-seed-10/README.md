# task-seed-10: launch gate 1's failures at 390, as Work-queue tickets (the UI/UX manager, 2026-12-02)

decisions/0181 §1 gate 1: every core path in `site-audit/paths.md` passes as guest and member at 390, 5 runs in a row.
Sources: today's live run (`site-audit/paths.md`, 10:00 UTC), the last staging run of the action paths (Nov 27,
`site-audit/results/paths-history.json`), and my own look at the guest pages at 390 and 1280 against the live site (the
site's stylesheet built locally from the live mirror's classes, as the Play CDN is blocked here). The causes were read on
the live mirror (`degraffics/traverse-3way-sync` at the sync of 2026-12-02).

- **Migration:** `build/app/migrations/2026-12-02_task_seed_10.sql`, from `seed10.py` and `items.json` (`items.py` writes it).
  Rows added only, under gate 1's goal, lane `it-manager` (the Builder).
- **Test:** `php tools/task-seed-tests/seed10.php <mirror>/sync-app/lib <seed 4's migration> <seed 9's migration>`: 16 of 16.

## The tickets, in order of harm

| # | Priority | Ticket | Cause and exact change |
|---|---|---|---|
| 1 | 1 | Sign up: after the questions no way on (staging, J01) | Failed on every staging run, Nov 13 to 27. `verify-email.php` reads right on the mirror (s1 to s4, then s5 with `#s5-go`), so the cause isn't in the code that can be read. Run paths with `PATHS_ONLY=sign-up` on staging, read its `noend` shot, fix the step that stops. If the link's check fails, the runner's wording "after the questions" is wrong too (it says the same when no question showed). |
| 2 | 1 | Order page: Save menu dies on the lots dialog's Split | `admin/client-order.php:1878` takes the lots dialog's bare `data-split` (`:1173`) and throws at `:1882`. Save ▾ loses its list and its QuickBooks, COGS and due-date confirms: money harm. `handoffs/split-fix/` has the patch, held for a slot. |
| 3 | 1 | Get Local: a chosen town opens within any distance, not 10 mi | `directory/index.php:372` `onLocationChanged` ignores the radius `location-scope.js:463` `applyLocation` sets (10). New: `urlPlace = null; localName = ''; S.radius = (loc() && loc().radius) \|\| 10; search(true);`. Optional `:332`: `+(U.get('radius') \|\| (U.get('town') ? 10 : 250))` (0053). |
| 4 | 2 | Pulse: the open case stays a modal dialog under a tool's pop-up | `ui/pulse-ui.php:1333` `open()` moves `.pb-case` under the row but keeps `role="dialog" aria-modal` (`:619`); `showTool` (`:1310`) then opens `TvAsk.peek`, a second dialog. In `open()` after `o.appendChild(CASE)`: `CASE.setAttribute('role','region'); CASE.removeAttribute('aria-modal');`. In `home()` (`:1324`) after `PLACE.appendChild(CASE)`: put `role="dialog"` and `aria-modal="true"` back. |
| 5 | 2 | Listing page: the same Open now line as its card (with C.8) | `listing/view.php:500` prints hours as raw lines ("Mo,Tu,We,Th,Fr,Sa,Su 10:30am-9:00pm") and no open or closed line; the card says "Open · Closes 9 PM". Add `Hours::status` (C.8's `OpenNow` once live) above the lines in the listing's zone. Listing 9051's data also has two Saturday lines (9–2 and 9–3): a data note for the Data lane. Screen: `screens/listing-hours-390.png`. |
| 6 | 3 | Test copy of an order takes over 30 s: copy proofs inside S3 | Only if the next staging run still times out at 30 s (`paths-staging.mjs:502`): `lib/ClientOrders.php:226` `duplicate()` downloads and re-uploads every proof in the request. Use `S3::copy` (`S3.php:171`). The button isn't blocked; the request is slow. |
| 7 | 3 | Home at 390: the photo credit covers each section card's icon | `index.php:360` `tv_stock_tag($ds, ['at' => 'tl'])` sits over `.ic`. Use `'tr'` and add `@media (max-width:767px){.hm-door .tv-stk-by{display:none}}`: only the ⓘ on a phone, its tap still giving the credit. Screen: `screens/home-doors-390.png`. |
| 8 | 3 | Marketplace: Search is a filled umber button beside Post something | brand.md §4: one filled button per view, brand brown; umber only for bars. `market/index.php:127` `.mk-b2.go{background:none;border-color:var(--tv-link);color:var(--tv-link)}`. Screen: `screens/market-390.png`. |
| 9 | 3 | Place pop-up at 390: its Town or ZIP placeholder is cut off | `location-scope.js:297` sets the box at 1.15rem uppercase, so "Local: town, ZIP" shows as "LOCAL: TOWN, Z". Add `@media (max-width:420px){.tvpp-bar .tv-pbox-in{font-size:1rem!important}}` to the same style string. Jason's drawing (words, caps) is unchanged. Screen: `screens/place-popup-390.png`. |

## Already ticketed (not added)

- Layout shift on the guides (St. Johns, Springerville, Eagar, Show Low, Holbrook) and the typo search: C.5.
- Winslow: the wrong "no listings" note, and no guide: their two tickets (seed 4).
- Join a group: no groups on live or staging: "One starter community group per 1A town (D.5)". The Community page's
  "No groups yet. Start the first one below." repeats the Start a group button and card: fold the line into D.5.
- Buy a plan and the Shop in the sandbox ("We couldn't reach QuickBooks Payments"): F.2 and F.3. Marketplace-buy (no test
  item): with F.2.
- "The results don't say how many have known hours" (eat near me): C.8.

## Passed at 390 in my look (guest)

Home, search results, Get Local, a guide (Holbrook), a listing, Community, Sign in and Create account, the Shop, the
Marketplace and the FAQ: no sideways scroll, no emoji, no browser dialogs. Member paths are read from the runner (sign in,
eat near me, comment, sign out: passed).

## Not checked

- Member pages by eye: the test accounts' secrets are only in GitHub's runners, and the live read's screenshots can't be
  fetched from this session (the artifact store's host is blocked). The runner's member results stand in.
