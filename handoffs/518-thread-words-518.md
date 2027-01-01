# thread-words-518: the support thread's system lines in plain words (support #518, key sm-thread-words)

Request: support move 2828 (CTO), with the design gates' follow-ups 2310 (`undo: line #3`), 2939 (`line #15`), 3177 (`(TRV-0012)`) and 3516 (`(st-pm)`).
Built on Sync: 2027-01-01 17:45 UTC (mirror c41396d), after #568. Zip `releases/handover/thread-words-518-3.zip` (replaces thread-words-518 and -2; the design fixes of move 4239).

## What changed (page words only; every stored line unchanged)
- `app/lib/SupportRun.php`: `threadWords()` (new) says a thread line in staff words: the stop rule's Retry and No-go lines, an Undo and a refused
  Undo, SupportSettle's "Undo of line #N (a … by code)" reasons, `task #N` (named by its kind from the ticket's tasks), `line #N`, a run's call id.
  `whoWords()` (new) drops an internal id or staff code from a name. `taskKind()` (new) is staffWords' own task naming, moved into one helper (same output).
- `app/admin/support-ticket-console.php`: each system line (`SupportRun::systemLine`: kind `action` or `status`) goes through `threadWords` after the
  title lines (#2563, unchanged); a reply, a note or other recorded words are shown as written. Who (names only) and "Latest" use the row's words.
- Move 4239's fixes (-3): the Queued line in run()'s stored shape reads "Queued for the <agent>'s session: <the task by its kind>; it shows Running…";
  a No-go's "<Role> (code) could not do it:" lead is said once; inside `threadWords`, a page action's words and an Undo's why stay as the person wrote them. The ▾ row still shows the stored line whole (B2), so nothing is lost.
- FAQ `180-work-queue/0187-support-thread-plain-words.md`.

Why display-only: code and tests find lines by their stored words (`LIKE 'Applied (%): undo: line #%…'`, `'Retry 1 of 1: task #…'`), so the
stored text stays; older lines read plainly too.

## Sources
- R23, R25 (CLAUDE.md), decisions/0184; admin-words-1503 (release #941: record numbers out of staff text); PM design move 2078 (no code names in staff words).

## Admin's test
- Retry: "The Project Manager's decision runs once more, try 1 of 1: its last run stopped, and the No-go line says why." Nothing to press; Run stays on the task row.
- No-go: "The Diagnostic stopped with a No-go: <why>." The stopped task's question line follows, as before.
- Undo: "Undo by Ann Lee: the Editor pick is undone (was: Ann Lee). Why: …" with its Run and Escalate buttons as before.
- Refused Undo: "Project Manager's Undo was refused, so nothing changed: that line was already undone."

## Tests
- `tools/support-words-tests/thread_words.php <app>`: 30 of 30 (pure; 4d is run()'s real Queued shape; 7a–7e a person's words).
- `tools/support-words-tests/thread_words_shots.php <app> <out>` then `node thread_words_shots.mjs <out> <shots>`: 24 of 24 at 1280 and 390 on MariaDB
  10.11 with the real code (a person's reply with "line #12 (TRV-0012)" shown as written); renders `handoffs/518-renders/thread-words-1280.png`, `-390.png`. Rendered with test state; the live read happens on Live.

## What the system learned
- A words pass on stored record text goes in the page's words helper, not the writer: SQL and tests match the stored words, and old lines need it too.

## State at hand-off (2027-01-01 18:05 UTC, session_01CXLi5kPZfee144P6Gfw6B6, context ~170k)
- PR #3182, branch `claude/thread-words-518`, zip `thread-words-518-2` (sha256 ebc9b975…, Sync 17:45 UTC, after #568). All claims released.
- Design gate: **changes** (move 4239). To fix in a fresh builder, rebuilt on the newest Sync as `thread-words-518-3` (`"replaces"` both earlier zips):
  1. The Queued line: `SupportRun.php:~384` writes `Queued: <task> sent to <agent>'s session (call …)` with no colon before "sent", so the page reads
     "…runs again once. sent to Project Manager's session". Rewrite that stored shape in `threadWords` (e.g. "Queued for the Project Manager's
     session: <task kind>; it shows Running once the run confirms its start") and change test 4d to the real shape.
  2. A No-go's "<Role> could not do it: " lead repeats the reason: drop it in `$why`, as "<X> gave No-go: " is dropped.
  3. Apply `threadWords`/`whoWords` to system lines only (kind `action`/`status`, not `reply`, `note` or recorded words): people's words stay as
     written ("see line #12", "(TRV-0012)"). The Who column's `whoWords` still applies to agent names. Add a test line with a person's reply.
  Then re-render both sizes (`thread_words_shots.php` needs a local MariaDB: apt `mariadb-server php8.3-mysql`, `mysqld_safe`, db `lv_main`, user tv/tv).

## What the system learned (hand-off)
- A display-words helper must be tested on the stored shapes the writers actually produce (read the writer's line, not a guessed shape), and it must
  run only on system lines. A person's words are never rewritten (0164's "never overwrite a person's words" holds on the page too).
- When a release waits on another release that touches the same file, `git diff` your edit into a patch and apply it with `git apply --3way` on the new Sync. That gets the rebuild done in one step.

## Rebuild -3 (2027-01-01 18:25 UTC, session_01CXLi5jQpnpv3ZR96nbV6Ac)
- Move 4239's three fixes built on Sync 17:45 UTC (c41396d, still the newest), zip `thread-words-518-3` (sha256 4ed0207d86220874c33a3a9508fc840afbb4c34f29d9e4ccc758613aa6f80484),
  `send.py --check` clean. Claims: SupportRun.php and support-ticket-console.php (change, release thread-words-518-3), released at hand-back.
- Found by the render, not the guessed test: the decide run's No-go lead is "Project Manager (st-pm) could not do it:", with the agent's code in
  brackets; the lead pattern now allows it (test 2c2).
- Gates needed: planning, design, build.
