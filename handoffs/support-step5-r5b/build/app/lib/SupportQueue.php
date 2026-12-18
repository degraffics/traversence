<?php
// app/lib/SupportQueue.php — the support queue's data and its one status engine (decisions/0184 §1-§2; support queue step 5, r1;
// handoffs/support-step5-plan.md). A ticket is the request; its status shows where it stands. Only SupportQueue::apply() writes a status,
// on an event, and every change writes one line to the ticket's thread (time, agent, reason) and one to the Control Board's logbook.
// New tables only (the statements are in SupportQueue::DDL and in app/migrations/2026-12-18_support_queue.sql, kept equal by a test): the Work queue's
// control_gauge_tasks* are not touched. Reads: the page is r2/r3; the actions are r4; the clock (SupportQueue::ALLOWED, tick) is r5.
// PHP 8.0 (R37).
declare(strict_types=1);

require_once __DIR__ . '/ControlLog.php';

final class SupportQueue
{
    public const CHANNELS = ['Founder', 'Staff', 'Customer', 'Business', 'Audit', 'System', 'Agent'];
    public const CATEGORIES = ['Issue', 'Request', 'Question', 'Correction', 'Account', 'Billing', 'Report', 'Decision', 'Alert'];
    public const STATUSES = ['Incoming', 'Diagnosing', 'Evaluating', 'Resolving', 'Escalated', 'Pending', 'Verifying', 'Resolved', 'Closed'];
    /** The levels (GaugeTasks::PRIORITY's four, by number) and the tiers (decisions/0180; TicketIntake::TIERS). */
    public const PRIORITIES = [1 => 'Critical', 2 => 'Urgent', 3 => 'Due', 4 => 'Routine'];
    public const TIERS = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V'];
    /** Pending's four sub-classes (0184 §2): none enters Pending without one and its detail. */
    public const PENDING = ['requester' => 'Requester reply', 'ticket' => 'Other ticket', 'service' => 'Outside service', 'date' => 'Scheduled date'];
    public const TASK_STATUSES = ['Open', 'Working', 'Done', 'Blocked'];
    /** Due by priority, in days after it is received (the Senior CEO, 2026-12-18: Critical same day, Urgent 1, Due 3, Routine 7). */
    public const DUE_DAYS = [1 => 0, 2 => 1, 3 => 3, 4 => 7];
    /** Time allowed in a status, in minutes, by priority 1-4 (0184 §2); null = by due date, by sub-class, or none. Used by the clock (r5). */
    public const ALLOWED = [
        'Incoming' => [1 => 1, 2 => 15, 3 => 240, 4 => 1440], 'Diagnosing' => [1 => 15, 2 => 60, 3 => 240, 4 => 1440],
        'Evaluating' => [1 => 15, 2 => 60, 3 => 240, 4 => 1440], 'Resolving' => [1 => 45, 2 => 120, 3 => null, 4 => 1440],
        'Escalated' => [1 => 30, 2 => 120, 3 => 1440, 4 => 1440], 'Verifying' => [1 => 5, 2 => 15, 3 => 60, 4 => 240],
        'Resolved' => [1 => 4320, 2 => 4320, 3 => 4320, 4 => 4320], 'Pending' => [1 => null, 2 => null, 3 => null, 4 => null], 'Closed' => [1 => null, 2 => null, 3 => null, 4 => null],
    ];
    /**
     * 0184 §2 as data: status => event => destination. '=resume' is where it was (Escalated and Pending remember it). An event not listed for the
     * status is refused. 'time_exceeded' comes from the clock only (r5); from Escalated it raises the tier again and stays.
     */
    public const TRANSITIONS = [
        'Incoming'   => ['picked_up' => 'Diagnosing', 'time_exceeded' => 'Escalated'],
        'Diagnosing' => ['cause_found' => 'Evaluating', 'closed_duplicate' => 'Closed', 'closed_set' => 'Closed', 'pend' => 'Pending', 'escalate' => 'Escalated', 'time_exceeded' => 'Escalated'],   // pend: the blueprint's Diagnosing No-go, "can't be reproduced (Pending · Requester reply)"
        'Evaluating' => ['tasks_set' => 'Resolving', 'escalate' => 'Escalated', 'pend' => 'Pending', 'time_exceeded' => 'Escalated'],
        'Resolving'  => ['all_tasks_done' => 'Verifying', 'pend' => 'Pending', 'escalate' => 'Escalated', 'time_exceeded' => 'Escalated'],
        'Escalated'  => ['higher_tier_acted' => '=resume', 'time_exceeded' => 'Escalated'],
        'Pending'    => ['action_done' => '=resume', 'closed_no_reply' => 'Closed', 'time_exceeded' => 'Escalated'],
        'Verifying'  => ['verify_pass' => 'Resolved', 'verify_fail' => 'Resolving', 'escalate' => 'Escalated', 'time_exceeded' => 'Escalated'],
        'Resolved'   => ['confirmed' => 'Closed', 'three_days' => 'Closed', 'not_fixed' => 'Diagnosing'],
        'Closed'     => ['reopen_same' => 'Diagnosing'],
    ];
    /** An event's words for the thread when the caller gives no reason. */
    public const EVENT_WORDS = [
        'picked_up' => 'An owner picked it up', 'cause_found' => 'Cause found', 'closed_duplicate' => 'Closed as a duplicate', 'closed_set' => 'Closed: already set',
        'tasks_set' => 'Tasks set', 'escalate' => 'Escalated', 'higher_tier_acted' => 'The higher tier acted', 'pend' => 'Waiting on a named action',
        'action_done' => 'The action is done', 'closed_no_reply' => 'Closed: no reply', 'all_tasks_done' => 'All tasks done', 'verify_pass' => 'Verified: every item Go',
        'verify_fail' => 'Verified: an item is No-go', 'confirmed' => 'The requester confirmed', 'three_days' => 'Three days passed', 'not_fixed' => 'The requester says it is not fixed',
        'reopen_same' => 'The same problem was reported again', 'time_exceeded' => 'Time allowed passed',
    ];
    /** Events whose reason a person must give (it is kept on the thread). */
    /** What a stated hold on the email starts with (Mailer::HELD_TEST, HELD_STAGING): nothing was sent on purpose, and the route says so. */
    public const POLICY_HOLD = 'held: ';
    /** A held reply is tried again after this many minutes, doubling each time; after RETRY_MAX tries it gives up and escalates (0184 §5; #2263 r5). */
    public const RETRY_FIRST = 10;
    public const RETRY_MAX = 5;
    /** Pending · Requester reply: the reminder at 2 days, the close at 7 (0184 §2), in minutes. */
    public const REMIND_AFTER = 2880;
    public const CLOSE_AFTER = 10080;
    private const REASON_REQUIRED = ['closed_duplicate', 'closed_set', 'escalate', 'verify_fail', 'not_fixed', 'reopen_same'];

    private static bool $ready = false;

    private static function tz(string $tz): string { return preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? $tz : ''; }
    private static function one(string $s): string { return trim((string) preg_replace('/\s+/', ' ', $s)); }
    private static function now(): string { return gmdate('Y-m-d H:i:s'); }

