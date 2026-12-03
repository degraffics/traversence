# #201: hand-off (Builder session_01CXLi5jnfhRqmB5a63jJJmU, 2026-12-03)

Plan: `handoffs/session-jobs/plan-201.md` (the ADR manager checked it and corrected one point, queue move 167). Design: `design/needs-founder`
(the UI/UX review passed on revision 2, move 169; three reviews passed, moves 172–174; the guest advocate was taken off, as it's an admin-only page, move 175;
the CEO approved for the PM, move 170).

## Live, synced and byte-checked
- **#406 `needs-founder-2.zip`** (PR #1931), live 19:48:04 UTC; Sync 19:49 UTC `8eb682be`, all 5 files byte-match:
  `app/admin/control-console.php`, `app/lib/GaugeTasks.php`, `app/lib/SiteHealth.php`, `app/ui/faq.md`, `website/js/admin-control.js`.
- #405 (`needs-founder.zip`, PR #1913) withdrew itself at 17:39 UTC. Its before-and-after check read the intended row drop
  (241 → 216 on /admin/config/control: the empty-brief and Audit tickets moved to the closed Backlog) as missing data. The CEO ruled the
  drop intended as Tier 3 (move 184). The check fix (`also_changes` `fewer` + `at_least`) is PR #1930, from another Builder. #406 names
  the drop: fewer rows, at least 200.
- Tests: `tools/needs-founder-tests/needs.php` 35/35 (bench MariaDB), `test_queue_brief.py` 7/7.

## What it does
- Needs Founder holds only a Resolution at Waiting for you, which the brief gate allows only once complete. It shows one at a
  time, oldest first ("1 of N waiting: the next shows once you decide"), with one Decide; the other moves are greyed with the reason.
  A brief still being written sits in the Backlog as "Brief: still missing …", with the Executive Translator & Briefing Lead.
  A Work ticket held for a Tier 5 ruling stays Held there.
- On hold: `GaugeTasks::park/unpark`, stage `hold`, with its reason. It is never in Needs Founder and never dispatched. Unhold
  returns it to the stage it came from.
- `queue.py brief <id> <field> --note` / `brief <id> send` (the gate refuses an incomplete brief), `hold`, `unhold`. Records and asks
  now work at Brief, Waiting and On hold.
- Site health: each open finding is one Work ticket in its owning lane (TeamRoster's routes; it-manager, the Release & QA
  Engineering Lead's, when none). It is Tier 3, its harm named when it blocks a path, and it closes once off the open list (never on a
  failed read). Nothing goes to the founders one by one any more. The board folds the list under its count. The Title sub-line
  cap went from 34rem to 18rem, so all 8 columns fit at 1280.

## Left for others
- #128, #131 and #134's briefs can now be filled with the brief move (the CEO's and the PM's job). #124 and #127 can be parked with `queue.py hold`.
- Whether "Note …" lines on a release (the check fix's site side, `BeforeAfter::namedLines`, if built) reach the daily summary is
  unverified.
