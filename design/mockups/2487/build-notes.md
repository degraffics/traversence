# Build notes for the support queue mockup (#2487, version 4)

Small points from the eight roles' final reviews (moves 22386 to 22394). None blocked a pass, and the drawing wasn't changed for them, because a change would reset every review. **Where a note and the drawing differ, build the note.**

## The list
| Build it so | From |
|---|---|
| A private ticket stays last in its status for staff outside its work, whichever way a column sorts. Ticket # and Assigned sort normally. | Privacy, 22386 |
| Any role with a question waiting gets the line Jason gets at the top of the list, with a link to the ticket. | Staff Views, 22388 |
| That line's count drops as soon as one is answered. | Staff Views, 22388 |
| On a phone, a row says "Due · by 12/28/26", not "Due · Due 12/28/26". | Content editor, 22391 |
| Restart it finishes and shows its result, even if the person changes status while it runs. | Content editor, 22391 |
| After several restarts, only the latest line stays above the rows. | Simplicity Guardian, 22392 |
| On a phone, a changed order shows as a tag: "Order: Due soonest first". | UI/UX, 22393 |

## A new ticket, as the Project Manager
- Two answers given quickly are both kept: choosing an area while "No" is still saving doesn't lose the "No". (Simplicity Guardian)

## Tests the build needs
- Statuses stay unmixed and in order **after** each status is pressed and each column is sorted, not only as the page opens. (Release & QA, 22394)
- The test reads the words a person sees on the row, not only its data attributes. (Release & QA, 22394)

## Sources
- Restart it: cite moves 22223 and 22354. The README's 22284 was replaced by 22358. (ADR manager, 22387)
