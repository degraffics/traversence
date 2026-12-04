# 0182 release 3 (move 924): the PM in full command

Four attached files are needed but not here, so those parts stop:

- **`app/lib/Scheduler.php`**: I can't add the 5-minute `pm_backstop_tick` job row without its `JOBS` table. Until it lands, `PmCommand::backstop()` runs inside the drain, which runs every 10 minutes.
- **`app/lib/ReleaseWatch.php`**: I can't see what record its byte-check writes. Evidence is matched by `PmCommand::BYTE_CHECK` (see the Suggest lines below).
- **`app/lib/AiClient.php`**: the platform's $40 counter isn't wired to `PmCommand::spend()`. The `platform` channel is ready for it.
- **`app/admin/Access.php` and the Work queue page**: there's no Approve button and no check of who may approve. Approvals come in through a queue move (`"approve"`) or `PmCommand::approve()`.

---

## New: `app/lib/PmCommand.php`

```php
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
    public const BYTE_CHECK = '/\bbyte-?check(ed)?\b[^\n]{0,80}\b(pass(ed|es)?|ok|match(es|ed)?)\b/i';
    /** A fetched batch answer (tools/batch/batch.py fetch_moves writes "Batch <id> ended …"). */
    public const BATCH_ANSWER = '/^Batch \S+ ended\b/';
    /** Records by these never count as the ticket's activity. */
    public const OWN = [self::BY, 'system · the queue'];
    public const FLAG_WORDS = ['stall' => 'a stage with no activity', 'live-no-bytecheck' => 'Live without a byte-check', 'answer-not-applied' => 'a batch answer not applied'];

    private static array $busy = [];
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
            $ids = $pdo->query("SELECT t.id FROM control_gauge_tasks t LEFT JOIN pm_watch w ON w.task_id = t.id WHERE t.kind = 'fix' AND t.cleared_at IS NULL AND t.undone_at IS NULL
                AND COALESCE(t.ticket, 'work') = 'work' AND (w.seen_at IS NULL OR w.seen_at < UTC_TIMESTAMP() - INTERVAL $m MINUTE) ORDER BY COALESCE(t.priority, 4), t.id LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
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
        try { self::need('TeamRunner'); [$t, $terr] = TeamRunner::tier($text, TeamRunner::targetsOf('', [], $text)); return $terr !== '' ? 4 : (int) $t; } catch (Throwable $x) { return 2; }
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
                if ($tier >= 5) { self::need('GaugeTasks');
                    $bid = GaugeTasks::add($pdo, (string) $r['gauge'], 'Decide: ' . mb_substr((string) $r['what'], 0, 300), 'The Project Manager asks the Founder to approve task #' . $id . ' (Tier 5, decisions/0182 Settled 3): ' . mb_substr((string) $r['why'], 0, 250),
                        'the Project Manager (approval of task #' . $id . ')', self::BY, 0, '', 'resolution', $id); }
                QueueDispatch::record($pdo, $id, self::BY, 'question', 'Approval asked of ' . $who . ' (Tier ' . $tier . '): may its plan go to Building? It moves the moment the approval is recorded, and the approval covers its whole chain (decisions/0182 Settled 3, R3a).' . ($bid ? ' Decision Brief: task #' . $bid . '.' : ''), self::ROLE);
                $pdo->prepare('INSERT INTO pm_approvals (task_id, tier, approver, asked_at, brief_id) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE tier = VALUES(tier), approver = VALUES(approver), asked_at = VALUES(asked_at), brief_id = COALESCE(brief_id, VALUES(brief_id))')
                    ->execute([$id, $tier, mb_substr($who, 0, 160), $bid]);
                return ['Task #' . $id . ': approval asked of ' . $who . '.'];
            case 'chase':
                $n = (int) ($a['chases'] ?? 0) + 1;
                QueueDispatch::record($pdo, $id, self::BY, 'question', 'Chase ' . $n . ': the approval asked of ' . (string) $a['approver'] . ' (Tier ' . $tier . ') is still open. Task #' . $id . ' waits at Planning until it\'s recorded.', self::ROLE);
                $pdo->prepare('UPDATE pm_approvals SET chased_at = UTC_TIMESTAMP(), chases = ? WHERE task_id = ?')->execute([$n, $id]);
                return ['Task #' . $id . ': approval chased (' . $n . ').'];
            case 'act':
                $d = QueueDispatch::dispatch($pdo, $id, self::BY, '', true);
                if ($d['state'] !== 'ready') return ['Task #' . $id . ': approved, still held: ' . $d['hold']];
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
```

