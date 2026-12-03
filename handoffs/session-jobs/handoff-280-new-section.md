# Hand-off: #280, before-and-after check: a section missing from the live manifest is new

Builder session_01CXLi5kGBAiRVN1Npcrx16u, 2026-12-03. Merged: PR #1974 (squashed into `main`).

## State

| Step | State |
|---|---|
| #280 fix | In `main`. `beforeafter.mjs` reads `exp.new_pages` and compares those pages as new; `reach.py` `new_sections()` fills it (admin sections not in the live manifest, plus release.json's `new_pages`) |
| Tests | `tools/piece3-tests/new-section.test.mjs` 6/6, `compare-fewer` 33/33, `reach_test.py` 25/25. `beforeafter.test.mjs` (browser) ran 30+ min here without a result: not read, rerun it where it's fast |
| #218 resend | **Not sent: the zip check refused.** `company-identity-2.zip` rebuilt on the 21:32 UTC sync (ff3bfac); `staging-tables.php` and `faq.md` re-applied on the live copy in `handoffs/company-identity/release/` (uncommitted until sent). No override flags used |

## Why #218 wasn't sent

The zip check says "BLOCK another session's zip, not live yet, has the same files": `twilio-verify` (#203, claimed by
session_01CXLi5k72kgy5ZvE5C1LVgf) holds `app/lib/staging-tables.php` and `app/ui/faq.md`, and the old `company-identity`
zip still counts as in flight despite `"replaces"`. Waiting for #203's upload and the sync, then rebuild those two files
on the live copy (re-add the 2 NEVER names, the 2 FAQ entries) and send (steps in handoff-ein-identity.md).

## What the system learned

- **A section missing from the live manifest is new.** The check now says so by itself (reach.py reads the live manifest);
  its standards, access, 0066 and errors still apply, and no drop, data or drift rule reads the fallback page.
- **`replaces` doesn't clear the replaced zip from the zip check's in-flight list** for the same files: it still prints
  `company-identity (this copy, origin/main)` as a block. For the Release & QA lane to ticket.
- **Two releases touching `staging-tables.php` and `faq.md` serialise** until the first is live and synced.
- The browser test `beforeafter.test.mjs` is too slow to gate on in a cloud session.

## Added to #218 (session manager, 21:58 UTC)

After #218 is live, as part of its Confirmation, put TRVGO LLC's Articles of Organization
(`handoffs/company-identity/source/trvgo-llc-articles-of-organization-2026-12-03.pdf`; Business ID 25154308, filing
12032612034316) on the company record through the uploader (R31), next to the CP 575.

## Update, 22:03 UTC: #218 sent

#203 went live (release #409) and the zip check passed with no override flags. `company-identity-2.zip` (replaces
`company-identity.zip`), built on ff3bfac, is in `releases/inbox/`. Next: the site takes it onto staging; then #218's
Confirmation (the Articles step above).
