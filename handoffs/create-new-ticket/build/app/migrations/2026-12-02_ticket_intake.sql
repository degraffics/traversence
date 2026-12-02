-- Create new ticket (Jason's direction of 2026-12-02, through the CEO): the Work queue's intake drafts and their reference
-- files (app/lib/TicketIntake.php). Two new tables, each site's own; guarded, safe to run twice; no data, nothing changed.
CREATE TABLE IF NOT EXISTS control_ticket_drafts (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '',
  who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, intent VARCHAR(10) NOT NULL DEFAULT 'issue', ticket VARCHAR(12) NOT NULL DEFAULT 'work', gauge VARCHAR(80) NOT NULL DEFAULT '',
  what VARCHAR(400) NOT NULL DEFAULT '', why VARCHAR(400) NOT NULL DEFAULT '', source VARCHAR(255) NOT NULL DEFAULT '', tier TINYINT NULL, territory VARCHAR(20) NOT NULL DEFAULT '',
  goal TEXT NULL, in_scope TEXT NULL, out_scope TEXT NULL, needs TEXT NULL, checks TEXT NULL, done_when TEXT NULL, adrs VARCHAR(255) NOT NULL DEFAULT '',
  conflicts MEDIUMTEXT NULL, state VARCHAR(10) NOT NULL DEFAULT 'draft', task_id INT UNSIGNED NULL, prev MEDIUMTEXT NULL, last_act VARCHAR(255) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL, KEY state_at (state, updated_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS control_ticket_refs (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, draft_id INT UNSIGNED NOT NULL, task_id INT UNSIGNED NULL,
  at DATETIME NOT NULL, who VARCHAR(80) NOT NULL DEFAULT '', name VARCHAR(255) NOT NULL DEFAULT '', ext VARCHAR(8) NOT NULL DEFAULT '', size INT UNSIGNED NOT NULL DEFAULT 0,
  path VARCHAR(255) NOT NULL DEFAULT '', words MEDIUMTEXT NULL, read_ok TINYINT NOT NULL DEFAULT 0, removed_at DATETIME NULL,
  KEY draft (draft_id), KEY task (task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
