# Ticket #22, Work queue phase 2: Confirmation check (2026-12-10)

Session `session_01CXLi5jcjeSEEHN3hRihsUE`, sent by the CEO. The ticket's record is move 1964 on `releases/queue-moves.json`.

## Done when, and where its plan is
"The transition plan's phase 2 live: tasks worked in their thread through the four stages, each role's queue on the Work
queue, cutover by Tue Dec 15, 2026."

- The plan: `handoffs/work-queue-phase2.md` (the design, plus its note of 2026-11-27).
- `handoffs/decided-not-live.md`: the rows "The transition plan" and "Role queues as the agents' inbox".
- decisions/0180 (the Executive channel notes).

## Each element, checked
Evidence comes from two places: the live mirror `traverse-3way-sync` at 18bf247, and the live-read `queue` run
48556045287 (13:27 UTC, 353 open tickets, `to_log`).

| # | Element | State | Evidence |
|---|---|---|---|
| 1 | The thread: posts plus History, with the box | **Live** | `app/lib/TaskThread.php`. Release #485 is byte-matched (PR #2142). Whether posts are being used is **not verified**: `control_gauge_task_posts` returns 404 from `data.php` (run 48555414552). |
| 2 | Work moves through the four stages | **Live** | `GaugeTasks::STAGES['work']` and `advance()`. Live tickets: planning 265, building 27, implementation 2, confirmation 5. |
| 3 | Each role's queue (counts, SLA) | **Partial** | The Lane filter with a count per lane is live (`control-console.php:2036`). 292 of 353 tickets have a lane; #22 is one of the 61 without. There is no SLA per role and no view per department: that is **#146**, On hold (R5). |
| 4 | `releases/task-notes.json` and `task-rulings.json` read into the thread | **Not built** | Nothing on the mirror reads them, and neither file is in `releases/`. Ticket **#148**, On hold. |
| 5 | The Executive channel (+ Add To: the CEO, answered in its thread) | **Not built** | Ticket **#147**, On hold. |
| 6 | Ask Claude, Start the build, Gemini (design releases 2 and 3) | **Not built** | Not in Done when. Gemini's part waits on **#43**. |
| 7 | Cutover by Tue Dec 15 | **Can't be verified yet** | It is a future date, and it depends on items 3 to 5, which are all On hold. |

**Result: #22 is not done.** It stays at Confirmation. No new tickets: every gap already has one, and "Unstick task #22"
is #761.

I couldn't claim #22: `queue.py take` refuses a ticket at Confirmation. Records still work at any stage.

## What's needed (a Tier 3 ruling for the CEO or the PM)
Choose one:
- **A.** Narrow #22's Done when to release 1, the thread and the stages. Both are live, so #22 closes and #146, #147 and
  #148 carry the rest.
- **B.** Lift R5's hold on #146, #147 and #148 so the Dec 15 cutover can happen.

## What the system learned
- **A ticket's Done when shouldn't name work that is On hold elsewhere.** #22's Done when names role queues, notes and the
  channel, but each of those is its own ticket on R5 hold. #22 can't reach done while they're held, and the verify call is
  escalated, so nothing flags it. Suggest a change to DraftCheck: a Done when that names an element owned by a ticket On
  hold is flagged at Planning.
- **live-read waits in line one run at a time.** GitHub keeps only one waiting run per concurrency group, so a second
  dispatch cancels the first one that is still waiting (here the `queue` read was cancelled by a `rows` read). Dispatch
  one run, wait for it, then the next.
- **A `queue` read with `to_log` loses its end to log masking.** The last base64 part arrived with `***` in it. The
  tickets decode, but the tail of `releases` doesn't. Decode only the text before the first `*`. A fix would need
  `live-read.mjs` to split the export, which is a separate ticket if anyone needs the tail.
- **`control_gauge_task_posts` can't be read through `data.php`.** Confirming that the thread is used needs that table
  added to the data API's readable list, or a count of posts in the queue export.
