PLAN:
I cannot responsibly change the wording or the fix yet, and I am giving no CHANGES.

The prior review shows the brief's premise is false: live crawl_runs has 6806 rows with the latest status ok, and the rw:crawler test (Preflight::test, case 'rw:crawler') returns 'ok' whenever any crawl_runs row exists. So 'run the crawler once so its line passes' would be wrong advice.

What the code shows for need('sources'):
- The state is 'bad' only when all three sources fail. rw:crawler and svc:commoncrawl are read from the stored preflight_results (self::results), not tested live inside need().
- need() builds the 'not ready' wording per source. For the 'line' source it says 'not tested yet' when the stored state is 'new', and 'not ready' for anything else. For the 'svc' source it says 'not set up', 'waiting' or 'not ready'.
- So the stored results for pf:nd:sources, rw:crawler and svc:commoncrawl are what decide the cause. Possible causes include stale or never-run stored results, or the stored rw:crawler 'ok' being overwritten by a later 'wait' or 'bad' (e.g. a failed query).
- The ticket's own alarm text says 'now: 77 sources read outside our region'. That reads like a separate fact from the stored need result, which makes the stated cause doubtful.

Assumes: the Pre-flight page (/admin/config/preflight) or the preflight_results table rows 'rw:crawler', 'svc:commoncrawl' and 'nd:sources' hold the stored 's' and 'said' for these three lines. I cannot read them from the files given.

Assumes: ControlAlarms::openOf and ControlAlarms::clear behave as Preflight::alarm uses them, so that when the stored nd:sources result next turns ok or warn the alarm clears by itself.

I am not changing ours()'s shared words: that would change other needs' text without a cause.

FILES:

CHANGES:

QUESTIONS:
- What do the stored Pre-flight results for rw:crawler, svc:commoncrawl and nd:sources currently say (their 's' state, 'said' text and 'at' time)? The cause of the red line cannot be worded or fixed without them, and neither the files given nor the mirror contain them.
