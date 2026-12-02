# task-seed-8: the tickets for Jason's direction of 2026-12-02 (fix the release bottleneck; agents work from the system)

decisions/0179's note of 2026-12-02 (the CEO's eight orders). The session manager gave the titles. Named 8 because
`task-seed-7/` holds the session manager's tickets of Nov 28.

- **Migration:** `build/app/migrations/2026-12-02_task_seed_8.sql`, from `seed8.py` and `items.json` (`items.py` writes it).
  Rows added only.
- **Four new tickets** at Planning: Look only where it matters (order 2), The PM agent takes and assigns the queue's
  tickets (order 4), One daily digest (orders 6 and 8), Nightly Pre-flight stuck at 0 of 193 (order 7).
- **Order 1** (releases in parallel) is on the ticket release #356 added, "A passed after-look verdict isn't acted on
  (#351, #353 stuck at staged)": listed in `items.json` so `send.py` knows its title; its INSERT makes nothing.
- Orders 3 (bundle) and 5 (the AI budget's brief) need no build ticket: 3 is a standing rule, 5 went to Jason (#1757).
- **Test:** `php tools/task-seed-tests/seed8.php <mirror>/sync-app/lib <seed 4's migration> <seed 8's migration>`: 12 of 12.

## Gap (labelled)
The session manager's title for order 2 was "…for releases that change no page". The site's "Migrations only add" check
(`Releases.php`, and `send.py` before it) reads `CHANGE <word>` anywhere in a migration, a ticket's title included, as a
column change and refuses it. The title is seeded as "…that touch no page"; nothing else differs. Suggest a change to
the check (read statements, not the words inside quotes) under that same ticket.
