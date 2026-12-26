# #2569: the CEO's ask line, in its tasks' packets (not a page viewer)

**Live** as Release #881 (the PM, 12:51 UTC; the ticket at confirmation). Claims returned. Handed over on PR #3000 (merged by release-send) as `releases/handover/support-ceo-ask-line-2569.zip` (sha256 a30a65786853b9780add167be8855cb69ccf538129a7b8a45f85b92aa9b4addf), built on the live mirror 832a2f7 (Sync 2026-12-26 10:52 UTC, holding #2563). Code in `2569-release/zip/` (with `release.json`), the diff in `2569-release/release.diff`. Map `2569-map.json` (map_check Go).
Claims: `SupportQueue.php::waitingLines`, `SupportRun.php::packet` (change); FAQ `0155-support-list-waiting-lines.md` (change).
Zip check clean (one warning: #2563's claim on `SupportRun::applyActions`. #2563 is already in 832a2f7, which this was built on, and no function is shared).

## Why not a page viewer (move 23159, PM ruling 23160)
The ticket asked for a 'ceo' viewer in `tv_support_viewer()`. The CEO never reads the page as a person: `StaffLogin::ROLES` has no CEO, #2583 removed title matching, `FounderMail`'s byCeo reads "The page is never the CEO", and sessions read the list as the test Executive. A page viewer would be code no login reaches. The design's list-escalated-ceo exists so the CEO sees what waits for it. That now happens where the CEO reads: each CEO task's packet.

## Built
- `waitingLines($pdo, 'ceo', …)`: me "the CEO", mine true. The page never passes 'ceo'.
- `packet()`: a CEO-owned task gets `waiting_for_you` {line, tickets}. It is read as no login, so only tickets open to staff appear, and the line says so. Its own ticket is marked "(this one)". A failed read says so, never a count.
- Tests: `support_ceo_viewer.php` (18; 8 fail on live) and its `-test.php` Done-when. list_waiting 38/0, ticket_true 16/0. Seven other support suites give identical results with and without the release in this container.

## What the system learned
- **Check who can be the viewer before building a viewer.** A role that exists only as an agent (no `StaffLogin::ROLES` entry) is read in its task's packet, not on a page. Look for the agent path (`byCeo`, `packetFor`) first.
- **The support tests write stubs into `<root>/app`** (Access.php, bootstrap.php, Database.php, data/). Run them on a copy or `git checkout --` the mirror afterwards, and copy release files before the run.
- **An escalation in a test is made with `SupportQueue::apply(…, 'escalate', …)`.** An Escalated status set by hand has no open question, so it reads as a late step.
