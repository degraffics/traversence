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
  Permissions through a tool's new `'rules'` (sections.php). A member by email or a business by listing number, a free
  grant with a reason; the payload keeps who, when, why and the account; the drawer of an assigned code offers Undo while
  it's still with that account (`assign_log` keeps each). Once theirs it's a dynamic code under their rules. No pricing.
- **Ours** (`OwnCodes::is($c, $pdo)`; CTO move 626): the payload's `by` must be a staff login (`staff_accounts`, any status).
- CFO move 625's refusal of listing pages is dropped (Jason superseded it).
- Renders: `dialog-1280.png`, `dialog-390.png` (no sideways scroll).

## Not in this release (next part, c2c)

'claim' as one of our own codes (counted with `?src=qr` told apart, repointable, switch-off falls back to /claim.php,
QR for `https://trvgo.us/claim?src=qr`, the router reading the record before C1's map) changes `trvgo/index.php` and
the scan counting: a separate release, sized for a fresh session.

## What the system learned

- A create dialog had no way to say what its button does or to check a field as it's typed, and a tool had no way to
  list a further permission; all three are now generic (`create.go`, a field's `'check'` + `create.check`, `'rules'`).
- admin-kit spell-checks any field whose name isn't in `NOT_WORDS`: name link fields `link`, account fields `email…`.
- No host denylist or safe-browsing check existed; `app/data/own-code-denylist.txt` is the first, for our codes only.
