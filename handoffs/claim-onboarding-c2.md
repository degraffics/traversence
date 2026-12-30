# claim-onboarding, release C2: our own GO Codes

Ticket: support #322 (claim-onboarding; ADR check move 569 and its addendum). Builder session_01CXLi5iGUxkHY1buEkHkQHA. Built on Sync: 2026-12-30 14:46 UTC (mirror 4c81a18). Zip: `releases/handover/trvgo-claim-c2.zip` (sha256 070acb00f9ce141a129f6011b3c99482beb461ddfc1b9ea4936eb592f588b29d).

Jason, 2026-12-30: "our own GO code creation path bypasses the cart and always makes dynamic codes" (the business card's QR, issued before printing).

- `app/lib/OwnCodes.php` (new, beside ShortCodes: C1 held it when C2 started): a `short_codes` row of kind url, dynamic 1, owner_user_id and entity_id NULL, payload `{"system":"traversence","by":…,"history":[…]}`. No schema change. `create`, `repoint` (keeps the last 20 for Undo), `undo`, `setActive`, `stats` (30 days by device), `files` (PNG 2400 px; SVG through 0094's size picker). Opens a traversence.com page only (`ShortCodes::sitePath`, NO_SHARE kept). Nobody's own list or rights touch it (`listFor`, `mine`).
- `app/admin/tools.php` `market/codes` (R14: Market 360° → GO Codes & short links, an existing section): **New GO code of ours** (page, title, look) under `market/codes.create` (it replaces the create button that only linked to /admin/short-codes.php; that page stays linked from every code's drawer); an Ours filter; for ours, the drawer shows scans and print files and offers Repoint, Undo, Rename, Switch off/on under `market/codes.edit`. Other codes' drawers are unchanged. Defaults: Staff in Operations, Sales or Content (the CTO confirms).
- FAQ: `080-go-codes-and-short-links/0136-what-are-traversence-s-own-go-codes.md`.
- Test: `tools/trvgo-tests/own-codes.php <root>` (27 checks over the live mirror with the zip laid over).
- Design gate: `handoffs/322-c2/own-go-codes-1280.png`, `-390.png` (from `own-go-codes.html`).
- **0094 note, waiting:** `handoffs/322-c2/0094-note.md` is the amendment, word for word. A handover PR may change only its pair, handoffs/ and tests, so it goes onto `decisions/0094` in a docs PR once this one is merged (R2: one open PR at a time).

## Not checked
No live read: the drawer's acts with empty asks (Undo, Switch off) are drawn by the admin's DetailPanel as other tools' are (`'asks' => []`, `'go'`, `'danger'`); the Verify read at 390 confirms it.

## What the system learned
- A builder whose file is held by an earlier release of the same ticket can build beside it (a new class) instead of waiting; the claim check said so, and it kept C2 off C1's critical path.
- A handover PR can't carry the decision amendment its own release records (EXTRA_OK: handoffs/ and tests only), so every release with an ADR note needs a second PR after it; the note waits in handoffs/ meanwhile.
- `checkout.py` claims a tools.php entry only by its quoted key (`app/admin/tools.php::'market/codes'`); the unquoted form is accepted at claim and then fails the zip check.

- The start record came late (move 637, after the release-send refusal of head aa80e295): a builder records `start` on the ticket at its first step, before any claim.
