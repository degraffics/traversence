PLAN:
queue.py::move_of already writes goal_words from --goal (the G29 fix is in the file as given). The test file already covers it. Nothing in either file needs changing, so there are no CHANGES.
Assumes: releases/help-plan.json was not given, so I can't mark its G29 entry done here.
Assumes: GaugeTasks::fromGit reads 'goal_words' to set the ticket's goal field, as the test's docstring says.
The remaining work is data only, done by the PM through the queue, not a file edit: give #921, #924 and #925 their goal words with `queue.py goal <id> "<goal>"`, move them out of Planning on evidence, and the goal then shows on #998.
Run `python3 tools/batch-tests/test_queue_new_goal.py` as the check.
FILES:
CHANGES:
QUESTIONS:
- To mark G29 done, releases/help-plan.json is needed in this ticket's files; it was in the Scope but not given. Please supply it, or mark G29 done in the applying session.
