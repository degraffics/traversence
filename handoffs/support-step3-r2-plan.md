# Support queue step 3, r2: the direct upload page: PLAN (Planning gate; nothing built)

Ticket: "Support queue step 3: release-path fixes" (r2 of 2, same ticket). Built on r1, live as release #784 (byte-checked by an independent verifier at mirror 83f0df7). Mockup: `design/support-step3-r2-direct-upload.html`; it goes to the Senior CEO before any build.

## What is already set (cited, never reinvented: R3)
- **decisions/0184 §6** the route: Founder (or a session on his recorded direction), bypasses staging and Verifying, logged as a delivery so the sync keeps it, recorded on its ticket (who, why, files), never skips the refusals on drops, secrets, `bootstrap-super-admin.php` (R10), and the ticket goes to Verifying afterwards. r1 built the library, endpoint and uploader target (`DirectUpload`, `/api/direct-upload.php`, `site_zip_direct`); r2 is the page that draws them.
- **decisions/0109 / R14**: a section of the Config module in `app/admin/manifests.php` (key `directupload`, `[['html','tv_admin_mod_directupload']]`), no page outside it; `Access::can('releases.direct_upload', founder)` plus `Access::isFounder()` (the pattern of `public-lock-console.php`); disallowed actions greyed with the reason.
- **R24** no `alert/confirm/prompt`: Undo through `data-confirm` / `TvAsk.gate`, notices `TvAsk.say`, status line `data-tv-status`, busy `TvAsk.busy`. **R31** the zip goes `js/tv-upload.js` → `/api/upload.php` → target `site_zip_direct` (ctx: ticket, reason, code). **R23** see it, do it (one button), confirmed by a real check, then the next step; Undo only because it can be undone. **R15** is for record pages: this is a section, not a record, so no command strip. **R17** at 390: cards edge to edge, 30px round icon actions, flat SVG icons, no sideways scroll. **R25** the reason field `data-spell`. **R27** times `data-tv-time`. **R26** every refusal says the way forward. **R16** a FAQ entry from a visitor's view is not applicable (staff-only page): none, said here.
- **Jason's ruling, 2026-12-18 ~15:45 UTC (relayed by the Senior CEO), on the emailed step-up code:** "uneccessary. I am logged in and this gate is not needed." The code is removed from the page and from r1's library and endpoint (`DirectUpload::begin`, the code check in `apply`, the verify seam, the `code` action of `/api/direct-upload.php`); the Founder's sign-in plus `Access::can('releases.direct_upload')` is the gate.
- Not set, so not built: a Permissions row for `releases.direct_upload` (default founder stands), any Founder-delegation to sessions.

## Done when (each a defined check: page, account, width, element, expected, stage)
1. **Manifest** · `/admin/config/directupload` · any staff · n/a · the Config section list has "Direct upload" · `Access::canOpen('config')` shows it; the page title is "Direct upload" · staging.
2. **Greyed for everyone but the Founder** · same page · Test Executive (`executive`) · 1280 and 390 · `[data-du=submit]`, `[data-du=code]`, the Choose-zip button and the Undo icon are `disabled` with `title` = "Only Jason (the Founder), signed in on the Founder's own staff login" · staging (no test Founder login exists: the Founder path is check 4).
3. **Phone** · same page · Test Executive · 390 · `document.documentElement.scrollWidth <= 390`; `.ak-card` left and right margin 3px · staging.
4. **Founder path, rendered with real classes and seams** (`tools/support-step3-tests/page.php`, 16 checks, and `page.mjs` in a browser at 1280 and 390, 20 checks; no MariaDB): the submit button is disabled until ticket and reason are present (no code field); the zip is chosen after one `TvAsk.gate`; a history of one live and one undone upload shows Undo only on the live one; each row shows its ticket link, reason, file count and a `data-tv-time`; the page source has no `alert(`, `confirm(` or `prompt(` and Undo carries `data-confirm` · stage: before send.
5. **The action works end to end through the page's own endpoints** (`gate.php`'s direct-upload cases, 72 pass: the code cases removed): apply, delivery logged, ticket recorded, Undo restores and logs · before send.
6. **Live** · Jason's own first use is his call, never mine (live-site actions only on Jason's call, R7): I read the page as the Test Executive on staging after Live and report what it shows; no upload is made.

## Follow-ups (from the Senior CEO, 2026-12-18)
- `Releases::pages()` falls back to `/` and `/faq.php` for API-only releases, so one transient timeout there pauses an unrelated release (release #784 paused at 15:20:29). A fix is its own ticket; not in r2.

## Next gates
Mockup to the Senior CEO (this gate) → Build (page, manifest key, tests) → Package (`send.py` door: scope, tests, evidence, base) → Release → Verifying (independent).
