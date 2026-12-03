# #200 release 2: plan (Builder session_01CXLi5kntsJMoy7fLgSSyhy, 2026-12-03)

Scope: `plan-2026-12-03.md` Releases item 2, as changed by #200's moves 162, 171, 181–182 and 216. Built on Sync
`9edb045` (16:57 UTC). Removed by Jason's R4 ruling (move 181): any check for chat text after a turn; not built.

## What's already set (cited; not rebuilt)

- Ticket claims: `control_gauge_tasks.session` / `session_at` (QueueDispatch::takeBySession); records in
  `control_ticket_sessions` (QueueDispatch::record, RECORD_KINDS); `free` move clears the session (GaugeTasks::fromGit).
- The drain: `queue_drain_tick` every 10 min, live only (Scheduler::JOBS, NOT_ON_STAGING); `CADENCE_MIN` 60 (0180 §7).
- The session manager hears from the site through build-requests.json (`AuditClock::dispatch('gauge-requests')`).
- Incidents today: "Incident:" result records (plan-2026-12-03.md, Incidents; ReleaseWatch writes them).
- #189's auto-approval is live (design-autoapprove.zip, move 114): DesignGate approves for the PM when the last named role
  passes, on a review or unname record.
- Preflight 'github' reads each token's expiry from GitHub's header and goes red at 14 days (Preflight.php ~1035).
  Preflight re-runs itself within 15 min of a .env change (`preflight_tick`, move 212).
- The Founder is emailed through the site's own email by FounderMail (Notify, `founder.*` kinds, once per key, never
  from staging; R19).
- live-read.mjs's `PAGES` and live-read.yml's `read` options.

## What it builds

1. **Session silence** (QueueDispatch::silent, run by the drain and on each applied move, R38): a ticket at Planning or
   Building with a session whose last sign of work on it (its newest record or move on that ticket, else `session_at`)
   is older than `SILENT_MINUTES`, and no release in flight for it (`rel` empty), goes back to the queue once: the
   session is cleared (the PM stays owner), an `end` record says why, an `incident` record (rule R6, the session, the
   ticket, the evidence: its last sign's time) is written, and the session manager is told through build-requests.json
   (`silent` list, `AuditClock::dispatch('gauge-requests')` at once).
2. **Spend on the ticket**: `queue.py record <id> end --context <k> --cost <usd>` carries `context_k` and `cost_usd`;
   kept on the record (two columns added in code, as QueueDispatch::ensure does); `QueueDispatch::spend()` totals them
   and the ticket's "Sessions on it" heading shows "$x over n hand-offs, peak context yk".
3. **`incident` record kind** in queue.py `RECORDS` and `QueueDispatch::RECORD_KINDS` ("recorded an incident"): body
   `Rule · who (session or release) · evidence link · action`; `QueueDispatch::incident()` writes one (rule and who kept
   in their own columns), and `incidents($pdo, rule|who)` gives the per-rule and per-session history; each incident's
   History line says its count ("R6's 3rd; this session's 1st"). ReleaseWatch's "Incident:" results become this kind.
4. **Preflight GitHub tokens** (move 162): one constant `TOKEN_WARN_DAYS = 30` for both tokens; within it the line is
   amber (a warning, not red), and FounderMail::tokenExpiry emails Jason once per token and expiry date ("founder.message"
   kind; the fine-grained tokens link, R21). A token GitHub refuses, or one already expired, stays red.
5. **DesignGate** (move 171): the site's approval also waits for the ADR check (no unanswered ADR-manager question,
   AdrCheck::waiting) and the tests; and it is tried on every event that can complete it (a review, an unname, an ADR
   answer, a tests record), not only on a review.
6. **live-read** (move 216): `preflight: () => ['/admin/config/preflight']`, and `preflight` in live-read.yml's options.
7. faq.md entries (R16) for 1–5, from a visitor's (staff) view.

## The ADR manager's answers (2026-12-03 ~19:51 UTC)

- O-a: open as suggested; built with the set value, `SILENT_MINUTES = 720` (Jason's 12-hour stall, 0180's note of
  2026-12-02). A shorter value is "Suggest a change to 0180's note of 2026-12-02", the PM's call at Tier 3.
- O-b: set, as the first option ("Tests: … passed" result; none needed when Done when names no tests).
- O-c: confirmed, R6.
- UI/UX manager: pass (move 234); its suggestion taken: the badge reads "Hand-off rule broken", the rule's code in its title.
- Split by the CEO (19:58): live-read's queue export and preflight read shipped on their own (PR #1940).

## Open, as first asked (kept for the record)

- **O-a, the silence threshold.** No decision sets it. Suggest `SILENT_MINUTES = 120`, the same as 0179's
  `GIVE_UP_MINUTES` ("nothing heard for 2 hours"); a Builder waiting on purpose (staging is one release at a time) writes
  a record ("waiting on #201") which counts as a sign of work.
- **O-b, "the tests" in move 171.** No test result is recorded on a ticket at Planning today. Suggest: a `result`
  record from the ticket's session starting "Tests:" and saying "pass" (as #189's outcome did), or none required when
  the ticket names no tests (Done when has no "test"). Alternative: drop "tests" from the condition (tests run at
  release in the before-and-after check and Done-when checks, which already block).
- **O-c, the incident rule for silence:** R6 ("hands off only at a handoff point") is the rule broken. Confirm.

## Tests (MariaDB bench, live sync-app + this build)

Silence returns a claim once (not twice; not with a release in flight; not under the threshold; a newer record resets
it); a hand-off move records spend and the total shows; an incident writes one record with its evidence and counts per
rule and session; queue.py accepts `incident` and `--context/--cost`; Preflight: 31 days ok, 29 days amber + one email,
the same expiry never emailed twice, expired red; DesignGate: not approved while the ADR question is open, approved on
its answer; live-read lists the preflight read.
