# Hand-off: wave-3 apply, session 1 (2026-12-04)

Builder session session_01CXLi5kbML81JpY5Q6CrGHK. Branch `claude/wave3-apply` (merged each release). Mirror: `/home/user/traverse-3way-sync` (sparse; re-clone if gone). Work tip: edit the mirror in place, copy the file into a zip, then **`git -C <mirror> checkout -- .` before `send.py`**, or the zip check compares against your own edit and says "unchanged".

## State by ticket
- **#225** trips.php PDOException (trips-pdo-225): live (#411).
- **#234** upload.php PDOException + connection inside try (upload-pdo-234): sent, PR merged, awaiting Live.
- **#236** stg-bar cookie value check (stg-bar-236): sent, PR merged, awaiting Live.
- **#221** map pins skip confidential: built and tested (test and FAQ merged); zip was NOT sent. Needs CIO verdict (CIO reviewer session_01CXLi5kVHTohSH3VmMtz8Bz). Rebuild on newest sync: re-apply the edit (draft `research/ai-results/w7-wave3-fixes/t221.md` §3), `tools/search-tests/map_confidential_test.php`. Saved copy of the edited file: scratchpad `search_listings.php.221` (may be gone).
- **#227** email revert collision: built and tested (test `tools/security-tests/email-revert-collision.php`, FAQ merged); zip NOT sent, needs CIO verdict. Saved edit: scratchpad `revert.php.227`; or re-apply from the draft §3 (the transaction closure with `$emailConflict`).
- **#235** (upload.php shutdown handler shows file name and line): not built; wait until #234 is live and synced (same file), then drop `basename(file), line` from the generic message (draft §3, one line). No territory; send when checks pass.
- **#222, #223, #224, #226**: not built, each needs a decision, recorded on the ticket (`queue.py ask`): forced-reset method (0 decisions set it); sign-in limiter numbers; staff block GET→POST (0063 §3); tag-card cache staleness (0132 §2a).
- **#228–#233**: not yet looked at beyond the drafts' own "stopped" notes (missing files). The mirror now has them, so a builder can verify and build; check each draft's §2 for the decision it names.
- **#282, #281** (session manager's addition): not started. #282 is a large design build (branch `claude/work-queue-simple`, `design/work-queue-simple`; draft `research/ai-results/w7-batch3/b3-282.md` stopped for missing files: `tv_cb_wq_tables`, `tv_cb_wq_batch`, `QueueDispatch`, `admin-control.js`, `Access`, `ControlGauges`). Fresh session, one release per piece.

## What the system learned
- Drafts that "stop for unattached files" are often buildable once the mirror is cloned; the real blockers are the policy numbers/decisions they name. A decision gap belongs on the ticket as a "Suggest a change to <decision>" (done for #222–#224, #226).
- `send.py`'s zip check lays the zip over the mirror: a mirror holding your own edit reports "unchanged (leave it out)". Restore the mirror to the sync's content before sending. (Candidate check: have send.py refuse a dirty mirror.)
- Two PDOException-echo fixes (#225, #234) had the same shape (PDOException extends RuntimeException, so the generic catch leaks SQL text); a scan for `Response::error($e->getMessage()` after `catch (RuntimeException` across `api/` would find the rest.
