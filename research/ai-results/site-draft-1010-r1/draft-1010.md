PLAN:
The G30 change is already on main (PR #2215), so there is nothing left to draft.
- queue.py already passes a recording by `PM task call (<id>-<stamp>)` on its own ticket `<id>` when `ticket_rule.check` returns "isn't open on the Work queue". Other tickets and other sessions stay refused.
- test_queue_new_goal.py already has `CallOnItsNewTicket`: the own-ticket pass, plus the other-ticket and session refusals.
- The change was checked only by reading the files given; nothing was run.
- Assumes: `ticket.check` is where the 'isn't open' refusal comes from. Its code was not carried; the visible `move_of` code matches the refusal text.
FILES:
none: no file changes
CHANGES:
none
