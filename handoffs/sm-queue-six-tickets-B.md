# sm-queue-six-tickets, Release B: the ticket-held place (design, for the builder)

Ticket: `sm-queue-six-tickets` (move 4743), also #407. Ruling: CTO moves 4747 (#407), 4750 (this ticket; the full text
with §6 amended) and 4758 (#407, the amendment). Jason's direction: move 4735. Order: Release A (PR #3184,
`sm-move-fail-no-ticket`) changes `app/lib/SupportRun.php` and goes first; B is built on the Sync after
"Delivery sm-move-fail-no-ticket-407: live" is on main (the 21:22 Sync's `alertMove` ~3347 already writes the thread
line and alarm and returns when the ticket exists, so A's code reads as live there; the builder still checks the
delivery line).

Designed by session_01CXLi5iVssXZ8PKJbAJJeyn (Builder); **revision 2** by session_01CXLi5jU1nWUmSWe7ueNZtx for Release
& QA's No-go (move 4817, on 9ac3a3a). Line numbers below are the live mirror's at `Sync: 2027-01-01 21:22 UTC`
(`degraffics/traverse-3way-sync` dbd5f2d); re-read them on the Sync the build starts from. **B stays one release**
(the ruling's §1–9 are one state model; splitting them leaves a holder with no way to let go); a fresh builder builds
B from this file.

### What revision 2 changes (move 4817)

- **Blocking, fixed:** a place is granted **only inside `inPlace`, after `aiHeld`**, at the moment a paid task is
  really sent. `freed()` never writes `run_place`: it picks a candidate with `nextInLine` and calls `startReady` on it;
  if the candidate's task is settled by code, held by the AI cap or private, no place is taken and the walk moves to
  the next one. `nextInLine` has a concrete SQL predicate (§5 below). The "first in line" rule no longer defers
  anyone to a head that can't run: a deferred ticket's task waits PLACE and `freed` walks the line at once, head
  first, down to it (§2, §5).
- Non-blocking (a)–(f) are answered in place: `stop_rule.php` dropped (Tests); Escalated/Pending with a Running task
  (§3, accepted by the ruling, bounded); callers inside a transaction named (§3); the §8 data step keyed on a marker
  (§8); how non-holders' code-settled tasks still run (§5); line numbers refreshed to the 21:22 Sync.

## Files

- `app/lib/SupportRun.php`: everything below except the hooks in SupportQueue.
- `app/lib/SupportQueue.php`: the column and its one-time state step in `ensureTaskColumns` (~201; the R34 pattern
  used for `visibility`, ~226: `information_schema` guard, `addOnly` ~195); `after()` (~1816) and `merge()` (~1080,
  after its commit ~1103) call `SupportRun::release`.
- `tools/support-step5-tests/run_place.php` (new, MariaDB, the `run_cap.php` harness: `$R::$sender`,
  `$R::$runnerState`, `$S::$adrSeam`, TV_TEST, no `capSeam`); `run_cap.php` and `build_place.php` updated where their
  words changed (they count tasks through `inFlight`; each now counts tickets through `placesHeld`: one task per
  ticket there, so most checks hold as they are).
- `app/ui/faq/…`: one entry, "How many support tickets are worked at once?" (6 tickets, each held start to finish; a
  freed place goes to the next in the queue's order; a system Alert doesn't wait for a place).
- `release.json`: `"ticket": "sm-queue-six-tickets"`, `data_reason` for §8, the map (`handoffs/sm-queue-six-tickets-map.json`).

## Code, by the ruling's sections

Names used below (all SupportRun, 21:22 Sync): `startTask` ~277, `sendSession` ~348 (PRIVATE_HOLD block ~352),
`waiting` ~579, `block` ~592, `noRunner` ~619, `sweep` ~652, `CODE_TRIED` ~665, `codeReady` ~686, `startReady` ~708,
`RUN_CAP`/`PLACE`/`AI_HELD` ~722-729, `inFlight` ~744, `inPlace` ~763, `holdAs` ~783, `aiHeld` ~796, `freed` ~817,
`handOff` ~880, `sendBuildJob` ~1530, `onBuildAnswer` ~1575, `LOST_CALL_MIN` ~1706, `PRIVATE_HOLD` ~2524,
`applyActions` ~3052, `alertMove` ~3347. SupportQueue: `addOnly` ~195, `ensureTaskColumns` ~201, `merge` ~1080,
`apply` ~1704, `after` ~1816; SupportSettle `close` ~158.

1. **The place** (§1). `support_tickets.run_place DATETIME NULL`, added in `ensureTaskColumns` (guarded, `addOnly`).
   `public static function placesHeld(PDO $pdo): int` = `SELECT COUNT(*) FROM support_tickets WHERE run_place IS NOT
   NULL AND status <> 'Closed' AND merged_into IS NULL AND NOT (category = 'Alert' AND channel = 'System')` (the
   system channel's stored value, `SupportQueue::CHANNELS` and `SupportIntake` ~623). `inFlight()` is kept as a report
   only (its header says so); `sweep`, `freed`, `startReady`'s `$untilFull` and `inPlace` test `placesHeld`.

2. **Taking one** (§2), in `inPlace`, in this order (the grant is the last step before `$start()`, never earlier):
   1. restricted ticket (`visibility <> 'staff'`): unchanged, `return $start()` before the lock; `sendSession` /
      `sendBuildJob` block it with PRIVATE_HOLD. **No place is ever granted to it, and `nextInLine` never picks it.**
   2. take the `tv-st-cap-` lock (as now).
   3. Alert ticket (`isAlert($ticket)`): `aiHeld` (R36), then `$start()`. No place, no count (move 4758).
   4. `aiHeld($pdo, action)` for every other ticket, holder or not: held → `holdAs(AI_HELD …)`, `return 'held: …'`.
      **Nothing is granted to an AI-held task** (the Batch budget holding builds can never fill the 6).
   5. ticket holds a place (`run_place` set): one paid task at a time: if another of its tasks `holdsWork` (below),
      `holdAs('Queued: waits for its ticket\'s task #N (one paid task at a time while it holds its place)')` and return;
      else `$start()`. Its tasks go in id order (startReady's `t.id` order).
   6. no place: if `placesHeld() >= cap()`: `holdAs(PLACE . ': 6 tickets are worked at once; it is ticket N of M in
      line …')`, `return 'in line'`.
   7. no place, a place free: it is granted only when this ticket is **freed's current pick** (`self::$pick ===
      ticket id`, set by `freed`'s walk, 5) or, outside the walk, `nextInLine($pdo) === ticket id`. Grant =
      `UPDATE support_tickets SET run_place = NOW() WHERE id = ? AND run_place IS NULL` (rowCount 1), one thread line
      "Holds one of the 6 places: its tasks run one at a time until it is Resolved, Closed, Escalated or Pending
      (support #407, move 4747).", then `$start()`. If `$start()` does not send (its own block: a refused packet, a
      refused call, no runner), that path's `parkIfIdle` (3) gives the place back in the same request.
   8. otherwise (a place is free but another ticket is first): `holdAs(PLACE …)`, release the lock, then `freed($pdo)`
      (outside the walk only; `$freeing` stops the nesting). The walk starts the head first and goes on down the line,
      so it reaches this ticket in the same request unless the places fill first: nobody waits on a head that can't
      run (the head of 7 is only ever a ticket `nextInLine` can pick, and a pick that doesn't take a place is passed).
   `holdsWork` (SQL, the ticket's own tasks): `status = 'Running' AND call_id NOT LIKE 'rel-st%'`, or `status =
   'Queued' AND call_id <> '' AND call_id NOT LIKE 'rel-st%' AND next_step LIKE SENT%`, or `status = 'Queued' AND
   call_id LIKE 'rel-st%'` (today's `inFlight` terms, per ticket). A build confirmed at Batch (`Running` on `rel-st`)
   is not `holdsWork` (#574).
   Code's $0 work never reaches `inPlace` (startTask settles it before the paid doors): unchanged, so Incoming still
   moves to Diagnosing at once, and a code-settled task never takes a place.

3. **Letting go** (§3). `public static function release(PDO $pdo, int $ticket, string $why, string $tz = ''): bool`:
   `UPDATE … SET run_place = NULL WHERE id = ? AND run_place IS NOT NULL`; on rowCount 1 one thread line "Its place is
   free (<why>): the next ticket in line takes it now." and `freed($pdo)` (R38). Called from:
   - `SupportQueue::after()` when `to` ∈ Resolved, Closed, Escalated, Pending (before `passTurn`). `after()` always
     runs after its move's commit (apply's own, or its caller's: SupportQueue ~1161 the wait link, ~1326 Escalate,
     SupportSettle `close` ~170 and ~438), so `freed` runs there.
   - `SupportQueue::merge()` after its commit (~1103), for `$old`.
   - `block()` (the stop branch, after `handOff`), `waiting()` and `noRunner()`, through `parkIfIdle($pdo, $ticket)`:
     release when the ticket has no task that `holdsWork` and none startable (`startable` as in 5's EXISTS).
   - `sendBuildJob`, once Batch confirms (the task goes Running on its `rel-st` call): `parkIfIdle` (#574: no place
     while Batch has it); `BatchRun::finish`'s answer reaches `onBuildAnswer`, whose next task enters the line (4).
   - Backstop: `sweep` calls `idleHolders($pdo)`: each holder with `run_place < NOW() - INTERVAL HOLD_IDLE_MIN MINUTE`
     (const `HOLD_IDLE_MIN = self::LOST_CALL_MIN`) and no `holdsWork`/startable task is released with the line
     "Released by the sweep's backstop: it held a place with nothing running for 90 minutes (a missed release call:
     tell the session manager)" and a `ControlLog` count, so the missed caller is found and fixed.
   **Inside a transaction** (non-blocking (c)): `release` clears the column and writes its line inside the caller's
   transaction (they commit or roll back with it) and `freed` returns 0 there (as today, `$pdo->inTransaction()`); it
   sets `self::$freeOwed = true`. The callers that can reach `block`/`waiting`/`noRunner`/`handOff` inside a
   transaction: `block`'s retry path (~600: it already returns before `onTask` in a transaction), `SupportSettle::one`'s
   callback run inside `close`'s transaction (SupportRun `settled` ~1304), `merge`'s `$within` (SupportSettle ~132,
   ~816), the page ruling's transaction (SupportRun ~2928), `claimCall` (~417) and its twin (~492). Each of them
   already ends in a commit followed by `after()`, an `onTask` or a return to `applyActions`; **the owed `freed` is
   paid by the first `freed()` call outside a transaction** (`after()`, `merge()`'s post-commit, `applyActions`'
   end when its `flightNow` saw a run end, `onBuildAnswer`), and by the sweep only if none comes (counted, like the
   backstop). Test (p) covers it.
   **Escalated or Pending while a task is still Running** (non-blocking (b)): the place is released at once, as the
   ruling's §3 and test (d) say ("its place frees at once and ticket 8 takes it"), and the run is not killed (as §8).
   Until it ends, real runs can be 7 (accepted per the ruling; the ticket's next paid task can't start without a new
   place, so the overshoot is at most the runs already under way, and `inFlight`, kept as the report, shows it).

4. **Coming back** (§4): nothing to add: a ticket that left Pending/Escalated or a rerun No-go has `run_place` NULL
   and goes through 2 like any other.

5. **The next ticket** (§5). `nextInLine(PDO $pdo, array $skip = []): int` (0: none):
   ```sql
   SELECT k.id FROM support_tickets k
   WHERE k.run_place IS NULL AND k.merged_into IS NULL
     AND k.status NOT IN ('Closed','Resolved','Escalated','Pending')
     AND k.visibility = 'staff'                                   -- a restricted ticket never runs here (PRIVATE_HOLD)
     AND NOT (k.category = 'Alert' AND k.channel = 'System')      -- Alerts need no place (4758)
     [AND k.is_test = 0]            -- outside TV_TEST, when testCol()
     [pauseSql('k.id')]             -- the pause's allow list
     [AND k.id NOT IN (:skip)]      -- the walk's tickets already tried
     AND EXISTS (SELECT 1 FROM support_tasks t WHERE t.ticket_id = k.id
       AND t.status = 'Queued' AND t.call_id = ''
       AND t.next_step NOT LIKE 'waiting for %'
       AND t.next_step NOT LIKE :ai_held                          -- AI_HELD . '%'
       [AND t.next_step NOT LIKE :code_tried]                     -- '%' . CODE_TRIED . '%', only while a pause is on
       AND t.next_step NOT LIKE 'Queued: a test ticket%'
       AND NOT (t.action = 'diagnose' AND (t.task LIKE 'ADR check%' OR t.task LIKE 'ADR and duplicate check%'
            OR (t.task LIKE 'Confirm category%' AND (t.task NOT LIKE '%needs mapping%' OR k.legacy_task_id > 0)))))
   ORDER BY k.priority, k.tier DESC, k.due_at, k.id LIMIT 1
   ```
   The last term is codeReady's own names (~690), so the 341 Diagnosing tickets whose only Queued task is the
   code-settled Diagnostic or Confirm are never a candidate. "Held for a person" needs no term: a task waiting on a
   person is `No-go` with its question (`handOff`; Jason's briefs are `No-go` too, `openBriefs`), never Queued.
   CODE_TRIED is the pause's own hold (`held()`), so it is left out only while `pause()` is on (then `pauseSql` already
   leaves those tickets out); once the pause lifts those tasks are eligible again, or they would never run.
   What SQL can't see (a question already answered on the thread, a delivered reply, `dupAnswer`) is settled by code
   in `startTask` before `inPlace`, so a pick of one takes no place (2) and the walk passes it.
   `freed()` becomes (guards as now: `$freeing`, in a transaction, a full stop):
   1. take the cap lock once (`GET_LOCK` is re-entrant per connection in MySQL ≥5.7 and MariaDB ≥10.0.2, so
      `inPlace`'s own GET_LOCK/RELEASE_LOCK nests safely);
   2. holders first: `startReady($pdo, 0, 50, true)` restricted to `k.run_place IS NOT NULL` (each holder's first
      startable task; 2.5 keeps one at a time);
   3. the walk: `$skip = []; while (placesHeld() < cap() && count($skip) < 50 && ($k = nextInLine($pdo, $skip)) > 0)
      { $skip[] = $k; self::$pick = $k; startReady($pdo, $k, 5); self::$pick = 0; }`. A pick whose task takes a place
      (2.7) fills one; one settled by code, AI-held or stopped takes none and the next is tried. No `UPDATE` of
      `run_place` in `freed`.
   4. `self::$freeOwed = false`; release the lock.
   **`startReady` and non-holders' code-settled tasks** (non-blocking (e)): `startReady` still selects every ticket's
   Queued, unsent, not-waiting task (its SQL unchanged but for `ORDER BY k.run_place IS NULL, …`, holders first), and
   `onTask` still settles code's $0 tasks for any ticket before any door; only `$untilFull`'s break changes (at
   `placesHeld() >= cap()` instead of `inFlight`). So a non-holder's Diagnostic or Confirm still runs on its own event
   (the new ticket's `onTask`), in the sweep's second pass (`$notInLine`, which skips only PLACE tasks), and in
   `codeReady` while paused, exactly as today; `startReady` itself never grants a place.

6. **Machinery Alerts** (§6 as amended by 4750/4758): `isAlert(array $ticket): bool` = `category === 'Alert' &&
   channel === 'System'`. No place taken, never counted, never picked by `nextInLine`, starts at once inside the AI cap;
   every stage and gate unchanged.

7. **Tasks of tickets with no place** (§7): PLACE as now; sweep's `$notInLine` skip kept.

8. **Today's state** (§8), in `ensureTaskColumns` (non-blocking (d): **keyed on a marker, not on the column**): the
   step runs whenever the column exists and `site_release_settings` has no row `k = 'support_run_place_s8'` (the store
   `TURN_KEY` uses, ~118-176). In one transaction: for each ticket with a task today's `inFlight` terms count and status
   not in Pending/Escalated/Resolved/Closed, `run_place = MIN(that task's created_at)`; every other Queued paid task of
   a ticket with no place (not code's Diagnostic/Confirm by 5's names, `call_id = ''`, not `waiting for %`, not
   AI_HELD) gets `next_step = PLACE …`; then `INSERT INTO site_release_settings (k, v) VALUES ('support_run_place_s8',
   <UTC time and counts>)`; commit. The ALTER auto-commits before it, so a failure after the ALTER leaves the marker
   absent and the next request runs the step (safe twice: the `run_place IS NULL` and `next_step` guards, and the
   marker, make a second run change nothing). All keep their places even past 6 (no run is killed; `placesHeld >=
   cap()` grants nothing until below 6). `data_reason`: "tickets worked before the ticket-held place (#407 move 4747
   §8)". Backup and Undo are the release's own (DbCopies), as every add-only column with data.

## Tests (`run_place.php`, the ruling's §9, plus the No-go's cases)

(a) 6 tickets × a 3-task paid chain to Resolved (`applyResult` done each step; Verify/reply stubbed as `run_cap`
does): `placesHeld() <= 6` asserted after every step; each ticket's 3 tasks all sent while it held its place.
(b) 7th ticket: Diagnostic Done by code, status Diagnosing, paid task Queued PLACE, not in `$sent`, `run_place` NULL.
(c) ticket 1 Resolved: with `$R::$sweepSeam = fn () => throw new RuntimeException('sweep called')` (a new tests-only
seam checked at the top of `sweep`), ticket 7's task is in `$sent` in the same request and `run_place` set.
(d) ticket 2 `pend` (a person): its place frees at once, ticket 8 takes it; `action_done` → ticket 2 PLACE, takes
the next free place after ticket 3 resolves.
(e) `escalate`, a No-go stop (block after its retry), `merge`, `closed_*`: each frees at once.
(f) a build task confirmed at Batch: place freed; `onBuildAnswer` done: the ticket's next task waits in line.
(g) backstop: `run_place` set 91 minutes back, no task running: sweep releases it and writes its line.
(h) an Alert's paid task sent while 6 are held; `placesHeld()` still 6.
(i) two connections both in `freed` with one place free: one grant (second PDO on the same DSN; `GET_LOCK`).
(j) 8 tickets in flight, then `ensureTaskColumns` on a table without the column: 8 hold places, none granted while
`placesHeld >= 6`; run again: nothing changes.
(k) one place free; first in order, 3 Diagnosing tickets whose only Queued task is the code-settled Diagnostic, then
a ticket with a paid task: after `freed`, the 3 are settled at $0 with `run_place` NULL (no grant line), the 4th
holds the place and is sent.
(l) `aiHeld` stubbed held for `build`: the first ticket in order has a build task, the second a session task; one
place free: the build stays AI_HELD with no place, the second holds it; with 6 build tickets first, all 6 places
stay free for session tickets (`placesHeld()` counts none of the builds).
(m) a restricted ticket first in order: never picked, no grant line, its task blocks PRIVATE_HOLD on its own event;
the next staff ticket takes the place.
(n) a free place, ticket X (not first) gets its event: X is PLACE, then in the same request the walk sends the head
and then X (both hold places); with one place free, the head holds it and X stays PLACE.
(o) a pick whose send is refused (`$R::$sender` returns a 4xx): its place is granted, then given back by
`parkIfIdle` in the same request; the walk goes on and the next ticket takes it.
(p) a release inside a transaction (a merge's `$within` path): `run_place` cleared at commit, `freed` not run inside,
run once after commit (the owed flag), the next ticket holds the place; rolled back: the place is kept.
(q) §8 marker: the data step made to throw once after the ALTER: no marker; the next `ensureTaskColumns` runs it
and writes the marker; a third changes nothing.
Plus `run_cap.php`, `build_place.php`, `no_dead_ends.php` (the stop rule's checks) and `settle_by_code.php` still
pass. (`stop_rule.php` is dropped from this list: it exists in neither repo; SupportRun's comment ~850 still names it,
and the build corrects that comment to `no_dead_ends.php`.)

## Admin's test (principle 5)

The ticket's thread shows "Holds one of the 6 places" and "Its place is free (…)"; a waiting task says "in line for a
place: ticket N of M". Nothing asks Jason anything; the backstop line names the session manager.

## State

- Designed: this file (revision 2, for move 4817). Built: no. Sent: no. Live: no.
- What the system learned: the cap counted tasks (`inFlight`), so a freed place went to whatever task was first, and
  341 tickets sat in Diagnosing with none held to finish; the fix makes the unit of the cap the ticket.
- What the system learned (revision 2): a place granted before the task reaches its paid door goes to work that never
  runs (code-settled, AI-held, private) and sits idle until the backstop; the grant belongs at the door, after the AI
  cap, and the line's predicate must name code's own task names, as `codeReady` does.
