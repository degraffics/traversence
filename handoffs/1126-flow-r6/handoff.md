# #1126 release 6: #1200's switch, and the plan gate names the job (2026-12-12)

Build and escalation session: session_01CXLi5iLnRYHc89CRznVmZt, started by the CEO (session_01CXLi5i9BvotZMgLbweXvpN).
Start records: #1200 move 10460, #1126 move 10463.

## What this session did
- **#1205 (guard rail on #1200) resolved as the escalation role** (moves 10461-10462): apply call 1200-261212125405 cost $2.90
  because it built and landed the whole release before running out of turns; no loop. Withdrawn as resolved, so the guard on
  #1200 lifted (FlowGuard::pausedWhy reads the cause ticket closed).
- **r6a: the plan gate names the job** (`flow-r6a-1126.zip`, PR #2313, with `"more"`): `GaugeTasks::doneWhenJob`; the Planning
  gate holds, and a `done_when` move is refused, when a Done when names a recurring run (TaskCall::recurringWait) but no
  Scheduler::JOBS key. e2e step 'flow r6' (4 checks): live 31/32 (3 fail), build 32/32. This is #1200's step 4.
- **#1200's rework** (`one-scheduler-call-on-1200.zip`, `handoffs/1200-rework/`): see that folder's `handoff.md`.

## Left for r6b and on (a fresh session each, under 200k)
- (g) BEFORE saves its expectations; the AFTER audit checks them on live; Done set only on the AFTER pass.
- (h) The ticket, agent and gate controls (move 10357).
- Claims: `faq.md` by section; check-in on the byte check; the stale-base refusal at PRE-STAGE; Delayed's claim reason
  (`delayed:claim` in `FlowMeasures::CONDS`).
- PRE-STAGE: only in-scope files (needs `in_scope` in main's export, `site-audit/results/build-requests.json`, which lacks it).
- Code-only steps keep moving when plan usage is out (note item 8); the two pools read apart.
- Priority raised and lowered by code on evidence (note item 1).
- A guard-rail cost norm per kind and build size (#1205's lesson: one honest full build tripped a norm drawn from small calls).
- An early verify whose finding doesn't depend on the wait (it read something false now, not "not shown") should count as a
  failure, not "too early" (TaskCall::verifyEarly). #1200's step 1 had to wait for the hourly due time for this reason.
- Send each part with `"more"`; the last part without it.

## Tests
- MariaDB: `apt-get install -y mariadb-server`, `mysqld_safe &`, user `t`/`t`, databases `tvtest` and `lv_main`.
- e2e root = rsync of `sync-app` plus `handoffs/1126-flow-r3/build/app/migrations` (flow r3's migration; without it flow r3
  fails 8-9 checks, live and build alike). send.py needs `DB_HOST=localhost DB_DATABASE=lv_main DB_USERNAME=t DB_PASSWORD=t`.

## What the system learned
- **A Done when names its job by its key.** Words like "every hour" give the system nothing to run; the key lets Confirm run
  the job at once. The plan gate now says so (r6a).
- **A switch shipped by a release needs a hand-over, not a flip.** Setting run mode alone would have run every job twice
  (line and dispatcher) until the lines went; the dispatcher now runs only jobs whose line was handed to it.
- **A guard-rail norm drawn from small calls trips on an honest big one.** #1205 was a full build, not harm.
