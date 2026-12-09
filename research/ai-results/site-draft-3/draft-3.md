The ticket arrived with an empty Brief, and the Goal and Done-when lines contradict each other: the Goal asks for a "Seen by …" state line, the Done-when says "No Undo on any alarm." I can't tell whether you want Undo removed from alarms that currently have it, or want the new state line shown without any Undo ever being offered. Those lead to different code changes, so I'd rather ask than guess.

I also can't see the repository, CLAUDE.md (so R3, R7, R11 and R37 are unread by me), or the alarm module, so I don't know:

- Where acknowledgement is currently rendered, or whether an Undo control exists today
- What "every alarm" covers (alarm types, list views, detail views, notifications, API responses)
- Whether "Seen by …, <time>" should replace an existing label or sit alongside it
- Time format and timezone (viewer's or alarm's), and what "Seen by" shows when the acknowledger is a deleted user or a system actor
- Whether Undo, if it exists, is backed by a server-side revert endpoint that would need removing too, or is purely a UI affordance

Questions that would unblock a real plan:

1. Does Undo exist today? If so, should it be deleted outright, or hidden while the server-side revert stays available?
2. Is the state line shown only after acknowledgement, with unacknowledged alarms showing their current state?
3. Which surfaces count as "every alarm"?
4. Should acknowledgement be fully irreversible, or can an admin still reverse it elsewhere?

Once you answer those and point me at the files (or paste the relevant alarm templates and acknowledgement handler), I'll write the plan and PHP 8.0-compatible code changes in the form a session can apply directly, checked against R3, R7, R11 and R37.

If you'd rather I proceed on an assumption, the most literal reading is: remove any Undo control from all alarm acknowledgement UI, and render "Seen by {name}, {time}" as the acknowledged-state line. Say so and I'll draft against that, with the unknowns above flagged as open items in the plan.
