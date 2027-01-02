# 0094. TRVGO: short links and QR codes

- **Status:** Accepted
- **Date:** 2026-10-15
- **Builds on:** commercial.md §0.A and §1 (commercial-2, Jason 2026-10-13), 0034 (trials until billing opens), 0044/0076
  (private shelter locations), 0051 (counts, never who; never advertising), 0058 (page and card standards), 0069 (folders)

## Context

commercial-2 makes **trvgo.us** Traversence's edge: short codes and QR routing for physical touchpoints, and later a
merchant's own-domain storefront. Jason's direction (2026-10-15):
- the QR code generator is a **standalone service, no listing required**;
- **Free gets static codes; dynamic codes and short links are Core and up**;
- the short codes are **used by our own sharing tools** too, so it isn't only listings but people's actions on the site;
- if a plan ends, codes **fall back** (nothing printed breaks);
- **no review gating and no ad pixels**;
- clients' own domains are **staged for later**.

## Decision

### trvgo.us is its own domain and folder

- On Bluehost it's an **addon domain** whose document root is `public_html/traversence/trvgo/`, a third folder beside
  `website/` and `app/`. It serves only the router (`trvgo/index.php`, `trvgo/.htaccess`), never the site's pages.
  It reads the same database through `app/lib/`. Bluehost's AutoSSL covers it.
- `trvgo.us` alone opens the QR service at traversence.com/qr/; `trvgo.us/{code}` goes where the code points.
- A scan starts **no session and sets no cookie**: it loads only the database connection and the code lookup.

### Codes

`short_codes` (`app/lib/ShortCodes.php`, migration `2026-11-27_short_codes.sql`). Six characters from
`23456789abcdefghjkmnpqrstuvwxyz` (nothing to misread off a sign: no 0/1/i/l/o); typed in capitals still works.
- **page:** a page on the site, made by its Share button. One code per page, the same for everyone, never edited. Only
  our own pages; never admin pages or APIs (`ShortCodes::sitePath`).
- **url:** a member's or a business's link.
- **vcard:** a contact card. Either a listing's own (always its current public details; a shelter's private location
  never on it) or one a member writes.

Redirects are **302** (temporary), so a changeable code can be pointed somewhere new; no browser keeps the old one.

### Static is free for anyone; saved codes need a plan

*Replaced by 0098 4a and 0095/0096: every GO Code now routes through trvgo.us and is counted, except Wi-Fi (`QrIssue::DIRECT`); see the 2026-12-30 C2c note below for the words.*

- **Static codes** hold the link, text, phone, text message, email, Wi-Fi or contact card itself. Anyone makes them at
  /qr/, signed in or not; nothing typed is kept. Free.
- **Saved codes** are trvgo.us codes: change where they go after printing, switch off, scan counts. They need the **QR
  plan** (a person, `member_plans`, product `qr`) or a listing on **Core and up** (`ShortCodes::DYNAMIC_TIERS`). Until
  billing opens the QR plan starts as a trial, like a listing's paid plan (0034).
- **When a plan ends, nothing printed breaks:** a business's codes go to its listing page; a person's keep their last
  destination and can't be changed until the plan is back on. Renaming and recoloring stay open.
- The look (dark and light colors, round dots) is checked so every code scans: the code darker than its background,
  contrast 4:1 or more.

### Drawn on our own server

chillerlan/php-qrcode 5.0.5 (MIT; with php-settings-container 3.3.0) in `app/vendor/`, loaded by
`app/vendor/qr-autoload.php`, no Composer. Never an outside generator, which would see every link. SVG for print, PNG
for screens. A trvgo.us link makes a small, easy code (25×25 modules).

### Counts, never who

`short_scans`: per code, day and kind of device (iPhone, Android, computer, other). No IP, location, account or cookie.
Link previews and bots aren't counted. No ad pixels or retargeting anywhere on trvgo.us.

### Sharing uses short links

