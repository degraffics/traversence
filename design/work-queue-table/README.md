# #186: the Work queue as a table (mockup, the UI/UX manager, 2026-12-03)

Ticket #186, "Work queue table: filterable table with Needs Founder, Active Now, Ready to Run and Backlog sections, role
routing and the Assign menu" (handoffs/queue-overhaul/frd-2026-12-03.md R2). Sample rows only. `mockup.html`, shot by
`shoot.cjs`:
- `work-queue-1280.png`, `work-queue-390.png`: the page.
- `work-queue-assign-1280.png`, `work-queue-assign-390.png`: the Assign menu on #182's ⋯. On a computer it opens under
  its button; on a phone it opens as a sheet from the bottom.
- `work-queue-toast-1280.png`, `work-queue-toast-390.png`: the toast after assigning (TvAsk.say, R24). The row updates in place.

What it follows:
- **design/table-standard.md:**
  - §2: the status mark is first, as dot, colour and word; the actions are last.
  - §4: one Filters button, with active filters shown as tags with ×.
  - §5: 44px rows with a sub-line in the meta colour.
  - §7: one visible button plus ⋯.
  - §9: the count ("31 of 214 tickets") and paging come from the server.
  - §12: each row is a card at 390.
  - §13: three levels (section, card, header row).
- **The FRD's R2:**
  - The columns are ID, Title, Stage, Assigned role, Area, Last activity/age and Next action.
  - "/" jumps to search.
  - The sections are Needs Founder (open), Active now (open, showing the session and how long it has run), Ready to run
    (compact), and Backlog and stale (closed).
  - The role pill always shows the current owner, with "· PM" because the Project Manager is on every ticket.
  - The Assign menu shows the top 4 suggested roles for the area, then a search, then "Show all 32 roles".
- **Ready to run** is a state of Building, never a stage. Per the ADR manager's check of 11:13 UTC, the Stage column
  reads "Building" there.
- **Colours** (Jason's palette, css-theme-brand.md §2):
  - Amber #8f5600 for Held, with its reason in the badge.
  - Sage #92BEA5 for Working.
  - Copper for "Your call" and "Question".
  - Red #a62b2b for real failures only. There are none in this sample.
- **Buttons:** one filled brand-brown button per view (Decide). New ticket is outlined.
- No sideways scroll at 390 or 1280.

## Revision 2 (2026-12-03, after the specialist review, queue moves 89–94)

Each change follows the review, by number:
1. **Role names and count:**
   - Each role carries its one V12 name everywhere: the pill, the menu and the toast. The full name is also its title=.
   - "Show all 36 roles" takes its count from the roster.
   - Crawler work goes to the Data & Trust Governance Lead.
2. **Needs Founder** holds only Tier 5 rulings. Its subtitle reads "Tier 5: rulings only you can make", and its samples are:
   - #160: go or no-go
   - #170: lift the search lock
   - #163: the $4.95 purchase and refund
3. **Default view:** only Needs Founder and Active now are open. Ready to run is closed, and compact when opened (`#ready`).
4. **Stale** means no activity for 7+ days and past due, or a duplicate. That is Jason's R2 addition and is already set.
5. **Words:**
   - "Request session" replaces "Start".
   - "current" replaces "now".
   - "on every ticket" replaces "always on it".
6. The toast after Assign carries **Undo** (`#toast`).
7. **At 390:** every card keeps the owner pill with "· PM", and Filters keeps its word.
8. **New states:**
   - `#empty`: an empty Needs Founder, with its way forward.
   - In the Assign menu: a role the viewer can't assign, greyed with its reason.
   - `#fail`: a failed assign, with the red border on the notice only, the row unchanged, and Try again.
   - `#loading`: skeleton rows, aria-busy.
9. The footer paragraph is cut.
10. **Ages and session ids:**
    - Each age shows the exact moment in the viewer's zone on hover. On the site it comes from data-tv-time and TvTime.fmt (R27).
    - The session id is a link to that session.

**Area-to-role suggestions (for the build):** the area's Tier 3 manager first, then the PM, then its two Tier 4 reports, and
never the Customer Service Manager by default. The table is in #186's Release & QA record (queue move 93). The build makes
it one table in code from TeamRoster's V12 roles.

Shots at 1280 and 390, as `work-queue[-state]-<width>.png`: the page, then each of assign, toast, fail, empty, loading and ready.
