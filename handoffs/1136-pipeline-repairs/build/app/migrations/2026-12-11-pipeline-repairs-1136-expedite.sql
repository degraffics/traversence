-- app/migrations/2026-12-11-pipeline-repairs-1136-expedite.sql: the Work queue's expedite flag (ticket #1136, pipeline repairs;
-- approved by the CEO with the Founder, 2026-12-11, on the scope call's suggestion in queue move 7895). On each ticket: when it was
-- expedited (taken next, ahead of the queue's order) and the Founder's recorded direction it cites. Guarded add column only, for
-- Bluehost's MySQL (R34): safe to run twice; no rows changed. QueueTruth::ensure() adds the same where it hasn't run.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'expedited_at');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN expedited_at DATETIME NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'expedited_why');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN expedited_why VARCHAR(255) NOT NULL DEFAULT \'\'', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
