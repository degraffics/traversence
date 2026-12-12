PLAN:
Cannot produce a correct change from what was given. Grouping thinking-only calls into one BatchRun request is explicitly "not decided by any ADR" in the ticket's own Follow-up: it is a Suggest a change to decisions/0183 (R3a) that must be ruled on at its tier before Building. Building it now would invent a policy (R3, R20).

Assumes: TaskCall::start's thinking-only kinds are collect, scope, approve, mockup, design-review, release-review, but those need tool access (queue.py records, repo reads) in the pm-task.yml job, so they cannot be answered by a single BatchRun message without a different execution model. Which kinds are truly thinking-only is not set anywhere.
Assumes: BatchRun::submitDraft takes one job for one ticket (build() enforces "a batch runs on one ticket" by job ticket id), so a group of 19 tickets' jobs cannot go through it as written. A multi-ticket batch needs a new submit path and a ledger shape (ai_batches has a single ticket column) that no decision defines.
Assumes: "Tool steps grouped per session" has no existing mechanism: a call is dispatched as one repository_dispatch pm-task per ticket and one claude-code-action run per call. Serving several tickets in turn in one run changes pm-task.yml and the outcome/records model, which is outside the files I may change.
Assumes: onReady/gateRunning/gateMax "count a group as one call": gateMax is documented as removed with no caller, and no per-group counter exists to count against.
Needed outside this release: pm-task.yml (and outcome.py) must accept a grouped run and post one outcome per ticket; that is a separate workflow release this one waits on.

FILES:

CHANGES:

QUESTIONS:
- Has decisions/0183 been changed (R3a) to allow batching thinking-only steps, and which call kinds does it name as thinking-only? Without that ruling any grouping rule I wrote would be invented policy.
- Should a group live as one ai_batches row with many tickets (needs a schema change to ai_batches and a migration plus staging-tables.php entry), or one batch row per ticket sent as a single API request?
