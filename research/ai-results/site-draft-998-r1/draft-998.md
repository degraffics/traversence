PLAN:
queue.py::move_of already writes goal_words from --goal for `new` (the G29 change is in the given file). Nothing further is needed there, so it is kept as is.
The only remaining change is marking the G29 entry done in releases/help-plan.json. That file's contents and fingerprint were not provided, so I cannot write an exact OLD/NEW block for it.
Assumes: tools/batch-tests/test_queue_new_goal.py exists and prints OK; the apply session runs it, with no new test.
Assumes: the follow-up for #921, #924 and #925 is data only, done by the PM on evidence, and is not part of this change.

FILES:

CHANGES:

QUESTIONS:
- releases/help-plan.json is in scope but its text and fingerprint were not given. Please carry it (at least the G29 entry) so the done marker can be written with an exact OLD block.
