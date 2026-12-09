# The batch stall of Dec 4–9 and what follows from it: for the ADR manager's check

Discussion between Jason and the CEO session, 2026-12-09. **Status: for the ADR manager's check (R3, R20).** Nothing
here is decided or built except item 1, which Jason approved and is in release #440. For each item the ADR manager answers
"already set: <source>" or "open: <what>", and the tier that decides it.

## What happened (evidence)

- The Team's runner submitted 22 batch drafts between 2026-12-04 16:48 and 2026-12-05 08:00 UTC (`ai_batches` rows 1–22,
  tickets 3–374). Every one was accepted by Claude (each has a `batch_id`; about $0.45 charged).
- Every check on them by `batch_tick` failed with `could not look at the batch: Couldn't reach Claude (getaddrinfo()
  thread failed to start)`. The server could not start the resolver thread, so no request left it. After three hours each
  batch was marked `failed` for good (`BatchRun::late()` → `timeout()`), with no retry, no alarm and no Pulse case.
- With no answers to apply, no task call ran after 2026-12-04 23:00 UTC; no release after #439 (2026-12-04 23:58 UTC).
  Found on 2026-12-09 by reading `ai_batches` through `live-read.yml` (read-only), not by any alarm.
- Not the Claude Max usage: batches use the site's API key and API credit; the sends succeeded and were charged.
- Cause of the thread failure: **not proven.** Leading explanation: the account's process/thread limit on shared hosting
  (46 automatic cron jobs, each its own PHP process, several every minute). Bluehost's cPanel on this plan shows no
  Resource Usage history; the error log and suEXEC log don't cover cron PHP. Today's pre-flight (09:16 UTC) didn't hold
  Anthropic, so the site likely reaches Claude now. Release #440 re-checks the same 22 batches from the same job: success
  means a temporary episode, the same error means it reproduces inside `batch_tick`.

## Correction, 14:30 UTC: the root cause is a code bug

Release #440 went live at 14:02 UTC and `batch_tick` re-checked the 22 batches at 14:17. It **reached Claude** (no
`getaddrinfo` error today) and fetched the answers, but every save failed: `the answers could not be saved to main: Not a
batch answer path.` Site batches are named `site:draft-<n>`; `BatchRun` saves answers to
`research/ai-results/<name>/…`, and `DocsRepo::saveAnswer` (DocsRepo.php:169) refuses the colon. Row 1 failed the same
way on 2026-12-04, before the network errors began. So every site batch since 0182's release 1 could never be saved,
whatever the network did; the Dec 4–5 `getaddrinfo` failures were real but secondary. `BatchRun::late()` counts from
`created_at`, so a re-sent old row ends at its first problem. Fix in progress under move 1158 (Jason approved items 1–6):
a safe folder name, `late()` not ending a re-sent row, and the 22 rows put back once more. Item 6 (the scheduler) stays
on the list as prevention, but is no longer the likeliest cause of this stall.

## The list