    /**
     * The tables' statements: the same text as app/migrations/2026-12-18_support_queue.sql (a test keeps them equal). They live here because the live site's
     * app/ has no migrations folder (the mirror shows none): a page that read the file found it missing and drew nothing (the Founder's blank Support page, 2026-12-18).
     */
    private const DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS support_tickets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_no CHAR(18) NOT NULL,
  at DATETIME NOT NULL,
  tz VARCHAR(64) NOT NULL DEFAULT '',
  channel VARCHAR(10) NOT NULL,
  category VARCHAR(12) NOT NULL,
  area VARCHAR(60) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  request TEXT NULL,
  sent_by VARCHAR(120) NOT NULL DEFAULT '',
  sender_uid INT NULL,
  priority TINYINT NOT NULL DEFAULT 4,
  tier TINYINT NOT NULL DEFAULT 1,
  status VARCHAR(12) NOT NULL DEFAULT 'Incoming',
  status_at DATETIME NOT NULL,
  resume_status VARCHAR(12) NOT NULL DEFAULT '',
  pending_kind VARCHAR(12) NOT NULL DEFAULT '',
  pending_detail VARCHAR(400) NOT NULL DEFAULT '',
  pending_until DATETIME NULL,
  assigned VARCHAR(80) NOT NULL DEFAULT '',
  due_at DATETIME NOT NULL,
  capacity_wait TINYINT NOT NULL DEFAULT 0,
  merged_into INT UNSIGNED NULL,
  merged_at DATETIME NULL,
  legacy_task_id INT UNSIGNED NULL,
  closed_reason VARCHAR(400) NOT NULL DEFAULT '',
  UNIQUE KEY ticket_no (ticket_no),
  KEY status_pri (status, priority, tier),
  KEY due_at (due_at),
  KEY area (area)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS support_ticket_seq (
  day CHAR(8) NOT NULL PRIMARY KEY,
  n INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS support_tasks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  at DATETIME NOT NULL,
  task VARCHAR(400) NOT NULL,
  action VARCHAR(20) NOT NULL DEFAULT '',
  agent VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(8) NOT NULL DEFAULT 'Open',
  done_at DATETIME NULL,
  evidence TEXT NULL,
  KEY ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS support_thread (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  at DATETIME NOT NULL,
  tz VARCHAR(64) NOT NULL DEFAULT '',
  kind VARCHAR(10) NOT NULL,
  agent VARCHAR(80) NOT NULL DEFAULT '',
  body TEXT NULL,
  from_status VARCHAR(12) NOT NULL DEFAULT '',
  to_status VARCHAR(12) NOT NULL DEFAULT '',
  delivered TINYINT NULL,
  delivery VARCHAR(255) NOT NULL DEFAULT '',
  evidence TEXT NULL,
  KEY ticket_at (ticket_id, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS support_ticket_links (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  other_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  at DATETIME NOT NULL,
  who VARCHAR(80) NOT NULL DEFAULT '',
  removed_at DATETIME NULL,
  KEY ticket (ticket_id),
  KEY other (other_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

    /** Make the tables (safe twice: CREATE TABLE IF NOT EXISTS). Needs no file. */
    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        foreach (array_filter(array_map('trim', explode(";\n", self::DDL))) as $stmt) $pdo->exec($stmt);
        self::$ready = true;
    }

    /** Forget that the tables were made (tests that drop them). */
    public static function reset(): void { self::$ready = false; }

    /** The Back-Office manifest's keys, "module/section": the areas a ticket can name. */
    public static function areas(): array
    {
        static $a = null;
        if ($a === null) {
            $m = (static function () { return require __DIR__ . '/../admin/manifests.php'; })();
            $a = [];
            foreach ($m as $mod => $def) foreach (array_keys((array) ($def['sections'] ?? [])) as $sec) $a[] = $mod . '/' . $sec;
        }
        return $a;
    }

    /** "Critical III": priority and tier, with the pieces the page draws. */
    public static function badge(int $priority, int $tier): array
    {
        $p = self::PRIORITIES[$priority] ?? 'Routine'; $t = self::TIERS[$tier] ?? 'I';
        return ['label' => $p . ' ' . $t, 'priority' => $p, 'tier' => $t, 'shape' => $priority === 1 ? 'hexagon' : ($priority === 2 ? 'diamond' : ($priority === 3 ? 'circle' : 'dot')),
                'title' => $p . ', tier ' . $t];
    }

    /** The next number for the UTC day: TRV-YYYYMMDD-NNNNN. Call inside a transaction: the sequence row stays locked until it commits. */
    private static function nextNo(PDO $pdo, string $day): string
    {
        $pdo->prepare('INSERT INTO support_ticket_seq (day, n) VALUES (?, 1) ON DUPLICATE KEY UPDATE n = n + 1')->execute([$day]);
        $st = $pdo->prepare('SELECT n FROM support_ticket_seq WHERE day = ?'); $st->execute([$day]);
        return sprintf('TRV-%s-%05d', $day, (int) $st->fetchColumn());
    }

    /**
     * Intake: a ticket can't enter without a channel, a category and an area (0184 §1). Returns its id. $in: channel, category, area, subject, request,
     * sent_by, sender_uid, priority (1-4, default 4), tier (1-5, default 1), legacy_task_id and first (kind, body, evidence: the source's own record, from SupportIntake, kept as the first line). Status Incoming; the line is "Received".
     */
    public static function open(PDO $pdo, array $in, string $who, string $tz = ''): int
    {
        self::ensure($pdo);
        $channel = (string) ($in['channel'] ?? ''); $cat = (string) ($in['category'] ?? ''); $area = (string) ($in['area'] ?? '');
        if (!in_array($channel, self::CHANNELS, true)) throw new RuntimeException('Which channel is it from? Choose one of ' . implode(', ', self::CHANNELS) . '.');
        if (!in_array($cat, self::CATEGORIES, true)) throw new RuntimeException('A ticket can\'t enter without a category: choose one of ' . implode(', ', self::CATEGORIES) . '.');
        if (!in_array($area, self::areas(), true)) throw new RuntimeException('A ticket can\'t enter without an area: name an admin module and section, like backoffice/orders.');
        $subject = mb_substr(self::one((string) ($in['subject'] ?? '')), 0, 255); if ($subject === '') throw new RuntimeException('Say what the ticket is about.');
        $request = trim((string) ($in['request'] ?? '')); if ($request === '') throw new RuntimeException('Say what happened: the request as received.');
        $pri = (int) ($in['priority'] ?? 4); if (!isset(self::PRIORITIES[$pri])) throw new RuntimeException('Priority is 1 (Critical) to 4 (Routine).');
        $tier = (int) ($in['tier'] ?? 1); if (!isset(self::TIERS[$tier])) throw new RuntimeException('Tier is I to V.');
        $t = time(); $day = gmdate('Ymd', $t);
        $due = gmdate('Y-m-d 23:59:59', $t + self::DUE_DAYS[$pri] * 86400);
        $pdo->beginTransaction();
        try {
            $no = self::nextNo($pdo, $day);
            $pdo->prepare('INSERT INTO support_tickets (ticket_no, at, tz, channel, category, area, subject, request, sent_by, sender_uid, priority, tier, status, status_at, due_at, legacy_task_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'Incoming\', ?, ?, ?)')
                ->execute([$no, self::now(), self::tz($tz), $channel, $cat, $area, $subject, $request, mb_substr(self::one((string) ($in['sent_by'] ?? '')), 0, 120),
                    isset($in['sender_uid']) ? (int) $in['sender_uid'] : null, $pri, $tier, self::now(), $due, isset($in['legacy_task_id']) && (int) $in['legacy_task_id'] > 0 ? (int) $in['legacy_task_id'] : null]);
            $id = (int) $pdo->lastInsertId();
            // a ticket that comes through SupportIntake keeps its source's own record as the first thread line (r5a)
            if (is_array($in['first'] ?? null) && trim((string) ($in['first']['body'] ?? '')) !== '') self::line($pdo, $id, mb_substr((string) ($in['first']['kind'] ?? 'import'), 0, 10), $who, (string) $in['first']['body'], '', '', $tz, null, '', (string) ($in['first']['evidence'] ?? ''));
            self::line($pdo, $id, 'status', $who, 'Received: ' . $channel . ', ' . $cat . ', ' . $area . ', ' . self::badge($pri, $tier)['label'], '', 'Incoming', $tz);
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $no . ' received: ' . $subject, $who, '', $tz);
        return $id;
    }

    /** The list's sort keys (the page's column headers) and what each orders by; the badge sorts Critical first, then the highest tier (0184 §1). */
    private const SORTS = ['badge' => 'priority %d, tier %r, due_at %d, id %d', 'ticket' => 'ticket_no %d', 'subject' => 'subject %d', 'category' => 'category %d, id %d',
        'assigned' => 'assigned %d, id %d', 'status' => 'FIELD(status, \'Incoming\', \'Diagnosing\', \'Evaluating\', \'Resolving\', \'Escalated\', \'Pending\', \'Verifying\', \'Resolved\', \'Closed\') %d, id %d',
        'date' => 'at %d, id %d', 'due' => 'due_at %d, id %d'];

    /**
     * One page of the queue for the list. $f: status ('open' = every status but Closed, the default; 'all'; or one status), category, priority (1-4),
     * ticket, subject, assigned (contains), date, due (on that day, YYYY-MM-DD), sort (a key of SORTS, default 'badge'), dir ('asc'|'desc'). A merged ticket is not listed (it shows under its keeper). Returns
     * ['rows' => [... + 'last' => its newest thread line], 'total' => matching, 'all' => every listed ticket].
     */
    public static function listPage(PDO $pdo, array $f, int $limit, int $offset): array
    {
        self::ensure($pdo);
        $w = ['merged_into IS NULL']; $a = [];
        $st = (string) ($f['status'] ?? 'open');
        if ($st === 'open') $w[] = "status <> 'Closed'"; elseif (in_array($st, self::STATUSES, true)) { $w[] = 'status = ?'; $a[] = $st; }
        if (in_array((string) ($f['category'] ?? ''), self::CATEGORIES, true)) { $w[] = 'category = ?'; $a[] = (string) $f['category']; }
        if (isset(self::PRIORITIES[(int) ($f['priority'] ?? 0)])) { $w[] = 'priority = ?'; $a[] = (int) $f['priority']; }
        foreach (['ticket' => 'ticket_no', 'subject' => 'subject', 'assigned' => 'assigned'] as $k => $col) { $v = trim((string) ($f[$k] ?? '')); if ($v !== '') { $w[] = "$col LIKE ?"; $a[] = '%' . addcslashes(mb_substr($v, 0, 80), '%_\\') . '%'; } }   // contains
        foreach (['date' => 'at', 'due' => 'due_at'] as $k => $col) { $v = trim((string) ($f[$k] ?? '')); if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $w[] = "DATE($col) = ?"; $a[] = $v; } }   // on that day
        $key = isset(self::SORTS[(string) ($f['sort'] ?? '')]) ? (string) $f['sort'] : 'badge'; $dir = ($f['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $order = str_replace(['%r', '%d'], [$dir === 'ASC' ? 'DESC' : 'ASC', $dir], self::SORTS[$key]);   // %r: the tier runs the other way (highest first when the badge sorts up)
        $where = implode(' AND ', $w);
        $c = $pdo->prepare("SELECT COUNT(*) FROM support_tickets WHERE $where"); $c->execute($a); $total = (int) $c->fetchColumn();
        $all = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets WHERE merged_into IS NULL')->fetchColumn();
        $q = $pdo->prepare("SELECT * FROM support_tickets WHERE $where ORDER BY $order LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset)); $q->execute($a);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            $ids = array_map(fn ($r) => (int) $r['id'], $rows);
            $t = $pdo->query('SELECT th.* FROM support_thread th JOIN (SELECT ticket_id, MAX(id) m FROM support_thread WHERE ticket_id IN (' . implode(',', $ids) . ') GROUP BY ticket_id) x ON x.m = th.id');
            $last = []; foreach ($t->fetchAll(PDO::FETCH_ASSOC) as $l) $last[(int) $l['ticket_id']] = $l;
            foreach ($rows as &$r) $r['last'] = $last[(int) $r['id']] ?? null;
            unset($r);
        }
        return ['rows' => $rows, 'total' => $total, 'all' => $all];
    }

    /**
     * The moves a person can make from the page's Status control (the legal next statuses, 0184 §2): [event => [label, target, needs]]. needs: the inputs the
     * engine wants besides a reason (owner, cite, kind, detail, until). Escalate, Mark Done (all_tasks_done), the Verify result and the clock's
     * time_exceeded have their own controls or are code's, so they are not here. Escalated and Pending return to where the ticket was.
     */
    public static function moves(array $t): array
    {
        $from = (string) $t['status']; $back = (string) ($t['resume_status'] ?? '') ?: 'Resolving'; $o = [];
        $L = [
            'picked_up' => ['Diagnosing: an owner picked it up', ['owner']], 'cause_found' => ['Evaluating: cause found', []], 'closed_set' => ['Closed: already set', ['cite']],
            'closed_duplicate' => ['Closed: a duplicate', ['cite']], 'tasks_set' => ['Resolving: tasks set', []], 'pend' => ['Pending: waiting on a named action', ['kind', 'detail']],
            'higher_tier_acted' => ['Back to ' . $back . ': the higher tier acted', []], 'action_done' => ['Back to ' . $back . ': the action is done', []],
            'verify_fail' => ['Resolving: a Done-when item is No-go', []], 'confirmed' => ['Closed: the requester confirmed', []], 'not_fixed' => ['Diagnosing: not fixed', []],
            'reopen_same' => ['Diagnosing: the same problem again', []],
        ];
        foreach (self::TRANSITIONS[$from] ?? [] as $ev => $to) if (isset($L[$ev])) $o[$ev] = [$L[$ev][0], $to === '=resume' ? $back : $to, $L[$ev][1]];
        return $o;
    }

    /**
     * A person's edit of the fields they may change on the page: subject, category, area, priority (tier changes only by escalation). One thread line per change.
     * Returns what changed, in words ('' when nothing).
     */
    public static function save(PDO $pdo, int $id, array $in, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ? FOR UPDATE'); $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new RuntimeException('No ticket #' . $id . '.');
            if ($r['merged_into'] !== null) throw new RuntimeException($r['ticket_no'] . ' is merged into another ticket: work that one.');
            $set = []; $say = [];
            if (isset($in['subject'])) { $v = mb_substr(self::one((string) $in['subject']), 0, 255); if ($v === '') throw new RuntimeException('Say what the ticket is about.'); if ($v !== $r['subject']) { $set['subject'] = $v; $say[] = 'Subject changed'; } }
            if (isset($in['category']) && (string) $in['category'] !== $r['category']) { if (!in_array((string) $in['category'], self::CATEGORIES, true)) throw new RuntimeException('Choose a category from the list.'); $set['category'] = (string) $in['category']; $say[] = 'Category ' . $r['category'] . ' → ' . $in['category']; }
            if (isset($in['area']) && (string) $in['area'] !== $r['area']) { if (!in_array((string) $in['area'], self::areas(), true)) throw new RuntimeException('Choose an area from the list.'); $set['area'] = (string) $in['area']; $say[] = 'Area ' . $r['area'] . ' → ' . $in['area']; }
            if (isset($in['priority']) && (int) $in['priority'] !== (int) $r['priority']) { if (!isset(self::PRIORITIES[(int) $in['priority']])) throw new RuntimeException('Priority is Critical, Urgent, Due or Routine.'); $set['priority'] = (int) $in['priority']; $say[] = 'Priority ' . self::PRIORITIES[(int) $r['priority']] . ' → ' . self::PRIORITIES[(int) $in['priority']]; }
            if ($set) {
                $cols = []; $args = []; foreach ($set as $k => $v) { $cols[] = $k . ' = ?'; $args[] = $v; } $args[] = $id;
                $pdo->prepare('UPDATE support_tickets SET ' . implode(', ', $cols) . ' WHERE id = ?')->execute($args);
                $why = self::one((string) ($in['reason'] ?? ''));
                self::line($pdo, $id, 'action', $who, implode('; ', $say) . ($why !== '' ? ': ' . $why : ''), '', '', $tz);
            }
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        if ($say) ControlLog::add($pdo, 'control', '', 'Support ticket ' . $r['ticket_no'] . ': ' . implode('; ', $say), $who, '', $tz);
        return implode('; ', $say);
    }

    /** One thread line. */
    public static function line(PDO $pdo, int $id, string $kind, string $agent, string $body, string $from = '', string $to = '', string $tz = '', ?int $delivered = null, string $delivery = '', string $evidence = ''): int
    {
        $pdo->prepare('INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body, from_status, to_status, delivered, delivery, evidence) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, self::now(), self::tz($tz), $kind, mb_substr(trim($agent) !== '' ? trim($agent) : 'the system', 0, 80), $body, $from, $to, $delivered, mb_substr($delivery, 0, 255), $evidence]);
        return (int) $pdo->lastInsertId();
    }

    public static function ticket(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ?'); $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function thread(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT * FROM support_thread WHERE ticket_id = ? ORDER BY id'); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function addTask(PDO $pdo, int $id, string $task, string $action, string $agent, string $who, string $tz = ''): int
    {
        self::ensure($pdo);
        $task = mb_substr(self::one($task), 0, 400); if ($task === '') throw new RuntimeException('Say what the task is.');
        $r = self::ticket($pdo, $id); if (!$r) throw new RuntimeException('No ticket #' . $id . '.');
        if ($r['merged_into'] !== null) throw new RuntimeException($r['ticket_no'] . ' is merged into another ticket: add the task there.');
        if ((string) $r['status'] === 'Closed') throw new RuntimeException($r['ticket_no'] . ' is closed: reopen it to add a task.');
        $pdo->prepare('INSERT INTO support_tasks (ticket_id, at, task, action, agent) VALUES (?, ?, ?, ?, ?)')->execute([$id, self::now(), $task, mb_substr($action, 0, 20), mb_substr($agent, 0, 80)]);
        $tid = (int) $pdo->lastInsertId();
        self::line($pdo, $id, 'action', $who, 'Task added: ' . $task, '', '', $tz);
        return $tid;
    }

    public static function taskDone(PDO $pdo, int $taskId, string $evidence, string $who, string $tz = '', int $ticket = 0): string
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM support_tasks WHERE id = ?'); $st->execute([$taskId]); $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t) throw new RuntimeException('No such task.');
        if ($ticket > 0 && (int) $t['ticket_id'] !== $ticket) throw new RuntimeException('That task isn\'t on this ticket.');
        if (trim($evidence) === '') throw new RuntimeException('A task is done with its evidence: what was checked and the proof.');
        $r = self::ticket($pdo, (int) $t['ticket_id']);
        if ($r && $r['merged_into'] !== null) throw new RuntimeException($r['ticket_no'] . ' is merged into another ticket: work that one.');
        if ($r && (string) $r['status'] === 'Closed') throw new RuntimeException($r['ticket_no'] . ' is closed.');
        if ((string) $t['status'] === 'Done') throw new RuntimeException('That task is already done.');
        $pdo->prepare('UPDATE support_tasks SET status = \'Done\', done_at = ?, evidence = ? WHERE id = ?')->execute([self::now(), $evidence, $taskId]);
        self::line($pdo, (int) $t['ticket_id'], 'action', $who, 'Task done: ' . $t['task'], '', '', $tz, null, '', $evidence);
        return 'Done.';
    }

    /** [tasks, done]. */
    public static function taskCounts(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(status = \'Done\'), 0) FROM support_tasks WHERE ticket_id = ?'); $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_NUM);
        return [(int) $r[0], (int) $r[1]];
    }

    /** A delivered reply on the thread (0184 §5: no ticket reaches Resolved without one). */
    public static function hasDeliveredReply(PDO $pdo, int $id): bool
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = \'reply\' AND delivered = 1'); $st->execute([$id]);
        return (int) $st->fetchColumn() > 0;
    }

    /**
     * The Related tickets panel (r3b): [group => rows] in the order Linked, Same Area, Same Category; a group with none is left out. Each row is the
     * ticket's columns plus 'why' (Linked only) and 'merged' (true for a duplicate merged into this one). Same Area and Same Category list other open
     * tickets only (not Closed, not merged), never the ticket itself and never one already under Linked.
     */
    public static function related(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $t = self::ticket($pdo, $id); if (!$t) return [];
        $linked = [];
        $get = function (int $oid) use ($pdo): ?array { return self::ticket($pdo, $oid); };
        $q = $pdo->prepare('SELECT * FROM support_tickets WHERE merged_into = ? ORDER BY id'); $q->execute([$id]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $m) { $m['why'] = 'Duplicate, merged into this ticket'; $m['merged'] = true; $linked[(int) $m['id']] = $m; }
        if ($t['merged_into'] !== null && ($k = $get((int) $t['merged_into']))) { $k['why'] = 'This ticket is merged into it: work that one'; $k['merged'] = false; $linked[(int) $k['id']] = $k; }
        $q = $pdo->prepare('SELECT * FROM support_ticket_links WHERE (ticket_id = ? OR other_id = ?) AND removed_at IS NULL ORDER BY id'); $q->execute([$id, $id]);
        $words = ['waits_on' => ['Waits on it (Pending · Other ticket)', 'It waits on this ticket'], 'opened' => ['Fix ticket this one opened', 'Opened this ticket'], 'group' => ['Linked as a group', 'Linked as a group']];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $mine = (int) $l['ticket_id'] === $id; $oid = $mine ? (int) $l['other_id'] : (int) $l['ticket_id'];
            if (isset($linked[$oid]) || !isset($words[$l['kind']]) || !($o = $get($oid))) continue;
            $o['why'] = $words[$l['kind']][$mine ? 0 : 1]; $o['merged'] = false; $linked[$oid] = $o;
        }
        $out = [];
        if ($linked) $out['Linked'] = array_values($linked);
        foreach (['Same Area' => 'area', 'Same Category' => 'category'] as $name => $col) {
            $skip = array_merge([$id], array_keys($linked));
            $q = $pdo->prepare("SELECT * FROM support_tickets WHERE $col = ? AND status <> 'Closed' AND merged_into IS NULL AND id NOT IN (" . implode(',', array_map('intval', $skip)) . ') ORDER BY priority, tier DESC, id LIMIT 50');
            $q->execute([(string) $t[$col]]); $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) { $r['why'] = ''; $r['merged'] = false; } unset($r);
            if ($rows) $out[$name] = $rows;
        }
        return $out;
    }

