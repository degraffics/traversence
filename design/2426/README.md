# #2426: whose turn it is, on the support ticket (design gate mockup, r2)

Words only; no layout change. Every ticket, date and name in the shots is sample data (`TRV-20260105-…` is a day before the queue existed),
except the pause's reason, which is live's own (`app/data/support-paused.json`). The page is the real `tv_support_ticket_page`, from a copy of live
(mirror 5fead11), without the admin's frame. The advance itself isn't built: `mockup.php` writes the lines in the order the plan (r2) gives.

r2 takes the five reviews of r1 (moves 21713 to 21717).

## The words (`words.php` holds them as code)

`{no}`, `{next}`: TRV- numbers. Both thread lines are by "the system".

**1. The ticket whose turn ended**

| End | Line |
|---|---|
| Resolved | Its turn is over (Resolved). Next: {next}. If it is reopened, it takes its place in the queue's order again. |
| Closed | Its turn is over (Closed). Next: {next}. If it is reopened, it takes its place in the queue's order again. |
| Merged (named first, whatever its old status) | Its turn is over (merged into {keeper}). Next: {next}. |
| Pending | Its turn is over (Pending: {kind}, {detail}). Next: {next}. Once it resumes, it takes its place in the queue's order again. |

`{kind}` is `SupportQueue::PENDING`'s label: Requester reply, Other ticket, Outside service, Scheduled date. `{detail}` is cut at 200, as `waitingOn()` does;
for Other ticket, "#12" becomes its TRV- number where it can be read, else it stays as typed.

**2. The ticket that gets the turn**

> It is this ticket's turn. Any task that is ready runs by itself now. {no}'s turn is over ({end}), and this is next in the queue's order.

- "Any task that is ready", not "its Queued tasks": true on an Escalated ticket, on one with no Queued task, and where a Queued task still waits for an event.
- `{end}`: Resolved, Closed, Pending or "merged into {keeper}". What a Pending one waits on stays on its own thread.
- Several named by the pause: "A's turn is over (Resolved), B's turn is over (Closed) and C's turn is over (Pending), and this is next…".
- The ticket before can't be read: "The turn before it is over, and this is next…".
- The order itself, and that Pending tickets are passed over, are in the FAQ only.

**3. A held ticket's Queued task**: "{role} · Queued: the support queue is paused: {why}." and then

| State | Sentence |
|---|---|
| One ticket has the turn | It is {no}'s turn; this ticket's tasks run by themselves when its turn comes. |
| Two or more | It is the turn of {no} and {no}; this ticket's tasks run by themselves when its turn comes. (Three: "{no}, {no} and {no}".) |
| The number can't be read | It is another ticket's turn; this ticket's tasks run by themselves when its turn comes. |
| The pause names no ticket | No ticket has a turn; tasks run again once a release names a ticket or ends the pause. |

`{why}`'s own full stop is not doubled. `paused()` now ends in a full stop, so its other readers change with it:

- **Verify sent** (`verifyNow`): "… It runs while the support queue is paused: {why}. It is {no}'s turn; this ticket's tasks run by themselves when its turn comes. Verify runs by code, not as a task, so the pause does not hold it."
- **Verify's result** (`applyVerify`): "… It ran while the support queue is paused: {why}. It is {no}'s turn; this ticket's tasks run by themselves when its turn comes. Verify runs by code, not as a task."
- **Asked of no ticket** (`paused()`, only `sweep`'s own check, never shown): "paused: {why}. It is {no}'s turn; other tickets' tasks run by themselves when their turn comes."

**4. A Queued task on the ticket with the turn**, until it is sent: "{role} · Queued: starting". A stored pause reason is never shown once the ticket has the turn (`turn_reason`).

**5. No line is written** when nothing else can be picked (the turn stays, on a Pending or finished ticket too), when only the first of several named
tickets has ended, or when a Pending ticket that kept its turn resumes.

**6. FAQ**, for `app/ui/faq/180-work-queue/`: `0120-support-queue-turn.md` (new) and `0080-support-ticket-waiting-on.md` (live's text with one phrase changed:
"and names the tickets still allowed to run" is now "and says whose turn it is").

## Shots (deviceScaleFactor 2)

| State | 1280 | 390 | 390, thread folded |
|---|---|---|---|
| Finished ticket's thread | `finished-1280.png` | `finished-390.png` | `finished-folded-390.png` |
| Next ticket's thread | `next-1280.png` | `next-390.png` | `next-folded-390.png` |
| Turn ended by Pending | `pending-1280.png` | `pending-390.png` | `pending-folded-390.png` |
| Held ticket's tasks, ▾ opened | `held-1280.png` | `held-390.png` | |
| Next ticket's task before it is sent, ▾ opened | `next-task-1280.png` | `next-task-390.png` | |
| FAQ 0120 | `faq-1280.png` | `faq-390.png` | |
| FAQ 0080 | `faq-0080-1280.png` | `faq-0080-390.png` | |

`shots.mjs`: 34 checks pass, no sideways scroll at either width. The blue label is the mockup's. The phone's fixed Save bar is hidden in the shots only.
Folded, about 55 characters show: "Its turn is over (Resolved). Next: TRV-20260105-0…"; a Pending end shows what it waits on, and the next ticket once opened.

Made by `bash run.sh <traverse-3way-sync> <scratch dir>`: `mockup.php` (pages), `words.php` (words), `shots.mjs` (shots and checks); database `t_design2426` only.

## Open, for the builder

1. **Live's FAQ page shows none of `180-work-queue`'s entries**: the folder has no `topic.md`, and `tv_faq_markdown` skips such a folder (`140-how-the-site-works` and
   `170-team` too). The mockup's copy was given one to draw the entries. Whether they should show on the public page isn't settled here.
2. Tests that check the old words: `pause_allow.php` ("(only ticket #… runs)") and `b2_verify.php` ("…stops: Verify runs by code").
3. A TRV- number can still break at its hyphen at 390. Keeping it whole needs a change to how every thread line and task line is drawn, so it is left.
