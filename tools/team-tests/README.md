# Piece 2's tests (decisions/0179; handoffs/piece2-team.md §12)

Run on MariaDB or MySQL, with a root that holds `app/` (the mirror's `sync-app` with the release's `app/` laid over it) and
`website/` (the mirror's `sync-storage/js` at least), and a `.env` two folders above the root (`Database::envPath`:
four folders up from `app/lib/`) naming `DB_DATABASE=lv_main`.

- `roster.php` (P2-2, the Team): the schema and its seed each run twice; 33 roles, 9 working, 11 advocates, 13 on standby;
  an edited role never written over; `Access::canAs` against the rules for every level and department; advocates and the
  Founder never act; Edit with History; the status and its way back; the tool `config/team` (groups, filters, drawer,
  actions). 51 checks: `mariadb -e 'DROP DATABASE IF EXISTS lv_main; CREATE DATABASE lv_main' && php roster.php <root>/app`.
- `roster.cjs` with `router.php` (P2-2 rendered at 1280 and 390): groups closed until opened (phones too), one page for five
  group rows, the drawer and its words, ×, Esc and a click outside, Put on standby and Make active through the drawer's form,
  History in place, no sideways scroll, no page error. 40 checks: `node roster.cjs <root> [shots dir]`.
- `tickets.php` (P2-1, ticket types and stages): over `before-schema.sql` (the Work queue as live before Piece 2), the two
  migrations run as the site runs them, twice; today's tasks staged; Add a task by type; each Work gate, one stage at a
  time, back with a reason; the system's own moves (release named, live, steps confirmed; no steps; no stage as #281); a
  Resolution's brief, Send, the answer, its precedent and its close; counts, the gauge and `report()`. 48 checks:
  `php tickets.php <root>/app` (it resets lv_main).
- `tickets.cjs` with `board-router.php` and `tickets-seed.php` (P2-1 rendered at 1280 and 390 on the board): rows' type and
  stage, the Tier 3 first, the Team icon, the filter, Add a task by type, a Work ticket's strip and gate, No decision
  applies, Move, ✎ back, the Decision Brief, Choose B and its precedent. 60 checks: `node tickets.cjs <root> [shots dir]`.
- `old-suites.sh` with `tickets-migrate.php`: the Work queue's own suites (work-queue 84, task-scope 44, task-adrs 32) over
  this build, their seeds running Piece 2's migrations too: `bash old-suites.sh <root>`.
- `runner.php` (P2-3, the runner): nothing and no log on live, off until On, the lock, one step a run and an hour's gap, never a
  person's ticket, the Project Manager's gate, the System Architect's build brief and `report()`, the Translator's proposal,
  Undo and a second Undo refused, Accept (a person's Edit) once, a role on standby, Permissions refusing, no outside call or
  paid AI, no SQL on landmarks or nations, the queue's tables records and their links, the job QUIET and staging only. 32
  checks: `php runner.php <root>/app` (it resets lv_main).
- `runner.cjs` with `runner-seed.php` (P2-3 rendered at 1280 and 390): a run's line with Undo, pressed; a proposal with Accept,
  pressed. 22 checks: `node runner.cjs <root> [shots dir]`.
- `audit.php` (P2-4, the daily audit): its sources (Site health from the cached report, a late job, an open alarm), one Audit
  ticket per finding, tiers by 0179, nothing doubled, the second look (confirmed opens Work or a Resolution; gone is cleared),
  the Audit closing with its ticket, Undo, Permissions, live and off doing nothing, the job, Run the audit now. 21 checks:
  `php audit.php <root>/app` (it resets lv_main).


## Index (moved from the root README, 2026-11-28)

Piece 2's tests (decisions/0179; `handoffs/piece2-team.md` §12; its README): `roster.php` + `roster.cjs` (the Team), `tickets.php` + `tickets.cjs` (ticket types and stages), `runner.php` + `runner.cjs` (the staging-only runner, the ceiling, the Tier 3 flag), `team-head.cjs` (the Team page's decision tree and how far agents work), `audit.php` (the daily audit, Tier 3 by what a finding touches), `batch.php` + `batch.cjs` + `batch_py.py` (P2-5: the daily batch and emailed answers), `fence.cjs` with `fence-seed.php` (P3-6: the fence's line on a ticket's page at 1280 and 390), `old-suites.sh` (the Work queue's own suites over Piece 2), `rollback.sh` (a release's Roll back proved on the bench)
- `test-ticket.php` + `test-ticket.cjs` (Run a test ticket, TeamVet; Jason, 2026-11-28): never on live, refused in words with the
  way forward where a role can't run yet, one test ticket through the real `TeamRunner::run`, the result and its cost shown and
  kept, nothing left in the queue; 45 checks on MariaDB and 26 at 1280 and 390: `php test-ticket.php <root>/app`,
  `node test-ticket.cjs <root> <shots>`.