    /**
     * Merge a duplicate into a keeper (the Work queue's consolidate semantics and wording, on support_tickets.merged_into; QueueReview::consolidate itself is
     * keyed to control_gauge_tasks and is not called). The old ticket leaves the active queue; its status and history stay; one thread line on each.
     * Refused: into itself, into a ticket that is itself merged, a closed one, one that others are merged into. Returns the words for the line.
     */
    public static function merge(PDO $pdo, int $old, int $new, string $who, string $tz = '', string $why = ''): string
    {
        self::ensure($pdo);
        if ($old === $new) throw new RuntimeException('A ticket can\'t be merged into itself.');
        $pdo->beginTransaction();
        try {
            $ids = [$old, $new]; sort($ids); $rows = [];
            foreach ($ids as $i) { $st = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ? FOR UPDATE'); $st->execute([$i]); $rows[$i] = $st->fetch(PDO::FETCH_ASSOC); }
            $o = $rows[$old]; $n = $rows[$new];
            if (!$o) throw new RuntimeException('No ticket #' . $old . '.');
            if (!$n) throw new RuntimeException('Ticket #' . $new . ' isn\'t an open ticket to merge into.');
            if ($n['merged_into'] !== null) { $k = self::ticket($pdo, (int) $n['merged_into']); throw new RuntimeException('Ticket ' . $n['ticket_no'] . ' is itself merged into ' . ($k ? $k['ticket_no'] : '#' . (int) $n['merged_into']) . ': name that one.'); }
            if ($o['merged_into'] !== null) { $pdo->rollBack(); $k = self::ticket($pdo, (int) $o['merged_into']); return 'already merged into ' . ($k ? $k['ticket_no'] : '#' . (int) $o['merged_into']); }
            if ((string) $o['status'] === 'Closed') throw new RuntimeException('Ticket ' . $o['ticket_no'] . ' is already closed.');
            if ((string) $n['status'] === 'Closed') throw new RuntimeException('Ticket ' . $n['ticket_no'] . ' is closed: reopen it, or name another to merge into.');
            $c = $pdo->prepare('SELECT COUNT(*) FROM support_tickets WHERE merged_into = ?'); $c->execute([$old]);
            if ((int) $c->fetchColumn() > 0) throw new RuntimeException('Ticket ' . $o['ticket_no'] . ' has tickets merged into it: undo those first, or merge them into ' . $n['ticket_no'] . '.');
            $pdo->prepare('UPDATE support_tickets SET merged_into = ?, merged_at = ? WHERE id = ?')->execute([$new, self::now(), $old]);
            $why = self::one($why);
            self::line($pdo, $old, 'action', $who, 'Merged into ' . $n['ticket_no'] . ($why !== '' ? ': ' . $why : ''), '', '', $tz);
            self::line($pdo, $new, 'action', $who, $o['ticket_no'] . ' merged into this ticket (' . $o['subject'] . ')' . ($why !== '' ? ': ' . $why : ''), '', '', $tz);
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $o['ticket_no'] . ' merged into ' . $n['ticket_no'], $who, '', $tz);
        return 'Merged into ' . $n['ticket_no'] . '.';
    }

    /** Undo of merge: the ticket is back in the queue at the status it had. */
    public static function unmerge(PDO $pdo, int $old, string $who, string $tz = '', string $reason = ''): string
    {
        self::ensure($pdo);
        $reason = self::one($reason); if ($reason === '') throw new RuntimeException('Say why: it is kept on the thread (who, what and why).');
        $o = self::ticket($pdo, $old); if (!$o) throw new RuntimeException('No ticket #' . $old . '.');
        if ($o['merged_into'] === null) return 'not merged';
        $k = self::ticket($pdo, (int) $o['merged_into']);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE support_tickets SET merged_into = NULL, merged_at = NULL WHERE id = ?')->execute([$old]);
            self::line($pdo, $old, 'action', $who, 'Merge undone: no longer merged into ' . ($k ? $k['ticket_no'] : '#' . (int) $o['merged_into']) . ': ' . $reason, '', '', $tz);
            if ($k) self::line($pdo, (int) $k['id'], 'action', $who, $o['ticket_no'] . ' is no longer merged into this ticket: ' . $reason, '', '', $tz);
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $o['ticket_no'] . ' no longer merged into ' . ($k ? $k['ticket_no'] : '#' . (int) $o['merged_into']), $who, '', $tz);
        return 'Restored.';
    }

