-- #2031: one row per system-made Work-queue ticket (its path and the ticket it is about), read by TicketGuard's one-per-cause and growth
-- checks. Add-only, safe twice; TicketGuard::ensure creates the same table where this hasn't run yet.
CREATE TABLE IF NOT EXISTS ticket_guard (
  task_id INT UNSIGNED NOT NULL PRIMARY KEY,
  path VARCHAR(80) NOT NULL,
  subject INT UNSIGNED NOT NULL DEFAULT 0,
  at DATETIME NOT NULL,
  KEY path_at (path, at),
  KEY subject_path (subject, path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
