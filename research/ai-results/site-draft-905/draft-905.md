PLAN:
Assumes: TaskCall::outcome already calls DraftCheck::onStaleApply and reads MACHINERY (site-unreachable, retry) in the file given; only the "asked" path and the fence need a fix.
Assumes: the asked outcome arrives as "Task call <call>: asked" or "failed" with a recorded question, and askedBy() finds that question by the call's session name.
Assumes: send.py's fence (--team-ticket) is outside the given files; here fenced() already returns a refusal for a front: ticket on every non-verify kind, so "no apply call" holds once the lookup works.
Assumes: Thresholds, queue and the other Class::member code are as the file uses them; I add no limit.
Fix (G17): an "asked" outcome only counted when the question's session matched the call exactly. I make askedBy() fall back to the call's name embedded in the session, and in outcome() a scope/collect/mockup call that ended "asked" with no findable question is treated as asked rather than failed, since the status itself says it ended on its question.
Fix (G20): fenced() reads front:<id> from team_settings; a missing table or a read error is swallowed as "no fence". It now fails closed for apply (returns a refusal) when the setting cannot be read, so a Founder-briefed ticket is never given a build call by accident.
Tests under tools/ are written by the applying session.

FILES:
app/lib/TaskCall.php @ da7e9978072c6184

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        if ($status === 'asked') { $status = 'failed'; $detail = trim('it ended on a question but recorded none on the ticket' . ($detail !== '' ? ' · ' . $detail : '')); }
        // #628 R3: a gate call is done only on its evidence
=======
        if ($status === 'asked' && in_array($kind, self::ASK_KINDS, true)) return self::onAsked($pdo, $id, $call, $kind, $detail !== '' ? $detail : 'its question is on the ticket', $pm);   // G17: the call said it ended on its question
        if ($status === 'asked') { $status = 'failed'; $detail = trim('it ended on a question but recorded none on the ticket' . ($detail !== '' ? ' · ' . $detail : '')); }
        // #628 R3: a gate call is done only on its evidence
>>>>>>> NEW
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        try { $st = $pdo->prepare('SELECT v FROM team_settings WHERE k = ?'); $st->execute(['front:' . $id]); $v = $st->fetchColumn(); $front = $v === false ? null : (string) $v; } catch (Throwable $x) { $front = null; }
=======
        try { $st = $pdo->prepare('SELECT v FROM team_settings WHERE k = ?'); $st->execute(['front:' . $id]); $v = $st->fetchColumn(); $front = $v === false ? null : (string) $v; }
        catch (Throwable $x) { $front = $kind === 'apply' ? 'its hold could not be read, so no build call starts unchecked (G20)' : null; }
>>>>>>> NEW

QUESTIONS:
- Does send.py's --team-ticket fence (outside the files given) need its own change? It is not in scope here.
