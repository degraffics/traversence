# Support queue step 4: mockup v3 (Design stage)

Ticket: "Support queue step 4: mockup of the queue list and ticket page" (queue move 20400). `design/support-queue-mockup.html` keeps Jason's wireframe layout on desktop and adds collapse/expand (table-standard §6, §7, §9, §12; Pulse 0172); phone rethought, not shrunk. Plan and sources: its top comment.
Checks (Playwright): scrollWidth = viewport at 1280 and 390, queue and ticket, folded and expanded. Screenshots (dsf 1) in `handoffs/support-step4/`: `v3-queue-{1280,390}.png` (one row open, rest folded), `v3-ticket-1280.png` (all open), `v3-ticket-folded-1280.png` (summary folded, a task and thread expanded), `v3-ticket-390.png` (Request open, rest folded), `v3-ticket-expanded-390.png` (Tasks open, one task detail open).
Path (R14, 0109): Back-Office > Support, `/admin/backoffice/support[/<id>]`. Suggest a change to 0129 for the support ticket page: R15's command strip does not apply.
