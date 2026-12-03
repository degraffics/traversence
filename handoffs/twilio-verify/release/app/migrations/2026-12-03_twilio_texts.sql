-- Texts received on the claim page's Twilio Verify number (decisions/0070 §3, note of 2026-12-03; Work queue #203).
-- One row per message (Twilio's MessageSid), so each is handled once; the first row on today's number is what puts it
-- on the claim page (TwilioVerify::live). Main database, beside listing_claims. Add-only, safe to run twice.
CREATE TABLE IF NOT EXISTS twilio_texts (
  sid         VARCHAR(64)  NOT NULL,
  from_phone  VARCHAR(20)  NOT NULL DEFAULT '',
  to_phone    VARCHAR(20)  NOT NULL DEFAULT '',
  code        VARCHAR(12)  NULL,
  claim_id    INT UNSIGNED NULL,
  outcome     VARCHAR(12)  NOT NULL,
  received_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (sid),
  KEY twilio_texts_to (to_phone),
  KEY twilio_texts_claim (claim_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
