PLAN:
Cannot be completed as the reviewer requires. Both fixes need files I was not given: `app/lib/Thresholds.php` (the `Thresholds::GATES` entry, so `load_batch_budget_secs` exists) and `workers/crawler/crawler.py` (`load_batch` resending `rest`). Giving only the OpenLoads.php and loads.php changes would leave the budget in code and cut rows lost, which is the fault the review sent back. No CHANGES are given.

Plan once those files are supplied:
- Thresholds.php: add the `load_batch_budget_secs` GATES entry (label, 'number', default 80 because the worker reads for 120 s and the rest of the request needs headroom, range 10–110, unit seconds). OpenLoads::batch reads only `Thresholds::get`.
- OpenLoads::batch: budget from entry. Resolve rows until it is spent, then stop with `rest` (rows left from the first unread) and `secs`. batchKeep stores the result. The 2000-row cap stays.
- loads.php: pass `rest` and `secs` through, and log a batch over 60 s with error_log (dataset, key, batch, rows, secs).
- crawler.py load_batch: send the `rest` rows again as the next batch, with its tests in workers/crawler.

Assumes: `Thresholds::get` returns null for an unlisted key, as the review states; the worker retries a batch with the same number only on a read failure.

FILES:

CHANGES:

QUESTIONS:
- Please supply `app/lib/Thresholds.php` (the GATES array) and `workers/crawler/crawler.py` (`load_batch`) so the budget setting and the worker's resend of `rest` can ship in this release.
