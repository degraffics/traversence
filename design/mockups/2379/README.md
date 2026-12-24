# #2379 design: times on the support ticket page (R27 as written; PM move 20967)

The real page (`app/admin/support-ticket-console.php` with #2379's build), rendered by `tools/support-step5-tests/ticket_tz.mjs` in Chromium.
Its fixture: a task added at 13:15 UTC (no zone stored), a thread line at 13:20 UTC stored with the zone America/Phoenix, and an ISO time inside a line.

- `tz-Phoenix-*`: the viewer is in Jason's zone (MST). The task reads "12/24/26 6:15 AM MST"; it read "1:15 PM", the server's UTC text, because the page never loaded `tv-time.js`.
- `tz-Berlin-*`: a viewer in another zone. Times with no stored zone show in theirs (GMT+1). The line stored with America/Phoenix still shows "6:20 AM MST", with "Your time: … 2:20 PM GMT+1" on hover (R27: where it happened).
- `-open`: the Details, Resolution tasks and thread panels opened as a person opens them. Widths 1280 and 390, no sideways scroll.

No layout, word or control changes: only the time texts, in one form everywhere ("12/24/26 6:15 AM MST"; round 2, the UI/UX review of 45f3d0d).