`js/short-link.js` (every page):
- `tvShort(url)` gives the page's trvgo.us link. Share buttons warm it as they come into view or are touched, so the
  phone's share sheet opens with the short link straight away. Wired into the Engage bar's Share, the photo viewer's
  "Share outside Traversence" and a journey's Copy link.
- `tvQr()` / `[data-qr]` shows the page's QR card (scan, download for print, copy link). It's on the Engage bar, a
  listing's action column and a journey.

### Save contact

A listing's action column gains **Save contact** (`/api/vcard.php?listing=`): a vCard 3.0 the phone adds to Contacts.
It's counted for the business as `save` in `listing_actions` (Business Insights, "Contacts saved"), not for our team or
the listing's own people.

### Misuse

Admin → Safety → **Short codes** (`/admin/short-codes.php`) finds a code (by code, address, name or email) and switches
it off for everyone with a reason the owner sees. The owner can't switch it back on; codes are kept, never deleted.
Each member has a guard of 500 codes.

### Not now

- **Clients' own domains** (CNAME, automatic certificates): later, on Cloudflare for SaaS or a small Railway server,
  since Bluehost can't issue certificates for other people's domains.
- **The $4.95 designed static code** (logo, print-ready vector files): the design options are open to everyone until
  billing opens; logo upload comes with storage.
- **Device and schedule routing, lead forms, event check-in:** later, if wanted. Never review gating or pixels.

## Checked on a copy of the site

- **Codes read back exactly:** seven static codes (link, round brand colors at high error correction, Wi-Fi with
  special characters, text message, email, an accented contact card, long text) read back exactly.
- **Colors that won't scan are refused:** too-close or light-on-dark colors.
- **Sharing:**
  - a page's code is the same from its path or its full address;
  - admin pages, other sites and scripts are refused;
  - a scan redirects (302), capitals work, an unknown code says it isn't active (404), trvgo.us opens /qr/;
  - a Facebook link preview isn't counted; no session file is made.
- **A person's saved codes:**
  - saving is refused without the plan; the trial starts it;
  - a code changes where it goes, switches off (404) and on;
  - another person's code is refused;
  - when the plan ends the code still works, a change is refused, renaming works.
- **A business's saved codes:**
  - a Free listing can't save codes and a Core listing can;
  - the listing card carries its current details;
  - dropped to Free, its code goes to the listing page;
  - Save contact is counted.
- **Our team's switch-off:** the code stops, the owner sees why and can't switch it back on.
- **At 390px:**
  - /qr/ (preview as you type, My codes with the right-edge actions and the 30-day bars) and a listing (Save contact,
    QR, Share copies the trvgo.us link) fit with no sideways scroll;
  - cards sit 3px from the edges.
- **Search:** the 24 standard searches are unchanged.

**Addendum (2026-10-16, print SVG).** The SVG download is drawn by `Qr::svg()` itself from the code's matrix, not by
the library's SVG writer, which drew every square separately and the light squares too (hundreds of white boxes, hard to
recolor in Illustrator). Now: one `<rect id="background">` in the light color, and one compound `<path id="code">` whose
squares are merged into outlines (holes wound the other way, so it fills right under either fill rule). Rounded dots are
one compound path of circles, with the corner squares and alignment square traced as shapes. A preview's faint corners
are a second path. Checked module by module against the matrix (no differences). PNG is unchanged.
Revised the same day (Jason): a downloaded SVG (`download=1`) has **no background**, only the code's path; the
4-module quiet zone stays in the viewBox as empty space. SVGs shown on a page keep the light rectangle. The PNG keeps
its background.
Print size (Jason, same day): a downloaded SVG carries `width`/`height` in inches, so it opens at its print size instead
of 1 px a module. The size is the code itself; the document is that plus the 4-module margin (`size × n / (n − 8)`).
Tapping any SVG download link (`/api/qr.php?…format=svg&download=1` without `size=`) opens a size picker
(`js/tv-ask.js`, `TvAsk.qrSize`): 0.8 in (smallest), 1 in (business card), 1.5, 2, 3, 4, 8 and 12 in (banner, about
10 ft), or any size from 0.5 to 120 in; the last pick is remembered on that device. A download without a size is 1 in.
The file name carries the size (`trvgo-abc123-2in.svg`). Sizes follow the usual guidance: at least 2 cm for close-up
scanning, about 1 in across per 10 in of scanning distance.

