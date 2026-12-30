# #322 C2c: word codes, trvgo.us/claim as one of ours, scans vs typed, the words (release trvgo-claim-c2c)

Ticket: support #322 (claim-onboarding). Builder session_01CXLi5jeL9u8q28i5S3BrmV (start: move 667). Jason's rulings of
2026-12-30 (moves 655, ~16:20 in the brief, 668). Built on Sync 2026-12-30 16:00 UTC with C2b (PR #3044) laid over; checked byte for byte against Sync 16:37 UTC (eba28f6),
where C2b is live: every file the zip starts from is the live copy.

- **Word codes** (`OwnCodes::create(…, $word)`, `wordProblem`, `checkWord`; Make it's optional `word_code`, checked as
  typed, never spell-checked): lower-case letters, digits, single hyphens, 3-40 (`ShortCodes::word`, a shop name's shape);
  not a made code's six-letter shape (`ShortCodes::codeShape`); not `staging`; not a shop's slug; not another code's code or
  word. Kept on the row (`short_codes.word`, unique); goes with the code on Assign; while it's in use no shop
  (`Storefront::nameProblem`) or new code can take it.
- **trvgo.us/claim is one of ours.** C1's `RESERVED` claim, `WORD_PAGES` and `wordPage` are gone (RESERVED is `staging`
  only); `ShortCodes::resolve` looks a word up (`byWord`). `OwnCodes::SEEDS` = claim → `/claim.php`, "Claim a Traversence
  business listing"; `OwnCodes::seed` makes it through `create()`, idempotent (the unique word), the first time the router
  or the admin list needs it. A seeded row is ours by its payload `seed` matching its word (no staff maker). If it can't be
  made (logged), the router still sends trvgo.us/claim to /claim.php (never a dead end). A switched-off word: the normal
  "This code isn't active" page with its traversence.com link, never a shop of that name. Opens: trvgo.us/claim copies what
  claim opens now (C2b's behaviour kept); trvgo.us/staging is refused as trvgo.us's own (Release & QA's nit, move 666).
- **Scans vs typed.** `api/qr.php?code=` draws `ShortCodes::qrData` = trvgo.us/<word or code>?src=qr (members' saved codes
  too). `ShortCodes::count(…, $qr)` adds to `short_scans.qr` or `.typed` beside `n` (NULL before: "from before").
  `OwnCodes::stats` and `splitTotals`: the drawer (last 30 days by device, both) and the list (Scans, Typed). The router
  keeps the visitor's query only for our own pages (src, utm); another site never gets it (CTO move 652).
- **The words** (move 668): `tv_admin_mod_codes_words` folded above the list (manifests `market/codes`), FAQ 0137, 0110, 0135,
  0136; labels: Short code, GO Code for print, Look of its GO Code, dynamic/static.
- Migration `app/migrations/2026-12-30-own-code-words.sql`: guarded adds only (word + unique key; qr, typed). Code works
  before it runs (no words, total only).
- Tests: `tools/trvgo-tests/word-codes.php` (MySQL + the router on php -S: 49), `own-codes.php` (94), `claim-word.php` (15).
- Renders: `page-1280.png`, `page-390.png` (no sideways scroll), from `page.html`, whose glossary and Word lines are the
  build's own output.

## Not in this release
- Bought GO Codes (`api/qr.php?issued=`, `QrIssue::qrData`) still hold trvgo.us/<code> without ?src=qr: their visits count
  as typed. A follow-up if the split is wanted there (touches the shop's product; CFO's view).
- The member's own My codes page (/qr/) still shows the total only.
- Offer for a price (C2b's coming How): the CFO's pricing, after the cart.

## Blocked when built
- Check-out: C2b's claims (OwnCodes, tools.php market/codes, sections/widgets) and C1's stale claim on ShortCodes RESERVED;
  they free when C2b is live (or lapse 20:06 / 18:35 UTC).
- The zip check's drops: `ShortCodes::WORD_PAGES` and `wordPage` (C1's) are removed as Jason ruled (move 655): needs the
  Tier 4 (CTO) Prior Ruling Check recorded on #322 citing decisions/0094's note before `--drops`.

## What the system learned
- A migration can't call PHP, so "the release creates X through the same function staff use" needs a seed in code,
  idempotent by a unique key; a release record field for one-time seeds would make that a check, not a convention.
- Counts split after the fact need NULL for "before", not 0, or old visits read as one kind.
- The map check wants every `found` line to start with a real path; prose reasons fail it.
