# ADR manager: the queue's decision links, 2026-12-02

Every seeded Work ticket (`handoffs/task-seed-4` to `-8`, items.json) whose `source` and `why` cite no decision, with the
decision it serves, or "No decision applies". 124 seeded tickets read; 58 cited none; seed 8's five all cite 0179. The
live queue (146 open) is in the site's database, which this session can't read: tickets made on the site since the seeds
aren't covered here. Attaching them is a Work-queue data release (rows added to `control_gauge_task_adrs`, add-only;
`handoffs/task-adrs.md`), for the Builder.

| Seed | Ticket (as seeded) | Decision |
|---|---|---|
| 4 | Goals and records with the roles, live by Mon Nov 30 | 0180 (roles; note of 2026-12-02 on the PM) |
| 4 | The transition cutover: our business and conversations on the platform by Dec 15 | 0180 (notes of 2026-11-26: the CEO, "+ Add") |
| 5 | The pause (pause-1a-4) | 0164; 0181 §1 gate 3 |
| 5 | task-seed-4: the goals as parent tasks | 0180 |
| 5 | task-seed-5: every current item a ticket | No decision applies (CLAUDE.md's Work-queue rule, Jason 2026-11-28) |
| 5 | No work without a ticket (send.py, batch.py) | No decision applies (CLAUDE.md's Work-queue rule) |
| 5 | A ticket's phase moves by itself | 0159 §5 |
| 5 | Ready to be vetted: /admin/config/team | 0179 (Piece 2 notes); 0180 |
| 5 | Search release 1 (1a) | 0060; 0061; 0181 (note "Search must give superior results") |
| 5 | Search 1b: REGISTRY_KIND and registryCategory() | 0164; 0181 (search note) |
| 5 | Search 1c: the reclassify pass | 0164; 0181 (search note) |
| 5 | Search release 2: places and honest hours | 0060 (Open now note); 0181 |
| 5 | The care claim kinds | 0070; 0108 |
| 5 | MarketSquare::import onto BusinessData::scoped | 0141; 0166 |
| 5 | writeOrder's retry and backfill | 0141; 0181 §1 gate 5 |
| 5 | Mark refunded voids the order's tickets | 0178 |
| 5 | adhs-a1: its Tier 4 review | 0164; 0180 §4 |
| 5 | f9-cleanup | 0164; 0179 (note of 2026-11-28, `data_reason`) |
| 5 | The before-and-after verdict tickets in the daily report | 0179 (notes of 2026-11-28) |
| 5 | /admin/crawler-review.php overflows at 390 | 0058 §11 |
| 5 | /admin/people.php at 390: the side menu over the page | 0058 §11; 0109 |
| 5 | /admin/crawler-review.php didn't open in 45 s on staging | 0145 |
| 5 | C.4: the town's point | 0060; 0181 §1 gate 1 |
| 5 | place-list | 0181 §1 gate 1 (launch plan stream C) |
| 5 | C.8: open now | 0060 (note "Open now reopens") |
| 5 | posts-pdo: database errors logged, never shown | No decision applies (live harm) |
| 5 | Events E1, E2, P1, P2 (four tickets) | 0134 |
| 5 | Hometown Theater: touch points F1–F9 | 0134 (its note); 0181 (note "The machine work that counts") |
| 5 | Client order emails through the one dispatcher | 0172; 0098 |
| 5 | An alarm's acknowledgement: no Undo | 0176; 0171 |
| 5 | Orders M3: money | 0178 |
| 5 | Orders M4: place an order | 0098; 0101 |
| 5 | Orders M5: destinations | 0177 |
| 5 | Orders M6: the catalog | 0101 |
| 5 | Orders M7: credit terms | 0178 |
| 5 | Control Board: Diagnose; the Find box; the workflow-shape audit | 0171 |
| 5 | Control Board: the Ledger tab in Modules | 0171; 0175 |
| 5 | Control Board: outside links open in the browser | 0173 |
| 5 | Control Board: Request a fix, followed through | 0176 |
| 5 | Layout shift (C.5) | 0058 §11; 0181 §1 gate 1 |
| 5 | The stylesheet built with the tailwindcss CLI | No decision applies (`design/css-theme-brand.md`'s note) |
| 5 | Piece 3: Undo per agent action and the spend limit | 0179 (Piece 3 notes) |
| 5 | Role queues as the agents' inbox | 0180 |
| 6 | The team release: executives; middle managers; operators and keepers; the 12 advocates (four tickets) | 0180 |
| 7 | Data releases that only add rows go live on passing checks | 0179 (note of 2026-11-28) |
| 7 | An incomplete look says "couldn't be judged" | 0179 (note of 2026-11-28) |
| 7 | batch.py saved blank answers | No decision applies (playbook §1, the batch) |
| 7 | A role's Active tied to its passed test ticket | 0180 (ruling 9, `handoffs/ceo-2026-11-28.md`) |
| 7 | deliveries.py verify and migration-only releases | 0162 |
| 7 | A release publishes the moment its check passes | 0179 (note of 2026-11-28, 15:55 UTC) |
