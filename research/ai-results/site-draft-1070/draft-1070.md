PLAN:
- TaskCall::machinery(): add a match for zipcheck's refusal wording ("another session's zip, not live yet", "has the same files", "BLOCK another session") returning 'apply-send-blocked'. That type is already in MACHINERY, so failures() and kindFailures() skip it once Corrections::tag types the incident.
- TaskCall::outcome(): after the incident is recorded and typed, a call typed 'apply-send-blocked' records a decision that it is the machinery's wait (not counted, no help request; the apply starts once the other zip is live) and returns $status before the help-request question, as the site-unreachable branch does. The incident's action text says "the machinery's wait" so QueueDispatch::incident's note stays apart.
- Assumes: Corrections::tag($pdo, $rid, $type, $by) as shown in the reference; QueueDispatch::incident returns the record id.
- Assumes: the apply starts again later without help from this branch. The drain offers a Ready ticket again (per the existing comment at start()), and held() already waits while the claim exists.
- Tests under tools/pm-task/ are written by the apply session: machinery() returns 'apply-send-blocked' for zipcheck's BLOCK line, and failures() adds nothing for two such calls with no help question.
- Not covered by release #501's answers: the mirror's TaskCall does not type this wording.

FILES:
app/lib/TaskCall.php @ 7cd99a7284bcc627

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if (preg_match('/\b(?:held|claimed) by (?:another )?(?:release|session)\b|send\.py refused[^.]{0,80}\b(?:claim|held)/i', $detail)) return 'apply-send-blocked';
=======
        if (preg_match('/\b(?:held|claimed) by (?:another )?(?:release|session)\b|send\.py refused[^.]{0,80}\b(?:claim|held)/i', $detail)) return 'apply-send-blocked';
        if (preg_match('/another session.s zip, not live yet|has the same files|BLOCK another session/i', $detail)) return 'apply-send-blocked';   // zipcheck.py's block (decisions/0161): another session's zip, not live yet, holds the same files
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($type === 'live-read-empty') return self::onReaderFault($pdo, $id, $call, $kind, $detail, $url, $pm, $status);
=======
        if ($type === 'live-read-empty') return self::onReaderFault($pdo, $id, $call, $kind, $detail, $url, $pm, $status);
        // #1070: a send.py refusal caused only by another session's zip, not live yet, holding the same files is the machinery's wait: no failure counted, no help request
        if ($type === 'apply-send-blocked') {
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': its files are held by another session\'s zip, not live yet: the machinery\'s wait, not counted, no help request; the apply starts once it is live', 'project-manager');
            return $status;
        }
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
: 'not retried; the Project Manager\'s help request raised'));
=======
: ($type === 'apply-send-blocked' ? 'the machinery\'s wait: not counted, no help request; the apply starts once the other zip is live' : 'not retried; the Project Manager\'s help request raised')));
>>>>>>> NEW
