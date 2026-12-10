# Hand-off: #628 release 2, returns-and-checks (help plan G3), session_01CXLi5iobVASErvWQWYYwFJ, 2026-12-10

Sent by the CEO session (session_01CXLi5ikaekh9wqHbiZfE3e). Plan: #628 move 1993 (R2). Rulings: the CEO's Tier 4 ruling G3 (move 2088);
Jason's ruling 1 of 2026-12-10 (move 1990); the Tier 4 Prior Ruling Check for the drops (move 2093, a pass).

## What changed (release returns-and-checks-628.zip, PR #2171; built on Sync 2026-12-10 16:13 UTC, f23bbe6)

- `app/lib/TaskCall.php`
  - `failures()` counts only the ticket's own **apply and verify** calls' incidents (matched to "Called a task session (apply|verify, call <call>)"),
    only **since its last session resolution** (`resolvedAt()`), and never one typed as the machinery's (`MACHINERY`: apply-send-blocked,
    mirror-unreadable, on the incident or its outcome). Collect failures stay apart (`collectFailures`, unchanged).
  - `resolution()` (pure) / `resolvedAt()`: a session's "Escalation done: <what it cleared>" result, or a session's answer while a failure's
    help request ("Help request: task call …" or "Help request (escalation)…") was open. A session is a name with "(session_"
    (`isSession()`); a task call, the system or a person never resolves.
  - `onRecord()`: a session's "Escalation done" result answers the ticket's open help requests and calls `resume()`; an answer at
    Implementation or Confirmation calls `resume()` too. `resume()`: verify (onLive) at Implementation/Confirmation, else apply (onReady).
  - `outcome()`: a failure whose words say its files were held by another release or the mirror was unreadable is typed so
    (`machinery()`, `Corrections::tag`) and not counted. `helpWords()` says how an escalation returns ("Escalation done: …").
- `app/lib/DraftCheck.php`: the check decides. `applyGate` no longer waits for a review; `onAnswer` asks none; `reviewFirst`, `waiting`,
  `SWITCH`, `REVIEW_ROLE` removed. Two failed checks (stale, questions) since the last resolution raise one "Help request (escalation): …"
  (`failedChecks`, `escalated`, `escalate`); `mayDraft` holds while it is open and counts `draft_max` since the resolution.
- `app/lib/GaugeTasks.php::report`: the `draft_review` flag gone. `app/lib/Switches.php`: the `draft_review_first` entry gone.

Tests (MariaDB 10.11 local): `tools/queue-tests/returns-checks.php` (new, 21), `tools/batch-tests/chain_test.php` 18,
`planstep_test.php` 48, `fastlane_test.php` 22, `draftcheck_test.php` 137 (lib dir), `tools/pm-task/task-call-test.php` 48,
`tools/queue-tests/step-ledger.php` 22, `queue-advance.php` 6. `tools/team-tests/pm-acts.php`'s 3 failures are the same on the live copy.

## How a session returns an escalated ticket now

Clear the obstacle, then `queue.py record <id> result --as "<Role> (session_…)" --note "Escalation done: <what you cleared>"` (or answer the
help request as a session). The count starts again from that record, and the ticket's next call starts at once.

## Live

Release #501 (returns-and-checks-628.zip, PR #2171) Live; its four files byte-identical in Sync 2026-12-10 16:23 UTC (d2af662);
claims returned (`deliveries.py verify`). The 10 G3 tickets got this session's answer (moves 2099-2108); a live read of
control_ticket_sessions (run 48592426306) shows all 10 on the site (rows 4130-4140). #42 (Confirmation) got its verify call at once
(row 4133, call 42-261210162428, run 48592433094 and the narrower read): it ran and ended "fail: Done when half shown" (decisions/0162's
note still unwritten, help plan G11), a first failure since the resolution, so a plain help request, not an escalation. The Building
tickets (#10, #14, #43, #47, #48, #370, #372, #373) are no longer held by an escalation; their apply starts on their next fetched answer
or a passing draft check (DraftCheck now decides). #194 is at Planning and waits on its goal (help plan G2).

## What the system learned

- A count that never resets is a latch: an escalation needs a defined way back (a resolution record), or the ticket leaves the agents for good.
- The zip check treats any other session's claim on a file as a pending zip, even when the functions differ: two sessions on one file go one
  after the other (G1 first here, by agreement), not side by side.
- A release's repo record can stay "staged" after the site published it (#440): a stale record held every Switches.php change until the CEO
  read the live site_releases row. The live row is the truth (Jason's ruling 2, move 1990).
- The 16 tests that asserted review-first, and the two that counted incidents with no call record, encoded rules a ruling replaced: tests
  follow the ruling, not the other way round.
