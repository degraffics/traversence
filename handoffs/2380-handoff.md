# Hand-off: #2374 done, #2380 at Build (2026-12-24, builder session_01CXLi5kzMCLnwJ34QqnHrwU)

Handoff point: #2374's release session-door-2374 is Live (release #841, byte-checked, sync 5825b27), its final gate Go (PM move 21066); its claims are returned. #2380's Planning is Go (PM move 21067). The builder hands off here because its context is past R6's 200k: a fresh session builds #2380.

## #2374 (done)
- Live: support_move.py new / record (SupportRun::fromGit → SupportIntake::receive('session') / SupportIntake::record), the map's session and system sources, SupportIntake::linkWork from GaugeTasks::add and fromGit, support_tickets.intake_key.
- Used: support ticket TRV-20261224-00001 (#19, "Ticket the playbook fix", Work #2373); stays off the pause allow list (PM, move 20950).
- Gates (recorded after Live; incident on #2263, move 20963): ADR manager 20959, CTO 20961, Release & QA 20958 → re-run Go 21064; PM final Go 21066.

## #2380 (next: Build) — support ticket TRV-20261224-00002 (#20)
- Plan: handoffs/2380-plan.md (PR #2867), with the ADR manager's re-check (21004), the CTO's re-review (21005) and Tier IV ruling (21006). Build every condition by name:
  - 21004: the new watchdog branch runs before the existing "waiting for %" timeout (SupportRun.php:447); no_dead_ends.php tests it.
  - 21005/21006 (a) one shared follow test for onTask and the watchdog: Work ticket open (cleared_at, undone_at NULL) and active within WAIT_HOURS; (b) the :447 timeout query excludes "waiting for Work #%"; (c) onWork('closed') also from GaugeTasks::pmEvent (withdraw() :220), plus undo, clearFix, the clear near :985; no_dead_ends.php tests each exit; only code writes the follow marker.
  - 21006: the ADR manager records the change in decisions/0184 §5 (a note citing 21006).
  - Points 1, 3, 4, 5 as in the plan's revised section ($made flag; dateless ids in SupportIntake::record, SupportRun support-batch, website/api/queue-pull.php, TestAccounts; session tier 1-4 / priority 2-4, "critical" dropped; GET_LOCK 'si:'.md5(key) in finally, 1060/1061 from errorInfo[1]).
  - Also in scope (PM, 21067): why live-read run 51625869870 ended "cancelled" after both page reads (live-read.yml: its concurrency group or timeout?).
- After Build: the CTO and the Release & QA Lead review it, each as its own agent, each condition checked by name; no page changes are planned (FAQ text only if a visible statement changes). Send only after every gate is Go; send the PM each gate's result as it lands.

## How to test here
- MariaDB: `apt-get install -y mariadb-server`, `(mysqld_safe --user=mysql &)`, user tv/tv, databases tvtest (support tests: MYSQL_TEST_DSN='mysql:host=127.0.0.1;dbname=tvtest' MYSQL_TEST_USER=tv MYSQL_TEST_PASS=tv) and lv_main (send.py's e2e chain test: it reads DB_* from the env or from the .env four folders above its app/lib copy, /.env for a /tmp/e2e-* copy).
- The live mirror carries app/data/support-paused.json: tests needing no pause skip; copy sync-app and remove it for those.
- The e2e chain test fails "critical now" and "flow r3" on the live copy alone too (send.py only refuses new failures); "flow r4" and "flow 2032" flake between runs.

## What the system learned
- send.py's checks (zip check, named tests, map check, e2e chain) are not the stage gates: the stage reviews (ADR manager, CTO, Release & QA) and the PM's Go are separate and nothing in code checked them before #2374's send (incident, move 20963). A check that refuses a send without the ticket's recorded gate moves would make this code, not memory.
- rules_check's FAILURE-IS-A-TICKET reads a fix only as `SupportIntake::receive('system', ...)` written out, not `self::receive`.
- A Done-when clause must name a page and its words, a test or a live-read read (queue.py done-when refuses others).
- The allow rule for send.py (PR #2842) matches only a command that starts with the variables or the script: no `export … &&` or `timeout` prefix.
