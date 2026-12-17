# #2067 r6b: a Done when the verifier can read, event waits, re-take answers (hand-off, 2026-12-17)

Builder session_01CXLi5gZikdzkyPxQVyvXt4, for blueprint stage A (decisions/0183's note of 2026-12-17). Built on Sync 19:37 UTC (6ce7e60).

- **Records on #2067**: start move 17948; back to Building move 17969; decisions move 18150; release named move 18149.
- **PR**: #2570 (16230135), in main.

## Release `wq2067-r6b.zip` (site): release #720, Live 20:25:11 UTC, Sync 20:26 UTC (0b585a2), all 4 files byte-match

Files: `app/lib/GaugeTasks.php`, `TaskCall.php`, `DecidingPm.php`, and the FAQ entry
`140-how-the-site-works/0190-how-do-you-check-that-a-fix-is-really-finished.md`.

1. **The Plan gate refuses a Done when its verifier can't read.**
   - **Where it sits**: `GaugeTasks::doneWhenUnread`, beside `doneWhenJob`. It applies in three places:
     - `gate()`, which is the Planning exit;
     - the list's gate words;
     - `fromGit`'s Done when write, beside the r6 terms lock.
   - **What counts as readable**: each clause (`dwRead`, which uses donewhen.py's clause split, PATH and section labels) has to name one of these:
     - a page, by its path or by an admin section's label, with the words it shows;
     - a committed test (`<name>-test passes` or its `tools/…-tests/…` path);
     - a scheduled job by its key (`TaskCall::jobsNamed`, so Confirm runs the job at once);
     - a live-read read: the Report, expected times or a table's rows.
   - **What is refused**:
     - a clause only in collapsed detail ("expanded", "in its detail", "lazy-loaded");
     - a page that needs an unknown input (`/listing/<slug>`);
     - a clause that names none of the above.
   - **Event clauses**: a clause that names an event ("waits on", "the next run", "when … runs") is accepted. The site records "Plan gate (#2067 r6b): its Done when names an event, its watched condition at Confirmation: …".
   - **The same rules client-side**: `queue.py dw_check` calls `donewhen.verifier_problem`, with the labels and job keys read from the mirror. It applies even with `--live-only`.
2. **A not-yet-observable verify waits on its event's record.**
   - **When the verify ends "not yet observable: waits on <event>"** (#678's branch), the site does three things:
     - it keeps the event (`verifyevent:<id>`) and when it was set (`verifyeventat:<id>`);
     - it records `Watched condition (#2061): <event>; exits on that event's record (#2067 r6b)`;
     - `verifyWait` holds every later start with "Verify call waits on its event: …", said once a day. This covers `GaugeTasks::advance`'s Confirmation branch, the byte-check path and the deciding PM.
   - **The wait ends** (`endEventWait`) on any of these, and the verify starts at once:
     - a `Watch ended (#2061): …` record on the ticket;
     - a new byte check of its release;
     - `onEvent` (the night pass).
   - **A stale wait** from an earlier Confirmation is cleared.
3. **An executive's "re-take verify" answer starts the verify.**
   - `DecidingPm::onRecord` → `retakeAnswer` reads three kinds of record: "Question #N answered by <role> (Tier n)…: …", a session's `answer` record, or a session's "<role> Tier n answer: …". It runs before the deciding-PM switch.
   - `TaskCall::retakeVerify` starts the verify, recording "Verify re-taken on an answer (#2067 r6b): …".
   - While the answer call holds the ticket, the start waits for that call to end (`afterAnswer`).
   - A verify already running counts as the re-take.
   - "don't re-take verify" starts nothing.

## In main (tools)

- `tools/page-audit/donewhen.py`: `verifier_read`, `verifier_problem`, `jobs`.
- `tools/page-audit/queue.py`: `dw_check` uses the functions above.
- `tools/page-audit/test_verifier_gate_2067.py`: 16/16, including parity with the site's `dwRead` (`TV_APP`).
- `tools/deciding-pm-tests/r6b_2067_db.php`: 27/27 on the build; 16–17 fail on the live copy. It covers:
  - every item;
  - #2102's 5-verify loop;
  - #2090's 18:16 answer;
  - the night pass;
  - a stale wait.
- **Fixtures moved to readable Done whens**: `tools/queue-tests/gate-calls.php`, `design-calls.php` and `tools/batch-tests/e2e_chain_test.php` (`'d'`, `'Foo::A is 2 on live'` and `'x.py prints 1'` became `<name>-test passes`).
  - The e2e chain gives 34/36 on both live and the build.
  - The sweeps (deciding-pm, task-call, queue*, release*, pipeline-*, ticket-guard, control-board, dispatch) give the same results on live and on the build. `tools-only.php` is flaky on live itself (49–51).

## Still to see on live

- **Item 1**: the next PM plan that writes an unreadable Done when is refused with "the plan gate refuses this Done when: its verifier can't read …".
  Planning tickets whose older Done when is unreadable now show it as a gate miss, and their scope call rewrites it.
- **Item 2**: the next "not yet observable" verify gets one "Watched condition (#2061)" record and one "Verify call waits on its event", and no second verify until its event's record. #2102 is on hold until N is raised; when it's unheld, a `Watch ended (#2061): …` record starts its verify.
- **Item 3**: the next executive answer "re-take verify" is followed by "Verify re-taken on an answer (#2067 r6b)" and a verify call.

## What the system learned

- A "not counted" outcome isn't the same as "done for now". #678 kept a verify that couldn't yet see its Done when out of the failure count. But `verifyCalledSince` then treated that verify as never made, so every read started another one (#2102: 5 calls, ~$0.13 each). A wait has to be a state the starter reads (`verifyWait`), not just a missing count.
- An answer is an event only if something acts on it. The COO's "re-take verify" closed the question, but `afterAnswer` only handled Planning and Building, so at Confirmation it did nothing, and the next escalation asked the same question again. Each kind of answer now needs a code path that does what it says.
- The cheapest verify is the one never planned blind. A Done when the verifier can't read costs a verify each time it is tried. The Plan gate now applies the verifier's own reading rules (donewhen.py's, the same on the site and in queue.py), so an unreadable clause is caught at planning, before any call.
- The section-label match counted a repo path like `releases/pm-locks.json` as the admin section "Releases". Labels now match only as words, never inside a path.
- Some test fixtures used placeholder Done whens like `'d'`. When the rule changed, they were updated to readable forms in the same build, and the before-and-after sweep shows they are the only changes.
