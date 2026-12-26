# #2563: support queue release 3c, the title's pencil with a reason and Undo (design #2487 B15, C4)

**Status (10:40 UTC: rebuilt on ef65d1b after #2583; earlier 08:35 UTC: card numbers in a title masked for planning 23124 and Tier 4 23125; earlier 08:25 UTC, session_01CXLi5gvhKLzenPqmh8fCFw): built and handed over** on live 6867c56 (Sync 07:04 UTC). **The zip check blocks it until #2583 (founder-actor-role-2583, also app/lib/SupportRun.php) is live: then rebuild with edit.py on the new Sync, rerun, rezip, re-gate the new sha.** SupportRun's class top (SET_FIELDS, held by #2583's claim) is left alone: applyActions takes 'title' beside SET_FIELDS, and the limit is titleMax(). Zip
`releases/handover/support-title-edit-2563.zip` (copy and parts in `handoffs/2563-release/`), sha256 in the handover PR.
Waits on: planning (ADR manager), build (Release & QA), Tier 4 (the CTO: privacy of a private ticket's title in the tab, search and thread), design (PM, shots in `2563-release/shots/`).

## What it does
- `support_tickets.title` (VARCHAR(255) NULL), added by `SupportQueue::ensureTaskColumns` when missing, guarded by information_schema (R34), safe twice; it runs itself (R11). No row changes.
- `set_field title` through `SupportRun::applyActions` (new `setTitle`): page only (code and agents refused), a reason required, 4–90 characters (refused with its length, never cut), "already that" refused. Line: `Title: "<old>" to "<new>" (why: …)`; undo_data keeps the stored old value (NULL = the subject's first sentence).
- `undo`: refused while the title changed since; brings the old value back.
- The pencil beside `#st-h1` (1280) and the phone's title (`.st-mtw`, 390); form `#st-ttlform` (Save title, Cancel, Esc); greyed on a merged ticket; private pages never reach it (the API's `access()` check refuses outside staff too).
- Search (`listByStatus` q) matches the title only where the subject would match (`$open`).
- Tab: `website/admin/support-ticket.php`: `<title> · <number>` for full access, else `Support ticket <number>`; no `access()`: the number.
- FAQ 0165 (new), 0160 (no longer "coming").

## To rebuild
`python3 handoffs/2563-release/edit.py <root>` on a fresh copy of the newest mirror (`<root>/app` = sync-app, `<root>/website` = sync-storage), then
`php tools/support-step5-tests/support_title_edit-test.php <root>/app <root>/website <shots>`, and the suite listed in release.json's evidence; rezip from release.json's scope.

## What the system learned
- **A claim on a file's (top) blocks even a constant**: #2583 held SupportRun.php's between-functions text, so SET_FIELDS and a new const were refused; the change went inside claimed functions (applyActions, a new titleMax()) with comments inside the bodies.
- **A form inside the phone's flex column overflows when its inputs are width:100% without box-sizing**, and a `.ts` hint (nowrap) inside a label pushes the page sideways: the browser test measures the form's box and the page's scrollWidth.
- **The test fixture's subject decides the heading**: shortTitle keeps the whole subject when its first sentence is under 12 characters ("Hours." …), so a test asserting the first sentence alone fails on live behaviour; assert what shortTitle gives.
- **The tab can be tested without the admin shell** by running `website/admin/support-ticket.php` in its own process with stand-in `admin-hub.php`, `sections.php` and `support-ticket-visibility.php` that record the title passed to `tv_admin_start`.
