-- #1136 release 5: a Work ticket closed on its byte-check alone, while its Done when (and no steps) waited on a verify call that never
-- passed, goes back to Confirmation (#367: release #469 Live and byte-checked; verify call 367-261211214505 failed at 21:50 UTC).
-- GaugeTasks::advance now asks for the verify's pass too. Its stage and stage_at stay as they were, so the failed verify counts as that
-- Confirmation's call: its help request is what waits, as for any failed verify. Safe twice: a reopened ticket is no longer cleared.
-- data_reason: release.json.
INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body)
SELECT t.id, UTC_TIMESTAMP(), 'system · Project Manager', 'project-manager', 'decision',
       CONCAT('Reopened at Confirmation (#1136 r5): it closed as "', LEFT(t.done_how, 120), '" though its verify call never passed; Done needs its byte-check and its verify''s pass.')
FROM control_gauge_tasks t
WHERE t.kind = 'fix' AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'confirmation' AND t.undone_at IS NULL
  AND t.cleared_at >= '2026-12-10 00:00:00' AND t.done_how LIKE 'Done: % is live and byte-checked' AND TRIM(COALESCE(t.done_when, '')) <> '' AND COALESCE(t.rel, '') <> ''
  AND NOT EXISTS (SELECT 1 FROM control_gauge_task_steps s WHERE s.task_id = t.id)
  AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o JOIN control_ticket_sessions d ON d.task_id = o.task_id AND d.kind = 'decision'
                  AND d.body LIKE CONCAT('Called a task session (verify, call ', SUBSTRING(o.session, 15, CHAR_LENGTH(o.session) - 15), ')%')
                  WHERE o.task_id = t.id AND o.kind = 'outcome' AND o.session LIKE 'PM task call (%' AND o.body LIKE 'Task call %: done%');
UPDATE control_gauge_tasks t SET t.cleared_at = NULL, t.done_how = ''
WHERE t.kind = 'fix' AND COALESCE(t.ticket, 'work') = 'work' AND t.stage = 'confirmation' AND t.undone_at IS NULL
  AND t.cleared_at >= '2026-12-10 00:00:00' AND t.done_how LIKE 'Done: % is live and byte-checked' AND TRIM(COALESCE(t.done_when, '')) <> '' AND COALESCE(t.rel, '') <> ''
  AND NOT EXISTS (SELECT 1 FROM control_gauge_task_steps s WHERE s.task_id = t.id)
  AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o JOIN control_ticket_sessions d ON d.task_id = o.task_id AND d.kind = 'decision'
                  AND d.body LIKE CONCAT('Called a task session (verify, call ', SUBSTRING(o.session, 15, CHAR_LENGTH(o.session) - 15), ')%')
                  WHERE o.task_id = t.id AND o.kind = 'outcome' AND o.session LIKE 'PM task call (%' AND o.body LIKE 'Task call %: done%');
