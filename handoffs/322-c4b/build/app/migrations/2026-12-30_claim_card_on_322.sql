-- app/migrations/2026-12-30_claim_card_on_322.sql: reading a business card on the claim page switched on (support #322, release
-- C4b). Jason's Tier 5 ruling, 2026-12-30, ticket 322 move 1012: "turn on card reading". The code default is now on
-- (AiClient::FEATURES['claim_card']); a row saved earlier on System Configuration → AI use (ai_features, main database) would
-- still hold it off, so that row alone is switched on. Its model, runs a day (50), budget and searches are kept as saved.
-- data_reason: carry out the Founder's ruling where a saved off row would override the new default. One row at most is touched,
-- nothing is deleted; with no saved row there is nothing to change (the default applies).
-- Safe to run twice: it changes only a claim_card row that is off. The runner copies ai_features first (decisions/0162).
-- Undo: switch "Read a business card on the claim page" off on System Configuration → AI use, or
--   UPDATE ai_features SET enabled = 0, updated_at = NOW() WHERE feature = 'claim_card';
UPDATE ai_features SET enabled = 1, updated_at = NOW() WHERE feature = 'claim_card' AND enabled = 0;
