# Direct upload r3 (ticket #2261): the Release step's fallback

Built on Sync: 2026-12-18 15:45 UTC. Zip: `direct-upload-fallback-2261.zip` (6 files; release.json scope lists them). Plan and approved mockup: `handoffs/direct-upload-r3-plan.md`, `design/direct-upload-r3.html` (Jason: "Approve both").

## What it does
Entered from a ticket (`/admin/config/directupload?ticket=N`, linked from the old Work queue's ticket view for the Founder, on a ticket past planning); with no ticket it lists the ones that qualify. Prerequisites are named with their way forward (open, past planning, Done-when, one of four reasons plus a sentence, every file held by this ticket in the claims in git, which it only reads: `Checkouts::now`, no write path). Two ways to send: the ticket's package (the release named on the ticket, its zip from the site's release store) or files by hand (a zip, or loose files, each loose file's path is its reserved file of the same name). The server refuses on the same prerequisites. After: delivery logged, ticket to Confirmation (the live Verifying), a linked ticket through `TicketIntake::fromSession` citing the reason; a failing move or linked ticket never undoes the upload and the answer says what to do. Status lines are next steps.

## Decisions I made (Senior CEO approved the four defaults)
Reason is the Founder's choice (the page does not verify staging's state); live stages stand in for 0184's (past Evaluating = Building or later; Verifying = Confirmation); linked ticket "Fix: <reason> (direct upload on #N)"; package = the ticket's `rel`.

## Not built / follow-ups
- Claims return by `checkout.py release-live` (a release's delivery) or the holder: this page never writes them, so Undo does not return them (the earlier plan said it would; Jason's design says the page only reads).
- Loose files go one upload each (the one uploader takes a file per call), each its own delivery and Undo.
- A loose `.php` may be held by Bluehost's ModSecurity (R32); not tested live (no live-site action here). Zip uploads are unaffected.
- The reason is not checked against the release state (staging "couldn't check"); a later check could show that evidence.
- PHP 8.0 was not run (8.3 here); no 8.1+ syntax used. `GaugeTasks::move`, `TicketIntake::fromSession` and the `site_releases` lookup are seams in the tests and run on staging.

## What the system learned
- A feature whose first design assumes the site can write what git owns (claims, tickets) needs reading `Checkouts.php` and `DocsRepo`'s path allow-list before the mockup: the site only reads claims and writes only whitelisted paths. The premise ("the page opens a ticket and reserves its files") was wrong before a line was built; Jason caught it, so the rule is: read what owns the data first.
- A test harness without the site's stylesheet can't prove the `tv-bleed` 3px edges; the test checks the class and the site's CSS carries the rule.
