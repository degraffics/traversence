<?php
// app/lib/PmCommand.php — the Project Manager in full command (decisions/0182, accepted by Jason 2026-12-04; release 3, move 924;
// its Settled 1, 2, 3 and 7 govern). Covers moves 900 and 902 and the withdrawn tickets #287 and #288.
//   Speed (Settled 1): every step runs on its event. A record on a ticket (QueueDispatch::record) and a stage move
//     (GaugeTasks::setStage) call onEvent() at once. backstop() catches only what no event reached: a ticket not looked at
//     in BACKSTOP_MINUTES. Stall by priority: P1 1 hour, P2 4 hours, anything else 12 hours at most (TeamRunner::STALL_HOURS
//     is the fingerprinted rule; STALL_MINUTES mirrors it, and a test checks they agree).
//   Approvals (Settled 3): the PM approves Tiers 1–2 itself. For Tiers 3–5 it asks the approver (Tier 3 the lane's manager,
//     Tier 4 the executive over that lane, Tier 5 the Founder through a Decision Brief: a Resolution child). It chases on
//     events and at the backstop, once per stall window, and acts the moment the approval is recorded. An approved plan
//     authorizes its whole chain (R3a): a child of an approved ticket is approved.
//   Accuracy (Settled 7): on every event, reconcile() checks the ticket against reality: a stage with no activity past its
//     stall time, Live without a byte-check, a fetched batch answer not applied. A mismatch is raised once (an incident under
//     0182, in pm_flags) and cleared, with a History line, once reality matches again.
//   Spending (Settled 2): spend() counts every call on its ticket (pm_spend) and refuses one past its limit: batch $50 a
//     month (0180:306), platform $40 a month (0180:389), a session up to the cap its task carries (no cap: refused).
// Its own records are by "system · Project Manager"; they never count as activity on the ticket.
declare(strict_types=1);

final class PmCommand
{
    public const BY = 'system · Project Manager';
    public const ROLE = 'project-manager';
    public const RULE = '0182';
    public const BACKSTOP_MINUTES = 5;
    /** Mirrors TeamRunner::STALL_HOURS (the rule the decision tree's fingerprint holds), in minutes. */
    public const STALL_MINUTES = [1 => 60, 2 => 240];
    public const STALL_MAX_MINUTES = 720;
    /** Monthly limits already set (0182 Settled 2). A session's limit is its task's own cap, given per call. */
    public const LIMITS_USD = ['batch' => 50.0, 'platform' => 40.0];
    public const CHANNELS = ['session', 'batch', 'platform'];
    /** A byte-check's evidence in a ticket's records. ASSUMPTION: ReleaseWatch and checkout.py release-live write it in these words. */
    public const BYTE_CHECK = '/\b(synced and byte-?checked|byte-?check(ed)?\b[^\n]{0,80}\b(pass(ed|es)?|ok|match(es|ed)?))\b/i';   // ReleaseWatch's outcome: "Release #n synced and byte-checked by the site (…)" (ReleaseWatch.php ~290)
    /** A fetched batch answer (tools/batch/batch.py fetch_moves writes "Batch <id> ended …"). */
    public const BATCH_ANSWER = '/^Batch \S+ ended\b/';
    /** Records by these never count as the ticket's activity. */
    public const OWN = [self::BY, 'system · the queue'];
    public const FLAG_WORDS = ['stall' => 'a stage with no activity', 'live-no-bytecheck' => 'Live without a byte-check', 'answer-not-applied' => 'a batch answer not applied'];

    private static array $busy = [];
    /** Incidents raised in one request at most (the Release & QA Lead's review, 2026-12-04: no flood on the live queue); the flag still stands. */
    public const INCIDENTS_A_RUN = 5;
    private static int $incidents = 0;
    private static bool $ready = false;

    private static function need(string $cls): void { if (!class_exists($cls)) require_once __DIR__ . '/' . $cls . '.php'; }

