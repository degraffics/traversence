# Direct upload r3 (ticket #2261): the Release step's fallback. PLAN (Planning gate; nothing built)

Mockup: `design/direct-upload-r3.html` (screenshots `direct-upload-r3-1280.png`, `-390.png`). Goes to the Senior CEO before any build.

## Rulings (Jason, 2026-12-18, via the Senior CEO; recorded on #2261, moves 20403)
Quoted there. In short: direct upload is the Release step's fallback; "mostly good, but we should have manual upload as an option to push files when these events are triggered."

## What is already set (R3)
- **0184 §6** route (logged as a delivery, byte-checked, recorded on the ticket, refusals kept, ticket to Verifying). **0184 §4 / 0183 §6** claims: taken at planning by `checkout.py`, held in git (`releases/checkouts.json`); the site only reads them (`Checkouts::now`). **R10** zip refusals; **R14** section `directupload` in the manifests; **R23/R24** next-step status line (`data-tv-status`, `TvAsk.say`, `TvAsk.gate`, `TvAsk.busy`); **R26** every refusal names a way forward; **R31** one uploader (`site_zip_direct`); **R37** PHP 8.0.
- r1/r2 (#785): `DirectUpload`, `/api/direct-upload.php`, console, tests. The step-up code stays removed.

## Plan
1. **Entry**: `?ticket=N` (link from the old Work queue's ticket view). Never typed, never created here. No ticket: a list of the Founder's open tickets that pass the prerequisites.
2. **Prerequisites** (`DirectUpload::prereqs($pdo,$id)` → named items, each ok/missing with the way forward): ticket open; past Evaluating (live stages: Building or later, since Evaluating is the live Planning; Verifying = the live Confirmation until 0184's statuses are built); Done-when set; a reason of the four chosen (select) plus a sentence; every file held by this ticket (check 4).
3. **Two ways to send**: (a) the ticket's package, the release zip in `releases/inbox` / the delivery log named by the ticket's release, already through `send.py`; (b) manual zip or individual files through `site_zip_direct` (extended to accept loose files: packed into the same read path). Same `DirectUpload::read` refusals.
4. **Claims**: read only (`Checkouts::now`). A file not held by this ticket, or held by another: the page names which ticket and who (and until when), offers "open its thread" or "drop that file", never takes the claim. No new write path. `apply` refuses on the server too (not only the page).
5. **After**: delivery logged (existing), byte check by the site's existing check, ticket to its Verifying stage, claims return by `release-live` as today; at once on Undo. A linked "fix what forced it" ticket opens via `TicketIntake::fromSession`, citing the reason and linked to the first.
6. **Status line**: always the next step; one `data-tv-status` per card.

## Open points for the CEO (my defaults stated)
- Can the page verify the reason (e.g. staging "couldn't check")? Default: the Founder chooses; the page shows the evidence it can read (release state) but does not block.
- "Past Evaluating" mapped to live stages as above; confirm.
- The linked ticket's title/area default: "Fix: <reason> (direct upload on #N)", area records.
- Package source for (a): needs the ticket's release zip name; default read from the ticket's `rel` (GaugeTasks::release).

## Done-when (page, account, width, element, expected, stage)
1. `/admin/config/directupload?ticket=<qualifying>` · Founder · 1280, 390 · `#du-ticket` shows the ticket number as text (no input) · and `#du-pre li` lists 5 items each with ok or a named missing · tests (`page.php`, `page.mjs`).
2. Same · ticket at Planning, or no Done-when · `#du-pre` names the missing item with its way forward; both send buttons `disabled` with that title.
3. Same · a file held by another ticket · `#du-claims tr` for it shows `tag bad`, the holder's ticket and who; both buttons disabled; no claim written (no call to `DocsRepo` for checkouts).
4. Same · all files held by this ticket · package button enabled; one click after `TvAsk.gate` applies; delivery `deliveries/direct-*.json` exists; ticket record written; linked ticket opened (`TicketIntake` seam called once with the reason).
5. Manual: one loose file and one zip each apply; a zip with a migration, `bootstrap-super-admin.php` or a path outside the three roots is refused (existing cases) · gate.php.
6. `/admin/config/directupload` no ticket · Founder · lists qualifying tickets (stub rows) with Open links.
7. Non-Founder (Test Executive) · 1280, 390 · every control `disabled`, `title` = "Only Jason (the Founder), signed in on the Founder's own staff login"; `scrollWidth <= 390`; `.ak-card` margins 3px · staging.
8. Every `[data-tv-status]` text begins "Next:" and never contains "Success"; source has no `alert(`, `confirm(`, `prompt(`.
9. Undo returns the claims at once (release record) · gate.php.
10. Live: no upload made by me; Test Executive read after Live (check 7).

## Next gates
Mockup → CEO (this) · Build (tests PHP 8.0) · Package (`send.py`) · Release · Verifying (independent).
