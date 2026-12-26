# #2529: support queue release 5a, Jason's answer on the ticket (live, Sync 2026-12-25 22:44 UTC)

**Release:** `support-founder-answer-2529.zip`, sha256 8dbb1cb4024d14298372f031d8bbded5b2186e1ce4fa57cca09c26a4699b8866, on branch `claude/2529-handover`
(no PR yet), built on Sync 2026-12-25 21:18 UTC (2f86cb9). Plan `2529-plan.md` (r2); map `2529-map.json`; record `2529-release/release.json`; the change as
a diff, `2529-release/5a.diff`. Gates: start 22444, ADR Go with 8 conditions (22483), the PM's Planning Go on 5a, the split and design (by the PM, about 14:54).
Still needed: Release & QA's build gate, the CTO's Tier 4 (security), and the handover PR. 5b, the page, is its own ticket.

## What it does
- `SupportRun::founderRuling`: `choice` = approve (no typing; the server writes it, quoting what he was asked) or change (his words as typed). Old answers without a choice count as before.
- `SupportRun::founderChangeTask`: a change to a Tier V question makes exactly one CEO task, once per ruling line (`undo_data.change_task`). Change my answer withdraws an unstarted change task by code.
- `SupportRun::mayWithdrawBrief`: only the CEO, the PM and Jason withdraw a question waiting for him, at the api door (page) and in `applyActions` task_withdraw (agent: the agent on the task `applyResult` carries; `self::$carrier`).
- `SupportQueue::markBrief` / `briefMarks`: Review and Decide marks in `support_brief_marks` (own DDL; `staging-tables.php` OWN). Api act `brief_mark`.
- FAQ `180-work-queue/0130-support-ticket-jasons-answer.md`.

## Live
- **Live at Sync 2026-12-25 22:44 UTC** (traverse-3way-sync a3fcafc): PR #2971 (https://github.com/degraffics/traversence/pull/2971) merged by release-send; the five files are byte-equal on the mirror. Gates: design 22493, Planning 22492, CTO Tier 4 22786, Release & QA build 22788 (no shared function with `support-create-staff-2530` or `support-reply-drafts-2531`, listed in `allow_pending`).
- 7 (#2531, session_01CXLi5hpkA6Ve5HMyaHmBKQ) told to rebuild on a3fcafc; 6a (#2530) needs a fresh session (its builder ended at 22777), told to the PM.

## Open
- CTO follow-ups (22786), for a later release: `mayWithdrawBrief` falls back to `$who` when the carrier is empty, make it fail closed; the CEO/PM check matches a staff row's title too, match on role only (or confirm the title isn't self-editable).
- Release & QA nits (22788): founderChangeTask/mayWithdrawBrief docblocks sit apart from their functions; api/support.php's default "Say what to do" list doesn't name `brief_mark`; a `batch`-source action can still withdraw Jason's question (as before 5a).
- Not greyed: Undo of a change task that code withdrew (ADR condition 3's last part): 5b, the page.
- For 5b: `TvAct.send(button, body, opts)` (#2528) and `SupportQueue::standing()['line']` (#2527 3a); `tv_support_founder_steps` replaces `tv_support_wait_box` where it is called. Signed out, `#st-wait` is lost through the login POST, so open the waiting step by default.
- Not run: PHP 8.0, MySQL 5.7, the browser tests.

## What the system learned
- **A ticket's Done-when must name a file.** "support-founder-answer-test passes" was written before the test existed. The preflight refuses it, so that ticket sits idle. A Done-when should name the path it will have.
- **Hold claims only while writing.** Waiting hours behind other releases while holding claims blocked three builders (#2372, #2534). Return them as soon as a build waits, and claim again on the live copy.
- **A role check on an agent's result reads the task row, not the session's name.** The `who` passed to `applyActions` from a result is whatever the session typed.
- **Parallel builders on one file queue up in the zip check anyway.** 5a was built in under an hour, then waited six hours behind four releases on the same files.
- **A Done-when change waits on the list export.** Move 22780 sat 55 minutes before build-requests.json carried it (no export ran 21:17–22:34 UTC); the PM ran it by hand. A done_when move should re-export the list by itself.
- **Claims follow the changed functions, not the file.** checkout.changed_names tells add from change; 5a's api/support.php was add-only, so it claimed beside #2531's case claims with no clash.
