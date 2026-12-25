# #2445, first release: the build list from the design reviews

Mockup r3: `design/2445/README.md` section F on `claude/design-2445` (d3436c154f, move 21985). All five named roles pass, with conditions the build takes without new shots:
cognitive-load 21989, advocate-staff-views 21990, content-editor 21993, editorial-director 21994, ui-ux-reviewer 21996. Where they overlap, one wording is chosen here.
Section F's words stand except as below. "Turn" words follow `SupportRun::paused($ticketId, $pdo)`.

## Conditions

1. **Box, line 1.** Staff: "This ticket waits for Jason's answer. What it asks isn't approved until he records his answer here." Jason: "This ticket waits for your answer. What it asks isn't approved until you record your answer here." (21994; it replaces the CTO's words in 21976: untrue once one of two is answered.)
2. **The line at the top once the ticket is Escalated again.**
   - Staff: "Waiting on: task #503, which runs with Jason's words when this ticket's turn comes. Task #452 still needs Jason's answer."
   - Jason: "Waiting on: task #503, which runs with your words when this ticket's turn comes. Task #452 still needs your answer: press Record ruling."
   - Both answered, neither started: "Waiting on: tasks #452 and #503, which run with Jason's words when this ticket's turn comes."
   - A task added: "Waiting on: task #{n}, which runs when this ticket's turn comes. Then the ticket waits for Jason again."
   - The task has stopped: "Waiting on: task #{n}, which has stopped: {its next step}".
3. **Forms once every brief or question is answered.** Staff: "Jason has already recorded his ruling on his own login. What you record here is kept with your name on it: it isn't his approval." Jason, someone else's words: "Kept on the ticket as their words. It isn't your answer."
4. **Undo reason once the task has started** ends: "To change what was done, add a task."
5. **Tier V, answering again.** The newest ruling naming the same question counts, for work that hasn't started (CTO, move 22000).
   - Under the question: "You have answered this. A new answer replaces it." Note: "Recorded on your own login, this is your answer. It replaces the one before it for work that hasn't started."
   - Undo reason: "Jason's own ruling can't be undone yet. To change his answer, he records a new ruling on this ticket. It changes only work that hasn't started." (Jason: "Your own… you… your…".)
   - Thread: "Jason answered the question again on his own login. This answer replaces the one before it." It adds, where so: "(already started with the earlier answer: task #…)". It closes nothing twice and moves nothing. A question opened since is answered on its own.
   - FAQ 0050: "Jason's (the Founder's) own ruling, recorded on his own login, can't be undone yet. To change his answer he records a new ruling: on the same brief, before its task starts, or, for a Tier V question, on the ticket. It changes only work that hasn't started."
6. **Run or Withdraw on one of two briefs** ends: "The ticket then waits for his answer to task #{other}." (three or more: "the others"), without the queue's-order sentence.
7. **A brief marked done** is refused for `page` and `agent` while it waits (CTO, move 22000): "Jason hasn't answered this brief, so it can't be marked done. He records his ruling here, or the brief is withdrawn with a reason." Code, and the brief's own run, still finish it. No "marked done" thread line.
8. **What counts as a brief** (CTO, move 22000): the CEO's No-go task whose next step has exactly one question marker ("Question to" at the start or right after " · "), addressed to Jason or the Founder, with or without "No-go: <why> · " before it and a bracket before the colon.

## Taken from the suggestions

- Three briefs, one answered: keep "The ticket then waits for your answer to the others."
- When the ticket has the turn: "The brief's task then runs with your words." (no "now").
- FAQ 0120: "But when all a ticket waits for is Jason's answer to a Decision Brief, it goes Pending, Escalated or not, and its turn ends."
- FAQ 0080 adds: "The wait also ends if the brief is run again or withdrawn; neither is his approval."
- "Your words are still in the form" for "in the box". No full stop after a quote that ends in "?".
- Under a replaced ruling, Undo's reason is "A newer ruling replaced this one."
- "When it was said" is filled in with now on both forms.
- The staff box puts the link last: "The page to send him: {link}". The link stays in Jason's box too: an email reply's reader needs the address (CTO, 21976).

## Checks from the reviews, for the page test

- "Choose which brief you are answering." shows every time none is chosen (the mockup's check failed once and was never explained).
- Details and the box count the open briefs when the page is drawn, never from the stored detail: #452 withdrawn leaves one.
- A Tier V ticket whose "Answer the escalation" task is itself the brief: his ruling closes the question, the task is Done with his words, and the Tier V words show.
- The CTO's added tests (move 22000): answered twice at Tier V, only the newest in the next packet; a new question after the first answer; Done refused from the page and an agent, by `task_done` and by a result; the match, with a quoted question to Jason before one to someone else.
