# #186: the Work queue in its one order — design review pack (1280 and 390)

The CEO's order of 2026-12-16 (~18:40 UTC, on Jason's direction recorded on #186, move 13972): "does this look organized and managed? I
cant see the real priority or order in which things are queued. It should feel like the list is the order in which it is to be done and
if condition causes delays or is in progress I should be able to see that."

Already set, built (R3): decisions/0183 §3 (the order: expedited, live harm, priority, due date, oldest: `QueueTruth::sortKey`, the one
ordering function) and 0183's note of 2026-12-12 §1 and §3 (priority, stage and condition as three fields; Moving / Delayed with its
reason / Escalated, each with the event that ends it).

## What the page shows

- **In order**, the first fold under Needs Founder (open): every open ticket of Planning, Building, Implementation and Confirmation,
  numbered 1..n. In progress first (a release going live, the deciding PM's delivery run, a session), then the rest by `sortKey`. The first
  three queued after them say **Next up** (Delayed, with why, while the PM's run waits for capacity).
- Each row: its number, its condition word (In progress, Next up, Delayed, Waiting on approval / the PM / Jason, Escalated, Queued), its
  stage, and under the title why and **until** what event.
- "Waiting on Jason" only for a Resolution waiting on its brief (Needs Founder). A Tier 5 hold with no brief is **Escalated** (R20).
- With the deciding PM on (#2035), the retired stage dispatch's design and scope waits aren't shown; a queued ticket says its next step
  ("next: the deciding PM's plan step sets a goal, Done when").
- The four stage folds stay (closed by default), each with the same numbers in the same order; Stuck and Done unchanged.
- The deciding PM delivers by the same numbers (`tools/pm-run/triage.py` `order_key`, reading each ticket's `order` from the queue read).

## Screenshots

Sample rows built with the release's own code (`QueueTruth::condition`, `tv_cb_wq_ordered`), drawn by the release's `admin-control.js` and
the console's CSS: `wq-order-1280.png`, `wq-order-390.png` (no sideways scroll at either). The page's base styles (buttons, selects) are
the live admin's; the pack shows the table only.

## The data fix (with Undo)

`QueueReview::cleanConditions` (key `conditions-186`), run by itself on the Work queue's first read after the release, the tables copied
first, safe twice: the stage-dispatched task calls' open questions and help requests asked before the switch (#2035 move 13807) closed,
their claims cleared, Tier 5 holds the ADR manager found "already set" / "below Tier 5" or a Founder's ruling answered no longer Tier 5
(and, on "already set", the questions asked before the verdict answered: #1136's). Undo: `queue.py undo-review 186 conditions-186`.
Its counts are recorded on #186.
