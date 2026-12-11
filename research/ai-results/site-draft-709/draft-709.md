PLAN:
Assumes: GaugeTasks::task(pdo,id) exists (used throughout this file); `$x` in record() is the extras array holding context_k and cost_usd (as given).
Assumes: spend() and record() keep their existing signatures; overGuide(pdo,id) is a new public static returning rows of the over-guide 'end' records (context_k, cost_usd, session as "who", at, id).
Limits: CONTEXT_GUIDE_K=200 and the $10 per hour figure come from R6's guide (named in the brief: R6, decisions/0182 Why); both are cited in a comment on their lines. They are R6's fixed guide numbers, not tunable settings. Assumes: R6 is the Hand-off rule, per RULE_WORDS.
Cost per hour: a record has no session duration given, so the hour figure is measured from the session's own 'start' record on that ticket to this 'end' (at least one minute, to avoid a zero divisor). If no 'start' record exists, only the context test applies.
The incident for an end record: QueueDispatch::incident() calls record() with kind 'incident', not 'end', so there is no recursion.
spend() gains 'over' = count of 'end' records with context_k > CONTEXT_GUIDE_K; the failure fallback returns 'over' => 0.
control-console.php: a ticket's spend line is in tv_cb_wq_page, so I append "· N hand-offs past 200k" to that existing spend text.
Not done here: the session manager's per-event self-check (its handoffs/session-manager.md routine, out of this release). Tests and faq.md are written by the applying session.

FILES:
app/lib/QueueDispatch.php @ 12000edc62b474ab
app/admin/control-console.php @ a809fafd0ff64f16

CHANGES:
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
    private static bool $ready = false;

    /** The columns it keeps on a ticket
=======
    /** R6's context guide in thousands of tokens: a hand-off past it is an R6 incident (R6; decisions/0182 Why: 200k). */
    public const CONTEXT_GUIDE_K = 200;
    /** R6's cost guide in US dollars per hour of a session's work (R6; decisions/0182 Why: about $10/h). */
    public const COST_GUIDE_USD_HOUR = 10;
    private static bool $ready = false;

    /** The columns it keeps on a ticket
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
        self::teamStep($pdo, $id, $kind === 'answer');   // a record is an event too
=======
        // a hand-off past R6's guide is an incident (R6): context over CONTEXT_GUIDE_K, or cost over the per-hour guide
        if ($kind === 'end' && ($ck !== null || $cu !== null)) {
            $over = [];
            if ($ck !== null && $ck > self::CONTEXT_GUIDE_K) $over[] = 'context ' . $ck . 'k is past the ' . self::CONTEXT_GUIDE_K . 'k guide';
            if ($cu !== null) {
                try {
                    $st0 = $pdo->prepare("SELECT MIN(at) FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind = 'start'");
                    $st0->execute([$id, mb_substr($session, 0, 120)]); $t0 = $st0->fetchColumn();
                    if ($t0) { $hrs = max(1, time() - (int) strtotime((string) $t0 . ' UTC')) / 3600; $rate = $cu / max($hrs, 1 / 60);
                        if ($rate > self::COST_GUIDE_USD_HOUR) $over[] = 'cost $' . number_format($cu, 2) . ' is $' . number_format($rate, 2) . ' an hour, past the $' . self::COST_GUIDE_USD_HOUR . '/h guide'; }
                } catch (Throwable $e3) { error_log('hand-off cost check #' . $id . ': ' . $e3->getMessage()); }
            }
            if ($over) { try { self::incident($pdo, $id, 'R6', $session, 'hand-off past the guide: ' . implode('; ', $over), 'https://traversence.com/admin/config/control?tab=development#wq-' . $id, 'recorded; the session manager reviews it'); } catch (Throwable $e4) { error_log('hand-off incident #' . $id . ': ' . $e4->getMessage()); } }
        }
        self::teamStep($pdo, $id, $kind === 'answer');   // a record is an event too
>>>>>>> NEW
=== app/lib/QueueDispatch.php ===
<<<<<<< OLD
            return ['n' => (int) ($r['n'] ?? 0), 'usd' => round((float) ($r['usd'] ?? 0), 2), 'peak_k' => (int) ($r['peak'] ?? 0)];
        } catch (Throwable $x) { return ['n' => 0, 'usd' => 0.0, 'peak_k' => 0]; }
    }
=======
            $o = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND context_k > ?");
            $o->execute([$id, self::CONTEXT_GUIDE_K]);
            return ['n' => (int) ($r['n'] ?? 0), 'usd' => round((float) ($r['usd'] ?? 0), 2), 'peak_k' => (int) ($r['peak'] ?? 0), 'over' => (int) $o->fetchColumn()];
        } catch (Throwable $x) { return ['n' => 0, 'usd' => 0.0, 'peak_k' => 0, 'over' => 0]; }
    }

    /** A ticket's hand-offs past R6's context guide: each ['id', 'at', 'session' (who), 'context_k', 'cost_usd'], newest first. */
    public static function overGuide(PDO $pdo, int $id): array
    {
        try { self::ensureRecords($pdo);
            $st = $pdo->prepare("SELECT id, at, session, context_k, cost_usd FROM control_ticket_sessions WHERE task_id = ? AND kind = 'end' AND context_k > ? ORDER BY id DESC");
            $st->execute([$id, self::CONTEXT_GUIDE_K]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $x) { return []; }
    }
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
. ' hand-off' . ($sp['n'] === 1 ? '' : 's') . ', largest context ' . (int) $sp['peak_k'] . 'k' : '') . '</small></h4>';
=======
. ' hand-off' . ($sp['n'] === 1 ? '' : 's') . ', largest context ' . (int) $sp['peak_k'] . 'k' . (!empty($sp['over']) ? ' · ' . (int) $sp['over'] . ' hand-off' . ((int) $sp['over'] === 1 ? '' : 's') . ' past ' . QueueDispatch::CONTEXT_GUIDE_K . 'k' : '') : '') . '</small></h4>';
>>>>>>> NEW

QUESTIONS:
none
