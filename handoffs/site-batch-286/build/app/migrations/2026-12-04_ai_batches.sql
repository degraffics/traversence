-- decisions/0182 release 1 (#286): the ledger of Message Batches the site sends itself (BatchRun). The estimate is reserved at submit and
-- settled at the result; the month's $50 batch limit counts this table, apart from the platform's $40 (ai_jobs). Add-only, safe to run twice.
CREATE TABLE IF NOT EXISTS ai_batches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  jobs_path VARCHAR(255) NOT NULL DEFAULT '',
  jobs TEXT NULL,
  batch_id VARCHAR(80) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'sending',
  est_micros BIGINT NOT NULL DEFAULT 0,
  max_micros BIGINT NOT NULL DEFAULT 0,
  cost_micros BIGINT NULL,
  by_who VARCHAR(80) NOT NULL DEFAULT '',
  tries INT UNSIGNED NOT NULL DEFAULT 0,
  next_at DATETIME NULL,
  error VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  done_at DATETIME NULL,
  KEY status_next (status, next_at),
  KEY month (created_at),
  KEY ticket (ticket),
  KEY ticket_file (ticket, jobs_path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
