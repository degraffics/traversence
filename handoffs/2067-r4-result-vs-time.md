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

## r4b (built, waiting on the files' other releases): the queue's late flag and the PM's work

Two small edits, applied to the newest live copies once those are Live (tested on the live copy with r4a over it):
- `QueueTruth::context` loads `ExpectedTime::all` into `QueueTruth::$expected`; `flags()` sets `late` to `ExpectedTime::words()` when
  past its expected time (a due date someone set still comes first, move 13476). GaugeTasks::queue (the panel, its "N late" and the
  on-time gauge, ControlGauges) carries it with no change of its own.
- `DecidingPm::work`'s `redo` reads `Overdue (#2067 r4): %The PM acts: its delivery is taken again%` like a self-withdrawal, so the kick
  finds the re-take (r4a's kick finds triage and deliver work; a re-take alone waits for the next run's triage.py).
- Waits on: `wq-true-735.zip` (#735, QueueTruth.php) and `brief-answer-2067.zip` (r2k, DecidingPm::work, GaugeTasks.php) Live;
  `parallel-pm-752.zip` is Live (release #682). Test: `tools/deciding-pm-tests/expected_2067b_db.php` 11/11 with r4b (4 fail without).

## What the system learned

- "Nothing happened" had no record: a ticket could sit with every check green because no check asked when its next step was due.
  Each open ticket now carries what is expected of it and by when, and the absence of a move is itself the event (R0: the code does the
  routine watching, the PM acts on it).
- A note that a ticket waits is not progress: counting it as activity would reset any clock. The overdue check names which records
  are no move, so "said once a day" refusals can't hide a stall.
- An escalation asked by a writer the answer path doesn't recognise is never routed (`TaskCall::openAsked` reads only task calls,
  sessions and pm-runs): the first test run showed "question is not open on it". Escalations are asked in the PM run's form.
- Three releases held the files this needed (QueueTruth.php by #735, DecidingPm.php and GaugeTasks.php by r2k and #752): the release
  was split so the part on free files went at once, and the rest waits on those claims' ends, never built on a copy that isn't live.
