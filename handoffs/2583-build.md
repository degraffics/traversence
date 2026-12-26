# #2583: who may withdraw or ask again a question to Jason, by role only (handed over)

**Release:** `releases/handover/founder-actor-role-2583.zip`, sha256 c8e658a6f6bd686c7d3441e1c20d1c81dbd15ceae5fb046bdc2c049d3d4459bd, built on the live mirror
6867c56 (Sync 2026-12-26 07:04 UTC; 5b live as Release #876). Carries out the CTO's 22786 notes, the condition on 5b's Tier 4 Go (23044); ADR 23045 (a), PM 23049.
Map `2583-map.json` (map_check Go). Claims: `app/lib/SupportRun.php::founderActorWhy,mayWithdrawBrief` and FAQ 0130 (change).
Gates needed: Planning (ADR manager), Release & QA build, CTO Tier 4 (who may act on a question to Jason).

## What it does
- `founderActorWhy`: the Founder, or an **active** staff row whose role is exactly CEO / the CEO / Chief Executive Officer / Project Manager (case aside). The title is
  never read; the match is anchored (5a's `project[ _-]?manager|\bceo\b` let "Assistant to the Project Manager" through); an ended row, no login or a failed read is refused.
- `mayWithdrawBrief`, source `agent`: only `self::$carrier` (the role of the task the result answers, set by `applyResult`). Empty fails closed; `$who` is no longer read.
  Every live source-agent withdrawal comes through `applyResult` (grep of the mirror), so nothing live loses a path.
- FAQ 0130: one sentence: known by the role on the staff login, never a job title; an agent's withdrawal counts only from a CEO or PM task.

## Tests (tools/support-step5-tests/)
- `founder_actor_role.php` (the Done-when): 29/0 built, 14 pass / 15 fail on live. Titles without the role, non-anchored roles, an ended row, no login; the page door;
  the api door asks both; an empty carrier with `$who` CEO or PM refused, a Support agent carrier refused, the CEO and PM carriers allowed; an agent withdrawal outside
  a result refused with its line, the brief still waiting; the CEO role still withdraws.
- `founder_wait.php`, `founder_remind.php`: their `$act` withdrew as source `agent` with no carrier (the path closed here); it now carries the task's role as
  `applyResult` does. 157/0 and 135/0, on live and built.
- Rerun unchanged: support-founder-page-test passes (36/0, 60/0), founder_answer_flow 47/0, founder_answer_guard 29/0, task_contract 31/0, b1_actions 35/0,
  tier_true 90/0, action_result 31/0, test_support_visibility 61/0.
- Not run: PHP 8.0, MySQL 5.7, the live site.

## What the system learned
- **A fallback in an authorization check is a second door.** `$who` was a convenience for calls made in code; a test fixture was the only one using it, which
  is the sign it should not exist. Tests that act as an agent should go through the carrier, as `applyResult` does.
- **Unanchored role patterns widen by naming.** A role check is an equality (anchored), never a "contains".
