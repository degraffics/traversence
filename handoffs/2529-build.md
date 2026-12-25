# #2529: support queue release 5a, Jason's answer on the ticket (built, not yet handed over, 2026-12-25)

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

## Open
- **The PM's rulings (21:40 UTC):** the Done-when is now "founder_answer_flow-test passes" (move 22780), and 5a goes first (move 22779). Once Release & QA confirms no function overlap, list `support-create-staff-2530` and `support-reply-drafts-2531` in the handover's `allow_pending`. Next session: run preflight, Release & QA's build gate, then the CTO's Tier 4 (session_01CXLi5hT79qEYe9Kewj454P), then open the PR from `claude/2529-handover`. This session's claims lapse by about 01:40 UTC on 12/26; claim again first.
- The ticket's Done-when names `support-founder-answer-test`, which isn't a file, so preflight refuses. Asked the PM to set it to `founder_answer_flow.php`.
- The zip check blocks while `support-create-staff-2530` and `support-reply-drafts-2531` aren't live. If either goes first, rebuild from `5a.diff` on its live copy (`patch -p1`), rerun the tests, and replace the handover zip.
- Not greyed: Undo of a change task that code withdrew (ADR condition 3's last part). It's drawn on the console: 5b.
- For 5b: `TvAct.send(button, body, opts)` (#2528) and `SupportQueue::standing()['line']` (#2527 3a); `tv_support_founder_steps` replaces `tv_support_wait_box` where it is called. The layout is 3b's. Signed out, `#st-wait` is lost through the login POST, so open the waiting step by default.
- Not run: PHP 8.0, MySQL 5.7, the browser tests, the live site.

## What the system learned
- **A ticket's Done-when must name a file.** "support-founder-answer-test passes" was written before the test existed. The preflight refuses it, so that ticket sits idle. A Done-when should name the path it will have.
- **Hold claims only while writing.** Waiting hours behind other releases while holding claims blocked three builders (#2372, #2534). Return them as soon as a build waits, and claim again on the live copy.
- **A role check on an agent's result reads the task row, not the session's name.** The `who` passed to `applyActions` from a result is whatever the session typed.
- **Parallel builders on one file queue up in the zip check anyway.** 5a was built in under an hour, then waited six hours behind four releases on the same files.
