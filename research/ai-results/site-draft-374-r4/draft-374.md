PLAN:
- Add `Releases::ticketTier(pdo, r)`: reads `wqticket:<rid>` from site_release_settings, then the task's tier from control_gauge_tasks; 0 when none or unreadable. It is placed directly above `tier4Review` (anchored on the line above it, so the `agentGate` docblock is untouched).
- `rule2` and `agentGate`: when no territory was found ($t3 is '') and `ticketTier >= 3`, set $t3 to `ticket-tier`, so `tier4Gate` holds the release until the verdict is recorded.
- `tier4Review`: the verdict regex also accepts `fail`.
- `tier4Gate`: for a numeric or ticket-tier area, resolve the executive via `TeamRoster::laneName(pdo, TeamRoster::lane(pdo, task row))`, falling back to 'its Tier 4 executive'. A `fail` verdict withdraws once (flag `tier4withdrawn:<rid>`, then `withdrawAs(pdo, r, 0, reason)`) and returns the words. Pass, hold and ruling paths are unchanged.
- Assumes: `control_gauge_tasks` has a `tier` column and an `id` column (the task row is read whole for `TeamRoster::lane`).
- Assumes: `TeamRoster` is loaded via `require_once __DIR__ . '/TeamRoster.php'`.
- Assumes: in `tier4Gate`, `$r` is a release array with `state` still staged (withdrawAs accepts staged).
- Assumes: the `fail` verdict words are returned as a hold line starting 'Withdrawn:' so `autoPublish`/`tick` treat it as a wait (it starts with neither AGENT_HOLD nor AGENT_BACK; `agentGate` wraps it as a plain wait).
- The test (tools/money-review-tests/tier4.php) is added by the apply session.

FILES:
app/lib/Releases.php @ d78812915c5e3ec2

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
    public static function tier4Review(PDO $pdo, int $rid): ?array
    {
=======
    /** The tier (0 when none or unreadable) of the Work ticket a release names (wqticket:<rid>, control_gauge_tasks.tier). */
    public static function ticketTier(PDO $pdo, array $r): int
    {
        try {
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . (int) $r['id']]);
            $tid = (int) $st->fetchColumn(); if ($tid < 1) return 0;
            $st = $pdo->prepare('SELECT tier FROM control_gauge_tasks WHERE id = ?'); $st->execute([$tid]);
            return max(0, (int) $st->fetchColumn());
        } catch (Throwable $e) { return 0; }
    }

    public static function tier4Review(PDO $pdo, int $rid): ?array
    {
>>>>>>> NEW
<<<<<<< OLD
(pass|hold|ruling|changes|tier 5)\b\.?\s*(?:[\x{2014}\x{2013}:-]+\s*)?(.*)$/isu', (string) $x['body'], $m) ? strtolower($m[1]) : 'hold';
=======
(pass|hold|ruling|changes|tier 5|fail)\b\.?\s*(?:[\x{2014}\x{2013}:-]+\s*)?(.*)$/isu', (string) $x['body'], $m) ? strtolower($m[1]) : 'hold';
>>>>>>> NEW
<<<<<<< OLD
        $exec = self::TIER4_EXEC[$area] ?? 'its Tier 4 executive'; $rid = (int) $r['id'];
        $rv = self::tier4Review($pdo, $rid);
=======
        $exec = self::TIER4_EXEC[$area] ?? 'its Tier 4 executive'; $rid = (int) $r['id'];
        if (!isset(self::TIER4_EXEC[$area])) {   // ticket-tier: the executive over the ticket's lane
            try {
                require_once __DIR__ . '/TeamRoster.php';
                $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . $rid]); $tid0 = (int) $st->fetchColumn();
                $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([$tid0]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if ($row) { $n = trim(TeamRoster::laneName($pdo, TeamRoster::lane($pdo, $row))); if ($n !== '') $exec = $n; }
            } catch (Throwable $e) {}
        }
        $rv = self::tier4Review($pdo, $rid);
>>>>>>> NEW
<<<<<<< OLD
        if ($rv['verdict'] === 'ruling') { self::briefFor($pdo, $r, $area);
=======
        if ($rv['verdict'] === 'fail') {
            $words = mb_substr($rv['words'], 0, 300);
            $k = 'tier4withdrawn:' . $rid;
            try {
                $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]);
                if ($st->fetchColumn() === false) {
                    $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, '1']);
                    self::withdrawAs($pdo, $r, 0, 'Withdrawn by itself: the ' . $exec . '\'s Tier 4 review failed it' . ($words !== '' ? ' (' . $words . ')' : '') . ' (ticket #' . $rv['ticket'] . '). Nothing on the live site changed');
                }
            } catch (Throwable $e) { error_log('release #' . $rid . ' tier 4 fail: ' . $e->getMessage()); }
            return 'Withdrawn: the ' . $exec . '\'s Tier 4 review failed it' . ($words !== '' ? ': ' . $words : '') . ' (ticket #' . $rv['ticket'] . ').';
        }
        if ($rv['verdict'] === 'ruling') { self::briefFor($pdo, $r, $area);
>>>>>>> NEW
<<<<<<< OLD
        if (($bw = self::bookkeeperWrites($files)) !== '') return $bw;   // the Bookkeeper only documents (Jason, 2026-12-03, on #184)
        $t3 = ReleaseKind::territory(array_keys($files), $files);
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
=======
        if (($bw = self::bookkeeperWrites($files)) !== '') return $bw;   // the Bookkeeper only documents (Jason, 2026-12-03, on #184)
        $t3 = ReleaseKind::territory(array_keys($files), $files);
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
        if ($t3 === '' && self::ticketTier($pdo, $r) >= 3) $t3 = 'ticket-tier';   // #374: a Tier 3-4 ticket waits for its recorded verdict
>>>>>>> NEW
<<<<<<< OLD
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
        // #1136 r11:
=======
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
        if ($t3 === '' && self::ticketTier($pdo, $r) >= 3) $t3 = 'ticket-tier';   // #374
        // #1136 r11:
>>>>>>> NEW
