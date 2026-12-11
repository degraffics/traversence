PLAN:
- QueueDispatch::record: when kind is 'incident' and no etype was given, type it 'session-rule' with eby = its rule code. The existing Corrections::tag call then writes both, so every incident feeds Corrections::tally and the daily audit. The audit already opens one ticket per type once it has been corrected REPEAT (2) times, and already reopens a done ticket when a later correction arrives. Its reopen query reads `at > cleared_at` for the type, which covers incidents.
- QueueDispatch::incident passes no extra arguments: record derives the code from the incident's own rule field, which incident already sets, so it needs no change.
- Corrections: new const RULE_CHECKS (rule code => live check, or '' for none yet) and ruleCheck($code) returning the check's words or 'no check yet: add one'. Corrections::open appends, per rule code in $bys, its live check or "no check yet: add one" to the ticket's why. This makes Done-when name a check per rule. It only applies to the 'session-rule' type, so other types are unchanged.
- Tests (tools/corrections-tests/test_session_rule.py) are written by the applying session and are not part of this draft.
- Assumes: Corrections::ETYPES does not exist, and Corrections::TYPES['session-rule'] is already there (it is, so check() passes).
- Assumes: a record's eby is limited to 80 characters, and a rule code is at most 20, so the tag call fits.
- Assumes: QueueDispatch::sweep and QueueDispatch::silent are the live checks that stop R6; their R6 incidents come from those two functions. R4, R2 and R20 have no live check yet (the follow-up is out of scope).
- One caveat: an incident whose rule is an ADR code (0182) is also typed 'session-rule' with that code as eby. RULE_CHECKS has no entry for it, so it reads "no check yet: add one".

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/lib/Corrections.php @ 3956995a04c7367d

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        $etype = trim((string) ($x['etype'] ?? '')); if ($etype !== '') { require_once __DIR__ . '/Corrections.php'; $etype = Corrections::check($etype); }
        if ($kind === 'incident') { $rule = (string) ($x['rule'] ?? (preg_match('/^(R\d{1,2}[a-z]?|0\d{3})\b/', $body, $mm) ? $mm[1] : ''));
            if ($rule === '') throw new RuntimeException('An incident starts with its rule ("R6: …").');
=======
        $etype = trim((string) ($x['etype'] ?? '')); $eby = (string) ($x['eby'] ?? '');
        if ($kind === 'incident') { $rule = (string) ($x['rule'] ?? (preg_match('/^(R\d{1,2}[a-z]?|0\d{3})\b/', $body, $mm) ? $mm[1] : ''));
            if ($rule === '') throw new RuntimeException('An incident starts with its rule ("R6: …").');
            // an incident is a session-rule correction (item 9, #612): typed at insert, its rule code as the one who made it
            if ($etype === '') { $etype = 'session-rule'; if (trim($eby) === '') $eby = $rule; }
>>>>>>> NEW
<<<<<<< OLD
        $rid = (int) $pdo->lastInsertId();
        if ($etype !== '') { try { Corrections::tag($pdo, $rid, $etype, (string) ($x['eby'] ?? '')); } catch (Throwable $e) { error_log('correction type #' . $id . ': ' . $e->getMessage()); } }
=======
        $rid = (int) $pdo->lastInsertId();
        if ($etype !== '') { try { require_once __DIR__ . '/Corrections.php'; Corrections::tag($pdo, $rid, Corrections::check($etype), $eby); } catch (Throwable $e) { error_log('correction type #' . $id . ': ' . $e->getMessage()); } }
>>>>>>> NEW

=== app/lib/Corrections.php ===
<<<<<<< OLD
    /** Records that read as corrections (a returned review, a refused check, a failed call, an incident): typed or not. */
=======
    /** A session-rule incident's live check, by rule code ('' = none yet): the check that stops that rule being broken again (#1115). */
    public const RULE_CHECKS = [
        'R6' => 'QueueDispatch::sweep and QueueDispatch::silent return a claim whose session ended or went silent',
        'R4' => '', 'R2' => '', 'R20' => '',
    ];

    /** The live check for a rule code, or "no check yet: add one". */
    public static function ruleCheck(string $code): string
    {
        $c = self::RULE_CHECKS[$code] ?? '';
        return $c !== '' ? $c : 'no check yet: add one';
    }

    /** Records that read as corrections (a returned review, a refused check, a failed call, an incident): typed or not. */
>>>>>>> NEW
<<<<<<< OLD
             . 'Points to: ' . $logic . '. The fix goes into code
=======
             . 'Points to: ' . $logic . '. '
             . ($type === 'session-rule' ? 'Per rule: ' . implode('; ', array_map(fn ($b) => ($b !== '' ? $b : $step) . ' → ' . self::ruleCheck((string) $b), array_keys($bys))) . '. ' : '')
             . 'The fix goes into code
>>>>>>> NEW
