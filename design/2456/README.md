# #2456, release 2a: the one reminder to Jason (design gate mockup)

Round 3: the one list `handoffs/2456-design-r2.md`, the last word fixes `handoffs/2456-design-r3.md` (17f03656ae), and `handoffs/2456-plan.md` r8 (claude/2456-founder-wait-r2, 2dc3d3b8ff). **Nothing is built and nothing was sent.** No new screen.

**Real:** the support ticket page, its thread and task lines, the notice setting and the FAQ page, from a copy of live (mirror ca0d3de) with release 1's page on it (`design/2445` at 7fadf25a6, first release). The email is drawn by the draft's own `Mailer::card` (`handoffs/2456-draft.patch` at 2dc3d3b8ff), unchanged.
**Sample data:** every person's name, date, ruling, task number (#452, #503, #504), message id, chat link, mail error and evidence. #503's question is ticket 5's own; #452's was made different here so two reminders can be told apart. The ticket's Done-when ("Jason has approved the draft") is ticket 5's own condition, not a statement.

`{since}`, `{until}`, `{when}`: a moment. On the thread it is stored as UTC (`2026-12-25T15:04:30Z`), and the page draws it in the reader's zone. `{why}` is the mail route's own reason. `{what}` is "the CEO's brief (task #503)", or, at Tier V with no brief, "the question on this ticket".
Each line is one function in `words.php`, which uses five helpers of `design/2445/words.php`.

## 1. The email (`fr_mail`; the branded card; button "Answer on the ticket")

Subject and the card's title: **Decide: {the question's first sentence, what is in brackets shown as (…)} (reminder)**

> Decision (nothing changes on the site yet): the CEO asks, "{question}"
>
> It has waited for your answer on ticket {no} since {Dec 25, 2026, 8:04 AM MST}. This is the only reminder for this question.
>
> Answer on the ticket, on your own login, with Record ruling. A reply to this email moves nothing and approves nothing.
>
> [Answer on the ticket]
>
> You get this email because a question on a support ticket has waited at least 2 days for your answer. This kind always comes by email. [Change its push]

