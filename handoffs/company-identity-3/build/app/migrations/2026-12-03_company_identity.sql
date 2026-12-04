-- Company identity (Work-queue #218): Traversence's own EIN, sealed (MarketPay::seal, only its last 4 in the clear), and
-- the IRS's CP 575 letter on the record; every entry, replace, put-back, full view and document opened is logged.
-- Add-only and safe twice (R11, R34). app/lib/CompanyIdentity.php::ensure() makes the same tables.
CREATE TABLE IF NOT EXISTS company_identity (
  fact VARCHAR(20) NOT NULL PRIMARY KEY,
  sealed TEXT NULL,
  last4 VARCHAR(4) NOT NULL DEFAULT '',
  prev_sealed TEXT NULL,
  prev_last4 VARCHAR(4) NOT NULL DEFAULT '',
  doc_path VARCHAR(255) NOT NULL DEFAULT '',
  doc_name VARCHAR(160) NOT NULL DEFAULT '',
  doc_bytes INT NOT NULL DEFAULT 0,
  uid INT NOT NULL DEFAULT 0,
  who VARCHAR(80) NOT NULL DEFAULT '',
  at DATETIME NULL,
  tz VARCHAR(64) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS company_identity_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fact VARCHAR(20) NOT NULL,
  what VARCHAR(20) NOT NULL,
  last4 VARCHAR(4) NOT NULL DEFAULT '',
  uid INT NOT NULL DEFAULT 0,
  staff_id INT NOT NULL DEFAULT 0,
  who VARCHAR(80) NOT NULL DEFAULT '',
  at DATETIME NOT NULL,
  tz VARCHAR(64) NOT NULL DEFAULT '',
  note VARCHAR(255) NOT NULL DEFAULT '',
  KEY fact (fact, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
