# #2563: support queue release 3c, the title's pencil with a reason and Undo (design #2487 B15, C4)

**Status (11:52 UTC, session_01CXLi5gvhKLzenPqmh8fCFw): live.** Release #880, PR #2998 merged 10:49 UTC, zip sha256 71d65da75054158b6737a3cda561f45d33ecfd0b34531e0e4615150d360f02ae, built on ef65d1b (after #2583). On the mirror's Sync 2026-12-26 10:52 UTC (832a2f7) all six files are byte-identical to the build (`handoffs/2563-release/files/`). Claims returned. Gates: planning Go (ADR manager, after its masking condition 23124), design approved (PM, its thread-wording condition applied), Tier 4 Go 23149 (CTO, after No-go 23125 on masking), build Go (Release & QA). #2563 is at confirmation (live-read support at 1280 and 390, release.json's done_when_live).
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
- **A new column that holds typed words is under the CFO's condition 1 (22517)**: planning and Tier 4 both caught a title stored raw. Any text a person types into support_* goes through SupportQueue::maskCards before it is stored, and its column joins maskStored's list (its one pass is already done on live, so masking on write is what protects a new column).
- **A thread line written by the applier ("Applied (page, Sam): set_field: …") is the record, not people's words**: the design check asked for a display line ("Sam changed the title from … to …") with the raw line kept in its fold. Other set_field lines (tier, Done-when) still show the raw form: a candidate for one wording function.
- **A branch's copies of shared tests go stale while another release lands**: founder_wait and founder_page "failed on live" only because this branch predated #2583's test updates (move 23147, not a fault). Before calling a failure live, run main's copy of the test, not the branch's.
- **Gates given on one sha are spent by a rebuild**: three shas were gated here before the final one; when a block (another release on the same file) forces a rebuild, say so with the first ask, so gates wait for the final sha (the CTO did).
- **A claim on a file's (top) blocks even a constant**: #2583 held SupportRun.php's between-functions text, so SET_FIELDS and a new const were refused; the change went inside claimed functions (applyActions, a new titleMax()) with comments inside the bodies.
- **A form inside the phone's flex column overflows when its inputs are width:100% without box-sizing**, and a `.ts` hint (nowrap) inside a label pushes the page sideways: the browser test measures the form's box and the page's scrollWidth.
- **The test fixture's subject decides the heading**: shortTitle keeps the whole subject when its first sentence is under 12 characters ("Hours." …), so a test asserting the first sentence alone fails on live behaviour; assert what shortTitle gives.
- **The tab can be tested without the admin shell** by running `website/admin/support-ticket.php` in its own process with stand-in `admin-hub.php`, `sections.php` and `support-ticket-visibility.php` that record the title passed to `tv_admin_start`.
