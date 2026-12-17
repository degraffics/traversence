# #735: the Work queue says what is true (2026-12-17)

Builder session on Jason's screenshot of the Work queue panel (~12:48 UTC, https://traversence.com/admin/config/control#cb-wq):
"this doesn't seem to be keeping up with the moves nor accurate status of things." Ticket #735 was moved back from Confirmation
to Building (move 16257) and taken (16282).

## What was untrue, and why

| Number | Cause in the live code |
|---|---|
| Planning 173 / Building 66 on the panel vs building 140 / planning 78 in the export | Two computations: the panel's folds come from `tv_cb_wq_sections` (with `QueueTruth::stageTruth`), the export (`GaugeTasks::report`) wrote the stored stage. `stageTruth` also counted as "building" a PM delivery plan of any age, a run that ended `done` and one that asked a question; a ticket stored at Building with a Live record stayed Building. |
| "330 rescues in the last 24 hours", "the last rescued was #170" | `Rescues::streak` counted every session-named move on any ticket (344 such moves in the 24 h, from `releases/queue-moves.json`), not a session's move on a ticket the PM delivered after its plan (`DecidingPm::measures`). #170 had no session move at all in the 24 h. |
| "340 of 340 on time · 0 late" | On time = open − late. Late exists only against a due date set with its reason, and none is set, so every ticket counted as on time. |
| "228 done this week" | Counted every close: verified, unverified and consolidated together. |

## What the build changes (wq-true-735.zip)

- `QueueTruth::stageTruth`: Building only with a live worker (claim, open delivery run inside `RUN_MINUTES` = 200, named release
  or a release on its way by its release.json); a Building ticket with none shows in Planning (or where its records put it), saying why.
  `condition`: an expired plan is Delayed; a run that ended done is "Waiting on its release", never In progress.
- `QueueTruth::records`: the stage records read once, for the table, QueueRead and the export (was `tv_cb_wq_records`).
- `GaugeTasks::shown` (called by `health.php?part=gauge_tasks`): each request carries the table's fold (`shown`, `shown_stage`,
  `status`), and `sections` holds the fold counts; `gauge-requests.mjs` copies `sections` into build-requests.json.
- `Rescues::streak`: the measures rule (plans from the `PM delivery (#2035): ` decisions; `after`, `count`, replacements carried).
- `QueueTruth::timeCounts/timeText`, `closedWeek/closedText`; `ControlGauges::queueGauge` reading; the panel's Done line.
- FAQ: 2940 (rescues) updated, 3040 (the Work queue's numbers) added.

Tests: `tools/queue-truth-tests/live_735_test.php` on `live-735.json` (made by `live_735_fixture.py` from git at 12:48: the export and every
queue move since Dec 13); `stage_truth_test.php`, `queue_truth_test.php`, `rescues-2061.php`, `r2e_b_2067_db.php` updated.

## What the system learned

- A number on a panel and the same number in an export must come from one function; a second computation drifts the day it is written.
  The export now carries the table's own fold, so a check can compare them (`sections` against the panel's fold counts).
- "Someone is building it" needs a heartbeat with an expiry: a plan record without an end record is not a worker after the run's limit.
- A ratio with no denominator ("on time" with no expected time) must say "not measured", never 100%.
- A counter named after a rule (rescues) must read the rule's own function or its exact filter; Rescues and `DecidingPm::measures`
  now use the same plans.
- Concurrent releases on the queue's core files (#2067 r4 expected times, #2067 r2k, #2090 report) hold each other in the zip check;
  the queue's core (QueueTruth, GaugeTasks, control-console) is a hotspot that wants function-level files.