    /**
     * Link tickets. $how 'wait': this ticket waits on one other (Pending · Other ticket through apply(), never a direct write; it resumes by itself when that
     * ticket closes, resumeWaiters). $how 'group': this ticket and each other are linked as a group. One thread line on each ticket. Returns the words.
     */
    public static function link(PDO $pdo, int $id, array $others, string $how, string $who, string $tz = '', string $reason = ''): string
    {
        self::ensure($pdo);
        $reason = self::one($reason); if ($reason === '') throw new RuntimeException('Say why: it is kept on the thread (who, what and why).');
        $others = array_values(array_unique(array_map('intval', $others)));
        if (!$others) throw new RuntimeException('Tick the tickets to link.');
        if (in_array($id, $others, true)) throw new RuntimeException('A ticket can\'t be linked to itself.');
        $me = self::ticket($pdo, $id); if (!$me) throw new RuntimeException('No ticket #' . $id . '.');
        $rows = [];
        foreach ($others as $o) {
            $r = self::ticket($pdo, $o); if (!$r) throw new RuntimeException('No ticket #' . $o . '.');
            if ($r['merged_into'] !== null) throw new RuntimeException('Ticket ' . $r['ticket_no'] . ' is merged into another ticket: link that one.');
            $rows[] = $r;
        }
        if ($how === 'wait') {
            if (count($rows) !== 1) throw new RuntimeException('A ticket waits on one ticket at a time: tick one.');
            $r = $rows[0];
            if ((string) $r['status'] === 'Closed') throw new RuntimeException('Ticket ' . $r['ticket_no'] . ' is already closed: there is nothing to wait for.');
            $pdo->beginTransaction();   // the move to Pending and its link are one: a failed insert leaves the ticket where it was
            try {
                $res = self::apply($pdo, $id, 'pend', ['kind' => 'ticket', 'detail' => $r['ticket_no'], 'reason' => 'Waiting on ' . $r['ticket_no'] . ': ' . $reason], $who, $tz);   // the engine refuses where Pending isn't allowed
                $pdo->prepare('INSERT INTO support_ticket_links (ticket_id, other_id, kind, at, who) VALUES (?, ?, \'waits_on\', ?, ?)')->execute([$id, (int) $r['id'], self::now(), mb_substr($who, 0, 80)]);
                self::line($pdo, (int) $r['id'], 'action', $who, $me['ticket_no'] . ' now waits on this ticket: ' . $reason, '', '', $tz);
                $pdo->commit();
            } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
            self::after($pdo, $res, $who, $tz);
            return 'Waiting on ' . $r['ticket_no'] . '.';
        }
        if ($how !== 'group') throw new RuntimeException('Link them as a wait or as a group.');
        $pdo->beginTransaction();
        try {
            $n = 0;
            foreach ($rows as $r) {
                $c = $pdo->prepare('SELECT COUNT(*) FROM support_ticket_links WHERE kind = \'group\' AND removed_at IS NULL AND ((ticket_id = ? AND other_id = ?) OR (ticket_id = ? AND other_id = ?))'); $c->execute([$id, (int) $r['id'], (int) $r['id'], $id]);
                if ((int) $c->fetchColumn() > 0) continue;
                $pdo->prepare('INSERT INTO support_ticket_links (ticket_id, other_id, kind, at, who) VALUES (?, ?, \'group\', ?, ?)')->execute([$id, (int) $r['id'], self::now(), mb_substr($who, 0, 80)]);
                self::line($pdo, $id, 'action', $who, 'Linked as a group with ' . $r['ticket_no'] . ': ' . $reason, '', '', $tz);
                self::line($pdo, (int) $r['id'], 'action', $who, 'Linked as a group with ' . $me['ticket_no'] . ': ' . $reason, '', '', $tz);
                $n++;
            }
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        return $n === 0 ? 'Already linked.' : 'Linked ' . $n . ' as a group.';
    }

    /**
     * "Add the same task to all": one task on each ticket, one thread line each, in one transaction (none is written if one fails). A merged or Closed ticket is
     * skipped and said so (the task belongs on the keeper, or on a reopened ticket); an unknown id fails them all. Returns
     * ['added' => how many, 'skipped' => [ticket no => why], 'tickets' => the ticket nos that got it].
     */
    public static function addTaskAll(PDO $pdo, array $ids, string $task, string $action, string $agent, string $who, string $tz = ''): array
    {
        self::ensure($pdo);
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) throw new RuntimeException('Tick the tickets to add the task to.');
        $added = []; $skipped = [];
        $pdo->beginTransaction();
        try {
            foreach ($ids as $i) {
                $r = self::ticket($pdo, $i); if (!$r) throw new RuntimeException('No ticket #' . $i . '.');
                if ($r['merged_into'] !== null) { $k = self::ticket($pdo, (int) $r['merged_into']); $skipped[(string) $r['ticket_no']] = 'merged into ' . ($k ? $k['ticket_no'] : 'another ticket') . ': add the task there'; continue; }
                if ((string) $r['status'] === 'Closed') { $skipped[(string) $r['ticket_no']] = 'closed: reopen it first'; continue; }
                self::addTask($pdo, $i, $task, $action, $agent, $who, $tz); $added[] = (string) $r['ticket_no'];
            }
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        return ['added' => count($added), 'skipped' => $skipped, 'tickets' => $added];
    }

    /** A ticket closed: each ticket Pending · Other ticket that waits on it resumes where it was (action_done through apply(); the link is retired). Never throws. */
    public static function resumeWaiters(PDO $pdo, int $closedId, string $tz = ''): int
    {
        $n = 0;
        try {
            $c = self::ticket($pdo, $closedId); if (!$c) return 0;
            $q = $pdo->prepare('SELECT l.id lid, t.id tid FROM support_ticket_links l JOIN support_tickets t ON t.id = l.ticket_id WHERE l.kind = \'waits_on\' AND l.other_id = ? AND l.removed_at IS NULL AND t.status = \'Pending\' AND t.pending_kind = \'ticket\' AND t.pending_detail = ?');
            $q->execute([$closedId, $c['ticket_no']]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $w) {
                try {
                    self::apply($pdo, (int) $w['tid'], 'action_done', ['reason' => $c['ticket_no'] . ' closed'], 'the system', $tz);
                    $pdo->prepare('UPDATE support_ticket_links SET removed_at = ? WHERE id = ?')->execute([self::now(), (int) $w['lid']]); $n++;
                } catch (Throwable $x) { /* it stays waiting; the clock (r5) tries again */ }
            }
        } catch (Throwable $x) { /* never breaks the close */ }
        return $n;
    }

    /** Verifying is by the fixed procedure, never by the one who did the work (0183 §1.4, §10): the owner, and whoever marked it done, can't verify it. */
    private static function notTheBuilder(PDO $pdo, int $id, array $r, string $who): void
    {
        $by = [mb_strtolower(trim((string) $r['assigned']))];
        $st = $pdo->prepare('SELECT agent FROM support_thread WHERE ticket_id = ? AND kind = \'status\' AND to_status = \'Verifying\' ORDER BY id DESC LIMIT 1'); $st->execute([$id]);
        $a = $st->fetchColumn(); if ($a !== false) $by[] = mb_strtolower(trim((string) $a));
        if (in_array(mb_strtolower(trim($who)), array_filter($by), true)) throw new RuntimeException('The one who did the work can\'t verify it (' . $who . '): another session or role checks it, by the fixed procedure.');
    }

    /** Statuses a Diagnostic can run in: the ticket is open and not merged. */
    private const DIAGNOSABLE = ['Incoming', 'Diagnosing', 'Evaluating', 'Resolving', 'Escalated', 'Pending'];

    /** Other open tickets that look like the same cause (one open ticket per cause, TicketGuard's rule on the support queue): same area, and the same subject or most of its words. */
    public static function duplicates(PDO $pdo, int $id): array
    {
        $t = self::ticket($pdo, $id); if (!$t) return [];
        $w = function (string $x): array { $a = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($x), -1, PREG_SPLIT_NO_EMPTY) ?: []; return array_values(array_unique(array_filter($a, fn ($z) => mb_strlen($z) > 2))); };
        $mine = $w((string) $t['subject']); $out = [];
        $q = $pdo->prepare("SELECT * FROM support_tickets WHERE id <> ? AND area = ? AND status <> 'Closed' AND merged_into IS NULL ORDER BY id LIMIT 200"); $q->execute([$id, (string) $t['area']]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $theirs = $w((string) $o['subject']); if (!$mine || !$theirs) continue;
            $share = count(array_intersect($mine, $theirs)) / max(1, min(count($mine), count($theirs)));
            if (mb_strtolower(trim((string) $o['subject'])) === mb_strtolower(trim((string) $t['subject'])) || ($share >= 0.7 && count(array_intersect($mine, $theirs)) >= 2)) $out[] = $o;
        }
        return $out;
    }

