# #2398: a handover is a stale base only when a later sync changed one of its files: hand-off

Builder: session_01CXLi5iHSGbn2Bm9dfmyypJ (2026-12-24). Queue move 21435 (urgent, machinery). Plan: `handoffs/2398-stale-base-plan.md`.

## State: merged, at Verifying (move 21506)

| PR | Reviewed head | Merge commit | What |
|---|---|---|---|
| #2890 | 9ec1804a1 | a704a2fdb | `sync_log()` in `tools/page-audit/package_gate.py`; new `tools/support-step3-tests/stale_base_test.py`; its line in `tools/README.md`; the plan |
| #2891 | 9991e4811 | 940d3e587 | the test runs through `donewhen.run_tests` |

Tools only: no zip, nothing on the live site changed. From main after both merges, the test passes 11 of 11, directly and through `run_tests`.

**Open, for the verifier (Release & QA, apart from the builder):** the first real handover sent after a later sync that changed none of its files is not refused as a stale base, read in `releases/queue-moves.json` or
its git history (the file keeps 6 hours). A handover with no later sync proves nothing. The ticket isn't Resolved before that. Not run by anyone: send.py on a real handover, and release-send.yml with this change.

**Way back:** revert both PRs. The false refusal returns.

## Reviews (queue moves)

- Planning: ADR manager 21455, 21456; CTO 21458; PM Go 21462; notpage 21463.
- #2890: ADR manager 21470; CTO 21472; Release & QA build gate 21483; Tier 4 21487.
- #2891: Release & QA build gate 21509; Tier 4 21508.

## Left to other tickets

- **#2400:** the check passes when nothing can be read or the note's sync time isn't real; a later commit that isn't a Sync; a second sync in the base's minute; the "--depth=200" words; a file name that isn't valid UTF-8 (move 21476).
- **Move 21484:** `donewhen.run_tests` can't run a bare `unittest.main()` suite, and `test_env` drops the `GIT_CONFIG_KEY_*` variables but keeps `GIT_CONFIG_COUNT`. #2891 works around both in one test; the cause is the runner's.
- **#2397** edits `package_gate.py` next (`problems()` only). The "too shallow" words and the "stale base: " prefix are unchanged.

## What the system learned

- **A stand-in hides the part it stands for.** `test_package_gate.py` passes its own log, so nothing ran `sync_log` on a shallow copy, the only kind release-send.yml has. `stale_base_test.py` now runs the real one on real clones.
- **A false refusal can hide real holes.** Refusing everything also covered a file a later sync moved, a non-ASCII path and a listing that fails partway. Before loosening a check, ask what else it was stopping. Each is now a test case.
- **Asking "does the copy reach the base?" needs its own query.** `git log --since` can't show it. The answer rests on the mirror being one straight line with its times in order; the comment beside the code says so.
- **A test named by a Done when must be run once through `donewhen.run_tests`**, not only directly.
- **Read the queued messages just before a merge.** The PM's request to change the test arrived 5 minutes before #2890 merged, while the builder waited in a long command, and was read after. It cost a second PR and two more gates.
- **Every queue move starts a release-send run**, so a merge that must wait for none to be active waits for the queue to go quiet too.
