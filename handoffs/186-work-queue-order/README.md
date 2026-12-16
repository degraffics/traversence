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

## Release 2: each row true to its records (work-queue-truth-186-r2.zip)

The CEO's order of 2026-12-16 (~18:45 UTC, Jason, move 13976: "each stage of the queue needs to reflect accurate status and information")
and Jason's ruling of 14:55 UTC (move 13476: "we don't create arbitrary dates and due"). Screenshots: `wq-truth-1280.png`, `wq-truth-390.png`
(sample rows drawn by the release's `admin-control.js` and the console's CSS; no sideways scroll at either).

- **Stage from records** (`QueueTruth::stageTruth`, a display rule): Building only with a claim, its release named or the PM's delivery run;
  Confirmation only with its release Live (or a Live / on-main record). The live read of 2026-12-16 20:21 UTC found 172 of 173 Building
  tickets with none of these: they show in Planning, each line saying "stage said Building, but no claim, zip, release or delivery run is on
  record". A stage behind its records keeps its stage (the system's checks move it on).
- **Done only verified**: closed without a check reads "Done, not verified". **Stuck** only with a stated reason.
- **Late** only against a date a person or role set with its reason (`due_by`, `due_why`; `QueueTruth::dueSet`), the line saying who set it.
  The Due editor asks why; `queue.py due <id> <date> --note "why"`. The data fix `QueueReview::cleanDues` (key `dues-186`, copied first,
  runs once on the queue's first read; Undo `queue.py undo-review 186 dues-186`): dates the system set or nothing accounts for cleared (Due →
  Routine); a date its goal carries kept with the goal's owner and the goal as its reason; a person's or role's kept with its setter.
  111 open tickets had a due date on the live read; its counts are recorded on #186.
- **Area** (`tv_cb_wq_route`): weighed from the ticket's own words (title 3 a word, why and goal 1, a lane 2, a money flag 3); a dollar cap and
  R29's "no test moves real money" don't count. #99 is Guides, #89 isn't Money; 85 of 358 open tickets change area, most to Queue.
- **The check** (`QueueTruth::odd`): "Records disagree" on a row whose state its records contradict, with what disagrees; Filters → Status
  → Records disagree lists them.
- **Next action**: with the deciding PM on, Open with the PM's next step as its title; "Request a session (manual override)" in ⋯.

Tests: `tools/queue-truth-tests/stage_truth_test.php`, `tools/queue-review-tests/queue_dues_186_test.php` (SQLite), and the updated
`queue_truth_test.php` (an invented date is never Late).

## Release 2b: the Design reviewer's changes (work-queue-marks-186-r2b.zip)

From the Design reviewer's review of #621 recorded on #186: In order has no Sort select or sortable headers (the stage folds keep
them); Escalated a red diamond, Waiting on… a ringed mark, Delayed the amber dot (`QueueTruth::condition` tones alert / wait / held);
the Sort select aligned to the rows in the theme's select style; an Expedited tag on an expedited ticket (#1136 above a Critical).
Screenshots: `wq-truth-r2b-1280.png`, `wq-truth-r2b-390.png`.

## What the system learned (release 2)

- 172 of 173 tickets stored at Building had no claim, zip, release or delivery run: the stored stage drifted from the work. The rows now
  say where each really is from the records (`QueueTruth::stageTruth`), and the check (`QueueTruth::odd`) names each contradiction.
- A due date needs who set it and why (`due_by`, `due_why`), or it isn't a deadline (Jason, move 13476).
- An area guessed from title, why and goal run together lets a goal or a cost note decide; weigh the title first.
- Artifacts from live-read can't be fetched here (blob host refused): `to_log=true` puts queue.json in the run's log as base64.
- send.py's chain test needs MariaDB: `apt-get install mariadb-server`, then DB_HOST/DB_DATABASE=lv_main/DB_USERNAME/DB_PASSWORD.
