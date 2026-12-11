-- app/migrations/2026-12-11-pipeline-repairs-1136-drafts.sql: ticket #1136 (Pipeline repairs) replaces three drafts that wait under
-- Work queue → New tickets (the "flow release" drafts of queue moves 7093, 7193 and 7496, opened the session way by the CEO session
-- on 2026-12-11 and held for the Founder under the old rule). This discards exactly those: a draft still open (state 'draft', no
-- ticket made from it), opened by that session, with one of the three titles. A draft with the same title from anyone else, another
-- draft of that session, and a draft already queued or discarded are left as they are. Nothing is deleted.
-- Backed up first: pipeline_1136_drafts_discarded keeps each row's id, title, opener and its state, prev, last_act and updated_at
-- before. Safe to run twice: a row is backed up once, and discarded only while it is still the open draft that was backed up.
-- Each discard is in the logbook (control_log), as TicketIntake::discard writes it.
-- Undo, on the page for a day: Work queue → New tickets → the draft → Undo (TicketIntake::undo puts it back as a draft).
-- Undo, by a migration (puts each back exactly as it was; touches only drafts this file discarded and nobody changed since):
--   UPDATE control_ticket_drafts d JOIN pipeline_1136_drafts_discarded b ON b.id = d.id SET d.state = b.was_state, d.prev = b.was_prev, d.last_act = b.was_last_act, d.updated_at = b.was_updated_at WHERE d.state = 'discarded' AND d.last_act = 'Discarded: replaced by task #1136 (Pipeline repairs)';
CREATE TABLE IF NOT EXISTS pipeline_1136_drafts_discarded (id INT UNSIGNED NOT NULL PRIMARY KEY, at DATETIME NOT NULL, what VARCHAR(400) NOT NULL DEFAULT '',
  who VARCHAR(80) NOT NULL DEFAULT '', was_state VARCHAR(10) NOT NULL DEFAULT '', was_prev MEDIUMTEXT NULL, was_last_act VARCHAR(255) NOT NULL DEFAULT '',
  was_updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO pipeline_1136_drafts_discarded (id, at, what, who, was_state, was_prev, was_last_act, was_updated_at)
  SELECT d.id, UTC_TIMESTAMP(), d.what, d.who, d.state, d.prev, d.last_act, d.updated_at FROM control_ticket_drafts d
  WHERE d.state = 'draft' AND d.task_id IS NULL AND d.uid = 0 AND d.at >= '2026-12-11 00:00:00'
    AND d.who = 'Session (session_01CXLi5i9BvotZMgLbweXvpN)'
    AND d.what IN ('Agents carry tickets start to finish: questions answered, ''changes no page'' decided, lost calls retried, tools-only tickets, withdrawn releases, the copy loop stopped, an expedite lane',
      'The flow release: agents carry a ticket from intake to Done with no person in the loop',
      'Agent pipeline flow fixes: answers, no-page, lost calls, tools path, withdrawn releases, copy loop, expedite, publish hold')
    AND NOT EXISTS (SELECT 1 FROM pipeline_1136_drafts_discarded b WHERE b.id = d.id);
INSERT INTO control_log (at, tz, kind, proc, what, who, why)
  SELECT UTC_TIMESTAMP(), '', 'control', '', LEFT(CONCAT('Ticket draft #', d.id, ' discarded (nothing was queued): ', d.what), 400), 'the system',
    'Replaced by task #1136 (Pipeline repairs); release migration 2026-12-11-pipeline-repairs-1136-drafts.sql. Undo on the draft for a day'
  FROM control_ticket_drafts d JOIN pipeline_1136_drafts_discarded b ON b.id = d.id WHERE d.state = 'draft' AND d.updated_at = b.was_updated_at;
UPDATE control_ticket_drafts d JOIN pipeline_1136_drafts_discarded b ON b.id = d.id
  SET d.state = 'discarded', d.prev = '{"fields":{"state":"draft"},"ref":null}', d.last_act = 'Discarded: replaced by task #1136 (Pipeline repairs)', d.updated_at = UTC_TIMESTAMP()
  WHERE d.state = 'draft' AND d.updated_at = b.was_updated_at;
