# #2426: whose turn it is, on the support ticket (design gate mockup)

Words only; no layout change. Every ticket, date and name in the shots is sample data (`TRV-20260105-…` is a day before the queue existed),
except the pause's reason, which is live's own (`app/data/support-paused.json`). The page is the real `tv_support_ticket_page`, from a copy of live
(mirror 5fead11), without the admin's frame. The advance itself isn't built: `mockup.php` writes the lines in the order the plan (r2) gives.

## The words (`words.php` holds them as code)

`{no}`, `{next}`: TRV- numbers. Both thread lines are by "the system".

**1. The ticket whose turn ended**

| End | Line |
|---|---|
| Resolved | Its turn is over (Resolved). Next: {next}. If it is reopened, it takes its place in the queue's order again. |
| Closed | Its turn is over (Closed). Next: {next}. If it is reopened, it takes its place in the queue's order again. |
| Merged (named first, whatever its old status) | Its turn is over (merged into {keeper}). Next: {next}. |
| Pending | Its turn is over (Pending: {kind}, {detail}). Next: {next}. Once it resumes, it takes its place in the queue's order again. |

`{kind}` is `SupportQueue::PENDING`'s label: Requester reply, Other ticket, Outside service, Scheduled date. `{detail}` is cut at 200, as `waitingOn()` does.

**2. The ticket that gets the turn**

> It is this ticket's turn. {no}'s turn is over ({end}), and this is next in the queue's order: Critical first, then highest tier, then soonest due, then oldest (Pending tickets are passed over). Its tasks can run now.

- `{end}`: Resolved, Closed, Pending or "merged into {keeper}". What a Pending one waits on stays on its own thread.
- Two tickets named by the pause: "{no}'s turn is over (Resolved) and {no}'s turn is over (Closed), and this is next…".
- The ticket before can't be read: "The turn before it is over, and this is next…".

**3. A held ticket's Queued task**, after "{role} · Queued: the support queue is paused: {why}"

| State | Ending |
|---|---|
| One ticket has the turn | (it is {no}'s turn; only its tasks can run) |
| Two have it | (it is the turn of {no} and {no}; only their tasks can run) |
| The number can't be read | (it is another ticket's turn; only tasks on the ticket with the turn can run) |
| The pause names no ticket (full stop) | (no ticket has a turn, so no tasks run) |

"Can run", not "runs": it stays true when the ticket with the turn is Pending, Escalated or finished.

**4. No line is written** when nothing else can be picked (the turn stays, on a Pending or finished ticket too), when the first of two named tickets
ends, or when a Pending ticket that kept its turn resumes. The FAQ says the turn stays.

**5. FAQ**: `0120-support-queue-turn.md` here, for `app/ui/faq/180-work-queue/`.

## Shots (deviceScaleFactor 2)

| State | 1280 | 390 | 390, thread folded |
|---|---|---|---|
| Finished ticket's thread | `finished-1280.png` | `finished-390.png` | `finished-folded-390.png` |
| Next ticket's thread | `next-1280.png` | `next-390.png` | `next-folded-390.png` |
| Turn ended by Pending | `pending-1280.png` | `pending-390.png` | `pending-folded-390.png` |
| Held ticket's tasks, ▾ opened | `held-1280.png` | `held-390.png` | |
| FAQ entry | `faq-1280.png` | `faq-390.png` | |

`shots.mjs`: 26 checks pass, no sideways scroll at either width. The blue label is the mockup's. The phone's fixed Save bar is hidden in the shots only.
Folded, about 55 characters show: "Its turn is over (Resolved). Next: TRV-20260105-0…"; a Pending end shows what it waits on, and the next ticket once opened.

Made by `bash run.sh <traverse-3way-sync> <scratch dir>`: `mockup.php` (pages), `words.php` (words), `shots.mjs` (shots and checks); database `t_design2426` only.

## Open, for the builder

1. **A stale reason on the ticket that just got the turn.** `onTask` stores the pause's words in `next_step`. Once the ticket is no longer paused, `agentLine`
   shows that stored text, so until the task is sent it still says the queue is paused and names the old turn (seen in the mockup's run). Clear it at the
   advance, or have `agentLine` skip a stored pause reason.
2. **Live's FAQ page shows none of `180-work-queue`'s entries**: the folder has no `topic.md`, and `tv_faq_markdown` skips such a folder (`140-how-the-site-works` and
   `170-team` too). The mockup's copy was given one to draw the entry. Whether they should show on the public page isn't settled here.
3. The same ending also shows in Verify's two thread lines (`paused()` in `SupportRun`), and `pause_allow.php` checks the old "(only ticket #… runs)" words.
4. "Pending: Other ticket" shows its detail as typed, which may be "#12": use its TRV- number where it can be read.
