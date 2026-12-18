# Support queue step 5, r1: data model and status engine (Build/Package; no page)

Ticket #2263 ("Support queue step 5", queue move 20407). Plan: `handoffs/support-step5-plan.md` (Go, Senior CEO, 2026-12-18). Zip: `releases/inbox/support-step5-r1.zip` (kept also at `handoffs/support-step5-r1.zip`), built on Sync 2026-12-18 15:45 UTC.

## What it is
`app/lib/SupportQueue.php`: `open()` (intake: channel, category and area required, the area checked against the manifests; number `TRV-YYYYMMDD-NNNNN` from `support_ticket_seq`, UTC day; due by priority C same day / U 1 / D 3 / R 7), `apply()` (the one function that writes `status`, on an event; `TRANSITIONS` is 0184 §2 as data; one thread line and one logbook line per move; Escalated and Pending remember where the ticket was), `addTask`, `taskDone`, `badge`, `line`, `thread`, `ticket`. `app/migrations/2026-12-18_support_queue.sql` (new tables only; `ensure()` reads the same file). `app/lib/staging-tables.php`: the five tables classed as records (R14).
Tests: `tools/support-step5-tests/engine.php` (59 checks on MariaDB 10.11: `MYSQL_TEST_DSN=… php engine.php <site>/app`), `engine_child.php` (4 processes taking numbers at once).

## Deviations from the plan (all small, none changes a ruling)
- Column `delayed` is `capacity_wait`: `DELAYED` is a reserved word in MySQL/MariaDB (the test caught it).
- `open()` does not call `TicketGuard`: it is keyed to the Work queue's gauge/what. The duplicate check is the Diagnostic's step 2 (r4a).
- Events beyond the plan's table: `closed_no_reply` (Pending·Requester reply → Closed, 0184 §2's day 7), `pend` is allowed from Evaluating and Resolving only; `time_exceeded` is accepted from every open status (Escalated raises the tier again and stays).
- No FAQ entry: nothing is visible yet; r2 adds it.

## State
Sent: in `releases/inbox/`, goes to staging, then live. r2 starts when r1 is live and byte-checked (Verifying read: `SupportQueue::ensure` tables exist, via r2's first smoke read).

## What the system learned
- A reserved word as a column name (`delayed`) only fails on the real database: test migrations on MariaDB, never on a stand-in.
- The zip check's R14 wants every new table classed in `staging-tables.php` in the same release, and its R08 reads the word DELIMITER even in a SQL comment.
- A Work-queue snapshot taken before the queue's own reads shows false changes: other classes add their columns on first read; take a "before" after one read.
- `apt-get update` then `apt-get install mariadb-server` works in the session; start it with `--pid-file` under the scratchpad (the default pid path isn't writable).