1. **Collect the 22 paid answers, with task calls held** (approved by Jason 2026-12-09; queue move 1158; release #440).
   Registers `pm_task_calls` (`TaskCall::SWITCH`, never registered, so task calls couldn't be switched off) Off on
   System Configuration → Switches, and puts `ai_batches` rows 1–22 back to `sent` (backed up, Restore available). The
   Team's runner is Off (Jason, 2026-12-09 06:47). Answers are stored; nothing applies them until Jason turns task calls on.
   Set: decisions/0182 (release 1 batch, release 2 task calls), R11 data fixes, R5 data fixes with Undo.

2. **The batch path reports through `ServiceHealth`.** `BatchRun::http()` calls Claude with its own curl and never tells
   `ServiceHealth`, so 22 failures opened no issue. Proposed: `failed()`/`answered()` around every batch call; a
   reach failure is a back-off (10 minutes, doubling to 6 hours), never a permanent `failed`; a batch past its window
   alarms and opens a ticket instead of failing silently.
   Set: `ServiceHealth.php` (Jason 2026-11-14: identify, stop, ask for help), decisions/0164 §6.1, 0171 §7's note, 0182
   Settled 7 (accuracy). Open: whether `late()` should ever end a batch that Claude still holds (results kept 29 days).
   **Added (Jason, 2026-12-09): collect before draft, check before apply, review first.** The 22 drafts of Dec 4–5 were
   all "I can't draft this: I can't see the repository" (the draft step sent only the ticket's text). So:
   (a) **Collect:** the batch draft carries the ticket's files from the live mirror (each fingerprinted) and the rules
   that apply; a ticket with an empty Brief or no Done when isn't drafted, it goes back to the PM to fill first.
   (b) **Check before apply** (site code, $0, no Claude): a real draft in the fixed format (plan, files, changes); the
   ticket unchanged and still open at its stage; every touched file unchanged since its fingerprint; within scope, a
   sensible size, a high-risk territory routed to its Tier 4 review; budget room. Each result is recorded on the ticket:
   pass → apply; questions → the PM fills the ticket and redrafts; stale → redraft by batch; high-risk → Tier 4;
   no budget → "Waiting on: budget".
   (c) **Review first, on:** a passing draft waits for **the CEO's** review before its apply session starts, and is
   listed in the PM's short status report. The reviewer is the CEO role (the CEO session while one is open), not Jason;
   Jason hears only what the CEO escalates as Tier 5. Jason turns review-first off when the system runs cleanly.

3. **Claude is monitored like every outside service** (Jason 2026-12-09: "every call and usage must be logged,
   monitored, and reported"). Every Claude call (batch, AI Assist, guides, research) counted and reported; the board's
   "Claude (AI)" card fed by every call, not only the nightly test (today it says "not checked yet, no history").
   Set: `OutsideServices` (decisions/0152, 0173 §4), `AiClient` already uses `ServiceHealth`, R36 (every call counted).
   Open: what the card shows and its alarm thresholds.

4. **Bluehost is monitored like any outside service** (Jason 2026-12-09). A worker reads the account's resource usage
   (processes, memory, limit hits) through `CPanel.php` inside an existing job, $0; keeps each reading; trips an alarm and
   opens a ticket on a limit hit; shows on the Bluehost card, the board and the pre-flight. First step: one test call to
   see whether the host serves cPanel's resource-usage API on this plan. If not, record the site's own symptoms (failed
   outside calls, jobs late or overlapping).
   Set: `OutsideServices` 'bluehost' card, `CPanel.php` and R35 (cPanel through its API). Open: no worker exists.

5. **A red pre-flight line opens a Work-queue ticket, not a Pulse case.** One ticket per line (updated while open,
   closed when the line passes). Pulse keeps only a step a person must do, routed by tier (R20; Jason only for a Tier 5
   ruling, a `.env` secret or what cPanel's API can't do, R35), linked from the ticket.
   Set today: `Preflight.php` header ("red lines are one Pulse case"), decisions/0163 §10's note; the Work queue is the
   only development lane (CLAUDE.md, Jason 2026-11-28, 2026-12-02); R22 (Pulse). **Suggest a change to decisions/0163
   §10's note.** The same question applies to other Pulse cases that are really development work.
   **Extended (Jason, 2026-12-09): alarm notices follow the same route.** Today every alarm emails Jason (e.g. "Releases
   (job): Down / Recovered" several times a day since Dec 7; Bluehost and the scheduler Down/Recovered together on Dec 8;
   QuickBooks today), against 0182 Settled 6 (Jason gets only Tier 5 briefs, live-harm alerts and the daily digest). An
   alarm that recovers by itself is logged and counted in the digest only; one that stays down or keeps flapping opens
   (or updates) one ticket for the owning role, by tier, in its inbox; Jason is emailed only for live harm or a Tier 5
   ruling. The digest shows open and unhandled alarm tickets. While the Team is paused they wait in the roles' inboxes
   and are worked when the agents are switched back on; one ticket per alarm (a count, never a stream), closed by itself
   when the alarm clears, so a backlog never floods the queue.

6. **One scheduler dispatcher instead of 46 cron lines** (Jason 2026-12-09). Three cron lines, each with its own lock:
   - **Fast**, every minute: triggered work first (something waiting: a batch due its check, a release, a queue move, a
     mail), then critical jobs (control watch, batch look, queue drain, release/sync watch, Founder mail).
   - **Routine**, every 15 minutes: digests, reminders, photos, moments, guides.
   - **Heavy**, nightly in a quiet window (about 1–5 AM Arizona), one job after another: staging's nightly pass, audits,
     rebuilds.
   Within a class, the fastest jobs first (each job's measured average), with ageing so nothing starves. Each run has a
   budget (about 50 of 60 seconds); what doesn't fit moves to the next run. Outside calls get short timeouts (about 15
   seconds, not 120). A job that fails or overruns twice is set aside with back-off, and an alarm plus a ticket are
   raised at once. A job that crashes the process is recorded and set aside next run. Jobs that wait on outside services
   can run in a child process with a hard kill timer. The 60-second cadence stays (Jason asked about 180: idle runs cost
   milliseconds, load came from many processes at once, and the batch back-off and the 5-minute backstop need short
   ticks; 120 is the fallback if limits stay tight).
   Set: `Scheduler::JOBS` (56 jobs) and `AUTO` (46), cron lines set through cPanel (R35), `flock` already used, R38
   (events first, polite to outside services), 0182 Settled 1 (5-minute backstop). **Suggest a change to R35 /
   `Scheduler`.** A routine job that an event can trigger moves to the event (R38).

7. **Smaller findings, each for its own ticket:**
   - A ticket's stored "Still missing…" line isn't recomputed when the gap is filled (already ticketed, move 1123).
   - A job every 16 minutes last ran 6 days ago (likely `founder_mail_tick`, the email to Jason: to confirm); the
     Team's daily audit (`team_audit_tick`) has never run.
   - Work-queue card: "355 taken" with no activity for four days suggests stale claims aren't being cleared (the sweep
     of #438 covers sessions; check it covers the agents' own claims).
   - `public_html/website_b4762934/` and `public_html/website_b8a47050/` are outside the site's layout (R13) and probed
     by bots: identify and remove if unused.
   - Pre-flight holds today: the vector index (Supabase), and scheduled jobs.

8. **Priorities and statuses that tell the truth** (Jason, 2026-12-09: "refresh the priorities and statuses"). Today
   (`GaugeTasks.php`): types Work, Audit, Resolution; stages Planning → Building → Implementation → Confirmation (Audit:
   Found → Diagnosing → Confirmed; Resolution: Brief → Waiting for you → Decided; any: On hold); a computed status
   withdrawn, done, fixing, late (past due, or no due date and older than 24 h), taken (an owner is set, not activity),
   open, waiting; priority 1–3 or unset (sorted 4th); the Team picks by priority, then newest first
   (`TeamRunner::order`), ignoring due dates. Hence "355 taken" and "97 late" on the card that don't mean what they say.
   **Part 1 (behaviour, first, after items 1–3):** "Working" only while there's activity (stale claims cleared);
   "Waiting on…" naming what (approval, design, a batch answer, Jason); late and stalled as flags, not a status;
   priority levels **Critical** (live harm, money, site down: starts at once by event, stalled after 1 h, Jason told),
   **Urgent** (today, 4 h), **Due** (by date, overdue first), **Routine** (oldest first, rising as it waits); the PM sets
   a priority on every new ticket; **Special request** is a tag (who asked; defaults to Urgent), not a level.
   **Part 2 (later, if still wanted):** rename the stages and statuses on the pages (New, Ready, Working, Waiting on…,
   On hold, In review, Live, Done, Withdrawn).
   Set: decisions/0179 (Piece 2's types and stages, approved 2026-11-25), 0182 Settled 1 (stall times by priority),
   `TeamRunner::order`. **Suggest a change to decisions/0179** (the status words and the order of work).

9. **The system learns from corrections** (Jason, 2026-12-09). Today a correction's lesson stays in a record nothing reads,
   so the same errors recur (wrong roles, empty Briefs, no priority, stale claims, useless drafts).
   (1) Every correction made through the queue carries an error type from a fixed list (wrong role, empty Brief, no Done
   when, no priority, stale claim, bad draft, wrong stage; new types added as they appear) and the role or step that
   made it. (2) The Team's daily audit (`team_audit_tick`, which has never run: find why and fix it, moved here from item
   7) tallies them by type and by role or step. (3) The second correction of a type opens one ticket, "make this a check
   or rule", for the owning role by tier. (4) The fix goes into the PM's code or rules (a check, a gate, a mapping fix, a
   charter line, a rule in `rules.json`), never only a note; a rule change follows the tier and the rules fingerprint.
   (5) Corrections of that type are measured; one that returns reopens the ticket. (6) **The PM's status report is the
   gauge** (Jason: "a way to gauge what logic needs to be changed for the PM/agent to work better"): it shows the tally
   and trend by type and by role or step, which checks it blocked, which drafts failed and why, and names the PM or
   agent logic each pattern points to, so each report proposes its own logic changes (tickets, by tier) and the CEO's
   review shrinks until review-first can be turned off.
   Set: R0 (Jason 2026-12-03), the incident record format, `team_audit_tick`, `rules.json` (0182 release 4), the rules
   fingerprint (0182's note). New: typed corrections, the tally, repeat → ticket, the measure, the report as gauge.

10. **One organized queue: review, consolidate, retire** (Jason, 2026-12-09: "every one needs to be reviewed, slotted as
   under review and then once a new ticket consolidating like actions gets a new ticket issued in proper priority and the
   old tickets should be phased out and deleted once new ticket is complete"). The queue today: 558 tickets, 470 in
   Planning, 52 on hold, 275 marked P1, 63 with no owner, no goal grouping; discussions sit beside it.
   (1) **Under review:** every open ticket is marked Under review (a status from item 8), so agents stop working it while
   it's reviewed; tickets with a release in flight (Building with a release, Implementation), Resolutions waiting for
   Jason and anything Critical keep running.
   (2) **Review by batch:** the Batch API reads every ticket's words and history (about $3–5 for all) and proposes groups
   of like actions: each group a new consolidated ticket (goal, Done when, priority by item 8's levels, owner by tier,
   the old tickets it replaces); plus "already done (evidence)" and "no longer needed (why)".
   (3) **CEO review first**, then code applies it: the new tickets are issued in proper priority; each old ticket reads
   "Consolidated into #N" and leaves the active queue.
   (4) **Retire when done:** when the new ticket is confirmed done, its old tickets are retired. Kept as History rather
   than erased (R3, and item 9 learns from them), hidden from every list; Jason's ruling (2026-12-09): "Retire them, don't delete."
   (4b) **The agents' inboxes are cleared and restocked** (Jason, 2026-12-09): during the review each inbox keeps only
   the exempt tickets; old claims, open proposals and repeated asks on reviewed tickets are closed with their reason
   (e.g. #135's duplicate brief proposals). After review the consolidated tickets go into the right inbox (the
   area-to-role mapping corrected first: #159 and the like), at the right stage (Planning until goal, Done when and
   Brief are complete; Building only when ready), in item 8's order. Each agent's inbox count and top items appear in
   the PM's status report, so the restocking is checked before the Team works it.
   (5) **From then on:** Goal → project/discussion → ticket on the queue page; a new ticket must name its goal and pass a
   duplicate check (R3/R20: the ADR manager's check); a one-page map for Jason.
   Set: R3/R20 (every new ticket checked first), the Work queue as the only lane, withdraw with reason (queue.py),
   decisions/0179 (types and stages). Builds on items 8 and 9; runs after the agents' test passes.

**How these are built (Jason, 2026-12-09: "have batch API do the heavy lifting").** Already set in 0182 §2.1: drafting is
batch work, never a session's; a session only applies, tests and sends. So each item's code is drafted by a site batch
job from the files it touches (about $0.02–0.10 each, from the $50 API month), and a short builder session applies the
draft, runs the tests and sends the release. This starts once item 1 proves batch answers save; until then a builder
drafts and applies.

Evidence for items 4 and 6 (Jason's inbox, 2026-12-09): Bluehost and the scheduler Down/Recovered together on Dec 8;
"Releases (job)" flapping daily since Dec 7.

## Order proposed

1 (in progress) → 2 and 3 (stop silent failure) → 8 part 1 → 6 (remove the likeliest cause) → 4 (evidence from the host) → 5 → 7.
Release #440's result decides how urgent 6 is.

## Approvals (Jason, 2026-12-09)

- Items 1–6: "Yes build 1 - 6, wait for 7." Item 8: "Item 8 is approved to build" (both parts; part 2 only if still wanted
  after part 1). Item 7 waits for Jason.
- **Builder sessions, today only:** "I am authorizing you to be able to answer the requests for the builder session today
  and only for the anticipated outline of work we've started today." The CEO session (session_01CXLi5ikaekh9wqHbiZfE3e)
  may answer a builder's go-ahead (merge its PR, send its release, run its live read) on 2026-12-09 UTC, for items 1–6
  and 8 of this list only. Anything outside that outline, or after today, goes back to Jason.

## Item 7 folded (Jason, 2026-12-09)

- The stale "Still missing…" line (move 1123) folds into **item 8 part 1**: "Waiting on…" is computed live from the ticket,
  replacing the stored hold text.
- Today's pre-flight holds (the vector index / Supabase since Dec 3; scheduled jobs) fold into **item 5**: a red pre-flight
  line opens its own ticket.
- Done: FounderMail (release #448). Moved: the Team's daily audit (item 9); stale claims (items 8 and 10); alarm emails (item 5).
- **Item 7 now holds two small items, waiting for Jason's go:** identify and remove the unused `public_html/website_b4762934/`
  and `public_html/website_b8a47050/`; and let the site read new messages for Jason (releases/batch.json) within minutes
  instead of waiting for a session to regenerate gauges.json.

## Boundary (Jason, 2026-12-09): other sites on the account are not ours

m2servcore.com (public_html/website_b4762934) is a completely separate site on the same Bluehost account; so are the other
website_* folders. Item 7's folder retirement is withdrawn (move 1197); nothing was changed (the builder only listed them,
read-only, and stopped). Lesson: "outside the site's layout" never means "ours to tidy". Ticketed as a hard rule in code
(move 1198): sessions, agents and site code act only inside Traversence's own folders; any file action through the cPanel
connection refuses other paths. For a decision note: suggest a change to decisions/0069/0094 (folders) and R35 (cPanel).
Traversence's own folders on the account (from decisions 0069, 0094, 0165 and the server's own logs; the boundary in
move 1198 allows only these): `public_html/traversence/` (traversence.com: website/, app/), `public_html/traversence/trvgo/`
(trvgo.us, an addon domain inside it), `/home4/degraff1/staging.trvgo.us/` (the staging copy), and
`/home4/degraff1/traversence-private/` (private files outside the web root). Everything else is another site's.

## Speed (Jason, 2026-12-09: "go ahead with all four; cut out anything that waits; focus on speed and safety")

Under #628: (1) every step chains on its event (plan set → draft; answer → check → review request; approval → apply;
Live → verify), (2) the Team's backstop every 5 minutes as 0182 Settled 1 says (it was */24), (3) up to 3 collects per run
within the limits, (4) a fast lane for Critical tickets on the regular API (logged, inside the $40 AI cap). Safety unchanged:
review-first on, check before apply, Tier 4 gates, the folder boundary, lease locks.
Jason, 2026-12-09 22:40 UTC: "yes, regular API for fast quick work, otherwise batch it." Ticket drafts on the way to a
release use the regular Messages API (logged, inside the $40 AI cap, batch as the fallback near the cap); bulk and
non-urgent work (item 10's review, research) stays on the Batch API.
