# tools/

The index of this folder, moved from the root README to keep it a short map (CLAUDE.md R9, 2026-12-02). Keep it current when
folders are added, moved or removed. `page-audit/` and `batch/` are in the root README.

| Folder or file | What it is |
|---|---|
| `tools/page-audit/ticket.py` | No work without a ticket (Jason, 2026-11-28): `send.py` refuses a release.json without `"ticket"` (its Work-queue id, or a seeded ticket's exact title), `tools/batch/batch.py` a job without one (`test_send_ticket.py`) |
| `tools/task-seed-tests/` | The Work queue's seeds on MariaDB: `seed4.php` (the goals, 20 checks), `seed5.php` (every current item a ticket at its real phase, 24 checks), `seed6.php` (one ticket per agent in the CEO's wave order and the session manager's tickets, 20 checks), `seed8.php` (the tickets for Jason's direction of 2026-12-02, rows added only, 12 checks), `seed9.php` (the Work queue back under control: closed as live, merged, claims returned, due dates, late by due date, 29 checks), `seed11.php` (every piece of work on the queue with who works it, 9 checks) |
| `tools/public-lock-tests/lock.php` | The public view lock (#748, the build; #749, Jason's ruling; decisions/0181 §4's notes of 2026-12-16; `app/lib/PublicLock.php`), 44 checks on a site copy (the live mirror with the build over it): missing or broken state reads locked; Release waits for #747 (page-shell's unconditional noindex); Release, read back, robots.txt, the guided submission with no keys, nothing sent from staging, I've submitted it and its Undo; Put the lock back restores all; the FAQ's {lock}/{open} lines; Search Console and Bing Webmaster Tools as their own free entries linked to the release; the console greyed for anyone but the Founder |
| `tools/pm-run/` | The deciding PM (#2035; Jason's rulings of 2026-12-16, move 13497; `.github/workflows/pm-run.yml`): `triage.py` (Part 1, triage: the queue in batches of like tickets, the PM's brief and one verdict per ticket, its check, the executives' spot-check sample and brief, the one reviewed apply's plan with each verdict as a note; `test_triage.py`); `tools/deciding-pm-tests/deciding_pm_db.php` (MariaDB: `queue.py pm 2035 on|undo` turns the stage dispatch's switch off and back, the apply's notes recorded quietly, safe twice) |
| `tools/pm-task/` | The PM's task calls (decisions/0182 §2; `.github/workflows/pm-task.yml`): `outcome.py` (the payload check, the verdict, the outcome posted to the ticket; `test_outcome.py`), `apply_draft.py` (#628: an apply call's draft applied by code, each OLD block exactly once, nothing written on a refusal; `test_apply_draft.py`), `task-call-test.php` (TaskCall's brief, dispatch, claims gate and failures), `land.py` (#628: an apply's release landed on main by code: its PR merged, rebuilt on main with deliveries/README.md regenerated when it conflicts on generated files; "done" only when the zip is in main's history; `test_land.py`), `stale-apply.php` (#628, MariaDB: a draft gone stale at apply is redrafted, neither a failure nor a help request), `mockup_shot.mjs` (#628 R4: a mockup call's HTML rendered at 1280 and 390, a sideways scroll at 390 failing it; `--live` takes a public page signed out); `tools/queue-tests/design-calls.php` tests the mockup and design-review calls on MariaDB |
| `tools/queue-dispatch-tests/stall-route.php` | Help plan G1 (#628): the stall's ask starts the call its stage fits (never a verify before Live), a stall's help request never holds calls, and the G1 data fix (answers only those, backed up, twice, Undo); 24 checks on MariaDB: `php stall-route.php <root>/app [the migration]` |
| `tools/w0-tests/` | W0 Indexer's tests: `frontier.php` (the frontier on a real MySQL or MariaDB: normalizing, batches and receipts, junk, the machine's call, priority, pages' answers, verdicts and Undo, skip rules, the size guard) |
| `tools/control-board-tests/` | decisions/0171's tests, one file per Control Board release; index in its README |
| `tools/notify-tests/` | decisions/0172's tests (the one dispatcher, mail, push, Pulse); index in its README |
| `tools/design-tests/` | The design releases' tests (`design/css-theme-brand.md`); index in its README |
| `tools/trip-tests/` | Trips' tests (decisions/0174); index in its README |
| `tools/dispatcher-tests/` | decisions/0176's tests (the alarm thread, Fix it, uploads); index in its README |
| `tools/dispatch-tests/` | Ticket #608's tests: the scheduler's dispatcher (three classes, expiring locks, set-aside with back-off); index in its README |
| `tools/order-tests/` | Orders' tests (order management, ordering releases, the rulings); index in its README |
| `tools/place-tests/` | Places' tests (Wikidata, the Census backup); index in its README |
| `tools/listing-tests/` | Business listings' tests (claims, review, hidden listings); index in its README |
| `tools/team-tests/` | Piece 2's tests (decisions/0179); index in its README |
| `tools/search-tests/` | Search's tests (the launch plan's C.1, C.4); index in its README |
| `tools/event-tests/` | Events' tests (decisions/0134's minimum and participants): `events.php` and `portal.cjs` (E1, the host's form), `events-public.php` and `event-page.cjs` (E2, the event page), `events-parts.php` and `portal-parts.cjs` (P1, invitations and offers), `event-parts-page.cjs` (P2, Taking part on the event page) |
| `tools/posts-tests/` | `pdo-error.php`: user/api/posts.php's database errors logged, never shown (8 checks, no database) |
| `tools/path-checker-tests/` | The path checker's own tests (the launch plan's C.2); index in its README |
| `tools/release-tests/` | The release pipeline's record in git: `record.php` (a release record refused as stale is read and written again; one that won't save is said on its card and saved by the 10-minute job; Release #301's missing Live, 2026-11-26; 15 checks, a fake GitHub) |
| `tools/notify-founder-tests/` | notify-founder's test: `founder.php` (the site emails the Founder itself: today's batch, a Tier 3 decision and the session manager's messages, each once, to the Founder alone, never from staging; 15 checks on MariaDB) |
| `tools/config-rail-tests/` | config-rail's test (Jason, 2026-11-25: System Configuration's pages in the side menu): `config-rail.cjs` with `router.php` (the real shell and menu at 1280 and 390: order, current page, greyed with why, 20 checks) |
| `tools/piece3-tests/` | Piece 3's tests (decisions/0179 rule 2); index in its README |
| `tools/staging-tests/` | decisions/0165's tests (staging in safe mode); index in its README |

- tools/batch/batch.py now writes its own Work-queue records: submit adds a `start` move (batch id, models, job ids, estimate, --max-usd) and fetch a `result` move (ended, cost, BLANK count, output paths, first ~600 chars) per ticket, one commit each via queue.py, no session step; who = QUEUE_AS, else "Batch (<batch id>)".
- Pass `fetch --jobs jobs.jsonl` so each answer reaches its ticket. If the record can't be written, answers stay saved, a warning prints `queue.py batch <moves file>` to run by hand, and the exit is non-zero; `--no-record` is for tests only.
- Tests: `python3 tools/batch/test_batch_records.py` (no network).
