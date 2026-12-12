<?php
// app/lib/QueueTruth.php — the Work queue tells the truth (ticket #609, item 8 part 1 of research/discussions/
// 2026-12-09-batch-stall-and-scheduler.md; approved by Jason 2026-12-09: "Item 8 is approved to build"; "Go ahead" 2026-12-10).
// One place for the queue's priority levels, its flags and what a ticket waits on, read by GaugeTasks::queue (the page and
// the gauge), TeamRunner::order (the Team's pick) and QueueDispatch (the drain and the Critical stall check).
//   Levels (Jason's words): Critical (live harm, money, the site down: starts at once by event, stalled after 1 hour, Jason
//     told), Urgent (today: stalled after 4 hours), Due (by its date, overdue first), Routine (oldest first, rising as it
//     waits). Stored in control_gauge_tasks.level; priority is kept as its number (1 Critical, 2 Urgent, 3 Due, 4 Routine)
//     so every reader of priority (QueueDispatch::silent, TeamRunner::STALL_HOURS, PmCommand::stallMinutes; decisions/0182
//     Settled 1: P1 1 hour, P2 4 hours) keeps working unchanged. The number before (1–3) is kept in priority_was.
//   Mapping of the old priorities (2026-12-10_queue_truth.sql, safe twice): 1 → Urgent; 2, 3 and not set → Due when the
//     ticket has a due date, else Routine. Nothing becomes Critical by mapping: Critical needs its live-harm reason, and it
//     emails Jason.
//   Special request: a tag (asked_by: who asked), not a level; tagging an untagged Due or Routine ticket makes it Urgent.
//   Flags, not statuses: late (past its due date; an Urgent or Critical one not done the day it was set) and stalled (a
//     Critical or Urgent ticket with no activity past its stall time, on hold and waiting on Jason excepted).
//   Waiting on… computed from the ticket as it is now (replaces the stored "Still missing…" hold text, move 1123): Jason,
//     an approval, design, a batch answer, a help request, its scope, the release pipeline.
// The one bound not in Jason's words, the Routine rise, is the Thresholds setting queue_routine_rise_days.
//   Expedited (#1136, pipeline repairs; approved by the CEO with the Founder, 2026-12-11, on the scope call's suggestion in
//     queue move 7895: "an expedite flag set only by a recorded Founder direction (cited on the ticket) moves it ahead in
//     queue order"; Jason, 2026-12-11: "a new ticket can be created and expedited with extreme speed from concept to live"):
//     a flag, not a level. An expedited ticket is taken next, ahead of every level, wherever the order is computed (sortKey
//     for the Team's pick, lanes and drafts; QueueDispatch::drain; build-requests.json for the sessions). It is set only
//     with the Founder's recorded direction cited (expedite(); kept in expedited_why and in the ticket's History), never by
//     a task call (GaugeTasks::fromGit), and it changes the order only: every gate, tier check and review stays as it is.
//     Its level, stall time and flags are unchanged. Clearing it (an empty citation) is its Undo.
declare(strict_types=1);

final class QueueTruth
{
    /** key => [the number in priority, its name, what it means]. */
    public const LEVELS = [
        'critical' => [1, 'Critical', 'live harm, money or the site down: starts at once, stalled after 1 hour, Jason told'],
        'urgent' => [2, 'Urgent', 'today: stalled after 4 hours'],
        'due' => [3, 'Due', 'by its due date, overdue first'],
        'routine' => [4, 'Routine', 'oldest first, rising as it waits'],
    ];
    /** The rise's setting (Thresholds::GATES); its default stands until Tier 4 (COO/CTO) authorizes it (#609). */
    public const RISE_KEY = 'queue_routine_rise_days';
    public const WAIT_KINDS = ['jason' => 'Jason', 'approval' => 'approval', 'design' => 'design', 'batch' => 'a batch answer', 'help' => 'a help request', 'scope' => 'its scope', 'pipeline' => 'the release pipeline'];
    private static bool $ready = false;

