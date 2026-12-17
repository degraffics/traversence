# #2067 r4: result vs time — every open ticket's expected time; overdue with no move kicks the PM (hand-off, 2026-12-17)

Ticket #2067 (Builder, session_01CXLi5hCzqbGGxh4YA6zzMU), expedited (Jason, move 16303). Rulings: Jason's moves 14102 ("the absence of
an expected change also triggers the PM") and 14104 ("result vs time") on #2035; his direction of 2026-12-17 (move 16154: no ticket sits
unattended). Already set and cited, not invented: decisions/0183's note of 2026-12-12, tables 2 and 3 (FlowMeasures::SEED, ESCALATED,
expected()); the design in `handoffs/2026-12-16-wq2035-build/README.md` "Next (3g)" item 2.

## r4a (Live): `expected-time-2067.zip`, release #688 — Live 13:26 UTC, byte-checked, Sync 296b63c (13:30 UTC); PR #2509 (ef4e63e) in main

- `app/lib/ExpectedTime.php` (new), table `control_ticket_expected` (one row per open ticket, made by `ensure()`):
  - **The expected time, set by the step that moved it.** A ticket's last move is its newest stage move, record (any kind but incident),
    claim, owner or level set, or team step; this check's own records and notes that only say a ticket waits (`NOT_A_MOVE`: Overdue,
    PM escalation, PM hold, "Question #N goes to", "answer call not started", PM join) are no move. Its next step comes from where it is
    (`plan()`, pure): no verdict -> its triage verdict; Do, not delivered -> a deliver run; delivered -> its release sent; Implementation ->
    Live and byte-checked; Confirmation -> its verify verdict; a session holding it -> its next move; an open question -> its answer;
    On hold / Under review / a watched condition -> table 3's Escalated time (a watched condition's own date when it names one, e.g.
    "Dec 31"); audit and resolution stages by their place. Its time = the move + that stage's minutes at its priority
    (`FlowMeasures::expected`: the measured norm once 5 are in, else the seed). A plan or call can set its own: a record
    `Expected (#2067 r4): <step> by YYYY-MM-DD HH:MM UTC`. A Tier 5 brief waiting on Jason: "no expected time" (the only stop, R20).
  - **Overdue is an event.** `check()` runs on the queue drain's backstop slot (`QueueDispatch::drain`, before `DecidingPm::resume`):
    past its time with no move -> recorded once (`Overdue (#2067 r4): <step> expected by <time> UTC (<source>), set by <who> at <time>;
    no move since. The PM acts: …`) and acted on: a triage or deliver run asked, a delivery re-taken, its verify started
    (`DecidingPm::liveVerify`), or escalated; the PM kicked once for all of them (`DecidingPm::kick`). Still no move a second span after
    the act: escalated once. An escalation is a question `PM escalation (#2067 r4): COO: …` (CTO for Implementation) asked as
    `ASKER` ("Project Manager (pm-run 0, …)", the form `TaskCall::openAsked` reads), routed at once by `DecidingPm::routeQuestion` (an
    answer call as that executive); one open at a time, re-routed if its call couldn't start. A move clears the overdue state.
  - `all()`, `state()` ('on time' | 'late' | 'none'), `words()`, `summary()` {open, on_time, late, none, escalated, late_ids} for the
    queue and the Report (#2090).
- `QueueRead::export` (queue-read.php): each ticket's `expected` {step, by, source, state, overdue_at, escalated_at} and the top-level
  `expected` summary: the live reading of the overdue count.
- Tools (main): `triage.py delivery()`: an Overdue record that says "its delivery is taken again", after the latest delivery and with no
  delivery end after it, is `again` (the same rule DecidingPm::work gets in r4b). FAQ 0120 (How the site works).
- Tests: `tools/deciding-pm-tests/expected_2067_db.php` 36/36 on MariaDB (stops at its first check on the live copy);
  `tools/pm-run/test_overdue_2067.py` 7; tools/pm-run 68 passed; every deciding-pm, queue and queue-dispatch test as on the live copy.

## r4a-2 (Live, live harm): escalations paced — `expected-time-2067-2.zip`, release #694 (Live 14:08 UTC), PR #2523

r4a's first overdue pass escalated every "escalate"-kind ticket at once: 88 pm-task answer calls (approve) 13:26-14:08 UTC against 19 runs
in the 86 minutes before (the CEO's live read, 13:51). Now: no escalation on a first overdue (said, the PM kicked: act `later`); escalation
only a span later with still no move, at most `ExpectedTime::ESC_PER_CHECK` (1) per drain, highest priority and longest overdue first;
re-routes share that budget. After 14:09: 0 approve calls. Test `expected_2067_db.php` 39/39 (4 fail on #688's copy).

## Reading it live: `live-read.yml` READ=expected (PR #2524)

queue-read.php's `expected` summary, printed between markers and as a "Result vs time" notice on the run (readable from a session through
the check-run annotations API: run -> check_suite_id -> check-runs -> annotations; artifacts and logs are out of a session's network).
14:09 UTC: 296 open, 222 on time, 74 late, 32 escalated; 14:19 the same; 14:40: 212 on time, 84 late, 15 escalated.

## r4b (Live): an overdue re-take is work for the PM — `expected-time-2067-3.zip`, release #697, PR #2530

`DecidingPm::work`'s `redo` reads `Overdue (#2067 r4): %The PM acts: its delivery is taken again%` (the same rule as triage.py), so the
kick finds it. Test `expected_2067b_db.php` 7/7 (2 fail without); every other deciding-pm test as on the live copy.

## r4b-2 (built, waits on #735's `wq-true-735.zip` Live): the queue's late flag

`QueueTruth::context` loads `ExpectedTime::all` into `QueueTruth::$expected`; `flags()` sets `late` to `ExpectedTime::words()` when past
its expected time (a due date someone set still first, move 13476); GaugeTasks::queue carries it to the panel and the on-time gauge.
Test `expected_2067c_db.php` (in main; fails until it ships). #735's own on-time count reads ExpectedTime::state already (its message).

## r4c (Live, release #701) and r4c-2 (Live, release #703): paced by class, re-triage first, every late ticket's condition

The CEO's pace decision (14:43 UTC, with the senior CEO): the first class (Jason's own: asked_by Jason/Founder or expedited; Critical;
Urgent) escalates up to `ESC_FIRST_PER_CHECK` = 3 per drain, Jason's own first; every other late ticket is triaged again first (act
`retriage`, at most once a day: `DecidingPm::work` counts it as triage work, `triage.py batches` gives it `retriage`: do, merge, close or
re-time), and only one still "do" and late escalates, 1 per drain. Each late ticket carries its condition (`control_ticket_expected.cond`):
"Delayed: waiting on …" or "Escalated to <role> at HH:MM UTC, due by <time>"; queue-read's `expected` gives `condition` and `act` per
ticket and `delayed`/`silent` counts. The Overdue record leads with its act (the 300-character History line had cut it). r4c-2: a watched
condition with no date has no expected time (Delayed, its event the reason), never escalated; with PR #2539 an answer that says not to plan
(#124 on hold by Jason's word, #135 watched on #107) is recorded once as the watched condition, never re-asked. pm-run's deliver job loads
the live schema into lv_main and tvh (PR #2537, live-read READ=schema). Tests: expected_2067_db.php 53/53, expected_2067b_db.php 7/7.

## #2090 rework (Live, release #702): the Report's two lines

"Past expected time" reads ExpectedTime's late count, each late ticket with its step, time and condition; "Needs Founder" counts the
Resolution briefs waiting for Jason from the tickets (and names those being written). `tools/report-tests/report-founder-late-2090.php` 9/9.

## Open: the late count isn't falling yet

The check now sees every stall; only PM runs (one at a time, or #752's parallel runs) and paced escalations clear them. Late: 84 (14:40),
88 (~17:05), 86 (~17:25: 302 open, 23 escalated, 60 delayed, 3 silent). r4b-2 (the queue's late flag) waits on #735's QueueTruth.php
(release #699 withdrawn; asked whether they re-send first). The pace is the COO's and CFO's call (ESC_PER_CHECK, parallel runs), reported
to the CEO, not changed here.

## What the system learned

- "Nothing happened" had no record: a ticket could sit with every check green because no check asked when its next step was due.
  Each open ticket now carries what is expected of it and by when, and the absence of a move is itself the event (R0: the code does the
  routine watching, the PM acts on it).
- A note that a ticket waits is not progress: counting it as activity would reset any clock. The overdue check names which records
  are no move, so "said once a day" refusals can't hide a stall.
- An escalation asked by a writer the answer path doesn't recognise is never routed (`TaskCall::openAsked` reads only task calls,
  sessions and pm-runs): the first test run showed "question is not open on it". Escalations are asked in the PM run's form.
- A check that turns a backlog into events turns it into calls: the first pass over 296 tickets escalated every one it could, and each
  escalation was an answer call. Anything that acts per ticket on a sweep needs a pace from the start, sized to what the lanes can take.
- Three releases held the files this needed (QueueTruth.php by #735, DecidingPm.php and GaugeTasks.php by r2k and #752): the release
  was split so the part on free files went at once, and the rest waits on those claims' ends, never built on a copy that isn't live.
