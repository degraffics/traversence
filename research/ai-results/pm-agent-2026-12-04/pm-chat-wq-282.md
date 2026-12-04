I have stopped without drafting edits for the Work queue page or the PM conversation.

The release this ticket asks for, (1)+(2), needs files I wasn't given. Writing edits against them from memory would put guessed code into production, and the OLD blocks could not be copied verbatim. The two earlier stopped drafts, b3-282 and b3-281, hit the same wall.

**What is attached**
- A partial `control-console.php` covering lines 1378–2208 (`tv_cb_wq_*`)
- The wq part of `admin-control.js` (lines 480–1120)
- `QueueDispatch.php`
- The design README and mockup
- The 0180 notes

**What the first release is blocked on**

1. **`sync-app/admin/manifests.php`** is not attached. The new section's `config/workqueue` entry belongs there (R14).
2. **`tv_admin_mod_*` and the section renderer** are not attached. The section's render function can't be placed or given its signature without them.
3. **`tools.php` (`config/wq` endpoint)** is not attached. `tv_cb_wq_list`, `tv_cb_wq_list` actions, `act`, `unassign` and `request` are wired there. I can't add the conversation actions or the unassign path without it.
4. **The control API** (`/admin/api/config/control`: `istart`, `isay`, `iapprove` and the rest) is not attached. Release 1 part (2) needs a new Conversation endpoint on the ticket's page, and I can't see how actions are dispatched or authorised.
5. **`lib/TicketIntake.php`** is not attached. I need `answer()`, `start()`, `thread()`, `fromSession()` and `approve()`: they decide how the PM answers, how the AiClient call is counted in the cap, and the G11 tier routing (#281).
6. **`lib/AiClient.php`** and the cap and counting code (R36) are not attached. I won't invent how a call is counted, and every call must be counted.
7. **`lib/GaugeTasks.php` and `lib/TeamRoster.php`** are not attached. I need them for `queue()`, `task()`, `gate()`, `LANES`, `lane()` and `stagesOf`.
8. **`lib/Access.php`** is not attached. I need it for the capability that gates the page (R26) and for how `isFounder` works.
9. **The migration** (a ticket-conversation table, or reuse of `control_ticket_sessions`) needs the schema: `database/migrations` or the dir used, plus the existing `intake_draft` tables.
10. **Router and landing redirect.** "The admin opens here" needs the router's landing logic and the old `#cb-wq` and `#wq-<id>` links. Those links are fragments the server never sees, so the redirect lives in the client script, and I have only the middle of it.
11. **`js/tv-upload.js` and `/api/upload.php`** are not attached. They are the R31 uploader the Conversation must use, and its target contract matters.
12. **CLAUDE.md** is not attached. I can't cite R14/R23/R24/R36/R38 wording from it, only from memory.
13. **A numbered copy of the rest of `control-console.php`** is missing: `tv_cb_workqueue()`'s callers, `tv_admin_mod_control`, and the `?wqtask=` / `?wqdraft=` handlers that render the page and panels. I need them to replace the card without breaking those links.

**Conflicts in the attached material that need a ruling before I build**
- **Ticket's four columns vs README revision 2's three.** The README and mockup show Ticket, Age and Next action. I would build the three, as G13 approved.
- **URL spelling.** The ticket says `/admin/config/work-queue`, but the manifest key naming in the earlier draft is `workqueue`. This needs a ruling on whether the router maps hyphens.
- **Suggest a change to 0171 §12:** record the landing rule ("the admin opens here") and the menu order. The README leaves both open, and I won't decide them in code.
- **Suggest a change to decision 0180 G11/G14** for #281's two open points. Tier 1–2 drafts with a rule or claim conflict but no territory still wait on the Founder today, and no lane is named for Tier 3 drafts in the `area:issues` and `area:ideas` areas. G11 doesn't say what happens to either.

**Hazards I can already see in what is attached**
- `tv_cb_workqueue` and `tv_cb_wq_drafts` print `$x->getMessage()` to users. The new page must log it and say fixed words instead.
- The PM's reply to the Founder has two paths, AI worded and rules-only. I can't tell from what I have whether the "$0, rules" path is actually counted as 0 in the cap or just skipped.
- Whether the thread can reuse `control_ticket_sessions` or needs a new table is a design call I can't make without the schema.

**Proposed scope, once the files arrive**

*Release 1:*
- the Work queue page (single list, group labels, one notice line, the View dropdown, ⋯ links to the displaced items);
- the Conversation thread on each ticket's page (write, PM answers via AiClient inside the cap, thread is the ticket's History, an Undo on each step, no browser dialogs);
- G11 tier routing (#281);
- the redirect, tests, `faq.md` (none expected: staff-only page) and the `release.json` note.

*Release 2:*
- "Create new ticket" as the conversation: Title, Type, files via R31, the draft preview before queueing.

Please attach items 1–13. Items 2–6 and 8 are the critical path; with them I'll write the search/replace edits, the migration (guarded via information_schema, safe to run twice), the PHP 8.0 CLI test with stub PDO under `tools/workqueue-tests/`, and the release note.