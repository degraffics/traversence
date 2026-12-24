# #2263: the support ticket reads true (release ticket-true-2263.zip)

Ruling: the Senior CEO, 2026-12-24 (Work #2263 move 20666), on Jason's words, quoted: "Why do you make me the thing the system relies on, unless
you are using me here because it's tier 5." Built on Sync 2026-12-23 22:45 UTC (mirror 77116c0). Map: `handoffs/2263-true-map.json`. Screens at
1280 and 390: `design/2263-true/`.

## What it does
- **(a) A hand-run verify is recorded.** Support move 239 (call `sv-proof-2263-b4`) was refused "no verify sv-proof-2263-b4 was sent for this
  ticket" (`site-audit/results/alarms.json`): `SupportRun::applyVerify` took only calls whose "Verify sent by code" line the page had written. A
  session's own `support-verify` dispatch is the same code read, so it is now recorded when its run is a support-live-read run of
  degraffics/traversence and the move is that run's own (`SupportRun::handVerify`): a "Verify sent by hand (call …): dispatched by <by>, run <url>"
  line, then its items, and the status follows as for Verify now. `support_verify.py` keeps the payload's `by` on the move (`VERIFY_BY` in
  `support-live-read.yml`). Move 239 itself stays refused (its n is applied); the next dispatch is recorded.
- **(b) Done-when now**: the Request panel lists the ticket's current Done-when (`SupportRun::doneWhenOf`), numbered, with where it is from; the
  request's own "Done when:" words are hidden once a newer one replaces them.
- **(c) Finished hand-offs** (withdrawn tasks; done escalation answers, `decide` tasks and old "Resolve task #" resolvers) fold into a closed
  `#st-tleft` under the tasks; the header count still counts them.
- **(d) Waiting on**: an Escalated ticket says "Waiting on: <role>, <the question>" beside its status and above the request
  (`SupportQueue::waitingOn`, `roleAt`): Tiers I-II the Project Manager, III the CEO, IV the Tier IV executive (the Senior CEO), V Jason (the
  Founder), as a Decision Brief through the CEO. The escalation's evidence `to` and route line name the same role; the watchdog's "Answer the
  escalation" task goes to the Project Manager at Tiers I-II and the CEO above (`SupportRun::answerer`), and says Jason only at Tier V.

## Tests (MariaDB 10.11, live mirror + this build)
ticket_true.php 15/15, ticket_true.mjs 14/14, b2_verify.php 31/31, b2_verify.mjs 18/18, b1_actions.php 35/35, b1_actions.mjs 70/70, r5t.php 59/59,
r5.php 45/45, task_contract 31/31, task_states 37/37, no_dead_ends 22/22, ticket.php 27/27, ticket.mjs 38/38, test_support_verify_ticket.py 17/17.
Pre-existing on the live copy, unchanged: r4a.php 1 fail (addTaskAll), engine.php's migration check, r4a.mjs times out.

## What the system learned
- A guard that accepts only what the site itself started (the "Verify sent by code" line) turns every equally valid outside start into a silent
  refusal; the result's provenance (the run that read it) is the check, not who pressed the button.
- Changing who a role is (the tier's answerer) touches three places that said it separately (the evidence `to`, the route line, the watchdog's
  task); one function each (`roleAt`, `answerer`) now says it.
- Tests for a page that is not live yet must not land on main before it: a Done-when that names a test is verified against the live mirror, so
  r4's page tests go with r4's release, not before.
