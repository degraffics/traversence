PLAN:
I can't draft a correct change from what I was given. The review shows the cause of the red W3 line is not yet known. Nothing in the two files shown tells me the actual state of the three lines that decide it.

- The sources need (`Preflight::need('sources')`) is red only when all three sources fail at once: `ours(source_facts)`, `rw:crawler` and `svc:commoncrawl`.
- `rw:crawler` passes whenever a crawl_runs row exists. Live has 6806 rows and the latest is ok, so that source should already be passing. If it is, the need would be ok or amber, not red, which contradicts the red line.
- So the most likely cause is somewhere I was not given. Either the stored `pf:nd:sources` result is stale (it only refreshes in a run), or the alarm on the ticket is not `pf:nd:sources` at all.
- The likeliest alternative is the `w3:offregion` warning, which is a different alarm. It does clear when no off-region sources remain, but it is only recounted hourly.
- Any edit now would be a guess, and the reviewer already rejected one. Changing `ours()` or the need's words without the live results risks misleading text or a no-op.

Assumes: `Preflight::results($pdo)['nd:sources']`, `['rw:crawler']` and `['svc:commoncrawl']` hold the stored said/s fields the Pre-flight page shows.
Assumes: `ControlAlarms::openOf($pdo, 'pf:nd:sources')` and `openOf($pdo, 'w3:offregion')` say which one is actually open for W3.

FILES:

CHANGES:

QUESTIONS:
- What do the live Pre-flight results currently say for `nd:sources`, `rw:crawler` and `svc:commoncrawl` (state and "said" text)? Which alarm key is open for proc `wf:W3` in control_alarms (`pf:nd:sources` or `w3:offregion`), and what are its title and reading? Only these facts tell us whether the fix belongs in the need's wording or in the off-region alarm's clear path. If it is `w3:offregion`, I also need the cause that keeps it from clearing (`Sources::offRegion` is not shown).
