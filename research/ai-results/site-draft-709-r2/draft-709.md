PLAN:
- QueueDispatch.php: add constants CONTEXT_GUIDE_K=200 and COST_GUIDE_USD_HR=10 (R6's guides, source-commented). record() logs one R6 incident for an 'end' record past either guide, once per record, never recursing (the incident record is of kind 'incident'); nothing is blocked. New overGuide(pdo,id) lists such end records. spend() gains 'over'; its error fallback returns 0.
- control-console.php::tv_cb_wq_page: the spend line is in this carried function (it ends "· spend $… over N hand-offs, largest context Nk"). I append " · N hand-offs past 200k" when over>0, by editing the one OLD line shown in the carried code.
- Limits note: R6's 200k and $10/h are fixed guides cited to R6 and decisions/0182, as constants with source comments. Thresholds keys are the ticket's follow-up for Tier 4.
- Assumes: record() $x['hours'], when given, is the session's hours. The default is 1h.
- Assumes: incident() calls record() with kind 'incident', so the guard `$kind === 'end'` stops recursion.
- Assumes: GaugeTasks::task returns the row, used only by record() as before.
- Tests and faq.md are written by the apply session.

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/admin/control-console.php @ a809fafd0ff64f16

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
    /** Who the queue's own records are by. */
=======
    /** R6's hand-off guides (CLAUDE.md R6; decisions/0182 Why): a session hands off past 200k context and runs ~$10 an hour. */
    public const CONTEXT_GUIDE_K = 200;
    public const COST_GUIDE_USD_HR = 10;
    /** Who the queue's own records are by. */
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' · ' . $session . ' ' . self::RECORD_KINDS[$kind] . ': ' . mb_strimwidth($body, 0, 300, '…'), $session);
=======
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' · ' . $session . ' ' . self::RECORD_KINDS[$kind] . ': ' . mb_strimwidth($body, 0, 300, '…'), $session);
        // R6: an end record past the context or cost guide is one incident; nothing is blocked (incident() records kind 'incident', so no recursion)
        if ($kind === 'end') {
            $hrs = isset($x['hours']) && is_numeric($x['hours']) && (float) $x['hours'] > 0 ? (float) $x['hours'] : 1.0;
            $over = [];
            if ($ck !== null && $ck > self::CONTEXT_GUIDE_K) $over[] = $ck . 'k context against the ' . self::CONTEXT_GUIDE_K . 'k guide';
            if ($cu !== null && $cu / $hrs > self::COST_GUIDE_USD_HR) $over[] = '$' . number_format($cu / $hrs, 2) . ' an hour against the $' . self::COST_GUIDE_USD_HR . ' guide';
            if ($over) { try { self::incident($pdo, $id, 'R6', $session, 'hand-off past the guide: ' . implode('; ', $over), 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'recorded; nothing blocked'); } catch (Throwable $e) { error_log('R6 guide #' . $id . ': ' . $e->getMessage()); } }
        }
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
    /** A ticket's sessions' spend from their hand-off records: ['n' => hand-offs with a figure, 'usd' => total, 'peak_k' => largest context]. */
=======
    /** End records past R6's guides on a ticket, newest first: at, session, context_k, cost_usd, who. */
    public static function overGuide(PDO $pdo, int $id): array
    {
        try { self::ensureRecords($pdo);
            $st = $pdo->prepare("SELECT at, session, context_k, cost_usd, who_ref AS who FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND context_k > ? ORDER BY id DESC");
            $st->execute([$id, self::CONTEXT_GUIDE_K]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return []; }
    }

    /** A ticket's sessions' spend from their hand-off records: ['n' => hand-offs with a figure, 'usd' => total, 'peak_k' => largest context, 'over' => end records past 200k]. */
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
            $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(cost_usd), 0) usd, COALESCE(MAX(context_k), 0) peak FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND (cost_usd IS NOT NULL OR context_k IS NOT NULL)");
            $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            return ['n' => (int) ($r['n'] ?? 0), 'usd' => round((float) ($r['usd'] ?? 0), 2), 'peak_k' => (int) ($r['peak'] ?? 0)];
        } catch (Throwable $x) { return ['n' => 0, 'usd' => 0.0, 'peak_k' => 0]; }
=======
            $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(cost_usd), 0) usd, COALESCE(MAX(context_k), 0) peak, COALESCE(SUM(context_k > ?), 0) over_n FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND (cost_usd IS NOT NULL OR context_k IS NOT NULL)");
            $st->execute([self::CONTEXT_GUIDE_K, $id]); $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            return ['n' => (int) ($r['n'] ?? 0), 'usd' => round((float) ($r['usd'] ?? 0), 2), 'peak_k' => (int) ($r['peak'] ?? 0), 'over' => (int) ($r['over_n'] ?? 0)];
        } catch (Throwable $x) { return ['n' => 0, 'usd' => 0.0, 'peak_k' => 0, 'over' => 0]; }
>>>>>>> NEW
=== app/admin/control-console.php ===
<<<<<<< OLD
            . ($sp['n'] ? ' · spend $' . number_format((float) $sp['usd'], 2) . ' over ' . $sp['n'] . ' hand-off' . ($sp['n'] === 1 ? '' : 's') . ', largest context ' . (int) $sp['peak_k'] . 'k' : '') . '</small></h4>';
=======
            . ($sp['n'] ? ' · spend $' . number_format((float) $sp['usd'], 2) . ' over ' . $sp['n'] . ' hand-off' . ($sp['n'] === 1 ? '' : 's') . ', largest context ' . (int) $sp['peak_k'] . 'k' . (!empty($sp['over']) ? ' · ' . (int) $sp['over'] . ' hand-off' . ((int) $sp['over'] === 1 ? '' : 's') . ' past 200k' : '') : '') . '</small></h4>';
>>>>>>> NEW