    /** Its tables (2026-12-04_pm_command.sql makes them; here where it hasn't run). */
    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_approvals (task_id INT UNSIGNED NOT NULL PRIMARY KEY, tier TINYINT NOT NULL DEFAULT 0, approver VARCHAR(160) NOT NULL DEFAULT '',
            asked_at DATETIME NULL, chased_at DATETIME NULL, chases INT UNSIGNED NOT NULL DEFAULT 0, brief_id INT UNSIGNED NULL, approved_at DATETIME NULL,
            approved_by VARCHAR(120) NOT NULL DEFAULT '', acted_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_flags (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, kind VARCHAR(30) NOT NULL,
            words VARCHAR(400) NOT NULL DEFAULT '', raised_at DATETIME NOT NULL, cleared_at DATETIME NULL, KEY task_kind (task_id, kind)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_watch (task_id INT UNSIGNED NOT NULL PRIMARY KEY, seen_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pm_spend (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, task_id INT UNSIGNED NOT NULL,
            channel VARCHAR(12) NOT NULL, usd DECIMAL(10,4) NOT NULL DEFAULT 0, who VARCHAR(120) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '',
            refused TINYINT NOT NULL DEFAULT 0, KEY channel_at (channel, at), KEY task (task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    // ---- rules, without the database ---------------------------------------------------------------------------------------

    public static function stallMinutes(?int $priority): int { return self::STALL_MINUTES[(int) $priority] ?? self::STALL_MAX_MINUTES; }

    public static function stalled(?int $priority, int $idleMinutes): bool { return $idleMinutes >= self::stallMinutes($priority); }

    /** The next approval step: none | ask | wait | chase | act. $a: its pm_approvals row (or null). */
    public static function approvalNext(int $tier, ?array $a, int $now, ?int $priority): string
    {
        if ($tier < 3) return 'none';
        if ($a && !empty($a['approved_at'])) return empty($a['acted_at']) ? 'act' : 'none';
        if (!$a || empty($a['asked_at'])) return 'ask';
        $last = strtotime((string) (($a['chased_at'] ?? '') ?: $a['asked_at']) . ' UTC');
        return $last !== false && $now - $last >= self::stallMinutes($priority) * 60 ? 'chase' : 'wait';
    }

    /** A ticket against reality: kind => its words. $recs: its control_ticket_sessions rows. */
    public static function mismatches(array $r, array $recs, int $now): array
    {
        $ts = fn ($s) => ($s !== null && $s !== '' && ($t = strtotime((string) $s . ' UTC')) !== false) ? $t : 0;
        $sg = (string) ($r['stage'] ?? ''); $stageAt = $ts($r['stage_at'] ?? null);
        $last = max($stageAt, $ts($r['session_at'] ?? null), $ts($r['at'] ?? null));
        $batch = 0; $applied = 0; $byte = false;
        foreach ($recs as $x) {
            if (in_array((string) ($x['session'] ?? ''), self::OWN, true)) continue;
            $t = $ts($x['at'] ?? null); $k = (string) ($x['kind'] ?? ''); $b = (string) ($x['body'] ?? '');
            $last = max($last, $t);
            if ($k === 'result' && preg_match(self::BATCH_ANSWER, $b)) $batch = max($batch, $t);
            if (in_array($k, ['release', 'files'], true)) $applied = max($applied, $t);
            if (in_array($k, ['result', 'release', 'outcome'], true) && preg_match(self::BYTE_CHECK, $b)) $byte = true;
        }
        $out = []; $p = isset($r['priority']) && $r['priority'] !== null && $r['priority'] !== '' ? (int) $r['priority'] : null;
        if (in_array($sg, ['planning', 'building', 'implementation', 'confirmation'], true) && $last > 0) {
            $idle = intdiv(max(0, $now - $last), 60);
            if (self::stalled($p, $idle)) $out['stall'] = 'No activity for ' . round($idle / 60, 1) . ' hours at ' . ucfirst($sg) . ' (Priority ' . ($p ?: 'none') . ': its stall time is ' . round(self::stallMinutes($p) / 60, 1) . ' hours)';
        }
        $grace = self::BACKSTOP_MINUTES * 60;
        if ($sg === 'confirmation' && trim((string) ($r['rel'] ?? '')) !== '' && !$byte && $now - $stageAt >= $grace)
            $out['live-no-bytecheck'] = 'Live (' . trim((string) $r['rel']) . ') without a byte-check recorded';
        if ($batch > 0 && $applied < $batch && $now - $batch >= $grace)
            $out['answer-not-applied'] = 'A fetched batch answer (' . gmdate('M j, H:i', $batch) . ' UTC) not applied: no files or release recorded after it';
        return $out;
    }

    public static function spendAllowed(float $spent, float $usd, float $limit): bool { return $usd >= 0 && $spent + $usd <= $limit + 1e-9; }

    // ---- events ------------------------------------------------------------------------------------------------------------

    /** One event on a ticket: its approval step, then reconciliation. Lines for a log. Never throws. */
    public static function onEvent(PDO $pdo, int $id, string $why = 'an event'): array
    {
        if ($id < 1 || isset(self::$busy[$id])) return [];
        self::$busy[$id] = true;
        try {
            self::ensure($pdo); self::need('GaugeTasks');
            $r = GaugeTasks::task($pdo, $id);
            if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) return [];
            $tk = (string) ($r['ticket'] ?? 'work') ?: 'work';
            if ($tk === 'resolution' && !empty($r['parent_id'])) { unset(self::$busy[$id]); return self::onEvent($pdo, (int) $r['parent_id'], 'its Decision Brief moved'); }
            if ($tk !== 'work') return [];
            $now = time();
            try { QueueDispatch::sweep($pdo); } catch (Throwable $x) { error_log('queue sweep: ' . $x->getMessage()); }
            $out = array_merge(self::steer($pdo, $r, $now), self::reconcile($pdo, GaugeTasks::task($pdo, $id) ?? $r, $now));
            $pdo->prepare('INSERT INTO pm_watch (task_id, seen_at) VALUES (?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at)')->execute([$id]);
            return $out;
        } catch (Throwable $x) { error_log('pm event #' . $id . ' (' . $why . '): ' . $x->getMessage()); return []; }
        finally { unset(self::$busy[$id]); }
    }

    /** The backstop: every open Work ticket no event reached in BACKSTOP_MINUTES. */
    public static function backstop(PDO $pdo): array
    {
        self::ensure($pdo);
        if ((int) $pdo->query("SELECT GET_LOCK('pm_backstop', 0)")->fetchColumn() !== 1) return [];
        try {
            $m = self::BACKSTOP_MINUTES; $out = [];
            // the first pass seeds the watch without raising, so tickets stalled before this shipped surface 25 a pass, not at once
            if ((int) $pdo->query('SELECT COUNT(*) FROM pm_watch')->fetchColumn() === 0) {
                $n = $pdo->exec("INSERT IGNORE INTO pm_watch (task_id, seen_at) SELECT id, UTC_TIMESTAMP() - INTERVAL $m MINUTE - INTERVAL id SECOND FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work'");
                return ['The Project Manager\'s watch began: ' . (int) $n . ' open tickets, looked at 25 a pass from the next.'];
            }
            $ids = $pdo->query("SELECT t.id FROM control_gauge_tasks t LEFT JOIN pm_watch w ON w.task_id = t.id WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL
                AND COALESCE(t.ticket, 'work') = 'work' AND (w.seen_at IS NULL OR w.seen_at < UTC_TIMESTAMP() - INTERVAL $m MINUTE) ORDER BY w.seen_at IS NOT NULL, w.seen_at, COALESCE(t.priority, 4), t.id LIMIT 25")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $id) foreach (self::onEvent($pdo, (int) $id, 'the 5-minute backstop') as $l) $out[] = $l;
            return $out;
        } finally { $pdo->query("SELECT RELEASE_LOCK('pm_backstop')"); }
    }

    // ---- approvals (Settled 3) ---------------------------------------------------------------------------------------------

    public static function approval(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM pm_approvals WHERE task_id = ?'); $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Approved, itself or by an approved plan above it (R3a). */
    public static function approved(PDO $pdo, int $id, int $depth = 0): bool
    {
        $a = self::approval($pdo, $id); if ($a && !empty($a['approved_at'])) return true;
        if ($depth >= 3) return false;
        self::need('GaugeTasks'); $r = GaugeTasks::task($pdo, $id);
        return $r && !empty($r['parent_id']) && self::approved($pdo, (int) $r['parent_id'], $depth + 1);
    }

    /** Its tier, as the scope gate reads it (QueueDispatch::scope): the one set, else by what it touches (a territory: 4). */
    public static function tierOf(PDO $pdo, array $r): int
    {
        if (isset($r['tier']) && $r['tier'] !== null && $r['tier'] !== '' && (int) $r['tier'] > 0) return (int) $r['tier'];
        $text = implode("\n", [(string) ($r['what'] ?? ''), (string) ($r['why'] ?? ''), (string) ($r['goal'] ?? ''), (string) ($r['in_scope'] ?? ''), (string) ($r['done_when'] ?? '')]);
        try { self::need('TeamRunner'); [$t, $terr] = TeamRunner::tier($text, TeamRunner::targetsOf('', [], $text)); return $terr !== '' ? 4 : (int) $t; } catch (Throwable $x) { return 4; }   // fail closed, as QueueDispatch::scope
    }

    /** Who approves at this tier: the lane's manager (3), the executive over it (4), the Founder by a Decision Brief (5). */
    public static function approverFor(PDO $pdo, array $r, int $tier): string
    {
        if ($tier >= 5) return 'the Founder (a Decision Brief)';
        try {
            self::need('TeamRoster'); $lane = TeamRoster::lane($pdo, $r); $mgr = TeamRoster::laneName($pdo, $lane);
            if ($tier === 3) return 'the ' . $mgr . ' (its lane manager)';
            $row = TeamRoster::bySlug($pdo, $lane); $ex = $row && (string) $row['reports_to'] !== '' ? TeamRoster::bySlug($pdo, (string) $row['reports_to']) : null;
            return $ex ? 'the ' . $ex['name'] . ' (the executive over its lane)' : 'the executive over the ' . $mgr . '\'s lane';
        } catch (Throwable $x) { return $tier === 3 ? 'its lane manager' : 'the executive over its lane'; }
    }

    private static function steer(PDO $pdo, array $r, int $now): array
    {
        $id = (int) $r['id']; if ((string) ($r['stage'] ?? '') !== 'planning') return [];
        $tier = self::tierOf($pdo, $r); if ($tier < 3) return [];
        $p = isset($r['priority']) && $r['priority'] !== null ? (int) $r['priority'] : null;
        $a = self::approval($pdo, $id);
        if ($tier >= 5 && $a && empty($a['approved_at']) && !empty($a['brief_id'])) {   // the Founder's answer is the approval
            self::need('GaugeTasks'); $b = GaugeTasks::brief($pdo, (int) $a['brief_id']) ?? [];
            if ((string) ($b['answer'] ?? '') !== '') {
                $pdo->prepare('UPDATE pm_approvals SET approved_at = UTC_TIMESTAMP(), approved_by = ? WHERE task_id = ?')->execute(['the Founder (Decision Brief, task #' . (int) $a['brief_id'] . ')', $id]);
                $a = self::approval($pdo, $id);
            }
        }
        if ((!$a || empty($a['approved_at'])) && self::approved($pdo, $id)) $a = ['asked_at' => 'chain', 'approved_at' => 'chain', 'acted_at' => null];   // R3a
        self::need('QueueDispatch');
        switch (self::approvalNext($tier, $a, $now, $p)) {
            case 'ask':
                $who = self::approverFor($pdo, $r, $tier); $bid = null;
                // the row first, so a failure after it never asks twice (the Release & QA Lead's review, 2026-12-04)
                $pdo->prepare('INSERT INTO pm_approvals (task_id, tier, approver, asked_at) VALUES (?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE tier = VALUES(tier), approver = VALUES(approver), asked_at = VALUES(asked_at)')
                    ->execute([$id, $tier, mb_substr($who, 0, 160)]);
                $had = self::approval($pdo, $id);
                if ($tier >= 5 && empty($had['brief_id'])) { self::need('GaugeTasks');
                    $bid = GaugeTasks::add($pdo, (string) $r['gauge'], 'Decide: ' . mb_substr((string) $r['what'], 0, 300), 'The Project Manager asks the Founder to approve task #' . $id . ' (Tier 5, decisions/0182 Settled 3): ' . mb_substr((string) $r['why'], 0, 250),
                        'the Project Manager (approval of task #' . $id . ')', self::BY, 0, '', 'resolution', $id);
                    $pdo->prepare('UPDATE pm_approvals SET brief_id = ? WHERE task_id = ? AND brief_id IS NULL')->execute([$bid, $id]); }
                QueueDispatch::record($pdo, $id, self::BY, 'question', 'Approval asked of ' . $who . ' (Tier ' . $tier . '): may its plan go to Building? It moves the moment the approval is recorded, and the approval covers its whole chain (decisions/0182 Settled 3, R3a).' . ($bid ? ' Decision Brief: task #' . $bid . '.' : ''), self::ROLE);
                return ['Task #' . $id . ': approval asked of ' . $who . '.'];
            case 'chase':
                $n = (int) ($a['chases'] ?? 0) + 1;
                $pdo->prepare('UPDATE pm_approvals SET chased_at = UTC_TIMESTAMP(), chases = ? WHERE task_id = ?')->execute([$n, $id]);   // first: a failed record never re-chases
                QueueDispatch::record($pdo, $id, self::BY, 'question', 'Chase ' . $n . ': the approval asked of ' . (string) $a['approver'] . ' (Tier ' . $tier . ') is still open. Task #' . $id . ' waits at Planning until it\'s recorded.', self::ROLE);
                return ['Task #' . $id . ': approval chased (' . $n . ').'];
            case 'act':
                try { $d = QueueDispatch::dispatch($pdo, $id, self::BY, '', true); } catch (Throwable $x) { $d = ['state' => 'held', 'hold' => $x->getMessage()]; }
                $moved = (string) (GaugeTasks::task($pdo, $id)['stage'] ?? 'planning') !== 'planning';   // acted once its stage really moved
                if ($d['state'] !== 'ready' && !$moved) return ['Task #' . $id . ': approved, still held: ' . $d['hold']];
                $pdo->prepare('INSERT INTO pm_approvals (task_id, tier, acted_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE acted_at = VALUES(acted_at)')->execute([$id, $tier]);
                return ['Task #' . $id . ': approved, moved to Building.'];
        }
        return [];
    }

    /** Record an approval at Tier 3 or 4 (Tier 5 is the Founder's answer to its Decision Brief). The PM acts on it at once. */
    public static function approve(PDO $pdo, int $id, string $who, string $words = ''): string
    {
        self::ensure($pdo); self::need('GaugeTasks');
        $r = GaugeTasks::task($pdo, $id);
        if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        if (trim($who) === '') throw new RuntimeException('Who approves it?');
        $tier = self::tierOf($pdo, $r);
        if ($tier >= 5) throw new RuntimeException('Tier 5: only the Founder approves it, by answering its Decision Brief.');
        if ($tier < 3) return 'Tier ' . $tier . ': the Project Manager approves it itself (decisions/0182 Settled 3).';
        $pdo->prepare("INSERT INTO pm_approvals (task_id, tier, approved_at, approved_by) VALUES (?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE approved_by = IF(approved_at IS NULL, VALUES(approved_by), approved_by), approved_at = COALESCE(approved_at, VALUES(approved_at))")
            ->execute([$id, $tier, mb_substr($who, 0, 120)]);
        self::need('QueueDispatch');
        QueueDispatch::record($pdo, $id, $who, 'answer', 'Approved (Tier ' . $tier . ')' . (trim($words) !== '' ? ': ' . trim($words) : '') . '. Its plan and whole chain may go ahead (R3a).', 'approver');
        self::onEvent($pdo, $id, 'its approval');
        $now = GaugeTasks::task($pdo, $id);
        return 'Approved: task #' . $id . ' is at ' . ucfirst((string) ($now['stage'] ?? 'planning')) . (($now['stage'] ?? '') === 'planning' && trim((string) ($now['hold'] ?? '')) !== '' ? ' (still held: ' . $now['hold'] . ')' : '') . '.';
    }

    // ---- reconciliation (Settled 7) ----------------------------------------------------------------------------------------

    public static function reconcile(PDO $pdo, array $r, int $now): array
    {
        self::need('QueueDispatch'); $id = (int) $r['id'];
        $mm = self::mismatches($r, QueueDispatch::records($pdo, $id), $now);
        $st = $pdo->prepare('SELECT kind FROM pm_flags WHERE task_id = ? AND cleared_at IS NULL'); $st->execute([$id]);
        $open = array_flip(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)));
        $act = ['stall' => 'raised on the ticket; at Planning the approval is chased, a silent session is returned by the drain',
            'live-no-bytecheck' => 'raised: it stays at Confirmation (never Done) until its byte-check is recorded',
            'answer-not-applied' => 'raised: the answer waits for its apply task call (decisions/0182 §2)'];
        $out = [];
        foreach ($mm as $k => $words) {
            if (isset($open[$k])) continue;
            $pdo->prepare('INSERT INTO pm_flags (task_id, kind, words, raised_at) VALUES (?, ?, ?, UTC_TIMESTAMP())')->execute([$id, $k, mb_substr($words, 0, 400)]);
            if (++self::$incidents > self::INCIDENTS_A_RUN) { $out[] = 'Task #' . $id . ': ' . self::FLAG_WORDS[$k] . ' flagged (its incident waits: ' . self::INCIDENTS_A_RUN . ' a run at most).'; continue; }
            QueueDispatch::incident($pdo, $id, self::RULE, $k === 'live-no-bytecheck' ? 'release ' . trim((string) $r['rel']) : 'ticket #' . $id, $words,
                'https://traversence.com/admin/config/control?tab=development#wq-' . $id, $act[$k], self::BY, self::ROLE);
            $out[] = 'Task #' . $id . ': ' . self::FLAG_WORDS[$k] . ' raised.';
        }
        foreach (array_keys($open) as $k) {
            if (isset($mm[$k])) continue;
            $pdo->prepare('UPDATE pm_flags SET cleared_at = UTC_TIMESTAMP() WHERE task_id = ? AND kind = ? AND cleared_at IS NULL')->execute([$id, $k]);
            self::need('ControlLog'); ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' reconciled: ' . (self::FLAG_WORDS[$k] ?? $k) . ' no longer stands', self::BY);
            $out[] = 'Task #' . $id . ': ' . (self::FLAG_WORDS[$k] ?? $k) . ' cleared.';
        }
        return $out;
    }

    /** Has a byte-check passed on this ticket (the evidence Confirmation → Done needs once a release is named)? */
    public static function byteChecked(PDO $pdo, int $id): bool
    {
        self::need('QueueDispatch');
        foreach (QueueDispatch::records($pdo, $id) as $x)
            if (in_array((string) $x['kind'], ['result', 'release', 'outcome'], true) && preg_match(self::BYTE_CHECK, (string) $x['body'])) return true;
        return false;
    }

    // ---- spending (Settled 2) ----------------------------------------------------------------------------------------------

    /**
     * Count one call on its ticket, or refuse it past its limit. $cap: a session task's own cap in dollars (its brief's).
     * Returns [allowed, the line]. A refused call is kept (refused = 1) and raised as an incident under 0182.
     */
    public static function spend(PDO $pdo, int $task, string $channel, float $usd, string $who, string $note = '', float $cap = 0.0): array
    {
        self::ensure($pdo);
        if (!in_array($channel, self::CHANNELS, true)) throw new RuntimeException('A spend is on one of: ' . implode(', ', self::CHANNELS) . '.');
        if ($usd < 0) throw new RuntimeException('A spend is zero or more dollars.');
        if ($channel === 'session') {
            $st = $pdo->prepare("SELECT COALESCE(SUM(usd), 0) FROM pm_spend WHERE channel = 'session' AND refused = 0 AND task_id = ?"); $st->execute([$task]);
            $limit = max(0.0, $cap); $of = 'this task\'s cap';
        } else {
            $st = $pdo->prepare("SELECT COALESCE(SUM(usd), 0) FROM pm_spend WHERE channel = ? AND refused = 0 AND at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')"); $st->execute([$channel]);
            $limit = self::LIMITS_USD[$channel]; $of = 'this month\'s ' . $channel . ' limit';
        }
        $spent = (float) $st->fetchColumn(); $ok = self::spendAllowed($spent, $usd, $limit);
        $pdo->prepare('INSERT INTO pm_spend (at, task_id, channel, usd, who, note, refused) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?)')
            ->execute([$task, $channel, round($usd, 4), mb_substr($who, 0, 120), mb_substr($note, 0, 255), $ok ? 0 : 1]);
        $line = 'Task #' . $task . ' ' . $channel . ' spend $' . number_format($usd, 4) . ($ok ? ' counted' : ' refused') . ': $' . number_format($spent + ($ok ? $usd : 0), 2) . ' of ' . $of . ' ($' . number_format($limit, 2) . ')' . ($note !== '' ? ' · ' . $note : '');
        self::need('ControlLog'); ControlLog::add($pdo, 'control', '', $line, $who);
        if (!$ok) { self::need('QueueDispatch');
            QueueDispatch::incident($pdo, $task, self::RULE, $who, 'a ' . $channel . ' call of $' . number_format($usd, 4) . ' would pass ' . $of . ' ($' . number_format($spent, 2) . ' of $' . number_format($limit, 2) . ' used)', '', 'refused: nothing more is spent there', self::BY, self::ROLE); }
        return [$ok, $line];
    }
}
