# #2537: support queue release 5b, Jason's steps on the ticket page (live, Release #876, Sync 2026-12-26 06:08 UTC)

**Release (rebuilt after 1b, #875):** `releases/handover/support-founder-steps-2537.zip`, sha256 b358d3cb1ba0b620fdfe4fbfdb60dc16b966a18c20e10c94daf0ac9f957cf184, built on the live
mirror c04bc1d (Sync 2026-12-26 05:17 UTC), with the PM's four design conditions (his line says "your", the title in Inter, the decision line once, the link inline
at 390; `SupportQueue::standingFull` for the first). The first build (ce221319…, dc77b80) is replaced. The change as a diff: `2537-release/5b.diff`. Map `2537-map.json` (map_check Go). Start: move 23021. Zip check clean with `allow_pending` support-visibility-1b-2543
(#2543 shares the file `app/lib/SupportRun.php`, no function: it changes doneWhenOf/doneWhenLines and the top; this changes mayWithdrawBrief and adds founderActorWhy).
Gates needed: PM design (the shots below), Planning (ADR manager), Release & QA build, CTO Tier 4 (security: who asks Jason again or withdraws his question).

## Live
- **Live as Release #876 (06:06 UTC), Sync 2026-12-26 06:08 UTC (traverse-3way-sync e971790):** PR #2990 merged by release-send at 06:05 UTC; the five files are
  byte-equal on the mirror. Gates on b358d3cb…: CTO Tier 4 Go 23044 (with its condition below), Release & QA build Go 23050, planning and the PM's design on the ticket.
- Live check (live-read support, as the test Founder, run 51908544628): /admin/dashboard/support/183 HTTP 200 at 1280 and 390, no sideways scroll, no write.
  No live ticket waits for Jason right now, so his steps weren't drawn live; they are covered by support-founder-page-test. The run's logs are deleted.
- Found on the way: the support list scrolls sideways at 1280 (its table ends at 1294); not this release's. Ticketed, move 23080.
- Claims returned.

## What it does
- `tv_support_founder_steps($f)`: on his own login, while the ticket waits for him, the box at the top is his steps, one block per thing asked: Review (kind, the
  question in its own words, "Why it's yours" from the question's thread line: who wrote it, when, its number, 22191; "This ticket is N days late. You were asked
  <when>." once, 22274), Decide (nothing chosen; Approve / Change something; 1,500 characters, `data-spell`; the undo line; Send greyed with its reason), Done (the
  server's words; Change my answer). Opens at the first step he hasn't marked (`briefMarks`), no fragment (2529 r2 condition 6).
- `tv_support_founder_steps_js`: Send through `TvAct.send` with `{type:'ruling', mine:1, choice, text, brief}`; Review and Decide marks to `brief_mark` (plain fetch,
  no result shown: a mark is not an action). `reload:false`, so Done shows his answer's words; the next load has no steps (the wait is over).
- Ask again / Withdraw: in a fold inside each question ("This question: Ask again or Withdraw it"), with a reason; greyed with the reason for anyone else. Ask again is
  offered once he has answered (the live `question` action); the Tier V question itself (no task) has neither.
- `SupportRun::founderActorWhy()`: mayWithdrawBrief's page branch, moved unchanged (role + title, as 5a); api/support.php asks it before a `question` to Jason on a
  CEO task, as it asks mayWithdrawBrief before a withdrawal.
- `tv_support_wait_box` returns the steps on his login; the staff box is as live, plus the question's fold. The call site in `tv_support_ticket_page` is unchanged
  (that function is claimed by #2527), so `tv_support_founder` carries what the steps need (marks, lateness, question lines, the role check).
- FAQ 0130: the "coming" line replaced by the steps; who asks again or withdraws.

## Tests (tools/support-step5-tests/)
- `support-founder-page-test.php` (the Done-when) runs `founder_page.php` (33 checks, server and words; America/Phoenix and UTC) then `founder_page.mjs` (56, Chromium
  at 1280 and 390: no sideways scroll, every send's body, refused / signed out / our fault / not known keep his words). Fails on live (16 of 29). Planted faults
  (never opening at Decide, founderActorWhy allowing anyone, Send on with nothing chosen) each fail it.
- `founder_wait.php`: three checks read his old box's words; changed to the steps' words (157/0). Others unchanged against live (see release.json's evidence).

## Design check (PM, at 1280 and 390)
`handoffs/2537-design/build-<state>-<width>.png`: review, decide, yes, approved, change, changes-sent, fail-signedout, fail-drop, two, staff.

## Not done / open
- Not drawn as the mockup: the phone's bottom bar still holds the live buttons (B4 wants only the one action that applies now); the Review's rich sections
  (What changes, What isn't finished, the playbooks fold) aren't data on a brief yet, so Review shows the brief's own words. Both are later releases' (suggest a
  ticket for structured brief sections).
- Ask again/Withdraw sit in the steps box, not in the task row's fold: the task rows are in `tv_support_ticket_page`, claimed by #2527.
- CTO 22786's notes stay open (fail closed on an empty carrier; role-only match): founderActorWhy keeps 5a's reading, so the page's greying and the door agree.
  **CTO Tier 4 Go (move 23044) carries a condition:** the next release that touches founderActorWhy or mayWithdrawBrief carries out 22786 (role only, never title or name; an empty carrier fails closed).
- Not run: PHP 8.0, MySQL 5.7, the live site.

## What the system learned
- **A ruling about the order of releases should reach the builder before it hands over.** 5b was handed over beside 1b's pending zip with `allow_pending`; the PM's
  "1b goes first" came 10 minutes later and cost a rebuild. The PM's order on a shared file belongs on both tickets before either builder hands over.
- **Keep the change as a diff once a rebuild is likely.** `2537-release/5b.diff` applied cleanly on 1b's live copy, so the rebuild took minutes.
- **The handover note's last words are read by code.** Text after "built on Sync: …" makes release-send refuse, and the hook then blocks every commit until the
  fix is committed: change the note in its own step, then commit.
- **A live check of a page that only shows in one state needs that state.** No live ticket waits for Jason, so live-read can't show his steps; a test ticket
  that waits for the test Founder would let the Verify read them.
- **A greyed button isn't "enabled" to a browser test.** Playwright waits on `aria-disabled` buttons; a test that presses a greyed button to read its reason needs `force`.
- **Marks aren't actions.** Sending a mark through the one action helper would put a "Not done" line under a button he didn't press; a mark is a quiet fetch, retried on the next press.
- **A shared test fixture outlives its sample data.** 5a's `$fresh` drops the support tables but not `support_brief_marks`, so marks from a previous run leak; a new table belongs in the fixture's drop list.
