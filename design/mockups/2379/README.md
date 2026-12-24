# #2379 design: times on the support ticket page (R27 as written; PM move 20967)

The real page (`app/admin/support-ticket-console.php` with #2379's build), rendered by `tools/support-step5-tests/ticket_tz.mjs` (28 checks) in Chromium.
Each shot has every panel open, the task's detail open and the thread's Show all pressed, as a person opens them, at 1280 and 390.
Fixture: a task added at 13:15 UTC (no zone stored), a thread line at 13:20 UTC stored with America/Phoenix, an ISO time inside a line.

- `tz-Phoenix-*`: the viewer is in Jason's zone (MST). The task reads "12/24/26 6:15 AM MST"; it read "1:15 PM" (the page never loaded `tv-time.js`).
- `tz-Berlin-*`: a viewer in another zone. Times with no stored zone show in theirs (GMT+1). The line stored as America/Phoenix shows "6:20 AM MST", marked (dotted), with the viewer's time written under it: "2:20 PM GMT+1 your time" (round 3).
- One form everywhere ("12/24/26 6:15 AM MST", round 2). Due is a date only ("12/25/26", round 3): a deadline is the end of that day.
- `faq/`: the two FAQ entries (the tasks entry, and its own entry for times, round 3).

Round 3 answers: content-editor (Due), cognitive-load and advocate-staff-views (the viewer's time on screen, no hover needed), editorial-director (the FAQ),
release-qa-lead (the checks open everything at 390, one-line time cells, exact zone label, Due, no duplicate shots).
Not taken: " UTC" on the no-script text: the Senior CEO's fix 2 (handoffs/support-step5-handoff.md:43; tools/support-step5-tests/ticket.php) set the short form with no "UTC" text, and the script now loads on the page.
