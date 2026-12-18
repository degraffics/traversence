# Support queue step 5, r4b: Respond and the requester's inbound reply (ticket #2263)

Map: `handoffs/2263-r4b-map.json` (map_check.py: Go). Zip: `handoffs/support-step5-r4b.zip`. Screenshots: `handoffs/support-step5-r4b/`.

- `SupportQueue::reply()` checks the words (`privacy()`: another person's email or phone, a password/key/token, an admin link, a 0066 held name), sends through `Notify::send` kind `support.reply` (new KINDS entry, member, alert, email on and not switchable off), reads the message's route back, and writes the thread line. Delivered = Pulse `delivered` AND email `sent`; email `held` = not yet delivered (no escalation); anything failed = Not delivered, and `escalate()` (tier +1) unless the status can't escalate (then a line says why). `$send` is the test seam.
- `SupportQueue::inbound()` + staff acts `reply` / `inbound` in `/api/support.php`; the page's Respond composer (in place at 1280, bottom sheet at 390).
- Gaps (in the map): no inbound channel; no bounce read-back after SMTP accept on system mail; Mailer drops test/staging mail while Notify writes "sent"; a held email is never re-read (r5's tick should).
- r5 notes: the proof ticket's requester can be the test account `check@traversence.com` (users.id of the Test Member): Notify then gives a real route with `email:sent` and Mailer sends nobody, or use the `$send` seam. `Notify::ready()` is cached per request. The old notify-tests need migration files live doesn't keep: they can't run on a mirror-only tree.
- Lessons: a hidden `role=dialog` element in the page broke the older Esc handler's `[role=dialog]` selector (caught by r4a.mjs): new popovers use `role=region`; running other suites' tests against the lay tree overwrote its libs with stand-ins: give each suite its own copy.
