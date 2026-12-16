PLAN:
Assumes: nothing beyond the files given; no Class::member outside them is used.
The ticket's ask (queue moves for scope and build_brief, a collect call that answers the "names no file" ask) is already built:
- GaugeTasks::fromGit applies the `scope` and `build_brief` moves through DraftCheck::setPlan (the "plan" move).
- DraftCheck::setPlan stores in_scope and build_brief, closes the open "Draft needs" ask with answered_at, records "Plan set: …", and calls TeamRunner::onPlan.
- TaskCall::briefFrom builds the collect brief with the `queue.py plan` command; DraftCheck::askCollect calls it, and TeamRunner::draftBatch calls askCollect for each ticket with an open ask.
- DraftCheck::COLLECTABLE includes 'names no file'.
No gap found in the four files that blocks #370, #372, #373 or #374 from being collected and drafted. Rebuilding would add duplicate code and break R3.
Whether #370-#374 are already drafted is live data I can't see. The ticket's follow-up says to close #628 as done by #456 if they are.
The test under tools/ is written by the apply session, not here.
No CHANGES: nothing to change.

FILES:

CHANGES:

QUESTIONS:
- Are #370, #372, #373 and #374 already drafted? If so, close #628 as done by #456. If not, which of them still shows an open "Draft needs the Project Manager" ask after a collect call was started? That would be a data fact only the live queue shows.
