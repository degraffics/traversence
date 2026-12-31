USE lv_main;
ALTER TABLE entities ADD ident_phone VARCHAR(20) NULL, ADD ident_name VARCHAR(160) NULL, ADD ident_addr VARCHAR(160) NULL, ADD ident_geo VARCHAR(12) NULL, ADD ident_live VARCHAR(100) NULL, ADD ident_at DATETIME NULL, ADD ident_checked_at DATETIME NULL;
CREATE TABLE identity_pairs (a_id INT, b_id INT, verdict VARCHAR(20), why VARCHAR(255), by_user INT, by_kind VARCHAR(20), at DATETIME, PRIMARY KEY (a_id, b_id));
CREATE TABLE identity_merges (id INT AUTO_INCREMENT PRIMARY KEY, keep_id INT, drop_id INT, why VARCHAR(255), by_user INT, by_kind VARCHAR(20), run_id INT, moved LONGTEXT, at DATETIME, undone_at DATETIME NULL, undone_by INT NULL);