## New: `app/migrations/2026-12-04_pm_command.sql`

```sql
-- decisions/0182 release 3 (move 924): the Project Manager's approvals, flags, watch and spend ledger. Add-only, safe to run twice.
CREATE TABLE IF NOT EXISTS pm_approvals (task_id INT UNSIGNED NOT NULL PRIMARY KEY, tier TINYINT NOT NULL DEFAULT 0, approver VARCHAR(160) NOT NULL DEFAULT '',
  asked_at DATETIME NULL, chased_at DATETIME NULL, chases INT UNSIGNED NOT NULL DEFAULT 0, brief_id INT UNSIGNED NULL, approved_at DATETIME NULL,
  approved_by VARCHAR(120) NOT NULL DEFAULT '', acted_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pm_flags (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, kind VARCHAR(30) NOT NULL,
  words VARCHAR(400) NOT NULL DEFAULT '', raised_at DATETIME NOT NULL, cleared_at DATETIME NULL, KEY task_kind (task_id, kind)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pm_watch (task_id INT UNSIGNED NOT NULL PRIMARY KEY, seen_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pm_spend (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, task_id INT UNSIGNED NOT NULL,
  channel VARCHAR(12) NOT NULL, usd DECIMAL(10,4) NOT NULL DEFAULT 0, who VARCHAR(120) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '',
  refused TINYINT NOT NULL DEFAULT 0, KEY channel_at (channel, at), KEY task (task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

---

## Edits: `app/lib/QueueDispatch.php`

**1.** OLD
```php
require_once __DIR__ . '/GaugeTasks.php';

final class QueueDispatch
```
NEW
```php
require_once __DIR__ . '/GaugeTasks.php';
require_once __DIR__ . '/PmCommand.php';

final class QueueDispatch
```

**2.** OLD
```php
    /** A claim silent this long on its ticket goes back to the queue: Jason's 12-hour stall (0180's note of 2026-12-02; the ADR
     *  manager's check of plan-200-r2.md O-a). A shorter one is a "Suggest a change to 0180's note", the PM's call at Tier 3. */
    public const SILENT_MINUTES = 720;
```
NEW
```php
    /** The longest a claim stays silent before it goes back to the queue: 12 hours. P1 returns after 1 hour and P2 after 4
     *  (decisions/0182 Settled 1; PmCommand::stallMinutes, the stall rule's mirror; replaces #287 and #288). */
    public const SILENT_MINUTES = 720;
```

**3.** OLD
```php
        if ($tier >= 5) $why[] = 'Tier 5: a Founder ruling first (decisions/0180 §3)';
```
NEW
```php
        $okd = false; try { $okd = PmCommand::approved($pdo, (int) $r['id']); } catch (Throwable $x) {}
        if ($okd) { /* approved by its approver, or its plan above it (decisions/0182 Settled 3, R3a): the tier holds no more */ }
        elseif ($tier >= 5) $why[] = 'Tier 5: a Founder ruling first (decisions/0180 §3)';
```

**4.** OLD
```php
            foreach (self::silent($pdo) as $l) $out[] = $l;