- `team-pm.php` + `team-pm-db.php` (agent 01, the Project Manager's sequence and stall steps; held for a Founder ruling): 50 checks
  without a database, 9 on MariaDB in staging mode.
- `rules.php` (the "rules" release; Jason's ruling B, 0180 §2): every step in `handoffs/team-agents-rules.md` is in TeamRunner's rules
  word for word and nothing else is, the fingerprint changes once and BUILT keeps it, a step without code does nothing; 24 checks:
  `php rules.php <root>/app <live TeamRunner.php>`.
- `built-keeps.php`: an agent's own release keeps the decision tree's approval (the same fingerprint, STEPS, STEP_AT and costs as the live TeamRunner.php; BUILT is the live list plus its steps; 6 checks, no database). Run: `php built-keeps.php <the release's TeamRunner.php> <the live TeamRunner.php> <step>…`
- `wave1-levels.php`: wave 1's Permissions levels under the Founder's ruling of 2026-11-28 (exactly the listed levels, once, a person's level left alone, the logbook's words, the way back; 10 checks on MariaDB). Run: `php wave1-levels.php <root>/app <the migration>`
- `release-summary.php`: live's read-only release summary for staging's Team (agent 02's fix; Tier 4, the IT lane, 2026-12-02): verdicts never details, verbs never SQL, staging writes nothing, a missing table never stops a save; 18 checks as live, 3 with `STAGING=1`, on a bench MariaDB. `team-release-watch-db.php`'s bench part (`TV_BENCH=1`) now runs with no `site_releases` table, as on staging (37 checks).
- `team-schema-db.php` (agent 07, the Schema & Migration Guards' schema step): its rule entry, its rule on summaries in memory, and on a bench (`TV_BENCH=1 STAGING=1`) the whole step with no `site_releases` table; 36 checks.
- `agent-level.php`: an agent's own Permissions level (waves 2 to 4): exactly the listed level, once, a person's level left alone, one logbook line, no higher than its step asks; 8 checks on MariaDB. Run: `php agent-level.php <root>/app <the migration> <slug> <level> <dept or ''> <step>`.
- `team-privacy-db.php` (agent 08, the Privacy & Decision 0066 Guards' privacy step): its rule entry, its rule in memory, and in staging mode a proposal, Accept's one check ticket, never a check of its own check ticket, Dismiss; 23 checks.
- `levels-waves.php`: waves 2 to 4's levels in one release (the rule list's last table): exactly the listed levels, a level already held or given by a person left alone, twice more nothing, each the step's own minimum; 13 checks on MariaDB. Run: `php levels-waves.php <root>/app <the migration> handoffs/team-levels-waves-2-4/levels.json`.
- `team-editorial-tests.php` + `team-editorial-db.php` (agent 12, the Editorial Director's editorial step): 36 checks without a database (`TRV_LIB=<root>/app/lib`), 20 on MariaDB in staging mode (its lane only, one proposal, Accept adds each step once, Dismiss never again).
- `team-content-tests.php` + `team-content-db.php` (agent 13, the Front-End Content Writers' content step): 23 checks without a database (run from a root that holds `app/lib/TeamContent.php`), 19 on MariaDB in staging mode (the Editorial lane at Planning only, once per ticket, Accept fills only what is empty).
- `team-simplicity-db.php` (agent 26, the Simplicity Guardian's simplicity step): its rule entry, its rule in memory, and in staging mode a proposal, Accept's one split ticket, never its own split, Dismiss; 24 checks.
- `team-flow-db.php` (agent 27, the Public UI/UX Designers' flow step): its rule entry, its rule in memory, and in staging mode a proposal, Dismiss is final, Accept adds one step once; 27 checks.
- `team-triage-service-db.php` (agent 28, the Customer Service Manager's triage-service step): its rule entry, its rule on tickets, and in staging mode a proposal, Accept's logbook line with nothing changed on the ticket, once per ticket; 23 checks.
- `team-support-db.php` (agent 29, the Customer Support Specialists' support step): its rule entry, the friction a report's words show, and in staging mode a proposal (an answer, or a standing notice at three shared reports), Accept's logbook line with nothing sent or changed, once per ticket; 20 checks.
- `team-order-check-db.php` (agent 30, the Order & Fulfillment Lead's order-check step): its rule entry, the checks a ticket's words and targets name, and in staging mode a proposal, Accept writing the checks as Done when only while it's empty, once per ticket, no money moved; 24 checks.
- `team-tier4-eng-db.php` (agent 31, the Chief Technology Officer's tier4-eng step): its rule entry, the territories a ticket's targets touch, and in staging mode a proposal with the Prior Ruling Check, Accept's logbook lines with nothing changed on the ticket, once per ticket; 23 checks.
- `team-tier4-data-db.php` (agent 32, the Chief Information Officer's tier4-data step): its rule entry, what a ticket touches in data and privacy (targets and SQL words), and in staging mode a proposal with the Prior Ruling Check, Accept opening the review's ticket under the original, never a review of a review, once per ticket; 27 checks.
- `team-tier4-mission-db.php` (agent 33, the Chief Marketing Officer's tier4-mission step): its rule entry, its three lanes, what a ticket touches or names, and in staging mode a proposal with the Prior Ruling Check, Accept's logbook lines with nothing changed on the ticket, once per ticket; 22 checks.
- Wave 4's other nine (agents 34 to 42, sent as one release with 31 to 33, `handoffs/team-wave-4/`), each its rule entry, its rule on tickets and in staging mode a proposal, Accept and once per ticket: `team-tier4-money-db.php` (22), `team-triage-accounting-db.php` (24; a refund record only, nothing paid back), `team-billing-check-db.php` (24), `team-triage-marketing-db.php` (24), `team-triage-sales-db.php` (24), `team-brand-db.php` (23), `team-seo-db.php` (28), `team-onboarding-db.php` (26), `team-retention-db.php` (29).
- `tick-lease.php` (#604, the regression of release #445): the runner's lock is a lease (team_settings `tick_lock`): a fresh one
  refuses a second run, a stale one (past `LOCK_STALE_S`) is taken over and recorded "Stale lock cleared", a run that exits gives
  it back, a run whose lease was taken stops, nested takes are given back by the outermost, MySQL's old `GET_LOCK('team_tick')`
  held elsewhere blocks nothing; draftBatch collects at most 3 tickets a run, P1 and newest first, resumes where it stopped,
  waits before re-collecting, and stops at the budget. 30 checks: `php tick-lease.php <root>/app` (it resets lv_main).
