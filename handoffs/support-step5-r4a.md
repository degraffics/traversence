# Support queue step 5, r4a (ticket #2263): Diagnostic, Escalate, add task / task done, Mark Done + the #791 check's fixes

Zip `handoffs/support-step5-r4a.zip`; screenshots `handoffs/support-step5-r4a/` (1280 and 390). Tests `tools/support-step5-tests/r4a.php`, `r4a.mjs` (and the older files, updated for the new signatures). `release.json` carries `"more": r4b, r5`.

## What is built
- `SupportQueue`: `diagnose()` (ADR check through `AdrCheck::run` with a test seam, then the duplicate check; two thread lines with evidence; reruns add), `duplicates()`, `escalate()` (engine `escalate` + a route line, one transaction), `markDone()`, `markDoneWhy/escalateWhy/diagnoseWhy/taskWhy` (the buttons' disabled titles), `notTheBuilder()` (the owner or whoever marked it done can't verify), `after()` (what follows a committed move; `apply()` now runs inside a caller's transaction and the caller calls `after()`).
- Fixes: `addTaskAll` returns `['added','skipped','tickets']` and skips merged/Closed; `link()` wait is one transaction; `unmerge()`/`link()` need a reason, on both threads.
- Page: Diagnostic, Escalate (TvAsk.ask panel for the reason), `+` add task in place, task checkbox (TvAsk.ask for the evidence), Mark Done (TvAsk.gate), phone bar Save + Mark Done + a ⋯ menu (Escalate, Respond), 44px; thread folded at 390 with a "Latest:" line, latest 3 on desktop, Show all (n) only when entries are hidden; the move panel closes with Esc and outside click.
- API acts: diagnose, escalate, task_add, task_done, mark_done; unmerge/link take `reason`.

## What the system learned
- The live app has no `app/migrations/`: anything that reads a migration file at run time works in a lay that has it and dies live (the blank Support page, release #792). Test on a tree laid exactly like the mirror (`route.php`).
- `tv-ask.js` replaces every `[data-tv-status]` element at load with a visible "Success:" note, so an empty placeholder with that attribute becomes a stray note and a script that later writes to it hits null. Use `TvAsk.say`.
- A closed `<details>` menu's buttons still have an `offsetParent` in Chromium: test `closest('details:not([open])')` to decide whether an anchor is shown.
- A test with `a && b || c` can pass for the wrong reason: wrap the `||`.
- apply() inside a caller's transaction must defer its post-commit effects (logbook, resume waiters) to the caller.
