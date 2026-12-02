# task-seed-10's items (the UI/UX manager, 2026-12-02): launch gate 1's failures at 390 as Work-queue tickets for the Builder,
# in order of harm, each with its cause and exact change on the live mirror (README.md has the evidence). Only failures with
# no ticket yet: layout shift (C.5), Winslow, the starter groups (D.5), sandbox pay (F.2, F.3) and open now (C.8) have theirs.
# Run: python3 items.py > items.json
import json
G1 = ('gate-paths', 'area:gate-paths', 'Launch gate 1: every core path passes as guest and member at 390px, 5 runs in a row')
SRC = 'handoffs/task-seed-10/README.md (UI/UX manager, gate 1 at 390, 2026-12-02), item '
ITEMS = [
 ("Sign up: after the questions no way on (staging, J01)", 1, '1',
  'The sign-up path failed on staging (runs of Nov 13 to 27): after the email link and the questions, no Go to your dashboard or Sign in showed. verify-email.php reads right on the mirror, so run paths with PATHS_ONLY=sign-up on staging, read its noend shot, and fix the step that stops (R26, never a dead end).'),
 ("Order page: Save menu dies on the lots dialog's Split (ship handoffs/split-fix)", 1, '2',
  "admin/client-order.php:1878 takes the lots dialog's bare data-split (:1173), finds no data-split-main and throws at :1882 (hasAttribute of null), so Save loses its list and its QuickBooks, COGS and due-date confirms. handoffs/split-fix has the patch, held for a slot: send it."),
 ("Get Local: a chosen town opens within any distance, not 10 mi (0053)", 1, '3',
  "directory/index.php:372 onLocationChanged ignores the radius location-scope.js applyLocation sets (10), so S.radius stays 250. Make it: urlPlace = null, localName = '', S.radius = (loc() && loc().radius) || 10, search(true). Optional :332, ?town= defaults to 10."),
 ("Pulse: the open case stays a modal dialog under a tool's pop-up (two dialogs)", 2, '4',
  "ui/pulse-ui.php:1333 open() moves .pb-case under the row but keeps role=dialog aria-modal (:619), then showTool (:1310) opens TvAsk.peek, a second dialog. In open() set role=region and drop aria-modal, in home() (:1324) put role=dialog aria-modal=true back."),
 ("Listing page: the same Open now line as its card (with C.8)", 2, '5',
  "listing/view.php:500 prints hours as raw lines (Mo,Tu,We,Th,Fr,Sa,Su 10:30am-9:00pm) with no open or closed line, while its card says Open, Closes 9 PM. Add Hours::status (or C.8's OpenNow once live) above the lines, in the listing's own zone, so one fact reads the same on every surface."),
 ("Test copy of an order takes over 30 s: copy proofs inside S3", 3, '6',
  "Only if the next staging run still times out at 30 s (paths-staging.mjs:502): lib/ClientOrders.php:226 duplicate() downloads and re-uploads every proof in the request. Use S3::copy (S3.php:171) for each proof instead."),
 ("Home at 390: the photo credit covers each section card's icon", 3, '7',
  "index.php:360 places tv_stock_tag at tl over .ic. Use at tr and add in index.php's style: @media (max-width:767px){.hm-door .tv-stk-by{display:none}} so only the i shows on a phone, its tap still giving the credit (stock-ui.php). Screen: screens/home-doors-390.png."),
 ("Marketplace: Search is a filled umber button beside Post something", 3, '8',
  "brand.md section 4: one filled button per view, brand brown, umber only for bars. market/index.php:127 .mk-b2.go: background none, border-color and color var(--tv-link). Screen: screens/market-390.png."),
 ("Place pop-up at 390: its Town or ZIP placeholder is cut off", 3, '9',
  "location-scope.js:297 sets the box at 1.15rem uppercase, so Local: town, ZIP shows as LOCAL: TOWN, Z at 390. Add @media (max-width:420px){.tvpp-bar .tv-pbox-in{font-size:1rem!important}} to the same style string. Jason's drawing (words, caps) unchanged. Screen: screens/place-popup-390.png."),
]
new = []
for what, pri, item, why in ITEMS:
    why = why.replace(';', ',')
    assert len(why) <= 400 and len(what) <= 255 and ';' not in what + why, (what, len(why))
    goal, gauge, parent = G1
    new.append({'goal': goal, 'gauge': gauge, 'parent': parent, 'what': what, 'why': why, 'source': SRC + item, 'stage': 'planning', 'lane': 'it-manager', 'rel': '', 'priority': pri, 'ticket': 'work'})
print(json.dumps({'new': new, 'moved': [], 'withdrawn': []}, indent=1, ensure_ascii=False))
