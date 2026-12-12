-- #1200's rework (the CEO's plan change, move 10459; the Founder's "done now", move 10372; decisions/0183 §9): the one scheduler call
-- switched on by its release. The dispatcher runs ('_dispatch' = 'run'), and the next sync (any job's start within the minute: its
-- hourly mark '_sync' is cleared) places the one cron line and hands each ready job's line to it (Scheduler::handOver), keeping a job
-- the readiness check doesn't read ready on its own line. Until a job's line is handed the dispatcher doesn't run it, so none runs
-- twice. job_setup lives in the main database (DataMove::GROUPS doesn't move it; R34). Safe twice.
-- Undo: System Configuration -> Scheduled tasks -> One scheduler call -> "Undo: a line per job" (Scheduler::fromDispatcher): measure
-- mode again, every handed line put back at its saved preset, the one call's line removed (never the mode
-- alone: a handed job would then run nowhere).
-- data_reason: the Founder's "done now" for #1200 (move 10372): the switch to one scheduler call is the ticket's own deliverable, shipped
-- as its gated release, never by hand. Two rows of job_setup touched (the mode set, the hourly sync mark cleared); the runner copies
-- job_setup first (decisions/0162: Restore on Database updates, 14 days).
CREATE TABLE IF NOT EXISTS job_setup (job VARCHAR(40) NOT NULL PRIMARY KEY, state VARCHAR(10) NOT NULL, at DATETIME NOT NULL);
REPLACE INTO job_setup (job, state, at) VALUES ('_dispatch', 'run', NOW());
DELETE FROM job_setup WHERE job = '_sync';
