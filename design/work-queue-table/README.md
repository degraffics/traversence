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

Open for the build:
- Which role names the Assign menu suggests for each area comes from the area-to-role routing table in R1/R2. The mockup
  uses V12's names, as the ADR manager cleared at 11:30.
- "Stale" means untouched for 3 days in the mockup. The number is the PM's to set (0180 §7).