## Note, 2026-12-30: Traversence's own GO Codes (support #322, claim-onboarding C2)

Jason, 2026-12-30 (support #322, the ADR check at move 569 and its addendum): "our own GO code creation path bypasses
the cart and always makes dynamic codes." It is for our printed things, first the business card's QR, which is issued
before printing so that what's printed never has to change.

- **What one is.** A `short_codes` row of kind `url`, `dynamic` 1, with no person or listing as owner (`owner_user_id`
  and `entity_id` NULL) and the system owner in its payload (`{"system": "traversence", …}`; `OwnCodes::SYSTEM`). No
  schema change. It is in nobody's own list (`ShortCodes::listFor`) and nobody's to change (`ShortCodes::mine`). It
  opens a page on traversence.com only (`ShortCodes::sitePath`, so `NO_SHARE`'s admin and API pages are refused).
- **Free, never a sale.** No cart, no order, no `qr_issued` row, nothing charged or invoiced (R29, R36). Not a GO Code
  in 0095's sense (bought or granted, static); the CFO's Tier 4 records the books' view.
- **Who.** Admin → Market 360° → GO Codes & short links (`market/codes`, R14): **New GO code of ours** (a site page, a
  title, a look) under `market/codes.create`; **Repoint** (with **Undo**, the last 20 destinations kept), **Rename**,
  **Switch off / on** under `market/codes.edit`; both `Access::can`, defaults Staff in Operations, Sales or Content, set
  in Permissions. The drawer shows the scans (in all, the last 30 days by kind of device; never who) and the QR for print
  (PNG 2400 px; SVG through the size picker above, 1 in for the card).
- **Decided by the CTO, move 624:** the system owner as a payload flag with owner NULL (chosen: no schema change, no fake
  user) over a system user; and the permission's default departments. Hardened in the follow-up (trvgo-claim-c2b, move 626): ours also needs the payload's `by` to be a staff login.
- **Jason's ruling, ~16:10 UTC the same day (replaces "a page on traversence.com only" above):** our own GO codes are
  marketing and promotion codes. One may open **any web link** or a page of ours; a trvgo.us word becomes its page
  (trvgo.us/claim: /claim.php); a trvgo.us code or storefront is refused (no chains). The CTO's guards (move 652): web
  links only, no control characters, at most 2,000 characters, no user:password@, no IP, localhost or one-word host, ports
  80 and 443, punycode for international names, the CIO's denylist (`app/data/own-code-denylist.txt`), never fetched,
  and no visitor query passed to outside hosts. Staff may **Assign** one to a member or a business
  (`market/codes.assign`, defaults Operations and Sales): a free grant with a reason, recorded (who, when, why) with Undo
  while that account still has it; from then on it's theirs, a dynamic code under their rules. Whether an assignment is
  free, a grant or a sale is the CFO's to set; until then it's free and no cart is involved. The CFO's refusal of
  listing pages (move 625) is superseded.
- Code: `app/lib/OwnCodes.php`, `app/admin/tools.php` `market/codes`; test `tools/trvgo-tests/own-codes.php`; FAQ
  `080-go-codes-and-short-links/0136-what-are-traversence-s-own-go-codes.md`.

## Note, 2026-12-30: word codes, scans vs typed, and the words we use (support #322, claim-onboarding C2c)

Jason, 2026-12-30, ~16:15 to ~16:21 UTC (support moves 655 and 668, and his call on scans vs typed at ~16:20).

- **Word codes (~16:15).** "trvgo.us/claim … is just one code." One of our own codes may have a word as well as its random
  code: lower-case letters, digits and single hyphens, 3-40 (a shop name's shape), never a made code's six-letter shape,
  never `staging`, a shop's name or another code's code or word (`OwnCodes::wordProblem`; `short_codes.word`, unique).
  Blank gives a random code. While the word is in use no shop or new code can take it (`Storefront::nameProblem`), and it
  goes with the code on Assign. The router looks words up with codes, before shops (`ShortCodes::resolve`); a
  switched-off word shows "This code isn't active" with a link to traversence.com, never a shop. This replaces C1's
  kept-word map (`ShortCodes::WORD_PAGES`, `wordPage`) and the "a trvgo.us word becomes its page" line above:
  `ShortCodes::RESERVED` is `staging` only, and Opens copies what one of our word codes opens now (no chains).
- **trvgo.us/claim** is one of ours, made by release C2c through the same `OwnCodes::create` staff use (`OwnCodes::SEEDS`,
  `seed`: idempotent): it opens `/claim.php`, titled "Claim a Traversence business listing", repointable with Undo.
- **Scans vs typed (~16:20).** One code serves both. Its GO Code holds `trvgo.us/<word or code>?src=qr`; a typed or
  followed visit has no `src`. `short_scans` counts per code, day and kind of device, scans (`qr`) and typed (`typed`)
  apart beside the total `n` (NULL on the days before, shown as "from before"); never who. The visitor's query (src, utm)
  goes on only to our own pages; another site never gets it (the CTO's move 652). GO Codes downloaded before this release
  carry no `src`: their scans count as typed.
- **The words (Jason ~16:21 UTC, recorded on #322; the ADR manager's correction from 0098 4a)**, used on the admin page
  (folded above the list), in the FAQ and here, "dynamic" and "static" only in this sense:
  - **Short code:** the trvgo.us address (random letters, or a word on ours). The **GO Code** (the QR image, its design
    and print file) carries it; both lead to the same one destination.
  - **Dynamic:** staff or the owner can change the destination. **Static:** the destination is locked.
  - **Counts:** dynamic or static, every trvgo.us code is counted, scans vs typed, by kind of device, never who. Bought
    GO Codes, static ones included (`issueGo`, dynamic 0), hold `?src=qr` too (`QrIssue::qrData`).
  - **Plain QR (not counted):** a Wi-Fi QR (`QrIssue::DIRECT`). The phone joins the network from the code's own text,
    so it can't pass through trvgo.us and isn't counted. Every other kind (link, phone, text, email, contact card)
    carries a short code and is counted (0098 4a).
- **Suggest a change to 0094 (Jason, 16:18 UTC), recorded here:** the scans vs typed split above.
- Code: `app/lib/OwnCodes.php`, `app/lib/ShortCodes.php`, `trvgo/index.php`, `website/api/qr.php`,
  `app/migrations/2026-12-30-own-code-words.sql`; tests `tools/trvgo-tests/word-codes.php`, `own-codes.php`,
  `claim-word.php`; FAQ `0137-what-s-the-difference-between-a-short-code-a-go-code-and-a-plain-qr.md`.

## Note, 2027-01-02: every short code is dynamic; the paid gate unlocks the owner's editing (support #649)

Jason, about 00:56 UTC 2027-01-02 (Tier 5, R20; move 5129), support #649 (key sm-go-codes-dynamic): "make all go codes dynamic and use
the paid for gate to unlock dynamic access. That way any code other than wifi can be modified if needed."

Read by the ADR manager against this decision, 0096, 0098 4a, the live code (`ShortCodes.php`, `QrIssue.php` on
traverse-3way-sync `main`), the FAQ (`080-go-codes-and-short-links/0020`, `0060`, `0070`, `0080`, `0137`) and the
queue's past rulings. It carries 4a's own words ("They will all have the ability to be dynamic, but only if the code is
set to offer access to editing") to every kind of code, and replaces what below says otherwise.

- **Every short code is stored dynamic** (`short_codes.dynamic` 1), whatever its kind: a page's Share code, a bought or
  free GO Code (`issueGo`, today dynamic 0), a member's link, a contact card, our own codes. Only **Wi-Fi** is excepted
  (`QrIssue::DIRECT`): it holds the network itself, has no trvgo.us address, and can't be changed once printed.
- **Who may change where one goes.** Staff always (`market/codes.edit`, with Undo, as the 2026-12-30 note); the owner
  only while the **paid gate** is open: the QR plan for a person, or a listing on Core and up (`ShortCodes::DYNAMIC_TIERS`,
  `canRoute`). Without it the code keeps working and its destination is locked (renaming and recoloring stay open).
  "Dynamic" and "static" (C2c note above) now describe **whether editing is open to the owner right now**, not two kinds
  of stored code: a code is *static* to its owner while the gate is shut, *dynamic* while it's open; the printed QR
  never changes either way.
- **When the gate shuts, nothing printed breaks** (this decision's "if a plan ends" stands): a person's codes keep their
  last destination; a business's listing codes go to its listing page, as now (`ShortCodes::resolve`).
- **Existing codes:** one migration sets `dynamic = 1` on every code that isn't a Wi-Fi GO Code, safe twice, with a
  `data_reason` (R11, R34); no code's letters, destination or printed QR change.
- **Replaced here:** "page: … never edited" (Codes, above): a page's code can now be repointed by staff only (it has no
  owner); "Static is free for anyone; saved codes need a plan" and the stored static/saved split, already replaced for
  GO Codes by 0098 4a, now for every kind; the C2c note's "Bought GO Codes, static ones included (`issueGo`, dynamic 0)".
- **What the build must keep (ADR manager's reading, for the CTO and the build's Planning gate):**
  - A bought GO Code's owner is its `qr_issued` row's buyer (the `go` row has no `owner_user_id`), and what it does lives
    on `qr_issued`; the owner's edit under the gate goes through the same path as customer service's Fix
    (`QrIssue::fix`), so there is one way to change a GO Code. Today no owner path exists for it (only staff's Fix).
  - A refund or chargeback still switches the code off (0098 4) and the owner can't switch it back on, dynamic or not
    (`setActive` keeps refusing a code our side switched off; a refund's switch-off needs the same guard as `staff:`).
  - Repointing a page's code must not leave the Share button handing out that code for its old page (`forPage` finds
    codes by `target_key`): a repoint clears or moves the key.
  - Guest codes (no account) have no paid gate, so only staff can change them.
- **When a page's address changes, its codes follow the record.** Jason's example (move 5133): "example would be we
  need to change https://traversence.com/listing/view.php?id=8807 which would stop the original link on the go code from
  working." When a page's address changes (a listing moved, renamed or given a new path), its codes follow the record,
  not the old address: the code keeps its letters and printed QR, goes to the new address, and stays the page's Share
  code (`target` and `target_key` move with it). Today a page code stores the literal path and `target_key = sha1(path)`,
  so the build must resolve page codes from the record (entity type + id) at scan time, or repoint them when the address
  changes; the CTO chooses. trvgo.us/596fw5 for /listing/view.php?id=8807 is the test.
- **Money (R36, R29, 0178):** nothing new is charged, spent or refunded; the gate's prices (QR plan $14.95 a month or
  $119.40 a year; Core and up, commercial.md §1) are unchanged; nothing sold as "static" loses anything (customer service
  could already correct one at any time, 0098 4a). **For the CFO to weigh:** the QR plan now also opens editing of the
  GO Codes a person bought at $4.95 (4a's upgrade path, made real); whether that changes the plan's or the code's
  description on invoices and the Terms' GO Codes section.
- FAQ to reword (R16, a visitor's view): 0060 "What's a Dynamic GO Code?", 0070, 0080, 0137, and commercial.md §1.2's
  "Static codes can become Dynamic later by adding the QR plan" (now true of every code but Wi-Fi).
