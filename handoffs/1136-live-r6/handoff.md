# #1136 release 6: why live dispatched nothing for the proving tickets (2026-12-12)

Built from the live copy (Sync 2026-12-11 23:04 UTC, `4ee577b`); sent as `pipeline-live-1136-r6.zip`. `build/` holds `release.json`
and the four files. Evidence: live read run 48905334072 (00:29 UTC, `queue-review`, `to_log`), moves 9734-10006.

## What live showed (00:19-00:29 UTC)

1. **No call on a proving ticket at Building.** #222's and #224's apply calls were sent at 22:35 while pm-task.yml was off. Nothing
   came back, and the ticket's `session` held them until the lost-call margin (45 + 60 minutes) ran out at 00:20; their retries ran
   and ended done in 3-4 minutes (releases #545, #546). #47's call 47-261212001932 (00:19, during the switch-on) is the same.
   The rest wait on things no code answers: help requests (#51, #237, #367), a draft check of questions or redraft (#13, #698, #708),
   an open question (#10). #51's was cleared by this session (move 10008: land.py no longer needs a PR, release #544).
2. **New tickets not born under review.** The PM's stall step opened Unstick tickets #1174-#1186 for #22, #370, #372, #921, #924,
   #994, #996, #21, #744 and #1117. All were at Confirmation, which a pause never holds (a release in flight), and `onNew` let a
   child run when its parent was merely not under review.
3. **Who made #1170-#1186.** The PM's stall step (TeamRunner::unstick), the meta loop again; #1171 is the Privacy Guards' check of
   #47 (a proving ticket's own child, allowed); #1170 and #1172 are live alarms (exempt by design); #1173 is the PM's Founder brief.
4. **After the CEO's gate (PR #2255)** the site still sent calls the gate skips; each came back "failed · the job ended (skipped)"
   (#1181 at 00:20 and 00:25) and raised help requests.

## The fixes (release 6)

- TaskCall::start sends no call for a ticket `releases/proving-set.json` doesn't list (QueueReview::outsideSet; the gate's file).
- A child runs during a proving set only when its parent is one of the set's (QueueReview::childRuns); the stall step has no work on
  a ticket outside the set (TeamRunner::inProvingSet).
- A call that recorded nothing, not even its start, is lost after 20 minutes (QueueDispatch::UNSTARTED_MIN), not 105.
- The chain test has a 'live r6' step that rebuilds this state; it fails all 4 checks on the live copy and passes with the build.

## What the system learned

- A gate in the workflow alone is half a gate: the site must read the same list, or every skip comes back as a failure.
- A call's silence has two lengths: no start (the run never happened, minutes) and no outcome (the run is slow, its limit). Reading
  only the outcome held tickets for 105 minutes after a switch-off.
- "Its parent runs" is not "its parent is wanted": exemptions (a release in flight) leak through to children. Name the set, not the state.

## After release 6 (00:47-00:58 UTC)

- #51's call was refused twice more by send.py's e2e chain test, for the environment, not its change: (1) git 2.56.1 on the runner
  refuses `rev-parse` inside a bare repo found from its folder (safe.bareRepository=explicit): test_land.py now reads it with
  `--git-dir` (7/17 failed under that setting before, 17/17 after); (2) an apply job had no test database or pytest: pm-task.yml now
  gives apply calls the MariaDB service and pytest. Its next call, 51-261212005325, ended done (cron.php 15/15, e2e 16/16, zip on main).
- Done calls on proving tickets: #224 (224-261212002003), #222 (222-261212002002), #51 (51-261212005325).
- **Open: no proving ticket can reach Done yet.** An agent's release that changes what visitors see waits on staging for the Design
  reviewer's and its Tier 4 executive's reviews (Jason's ruling, #1014 move 6005; Releases::agentGate). No call kind or agent writes
  those reviews: #545 (#224) and #546 (#222, the CIO for privacy) have waited since 00:33 UTC. Suggest a change to decisions/0182 §2:
  a `release-review` task call, started when a release is held for its reviews, acting as the Design reviewer and the named Tier 4
  executive, recording "Design review of release #N: pass|changes — …" and "Tier 4 review of release #N: pass|changes — …".

## What the system learned (more)

- The pre-send gate (the e2e chain test) must run where the calls run: a check that needs a database and pytest refuses every
  pipeline-touching apply in a job that has neither. Test the gate in the call's own environment, not only on a builder's bench.
- Runner tools move under the tests (git 2.56's bare-repo default): a test should state its git context (`--git-dir`), never rely on discovery.
- The agents' chain ends where no agent acts: a held release's reviews have roles (Design reviewer, Tier 4 executive) but no call.
