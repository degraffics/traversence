# Build notes for the support queue mockup (#2487, version 5)

Small points from the eight roles' final reviews of version 5 (moves 22414 to 22425). None blocked a pass, and the drawing wasn't changed for them, because a change would reset every review. **Where a note and the drawing differ, build the note.** Version 4's points are already drawn.

## The list
| Build it so | From |
|---|---|
| Emptying "Find a ticket" and pressing Enter clears the search, as the tag's × does. | Staff Views 22415, Simplicity Guardian 22416, ADR manager 22420, content editor 22421 |
| With a search or filter on, folding never reads as fewer matches: "0 of 2 shown. 2 sections are folded." One section: "1 section is folded." | Simplicity Guardian 22416, Editorial Director 22419, content editor 22421 |
| The button that opens every section says "Unfold all", not "Open all", which sits near "All open". A folded heading's title says "Unfold Incoming", and the foot line says "the first 5 in each unfolded section". | Content editor 22421 |
| For the Project Manager, the Escalated heading also says how many late steps wait for a restart, such as "11 to restart", so it shows while folded. | Simplicity Guardian 22416 |
| Going back from a ticket keeps the status and filter that were chosen. | Staff Views 22415 |
| On a phone, reopening Filters shows the choices in force. | UI/UX 22418 |
| On a phone, removing the order tag moves the keyboard's place to Filters. | UI/UX 22418 |
| Saved folds keep only status names, per login: never a ticket, a search or typed words. The drawing already works this way. | Privacy 22414 |

## Tests the build needs
- Statuses stay unmixed and in order **after** each status is pressed and each column is sorted, not only as the page opens. (Release & QA 22394)
- The test reads the words a person sees on the row, not only its data attributes. (Release & QA 22394)
- Folds last through a reload, are kept apart for each login, and stay as they were after a sort. A search opens a folded section that has a match. (Release & QA 22425)
- Each section's heading matches the rows and the count under it. (Release & QA 22425)

## Sources
- Folding: cite move 22402. The README says "after move 22384". (ADR manager 22420)
