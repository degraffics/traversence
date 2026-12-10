PLAN:
- Add private ticketTier(pdo, r): finds the ticket id from wqticket:<id> in site_release_settings, loads its control_gauge_tasks row, and returns its tier (0 when none or unreadable).
- rule2 and agentGate: when $t3 is empty and ticketTier>=3, set $t3 to the tier so tier4Gate holds until a verdict is recorded.
- tier4Review: the verdict regex also accepts "fail".
- tier4Gate: a fail verdict withdraws the release once (flag tier4withdrawn:<rid>, then withdrawAs(pdo,r,0,reason)) and returns the words.

Not done, and I cannot know from the excerpts: the executive for a numeric area. The brief says it comes from TeamRoster::laneName(pdo, TeamRoster::lane(pdo, <task row>)), but TIER4_EXEC is keyed by area names and the gate looks up self::TIER4_EXEC[$area]. A numeric area falls back to 'its Tier 4 executive', which makes okRole match any author whose name starts with that phrase, so no real executive's verdict would count. I resolve it inside tier4Gate by loading the task row via the same wqticket mapping. TeamRoster's signatures are as the brief states, and I did not see them. I did not write the tests/tools/money-review-tests/tier4.php cases, which the brief assigns to the apply session.

FILES:
app/lib/Releases.php @ 6ec4da66068da58e

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
        if ($t3 !== '' && ($why4 = self::tier4Gate($pdo, $r, $t3)) !== '') return $why4;   // its Tier 4 review first (decisions/0180 §3-§4; #188)
=======
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
        if ($t3 === '' && ($tt = self::ticketTier($pdo, $r)) >= 3) $t3 = (string) $tt;   // a Tier 3-4 ticket waits for its recorded verdict even with no territory
        if ($t3 !== '' && ($why4 = self::tier4Gate($pdo, $r, $t3)) !== '') return $why4;   // its Tier 4 review first (decisions/0180 §3-§4; #188)
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
=======
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
        if ($t3 === '' && ($tt = self::ticketTier($pdo, $r)) >= 3) $t3 = (string) $tt;
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
(pass|hold|ruling)\b\.?\s*(.*)$/is'
=======
(pass|hold|ruling|fail)\b\.?\s*(.*)$/is'
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
        $exec = self::TIER4_EXEC[$area] ?? 'its Tier 4 executive'; $rid = (int) $r['id'];
=======
        $exec = self::TIER4_EXEC[$area] ?? 'its Tier 4 executive'; $rid = (int) $r['id'];
        if (ctype_digit($area) && !isset(self::TIER4_EXEC[$area])) {   // a numeric area: the executive of the ticket's lane
            try {
                require_once __DIR__ . '/TeamRoster.php';
                $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . $rid]); $tid = (int) $st->fetchColumn();
                $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([$tid]); $row = $st->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) { $ln = (string) TeamRoster::laneName($pdo, TeamRoster::lane($pdo, $row)); if ($ln !== '') $exec = $ln; }
            } catch (Throwable $e) {}
        }
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
        if ($rv['verdict'] === 'hold') return 'Held by the '
=======
        if ($rv['verdict'] === 'fail') {
            $wf = 'tier4withdrawn:' . $rid; $why = 'Failed the ' . $exec . '\'s Tier 4 review' . ($rv['words'] !== '' ? ': ' . mb_substr($rv['words'], 0, 240) : '') . ' (ticket #' . $rv['ticket'] . ').';
            try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$wf]);
                if ($st->fetchColumn() === false) { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$wf, '1']); self::withdrawAs($pdo, $r, 0, $why); } } catch (Throwable $e) {}
            return $why;
        }
        if ($rv['verdict'] === 'hold') return 'Held by the '
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
    private static function agentGate(PDO $pdo, array $r): string
=======
    /** The tier of the Work ticket behind a release (wqticket:<id>, then control_gauge_tasks.tier); 0 when none or unreadable. */
    private static function ticketTier(PDO $pdo, array $r): int
    {
        try {
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . (int) $r['id']]); $tid = (int) $st->fetchColumn();
            if ($tid < 1) return 0;
            $st = $pdo->prepare('SELECT tier FROM control_gauge_tasks WHERE id = ?'); $st->execute([$tid]);
            return (int) $st->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }

    private static function agentGate(PDO $pdo, array $r): string
>>>>>>> NEW

QUESTIONS:
- The agentGate OLD anchor sits right after its docblock, so ticketTier is inserted between the docblock and agentGate. The docblock then attaches to ticketTier, not agentGate. Move ticketTier elsewhere if that matters.
- withdrawAs's signature and visibility were not visible; I assumed static withdrawAs(PDO, array, int, string).
- A fail on a Tier 3-4 ticket stays held by the verdict check even after the withdrawal flag is set.
