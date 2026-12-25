# #2456 2a: design round 2, one list

From the four reviews of `design/2456` at 0be9a7fec (moves 22033 cognitive load, 22034 staff views, 22035 content editor, 22040 editorial director) and the CTO's rulings (move 22036; plan r5). Where two reviews word the same line differently, the words below satisfy both, with the reason. Everything not listed stays.

## 1. The email (`fr_mail`), in this order

1. (a), a brief: `Decision (nothing changes on the site yet): the CEO asks, "{question}"`
   (b), Tier V: `Decision (nothing changes on the site yet): only you can decide this (Tier V). {who} escalated it: "{question}"`
2. `It has waited for your answer on ticket {no} since {since}. This is the only reminder for this question.`
3. Only if others wait. One: `When this was written, another question on this ticket also waited for your answer. This reminder isn't about that one.` Several: `When this was written, {n} other questions on this ticket also waited for your answer. This reminder isn't about those.`
   (No task numbers: 22033, 22035. True when a held email goes late, or he answers the other within its 2 days: 22040.)
4. Directly above the button: `Answer on the ticket, on your own login, with Record ruling. A reply to this email moves nothing, and nothing is approved until you record your answer on the ticket.`

Gone: "The brief's task then runs…", "Your ruling closes the question.", and so `$turn`.
**Subject:** a question cut at brackets shows `(…)` there, as `fw_short` does, so a condition isn't dropped silently.
**Footer, this kind only:** `You get this email because a question on a support ticket waited 2 days for your answer. This kind always comes by email. Change its push: https://traversence.com/admin/dashboard/comms`

**The template** (move 22049; replaces "draw the raw address as it is"): the email is drawn in the branded card, with `Mailer::card` in `handoffs/2456-draft.patch`: title (the subject), the paragraphs above, one button, the footer. No address shows anywhere in it. The footer's last sentence becomes the linked words `Change its push` to `/admin/dashboard/comms`. The plain-text part keeps the addresses; show it once in the README, not as a shot. The CMO still rules on length, the sender's name and the footer's words.

## 2. Thread lines

- `FR_ONLY`: `The site sends no other reminder unless he is asked again.`
- `fr_pulse`: ` The reminder is in his Pulse, but only its email counts as delivery.`
- `fr_held`, end: `If it still hasn't gone then and the question still waits for him, the CEO gets a task to tell him another way.`
- `fr_failed`, end: `If the question still waits for him, the site sends the email once more. If that isn't delivered either, the CEO gets a task to tell him another way.` The resend is the email alone, on the same message: one Pulse message, no second push. `fr_resent` says the email was sent once more.
- `fr_hand_not` splits. The site takes a real hand message over:
  - held or failed: the words of `fr_held` / `fr_failed`, opening `The reminder the CEO sent Jason by hand (message {id}) about {what} …`; later lines as for the site's own.
  - expired: `The reminder the CEO wrote for Jason by hand (message {id}) was never sent: it expired. The site sends its own reminder about {what}.`
- Skipped hand messages (move 22046, 5), once each:
  - the reminder's id: `The message {id} the CEO wrote for Jason was not sent: {why}.` Why: `this question already has its reminder`; `the question no longer waits for him`; `its id matches no question on this ticket`.
  - a `-told` one, its question no longer waiting: the same line, `the question no longer waits for him`.
- A late result on the withdrawn task (move 22046, 6): `The CEO's result on task #{n} came after the task was withdrawn. It changed nothing. The CEO recorded: {how, when, reference}`
- `fr_moot`, by the site: `{reason}, so nobody has to tell him about it any more. Task #{n} is withdrawn.` Reasons: `Jason answered {what} on his own login`; `The brief {what} was withdrawn`; `The ticket was merged into {no}`; `The ticket was closed`. Only the first says he answered. (2b adds its own for a question taken back.)

## 3. The CEO's task

- `fr_task`, 400 characters at most, tested with 5-digit ids: `The CEO tells Jason another way: the site's reminder about {what} wasn't delivered. In chat, by Microsoft 365 email or in releases/batch.json, say it waits for his answer, given only on the ticket: {link}. Finish this task with how, when (UTC) and a reference (a link or message id). A reply to you approves nothing.`
  (Says who acts, 22034, and keeps the name before the first colon; he answers only on the ticket, 22033, 22035.) Change the patterns in `mockup.php` and `shots.mjs`.
- Under it, in the task's fold: `It runs when this ticket's turn comes. The CEO can finish it sooner. A message in releases/batch.json needs the id {key}-told.` Then (move 22047): for a brief, `If Jason answers you, record his words as passed on, withdraw the brief and don't ask him again.` At Tier V: `If Jason answers you, record his words as passed on and don't ask him again. The question stays open on the ticket.`
- The page's top, this task only: `Waiting on: the CEO, to tell Jason another way that a question waits for his answer (task #504, which runs when this ticket's turn comes). Nobody else needs to do anything.`
- `FR_TASK_OFF`: `Only Jason (the Founder) can withdraw this task while his reminder is undelivered. The CEO finishes it by telling him; if the question is answered first, the site withdraws it.`
- New refusal: `Not marked Done: message {id} was not sent, because that is the reminder's own id. Send it again with the id {key}-told, or tell him another way.`

## 4. Settings (`FR_KIND_EMAIL`)

`Only Jason (the Founder) gets this one. It always comes by email, because it is sent only when a ticket waits for his answer.` (The reason: 0172 §4.4, move 22047. Every staff login sees the row, and it is read when nothing waits: 22034, 22040.)

## 5. FAQ

**0930.** First sentence: `The site emails the Founder (Jason) itself, through its own system email, so nothing outside has to be allowed to send mail.` Take the reminder's two sentences out of the block. The key notice: `A notice that one of the site's GitHub keys is about to expire goes out once for each key and expiry date.` After the block, its own paragraph:

> After 2 days, the site sends Jason one reminder for each question on a support ticket that still waits for his answer, with the link to answer on the ticket. A reply to that email moves nothing. If he is asked again later, the 2 days start again. If the email fails, the site sends it once more. If it still isn't delivered, the CEO gets a task to tell him another way.

**0080.** The reminder's paragraph becomes two:

> After 2 days, the site sends Jason one reminder for each question he hasn't answered, by email and in his Pulse, with the link to answer on. If the same question is put to him again later, the 2 days start again. A reminder the CEO sent by hand counts as the one reminder.
>
> The thread says whether the reminder was delivered; only its email counts. If its email is held, the site keeps trying for up to 30 minutes on a Critical ticket, 2 hours on an Urgent one and 24 hours on a Due or Routine one, by the priority a person set or the ticket came in with. If the email fails, the site sends it once more. If it still isn't delivered and the question still waits for him, the CEO gets a task on the ticket: tell Jason another way, then record how, when and a reference. While that task is open the ticket works that task and waits on the CEO, whatever its tier; nobody else needs to do anything. Only the CEO can finish the task. The site withdraws it if the question is answered or ends another way; otherwise only Jason can. Once it is finished, the thread says he was told, never that he answered.

**0020** stays.

## 6. Shots

Every changed screen again at 1280 and 390, plus: `thread-hand-held`, `thread-hand-expired` (in place of `thread-hand-not`), `thread-moot` (he answered; brief withdrawn). README: "Open" keeps only what is still open.