    /** The columns (the migration adds them; here too where it hasn't run yet, as QueueDispatch::ensure does). */
    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $have = array_flip(array_map('strtolower', array_column($pdo->query("SHOW COLUMNS FROM control_gauge_tasks")->fetchAll(PDO::FETCH_ASSOC), 'Field')));
        foreach (['level' => "VARCHAR(10) NOT NULL DEFAULT ''", 'level_at' => 'DATETIME NULL', 'priority_was' => 'TINYINT NULL', 'asked_by' => "VARCHAR(120) NOT NULL DEFAULT ''",
            'expedited_at' => 'DATETIME NULL', 'expedited_why' => "VARCHAR(255) NOT NULL DEFAULT ''" /* #1136: 2026-12-11-pipeline-repairs-1136-expedite.sql adds them; here too where it hasn't run yet */] as $c => $def)
            if (!isset($have[$c])) { try { $pdo->exec("ALTER TABLE control_gauge_tasks ADD COLUMN $c $def"); } catch (Throwable $x) { error_log('queue truth: ' . $x->getMessage()); } }
        self::$ready = true;
    }

    /** The mapping of a priority as it was (1–3 or none) and a due date onto a level. */
    public static function fromPriority($p, $due): string
    {
        return (int) $p === 1 ? 'urgent' : (trim((string) $due) !== '' ? 'due' : 'routine');
    }

    /** A row's level: its own, else its priority read as the level's number (1–4), else the mapping. */
    public static function level(array $r): string
    {
        $l = (string) ($r['level'] ?? '');
        if (isset(self::LEVELS[$l])) return $l;
        return self::fromPriority($r['priority'] ?? null, $r['due_on'] ?? '');
    }

    /** A level from the editor's or a move's value: a key, a name, or the number 1–4. '' when it isn't one. */
    public static function parse(string $v): string
    {
        $v = strtolower(trim($v));
        if (isset(self::LEVELS[$v])) return $v;
        foreach (self::LEVELS as $k => [$n]) if ($v === (string) $n) return $k;
        return '';
    }

    public static function name(string $level): string { return self::LEVELS[$level][1] ?? ''; }

    /** The stall time in minutes for Critical and Urgent (the decision tree's STALL_HOURS through PmCommand); null for the rest. */
    public static function stallMinutes(string $level): ?int
    {
        if ($level !== 'critical' && $level !== 'urgent') return null;
        if (!class_exists('PmCommand')) require_once __DIR__ . '/PmCommand.php';
        return PmCommand::stallMinutes(self::LEVELS[$level][0]);
    }

    /** The Routine rise in days (Thresholds; its default when the setting can't be read). */
    public static function riseDays(?PDO $pdo = null): int
    {
        $d = 7;
        if ($pdo) { try { if (!class_exists('Thresholds')) require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, self::RISE_KEY); if (is_numeric($v) && (int) $v > 0) $d = (int) $v; } catch (Throwable $x) {} }
        return $d;
    }

    /** Is the ticket closed (done or withdrawn)? */
    private static function closed(array $r): bool { return ($r['cleared_at'] ?? null) !== null || ($r['undone_at'] ?? null) !== null; }

    /**
     * Its flags: ['late' => words or '', 'stalled' => words or '']. $last: its last activity (unix time: a move, a record, a
     * claim, a level set); $waiting: its waiting-on kind ('' when none).
     */
    public static function flags(array $r, int $now, int $last, string $waiting = ''): array
    {
        $out = ['late' => '', 'stalled' => ''];
        if (self::closed($r)) return $out;
        $lv = self::level($r); $today = gmdate('Y-m-d', $now);
        $due = trim((string) ($r['due_on'] ?? ''));
        $set = !empty($r['level_at']) ? gmdate('Y-m-d', (int) strtotime($r['level_at'] . ' UTC')) : '';
        if ($due !== '' && $due < $today) $out['late'] = 'was due ' . gmdate('M j, Y', (int) strtotime($due . ' 00:00 UTC'));   // as the Due section shows it (Design review)
        elseif (($lv === 'urgent' || $lv === 'critical') && $set !== '' && $set < $today) $out['late'] = self::name($lv) . ' since ' . $set . ', not done that day';
        $m = self::stallMinutes($lv);
        if ($m !== null && (string) ($r['stage'] ?? '') !== 'hold' && $waiting !== 'jason' && $last > 0 && $now - $last >= $m * 60)
            $out['stalled'] = 'no activity for ' . self::span($now - $last) . ' (' . self::name($lv) . ' stalls after ' . self::span($m * 60) . ')';
        return $out;
    }

    private static function span(int $s): string
    {
        if ($s < 3600) return max(1, intdiv($s, 60)) . ' min';
        if ($s < 172800) { $h = intdiv($s, 3600); return $h . ' hour' . ($h === 1 ? '' : 's'); }
        return intdiv($s, 86400) . ' days';
    }

    /**
     * What it waits on, now: [kind, words] or null. $c: 'hold' (the stored hold's reasons, the tier, money and pipeline ones
     * still standing), 'gate' (GaugeTasks::gate now), 'approval' (the approver asked, not yet answered), 'design'
     * (DesignGate::due), 'batch' (a batch submitted with no answer yet), 'help' (open help requests).
     */
    public static function waitingOn(array $r, array $c): ?array
    {
        if (self::closed($r)) return null;
        $tk = (string) ($r['ticket'] ?? 'work') ?: 'work'; $sg = (string) ($r['stage'] ?? '');
        if ($sg === 'hold') return null;
        if ($tk === 'resolution' && $sg === 'waiting') return ['jason', 'Waiting on Jason: his ruling on its brief'];
        $hold = array_values(array_filter(array_map('trim', explode(' · ', (string) ($c['hold'] ?? '')))));
        foreach ($hold as $h) if (str_starts_with($h, 'Tier 5')) return ['jason', 'Waiting on Jason: a Founder ruling first'];
        if (($c['approval'] ?? '') !== '') return ['approval', 'Waiting on approval: ' . $c['approval']];
        foreach ($hold as $h) if (preg_match('/^(Tier [34]|Its words suggest|Real money)/', $h)) return ['approval', 'Waiting on approval: ' . $h];
        if (!empty($c['design'])) { $d = $c['design'][0]; return ['design', 'Waiting on design: ' . ($d['name'] ?? 'the Design reviewer')]; }
        if (!empty($c['batch'])) return ['batch', 'Waiting on a batch answer: ' . $c['batch']];
        if (!empty($c['help'])) return ['help', 'Waiting on a help request: ' . mb_substr(preg_replace('/^Help request:?\s*/i', '', (string) $c['help'][0]), 0, 140)];
        if ($sg === 'planning' && !empty($c['gate'])) return ['scope', 'Waiting on its scope: ' . implode(', ', (array) $c['gate'])];
        foreach ($hold as $h) if (str_starts_with($h, 'Guard STOP')) return ['pipeline', 'Waiting on the release pipeline: ' . $h];
        return null;
    }

    /**
     * Its place in the order: [band, date, id]. Expedited -1 (the one expedited first comes first; #1136), then Critical 0,
     * Urgent 1 (each oldest first), Due 2 by its date (overdue first), Routine 3 oldest first; a Routine ticket older than
     * the rise joins the Due band at the day it rose.
     */
    public static function sortKey(array $r, int $now, int $rise): array
    {
        if (self::expedited($r)) return [-1, (string) $r['expedited_at'], (int) $r['id']];   // taken next, ahead of the queue's order (#1136)
        $lv = self::level($r); $at = (int) strtotime(((string) ($r['at'] ?? '')) . ' UTC') ?: $now;
        $setAt = !empty($r['level_at']) ? (int) strtotime($r['level_at'] . ' UTC') : $at;
        if ($lv === 'critical') return [0, gmdate('Y-m-d H:i:s', $setAt), (int) $r['id']];
        if ($lv === 'urgent') return [1, gmdate('Y-m-d H:i:s', $setAt), (int) $r['id']];
        $due = trim((string) ($r['due_on'] ?? ''));
        if ($lv === 'due' && $due !== '') return [2, $due, (int) $r['id']];
        $rose = gmdate('Y-m-d', $at + $rise * 86400);
        if ($rose <= gmdate('Y-m-d', $now)) return [2, $rose, (int) $r['id']];
        return [3, gmdate('Y-m-d H:i:s', $at), (int) $r['id']];
    }

    /** The queue in the order the Team takes it. */
    public static function order(array $q, ?int $now = null, ?int $rise = null): array
    {
        $now = $now ?? time(); $rise = $rise ?? self::riseDays();
        usort($q, fn ($a, $b) => self::sortKey($a, $now, $rise) <=> self::sortKey($b, $now, $rise));
        return $q;
    }

    /** Is the ticket expedited (#1136): the flag set, with the Founder's direction cited? */
    public static function expedited(array $r): bool { return trim((string) ($r['expedited_at'] ?? '')) !== ''; }

    /** Pure: the expedited tickets first, each group in the order it came in (for a list that was rotated after it was ordered: TeamRunner::draftBatch). */
    public static function ahead(array $q): array
    {
        return array_merge(array_values(array_filter($q, fn ($t) => self::expedited((array) $t))), array_values(array_filter($q, fn ($t) => !self::expedited((array) $t))));
    }

    /** What a citation of the Founder's recorded direction names: him, and where it is recorded (a queue move, a decision or its date). */
    public const EXPEDITE_WHO = '/\b(Jason|the Founder|Founder)\b/i';
    public const EXPEDITE_WHERE = '/(\bmove\s+#?\d+|\bdecisions\/\d{4}|\b20\d\d-\d\d-\d\d\b)/i';

    /**
     * Expedite a ticket (#1136): taken next, ahead of the queue's order. $cite: the Founder's recorded direction, naming him and
     * where it is recorded (e.g. 'Jason, 2026-12-11, queue move 7899'); '' clears the flag (its Undo). The order only: no gate,
     * tier check or review is skipped. A newly expedited ticket's next step runs now (QueueDispatch::dispatch, the event, R38),
     * as a new Critical's does; nobody is emailed (its level is unchanged). Returns the words for the move's result.
     */
    public static function expedite(PDO $pdo, int $id, string $cite, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('Task #' . $id . ' isn\'t there.');
        $cite = mb_substr(trim((string) preg_replace('/\s+/', ' ', $cite)), 0, 255); $was = self::expedited($r);
        if ($cite === '') {
            if (!$was) return 'It isn\'t expedited.';
            $pdo->prepare("UPDATE control_gauge_tasks SET expedited_at = NULL, expedited_why = '' WHERE id = ?")->execute([$id]);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' no longer expedited: back in the queue\'s order (was: ' . (string) ($r['expedited_why'] ?? '') . ')', $who, '', $tz);
            return 'No longer expedited: back in the queue\'s order.';
        }
        if (self::closed($r)) throw new RuntimeException('Task #' . $id . ' is closed: only an open ticket is expedited.');
        if (!preg_match(self::EXPEDITE_WHO, $cite) || !preg_match(self::EXPEDITE_WHERE, $cite))
            throw new RuntimeException('an expedite cites the Founder\'s recorded direction: who (Jason) and where it is recorded (a queue move, a decision or its date), e.g. "Jason, 2026-12-11, queue move 7899" (#1136)');
        if ($was && (string) ($r['expedited_why'] ?? '') === $cite) return 'It\'s expedited already.';
        // its place among the expedited is kept when only the citation changes
        $pdo->prepare('UPDATE control_gauge_tasks SET expedited_at = COALESCE(expedited_at, UTC_TIMESTAMP()), expedited_why = ? WHERE id = ?')->execute([$cite, $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ($was ? ' expedited, its citation changed: ' : ' expedited: taken next, ahead of the queue\'s order. The Founder\'s recorded direction: ') . $cite, $who, '', $tz);
        if ($was) return 'Expedited: its citation is changed.';
        $said = '';
        try { require_once __DIR__ . '/QueueDispatch.php'; $d = QueueDispatch::dispatch($pdo, $id, $who, $tz, true); $said = (string) ($d['message'] ?? ''); } catch (Throwable $x) { error_log('expedite dispatch #' . $id . ': ' . $x->getMessage()); }
        return trim('Expedited: taken next, ahead of the queue\'s order. ' . $said);
    }

    /**
     * Set a ticket's level (the editor, a move, the PM's default): level, its number, when; a History line. A new Critical
     * is dispatched at once (the event, R38) and Jason told. Returns the words for its toast.
     */
    public static function set(PDO $pdo, int $id, string $level, string $who, string $why = '', string $tz = ''): string
    {
        self::ensure($pdo);
        if (!isset(self::LEVELS[$level])) throw new RuntimeException('A priority is Critical, Urgent, Due or Routine.');
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('Task #' . $id . ' isn\'t there.');
        $was = (string) ($r['level'] ?? '');
        if ($level === 'due' && trim((string) ($r['due_on'] ?? '')) === '') throw new RuntimeException('Due needs its due date: set the date first.');
        if ($was === $level) {   // #1126: a Critical set again with nothing running on it is the event again: taken and called now
            if ($level === 'critical' && trim((string) ($r['session'] ?? '')) === '' && $r['cleared_at'] === null && $r['undone_at'] === null) {
                require_once __DIR__ . '/QueueDispatch.php'; return 'Critical already: ' . QueueDispatch::onCritical($pdo, $id, $who, $tz); }
            return 'It\'s ' . self::name($level) . ' already.';
        }
        $pdo->prepare('UPDATE control_gauge_tasks SET level = ?, priority = ?, level_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$level, self::LEVELS[$level][0], $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' priority ' . (self::name($was) ?: 'not set') . ' → ' . self::name($level) . ($why !== '' ? ': ' . $why : ''), $who, '', $tz);
        if ($level === 'critical') return 'Critical: ' . self::critical($pdo, $id, $who, $tz);
        return 'Priority: ' . self::name($level) . '.';
    }

    /** Tag a special request (who asked); an untagged Due or Routine ticket becomes Urgent. '' clears the tag. */
    public static function ask(PDO $pdo, int $id, string $by, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('Task #' . $id . ' isn\'t there.');
        $by = mb_substr(trim($by), 0, 120); $was = (string) ($r['asked_by'] ?? '');
        if ($by === $was) return $by === '' ? 'It isn\'t a special request.' : 'It\'s a special request of ' . $by . ' already.';
        $pdo->prepare('UPDATE control_gauge_tasks SET asked_by = ? WHERE id = ?')->execute([$by, $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ($by !== '' ? ' tagged a special request of ' . $by : ' no longer a special request') . ($was !== '' ? ' (was ' . $was . ')' : ''), $who, '', $tz);
        if ($by !== '' && $was === '' && in_array(self::level($r), ['due', 'routine'], true)) { self::set($pdo, $id, 'urgent', $who, 'a special request of ' . $by . ' starts Urgent', $tz); return 'A special request of ' . $by . ': Urgent.'; }
        return $by !== '' ? 'A special request of ' . $by . '.' : 'No longer a special request.';
    }

    /** The PM's priority on a new ticket (Jason, 2026-12-09: "the PM sets a priority on every new ticket"): Due with a date, else Routine. */
    public static function onNew(PDO $pdo, int $id, string $tz = ''): void
    {
        try {
            self::ensure($pdo); $r = GaugeTasks::task($pdo, $id);
            if (!$r || isset(self::LEVELS[(string) ($r['level'] ?? '')])) return;
            $lv = trim((string) ($r['due_on'] ?? '')) !== '' ? 'due' : 'routine';
            require_once __DIR__ . '/QueueDispatch.php';
            self::set($pdo, $id, $lv, QueueDispatch::pm($pdo), 'the Project Manager\'s priority for a new ticket (✎ to change it)', $tz);
        } catch (Throwable $x) { error_log('queue truth new #' . $id . ': ' . $x->getMessage()); }
    }

    /** A Critical ticket: the PM takes it and its first call starts now (QueueDispatch::onCritical, the event; #1126) and Jason told (FounderMail, once per Critical). */
    public static function critical(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        $out = [];
        try { require_once __DIR__ . '/QueueDispatch.php'; $m = QueueDispatch::onCritical($pdo, $id, $who, $tz); if ($m !== '') $out[] = $m; } catch (Throwable $x) { error_log('critical dispatch #' . $id . ': ' . $x->getMessage()); }
        try { require_once __DIR__ . '/FounderMail.php'; $m = FounderMail::critical($pdo, $id, false); $out[] = $m !== '' ? 'Jason is told.' : 'Jason is told by the daily summary (no email went now).'; } catch (Throwable $x) { error_log('critical mail #' . $id . ': ' . $x->getMessage()); }
        return implode(' ', $out) ?: 'started.';
    }

    /**
     * The Critical stall check (the drain, every 10 minutes): a Critical ticket with no activity past its stall time tells
     * Jason once per Critical. Lines for the drain's run.
     */
    public static function stallCheck(PDO $pdo): array
    {
        $out = [];
        try {
            self::ensure($pdo); require_once __DIR__ . '/FounderMail.php';
            foreach ($pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND level = 'critical' ORDER BY id LIMIT 40")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $f = self::flags($r, time(), self::lastActivity($pdo, [(int) $r['id']])[(int) $r['id']] ?? 0);
                if ($f['stalled'] !== '' && FounderMail::critical($pdo, (int) $r['id'], true, $f['stalled']) !== '') $out[] = 'Task #' . $r['id'] . ': Critical and stalled, Jason told.';
            }
        } catch (Throwable $x) { error_log('queue truth stall: ' . $x->getMessage()); }
        return $out;
    }

    /** Each ticket's last activity (unix time): its claim, level, stage, owner, or a move, record or Team step on it. $ids: [] for all open. */
    public static function lastActivity(PDO $pdo, array $ids = []): array
    {
        $out = []; $in = $ids ? ' AND task_id IN (' . implode(',', array_map('intval', $ids)) . ')' : '';
        $put = function ($id, $at) use (&$out) { $t = $at ? (int) strtotime($at . ' UTC') : 0; if ($t > ($out[(int) $id] ?? 0)) $out[(int) $id] = $t; };
        try {
            foreach ($pdo->query("SELECT id, at, owner_at, session_at, level_at FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL" . ($ids ? ' AND id IN (' . implode(',', array_map('intval', $ids)) . ')' : ''))->fetchAll(PDO::FETCH_ASSOC) as $r)
                foreach (['at', 'owner_at', 'session_at', 'level_at'] as $k) $put($r['id'], $r[$k] ?? null);
            foreach ([['control_gauge_task_moves', ''], ['control_ticket_sessions', " AND kind <> 'incident'"], ['team_runs', '']] as [$t, $w]) {
                if (!$pdo->query("SHOW TABLES LIKE '$t'")->fetchColumn()) continue;
                foreach ($pdo->query("SELECT task_id, MAX(at) m FROM $t WHERE 1 = 1$w$in GROUP BY task_id")->fetchAll(PDO::FETCH_ASSOC) as $x) $put($x['task_id'], $x['m']);
            }
        } catch (Throwable $x) { error_log('queue truth activity: ' . $x->getMessage()); }
        return $out;
    }

    /** What the queue's rows wait on, read once for all: ['approval' => id => approver, 'batch' => id => batch, 'help' => id => [words]]. */
    public static function context(PDO $pdo): array
    {
        $c = ['approval' => [], 'batch' => [], 'help' => []];
        try { if ($pdo->query("SHOW TABLES LIKE 'pm_approvals'")->fetchColumn())
            foreach ($pdo->query("SELECT task_id, approver FROM pm_approvals WHERE asked_at IS NOT NULL AND approved_at IS NULL")->fetchAll(PDO::FETCH_ASSOC) as $x) $c['approval'][(int) $x['task_id']] = (string) $x['approver'] ?: 'its approver'; } catch (Throwable $x) {}
        try { if ($pdo->query("SHOW TABLES LIKE 'control_ticket_sessions'")->fetchColumn()) {
            $last = [];
            foreach ($pdo->query("SELECT id, task_id, body FROM control_ticket_sessions WHERE body LIKE 'Batch % submitted%' OR body LIKE 'Batch % ended%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $x)
                $last[(int) $x['task_id']] = preg_match('/^Batch (\S+) submitted/', (string) $x['body'], $m) ? $m[1] : '';
            $c['batch'] = array_filter($last, fn ($b) => $b !== '');
            foreach ($pdo->query("SELECT task_id, body FROM control_ticket_sessions WHERE kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $x) $c['help'][(int) $x['task_id']][] = (string) $x['body'];
        } } catch (Throwable $x) {}
        return $c;
    }
}
