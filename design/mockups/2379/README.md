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

Round 4 (from round 3's content-editor, release-qa-lead, editorial-director and the UI/UX reviewer's note):
- The "your time" line is in the page's one form, with its date ("12/24/26 2:20 PM GMT+1 your time"), at .78rem in the meta colour.
- Due reads "12/25/26, end of day UTC" (SupportQueue::open sets 23:59:59 UTC), and the FAQ says so ("for example 4:59 PM MST").
- Every time on the page stays on one line (nowrap), the task detail's too. The test asserts this for every visible time.
- The test asserts Due's actual words. The fixture's timeline is coherent: received 13:00, task #181's answer done 13:10 (quoted by the 13:15 line), the task and the answer line 13:15, Jason's move 13:20 UTC, and the test checks the thread is newest first. The sticky Save bar is static in the shots only. 32 checks.

Round 5 (round 4's release-qa-lead and the UI/UX reviewer's note):
- Due adds the deadline's moment in the viewer's zone: "12/25/26, end of day UTC (4:59 PM MST your time)", or "(12:59 AM GMT+1 your time)" in Berlin.
- The test checks each "your time" line's height against its line-height, and that it fits its cell (rects can't show a block's wrap). The README's timeline matches the fixture.

Round 6 (round 5's UI/UX reviewer, release-qa-lead, content-editor and editorial-director):
- Due's own time carries its date, in the one form, on its own small line: "12/25/26, end of day UTC" then "(12/26/26 12:59 AM GMT+1 your time)" in Berlin, "(12/25/26 4:59 PM MST your time)" in Phoenix. It never breaks mid-time (nowrap).
- The test asserts Due's exact words with the date, and that its time sits on one line inside its cell (40 checks).
- The FAQ quotes the page's Phoenix words exactly.
