# #2427: a tier the old clock rule raised is taken back (design gate mockup, r1)

Words only; no layout change. **Everything in the shots is sample data**: every ticket, task, date and name is made up (`TRV-20260105-…` is a day before
the queue existed). The page is the real `tv_support_ticket_page`, from a copy of live (mirror 5fead11), without the admin's frame. The replay isn't
built: `mockup.php` writes the tier and its line; the withdrawals go through the real applier and the new question comes from the real watchdog.

## The words (`words.php` holds them as code)

**1. The tier line**, by "the system":

| Raises | Line |
|---|---|
| One | Tier II → I, set by the system: the old clock rule had raised it once, only because time passed, and time alone never changes a tier (decisions/0184 §2). The Project Manager or the Founder can set another with Change the tier (✎ in Details). |
| Several | Tier V → I, set by the system: the old clock rule had raised it 4 times, only because time passed, and time alone never changes a tier (decisions/0184 §2). The Project Manager or the Founder can set another with Change the tier (✎ in Details). |

- The number is the raises, not the clock's lines (the tier before minus the tier after): a line at Tier V that raised nothing isn't counted.
- The last sentence changed from the plan's "To set another tier, use Change the tier": only those two can (`tierWhy`), and "Change the tier" is only
  the pencil's title, which a phone never shows.
- It never reads "Priority … → …" (`windowPriority` looks for that).

**2. The withdrawal reasons.** The applier adds the rest: "Applied (code, the system): task_withdraw: task #N (…): {reason} (was: No-go)", with its Undo;
the task's row says "Withdrawn: {reason}".

| Task | Reason |
|---|---|
| "Answer the escalation", made for another tier | superseded: it was made for Tier V, and this ticket is Tier I. If its question is still open, a new task asks the Project Manager |
| "Resolve task #N" | superseded: it only resolves task #N, withdrawn with it |

"the Project Manager" is `SupportRun::answerer()` at the ticket's tier (Tiers III to V: the CEO). The same words serve after a person set the tier (V to IV: "… this ticket is Tier IV. … asks the CEO").

**3. FAQ** (`0020-support-queue-ticket-actions.md` here is live's file with one sentence added): "… time alone never changes its tier, which only a person's
Escalate (with its reason) or a ruling does. **If an older rule raised a ticket's tier only because time passed, the site takes those raises back, and a line on the thread says why.**"

## The order of the lines

The withdrawals are written first (the deepest "Resolve task" first, then "Answer the escalation"), **the tier line last**. The thread is newest first, so
it reads: what changed and why, then what was withdrawn because of it. In the plan's order (C2, then C3) the withdrawals would sit above the tier line: at 390 it
would never show before Show all, and at 1280 three withdrawals would hide it. With this order it is also still in the newest 3 at 1280 after the watchdog's
two lines (`question-1280.png`); at 390 the newest line is then the question's.

## Shots (deviceScaleFactor 2; each `-1280.png` and `-390.png`)

| State | File |
|---|---|
| Before, as live shows it now (for comparison) | `before` |
| Tier taken back: the whole ticket as it opens (badge, Tier, Waiting on; at 390 Details is opened) | `ticket` |
| The same, thread open (Show all) | `thread-open` |
| The same, thread before Show all (newest 3; newest 1 at 390) | `thread-newest` |
| The same, thread folded (only 390 shows "Latest: …") | `thread-folded` |
| The same, the withdrawn tasks' fold opened | `tasks` |
| One raise only | `once` |
| At its turn: the watchdog's question goes to the Project Manager | `question` |
| FAQ answer | `faq` |

`shots.mjs`'s checks pass, with no sideways scroll at either width. The blue label is the mockup's. Hidden in the shots only: the phone's fixed Save bar, and the left column
where a shot shows one part at 1280. At 1280 the ticket page has no drawn badge: the tier reads in the Priority and Tier rows.

Made by `bash run.sh <traverse-3way-sync> <scratch dir>`; database `design2427` only.

## Open, for the builder and the Project Manager

1. **The order above changes the plan's C2 then C3.** Either write both in C2's transaction, or run C3 first against the replayed tier; C3 can stay its own repeatable step for later runs.
2. **The new question doesn't wait for the ticket's turn.** The watchdog's Escalated loop ignores the pause, so a paused ticket gets the task at the next clock run, Queued and
   not sent (seen here on paused samples 1 and 3). So the reason says "a new task", never "at its turn".
3. **A ticket can leave Escalated at once.** `timeOnly` holds a ticket while a task is No-go; withdrawing the last No-go ones, where a task was done since, lets `derive` move it on. That
   status line is then the newest, and says "the higher tier is told", which nobody is. Its words are live's and aren't changed here.
4. **A task made for Tier II on a ticket now Tier I** asks the same role (the Project Manager). Read literally, C3 withdraws it and the watchdog asks the same role again. Suggest: withdraw only
   when the answering role differs or either tier is V.
5. "Waiting on: The Project Manager, 1440 minutes in Escalated, 1440 allowed" names the right role, but its question is the clock's words, not a question. Live's; not changed.
6. The FAQ's "only a person's Escalate … or a ruling does" isn't whole: the entry above it says a reply that can't be delivered raises the tier too. Live's; not changed.
7. Live's FAQ page shows none of `180-work-queue`'s entries (no `topic.md`; #2426 found it). The copy was given one to draw the entry.
