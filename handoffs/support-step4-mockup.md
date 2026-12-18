# Support queue step 4: mockup v2 (Design stage)

Ticket: "Support queue step 4: mockup of the queue list and ticket page" (queue move 20400). `design/support-queue-mockup.html` follows Jason's wireframes (`design/support-queue-wireframes/`) in the brand tokens; plan and sources are its top comment. v1 ("close but chaotic and overwhelming") is replaced.
Checks (Playwright): scrollWidth = viewport at 1280 and 390, both tabs. Screenshots (dsf 1): `handoffs/support-step4/v2-{queue,ticket}-{1280,390}.png`.
Path (R14, 0109): Back-Office > Support, `/admin/backoffice/support[/<id>]`.
Suggest a change to 0129 for the support ticket page: R15's command strip does not apply; Jason's layout governs.
Status dropdown lists only the legal next statuses (pending decision, left in).
