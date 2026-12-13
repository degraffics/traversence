PLAN:
- Nothing left to draft. The brief states the fix is already on main (G30, PR #2215), and the files shown confirm it.
- queue.py's `move_of` already has the G30 pass-through, so a "PM task call (<id>-<stamp>)" recording on its own ticket <id> clears the "isn't open on the Work queue" refusal.
- Other tickets and other sessions are still refused: the pass requires the session name to match the pattern, the id to equal the move's ticket, and the refusal text to be the "isn't open" one.
- tools/batch-tests/test_queue_new_goal.py already carries CallOnItsNewTicket with the three cases: own ticket passes, another ticket's call is refused, a non-call session is refused.
- No change is needed, so there are no CHANGES. Close the ask.
- Assumes: ticket.check (tools/page-audit/ticket.py) returns a refusal string containing "isn't open on the Work queue" for a ticket missing from build-requests.json. I was not given its source. The existing tests exercise it with ticket 99996 absent from the list.
- The live check from the ticket (no 'isn't open' refusal of a call on its own ticket) can only be confirmed on the live queue, not from these files.

FILES:

CHANGES:
