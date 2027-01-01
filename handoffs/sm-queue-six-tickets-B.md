# sm-queue-six-tickets, Release B: the ticket-held place (design, for the builder)

Ticket: `sm-queue-six-tickets` (move 4743), also #407. Ruling: CTO moves 4747 (#407), 4750 (this ticket; the full text
with §6 amended) and 4758 (#407, the amendment). Jason's direction: move 4735. Order: Release A (PR #3184,
`sm-move-fail-no-ticket`) changes `app/lib/SupportRun.php` and goes first; B is built on the Sync after
"Delivery sm-move-fail-no-ticket-407: live" is on main.

Designed by session_01CXLi5iVssXZ8PKJbAJJeyn (Builder) on the live mirror at `Sync: 2027-01-01 18:48 UTC` (line
numbers below are that copy's; re-read them on the new Sync, since A moves `alertMove` ~3356). **B stays one release**
(the ruling's §1–9 are one state model; splitting them leaves a holder with no way to let go): this session hands off
at the design point because the build, on top of the reading, does not fit under 170k; a fresh builder builds B from
this file.

## Files

- `app/lib/SupportRun.php`: everything below except the two hooks.
- `app/lib/SupportQueue.php`: the column and its one-time state migration in `ensureTaskColumns` (the R34 pattern
  already used for `visibility`, ~226: `information_schema` guard, `addOnly`, data only when first added, with its
  `data_reason`); `after()` (~1816) and `merge()` (~1080) call `SupportRun::release`.
- `tools/support-step5-tests/run_place.php` (new, MariaDB, the `run_cap.php` harness: `$R::$sender`,
  `$R::$runnerState`, `$S::$adrSeam`, TV_TEST, no `capSeam`), and `run_cap.php` updated where its words changed
  (its checks 1 and 4 count tasks; each now counts tickets: one task per ticket there, so most hold as they are).
- `app/ui/faq/…`: one entry, "How many support tickets are worked at once?" (6 tickets, each held start to finish; a
  freed place goes to the next in the queue's order; a system Alert doesn't wait for a place).
- `release.json`: `"ticket": "sm-queue-six-tickets"`, `data_reason` for §8, the map (`handoffs/sm-queue-six-tickets-map.json`).

## Code, by the ruling's sections

1. **The place** (§1). `support_tickets.run_place DATETIME NULL`, added in `ensureTaskColumns` (guarded, `addOnly`).
   `public static function placesHeld(PDO $pdo): int` = `COUNT(*) FROM support_tickets WHERE run_place IS NOT NULL
   AND status <> 'Closed' AND merged_into IS NULL AND NOT <alert>` where `<alert>` = `category = 'Alert' AND channel =
   'System'` (the system channel's value, as `SupportIntake` ~623 reads it). `inFlight()` is kept as a report only
   (its header says so); `sweep`, `freed`, `startReady`'s `$untilFull` and `inPlace` test `placesHeld`.
2. **Taking one** (§2), in `inPlace` (~763), under the existing `tv-st-cap-` lock:
   - restricted ticket: unchanged (`$start()`).
   - Alert ticket (`isAlert($ticket)`): no place, no count; `aiHeld` still checked (R36), then `$start()` (move 4758).
   - `run_place` set: the ticket's own task. Only one paid task at a time: if another of its tasks is Running or
     SENT (non-`rel-st` call) or Queued on a `rel-st` call, hold this one (`holdAs`, "waits for its ticket's task #N");
     otherwise `aiHeld`, then `$start()`. Its tasks go in id order (startReady's `t.id` order already does this).
   - no place and `placesHeld < cap()` and no other ticket first in line (see 5): `UPDATE support_tickets SET
     run_place = NOW() WHERE id = ? AND run_place IS NULL`, one thread line "Holds one of the 6 places: its tasks run
     one at a time until it is Resolved, Closed, Escalated or Pending (support #407, move 4747).", then as above.
   - else: `holdAs(PLACE . ': 6 tickets are worked at once; it is ticket N of M in line …')`; `return 'in line'`.
   "First in line" keeps the queue's order: a ticket may take a free place in `inPlace` only if `nextInLine()` (5) is
   this ticket or returns 0; otherwise it waits and the pick goes to the first.
   Code's $0 work never reaches `inPlace` (startTask settles it first): unchanged, so Incoming still moves to
   Diagnosing at once.
3. **Letting go** (§3). `public static function release(PDO $pdo, int $ticket, string $why, string $tz = ''): bool`:
   `UPDATE … SET run_place = NULL WHERE id = ? AND run_place IS NOT NULL`; on rowCount 1 one thread line "Its place is
   free (<why>): the next ticket in line takes it now." and `freed($pdo)` (R38; `freed` already returns at once inside
   a transaction, so callers inside one call it again after commit). Called from:
   - `SupportQueue::after()` when `to` ∈ Resolved, Closed, Escalated, Pending (before `passTurn`);
   - `SupportQueue::merge()` after commit, for `$old`;
   - `block()` (the stop branch, after `handOff`), `waiting()` and `noRunner()`, through `parkIfIdle($pdo, $ticket)`:
     release when the ticket has no task that `holdsWork` (Running with a non-`rel-st` call, SENT, Queued on a
     `rel-st` call) and none startable (Queued, `call_id = ''`, not `waiting for %`, not held for a person);
   - `onBuildAnswer`/`sendBuildJob` when Batch confirms a build job (the task goes Running on its `rel-st` call):
     `parkIfIdle` (a confirmed build at Batch is not `holdsWork`, so the place is free while Batch has it, #574);
     `BatchRun::finish`'s answer reaches `onBuildAnswer`, whose next task enters the line like any ticket's (4).
   - Backstop: `sweep` calls `idleHolders($pdo)`: each holder with `run_place < NOW() - HOLD_IDLE_MIN` (const =
     `LOST_CALL_MIN`) and no `holdsWork`/startable task is released with the line "Released by the sweep's backstop:
     it held a place with nothing running for 90 minutes (a missed release call: tell the session manager)" and a
     `ControlLog` count, so the missed caller is found.
4. **Coming back** (§4): nothing to add: a ticket that left Pending/Escalated or a rerun No-go has `run_place` NULL
   and goes through 2 like any other.
5. **The next ticket** (§5). `nextInLine(PDO $pdo): int` = the first ticket `run_place IS NULL`, not Alert, status
   not in Closed/Resolved/Escalated/Pending, `merged_into IS NULL`, `is_test = 0` (outside TV_TEST), `pauseSql`,
   with a startable paid task, `ORDER BY priority, tier DESC, due_at, id`. `freed()` becomes: under the cap lock,
   `while placesHeld < cap() && ($k = nextInLine()) > 0`: grant (as 2, same line) and `startReady($pdo, $k)`; then
   `startReady` for holders with a startable task (each holder's first). `startReady(0, …, $untilFull)` serves
   holders first, then freed's pick; it no longer starts a new ticket's task by itself. The lock is taken once in
   `freed` and `inPlace` must not take it again inside (pass a flag, or take it with `GET_LOCK` re-entrancy: MySQL
   ≥5.7 locks are re-entrant per connection, RELEASE_LOCK once per GET_LOCK, so nesting is safe as written).
6. **Machinery Alerts** (§6 as amended by 4750/4758): `isAlert(array $ticket): bool` = category Alert and the system
   channel. No place taken, never counted, starts at once inside the AI cap; every stage and gate unchanged.
7. **Tasks of tickets with no place** (§7): PLACE as now; sweep's `$notInLine` skip kept.
8. **Today's state** (§8), in `ensureTaskColumns`, only in the request that adds the column (safe twice: the second
   run finds the column and changes nothing): for each ticket with a task today's `inFlight` counts and status not in
   Pending/Escalated/Resolved/Closed: `run_place = MIN(that task's created_at)`; all keep their places even past 6
   (no run is killed; `placesHeld >= cap()` grants nothing until below 6). Every other Queued paid task (not code's
   Diagnostic/Confirm, `call_id = ''`, not `waiting for %`) gets `next_step = PLACE …`. `data_reason`: "tickets worked
   before the ticket-held place (#407 move 4747 §8)". Backup and Undo are the release's own (DbCopies), as every
   add-only column with data.

## Tests (`run_place.php`, the ruling's §9)

(a) 6 tickets × a 3-task paid chain to Resolved (`applyResult` done each step; Verify/reply stubbed as `run_cap`
does): `placesHeld() <= 6` asserted after every step; each ticket's 3 tasks all sent while it held its place.
(b) 7th ticket: Diagnostic Done by code, status Diagnosing, paid task Queued PLACE, not in `$sent`.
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
Plus `run_cap.php`, `no_dead_ends.php`, `stop_rule.php`, `settle_by_code.php` still pass.

## Admin's test (principle 5)

The ticket's thread shows "Holds one of the 6 places" and "Its place is free (…)"; a waiting task says "in line for a
place: ticket N of M". Nothing asks Jason anything; the backstop line names the session manager.

## State

- Designed: this file. Built: no. Sent: no. Live: no.
- What the system learned: the cap counted tasks (`inFlight`), so a freed place went to whatever task was first, and
  341 tickets sat in Diagnosing with none held to finish; the fix makes the unit of the cap the ticket.
