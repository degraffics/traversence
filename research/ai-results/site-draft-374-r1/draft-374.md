PLAN:
- Add ticketTier(pdo, r): reads wqticket:<id> from site_release_settings, then the ticket's tier from the queue task row; 0 when none or unreadable.
- rule2 and agentGate: when territory is empty and ticketTier is 3 or 4, set the territory to 'tier' so tier4Gate waits for the recorded verdict.
- TIER4_EXEC: the new 'tier' entry cannot be added, because the constant is not in the carried excerpts (see QUESTIONS). Without it tier4Gate falls back to 'its Tier 4 executive', so okRole would accept only a record whose session or role starts with that text.
- tier4Review: add 'fail' to the verdict regex.
- tier4Gate: on verdict fail, withdraw once via withdrawAs and return the reason; pass and hold unchanged.
- The tools/money-review-tests/tier4.php cases are left to the apply session, as the ticket says.
- I cannot see the queue task table or column names, so ticketTier is a guess (see QUESTIONS).

FILES:
app/lib/Releases.php @ 6ec4da66068da58e

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
=======
        if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';   // its calculations: the Accounting Manager's review
        if ($t3 === '' && in_array(self::ticketTier($pdo, $r), [3, 4], true)) $t3 = 'tier';   // a Tier 3-4 ticket with no territory still waits for its recorded review (#374)
>>>>>>> NEW
<<<<<<< OLD
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
=======
        $t3 = ReleaseKind::territory(array_keys($files), $files); if ($t3 === '' && self::touchesBookkeeper(array_keys($files))) $t3 = 'bookkeeper';
        if ($t3 === '' && in_array(self::ticketTier($pdo, $r), [3, 4], true)) $t3 = 'tier';
>>>>>>> NEW
<<<<<<< OLD
(pass|hold|ruling)\b
=======
(pass|hold|ruling|fail)\b
>>>>>>> NEW
<<<<<<< OLD
        if ($rv['verdict'] === 'hold') return 'Held by the '
=======
        if ($rv['verdict'] === 'fail') {
            $why = 'Withdrawn by itself: its Tier 4 review failed';
            $cur = self::get($pdo, $rid);
            if ($cur && stripos((string) ($cur['state'] ?? ''), 'withdrawn') === false) { try { self::withdrawAs($pdo, $r, 0, $why); } catch (Throwable $e) {} }
            return $why . ' (the ' . $exec . '\'s review' . ($rv['words'] !== '' ? ': ' . mb_substr($rv['words'], 0, 200) : '') . ', ticket #' . $rv['ticket'] . ').';
        }
        if ($rv['verdict'] === 'hold') return 'Held by the '
>>>>>>> NEW
<<<<<<< OLD
    public static function tier4Review(PDO $pdo, int $rid): ?array
=======
    /** The tier of the Work ticket a release names (wqticket:<id>), read from the queue task row; 0 when none or unreadable (#374). */
    public static function ticketTier(PDO $pdo, array $r): int
    {
        try {
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['wqticket:' . (int) $r['id']]);
            $tid = (int) $st->fetchColumn();
            if ($tid < 1) return 0;
            $st = $pdo->prepare('SELECT tier FROM control_tasks WHERE id = ?'); $st->execute([$tid]);
            return (int) $st->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }

    public static function tier4Review(PDO $pdo, int $rid): ?array
>>>>>>> NEW

QUESTIONS:
- TIER4_EXEC is not in the carried excerpts, so I could not add 'tier' => the ticket lane's executive; tier4Gate falls back to 'its Tier 4 executive' until it is added. Please supply that constant.
- The queue task table and column (I guessed control_tasks.tier) are not visible; control_ticket_sessions.task_id suggests the table's name but I cannot confirm it.
- The release state field name and its withdrawn value ('state' containing 'withdrawn') are assumed, and I cannot see withdrawAs's signature, so the call follows the ticket's wording.
- The OLD fragment for the first regex edit and the 'hold' line start mid-line, and the hold OLD may be less than unique-safe; the apply session should confirm each occurs once.
