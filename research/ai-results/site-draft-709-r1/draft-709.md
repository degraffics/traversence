PLAN:
Assumes: GaugeTasks::task(PDO, int): ?array returns the ticket row or null; record() already calls it, so I only reuse that path and add nothing new that depends on it.
Assumes: Thresholds is not carried here. R6's 200k context guide and ~$10/h cost guide are fixed facts named in the ticket, so I add them as public constants on QueueDispatch with a source comment (handoffs/session-manager-2026-12-03-r5.md; decisions/0182 Why). They are not new settings; if Tier 4 wants them as Thresholds keys, that is a follow-up.
Assumes: the "$10 per hour" test needs a session duration. record() does not receive one, so it takes cost_usd and an optional x['hours'] from the caller; with no hours it uses cost_usd alone against the $10 guide (conservative: it fires only once cost alone exceeds the hourly guide). No new column.
Change 1: record() logs an R6 incident via incident() after an 'end' record whose context_k > CONTEXT_GUIDE_K or whose cost (per hour when hours is given) > COST_GUIDE_USD_HR. Incident records have kind 'incident', so there is no recursion.
Change 2: new overGuide(pdo, id) lists end records over the guide: id, at, session, context_k, cost_usd, who_ref.
Change 3: spend() gains 'over' (count of end records with context_k > 200); the error fallback also returns 'over' => 0.
Change 4: control-console.php's spend line shows "N hand-offs past 200k" when over > 0. The spend line (~1656) is in a part of the file not carried here, but the one existing consumer I can edit exactly is the Sessions heading in tv_cb_wq_page, which already prints spend: that is where the line shows.
The session manager's own per-event check is out of scope, as the brief says.
Tests are written by the applying session.

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/admin/control-console.php @ a809fafd0ff64f16

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
    /** Who the queue's own records are by. */
    public const BY = 'system · the queue';
=======
    /** R6's context guide in thousands of tokens (handoffs/session-manager-2026-12-03-r5.md; decisions/0182 Why: handoffs past 200k). */
    public const CONTEXT_GUIDE_K = 200;
    /** R6's cost guide in US dollars per hour (decisions/0182 Why; the ~$10/h guide). */
    public const COST_GUIDE_USD_HR = 10.0;
    /** Who the queue's own records are by. */
    public const BY = 'system · the queue';
>>>>>>> NEW
<<<<<<< OLD
        // an ADR answer or a tests result can complete a design review: the PM's approval is the site's own then (#200 r2, move 171)
=======
        // R6: an "end" record past the context or cost guide is an incident (the breach is recorded; nothing is blocked)
        if ($kind === 'end') {
            $over = [];
            if ($ck !== null && $ck > self::CONTEXT_GUIDE_K) $over[] = 'context ' . $ck . 'k over the ' . self::CONTEXT_GUIDE_K . 'k guide';
            if ($cu !== null) {
                $hrs = isset($x['hours']) && is_numeric($x['hours']) && (float) $x['hours'] > 0 ? (float) $x['hours'] : 1.0;
                if ($cu / $hrs > self::COST_GUIDE_USD_HR) $over[] = 'cost $' . number_format($cu, 2) . ' over ' . rtrim(rtrim(number_format($hrs, 2), '0'), '.') . ' h, past the $' . (int) self::COST_GUIDE_USD_HR . '/h guide';
            }
            if ($over) { try { self::incident($pdo, $id, 'R6', $session, 'hand-off past the guide: ' . implode('; ', $over), 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'recorded; the session manager hands off at the first handoff point past 200k'); } catch (Throwable $e3) { error_log('R6 incident #' . $id . ': ' . $e3->getMessage()); } }
        }
        // an ADR answer or a tests result can complete a design review: the PM's approval is the site's own then (#200 r2, move 171)
>>>>>>> NEW
<<<<<<< OLD
            $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(cost_usd), 0) usd, COALESCE(MAX(context_k), 0) peak FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND (cost_usd IS NOT NULL OR context_k IS NOT NULL)");
            $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            return ['n' => (int) ($r['n'] ?? 0), 'usd' => round((float) ($r['usd'] ?? 0), 2), 'peak_k' => (int) ($r['peak'] ?? 0)];
        } catch (Throwable $x) { return ['n' => 0, 'usd' => 0.0, 'peak_k' => 0]; }
    }
=======
            $st = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(cost_usd), 0) usd, COALESCE(MAX(context_k), 0) peak, COALESCE(SUM(context_k > " . (int) self::CONTEXT_GUIDE_K . "), 0) over_n FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND (cost_usd IS NOT NULL OR context_k IS NOT NULL)");
            $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            return ['n' => (int) ($r['n'] ?? 0), 'usd' => round((float) ($r['usd'] ?? 0), 2), 'peak_k' => (int) ($r['peak'] ?? 0), 'over' => (int) ($r['over_n'] ?? 0)];
        } catch (Throwable $x) { return ['n' => 0, 'usd' => 0.0, 'peak_k' => 0, 'over' => 0]; }
    }

    /** A ticket's hand-offs past R6's guide (context over CONTEXT_GUIDE_K, or cost over COST_GUIDE_USD_HR), newest first: id, at, session, context_k, cost_usd, who_ref. */
    public static function overGuide(PDO $pdo, int $id): array
    {
        try { self::ensureRecords($pdo);
            $st = $pdo->prepare("SELECT id, at, session, context_k, cost_usd, who_ref FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND (context_k > ? OR cost_usd > ?) ORDER BY id DESC");
            $st->execute([$id, self::CONTEXT_GUIDE_K, self::COST_GUIDE_USD_HR]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return []; }
    }
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
            . ($sp['n'] ? ' · spend $' . number_format((float) $sp['usd'], 2) . ' over ' . $sp['n'] . ' hand-off' . ($sp['n'] === 1 ? '' : 's') . ', largest context ' . (int) $sp['peak_k'] . 'k' : '') . '</small></h4>';
=======
            . ($sp['n'] ? ' · spend $' . number_format((float) $sp['usd'], 2) . ' over ' . $sp['n'] . ' hand-off' . ($sp['n'] === 1 ? '' : 's') . ', largest context ' . (int) $sp['peak_k'] . 'k' . (!empty($sp['over']) ? ' · ' . (int) $sp['over'] . ' hand-off' . ((int) $sp['over'] === 1 ? '' : 's') . ' past ' . QueueDispatch::CONTEXT_GUIDE_K . 'k' : '') : '') . '</small></h4>';
>>>>>>> NEW

QUESTIONS:
- The brief places the spend line near control-console.php line 1656, but that part of the file isn't carried. I put "N hand-offs past 200k" on the Sessions heading in tv_cb_wq_page, which does print spend(). Is that the intended line? If it is elsewhere, send that excerpt.
