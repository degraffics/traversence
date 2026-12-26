# #2583: who may withdraw or ask again a question to Jason, by role only (handed over)

**Release (rebuilt after Release & QA's No-go 23134, PM ruling 23135):** `releases/handover/founder-actor-role-2583.zip`, sha256 1b6e3924c48d8f1fb91a939ea46a60a6c180a035845c2daf268602fd477b6dad (the first build c8e658a6… is replaced), built on the live mirror
6867c56 (Sync 2026-12-26 07:04 UTC; 5b live as Release #876). Carries out the CTO's 22786 notes, the condition on 5b's Tier 4 Go (23044); ADR 23045 (a), PM 23049.
Map `2583-map.json` (map_check Go). Claims: `app/lib/SupportRun.php::founderActorWhy,mayWithdrawBrief,(top)`, `app/admin/support-ticket-console.php::tv_support_founder,tv_support_founder_steps` and FAQ 0130 (change). allow_pending support-title-edit-2563, support-site-share-display-2538 (no shared function).
Gates needed: Planning (ADR manager), Release & QA build, CTO Tier 4 (who may act on a question to Jason).

## What it does (as rebuilt)
- **Why rebuilt:** Release & QA's No-go 23134: a staff row's role is one of StaffLogin::ROLES (owner, manager, editor, accountant, assistant, creator, general,
  admin), so a role match on 'CEO'/'Project Manager' opened the page to nobody while the page and FAQ named them. PM 23135, option (2), the CTO to confirm.
- `founderActorWhy`: on the page only Jason (`Access::isFounder`); any other login, none, or a failed read gets "Only Jason withdraws a question asked of him, or asks
  it again, on this page; the CEO and the Project Manager do it through their own tasks". No role or title string is read.
- `mayWithdrawBrief`, source `agent`: only `self::$carrier` (the role of the task the result answers, set by `applyResult`). Empty fails closed; `$who` is not read.
  Every live source-agent withdrawal comes through `applyResult`.
- The question's fold (`tv_support_founder_steps`) and the fallback reason (`tv_support_founder`) say the same; FAQ 0130 too.

## Tests (tools/support-step5-tests/)
- `founder_actor_role.php` (the Done-when): 29/0 built, 19 fail on live. Every StaffLogin::ROLES role refused on the page (with CEO/PM titles too), no login refused,
  Jason allowed; the page door and the api door; the words; an empty carrier refused whatever `$who` says; a CEO task's result through `applyResult` still withdraws.
- 5b's own tests followed the ruling (they stubbed staff rows with roles no login can hold): `founder_page.php` (staff general/manager/admin refused, Jason's fold
  open; the browser half presses Withdraw on his page) and `founder_answer_flow.php` (section 5). support-founder-page-test passes (36/0, 60/0); founder_answer_flow 47/0.
- `founder_wait.php`, `founder_remind.php`: `$act` as source `agent` carries the task's role as `applyResult` does. 157/0 and 135/0.
- Unchanged: founder_answer_guard 29/0, task_contract 31/0, b1_actions 35/0, tier_true 90/0, action_result 31/0, test_support_visibility 61/0.
- Shots: `handoffs/2583-design/` (staff greyed with the reason, Jason's fold, 1280 and 390). Not run: PHP 8.0, MySQL 5.7, the live site.

## What the system learned
- **A fallback in an authorization check is a second door.** `$who` was a convenience for calls made in code; a test fixture was the only one using it, which
  is the sign it should not exist. Tests that act as an agent should go through the carrier, as `applyResult` does.
- **Unanchored role patterns widen by naming.** A role check is an equality (anchored), never a "contains".
- **A stub can hold what the system can't.** The first build's test signed in as a staff row with role 'CEO', a value StaffLogin never stores, so it passed while
  the real page opened to nobody. A test's signed-in rows use only values the system can store (StaffLogin::ROLES); Release & QA caught it (23134).
