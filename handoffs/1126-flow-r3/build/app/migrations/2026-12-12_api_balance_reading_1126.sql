-- app/migrations/2026-12-12_api_balance_reading_1126.sql: Jason's console reading of the Claude API balance at about 10:15 UTC on
-- 2026-12-12 (Tier 5, through the CEO; ticket #1126, the CEO's direction of 10:41 UTC recorded in handoffs/1126-flow-r2/handoff.md):
-- promotional credit $24.63 left (of $100), expiring 2026-12-27 14:12 UTC; purchased credit $12.92; auto-reload off. Recorded where
-- ApiBalance reads its readings (search_index_state, k = 'api_balance_readings': [{promo, promo_expires, purchased, auto_reload, at, by}]);
-- the site subtracts the spend it logged since (decisions/0183 §4.2). One row is touched and nothing is deleted.
-- data_reason: the first reading of the real API balance, so the floor and the earmarks read a real number (0183 §4.2-4.4).
-- Safe to run twice: the reading is added only where no reading of that moment is there. The runner copies search_index_state first
-- (decisions/0162: Restore on Database updates, 14 days).
-- Undo (takes out this reading only, and keeps any entered since):
--   UPDATE search_index_state SET v_long = REPLACE(REPLACE(REPLACE(COALESCE(v_long, v), CONCAT(',', @r), ''), CONCAT(@r, ','), ''), CONCAT('[', @r, ']'), '[]'), v = LEFT(v_long, 200) WHERE k = 'api_balance_readings';
--   (with @r set as below)
SET @r = '{"promo":24.63,"promo_expires":"2026-12-27 14:12:00","purchased":12.92,"auto_reload":false,"at":"2026-12-12 10:15:00","by":"Jason (console reading ~10:15 UTC, through the CEO; #1126)"}';
-- no readings stored yet: this one
INSERT INTO search_index_state (k, v, v_long) SELECT 'api_balance_readings', LEFT(CONCAT('[', @r, ']'), 200), CONCAT('[', @r, ']') FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM search_index_state WHERE k = 'api_balance_readings');
-- a stored value that isn't a list of readings: this one alone
UPDATE search_index_state SET v_long = CONCAT('[', @r, ']'), v = LEFT(v_long, 200) WHERE k = 'api_balance_readings' AND COALESCE(v_long, v) NOT LIKE '[{%}]';
-- readings stored: this one added after them, once
UPDATE search_index_state SET v_long = CONCAT(LEFT(COALESCE(v_long, v), CHAR_LENGTH(COALESCE(v_long, v)) - 1), ',', @r, ']'), v = LEFT(v_long, 200) WHERE k = 'api_balance_readings' AND COALESCE(v_long, v) LIKE '[{%}]' AND COALESCE(v_long, v) NOT LIKE '%"at":"2026-12-12 10:15:00"%';
