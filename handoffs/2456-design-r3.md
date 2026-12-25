# #2456 2a: design round 3, the last word fixes

From round 2's reviews of `design/2456` at 8fe55d7644: cognitive load passes (move 22065); content editor (22066), staff views (22067) and editorial director (22068) ask for the changes below. These replace the same lines in `2456-design-r2.md`. Everything else stays.

1. **FAQ 0080**, the "While that task is open…" sentence (22066 and 22068, one wording for both): `While that task is open, the ticket works that task and waits on the CEO, whatever its tier. Jason can still answer on the ticket. If no other task or question on the ticket is open, nobody else needs to do anything.` And a new paragraph starts at `If it still isn't delivered and the question still waits for him` (22065).
2. **The fold (`fr_task_note`)** (22067). A brief: `If Jason answers the CEO, the CEO records his words as passed on, withdraws the brief and doesn't ask him again.` Tier V: `If Jason answers the CEO, the CEO records his words as passed on and doesn't ask him again. The question stays open on the ticket.`
3. **`fr_task`** (22068): `the site's reminder about {what} wasn't delivered` becomes `the reminder about {what} wasn't delivered`.
4. **`fr_held`, `$second`** (22068), opening: `The reminder to Jason about {what} was due to go once more, by email only, and it is not delivered yet: its email is held ({why}).`
5. **`fr_hand_expired`** (22068), end: `If the question still waits for him, the site sends its own reminder about {what}.`
6. **`fr_skipped`** (22068), the third reason, for a mistyped id and for an earlier asking's, `-told` ids included: `its id is not for any question waiting on this ticket now`.
7. **`fr_moot`** (22065, 22066), the news first: `Task #{n} is withdrawn: {reason}, so nobody has to tell him about it any more.` The withdrawn, merged and closed reasons keep their "tell Jason about…" endings.
8. **Two lines the plan needs and `words.php` lacks** (22068, plan r8's Undo rules):
   - an Undo brings the CEO's task back: `The question waits for Jason again, and his reminder is still not delivered. The CEO has task #{n}, to tell him another way.`
   - Undo of the site's own withdrawal, refused after his answer: `This can't be undone: Jason has answered, so nobody has to tell him.`

**Settled after the designer's round 3 (move 22072), words only, for Build:**
- The task is back after an Undo names its question: `{What} waits for Jason again, and his reminder is still not delivered. The CEO has task #{n}, to tell him another way.`
- Undo of the site's withdrawal, refused, in this order (moves 22077, 22075):
  1. the withdrawn task's reminder isn't for the newest asking: `This can't be undone: Jason has been asked again since.`
  2. he has answered: `This can't be undone: Jason has answered, so nobody has to tell him.`
  3. it isn't waiting for another reason: `This can't be undone while {what} isn't waiting for Jason's answer.` and, where the brief was withdrawn or the ticket merged, ` Undo that first, and the site brings this task back by itself if his reminder is still not delivered.`
- `fr_skipped`, in this order: an id that isn't the newest asking of a question on this ticket (mistyped, or an earlier asking's): the third reason; the newest asking, but it no longer waits: the second; it waits and has its reminder: the first.

**Reviews:** cognitive load passes (22065), content editor (22074), staff views (22075); the editorial director passes with the order above placed (22077). Build takes these lines from here, not from `words.php`, and tests each refusal, in this order.
