# sm-key-number: a new support ticket's number comes back to main (support #323, move 577)

Builder session_01CXLi5i9BvotZMgLbweXvpN's child (role builder). Expedited machinery (0184 §8).

## Cause
`SupportRun::fromGit` (sync-app/lib/SupportRun.php) applies a `new` move on queue-ping and opens the ticket (`support ticket TRV-… (#id) opened for key …`), but that answer only goes to the queue-ping run's log. Nothing writes the number back to git, and `support_gates.linked()` can only join a key and a number that one move carries together. So `find --key` always said "number not yet on main". Separately, `ticket.py` only knew Work-queue ids. Cart-sweep-58 passed because Work #58 happens to be open too.

## Fix
1. **Repo tooling (this PR):**
   - `support_gates.read_main` adds `releases/support-numbers.json` as link moves `{event: number, ticket, key}` with no `n`, so they're never applied and never a record.
   - `ticket.py` accepts an open support ticket by its number or key (`support_open`). Otherwise the Work queue's rules apply as before.
   - The first `support-numbers.json` is seeded from the site's own queue-ping answers, with statuses unknown.
2. **Site release (next PR, `support-numbers` handover):**
   - `SupportQueue::publishNumbers` writes `releases/support-numbers.json`: id, TRV number, status and a session key, no words.
   - The write goes through `DocsRepo::saveSupportNumbers` and is skipped when nothing changed.
   - `SupportRun::fromGit` calls it after every support move it applies.

Numbers: claim-onboarding #322, sm-send-wake #321, sm-key-number #323, sm-site-share #180, sm-work-2334 #18, sm-support-only-gates #291, sm-pr-no-ticket #293, sm-fallback-wording #294, sm-work-2372 #297, sm-runs-to-support #298, ses-c127c4a559c0 #19, silence-php-8-live #22. Not found in the logs: design-review-tone-x and ses-ed1061b0e320. The site's first write adds them.

## What the system learned
- A site answer that only reaches a workflow's log is lost to the tools. Anything a tool must read back (a number, a status) goes to a file on main that the site writes.
- A support number and a Work number share one integer space. `ticket.py` now checks support first ("support queue numbers only").

## Follow-up (the CTO, move 591, R38)
If support moves get dense, debounce `publishNumbers`. Right now every ping that applies a move makes one GitHub GET, and a PUT only when the file changed. Not needed yet.

The split: the tooling is PR #3041 and this handover is PR #3040. release-send's EXTRA_OK refuses tool files in a handover.
