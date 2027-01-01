# #530 sq-intake-map-530 (builder record)

Builder: session_01CXLi5kiB6cMqH3ArsT3hhg (Builder; start move 3032). Ticket: support #530, key sm-intake-map-components (move 2991).
Built on Sync 2027-01-01 08:55 UTC (e8448f6; release #953 sq-dup-407f live). Handover: `releases/handover/sq-intake-map-530.zip`.

## What it does

The intake map's `sources.system` area table (`app/data/support-intake-map.json`, its record `releases/support-intake-map.json`) gets the
six components live callers send that it didn't list. Each goes to a section that exists in `app/admin/manifests.php`:

| Component | Callers (live mirror) | Area | Source |
|---|---|---|---|
| billing | Billing.php | backoffice/plans | Billing.php's header "plans and subscriptions" (decisions/0108 step 3); manifests "Plans & subscriptions" |
| cart | CartHold.php, CartHeldDomain.php, website/api/cart-move.php | backoffice/orders | CartHold "the cart's one order" (0098, 0154's note); manifests "Orders" |
| domains | AccountDomains.php | backoffice/orders | 0169 §1a: "What goes wrong is handled on the order … no separate admin list of accounts' domains"; separated from storefronts (Jason, 2026-11-17), so not market/domains (businesses' storefront domains, tools.php) |
| claim | ClaimCard.php (3), ClaimSite.php, Claims.php, scripts/claim_cards_tick.php, website/listing/api/claim-start.php | local/claims | manifests "Claims" (the claim workflow); TwilioVerify already sends local/claims |
| legal | LegalTexts.php (2) | config/content | 0142 §1: the legal family of Content templates; its ticket says "publish it in Content templates" |
| trvgo | OwnCodes.php (2, one through `ticket()`'s default), OwnCodeLedger.php | market/codes | our own GO Codes (0094's note of 2026-12-30); manifests "GO Codes & short links", whose table seeds them |
| data/identity | ListingIdentity.php (9), Identity.php, IdentityOwner.php (2), IdentityLedger.php, CrawlerIngest.php (3), DataCleanup.php, crawler/LiveDupes.php, business/portal.php | insights/cleanup | the duplicate check's ledger, run and Undo are on Data cleanup (IdentityLedger.php's header, admin/cleanup-console.php; 0164 §6.1); `data` is no manifest module |
| data/nations | Nations.php | local/nations | the nations' land guard (0066); manifests "Nations" |

All callers grepped on the mirror (101 `receive('system'` in app/, website/, trvgo/; 22 component values). The module/section values pass
the `allowed` rule; `database` stays flagged on purpose (the .env skip). The old test read app/lib only with `[a-z-]+`, so it missed data/identity and
data/nations (Release & QA's build No-go, moves 3074 and 3076); session_door now reads every call in app/, website/ and trvgo/ to its own
closing parenthesis and checks each component opens in a real manifest section, unflagged. FAQ `0090-support-ticket-sessions-and-alarms.md` names where
each opens.

## Tests

session_door.php 124/124 on the clean mirror e8448f6 with the zip laid over (the widened test on the clean mirror alone: 120/122). Each of the
eight table entries adds a "table X → area is allowed" check against manifests.php. The FAQ file is claimed (checkout.py, release sq-intake-map-530).

## What the system learned

A component added to a `receive('system')` caller needs its area in the intake map in the same release. A coverage test must read every
place the code lives and every value shape it takes: a regex over app/lib without '/' passed while nine identity callers went unrouted. Check counts in a brief move with the map: state the failing check, not a total.
