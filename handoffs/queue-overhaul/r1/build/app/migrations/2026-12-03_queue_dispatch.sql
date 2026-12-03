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
-- The Project Manager owns every ticket; the session working it is kept beside it (session, session_at), its area role is its
-- lane (added here where 2026-11-26's hand-off migration hasn't run), and each session's records on it (Jason, 2026-12-03).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'session');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN session VARCHAR(120) NOT NULL DEFAULT \'\'', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'session_at');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN session_at DATETIME NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_gauge_tasks' AND COLUMN_NAME = 'lane');
SET @q := IF(@c = 0, 'ALTER TABLE control_gauge_tasks ADD COLUMN lane VARCHAR(40) NOT NULL DEFAULT \'\'', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
CREATE TABLE IF NOT EXISTS control_ticket_sessions (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
  session VARCHAR(120) NOT NULL DEFAULT '', role VARCHAR(80) NOT NULL DEFAULT '', kind VARCHAR(12) NOT NULL DEFAULT 'start', body TEXT NULL, answered_at DATETIME NULL,
  KEY task_at (task_id, at), KEY open_q (kind, answered_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