    /**
     * The Diagnostic (the actions catalogue's Diagnose, steps 1-2, by code): the ADR check over the decisions, the FAQ and the rules ("already set: <source>"
     * or "open: <what>"), then the duplicate check. Each writes its own thread line with its evidence; a rerun adds new lines, never edits the earlier ones. It
     * moves nothing: closing as set or as a duplicate, or going on to Evaluating, is a move the owner makes with the engine. $adr: a seam for tests, called with
     * the ticket, returning AdrCheck's answer. Returns ['run', 'adr', 'dup', 'go'].
     */
    public static function diagnose(PDO $pdo, int $id, string $who, string $tz = '', ?callable $adr = null): array
    {
        self::ensure($pdo);
        $t = self::ticket($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
        if ($t['merged_into'] !== null) throw new RuntimeException($t['ticket_no'] . ' is merged into another ticket: run the Diagnostic there.');
        if (!in_array((string) $t['status'], self::DIAGNOSABLE, true)) throw new RuntimeException('The Diagnostic runs on a ticket that is still being worked; ' . $t['ticket_no'] . ' is ' . $t['status'] . '.');
        $c = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = \'action\' AND body LIKE \'Diagnostic run %: ADR check%\''); $c->execute([$id]); $run = (int) $c->fetchColumn() + 1;
        // 1. the ADR check (R3, R20): what is already set, cited; a check that can't be made is "couldn't check", never a failure
        $adrGo = false; $adrEv = [];
        try {
            if ($adr === null) {
                if (!is_file(__DIR__ . '/AdrCheck.php') || !is_file(__DIR__ . '/GaugeTasks.php')) throw new RuntimeException('the ADR check is not installed here');
                require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/AdrCheck.php';
                $adr = fn (array $tk) => AdrCheck::run($pdo, ['what' => (string) $tk['subject'], 'why' => (string) $tk['request'], 'id' => 0], (string) $tk['subject'] . ' ' . (string) $tk['request'], [], (int) $tk['tier'], '', []);
            }
            $a = $adr($t); $ans = (string) ($a['answer'] ?? ''); $ln = trim((string) ($a['line'] ?? ''));
            if ($ln === '' || !in_array($ans, ['set', 'open', 'ask'], true)) throw new RuntimeException('the check gave no answer');
            $adrGo = $ans !== 'ask';
            $adrLine = 'Diagnostic run ' . $run . ': ADR check (' . ($adrGo ? 'Go' : 'No-go: the ADR manager decides') . '): ' . $ln;
            $adrEv = ['checked' => 'the decisions register and their own words, faq.md and the rules in CLAUDE.md', 'answer' => $ans, 'by' => (string) ($a['by'] ?? 'code'), 'sources' => array_values((array) ($a['src'] ?? []))];
        } catch (Throwable $x) {
            $adrLine = 'Diagnostic run ' . $run . ': ADR check (couldn\'t check): ' . mb_substr($x->getMessage(), 0, 200) . '. Run it again.';
            $adrEv = ['checked' => 'nothing: the check could not be made', 'error' => mb_substr($x->getMessage(), 0, 200)];
        }
        // 2. the duplicate check
        $dups = self::duplicates($pdo, $id);
        if ($dups) {
            $dupLine = 'Diagnostic run ' . $run . ': duplicate check (No-go: possible duplicate of ' . implode(', ', array_map(fn ($d) => $d['ticket_no'], array_slice($dups, 0, 5))) . '): merge it from Related tickets, or close this one as a duplicate with that citation.';
        } else $dupLine = 'Diagnostic run ' . $run . ': duplicate check (Go): no other open ticket in ' . $t['area'] . ' has the same cause.';
        $dupEv = ['checked' => 'open tickets in the same area, by subject', 'area' => (string) $t['area'], 'found' => array_map(fn ($d) => ['ticket' => $d['ticket_no'], 'subject' => $d['subject'], 'status' => $d['status']], array_slice($dups, 0, 5))];
        $pdo->beginTransaction();
        try {
            self::line($pdo, $id, 'action', $who, $adrLine, '', '', $tz, null, '', (string) json_encode($adrEv, JSON_UNESCAPED_UNICODE));
            self::line($pdo, $id, 'action', $who, $dupLine, '', '', $tz, null, '', (string) json_encode($dupEv, JSON_UNESCAPED_UNICODE));
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $t['ticket_no'] . ': Diagnostic run ' . $run, $who, '', $tz);
        return ['run' => $run, 'adr' => $adrLine, 'dup' => $dupLine, 'go' => $adrGo && !$dups];
    }

    /**
     * Escalate (the catalogue's Escalate, by a person with a reason): the engine's 'escalate' raises the tier and sets Escalated (it remembers where the ticket
     * was); one more thread line records the route (area, the badge before and after, who it goes to, where it returns). One transaction. Returns the words.
     */
    public static function escalate(PDO $pdo, int $id, string $reason, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $reason = self::one($reason); if ($reason === '') throw new RuntimeException('Say why: it is kept on the thread.');
        $before = self::ticket($pdo, $id); if (!$before) throw new RuntimeException('No ticket #' . $id . '.');
        $pdo->beginTransaction();
        try {
            $res = self::apply($pdo, $id, 'escalate', ['reason' => $reason], $who, $tz);
            $after = self::ticket($pdo, $id);
            $from = self::badge((int) $before['priority'], (int) $before['tier'])['label']; $to = self::badge((int) $after['priority'], (int) $after['tier'])['label'];
            self::line($pdo, $id, 'action', $who, 'Escalation route: ' . $before['area'] . ', ' . $from . ' → ' . $to . '; raised to tier ' . self::TIERS[(int) $after['tier']] . ' (' . ((int) $after['tier'] >= 5 ? 'a Founder ruling, through the CEO' : 'its executive') . '); it returns to ' . $res['from'] . ' when the higher tier acts.', '', '', $tz, null, '',
                (string) json_encode(['from_status' => $res['from'], 'from_badge' => $from, 'to_badge' => $to, 'reason' => $reason], JSON_UNESCAPED_UNICODE));
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        self::after($pdo, $res, $who, $tz);
        return 'Escalated to ' . $to . '.';
    }

    /** Mark Done: every task is Done, so the ticket goes from Resolving into Verifying (the engine's all_tasks_done, which refuses with "n of m tasks not done"). */
    public static function markDone(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        $r = self::apply($pdo, $id, 'all_tasks_done', ['reason' => 'Marked done by ' . $who], $who, $tz);
        return 'Moved: ' . $r['from'] . ' → ' . $r['to'] . '.';
    }

    /** Why Mark Done isn't open now ('' when it is): the title of its disabled button. */
    public static function markDoneWhy(PDO $pdo, array $t): string
    {
        if ($t['merged_into'] !== null) return 'It is merged into another ticket: work that one';
        if ((string) $t['status'] !== 'Resolving') return 'Mark Done is for a ticket in Resolving; it is in ' . $t['status'];
        [$n, $d] = self::taskCounts($pdo, (int) $t['id']);
        if ($n < 1) return 'It has no tasks yet';
        return $d < $n ? ($n - $d) . ' task' . ($n - $d === 1 ? '' : 's') . ' not done' : '';
    }

    /** Why Respond isn't open now ('' when it is): the title of its disabled button, with what to do instead (R26). */
    public static function replyWhy(array $t): string
    {
        if ($t['merged_into'] !== null) return 'It is merged into another ticket: reply there';
        if ((string) $t['status'] === 'Closed') return 'It is closed: reopen it first';
        if ((int) ($t['sender_uid'] ?? 0) < 1) return 'This request came in as ' . $t['channel'] . ' with no account to write to: add a task to reach the person, or escalate it';
        return '';
    }

    /** What in a reply must not go out ('' when it can): another person's details, a secret, a link into the admin, a held place (0066). */
    public static function privacy(PDO $pdo, string $body): string
    {
        if (preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $body, $m)) {
            foreach ($m[0] as $a) if (!preg_match('/@traversence\.com$/i', $a)) return 'It has an email address (' . $a . '): leave other people\'s details out of a reply.';
        }
        if (preg_match('/(?<![\d])(?:\+?1[\s.\-]?)?\(?\d{3}\)?[\s.\-]?\d{3}[\s.\-]?\d{4}(?![\d])/', $body)) return 'It has a phone number: leave other people\'s details out of a reply.';
        if (preg_match('/\b(password|passcode|secret|api[ _\-]?key|token)\s*[:=]/i', $body) || preg_match('/\b[A-Za-z0-9_\-]{32,}\b/', $body)) return 'It looks like it holds a password, key or token: never send one.';
        if (preg_match('~/admin/|staff_accounts|/api/~i', $body)) return 'It links into the admin or names an internal path: the person can\'t open it. Say it in plain words.';
        if (is_file(__DIR__ . '/Landmarks.php')) {
            require_once __DIR__ . '/Landmarks.php';
            try { Landmarks::loadPeoples($pdo); } catch (Throwable $e) {}
            if (Landmarks::isProtected($body)) return 'It names a place we hold back (a sacred, burial or nation-specific place, decisions/0066): say it in general terms.';
        }
        return '';
    }

