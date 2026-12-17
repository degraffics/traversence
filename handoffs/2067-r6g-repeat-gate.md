# #2067 r6g: calls that only repeat themselves aren't run (hand-off, 2026-12-17)

Tools only, in main: `tools/pm-task/gate.py`, wired into `pm-task.yml`'s gate job (reads `/api/queue-read.php`; unreadable lets the call run; Undo: the job's
step back to `echo "ok=true"`). Test: `tools/pm-run/test_gate_2067.py` (4), pm-run 106/106.

- (a) A verify whose ticket has two verify-unread records on the same page, nothing changed since, isn't run: it ends "asked" with "Live-read gap (#2067 r6g): <page> …
  Owner: the Release & QA lead", lifted by "Live-read gap closed (#2067 r6g)", an edit, a plan or a release.
- (b) A scope, collect or approve call whose newest question is answered with nothing changed since isn't run.
- (c) NOT built: the verify's judging step on the Batch lane needs site code (TaskCall's dispatch); say so, plan it separately.
- Not proven on live: the site must read an "asked" outcome on a verify as benign (TaskCall::onAsked is written for scope/collect calls); and Corrections::reverify
  restarts a verify when a failure is retyped verify-unread, which this gate stops only after its two reads.

## What the system learned
- The loop was in the dispatch, not the verify: each retype restarted the verify. A cap has to sit where the call is started, keyed on what changed since.
