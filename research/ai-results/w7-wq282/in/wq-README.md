# The Work queue, simplified: the admin's landing page (mockup)

Jason, 2026-12-03 21:55 UTC, on the board he saw at 21:37 UTC: "the layout is not up to my standards for simplicity."
This mockup is the simplification he asked for before the page moves to `/admin/config/work-queue`, where the admin
opens. It has sample rows only. `node design/work-queue-simple/shoot.cjs` writes the shots at 1280 and 390 (the page,
`#filter`, `#more`, `#empty`). Neither width scrolls sideways.

## What the page is

1. **One header line:** the title "Work queue", the count of tickets that need someone now, **View: Needs action ▾** (the one
   filter dropdown, R17), **+ New ticket**, and **⋯**.
2. **One notice line at most** (R15's notices box): the Founder's ruling, oldest first, "1 of 3", and one **Decide**
   button. It shows only when a ruling is waiting.
3. **The queue:** one list, ordered by who must act first (R23: a list is a queue). It has no folds. Three thin group
   labels name what each block of rows needs: a session, a review, or nobody (working now). Each row has a status dot,
   its title, one sub-line (#id · role), its age, **one** next action (Start a session, Review or Open) and ⋯ (0058 §11,
   table-standard §7). The group label carries the status word, so rows don't repeat it. There is no footer, because the
   header already gives the count.
4. **Columns cut from 8 to 3:** Ticket (dot, title and sub-line), Age and Next action. The ID and Assigned role move into
   the sub-line, and Area moves into the View dropdown. Stage goes, because the group label already says it.
5. **At 390:** each row is a card (dot and title beside its button, then the sub-line), edge to edge (3px). The
   header becomes the title with ⋯, then the filter and New ticket side by side.

## Where each removed element went (R3: nothing is dropped)

| On the board at 21:37 | Where it goes |
|---|---|
| Score gauge | The Control Board's gauges, linked from ⋯ "Score and targets" |
| Target line | The same place, beside the gauge it measures |
| Batch notice | The Releases page, linked from ⋯ "Today's batch". When the batch needs the Founder's OK, it becomes the one notice line |
| Search box | Inside **View: Needs action ▾**, at the top of the dropdown ("Find a ticket"). Typing filters the list |
| Filters button and chips | **View: Needs action ▾**: Needs action, All open, Mine, Backlog and on hold, Done this week, plus Area and Role. The chosen view is the button's label |
| + New ticket | Kept in the header |
| Intake text | Inside the New ticket dialog. ⋯ "How tickets come in" opens it as help |
| Incident cards | The Control Board's alarms, linked from ⋯ "Incidents (n)". An incident that needs someone's action becomes a row in the queue |
| Needs Founder fold | The notice line (one ruling at a time, the #201 rule) |
| Active now, Ready to run folds | Group labels in the single list, Ready first because it waits on someone |
| Backlog and stale fold | The filter's "Backlog and on hold" view. It leaves the default view because nothing there needs action now |
| Site health section | The Site health page, linked from ⋯ "Site health (n)". Its findings stay tickets with their lane (#201) |

## Open item

The landing rule (the admin opens here) and the menu entry (first in System Configuration's sections) remain the ADR
manager's open item, as a suggestion under 0171 §12. This mockup doesn't decide them.

## Revision 2 (the specialists' review, 2026-12-03)

The Guardian's and the Editorial Director's changes are applied. The footer and its "All open" link are gone, and the
empty state keeps one "See all 31 open" link in the brand colour. The status words are gone, leaving the dot and the
group labels. The sub-line is #id · role, with Area in the dropdown and #218 naming its role. The filter is labelled
"View: Needs action ▾".

## Rules applied

R23 (a list is a queue, one action per line), R17 (390 first, filters as one dropdown, edge-to-edge cards, no
breadcrumbs), R15 (one notices box), 0058 §11 (card anatomy, 30px round ⋯), and design/table-standard.md (§2 status
first, §4 one filter button, §5 a 52px row with one sub-line, §7 one visible button and ⋯, §12 phone cards). The ticket
drawer, the Assign menu and the toast with Undo are kept as #186 revision 2 approved them.
