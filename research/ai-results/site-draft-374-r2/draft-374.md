PLAN:
- Add ticketTier(pdo, r) (reads wqticket:<id>, then control_gauge_tasks.tier; 0 when none or unreadable) and ticketExec(pdo, r) (the ticket lane's executive name via TeamRoster) beside tier4Review.
- rule2 and agentGate: when $t3 is empty and ticketTier is 3 or 4, set $t3 = that tier (as a string) so tier4Gate waits for the recorded verdict.
- tier4Review: add fail to the verdict regex.
- tier4Gate: for a numeric tier area, the executive comes from the ticket lane. On a fail verdict it withdraws the release once and says so.
- I cannot see TeamRoster, withdrawAs or control_gauge_tasks. I assume TeamRoster::lane(pdo, row) takes the task row, TeamRoster::laneName(pdo, lane) returns a string, and withdrawAs(pdo, r, 0, reason) exists as the brief names it. These could not be checked.
- The test file tools/money-review-tests/tier4.php is not carried, so I cannot extend it. It is under QUESTIONS.

FILES:
app/lib/Releases.php @ 6ec4da66068da58e

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        $t3 = ReleaseKind::territory(array_keys($files), $files);
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
=======
        $t3 = ReleaseKind::territory(array_keys($files), $files);
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
        if ($t3 === '' && ($tt = self::ticketTier($pdo, $r)) >= 3) $t3 = (string) $tt;   // a Tier 3-4 ticket with no territory still waits for its review
>>>>>>> NEW
<<<<<<< OLD
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
=======
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
        if ($t3 === '' && ($tt = self::ticketTier($pdo, $r)) >= 3) $t3 = (string) $tt;
>>>>>>> NEW
<<<<<<< OLD
(pass|hold|ruling)\b
=======
(pass|hold|ruling|fail)\b
>>>>>>> NEW
<<<<<<< OLD
        $exec = self::TIER4_EXEC[$area] ?? 'its Tier 4 executive'; $rid = (int) $r['id'];
        $rv = self::tier4Review($pdo, $rid);
=======
        $exec = self::TIER4_EXEC[$area] ?? 'its Tier 4 executive'; $rid = (int) $r['id'];
        if (ctype_digit($area)) { $le = self::ticketExec($pdo, $r); if ($le !== '') $exec = $le; }   // a tier area: the ticket lane's executive
        $rv = self::tier4Review($pdo, $rid);
>>>>>>> NEW
<<<<<<< OLD
        if ($rv['verdict'] === 'hold') return 'Held by the
=======
        if ($rv['verdict'] === 'fail') {
            $wk = 'tier4withdrawn:' . $rid;   // withdrawn once only
            try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$wk]);
                if ($st->fetchColumn() === false) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$wk, '1']); self::withdrawAs($pdo, $r, 0, 'Withdrawn by itself: its Tier 4 review failed'); } } catch (Throwable $e) {}
            return 'Withdrawn: the ' . $exec . '\'s Tier 4 review failed it' . ($rv['words'] !== '' ? ': ' . mb_substr($rv['words'], 0, 240) : '') . ' (ticket #' . $rv['ticket'] . ').';
        }
        if ($rv['verdict'] === 'hold') return 'Held by the
>>>>>>> NEW
<<<<<<< OLD
    public static function tier4Review(PDO $pdo, int $rid): ?array
=======
    /** The ticket's tier for a release (wqticket:<id>, then control_gauge_tasks.tier); 0 when none or unreadable. */
    private static function ticketTier(PDO $pdo, array $r): int
    {
        try {
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . (int) $r['id']]);
            $tid = (int) $st->fetchColumn(); if ($tid < 1) return 0;
            $st = $pdo->prepare('SELECT tier FROM control_gauge_tasks WHERE id = ?'); $st->execute([$tid]);
            return max(0, (int) $st->fetchColumn());
        } catch (Throwable $e) { return 0; }
    }

    /** The executive of the ticket's lane ('' when unreadable). */
    private static function ticketExec(PDO $pdo, array $r): string
    {
        try {
            require_once __DIR__ . '/TeamRoster.php';
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . (int) $r['id']]);
            $tid = (int) $st->fetchColumn(); if ($tid < 1) return '';
            $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([$tid]);
            $row = $st->fetch(PDO::FETCH_ASSOC); if (!$row) return '';
            return (string) TeamRoster::laneName($pdo, TeamRoster::lane($pdo, $row));
        } catch (Throwable $e) { return ''; }
    }

    public static function tier4Review(PDO $pdo, int $rid): ?array
>>>>>>> NEW

QUESTIONS:
- tools/money-review-tests/tier4.php was not given, so no test is included. Send it and I will add the four cases: held until a verdict, pass publishes, hold holds, fail withdraws once.
- I assumed the signatures of TeamRoster::lane/laneName, withdrawAs, and the control_gauge_tasks.tier column. Please confirm them.
- In the "hold" OLD block I matched only the line's first part. The tool needs it to occur once, which it should, but check.
