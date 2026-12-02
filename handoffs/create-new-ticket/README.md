# create-new-ticket: the Work queue's founder intake (the Builder, session_01CXLi5kymiEd2jbv847PGfa, 2026-12-02)

Ticket: "Create new ticket: founder intake with four intents, reference uploads and a draft preview before anything is queued"
(seeded with queue.py, move 4, and by this release's migration, `handoffs/task-seed-13`, since queue-pull isn't live; ADR check: open, `adr-check.md`). Jason's direction of ~20:15 UTC through the CEO (20:40 UTC); his OK
to go live once its checks pass, this ticket only. Brief: `handoffs/create-new-ticket-brief.md`.

Built on Sync: 2026-12-02 20:58 UTC (51e34e6). Zip: `create-new-ticket.zip` (no review stop).

| File | What changed |
|---|---|
| `app/lib/TicketIntake.php` (new) | drafts, the plan (TeamRunner::tier, decisions, CLAUDE.md rule words, Checkouts), edit, references, Undo, Discard, Approve (GaugeTasks::add + edit + adrAttach + flag), Undo of Approve |
| `app/admin/control-console.php` | `tv_cb_workqueue`: Create new ticket (intents, the intent's area, Preview the draft), the draft box, the drafts line, CSS; new `tv_cb_wq_drafts`, `tv_cb_wq_intake`; `tv_admin_mod_control`: `?wqdraft=<id>` |
| `website/admin/api.php` | config/control: `idraft`, `iedit`, `iundo`, `iapprove`, `idiscard`, `irefrm` |
| `website/js/admin-control.js` | the intake's form submit, the panel (open, close, words, save, undo, remove, discard, approve), uploads through TvUpload, Esc |
| `app/lib/upload-targets.php` | target `ticket_ref` (md, txt, pdf, docx; 5 MB; the board's permission; a draft only) |
| `app/lib/staging-tables.php` | `control_ticket_drafts`, `control_ticket_refs` as records, with their links |
| `app/migrations/2026-12-02_ticket_intake.sql` | the two tables (create only, safe twice) |
| `app/ui/faq.md` | "How do I create a new ticket?" (`faq-entry.md`); the Work queue entry's words say Create new ticket |

Kept from Add a task: the four fields, Type, A new area…, Cancel, ×, Esc, ✎ Edit on rows (it reuses the form's select).
Changed: the button's name and the submit (a draft first, Approve queues it). Approve is open to whoever could Add a task
(the board's permission), as before.

Tests: `php tools/create-new-ticket-tests/intake.php <live sync-app> handoffs/create-new-ticket/build` (80, MariaDB, fake
GitHub); then `node tools/create-new-ticket-tests/press.js <build>/website/js/admin-control.js $(php tools/create-new-ticket-tests/press-page.php /tmp/cnt-<pid>)`
(15 presses at 390 on the rendered section, server stubbed). Screens: `screens/wq-1280.png`, `screens/wq-390.png`.
