# #2379 r2: the support queue list's Date and Due (incident move 21137; PM move 21138)

Release #843 loaded `tv-time.js` on the queue list, `/admin/dashboard/support`. Its Date and Due cells were date-only `<time data-tv-time>`, and the script painted them in its long form with a clock ("Dec 24, 4:05 PM MST"). The live read then found the list 1432 wide at 1280, so it scrolled sideways.
r2: a date-only cell stays a plain date ("12/24/26", as before #843); a moment on the list keeps its `<time data-tv-time data-tv-short>`, shown in the viewer's zone and labelled. The change is in `support-console.diff`.
Shots (`list-1280.png`, `list-390.png`): the real list rendered by `tools/support-step5-tests/ticket_tz.mjs` with 8 open tickets, in MST. `ticket_tz.mjs` (44 checks) checks Date and Due read as dates, and that there's no sideways scroll at 1280 or 390. Its date check fails on #843's code.