```
NEW
```php
            foreach (self::silent($pdo) as $l) $out[] = $l;
            // the PM's backstop (decisions/0182 Settled 1) rides the drain until Scheduler holds its own 5-minute job
            try { foreach (PmCommand::backstop($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('pm backstop: ' . $x->getMessage()); }
```

**5.** OLD
```php
        if ($kind === 'answer' && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') === 'planning') { try { self::dispatch($pdo, $id, $session, '', false); } catch (Throwable $x) {} }
        return $rid;
```
NEW
```php
        if ($kind === 'answer' && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') === 'planning') { try { self::dispatch($pdo, $id, $session, '', false); } catch (Throwable $x) {} }
        // every record is an event for the Project Manager (decisions/0182 Settled 1 and 7, R38)
        try { PmCommand::onEvent($pdo, $id, 'a ' . $kind . ' record'); } catch (Throwable $x) { error_log('pm event #' . $id . ': ' . $x->getMessage()); }
        return $rid;
```

**6.** OLD
```php
        self::ensure($pdo); self::ensureRecords($pdo); $out = []; $mins = self::SILENT_MINUTES;
```
NEW
```php
        self::ensure($pdo); self::ensureRecords($pdo); $out = []; $mins = self::SILENT_MINUTES; $p1 = PmCommand::stallMinutes(1); $p2 = PmCommand::stallMinutes(2);
```

**7.** OLD
```php
        $st = $pdo->query("SELECT t.id, t.session, t.session_at, GREATEST(
```
NEW
```php
        $st = $pdo->query("SELECT t.id, t.priority, t.session, t.session_at, GREATEST(
```

**8.** OLD
```php
            HAVING last_sign < UTC_TIMESTAMP() - INTERVAL $mins MINUTE ORDER BY t.id LIMIT 40");
```
NEW
```php
            HAVING last_sign < UTC_TIMESTAMP() - INTERVAL (CASE COALESCE(t.priority, 0) WHEN 1 THEN $p1 WHEN 2 THEN $p2 ELSE $mins END) MINUTE ORDER BY t.id LIMIT 40");
```

**9.** OLD
```php
(int) ($mins / 60) . ' hours with no record or move)
```
NEW
```php
round(PmCommand::stallMinutes(isset($r['priority']) ? (int) $r['priority'] : null) / 60, 1) . ' hours with no record or move)
```

## Edits: `app/lib/GaugeTasks.php`

**1.** OLD
```php
        ControlLog::add($pdo, 'control', '', 'Task #' . $r['id'] . ' moved: ' . ($nm[$r['stage']][0] ?? ($r['stage'] ?: 'no stage')) . ' → ' . ($nm[$to][0] ?? $to) . ($why !== '' ? ' (' . $why . ')' : ''), $who, '', $tz);
```
NEW
```php
        ControlLog::add($pdo, 'control', '', 'Task #' . $r['id'] . ' moved: ' . ($nm[$r['stage']][0] ?? ($r['stage'] ?: 'no stage')) . ' → ' . ($nm[$to][0] ?? $to) . ($why !== '' ? ' (' . $why . ')' : ''), $who, '', $tz);
        self::pmEvent($pdo, (int) $r['id']);
```

**2.** OLD
```php
                if ($open === 0) $done($steps ? 'Done: ' . ($rel !== '' ? $rel . ' is live and ' : '') . 'every step is confirmed' : 'Done: ' . ($rel !== '' ? $rel . ' is live' : 'confirmed'));
```
NEW
```php
                // Done only on evidence (decisions/0182 Settled 7): a named release also needs its byte-check recorded
                if ($open === 0 && ($rel === '' || self::pmByteChecked($pdo, (int) $r['id']))) $done($steps ? 'Done: ' . ($rel !== '' ? $rel . ' is live, byte-checked, and ' : '') . 'every step is confirmed' : 'Done: ' . ($rel !== '' ? $rel . ' is live and byte-checked' : 'confirmed'));
```

**3.** OLD
```php
                if ($qd && trim((string) ($m['ask'] ?? '')) !== '') { QueueDispatch::record($pdo, $id, $who, 'question', (string) $m['ask']); $res[] = 'asked on the ticket'; }   // a question goes to the ticket (Jason, 2026-12-03)
```
NEW
```php
                if ($qd && trim((string) ($m['ask'] ?? '')) !== '') { QueueDispatch::record($pdo, $id, $who, 'question', (string) $m['ask']); $res[] = 'asked on the ticket'; }   // a question goes to the ticket (Jason, 2026-12-03)
                // a call's spend, counted on its ticket or refused past its limit; an approval at Tier 3–4 (decisions/0182 Settled 2, 3)
                if ($qd && is_array($m['spend'] ?? null)) { require_once __DIR__ . '/PmCommand.php'; [, $said] = PmCommand::spend($pdo, $id, (string) ($m['spend']['channel'] ?? ''), (float) ($m['spend']['usd'] ?? 0), $who, (string) ($m['spend']['note'] ?? ''), (float) ($m['spend']['cap'] ?? 0)); $res[] = $said; }
                if (trim((string) ($m['approve'] ?? '')) !== '') { require_once __DIR__ . '/PmCommand.php'; $res[] = PmCommand::approve($pdo, $id, $who, (string) $m['approve']); }
```

**4.** OLD
```php
    private static function tz(string $tz): string { return preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? $tz : ''; }
```
NEW
```php
    /** The Project Manager hears every stage move at once (decisions/0182 Settled 1, R38). Never throws. */
    private static function pmEvent(PDO $pdo, int $id): void
    {
        try { if (!class_exists('PmCommand')) require_once __DIR__ . '/PmCommand.php'; PmCommand::onEvent($pdo, $id, 'a stage move'); } catch (Throwable $x) { error_log('pm event #' . $id . ': ' . $x->getMessage()); }
    }

    /** A byte-check recorded on the ticket (PmCommand::BYTE_CHECK); unreadable: no. */
    private static function pmByteChecked(PDO $pdo, int $id): bool
    {
        try { if (!class_exists('PmCommand')) require_once __DIR__ . '/PmCommand.php'; return PmCommand::byteChecked($pdo, $id); } catch (Throwable $x) { return false; }
    }

    private static function tz(string $tz): string { return preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? $tz : ''; }
```

## Edits: `app/lib/TeamRunner.php`

**1.** OLD
```php
        'stall' => ['project-manager', 'Finds a Priority 1 or 2 Work ticket idle 3 days at its stage and opens one "Unstick" ticket in its lane; if that sits 3 days too, asks a session once', 'team.stall', ['min' => 'manager', 'depts' => ['ops']]],
```
NEW
```php
        'stall' => ['project-manager', 'Finds a Work ticket idle past its priority\'s stall time (P1 1 hour, P2 4 hours, else 12 hours) and opens one "Unstick" ticket in its lane; if that sits as long too, asks a session once', 'team.stall', ['min' => 'manager', 'depts' => ['ops']]],
```

**2.** OLD
```php
    /** A Work ticket at Priority 1 or 2 idle this many days at its stage is stalled (the Project Manager's stall step). */
    public const STALL_DAYS = 3;
```
NEW
```php
    /** Stall time by priority, in hours (decisions/0182 Settled 1): P1 1 hour, P2 4 hours, anything else 12 hours at most. Replaces
     *  STALL_DAYS = 3 (#287, #288). PmCommand::STALL_MINUTES mirrors it; a test checks they agree. */
    public const STALL_HOURS = [1 => 1, 2 => 4, 0 => 12];
    public static function stallHours(int $priority): int { return self::STALL_HOURS[$priority] ?? self::STALL_HOURS[0]; }
    /** Whole hours since a UTC time ('' or unreadable: 0). */
    public static function idleHours(string $since, int $now): int { $t = $since !== '' ? strtotime($since . ' UTC') : false; return $t === false ? 0 : max(0, intdiv($now - $t, 3600)); }
    public static function idleWords(int $hours): string { return $hours >= 48 ? intdiv($hours, 24) . ' days' : $hours . ' hour' . ($hours === 1 ? '' : 's'); }
```

**3.** OLD
```php
            . "Task #{id}: {what}\nStage: {stage}, idle {days} days. Priority {priority}. Lane: {lane}.\n"
```
NEW
```php
            . "Task #{id}: {what}\nStage: {stage}, idle {days}. Priority {priority}. Lane: {lane}.\n"
```

**4.** OLD
```php
            'never' => ['takes a ticket a person has', 'sets a priority a person set (it proposes; a person accepts)', 'answers a Founder ruling', 'moves a ticket past a stage the system moves by its own check', 'spends: every step is $0'],
```
NEW
```php
            'never' => ['takes a ticket a person has', 'sets a priority a person set (it proposes; a person accepts)', 'answers a Founder ruling', 'moves a ticket past a stage the system moves by its own check', 'moves a stage without its evidence (tests, Live, byte-check)'],
            'spends' => 'spends only inside the set limits, every call counted (decisions/0182 Settled 2: sessions on Claude Max within each task\'s cap, the Batch API $50 a month, the platform\'s $40 AI cap; PmCommand::spend)',
            'approves' => 'Tiers 1–2 itself; for Tiers 3–5 it asks the approver, chases on events and at the backstop, and acts the moment the approval is recorded (decisions/0182 Settled 3, R3a)',
```

**5.** OLD
```php
            'step_ai' => self::STEP_AI, 'agents_api' => self::AGENTS_API_LIVE, 'stall_days' => self::STALL_DAYS];
```
NEW
```php
            'step_ai' => self::STEP_AI, 'agents_api' => self::AGENTS_API_LIVE, 'stall_hours' => self::STALL_HOURS];
```

**6.** OLD
```php
                    return self::log($pdo, $role, $id, $step, $seen, 'Asked a ' . ($via === 'api' ? 'focused API call' : 'session') . ': still stuck ' . $s['days'] . ' days at '
```
NEW
```php
                    return self::log($pdo, $role, $id, $step, $seen, 'Asked a ' . ($via === 'api' ? 'focused API call' : 'session') . ': still stuck ' . $s['days'] . ' at '
```

**7.** OLD
```php
'Opened task #' . $cid . ' to unstick it (' . $s['days'] . ' days at '
```
NEW
```php
'Opened task #' . $cid . ' to unstick it (' . $s['days'] . ' at '
```

**8.** OLD
```php
        $limit = $priority >= 1 && $priority <= 2
            ? self::STALL_DAYS . ' days idle at a stage, then the Project Manager\'s stall step opens one Unstick ticket in its lane'
            : 'none yet: the ' . self::STALL_DAYS . '-day idle limit applies at Priority 1 or 2' . ($priority === 0 ? ' (it has no priority yet)' : '');
```
NEW
```php
        $limit = self::stallHours($priority) . ' hour' . (self::stallHours($priority) === 1 ? '' : 's') . ' idle at a stage (Priority ' . ($priority ?: 'none') . ', decisions/0182 Settled 1), then the Project Manager raises it and opens one Unstick ticket in its lane';
```

**9.** OLD
```php
        $p = (int) ($t['priority'] ?? 0); if ($p < 1 || $p > 2) return null;
        $sg = (string) ($t['stage'] ?? ''); $names = GaugeTasks::stagesOf('work'); if (!isset($names[$sg])) return null;
        $id = (int) $t['id']; $days = self::idleDays((string) (($t['stage_at'] ?? '') ?: $t['at']), time());
        if ($days < self::STALL_DAYS) return null;
        $base = ['days' => $days,
```
NEW
```php
        $p = (int) ($t['priority'] ?? 0); $lim = self::stallHours($p);   // every priority (decisions/0182 Settled 1)
        $sg = (string) ($t['stage'] ?? ''); $names = GaugeTasks::stagesOf('work'); if (!isset($names[$sg])) return null;
        $id = (int) $t['id']; $hours = self::idleHours((string) (($t['stage_at'] ?? '') ?: $t['at']), time());
        if ($hours < $lim) return null;
        $base = ['days' => self::idleWords($hours),
```

**10.** OLD
```php
            if (!$c) return self::dismissedBefore($pdo, $id, 'stall', self::STALL_DAYS, '"unstick"') ? null : ['level' => 'ticket'] + $base;
            if (self::idleDays((string) $c['at'], time()) < self::STALL_DAYS) return null;
```
NEW
```php
            if (!$c) return self::dismissedBefore($pdo, $id, 'stall', 1, '"unstick"') ? null : ['level' => 'ticket'] + $base;
            if (self::idleHours((string) $c['at'], time()) < $lim) return null;
```

**11.** OLD
```php
            'why' => 'Stalled ' . $s['days'] . ' days at '
```
NEW
```php
            'why' => 'Stalled ' . $s['days'] . ' at '
```

**12.** OLD
```php
        elseif ($days >= self::STALL_DAYS) $next = 'Follow up on ' . $what . ': it has waited ' . $days . ' days at ' . $stageName;
```
NEW
```php
        elseif ($days >= self::RETENTION_QUIET_DAYS) $next = 'Follow up on ' . $what . ': it has waited ' . $days . ' days at ' . $stageName;
```

## Edit: `tools/batch/batch.py`

OLD
```python
        moves.append({"id": t, "record": {"kind": "result", "body": "\n".join(lines)[:8000]}})
    return moves
```
NEW
```python
        # every call counted on its ticket (decisions/0182 Settled 2): the site's ledger counts it, or refuses it past $50 a month
        moves.append({"id": t, "record": {"kind": "result", "body": "\n".join(lines)[:8000]},
                      "spend": {"channel": "batch", "usd": round(d["cost"], 4), "note": f"batch {batch_id}"}})
    return moves
```

---

## Tests

### `app/tests/pm_command_test.php` (run with `php app/tests/pm_command_test.php`)

```php
<?php
declare(strict_types=1);
// The ticket's Done when: P1 idle 1 h flagged; Tier 3 plan requested, chased and moved on approval; Live without byte-check flagged;
// spend refused past a limit. Stubs stand in for ControlLog, QueueDispatch and GaugeTasks; StubPDO answers PmCommand's own SQL.

final class ControlLog { public static array $lines = []; public static function add(PDO $p, string $k, string $a, string $what, string $who = '', string $why = '', string $tz = ''): void { self::$lines[] = $what; } }
final class QueueDispatch {
    public const BY = 'system · the queue'; public static array $calls = [];
    public static function record(PDO $p, int $id, string $s, string $k, string $b, string $role = '', array $x = []): int { self::$calls[] = ['record', $id, $k]; return 1; }
    public static function incident(PDO $p, int $id, string $rule, string $who, string $what, string $ev, string $act, string $by = self::BY, string $role = ''): int { self::$calls[] = ['incident', $id, $rule, $what]; return 1; }
    public static function dispatch(PDO $p, int $id, string $by, string $tz = '', bool $take = true): array { self::$calls[] = ['dispatch', $id]; return ['state' => 'ready', 'hold' => '', 'message' => '']; }
    public static function records(PDO $p, int $id): array { return []; }
}
final class GaugeTasks { public static function task(PDO $p, int $id): ?array { return null; } }

final class StubStmt {
    public array $args = [];
    public function __construct(public string $q, private StubPDO $db) {}
    public function execute(array $a = []): bool { $this->args = $a; $this->db->log[] = [$this->q, $a]; return true; }
    public function fetchColumn() { return str_contains($this->q, 'SUM(usd)') ? $this->db->sum : 0; }
    public function fetch($m = null) { return false; }
    public function fetchAll($m = null): array { return []; }
}
final class StubPDO extends PDO {
    public float $sum = 0.0; public array $log = [];
    public function __construct() {}
    #[\ReturnTypeWillChange] public function exec($q) { return 0; }
    #[\ReturnTypeWillChange] public function prepare($q, $o = []) { return new StubStmt($q, $this); }
}

require __DIR__ . '/../lib/PmCommand.php';

$fail = 0; $ok = function (bool $c, string $name) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$c) $fail++; };
$now = gmmktime(12, 0, 0, 12, 4, 2026); $ago = fn (int $min) => gmdate('Y-m-d H:i:s', $now - $min * 60);

// P1 idle 1 h flagged (and not before); P2 4 h; everything else 12 h at most
$t = ['id' => 1, 'stage' => 'building', 'priority' => 1, 'stage_at' => $ago(60), 'at' => $ago(600), 'rel' => ''];
$ok(isset(PmCommand::mismatches($t, [], $now)['stall']), 'P1 idle 1 hour is flagged');
$ok(!isset(PmCommand::mismatches(['stage_at' => $ago(59)] + $t, [], $now)['stall']), 'P1 idle 59 minutes is not');
$ok(PmCommand::stallMinutes(2) === 240 && PmCommand::stallMinutes(3) === 720 && PmCommand::stallMinutes(null) === 720, 'P2 4 h, others 12 h');
$ok(!isset(PmCommand::mismatches($t, [['at' => $ago(10), 'kind' => 'files', 'body' => 'x', 'session' => 'builder']], $now)['stall']), 'a session record is activity');
$ok(isset(PmCommand::mismatches($t, [['at' => $ago(10), 'kind' => 'question', 'body' => 'x', 'session' => PmCommand::BY]], $now)['stall']), 'the PM\'s own record is not');

// Tier 3: requested, chased, moved on approval
$ok(PmCommand::approvalNext(3, null, $now, 2) === 'ask', 'Tier 3 with no approval: ask');
$asked = ['asked_at' => $ago(30), 'chased_at' => null, 'approved_at' => null, 'acted_at' => null];
$ok(PmCommand::approvalNext(3, $asked, $now, 2) === 'wait', 'asked 30 min ago at P2: wait');
$ok(PmCommand::approvalNext(3, ['asked_at' => $ago(241)] + $asked, $now, 2) === 'chase', 'asked past its stall window: chase');
$ok(PmCommand::approvalNext(3, ['asked_at' => $ago(500), 'chased_at' => $ago(10)] + $asked, $now, 2) === 'wait', 'chased 10 min ago: wait');
$ok(PmCommand::approvalNext(3, ['approved_at' => $ago(0)] + $asked, $now, 2) === 'act', 'approval recorded: act at once');
$ok(PmCommand::approvalNext(3, ['approved_at' => $ago(1), 'acted_at' => $ago(0)] + $asked, $now, 2) === 'none', 'acted: nothing more');
$ok(PmCommand::approvalNext(2, null, $now, 2) === 'none', 'Tier 2: the PM approves itself');

// Live without byte-check flagged; with one, not
$live = ['id' => 2, 'stage' => 'confirmation', 'priority' => 2, 'stage_at' => $ago(6), 'at' => $ago(100), 'rel' => 'x.zip'];
$ok(isset(PmCommand::mismatches($live, [], $now)['live-no-bytecheck']), 'Live without a byte-check is flagged');
$ok(!isset(PmCommand::mismatches($live, [['at' => $ago(3), 'kind' => 'result', 'body' => 'byte-check passed: 14 files match', 'session' => 'verify']], $now)['live-no-bytecheck']), 'a byte-check clears it');
$ok(isset(PmCommand::mismatches(['stage' => 'building'] + $live, [['at' => $ago(6), 'kind' => 'result', 'body' => 'Batch b1 ended 2026-12-04', 'session' => 'Batch (b1)']], $now)['answer-not-applied']), 'a batch answer not applied is flagged');

// spend refused past a limit, counted inside it
$pdo = new StubPDO(); $pdo->sum = 49.0;
[$a] = PmCommand::spend($pdo, 924, 'batch', 2.0, 'Batch (b1)');
$ok($a === false && end($pdo->log)[1][5] === 1, 'batch $2 past $49 of $50: refused and kept as refused');
$ok((bool) array_filter(QueueDispatch::$calls, fn ($c) => $c[0] === 'incident' && $c[2] === '0182'), 'the refusal is an incident under 0182');
[$b] = PmCommand::spend($pdo, 924, 'batch', 0.5, 'Batch (b1)');
$ok($b === true && end($pdo->log)[1][5] === 0, 'batch $0.50 inside the limit: counted');
[$c] = PmCommand::spend($pdo, 924, 'session', 1.0, 'task call', '', 0.0);
$ok($c === false, 'a session with no cap set: refused');

echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
```

### `app/tests/pm_rules_agree_test.php`

```php
<?php
declare(strict_types=1);
// The fingerprinted stall rule (TeamRunner::STALL_HOURS) and PmCommand's mirror agree, and the charter says the new spending line.
require __DIR__ . '/../lib/TeamRunner.php';
require_once __DIR__ . '/../lib/PmCommand.php';
$f = 0;
foreach ([1, 2, 3, 0] as $p) if (TeamRunner::stallHours($p) * 60 !== PmCommand::stallMinutes($p ?: null)) { echo "FAIL priority $p\n"; $f++; }
$c = TeamRunner::CHARTERS['project-manager'];
if (!str_starts_with($c['spends'] ?? '', 'spends only inside the set limits, every call counted') || in_array('spends: every step is $0', $c['never'], true)) { echo "FAIL charter\n"; $f++; }
if (array_key_exists('stall_days', TeamRunner::ruleData())) { echo "FAIL ruleData\n"; $f++; }
echo $f ? "$f failed\n" : "all passed\n"; exit($f ? 1 : 0);
```

### `tools/batch/test_batch_spend.py`

```python
import os, sys, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import batch


class FetchSpend(unittest.TestCase):
    def test_each_ticket_carries_its_spend(self):
        per = {924: {"cost": 0.5, "blank": [], "paths": {"a.md"}, "texts": [("j1", "answer")]}}
        m = batch.fetch_moves("b1", "2026-12-04T02:00Z", per, None)
        self.assertEqual(m[0]["record"]["kind"], "result")
        self.assertTrue(m[0]["record"]["body"].startswith("Batch b1 ended"))   # PmCommand::BATCH_ANSWER reads this
        self.assertEqual(m[0]["spend"], {"channel": "batch", "usd": 0.5, "note": "batch b1"})


if __name__ == "__main__":
    unittest.main()
```

---

**FAQ:** none. Visitors don't see this; it is all on the admin side.

## Suggested decision changes

- **Byte-check record:** Suggest a change to decisions/0182: name the exact record a byte-check writes on its ticket (its kind and words). `PmCommand::BYTE_CHECK` assumes "byte-check … passed/ok/matches". Until `ReleaseWatch` and `checkout.py release-live` write that, every Live ticket stays at Confirmation and is flagged.
- **Session cap:** Suggest a change to decisions/0182 Settled 2/4: set the dollar cap per task kind (apply, verify, collect). Until then, session spends are refused, because there is no limit to spend inside.
- **Batch limit check:** Suggest a change to decisions/0182 Settled 2: `batch.py submit` should read this month's batch total before sending. Today a fetch past $50 is recorded as refused and raised, but only after it was spent.
- **Chase cadence:** Suggest a change to decisions/0182 Settled 3: confirm that the chase cadence is once per stall window (P1 hourly, P2 every 4 h, else 12 h). The decision says "on events and at the backstop" but sets no interval.
- **Who may approve:** Suggest a change to decisions/0180 §1: say who may record a Tier 3/4 approval when it arrives as a queue move. `PmCommand::approve` records who it was but checks no permission (Access isn't attached).

## Release note

**decisions/0182 release 3 (move 924): the PM in full command.** Covers moves 900 and 902, and the withdrawn #287 and #288.

- **Events and backstop:**
  - The PM acts on every event: each ticket record and each stage move.
  - A backstop catches what no event reached. It runs inside the 10-minute drain until `Scheduler.php` gets the 5-minute `pm_backstop_tick` row (file not attached).
- **Stall times:** P1 1 h, P2 4 h, anything else 12 h. This replaces `TeamRunner::STALL_DAYS = 3` and the flat 12-hour `SILENT_MINUTES`.
- **Approvals:**
  - Tiers 3–5 are asked of the right approver: the lane manager, the executive over the lane, or the Founder through a Decision Brief.
  - The PM chases each open approval once per stall window and moves the ticket the moment the approval is recorded. An approved plan covers its whole chain (R3a).
- **Reconciliation:** on every event the PM checks for a stage with no activity, Live without a byte-check, and a batch answer not applied. Each is raised once as a 0182 incident and cleared when fixed.
- **Done needs a byte-check:** Confirmation → Done now needs a byte-check whenever a release is named.
- **Spending:**
  - Every call's spend is counted on its ticket in `pm_spend`, and a call past its limit is refused.
  - The charter line "spends: every step is $0" becomes "spends only inside the set limits, every call counted".
- **Rules fingerprint changed:** `stall_days` became `stall_hours`. The decision tree's approval clears and agents drop back to Planning. **Jason, please press Approve the decision tree again** on the Team page, then raise the ceiling.
- **To deploy:** run the migration `2026-12-04_pm_command.sql`.