- **Tier V, no brief,** paragraph 1: "Decision (nothing changes on the site yet): only you can decide this (Tier V). {Who} escalated it: "{question}""
- **Another question waits too:** the same email, word for word; the ticket shows the others (move 22054). A script check builds #503's email with one and with two questions waiting.
- **Sender:** Traversence. A mail program shows it beside the subject; it isn't in the shots.
- **The push** (`fr_push`): the subject as its title and the first paragraph as its text, nothing more. No shot: `push-sw.js` gives the phone or computer the words, the icon and two buttons ("Open", "Stop these"), and the device draws them, so there is no look of live's to copy. A long question is cut off by the device.
- **By hand:** the CEO's message in `releases/batch.json` uses the same subject, words, button and link. Its footer is its own kind's.
- **The plain-text part** keeps the addresses (`Notify::deliverEmail`'s layout). The same email there:

```
Decide: Approve the playbooks draft (…) as the Done-when asks? (reminder)

{the three paragraphs above}

Answer on the ticket: https://traversence.com/admin/dashboard/support/5#st-wait

-- 
You get this email because a question on a support ticket has waited at least 2 days for your answer. This kind always comes by email. Change its push: https://traversence.com/admin/dashboard/comms
Traversence
```

**The card** fits 390, wraps a long word and can be pressed anywhere on its button: the draft has the three changes round 2 asked for (25334c38d5).

## 2. Thread lines (by the clock, unless it says otherwise)

| State | Words | Function | Shot |
|---|---|---|---|
| Sent | Reminder sent to Jason: {what} has waited for his answer since {since}. In his Pulse; email accepted by the mail server. The site sends no other reminder unless he is asked again. (Tier V: "for his ruling") | `fr_sent` | `thread-sent`, `thread-two`, `thread-tier5` |
| Held | The reminder to Jason about {what} is not delivered yet: its email is held ({why}). The reminder is in his Pulse, but only its email counts as delivery. The site tries the email again by itself until {until}. If it still hasn't gone then and the question still waits for him, the CEO gets a task to tell him another way. | `fr_held` | `thread-held` |
| Held, then it went | The held reminder to Jason about {what} has now gone. In his Pulse; email accepted by the mail server. The site sends no other reminder unless he is asked again. | `fr_held_sent` | `thread-held-sent` |
| First send failed | The reminder to Jason about {what} was not delivered: its email failed ({why}). {the Pulse sentence} If the question still waits for him, the site sends the email once more. If that isn't delivered either, the CEO gets a task to tell him another way. | `fr_failed` | `thread-failed` |
| Sent again, delivered | The email of the reminder to Jason about {what} was sent once more, and this time it was delivered. In his Pulse; email accepted by the mail server. The site sends no other reminder unless he is asked again. | `fr_resent` | `thread-resent` |
| Sent again, held | The reminder to Jason about {what} was due to go once more, by email only, and it is not delivered yet: … (as Held) | `fr_held(…, second)` | none |
| Not delivered: failed twice | The reminder to Jason about {what} was not delivered: its email failed twice ({why}). {the Pulse sentence} The site doesn't try it again. The CEO has task #{n}, to tell him another way. | `fr_undelivered` | `thread-task` |
| …held too long | … its email was still held after 30 minutes, the time allowed ({why}). … | the same | `thread-held-task` |
| …it can never go | … its email can't go ({why}). … | the same | none |
| Its task is added (release 1's words) | Status Pending → Escalated: The wait is over for now: The system added a task (#{n}). It runs when this ticket's turn comes. The ticket then waits for Jason again. | 2445's `fw_over` | `thread-task` |
| Told, in chat or by Microsoft 365 | The CEO told Jason in chat, {when}, that {what} waits for him. Reference: {link or id} (by the CEO's record; not checked by code). He was told; this is not his answer. ("by Microsoft 365 email") | `fr_told` | `thread-told` |
| Told, by a message the site sent | The CEO told Jason by a message the site sent, {when}, that {what} waits for him. Reference: message {key}-told. In his Pulse; email accepted by the mail server. He was told; this is not his answer. | `fr_told_message` | `thread-told-message` |
| By hand, delivered | Reminder sent to Jason by the CEO, by hand (message {id}): {what} has waited for his answer since {since}. In his Pulse; email accepted by the mail server. It counts as the one reminder: the site sends no other reminder unless he is asked again. | `fr_hand` | `thread-hand` |
| By hand, held or failed: the site takes it over | The reminder the CEO sent Jason by hand (message {id}) about {what} … (as Held, or First send failed); later lines as for the site's own | `fr_held`, `fr_failed`, with `$hand` | `thread-hand-held` |
| By hand, expired | The reminder the CEO wrote for Jason by hand (message {id}) was never sent: it expired. If the question still waits for him, the site sends its own reminder about {what}. | `fr_hand_expired` | `thread-hand-expired` |
| By hand, skipped | The message {id} the CEO wrote for Jason was not sent: this question already has its reminder. (Or: the question no longer waits for him; its id is not for any question waiting on this ticket now) | `fr_skipped` | `thread-hand-skipped` |
| He answers while the CEO's task is open | Task #{n} is withdrawn: Jason answered {what} on his own login, so nobody has to tell him about it any more. | `fr_moot` | `thread-moot` |
| …the brief is withdrawn | Task #{n} is withdrawn: the CEO's brief (task #503) was withdrawn, so nobody has to tell Jason about it any more. | the same | `thread-moot-withdrawn` |
| …the ticket is merged or closed | Task #{n} is withdrawn: the ticket was merged into {no}, so nobody has to tell Jason about {what} any more. ("the ticket was closed, …") | the same | none |
| An Undo of that brings the question back, its reminder undelivered | The question waits for Jason again, and his reminder is still not delivered. The CEO has task #{n}, to tell him another way. | `fr_back` | none |
| The CEO's result comes after that | The CEO's result on task #{n} came after the task was withdrawn. It changed nothing. The CEO recorded: {how, when, reference} (the last sentence is left out if nothing was recorded) | `fr_late` | `thread-late` |

{the Pulse sentence}: "The reminder is in his Pulse, but only its email counts as delivery." It is left out when there is no such message. `fr_told` and `fr_told_message` are also the task's evidence.

## 3. The CEO's task

- **Name and what it asks** (387 characters at most, with 5-digit ids; live cuts a task at 400): "**The CEO tells Jason another way:** the reminder about {what} wasn't delivered. In chat, by Microsoft 365 email or in releases/batch.json, say it waits for his answer, given only on the ticket: {link}. Finish this task with how, when (UTC) and a reference (a link or message id). A reply to you approves nothing."
- **On the phone** live cuts a task's row to one line, so this task's fold opens with "**Task**" and the words whole. The link in it can be pressed.
- **In the fold** (`fr_task_note`): "It runs when this ticket's turn comes. The CEO can finish it sooner. A message in releases/batch.json needs the id {key}-told." Then, for a brief: "If Jason answers the CEO, the CEO records his words as passed on, withdraws the brief and doesn't ask him again." At Tier V (`ceo-task-tier5`): "If Jason answers the CEO, the CEO records his words as passed on and doesn't ask him again. The question stays open on the ticket." With the turn, the first two sentences are "It runs now."; once it has started, "It is running now."
- **The page's top** (`fr_top`): "Waiting on: the CEO, to tell Jason another way that a question waits for his answer (task #504, which runs when this ticket's turn comes). Nobody else needs to do anything." The last sentence is left out on Jason's own login, and while another task or question is open.
- **Withdraw**, for everyone but Jason, is greyed, with its reason beside it: "Only Jason (the Founder) can withdraw this task while his reminder is undelivered. The CEO finishes it by telling him; if the question is answered first, the site withdraws it."
- **What the server answers** (not in a shot):

| Asked for | Words |
|---|---|
| Done without all three | Not marked Done: give how Jason was told, when (date and time, UTC) and a reference (a link or the message id). (Only what is missing is named) |
| Done by a message that hasn't been delivered | Not marked Done: message {id} has not been delivered to Jason ({why}). Finish this task once it is, or tell him another way. |
| Done by a message with the reminder's own id, which the site skipped | Not marked Done: message {id} was not sent, because that is the reminder's own id. Send it again with the id {key}-told, or tell him another way. |
| Undo of the site's own withdrawal, after his answer | This can't be undone: Jason has answered, so nobody has to tell him. |
| Done by anyone but the CEO | Only the CEO can finish this task: the CEO tells Jason, then records how, when and a reference. |
| Withdraw by anyone but Jason | the reason above |

## 4. The notice settings (`settings`)

- **A decision still waiting for you** · Urgent
- One reminder for each question on a support ticket that has waited 2 days for your answer, with the link to answer on (decisions/0184 §2).
- Only Jason (the Founder) gets this one. It always comes by email, because it is sent only when a ticket waits for his answer.

The last line replaces live's "it's about your account's safety", which isn't true of this notice. It needs one line in `Notify::settings`. Live says the same untrue thing on every other Founder notice; that is not changed here.

## 5. FAQ (`faq/`, the whole files)

| File | Base | What changes |
|---|---|---|
| `180-work-queue/0080` | release 1's (`design/2445/first/0080`) | "A reminder to Jason and a closing date … are coming…" becomes three paragraphs, the first starting, word for word, "After 2 days, the site sends Jason one reminder", then "A timed close for this wait is coming. Until then the ticket keeps waiting for his answer." |
| `180-work-queue/0020` | live's | Its second entry: "one waiting for Jason's (the Founder's) answer keeps waiting, and after 2 days the site sends him one reminder for each question" |
| `030-the-directory-get-local/0930` | live's | "Three things are sent, each once" becomes "It sends the things below, each once except where this says otherwise"; the reminder, in its own paragraph, starting with the same words; and the two emails live already sends that the entry left out (a Critical Work-queue ticket, a GitHub key about to expire). "Four things" would still have been wrong |

## 6. Open

1. **Words drawn otherwise than the list,** because the listed ones can't hold in some state (accepted by the builder; named here for the reviewers): `fr_moot` when the brief is withdrawn or the ticket is merged or closed ("the brief the CEO's brief", and an "it" that would have meant the merge); the fold's and the top's "runs when" once the ticket has the turn or the task has started; "Nobody else needs to do anything" on Jason's own login, and while other work is open; `fr_late`, which leaves out "The CEO recorded" when nothing was recorded; FAQ 0930's last sentence, which now has 0080's "and the question still waits for him". Both entries also say it of the second send.
2. **"No address shows" can't be promised** if the question itself quotes one: his question is shown word for word. A mail program may also make a link of a file name such as `playbooks.md`.
3. **`fr_need_told`** is true only of a message the site skipped. An id it did try (a hand message taken over, held or failed) gets the other refusal, "has not been delivered".
4. **When he answers,** two lines in a row say "Jason answered the CEO's brief (task #503) on his own login": release 1's, then this one.
5. **Not true, or not clear, in some state** (drawn as listed): `fr_back` says "The question" without saying which, though two may wait; `fr_skipped`'s second and third reasons both fit a question that was asked, ended and asked again (the third is meant); the refused Undo has words only for "Jason has answered", not for a brief that is still withdrawn or a ticket still merged or closed.
6. **The email's time zone.** Drawn as Arizona's. The site keeps his zone only if he has set quiet hours; without one, write UTC, labelled.
7. **FAQ 0050** (withdrawing a task) isn't in the plan's list. Its general rule now has this exception; 0080 states it.

## 7. Shots and how they are made

Each at 1280 and 390, deviceScaleFactor 2: `email`, `email-tier5`; `thread-sent`, `thread-two`, `thread-tier5`, `thread-held`, `thread-held-sent`, `thread-held-task`, `thread-failed`, `thread-resent`, `thread-task`, `thread-told`, `thread-told-message`, `thread-hand`, `thread-hand-held`, `thread-hand-expired`, `thread-hand-skipped`, `thread-moot`, `thread-moot-withdrawn`, `thread-late`; `ceo-task`, `ceo-task-jason`, `ceo-task-tier5`, `ceo-task-top`, `ceo-task-top-jason`; `settings`; `faq-0080`, `faq-0020`, `faq-0930`.

`bash run.sh <traverse-3way-sync> <scratch dir>` (`DRAFT_2456=<commit>` takes the card from a later draft): all 255 checks pass. The checks: the words, no closing date, no approval in his name, no address shown in the email, three paragraphs, the same with another question waiting, one button, nothing cut off, no sideways scroll. At 1280 the thread shows its newest three lines, as live does; at 390 it is opened whole.

**Not checked:** a real send, and the email in a real mail program (the card is drawn in Chromium; Outlook and Gmail draw tables their own way); the notice as Pulse and push show it; the server's refusals, which are words only; the real release 1 page, which isn't built yet. The settings are drawn without the admin's frame. Live's FAQ page shows none of `180-work-queue`'s entries (no `topic.md`); the copy was given one.
