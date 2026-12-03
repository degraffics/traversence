# Hand-off: #218, Traversence's identity: the sealed EIN (company-identity.zip)

Builder session_01CXLi5h6GHGHKnWpVKCaJGw, 2026-12-03. Built on the 20:21 UTC sync (5fc2218). Plan and ADR check:
`handoffs/session-jobs/plan-ein-identity.md`. Tests: `tools/identity-tests/identity.php`, 56/56 on a bench MariaDB.
Screens: `design/company-identity/` (1280 and 390).

## State

| Step | State |
|---|---|
| ADR manager's check | Set (20:25 UTC). Tier 4 corrected to the CIO (territory 5), with the CFO consulted |
| Design review (UI/UX manager) | Pass (move 663), after 8 changes (move 656) |
| Tier 4 (CIO, with the CFO consulted) | Pass, final (move 671; source read at ff63186; F1-F5 fixed) |
| Sent (send.py) | Sent with no override flags once moves 667/668 fixed the delivery records: PR #1966 (964c222), release #408 |
| On staging | Withdrawn by itself 21:16 UTC: the before-and-after check compared the new /admin/config/identity with the Control Board it fell back to before (move 699). company-identity-2.zip is ready (`replaces`), waiting on that check's fix |
| Live, synced, claims returned | — |

## What's in the release

New: `app/lib/CompanyIdentity.php`, `app/admin/identity-console.php`, `app/migrations/2026-12-03_company_identity.sql`.
Changed by adding only: `app/admin/manifests.php` ('config' → 'identity'), `app/admin/sections.php` (the require),
`app/admin/section-about.php`, `app/lib/staging-tables.php` (both tables Never), `app/lib/upload-targets.php`
(`company_doc`), `website/admin/api.php` (`config/identity`: reveal, doc), `app/ui/faq.md` (2 entries).

## Confirm: the references' "what tripped us up" tables

| Reference row | This build |
|---|---|
| EIN §3: a refusal with no reason | Every refusal says what's wrong and the fix ("that was 8", "never starts with 00: check the first two digits on the CP 575") |
| EIN §3: a name that had to match another agency's record | The box says which record to copy from: the CP 575 |
| EIN §3: strict characters per field | Dashes, spaces and dots are accepted and cleaned |
| EIN §3: a ZIP limited to 5 digits | No address fields here (the address stays in Settings) |
| EIN §3: "start a new application" | Replace, and Put back undoes it |
| EIN §3: the letter is never mailed | The CP 575 is kept on the record |
| Identity §2: the cause warned before the step | The help line sits above the box: 9 digits, as on the CP 575 |
| Identity §2: recovery stated up front | Put back; a seal the site's key can't open says "the Founder enters it again from the CP 575" |
| Identity §2: a mismatch naming both values | A replace names both last 4s |

## Admin's test

- **Not on record yet**: the Founder types it from the CP 575 and presses **Save it sealed**. Everyone else reads that
  the Founder enters it.
- **On record**: the last 4 show. The Founder and the CFO's role see **Show full number**; for others it's greyed,
  with the reason.
- **Until about Dec 17**: there's nothing to press. A TIN check that fails before then doesn't mean the number is wrong.
- **CP 575 not on the record**: **Add the CP 575** (the Founder or the CFO's role).

## Left for Jason (none blocks this release)

1. Enter the EIN at https://traversence.com/admin/config/identity#ci-ein once the release is live.
2. Add the CP 575 at https://traversence.com/admin/config/identity#ci-doc.
3. Type "TRVGO LLC, DBA Traversence" in Legal name at https://traversence.com/admin/config/settings, once the
   suggested change to 0142 §1 is decided.

## What the system learned

- **The before-and-after check reads a brand-new admin section as a drop.** Before the release, its address falls back to
  another section (here the System Control Board's 67 cards), so the new page reads as "fewer cards, rows, list". It
  should treat a section new in the release as new. Recorded on #218 (move 699), for the Release & QA lane (Tier 3).

- **A withdrawn zip stays "pending" in the zip check until its delivery record says so.** Six zips that are no longer in
  flight blocked this release (moves 667/668 ticket the cause). An agent overriding that with `--allow-pending` on
  another session's word was refused as overriding oversight; the fix belongs in the delivery records, not the flag.

- **`Access::can()` passes every Executive** (`Access.php:90`). A secret meant for one role must be narrowed in code, and
  tested with another Executive (the CTO) refused. Stated as a check in `tools/identity-tests/identity.php`.
- **An Assistant borrows the level of the person they assist** (`Access::who()`). A gate on a person's own role reads
  `Workspaces::levelOf(Access::staff())`, not `who()`. Tested.
- **Keep secrets away from jobs and agents with a CLI refusal plus a person's own active staff login.** `who()` reads a
  command-line job as the Founder, so `can()` alone would let a job through.
- **Privacy and identity is territory 5 (the CIO's), not money's.** A sealed tax ID or private document store gets the
  CIO's Tier 4, with the CFO consulted when it feeds payments. That's the ADR manager's correction, from the approval
  matrix's rule 5; the ticket had first named the CFO.
- **Test data must not match the page's own placeholder.** The first "page never holds the number" check failed because
  the test EIN was the placeholder `12-3456789`.
- **The admin kit's `.ak-b` overrides `[hidden]`.** A button toggled with `hidden` needs `display:none!important` in its
  own scope. Found in the 390 render, fixed before review.

## Resend steps (a fresh session, once the before-and-after check treats a new section as new)

1. Fetch `main` and the mirror. If `sync-app`/`sync-storage` changed since 5fc2218 in any file under
   `handoffs/company-identity/release/` (other than the new `CompanyIdentity.php`, `identity-console.php` and the
   migration), rebuild that file on the live copy, re-applying only this release's lines (see the PR #1966 diff).
2. Claim the files again (`checkout.py claim … --ticket 218`).
3. Run `php tools/identity-tests/identity.php <mirror>/sync-app handoffs/company-identity/release` on a bench MariaDB
   (expect 64/64).
4. Zip the folder as `company-identity-2.zip`. Its `release.json` already says `"replaces": ["company-identity.zip"]`.
   `cd handoffs/company-identity/release && zip -r -X /tmp/company-identity-2.zip release.json app website`.
5. `python3 tools/page-audit/send.py /tmp/company-identity-2.zip --mirror <mirror> --note "…"`, with no override
   flags, then PR and merge. The CIO's Tier 4 (move 671) and the design pass (move 663) still apply: the code is the
   same.
6. Once it's live: queue.py stage 218 confirmation. The Founder's steps are under "Left for Jason".

Claims were released at 21:19 UTC so #203 can send first.
