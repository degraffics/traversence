# Support queue wireframes (Jason, 2026-12-18)

Jason's original wireframes, as he shared them in chat on 2026-12-18. They are the reference for the step 4 mockup (decisions/0184, claude-docs/support-queue-design.md).

- `support-queue-list.png`: the queue list. Columns: Ticket #, Subject, Category, Assigned, Status, Date, Due, and a priority badge. Every column has a filter and sort control; rows alternate in shade.
- `support-ticket-page.png`: the ticket page. On the left, a summary panel (Ticket #, Sent by, Category, Assigned, Status, Date, Due, Priority). Across the top, the Diagnostic and Escalate buttons and the Status and Priority dropdowns. In the main column, the Subject, then the original request (who sent it, what happened, the URL, attachments). Below that, Resolution tasks with a completion count, a checkbox, a timestamp and the task, the agent and the status, plus an add button. Then the Respond, Save and Mark Done buttons. At the bottom, the Activity and response thread: timestamp, action or response, and agent.

The design has since added Channel, Area and the badge as priority plus tier (decisions/0184). The mockup keeps this layout and adds those fields.
