-- The Work queue's push dispatch (Jason, 2026-12-03 §1; QueueDispatch): on each ticket, its hold's reason (the amber badge),
-- when the Pre-Build Scope Gate last ran (the 1-hour cadence) and when it was last offered to the session manager (Ready to
-- Run). Guarded add column only, for Bluehost's MySQL (R34): safe to run twice; no rows changed. QueueDispatch::ensure() adds
-- the same where it hasn't run.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'hold');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN hold VARCHAR(400) NOT NULL DEFAULT \'\'', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'hold_at');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN hold_at DATETIME NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'offered_at');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN offered_at DATETIME NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
