# #322 C2 follow-up: New GO code of ours, its Opens field (release trvgo-claim-c2b)

Built on Sync: 2026-12-30 16:00 UTC (edb7f99), from Jason's screenshot of Release #902's dialog.

- **Opens is a link** (R25): the field is named `link`, which admin-kit's `NOT_WORDS` leaves out of spell check (create and Repoint).
- **What it takes** (`OwnCodes::target`): a path, a traversence.com address (with or without https://), or a trvgo.us word
  (`trvgo.us/claim` → `/claim.php`, query kept, `ShortCodes::wordPage`). Refused with a plain sentence offering the page:
  a trvgo.us code (the page it opens, when known), a storefront, trvgo.us alone, a business's listing page
  (`/listing/view.php`, `/listing/location.php`; CFO move 625: free codes never replace the QR plan), admin, API, other sites.
- **The line under Opens** (`OwnCodes::check` through the admin endpoint's new `fieldcheck`, read only, behind `.create`):
  a create field marked `'check'` (index 5) gets it; the tool's `create.check` answers.
- **The button**: `create.go` ("Make it"), passed by widgets.php; admin-kit falls back to the label.
- **Ours** (`OwnCodes::is($c, $pdo)`; CTO move 626): its payload's `by` must be a staff login (`staff_accounts`, active
  or not, so a code outlives its maker).
- Renders: `dialog-1280.png`, `dialog-390.png` (no sideways scroll).

## What the system learned

- A create dialog had no way to say what its button does or to check a field as it's typed; both are now generic
  (`create.go`, field `'check'` + `create.check`), so the next tool reuses them instead of a one-off.
- admin-kit spell-checks any field whose name isn't in `NOT_WORDS`: name link fields `link`/`url`, never `to`.