    /**
     * Respond (0184 §5): check the words, send through Notify::send to the requester's Pulse and email, read the message's route, and write the
     * reply on the thread with whether it was delivered. DELIVERED only when Pulse has it AND the email was sent; held by quiet hours or message
     * control is "not yet delivered", not a bounce; a failed send is a No-go and escalates the ticket (tier +1). $send is the test seam
     * (PDO, ticket, title, body, thing) → ['pulse' => stage, 'email' => stage, 'detail' => words]; null sends for real. Returns ['ok', 'delivered',
     * 'message']. A body that fails the privacy check, or a ticket with nobody to write to, throws before anything is sent or written.
     */
    public static function reply(PDO $pdo, int $id, string $body, string $who, string $tz = '', ?callable $send = null): array
    {
        self::ensure($pdo);
        $body = trim($body);
        if ($body === '') throw new RuntimeException('Write the reply first.');
        if (mb_strlen($body) > 2000) throw new RuntimeException('A reply is up to 2000 characters (it is ' . mb_strlen($body) . '): shorten it.');
        $t = self::ticket($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
        if (($why = self::replyWhy($t)) !== '') throw new RuntimeException($why . '.');
        if (($why = self::privacy($pdo, $body)) !== '') throw new RuntimeException($why);
        $n = 1 + (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . (int) $id . ' AND kind = \'reply\'')->fetchColumn();
        $thing = 'support:' . $t['ticket_no'] . ':' . $n;
        $title = 'A reply to your request: ' . mb_strimwidth((string) $t['subject'], 0, 120, '…');
        try { $route = $send ? $send($pdo, $t, $title, $body, $thing) : self::sendReal($pdo, $t, $title, $body, $thing); }
        catch (Throwable $x) { $route = ['pulse' => '', 'email' => 'failed', 'detail' => mb_substr($x->getMessage(), 0, 200)]; }
        $pulse = (string) ($route['pulse'] ?? ''); $email = (string) ($route['email'] ?? ''); $detail = trim((string) ($route['detail'] ?? '')); $mid = (int) ($route['mid'] ?? 0);
        // Go rests on the account-inbox row read back, plus the email truly sent or a STATED hold ('held: test account', 'held: staging': Mailer sent nothing on
        // purpose and says so); a hold by message control is "not yet delivered" and the clock tries it again (#2263 r5; r4b's gap 3 and gap 4)
        $policy = $email === 'held' && str_starts_with($detail, self::POLICY_HOLD);
        $delivered = $pulse === 'delivered' && ($email === 'sent' || $policy);
        $held = !$delivered && $pulse === 'delivered' && $email === 'held';
        $words = $delivered ? self::deliveredWords($email, $detail)
            : ($held ? 'Not yet delivered: in their Pulse, the email is held' . ($detail !== '' ? ' (' . $detail . ')' : '') . '; it is tried again.'
                : 'Not delivered: ' . ($detail !== '' ? $detail : 'the send did not complete') . ' (Pulse: ' . ($pulse !== '' ? $pulse : 'none') . '; email: ' . ($email !== '' ? $email : 'none') . ').');
        $ev = $held && $mid > 0 ? (string) json_encode(['retry' => 1, 'mid' => $mid, 'tries' => 0, 'next' => gmdate('Y-m-d H:i:s', time() + self::RETRY_FIRST * 60)]) : '';
        self::line($pdo, $id, 'reply', $who, $body, '', '', $tz, $delivered ? 1 : 0, $words, $ev);
        if ($delivered) return ['ok' => true, 'delivered' => true, 'message' => 'Delivered: ' . $words];
        if ($held) return ['ok' => true, 'delivered' => false, 'message' => 'Not delivered yet: the email is held' . ($detail !== '' ? ' (' . $detail . ')' : '') . '; it is tried again, and the ticket can\'t be resolved until it is delivered.'];
        $after = self::ticket($pdo, $id);   // a bounce is No-go: escalate (tier +1), unless the ticket's status or tier won't take it
        $go = '';
        if (self::escalateWhy($after) === '') {
            try { $go = ' ' . self::escalate($pdo, $id, 'The reply was not delivered: ' . ($detail !== '' ? $detail : 'the send failed'), $who, $tz); } catch (Throwable $x) { $go = ' It could not be escalated: ' . $x->getMessage(); }
        } else self::line($pdo, $id, 'action', $who, 'The reply was not delivered; not escalated: ' . self::escalateWhy($after) . '.', '', '', $tz);
        return ['ok' => false, 'delivered' => false, 'message' => 'Not delivered: ' . ($detail !== '' ? $detail : 'the send failed') . '.' . $go];
    }

    /** The thread's words for a delivered reply: only what is known (the account's inbox, read back; the email as far as the mail server or a stated hold). */
    public static function deliveredWords(string $email, string $detail): string
    {
        return $email === 'sent' ? 'In their Pulse; email accepted by the mail server.'
            : 'In their Pulse; email ' . ($detail !== '' ? $detail : 'held') . ' (nothing is emailed to it).';
    }

    /** The real send: Notify::send to the requester's account (Pulse, and the email by the site's own mail), then the message's route read back. */
    private static function sendReal(PDO $pdo, array $t, string $title, string $body, string $thing): array
    {
        require_once __DIR__ . '/Notify.php';
        if (!Notify::ready($pdo)) return ['pulse' => '', 'email' => '', 'detail' => 'the message tables are not on this site'];
        $uid = (int) $t['sender_uid'];
        $made = Notify::send($pdo, 'support.reply', ['users' => [$uid]], ['thing' => $thing, 'thread' => 'support:' . $t['ticket_no'], 'url' => '/user/dashboard.php#pulse', 'from' => ['staff', 0, 'Traversence support']], ['title' => $title, 'body' => $body]);
        $q = $pdo->prepare('SELECT id FROM comms_messages WHERE kind = ? AND to_user = ? AND thing = ?'); $q->execute(['support.reply', $uid, $thing]);
        $mid = (int) $q->fetchColumn();
        if ($made < 1 || $mid < 1) return ['pulse' => '', 'email' => '', 'detail' => 'there was nobody to send it to (the account is suspended or gone)'];
        $stage = ['pulse' => '', 'email' => '']; $detail = '';   // the message id goes back too: the clock re-reads a held email by it
        foreach (Notify::routeOf($pdo, $mid) as $r) {
            if (!isset($stage[$r['via']])) continue;
            if ($r['via'] === 'pulse' && $r['stage'] !== 'delivered' && $stage['pulse'] === 'delivered') continue;   // a later, lesser stage never undoes delivered
            $stage[$r['via']] = $r['stage'];
            if ($r['via'] === 'email' || $r['stage'] !== 'delivered') $detail = $r['detail'];
        }
        return ['pulse' => $stage['pulse'], 'email' => $stage['email'], 'detail' => $detail, 'mid' => $mid];
    }

    /**
     * A reply from the requester, recorded on the thread (kind inbound). On a ticket Pending · Requester reply it also moves it back to where it was
     * (the engine's action_done). No inbound channel exists yet (decisions/0184 §5 sets none): staff record what arrived by mail through the page,
     * and a channel will call this. Returns the words.
     */
    public static function inbound(PDO $pdo, int $id, string $body, string $from, string $tz = ''): string
    {
        self::ensure($pdo);
        $body = trim($body); if ($body === '') throw new RuntimeException('Write what the requester said first.');
        $t = self::ticket($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
        if ($t['merged_into'] !== null) throw new RuntimeException('It is merged into another ticket: record it there.');
        $who = trim($from) !== '' ? trim($from) : 'The requester';
        self::line($pdo, $id, 'inbound', $who, mb_substr($body, 0, 4000), '', '', $tz);
        if ((string) $t['status'] === 'Pending' && (string) $t['pending_kind'] === 'requester') {
            $r = self::apply($pdo, $id, 'action_done', ['reason' => 'The requester replied'], $who, $tz);
            return 'Recorded. The ticket is back in ' . $r['to'] . '.';
        }
        return 'Recorded on the thread.';
    }

    // ---- the clock (0184 §2; #2263 r5) ------------------------------------------------------------------------------------------------

    /**
     * The time-allowed clock, run by code (Scheduler job support_tick, every 5 minutes; $now is the test seam, 'Y-m-d H:i:s' UTC). Never edits a status
     * itself: every move goes through apply(), so each writes its thread line and the logbook.
     *  1. A status past its time allowed (ALLOWED, by priority) escalates one tier (time_exceeded); an Escalated one raises again after another
     *     period, and stops at Tier V (Jason). A Resolved one closes on the third day (three_days).
     *  2. Pending · Requester reply: the reminder at 2 days (to the requester through Notify, once) and the close at 7 (closed_no_reply).
     *     Pending · Scheduled date resumes on its date; Pending · Other ticket resumes when the ticket it waits on is closed (the retry for an
     *     event that did not reach it).
     *  3. A held reply email is tried again with a growing wait (10, 20, 40, 80, 160 minutes); on delivery the reply line becomes delivered, after
     *     the last try it gives up, says so and escalates.
     * $retry is a seam for the held-email check (PDO, message id) → the email route's stage. Returns counts and any errors, never throws.
     */
    public static function tick(PDO $pdo, ?string $now = null, ?callable $retry = null, ?callable $send = null): array
    {
        self::ensure($pdo);
        $now = $now ?? self::now(); $ts = strtotime($now . ' UTC');
        $out = ['escalated' => 0, 'closed' => 0, 'resumed' => 0, 'reminded' => 0, 'retried' => 0, 'delivered' => 0, 'gave_up' => 0, 'errors' => []];
        $who = 'the clock';
        $rows = $pdo->query("SELECT * FROM support_tickets WHERE merged_into IS NULL AND status <> 'Closed' ORDER BY id LIMIT 2000")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $t) {
            $id = (int) $t['id']; $st = (string) $t['status'];
            $age = (int) floor(($ts - strtotime((string) $t['status_at'] . ' UTC')) / 60);
            try {
                if ($st === 'Pending') {
                    $k = (string) $t['pending_kind'];
                    if ($k === 'date' && $t['pending_until'] !== null && strtotime((string) $t['pending_until'] . ' UTC') <= $ts) {
                        self::apply($pdo, $id, 'action_done', ['reason' => 'The scheduled date came (' . $t['pending_until'] . ' UTC)'], $who); $out['resumed']++;
                    } elseif ($k === 'requester') {
                        if ($age >= self::CLOSE_AFTER) { self::apply($pdo, $id, 'closed_no_reply', ['reason' => 'No reply from the requester in ' . intdiv(self::CLOSE_AFTER, 1440) . ' days'], $who); $out['closed']++; }
                        elseif ($age >= self::REMIND_AFTER && !self::hasMarker($pdo, $id, 'reminder')) { self::remind($pdo, $t, $who, $send); $out['reminded']++; }
                    }
                    continue;
                }
                if ($st === 'Resolved') {
                    $allowed = self::ALLOWED['Resolved'][(int) $t['priority']] ?? null;
                    if ($allowed !== null && $age >= $allowed) { self::apply($pdo, $id, 'three_days', ['reason' => intdiv($allowed, 1440) . ' days passed with no word from the requester'], $who); $out['closed']++; }
                    continue;
                }
                $allowed = self::ALLOWED[$st][(int) $t['priority']] ?? null;
                if ($allowed === null || $age < $allowed) continue;
                if ($st === 'Escalated' && (int) $t['tier'] >= 5) continue;   // Tier V is Jason's: nothing above it to raise to
                self::apply($pdo, $id, 'time_exceeded', ['reason' => $age . ' minutes in ' . $st . ', ' . $allowed . ' allowed'], $who); $out['escalated']++;
            } catch (Throwable $x) { $out['errors'][] = $t['ticket_no'] . ': ' . mb_substr($x->getMessage(), 0, 160); }
        }
        // a ticket waiting on another that has since closed (the event at close resumes it at once; this catches one that missed it)
        try {
            $q = $pdo->query("SELECT DISTINCT l.other_id FROM support_ticket_links l JOIN support_tickets w ON w.id = l.ticket_id JOIN support_tickets o ON o.id = l.other_id
                               WHERE l.kind = 'waits_on' AND l.removed_at IS NULL AND w.status = 'Pending' AND w.pending_kind = 'ticket' AND o.status = 'Closed'");
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $oid) $out['resumed'] += self::resumeWaiters($pdo, (int) $oid);
        } catch (Throwable $x) { $out['errors'][] = 'waits: ' . mb_substr($x->getMessage(), 0, 160); }
        // held reply email, tried again with a growing wait
        try {
            $q = $pdo->query("SELECT l.*, t.ticket_no, t.status AS tstatus FROM support_thread l JOIN support_tickets t ON t.id = l.ticket_id
                               WHERE l.kind = 'reply' AND l.delivered = 0 AND l.evidence LIKE '%\"retry\":1%' AND t.status <> 'Closed' ORDER BY l.id LIMIT 200");
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $ev = json_decode((string) $l['evidence'], true) ?: [];
                if (strtotime((string) ($ev['next'] ?? '1970-01-01') . ' UTC') > $ts) continue;
                $mid = (int) ($ev['mid'] ?? 0); $tries = (int) ($ev['tries'] ?? 0) + 1; $id = (int) $l['ticket_id'];
                try {
                    if ($retry) $stage = (string) $retry($pdo, $mid);
                    else { require_once __DIR__ . '/Notify.php'; $stage = Notify::retryEmail($pdo, $mid); }
                    $out['retried']++;
                    $detail = ''; foreach (self::routeDetail($pdo, $mid) as $d) $detail = $d;
                    $ok = $stage === 'sent' || ($stage === 'held' && str_starts_with($detail, self::POLICY_HOLD));
                    if ($ok) {
                        $words = self::deliveredWords($stage, $detail) . ' (on try ' . $tries . ')';
                        $pdo->prepare('UPDATE support_thread SET delivered = 1, delivery = ?, evidence = ? WHERE id = ?')->execute([mb_substr($words, 0, 255), (string) json_encode(['retry' => 0, 'mid' => $mid, 'tries' => $tries, 'done' => 'delivered']), (int) $l['id']]);
                        self::line($pdo, $id, 'action', $who, 'The held reply email went on try ' . $tries . ': ' . $words);
                        $out['delivered']++;
                    } elseif ($tries >= self::RETRY_MAX) {
                        $why = 'The reply email stayed ' . ($stage === 'failed' ? 'failed' : 'held') . ' after ' . $tries . ' tries' . ($detail !== '' ? ' (' . $detail . ')' : '');
                        $pdo->prepare('UPDATE support_thread SET delivery = ?, evidence = ? WHERE id = ?')->execute([mb_substr('Not delivered: ' . $why . '.', 0, 255), (string) json_encode(['retry' => 0, 'mid' => $mid, 'tries' => $tries, 'done' => 'gave_up']), (int) $l['id']]);
                        $after = self::ticket($pdo, $id);
                        if (self::escalateWhy($after) === '') self::escalate($pdo, $id, $why, $who);
                        else self::line($pdo, $id, 'action', $who, $why . '; not escalated: ' . self::escalateWhy($after) . '.');
                        $out['gave_up']++;
                    } else {
                        $next = gmdate('Y-m-d H:i:s', $ts + self::RETRY_FIRST * 60 * (2 ** $tries));
                        $pdo->prepare('UPDATE support_thread SET evidence = ? WHERE id = ?')->execute([(string) json_encode(['retry' => 1, 'mid' => $mid, 'tries' => $tries, 'next' => $next]), (int) $l['id']]);
                        self::line($pdo, $id, 'action', $who, 'The reply email is still ' . ($stage === 'failed' ? 'failed' : 'held') . ($detail !== '' ? ' (' . $detail . ')' : '') . ' on try ' . $tries . ' of ' . self::RETRY_MAX . '; the next try is ' . $next . ' UTC.');
                    }
                } catch (Throwable $x) { $out['errors'][] = $l['ticket_no'] . ' retry: ' . mb_substr($x->getMessage(), 0, 160); }
            }
        } catch (Throwable $x) { $out['errors'][] = 'retries: ' . mb_substr($x->getMessage(), 0, 160); }
        return $out;
    }

    // ---- the live proof (support step 5's Done-when; #2263 r5) ---------------------------------------------------------------------------------

    /** The one proof ticket's subject (Jason's direction; Channel Founder, Category Request). */
    public const PROOF_SUBJECT = 'Test ticket: new support queue';

    /**
     * The master Done-when, by code on live: ONE ticket (Founder, Request, PROOF_SUBJECT) made by open() and moved by the queue's own actions, start to
     * finish: picked up, the Diagnostic, cause found, two tasks set and done with their evidence, Mark Done, a reply delivered to the test member's
     * account inbox (Notify, kind support.reply; the test account is sent no email and the route says "held: test account"), Verify by the fixed procedure
     * (never the one who did the work), Resolved. Each step is a thread line. It does nothing on staging, nothing without the test member's account, and
     * nothing once the ticket is Resolved or Closed (the clock then closes it on the third day). Safe to call every run: a step that stopped is picked up
     * again from where the ticket is. Never throws; returns the steps it did.
     */
    public static function proof(PDO $pdo): array
    {
        $did = [];
        try {
            self::ensure($pdo);
            if (is_file(__DIR__ . '/Staging.php')) { require_once __DIR__ . '/Staging.php'; if (Staging::here()) return $did; }
            $st = $pdo->prepare('SELECT id FROM support_tickets WHERE channel = \'Founder\' AND subject = ? ORDER BY id LIMIT 1'); $st->execute([self::PROOF_SUBJECT]);
            $id = (int) $st->fetchColumn();
            if ($id < 1) {
                // the test member's address is check+member@traversence.com (TestAccounts::MEMBERS, 'member'); check@ is the shared mailbox, not a user (r5's proof never found one)
                $u = $pdo->prepare("SELECT id, is_suspended FROM users WHERE LOWER(email) = 'check+member@traversence.com' ORDER BY id LIMIT 1"); $u->execute();
                $row = $u->fetch(PDO::FETCH_ASSOC); $uid = $row && (int) $row['is_suspended'] === 0 ? (int) $row['id'] : 0;
                if ($uid < 1) {   // never silent (0184 §5's note, R26): say what is missing and the next step, once
                    $m = $row ? 'The proof ticket cannot open: the test member check+member@traversence.com is suspended. Next step: lift the suspension of that user in the admin, and the clock opens it within 5 minutes.'
                        : 'The proof ticket cannot open: there is no test member check+member@traversence.com on this site. Next step: the Founder presses "Create test accounts" at https://traversence.com/admin/config/testaccounts, and the clock opens it within 5 minutes.';
                    require_once __DIR__ . '/ControlLog.php';
                    ControlLog::ensure($pdo);
                    $seen = $pdo->prepare("SELECT COUNT(*) FROM control_log WHERE proc = 'support proof' AND what = ?"); $seen->execute([mb_substr($m, 0, 400)]);
                    if ((int) $seen->fetchColumn() === 0) ControlLog::add($pdo, 'control', 'support proof', $m, 'the system');
                    $did[] = 'no proof: ' . ($row ? 'test member suspended' : 'no test member');
                    return $did;
                }
                $id = self::open($pdo, ['channel' => 'Founder', 'category' => 'Request', 'area' => 'dashboard/support', 'subject' => self::PROOF_SUBJECT,
                    'request' => "Prove the new support queue end to end, by code, on the live site (Jason's direction): the Diagnostic, tasks, Mark Done, Verify, a reply delivered to the test member's account inbox, Resolved. Nothing else is changed.",
                    'sent_by' => 'Jason (Founder), the test member', 'sender_uid' => $uid, 'priority' => 4, 'tier' => 1], 'the Founder\'s direction');
                $did[] = 'opened';
            }
            $builder = 'Support agent (builder)'; $verifier = 'Verifier (fixed procedure)';
            for ($guard = 0; $guard < 12; $guard++) {
                $t = self::ticket($pdo, $id); if (!$t) break;
                $s = (string) $t['status'];
                if ($s === 'Incoming') { self::apply($pdo, $id, 'picked_up', ['owner' => $builder, 'reason' => 'The proof ticket starts'], $builder); $did[] = 'picked_up'; }
                elseif ($s === 'Diagnosing') {
                    $d = self::diagnose($pdo, $id, $builder); $did[] = 'diagnostic';
                    self::apply($pdo, $id, 'cause_found', ['reason' => 'Nothing is broken: this ticket exists to prove the queue. The Diagnostic ran (ADR check and duplicate check).'], $builder); $did[] = 'cause_found';
                }
                elseif ($s === 'Evaluating') {
                    if (self::taskCounts($pdo, $id)[0] < 2) {
                        self::addTask($pdo, $id, 'Read the ticket as the requester sees it and confirm its channel, category and area', 'read', $builder, $builder);
                        self::addTask($pdo, $id, 'Confirm the Diagnostic left its ADR and duplicate lines on the thread', 'read', $builder, $builder);
                    }
                    self::apply($pdo, $id, 'tasks_set', ['reason' => 'Two read-only tasks'], $builder); $did[] = 'tasks_set';
                }
                elseif ($s === 'Resolving') {
                    $tk = $pdo->prepare('SELECT * FROM support_tasks WHERE ticket_id = ? AND status <> \'Done\' ORDER BY id'); $tk->execute([$id]);
                    foreach ($tk->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        if (strpos((string) $row['task'], 'Diagnostic') !== false) {
                            $c = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE \'Diagnostic run %\''); $c->execute([$id]);
                            $ev = 'Read the thread: ' . (int) $c->fetchColumn() . ' Diagnostic lines (the ADR check and the duplicate check) are on ticket ' . $t['ticket_no'] . '.';
                        } else $ev = 'Read ticket ' . $t['ticket_no'] . ': channel ' . $t['channel'] . ', category ' . $t['category'] . ', area ' . $t['area'] . ', status ' . $t['status'] . '.';
                        self::taskDone($pdo, (int) $row['id'], $ev, $builder, '', $id); $did[] = 'task_done';
                    }
                    self::markDone($pdo, $id, $builder); $did[] = 'mark_done';
                }
                elseif ($s === 'Verifying') {
                    if (!self::hasDeliveredReply($pdo, $id)) {
                        $r = self::reply($pdo, $id, 'This is a test of our new support queue. Your test request has been through every step, and this message is its reply, delivered to your account inbox. Nothing is needed from you.', 'Support agent');
                        $did[] = 'reply';
                        if (empty($r['delivered'])) { self::line($pdo, $id, 'action', 'the proof', 'The proof reply was not delivered: ' . (string) ($r['message'] ?? '') . ' It is left here; the clock tries a held one again.'); break; }
                    }
                    $rl = $pdo->prepare('SELECT delivery FROM support_thread WHERE ticket_id = ? AND kind = \'reply\' AND delivered = 1 ORDER BY id DESC LIMIT 1'); $rl->execute([$id]);
                    $tc = self::taskCounts($pdo, $id);
                    self::apply($pdo, $id, 'verify_pass', ['reason' => 'Every Done-when item is a Go with its evidence', 'items' => [
                        ['item' => 'The Diagnostic ran', 'go' => true, 'evidence' => 'The thread carries the Diagnostic lines (ADR check and duplicate check).'],
                        ['item' => 'Every task is done with its evidence', 'go' => true, 'evidence' => $tc[1] . ' of ' . $tc[0] . ' tasks Done, each with the evidence it was done with.'],
                        ['item' => 'A reply reached the requester\'s account inbox', 'go' => true, 'evidence' => 'Reply line: ' . (string) $rl->fetchColumn()],
                    ]], $verifier); $did[] = 'verified';
                }
                else break;   // Escalated or Pending (the clock or a person moves it), Resolved, Closed
            }
        } catch (Throwable $x) {
            try {
                $t = self::PROOF_SUBJECT; $m = 'The proof stopped: ' . mb_substr($x->getMessage(), 0, 300);
                $q = $pdo->prepare('SELECT id FROM support_tickets WHERE channel = \'Founder\' AND subject = ? ORDER BY id LIMIT 1'); $q->execute([$t]); $tid = (int) $q->fetchColumn();
                if ($tid > 0) {
                    $l = $pdo->prepare('SELECT body FROM support_thread WHERE ticket_id = ? ORDER BY id DESC LIMIT 1'); $l->execute([$tid]);
                    if ((string) $l->fetchColumn() !== $m) self::line($pdo, $tid, 'action', 'the proof', $m);   // the same stop is written once
                }
            } catch (Throwable $y) { /* nothing more to say */ }
            $did[] = 'stopped: ' . mb_substr($x->getMessage(), 0, 120);
        }
        return $did;
    }

