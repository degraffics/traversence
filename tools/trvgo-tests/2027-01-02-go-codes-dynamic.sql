-- app/migrations/2027-01-02-go-codes-dynamic.sql — support #649 (Jason, 2027-01-02; decisions/0094's note of that date):
-- every short code is dynamic. Wi-Fi GO Codes have no short_codes row (QrIssue::DIRECT), so this is every row. Only the flag
-- changes: no code's letters, destination or printed QR. Who may change where one goes is the paid gate (ShortCodes::canRoute,
-- QrIssue::gateOpen) and our team, in code. Safe twice: a second run finds nothing left to change.
UPDATE short_codes SET dynamic = 1 WHERE dynamic = 0;
-- A shared page's code keeps the record it opens (ShortCodes::RECORDS, recordFor), so it opens that record's page as it is
-- now whatever its address becomes (Jason's example, move 5133: trvgo.us/596fw5 keeps opening listing 8807). Only codes made
-- for exactly a record's page, with no payload yet; safe twice (a second run finds none with an empty payload).
UPDATE short_codes SET payload = CONCAT('{"rec":"listing","id":', SUBSTRING(target, 22), '}') WHERE kind = 'page' AND payload IS NULL AND target REGEXP '^/listing/view[.]php[?]id=[1-9][0-9]*$';
UPDATE short_codes SET payload = CONCAT('{"rec":"landmark","id":', SUBSTRING(target, 24), '}') WHERE kind = 'page' AND payload IS NULL AND target REGEXP '^/place/landmark[.]php[?]id=[1-9][0-9]*$';
UPDATE short_codes SET payload = CONCAT('{"rec":"recreation","id":', SUBSTRING(target, 26), '}') WHERE kind = 'page' AND payload IS NULL AND target REGEXP '^/place/recreation[.]php[?]id=[1-9][0-9]*$';
