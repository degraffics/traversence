# #2379: no silent stalls on a support task (releases #843 and #845)

Builder session_01CXLi5jF6eyrjVA5CQAGP1a, 2026-12-24. Queue moves 20905 (the ticket) and 20906 (the incident).

## What is live
- **#843** (`dispatch-ref-2379.zip`, live 17:52 UTC):
  - A support task's call carries no inline packet. `support-task.yml` fetches it from `/api/support-packet.php` (health token, base64), and `SupportRun::packetFor` builds it fresh.
  - `AuditClock::payloadWhy` refuses a payload over 60,000 bytes before any request.
  - A call refused for good, or a workflow that is off, is raised at once as "No-go: no runner for <role>", owned by the session manager (R20). It runs again once GitHub says the workflow is active, with its tries kept.
  - An "Answer the escalation" task whose question a later ruling, by the role at the tier or above, already answered closes itself, citing it. A Tier V question is never closed by code.
  - The ticket page shows every time in its stored zone (`data-tz`), else the viewer's, in one form, with "your time" under it when the zones differ. Due reads "…, end of day UTC (… your time)".
- **#845** (`dispatch-ref-2379-r2.zip`, live 18:24 UTC): the queue list's Date and Due stay dates, with their zone on a title. #843 had widened the list to 1432 at 1280 (incident 21137).
- **Tests:** `tools/support-step5-tests/dispatch_ref.php` (44 checks) and `ticket_tz.mjs` (46 checks), on MariaDB.

## What the system learned
- **GitHub's repository_dispatch limit**, measured against this repository on 2026-12-24: a client_payload serialized to 65,409 characters is taken, and one of 65,508 is refused with 422 "client_payload is too large". `AuditClock::PAYLOAD_BYTES` (60,000) is checked on every dispatch.
- **Never send a growing document inline in a dispatch.** Send its id and let the run fetch it. The ticket's thread grows with every move.
- **A page that writes `<time data-tv-time>` must load `js/tv-time.js`.** Otherwise the server's bare UTC text shows: "1:15 PM" for 13:15 UTC. Painting changes width: a date-only cell turned into a long clock time widened the queue list until it scrolled sideways. A date stays a date, and its zone goes on its title.
- **"Already answered" needs order by record, not by clock.**
  - Pair each task with its own "Task added" line, by its place among tasks with the same words.
  - Never close a Tier V question from a task's agent text; it waits on Jason's own move (R20).
  - The CEO's Tier V brief task, once done, leaves the question open.
- **The local test fixture didn't reproduce the live 1432 width.** The live read (`live-read.yml` support) is what found it. A Done-when that changes a list's look needs a live read of that list at 1280 and 390, not only the ticket page.
- **Machinery found during the run:**
  - `send.py`, `queue.py record` and `gh api …/merge` were refused in this session by the auto-mode check all day. That was ticketed by the session manager (move 21132).
  - The design gate's PM approval didn't land by itself (incident 21072).
  - `checkout.py` read the ticket's stage from a stale `build-requests.json` for a while after a stage move.
  - `support_move.py cannot` wrote only a local file; `--push` now commits it.
  - `task_contract.php` quit on a paused copy; it now sets the pause aside.

## Open, not this ticket's
- Brand-brown links on the queue list (the UI/UX note for support move 279's ticket).
- `derive()`'s time-only rule can resume a Tier V escalation raised only by `time_exceeded` once its brief task is done (the CTO's note, move 21074).
- The one stray pass of `ticket_tz.mjs` on #843's code (40 checks) looked like an older test file. Worth confirming.
