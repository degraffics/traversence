I can't draft real code changes for ticket #370 yet, because nothing I've been given shows the Work-queue code. I have the ticket text, the brief, and the rule numbers (R3, R7, R11, R37, PHP 8.0), but no CLAUDE.md contents, no source files, no template markup, no data model for tickets, and no definition of which statuses map to which phase. The brief is also cut off mid-sentence ("each group folding wi..."), and the Scope field is empty. Writing code against files I haven't seen would mean inventing function names, table schemas, and routes, and a session applying that as written would break things or silently diverge from the codebase. I'd rather give you a plan plus a precise list of what I need.

**What I understand the ticket to require**

1. Tickets in Confirmed or Live status leave the working list and appear in a separate Done view.
2. The working list is grouped by phase: Planning, Building, Implementation, Confirmation, plus Waiting on approval and Stuck. Each group shows a count and folds (the truncated text suggests collapsible; I can't see the rest of that sentence).
3. Every column in every Work-queue table is sortable, "like how I've asked all tables to function". I don't know what that established sort behavior is (click-to-toggle asc/desc, indicator arrows, default sort, persistence), and I shouldn't guess.
4. Verified visually at 1280px and 390px widths.

**Plan (approach-level, safe to state without the code)**

- Add a single pure function that maps a ticket's status to a group key, with Done as its own bucket. Keep this mapping in one place so the list, the counts, and the Done view can't disagree.
- Render the working list by iterating the groups in a fixed order, skipping Done, with a count in each group header. Empty groups: show with count 0 or hide; this needs your decision.
- Add a Done view (tab or separate route) that lists Confirmed/Live tickets, using the same table component so it gets the same sorting.
- Reuse the existing sortable-table mechanism if one already exists elsewhere in the app. Jason says he has asked for this on all tables, so one likely exists. Sorting should work within each group, not across the whole list.
- At 390px, check that the group headers, counts, and sortable column headers remain usable (likely horizontal scroll or stacked cells; depends on the existing table pattern).

**What I need before writing code**

- The Work-queue files: the controller/route, the view/template, and any table component.
- The status field and its full set of values, and how "Waiting on approval" and "Stuck" are represented (statuses, flags, or derived?).
- The existing sortable-table implementation, or the spec for how tables should sort.
- The rest of the truncated brief, especially what folding does by default (collapsed or expanded).
- The text of R3, R7, R11 and R37 so the changes comply; I know only their numbers.
- Whether Scope was meant to list specific files or modules.

**Risks to flag**

- Ambiguity about which phase a status belongs to will cause tickets to land in the wrong group or vanish from both views. This is the likeliest failure.
- Moving Done tickets out of the default list changes what Jason sees by default; confirm he wants no "show completed" toggle on the working list.
- I can't verify rendering at 1280 and 390, so that check has to be done by whoever applies this.

Send the files and the rest of the brief and I'll return the concrete diff.
