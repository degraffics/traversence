-- app/migrations/2026-12-30-cart-hold-void-next-at.sql: a cart order's void that got no answer from Intuit is sent again on the CFO's
-- 21603 backoff (1, 2, 5, 15, 60 minutes, then hourly), never on every sweep (support #58; the CTO's 22613 and move 534). void_tries counts
-- the sends that got no answer; void_next_at is when the next one goes. Guarded add column only, for Bluehost's MySQL (R34): safe to run
-- twice, and nothing happens where cart_holds isn't made yet (the cart was never switched on). No rows changed. CartHold::ensure() adds the
-- same where this hasn't run.
SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds');
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds' AND COLUMN_NAME = 'void_tries');
SET @q := IF(@t = 1 AND @c = 0, 'ALTER TABLE cart_holds ADD COLUMN void_tries INT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cart_holds' AND COLUMN_NAME = 'void_next_at');
SET @q := IF(@t = 1 AND @c = 0, 'ALTER TABLE cart_holds ADD COLUMN void_next_at DATETIME NULL', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
