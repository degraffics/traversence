-- The standalone Bookkeeper (Work-queue #184): a person's notes, reconciliation entries (a provider's own figure) and the
-- status of each flagged item, with who and when, and their history. Create only, no rows changed: safe to run twice (R34).
-- Bookkeeper::ensure() makes the same where it hasn't run.
CREATE TABLE IF NOT EXISTS money_review_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_key VARCHAR(120) NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'flag', month CHAR(7) NOT NULL DEFAULT '', service VARCHAR(40) NOT NULL DEFAULT '', amount_micros BIGINT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'open', note VARCHAR(1000) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '',
  at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '', UNIQUE KEY item_key (item_key), KEY month (month)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS money_review_log (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_key VARCHAR(120) NOT NULL, at DATETIME NOT NULL,
  tz VARCHAR(64) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', what VARCHAR(40) NOT NULL DEFAULT '',
  before_v VARCHAR(255) NOT NULL DEFAULT '', after_v VARCHAR(255) NOT NULL DEFAULT '', note VARCHAR(1000) NOT NULL DEFAULT '', KEY item (item_key, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
