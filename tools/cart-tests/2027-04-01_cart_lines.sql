-- The cart's lines (#2372 R3a-1; round 33 of design/2372-cart): saved for later, remove with Undo (the line is kept,
-- never money: decisions/0154's note), the price recorded at add (the line that says when it differs), and the domain re-check's throttle.
-- cart_plans and qr_issued are in the main database (neither is in DataMove::GROUPS). Adds columns only; safe to run twice
-- (R11, R34: guarded with information_schema, no IF NOT EXISTS inside ALTER TABLE).
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cart_plans ADD COLUMN unit_cents INT DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_plans' AND COLUMN_NAME = 'unit_cents');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cart_plans ADD COLUMN saved_at DATETIME DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_plans' AND COLUMN_NAME = 'saved_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cart_plans ADD COLUMN removed_at DATETIME DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_plans' AND COLUMN_NAME = 'removed_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cart_plans ADD COLUMN checked_at DATETIME DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_plans' AND COLUMN_NAME = 'checked_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE cart_plans ADD COLUMN gone_why VARCHAR(160) NOT NULL DEFAULT ''''', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_plans' AND COLUMN_NAME = 'gone_why');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE qr_issued ADD COLUMN saved_at DATETIME DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qr_issued' AND COLUMN_NAME = 'saved_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE qr_issued ADD COLUMN removed_at DATETIME DEFAULT NULL', 'DO 0')
  FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qr_issued' AND COLUMN_NAME = 'removed_at');
PREPARE q FROM @s; EXECUTE q; DEALLOCATE PREPARE q;
