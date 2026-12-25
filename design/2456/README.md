# #2456, release 2a: the one reminder to Jason (design gate mockup)

Plan: `handoffs/2456-plan.md` r4, "The count" and "2a". **Nothing is built and nothing was sent.** No new screen.

**Real:** the support ticket page, its thread and task lines, the notice setting and the FAQ page, from a copy of live (mirror ca0d3de) with release 1's page on it (`design/2445` at 7fadf25a6, first release).
**Sample data:** every person's name, date, ruling, task number (#452, #503, #504), message id, chat link, mail error and evidence. #503's question is ticket 5's own; #452's was made different here so two reminders can be told apart. The ticket's Done-when ("Jason has approved the draft") is ticket 5's own condition, not a statement.

`{since}`, `{until}`, `{when}`: a moment. On the thread it is stored as UTC (`2026-12-25T15:04:30Z`), and the page draws it in the reader's zone. `{why}` is the mail route's own reason. `{what}` is "the CEO's brief (task #503)", or, at Tier V with no brief, "the question on this ticket".
Each line is one function in `words.php`, which uses five helpers of `design/2445/words.php`.

## 1. The email (`fr_mail`; button "Answer on the ticket")

Subject: **Decide: {the question's first sentence, without its brackets} (reminder)**

> Decision (nothing changes on the site yet): a question on ticket {no} has waited for your answer since {Dec 25, 2026, 8:04 AM MST}.
>
> The CEO asks: "{question}"
>
> Answer on the ticket, on your own login, with Record ruling. The brief's task then runs with your words when the ticket's turn comes. A reply to this email moves nothing.
>
> Nothing is approved until you record your answer there. This is the only reminder for this question.
>
> Answer on the ticket: {full link, ending `#st-wait`}

- **Tier V, no brief:** paragraph 2 is "Only you can decide it (Tier V). The question, as {who} escalated it: "…""; paragraph 3 says "Your ruling closes the question." in place of the task's sentence.
- **Another brief waits too,** before the last paragraph: "The ticket also waits for your answer to task #452. It has its own reminder." (Several: "…tasks #452 and #470. Each has its own reminder.")
- **The ticket has the turn:** "The brief's task then runs with your words."
- The footer is live's, with the kind's name.
- **By hand:** the CEO's message in `releases/batch.json` uses the same subject, body, button and link. Its footer names "A message from the session manager", because that is its kind.

**Changed from the draft patch, and why:**

| Draft | Now | Why |
|---|---|---|
| Subject from the brief's name | From the question | #503's task is named "Answer the escalation: … never sent to Jason". That would have been his subject line |
| "has waited 2 days" | "has waited for your answer since {date, time, zone}" | A held email can go up to a day later, so a count of days goes stale. A date stays true |
| "the CEO's brief on ticket … has waited"; "ticket … (Tier V) has waited" | "a question on ticket … has waited", in both cases | The question waits. The ticket may have worked other tasks meanwhile |
| "Answer on the ticket, with Record ruling" | adds "on your own login" | Nothing else counts as his answer |
| "Nothing is approved without your own answer" | "Nothing is approved until you record your answer there" | An answer in chat or by email doesn't approve either |

## 2. Thread lines (by the clock, unless it says otherwise)

| State | Words | Function | Shot |
|---|---|---|---|
| Sent | Reminder sent to Jason: {what} has waited for his answer since {since}. In his Pulse; email accepted by the mail server. The site sends no other reminder for this question. (Tier V: "for his ruling") | `fr_sent` | `thread-sent`, `thread-two`, `thread-tier5` |
| Held | The reminder to Jason about {what} is not delivered yet: its email is held ({why}). It is in his Pulse. The site tries the email again by itself until {until}. If it still hasn't gone then, the CEO gets a task to tell him another way. | `fr_held` | `thread-held` |
| Held, then it went | The held reminder to Jason about {what} has now gone. In his Pulse; email accepted by the mail server. The site sends no other reminder for this question. | `fr_held_sent` | `thread-held-sent` |
| First send failed | The reminder to Jason about {what} was not delivered: its email failed ({why}). It is in his Pulse. The site sends it once more. If that isn't delivered either, the CEO gets a task to tell him another way. | `fr_failed` | `thread-failed` |
| Sent again, delivered | The reminder to Jason about {what} was sent once more, and this one was delivered. In his Pulse; email accepted by the mail server. The site sends no other reminder for this question. | `fr_resent` | `thread-resent` |
| Sent again, held | The reminder to Jason about {what} was sent once more, and it is not delivered yet: … (as Held) | `fr_held(…, second)` | none |
| Not delivered: failed twice | The reminder to Jason about {what} was not delivered: its email failed twice ({why}). It is in his Pulse. The site doesn't try it again. The CEO has task #{n}, to tell him another way. | `fr_undelivered` | `thread-task` |
| …held too long | … its email was still held after 30 minutes, the time allowed ({why}). … | the same | `thread-held-task` |
| …it can never go | … its email can't go ({why}). … | the same | none |
| Its task is added (release 1's words) | Status Pending → Escalated: The wait is over for now: The system added a task (#{n}). It runs when this ticket's turn comes. The ticket then waits for Jason again. | 2445's `fw_over` | `thread-task`; the page's top, `ceo-task-top` |
| Told, in chat or by Microsoft 365 | The CEO told Jason in chat, {when}, that {what} waits for him. Reference: {link or id} (by the CEO's record; not checked by code). He was told; this is not his answer. ("by Microsoft 365 email") | `fr_told` | `thread-told` |
| Told, by a message the site sent | The CEO told Jason by a message the site sent, {when}, that {what} waits for him. Reference: message {id}. In his Pulse; email accepted by the mail server. He was told; this is not his answer. | `fr_told_message` | `thread-told-message` |
| Sent by hand, delivered | Reminder sent to Jason by the CEO, by hand (message {id}): {what} has waited for his answer since {since}. In his Pulse; email accepted by the mail server. It counts as the one reminder: the site sends no other reminder for this question. | `fr_hand` | `thread-hand` |
| Sent by hand, not delivered | The CEO's reminder by hand to Jason (message {id}) was not delivered: {why}. It doesn't count, so the site sends its own reminder about {what}. | `fr_hand_not` | `thread-hand-not` |
| He answers while the CEO's task is open (not in the plan; "Open", 2) | Jason answered {what} on his own login, so nobody has to tell him about it any more. Task #{n} is withdrawn. | `fr_moot` | none |

"It is in his Pulse." is left out when there is no such message. `fr_told` and `fr_told_message` are also the task's evidence.

## 3. The CEO's task

- **Name and what it asks** (387 characters; live cuts a task at 400): "**Tell Jason another way:** the site's reminder about {what} was not delivered. Tell him it waits for his answer on {link}, in chat, by Microsoft 365 email or by a message in releases/batch.json. Then finish this task with how, when (UTC) and a reference (a link or the message id). A reply to you approves nothing."
- **On the phone** live cuts a task's row to one line, so this task's fold opens with "**Task**" and the words whole. The link in it can be pressed.
- **Withdraw**, for everyone but Jason, is greyed, with its reason beside it: "Only Jason (the Founder) can withdraw this task while his reminder is undelivered. The CEO finishes it by telling him."
- **The page's top:** "Waiting on: task #504, which runs when this ticket's turn comes" (release 1's `fw1_escalated`).
- **What the server answers** (not in a shot):

| Asked for | Words |
|---|---|
| Done without all three | Not marked Done: give how Jason was told, when (date and time, UTC) and a reference (a link or the message id). (Only what is missing is named) |
| Done by a message that hasn't been delivered | Not marked Done: message {id} has not been delivered to Jason ({why}). Finish this task once it is, or tell him another way. |
| Done by anyone but the CEO | Only the CEO can finish this task: the CEO tells Jason, then records how, when and a reference. |
| Withdraw by anyone but Jason | the reason above |

## 4. The notice settings (`settings`)

- **A decision still waiting for you** · Urgent
- One reminder for each question on a support ticket that has waited 2 days for your answer, with the link to answer on (decisions/0184 §2).
- This one always comes by email: a ticket is waiting for you.

The last line replaces live's "it's about your account's safety", which isn't true of this notice. It needs one line in `Notify::settings`. Live says the same untrue thing on every other Founder notice; that is not changed here.

## 5. FAQ (`faq/`, the whole files)

| File | Base | What changes |
|---|---|---|
| `180-work-queue/0080` | release 1's (`design/2445/first/0080`) | "A reminder to Jason and a closing date … are coming…" becomes the paragraph that starts, word for word, "After 2 days, the site sends Jason one reminder", then "A timed close for this wait is coming. Until then the ticket keeps waiting for his answer." |
| `180-work-queue/0020` | live's | Its second entry: "one waiting for Jason's (the Founder's) answer keeps waiting, and after 2 days the site sends him one reminder for each question" |
| `030-the-directory-get-local/0930` | live's | "Three things are sent, each once" becomes "It sends the things below, each once except where this says otherwise"; the reminder; and the two emails live already sends that the entry left out (a Critical Work-queue ticket, a GitHub key about to expire). "Four things" would still have been wrong |

## 6. Open: where the plan's rules and the words pull apart

1. **The CEO's task waits for a turn.** The ticket is Pending, so its turn has passed. The task is an ordinary one, so the page truthfully says "It runs when this ticket's turn comes" (`ceo-task`). Jason could be told much later than the plan intends, and 2b's 5 days start only then. The CTO's to settle: let this one task run without the turn, or accept the delay. If it runs at once, those words become "now".
2. **He may answer while that task is open.** The plan lets nobody but him withdraw it, so the CEO would have to tell him about a question he has answered. Suggested: code withdraws it, with `fr_moot`. In the same way, a held email mustn't be tried, or a failed one resent, once he has answered: it would say the question still waits.
3. **"This is the only reminder for this question" isn't quite so when a send fails.** The failed one is already in his Pulse, and the resend puts a second, identical one there. If that fails too, the CEO also tells him. The sentence is kept as fixed. Suggested: the resend replaces the first one in Pulse.
4. **A hand message held by a pause.** It isn't delivered, so by the plan it doesn't count and the site sends its own. If the pause is then lifted, both could reach him. The builder must see that a hand message never goes after the site's own.
5. **The footer says "because of your choices",** but no Founder notice's email can be turned off. Live's words; not changed.
6. **The email's time zone.** Drawn as Arizona's. The site keeps his zone only if he has set quiet hours; without one, write UTC, labelled.
7. **FAQ 0050** (withdrawing a task) isn't in the plan's list. Its general rule now has this exception; 0080 states it.
8. **Every staff login sees "A decision still waiting for you"** in its settings, as it does live's other Founder notices, though only Jason gets it.

## 7. Shots and how they are made

Each at 1280 and 390, deviceScaleFactor 2: `email`, `email-tier5`, `email-two`; `thread-sent`, `thread-two`, `thread-tier5`, `thread-held`, `thread-held-sent`, `thread-held-task`, `thread-failed`, `thread-resent`, `thread-task`, `thread-told`, `thread-told-message`, `thread-hand`, `thread-hand-not`; `ceo-task`, `ceo-task-jason`, `ceo-task-top`; `settings`; `faq-0080`, `faq-0020`, `faq-0930`.

`bash run.sh <traverse-3way-sync> <scratch dir>`: 184 checks pass (the words, no closing date, no approval in his name, nothing cut off, no sideways scroll). At 1280 the thread shows its newest three lines, as live does; at 390 it is opened whole.

**Not checked:** a real send, and the email in a real mail program (it is drawn from `Notify::deliverEmail`'s own layout); the notice as Pulse and push show it; the server's refusals, which are words only; the real release 1 page, which isn't built yet. The settings are drawn without the admin's frame. Live's FAQ page shows none of `180-work-queue`'s entries (no `topic.md`); the copy was given one.
