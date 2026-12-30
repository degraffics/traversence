# #322 C2 follow-up: our own GO codes, any link and Assign (release trvgo-claim-c2b)

Built on Sync: 2026-12-30 16:00 UTC (edb7f99), from Jason's screenshot of Release #902's dialog, rebuilt on his ruling
of ~16:10 UTC (our own codes are marketing and promotion codes: any link, assignable) and the CTO's guards (move 652).

- **Opens** (`OwnCodes::target`), named `link` so admin-kit's `NOT_WORDS` leaves it out of spell check (R25), in create
  and Repoint: a page of ours (path or traversence.com address, through `sitePath`, admin and API refused), a trvgo.us
  word (`trvgo.us/claim` → `/claim.php`), or any web link, normalised (`example.com/x` → `https://example.com/x`).
- **The CTO's guards**, each refused with a sentence: not http(s) (javascript:, data:, ftp:), control characters (CR LF),
  over 2,000 characters, user:password@, an IP (v4 or v6), localhost or a one-word host, a port other than 80/443, an
  unreadable international name (kept as punycode otherwise), a host on `app/data/own-code-denylist.txt` (the CIO's;
  link shorteners to start; subdomains covered), and trvgo.us itself (no chains; a code's refusal names its page). The
  server never fetches a link. The router passes no visitor query to codes (as now), so none reaches outside hosts.
- **The line under Opens** (`OwnCodes::check` through the admin endpoint's new `fieldcheck`, read only, behind `.create`).
- **The button**: `create.go` = "Make it" (widgets.php hands it over; admin-kit falls back to the label).
- **Assign** (`OwnCodes::assign` / `unassign` / `assigned`): `market/codes.assign` (ops, sal by default), listed in
  Permissions through a tool's new `'rules'` (sections.php). A member by email or a business by listing number, with a
  How (Jason ~16:17 UTC): a free grant, onto their plan (QR plan or Core and up, else refused with why), or Offer for a
  price (shown, coming: C2c with the CFO's pricing, no cart); a reason always; the payload keeps who, when, why and the account; the drawer of an assigned code offers Undo while
  it's still with that account (`assign_log` keeps each). Once theirs it's a dynamic code under their rules. No pricing.
- **Ours** (`OwnCodes::is($c, $pdo)`; CTO move 626): the payload's `by` must be a staff login (`staff_accounts`, any status).
- CFO move 625's refusal of listing pages is dropped (Jason superseded it).
- Renders: `dialog-1280.png`, `dialog-390.png` (no sideways scroll).

## Not in this release (next part, word codes)

Jason, ~16:15 UTC: trvgo.us/claim is just one of our own codes. Next release: an optional Word on Make it (letters,
3-40, lowercase, not a 6-character code shape, not a shop's name or another code, not 'staging'); a word reserved
against shops and member codes while ours, and kept on Assign; C1's WORD_PAGES map in `trvgo/index.php` replaced by a
lookup of our codes by word; 'claim' made by the release through the same function, idempotent (opens /claim.php,
"Claim a Traversence business listing"); a switched-off word shows the normal "not active" page with a link to
traversence.com; the QR download for any code. It changes the router and shop naming, so it's its own release and
session. Then C2c: Offer for a price (the CFO's pricing).

## What the system learned

- A create dialog had no way to say what its button does or to check a field as it's typed, and a tool had no way to
  list a further permission; all three are now generic (`create.go`, a field's `'check'` + `create.check`, `'rules'`).
- admin-kit spell-checks any field whose name isn't in `NOT_WORDS`: name link fields `link`, account fields `email…`.
- No host denylist or safe-browsing check existed; `app/data/own-code-denylist.txt` is the first, for our codes only.
