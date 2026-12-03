# create-new-ticket-afix: Create new ticket as a conversation (the Builder, session_01CXLi5hH6efF1azQrLpNVoi, 2026-12-03)

Ticket: "Create new ticket: founder intake with four intents, …" (task-seed-13; back at Building after #385's rollback, CEO
move 8; taken, queue move 13). Ruling: decisions/0180's note of 2026-12-02 ~22:20 UTC (#1844). ADR manager: already set,
cited in release.json. Built on Sync: 2026-12-03 02:11 UTC (daf11fb). Zip: `create-new-ticket-afix.zip` (in `releases/inbox/`).

| File | What changed |
|---|---|
| `app/lib/TicketIntake.php` | #385's, extended in place: `start` (Title, Type, words), `say`, `thread`, the PM's `answer` (rules at $0; Claude through `AiClient::allow('ticket_pm')`, 40 a day, recorded in ai_jobs), `gaps` per Type, `learnedTier` (pm_tier vs the Founder's approved tier, 2 or more), `kept` fields, screenshots, area editable, Approve Founder-only |
| `app/admin/control-console.php` | `tv_cb_workqueue`: Create new ticket (Title, Type, Tell the Project Manager, files; no gauge list); `tv_cb_wq_drafts` (New tickets), `tv_cb_wq_intake` (thread, reply, What the PM understood, conflicts, Adjust with a grouped area choice, Approve greyed for non-Founders); `?wqdraft=<id>`; CSS |
| `website/admin/api.php` | `istart`, `isay`, `iedit` (+ gauge), `iundo`, `idiscard`, `irefrm`, `iapprove` (Access::isFounder) |
| `website/js/admin-control.js` | the intake form, the thread's reply, files through TvUpload, Adjust, Esc |
| `app/lib/upload-targets.php` | `ticket_ref` (md, txt, pdf, docx, png, jpg, webp, gif; 5 MB) |
| `app/lib/staging-tables.php` | `control_ticket_msgs` as records |
| `app/migrations/2026-12-03_ticket_thread.sql` | the thread table; pm_tier, kept (guarded) |
| `app/ui/faq.md` | "How do I create a new ticket?"; the Work queue entry says Create new ticket |

Tests: `php tools/create-new-ticket-tests/afix.php <live sync-app> handoffs/create-new-ticket-afix/build` (57, MariaDB);
`php tools/create-new-ticket-tests/afix-press-page.php /tmp/cnt-<pid> <dir>` then `node afix-press.js <build>/website/js/admin-control.js <id> <dir> [screens]` (28 presses at 390 and 1280). Screens: `screens/`.
