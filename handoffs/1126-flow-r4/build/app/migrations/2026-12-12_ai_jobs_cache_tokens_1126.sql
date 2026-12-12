-- app/migrations/2026-12-12_ai_jobs_cache_tokens_1126.sql: prompt caching's reads recorded per call (ticket #1126 r4; decisions/0183
-- §4.6: "cache_read_input_tokens recorded per call"). ai_jobs.tokens_cached holds each call's cache_read_input_tokens (AiClient::record
-- and finish; their cost is in cost_micros at the cache-read rate). Guarded add column only, for Bluehost's MySQL (R34): safe to run
-- twice; no rows changed. Undo: ALTER TABLE ai_jobs DROP COLUMN tokens_cached (nothing else reads it).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ai_jobs' AND COLUMN_NAME = 'tokens_cached');
SET @q := IF(@c = 0, 'ALTER TABLE ai_jobs ADD COLUMN tokens_cached INT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
