# #2397: a refused release says why: hand-off

Builder: session_01CXLi5kHtrTfNEhexyV75W5 (2026-12-24 and 25). Queue move 21408. Plan: `handoffs/2397-refusal-reasons-plan.md`. Words: `design/2397/words.md`.

## State: merged, waiting for Verifying

PR #2897, reviewed head bfb62a02b, merge commit c952a2ff6. Tools and release-send.yml only: no zip, nothing on the live site changed. From main after the merge, `refusal_reasons_test.py`, `release_send_test.py`, `gates_test.py` and
`test_r12_sends.py` pass.

**Open, for the verifier (Release & QA, apart from the builder):** the next refused handover's record in `releases/queue-moves.json` or its git history (the file keeps 6 hours) gives each reason, its code and a Next with an owner, and no
file line. No refused handover had met the new code when this was written. Only the offline suite and a replay of #2393's real zip have shown the record.

**Way back:** revert PR #2897. The records go back to a headline and file names.

## Reviews (queue moves)

- Planning: PM Go 21444, renewed 21574 for the rerun command; ADR manager 21441, 21570; CTO 21440, 21548. Design 21562.
- Build: No-go first from the CTO (21596) and Release & QA (21617); Go 21621 and 21627; Go at the merged head 21639 and 21642. ADR manager 21595, 21620. Content editor 21593, 21619.
- Tier 4: 21648, the CTO session. The PM's decision to merge with the "rules" check red: main fails it too (move 21318). Recorded in 21656.

## Left to other tickets

- **Move 21564:** `pipeline_check` refuses a good release whose lib needs a new `app/` file outside `app/lib/`. The code is now `chain_compare()` in `donewhen.py`; `pipeline_check` calls it.
- **#2402:** its `GIT_CONFIG_*` part is done here (move 21655); a plain unittest suite named by a Done when is still open.
- **Move 21318:** `rules.json` quotes moves that the 6-hour file has dropped, so the "rules" check is red on every PR it runs on.
- **Move 21646:** `test_verifier_closed_2067.py` and `test_workflow_env_2067.py` fail.
- **Seen by Release & QA, not traced:** the chain test names 19 or 22 new checks on different runs of the same broken zip, so a record and a later rerun can differ (move 21617).

## Known limits

- When a file count passes 8 and the named files have different holders, the rest are counted under the last form (CTO, move 21621).
- When every look-up fails, the record has the codes and no count.
- The public log says "not shown" for a missing path in most codes, and "file not shown" for in-flight (content editor, move 21619).

## What the system learned

- **A reason has to be made where the refusal is made.** Reading it back out of printed text gave either too little (#2393) or private lines. `refusal_reasons_test.py` reads the source, so a new way to refuse in send.py or zipcheck.py fails without a code.
- **Copied steps drift from the check they copy.** Two drafts of "how to run the failed test" didn't match the release check. One command that calls the check's own code replaced them.
- **A guard with no failing test isn't known to work.** All 52 tests passed with five guards taken out one at a time. Taking a guard out and watching a test fail is what showed it.
- **An error on the way to a record must still leave a record.** A damaged zip stopped the send job before its verdict, and the release would have been sent again on every run.
- **Dropping half of a set is worse than dropping none.** `test_env` removed `GIT_CONFIG_KEY_n` as if it were a secret and kept `GIT_CONFIG_COUNT`, and every git command in a test failed.
- **A cited source has to outlive the citation.** A quote from a file that is trimmed turns its check red for everyone, and a check that is always red hides the next real failure.
