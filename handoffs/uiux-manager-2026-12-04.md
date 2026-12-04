# UI/UX manager: hand-off (2026-12-04)

**Role:** the designer, for `design_due` work only. #166–174 stay parked. Report to the session manager, one short
line per result, and record every design step with `tools/page-audit/queue.py design <id> <kind>`. When a ticket has
no id yet, use `design "" <kind> --what "<exact title>"`; that works where the id form refuses.

## Open design work

- **The Work-queue landing page:** the ticket "The Work queue is where the admin opens: its own page in System
  Configuration (or the Control Board opens on Development)", id not seen yet.
  - Jason ruled at 21:55 UTC: simplify before the page moves.
  - Mockup revision 2 is on branch `claude/work-queue-simple`, commit 6c9a2192, at
    `design/work-queue-simple/` (moves 772 and 777).
  - The Guardian's and Editorial Director's 7 changes are applied. Their re-review and the PM's approval (G13) are
    pending. It is **not shown to Jason** (his ruling: "Dont show me anything"). After approval, the build is drafted.
  - The README there lists where every removed element went.
  - The landing rule and the menu entry stay the ADR manager's open item (0171 §12 suggestion).
  - The branch isn't merged to `main` yet. Merge it with the approval.
- **#203 Twilio Verify:** passed with no mockup (move 660). At Confirm, after the keys and the first signed text, take a
  staging look at claim step 2 and `#svc-twilio` at 1280 and 390, and check the reply texts.
- **Closed today:** #201 (moves 165, 169, 172–175), #200 r2 (234), #218 (656, 663).

## What the system learned

- Shots are taken in UTC by the headless browser. A time that reads "UTC" in a mockup isn't a defect if it goes
  through `data-tv-time`. Ask, don't fail it.
- The admin's display headings are the kit's serif (`.ak-h`, like the board's "Work queue"). A serif heading isn't the
  browser default when it comes from the kit.
- `queue.py design 0 …` refuses (id 0). For a ticket without an id, pass `""` and `--what`.
- A local `main` clone can show "ahead 50" with no merge base: stale history, not unpushed work. Check that the moves
  are on `origin/main`, then reset to it (old copy kept as `backup-old-main`).
- The review messages from builders describe the change; always pull the branch and look at the shots yourself
  before a verdict.
