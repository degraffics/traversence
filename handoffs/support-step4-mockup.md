# Support queue step 4: mockup v3 (Design stage)

Ticket: "Support queue step 4: mockup of the queue list and ticket page" (queue move 20400). `design/support-queue-mockup.html` keeps Jason's wireframe layout on desktop and adds collapse/expand (table-standard §6, §7, §9, §12; Pulse 0172); phone rethought, not shrunk. Plan and sources: its top comment.
Checks (Playwright): scrollWidth = viewport at 1280 and 390, queue and ticket, folded and expanded. Screenshots (dsf 1) in `handoffs/support-step4/`: `v3-queue-{1280,390}.png` (one row open, rest folded), `v3-ticket-1280.png` (all open), `v3-ticket-folded-1280.png` (summary folded, a task and thread expanded), `v3-ticket-390.png` (Request open, rest folded), `v3-ticket-expanded-390.png` (Tasks open, one task detail open).
Path (R14, 0109): Back-Office > Support, `/admin/backoffice/support[/<id>]`. Suggest a change to 0129 for the support ticket page: R15's command strip does not apply.

Last fix (Jason approved v3, "Approve both"): at 390 the folded Tasks, Thread and Details bars run the full width, like Request.

## What the system learned

- Build from the wireframes first, not from the text spec. Jason's two wireframes (`design/support-queue-wireframes/`) were what he meant; the text-spec mockup (v1) was "close but chaotic and overwhelming" and cost two rounds. Fetch the wireframes before drawing anything.
- Keep the mockup quiet: no explanatory captions, no demo panels for every state, no sub-text under rows. Show states by folding and expanding (table-standard §6, Pulse 0172), not by repeating the page.
- Phone is its own design, not a shrunk table: two-line cards, one primary action, folded sections, a sticky bottom bar of at most two buttons plus ⋯ (table-standard §12, R17).
- A flex/grid child that is a closed `<details>` shrinks to its content: give folded blocks `width:100%` at 390. Check the folded and the expanded state at 390 for sideways scroll, not only the default.
- A queue ticket id for the move wasn't assigned, so `queue.py record` was refused; the session manager should assign the id before a design builder is started.
