# Plan: Traversence's identity, the sealed EIN (Work queue, queue moves 198–201)

Builder session_01CXLi5h6GHGHKnWpVKCaJGw, 2026-12-03, on the 20:21 UTC sync (5fc2218). Ticket: "Traversence's identity:
TRVGO LLC entity facts and the sealed EIN" (due 2026-12-15; lane accounting-manager). Tier 4: the CIO's (6), territory 5 Privacy and identity, with the CFO (4) consulted
(the ADR manager's correction, 20:25 UTC: `handoffs/approval-matrix/matrix-2026-12-03.md` rule 5, from 0180 §4).
Goal: Launch Checklist F.6 (tax) and payments go-live (move 198). Done when: Jason enters the EIN once; only its last 4
show; a full view by the CFO's role is logged; the CP 575 is on the record (move 198).

## What's already set (cited, not reinvented)

| What | Source |
|---|---|
| Traversence's identity lives in System Configuration; the legal name goes there when Jason sets it | decisions/0142 §1; `EnvSettings` LEGAL_* (`sync-app/lib/EnvSettings.php:50-55`) |
| A tax ID is sealed with `MarketPay::seal`, only its last 4 ever shown | 0142's INFORM note (2026-11-04); `Inform::certify` (`sync-app/lib/Inform.php:86-89`) |
| Not in `.env` or Settings: .env values are plain text | move 198 (the ADR check of 19:14 UTC) |
| Access through `Access::can()`, disallowed actions greyed with the reason | R14; `sync-app/admin/Access.php:80` |
| The CFO's lane is Finance (`fin`); Executives pass every `can()` rule | `Bookkeeper::VIEW` (`sync-app/lib/Bookkeeper.php:18-21`); `Access.php:90` |
| Secrets hidden until asked, Show/Hide | R30; `js/tv-password.js` |
| One uploader; staff files belong to the record; private documents kept like a claim's (locked folder, 0600, private S3) | R31, 0127; `Claims::document` / `lockedDir` (`sync-app/lib/Claims.php:481, 975`); decisions/0123 |
| The admin's one endpoint for GETs/POSTs of a section | 0109 A5; `sync-storage/admin/api.php` |
| E-file, e-pay and TIN matching only from about Dec 17 | move 200; `design/ein-application-reference.md` §1.11, §4 |
| Times stored with the device's zone and shown labelled | R27 |
| How the EIN process and an identity check trip people up (checked at Confirm) | `design/ein-application-reference.md` §3; `design/identity-verification-reference.md` §2 |

## Build (one release, `company-identity.zip`)

1. **`app/lib/CompanyIdentity.php`** (new): table `company_identity` (one row per fact: `ein`, `cp575`) and
   `company_identity_log` (every set, replace, put-back, full view, document add and open: who, when, zone, last 4).
   - `setEin()`: **the Founder's own staff login only** (`Access::isFounder()`; "Jason types it in himself"). Accepts
     what people type (`12-3456789`, spaces) and keeps the 9 digits; refuses anything else saying why. Sealed with
     `MarketPay::seal`; last 4 kept in the clear. Replacing keeps the one before, sealed, so **Put back** undoes it (R23).
   - `reveal()`: Access::can(`config.identity.ein_full`, min executive, Finance), **narrowed in code** to a person's own
     active staff login that is the Founder, or an Executive in Finance (the CFO's role): `can()` alone passes every
     Executive, and the Team's agents act through `canAs()`, never this. Refused from the command line, so no job or
     agent can open it. Every view is logged before the value is returned.
   - The CP 575 (`company_doc` upload target): Founder or the CFO's role adds it; kept in a locked private folder like
     a claim's document; opening it is the same gate as the full view, and logged.
   - `TIN_MATCH_FROM = '2026-12-17'`: until then the card says what works now (banking) and what waits (e-file, e-pay,
     TIN matching for QuickBooks, Stripe and Square), with the date.
2. **`app/migrations/2026-12-03_company_identity.sql`**: the two tables, add-only, safe twice (R11, R34).
3. **`app/admin/identity-console.php`** (new) and **System Configuration → Company identity**
   (`/admin/config/identity`, `manifests.php`, `sections.php`): the legal identity as Settings holds it (read only, its
   Edit opening Settings in a drawer); the EIN card (last 4, who set it and when; the Founder's entry box, a password box
   with Show/Hide; **Show full number** for the allowed roles, hidden again after 60 seconds or on Hide; greyed with the
   reason for everyone else); the CP 575 (add or replace, open); the log.
4. **`sync-storage/admin/api.php`**: `config/identity` actions `set`, `putback`, `reveal` (POST) and `doc` (GET).
5. **`app/lib/upload-targets.php`**: target `company_doc` (PDF, JPG, PNG; 25 MB).
6. **`faq.md`**: "How do you keep tax ID numbers safe?" (ours and sellers': sealed, last 4, every full view logged).
7. Tests: `tools/identity-tests/identity.php` (sealing, last 4, who may set and see, every view logged, CLI refused,
   put back, the document gate, the date line, the page at 1280 and 390).

## ADR manager's check (2026-12-03 20:25 UTC)

Plan checked. The section through the manifests is SET (R14, 0109). Who enters it and who sees it is SET by move 198, and
the CLI refusal fits 0180's note G12. The 60-second hide sits within R30 and is stated in faq.md. The entity facts are
right as a suggestion only. One correction: Tier 4 is the CIO's (territory 5), with the CFO consulted.

## Suggest a change to 0142 §1 (not applied; its tier decides)

"Suggest a change to 0142 §1: Traversence's legal entity is **TRVGO LLC**, an Arizona LLC (Arizona Corporation
Commission, effective 2026-12-03, perpetual, member-managed; Jason Layne De Graff member, organizer and statutory agent),
DBA Traversence; EIN issued 2026-12-03 (single-member LLC, disregarded entity), held sealed in System Configuration →
Company identity. LEGAL_NAME becomes 'TRVGO LLC, DBA Traversence' when Jason enters it in Settings." Sources: moves 191,
195-197, 200. Shown nowhere on the site until decided.

## Not in this release

The entity facts as data; any outside TIN check (QuickBooks, Stripe, Square); the operating-expense register.
