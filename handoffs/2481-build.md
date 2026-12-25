# #2481: a Founder answer is accepted only from Jason's own account (built, 2026-12-25)

**Release:** `support-founder-account-2481.zip`, sha256 17ffacf9…d9d, handover PR #2934, built on Sync 2026-12-25 13:21 UTC (df8ec59). `app/lib/SupportRun.php` only.
Plan `2481-plan.md`; map `2481-map.json`; record `2481-release/release.json`. Gates: ADR Go with conditions (move 22294), Planning Go (22298; condition E ruled:
`asksFounder` stays a word match, the account-id check is on who may answer), design notpage (22299), Build Go (Release & QA, 22327), Tier 4 Go (CTO, 22330).
Live, sync and byte check: the Project Manager's to record once release-send has sent it.

## What it does
- `SupportRun::onFounderLogin()` is `founderRefusal() === ''`: `Access::isFounder()`, never the test Founder or a test login, and the session's staff id and user id
  are one of `founderAccounts()` (read from `staff_accounts`: active, a user, the Founder level on the stored row, no test address, `users.is_test = 0`; a failed read
  gives none).
- A ruling marked as his (`mine`) from any other login is refused with its reason on the thread (the content editor's words); `founderRuling` asks again.
- More than one such account opens one system ticket by code (`manyFounders`; the Project Manager's condition on the stated assumption A).
- Tests: `tools/support-step5-tests/founder_answer_guard.php` (29), `founder_login.php` (sample accounts); `founder_wait.php`, `founder_remind.php`, `b1_actions.php` sign the Founder in on his sample account.

## Open
- Release & QA's non-blocking test gaps: a real non-Founder staff account with its own stored row; an intake failure while two Founder rows exist (the code catches it; no test does).
- A second person made an owner at the Founder level would be accepted as Jason; only the new system ticket flags it (assumption A, accepted, move 22298).
- While the many-founders ticket is open, a further account adds no new ticket and the open one keeps the earlier list.
- `b2_verify.php` fails one check on live as it stands (ticketed, move 22297).
- Not run: PHP 8.0, MySQL 5.7, the browser tests, the live site.

## What the system learned
- **A gate refuses a handover from a builder with no start record.** release-send checks for `queue.py record <id> start` from the session the handover names. Record the start before the first handover push, or the PR waits for a new push (move 22317).
- **Name who acts by account id, then test with a real stored row.** A test that only gives the session a level passes even when the stored-row check is gone (Release & QA's break C2).
- **Give each concurrent test run its own database.** The builder's and a reviewer's runs on one database failed each other at random.
- **A test helper that a later release needs belongs in a shared file** (`founder_login.php`): five tests stood in the Founder by level alone and all had to change once the account counted.
- **A thread line is cut at 300 characters of its reason, not of the whole line.** Measure the reason only.
