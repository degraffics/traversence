<?php
// app/lib/SupportQueue.php — the support queue's data and its one status engine (decisions/0184 §1-§2; support queue step 5, r1;
// handoffs/support-step5-plan.md). A ticket is the request; its status shows where it stands. Only SupportQueue::apply() writes a status,
// on an event, and every change writes one line to the ticket's thread (time, agent, reason) and one to the Control Board's logbook.
// New tables only (the statements are in SupportQueue::DDL and in app/migrations/2026-12-18_support_queue.sql, kept equal by a test): the Work queue's
// control_gauge_tasks* are not touched. Reads: the page is r2/r3; the actions are r4; the clock (SupportQueue::ALLOWED, tick) is r5.
// r5t (#2263; the Senior CEO's approved plan): the status follows the work. On entering a working status the playbook's steps for it are pulled onto the
// ticket (load: idempotent by task text, a step only when its dependencies are Done, a step with a condition only when a person adds it), and derive() moves
// the ticket by what is true on every task, release and Verify event: a first task running or done picks it up (Incoming → Diagnosing); every task of a
// status Done moves it on (cause found, tasks set, all tasks done, verified); Escalated lasts only while its named question is open; the clock's
// time allowed counts the last activity. Every move is still the one engine, apply(), with its thread line.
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
    /** Pending's four sub-classes (0184 §2): none enters Pending without one and its detail. 'founder' (#2445) is Requester reply when the one who answers is Jason: code's own key, never chosen by a person (FOUNDER_KIND). */
    public const PENDING = ['requester' => 'Requester reply', 'ticket' => 'Other ticket', 'service' => 'Outside service', 'date' => 'Scheduled date', self::FOUNDER_KIND => 'Requester reply (Jason)'];
    public const FOUNDER_KIND = 'founder';
    public const TASK_STATUSES = ['Queued', 'Running', 'Done', 'No-go', 'Withdrawn'];   // #2263 A2 (0184 §5's note of 2026-12-23): Queued with its reason, Running only once its start is confirmed, Done, No-go (one question asked), Withdrawn (A1: taken back with its reason; it holds nothing)
    /** Task states written before A2, and what each is now (ensureTaskColumns moves them once; a Working row's start was never confirmed, so it is Queued). */
    public const TASK_STATUS_WAS = ['Open' => 'Queued', 'Working' => 'Queued', 'Blocked' => 'No-go'];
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
     * status is refused. 'time_exceeded' comes from the clock only (r5); it raises the priority one level, never the tier (#2328; #2263 A2), and from Escalated it stays.
     */
    public const TRANSITIONS = [
        'Incoming'   => ['picked_up' => 'Diagnosing', 'time_exceeded' => 'Escalated'],
        'Diagnosing' => ['cause_found' => 'Evaluating', 'closed_duplicate' => 'Closed', 'closed_set' => 'Closed', 'closed_cleared' => 'Closed', 'closed_work' => 'Closed', 'pend' => 'Pending', 'escalate' => 'Escalated', 'time_exceeded' => 'Escalated'],   // pend: the blueprint's Diagnosing No-go, "can't be reproduced (Pending · Requester reply)"
        'Evaluating' => ['tasks_set' => 'Resolving', 'escalate' => 'Escalated', 'pend' => 'Pending', 'time_exceeded' => 'Escalated'],
        'Resolving'  => ['all_tasks_done' => 'Verifying', 'pend' => 'Pending', 'escalate' => 'Escalated', 'time_exceeded' => 'Escalated'],
        'Escalated'  => ['higher_tier_acted' => '=resume', 'time_exceeded' => 'Escalated', 'pend' => 'Pending'],   // pend: only the wait on Jason (#2445, founderWait), by code
        'Pending'    => ['action_done' => '=resume', 'closed_no_reply' => 'Closed', 'time_exceeded' => 'Escalated'],
        'Verifying'  => ['verify_pass' => 'Resolved', 'verify_fail' => 'Resolving', 'escalate' => 'Escalated', 'time_exceeded' => 'Escalated'],
        'Resolved'   => ['confirmed' => 'Closed', 'closed_by_ruling' => 'Closed', 'three_days' => 'Closed', 'not_fixed' => 'Diagnosing'],
        'Closed'     => ['reopen_same' => 'Diagnosing', 'settle_undone' => 'Diagnosing'],   // #407: closed_cleared and settle_undone are code's only (SupportSettle, by_code)
    ];
    /** An event's words for the thread when the caller gives no reason. */
    public const EVENT_WORDS = [
        'picked_up' => 'An owner picked it up', 'cause_found' => 'Cause found', 'closed_duplicate' => 'Closed as a duplicate', 'closed_set' => 'Closed: already set',
        'tasks_set' => 'Tasks set', 'escalate' => 'Escalated', 'higher_tier_acted' => 'The higher tier acted', 'pend' => 'Waiting on a named action',
        'action_done' => 'The action is done', 'closed_no_reply' => 'Closed: no reply', 'all_tasks_done' => 'All tasks done', 'verify_pass' => 'Verified: every item Go',
        'verify_fail' => 'Verified: an item is No-go', 'confirmed' => 'The requester confirmed', 'three_days' => 'Three days passed', 'not_fixed' => 'The requester says it is not fixed',
        'reopen_same' => 'The same problem was reported again', 'time_exceeded' => 'Time allowed passed',
        'closed_by_ruling' => 'Closed by ruling',
        'closed_cleared' => 'Closed: the alert\'s condition has cleared', 'settle_undone' => 'A close by code was undone', 'closed_work' => 'Closed: Work done',   // #407 (SupportSettle; closed_work: sq-settle-407b, its Work-queue ticket is cleared or withdrawn): code's words, never a person's move   // r5g: a close made by a ruling says so; the engine's words never name an actor that did not act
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
    private const REASON_REQUIRED = ['closed_duplicate', 'closed_set', 'escalate', 'verify_fail', 'not_fixed', 'reopen_same', 'closed_by_ruling', 'closed_cleared', 'settle_undone', 'closed_work'];
    /** #407: events only code makes (SupportSettle passes by_code); a person's or an agent's move of one is refused. */
    public const CODE_ONLY = ['closed_cleared', 'settle_undone', 'closed_work'];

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
  status VARCHAR(12) NOT NULL DEFAULT 'Queued',
  done_at DATETIME NULL,
  evidence TEXT NULL,
  call_id VARCHAR(40) NOT NULL DEFAULT '',
  next_step VARCHAR(400) NOT NULL DEFAULT '',
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  KEY ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS support_moves_applied (
  n INT UNSIGNED NOT NULL PRIMARY KEY,
  at DATETIME NOT NULL,
  task_id INT UNSIGNED NULL,
  result VARCHAR(400) NOT NULL DEFAULT ''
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
        self::ensureTaskColumns($pdo);
        self::$ready = true;
        try { self::maskStored($pdo); } catch (Throwable $x) {
            error_log('SupportQueue::maskStored: ' . $x->getMessage());
            try {   // a failure is a ticket (FAILURE-IS-A-TICKET); one stable id, so a retry on the next request adds to it, not a new one
                if (!class_exists('SupportIntake')) require_once __DIR__ . '/SupportIntake.php';
                SupportIntake::receive('system', ['id' => 'support-mask-stored', 'what' => 'SupportQueue::maskStored: ' . mb_substr($x->getMessage(), 0, 300), 'detail' => 'Card numbers stored before release 1b (#2543) may still be unmasked, so a private Billing ticket read by Finance could show one. The pass retries on the next request; the builder of the support queue fixes the cause within a day.', 'component' => 'dashboard/support'], $pdo);
            } catch (Throwable $y) {}   // the intake itself is down: its own alarm covers it, and the error_log line above stays
        }   // #2543 (the CTO's Tier 4, 22826): before Finance reads a Billing ticket stored earlier
    }

    /** r5f: the task's call and next step, added to a table made before (live keeps no migrations): each guarded by information_schema, safe twice. */
    /**
     * #2380: an add-only ALTER (ADD COLUMN or ADD KEY) that another request's ALTER raced to first is done, not a failure: MySQL's duplicate column
     * (1060) and duplicate key name (1061), read from errorInfo[1]; any other error is thrown.
     */
    private static function addOnly(PDO $pdo, string $sql): void
    {
        try { $pdo->exec($sql); }
        catch (PDOException $e) { if (!in_array((int) ($e->errorInfo[1] ?? 0), [1060, 1061], true)) throw $e; }
    }

    public static function ensureTaskColumns(PDO $pdo): void
    {
        foreach (['call_id' => "VARCHAR(40) NOT NULL DEFAULT ''", 'next_step' => "VARCHAR(400) NOT NULL DEFAULT ''", 'tries' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0'] as $col => $def) {   // tries: #2263 A2, the stop rule's one retry
            $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tasks' AND COLUMN_NAME = ?");
            $q->execute([$col]);
            if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tasks ADD COLUMN ' . $col . ' ' . $def);
        }
        // #2263 Release A (R34, add-only, each guarded by information_schema, safe twice): the ticket's current Done-when (set by a cited set_field
        // action or taken from the Work ticket at intake), and a task status wide enough for 'Withdrawn' (VARCHAR(8) → VARCHAR(12), never narrowed)
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'done_when'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tickets ADD COLUMN done_when TEXT NULL');
        // #2263 B1 (R34, add-only, guarded, safe twice): a page action's thread line holds its old value here (JSON), for its Undo
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_thread' AND COLUMN_NAME = 'undo_data'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_thread ADD COLUMN undo_data TEXT NULL');
        // the session and system doors (Jason, 2026-12-24: "I should see a ticket in the support queue and see everything that has been done"; R34,
        // add-only, guarded, safe twice): the source's own key for a record ("session:<key>", "system:<id>"), so a second receive of the same
        // record finds its open ticket instead of making another (the Work queue's own key stays legacy_task_id)
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'intake_key'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, "ALTER TABLE support_tickets ADD COLUMN intake_key VARCHAR(191) NOT NULL DEFAULT ''");
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND INDEX_NAME = 'intake_key'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tickets ADD KEY intake_key (intake_key)');
        // #2525 (R34, add-only, guarded, safe twice): who can see a ticket (22279), the departments it was widened to (22285), the member it is about and
        // the staff login that made it (22313). The setting defaults to restricted, so a row any path writes without it fails closed. Once, when the column
        // is first added, every ticket that doesn't involve a member is set to staff (data_reason: tickets made before the setting; a member's channel or a
        // member's requester account stays restricted).
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'visibility'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) {
            self::addOnly($pdo, "ALTER TABLE support_tickets ADD COLUMN visibility VARCHAR(10) NOT NULL DEFAULT 'restricted'");
            $pdo->exec("UPDATE support_tickets SET visibility = 'staff' WHERE visibility = 'restricted' AND channel NOT IN ('" . implode("', '", self::MEMBER_CHANNELS) . "') AND COALESCE(sender_uid, 0) < 1 AND category NOT IN ('" . implode("', '", self::PRIVATE_CATEGORIES) . "')");
        }
        // #2563 (design #2487 B15; R34, add-only, guarded, safe twice): the ticket's title as a person set it with the pencil; NULL: none set, and
        // shortTitle() reads the subject's first sentence as before. No row is changed when it is added (no data_reason needed).
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'title'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tickets ADD COLUMN title VARCHAR(255) NULL');
        foreach (['visibility_also' => "VARCHAR(120) NOT NULL DEFAULT ''", 'about_uid' => 'INT NULL', 'made_by_uid' => 'INT NULL'] as $col => $def) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = ?"); $q->execute([$col]);
            if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tickets ADD COLUMN ' . $col . ' ' . $def);
        }
        $q = $pdo->prepare("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tasks' AND COLUMN_NAME = 'status'"); $q->execute();
        $len = $q->fetchColumn();
        if ($len !== false && (int) $len < 12) $pdo->exec("ALTER TABLE support_tasks MODIFY COLUMN status VARCHAR(12) NOT NULL DEFAULT 'Queued'");
        // #2263 A2: the true states. The column's default is Queued, and rows written before A2 move once (safe twice: only old values match;
        // data_reason in the release). A Working row with a call never confirmed its start: Queued, its reason says so (the lost-call timeout runs it).
        $q = $pdo->prepare("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tasks' AND COLUMN_NAME = 'status'"); $q->execute();
        if (trim((string) $q->fetchColumn(), "'") !== 'Queued') $pdo->exec("ALTER TABLE support_tasks MODIFY COLUMN status VARCHAR(12) NOT NULL DEFAULT 'Queued'");
        if ((int) $pdo->query("SELECT COUNT(*) FROM support_tasks WHERE status IN ('Open', 'Working', 'Blocked')")->fetchColumn() > 0) {
            $pdo->exec("UPDATE support_tasks SET next_step = LEFT(CONCAT('Queued: sent to its session (call ', call_id, ') before A2; its start was never confirmed'), 400) WHERE status = 'Working' AND call_id LIKE 'st-%'");
            foreach (self::TASK_STATUS_WAS as $was => $now) $pdo->prepare('UPDATE support_tasks SET status = ? WHERE status = ?')->execute([$now, $was]);
        }
        // sm-queue-six-tickets (#407 move 4747 §1; R34, add-only, guarded, safe twice): the moment a ticket took one of SupportRun::RUN_CAP's places;
        // NULL: it holds none. Then §8's one-time step (placeStep), keyed on its marker, not on the column.
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'run_place'"); $q->execute();
        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tickets ADD COLUMN run_place DATETIME NULL');
        self::placeStep($pdo);
    }

    /** sm-queue-six-tickets (#407 move 4747 §8): the site_release_settings row that says today's state was moved to ticket-held places (UTC time and counts). */
    public const PLACE_S8_KEY = 'support_run_place_s8';
    /** Tests only: called inside §8's transaction before its writes (a throw there leaves no marker, so the next request runs it). Nothing on the live site. */
    public static $placeSeam = null;
    /** The last error the place step's own ticket could not be opened with (failure-no-ticket's fallback; read by tests). */
    public static string $lastError = '';
    /** True while the place step's failure opens its ticket. */
    private static $placing = false;

    /**
     * sm-queue-six-tickets (#407 move 4747 §8; data_reason: "tickets worked before the ticket-held place (#407 move 4747 §8)"): once, while
     * site_release_settings has no PLACE_S8_KEY row, in one transaction: each open ticket with a task at work today (SupportRun::inFlight's terms)
     * holds a place from that task's start (all keep theirs, even past RUN_CAP: no run is killed, and nothing more is granted until below it); every
     * other paid task of a ticket with no place, ready to start, waits in line (PLACE); then the marker. Safe twice: the marker, run_place IS NULL
     * and the next_step guards. A failure leaves no marker (the next request runs it) and never breaks the request.
     */
    private static function placeStep(PDO $pdo): void
    {
        if (self::$placing) return;   // its failure's ticket (SupportIntake::receive → ensure → here) never runs the step again inside itself
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $q = $pdo->prepare('SELECT COUNT(*) FROM site_release_settings WHERE k = ?'); $q->execute([self::PLACE_S8_KEY]);
            if ((int) $q->fetchColumn() > 0) return;
        } catch (Throwable $x) { error_log('support place step: ' . $x->getMessage());   // failure-no-ticket: one keyed ticket, a repeat counts on it
            self::$placing = true; try { require_once __DIR__ . '/SupportIntake.php'; if (isset((SupportIntake::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', ['id' => 'support-run-place-s8', 'what' => 'The support queue\'s one-time step to ticket-held places failed (reading its marker)', 'detail' => mb_substr($x->getMessage(), 0, 300) . '. Next: the session manager reads the error (support place step) and fixes its cause (support #644, move 4747 §8); until then the marker is not written, the step runs again on the next request (a repeat counts on this ticket, keyed support-run-place-s8), and the 6 places count only tickets already holding one.', 'component' => 'support-queue'], $pdo); }
            catch (Throwable $y) { self::$lastError = $y->getMessage(); } finally { self::$placing = false; }
            return; }
        require_once __DIR__ . '/SupportRun.php';
        $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            if (self::$placeSeam !== null) (self::$placeSeam)($pdo);
            $sent = $pdo->quote(SupportRun::SENT . '%');
            $open = "k.run_place IS NULL AND k.merged_into IS NULL AND k.status NOT IN ('Pending', 'Escalated', 'Resolved', 'Closed') AND NOT (k.category = 'Alert' AND k.channel = 'System')";
            $held = $pdo->exec("UPDATE support_tickets k JOIN (SELECT t.ticket_id, MIN(t.at) AS a FROM support_tasks t WHERE t.call_id <> ''"
                . " AND ((t.call_id NOT LIKE 'rel-st%' AND (t.status = 'Running' OR (t.status = 'Queued' AND t.next_step LIKE " . $sent . "))) OR (t.call_id LIKE 'rel-st%' AND t.status = 'Queued'))"
                . " GROUP BY t.ticket_id) f ON f.ticket_id = k.id SET k.run_place = f.a WHERE " . $open);
            $acts = "'" . implode("', '", array_merge(SupportRun::SESSION_ACTIONS, ['build'])) . "'";
            $line = mb_substr(SupportRun::PLACE . ': ' . SupportRun::RUN_CAP . ' tickets are worked at once, each start to finish; it starts by itself, in the queue\'s order, as soon as a place is free (support #407, move 4747 §8).', 0, 400);
            $q = $pdo->prepare("UPDATE support_tasks t JOIN support_tickets k ON k.id = t.ticket_id SET t.next_step = ? WHERE " . $open . " AND k.visibility = 'staff'"
                . " AND t.status = 'Queued' AND t.call_id = '' AND t.action IN (" . $acts . ")"
                . " AND t.next_step NOT LIKE 'waiting for %' AND t.next_step NOT LIKE 'after %' AND t.next_step NOT LIKE " . $pdo->quote(SupportRun::AI_HELD . '%') . " AND t.next_step NOT LIKE " . $pdo->quote(SupportRun::PLACE . '%')
                . " AND NOT (t.action = 'diagnose' AND (t.task LIKE 'ADR check%' OR t.task LIKE 'ADR and duplicate check%' OR (t.task LIKE 'Confirm category%' AND (t.task NOT LIKE '%needs mapping%' OR k.legacy_task_id > 0))))");
            $q->execute([$line]); $lined = $q->rowCount();
            $pdo->prepare('INSERT IGNORE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([self::PLACE_S8_KEY, (string) json_encode(['at' => gmdate('Y-m-d H:i:s') . ' UTC', 'held' => (int) $held, 'in_line' => $lined])]);
            if ($own) $pdo->commit();
        } catch (Throwable $x) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); error_log('support place step: ' . $x->getMessage());   // failure-no-ticket: one keyed ticket, a repeat counts on it
            self::$placing = true; try { require_once __DIR__ . '/SupportIntake.php'; if (isset((SupportIntake::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', ['id' => 'support-run-place-s8', 'what' => 'The support queue\'s one-time step to ticket-held places failed (moving today\'s work)', 'detail' => mb_substr($x->getMessage(), 0, 300) . '. Next: the session manager reads the error (support place step) and fixes its cause (support #644, move 4747 §8); until then the marker is not written, the step runs again on the next request (a repeat counts on this ticket, keyed support-run-place-s8), and the 6 places count only tickets already holding one.', 'component' => 'support-queue'], $pdo); }
            catch (Throwable $y) { self::$lastError = $y->getMessage(); } finally { self::$placing = false; }
        }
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

    // ---- #2525 (support queue release 1): who can see a ticket (the CTO's Tier IV 22279, 22285, 22313; design #2487 v5, approved 22429) ----
    /** The channels that are a member's own: a ticket from one is about a member, so it is restricted from its first save. */
    public const MEMBER_CHANNELS = ['Customer', 'Business'];
    /** The channels a staff login or the Founder writes from: a requester account there is staff, not a member. */
    private const STAFF_CHANNELS = ['Founder', 'Staff', 'Agent', 'System', 'Audit'];
    /** The categories that are about a member's own account or money: restricted by category, whoever sent them (the privacy guard, 22519 (8)). */
    public const PRIVATE_CATEGORIES = ['Account', 'Billing'];
    public const PRIVATE_LINE = 'This ticket is private to the people working on it. Ask the Project Manager if you need it.';
    public const MAKER_LINE = 'You can see what you sent. The rest of this ticket is private to the people working on it.';
    /** Test seam: the signed-in login as viewer() gives it; null reads Access. */
    public static ?array $viewerTest = null;

    /**
     * What code sets a new ticket's visibility to, from its intake (22279 (1): never typed): 'restricted' when it involves a member (a member's channel,
     * a member's requester account, or it names a member: about_uid, about_member), else 'staff'.
     */
    public static function visibilityFor(array $in): string
    {
        $ch = (string) ($in['channel'] ?? '');
        if (in_array($ch, self::MEMBER_CHANNELS, true) || (int) ($in['about_uid'] ?? 0) > 0 || !empty($in['about_member']) || !empty($in['sensitive']) || in_array((string) ($in['category'] ?? ''), self::PRIVATE_CATEGORIES, true)) return 'restricted';   // sensitive: the intake door's privacy check found something (0184 submission step 2, move 22451)
        if ((int) ($in['sender_uid'] ?? 0) > 0 && !in_array($ch, self::STAFF_CHANNELS, true)) return 'restricted';
        return 'staff';
    }

    /** Is the stored setting there (fix a)? A member's ticket is refused until it is, so nothing about a member is ever saved without it. */
    public static function visibilityReady(PDO $pdo): bool
    {
        try {
            $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME IN ('visibility', 'visibility_also', 'about_uid', 'made_by_uid')");
            $q->execute(); return (int) $q->fetchColumn() === 4;
        } catch (Throwable $x) { return false; }
    }

    /** The signed-in login, as the visibility rules read it: ['uid', 'founder', 'pm', 'names' (role, title and name, lower case), 'dept', 'level']. No staff login: nobody. */
    public static function viewer(): array
    {
        if (self::$viewerTest !== null) return self::$viewerTest + ['uid' => 0, 'founder' => false, 'pm' => false, 'names' => [], 'dept' => '', 'level' => ''];
        $v = ['uid' => 0, 'founder' => false, 'pm' => false, 'names' => [], 'dept' => '', 'level' => ''];
        if (!class_exists('Access') || !method_exists('Access', 'staff')) return $v;
        try { $s = Access::staff(); } catch (Throwable $x) { return $v; }
        if ($s === null || ($s['status'] ?? '') !== 'active') return $v;   // no staff login (or an ended one) reads nothing restricted: it fails closed
        $v['uid'] = (int) ($s['user_id'] ?? 0);
        $v['founder'] = Access::isFounder();   // Jason's own login; never the test Founder (Workspaces reads it as an Executive)
        $v['pm'] = (bool) preg_match('/project[ _-]?manager/i', (string) ($s['role'] ?? '') . ' ' . (string) ($s['title'] ?? ''));   // the same reading as SupportRun::tierWhy
        foreach (['role', 'title', 'name'] as $k) { $n = self::who1((string) ($s[$k] ?? '')); if ($n !== '') $v['names'][] = $n; }
        $v['names'] = array_values(array_unique($v['names']));
        if (method_exists('Access', 'who')) [$v['level'], $v['dept']] = Access::who();   // a stand-in Access without who() reads no department (fails closed)
        return $v;
    }

    /** A role or name, compared: lower case, one space, no leading "the". */
    private static function who1(string $s): string { return (string) preg_replace('/^the /', '', mb_strtolower(self::one($s))); }

    /** The access rule naming who reads a restricted ticket of this category in full (22279 (2)), and its default: Permissions keeps any change. */
    // Account → Service (the CTO, by message 2026-12-25). Billing → Finance (the CTO's 22510 and the CFO's 22517), now that release 1b (#2543) builds
    // the CFO's conditions 1 (a typed card number is masked before it is stored: maskCards) and 3 (every full read logged for the CFO and the Founder: logRead).
    public const READ_DEFAULTS = ['Account' => ['min' => 'staff', 'depts' => ['svc']], 'Billing' => ['min' => 'staff', 'depts' => ['fin']]];
    public static function readRule(string $category): array
    {
        $def = self::READ_DEFAULTS[$category] ?? ['min' => 'founder', 'depts' => []];   // no department named: only the working roles, the PM and the Founder
        return class_exists('Access') && method_exists('Access', 'rule') ? Access::rule('support.read.' . $category, $def) : $def;
    }

    /** The Permissions rows (22279 (2): a later change is a cited Permissions change, never a code edit by itself). */
    public static function permRows(): array
    {
        $o = [];
        foreach (self::CATEGORIES as $c) $o[] = ['support.read.' . $c, 'Read a private support ticket of category ' . $c . ' in full (its department only: an Executive outside it isn\'t let past; the people working on it, the Project Manager and the Founder always read it)', self::READ_DEFAULTS[$c] ?? ['min' => 'founder', 'depts' => []], 'dashboard'];
        $o[] = ['support.visibility', 'Let more people see a private support ticket (the Project Manager or the Founder only, whatever this says)', ['min' => 'staff', 'depts' => []], 'dashboard'];
        return $o;
    }

    /** Does this login read the restricted ticket in full? $tasks: its tasks' agents (read when null). */
    private static function readsInFull(PDO $pdo, array $t, array $v, ?array $agents = null): bool
    {
        if (!empty($v['founder']) || !empty($v['pm'])) return true;
        $names = (array) ($v['names'] ?? []);
        if ($names && in_array(self::who1((string) ($t['assigned'] ?? '')), $names, true)) return true;   // its owner
        if ($agents === null) {
            $q = $pdo->prepare("SELECT agent FROM support_tasks WHERE ticket_id = ? AND status <> 'Withdrawn'"); $q->execute([(int) $t['id']]);
            $agents = $q->fetchAll(PDO::FETCH_COLUMN);
        }
        foreach ($agents as $a) if ($names && in_array(self::who1((string) $a), $names, true)) return true;   // a role holding one of its tasks
        $dept = (string) ($v['dept'] ?? '');
        if ($dept === '') return false;
        if (in_array($dept, array_filter(explode(',', (string) ($t['visibility_also'] ?? ''))), true)) return true;   // widened to this department
        // the role named for its category (matched strictly: an Executive outside that department is not let past, as Access::can() would)
        $r = self::readRule((string) ($t['category'] ?? ''));
        $rank = class_exists('Access') ? (Access::RANK[(string) ($v['level'] ?? '')] ?? 0) : 0;
        return $r['depts'] && in_array($dept, (array) $r['depts'], true) && $rank >= (class_exists('Access') ? (Access::RANK[(string) ($r['min'] ?? 'staff')] ?? 2) : 2);
    }

    /** What this login sees of the ticket: 'full', 'maker' (what they sent: 22313) or 'outside' (its number, status, owner and the sentence). */
    public static function access(PDO $pdo, array $t, ?array $viewer = null): string
    {
        if ((string) ($t['visibility'] ?? 'restricted') === 'staff') return 'full';   // a row without the setting fails closed
        $v = $viewer ?? self::viewer();
        if (self::readsInFull($pdo, $t, $v)) return 'full';
        if ((int) ($t['made_by_uid'] ?? 0) > 0 && (int) $t['made_by_uid'] === (int) ($v['uid'] ?? 0)) return 'maker';
        return 'outside';
    }

    /** The restricted tickets this login reads in full. */
    public static function readableIds(PDO $pdo, ?array $viewer = null): array
    {
        self::ensure($pdo);
        $v = $viewer ?? self::viewer(); $ids = [];
        $rows = $pdo->query("SELECT id, assigned, category, visibility, visibility_also FROM support_tickets WHERE visibility <> 'staff'")->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return [];
        if (!empty($v['founder']) || !empty($v['pm'])) return array_map(fn ($r) => (int) $r['id'], $rows);
        $ag = [];
        foreach ($pdo->query("SELECT k.ticket_id, k.agent FROM support_tasks k JOIN support_tickets t ON t.id = k.ticket_id WHERE t.visibility <> 'staff' AND k.status <> 'Withdrawn'")->fetchAll(PDO::FETCH_ASSOC) as $k) $ag[(int) $k['ticket_id']][] = $k['agent'];
        foreach ($rows as $r) if (self::readsInFull($pdo, $r, $v, $ag[(int) $r['id']] ?? [])) $ids[] = (int) $r['id'];
        return $ids;
    }

    /** SQL, true for a row this login can't read in full ($alias: 't.' or ''). Ids are integers from readableIds. */
    public static function hiddenSql(PDO $pdo, ?array $viewer = null, string $alias = ''): string
    {
        $a = preg_match('/^[a-z_]+\.$/', $alias) ? $alias : '';
        $ids = array_map('intval', self::readableIds($pdo, $viewer));
        return '(' . $a . "visibility <> 'staff'" . ($ids ? ' AND ' . $a . 'id NOT IN (' . implode(',', $ids) . ')' : '') . ')';
    }

    /** The ticket as staff outside it see it: its number, status and owner; every other field blank. */
    public static function masked(array $t): array
    {
        $m = [];
        foreach ($t as $k => $x) $m[$k] = is_int($x) ? 0 : (is_array($x) ? [] : ($x === null ? null : ''));
        foreach (['id', 'ticket_no', 'status', 'assigned', 'merged_into', 'visibility'] as $k) if (array_key_exists($k, $t)) $m[$k] = $t[$k];
        $m['priority'] = 4; $m['tier'] = 1; $m['last'] = null; $m['private'] = 1;
        return $m;
    }

    /** A Control-log or other log line for the ticket: 'Support ticket <no> <words>'; $more (a subject, a value) only when the ticket is open to staff (fix b). */
    public static function logName(array $t, string $words, string $more = ''): string
    {
        return 'Support ticket ' . (string) ($t['ticket_no'] ?? '#' . (int) ($t['id'] ?? 0)) . ($words !== '' ? ' ' . $words : '') . ($more !== '' && (string) ($t['visibility'] ?? 'restricted') === 'staff' ? $more : '');
    }

    /**
     * Words that leave the ticket for the Control board, an alarm, a No-go line or a system ticket (22519 (7), the logName rule): $words when the ticket is
     * open to staff; for a restricted one, its number and $plain only (what kind of stop, never the ticket's words or a message quoting them).
     */
    public static function outWords(?array $t, string $words, string $plain): string
    {
        if (!$t || (string) ($t['visibility'] ?? 'restricted') === 'staff') return $words;
        return 'Support ticket ' . (string) ($t['ticket_no'] ?? '#' . (int) ($t['id'] ?? 0)) . ': ' . $plain . ' (the details are on the ticket, which is private)';
    }

    /** Who can see it, in one line for Details: "all staff", "the people working on it", "the people working on it, and Billing". */
    public static function seeLine(array $t): string
    {
        if ((string) ($t['visibility'] ?? 'restricted') === 'staff') return 'all staff';
        $names = class_exists('Access') ? Access::DEPT_NAMES : [];
        $also = array_map(fn ($d) => $names[$d] ?? $d, array_values(array_filter(explode(',', (string) ($t['visibility_also'] ?? '')))));
        $own = array_map(fn ($d) => ($names[$d] ?? $d) . ' (reads ' . (string) $t['category'] . ')', (array) (self::readRule((string) ($t['category'] ?? ''))['depts'] ?? []));   // #2543: the category's own reader, so the line tells the truth
        $all = array_merge($own, array_values(array_diff($also, array_map(fn ($d) => $names[$d] ?? $d, (array) (self::readRule((string) ($t['category'] ?? ''))['depts'] ?? [])))));
        return 'the people working on it' . ($all ? (count($all) === 1 ? ', and ' . $all[0] : ', ' . implode(', ', array_slice($all, 0, -1)) . ', and ' . end($all)) : '');
    }

    /** Code's own narrowing (22279 (1)): a ticket that now involves a member becomes restricted, with its thread line and Undo-able only by the PM or the Founder (a widening). */
    public static function narrowByCode(PDO $pdo, array $t, string $tz = ''): bool
    {
        if ((string) ($t['visibility'] ?? 'restricted') !== 'staff' || self::visibilityFor($t) !== 'restricted') return false;
        $pdo->prepare("UPDATE support_tickets SET visibility = 'restricted', visibility_also = '' WHERE id = ? AND visibility = 'staff'")->execute([(int) $t['id']]);
        $u = ['type' => 'set_field', 'field' => 'visibility', 'old' => 'staff', 'new' => 'restricted'];
        $pdo->prepare('INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body, undo_data) VALUES (?, ?, ?, \'action\', \'the system\', ?, ?)')
            ->execute([(int) $t['id'], self::now(), self::tz($tz), 'Who can see it: "all staff" to "the people working on it". Reason: it now involves a member (set by code).', json_encode($u)]);
        self::publishPrivate($pdo);
        return true;
    }

    /**
     * A merge carries restricted into the kept ticket (22519 (2)): kept open to staff and the merged one restricted, the kept one becomes restricted with the
     * merged one's departments; both restricted, it keeps only the departments both name. Only ever narrows; a thread line with Undo (a widening: PM or Founder).
     */
    private static function carryRestricted(PDO $pdo, array $o, array $n, string $tz = ''): void
    {
        if ((string) ($o['visibility'] ?? 'restricted') === 'staff') return;
        $ov = array_filter(explode(',', (string) ($o['visibility_also'] ?? '')));
        $nv = (string) ($n['visibility'] ?? 'restricted');
        $also = $nv === 'staff' ? $ov : array_values(array_intersect(array_filter(explode(',', (string) ($n['visibility_also'] ?? ''))), $ov));
        sort($also); $also = implode(',', $also);
        $old = $nv === 'staff' ? 'staff' : 'restricted' . ((string) ($n['visibility_also'] ?? '') !== '' ? '+' . $n['visibility_also'] : '');
        $newv = 'restricted' . ($also !== '' ? '+' . $also : '');
        if ($old === $newv) return;
        $pdo->prepare("UPDATE support_tickets SET visibility = 'restricted', visibility_also = ? WHERE id = ?")->execute([$also, (int) $n['id']]);
        $u = ['type' => 'set_field', 'field' => 'visibility', 'old' => $old, 'new' => $newv];
        $pdo->prepare('INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body, undo_data) VALUES (?, ?, ?, \'action\', \'the system\', ?, ?)')
            ->execute([(int) $n['id'], self::now(), self::tz($tz), 'Who can see it: narrowed, because a private ticket was merged into it (set by code).', json_encode($u)]);
        if (!$pdo->inTransaction()) self::publishPrivate($pdo);   // inside merge's transaction: merge publishes after its commit
    }

    /** Test seam: what publishPrivate would write (the test reads it; no GitHub call). */
    public static ?string $privateTest = null;

    /**
     * The list of private tickets in the public repo (22519 (6)): releases/support-private.json, their ids and session keys only, so support_move.py
     * refuses a session's words on one before they are committed. Written when the set changes (DocsRepo skips an unchanged file). Never throws.
     */
    public static function publishPrivate(PDO $pdo): void
    {
        try {
            $ids = []; $keys = [];
            foreach ($pdo->query("SELECT id, intake_key FROM support_tickets WHERE visibility <> 'staff' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ids[] = (int) $r['id'];
                if (preg_match('/^session:([A-Za-z0-9._\-]{1,80})$/', (string) ($r['intake_key'] ?? ''), $m)) $keys[] = $m[1];
            }
            $text = json_encode(['note' => 'Private support tickets (#2525): support_move.py takes their number, kind and outcome only; their words stay on the site.', 'tickets' => $ids, 'keys' => $keys], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            if (self::$privateTest !== null || (PHP_SAPI === 'cli' && getenv('TV_TEST'))) { self::$privateTest = $text; return; }
            if (!is_file(__DIR__ . '/DocsRepo.php')) return;
            require_once __DIR__ . '/DocsRepo.php';
            if (!method_exists('DocsRepo', 'saveSupportPrivate')) return;
            $r = DocsRepo::saveSupportPrivate($text, 'Support queue: the private tickets\' numbers (' . count($ids) . ')');
            if (empty($r['ok'])) self::stopped($pdo, 'The private tickets\' list was not written to the repository: ' . mb_substr((string) ($r['error'] ?? ''), 0, 160), 'it is written again on the next change or support move');
        } catch (Throwable $x) { self::stopped($pdo, 'The private tickets\' list was not written: ' . mb_substr($x->getMessage(), 0, 160), 'it is written again on the next change or support move'); }
    }

    /** Test seam: what publishNumbers would write (the test reads it; no GitHub call). */
    public static ?string $numbersTest = null;

    /**
     * Pure (support key sm-key-number, move 577): the support tickets' numbers for the public repo, releases/support-numbers.json: each ticket's
     * id, its TRV number, its status and, for a session's ticket, its key, never a word of it. support_gates.read_main reads it, so a key a
     * session opened with support_move.py new resolves to its number on main (find --key, the gates, ticket.py, send.py) without anyone copying it.
     */
    public static function numbersText(array $rows): string
    {
        $t = [];
        foreach ($rows as $r) {
            $x = ['id' => (int) $r['id'], 'no' => (string) ($r['ticket_no'] ?? ''), 'status' => (string) ($r['status'] ?? '')];
            if (preg_match('/^session:([A-Za-z0-9._\-]{1,120})$/', (string) ($r['intake_key'] ?? ''), $m)) $x['key'] = $m[1];
            if ((int) ($r['merged_into'] ?? 0) > 0) $x['merged_into'] = (int) $r['merged_into'];
            $t[] = $x;
        }
        usort($t, fn ($a, $b) => $a['id'] <=> $b['id']);
        return json_encode(['note' => 'Support tickets\' numbers (support key sm-key-number): id, TRV number, status and a session ticket\'s key, written by the site after each support move; no words.', 'tickets' => $t], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /** Writes releases/support-numbers.json to main (DocsRepo skips an unchanged file). Never throws; a failed write is said where publishPrivate's is. */
    public static function publishNumbers(PDO $pdo): void
    {
        try {
            $text = self::numbersText($pdo->query('SELECT id, ticket_no, status, intake_key, merged_into FROM support_tickets ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            if (self::$numbersTest !== null || (PHP_SAPI === 'cli' && getenv('TV_TEST'))) { self::$numbersTest = $text; return; }
            if (!is_file(__DIR__ . '/DocsRepo.php')) return;
            require_once __DIR__ . '/DocsRepo.php';
            if (!method_exists('DocsRepo', 'saveSupportNumbers')) return;
            $r = DocsRepo::saveSupportNumbers($text, 'Support queue: the tickets\' numbers and keys');
            if (empty($r['ok'])) self::stopped($pdo, 'The support tickets\' numbers were not written to the repository: ' . mb_substr((string) ($r['error'] ?? ''), 0, 160), 'they are written again after the next support move');
        } catch (Throwable $x) { self::stopped($pdo, 'The support tickets\' numbers were not written: ' . mb_substr($x->getMessage(), 0, 160), 'they are written again after the next support move'); }
    }

    /** Staff outside a restricted ticket ask the Project Manager for it: one line on its thread and the Control log, its number only (no words of theirs). */
    public static function askToSee(PDO $pdo, array $t, string $who, string $tz = ''): string
    {
        self::line($pdo, (int) $t['id'], 'action', $who, 'Asked the Project Manager to see this ticket.', '', '', $tz);
        ControlLog::add($pdo, 'control', '', self::logName($t, '· ' . mb_substr($who, 0, 80) . ' asked the Project Manager to see it'), $who, '', $tz);
        return 'Sent to the Project Manager.';
    }

    /**
     * A visibility value, its order (0 restricted … 2 staff) and the departments it adds: 'staff', 'restricted' or 'restricted+fin,svc'. Narrowing is
     * any change that takes nobody new in; widening any that does (22285).
     */
    public static function parseVisibility(string $v): ?array
    {
        $v = trim($v);
        if ($v === 'staff') return ['staff', ''];
        if (!preg_match('/^restricted(?:\+([a-z]{2,4}(?:,[a-z]{2,4})*))?$/', $v, $m)) return null;
        $d = array_values(array_unique(array_filter(explode(',', $m[1] ?? ''))));
        $known = class_exists('Access') ? array_keys(Access::DEPT_NAMES) : $d;
        foreach ($d as $x) if (!in_array($x, $known, true)) return null;
        sort($d); return ['restricted', implode(',', $d)];
    }
    public static function widens(array $from, array $to): bool
    {
        if ($to[0] === 'staff') return $from[0] !== 'staff';
        if ($from[0] === 'staff') return false;
        return (bool) array_diff(array_filter(explode(',', $to[1])), array_filter(explode(',', $from[1])));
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
        $subject = mb_substr(self::maskCards(self::one((string) ($in['subject'] ?? ''))), 0, 255); if ($subject === '') throw new RuntimeException('Say what the ticket is about.');
        $request = self::maskCards(trim((string) ($in['request'] ?? ''))); if ($request === '') throw new RuntimeException('Say what happened: the request as received.');
        $pri = (int) ($in['priority'] ?? 4); if (!isset(self::PRIORITIES[$pri])) throw new RuntimeException('Priority is 1 (Critical) to 4 (Routine).');
        $tier = (int) ($in['tier'] ?? 1); if (!isset(self::TIERS[$tier])) throw new RuntimeException('Tier is I to V.');
        $vis = self::visibilityFor($in);   // #2525: code sets it, never the caller (22279 (1))
        if ($vis === 'restricted' && !self::visibilityReady($pdo)) throw new RuntimeException('A ticket about a member can\'t be saved until its privacy setting exists. Nothing was saved; tell the Project Manager.');
        $t = time(); $day = gmdate('Ymd', $t);
        $due = gmdate('Y-m-d 23:59:59', $t + self::DUE_DAYS[$pri] * 86400);
        $pdo->beginTransaction();
        try {
            $no = self::nextNo($pdo, $day);
            $pdo->prepare('INSERT INTO support_tickets (ticket_no, at, tz, channel, category, area, subject, request, sent_by, sender_uid, priority, tier, status, status_at, due_at, legacy_task_id, visibility, about_uid, made_by_uid)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'Incoming\', ?, ?, ?, ?, ?, ?)')
                ->execute([$no, self::now(), self::tz($tz), $channel, $cat, $area, $subject, $request, mb_substr(self::one((string) ($in['sent_by'] ?? '')), 0, 120),
                    isset($in['sender_uid']) ? (int) $in['sender_uid'] : null, $pri, $tier, self::now(), $due, isset($in['legacy_task_id']) && (int) $in['legacy_task_id'] > 0 ? (int) $in['legacy_task_id'] : null,
                    $vis, (int) ($in['about_uid'] ?? 0) > 0 ? (int) $in['about_uid'] : null, (int) ($in['made_by_uid'] ?? 0) > 0 ? (int) $in['made_by_uid'] : null]);
            $id = (int) $pdo->lastInsertId();
            // a ticket that comes through SupportIntake keeps its source's own record as the first thread line (r5a)
            if (is_array($in['first'] ?? null) && trim((string) ($in['first']['body'] ?? '')) !== '') self::line($pdo, $id, mb_substr((string) ($in['first']['kind'] ?? 'import'), 0, 10), $who, (string) $in['first']['body'], '', '', $tz, null, '', (string) ($in['first']['evidence'] ?? ''));
            self::line($pdo, $id, 'status', $who, 'Received: ' . $channel . ', ' . $cat . ', ' . $area . ', ' . self::badge($pri, $tier)['label'], '', 'Incoming', $tz);
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        ControlLog::add($pdo, 'control', '', self::logName(['ticket_no' => $no, 'visibility' => $vis], 'received', ': ' . $subject), $who, '', $tz);   // #2525 fix b: a restricted ticket by its number only
        if ($vis !== 'staff') self::publishPrivate($pdo);   // 22519 (6): support_move.py knows it is private before any session writes to it
        return $id;
    }

    /** The list's sort keys (the page's column headers) and what each orders by; the badge sorts Critical first, then the highest tier (0184 §1). */
    private const SORTS = ['badge' => 'priority %d, tier %r, due_at %d, id %d', 'ticket' => 'ticket_no %d', 'subject' => 'subject %d', 'category' => 'category %d, id %d',
        'assigned' => 'assigned %d, id %d', 'status' => 'FIELD(status, \'Incoming\', \'Diagnosing\', \'Evaluating\', \'Resolving\', \'Escalated\', \'Pending\', \'Verifying\', \'Resolved\', \'Closed\') %d, id %d',
        'date' => 'at %d, id %d', 'due' => 'due_at %d, id %d'];

    /** A sort key's ORDER BY. %r: the tier runs the other way (highest first when the badge sorts up). */
    private static function orderBy(string $key, string $dir): string { return str_replace(['%r', '%d'], [$dir === 'ASC' ? 'DESC' : 'ASC', $dir], self::SORTS[$key]); }

    /**
     * #2570: the one order of the queue's lists (listByStatus, listPage, nextInOrder; #2526's ADR condition 5). $hid: hiddenSql for the login reading
     * (already in brackets), '' for the system's own order. A private row runs last, whichever way a column sorts (move 22386), and among themselves by
     * ticket number alone, so no hidden field orders them (the CTO, #2526); the rest by the chosen key ($key a key of SORTS, else the badge: Critical
     * first, then the highest tier, then due, then oldest; 0184 §1, 0183 §3).
     */
    public static function listOrder(string $key = 'badge', string $dir = 'ASC', string $hid = ''): string
    {
        $o = self::orderBy(isset(self::SORTS[$key]) ? $key : 'badge', $dir === 'DESC' ? 'DESC' : 'ASC');
        return $hid === '' ? $o : "$hid ASC, CASE WHEN $hid THEN ticket_no ELSE '' END ASC, $o";
    }

    /**
     * #2426: the next ticket in the queue's order: the list's own default sort (0184 §1: Critical first, then highest tier; then due date, then oldest,
     * 0183 §3), the first that is open and not Pending (nothing on a Pending ticket can run; the CTO, move 21699). Null when there is none.
     */
    public static function nextInOrder(PDO $pdo, array $skip = []): ?array   // #2532: $skip, the current work's list (SupportRun::advance)
    {
        require_once __DIR__ . '/SupportIntake.php';   // #2530 (the PM's condition 6): a test ticket never takes the queue's turn
        $r = $pdo->query("SELECT * FROM support_tickets WHERE merged_into IS NULL AND status NOT IN ('Resolved', 'Closed', 'Pending')" . (SupportIntake::hasTest($pdo) ? ' AND is_test = 0' : '') . ($skip ? ' AND id NOT IN (' . implode(',', array_map('intval', $skip)) . ')' : '') . " ORDER BY " . self::listOrder() . ' LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    private static bool $passing = false;
    /**
     * #2426: pass the queue's turn on if it has ended (SupportRun::advance) and start the ticket that got it: it is read again as a release's Live
     * event does (derive, its next Verify, its Unread items) and, with $start, its ready tasks are sent now (R38; the clock's own sweep does it there). A
     * ticket that finishes while it is being started passes the turn on in the same call, a few times at most; the clock takes the rest. Returns the
     * tickets that got the turn. Never throws: a failure is a recorded No-go and the clock tries again.
     */
    public static function passTurn(PDO $pdo, bool $start = true): array
    {
        if (self::$passing) return [];
        self::$passing = true; $got = [];
        try {
            require_once __DIR__ . '/SupportRun.php';
            for ($i = 0; $i < 5 && ($id = SupportRun::advance($pdo)) > 0; $i++) {
                $got[] = $id; $why = 'it has the queue\'s turn';
                self::derive($pdo, $id, 'the system');
                SupportRun::nextVerify($pdo, $id, 'the system', $why);
                SupportRun::unreadTasks($pdo, $id, 'the system');
                if ($start) SupportRun::startReady($pdo, $id);   // its own only: the lost-call, retry and watchdog reads stay the clock's, one process
            }
        } catch (Throwable $x) { self::stopped($pdo, 'Passing the support queue\'s turn on stopped: ' . mb_substr($x->getMessage(), 0, 160), 'the clock tries again within 5 minutes'); }
        finally { self::$passing = false; }
        return $got;
    }

    /**
     * One page of the queue for the list. $f: status ('open' = every status but Resolved and Closed, the default; 'all'; or one status), category, priority (1-4),
     * ticket, subject, assigned (contains), date, due (on that day, YYYY-MM-DD), sort (a key of SORTS, default 'badge'), dir ('asc'|'desc'). A merged ticket is not listed (it shows under its keeper). Returns
     * ['rows' => [... + 'last' => its newest thread line], 'total' => matching, 'all' => every listed ticket].
     */
    public static function listPage(PDO $pdo, array $f, int $limit, int $offset): array
    {
        self::ensure($pdo);
        $w = ['merged_into IS NULL']; $a = [];
        $st = (string) ($f['status'] ?? 'open');
        if ($st === 'open') $w[] = "status NOT IN ('Resolved', 'Closed')"; elseif (in_array($st, self::STATUSES, true)) { $w[] = 'status = ?'; $a[] = $st; }   // done means Resolved (Jason, 2026-12-24, #2263 move 20669): a Resolved ticket counts as done, not open
        // #2525 fix d: for staff outside a restricted ticket, search, filters and sorting use only its number, status and owner; hidden words never match
        $hid = self::hiddenSql($pdo, is_array($f['viewer'] ?? null) ? $f['viewer'] : null); $vis = "NOT $hid";
        if (in_array((string) ($f['category'] ?? ''), self::CATEGORIES, true)) { $w[] = "category = ? AND $vis"; $a[] = (string) $f['category']; }
        if (isset(self::PRIORITIES[(int) ($f['priority'] ?? 0)])) { $w[] = "priority = ? AND $vis"; $a[] = (int) $f['priority']; }
        foreach (['ticket' => 'ticket_no', 'subject' => 'subject', 'assigned' => 'assigned'] as $k => $col) { $v = trim((string) ($f[$k] ?? '')); if ($v !== '') { $w[] = "$col LIKE ?" . ($col === 'subject' ? " AND $vis" : ''); $a[] = '%' . addcslashes(mb_substr($v, 0, 80), '%_\\') . '%'; } }   // contains
        foreach (['date' => 'at', 'due' => 'due_at'] as $k => $col) { $v = trim((string) ($f[$k] ?? '')); if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $w[] = "DATE($col) = ? AND $vis"; $a[] = $v; } }   // on that day
        $key = isset(self::SORTS[(string) ($f['sort'] ?? '')]) ? (string) $f['sort'] : 'badge'; $dir = ($f['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $order = self::listOrder($key, $dir, $hid);   // #2570: the one order (listOrder): a private row last, by number alone (#2525, 22386; the CTO)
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
            $open = array_flip(array_map('intval', self::readableIds($pdo, is_array($f['viewer'] ?? null) ? $f['viewer'] : null)));
            foreach ($rows as &$r) { if ((string) ($r['visibility'] ?? 'restricted') !== 'staff' && !isset($open[(int) $r['id']])) $r = self::masked($r); else $r['private'] = 0; } unset($r);   // #2525: the number stands in for the title
        }
        return ['rows' => $rows, 'total' => $total, 'all' => $all, 'private' => count(array_filter($rows, fn ($r) => !empty($r['private'])))];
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
        if ($from === 'Pending' && (string) ($t['pending_kind'] ?? '') === self::FOUNDER_KIND) return [];   // #2445: only his ruling answers it; the page says why
        foreach (self::TRANSITIONS[$from] ?? [] as $ev => $to) if (isset($L[$ev]) && !($ev === 'pend' && $from === 'Escalated')) $o[$ev] = [$L[$ev][0], $to === '=resume' ? $back : $to, $L[$ev][1]];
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
            if (isset($in['subject'])) { $v = mb_substr(self::maskCards(self::one((string) $in['subject'])), 0, 255); if ($v === '') throw new RuntimeException('Say what the ticket is about.'); if ($v !== $r['subject']) { $set['subject'] = $v; $say[] = 'Subject changed'; } }
            if (isset($in['category']) && (string) $in['category'] !== $r['category']) { if (!in_array((string) $in['category'], self::CATEGORIES, true)) throw new RuntimeException('Choose a category from the list.'); $set['category'] = (string) $in['category']; $say[] = 'Category ' . $r['category'] . ' → ' . $in['category']; }
            if (isset($in['area']) && (string) $in['area'] !== $r['area']) { if (!in_array((string) $in['area'], self::areas(), true)) throw new RuntimeException('Choose an area from the list.'); $set['area'] = (string) $in['area']; $say[] = 'Area ' . $r['area'] . ' → ' . $in['area']; }
            if (isset($in['priority']) && (int) $in['priority'] !== (int) $r['priority']) { if (!isset(self::PRIORITIES[(int) $in['priority']])) throw new RuntimeException('Priority is Critical, Urgent, Due or Routine.'); $set['priority'] = (int) $in['priority']; $say[] = 'Priority ' . self::PRIORITIES[(int) $r['priority']] . ' → ' . self::PRIORITIES[(int) $in['priority']]; }
            if ($set) {
                $cols = []; $args = []; foreach ($set as $k => $v) { $cols[] = $k . ' = ?'; $args[] = $v; } $args[] = $id;
                $pdo->prepare('UPDATE support_tickets SET ' . implode(', ', $cols) . ' WHERE id = ?')->execute($args);
                $why = self::one((string) ($in['reason'] ?? ''));   // line() masks a card number in it (#2543)
                self::line($pdo, $id, 'action', $who, implode('; ', $say) . ($why !== '' ? ': ' . $why : ''), '', '', $tz);
                if (isset($set['category'])) self::narrowByCode($pdo, $set + $r, $tz);   // #2525: recomputed on a change of category (22279 (1)); only narrows
            }
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        if ($say) ControlLog::add($pdo, 'control', '', self::logName($r, (string) ($r['visibility'] ?? 'restricted') === 'staff' ? '' : 'fields changed', ': ' . implode('; ', $say)), $who, '', $tz);   // #2525 fix b
        return implode('; ', $say);
    }

    /** One thread line. */
    public static function line(PDO $pdo, int $id, string $kind, string $agent, string $body, string $from = '', string $to = '', string $tz = '', ?int $delivered = null, string $delivery = '', string $evidence = ''): int
    {
        $pdo->prepare('INSERT INTO support_thread (ticket_id, at, tz, kind, agent, body, from_status, to_status, delivered, delivery, evidence) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, self::now(), self::tz($tz), $kind, mb_substr(trim($agent) !== '' ? trim($agent) : 'the system', 0, 80), self::maskCards($body), $from, $to, $delivered, mb_substr($delivery, 0, 255), self::maskCards($evidence)]);   // #2543 (the CFO's condition 1): no card number is stored
        return (int) $pdo->lastInsertId();
    }

    // ---- #2543 (release 1b): the CFO's conditions for Finance reading private Billing tickets (22517) ----
    /** The words that stand in for a card number: its last four only, as a receipt shows it. */
    public const CARD_MASK = '[card ending %s, masked]';
    /**
     * The CFO's condition 1 (22517): no card data is stored in a ticket. A run of 13 to 19 digits (spaces or dashes between them) that passes the Luhn
     * check is a card number, and becomes "[card ending 1234, masked]" before it is saved; other long numbers (an order, a phone) are left as typed.
     */
    public static function maskCards(string $s): string
    {
        if ($s === '' || !preg_match('/\d{4}/', $s)) return $s;
        return (string) preg_replace_callback('/(?<![\d-])(?:\d[ -]?){12,18}\d(?![\d-])/', function ($m) {
            $d = (string) preg_replace('/\D/', '', $m[0]); $n = strlen($d);
            if ($n < 13 || $n > 19) return $m[0];
            $sum = 0; for ($i = 0; $i < $n; $i++) { $x = (int) $d[$n - 1 - $i]; if ($i % 2) { $x *= 2; if ($x > 9) $x -= 9; } $sum += $x; }
            return $sum % 10 === 0 ? sprintf(self::CARD_MASK, substr($d, -4)) : $m[0];
        }, $s);
    }

    /** The full-read log's table (condition 3): one row a read, kept for the CFO and the Founder. Safe twice. */
    private static bool $readsReady = false;
    public static function ensureReads(PDO $pdo): void
    {
        if (self::$readsReady) return;
        $pdo->exec('CREATE TABLE IF NOT EXISTS support_reads (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ticket_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT \'\', uid INT UNSIGNED NOT NULL DEFAULT 0, who VARCHAR(120) NOT NULL DEFAULT \'\', dept VARCHAR(10) NOT NULL DEFAULT \'\', how VARCHAR(20) NOT NULL DEFAULT \'page\', KEY ticket_at (ticket_id, at)) DEFAULT CHARSET=utf8mb4');
        self::$readsReady = true;
    }

    /**
     * The CFO's condition 3 (22517): every full read of a private Billing ticket is logged with who and when. A full read is the ticket's own page drawn
     * in full for a login (the API's acts return no ticket's words; the list shows its subject line only). Returns true when a row was written.
     */
    public static function logRead(PDO $pdo, array $t, string $how = 'page', ?array $viewer = null, string $tz = ''): bool
    {
        if ((string) ($t['category'] ?? '') !== 'Billing' || (string) ($t['visibility'] ?? 'restricted') === 'staff') return false;
        $v = $viewer ?? self::viewer();
        if (self::access($pdo, $t, $v) !== 'full') return false;
        self::ensureReads($pdo);
        $s = null; if ($viewer === null && class_exists('Access') && method_exists('Access', 'staff')) { try { $s = Access::staff(); } catch (Throwable $x) { $s = null; } }
        $who = $s ? trim(self::one((string) ($s['name'] ?? '')) . ((string) ($s['role'] ?? '') !== '' ? ', ' . self::one((string) $s['role']) : ''), ', ') : '';   // as the staff list names them
        if ($who === '') $who = (string) (($v['names'] ?? [])[0] ?? ''); if ($who === '') $who = !empty($v['founder']) ? 'the Founder' : 'staff #' . (int) ($v['uid'] ?? 0);
        $pdo->prepare('INSERT INTO support_reads (ticket_id, at, tz, uid, who, dept, how) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int) $t['id'], self::now(), self::tz($tz), (int) ($v['uid'] ?? 0), mb_substr($who, 0, 120), mb_substr((string) ($v['dept'] ?? ''), 0, 10), mb_substr($how, 0, 20)]);
        return true;
    }

    /** May this login see the full-read log? The Founder and the CFO only (condition 3): the CFO by its role, never a name or title that says it (22826). */
    public static function readsShown(?array $viewer = null): bool
    {
        $v = $viewer ?? self::viewer();
        if (!empty($v['founder'])) return true;
        $role = (string) ($v['role'] ?? '');
        if ($viewer === null && class_exists('Access') && method_exists('Access', 'staff')) { try { $s = Access::staff(); $role = $s && ($s['status'] ?? '') === 'active' ? (string) ($s['role'] ?? '') : ''; } catch (Throwable $x) { $role = ''; } }
        return (bool) preg_match('/^(the )?(cfo|chief financial officer)$/', self::who1($role));
    }

    /**
     * The CTO's Tier 4 (22826) on the CFO's condition 1: a card number stored before maskCards() existed is masked once, in place, before Finance reads
     * Billing tickets. data_reason: "the CFO's condition 1 (22517): no card number is stored in a support ticket; only its last four are kept". Safe twice:
     * a masked value holds no card number, and the pass marks itself done. Its backup row keeps each changed value's sha256, never the value: the value
     * is card data, which condition 1 says is never stored, so this change has no Undo by design. The count goes to the Control log.
     */
    public static function maskStored(PDO $pdo): int
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS support_mask_backup (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tbl VARCHAR(20) NOT NULL, row_id INT UNSIGNED NOT NULL, col VARCHAR(20) NOT NULL, old_sha256 CHAR(64) NOT NULL DEFAULT \'\', at DATETIME NOT NULL, KEY tbl_row (tbl, row_id)) DEFAULT CHARSET=utf8mb4');
        if ((int) $pdo->query("SELECT COUNT(*) FROM support_mask_backup WHERE tbl = '_done'")->fetchColumn() > 0) return 0;
        $re = "'[0-9][0-9 -]{11,}[0-9]'"; $n = 0; $rows = 0;
        $bk = $pdo->prepare('INSERT INTO support_mask_backup (tbl, row_id, col, old_sha256, at) VALUES (?, ?, ?, ?, ?)');
        $tag = ['support_tickets' => 'ticket', 'support_thread' => 'thread', 'support_tasks' => 'task'];
        foreach (['support_tickets' => ['subject', 'request', 'made_subject', 'title'], 'support_thread' => ['body', 'evidence'], 'support_tasks' => ['evidence']] as $tbl => $cols) {   // title: #2563 (planning 23124, Tier 4 23125)   // made_subject (#2530, CTO 22892/22933) and task evidence (ADR manager 22918 (b)) too
            $has = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'); $has->execute([$tbl]); $have = $has->fetchAll(PDO::FETCH_COLUMN);
            $cols = array_values(array_intersect($cols, $have)); if (!$cols) continue;   // a column a later release adds is masked as it is written
            $q = $pdo->query('SELECT id, ' . implode(', ', $cols) . ' FROM ' . $tbl . ' WHERE ' . implode(' OR ', array_map(fn ($c) => $c . ' REGEXP ' . $re, $cols)));
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $set = [];
                foreach ($cols as $c) { $m = self::maskCards((string) $r[$c]); if ($m !== (string) $r[$c]) { $set[$c] = $m; $n += substr_count($m, '[card ending ') - substr_count((string) $r[$c], '[card ending '); } }
                if (!$set) continue;
                $pdo->beginTransaction();
                try {
                    foreach ($set as $c => $m) $bk->execute([$tag[$tbl], (int) $r['id'], $c, hash('sha256', (string) $r[$c]), self::now()]);   // backup first
                    $pdo->prepare('UPDATE ' . $tbl . ' SET ' . implode(', ', array_map(fn ($c) => $c . ' = ?', array_keys($set))) . ' WHERE id = ?')->execute(array_merge(array_values($set), [(int) $r['id']]));
                    $pdo->commit();
                } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
                $rows++;
            }
        }
        $bk->execute(['_done', $rows, 'count', (string) $n, self::now()]);
        if (class_exists('ControlLog')) ControlLog::add($pdo, 'control', '', 'Support queue: ' . $n . ' card number' . ($n === 1 ? '' : 's') . ' stored before masking ' . ($n === 1 ? 'was' : 'were') . ' masked in ' . $rows . ' row' . ($rows === 1 ? '' : 's') . ' (#2543, the CFO\'s condition 1)', 'the system', '', '');
        return $n;
    }

    /** The ticket's full reads, newest first: [['at', 'tz', 'who', 'dept', 'how']]; [] for a login that may not see them. */
    public static function readsOf(PDO $pdo, int $id, ?array $viewer = null, int $max = 50): array
    {
        if (!self::readsShown($viewer)) return [];
        self::ensureReads($pdo);
        $q = $pdo->prepare('SELECT at, tz, who, dept, how FROM support_reads WHERE ticket_id = ? ORDER BY id DESC LIMIT ' . max(1, min(500, $max))); $q->execute([$id]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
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

    /**
     * #2529 (move 22186 (1); the ADR gate's condition 5, move 22483): Jason's Review and Decide marks, for his view only. Stored apart from support_thread:
     * login, ticket, the line that asked, the step and the time; never words. No thread line, ruling, packet, count, clock, derive or Verify reads them, and
     * they approve nothing. Taken only from his own login (SupportRun::founderRefusal()). Safe twice (CREATE TABLE IF NOT EXISTS; live keeps no migrations).
     */
    public const BRIEF_STEPS = ['review', 'decide'];
    private const BRIEF_MARKS_DDL = 'CREATE TABLE IF NOT EXISTS support_brief_marks (
  login_id INT UNSIGNED NOT NULL,
  ticket_id INT UNSIGNED NOT NULL,
  question_line INT UNSIGNED NOT NULL,
  step VARCHAR(10) NOT NULL,
  at DATETIME NOT NULL,
  PRIMARY KEY (login_id, ticket_id, question_line, step)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    /** Mark a step done for the signed-in Founder. Throws with the reason it wasn't marked. */
    public static function markBrief(PDO $pdo, int $id, int $line, string $step, int $login): void
    {
        require_once __DIR__ . '/SupportRun.php';
        if (($no = SupportRun::founderRefusal($id)) !== '') throw new RuntimeException($no);
        if (!in_array($step, self::BRIEF_STEPS, true)) throw new RuntimeException('That step isn\'t one of Review or Decide.');
        $t = self::ticket($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
        if (!array_filter(SupportRun::founderAsks($pdo, $t), fn ($x) => (int) $x['line'] === $line)) throw new RuntimeException('That question isn\'t waiting for your answer on this ticket. Reload the page.');
        $pdo->exec(self::BRIEF_MARKS_DDL);
        $pdo->prepare('INSERT INTO support_brief_marks (login_id, ticket_id, question_line, step, at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE at = at')->execute([$login, $id, $line, $step, self::now()]);
    }

    /** The steps this login has marked on this ticket: [question line => [step => at (UTC)]]. */
    public static function briefMarks(PDO $pdo, int $id, int $login): array
    {
        $pdo->exec(self::BRIEF_MARKS_DDL);
        $q = $pdo->prepare('SELECT question_line, step, at FROM support_brief_marks WHERE login_id = ? AND ticket_id = ? ORDER BY at'); $q->execute([$login, $id]); $o = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(int) $r['question_line']][(string) $r['step']] = (string) $r['at'];
        return $o;
    }

    public static function addTask(PDO $pdo, int $id, string $task, string $action, string $agent, string $who, string $tz = ''): int
    {
        self::ensure($pdo);
        $task = mb_substr(self::one($task), 0, 400); if ($task === '') throw new RuntimeException('Say what the task is.');
        $r = self::ticket($pdo, $id); if (!$r) throw new RuntimeException('No ticket #' . $id . '.');
        if ($r['merged_into'] !== null) throw new RuntimeException($r['ticket_no'] . ' is merged into another ticket: add the task there.');
        if ((string) $r['status'] === 'Closed') throw new RuntimeException($r['ticket_no'] . ' is closed: reopen it to add a task.');
        $pdo->prepare("INSERT INTO support_tasks (ticket_id, at, task, action, agent, status) VALUES (?, ?, ?, ?, ?, 'Queued')")->execute([$id, self::now(), $task, mb_substr($action, 0, 20), mb_substr($agent, 0, 80)]);
        $tid = (int) $pdo->lastInsertId();
        self::line($pdo, $id, 'action', $who, 'Task added: ' . $task, '', '', $tz);
        self::endFounderWait($pdo, $id, 'added', $who, $tz, $tid);   // #2445: the ticket works it, then waits for Jason again
        // r5f: the task is run by its agent on the event that creates it; a failure is the stop rule's (once more, then one question), never lost
        try { require_once __DIR__ . '/SupportRun.php'; SupportRun::onTask($pdo, $tid, $tz); }
        catch (Throwable $x) { error_log('support run: ' . $x->getMessage()); }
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
        $pdo->prepare('UPDATE support_tasks SET status = \'Done\', done_at = ?, evidence = ? WHERE id = ?')->execute([self::now(), self::maskCards($evidence), $taskId]);   // #2543 (ADR manager 22918 (b)): task evidence is stored masked
        // Jason, 2026-12-23 (no dead ends): a task done by any path ends the tasks that were resolving it, so none is left open on the ticket
        $moot = [$taskId];
        for ($i = 0; $moot && $i < 6; $i++) {   // and the tasks resolving those, down the chain
            $next = [];
            foreach ($moot as $m) {
                $q = $pdo->prepare("SELECT id FROM support_tasks WHERE task LIKE ? AND status IN ('Queued', 'Running', 'No-go')"); $q->execute(['Resolve task #' . (int) $m . ':%']);
                foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $rid) { $pdo->prepare("UPDATE support_tasks SET status = 'Done', done_at = ?, evidence = ? WHERE id = ?")->execute([self::now(), 'Not needed: task #' . (int) $m . ' was done.', (int) $rid]); $next[] = (int) $rid; }
            }
            $moot = $next;
        }
        $rec = (string) $t['action'] === 'reply' && strpos($evidence, 'A reply was recorded on the thread') === 0 ? ' (recorded on the thread, not sent: nobody to write to)' : '';   // #2393 (design gate): its words say what happened
        self::line($pdo, (int) $t['ticket_id'], 'action', $who, 'Task done: ' . $t['task'] . $rec, '', '', $tz, null, '', $evidence);
        self::derive($pdo, (int) $t['ticket_id'], $who, $tz);   // r5t: the status follows the work (never breaks the done)
        return 'Done.';
    }

    /** [tasks, done]. */
    public static function taskCounts(PDO $pdo, int $id): array
    {
        // a resolving task (made by SupportRun::handOff before A2) is part of the task it resolves, not a task of its own: it never holds the ticket by itself
        $st = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(status = \'Done\'), 0) FROM support_tasks WHERE ticket_id = ? AND task NOT LIKE \'Resolve task #%\' AND status <> \'Withdrawn\''); $st->execute([$id]);   // a Withdrawn task holds nothing (#2263 Release A)
        $r = $st->fetch(PDO::FETCH_NUM);
        return [(int) $r[0], (int) $r[1]];
    }

    /** A delivered reply on the thread (0184 §5: no ticket reaches Resolved without one). */
    public static function hasDeliveredReply(PDO $pdo, int $id): bool
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = \'reply\' AND delivered = 1'); $st->execute([$id]);
        return (int) $st->fetchColumn() > 0;
    }

    /** #2393 (design gate): how the ticket's reply reached its requester, in words: 'delivered', or 'recorded on the thread (nobody to write to)'. */
    public static function replyWord(PDO $pdo, int $id): string
    {
        $q = $pdo->prepare("SELECT evidence FROM support_thread WHERE ticket_id = ? AND kind = 'reply' AND delivered = 1 ORDER BY id DESC LIMIT 1"); $q->execute([$id]);
        return strpos((string) $q->fetchColumn(), '"no_requester":1') !== false ? 'recorded on the thread (nobody to write to)' : 'delivered';
    }

    /** The words a reply recorded on the thread carries: there was no requester account to send it to (the playbook's Reply inputs; R26). */
    public const NO_REQUESTER = 'Recorded on the thread, not sent: there is no requester account to write to';

    /**
     * #2393 (queue move 21328): the Reply of a ticket with nobody to write to (no sender account: System, Founder, a found defect) is recorded
     * on the ticket's thread, where its owner reads it (the playbook's Reply step: "a ticket with no sender, e.g. System, has its reply recorded
     * on the owner's thread: R26"); that record is its delivery, said so in its words and evidence. A ticket with an account is refused: reply().
     */
    /** The contact email in who sent a ticket ('' when none): Tier IV move 21337 (a ticket with no account but an address still gets its reply). */
    public static function contactEmail(array $t): string
    {
        return preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', (string) ($t['sent_by'] ?? ''), $m) ? $m[0] : '';
    }

    /**
     * #2393 (Tier IV, move 21337; CTO round 3): the reply to a requester with no account but a contact email goes to that address by the site's
     * own mail (Mailer::send), the only channel there is: delivered when the mail server accepted it or a stated hold (test account, staging);
     * a failure escalates, as reply() does (0184 §5). $send is the test seam (PDO, ticket, title, body, thing) → ['email', 'detail']. Returns as reply().
     */
    public static function replyEmail(PDO $pdo, int $id, string $body, string $who, string $tz = '', ?callable $send = null): array
    {
        self::ensure($pdo);
        $body = trim($body); if ($body === '') throw new RuntimeException('Write the reply first.');
        if (mb_strlen($body) > 2000) throw new RuntimeException('A reply is up to 2000 characters (it is ' . mb_strlen($body) . '): shorten it.');
        $t = self::ticket($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
        if ((int) ($t['sender_uid'] ?? 0) > 0) throw new RuntimeException('It has a requester account: send the reply (Respond).');
        $to = self::contactEmail($t); if ($to === '') throw new RuntimeException('It has no contact address to write to.');
        if ($t['merged_into'] !== null || (string) $t['status'] === 'Closed') throw new RuntimeException(self::replyWhy($t) . '.');
        if (($why = self::privacy($pdo, str_replace($to, '', $body))) !== '') throw new RuntimeException($why);
        $n = 1 + (int) $pdo->query('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ' . (int) $id . ' AND kind = \'reply\'')->fetchColumn();
        $thing = 'support:' . $t['ticket_no'] . ':' . $n; $title = 'A reply to your request: ' . mb_strimwidth((string) $t['subject'], 0, 120, '…');
        try {
            if ($send) $r = $send($pdo, $t, $title, $body, $thing);
            else { require_once __DIR__ . '/Mailer.php'; $st = Mailer::send($to, $title, $body); $r = ['email' => $st === Mailer::SENT ? 'sent' : 'held', 'detail' => $st === Mailer::SENT ? '' : $st]; }
        } catch (Throwable $x) { $r = ['email' => 'failed', 'detail' => mb_substr($x->getMessage(), 0, 200)]; }
        $email = (string) ($r['email'] ?? ''); $detail = trim((string) ($r['detail'] ?? ''));
        $delivered = $email === 'sent' || ($email === 'held' && str_starts_with($detail, self::POLICY_HOLD));
        $words = $delivered ? ($email === 'sent' ? 'Emailed to their address (no account to write to); accepted by the mail server.' : 'Not emailed: ' . $detail . ' (a test account or staging, where nothing goes out); counted as delivered.')
            : 'Not delivered: ' . ($detail !== '' ? $detail : 'the email was not sent') . ' (email only: no account).';
        self::line($pdo, $id, 'reply', $who, $body . "\n", '', '', $tz, $delivered ? 1 : 0, $words, (string) json_encode(['email_only' => 1]));
        if ($delivered) { self::finish($pdo, $id, 'reply', 'A reply was delivered to the requester\'s address: ' . $words, $who, $tz); return ['ok' => true, 'delivered' => true, 'message' => 'Delivered: ' . $words]; }
        $after = self::ticket($pdo, $id); $go = '';
        if (self::escalateWhy($after) === '') { try { $go = ' ' . self::escalate($pdo, $id, 'The reply was not delivered: ' . ($detail !== '' ? $detail : 'the email failed'), $who, $tz); } catch (Throwable $x) { $go = ' It could not be escalated: ' . $x->getMessage(); } }
        else self::line($pdo, $id, 'action', $who, 'The reply was not delivered; not escalated: ' . self::escalateWhy($after) . '.', '', '', $tz);
        return ['ok' => false, 'delivered' => false, 'message' => 'Not delivered: ' . ($detail !== '' ? $detail : 'the email failed') . '.' . $go];
    }

    /**
     * Tier IV (CTO, move 21337): nobody to write to, read from the ticket by code, never from its channel's name: no requester account
     * (sender_uid < 1) and no contact email in who sent it. A Founder's ticket with an address is not this: its reply is emailed (replyEmail).
     */
    public static function noRequester(array $t): bool
    {
        return (int) ($t['sender_uid'] ?? 0) < 1 && self::contactEmail($t) === '';
    }

    public static function recordReply(PDO $pdo, int $id, string $body, string $who, string $tz = ''): void
    {
        self::ensure($pdo);
        $t = self::ticket($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
        if (!self::noRequester($t)) throw new RuntimeException((int) ($t['sender_uid'] ?? 0) > 0 ? 'It has a requester account: send the reply (Respond).' : 'It has a contact address: email the reply (replyEmail); a reply is never only recorded for someone we can write to.');
        if ($t['merged_into'] !== null || (string) $t['status'] === 'Closed') throw new RuntimeException(self::replyWhy($t) . '.');
        $body = trim($body); if ($body === '') throw new RuntimeException('Write the reply first.');
        $words = self::NO_REQUESTER . ' (it came in as ' . $t['channel'] . ').';
        self::line($pdo, $id, 'reply', $who, mb_substr($body, 0, 2000) . "\n", '', '', $tz, 1, $words, (string) json_encode(['no_requester' => 1, 'delivered_by' => 'thread', 'channel' => (string) $t['channel']]));   // marked a thread delivery (Tier IV, move 21337)
        self::finish($pdo, $id, 'reply', 'A reply was recorded on the thread: ' . $words, $who, $tz);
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
        $v = self::viewer(); $see = fn (array $o): array => self::access($pdo, $o, $v) === 'full' ? $o + ['private' => 0] : ['why' => $o['why'] ?? '', 'merged' => $o['merged'] ?? false] + self::masked($o);   // #2525 fix d: the number stands in for the title
        $linked = array_map($see, $linked);
        if ($linked) $out['Linked'] = array_values($linked);
        foreach (['Same Area' => 'area', 'Same Category' => 'category'] as $name => $col) {
            $skip = array_merge([$id], array_keys($linked));
            $q = $pdo->prepare("SELECT * FROM support_tickets WHERE $col = ? AND status <> 'Closed' AND merged_into IS NULL AND id NOT IN (" . implode(',', array_map('intval', $skip)) . ') ORDER BY priority, tier DESC, id LIMIT 50');
            $q->execute([(string) $t[$col]]); $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if (self::access($pdo, $t, $v) !== 'full') $rows = [];   // the same area or category of a ticket you can't read says nothing
            $rows = array_values(array_filter($rows, fn ($r) => self::access($pdo, $r, $v) === 'full'));   // hidden fields never match
            foreach ($rows as &$r) { $r['why'] = ''; $r['merged'] = false; $r['private'] = 0; } unset($r);
            if ($rows) $out[$name] = $rows;
        }
        return $out;
    }

    /**
     * Merge a duplicate into a keeper (the Work queue's consolidate semantics and wording, on support_tickets.merged_into; QueueReview::consolidate itself is
     * keyed to control_gauge_tasks and is not called). The old ticket leaves the active queue; its status and history stay; one thread line on each.
     * Refused: into itself, into a ticket that is itself merged, a closed one, one that others are merged into. Returns the words for the line.
     */
    public static function merge(PDO $pdo, int $old, int $new, string $who, string $tz = '', string $why = '', ?callable $within = null): string
    {   // $within (#407, SupportSettle): run inside the merge's transaction before its commit; false rolls the merge back ('' returned), a throw rolls it back and is thrown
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
            self::carryRestricted($pdo, $o, $n, $tz);   // #2525 (privacy guard 22519 (2)): a restricted ticket merged in makes the kept one restricted too
            $why = self::one($why);
            self::line($pdo, $old, 'action', $who, 'Merged into ' . $n['ticket_no'] . ($why !== '' ? ': ' . $why : ''), '', '', $tz);
            self::line($pdo, $new, 'action', $who, $o['ticket_no'] . ' merged into this ticket' . ((string) ($o['visibility'] ?? 'restricted') === 'staff' ? ' (' . $o['subject'] . ')' : '') . ($why !== '' ? ': ' . $why : ''), '', '', $tz);
            if ($within !== null && $within($pdo, $o, $n) === false) { $pdo->rollBack(); return ''; }   // #407: the settle's re-check failed (a task started): nothing was merged
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        if ((string) ($o['visibility'] ?? 'restricted') !== 'staff') self::publishPrivate($pdo);
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $o['ticket_no'] . ' merged into ' . $n['ticket_no'], $who, '', $tz);
        require_once __DIR__ . '/SupportRun.php'; SupportRun::release($pdo, $old, 'it was merged into ' . $n['ticket_no'], $tz);   // sm-queue-six-tickets (#407 move 4747 §3): after the commit, so the next ticket takes it now
        require_once __DIR__ . '/FounderMail.php'; FounderMail::supportSync($pdo, $old, $tz, false);   // #2456: nobody has to tell Jason about its question any more
        self::passTurn($pdo);   // #2426: a merged ticket's turn is over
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
        require_once __DIR__ . '/FounderMail.php'; FounderMail::supportSync($pdo, $old, $tz);   // #2456: its question waits again, and so does the CEO's task while the reminder is undelivered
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
        $added = []; $skipped = []; $got = [];
        $pdo->beginTransaction();
        try {
            foreach ($ids as $i) {
                $r = self::ticket($pdo, $i); if (!$r) throw new RuntimeException('No ticket #' . $i . '.');
                if ($r['merged_into'] !== null) { $k = self::ticket($pdo, (int) $r['merged_into']); $skipped[(string) $r['ticket_no']] = 'merged into ' . ($k ? $k['ticket_no'] : 'another ticket') . ': add the task there'; continue; }
                if ((string) $r['status'] === 'Closed') { $skipped[(string) $r['ticket_no']] = 'closed: reopen it first'; continue; }
                $got[$i] = self::addTask($pdo, $i, $task, $action, $agent, $who, $tz); $added[] = (string) $r['ticket_no'];
            }
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        foreach ($got as $i => $tid) self::endFounderWait($pdo, $i, 'added', $who, $tz, $tid);   // #2445: after the commit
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
        $st = $pdo->prepare('SELECT agent FROM support_thread WHERE ticket_id = ? AND kind = \'status\' AND to_status = \'Verifying\' AND ' . self::NOT_A_RETURN . ' ORDER BY id DESC LIMIT 1'); $st->execute([$id]);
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
        $q = $pdo->prepare("SELECT * FROM support_tickets WHERE id <> ? AND area = ? AND status <> 'Closed' AND merged_into IS NULL" . ((string) ($t['visibility'] ?? 'restricted') === 'staff' ? " AND visibility = 'staff'" : '') . ' ORDER BY id LIMIT 200'); $q->execute([$id, (string) $t['area']]);   // #2525: a restricted ticket's words never match a ticket open to staff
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
        $adrGo = false; $adrEv = []; if ($adr === null && self::$adrSeam !== null) $adr = self::$adrSeam;
        try {
            if ($adr === null) {
                if (!is_file(__DIR__ . '/AdrCheck.php') || !is_file(__DIR__ . '/GaugeTasks.php')) throw new RuntimeException('the ADR check is not installed here');
                require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/AdrCheck.php';
                $adr = fn (array $tk) => AdrCheck::run($pdo, ['what' => (string) $tk['subject'], 'why' => (string) $tk['request'], 'id' => 0], (string) $tk['subject'] . ' ' . (string) $tk['request'], [], (int) $tk['tier'], '', []);
            }
            $a = $adr($t); $ans = (string) ($a['answer'] ?? ''); $ln = trim((string) ($a['line'] ?? ''));
            if ($ln === '' || !in_array($ans, ['set', 'open', 'ask'], true)) throw new RuntimeException('the check gave no answer');
            // Jason, 2026-12-19: 'blocked is not an acceptable outcome for progress.' An answer the code can't settle ('ask') no longer stops the
            // ticket: it goes on as open, and the possible ruling is named for Planning's own ADR check (R3a), where the ADR manager rules on it.
            $adrGo = true;
            $adrLine = 'Diagnostic run ' . $run . ': ADR check (' . ($ans === 'ask' ? 'Go: open, for the ADR manager at Planning' : 'Go') . '): ' . $ln;
            $adrEv = ['checked' => 'the decisions register and their own words, faq.md and the rules in CLAUDE.md', 'answer' => $ans, 'by' => (string) ($a['by'] ?? 'code'), 'sources' => array_values((array) ($a['src'] ?? []))];
        } catch (Throwable $x) {
            $adrLine = 'Diagnostic run ' . $run . ': ADR check (couldn\'t check): ' . mb_substr($x->getMessage(), 0, 200) . '. Run it again.';
            $adrEv = ['checked' => 'nothing: the check could not be made', 'error' => mb_substr($x->getMessage(), 0, 200)];
        }
        // 2. the duplicate check
        $dups = self::duplicates($pdo, $id); $rel = [];
        // sm-dup-cross-family (the CTO's Tier IV ruling, support move 3508; 0184 §5's note of 2027-01-01, later still): on the System channel, a match of
        // another intake family (SupportSettle::family) is another finding: written as Related, never a No-go; same-family matches are today's check
        if ($dups) { require_once __DIR__ . '/SupportSettle.php'; [$dups, $rel] = SupportSettle::crossFamily($t, $dups); }
        if ($dups) {
            $dupLine = 'Diagnostic run ' . $run . ': duplicate check (No-go: possible duplicate of ' . implode(', ', array_map(fn ($d) => $d['ticket_no'], array_slice($dups, 0, 5))) . '): merge it from Related tickets, or close this one as a duplicate with that citation.';
        } else $dupLine = 'Diagnostic run ' . $run . ': duplicate check (Go): no other open ticket in ' . $t['area'] . ' has the same cause.';
        $dupEv = ['checked' => 'open tickets in the same area, by subject', 'area' => (string) $t['area'], 'found' => array_map(fn ($d) => ['ticket' => $d['ticket_no'], 'status' => $d['status']] + ((string) ($d['visibility'] ?? 'restricted') === 'staff' ? ['subject' => $d['subject']] : []), array_slice($dups, 0, 5))];   // #2525
        $relLine = ''; $relEv = '';
        if ($rel) {   // sm-dup-cross-family: a person still sees them, on their own line after the check's (pureDup reads only the Diagnostic run lines)
            $relLine = SupportSettle::RELATED . implode(', ', array_map(fn ($d) => $d['ticket_no'], array_slice($rel, 0, 5))) . (count($rel) > 5 ? ' and ' . (count($rel) - 5) . ' more' : '') . ': Diagnostic run ' . $run . '\'s duplicate check matched their words, but each came in from another kind of record (another intake family), so it is another finding, not a duplicate. Open them from Related tickets if they share a cause.';
            $relEv = (string) json_encode(['checked' => 'the intake family of this ticket and of each match (SupportSettle::family, app/data/support-intake-map.json)', 'family' => implode(':', SupportSettle::family((string) ($t['intake_key'] ?? ''))), 'related' => array_map(fn ($d) => ['ticket' => $d['ticket_no'], 'status' => $d['status'], 'family' => implode(':', SupportSettle::family((string) ($d['intake_key'] ?? '')))], array_slice($rel, 0, 5)), 'count' => count($rel), 'ruling' => 'support move 3508'], JSON_UNESCAPED_UNICODE);
        }
        $pdo->beginTransaction();
        try {
            self::line($pdo, $id, 'action', $who, $adrLine, '', '', $tz, null, '', (string) json_encode($adrEv, JSON_UNESCAPED_UNICODE));
            self::line($pdo, $id, 'action', $who, $dupLine, '', '', $tz, null, '', (string) json_encode($dupEv, JSON_UNESCAPED_UNICODE));
            if ($relLine !== '') self::line($pdo, $id, 'action', $who, $relLine, '', '', $tz, null, '', $relEv);   // sm-dup-cross-family
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        ControlLog::add($pdo, 'control', '', 'Support ticket ' . $t['ticket_no'] . ': Diagnostic run ' . $run, $who, '', $tz);
        return ['run' => $run, 'adr' => $adrLine, 'dup' => $dupLine, 'go' => $adrGo && !$dups, 'related' => count($rel)];   // sm-dup-cross-family: go reads only same-family matches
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
            self::line($pdo, $id, 'action', $who, 'Escalation route: ' . $before['area'] . ', ' . $from . ' → ' . $to . '; raised to tier ' . self::TIERS[(int) $after['tier']] . ' (it waits on ' . self::roleAt((int) $after['tier']) . '); it returns to ' . $res['from'] . ' when the higher tier acts.', '', '', $tz, null, '',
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
        if ((int) ($t['sender_uid'] ?? 0) < 1) return self::contactEmail($t) !== '' ? 'This request came in as ' . $t['channel'] . ' with no account, only an address: the Reply step emails its reply there once Verify is all Go' : 'This request came in as ' . $t['channel'] . ' with no account to write to: its reply is recorded on the thread once Verify is all Go; to reach the person, add a task';   // #2393 (ADR manager, round 4)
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
     * #2531 (release 7; move 22274): a reply the check holds back is edited, then sent; nothing goes past the check. '' when the words can go, else
     * the held words the page shows under the box, each with what to change ("Not sent yet: … Remove it, then send."). Rests on privacy() alone.
     */
    public static function replyHeld(PDO $pdo, string $body): string
    {
        $why = self::privacy($pdo, $body);
        if ($why === '') return '';
        if (strpos($why, 'It has an email address') === 0) return 'Not sent yet: it includes an email address. Remove it, then send.';
        if (strpos($why, 'It has a phone number') === 0) return 'Not sent yet: it includes a phone number. Remove it, then send.';
        if (strpos($why, 'It looks like it holds a password') === 0) return 'Not sent yet: it looks like it holds a password, key or token. Remove it, then send.';
        if (strpos($why, 'It links into the admin') === 0) return 'Not sent yet: it links into the admin, which they can\'t open. Say it in plain words, then send.';
        if (strpos($why, 'It names a place we hold back') === 0) return 'Not sent yet: it names a place we hold back (decisions/0066). Say it in general terms, then send.';
        return 'Not sent yet: ' . $why;
    }

    /** #2531: the name a reply goes to ("Reply to …", "Send to …"): who sent the ticket, else "the requester". Never an address. */
    public static function replyTo(array $t): string
    {
        $n = trim((string) ($t['sent_by'] ?? ''));
        if ($n === '' || strpos($n, '@') !== false) return 'the requester';
        return mb_strimwidth($n, 0, 60, '…');
    }

    /** #2531: where Record's words were said; the box offers these, in this order. */
    public const NOTE_WHERE = ['phone' => 'By phone', 'email' => 'By email', 'person' => 'In person'];   // the mockup's three (x-record)

    /**
     * #2531 (P2, audit item 6): Record what someone said, its own action, apart from Reply. A thread line of kind 'note' that is never sent and says so;
     * kept by $who (the login), with who said it and where. It writes exactly one line and moves nothing: no status, no wait (a wait on Jason never ends
     * by a note: 0184's #2445 note); "They replied another way" stays inbound(), unchanged (ADR manager, move 22482, conditions 1 and 2). Never logged.
     */
    public static function note(PDO $pdo, int $id, string $saidBy, string $where, string $words, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $words = trim($words); if ($words === '') throw new RuntimeException('Write their words first.');
        if (mb_strlen($words) > 4000) throw new RuntimeException('A note is up to 4000 characters (it is ' . mb_strlen($words) . '): shorten it.');
        $saidBy = self::one($saidBy); if ($saidBy === '') throw new RuntimeException('Say who said it.');
        $saidBy = mb_substr($saidBy, 0, 80);
        if (!isset(self::NOTE_WHERE[$where])) throw new RuntimeException('Say where it was said: ' . implode(', ', self::NOTE_WHERE) . '.');
        $t = self::ticket($pdo, $id); if (!$t) throw new RuntimeException('No ticket #' . $id . '.');
        if ($t['merged_into'] !== null) throw new RuntimeException('It is merged into another ticket: record it there.');
        if ((string) $t['status'] === 'Closed') throw new RuntimeException('It is closed: reopen it first.');
        self::line($pdo, $id, 'note', $who, 'Kept a note: ' . $saidBy . ', ' . mb_strtolower(self::NOTE_WHERE[$where]) . ': ' . self::quoted($words) . ' Not sent to the member.', '', '', $tz, null, '', (string) json_encode(['note' => 1, 'said_by' => $saidBy, 'where' => $where]));
        return 'The note is kept. Nothing was sent to anyone.';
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
        if ($delivered) { self::finish($pdo, $id, 'reply', 'A reply was delivered to the requester: ' . $words, $who, $tz); return ['ok' => true, 'delivered' => true, 'message' => 'Delivered: ' . $words]; }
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
     *  1. A status past its time allowed (ALLOWED, by priority) is late (time_exceeded): its priority rises one level, never its tier (Jason,
     *     #2328: time alone never changes a tier; 0184 §2); an Escalated one rises again after another period, and stops at Critical. A Resolved
     *     one closes on the third day (three_days).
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
        $out = ['escalated' => 0, 'closed' => 0, 'resumed' => 0, 'reminded' => 0, 'retried' => 0, 'delivered' => 0, 'gave_up' => 0, 'errors' => [], 'held' => []];   // held (#2385): past their time allowed but working, each with why
        $who = 'the clock';
        self::passTurn($pdo, false);   // #2426: the catch-up for a turn whose end missed its event; the sweep below starts the ticket that got it
        // r5f: tasks still Queued (made before their runner existed) are run now
        // #407 (sm-diagnosing-backlog): what code settles in Diagnosing (duplicate machine alerts, cleared alerts, already-set questions) goes first, so the sweep sends no run for it
        try { require_once __DIR__ . '/SupportSettle.php'; $out['settled'] = SupportSettle::backlog($pdo)[0] + SupportSettle::sweep($pdo)[0]; $out['work_done'] = SupportSettle::workDoneCount($pdo); } catch (Throwable $x) { $out['errors'][] = 'settle: ' . mb_substr($x->getMessage(), 0, 160); }   // sq-settle-407b: the backlog's one-time sweep first (once), then the catch-up; work_done counts closed: Work done, never a fix
        try { require_once __DIR__ . '/SupportSettle.php'; $out['decide_made'] = SupportSettle::decideBacklog($pdo)[0]; } catch (Throwable $x) { $out['errors'][] = 'decide: ' . mb_substr($x->getMessage(), 0, 160); }   // #407 r4 sq-decide-407d: the Diagnostics stopped before their question had a runner get their decide task, once; the sweep below starts them in the queue's order
        try { require_once __DIR__ . '/SupportSettle.php'; $out['dup_merged'] = SupportSettle::dupSweep($pdo); } catch (Throwable $x) { $out['errors'][] = 'dup: ' . mb_substr($x->getMessage(), 0, 160); }   // #407 r6 sq-dup-407f (move 2787, condition 6): pure duplicates' decision tasks answered by code (a merge with its Undo), counted; before the sweep sends any of them to a session
        try { $out['dup_related'] = SupportSettle::relatedCount($pdo); } catch (Throwable $x) { $out['errors'][] = 'related: ' . mb_substr($x->getMessage(), 0, 160); }   // sm-dup-cross-family (the CTO's ruling, support move 3508, condition 5): how many duplicate checks wrote Related (another finding) instead of a No-go
        try { require_once __DIR__ . '/SupportRun.php'; SupportRun::sweep($pdo); } catch (Throwable $x) { $out['errors'][] = 'run: ' . mb_substr($x->getMessage(), 0, 160); }
        try { $out['clock_started'] = self::stoppedClocks($pdo); } catch (Throwable $x) { $out['errors'][] = 'stopped clocks: ' . mb_substr($x->getMessage(), 0, 160); }   // #567 sm-diagnosing-late-priority (CTO move 3465): a stopped Diagnostic's clock runs from its stop, so the raise below reaches it
        $rows = $pdo->query("SELECT * FROM support_tickets WHERE merged_into IS NULL AND status <> 'Closed' ORDER BY id LIMIT 2000")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $t) {
            $id = (int) $t['id']; $st = (string) $t['status'];
            if ((int) $t['capacity_wait'] === 1) continue;   // r5f: an import's clock starts when its first task's runner has run (0184 §2; 0183 §4.5: a capacity wait is Delayed, no failure)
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
                $allowed = self::ALLOWED[$st][self::windowPriority($pdo, $t)] ?? null;   // #2385: the window of the priority a person or intake set; the clock's own raises never shrink it
                if ($allowed === null || $age < $allowed) continue;
                $age = (int) floor(($ts - strtotime(self::lastActivity($pdo, $t) . ' UTC')) / 60); if ($age < $allowed) continue;   // r5t: the time allowed counts from the last activity, not only the status change
                if ($st === 'Escalated' && (int) $t['priority'] <= 1) continue;   // #2263 A2: already Critical: nothing above it to raise to (the tier is never the clock's)
                if (($hold = self::working($pdo, $t)) !== '') { $out['held'][] = $t['ticket_no'] . ': ' . $hold; continue; }   // #2385: the 0184 §2 note (Tier IV ruling move 21247): a time limit measures waiting, never working; checked last, so 'held' lists only tickets the clock would raise
                self::apply($pdo, $id, 'time_exceeded', ['reason' => $age . ' minutes in ' . $st . ', ' . $allowed . ' allowed'], $who); $out['escalated']++;
            } catch (Throwable $x) { $out['errors'][] = $t['ticket_no'] . ': ' . mb_substr($x->getMessage(), 0, 160); }
        }
        // #2456: the one reminder of each question that waits for Jason, 2 days after he was asked; its delivery; and the CEO's task when it can't be delivered
        try { require_once __DIR__ . '/FounderMail.php'; $out['reminded'] += FounderMail::supportClock($pdo, $now, $out['errors']); } catch (Throwable $x) { $out['errors'][] = 'the reminders to Jason: ' . mb_substr($x->getMessage(), 0, 160); }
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
                        self::finish($pdo, $id, 'reply', 'A reply was delivered to the requester (on try ' . $tries . '): ' . $words, $who);
                        $out['delivered']++;
                    } elseif ($tries >= self::RETRY_MAX) {
                        $why = 'The reply email stayed ' . ($stage === 'failed' ? 'failed' : 'held') . ' after ' . $tries . ' tries' . ($detail !== '' ? ' (' . $detail . ')' : '');
                        $pdo->prepare('UPDATE support_thread SET delivery = ?, evidence = ? WHERE id = ?')->execute([mb_substr('Not delivered: ' . $why . '.', 0, 255), (string) json_encode(['retry' => 0, 'mid' => $mid, 'tries' => $tries, 'done' => 'gave_up']), (int) $l['id']]);
                        $after = self::ticket($pdo, $id);
                        $up = self::escalateWhy($after) === '';
                        if ($up) self::escalate($pdo, $id, $why, $who);
                        else self::line($pdo, $id, 'action', $who, $why . '; not escalated: ' . self::escalateWhy($after) . '.');
                        require_once __DIR__ . '/SupportRun.php';
                        if ($up) { $rq = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND action = 'reply' AND status = 'Queued'"); $rq->execute([$id]); foreach ($rq->fetchAll(PDO::FETCH_ASSOC) as $rt) SupportRun::replyToEscalation($pdo, $rt, $id, $why); }   // #2393: the escalation is its one question
                        else SupportRun::replyGaveUp($pdo, $id, $why);   // #2393 (CTO round 2): no escalation to ask: its task asks ONE question, nothing is sent again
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

    /**
     * #567 sm-diagnosing-late-priority (the CTO's Tier IV ruling, support move 3465; 0184 §5's note of 2027-01-01, condition 4 of move 1961): once an
     * import's Diagnostic has stopped, it waits on a question, not on capacity, so its clock has started at the stop (SupportRun::block calls ran()
     * since #407 r4). The imports whose Diagnostic stopped before r4, and any a path missed (the decide backlog's sweep never called ran()), still
     * carry capacity_wait = 1, which tick() skips: the clock's lateness raise never reached them, and their next task waited behind newer work in
     * the queue's order. Each clock run starts those clocks here, safe twice. The line is the clock's own, so the time allowed still counts from the
     * stop (lastActivity leaves the clock's lines out). Nothing else changes: no share of RUN_CAP is reserved, no cap and no order (Jason, #399 move
     * 1398); the raise itself is tick()'s, priority only, never the tier. Returns how many clocks it started.
     */
    public static function stoppedClocks(PDO $pdo, string $tz = ''): int
    {
        $ids = $pdo->query("SELECT DISTINCT k.id FROM support_tickets k JOIN support_tasks t ON t.ticket_id = k.id WHERE k.capacity_wait = 1 AND k.merged_into IS NULL AND k.status <> 'Closed'"
            . " AND t.action = 'diagnose' AND (t.task LIKE 'ADR check%' OR t.task LIKE 'ADR and duplicate check%') AND t.status = 'No-go' ORDER BY k.id LIMIT 2000")->fetchAll(PDO::FETCH_COLUMN);
        $u = $pdo->prepare('UPDATE support_tickets SET capacity_wait = 0 WHERE id = ? AND capacity_wait = 1'); $n = 0;
        foreach ($ids as $id) {
            $u->execute([(int) $id]); if ($u->rowCount() !== 1) continue;
            self::line($pdo, (int) $id, 'action', 'the clock', 'Its Diagnostic stopped, so it waits on a question, not on capacity: its time allowed counts from the stop, and it moves up the queue\'s order by itself once that passes.', '', '', $tz, null, '', '{"clock":"stopped_start"}');
            $n++;
        }
        return $n;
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
        $q = $pdo->prepare("SELECT id, delivered, evidence FROM support_thread WHERE ticket_id = ? AND kind = 'reply' ORDER BY id DESC LIMIT 1"); $q->execute([$id]);
        $nr = $q->fetch(PDO::FETCH_ASSOC) ?: [];   // CTO round 5, note a: only the newest reply decides (a later one delivered clears an older failure)
        if (($bad = (int) ($nr['id'] ?? 0)) && (int) $nr['delivered'] === 0 && strpos((string) $nr['evidence'], '"retry":1') === false) {   // #2393 (ADR manager, Planning round 4): an address a reply failed to is never written to again by code
            self::line($pdo, $id, 'action', $who, 'Reminder not sent (2 days with no reply): the reply of line #' . $bad . ' was not delivered, and the site never writes to that address again. Reach the person another way, or the ticket closes at 7 days.', '', '', '', null, '', '{"clock":"reminder"}');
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
            if (in_array($event, self::CODE_ONLY, true) && empty($ctx['by_code'])) throw new RuntimeException('"' . self::EVENT_WORDS[$event] . '" is code\'s own move (the settle by code): Undo it from its line, or close it as a duplicate or as already set.');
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
                case 'closed_cleared':   // #407: what code read is the cite
                    $set['closed_reason'] = mb_substr(self::one((string) ($ctx['cite'] ?? '')) . ': ' . $reason, 0, 400); break;
                case 'closed_work':   // #407 sq-settle-407b: "Work #N: <done_how>" is the cite; the reason's prefix is what the measures count (SupportSettle::WORK_REASON)
                    $set['closed_reason'] = mb_substr('Work done: ' . self::one((string) ($ctx['cite'] ?? '')) . ': ' . $reason, 0, 400); break;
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
                    if ($kind === self::FOUNDER_KIND ? empty($ctx['by_code']) || self::founderWait($pdo, $r) === null : $from === 'Escalated') throw new RuntimeException($kind === self::FOUNDER_KIND ? 'Only code sets "' . self::PENDING[$kind] . '", when all the ticket waits for is Jason\'s answer.' : 'An Escalated ticket goes Pending only for Jason\'s answer: it leaves by the higher tier\'s answer.');   // #2445, read under the row's lock
                    $until = (string) ($ctx['until'] ?? '');
                    if ($kind === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $until)) throw new RuntimeException('A scheduled date needs the date (YYYY-MM-DD).');
                    if ($kind === 'ticket' && !preg_match('/^TRV-\d{8}-\d{5}$|^#?\d+$/', $detail)) throw new RuntimeException('Other ticket needs its ticket number.');
                    $set['pending_kind'] = $kind; $set['pending_detail'] = mb_substr($detail, 0, 400); $set['pending_until'] = $kind === 'date' ? $until : null;
                    if ($from !== 'Escalated') $set['resume_status'] = $from;   // #2445: an Escalated ticket keeps the status it goes back to
                    break;
                case 'escalate':   // a person's Escalate, with its reason, raises the tier (who and why are on the thread)
                    if ($tier >= 5) throw new RuntimeException('It is already at Tier V: Jason decides.');
                    $tier++;
                    if ($from !== 'Escalated') $set['resume_status'] = $from;
                    $set['tier'] = $tier; break;
                case 'time_exceeded':   // #2263 A2 (Jason, #2328): the clock raises the priority one level, never the tier
                    if ($from !== 'Escalated') $set['resume_status'] = $from;
                    if ((int) $r['priority'] > 1) $set['priority'] = (int) $r['priority'] - 1;
                    break;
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
            if ((string) $r['status'] === 'Pending' && (string) $r['pending_kind'] === self::FOUNDER_KIND && $event === 'time_exceeded') throw new RuntimeException('This ticket waits for Jason: the time allowed doesn\'t run while it does, and only his ruling, on his own login, answers it.');   // Release & QA, move 22101
            $jw = $event === 'action_done' && (string) $r['pending_kind'] === self::FOUNDER_KIND;   // #2445
            if ($jw && self::founderWait($pdo, $r) !== null) throw new RuntimeException('"The action is done" can\'t be used while this ticket waits for Jason: only his ruling, on his own login, answers it.');
            if ($event === 'higher_tier_acted' && $tier >= 5 && empty($ctx['by_code']) && (($a = self::founderAsked($pdo, $id)) !== null ? $a['open'] : !self::questionMarks($pdo, $id))) throw new RuntimeException(self::HIGHER_WHY);
            if ($jw && self::pendedFrom($pdo, $id) === 'Escalated' && self::questionOpen($pdo, $r)) {   // its question is still open: back to Escalated, resume_status kept
                $to = 'Escalated'; $set['pending_kind'] = ''; $set['pending_detail'] = ''; $set['pending_until'] = null;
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
            if ($to === 'Closed' && $event !== 'closed_duplicate' && $event !== 'closed_set' && $event !== 'closed_cleared' && $event !== 'closed_work' && !isset($set['closed_reason'])) $set['closed_reason'] = mb_substr($reason !== '' ? $reason : self::EVENT_WORDS[$event], 0, 400);
            if ($to === 'Diagnosing' && in_array($event, ['not_fixed', 'reopen_same', 'settle_undone'], true)) $set['closed_reason'] = '';
            $set['status'] = $to; $set['status_at'] = self::now();
            $cols = []; foreach ($set as $k => $v) { $cols[] = $k . ' = ?'; $args[] = $v; }
            $args[] = $id;
            $pdo->prepare('UPDATE support_tickets SET ' . implode(', ', $cols) . ' WHERE id = ?')->execute($args);
            $line = self::EVENT_WORDS[$event] . ($reason !== '' ? ': ' . $reason : '') . ($event === 'pend' ? ' (' . self::PENDING[$set['pending_kind']] . ': ' . $set['pending_detail'] . ')' : '')
                . (isset($set['tier']) ? ' (now tier ' . self::TIERS[$set['tier']] . ')' : '') . (isset($set['priority']) ? ' (now ' . self::PRIORITIES[$set['priority']] . '; the tier stays ' . self::TIERS[$tier] . ')' : '');
            $evidence = $event === 'verify_pass' ? json_encode($ctx['items'], JSON_UNESCAPED_UNICODE) : '';
            if ($event === 'pend' && $set['pending_kind'] === self::FOUNDER_KIND) $evidence = '{"founder_wait":"on"}';
            if ($jw) { $evidence = '{"founder_wait":"over"}'; $line = strpos($reason, 'The wait is over') === 0 ? $reason : 'The wait is over: ' . ($reason !== '' ? $reason : 'the ticket no longer waits only for Jason\'s answer.'); }
            // r5t: Escalated lasts only while its named question is open: the move into it names who is asked, the move out of it answers
            if ($event === 'escalate' || $event === 'time_exceeded') $evidence = (string) json_encode(['question' => 'open', 'to' => self::roleAt($tier)], JSON_UNESCAPED_UNICODE);   // the role it waits on at its tier (Jason, 2026-12-24)
            elseif ($event === 'higher_tier_acted') $evidence = '{"question":"answered"}';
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
        if (in_array((string) $res['to'], ['Resolved', 'Closed'], true)) self::endStopTasks($pdo, (int) $res['id']);   // #2377 (CTO, after #844): derive stops at Resolved, so a stop's task ends here
        if (in_array('Closed', [(string) $res['to'], (string) $res['from']], true)) { require_once __DIR__ . '/FounderMail.php'; FounderMail::supportSync($pdo, (int) $res['id'], $tz, false); }   // #2456: the CEO's task of a reminder goes with its question
        if ($res['to'] === 'Closed') self::resumeWaiters($pdo, (int) $res['id'], $tz);
        else self::derive($pdo, (int) $res['id'], $who, $tz);   // r5t: the new status's steps are pulled onto the ticket; a status that is already complete moves on
        if (self::$follow && in_array((string) $res['to'], ['Resolving', 'Verifying'], true)) {   // #2263 (ticket 2): a Verify a Done-when change queued while the ticket was elsewhere is sent now
            try { require_once __DIR__ . '/SupportRun.php'; SupportRun::nextVerify($pdo, (int) $res['id'], 'the system', 'the ticket is back in ' . $res['to'] . ' and its Done-when changed after its last Verify', $tz); }
            catch (Throwable $x) { self::stopped($pdo, 'The queued Verify of ticket #' . (int) $res['id'] . ' was not sent: ' . mb_substr($x->getMessage(), 0, 160), 'the Project Manager presses Verify now; the clock\'s catch-up tries again'); }
        }
        if (in_array((string) $res['to'], ['Resolved', 'Closed', 'Escalated', 'Pending'], true)) { require_once __DIR__ . '/SupportRun.php'; SupportRun::release($pdo, (int) $res['id'], 'it is ' . $res['to'], $tz); }   // sm-queue-six-tickets (#407 move 4747 §3): after the move's commit, so the next ticket in line takes it now
        if (in_array((string) $res['to'], ['Resolved', 'Closed', 'Pending'], true)) self::passTurn($pdo);   // #2426: its turn is over (last: everything of this move is done)
    }

    // ---- r5t: the status follows the work ----

    /** The statuses a ticket is worked in (each has playbook steps and one event that leaves it forward). */
    public const PHASES = ['Diagnosing', 'Evaluating', 'Resolving', 'Verifying'];
    private const PHASE_EVENT = ['Diagnosing' => 'cause_found', 'Evaluating' => 'tasks_set', 'Resolving' => 'all_tasks_done', 'Verifying' => 'verify_pass'];
    /** A status entered again after a failure: it needs a task made since, or the ticket would leave it at once. [from => to] */
    private const REWORK = ['Verifying' => 'Resolving', 'Resolved' => 'Diagnosing', 'Closed' => 'Diagnosing'];
    private static array $deriving = [];
    /** Whether the status follows the work (it does; a test of one engine move at a time turns it off, then back on). */
    public static bool $follow = true;
    /** Tests: the ADR check the Diagnostic calls when none is given (null: AdrCheck, as live). */
    public static $adrSeam = null;

    /** The task that stands for a step: the latest whose words are the step's (a flagged one, or one made again after a failure, carries a note after them). */
    private static function stepTask(array $tasks, string $part): ?array
    {
        $found = null;
        foreach ($tasks as $k) {
            $x = (string) $k['task'];
            if ($x === $part || strpos($x, $part . ' (needs mapping') === 0 || strpos($x, $part . ' (again') === 0) $found = $k;
        }
        return $found;
    }

    private static function tasksOf(PDO $pdo, int $id): array
    {
        $q = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND status <> 'Withdrawn' ORDER BY id"); $q->execute([$id]);   // a Withdrawn task is no step of the ticket's (#2263 Release A)
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * What the ticket has done since it last entered its status: [the status line's id (0: no line), the from-status, the words of the tasks added after it].
     * By thread line ids, never by clock seconds: a task made in the same second as the move is told apart.
     */
    private static function entry(PDO $pdo, array $t): array
    {
        $q = $pdo->prepare("SELECT id, from_status FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = ? AND " . self::NOT_A_RETURN . ' ORDER BY id DESC LIMIT 1'); $q->execute([(int) $t['id'], (string) $t['status']]);   // #2445: back from the wait on Jason is not a new entry
        $e = $q->fetch(PDO::FETCH_ASSOC); $lid = $e ? (int) $e['id'] : 0;
        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND id > ? AND kind = 'action' AND body LIKE 'Task added: %'"); $q->execute([(int) $t['id'], $lid]);
        return [$lid, $e ? (string) $e['from_status'] : '', array_map(fn ($b) => (string) substr((string) $b, 12), $q->fetchAll(PDO::FETCH_COLUMN))];
    }

    /**
     * Pull the playbook's steps for the ticket's current status onto it. A step goes on once (matched by its words; after a failure, once again with "(again)"); only
     * when every step it depends on is Done (a dependency that was never loaded counts when it is conditional, or belongs to an earlier status); a step with a
     * condition is never pulled: a person adds it (⋯ Add a task) when the request needs it. Each new task is run by its agent at once (SupportRun::onTask).
     * Returns how many were added.
     */
    public static function load(PDO $pdo, int $id, string $who = 'the system', string $tz = ''): int
    {
        self::ensure($pdo);
        $t = self::ticket($pdo, $id);
        if ($t && (string) $t['status'] !== 'Verifying') self::endStopTasks($pdo, $id);   // #2377: a stop's task never outlives Verifying (Release & QA, after #844)
        if (!$t || $t['merged_into'] !== null || !in_array((string) $t['status'], self::PHASES, true)) return 0;
        require_once __DIR__ . '/SupportIntake.php';
        $steps = SupportIntake::stepsFor((string) $t['category']);
        $by = []; foreach ($steps as $s) $by[$s['id']] = $s;
        $rank = array_flip(self::PHASES); $here = $rank[(string) $t['status']]; $n = 0;
        [, , $since] = self::entry($pdo, $t); $again = (string) $t['status'] === 'Verifying';   // each round of verifying is read afresh; the other statuses keep their earlier tasks, and a return from a failure waits for the task that fixes it
        $byCode = self::codeVerifies($pdo, $t);   // #2377 (move 20815 item 3): Verify by code reads a Done-when it has items for, so no session verify task duplicates it (ticket 2's task #191)
        foreach ($steps as $s) {
            if ($s['status'] !== (string) $t['status'] || $s['condition'] !== '' || $s['part'] === '') continue;
            if ($s['action'] === 'verify' && $byCode) continue;   // its Unread items, if any, each get one reader task after the code's read (SupportRun::unreadTasks)
            $tasks = self::tasksOf($pdo, $id);
            $have = self::stepTask($tasks, $s['part']);
            $fresh = $have !== null && (!$again || in_array((string) $have['task'], $since, true));   // back from a failure, the earlier round's task is not this round's
            if ($fresh) continue;
            $ready = true;
            foreach ($s['deps'] as $d) {
                $ds = $by[$d] ?? null; if (!$ds) continue;
                if ($byCode && $ds['action'] === 'verify' && $ds['status'] === 'Verifying') continue;   // #2377: Verify by code stands in for the skipped verify step, so the Reply that waits on it still loads (the gate is verify_pass: its items Go and a delivered reply)
                $dt = self::stepTask($tasks, $ds['part']);
                if ($dt !== null) { if ((string) $dt['status'] !== 'Done' || ($again && $ds['status'] === (string) $t['status'] && !in_array((string) $dt['task'], $since, true))) { $ready = false; break; } }
                elseif ($ds['condition'] === '' && ($rank[$ds['status']] ?? 0) >= $here) { $ready = false; break; }
            }
            if (!$ready) continue;
            self::addTask($pdo, $id, $s['part'] . ($have !== null ? ' (again)' : ''), $s['action'], $s['agent'], $who, $tz); $n++;
        }
        if ($byCode && (string) $t['status'] === 'Verifying') self::verifyOnEntry($pdo, $id, $tz);   // #2377: this round's Verify is the code's (at entry, and the clock's catch-up: derive)
        return $n;
    }

    /** #2377 (move 20815 item 3): true when Verify by code reads the ticket's Done-when (it has items), so no session verify task is made for it. */
    public static function codeVerifies(PDO $pdo, array $t): bool
    {
        try { require_once __DIR__ . '/SupportRun.php'; [$dw] = SupportRun::doneWhenOf($pdo, $t); return (bool) SupportRun::verifyItems((string) $dw); } catch (Throwable $x) { return false; }
    }

    /**
     * #2377: a ticket in Verifying with a Done-when the code reads gets this round's Verify by code (the playbook's session verify task is no longer
     * made for it), unless one was sent since it entered or is under way, or the reader's workflow is off (sent once it is active), or this round's
     * Verify could not start twice (the stop rule: SupportRun::nextVerify's one question stands). Returns words ('' when nothing was due). Never throws.
     */
    public static function verifyOnEntry(PDO $pdo, int $id, string $tz = ''): string
    {
        // #2385 (CTO 21207): its check-then-send is one process's at a time (the Live event, the clock and a task event can meet), never two Verifys
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'tv-verify-entry-' . $id : '';
        if ($lock !== '') { $g = $pdo->prepare('SELECT GET_LOCK(?, 5)'); $g->execute([$lock]); if ((int) $g->fetchColumn() !== 1) return 'Verify: another process is sending this round\'s'; }
        try { return self::verifyOnEntryLocked($pdo, $id, $tz); }
        finally { if ($lock !== '') { try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); } catch (Throwable $x) { } } }
    }

    private static function verifyOnEntryLocked(PDO $pdo, int $id, string $tz = ''): string
    {
        try {
            require_once __DIR__ . '/SupportRun.php';
            $t = self::ticket($pdo, $id);
            if (!$t || (string) $t['status'] !== 'Verifying' || !self::codeVerifies($pdo, $t)) return '';
            [$in] = self::entry($pdo, $t);
            $q = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM support_thread WHERE ticket_id = ? AND (body LIKE 'Verify sent by code (call sv-%' OR body LIKE 'Verify sent by hand (call sv-%')"); $q->execute([$id]);
            $sentAt = (int) $q->fetchColumn(); $out = $sentAt > $in;
            $q = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM support_thread WHERE ticket_id = ? AND evidence LIKE '{\"verify_round\":%,\"next\":\"question\"}'"); $q->execute([$id]);
            $asked = (int) $q->fetchColumn();
            if ($asked > 0 && $sentAt > $asked) { self::roundAlarm($pdo, $t, ''); self::endStopTasks($pdo, $id); }   // a Verify started after the stop's question: its alarm clears and its task is done
            if (SupportRun::verifyWhy($pdo, $t) !== '') return '';   // one under way: its results come to the thread
            if (!$out && ($g = SupportRun::standingGo($pdo, $t)) && $g['call'] !== '') {   // #2393: an earlier round's Go stands (same Done-when, no rework since): not verified again; only the reply is open
                $q = $pdo->prepare('SELECT at FROM support_thread WHERE id = ?'); $q->execute([(int) $g['sent']]);
                self::roundNote($pdo, $id, $in, 'standing ' . $g['call'], 'Verify is not sent again: ' . $g['by'] . ', sent ' . (string) $q->fetchColumn() . ' UTC, read every item of this Done-when Go; nothing has been reworked or gone live since, so its Go stands for this round (Tier IV, move 21336); the reply is the step left.', $tz);
                return self::passAfterReply($pdo, $t, $in, $tz);
            }
            if ($out) {
                $lost = self::lostCall($pdo, $id, $in);   // CTO, Build round 1: a call whose workflow died before any result (past SupportRun::VERIFY_WAIT_MIN)
                if ($lost === '') return self::passAfterReply($pdo, $t, $in, $tz);   // this round's Verify came back: its Go may have come before the reply
                self::roundNote($pdo, $id, $in, 'lost ' . $lost, 'Verify returned no result (call ' . $lost . '): its run ended or was lost before it wrote one; it is sent once more, then the Project Manager is asked.', $tz);
            }
            $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND id > ? AND (body LIKE 'Verify could not start (call sv-%' OR body LIKE 'Verify returned no result (call sv-%')"); $q->execute([$id, $in]);
            if ((int) $q->fetchColumn() > SupportRun::RETRIES) {   // the stop rule: once more, then ONE question to the Project Manager and an alert, said once a round
                $qu = 'Verify by code could not start, or returned no result, ' . (SupportRun::RETRIES + 1) . ' times this round (see the lines above): press Verify now once its cause is fixed, or change the Done-when?';
                if (self::roundNote($pdo, $id, $in, 'question', 'Question to the Project Manager: ' . $qu, $tz)) self::roundAlarm($pdo, $t, 'Verify by code could not start, or returned no result, ' . (SupportRun::RETRIES + 1) . ' times');
                return 'stopped: one question to the Project Manager';
            }
            if (($off = SupportRun::runnerOff(SupportRun::VERIFY_RUNNER)) !== '') {
                self::roundNote($pdo, $id, $in, 'runner', 'Verify waits: ' . $off . '; it is sent once the workflow is active (the clock\'s catch-up sends it).', $tz);
                return 'Verify waits: ' . $off;
            }
            return SupportRun::verifyNow($pdo, $id, 'the system', 'the ticket is in Verifying: Verify by code reads its Done-when (#2377)', $tz);
        } catch (Throwable $x) { return 'Verify not sent: ' . mb_substr($x->getMessage(), 0, 200); }
    }

    /** #2377: the newest Verify sent since $in when it wrote no result at all (no item or summary line) and is no longer under way; '' otherwise. */
    private static function lostCall(PDO $pdo, int $id, int $in): string
    {
        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND id > ? AND (body LIKE 'Verify sent by code (call sv-%' OR body LIKE 'Verify sent by hand (call sv-%') ORDER BY id DESC LIMIT 1"); $q->execute([$id, $in]);
        if (!preg_match('/^Verify sent by (?:code|hand) \((call (sv-[\w-]+))\)/', (string) $q->fetchColumn(), $m)) return '';
        $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND (body LIKE ? OR body LIKE ?)'); $q->execute([$id, '%Verify by code (call ' . $m[2] . ')%', 'Verify item % (call ' . $m[2] . '): %']);
        return (int) $q->fetchColumn() > 0 ? '' : $m[2];
    }

    /**
     * #2377 (ADR manager, Planning round 2): this round's Verify by code came back every item Go (the Unread ones read Go by their reader) before the
     * reply was delivered, so verify_pass was refused then. Once the reply is delivered, the round passes by code: no button, no second Verify. The
     * code's own pass does it (SupportRun::afterRead with the round's newest done reader task), else verify_pass with the items' evidence. Returns words.
     */
    private static function passAfterReply(PDO $pdo, array $t, int $in, string $tz): string
    {
        $id = (int) $t['id'];
        if (!($g = SupportRun::standingGo($pdo, $t)) || $g['call'] === '') return '';   // no Go stands yet (a No-go, an Unread item without its reader's Go, a newer Done-when): it waits, as before
        if (!self::hasDeliveredReply($pdo, $id)) {   // #2393: the Reply step's runner drafts it from that Go, at once
            $d = SupportRun::autoReply($pdo, $id, $tz);
            $now = self::ticket($pdo, $id);
            if ($now && (string) $now['status'] !== 'Verifying') return 'Verifying → ' . $now['status'] . ' (the reply: ' . $d['state'] . ')';   // its finish already passed the round
            if (!self::hasDeliveredReply($pdo, $id)) return 'the reply: ' . $d['state'] . ': ' . $d['words'];
            $t = $now ?: $t;
        }
        if ($g['reader'] > 0) {   // its Unread items were read Go by their readers: the readers' own pass (#2377), said once if refused
            $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND evidence = ?'); $q->execute([$id, (string) json_encode(['verify_round' => $in, 'next' => 'read pass ' . $g['call']])]);
            if ((int) $q->fetchColumn() > 0) return '';   // its pass was already tried after the reply and refused: said once (CTO, Build round 1)
            $w = SupportRun::afterRead($pdo, $g['reader']);
            if ($w !== '' && strpos($w, 'waiting for') !== 0 && (string) self::ticket($pdo, $id)['status'] === 'Verifying') self::roundNote($pdo, $id, $in, 'read pass ' . $g['call'], $g['by'] . ': every item Go and the reply delivered, but the round could not pass (' . mb_substr($w, 0, 300) . '). Next: the Project Manager reads it.', $tz);
            return $w;
        }
        $by = $g['by'];
        try {
            $m = self::apply($pdo, $id, 'verify_pass', ['items' => $g['items'], 'reason' => $by . ': every Done-when item Go, and the reply is ' . self::replyWord($pdo, $id)], 'the system (' . $by . ')', $tz);
            self::line($pdo, $id, 'action', 'the system', mb_substr($by . ': every Done-when item is Go and the reply is ' . self::replyWord($pdo, $id) . ', so the round passes (' . $m['from'] . ' → ' . $m['to'] . ').', 0, 1000));
            return $m['from'] . ' → ' . $m['to'];
        } catch (RuntimeException $x) {
            self::roundNote($pdo, $id, $in, 'pass ' . $g['call'], $by . ': every Done-when item is Go, but the round could not pass: ' . mb_substr($x->getMessage(), 0, 300) . ' Next: the Project Manager reads it.', $tz);
            return 'not moved: ' . mb_substr($x->getMessage(), 0, 200);
        }
    }

    /** #2377: a thread line said once for this round of Verifying ($in: its entry line; $key names the wait). True when it was said now. */
    private static function roundNote(PDO $pdo, int $id, int $in, string $key, string $body, string $tz): bool
    {
        $ev = (string) json_encode(['verify_round' => $in, 'next' => $key]);
        $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND evidence = ?'); $q->execute([$id, $ev]);
        if ((int) $q->fetchColumn() > 0) return false;
        self::line($pdo, $id, 'action', 'the system', mb_substr($body, 0, 1000), '', '', $tz, null, '', $ev);
        return true;
    }

    /** #2377: the Control board's alarm for a ticket whose Verify by code stopped (where the board is); $what '' clears it (a Verify started since). Never throws. */
    private static function roundAlarm(PDO $pdo, array $t, string $what): void
    {
        if ($what !== '') $what = self::outWords($t, $what, 'Verify by code stopped');   // 22519 (7): the alarm carries a private ticket's number only
        try {
            if (is_file(__DIR__ . '/ControlAlarms.php')) {
                require_once __DIR__ . '/ControlAlarms.php';
                if ($what === '') { if (ControlAlarms::openOf($pdo, 'support:verify:' . (int) $t['id'])) ControlAlarms::clear($pdo, 'support:verify:' . (int) $t['id'], 'a Verify by code started since (#2377)'); }
                else ControlAlarms::raise($pdo, 'support:verify:' . (int) $t['id'], 'support queue', 'high', 'process', 'Verify by code stopped', mb_substr($what, 0, 400), 'Open the ticket: fix the cause and press Verify now, or change the Done-when', (string) ($t['ticket_no'] ?? ''), [], true, true, 'support-queue');
            }
        } catch (Throwable $x) { }
        if ($what === '') return;
        try {   // its own try: a task that can't be made never skips the alarm (Release & QA, #2377)
            SupportQueue::addTask($pdo, (int) $t['id'], self::STOP_TASK . ' fix the cause and press Verify now, or change the Done-when', 'task', 'Project Manager', 'the system');   // the failure is a task on its own ticket, never a new ticket (0184 §5, FAILURE-IS-A-TICKET)
        } catch (Throwable $x) { self::line($pdo, (int) $t['id'], 'action', 'the system', mb_substr('Verify by code stopped, and its task for the Project Manager could not be made: ' . $x->getMessage() . '. Next: the Project Manager answers the question above.', 0, 1000)); }
    }

    /** #2377: the stop's task, said in these words. */
    public const STOP_TASK = 'Verify by code stopped:';

    /**
     * #2377 (Release & QA, after #844): the stop's task ends by code once what it asks for has happened: a Verify by code sent after the stop's
     * question (Done, with that call), or the ticket gone on from Verifying without one (Withdrawn). Returns how many ended. Never throws.
     */
    public static function endStopTasks(PDO $pdo, int $id): int
    {
        try {
            $q = $pdo->prepare("SELECT id, at FROM support_tasks WHERE ticket_id = ? AND task LIKE ? AND status NOT IN ('Done', 'Withdrawn')"); $q->execute([$id, self::STOP_TASK . '%']);
            $open = $q->fetchAll(PDO::FETCH_ASSOC); if (!$open) return 0;
            $t = self::ticket($pdo, $id); if (!$t) return 0;
            $q = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM support_thread WHERE ticket_id = ? AND evidence LIKE '{\"verify_round\":%,\"next\":\"question\"}'"); $q->execute([$id]); $asked = (int) $q->fetchColumn();
            $q = $pdo->prepare("SELECT id, body FROM support_thread WHERE ticket_id = ? AND id > ? AND (body LIKE 'Verify sent by code (call sv-%' OR body LIKE 'Verify sent by hand (call sv-%') ORDER BY id DESC LIMIT 1"); $q->execute([$id, $asked]);
            $sent = $q->fetch(PDO::FETCH_ASSOC);
            $call = $sent && preg_match('/\(call (sv-[\w-]+)\)/', (string) $sent['body'], $m) ? $m[1] : '';
            if ($call === '' && (string) $t['status'] === 'Verifying') return 0;   // still stopped: the task stands
            $n = 0;
            foreach ($open as $k) {
                $pdo->prepare("UPDATE support_tasks SET status = ?, done_at = ?, call_id = '', evidence = ?, next_step = '' WHERE id = ?")->execute([$call !== '' ? 'Done' : 'Withdrawn', self::now(),
                    $call !== '' ? 'Verify by code started again (call ' . $call . ')' : 'Withdrawn: the ticket went on to ' . $t['status'] . ' without a stopped Verify', (int) $k['id']]);
                self::line($pdo, $id, 'action', 'the system', 'Task #' . (int) $k['id'] . ' ' . ($call !== '' ? 'done by code: Verify by code started again (call ' . $call . ')' : 'withdrawn by code: the ticket went on to ' . $t['status']) . '.');
                $n++;
            }
            return $n;
        } catch (Throwable $x) { return 0; }
    }

    /** '' when the ticket's current status has done what it is for; else why not (in words). */
    public static function phaseWhy(PDO $pdo, array $t): string
    {
        $st = (string) $t['status']; $tasks = self::tasksOf($pdo, (int) $t['id']);
        if ($st === 'Verifying' && self::codeVerifies($pdo, $t)) return 'Verify by code moves it: every Done-when item Go (by code, or an Unread one by its reader)';   // #2377: no task's "done" passes a round the code reads
        if (!$tasks) return 'it has no tasks';
        $open = count(array_filter($tasks, fn ($k) => !in_array((string) $k['status'], ['Done', 'Withdrawn'], true) && strpos((string) $k['task'], 'Resolve task #') !== 0));
        if ($open > 0) return $open . ' task' . ($open === 1 ? '' : 's') . ' not done';
        [, $from, $since] = self::entry($pdo, $t);
        if ($st !== 'Diagnosing') {
            require_once __DIR__ . '/SupportIntake.php';
            $parts = []; foreach (SupportIntake::stepsFor((string) $t['category']) as $s) if ($s['status'] === $st) $parts[] = $s['part'];
            $mine = array_filter($tasks, function ($k) use ($parts, $since) { foreach ($parts as $p) if ((string) $k['task'] === $p || strpos((string) $k['task'], $p . ' (') === 0) return true; return in_array((string) $k['task'], $since, true); });
            if (!$mine) return 'no step of ' . $st . ' applies on its own: add the task the request needs (⋯ Add a task)';
        }
        if ((self::REWORK[$from] ?? '') === $st && !$since) return 'it came back from ' . $from . ': add the task that fixes it (⋯ Add a task)';
        return '';
    }

    /**
     * The role a ticket at $tier waits on (Jason, 2026-12-24, #2263 move 20666, quoted: "Why do you make me the thing the system relies on, unless you
     * are using me here because it's tier 5."): Tiers I and II the Project Manager, III the CEO, IV the Tier IV executive (the Senior CEO); only Tier V
     * names Jason (the Founder), and it reaches him as a Decision Brief through the CEO (R20; decisions/0184 note of 2026-12-18).
     */
    public static function roleAt(int $tier): string
    {
        if ($tier >= 5) return 'Jason (the Founder), as a Decision Brief through the CEO';
        if ($tier === 4) return 'the Tier IV executive (the Senior CEO)';
        if ($tier === 3) return 'the CEO';
        return 'the Project Manager';
    }

    /**
     * An open wait's "Waiting on: …" (Jason, 2026-12-24, #2263 move 20668: "completed shouldn't have waiting on roles"): an Escalated ticket names
     * the role at its tier and its question (the reason its move into Escalated kept); a Pending one what it waits on and its detail. '' for any
     * other status: never on a Resolved or Closed ticket (done means Resolved, move 20669).
     */
    public static function waitingOn(PDO $pdo, array $t, bool $jason = false): string
    {
        if (($t['merged_into'] ?? null) === null && !in_array((string) ($t['status'] ?? ''), ['', 'Resolved', 'Closed'], true)) {   // #2456: the reminder couldn't be delivered: the CEO tells him, whatever the ticket's tier
            require_once __DIR__ . '/FounderMail.php';
            if (($k = FounderMail::openTask($pdo, (int) $t['id'])) !== null) {
                $q = $pdo->prepare("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = ? AND id <> ? AND status NOT IN ('Done', 'Withdrawn')"); $q->execute([(int) $t['id'], (int) $k['id']]);
                $asks = self::founderQuestions($pdo, $t); $alone = (int) $q->fetchColumn() <= count(array_filter($asks, fn ($x) => $x['task'] > 0)) && count($asks) < 2;
                return 'Waiting on: the CEO, to tell Jason another way that a question waits for his answer (task #' . (int) $k['id'] . ', which ' . ((string) $k['status'] === 'Running' ? 'is running now' : 'runs ' . self::founderWhen($pdo, (int) $t['id'])) . ').' . ($alone && !$jason ? ' Nobody else needs to do anything.' : '');
            }
        }
        if ((string) ($t['status'] ?? '') === 'Pending') {
            $k = (string) ($t['pending_kind'] ?? ''); $d = self::one((string) ($t['pending_detail'] ?? ''));
            if ($k === self::FOUNDER_KIND && ($w = self::founderWait($pdo, $t)) !== null) $d = self::founderWaitWords($w)[1];   // #2445: what is open now, never the count kept when the wait began
            return $k === '' && $d === '' ? '' : 'Waiting on: ' . (self::PENDING[$k] ?? 'a named action') . ($d !== '' ? ', ' . mb_strimwidth($d, 0, 200, '…') : '');
        }
        if ((string) ($t['status'] ?? '') !== 'Escalated') return '';
        if (($back = self::backFromWait($pdo, $t, $jason)) !== '') return $back;
        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = 'Escalated' AND " . self::NOT_A_RETURN . ' ORDER BY id DESC LIMIT 1'); $q->execute([(int) $t['id']]);
        $b = (string) $q->fetchColumn();
        $b = trim((string) preg_replace('/\s*\((?:now tier [IV]+|now [A-Za-z]+; the tier stays [IV]+)\)\s*$/', '', (string) preg_replace('/^(?:Escalated|' . preg_quote(self::EVENT_WORDS['time_exceeded'], '/') . '):\s*/', '', $b)));
        if ((int) $t['tier'] >= 5 && ($a = self::founderAsked($pdo, (int) $t['id'])) !== null && $a['open']) $b = $a['q'];   // #2445: the question, never the clock's line on top of it
        $role = self::roleAt((int) $t['tier']); $role = strtoupper(substr($role, 0, 1)) . substr($role, 1);
        return 'Waiting on: ' . $role . ($b !== '' ? ', ' . mb_strimwidth(self::one($b), 0, 200, '…') : '');
    }

    // ---- #2527 (support queue release 3a; design #2487 v5, move 22429): the one true line ---------------------------------------------------------
    // One function says where a ticket stands for the list's row and the top of the ticket, worked out on each load (audit A1, A8), so the two never differ.

    /** The short name of the role a ticket at $tier waits on (roleAt's first words). */
    private static function roleShort(int $tier): string
    {
        return $tier >= 5 ? 'Jason' : ($tier === 4 ? 'the Tier IV executive' : ($tier === 3 ? 'the CEO' : 'the Project Manager'));
    }

    /** Who holds the ticket's open "Answer the escalation" task ("the CEO"); with none, the role at its tier (roleAt). The CTO, #2527: the line names who will really answer. */
    private static function answerHolder(PDO $pdo, int $id, int $tier): string
    {
        $q = $pdo->prepare("SELECT agent FROM support_tasks WHERE ticket_id = ? AND task LIKE 'Answer the escalation%' AND status IN ('Queued', 'Running', 'No-go') ORDER BY id DESC LIMIT 1"); $q->execute([$id]);
        $a = self::one((string) $q->fetchColumn());
        return $a !== '' ? (preg_match('/^(the |Jason)/i', $a) ? $a : 'the ' . $a) : self::roleShort($tier);
    }

    /** "4 hours over", "35 minutes", "2 days": a span of seconds in words, whole units, rounded down. */
    public static function span(int $sec): string
    {
        $sec = max(0, $sec);
        [$n, $u] = $sec < 3600 ? [intdiv($sec, 60), 'minute'] : ($sec < 172800 ? [intdiv($sec, 3600), 'hour'] : [intdiv($sec, 86400), 'day']);
        return $n . ' ' . $u . ($n === 1 ? '' : 's');
    }

    /**
     * "Late by N days" from the ticket's own due date (due by the end of that day, UTC), "Due today", "in N days"; '' when it is Resolved, Closed or has
     * no due date. Moves 22223 and 22354: words under Due, never a view, filter or count.
     */
    public static function lateness(array $t, ?string $now = null): string
    {
        if (in_array((string) ($t['status'] ?? ''), ['Resolved', 'Closed'], true) || ($t['merged_into'] ?? null) !== null || trim((string) ($t['due_at'] ?? '')) === '') return '';
        $at = strtotime((string) $t['due_at'] . ' UTC'); if ($at === false || $at <= 0 || strpos((string) $t['due_at'], '0000-00-00') === 0) return '';   // an imported zero or unreadable date is no due date
        $due = strtotime(gmdate('Y-m-d', $at) . ' 00:00:00 UTC');
        $today = strtotime(gmdate('Y-m-d', $now === null ? time() : (int) strtotime($now . ' UTC')) . ' 00:00:00 UTC');
        $d = (int) round(($today - $due) / 86400);
        if ($d > 0) return 'Late by ' . $d . ' day' . ($d === 1 ? '' : 's');
        return $d === 0 ? 'Due today' : 'in ' . -$d . ' day' . ($d === -1 ? '' : 's');
    }

    /**
     * Where a ticket stands, for the list's row and the top of the ticket (#2527; design #2487 audit A1, A5, A8; moves 22217, 22223, 22274):
     * ['kind' => done|running|stopped|waiting|late_step|new|queued|idle|unknown, 'line' => the sentence, 'who' => who it waits for ('' when nobody),
     *  'since' => UTC 'Y-m-d H:i:s' the state began, 'over' => "N hours over" past its status's time allowed ('' when not), 'late' => lateness(),
     *  'next' => what happens next ('' when nothing), 'tasks' => taskCounts(), 'running' => a task on it is running now (the progress wheel, #2333)].
     * $viewer ('' | 'pm' | 'founder' | 'ceo'): the one it waits for reads "you". Reads only; never throws (a failed read says so, never a wrong line).
     */
    public static function standing(PDO $pdo, array $t, string $viewer = ''): array
    {
        {   // #2525 (release 1): staff outside a restricted ticket, and its maker, get its status and owner only; nothing hidden is built at all (Release & QA 5). Fails closed (the CTO, 22847/22848): no access(), or one that throws, reads as 'outside'
            $a = 'outside';
            if (method_exists(self::class, 'access')) { try { $a = (string) call_user_func([self::class, 'access'], $pdo, $t); } catch (Throwable $x) { $a = 'outside'; } }
            if ($a !== 'full') return ['kind' => 'private', 'line' => (string) ($t['status'] ?? '') . ' · ' . ((string) ($t['assigned'] ?? '') !== '' ? (string) $t['assigned'] : 'Unassigned'),
                'who' => '', 'since' => '', 'over' => '', 'late' => '', 'next' => '', 'tasks' => null, 'running' => self::liveCall($pdo, (int) ($t['id'] ?? 0))];   // the wheel stays: it carries no words (#2525); no count, never "No tasks yet" (Release & QA 1)
        }
        return self::standingFull($pdo, $t, $viewer);
    }

    /** A task on the ticket whose call is live: working()'s first clause (ADR C, move 22470), the wheel's one rule. Never throws. */
    private static function liveCall(PDO $pdo, int $id): bool
    {
        try {
            require_once __DIR__ . '/SupportRun.php';
            $q = $pdo->prepare("SELECT call_id FROM support_tasks WHERE ticket_id = ? AND status IN ('Queued', 'Running') AND call_id LIKE 'st-%'"); $q->execute([$id]);
            $old = gmdate('ymdHis', time() - SupportRun::LOST_CALL_MIN * 60);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $c) if ((string) substr((string) $c, strrpos((string) $c, '-') + 1) > $old) return true;
        } catch (Throwable $x) { }
        return false;
    }

    private static function standingFull(PDO $pdo, array $t, string $viewer): array
    {
        $id = (int) ($t['id'] ?? 0); $st = (string) ($t['status'] ?? '');
        $s = ['kind' => 'idle', 'line' => '', 'who' => '', 'since' => (string) ($t['status_at'] ?? ''), 'over' => '', 'late' => self::lateness($t), 'next' => '', 'tasks' => [0, 0], 'running' => false];
        $me = ['pm' => 'the Project Manager', 'founder' => 'Jason', 'ceo' => 'the CEO'][$viewer] ?? '';
        $for = fn (string $who) => 'Waiting for ' . ($who !== '' && $who === $me ? 'you' : $who);
        try {
            self::ensure($pdo); require_once __DIR__ . '/SupportRun.php'; require_once __DIR__ . '/FounderMail.php';
            if (($t['merged_into'] ?? null) !== null) {
                $k = self::ticket($pdo, (int) $t['merged_into']);
                return ['kind' => 'done', 'line' => 'Merged into ' . ($k ? (string) $k['ticket_no'] : 'another ticket') . ': its work goes on there'] + $s;
            }
            $s['tasks'] = self::taskCounts($pdo, $id);
            if ($st === 'Resolved') return ['kind' => 'done', 'line' => 'Resolved: it closes when the requester confirms, or after 3 days', 'next' => 'the requester confirms'] + $s;
            if ($st === 'Closed') return ['kind' => 'done', 'line' => 'Closed'] + $s;
            $tasks = self::tasksOf($pdo, $id);
            $old = gmdate('ymdHis', time() - SupportRun::LOST_CALL_MIN * 60);
            $sent = fn (array $k) => strpos((string) $k['call_id'], 'st-') === 0 && (string) substr((string) $k['call_id'], strrpos((string) $k['call_id'], '-') + 1) > $old;
            $run = null; foreach ($tasks as $k) if (in_array((string) $k['status'], ['Queued', 'Running'], true) && $sent($k)) { $run = $k; break; }   // working()'s first clause only (ADR C, move 22470)
            $s['running'] = $run !== null;   // #2333: only while a task's call is live, never as decoration, never the pause or a Verify read
            $cut = fn (string $x, int $w = 200) => mb_strimwidth(self::one($x), 0, $w, '…');
            if ($st === 'Pending' || $st === 'Escalated') {
                $w = self::waitingOn($pdo, $t, $viewer === 'founder'); $body = (string) preg_replace('/^Waiting on: /', '', $w);
                if ($st === 'Pending') {
                    $pk = (string) ($t['pending_kind'] ?? '');
                    $who = $pk === self::FOUNDER_KIND ? 'Jason' : (['requester' => 'the requester', 'ticket' => 'another ticket', 'service' => 'an outside service', 'date' => 'a scheduled date'][$pk] ?? '');
                    $what = (string) preg_replace('/^' . preg_quote((string) (self::PENDING[$pk] ?? '-'), '/') . ',?\s*/', '', $body);
                    if (FounderMail::openTask($pdo, $id) !== null) { $who = 'the CEO'; $what = $body; }
                    $s['next'] = $pk === 'requester' ? 'a reminder after 2 days; it closes after 7 with no reply' : ($pk === 'date' ? 'it goes back when the date comes' : '');
                    if ($who === 'Jason' && $who === $me) $what = (string) preg_replace('/\bhis\b/u', 'your', $what);   // #2537 (PM's design condition 1): his own line says "your", never a guessed pronoun
                    return ['kind' => 'waiting', 'who' => $who, 'line' => $for($who !== '' ? $who : 'a named action') . ($what !== '' ? ': ' . $cut($what) : '')] + $s;
                }
                $five = (int) $t['tier'] >= 5 && !empty((self::founderAsked($pdo, $id) ?? [])['open']);
                $clock = !$five && !self::questionOpen($pdo, $t) && strpos($w, 'Waiting on: task') !== 0 && FounderMail::openTask($pdo, $id) === null;   // ADR A (move 22470): no open question, whatever escalated it (0184's note, move 22223)
                if ($clock) {   // a step ran out of time and nobody asked a question (moves 22223, 22274): display only
                    $who = 'the Project Manager'; $over = self::overBy($pdo, $t, true);
                    $al = self::ALLOWED['Escalated'][self::windowPriority($pdo, $t)] ?? 0; $ran = (int) strtotime((string) $t['status_at'] . ' UTC') + (int) $al * 60; $dueAt = gmdate('Y-m-d H:i:s', min($ran, time()));   // never a time still to come (Release & QA 6)
                    return ['kind' => 'late_step', 'who' => $who, 'over' => $over, 'since' => $dueAt, 'line' => 'Late step: no question is open. ' . ($me === $who ? 'You restart it.' : 'The Project Manager restarts it.'),
                        'next' => 'Restart it, and it goes back at once to where it was'] + $s;
                }
                $who = FounderMail::openTask($pdo, $id) !== null ? 'the CEO' : self::answerHolder($pdo, $id, (int) $t['tier']);   // the CTO's Tier IV ruling on #2527: the holder of the answer task, else roleAt
                $role = self::roleAt((int) $t['tier']); $role = strtoupper(substr($role, 0, 1)) . substr($role, 1);   // as waitingOn writes it
                $what = strpos($body, $role . ', ') === 0 ? substr($body, strlen($role) + 2) : (strpos($body, $role) === 0 ? '' : $body);
                if ($who === 'the CEO' && strpos($what, 'the CEO, ') === 0) $what = substr($what, 9);   // the reminder task's own words name the CEO first (Release & QA 9)
                $s['over'] = self::overBy($pdo, $t);
                $s['next'] = $who . ' answers it here; the ticket then goes back to where it was';
                return ['kind' => 'waiting', 'who' => $who, 'line' => $for($who) . ($what !== '' ? ': ' . $cut($what) : '')] + $s;
            }
            if ($run !== null) return ['kind' => 'running', 'who' => '', 'since' => (string) $run['at'], 'line' => 'Running now: ' . ((string) $run['agent'] !== '' ? (string) $run['agent'] . ', ' : '') . 'task #' . (int) $run['id'] . ': ' . $cut((string) $run['task'], 160)] + $s;
            foreach ($tasks as $k) if ((string) $k['status'] === 'No-go') {
                $who = 'the Project Manager';
                return ['kind' => 'stopped', 'who' => $who, 'since' => (string) $k['at'], 'over' => self::overBy($pdo, $t), 'line' => 'Stopped: task #' . (int) $k['id'] . ($k['next_step'] !== '' ? ': ' . $cut((string) $k['next_step']) : ''), 'next' => ($me === $who ? 'you' : $who) . ' answer' . ($me === $who ? '' : 's') . ' its one question'] + $s;
            }
            $queued = array_filter($tasks, fn ($k) => (string) $k['status'] === 'Queued');
            $over = self::overBy($pdo, $t);
            if ($st === 'Incoming' && !array_filter($tasks, fn ($k) => in_array((string) $k['status'], ['Running', 'Done', 'No-go'], true))) return ['kind' => 'new', 'over' => $over, 'line' => 'New: waiting to be picked up', 'next' => 'its first task starts on its turn'] + $s;
            if ($queued) {
                $p = SupportRun::paused($id, $pdo);
                return ['kind' => 'queued', 'over' => $over, 'line' => $p !== '' ? 'Queued: held by the queue\'s pause' : 'Queued: its next task starts on its turn', 'next' => $p !== '' ? 'a release starts the queue again' : ''] + $s;
            }
            foreach ($tasks as $k) if ((string) $k['status'] === 'Running') return ['kind' => 'queued', 'over' => $over, 'line' => 'Running, not heard from: task #' . (int) $k['id'] . ' is checked again within minutes', 'next' => 'it is sent again once, then the Project Manager is asked'] + $s;   // a stale call before lostCalls takes it (Release & QA 8)
            $why = self::phaseWhy($pdo, $t);
            return ['kind' => 'idle', 'who' => $why !== '' ? 'the Project Manager' : '', 'over' => $over, 'line' => $why === 'it has no tasks' ? 'No tasks yet' : ($why !== '' ? 'No task is open: ' . $why : 'Its work is done here; code moves it on'), 'next' => ''] + $s;   // #2587: a ticket with no tasks reads "No tasks yet", never "No task is open: it has no tasks"
        } catch (Throwable $x) {
            error_log('support standing ' . $id . ': ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'support-standing-read', 'what' => 'The support queue\'s one line could not be read for a ticket', 'component' => 'support-queue', 'detail' => 'Ticket id ' . $id . ': ' . mb_substr($x->getMessage(), 0, 240) . '. Next: the IT manager looks at SupportQueue::standing; the page says "Its state couldn\'t be read just now" meanwhile.'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
            return ['kind' => 'unknown', 'line' => 'Its state couldn\'t be read just now. Reload in a minute.'] + $s;
        }
    }

    /** How far a ticket is past its status's time allowed (ALLOWED, the priority a person set, from its last activity): "N hours over", or ''. */
    private static function overBy(PDO $pdo, array $t, bool $stepOnly = false): string
    {
        $allowed = self::ALLOWED[(string) $t['status']][self::windowPriority($pdo, $t)] ?? null;
        if ($allowed === null) return '';
        $from = $stepOnly ? (string) $t['status_at'] : self::lastActivity($pdo, $t);
        $sec = time() - (int) strtotime($from . ' UTC') - $allowed * 60;
        return $sec >= 60 ? self::span($sec) . ' over' : '';
    }

    // ---- #2445: the wait on Jason (the Founder) -----------------------------------------------------------------------------------------------
    // When all that is left on a ticket is his answer to the CEO's Decision Brief, code sets it Pending (FOUNDER_KIND), so the queue's turn passes on, and
    // brings it back as soon as that isn't so. Decisions/0184's note of 2026-12-25; Tier IV rulings, moves 21892, 21931, 21968, 21976, 22000.

    /** Leaves out a status line that only brings a ticket back from this wait: that is never a new entry into its status. */
    public const NOT_A_RETURN = "COALESCE(evidence, '') NOT LIKE '%\"founder_wait\":\"over\"%'";
    public const HIGHER_WHY = '"The higher tier acted" can\'t be used while a Tier V question is open: only Jason\'s ruling, on his own login, closes it.';

    /** Does this next step ask Jason, and only him, one question (move 22000)? Its three forms: "Question to Jason: …", with a bracket before the colon, and after "No-go: <why> · ". */
    /** Him, as a CEO's brief may address him: Jason, the Founder, both together, "via the CEO", and a bracket. Never "Jason Smith" or "Jason's assistant". */
    private const TO_HIM = '(?:Jason(?:,? the Founder)?|(?:the )?Founder(?:,? Jason)?)(?:,? via [^:()]{1,40})?(?: \([^)]*\))?';
    public static function asksFounder(string $next): bool
    {
        return preg_match_all('/(?:^| · )Question to /u', $next) === 1 && preg_match('/^(?:No-go: .*? · )?Question to ' . self::TO_HIM . ':/iu', $next) === 1;
    }
    /** Is it the CEO's own task? Another role's question to him is not a Decision Brief. */
    public static function isCeo(string $agent): bool { return preg_match('/^(the )?CEO$/i', self::one($agent)) === 1; }

    /** The CEO's briefs on this ticket he hasn't answered, in any status: [['id', 'task', 'q' => the question as written, 'line' => its thread line's id], …], oldest first. */
    public static function openBriefs(PDO $pdo, int $id): array
    {
        require_once __DIR__ . '/SupportRun.php';
        $q = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND status = 'No-go' ORDER BY id"); $q->execute([$id]); $o = []; $own = null;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $k) {
            if (!self::isCeo((string) $k['agent']) || !self::asksFounder((string) $k['next_step'])) continue;
            $line = (int) (SupportRun::questionLine($pdo, $k)['id'] ?? 0); $own = $own ?? SupportRun::ownRulings($pdo, $id);
            foreach ($own as $x) if ($x['brief'] === (int) $k['id'] && $x['id'] > $line) continue 2;
            $o[] = ['id' => (int) $k['id'], 'task' => (string) $k['task'], 'q' => (string) $k['next_step'], 'line' => $line];
        }
        return $o;
    }

    /** The ticket's newest question that put it in Escalated: ['id' => its line, 'open' => bool, 'by', 'q' => its words], or null. */
    /** Each time a ticket's question was opened or answered, oldest first (#2445). The one reader of that mark: only a status line's own evidence, or his ruling's, is one; a result that quotes it is not. */
    public static function questionMarks(PDO $pdo, int $id): array
    {
        $q = $pdo->prepare("SELECT id, kind, agent, body, evidence, undo_data FROM support_thread WHERE ticket_id = ? AND evidence LIKE '%\"question\":%' ORDER BY id"); $q->execute([$id]); $o = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) {
            if ((string) $l['kind'] !== 'status' && ((json_decode((string) $l['undo_data'], true) ?: [])['own'] ?? false) !== true) continue;
            $e = json_decode((string) $l['evidence'], true); $v = is_array($e) ? ($e['question'] ?? null) : null; if (!in_array($v, ['open', 'answered'], true)) continue;
            $o[] = ['id' => (int) $l['id'], 'agent' => (string) $l['agent'], 'body' => (string) $l['body'], 'open' => $v === 'open', 'clock' => str_starts_with((string) $l['body'], self::EVENT_WORDS['time_exceeded'])];
        }
        return $o;
    }
    /** A Tier V question that is open and whose Decision Brief was sent (its answer task is Done), or null. */
    private static function askedSent(PDO $pdo, array $t): ?array
    {
        $asked = (int) $t['tier'] >= 5 ? self::founderAsked($pdo, (int) $t['id']) : null; if ($asked === null || !$asked['open']) return null;
        $q = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND status = 'Done' AND task LIKE 'Answer the escalation%(Tier V%'"); $q->execute([(int) $t['id']]);
        return array_filter($q->fetchAll(PDO::FETCH_ASSOC), fn ($k) => SupportRun::addedLine($pdo, $k) > $asked['id']) ? $asked : null;
    }
    public static function founderAsked(PDO $pdo, int $id): ?array
    {
        $l = null; $open = false;
        foreach (self::questionMarks($pdo, $id) as $m) { if (!$m['open']) $open = false; elseif (!$m['clock']) { $l = $m; $open = true; } }
        if ($l === null) return null;
        $w = trim((string) preg_replace(['/^(?:Escalated|' . preg_quote(self::EVENT_WORDS['time_exceeded'], '/') . '):\s*/', '/\s*\((?:now tier [IV]+|now [A-Za-z]+; the tier stays [IV]+)\)\s*$/'], '', self::one((string) $l['body'])));
        return ['id' => (int) $l['id'], 'open' => $open, 'by' => (string) $l['agent'], 'q' => $w];
    }

    /** The thread line on which he was asked last (#2456): the brief's question (its task), or the Tier V question (0); again when his answer is undone or the closed ticket is reopened. 0: not a question on this ticket. */
    public static function founderAskedOn(PDO $pdo, int $id, int $task): int
    {
        require_once __DIR__ . '/SupportRun.php';
        if ($task > 0) { $k = SupportRun::task($pdo, $task); $line = $k && (int) $k['ticket_id'] === $id ? (int) (SupportRun::questionLine($pdo, $k)['id'] ?? 0) : 0; }
        else $line = (int) (self::founderAsked($pdo, $id)['id'] ?? 0);
        if ($line < 1) return 0;
        $q = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND from_status = 'Closed' AND id > ?"); $q->execute([$id, $line]); $n = max($line, (int) $q->fetchColumn());
        $q = $pdo->prepare("SELECT id, undo_data FROM support_thread WHERE ticket_id = ? AND id > ? AND undo_data LIKE '%\"own\":true%'"); $q->execute([$id, $line]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) { $u = SupportRun::undoOf($l) ?? []; if (($task > 0 ? (int) ($u['brief'] ?? 0) === $task : (int) ($u['asked'] ?? 0) > 0) && (int) ($u['undone'] ?? 0) > $n) $n = (int) $u['undone']; }
        return $n;
    }

    /** The questions that wait for his answer now, in any open status (#2456): each open brief, and the Tier V question when its brief was sent and none of the open ones is its own: [['task' (0: that question), 'b' => ['id'] or [], 'q', 'by', 'asked' => its line, 'at' => when, UTC], …]. */
    public static function founderQuestions(PDO $pdo, array $t): array
    {
        if ($t['merged_into'] !== null || in_array((string) $t['status'], ['Incoming', 'Resolved', 'Closed'], true)) return [];
        $id = (int) $t['id']; $o = []; $b = self::openBriefs($pdo, $id);
        foreach ($b as $x) $o[] = ['task' => $x['id'], 'b' => ['id' => $x['id']], 'q' => $x['q'], 'by' => 'the CEO'];
        if (!array_filter($b, fn ($x) => stripos($x['task'], 'Answer the escalation') === 0) && ($a = self::askedSent($pdo, $t)) !== null) $o[] = ['task' => 0, 'b' => [], 'q' => $a['q'], 'by' => $a['by']];
        $q = $pdo->prepare('SELECT at FROM support_thread WHERE id = ?');
        foreach ($o as $i => $x) { $o[$i]['asked'] = self::founderAskedOn($pdo, $id, $x['task']); $q->execute([$o[$i]['asked']]); $o[$i]['at'] = (string) $q->fetchColumn(); }
        return array_values(array_filter($o, fn ($x) => $x['asked'] > 0));
    }

    /** The status it went Pending from, the last time it did. */
    private static function pendedFrom(PDO $pdo, int $id): string
    {
        $q = $pdo->prepare("SELECT from_status FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = 'Pending' ORDER BY id DESC LIMIT 1"); $q->execute([$id]);
        return (string) $q->fetchColumn();
    }

    /**
     * What this ticket waits on Jason for, when that is all it waits for; else null. ['briefs' => openBriefs, 'question' => '' or the Tier V question, 'line' => that
     * question's]. From Diagnosing, Evaluating or Resolving: every unfinished task is a brief. From Escalated: every unfinished task is a brief and one of them is
     * "Answer the escalation"; or Tier V, its question open, no task unfinished and its brief sent (one Done "Answer the escalation" task, added after the question and
     * naming Tier V). It reads the same while the ticket is already Pending for him. Never while a task's call or a Verify is under way. It only reads.
     */
    public static function founderWait(PDO $pdo, array $t): ?array
    {
        $id = (int) $t['id']; $st = (string) $t['status']; $pend = $st === 'Pending';
        if ($t['merged_into'] !== null || ($pend ? (string) $t['pending_kind'] !== self::FOUNDER_KIND : !in_array($st, ['Diagnosing', 'Evaluating', 'Resolving', 'Escalated'], true))) return null;
        $q = $pdo->prepare("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = ? AND status NOT IN ('Done', 'Withdrawn')"); $q->execute([$id]); $n = (int) $q->fetchColumn();
        $esc = $st === 'Escalated' || ($pend && self::pendedFrom($pdo, $id) === 'Escalated');
        if (!$esc && $n === 0) return null;
        $b = $n > 0 ? self::openBriefs($pdo, $id) : [];
        if (count($b) !== $n) return null;   // something else is unfinished
        $asked = null;
        if ($esc) {
            if (!self::questionOpen($pdo, $t)) return null;
            if (!array_filter($b, fn ($x) => stripos($x['task'], 'Answer the escalation') === 0) && ($asked = self::askedSent($pdo, $t)) === null) return null;   // its own brief sent, alone or beside other briefs (CTO, move 22045)
        }
        if (self::verifyRunning($pdo, $t)) return null;
        return ['briefs' => $b, 'question' => $asked['q'] ?? '', 'line' => $asked['id'] ?? 0];
    }

    /** The CEO's question as he reads it: the opening that says who is asked, and what the page already says, are left off. */
    public static function founderQuote(string $q): string
    {
        $w = trim((string) preg_replace(['/^(?:No-go: .*? · )?Question to ' . self::TO_HIM . ':\s*/iu', '/^Decision \(nothing changes on the site yet\)[:.…]*\s*/iu'], '', self::one($q)));
        return mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1);
    }
    /** One text quoted inside another: its own double quotes become single ones. */
    public static function quoted(string $s): string { return '"' . str_replace('"', '\'', $s) . '"'; }
    private static function founderShort(string $q): string
    {
        $w = (string) preg_replace('/\([^)]*\)/u', '(…)', self::founderQuote($q));
        return self::quoted(mb_strimwidth(preg_match('/^.*?[?.](?=\s|$)/us', $w, $m) ? $m[0] : $w, 0, 120, '…'));
    }
    /** "now", or when the ticket's turn in the paused queue comes. */
    public static function founderWhen(PDO $pdo, int $id): string { require_once __DIR__ . '/SupportRun.php'; return SupportRun::paused($id, $pdo) === '' ? 'now' : 'when this ticket\'s turn comes'; }
    /** "#452", "#452 and #460", "#452, #460 and #470". */
    public static function taskList(array $ids): string { $n = array_map(fn ($i) => '#' . (int) $i, $ids); $last = (string) array_pop($n); return ($n ? implode(', ', $n) . ' and ' : '') . $last; }

    /** The words of a wait: [the reason of the move into Pending, its detail]. */
    public static function founderWaitWords(array $w): array
    {
        $b = $w['briefs']; $why = 'nothing else on this ticket is unfinished, and nothing is approved without Jason\'s own answer';
        if ($b && $w['question'] !== '') {   // a Tier V question and other briefs together: both are named
            $why .= '. The question: ' . self::quoted(mb_strimwidth(self::founderQuote($w['question']), 0, 160, '…')); foreach ($b as $x) $why .= (preg_match('/[?.…]"$/u', $why) ? ' ' : '. ') . 'Task #' . $x['id'] . ' asks: ' . self::founderShort($x['q']);
            return [$why, 'his ruling on the question, and his answer' . (count($b) > 1 ? 's to the CEO\'s ' . count($b) . ' briefs (tasks ' . self::taskList(array_column($b, 'id')) . ')' : ' to the CEO\'s brief (task #' . $b[0]['id'] . ')')];
        }
        if (!$b) return [$why, 'his ruling on the question: ' . self::quoted(mb_strimwidth(self::founderQuote($w['question']), 0, 160, '…'))];
        if (count($b) === 1) return [$why, 'his answer to the CEO\'s brief, task #' . $b[0]['id'] . ': ' . self::founderShort($b[0]['q'])];
        foreach ($b as $x) $why .= (preg_match('/[?.…]"$/u', $why) ? ' ' : '. ') . 'Task #' . $x['id'] . ' asks: ' . self::founderShort($x['q']);
        return [$why, 'his answers to the CEO\'s ' . count($b) . ' briefs (tasks ' . self::taskList(array_column($b, 'id')) . ')'];
    }
    private static function founderPend(array $w): array { [$why, $detail] = self::founderWaitWords($w); return ['by_code' => true, 'kind' => self::FOUNDER_KIND, 'reason' => $why, 'detail' => $detail]; }

    /** What still waits for him: other briefs, the Tier V question, or both. */
    public static function founderLeft(array $ids, bool $question, string $his = 'his'): string { return implode(', and ', array_filter([$ids ? $his . ' answer to ' . (count($ids) > 1 ? 'the others' : 'task #' . $ids[0]) : '', $question ? $his . ' ruling on the question' : ''])); }
    /** Why the wait ended, for the thread. $how: ruling, ruling_q (a Tier V question), run, withdrawn or added; $task: the brief, or the task added; $left: the briefs still open after it. */
    private static function founderOver(string $how, string $who, int $task, array $left, string $when, bool $question = false): string
    {
        $W = mb_strtoupper(mb_substr($who, 0, 1)) . mb_substr($who, 1); $one = 'the CEO\'s brief (task #' . $task . ')';
        $then = $left || $question ? ' The ticket then waits for ' . self::founderLeft(array_column($left, 'id'), $question) . '.' : ''; $order = $when === 'now' ? '' : ' The ticket takes its place in the queue\'s order again.';
        $none = 'Since the CEO last asked, Jason has recorded no ruling on it on his own login';
        return ($left || $question || $how === 'added' ? 'The wait is over for now: ' : 'The wait is over: ') . [
            'ruling' => 'Jason answered ' . $one . ' on his own login. Its task runs with his words ' . $when . '.' . $then,
            'ruling_q' => 'Jason answered the question on his own login, and it is closed.' . ($then !== '' ? $then : $order),
            'run' => $W . ' pressed Run on ' . $one . '. It runs ' . $when . '. ' . $none . '.' . $then,
            'withdrawn' => (self::isCeo($who) ? 'The CEO withdrew the brief to Jason (task #' . $task . ')' : $W . ' withdrew ' . $one) . '. ' . $none . ', and nothing was approved in his name.' . ($then !== '' ? $then : $order),
            'added' => $W . ' added a task (#' . $task . '). It runs ' . $when . '. The ticket then waits for Jason again.'][$how];
    }

    /** The act that ended the wait brings the ticket back, its line naming who and how; else derive() does it, without a name. Nothing inside a caller's transaction (the clock does it). Never throws. */
    public static function endFounderWait(PDO $pdo, int $id, string $how, string $who, string $tz = '', int $task = 0): void
    {
        if ($pdo->inTransaction() || !self::$follow || isset(self::$deriving[$id])) return;
        try {
            $t = self::ticket($pdo, $id); if (!$t || (string) $t['status'] !== 'Pending' || (string) $t['pending_kind'] !== self::FOUNDER_KIND || self::founderWait($pdo, $t) !== null) return;
            self::apply($pdo, $id, 'action_done', ['reason' => self::founderOver($how, self::one($who) !== '' ? self::one($who) : 'someone on the team', $task, array_values(array_filter(self::openBriefs($pdo, $id), fn ($x) => $x['id'] !== $task)), self::founderWhen($pdo, $id), $how !== 'ruling_q' && self::askedSent($pdo, $t) !== null)], 'the system', $tz);
        } catch (RuntimeException $x) { /* another process brought it back first */ }
        catch (Throwable $x) { self::stopped($pdo, 'The wait on Jason of ticket #' . $id . ' was not ended: ' . mb_substr($x->getMessage(), 0, 160), 'the clock\'s catch-up tries again within 5 minutes'); }
    }

    /** Escalated again after the wait: what the ticket really waits on now ('' when it didn't come back from that wait, or nothing of it is left). */
    private static function backFromWait(PDO $pdo, array $t, bool $jason): string
    {
        $id = (int) $t['id'];
        $q = $pdo->prepare("SELECT evidence FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = 'Escalated' ORDER BY id DESC LIMIT 1"); $q->execute([$id]);
        if (strpos((string) $q->fetchColumn(), '"founder_wait":"over"') === false) return '';
        require_once __DIR__ . '/SupportRun.php';
        $open = self::openBriefs($pdo, $id); $ids = array_column($open, 'id'); $his = $run = $stop = []; $own = SupportRun::ownRulings($pdo, $id);
        foreach (self::tasksOf($pdo, $id) as $k) {
            if ((string) $k['status'] === 'Done' || in_array((int) $k['id'], $ids, true)) continue;
            if ((string) $k['status'] === 'No-go') { $stop[] = $k; continue; }
            $line = (int) (SupportRun::questionLine($pdo, $k)['id'] ?? 0);
            if (array_filter($own, fn ($x) => $x['brief'] === (int) $k['id'] && $x['id'] > $line)) $his[] = (int) $k['id']; else $run[] = (int) $k['id'];
        }
        $when = self::founderWhen($pdo, $id); $q = self::askedSent($pdo, $t) !== null; $many = count($open) + (int) $q > 1; $needs = $open || $q ? implode(' and ', array_filter([$open ? (count($open) > 1 ? 'Tasks ' : 'Task ') . self::taskList($ids) : '', $q ? ($open ? 'the question' : 'The question') : ''])) . ' still need' . ($many ? '' : 's') . ' ' . ($jason ? 'your answer' : 'Jason\'s answer') . ($jason ? ': press Record ruling.' : '.') : '';
        $say = fn (array $a, string $how) => 'Waiting on: task' . (count($a) > 1 ? 's ' : ' ') . self::taskList($a) . ', which run' . (count($a) > 1 ? '' : 's') . $how . ' ' . $when . '.';
        if ($his) return $say($his, $jason ? ' with your words' : ' with Jason\'s words') . ($needs !== '' ? ' ' . $needs : '');
        if ($run) return $say($run, '') . ($open || $q ? ' Then the ticket waits for ' . ($jason ? 'you' : 'Jason') . ' again.' : '');
        if ($stop) return 'Waiting on: task #' . (int) $stop[0]['id'] . ', which has stopped: ' . ($n = mb_strimwidth(self::one((string) $stop[0]['next_step']), 0, 200, '…')) . ($needs !== '' && !preg_match('/[.!?…]["\']?$/u', $n) ? '.' : '') . ($needs !== '' ? ' ' . $needs : '');
        return '';
    }

    /** Is the question that put the ticket in Escalated still open? A ticket escalated before questions were kept is open only at Tier V (Jason's). */
    public static function questionOpen(PDO $pdo, array $t): bool
    {
        $m = self::questionMarks($pdo, (int) $t['id']);
        return $m ? end($m)['open'] : (int) $t['tier'] >= 5;
    }

    /**
     * Jason, 2026-12-19 (seven tickets sat at Escalated, Tier V, every task done): an escalation the clock made only because time passed
     * (time_exceeded) asks no one a question. Once the work has moved since the ticket entered Escalated (a task done after that moment) and
     * no task is Blocked, the escalation is answered by the work itself and the ticket goes back to where it was. A person's Escalate, with its
     * reason, still holds until it is answered; a time escalation with nothing done since still holds (the higher tier is needed).
     * #2427: and so does one whose tier was raised by a person since it entered Escalated: the new role is asked first.
     */
    public static function timeOnly(PDO $pdo, array $t): bool
    {
        $id = (int) $t['id'];
        $m = self::questionMarks($pdo, $id);
        if (!$m || !end($m)['clock']) return false;
        if ((int) $t['tier'] >= 5 && !empty((self::founderAsked($pdo, $id) ?? [])['open'])) return false;   // #2445: the clock's line on top of a Founder question never answers it
        $e = $pdo->prepare("SELECT MAX(at) FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = 'Escalated' AND from_status <> 'Escalated' AND " . self::NOT_A_RETURN); $e->execute([$id]);
        $entered = (string) $e->fetchColumn(); if ($entered === '') return false;
        $b = $pdo->prepare("SELECT SUM(status = 'No-go'), SUM(status = 'Done' AND done_at > ?) FROM support_tasks WHERE ticket_id = ?"); $b->execute([$entered, $id]);
        [$blocked, $since] = array_map('intval', $b->fetch(PDO::FETCH_NUM) ?: [0, 0]);
        if ($blocked !== 0 || $since < 1) return false;
        $m = $pdo->prepare("SELECT MAX(id) FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND to_status = 'Escalated' AND from_status <> 'Escalated' AND " . self::NOT_A_RETURN); $m->execute([$id]); $in = (int) $m->fetchColumn();
        $q = $pdo->prepare("SELECT id, kind, agent, body, evidence, undo_data FROM support_thread WHERE ticket_id = ? AND (body LIKE '%set tier %' OR evidence LIKE '%true_tier%')"); $q->execute([$id]);
        $low = 5;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) if (self::tierSetAt($l) > $in && ($s = self::tierSetOf($l)) !== null && !$s[2]) $low = min($low, $s[0], $s[1]);
        return (int) $t['tier'] <= $low;
    }

    /**
     * #2385 (ticket 2, live read 2026-12-24 18:44 UTC; ADR manager 21203, CTO 21207): a ticket whose Done-when code reads is never held by a
     * session verify task (the playbook's verify step or a verify task made before #2377, which load() no longer makes) nor by a No-go reader task
     * of a round that is over (outside Verifying, or of an earlier Verify call than the newest): each is withdrawn through the one applier (code,
     * with its Undo line), its stuck-task alarm cleared, as endStopTasks ends a stop's task its fix superseded. The newest round's reader tasks
     * stay with unreadTasks; a Queued or Running task is never touched. Nothing moves the status here: an escalation still waits for its answer
     * (Jason, 2026-12-19, timeOnly). Not at Tier V, not while the pause holds the ticket. Returns the ids withdrawn. Never throws.
     */
    public static function supersededVerifyTasks(PDO $pdo, array $t, string $tz = ''): array
    {
        $id = (int) $t['id']; $out = [];
        try {
            require_once __DIR__ . '/SupportRun.php';
            if ((int) $t['tier'] >= 5 || SupportRun::paused($id, $pdo) !== '' || !self::codeVerifies($pdo, $t)) return [];
            $q = $pdo->prepare("SELECT id, task FROM support_tasks WHERE ticket_id = ? AND action = 'verify' AND status = 'No-go' ORDER BY id"); $q->execute([$id]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC); if (!$rows) return [];
            $last = (string) $t['status'] === 'Verifying' ? (SupportRun::lastVerify($pdo, $id)['call'] ?? '') : '';
            $undone = [];   // Release & QA 21271: a person's Undo of a code withdrawal stands (R23): that task is never withdrawn by code again
            $u = $pdo->prepare("SELECT undo_data FROM support_thread WHERE ticket_id = ? AND undo_data LIKE '%task_withdraw%' AND undo_data LIKE '%undone%'"); $u->execute([$id]);
            foreach ($u->fetchAll(PDO::FETCH_COLUMN) as $d) { $d = json_decode((string) $d, true); if (is_array($d) && ($d['type'] ?? '') === 'task_withdraw' && !empty($d['undone'])) $undone[(int) ($d['task_id'] ?? 0)] = true; }
            foreach ($rows as $k) {
                if (isset($undone[(int) $k['id']])) continue;
                $words = (string) $k['task'];
                if (strpos($words, 'Read Done-when item ') === 0) {
                    if ($last !== '' && strpos($words, '(Verify Unread, call ' . $last . ')') !== false) continue;   // this round's reader: unreadTasks' and the stop rule's
                    $why = 'superseded: its round is over, and the next Verify by code makes that round\'s own reader task (#2385)';
                } else $why = 'superseded: Verify by code reads this Done-when, so no session verifies it (#2377, #2385)';
                $c = $pdo->prepare('SELECT status FROM support_tasks WHERE id = ?'); $c->execute([(int) $k['id']]); if ((string) $c->fetchColumn() !== 'No-go') continue;   // CTO 21215 item 4: another process withdrew it first: no "Refused" line
                $a = SupportRun::applyActions($pdo, $id, [['type' => 'task_withdraw', 'task_id' => (int) $k['id'], 'reason' => $why]], 'the system (Verify by code)', 'code', $tz);
                if (!empty($a[0]['ok'])) {
                    $out[] = (int) $k['id'];
                    try { if (is_file(__DIR__ . '/ControlAlarms.php')) { require_once __DIR__ . '/ControlAlarms.php'; if (ControlAlarms::openOf($pdo, 'support:task:' . (int) $k['id'])) ControlAlarms::clear($pdo, 'support:task:' . (int) $k['id'], 'task #' . (int) $k['id'] . ' withdrawn: ' . $why); } } catch (Throwable $x) { }
                }
            }
        } catch (Throwable $x) { self::stopped($pdo, 'The superseded verify tasks of ticket #' . $id . ' were not withdrawn: ' . mb_substr($x->getMessage(), 0, 160), 'the Project Manager withdraws them from the ticket\'s rows; the clock\'s catch-up tries again within 5 minutes'); }
        return $out;
    }

    /**
     * #2385 (ADR manager, move 21203: #2379's RUNNER_WAIT re-run): an engine release's Live event runs once more each No-go task its machinery
     * stopped (a dispatch GitHub refused for good: SupportRun::refusedForGood, e.g. 422 "client_payload is too large", fixed by #2379), as the
     * release may have fixed its cause. Never at Tier V. Once per task and release (the thread line's evidence), its tries kept; the pause holds it as any task.
     * Returns the ids run again.
     */
    private static function rerunMachineStops(PDO $pdo, int $id, int $rel): array
    {
        require_once __DIR__ . '/SupportRun.php';
        $t = self::ticket($pdo, $id); if (!$t || (int) $t['tier'] >= 5 || SupportRun::paused($id, $pdo) !== '') return [];   // Tier V: Jason's (R20); the pause holds it
        $q = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND status = 'No-go' ORDER BY id"); $q->execute([$id]); $out = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $k) {
            if (!preg_match('/session (?:did not start \((.+?)\)|was refused: ([^·]+))/su', (string) $k['next_step'], $m)) continue;
            $m[1] = trim($m[1] !== '' ? $m[1] : ($m[2] ?? '')); if ($m[1] === '' || !SupportRun::refusedForGood($m[1])) continue;   // only a refusal another try could not change: the code may have changed
            $ev = (string) json_encode(['rerun' => (int) $k['id'], 'release_live' => $rel]);
            $c = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND evidence = ?'); $c->execute([$id, $ev]); if ((int) $c->fetchColumn() > 0) continue;
            $up = $pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = '' WHERE id = ? AND status = 'No-go'"); $up->execute([(int) $k['id']]);
            if ($up->rowCount() !== 1) continue;   // another process took it first (Release & QA 21271)
            self::line($pdo, $id, 'action', 'the system', mb_substr('Task #' . (int) $k['id'] . ' runs again: its call did not start (' . $m[1] . '), and release #' . $rel . ', now live, changes the support queue\'s code (#2385).', 0, 1000), '', '', '', null, '', $ev);
            SupportRun::onTask($pdo, (int) $k['id']); $out[] = (int) $k['id'];
        }
        return $out;
    }

    /** A thread line said once for a status entry (the evidence carries its key and the status time). */
    private static function noteOnce(PDO $pdo, array $t, string $key, string $body, string $tz): void
    {
        $ev = (string) json_encode(['derive' => $key, 'since' => (string) $t['status_at']]);
        $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND evidence = ?'); $q->execute([(int) $t['id'], $ev]);
        if ((int) $q->fetchColumn() === 0) self::line($pdo, (int) $t['id'], 'action', 'the system', $body, '', '', $tz, null, '', $ev);
    }

    /**
     * #2427: a thread line that set the ticket's tier outright, as [old, new, undone]: a set_field (by its Undo data, or by its words: the first ones
     * kept none) or trueTier's own line. That line undone by a person is their ruling that the old tier stands: it counts as setting it. null for any other line.
     */
    private static function tierSetOf(array $l): ?array
    {
        $e = json_decode((string) ($l['evidence'] ?? ''), true);
        $u = json_decode((string) ($l['undo_data'] ?? ''), true);
        if ((string) $l['agent'] === 'the system' && is_array($e) && isset($e['true_tier']['old'], $e['true_tier']['new'])) {
            $a = (int) $e['true_tier']['old']; $b = (int) $e['true_tier']['new'];
            return is_array($u) && !empty($u['undone']) ? [$b, $a, false] : [$a, $b, false];
        }
        if (is_array($u) && ($u['type'] ?? '') === 'set_field') return ($u['field'] ?? '') === 'tier' ? [(int) ($u['old'] ?? 0), (int) ($u['new'] ?? 0), !empty($u['undone'])] : null;
        if ((string) $l['kind'] !== 'action' || !preg_match('/^Applied \(.*?\): set_field: set tier ([IV]+) → ([IV]+) \(was: /u', (string) $l['body'], $m)) return null;
        $n = array_flip(self::TIERS);
        return isset($n[$m[1]], $n[$m[2]]) ? [(int) $n[$m[1]], (int) $n[$m[2]], false] : null;
    }

    /** #2427: where on the thread a set tier took effect: its own line, or, for trueTier's line undone by a person, the Undo's line. */
    private static function tierSetAt(array $l): int
    {
        $u = strpos((string) ($l['evidence'] ?? ''), '"true_tier"') !== false ? json_decode((string) ($l['undo_data'] ?? ''), true) : null;
        return max((int) $l['id'], (int) (is_array($u) ? ($u['undone'] ?? 0) : 0));
    }

    /**
     * #2427 (decisions/0184 §2: time alone never changes a tier): what the old clock rule did to this ticket's tier, by replaying its thread in order
     * with two tiers: shown (what the ticket said) and real (without the clock). An Escalate raises both; an old clock line ("Time allowed passed: …
     * (now tier N)") raises shown only, and at Tier V it raised nothing; a set tier sets both; an undone one never happened. null when no clock line
     * is there. 'ok' is false when the replay doesn't end at the ticket's tier or a line jumps (a write left no line): nothing is proven then.
     */
    public static function clockRaises(PDO $pdo, array $t): ?array
    {
        $q = $pdo->prepare("SELECT id, kind, agent, body, evidence, undo_data FROM support_thread WHERE ticket_id = ? AND (body LIKE 'Received: %' OR body LIKE '%(now tier %)' OR body LIKE '%set tier %' OR evidence LIKE '%\"true_tier\"%') ORDER BY id");
        $q->execute([(int) $t['id']]);
        $n = array_flip(self::TIERS); $shown = 0; $real = 0; $clock = false; $ok = true; $lines = [];
        $rows = $q->fetchAll(PDO::FETCH_ASSOC); usort($rows, fn ($a, $b) => self::tierSetAt($a) <=> self::tierSetAt($b));
        foreach ($rows as $l) {
            if (($s = self::tierSetOf($l)) !== null) { if (!$s[2]) { $shown = $real = $s[1]; $lines = []; $ok = true; } continue; }
            if ((string) $l['kind'] !== 'status') continue;
            $b = (string) $l['body'];
            if ($shown === 0 && preg_match('/^Received: .*, (?:' . implode('|', self::PRIORITIES) . ') ([IV]+)$/su', $b, $m) && isset($n[$m[1]])) { $shown = $real = (int) $n[$m[1]]; continue; }
            if (!preg_match('/\(now tier ([IV]+)\)$/', $b, $m) || !isset($n[$m[1]])) continue;
            $to = (int) $n[$m[1]]; $byClock = strpos($b, self::EVENT_WORDS['time_exceeded']) === 0;
            if (!$byClock && strpos($b, self::EVENT_WORDS['escalate']) !== 0) continue;
            if ($to !== $shown + 1 && !($to === 5 && $shown === 5)) $ok = false;   // the old engine wrote V again at V
            if ($byClock) { $clock = true; if ($to > $shown) $lines[] = (int) $l['id']; } else $real = min(5, $real + 1);
            $shown = $to;
        }
        if (!$clock) return null;
        return ['ok' => $ok && $real > 0 && $shown === (int) $t['tier'], 'real' => $real, 'lines' => $lines];
    }

    /**
     * #2427: an open ticket's tier follows its real condition: the old clock rule's raises are taken back, and a task that asks the wrong role to answer
     * its escalation is withdrawn (wrongTierTasks). All in one transaction, the tier's line written last, so it is the newest: who set it and why. A
     * second run finds nothing. A tier a person set is final. Not inside a caller's transaction (the clock's catch-up does it). Never throws.
     * Returns whether anything changed.
     */
    public static function trueTier(PDO $pdo, int $id, string $tz = ''): bool
    {
        if ($pdo->inTransaction()) return false;
        $held = isset(self::$deriving[$id]); $did = false;
        try {
            require_once __DIR__ . '/SupportRun.php'; require_once __DIR__ . '/ControlAlarms.php';
            self::ensure($pdo); ControlAlarms::ensure($pdo);   // their DDL would commit: before the transaction
            $plan = function (array $t) use ($pdo): array {
                $r = self::clockRaises($pdo, $t); $tier = $r !== null && $r['ok'] ? $r['real'] : (int) $t['tier'];
                return [$r, $tier, self::wrongTierTasks($pdo, $t, $tier)];
            };
            $open = fn (?array $t): bool => $t !== null && $t['merged_into'] === null && !in_array((string) $t['status'], ['Resolved', 'Closed'], true);
            $t = self::ticket($pdo, $id); if (!$open($t)) return false;
            [$r, $tier, $wrong] = $plan($t);
            if ($r !== null && !$r['ok']) self::stopped($pdo, 'The tier of ticket #' . $id . ' was left at ' . (self::TIERS[(int) $t['tier']] ?? '?') . ': its thread does not account for it, so what the old clock rule raised is not proven', 'the Project Manager reads the thread and sets the tier with its cite if it is wrong');
            if ($tier !== (int) $t['tier'] || $wrong) {
                self::$deriving[$id] = true;   // the applier's own derive waits: the status follows once, after the commit
                $pdo->beginTransaction();
                try {
                    $q = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ? FOR UPDATE'); $q->execute([$id]); $t = $q->fetch(PDO::FETCH_ASSOC) ?: null;
                    $q = $pdo->prepare("SELECT id FROM support_tasks WHERE ticket_id = ? AND status IN ('Queued', 'Running', 'No-go') FOR UPDATE"); $q->execute([$id]); $q->fetchAll();
                    if ($open($t)) {
                        [$r, $tier, $wrong] = $plan($t);
                        foreach ($wrong as $task => $why) {
                            $a = SupportRun::applyActions($pdo, $id, [['type' => 'task_withdraw', 'task_id' => $task, 'reason' => $why]], 'the system', 'code', $tz)[0] ?? [];
                            $q = $pdo->prepare('SELECT undo_data FROM support_thread WHERE id = ?'); $q->execute([(int) ($a['line_id'] ?? 0)]);
                            if (empty($a['ok']) || !$pdo->inTransaction() || (string) $q->fetchColumn() === '') throw new RuntimeException('task #' . $task . ' was not withdrawn with its line and Undo (' . mb_substr((string) ($a['line'] ?? 'no answer'), 0, 80) . ')');
                        }
                        if ($tier !== (int) $t['tier']) {
                            $n = (int) $t['tier'] - $tier;
                            $pdo->prepare('UPDATE support_tickets SET tier = ? WHERE id = ?')->execute([$tier, $id]);
                            $line = self::line($pdo, $id, 'action', 'the system', 'Tier ' . self::TIERS[(int) $t['tier']] . ' → ' . self::TIERS[$tier] . ', set by the system: the old clock rule had raised it ' . ($n === 1 ? 'once' : $n . ' times')
                                . ', only because time passed, and time alone never changes a tier (decisions/0184 §2). The Project Manager or the Founder can set another (Details, Tier ✎).', '', '', $tz, null, '',
                                (string) json_encode(['true_tier' => ['old' => (int) $t['tier'], 'new' => $tier, 'lines' => $r['lines'] ?? []]]));
                            $pdo->prepare('UPDATE support_thread SET undo_data = ? WHERE id = ?')->execute([json_encode(['type' => 'set_field', 'field' => 'tier', 'old' => (int) $t['tier'], 'new' => $tier]), $line]);   // R23: its Undo, as any tier change's
                            $did = true;
                        }
                        $did = $did || $wrong;
                    }
                    $pdo->commit();
                } catch (Throwable $x) { $did = false; if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
            }
            // the alarm of a task this step withdrew, this run or one that stopped before clearing it
            $q = $pdo->prepare("SELECT id FROM support_tasks WHERE ticket_id = ? AND status = 'Withdrawn' AND (next_step LIKE ? OR next_step LIKE ?)"); $q->execute([$id, 'Withdrawn: ' . self::WRONG_TIER . '%', 'Withdrawn: ' . self::WRONG_ROOT . '%']);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $k) if (ControlAlarms::openOf($pdo, 'support:task:' . (int) $k)) ControlAlarms::clear($pdo, 'support:task:' . (int) $k, 'task #' . (int) $k . ' withdrawn: its ticket\'s tier is another (#2427)');
        } catch (Throwable $x) { self::stopped($pdo, 'The tier of ticket #' . $id . ' was not put right: ' . mb_substr($x->getMessage(), 0, 160), 'nothing was changed; the clock\'s catch-up tries again within 5 minutes'); }
        finally { if (!$held) unset(self::$deriving[$id]); }
        return $did;
    }

    /** #2427: how trueTier's withdrawal reasons start (it finds its own again by them). */
    private const WRONG_TIER = 'superseded: it was made for Tier ';
    private const WRONG_ROOT = 'superseded: it only resolves task #';

    /**
     * #2427: the unfinished "Answer the escalation" tasks that ask the wrong role, the ticket being at $tier, and the unfinished tasks resolving them (the
     * whole "Resolve task #N" chain): [task id => why], deepest first. Wrong (CTO 21759, ADR manager 21765): the tier it names is not the ticket's, and
     * its agent is not the one who answers now, or exactly one of the two is Tier V, or it names Tier III and the ticket is Tier IV. No-go ones, and
     * Queued ones with no call or a lost one; never a Running one, nor one a person's Undo brought back. It only reads.
     */
    private static function wrongTierTasks(PDO $pdo, array $t, int $tier): array
    {
        $q = $pdo->prepare("SELECT id, task, agent, status, call_id, next_step FROM support_tasks WHERE ticket_id = ? AND (task LIKE 'Answer the escalation%' OR task LIKE 'Resolve task #%') ORDER BY id"); $q->execute([(int) $t['id']]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC); if (!$rows) return [];
        $undone = [];
        $u = $pdo->prepare("SELECT undo_data FROM support_thread WHERE ticket_id = ? AND undo_data LIKE '%task_withdraw%' AND undo_data LIKE '%undone%'"); $u->execute([(int) $t['id']]);
        foreach ($u->fetchAll(PDO::FETCH_COLUMN) as $d) { $d = json_decode((string) $d, true); if (is_array($d) && ($d['type'] ?? '') === 'task_withdraw' && !empty($d['undone'])) $undone[(int) ($d['task_id'] ?? 0)] = true; }
        $old = gmdate('Y-m-d H:i:s', time() - SupportRun::LOST_CALL_MIN * 60);
        $free = function (array $k) use ($undone, $old): bool {
            if (isset($undone[(int) $k['id']])) return false;
            if ((string) $k['status'] === 'No-go') return true;
            if ((string) $k['status'] !== 'Queued') return false;
            $c = (string) $k['call_id']; if ($c === '') return true;
            $at = strpos($c, 'st-') === 0 ? DateTime::createFromFormat('ymdHis', (string) substr($c, strrpos($c, '-') + 1), new DateTimeZone('UTC')) : false;   // lostCalls' cut
            return $at && $at->format('Y-m-d H:i:s') <= $old;
        };
        $n = array_flip(self::TIERS); $out = []; $next = [];   // $next: [task id, the withdrawn task it leads back to]
        foreach ($rows as $k) {
            if (strpos((string) $k['task'], 'Answer the escalation') !== 0) continue;
            if ((string) $k['status'] === 'Withdrawn') { if (strpos((string) $k['next_step'], 'Withdrawn: ' . self::WRONG_TIER) === 0) $next[] = [(int) $k['id'], (int) $k['id']]; continue; }
            if (!preg_match('/\(Tier ([IV]+|[1-5])\b/', (string) $k['task'], $m) || !$free($k)) continue;
            $was = (int) ($n[$m[1]] ?? $m[1]); if ($was < 1 || $was === $tier) continue;
            if ((string) $k['agent'] === SupportRun::answerer($tier) && ($was === 5) === ($tier === 5) && !($was === 3 && $tier === 4)) continue;
            $out[(int) $k['id']] = self::WRONG_TIER . self::TIERS[$was] . ', and this ticket is Tier ' . self::TIERS[$tier] . '. If its question is still open, a new task asks the ' . SupportRun::answerer($tier);
            $next[] = [(int) $k['id'], (int) $k['id']];
        }
        $seen = [];
        while ($next) {
            [$id, $root] = array_shift($next); if (isset($seen[$id])) continue; $seen[$id] = true;
            foreach ($rows as $k) {
                if (SupportRun::parentOf($k) !== $id) continue;
                if (in_array((string) $k['status'], ['Done', 'Withdrawn'], true)) { $next[] = [(int) $k['id'], $root]; continue; }
                if (!$free($k)) continue;   // it runs, or a person brought it back: it and what resolves it stay
                $out[(int) $k['id']] = self::WRONG_ROOT . $root . ', which is withdrawn too'; $next[] = [(int) $k['id'], (int) $k['id']];
            }
        }
        return array_reverse($out, true);
    }

    /**
     * The status follows the work (r5t). Called on every task, release and Verify event: it pulls the status's steps, then moves the ticket by the one
     * engine for as long as what is true calls for it. Never throws (a failed derivation is logged and the event it followed stands). Returns the moves made.
     */
    public static function derive(PDO $pdo, int $id, string $who = 'the system', string $tz = ''): array
    {
        if (!isset(self::$deriving[$id]) && is_file(__DIR__ . '/SupportRun.php')) { require_once __DIR__ . '/SupportRun.php'; SupportRun::standDown($pdo, $id, $who, $tz); }   // sm-stopped-question-runner: a stopped task answered another way stands its decide task down first (whether or not the status follows), so it never holds the ticket
        if (!self::$follow || isset(self::$deriving[$id])) return [];
        self::$deriving[$id] = true; $moved = [];
        try {
            self::ensure($pdo);
            for ($i = 0; $i < 8; $i++) {
                $t = self::ticket($pdo, $id);
                if (!$t || $t['merged_into'] !== null) break;
                if ($i === 0 && self::trueTier($pdo, $id, $tz)) $t = self::ticket($pdo, $id) ?? $t;   // #2427: the tier first: who is asked, and what holds the ticket, follow from it
                if ($i === 0 && !in_array((string) $t['status'], ['Resolved', 'Closed'], true) && self::supersededVerifyTasks($pdo, $t, $tz)) $t = self::ticket($pdo, $id) ?? $t;   // #2385: a session verify task Verify by code reads never holds a ticket (Escalated's timeOnly, Resolving's all_tasks_done)
                $st = (string) $t['status']; $ev = ''; $ctx = [];
                if ($st === 'Incoming') {
                    $q = $pdo->prepare("SELECT agent, task FROM support_tasks WHERE ticket_id = ? AND (status IN ('Running', 'Done') OR (status = 'Queued' AND next_step LIKE 'waiting for %')) ORDER BY id LIMIT 1"); $q->execute([$id]); $k = $q->fetch(PDO::FETCH_ASSOC);   // #2263 A2: under way = Running, done, or code's wait for an event
                    if (!$k) break;
                    $ev = 'picked_up'; $ctx = ['owner' => (string) $k['agent'], 'reason' => 'its first task is under way: ' . mb_substr((string) $k['task'], 0, 120)];
                } elseif ($st === 'Escalated') {
                    $timeOnly = self::questionOpen($pdo, $t) && self::timeOnly($pdo, $t);
                    if (self::questionOpen($pdo, $t) && !$timeOnly) {
                        if (($w = self::founderWait($pdo, $t)) === null) break;
                        $ev = 'pend'; $ctx = self::founderPend($w);
                    } else { $ev = 'higher_tier_acted'; $ctx = ['by_code' => true, 'reason' => $timeOnly ? 'Time allowed passed, nothing is asked and no task is blocked: the higher tier is told and the work goes on' : 'No question is open now: the work goes on']; }
                } elseif ($st === 'Pending' && (string) $t['pending_kind'] === self::FOUNDER_KIND) {   // #2445: over as soon as something else is unfinished, or nothing is asked
                    if (self::founderWait($pdo, $t) !== null) break;
                    $ev = 'action_done'; $ctx = ['reason' => 'the ticket no longer waits only for Jason\'s answer.'];
                } elseif (in_array($st, self::PHASES, true)) {
                    self::load($pdo, $id, 'the system (playbook)', $tz);
                    $t = self::ticket($pdo, $id); if (!$t || (string) $t['status'] !== $st) continue;
                    if (($w = self::founderWait($pdo, $t)) === null && self::phaseWhy($pdo, $t) !== '') break;
                    $ev = $w !== null ? 'pend' : self::PHASE_EVENT[$st];
                    if ($w !== null) $ctx = self::founderPend($w);   // #2445: all that is left waits for Jason: Pending, and the turn passes on
                    elseif ($st === 'Resolving') $ctx = ['reason' => 'Every task is done'];
                    elseif ($st === 'Diagnosing') $ctx = ['reason' => 'Every diagnosing task is done'];
                    elseif ($st === 'Evaluating') $ctx = ['reason' => 'Every planning task is done: the tasks are set'];
                    else {
                        $items = [];
                        [, , $since] = self::entry($pdo, $t);
                        foreach (self::tasksOf($pdo, $id) as $k) if (in_array((string) $k['task'], $since, true)) $items[] = ['item' => (string) $k['task'], 'go' => true, 'evidence' => (string) $k['evidence']];
                        if (!$items) break;
                        $ctx = ['items' => $items];
                    }
                } else break;
                try { $r = self::apply($pdo, $id, $ev, $ctx, $who, $tz); $moved[] = $r['from'] . ' → ' . $r['to']; }
                catch (RuntimeException $x) {   // a guard refused
                    if (!empty($ctx['by_code']) || ($ev === 'action_done')) { if (($now = self::ticket($pdo, $id)) !== null && (string) $now['status'] !== $st) continue; break; }   // #2445: another process moved it first: read it again, no line (a reply not delivered yet, the one who did the work): said once, and the next event tries again
                    self::noteOnce($pdo, $t, $ev . ':' . md5($x->getMessage()), 'Ready to move on (' . self::EVENT_WORDS[$ev] . ') but: ' . mb_substr($x->getMessage(), 0, 240), $tz);
                    break;
                }
            }
        } catch (Throwable $x) { self::stopped($pdo, 'Following the work stopped on ticket #' . $id . ': ' . mb_substr($x->getMessage(), 0, 160), 'the Project Manager reads the ticket\'s thread; the clock\'s catch-up tries the ticket again within 5 minutes'); }
        unset(self::$deriving[$id]);
        return $moved;
    }

    /** Every task of this action still not done on the ticket is done with this evidence (a delivered reply, a live release), then the status follows. Returns the count. */
    public static function finish(PDO $pdo, int $id, string $action, string $evidence, string $who, string $tz = ''): int
    {
        $n = 0;
        foreach (self::tasksOf($pdo, $id) as $k) {
            if ((string) $k['action'] !== $action || in_array((string) $k['status'], ['Done', 'Withdrawn'], true)) continue;
            try { self::taskDone($pdo, (int) $k['id'], $evidence, $who, $tz, $id); $n++; } catch (Throwable $x) { self::stopped($pdo, 'A ' . $action . ' task on ticket #' . $id . ' could not be finished: ' . mb_substr($x->getMessage(), 0, 160), 'the Project Manager reads the ticket\'s thread and finishes the task from its row'); }
        }
        if ($action === 'reply') $pdo->prepare("UPDATE support_tasks SET next_step = '' WHERE ticket_id = ? AND action = 'reply' AND status = 'Done' AND next_step LIKE 'waiting for %'")->execute([$id]);   // #2393 (CTO round 2, item 4): a done Reply keeps no stale wait
        if ($n === 0) self::derive($pdo, $id, $who, $tz);
        return $n;
    }

    /** The catch-up for a move that missed its event (the clock's script calls it each run): every open ticket is derived once. Returns the moves made. */
    public static function deriveAll(PDO $pdo, string $who = 'the clock'): int
    {
        self::ensure($pdo); $n = 0;
        if (self::$follow) foreach ($pdo->query("SELECT id FROM support_tickets WHERE merged_into IS NULL AND status = 'Pending' ORDER BY id LIMIT 500")->fetchAll(PDO::FETCH_COLUMN) as $id) self::trueTier($pdo, (int) $id);   // #2427: a waiting ticket's tier is put right too (derive does the others)
        foreach ($pdo->query("SELECT id FROM support_tickets WHERE merged_into IS NULL AND (status NOT IN ('Closed', 'Resolved', 'Pending') OR (status = 'Pending' AND pending_kind = '" . self::FOUNDER_KIND . "')) ORDER BY id LIMIT 500")->fetchAll(PDO::FETCH_COLUMN) as $id) $n += count(self::derive($pdo, (int) $id, $who));
        return $n;
    }

    /** #2385: the files whose change re-reads every open ticket on a release's Live event (their code decides each ticket's next step), besides app/data/support-*.json. */
    public const ENGINE_FILES = ['app/lib/SupportQueue.php', 'app/lib/SupportRun.php', 'app/lib/SupportIntake.php'];

    /** #2385: does this release's file list change the support queue's engine (its code, its playbooks, its pause)? */
    public static function touchesEngine(array $r): bool
    {
        foreach (array_keys((array) ($r['files'] ?? [])) as $p) {
            $p = (string) $p;
            if (in_array($p, self::ENGINE_FILES, true) || preg_match('#^app/data/support-[\w.-]+\.json$#', $p)) return true;
        }
        return false;
    }

    /** #2385: is the ticket's Work ticket one of the release's ($work), or does an open task of it name the release ("release #<id>" or its zip)? A bare "#n" is never read: it collides with task and Work numbers (CTO 21207). */
    private static function namesRelease(PDO $pdo, array $t, int $rel, string $zip, array $work): bool
    {
        if ((int) ($t['legacy_task_id'] ?? 0) > 0 && in_array((int) $t['legacy_task_id'], $work, true)) return true;
        $pat = ['/\brelease #' . $rel . '\b/i']; if ($zip !== '') $pat[] = '/' . preg_quote($zip, '/') . '(\.zip)?\b/i';
        $q = $pdo->prepare("SELECT CONCAT_WS(' ', task, next_step, evidence) FROM support_tasks WHERE ticket_id = ? AND status NOT IN ('Done', 'Withdrawn')"); $q->execute([(int) $t['id']]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $s) foreach ($pat as $p) if (preg_match($p, (string) $s)) return true;
        return false;
    }

    /**
     * #2385 (R38: events, not timers): a release's Live event (ReleaseWatch::onLive, live only) reads again, at once, the open tickets it can unblock:
     * every one when it changes the support queue's engine (touchesEngine: its code decides each ticket's next step; as FlowGuard::sweep, #1126 r8),
     * else those whose open task or Work ticket names it or its Work tickets ($work: ReleaseWatch::ticketsOf); Pending waits on its named action, as in
     * deriveAll. An engine release also runs once more each No-go task its machinery stopped (rerunMachineStops). While the queue is paused, only its
     * allow list (SupportRun::pauseSql); a ticket is read again when it gets the turn (passTurn), and the release that ends the pause is an engine release, so the rest are read at its Live. Each: derive
     * (its status's steps, its moves, in Verifying the round's Verify by code), then the catch-up's per-ticket body (nextVerify, unreadTasks); a line
     * names the release where anything moved. Returns [ticket id => what moved] (+ 'left': those past LIVE_BUDGET). Never throws: the clock's deriveAll catches up a missed one.
     */
    /** #2385 (CTO 21207): the seconds a Live event spends reading tickets again; the rest are the clock's (counted in the return's 'left'). */
    public const LIVE_BUDGET = 30;

    public static function onReleaseLive(PDO $pdo, array $r, array $work = []): array
    {
        $out = []; $rel = (int) ($r['id'] ?? 0);
        if ($rel < 1 || ($r['state'] ?? '') !== 'live') return $out;
        try {
            self::ensure($pdo); require_once __DIR__ . '/SupportRun.php';
            $zip = (string) preg_replace('/\.zip$/i', '', basename(trim((string) ($r['zip_name'] ?? ''))));
            $all = self::touchesEngine($r); if ($all) self::passTurn($pdo);   // #2426: before the open tickets are read, so the one with the turn is among them
            $work = array_values(array_filter(array_map('intval', $work), fn ($w) => $w > 0));
            $ids = $pdo->query("SELECT id FROM support_tickets k WHERE k.merged_into IS NULL AND k.status NOT IN ('Resolved', 'Closed', 'Pending')" . SupportRun::pauseSql('k.id', $pdo) . ' ORDER BY k.id LIMIT 500')->fetchAll(PDO::FETCH_COLUMN);
            $until = microtime(true) + self::LIVE_BUDGET; $left = 0;
            foreach ($ids as $id) {
                $id = (int) $id;
                if (microtime(true) > $until) { $left++; continue; }   // CTO 21207: never delays the Live event's sync ask; the clock's deriveAll reads the rest within 5 minutes
                try {
                    $t = self::ticket($pdo, $id); if (!$t || (!$all && !self::namesRelease($pdo, $t, $rel, $zip, $work))) continue;
                    $mark = self::lastLine($pdo, $id);
                    $again = $all ? self::rerunMachineStops($pdo, $id, $rel) : [];   // its machinery's stops may be fixed by this code
                    $did = self::derive($pdo, $id, 'the system (release #' . $rel . ' live)');
                    if ($again) $did[] = 'task #' . implode(', #', $again) . ' run again';
                    SupportRun::nextVerify($pdo, $id, 'the system (release #' . $rel . ' live)', 'release #' . $rel . ' went live');
                    $u = SupportRun::unreadTasks($pdo, $id, 'the system (release #' . $rel . ' live)');
                    $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND id > ? AND body LIKE 'Verify sent by code (call sv-%'"); $q->execute([$id, $mark]);
                    if ((int) $q->fetchColumn() > 0) $did[] = 'Verify by code sent';
                    if (strpos($u, 'task #') === 0) $did[] = 'its Unread items\' reader tasks made';
                    if (!$did && self::lastLine($pdo, $id) === $mark) continue;   // nothing changed: no line (a quiet ticket's clock is not reset by it)
                    self::line($pdo, $id, 'action', 'the system', mb_substr('Release #' . $rel . ($zip !== '' ? ' (' . $zip . ')' : '') . ' went live: the ticket was read again at once, as ' . ($all ? 'it changes the support queue\'s code' : 'its tasks name the release') . ' (R38)' . ($did ? ': ' . implode('; ', $did) : '') . '.', 0, 1000), '', '', '', null, '', (string) json_encode(['release_live' => $rel]));
                    $out[$id] = $did;
                } catch (Throwable $x) { self::stopped($pdo, 'Release #' . $rel . '\'s Live event could not read ticket #' . $id . ' again: ' . mb_substr($x->getMessage(), 0, 160), 'the clock\'s catch-up reads it within 5 minutes'); }
            }
            if ($left > 0) $out['left'] = $left;
        } catch (Throwable $x) { self::stopped($pdo, 'Release #' . $rel . '\'s Live event could not read the support tickets again: ' . mb_substr($x->getMessage(), 0, 160), 'the clock\'s catch-up reads them within 5 minutes'); }
        return $out;
    }

    /**
     * #2385, the 0184 §2 note (Tier IV ruling move 21247; its trigger move 21219): a status's time allowed measures waiting, never working.
     * Why the clock must not fire now ('' when it may): a task on the ticket is running (Running, or Queued with its call sent and its start not yet
     * confirmed: the system's own dispatch), on a call younger than SupportRun::LOST_CALL_MIN, its Verify by code or a reader's session is reading (verifyRunning), or the support queue's pause holds
     * one of its tasks (Queued, not sent; a wait the system made). Each is bounded by its own rule: the lost-call timeout, VERIFY_WAIT_MIN, WAIT_HOURS, the ticket's turn (#2426) or the pause's release.
     */
    public static function working(PDO $pdo, array $t): string
    {
        try {
            require_once __DIR__ . '/SupportRun.php';
            $q = $pdo->prepare("SELECT call_id FROM support_tasks WHERE ticket_id = ? AND status IN ('Queued', 'Running') AND call_id LIKE 'st-%'"); $q->execute([(int) $t['id']]);
            $old = gmdate('ymdHis', time() - SupportRun::LOST_CALL_MIN * 60);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $c) if ((string) substr((string) $c, strrpos((string) $c, '-') + 1) > $old) return 'a task is running';   // within its lost-call window (then SupportRun::lostCalls takes it)
            // #2523: a support build job (call rel-st…, SupportRun::toBuildJob) is working while the Batch service has it (its ledger row out), up to the service's own 24 hours (BUILD_HOLD_MIN)
            $q = $pdo->prepare("SELECT call_id FROM support_tasks WHERE ticket_id = ? AND status = 'Running' AND call_id LIKE 'rel-st%'"); $q->execute([(int) $t['id']]);
            $old = gmdate('ymdHis', time() - SupportRun::BUILD_HOLD_MIN * 60);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $c) {
                if ((string) substr((string) $c, strrpos((string) $c, '-') + 1) <= $old) continue;
                $b = SupportRun::buildBatch($pdo, (string) $c);
                if ($b && in_array((string) $b['status'], ['sending', 'sent'], true)) return 'a build job is running';
            }
            if (self::verifyRunning($pdo, $t)) return 'Verify by code is reading';
            if (SupportRun::paused((int) $t['id'], $pdo) !== '') {   // only a ticket with a task the pause holds (Queued, not sent, not waiting on an event): Release & QA 21271
                $q = $pdo->prepare("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = ? AND status = 'Queued' AND call_id = '' AND next_step NOT LIKE 'waiting for %'"); $q->execute([(int) $t['id']]);
                if ((int) $q->fetchColumn() > 0) return 'the support queue\'s pause holds its tasks';
            }
        } catch (Throwable $x) { }
        return '';
    }

    /**
     * #2385 (the loop: a system-made delay → time_exceeded → the priority one level up → a shorter window → time_exceeded again; ticket 2 went
     * Critical, whose Verifying window is 5 minutes, and was escalated while its own Verify ran): the priority whose window the clock measures is
     * the one a person or intake set: the current one plus each raise the clock made since (its "(now <P>; the tier stays" lines) after the last
     * person's change (save()'s "Priority A → B" line). The clock still raises the priority, so a late ticket is shown late (#2328).
     */
    public static function windowPriority(PDO $pdo, array $t): int
    {
        $p = (int) $t['priority'];
        try {
            $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND (body LIKE ? OR body LIKE '%Priority % → %') ORDER BY id DESC LIMIT 20"); $q->execute([(int) $t['id'], self::EVENT_WORDS['time_exceeded'] . '%; the tier stays %']);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $b) {
                if (strpos((string) $b, self::EVENT_WORDS['time_exceeded']) !== 0) break;   // a person set it here
                if (preg_match('/\(now (Critical|Urgent|Due|Routine); the tier stays [IV]+\)\s*$/', (string) $b)) $p++;
            }
        } catch (Throwable $x) { }
        return max(1, min(4, $p));
    }

    /** #2385: true while the ticket's Verify by code is under way (sent, no result yet, younger than SupportRun::VERIFY_WAIT_MIN), or a reader task's session is. Never throws. */
    public static function verifyRunning(PDO $pdo, array $t): bool
    {
        try {
            require_once __DIR__ . '/SupportRun.php';
            if (strpos(SupportRun::verifyWhy($pdo, $t), 'A verify is under way') === 0) return true;   // only this reason: no Done-when, merged or Closed never holds the clock (CTO 21207)
            $q = $pdo->prepare("SELECT call_id FROM support_tasks WHERE ticket_id = ? AND action = 'verify' AND status IN ('Queued', 'Running') AND call_id LIKE 'st-%'"); $q->execute([(int) $t['id']]);
            $old = gmdate('ymdHis', time() - SupportRun::LOST_CALL_MIN * 60);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $c) if ((string) substr((string) $c, strrpos((string) $c, '-') + 1) > $old) return true;   // a reader's session is reading, within its lost-call window
            return false;
        } catch (Throwable $x) { return false; }
    }

    /** #2385: the ticket's newest thread line id (0 when none). */
    private static function lastLine(PDO $pdo, int $id): int
    {
        $q = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM support_thread WHERE ticket_id = ?'); $q->execute([$id]);
        return (int) $q->fetchColumn();
    }

    /** A silent stop becomes a recorded No-go (SupportIntake::noGo: one Control log line with its owner and next step). Never throws. */
    private static function stopped(PDO $pdo, string $what, string $next): void
    {
        try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::noGo($pdo, $what, $next); } catch (Throwable $x) { /* the log itself is down: the caller's event stands */ }
    }

    /** The last thing that happened on a ticket that a person or the system did (the clock's own lines never count): a task done, a thread line. */
    public static function lastActivity(PDO $pdo, array $t): string
    {
        $a = (string) $t['status_at'];
        $q = $pdo->prepare("SELECT MAX(at) FROM support_thread WHERE ticket_id = ? AND agent <> 'the clock' AND kind <> 'import'"); $q->execute([(int) $t['id']]); $x = (string) $q->fetchColumn(); if ($x > $a) $a = $x;
        $q = $pdo->prepare('SELECT MAX(done_at) FROM support_tasks WHERE ticket_id = ?'); $q->execute([(int) $t['id']]); $x = (string) $q->fetchColumn(); if ($x > $a) $a = $x;
        return $a;
    }

    // ---- #2526 (support queue release 2a): the list by status (Jason, moves 22354, 22402; design #2487 v5, move 22429) ------------------------------
    /** The open statuses, in 0184 §2's order: All open is their sum (move 20669: Resolved is done, not open). */
    public const LIST_OPEN = ['Incoming', 'Diagnosing', 'Evaluating', 'Resolving', 'Escalated', 'Pending', 'Verifying'];

    /** Every listed ticket's count by status, 0 included (the top row's numbers; a search or filter never changes them). */
    public static function statusCounts(PDO $pdo): array
    {
        self::ensure($pdo);
        $n = array_fill_keys(self::STATUSES, 0);
        foreach ($pdo->query('SELECT status, COUNT(*) c FROM support_tickets WHERE merged_into IS NULL GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($n[$r['status']])) $n[$r['status']] = (int) $r['c'];
        return $n;
    }

    /** The split line under a status heading: "1 Due, 111 Routine", with "2 private" last. $by: priority => count; $private: how many are private for this login. */
    public static function statusSplit(array $by, int $private = 0): string
    {
        $out = []; foreach (self::PRIORITIES as $p => $w) if (($by[$p] ?? 0) > 0) $out[] = (int) $by[$p] . ' ' . $w;
        if ($private > 0) $out[] = $private . ' private';
        return implode(', ', $out);
    }

    /**
     * A ticket's short title (1219-00002; move 22186 (4); the Project Manager's Planning Go on #2526): its stored title when it has one, else the
     * subject's first sentence; at most 90 characters, cut at a word with "…"; in sentence case. The whole subject stays the record.
     */
    public static function shortTitle(array $t): string
    {
        $s = self::one((string) (($t['title'] ?? '') !== '' ? $t['title'] : ($t['subject'] ?? '')));
        if (preg_match('/^(.+?[.!?])(?:\s|$)/u', $s, $m) && mb_strlen($m[1]) >= 12) $s = rtrim($m[1], '.');
        if (mb_strlen($s) > 90) { $cut = mb_substr($s, 0, 90); $sp = mb_strrpos($cut, ' '); $s = rtrim(mb_substr($cut, 0, $sp !== false && $sp > 40 ? $sp : 89), " ,;:-") . '…'; }
        return $s === '' ? '' : mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    /**
     * The list by status (#2526). $f: status ('open' (default): the seven open statuses, each its own section; 'all': open and closed, by status;
     * 'founder': Pending, waiting for Jason (the stored pending_kind, 22186 (7)); or one status), q (Find a ticket: number or subject), category,
     * priority, ticket, subject, assigned, date, due, sort (a key of SORTS but status), dir. For All open and 'all', each section holds its first
     * $first rows; one status is a page: $limit, $offset. Inside a status the rows run in the chosen sort (default: Critical first, then the highest
     * tier, then due: SORTS' badge, as listPage); a row private for this login (#2525's hiddenSql) runs last in either direction, shows only its
     * number, status and owner (masked), and a search or filter reads only those. Returns ['counts' => statusCounts, 'sections' => [['status',
     * 'total' (matching), 'by' (priority => n), 'private', 'rows']], 'total' (matching, every section), 'shown', 'all' (every listed ticket)].
     */
    public static function listByStatus(PDO $pdo, array $f, int $limit = 25, int $offset = 0, int $first = 5, ?array $viewer = null): array
    {
        self::ensure($pdo);
        $viewer = $viewer ?? (is_array($f['viewer'] ?? null) ? $f['viewer'] : null);   // as listPage: a viewer passed, else the signed-in login (viewer())
        $hid = self::hiddenSql($pdo, $viewer);   // #2525: true for a row this login can't read in full (already in brackets)
        $w = ['merged_into IS NULL']; $a = [];
        $st = (string) ($f['status'] ?? 'open');
        if ($st === 'founder') { $w[] = "status = 'Pending' AND pending_kind = ?"; $a[] = self::FOUNDER_KIND; $groups = ['Pending']; }
        elseif ($st === 'all') $groups = self::STATUSES;
        elseif (in_array($st, self::STATUSES, true)) { $w[] = 'status = ?'; $a[] = $st; $groups = [$st]; }
        else { $st = 'open'; $groups = self::LIST_OPEN; }
        $w[] = "status IN ('" . implode("', '", $groups) . "')";
        $open = fn (string $c) => "(NOT $hid AND $c)";   // words and fields hidden from this login never match (22279, 22285)
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') { $like = '%' . addcslashes(mb_substr($q, 0, 80), '%_\\') . '%'; $w[] = '(ticket_no LIKE ? OR ' . $open('(subject LIKE ? OR COALESCE(title, \'\') LIKE ?)') . ')'; $a[] = $like; $a[] = $like; $a[] = $like; }   // #2563: and by its title
        if (in_array((string) ($f['category'] ?? ''), self::CATEGORIES, true)) { $w[] = $open('category = ?'); $a[] = (string) $f['category']; }
        if (isset(self::PRIORITIES[(int) ($f['priority'] ?? 0)])) { $w[] = $open('priority = ?'); $a[] = (int) $f['priority']; }
        foreach (['ticket' => 'ticket_no', 'subject' => 'subject', 'assigned' => 'assigned'] as $k => $col) { $v = trim((string) ($f[$k] ?? '')); if ($v !== '') { $c = "$col LIKE ?"; $w[] = $k === 'subject' ? $open($c) : $c; $a[] = '%' . addcslashes(mb_substr($v, 0, 80), '%_\\') . '%'; } }
        foreach (['date' => 'at', 'due' => 'due_at'] as $k => $col) { $v = trim((string) ($f[$k] ?? '')); if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $w[] = $open("DATE($col) = ?"); $a[] = $v; } }
        $key = (string) ($f['sort'] ?? ''); if (!isset(self::SORTS[$key]) || $key === 'status') $key = 'badge';
        $dir = ($f['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $order = self::listOrder($key, $dir, $hid);   // #2570: the one order, as listPage's (listOrder): a private row last in its status, by ticket number alone
        $where = implode(' AND ', $w);
        $c = $pdo->prepare("SELECT status, priority, $hid h, COUNT(*) n FROM support_tickets WHERE $where GROUP BY status, priority, h"); $c->execute($a);
        $agg = []; foreach ($c->fetchAll(PDO::FETCH_ASSOC) as $r) { $s = (string) $r['status']; $agg[$s]['total'] = ($agg[$s]['total'] ?? 0) + (int) $r['n'];
            if ((int) $r['h']) $agg[$s]['private'] = ($agg[$s]['private'] ?? 0) + (int) $r['n']; else $agg[$s]['by'][(int) $r['priority']] = ($agg[$s]['by'][(int) $r['priority']] ?? 0) + (int) $r['n']; }
        $sections = []; $total = 0; $shown = 0; $one = count($groups) === 1;
        foreach ($groups as $s) {
            $n = (int) ($agg[$s]['total'] ?? 0); $total += $n;
            if ($n === 0 && !$one) continue;   // a status with none has no heading
            $lim = $one ? max(1, $limit) : max(1, $first); $off = $one ? max(0, $offset) : 0;
            $r = $pdo->prepare("SELECT *, $hid AS hidden_row FROM support_tickets WHERE $where AND status = ? ORDER BY $order LIMIT $lim OFFSET $off"); $r->execute(array_merge($a, [$s]));
            $rows = $r->fetchAll(PDO::FETCH_ASSOC); $shown += count($rows);
            $sections[] = ['status' => $s, 'total' => $n, 'by' => $agg[$s]['by'] ?? [], 'private' => (int) ($agg[$s]['private'] ?? 0), 'rows' => $rows];
        }
        $ids = []; foreach ($sections as $x) foreach ($x['rows'] as $r) if (!(int) $r['hidden_row']) $ids[] = (int) $r['id'];
        $last = [];
        if ($ids) foreach ($pdo->query('SELECT th.* FROM support_thread th JOIN (SELECT ticket_id, MAX(id) m FROM support_thread WHERE ticket_id IN (' . implode(',', $ids) . ') GROUP BY ticket_id) x ON x.m = th.id')->fetchAll(PDO::FETCH_ASSOC) as $l) $last[(int) $l['ticket_id']] = $l;
        foreach ($sections as &$x) foreach ($x['rows'] as &$r) {
            if ((int) $r['hidden_row']) { $r = self::masked($r); $r['last'] = null; $r['active'] = ''; continue; }   // #2525: its number, status and owner; private => 1
            $r['private'] = 0; $r['last'] = $last[(int) $r['id']] ?? null; $r['active'] = self::lastActivity($pdo, $r);
        }
        unset($x, $r);
        $all = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets WHERE merged_into IS NULL')->fetchColumn();
        return ['counts' => self::statusCounts($pdo), 'sections' => $sections, 'total' => $total, 'shown' => $shown, 'all' => $all, 'status' => $st];
    }

    // ---- #2536 (support queue release 2b): the waiting lines above the list (design #2487 v5: list-staff, list-jason*, list-paused, list-escalated; build-notes.md) --
    /**
     * What waits, for the lines above the list. $viewer: tv_support_viewer() ('' | 'pm' | 'founder'). Reads only; never throws.
     * Returns ['ok' => false] when it can't be read (a ticket is opened, one id), else ['ok' => true,
     *  'paused' => '' or the pause's words (SupportRun's paused, read with the database) when the queue is stopped outright (no ticket has a turn),
     *  'now' => [ticket refs] holding the queue's turn while it is paused with a turn, else those with a live call, 'next' => a ref or null (nextInOrder
     *  past 'now'), 'asks' => [refs] waiting for this viewer's answer (standing()'s who is "you"), 'restart' => late steps in Escalated (the PM only),
     *  'mine' => whether the viewer is one a question can wait for]. A ref: id, no, title ('' when private for this login: its number stands in), who.
     */
    public static function waitingLines(PDO $pdo, string $viewer = '', ?array $login = null): array
    {
        try {
            self::ensure($pdo); require_once __DIR__ . '/SupportRun.php';
            $ref = function (array $t) use ($pdo, $login): array {
                $full = false; try { $full = self::access($pdo, $t, $login) === 'full'; } catch (Throwable $x) { $full = false; }   // fails closed: a private ticket is its number only
                return ['id' => (int) $t['id'], 'no' => (string) $t['ticket_no'], 'title' => $full ? self::shortTitle($t) : '', 'who' => '', 'full' => $full];
            };
            $get = function (array $ids) use ($pdo): array { $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids) return [];
                return $pdo->query('SELECT * FROM support_tickets WHERE merged_into IS NULL AND id IN (' . implode(',', $ids) . ") AND status NOT IN ('Resolved', 'Closed') ORDER BY " . self::orderBy('badge', 'ASC'))->fetchAll(PDO::FETCH_ASSOC); };
            $out = ['ok' => true, 'paused' => '', 'now' => [], 'next' => null, 'asks' => [], 'restart' => 0, 'mine' => in_array($viewer, ['pm', 'founder', 'ceo'], true)];
            $d = SupportRun::pause($pdo);
            if ($d !== null && !$d['allow']) $out['paused'] = (string) preg_replace('/^paused: /', '', SupportRun::paused(0, $pdo));   // a full stop: nothing has the turn
            $nowIds = $d !== null ? $d['allow'] : array_map('intval', $pdo->query("SELECT DISTINCT ticket_id FROM support_tasks WHERE status IN ('Queued', 'Running') AND call_id LIKE 'st-%' LIMIT 50")->fetchAll(PDO::FETCH_COLUMN));
            $nowT = $get($nowIds);
            if ($d === null) $nowT = array_values(array_filter($nowT, fn ($t) => self::liveCall($pdo, (int) $t['id'])));   // no pause: only a ticket whose call is live is "now" (the wheel's one rule)
            $out['now'] = array_map($ref, $nowT);
            $n = $d === null ? null : SupportQueue::nextInOrder($pdo, array_merge($nowIds, $d !== null && $d['together'] ? $d['list'] : []));
            if ($n !== null) { $out['next'] = $ref($n); if ($out['next']['full']) { $s = self::standing($pdo, $n, $viewer); if ($s['kind'] === 'waiting' && $s['who'] !== '') $out['next']['who'] = $s['who']; } }
            // whose answer waits: Pending and Escalated tickets, and any with a stopped task (its one question); the PM's late steps counted apart
            $rows = $pdo->query("SELECT * FROM support_tickets WHERE merged_into IS NULL AND (status IN ('Pending', 'Escalated') OR (status NOT IN ('Resolved', 'Closed') AND id IN (SELECT ticket_id FROM support_tasks WHERE status = 'No-go'))) ORDER BY " . self::orderBy('badge', 'ASC') . ' LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
            $me = ['pm' => 'the Project Manager', 'founder' => 'Jason', 'ceo' => 'the CEO'][$viewer] ?? ''; $out['me'] = $me;   // 'ceo': for the CEO task's packet, never the page (#2569, PM 23160: the CEO has no staff login); standing()'s own name for it
            foreach ($rows as $t) {
                if ($me === '') break;
                $s = self::standing($pdo, $t, $viewer);   // masked when it isn't this login's to read: kind 'private', never counted as theirs
                if ($s['kind'] === 'late_step') { if ($viewer === 'pm' && (string) $t['status'] === 'Escalated') $out['restart']++; continue; }
                if (in_array($s['kind'], ['waiting', 'stopped'], true) && $s['who'] === $me) $out['asks'][] = ['line' => (string) $s['line']] + $ref($t);
            }
            return $out;
        } catch (Throwable $x) {
            error_log('support waiting lines: ' . $x->getMessage());
            try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'support-waiting-lines-read', 'what' => 'The support queue\'s waiting lines could not be read', 'component' => 'support-queue', 'detail' => mb_substr($x->getMessage(), 0, 240) . '. Next: the IT manager looks at SupportQueue::waitingLines; the list says "What waits couldn\'t be read just now" meanwhile.'], $pdo); } catch (Throwable $y) {}   // FAILURE-IS-A-TICKET: one id, one ticket
            return ['ok' => false];
        }
    }
}
