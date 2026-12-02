# task-seed-9: the Work queue back under control (the Builder, 2026-12-02)

decisions/0181 §2's note of 2026-12-02 (~13:25 UTC, Jason through the CEO). Ticket: "The Work queue back under control" (seeded here, `items.json`).

- **Read:** the live queue through `live-read.yml`'s `queue` read (the board's open tickets, each whole row through the admin's data API,
  and the release records), 2026-12-02 13:29 UTC. The run's log was deleted once read; `fixture.json` keeps only the ticket fields the
  test needs.
- **Triage by code:** `triage.py <queue.json>` writes `triage.json` (every decision with its evidence), `fixture.json`, `items.json` and
  `build/app/migrations/2026-12-02_work_queue_triage.sql`.
- **Code:** `GaugeTasks::queue` (late by due date), `GaugeTasks::edit` (due_on), the board's Work queue row and ticket page (Due, ✎),
  `admin-control.js` (the Due form), `admin/api.php` (qedit takes due_on), the FAQ entry.
- **Test:** `php tools/task-seed-tests/seed9.php <mirror>/sync-app/lib handoffs/task-seed-9/build`: 29 of 29 on MariaDB 10.11.
- **For a person** (triage.json "person"): #77 (goal past its own Nov 30 date), #12, #56, #57, #24, #47.
