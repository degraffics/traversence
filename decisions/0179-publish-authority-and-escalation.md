# 0179: Publish authority and escalation: what the team finishes alone, and what comes to Jason

Status: **accepted** (Jason, 2026-11-25, in chat, after a review with Gemini; written by the session manager).

**In force today (2026-12-02, the ADR manager; the notes below govern where they differ):** rule 1's daily batch is
replaced: a release goes live the moment its checks pass (notes of 2026-11-28), data fixes and high-risk areas included,
each with its Tier 4 executive's review where it needs one; real money moving needs a real person by 0178's rules (0178's note of 2026-12-03: Jason authorizes every refund and credit). Rule 2's check looks only at pages that run the changed code and blocks
only on what got worse; the advocates are an audit outside the release path; the access and 0066 check blocks on every
page it looks at (notes of 2026-11-28); **since 2026-12-12 rule 2's check is 0183 §2's BEFORE check on staging and AFTER
audit on live** (note at the end). Rule 3's tiers are 0180's five (Tier 5, Founder ruling). Questions reach Jason
through the session manager and the CEO (note of 2026-11-27). Open: the 2026-12-02 note's orders 1–8.

Builds on:
- 0159 §5 and 0165: releases go through git onto staging, are checked there, and publish themselves once the checks pass.
- 0145: the site audit and the test accounts (§3).
- 0066: tribal nations' land and sensitive sites.

Amends (each a **Note for Jason** at its place):
- 0159 §5 and CLAUDE.md "Every build is a release": approval per release, in chat, becomes approval of a **daily batch**
  (rule 1 below).
- CLAUDE.md "Each session asks Jason itself": questions are written in the reply for Jason (and Gemini) to review, not
  put in a pop-up (Jason, 2026-11-25: "dont pop up questions. write your response and question so gemini and I can
  review"). The session manager's review before asking is kept.

## Why

Jason, 2026-11-25: "We need our platform to be more autonomous", with the team inside the platform able to do its jobs
before outside agents are used, and testing, development and management done "without harm to our UI/UX front end,
backend and databases". Today every release waits for his OK in chat, so nothing can be autonomous until the line is
written down.

## The decision (Jason's words, 2026-11-25)

1. **Interim rule, now (Option B):** "Nothing that requires approval goes live until I review the daily summary [Replaced by 0184 §7 note] and
   approve the batch."
2. **Target rule, once the before-and-after checks are built (Option A):** "Low-risk items (wording, FAQ, tests, data
   fixes, mobile-layout tweaks, and safe additive changes) publish automatically after passing staging and
   before-and-after checks, and appear in a daily summary [Replaced by 0184 §7 note] with Undo on each item. Everything else still requires my
   approval or Tier 3 decision."
3. **Always Tier 3 (Founder only):**
   - money, billing, refunds above the threshold, and contracts;
   - deleting or reshaping major data, and changing public addresses;
   - tribal nations' land and sensitive sites (0066), privacy, and the mission's boundaries;
   - real deadlocks between valid priorities.

   These arrive as a **Decision Brief**: (1) The Decision, (2) Why It Needs You, (3) Options A and B with pros, cons and
   a recommendation, (4) Impact if Delayed, with the cost when there is one.
4. A resolved Tier 3 brief becomes standing precedent, as a note in the decision it touches (or a new decision) plus a
   CLAUDE.md line where it changes how sessions work. There is no second rule book.

## How it works

- **The daily summary [Replaced by 0184 §7 note] (rule 1):**
  - It lists every release waiting to go live: what it changes, why, the decision it serves, its checks on staging, and
    its way back.
  - Until the summary is a page in the platform (piece 2), the session manager writes it in its chat once a day, and
    Jason approves the batch in reply.
  - Releases are built and tested meanwhile. They are not sent to `releases/inbox/` until the batch is approved.
  - **Not affected:**
    - work Jason asks for directly ("push anything outstanding into the task queue");
    - urgent fixes for live harm (0165's urgent path, with a reason, and checked straight after).
- **Rule 2 switches on** only when piece 3's before-and-after check exists: the advocates' views (the test accounts)
  check every page a change touches, before and after, on staging, and stop anything that makes a page worse
  **[Replaced by 0183 §2 (2026-12-12): the BEFORE check on staging saves the expectations; the AFTER audit runs on live]**. The
  low-risk list may grow only by Jason's word, recorded here.
- **"Safe additive"** means it adds a file, column, table, setting or entry and removes or changes nothing a live caller
  uses, as the zip check (R-rules and `--drops`) already proves.
- **Who classifies:** the release's `release.json` names its kind, and the zip check verifies that the files match it.
  A release that is not clearly low-risk counts as needing approval.

## What comes next (recorded in `handoffs/decided-not-live.md`)

- **Piece 2:** the Team roster, the three ticket types (Work, Audit/Diagnostic, Resolution) and the agent runner, on
  staging only.
- **Piece 3:** the before-and-after check, Undo on every agent action, and a spending limit per agent. Rule 2 waits for
  it.

## Notes (Jason, 2026-11-25, confirming Piece 2's design points 1–4)

- **The paid AI cap:** "When the $40 paid AI cap is reached, pause paid external calls cleanly, fall back to
  internal/deterministic work, and raise a Tier 3 Decision Brief only if paid AI is strictly needed to move forward."
- **Gemini:** it stays on public material as the safe default. A ruling on internal text to the paid key (0164 §0.8)
  comes to Jason as a clear brief when it's needed.
- **Urgent fixes for live harm** still honour 0066 and the privacy guardrails. No exception path skips them.

## Note (Jason, 2026-11-25): Piece 2 approved and pre-approved to publish

Piece 2's design (`handoffs/piece2-team.md`) approved with Q1 A, Q2 A, Q3 A, Q4 B, Q5 B. Its releases P2-1 to P2-5 are
pre-approved: each publishes once its staging checks pass, "as long as we can roll back if there are issues", with a
summary emailed after. The build session may switch on staging's runner switches. Over the holiday the session manager
makes judgement calls "based on the adr's and the outlined plan"; Tier 3 still goes to Jason, by email.

## Note (Jason with Gemini's review, 2026-11-25): how the Team's capacity grows

"Proceed with the build on staging under these rules."
1. **Tier 3 is detected by what a change or finding touches:** files, tables, endpoints, routes and protected areas
   (money, major data, public addresses, 0066, privacy, mission, deadlocks). Word lists are only a secondary flag for a
   person to check, never an escalation by themselves.
2. **The decision tree's approval is tied to a fingerprint of its rules** (tiers, protected areas, role permissions),
   not its wording: a wording fix keeps the approval, any rule change clears it and lowers the ceiling to Planning.
3. **Stages open in order, each on evidence the Founder reviews:**
   - **Building:** Planning's suggestions prove accurate, staging isolation holds, and every action is logged with Undo.
   - **Implementation:** Building's outputs pass their checks, the agents' permission check is active (never a test
     account, never Founder by default), and the holds on outside calls, payments and email stay intact.
   - **Confirmation and safe publish:** staging's checks and Piece 3's before-and-after check pass, only the low-risk
     kinds publish alone, and the daily summary [Replaced by 0184 §7 note] with Undo works end to end.
4. **Piece 3 blocks a change** when an advocate's view shows any of these after it:
   - an access or privacy leak, or lost access or errors on a valid view (0066 included);
   - a layout or phone regression (overlap, clipping, sideways scroll, broken controls or navigation, missing primary
     content or buttons);
   - missing data or broken core flows;
   - out-of-scope drift without a reason.

## Note (Jason, 2026-11-25): Piece 3's decisions

On `handoffs/piece3-check.md`'s four briefs, reviewed with Gemini: "DB1 A, DB2 A, DB3 A, DB4 A, Staff Views yes ... Lock
these in for Piece 3."
- **DB1:** "before" is staging just before the change, never live.
- **DB2:** a block withdraws the release itself and puts the failure in the Work queue.
- **DB3:** data fixes stay in the daily batch at first; a row limit comes later, Jason's choice.
- **DB4:** the check's GitHub Actions minutes have a daily budget; once it's spent, releases wait for the batch.
- **Staff Views:** an advocate bound to the staff test logins checks admin pages.
- **Note to DB1 (the CEO, 2026-12-02 ~13:30 UTC, on Jason's "fix the bottleneck"; W3 in
  `handoffs/adr-manager/delay-2026-12-02.md`):** once the 2026-12-02 note's order 2 is live, when nothing has published
  since the last release's after look, that after look is "staging just before the change" for the same pages and is
  reused as the before look. "Before" stays staging, never live; the check is unchanged.

Piece 3's releases are not pre-approved: each goes out through the daily batch (rule 1). Jason presses staging's three
switches himself. Step 1 (Keep staging caught up) finishes its fresh copy before steps 2 and 3.

## Note (Jason with Gemini's review, 2026-11-25): Tier 2 publishes on its own once Piece 3 is live; amends rule 2

Jason chose A: "only Tier 3 stops for a Decision Brief". Once Piece 3's before-and-after check is live:
- **Tier 2** publishes after staging's checks and the before-and-after check pass, as the low-risk kinds already do. It
  appears in the daily summary [Replaced by 0184 §7 note] with Undo and Roll back. Rule 2's "everything else still requires my approval" now means
  Tier 3 only.
- **Tier 3** always stops for a Decision Brief.
- **Until Piece 3 is live, rule 1 holds:** the daily batch.

Jason's own touchpoints are "+" for new work, Tier 3 briefs, and Undo or Roll back.

**What each ceiling unlocks, for when he raises it** (his Planning limit stands until then):
- **Building:** the Project Manager moves tickets by itself and takes the ones the audit raised. A ticket a person entered still
  waits for "Give it to the Team".
- **Implementation:** the Architect's build brief goes straight to a build session, which builds, tests and sends the release
  to staging's checks.
- **Confirmation:** Tier 1 and Tier 2 publish on their own after the before-and-after check.

The decision tree's fingerprint covers rules only, so a wording fix never clears the approval.

## Note (Jason, 2026-11-25): Piece 3's last two briefs

"A: A, B: B".
- **A:** a Publish of staging's own work isn't before-and-after checked. It stays under the daily batch, and is
  revisited before Jason raises agents to Confirmation.
- **B:** 0066 is proved by a locked, staging-only read of places live already holds, hashes only. No fake test
  landmark is added.
- **Also recorded (the session manager's call, from this decision's "safe additive"):** an add-only migration counts as
  safe additive. That's CREATE TABLE IF NOT EXISTS, or a guarded ADD COLUMN or INDEX. Any UPDATE, DELETE, DROP, MODIFY
  or RENAME stays Tier 3.

## Note (Jason, 2026-11-26): agents work on the backend first

Jason: "How can we get the agents active working on this without them pushing live file, except for the backend, so I
can see them work before we point them on the front end." And: "Admin does count for backend".
- **Backend** is the admin (every `/admin/` page), the site's internal code and the workers, where a change reaches
  no public page. **Front end** is any page a visitor, member or business sees. `tools/page-audit/reach.py` decides it
  from the live mirror.
- **The fence (P3-6):** when Jason raises agents to Implementation, a ticket whose change stays in the backend goes
  to a build session. One that reaches a public page stops at its build brief and waits for him. It's a setting on the
  Team page, "Backend only" or "Everywhere", that only the Founder changes, and it ships set to "Backend only". It's
  part of the decision tree's rules, so changing it clears the tree's approval.
- Rule 1 still holds: agents' backend releases wait for the batch until Piece 3 is live. Tier 3 is unchanged.
- The order stays the same: the batch (P3-4 brings Undo and the spending limit), then the decision tree's approval,
  then Building, then Implementation behind the fence.
- **Backend releases go live without the batch** (Jason, 2026-11-26: "Let the backen release go live. Thats what I will
  evaluate as seeing their work."):
  - Under Backend only, an agent's backend release publishes on its own once staging's checks and the before-and-after
    check pass, with Undo and Roll back in the daily summary [Replaced by 0184 §7 note]. This replaces the line above that sends them through the
    batch.
  - Front-end tickets still stop at the brief, and Tier 3 still stops for a Decision Brief.
  - Raising the ceiling stays Jason's own press on the Team page (approve the decision tree, then Implementation).
- **The decision tree approved in chat** (Jason, 2026-11-26, about 03:30 UTC: "Approve tree", after reading
  `decision-tree.md` drawn from the live code at Sync 02:36 UTC). The approval that counts is his press of
  **Approve the decision tree** on the Team page with his Founder login, which ties it to the rules' fingerprint. No
  release in flight changes those rules.

## Note (Jason, 2026-11-26, 18:30 UTC): the before-and-after check paused for four releases

After it blocked its own fix four times on staging's own changing data, Jason chose A: "A".
- **Paused for four releases only:** ba-proof-fixes, switch-readback, the staff-mail fix and R1. All four are admin
  only, and none is built by an agent.
- **Each still gets** staging's own checks and Roll back.
- **Fixed in the meantime:** the check's last noise sources (admin to-do links appearing, a known slow page timing out
  once).
- **It switches back on** before any agent-built release, and before R2.
- No agent release publishes while it's off: Releases::agentGate already waits for a person when the check is off.

**Note (Jason, 2026-11-27: "Yes, route their questions through you"):** the line above now reads through the CEO
session. A build session's question for Jason goes to the session manager for review, then to the CEO session, which
puts it to him in its chat in the same form (written for him and Gemini, never a pop-up). Sessions work silently in
their own chats (CLAUDE.md, "Work silently" and "Asking Jason").

## Note (Jason, 2026-11-28): rollout on passing checks; amends rule 1

Jason, 2026-11-28, through the CEO: "Rollout can be upon release passing its checks." A release goes live once its checks pass: no daily batch wait and no one-slot-a-day limit. Unchanged: a high-risk area's Tier 4 review, and data changes that take content off the site (`data_reason` migrations, e.g. F9), which still go in his daily batch until he says otherwise. The before-and-after check is unchanged.

## Note (Jason, 2026-11-28): the before-and-after check looks only where the release's code runs; amends rule 2

Jason: "if every release checks every unaffected page the really slows down the process… This is an obvious blockage with
an obvious misconfigured workflow, so it should have been adjusted by middle manage on diagnosis", and "The found issue should
be passed to the audit and the specific issue should be addressed in a subsequent work queue fix." Built by the session
manager for the IT Manager (11) on the CEO's order (#330: blocked twice on `/admin/people.php`'s overlap at 390, a page no
changed code runs):
- **Where it looks:** `reach.py` walks a functions file the release changes only from the callers of the functions it
  changes (closed over the file's own calls). A change to the file's top-level code, a class or a script reaches every page
  that loads it, as before. Pause-1a-3's pages expected to change went from 148 to 65, and people.php dropped out.
- **What blocks:** only what the release made worse on those pages. Layout, data and drift found on any other page go to
  `site-audit/results/beforeafter/audit.json` (the daily audit) as a Work-queue fix for the owning lane, never a block.
- **Never weakened:** the access rule still blocks on every page it looks at: an account's reach, another account's
  email, an error on a view that worked, and 0066's held names.
- Tests: `tools/piece3-tests/reach_test.py` (5 new checks) and `beforeafter.test.mjs` (its cases for unreached pages now
  expect the audit).
- **Note (Jason, 2026-12-03 ~21:50 UTC, through the CEO: "This damn before and after.... I've addressed it multiple times"; #408, R0):** any finding that isn't a regression on a page the release changes goes to the audit as a Work-queue fix and never blocks the release, except the access rule and 0066's held names, which block on every page (0179:82; the CEO's settlement of 2026-12-03, the "Never weakened" line above governing). The code fix is ticket #280.

## Note (Jason, 2026-11-28): the advocates leave the release path; amends rule 2

Jason: "The account advocates should also act like the audit, and independently operations vs attached to key deployment work." (1) The advocates come out of the release path: a release's before-and-after check is only the narrowed regression check (pages running the changed code, worse only; 0179's note of the same date). (2) The advocates run on their own schedule as an independent audit of the live site: each walks its own account type's paths (0180's appendix) at 1280 and 390, and each finding becomes a Work-queue ticket in the owning lane, its gate or harm named, in the daily audit and the daily report. (3) Advocates never block a release and no deployment session runs them; their tickets follow the normal tiers, a live harm escalating at once. Owners: IT Manager (11) and PM (8). The scheduled audit is the release line's build after the check change (batch-drafted).

## Note (Jason, 2026-11-28, 15:55 UTC): publish the moment the check passes

Jason: "Push to live should be done immediately, upon pass." The before-and-after check tells the site when its verdict is on main, and the site reads it and moves the release on then (a pass publishes), not at its next 10-minute run. It replaces the CEO's Tier 4 option (a) of 2026-11-27 (verdicts moved on by the job only). Never unchecked: only a pass on main publishes (`handoffs/publish-on-pass/README.md`).

## Note (Jason, 2026-12-02, ~13:10 UTC, through the CEO): fix the release bottleneck; agents work from the system

Jason: "Releases ... are critical to our success, and if we cant quickly plan, build, implement, and confirm releases we
are doomed... fix the bottleneck ... get back on track for fast and effective deployment and let's get our team in place
now, so they can start to do their jobs!" And: agents work from the system first; sessions only support issues.
The facts (git, Dec 1–2): 35–45 minutes inbox to Live per release (~22 to staging with the before look, ~13 for the
after look), strictly one at a time, 17 releases in ~11 h, 3 lost to `Releases::movedOnLive` (#351, #353, #355, ~1.5 h),
one release per agent step. The CEO's orders, in this order, each a release on its Work-queue ticket:
1. **Releases in parallel** (ticket "A passed after-look verdict isn't acted on"): several releases may be on staging at
   once, published in order; a file that moved on live is rebased or refused loudly, never silently. Top priority.
2. **Look only where it matters** (this decision's rule 2 and its notes of 2026-11-28): a release that changes no page
   (backend only, rules, migrations adding rows) skips the browser looks and goes live on its code tests; a release that
   touches pages gets the look at those pages only. Money, security, private data, access and 0066 checks are never skipped.
3. **Bundle:** one coherent release per feature, not per step. Agents 31–42 go as one release (wave 4).
4. **Agents do their jobs:** the Project Manager (8) takes and assigns the queue's tickets on the system; an agent's
   output enters the pipeline as a release on its ticket; a session is called only when an agent's work fails its checks.
   What blocks this, beyond `AGENTS_API_LIVE`, is logged as tickets.
5. **The agents' AI budget:** a Decision Brief to Jason (the agents' key in `.env`, `AGENTS_API_LIVE` with the $40 a
   month cap of 0180's correction "Separate each"); sent 2026-12-02 (#1757).
6. **One daily digest [Replaced by 0184 §7 note]** replaces per-release Live emails (what went live, what needs him); alarms stay immediate.
7. **The nightly Pre-flight** (stopped at 0 of 193 since Nov 29): find why and fix; say whether Jason presses Continue
   or Cancel.
8. **Measure:** releases per day and median inbox to Live, in the daily digest [Replaced by 0184 §7 note].

## Note (Jason, 2026-12-02, ~13:45 UTC, through the CEO): the team fixes data; replaces DB3's hold

Jason: "I am not the stop gap for things like this. The team member assigned to the task should be able to do their job,
so if listings are inaccurate or something needs correcting why are we limiting their ability to apply solutions that fix
the issues." It replaces DB3's "data fixes stay in the daily batch" and the 2026-11-28 notes' daily-batch holds:
1. **Data fixes** (UPDATE or DELETE with `data_reason`): no row limit and no wait for him. They publish on their checks,
   backed up first, with Undo, and are listed in the daily digest [Replaced by 0184 §7 note].
2. **High-risk territories** (0180 §4) go to their Tier 4 executive, not to him: money to the CFO (4), private data to the
   CIO (6), 0066 to its guard (25) with the existing access and 0066 code check. He sees only true Tier 5 (0180 §3).
   **Real money moving** (a refund, a real charge) goes to the CFO (4) by the decisions' rules (0178's note of
   2026-12-02 ~13:55 UTC); Jason only where no decision covers it.
3. **The decision tree's approval** (W10, his "B" of 2026-11-28): a rules release that only adds steps he already
   approved keeps the tree's approval; anything new still needs his press.

## Note (Jason, 2026-12-02, ~14:40 UTC, through the CEO): the queue is the only way work is managed

Jason: "fix this! The queue is our only way to manage the work we are doing." No session starts work that isn't a ticket
on the Work queue. A session found working off-queue stops and tickets that work first; the session manager enforces it.
Today one seed release puts all work in progress or ordered on the queue, each with its session and state; the Builder's
next build is "The Work queue shows what each session is doing, within a minute". Recorded in CLAUDE.md's top box and
0180's note of the same time.

## Note (Jason, 2026-12-03, ~00:45 UTC, through the CEO): approved releases advance within a minute

Jason: "10 minutes is to long for things already approved." It extends the note of 2026-11-28 15:55 ("Push to live should
be done immediately, upon pass") from the verdict to every step of an approved release: while one is in flight, the site
moves it on within a minute of each event (the verdict, the release-ping, a look's run starting or finishing), and the
10-minute run is only the fallback when nothing is in flight. Piece 3's one re-ask then a ticket is unchanged. Ticket:
"Approved releases advance within a minute: no 10-minute wait". The before-look reuse (DB1's note of 2026-12-02) still waits
for order 2, which isn't live.

**Note, 2026-12-03 (Jason, recorded by the CEO): instant inside, fast and polite outside.** Jason: "When it comes down to
time, I want things fast, instant, where possible. I understand that we dont want to tax or demand to much from outside
sources and API's but when it comes to running our system, I want things instant over waiting for a response. As for
outside services/api's I want them as fast as possible, without creating backlash or down time." Our own system (releases,
the queue, dispatch, reviews, checks) moves on events, not timers or cadences; an agent's judgement is asked at once.
Outside services are used as fast as they allow: within their limits, cached, batched, backed off on errors. CLAUDE.md R38.

**R38 note (2026-12-03, the ADR manager, under CLAUDE.md R38 and Jason's ruling of that date):** every fixed wait in this
decision acts on its event; the timer is only a fallback. `releases_tick`'s 10-minute run, `LATE_MINUTES` (60),
`GIVE_UP_MINUTES` (120) and `NOSTART_MINUTES` (3, note of 2026-12-03) are the fallbacks behind the verdict ping, the
release-ping and a look's run starting or finishing, each of which moves a release at once. The daily summary [Replaced by 0184 §7 note] and digest
are reports, not waits; alarms stay immediate (order 6). GitHub Actions' own pacing (DB4's minutes) is an outside service:
as fast as it allows.

**Note (Jason, 2026-12-03, on the approval matrix's gaps G1–G14 (queue move 78, through the CEO): 'refunds and credits should always be authorized by a real person. Suggestions from agents will be accepted or denied. Approved plans/agent reach: if agents can create plans, the tiers should keep them from making changes to their own roles, so if this is the case, then plans approved can change agents reach. I am fine with everything else outlined.') What it settles here (gaps G3, G6, G8).**
1. **Real money moving needs a real person** (0178's note of 2026-12-03: Jason authorizes every refund and credit;
   Finance may only request, queue move 79). It replaces "real money moving goes to the CFO" in the In force line and the ~13:45 note (2).
2. **Rule 3's "refunds above the threshold" is closed:** no threshold applies; 0178 governs every refund.
3. **Nations' land (0066):** the access and 0066 code check blocks, and the Editor confirms the authorization line (R33).
   It replaces "0066 to its guard (25)" in the ~13:45 note (2); role 25 stays a background auditor (0180's correction).
The whole table: `handoffs/approval-matrix/matrix-2026-12-03.md` (approved, locked, changed only by a plan).

## Note (Jason, 2026-12-11): the release check blocks on cause, not on the page; a resend takes a fast path; amends the note of 2026-11-28

Jason, 2026-12-11: "should the recheck not just confirm the specific issue has been resolved and if so expedite the
release?" and "I've asked for the before and after check to change, but it has not changed". His words of 2026-11-28
stand: "The found issue should be passed to the audit and the specific issue should be addressed in a subsequent work
queue fix." The case: release #528 was withdrawn at 13:53 UTC for the colour `#3f6212`, which #526 introduced and #528
only drew for the first time; its resend #529 reran both before looks and the after look (13:55 to 14:21). Built on the
CEO's order, ticket #1123:
- **Cause, not page.** A finding blocks only when the release's own changed lines cause it: it is absent on the before
  looks, on a page its changed files draw, and nothing shows it older. What a finding leaves to trace it by (a colour, an
  emoji) is looked for in the lines the release adds (`reach.py`'s `diff` against the live mirror); found in the live
  source already and not in those lines, it is older or caused elsewhere, even on a reached page
  (`beforeafter.mjs` `causeOf`). Such a finding goes to `site-audit/results/beforeafter/audit.json` with its cause, and
  the site opens one Work-queue ticket for it in its owner's lane, the same finding on the same page never twice
  (`BeforeAfter::auditTickets`, key `ba-audit:`). Never a block; the release's log says so.
- **Never weakened:** access (an account's reach, another account's email, an error on a view that worked), 0066's held
  names and the ticket's Done-when checks block on every page, whatever the cause.
- **The resend fast path.** A release that replaces one the release check withdrew (named in its `release.json`'s
  `replaces`, or carrying the same Work ticket) reuses that release's before look when staging hasn't changed since (no
  other release staged or published, no fresh copy), the look is under 20 hours old (its artifact is kept a day) and the
  resend changes no file the withdrawn one didn't (`BeforeAfter::reusable`). No before run: it goes on staging, and the
  after run rechecks the rule that withdrew the first release and the pages the resend's changed files reach, on the
  first release's before looks (`beforeafter.yml`'s `reuse`; `fastPath`). What withdrew it must read resolved; a view not
  looked at again leaves it incomplete, never a pass. Anything else gets the full check.
- **The release check, not the advocates' look** (0180's note of 2026-11-28): the check is recorded on a release as
  "Release check (before and after)" (its earlier name is still read on older records), and its lines say "the release
  check". The advocates' audit runs on its own schedule (the daily site checks, `site-checks.yml`, and `team_audit_tick`),
  raises tickets and never blocks a release.
- Tests: `tools/piece3-tests/cause.test.mjs` (18) and `resend-fast.php` (17).

## Note (the ADR manager, 2026-12-12, on Jason's "yes" of that day, #1126): rule 2's check is replaced by 0183 §2

**Replaced by 0183 §2 (2026-12-12):** rule 2's before-and-after check, as amended by the notes of 2026-11-26 and 2026-11-28
above, becomes two checks with a code-checked gate each (Jason, #1126 moves 10354–10356). The **BEFORE check** on staging
records what was and what should be, saves the expectations, checks the release against its ticket (in-scope files only;
the staging Done-when checks) and runs the harm checks; a pass publishes. The **AFTER audit** runs on live at once against
the saved expectations, with the live-only checks on their events; it triggers the daily audit, and only its pass sets
Done. Kept from this decision: publish on pass, look only where the release's code runs, the access rule and 0066's held
names blocking on every page, the advocates outside the release path. The notes above stay as the history.
