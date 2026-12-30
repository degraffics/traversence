# #322 C2d2: our codes' end dates on (release trvgo-claim-c2d2)

Ticket: support #322 (claim-onboarding). Builder session_01CXLi5gfDe4DiLde1NyL1iy (start: moves 848, corrected by 850). Built on
Sync 2026-12-30 19:10 UTC (4dcc52e; C2d live as Release #908, #326 r2 and r2b live), each file checked unchanged against it.
The follow-up C2d's builder set out (handoffs/322-c2d/README.md; move 831) and the CFO's move 663 (2).

- **The job**: `own_codes_tick` in `Scheduler::JOBS` (daily, $0, no AI) and `AUTO` (R35). C2d's `scheduler-foldin.diff` no longer
  applied (#326 r2 changed both lines), so the same line and entry were put in by hand. Script `app/scripts/own_codes_tick.php`
  (CLI only, `Scheduler::run`, `OwnCodes::tick`); a run that stops opens a ticket; the database unreachable stops it (exit 1) and
  Scheduler's missed run records it (no ticket table without a database).
- **End dates on** (`OwnCodes::END_DATES = true`; the one switch Assign and the server read): Ends is an optional year-month-day
  field ("They're told 14 days ahead; it comes back to us the day after"); the grant keeps it; the free grant's comp memo runs to it.
- **Notify `code.grant`** (notice, members and businesses, email on and can be turned off, a business's team who take messages):
  ending (14 days ahead), ended (the day after), restored (Undo). A notice row is written only once the message reached someone;
  otherwise a ticket, and the next day tries again.
- **Undo of a return** (`OwnCodes::unexpire`, `lastExpired`; the drawer's "Undo: give it back to …", behind market/codes.assign):
  a reversal naming the expired row, then a new grant with no end date that `refers` the grant it gives back; under the code's row
  lock; refused when someone has had it since, the account is gone, or a plan grant's plan no longer qualifies.
- **FAILURE-IS-A-TICKET** (`OwnCodes::ticket`): a grant the tick can't take back (rolled back, the next run tries again), a holder
  not reached (ending, ended, restored), a run that stops: `SupportIntake::receive('system', …)`, one id per thing; the control
  log's No-go if the door itself fails.
- **Words true**: C2d's messages said the code "stops opening your page", which takeBack never did; they now say it comes back
  to us, they can no longer change where it opens and we may point it elsewhere. The ledger's notice line says "after" its date.
  FAQ 0136 says it (R16).
- Money: grants are free, comps at list price in the memo; nothing charges, invoices or orders (R29, R36; tested).
- Tests: `tools/trvgo-tests/end-dates.php` (56, MariaDB, tools.php's own get()/act()), `ledger.php` (60; its "coming" checks now
  read the switch on), `own-codes.php` (97), `claim-word.php`. Renders: `assign-390.png`, `assign-1280.png`, `notice-390.png`
  (no sideways scroll), from tools.php's own get()/act() and OwnCodes' own words, sample state.

**Rework on the CTO's Tier 4 No-go (move 864), Release & QA's notes (move 862) and the PM's follow-up (move 859):**
- `tick()` runs under `GET_LOCK('own_codes_tick', 0)`; a run that finds it held does nothing (the script says "Already running",
  exit 0). On SQLite (the own-codes tests' one process) there's nothing to lock.
- `takeBack()` makes the ledger table first, then in its transaction locks the code's row (`SELECT … FOR UPDATE`) and reads its
  grant again under the lock; tick passes the grant it means, and one that isn't the open grant any more is left alone (null):
  a staff Assign or Undo meanwhile is never wiped, and the ledger matches `short_codes`.
- A message already in Notify's `comms_messages` (`kind` code.grant, its `thing`) counts as told: the notice row is written,
  no false "could not be told" ticket.
- End dates are measured by Pacific/Honolulu's date (`OwnCodes::endToday`, `END_ZONE`), whatever hour the job runs.
- Ends is the browser's date picker: admin-kit draws an action's `'date'` field as `type=date` with `q[4]` = [earliest, latest]
  (tomorrow to 5 years here).

Admin's test: Assign with an end date → the answer says until when and that they're told; the holder's drawer says when it comes
back by itself; after it comes back → "Undo: give it back to <account>", one press, says it's given back; a holder not reached →
a support ticket with the code's page link for Sales.

## What the system learned
- donewhen.py runs a named test as `php <test> <root>/app`; the trvgo tests took `<root>` and exited 2 (usage) under the release
  check. All four listed here now accept either.
- The live mirror keeps no `app/migrations/`, so a test that reads a past release's migration fails on the lay-over: ledger.php
  now makes C2c's columns itself when the file isn't there; `word-codes.php` still reads it and fails on the bare mirror
  (not named here; it needs the same fallback).
- A diff kept for a follow-up release goes stale when another release changes its lines: carry the intent (the line and where),
  not only the patch.
- `require tools.php` inside a test shares its scope: its `$day`, `$usd` overwrite the test's own variables of those names.