    /** Has the clock already written this kind of line on the ticket (evidence {"clock":"<what>"})? */
    private static function hasMarker(PDO $pdo, int $id, string $what): bool
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND evidence LIKE ?'); $st->execute([$id, '%"clock":"' . $what . '"%']);
        return (int) $st->fetchColumn() > 0;
    }

    /** The email route's detail words, oldest first, for a message (the clock's retry reads the last). */
    private static function routeDetail(PDO $pdo, int $mid): array
    {
        try { $q = $pdo->prepare("SELECT detail FROM comms_route WHERE message_id = ? AND via = 'email' ORDER BY id"); $q->execute([$mid]); return array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN)); }
        catch (Throwable $x) { return []; }
    }

    /** The 2-day reminder to a requester we are waiting on: one message through the same truthful send as Respond, one thread line, once. */
    private static function remind(PDO $pdo, array $t, string $who, ?callable $send): void
    {
        $id = (int) $t['id'];
        if ((int) ($t['sender_uid'] ?? 0) < 1) {
            self::line($pdo, $id, 'action', $who, 'Reminder due (2 days with no reply): there is no account to remind. Reach the person another way or escalate it.', '', '', '', null, '', '{"clock":"reminder"}');
            return;
        }
        $title = 'A reminder about your request: ' . mb_strimwidth((string) $t['subject'], 0, 120, '…');
        $body = 'We are waiting for your reply on your request "' . mb_strimwidth((string) $t['subject'], 0, 120, '…') . '" (' . $t['ticket_no'] . '). Without a reply in 5 more days we will close it; you can write to support@traversence.com to reopen it.';
        try { $route = $send ? $send($pdo, $t, $title, $body, 'support:' . $t['ticket_no'] . ':reminder') : self::sendReal($pdo, $t, $title, $body, 'support:' . $t['ticket_no'] . ':reminder'); }
        catch (Throwable $x) { $route = ['pulse' => '', 'email' => 'failed', 'detail' => mb_substr($x->getMessage(), 0, 200)]; }
        $pulse = (string) ($route['pulse'] ?? ''); $email = (string) ($route['email'] ?? ''); $detail = trim((string) ($route['detail'] ?? ''));
        $good = $pulse === 'delivered' && ($email === 'sent' || ($email === 'held' && str_starts_with($detail, self::POLICY_HOLD)));
        self::line($pdo, $id, 'action', $who, 'Reminder sent (2 days with no reply): ' . ($good ? self::deliveredWords($email, $detail) : 'not delivered (Pulse: ' . ($pulse ?: 'none') . '; email: ' . ($email ?: 'none') . ($detail !== '' ? '; ' . $detail : '') . ').'), '', '', '', $good ? 1 : 0, '', '{"clock":"reminder"}');
    }

    /** Why the Diagnostic isn't open now ('' when it is). */
    public static function diagnoseWhy(array $t): string
    {
        if ($t['merged_into'] !== null) return 'It is merged into another ticket: run it there';
        return in_array((string) $t['status'], self::DIAGNOSABLE, true) ? '' : 'The Diagnostic runs while a ticket is being worked; it is ' . $t['status'];
    }

    /** Why a task can't be added or done now ('' when it can): a merged or Closed ticket takes none. */
    public static function taskWhy(array $t): string
    {
        if ($t['merged_into'] !== null) return 'It is merged into another ticket: add the task there';
        return (string) $t['status'] === 'Closed' ? 'It is closed: reopen it first' : '';
    }

    /** Why Escalate isn't open now ('' when it is). */
    public static function escalateWhy(array $t): string
    {
        if ($t['merged_into'] !== null) return 'It is merged into another ticket: work that one';
        if (!isset(self::TRANSITIONS[(string) $t['status']]['escalate'])) return 'A ticket in ' . $t['status'] . ' can\'t be escalated';
        return (int) $t['tier'] >= 5 ? 'It is already at Tier V: Jason decides' : '';
    }

    /**
     * THE status engine: the only code that writes `status`. $ctx keys by event: reason; owner (picked_up); cite (closed_duplicate, closed_set);
     * kind + detail + until (pend); items [['item', 'go' => bool, 'evidence']] (verify_pass). Refuses, in plain words and changing nothing, an
     * event not allowed from the ticket's status, or whose guard fails. Returns ['ok' => true, 'from', 'to', 'line'].
     */
    public static function apply(PDO $pdo, int $id, string $event, array $ctx, string $who, string $tz = ''): array
    {
        self::ensure($pdo);
        $own = !$pdo->inTransaction();   // inside a caller's transaction the caller commits or rolls back, and calls after() once it has committed
        if ($own) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ? FOR UPDATE'); $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new RuntimeException('No ticket #' . $id . '.');
            if ($r['merged_into'] !== null) throw new RuntimeException($r['ticket_no'] . ' is merged into another ticket: work that one.');
            $from = (string) $r['status'];
            $allowed = self::TRANSITIONS[$from] ?? [];
            if (!isset(self::EVENT_WORDS[$event])) throw new RuntimeException('Unknown event "' . $event . '".');
            if (!isset($allowed[$event])) throw new RuntimeException('A ticket in ' . $from . ' can\'t take "' . $event . '": it leaves by ' . ($allowed ? implode(', ', array_keys($allowed)) : 'reopening only') . '.');
            $reason = trim((string) ($ctx['reason'] ?? ''));
            if ($reason === '' && in_array($event, self::REASON_REQUIRED, true)) throw new RuntimeException('Say why: it is kept on the thread.');
            $set = []; $args = [];
            $to = $allowed[$event]; $tier = (int) $r['tier'];
            switch ($event) {
                case 'picked_up':
                    $owner = self::one((string) ($ctx['owner'] ?? '')); if ($owner === '') throw new RuntimeException('Name who has it.');
                    $set['assigned'] = mb_substr($owner, 0, 80); break;
                case 'cause_found':
                    if (!in_array((string) $r['category'], self::CATEGORIES, true) || !in_array((string) $r['area'], self::areas(), true)) throw new RuntimeException('Confirm its category and area first.');
                    break;
                case 'closed_duplicate': case 'closed_set':
                    $cite = self::one((string) ($ctx['cite'] ?? '')); if ($cite === '') throw new RuntimeException('Name what it duplicates or where it is already set (a ticket # or a decision).');
                    $set['closed_reason'] = mb_substr($cite . ': ' . $reason, 0, 400); break;
                case 'tasks_set':
                    if (self::taskCounts($pdo, $id)[0] < 1) throw new RuntimeException('Set at least one task first.');
                    break;
                case 'all_tasks_done':
                    [$n, $d] = self::taskCounts($pdo, $id);
                    if ($n < 1) throw new RuntimeException('It has no tasks.');
                    if ($d < $n) throw new RuntimeException(($n - $d) . ' of ' . $n . ' task' . ($n === 1 ? '' : 's') . ' not done.');
                    break;
                case 'pend':
                    $kind = (string) ($ctx['kind'] ?? ''); $detail = self::one((string) ($ctx['detail'] ?? ''));
                    if (!isset(self::PENDING[$kind])) throw new RuntimeException('Pending needs one of: ' . implode(', ', self::PENDING) . '.');
                    if ($detail === '') throw new RuntimeException(self::PENDING[$kind] . ' needs its detail (what, and for whom or when).');
                    $until = (string) ($ctx['until'] ?? '');
                    if ($kind === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $until)) throw new RuntimeException('A scheduled date needs the date (YYYY-MM-DD).');
                    if ($kind === 'ticket' && !preg_match('/^TRV-\d{8}-\d{5}$|^#?\d+$/', $detail)) throw new RuntimeException('Other ticket needs its ticket number.');
                    $set['pending_kind'] = $kind; $set['pending_detail'] = mb_substr($detail, 0, 400); $set['pending_until'] = $kind === 'date' ? $until : null;
                    $set['resume_status'] = $from; break;
                case 'escalate': case 'time_exceeded':
                    if ($event === 'escalate' && $tier >= 5) throw new RuntimeException('It is already at Tier V: Jason decides.');
                    if ($tier < 5) $tier++;
                    if ($from !== 'Escalated') $set['resume_status'] = $from;
                    $set['tier'] = $tier; break;
                case 'verify_pass':
                    $items = (array) ($ctx['items'] ?? []);
                    if (!$items) throw new RuntimeException('Verifying needs its Done-when items, each Go with its evidence.');
                    foreach ($items as $i) if (empty($i['go']) || trim((string) ($i['evidence'] ?? '')) === '') throw new RuntimeException('"' . ($i['item'] ?? 'An item') . '" is not a Go with evidence: a result without evidence is never a Go.');
                    if (!self::hasDeliveredReply($pdo, $id)) throw new RuntimeException('A reply must be delivered first: no ticket reaches Resolved without one.');
                    self::notTheBuilder($pdo, $id, $r, $who);
                    break;
                case 'verify_fail':
                    self::notTheBuilder($pdo, $id, $r, $who);
                    break;
            }
            if ($to === '=resume') {
                $to = (string) $r['resume_status'];
                if (!isset(self::TRANSITIONS[$to]) || $to === 'Escalated') $to = 'Resolving';   // nothing remembered (never happens by this engine): the safe place
                if ($event === 'action_done') { $set['pending_kind'] = ''; $set['pending_detail'] = ''; $set['pending_until'] = null; }
                $set['resume_status'] = '';
            }
            if ($event === 'closed_no_reply' && (string) $r['pending_kind'] !== 'requester') throw new RuntimeException('Only a ticket waiting on the requester\'s reply closes for no reply.');
            if ($event === 'action_done' && (string) $r['pending_kind'] === '') throw new RuntimeException('It is not waiting on an action.');
            if ($event === 'higher_tier_acted' && (string) $r['resume_status'] === '') $to = 'Resolving';
            if ($from === 'Escalated' && $event === 'time_exceeded') $to = 'Escalated';
            if ($to === 'Closed' && $event !== 'closed_duplicate' && $event !== 'closed_set' && !isset($set['closed_reason'])) $set['closed_reason'] = mb_substr($reason !== '' ? $reason : self::EVENT_WORDS[$event], 0, 400);
            if ($to === 'Diagnosing' && in_array($event, ['not_fixed', 'reopen_same'], true)) $set['closed_reason'] = '';
            $set['status'] = $to; $set['status_at'] = self::now();
            $cols = []; foreach ($set as $k => $v) { $cols[] = $k . ' = ?'; $args[] = $v; }
            $args[] = $id;
            $pdo->prepare('UPDATE support_tickets SET ' . implode(', ', $cols) . ' WHERE id = ?')->execute($args);
            $line = self::EVENT_WORDS[$event] . ($reason !== '' ? ': ' . $reason : '') . ($event === 'pend' ? ' (' . self::PENDING[$set['pending_kind']] . ': ' . $set['pending_detail'] . ')' : '')
                . (isset($set['tier']) ? ' (now tier ' . self::TIERS[$set['tier']] . ')' : '');
            $evidence = $event === 'verify_pass' ? json_encode($ctx['items'], JSON_UNESCAPED_UNICODE) : '';
            self::line($pdo, $id, 'status', $who, $line, $from, $to, $tz, null, '', (string) $evidence);
            if ($own) $pdo->commit();
        } catch (Throwable $x) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        $res = ['ok' => true, 'from' => $from, 'to' => $to, 'line' => $line, 'no' => (string) $r['ticket_no'], 'id' => $id, 'event' => $event];
        if ($own) self::after($pdo, $res, $who, $tz);
        return $res;
    }

    /** What follows a committed move: the logbook line, and the tickets waiting on one that closed. A caller that ran apply() inside its own transaction calls this after its commit. */
    public static function after(PDO $pdo, array $res, string $who, string $tz = ''): void
    {
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $res['no'] . ' moved: ' . $res['from'] . ' → ' . $res['to'] . ' (' . self::EVENT_WORDS[$res['event']] . ')', $who, '', $tz);
        if ($res['to'] === 'Closed') self::resumeWaiters($pdo, (int) $res['id'], $tz);
    }
}
