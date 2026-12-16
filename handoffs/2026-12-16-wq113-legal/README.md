# #113: the legal texts published for launch (for the Design reviewer and the Tier 4 legal/privacy review)

Built on Sync 2026-12-16 17:38 UTC. Ticket #113 (#1164 the Resolution; Jason's ruling A, move 13858; his values, move
13920). decisions/0142's note of 2026-12-16 (commit 14ecc27).

## What publishes

All five legal texts as **v2026.1**, in effect the day the release reaches the site, through 0142's own mechanism
(`LegalTexts::publish`; the version record and the acceptance log unchanged): Platform Terms (`/terms.php`), Privacy
Policy (`/privacy.php`), Seller Agreement (E-commerce setup step 6; **needs acceptance**, so a business that accepted the
draft accepts the published version before its next publish), the store-policy master and the checkout line. Sign-up
then records `account_terms` against v2026.1 (not 'site'); checkout records `<line>|<terms>|s<store>` against it.

How: `LegalTexts::launch()`, run once from `seed()` (as its ADDED/REWORDED steps), under a MySQL lock: a text nobody edited
takes the first draft as kept in `legal-seed.php`; one a person edited keeps their words with Jason's values filled by
exact words; a text still holding a [bracketed] gap isn't published (logged). `LEGAL_PHONE` is set to (602) 708-3795 in
`.env` once, if Settings has none.

## Every wording change (no clause's substance changed beyond Jason's values)

**Terms:** "[30] days" → 30 (notice of a plan's price change); "[90] days" → 90 (GO Codes after closing); "[Sales tax on
plans: confirm with counsel]" → "Sales tax is added to plans where the law requires it."; the two "[confirm with counsel]"
markers (White Glove access-off; the deposit after the order is sent to be made) removed, the clauses kept as written.

**Privacy:** server records "kept for 30 days"; "Server records and backups: 30 days."; requests answered "within 30
days"; hosting "Bluehost; background work runs on Railway"; file storage "Cloudflare R2" (was Amazon S3, decisions/0151;
"in the United States" dropped, not on record for R2), also in the cookies section's list of services; email "Bluehost
for the site's own email; Amazon Web Services SES for personal and bulk email"; text messages "Twilio"; the EU/UK
representative placeholder removed (US-only launch). **Usage analytics:** every analytics mention is shown only while a
service is set up (.env `ANALYTICS_SRC`, decisions/0077): today none, so the summary reads "Videos from YouTube are off
until you say yes", the analytics cookie row, the Usage analytics section and the analytics share line are not shown.
Setting one up shows the wording with `ANALYTICS_NAME`; its cookies and policy link are then a new version's (0077).

**Markers removed:** the seed's "Drafts for the attorney's review" header; the editor's "draft for the attorney's
review" line (now: an attorney's review advised, not required, 0142's note); the Seller Agreement's "(coming next)".

## Screens (the published renderer, unchanged, with these texts)

`terms-1280.png`, `terms-390.png`, `privacy-1280.png`, `privacy-390.png`, `seller-1280.png`, `seller-390.png`: no
sideways scroll at 390 (scrollWidth 390).

## Tests

`php tools/legal-tests/launch.php <build app> <mirror sync-app>` on MariaDB: 42 checks pass (fresh site, safe twice, a
person's edits kept, a gap holds only its text, published by hand only marked, the lock, LEGAL_PHONE once, analytics on
and off).

## Result (2026-12-16)

Live as release #617 (`legal-texts-113b.zip`, main 4a3774f), 19:18 UTC; Sync 19:19 UTC byte-identical for all four files.
`/terms.php` and `/privacy.php` show "Version v2026.1 · in effect December 16, 2026", with no draft banner or bracketed gap.
The first send (#614) was withdrawn by the before-and-after check for the intended drop of the analytics cookie row.

## What the system learned

- A release that removes rows from a page on purpose names the drop in `release.json`'s `also_changes`
  (`{"page", "why", "fewer": "rows", "at_least": n}`): the before-and-after check then notes it instead of blocking.
- A data change made by code at first view (here `LegalTexts::launch`) runs on staging when the check looks, so the
  Done-when checks can read it there, and Publish carries the rows (content_templates is a records table).
- Open for the Design reviewer's follow-up: the legal pages' links were not checked against brand.md:98 (#92400E,
  underlined). From this container the Tailwind CDN is blocked, so the computed colour read here (browser blue) isn't
  the live one. A live read with the stylesheet is needed before opening a ticket for the renderer.
