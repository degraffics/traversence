# Session manager hand-off, 2027-01-01 16:55 UTC

From session_01CXLi5iqgViD1CokVVAX3SF (took over 16:05 from session_01CXLi5i9BvotZMgLbweXvpN; ~222k context, past R6's 200k).
Rulings in force: as in handoffs/session-manager-handoff-2027-01-01-1605.md (unchanged).

## The hourly trigger
trig_01J1tm3sdp7gKyikRiuKVUUb still fires into session_01CXLi5i9BvotZMgLbweXvpN: update_trigger refuses a prompt or
target change from a session (owner-only). Jason told through the site's email (releases/batch.json, PR #3170, move 3880),
link https://claude.ai/code/routines/trig_01J1tm3sdp7gKyikRiuKVUUb. The old manager forwards its fires; run the hourly checks
yourself (send_later) until he re-points it. The old qcount.sh is gone (old scratchpad): rebuild a queue count if needed.

## Done 16:05-16:55
- Merged at gated heads: #3164 (43d505b2), #3166 (64749662), #3172 (c25da02b), #3173 (3bff20ca), #3171 (6cfc67ba), #3170.
- Live and byte-checked: #968 sm-batch-no-place (SupportRun.php, FAQ 0115 on mirror sync d92b391); effect 0,0,0 places.
- Verified by effect: sm-liveread-concurrency (4 parallel reads, move 3934).
- #3171 (claims returned on Live) still needs its effect shown on the next release's Live (checkout.py list).

## INCIDENT (16:50, open): live-read sign-in lockout
Every live-read since ~16:41 fails at "Read the pages": the test staff sign-in is throttled ("Too many tries", until 16:57
UTC). Likely #3166's parallel by-hand reads each signing in afresh (bursts at 16:40-16:46). Recorded on key
sm-liveread-concurrency. The sm-incoming-new-family builder was told to stop dispatching until 17:00. FIRST free slot: a
builder to serialize or reuse the sign-in across parallel reads and back off on the throttle message, with a test.

## In flight (sessions running)
- #3167 sm-agent-job-split r2, head 8597e2f2: CTO tier4 Go 3928; R&Q session_01CXLi5iG3Rq2fSVznSoj7tg still running
  (long). On R&Q Go on that head: merge, then send Jason ONE Decision Brief from handoffs/main-by-pr-founder-steps.md.
  CTO follow-ups: 3875 (hand-off step holds LIVE_READ_KEY in the agent's workspace: restore .github/ from the job's commit)
  is the next sm-agent-job-split release; 3928 (refuse an existing branch name; GITHUB_TOKEN PRs start no CI).
- #3175 sm-token-cache-0600 (#570), zip 6553b433: R&Q session_01CXLi5jfu9pyXkUL6iMos5Z; PM planning+design
  session_01CXLi5jRu2bxmdwcni6s1aX. release-send sends on all Go; byte-check on Live.
- #3174 sm-journeys-card-390 (#564), zip e517630a: PM planning+design session_01CXLi5joQqk7bbhaFJQFJrM; R&Q
  session_01CXLi5jou7Tv9p4UymAt3xu. STILL TO SEND: CTO tier4 and Guard tier4 (pre-flight derives the Guard).
- #3176 sm-sess-of-cse, head 8467abef (result 4005): STILL TO SEND: R&Q build and CTO tier4 (release_send.py).
- sm-incoming-new-family builder session_01CXLi5iB4Hyo1KrvdccnX5j.

## Next tickets
sm-thread-words (2828); sm-market-tests-tv (2617); sm-related-test (2567); #322 follow-ups 881, 950; sm-wake-nozip (2973).
Diagnosing-share measure after ~19:00 UTC (CTO 3541).

## What the system learned
- context_guard trusts --context: the sm-batch-no-place builder passed 160 at 267k (move 3941). The guard should read the
  session's real context, not a self-report.
- Turning records_fold on made every offline record in a test wait 120 s (#3173): tests copying rules.json set their own mode.
- Parallel live reads need one shared sign-in: the site's throttle treats each as a new try.
