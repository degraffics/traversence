-- Design before build, with the specialists (queue move 25, part a; app/lib/DesignGate.php): each step of a ticket's design
-- review (the designer's mockup, each specialist's review, the Project Manager's approval, who is named), kept with who and
-- when. Add-only, safe to run twice; DesignGate::ensure() makes the same table where this hasn't run.
CREATE TABLE IF NOT EXISTS control_design_reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  task_id INT UNSIGNED NOT NULL,
  at DATETIME NOT NULL,
  tz VARCHAR(64) NOT NULL DEFAULT '',
  kind VARCHAR(10) NOT NULL,
  role VARCHAR(40) NOT NULL DEFAULT '',
  verdict VARCHAR(10) NOT NULL DEFAULT '',
  note TEXT NULL,
  ref VARCHAR(1000) NOT NULL DEFAULT '',
  who VARCHAR(120) NOT NULL DEFAULT '',
  KEY task_at (task_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
