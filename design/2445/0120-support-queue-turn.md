### While the support queue is paused, which ticket gets the next turn?
The next one in the queue's order: Critical first, then Urgent, Due and Routine; within each, highest tier, then soonest due, then oldest. The turn passes by itself, so staff don't need to pass it on.

While the support queue is paused, only the ticket whose turn it is runs its tasks. Tasks on the other tickets stay Queued, say whose turn it is, and run by themselves when their ticket's turn comes.

A turn ends when the ticket is Resolved, Closed, merged into another ticket, or Pending. Its thread then says its turn is over and which ticket is next. The next ticket's thread says it is its turn.

An Escalated ticket keeps its turn while it waits for an answer. The one exception, Escalated or not: when all a ticket waits for is Jason's answer to a Decision Brief, it goes Pending, and its turn ends. A Pending ticket is passed over; once it resumes, it takes its place in the order again, and so does a ticket that is reopened. If no other ticket can take the turn, it stays where it is until one can.

Verify now doesn't wait for a turn, because it is the site's own check rather than a task. Staff only: this is the team's page (Dashboard & Pulse, Support queue).
