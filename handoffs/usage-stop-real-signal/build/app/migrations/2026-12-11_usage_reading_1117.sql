-- app/migrations/2026-12-11_usage_reading_1117.sql: Jason's own reading of the week's Claude usage, 48% at 2026-12-11 13:05 UTC
-- (Tier 5, through the CEO; ticket #1117), recorded in the readings UsageMeter reads (search_index_state, k = 'claude_week_readings':
-- [{pct, at, by}, …]). One row is touched and nothing is deleted. Safe to run twice: the reading is added only where no reading of
-- that moment is there. The runner copies search_index_state first (decisions/0162: Restore on Database updates, 14 days).
-- Undo (takes out this reading only, and keeps any entered since):
--   UPDATE search_index_state SET v_long = REPLACE(COALESCE(v_long, v), ',{"pct":48,"at":"2026-12-11 13:05:00","by":"Jason (his reading at 13:05 UTC, through the CEO; #1117)"}', ''), v = LEFT(v_long, 200) WHERE k = 'claude_week_readings';
SET @r = '{"pct":48,"at":"2026-12-11 13:05:00","by":"Jason (his reading at 13:05 UTC, through the CEO; #1117)"}';
SET @seed = '{"pct":38,"at":"2026-12-10 23:15:00","by":"Jason (his reading, through the CEO; #1014)"}';
-- no readings stored yet (the code's seed stands in): the seed and this reading
INSERT INTO search_index_state (k, v, v_long) SELECT 'claude_week_readings', LEFT(CONCAT('[', @seed, ',', @r, ']'), 200), CONCAT('[', @seed, ',', @r, ']') FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM search_index_state WHERE k = 'claude_week_readings');
-- a stored value that isn't a list of readings (UsageMeter reads it as the seed alone): the seed and this reading
UPDATE search_index_state SET v_long = CONCAT('[', @seed, ',', @r, ']'), v = LEFT(v_long, 200) WHERE k = 'claude_week_readings' AND COALESCE(v_long, v) NOT LIKE '[{%}]';
-- readings stored: this one added after them, once
UPDATE search_index_state SET v_long = CONCAT(LEFT(COALESCE(v_long, v), CHAR_LENGTH(COALESCE(v_long, v)) - 1), ',', @r, ']'), v = LEFT(v_long, 200) WHERE k = 'claude_week_readings' AND COALESCE(v_long, v) LIKE '[{%}]' AND COALESCE(v_long, v) NOT LIKE '%"at":"2026-12-11 13:05:00"%';
