# Checkpoint: #2290 (Founder push) and #2300 (paused live check), 2026-12-18 ~21:45 UTC

## Done (Live)
- #2290: release #807 (skipped-push route), #810 (hasDevice retries a failed device after 1 day; HTTP code in the push route; Sent log lists push beside email; FounderMail filters unsent before its 20 cap). Test 2 on the live Sent log (live-read run 50388544630): "Push sent: Pushed to 1 device". Cause: code lock-out after row 5's 5 fails on Dec 9, not Jason's device. Not confirmed: that the phone displayed it.
- #2300: release #811 (Releases.php: a page with no answer is "couldn't check", a passing live check lifts `paused`, the tick re-checks a paused live release up to 12 times).
- Map: handoffs/2283-push-map.json (map_check Go). Tests: tools/notify-founder-tests/nodevice.php, sent-push.php; tools/release-tests/smoke-signin-2271.php (17).

## In flight / not proven
- #784 has NOT cleared by itself: deliveries/releases/2026-12-18-784-...json on main still reads paused, checks at 15:20:29, no `rechecks`, 25+ minutes after #811 went live. Not known why: the tick may not have reached it, or the record is not written on a re-check. Needs a read of the live Releases page and the scheduler's releases tick before anyone says it works.
- #2258's "Jason presses re-check" step (move 20469) is NOT dropped: it stays until #784 clears.
- #2290 release 3 ("no stale sends") not built: filter-then-cap sent two older never-sent messages (PM triage briefs, "deciding PM #605 live") on first run; a rule for how old a message may be is a decision for the senior CEO.

## Next
1. Find why #784 stays paused (live-read `jobs`, the Releases page at /admin/config/releases, Releases::tick).
2. Then drop the press step on #2258.
3. Decide the stale-message rule for FounderMail::messages.

## What the system learned
- A push that never gets tried leaves no trace: `hasDevice` and `sendToUser` disagreed on when a failed device may be tried, and nothing logged the HTTP code. Fixed; the route now says the outcome.
- The Sent log (CommsSetup::sent) showed email routes only, so "the log shows push" could not be true until #810.
- FounderMail::messages took the first 20 entries of batch.json before skipping sent ones: a message must go first, or it is never sent (fixed in #810).
- send.py's chain test needs MariaDB; a local one (apt install mariadb-server, user tv/tv, DB_HOST=127.0.0.1) runs it. 7 checks fail on the unchanged mirror (flow r3, critical now), so the gate compares before and after.
- live-read prints no table rows and its artifact host is blocked from a cloud session; the Sent log text can be read from the run log with to_log.
