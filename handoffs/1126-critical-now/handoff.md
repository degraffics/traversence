# #1126: Critical starts at once (2026-12-12)

Built on the live copy (Sync 2026-12-12 11:55 UTC, `a41d069`). Sent as `critical-now-1126.zip` (`build/`). The ruling is the Founder's,
#1126 move 10376, with the CEO's correction (~11:53 UTC): the trigger is the Critical state itself, whoever or whatever sets it. The
start record is move 10378.

## Cause (#1200)
- 11:48:24 UTC, move 10373: #1200 was set Critical. `QueueTruth::critical` dispatched it, and the gate held it ("a decision attached").
- `onHeld` asked for its scope call. `TaskCall::start` refused it as outside the proving set. The site reads
  `releases/proving-set.json` through DocsRepo's 10-minute cache, and #1200 was added to the file at 11:48:34, ten seconds later.
- The refusal was written nowhere. The drain re-checks a held Planning ticket only after 60 minutes.

## What it does
- `QueueDispatch::onCritical` runs on the event that sets a ticket Critical:
  1. It clears the hourly check.
  2. It dispatches the ticket: the PM's lock and the scope gate.
  3. If no call is running after that, it starts the call the ticket's state asks for (`TaskCall::forStall`).
  4. It records the outcome on the ticket.
- Setting Critical again on a ticket with nothing running is the event again.
- A Critical ticket is never outside the proving set. Its payload carries `critical`, and pm-task.yml's gate runs it.
- e2e step 'critical now' (7 cases).

## After live
- Move: `queue.py priority 1200 critical` (the event). #1200's History then shows "Critical: taken at once … Its call is running now".

## What the system learned
- A refusal by `start()` inside `onHeld` is silent. A Critical ticket now records why no call started.
- A file read through a cache is stale for its cache's life. A rule that must hold at once (Critical) can't depend on it.

## Release b: the payload limit (critical-now-b-1126.zip)
- Release #575 went live at 12:07 UTC. Move 10381 set #1200 Critical again, and the PM took it at once.
- GitHub refused its scope call: "422: No more than 10 properties are allowed; 12 were supplied".
- `TaskCall::send` now keeps the payload at 10 properties or fewer (`PAYLOAD_MAX`):
  - `max_usd` isn't sent. pm-task.yml never reads it, and the limit stays on the call's record.
  - An empty `read` isn't sent.
  - When the payload is still over, `read` goes too. pm-task.yml reads it only in a verify, where 'verify' is its default.
- What the system learned: a repository_dispatch takes at most 10 `client_payload` properties. Every call that carried model and effort
  sent 11 (#1126 r1). The e2e case now checks the payload's size.
