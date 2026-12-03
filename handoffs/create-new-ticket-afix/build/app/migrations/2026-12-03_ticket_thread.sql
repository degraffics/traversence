-- Create new ticket as a conversation (the A-fix; decisions/0180's note of 2026-12-02 ~22:20 UTC): the thread's messages,
-- and on each draft the tier the PM's rules inferred (pm_tier, what approvals teach it) and the fields a person set (kept).
-- Create only, guarded for Bluehost's MySQL (R34): safe to run twice. TicketIntake::ensure() makes the same where it hasn't run.
CREATE TABLE IF NOT EXISTS control_ticket_drafts (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '',
  who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, intent VARCHAR(10) NOT NULL DEFAULT 'issue', ticket VARCHAR(12) NOT NULL DEFAULT 'work', gauge VARCHAR(80) NOT NULL DEFAULT '',
  what VARCHAR(400) NOT NULL DEFAULT '', why VARCHAR(400) NOT NULL DEFAULT '', source VARCHAR(255) NOT NULL DEFAULT '', tier TINYINT NULL, territory VARCHAR(20) NOT NULL DEFAULT '',
  goal TEXT NULL, in_scope TEXT NULL, out_scope TEXT NULL, needs TEXT NULL, checks TEXT NULL, done_when TEXT NULL, adrs VARCHAR(255) NOT NULL DEFAULT '',
  conflicts MEDIUMTEXT NULL, state VARCHAR(10) NOT NULL DEFAULT 'draft', task_id INT UNSIGNED NULL, prev MEDIUMTEXT NULL, last_act VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL, KEY state_at (state, updated_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS control_ticket_msgs (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, draft_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
  tz VARCHAR(64) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', role VARCHAR(8) NOT NULL DEFAULT 'person', body MEDIUMTEXT NULL, ref_id INT UNSIGNED NULL,
  ai TINYINT NOT NULL DEFAULT 0, cost_micros INT UNSIGNED NOT NULL DEFAULT 0, KEY draft (draft_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_ticket_drafts' AND COLUMN_NAME = 'pm_tier');
SET @q := IF(@c = 0, 'ALTER TABLE control_ticket_drafts ADD COLUMN pm_tier TINYINT NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'control_ticket_drafts' AND COLUMN_NAME = 'kept');
SET @q := IF(@c = 0, 'ALTER TABLE control_ticket_drafts ADD COLUMN kept VARCHAR(255) NOT NULL DEFAULT \'\'', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
