<?php
// app/lib/GaugeTasks.php — what a person does from a gauge's panel (the gauge panel, approved by Jason 2026-11-23;
// handoffs/gauge-panel.md; CLAUDE.md "Every action is a task"). One table, each site's own (staging class: own):
//   - fix: Request a fix on one item (an issue, a thing not built, a check that doesn't reach it). With no direct action, the
//     item is sent to a build: the request is kept here, named for its gauge ("the Discovery build"), shown on the row as
//     "Requested: the … build has it · who · when" with Undo, reported by health.php so the daily fetch writes build-requests.json and the
//     session manager queues it under the owning session (its ruling on Q1, 2026-11-23). It clears by itself once the
//     item's check passes: the item no longer stands where it was sent from (Jason: "once fixed it should clear the issue").
//   - scope / target: Jason's own decisions on a gauge (gauge-lifecycle §3, §8 decided 2's note): Approve the scope moves
//     a development gauge out of Planning; Approve the target sets a runtime gauge's target to the one proposed. Each read by
//     ControlGauges over gauges.json at once, and reported by health.php so gauges.py records it (the ruling on Q3).
//   - The Work queue (Jason, 2026-11-24: "Make a gauge for this and have its queue from the development board. We need to be
//     able to add tasks to the queue and manage them so we don't fall out of score or forget what we identified as needing
//     to be done"): Add a task writes the same fix record, on a gauge or an area (area:<slug>), with its why and source,
//     bucket 'task' (an item no gauge row moves). Each is taken by a person or moved to a session (owner), named for its
//     release (rel), edited with History (every change in the logbook), withdrawn with a reason, and done when its check
//     passes or its release is live (site_releases), never by a press. Late: a day old and nobody has it (kit-buttons' rule).
// Every press, and every Undo, is in the board's logbook too (ControlLog). Who is a staff member's name, never a member's.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/QueueTruth.php';
require_once __DIR__ . '/QueueReview.php';

final class GaugeTasks
{
    public const KINDS = ['fix', 'scope', 'target'];
    /** An Undo is offered for a day; after that the row's line stands (Undo stays in the logbook's history only). */
    public const UNDO_HOURS = 24;
    private static bool $ready = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_tasks (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL,
            tz VARCHAR(64) NOT NULL DEFAULT '', gauge VARCHAR(80) NOT NULL, item VARCHAR(255) NOT NULL DEFAULT '', kind VARCHAR(10) NOT NULL,
            what VARCHAR(400) NOT NULL DEFAULT '', bucket VARCHAR(10) NOT NULL DEFAULT '', value VARCHAR(255) NOT NULL DEFAULT '',
            who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, undone_at DATETIME NULL, cleared_at DATETIME NULL,
            why VARCHAR(400) NOT NULL DEFAULT '', source VARCHAR(255) NOT NULL DEFAULT '', owner VARCHAR(80) NOT NULL DEFAULT '', owner_at DATETIME NULL,
            rel VARCHAR(120) NOT NULL DEFAULT '', done_how VARCHAR(255) NOT NULL DEFAULT '',
            goal TEXT NULL, in_scope TEXT NULL, out_scope TEXT NULL, done_when TEXT NULL, priority TINYINT NULL,
            ticket VARCHAR(12) NOT NULL DEFAULT 'work', stage VARCHAR(16) NULL, stage_at DATETIME NULL, tier TINYINT NULL, audit_key VARCHAR(120) NOT NULL DEFAULT '', parent_id INT UNSIGNED NULL, flag VARCHAR(20) NOT NULL DEFAULT '',
            KEY gauge_item (gauge, item), KEY kind_at (kind, at), KEY ticket_stage (ticket, stage)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");   // Piece 2's columns (ticket … parent_id): 2026-11-25_tickets.sql adds them to a table made before   // the Work queue's columns: 2026-11-24_work_queue.sql and 2026-11-24_task_scope.sql add them to a table made before
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_steps (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
            pos INT NOT NULL DEFAULT 0, see VARCHAR(600) NOT NULL DEFAULT '', do_what VARCHAR(600) NOT NULL DEFAULT '', confirm VARCHAR(600) NOT NULL DEFAULT '',
            at DATETIME NOT NULL, who VARCHAR(80) NOT NULL DEFAULT '', done_at DATETIME NULL, done_by VARCHAR(80) NOT NULL DEFAULT '', tz VARCHAR(64) NOT NULL DEFAULT '',
            KEY task_pos (task_id, pos)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_adrs (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
            adr CHAR(4) NOT NULL, at DATETIME NOT NULL, who VARCHAR(80) NOT NULL DEFAULT '', removed_at DATETIME NULL, removed_by VARCHAR(80) NOT NULL DEFAULT '',
            KEY task_adr (task_id, adr)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_moves (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
            tz VARCHAR(64) NOT NULL DEFAULT '', from_stage VARCHAR(16) NOT NULL DEFAULT '', to_stage VARCHAR(16) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', why VARCHAR(400) NOT NULL DEFAULT '',
            run_id INT UNSIGNED NULL, KEY task_at (task_id, at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_briefs (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
            decision TEXT NULL, why_you TEXT NULL, boundary VARCHAR(20) NOT NULL DEFAULT '', a_text TEXT NULL, a_pros TEXT NULL, a_cons TEXT NULL, b_text TEXT NULL, b_pros TEXT NULL, b_cons TEXT NULL,
            recommend CHAR(1) NOT NULL DEFAULT '', delay_impact TEXT NULL, cost VARCHAR(255) NOT NULL DEFAULT '', answer CHAR(1) NOT NULL DEFAULT '', answer_words TEXT NULL,
            answered_by VARCHAR(80) NOT NULL DEFAULT '', answered_at DATETIME NULL, answer_tz VARCHAR(64) NOT NULL DEFAULT '', precedent VARCHAR(255) NOT NULL DEFAULT '',
            UNIQUE KEY task (task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    private static function gaugeOk(string $g): bool { return (bool) preg_match('/^(dev|rt|area):[A-Za-z0-9_-]{1,60}$/', $g); }

    // ---- the Work queue ----------------------------------------------------------------------------------------------------
    /** A task a day old that nobody has (no owner, no session's pickup) is late (kit-buttons: "Not picked up yet after a day"). */
    public const LATE_HOURS = 24;

    /** Add a task to the queue: what, why and where it came from, on a gauge or an area. Returns its id (the same what on the same place: the one task stands). */
    public static function add(PDO $pdo, string $gauge, string $what, string $why, string $source, string $who, int $uid, string $tz = '', string $ticket = 'work', ?int $parent = null): int
    {
        if (!isset(self::TICKETS[$ticket])) throw new RuntimeException('Choose Work, Audit or Resolution.');
        self::ensure($pdo);
        if (!self::gaugeOk($gauge)) throw new RuntimeException('Which gauge or area is it for?');
        $what = trim(preg_replace('/\s+/', ' ', $what)); if ($what === '') throw new RuntimeException('Say what needs to be done.');
        if (trim($why) === '') throw new RuntimeException('Say why: what it fixes or who asked.');
        if ($who === '') throw new RuntimeException('Only a staff member can add a task.');
        $open = self::openFor($pdo, $gauge, $what); if ($open) return (int) $open['id'];
        // #2031: a system-made ticket (no person's account) passes the ticket guard: never about a ticket that is itself about one, one open
        // per path and subject (said again there), and a path spawning past ticket_spawn_hour is paused (TicketGuard; throws "Not opened"/"Paused")
        $sys = $uid === 0 && (require_once __DIR__ . '/TicketGuard.php') && TicketGuard::systemMade($source, $uid, $who);
        if ($sys && ($g = TicketGuard::before($pdo, $gauge, $what, $source, $parent, $ticket)) > 0) return $g;
        $pdo->prepare("INSERT INTO control_gauge_tasks (at, tz, gauge, item, kind, what, bucket, value, who, uid, why, source) VALUES (UTC_TIMESTAMP(), ?, ?, ?, 'fix', ?, 'task', '', ?, ?, ?, ?)")
            ->execute([self::tz($tz), $gauge, mb_substr($what, 0, 255), mb_substr($what, 0, 400), mb_substr($who, 0, 80), $uid, mb_substr(trim($why), 0, 400), mb_substr(trim($source), 0, 255)]);
        $id = (int) $pdo->lastInsertId();
        // its type and its first stage (piece2-team.md §3.1): Work at Planning, Audit at Found, Resolution at Brief
        $pdo->prepare('UPDATE control_gauge_tasks SET ticket = ?, stage = ?, stage_at = UTC_TIMESTAMP(), parent_id = ? WHERE id = ?')->execute([$ticket, array_key_first(self::stagesOf($ticket)), $parent, $id]);
        if ($sys) TicketGuard::opened($pdo, $id, $source, $parent);   // #2031: its path and subject, and the growth check
        if ($ticket === 'resolution') $pdo->prepare('INSERT INTO control_gauge_task_briefs (task_id, decision) VALUES (?, ?)')->execute([$id, mb_substr($what, 0, 4000)]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' added to the Work queue' . ($ticket !== 'work' ? ' as ' . strtolower(self::TICKETS[$ticket][0]) : '') . ': ' . $what, $who, '', $tz);
        QueueTruth::onNew($pdo, $id, $tz);   // the PM sets a priority on every new ticket (#609)
        // born under review while a proving set is in force, unless a live alarm, Critical or the loop's ticket for one that runs (#1136 release 2)
        try { require_once __DIR__ . '/QueueReview.php'; QueueReview::onNew($pdo, $id, $tz); } catch (Throwable $x) { error_log('new ticket review #' . $id . ': ' . $x->getMessage()); }
        if ($ticket === 'work') {   // the PM sets the lane and dispatches a new Work ticket the moment it exists (an event, R38; 0182, 2026-12-04)
            try { require_once __DIR__ . '/TeamRunner.php'; require_once __DIR__ . '/QueueDispatch.php'; TeamRunner::setLanes($pdo, $id); QueueDispatch::dispatch($pdo, $id, QueueDispatch::pm($pdo), $tz); }
            catch (Throwable $x) { error_log('new ticket #' . $id . ': ' . $x->getMessage()); }
        }
        return $id;
    }

    /** A held Planning ticket's gate read again at once when its scope changes (R38; move 1123: a filled gap leaves no "Still missing…" behind; #609). */
    private static function regate(PDO $pdo, array $r, string $who, string $tz = ''): void
    {
        if ((((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning' || trim((string) ($r['hold'] ?? '')) === '') return;
        // only its words are read again (the gate's own reasons, as the drain would write them); the move itself stays the drain's and the events'
        try { require_once __DIR__ . '/QueueDispatch.php'; $t = self::task($pdo, (int) $r['id']); if (!$t) return;
            $h = mb_substr(implode(' · ', QueueDispatch::scope($pdo, $t, trim((string) $t['owner']) === '' ? QueueDispatch::pm($pdo) : '')), 0, 400);
            if ($h !== (string) $t['hold']) $pdo->prepare('UPDATE control_gauge_tasks SET hold = ? WHERE id = ?')->execute([$h, (int) $t['id']]);
        } catch (Throwable $x) { error_log('regate #' . $r['id'] . ': ' . $x->getMessage()); }
    }

    /** One task row, or null. */
    public static function task(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE id = ? AND kind = 'fix'"); $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Edit what a person entered (CLAUDE.md "Edit or Undo"): what, why, source, gauge; each old value kept in the logbook (its History). */
    public static function edit(PDO $pdo, int $id, array $in, string $who, string $tz = ''): string
    {
        $r = self::task($pdo, $id);
        if (!$r || $r['undone_at'] !== null || $r['cleared_at'] !== null) throw new RuntimeException('That task is done or withdrawn: it can\'t be edited. It\'s in the logbook.');
        $set = []; $vals = []; $log = [];
        foreach (['what' => [400, 'what'], 'why' => [400, 'why'], 'source' => [255, 'source'], 'gauge' => [80, 'place'],
            'goal' => [2000, 'goal'], 'in_scope' => [4000, 'in scope'], 'out_scope' => [4000, 'out of scope'], 'done_when' => [2000, 'done when'], 'due_on' => [10, 'due']] as $k => [$max, $word]) {
            if (!array_key_exists($k, $in)) continue;
            if ($k === 'due_on') {   // its due date (decisions/0181 §2's note of 2026-12-02): a day, or none
                if (!array_key_exists('due_on', $r)) throw new RuntimeException('Due dates aren\'t on the queue yet: they come with its update.');
                $v = trim((string) $in[$k]); $d = $v === '' ? false : DateTime::createFromFormat('!Y-m-d', $v);
                if ($v !== '' && (!$d || $d->format('Y-m-d') !== $v)) throw new RuntimeException('Give the due date as a day (2026-12-21), or leave it empty.');
                if ($v === (string) ($r['due_on'] ?? '')) continue;
                $set[] = 'due_on = ?'; $vals[] = $v === '' ? null : $v; $log[] = 'due ' . ((string) ($r['due_on'] ?? '') ?: 'not set') . ' → ' . ($v ?: 'not set'); continue; }
            $multi = in_array($k, self::SCOPE, true);   // the scope keeps its lines; the one-line fields fold their spaces
            $v = $multi ? trim(str_replace("\r", '', (string) $in[$k])) : trim(preg_replace('/\s+/', ' ', (string) $in[$k]));
            if ($k === 'gauge' && !self::gaugeOk($v)) throw new RuntimeException('Which gauge or area is it for?');
            if (in_array($k, ['what', 'why'], true) && $v === '') throw new RuntimeException('Its ' . $word . ' can\'t be empty.');
            if ($v === (string) ($r[$k] ?? '')) continue;
            $set[] = $k . ' = ?'; $vals[] = mb_substr($v, 0, $max);
            if ($k === 'what') { $set[] = 'item = ?'; $vals[] = mb_substr($v, 0, 255); }
            $log[] = $word . ' "' . mb_substr((string) ($r[$k] ?? ''), 0, 120) . '" → "' . mb_substr($v, 0, 120) . '"';
        }
        // its priority level and a special request's tag (QueueTruth, #609): after the date, so Due finds the date just set
        $lv = array_key_exists('level', $in) ? (string) $in['level'] : (array_key_exists('priority', $in) ? (string) $in['priority'] : null);
        if ($lv !== null && QueueTruth::parse($lv) === '') throw new RuntimeException('Choose its priority: Critical, Urgent, Due or Routine.');
        if (!$set && $lv === null && !array_key_exists('asked_by', $in)) return 'Nothing changed.';
        if ($set) { $vals[] = $id; $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' edited: ' . implode('; ', $log), $who, '', $tz); }
        $say = [];
        if (array_key_exists('asked_by', $in)) $say[] = QueueTruth::ask($pdo, $id, (string) $in['asked_by'], $who, $tz);
        if ($lv !== null) $say[] = QueueTruth::set($pdo, $id, QueueTruth::parse($lv), $who, '', $tz);
        if ($set) self::regate($pdo, $r, $who, $tz);
        return $set ? trim('Saved. The old words are in its History. ' . implode(' ', $say)) : implode(' ', $say);
    }

    /**
     * Hand a ticket off to another lane (decisions/0180 §7 "Sequential hand-offs: cross-lane work moves one lane at a time,
     * with hand-off notes"; R2). The note is required and kept; a Team role's hold is released so the receiving lane takes it
     * up (a person's stays theirs); the lane is stored from here on. $actor: the role's slug, or 'founder' (TeamRoster::mayHandOff).
     */
    public static function handOff(PDO $pdo, int $id, string $to, string $note, string $who, string $actor, string $tz = ''): string
    {
        require_once __DIR__ . '/TeamRoster.php';
        $r = self::task($pdo, $id); if (!$r) throw new RuntimeException('That task isn\'t in the queue.');
        if ($r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('Task #' . $id . ' is closed: nothing to hand off.');
        if (!in_array($to, TeamRoster::LANES, true)) throw new RuntimeException('Choose one of the seven lanes.');
        $from = TeamRoster::lane($pdo, $r);
        if ($to === $from) return 'It\'s in ' . TeamRoster::laneName($pdo, $to) . '\'s lane already.';
        $note = trim($note); if (mb_strlen($note) < 10) throw new RuntimeException('Say what the next lane needs to know (a sentence): it goes with the ticket.');
        [$ok, $why] = TeamRoster::mayHandOff($pdo, $from, $actor); if (!$ok) throw new RuntimeException($why);
        $role = str_starts_with((string) $r['owner'], 'system · ');
        $pdo->prepare('UPDATE control_gauge_tasks SET lane = ?, handoff = ?' . ($role ? ', owner = \'\', owner_at = NULL' : '') . ' WHERE id = ?')->execute([$to, mb_substr($note, 0, 400), $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' handed off from ' . TeamRoster::laneName($pdo, $from) . ' to ' . TeamRoster::laneName($pdo, $to) . ': ' . $note, $who, '', $tz);
        return 'Handed off to ' . TeamRoster::laneName($pdo, $to) . ', with your note.' . ($role ? ' ' . $r['owner'] . ' no longer holds it.' : '');
    }

    /** Take a task (owner: the person) or move it to a session (owner: the session's name); logged. */
    public static function assign(PDO $pdo, int $id, string $owner, string $who, string $tz = ''): string
    {
        $r = self::task($pdo, $id);
        if (!$r || $r['undone_at'] !== null || $r['cleared_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        $owner = trim($owner); if ($owner === '') throw new RuntimeException('Who has it?');
        if ($owner === (string) $r['owner']) return 'It\'s already with ' . $owner . '.';
        $pdo->prepare('UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ?')->execute([mb_substr($owner, 0, 80), $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ($r['owner'] !== '' ? ' moved from ' . $r['owner'] . ' to ' : ' taken by ') . $owner . ': ' . $r['what'], $who, '', $tz);
        return $owner === $who ? 'Taken: it\'s yours.' : 'Moved to ' . $owner . '.';
    }

    /** Name the release that will put it live (the queue reads "Being fixed in <release>"; it's done once that release is live). */
    public static function release(PDO $pdo, int $id, string $rel, string $who, string $tz = ''): string
    {
        $r = self::task($pdo, $id);
        if (!$r || $r['undone_at'] !== null || $r['cleared_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        $rel = trim($rel); if (!preg_match('/^[A-Za-z0-9._-]{1,120}$/', $rel)) throw new RuntimeException('Name its release as its zip is named (e.g. work-queue.zip).');
        $pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute([$rel, $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' being fixed in ' . $rel . ': ' . $r['what'], $who, '', $tz);
        // #1136 r5 (the e2e chain test): its own moves are read on this event (R38), not at the queue's next read: Building → Implementation
        // now, and on to Confirmation with its verify call when that release is already live
        self::advanceOne($pdo, $id);
        return 'Being fixed in ' . $rel . '.';
    }

    /** Withdraw a task, with its reason (a decision changed, a duplicate); kept for the record and in the logbook. */
    public static function withdraw(PDO $pdo, int $id, string $reason, string $who, string $tz = ''): string
    {
        $r = self::task($pdo, $id);
        if (!$r || $r['undone_at'] !== null || $r['cleared_at'] !== null) throw new RuntimeException('That task is already done or withdrawn.');
        $reason = trim($reason); if ($reason === '') throw new RuntimeException('Say why it\'s withdrawn: it\'s kept with the task.');
        $pdo->prepare('UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ? AND undone_at IS NULL')->execute([mb_substr('Withdrawn: ' . $reason, 0, 255), $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' withdrawn: ' . $reason . ' (' . $r['what'] . ')', $who, '', $tz);
        return 'Withdrawn. It\'s kept in the logbook with your reason.';
    }

    /**
     * The queue: every open task and fix request, and those done or withdrawn in the last 7 days, each with its state
     * (open | working | waiting | hold | fixing | done | withdrawn; #609), its level, flags and what it waits on. $pickups: gauges.json's pickups (id =>
     * [session, release]), the sessions' own record; a task done when its release is live is closed here, at once, and logged.
     */
    public static function queue(PDO $pdo, array $pickups = []): array
    {
        self::ensure($pdo);
        $live = [];
        try { foreach ($pdo->query("SELECT zip_name, live_at FROM site_releases WHERE state = 'live' AND zip_name <> ''")->fetchAll(PDO::FETCH_ASSOC) as $x) $live[(string) $x['zip_name']] = (string) $x['live_at']; } catch (Throwable $x) {}
        $out = []; $now = time();
        // the truth about each (QueueTruth, #609): its activity, and what it waits on, read once for the whole queue
        QueueTruth::ensure($pdo); $act = QueueTruth::lastActivity($pdo); $ctx = QueueTruth::context($pdo);
        // #618: tickets whose consolidating ticket is done retire now (the event, read here as the advance below is), and a retired one is in no list
        QueueReview::ensure($pdo); QueueReview::retireDone($pdo);
        $adr = []; try { $adr = array_flip(array_map('intval', $pdo->query('SELECT DISTINCT task_id FROM control_gauge_task_adrs WHERE removed_at IS NULL')->fetchAll(PDO::FETCH_COLUMN))); } catch (Throwable $x) {}
        if (!class_exists('PmCommand')) require_once __DIR__ . '/PmCommand.php';
        foreach ($pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND retired_at IS NULL AND ((undone_at IS NULL AND cleared_at IS NULL) OR COALESCE(cleared_at, undone_at) > UTC_TIMESTAMP() - INTERVAL 7 DAY) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $pk = $pickups[(int) $r['id']] ?? null;
            $owner = (string) $r['owner'] !== '' ? (string) $r['owner'] : (string) ($pk['session'] ?? '');
            $rel = (string) $r['rel'] !== '' ? (string) $r['rel'] : (string) ($pk['release'] ?? '');
            if ($r['cleared_at'] === null && $r['undone_at'] === null) $r = self::advance($pdo, $r, $rel, isset($live[$rel]) && $rel !== '');   // the stages the system moves by its own checks
            // its state, from what is happening now (#609; Jason, 2026-12-09: "refresh the priorities and statuses"): Working only
            // while there's activity (a session's claim, which QueueDispatch::sweep clears when it goes quiet, or a person or
            // session named as its owner with activity inside its stall time); Waiting on… what, named; late and stalled are flags
            $id = (int) $r['id']; $last = $act[$id] ?? (int) strtotime($r['at'] . ' UTC'); $sg = (string) ($r['stage'] ?? '');
            $person = $owner !== '' && !str_starts_with($owner, 'system · ');
            // #628: $active, never $live: $live is the live releases every row's advance() reads (reused here, only the first row could advance)
            $active = trim((string) ($r['session'] ?? '')) !== '' || ($person && $now - $last < PmCommand::stallMinutes(isset($r['priority']) ? (int) $r['priority'] : null) * 60);
            $closed = $r['undone_at'] !== null || $r['cleared_at'] !== null;
            $gate = !$closed && $sg === 'planning' && (((string) ($r['ticket'] ?? 'work')) ?: 'work') === 'work' ? array_values(array_filter([trim((string) $r['goal']) === '' ? 'a goal' : '', trim((string) $r['done_when']) === '' ? 'Done when' : self::doneWhenJob((string) $r['done_when']),
                !isset($adr[$id]) ? 'a decision attached (or "No decision applies")' : '', trim((string) $r['owner']) === '' ? 'someone to have it (Take it)' : ''])) : [];   // the Planning gate's scope part, read now (no design ask from a read)
            $design = []; if (!$closed && $sg === 'planning') { try { require_once __DIR__ . '/DesignGate.php'; $design = DesignGate::due($pdo, $r); } catch (Throwable $x) {} }
            $wait = QueueTruth::waitingOn($r, ['hold' => $sg === 'planning' ? (string) ($r['hold'] ?? '') : '', 'gate' => $gate, 'approval' => $ctx['approval'][$id] ?? '', 'design' => $design, 'batch' => $ctx['batch'][$id] ?? '', 'help' => $ctx['help'][$id] ?? []]);
            $state = $r['undone_at'] !== null ? 'withdrawn' : ($r['cleared_at'] !== null ? 'done' : ($rel !== '' ? 'fixing' : (QueueReview::paused($r) ? 'review' : ($sg === self::HOLD ? 'hold' : ($active ? 'working' : ($wait ? 'waiting' : 'open'))))));   // review: Under review (#618)
            $out[] = $r + ['state' => $state, 'owner_now' => $owner, 'rel_now' => $rel, 'task' => $r['bucket'] === 'task', 'level' => QueueTruth::level($r),
                'waiting_on' => $wait, 'flags' => QueueTruth::flags($r, $now, $last, $wait[0] ?? ''), 'last_at' => $last];
        }
        return $out;
    }

    /** The scope's fields (Jason, 2026-11-24: "Each task must open and allow me to scope and set priorities and work that needs to be done"). */
    public const SCOPE = ['goal', 'in_scope', 'out_scope', 'done_when'];
    /** Priority, each with its meaning (CLAUDE.md "Words and lists": a choice that needs explaining carries it). */
    /** The priority levels by their number (QueueTruth::LEVELS, #609). */
    public const PRIORITY = [1 => ['Critical', 'live harm, money or the site down: starts at once, stalled after 1 hour, Jason told'], 2 => ['Urgent', 'today: stalled after 4 hours'],
        3 => ['Due', 'by its due date, overdue first'], 4 => ['Routine', 'oldest first, rising as it waits']];

    /** A task's steps, in order: each a see, do, confirm (CLAUDE.md "Every action is a task"). */
    public static function steps(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM control_gauge_task_steps WHERE task_id = ? ORDER BY pos, id'); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function open(PDO $pdo, int $id): array
    {
        $r = self::task($pdo, $id);
        if (!$r || $r['undone_at'] !== null || $r['cleared_at'] !== null) throw new RuntimeException('That task is done or withdrawn: its steps can\'t change. It\'s in the logbook.');
        return $r;
    }

    /** Add a step: what to see, what to do, how it's confirmed. */
    public static function stepAdd(PDO $pdo, int $id, string $see, string $do, string $confirm, string $who, string $tz = ''): int
    {
        self::open($pdo, $id);
        $do = trim(preg_replace('/\s+/', ' ', $do)); if ($do === '') throw new RuntimeException('Say what to do in this step.');
        $pos = (int) $pdo->query('SELECT COALESCE(MAX(pos), 0) + 1 FROM control_gauge_task_steps WHERE task_id = ' . (int) $id)->fetchColumn();
        $pdo->prepare('INSERT INTO control_gauge_task_steps (task_id, pos, see, do_what, confirm, at, who, tz) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)')
            ->execute([$id, $pos, mb_substr(trim($see), 0, 600), mb_substr($do, 0, 600), mb_substr(trim($confirm), 0, 600), mb_substr($who, 0, 80), self::tz($tz)]);
        $sid = (int) $pdo->lastInsertId();
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' step ' . $pos . ' added: ' . $do, $who, '', $tz);
        return $sid;
    }

    /** Edit a step (its words, or whether it's confirmed: a record corrected, never undone); the old words kept in the task's History. */
    public static function stepEdit(PDO $pdo, int $sid, array $in, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM control_gauge_task_steps WHERE id = ?'); $st->execute([$sid]); $s = $st->fetch(PDO::FETCH_ASSOC);
        if (!$s) throw new RuntimeException('That step isn\'t there any more.');
        self::open($pdo, (int) $s['task_id']);
        $set = []; $vals = []; $log = [];
        foreach (['see' => 'see', 'do_what' => 'do', 'confirm' => 'confirm'] as $k => $word) {
            if (!array_key_exists($k, $in)) continue;
            $v = trim(preg_replace('/\s+/', ' ', (string) $in[$k]));
            if ($k === 'do_what' && $v === '') throw new RuntimeException('Say what to do in this step.');
            if ($v === (string) $s[$k]) continue;
            $set[] = $k . ' = ?'; $vals[] = mb_substr($v, 0, 600); $log[] = $word . ' "' . mb_substr((string) $s[$k], 0, 100) . '" → "' . mb_substr($v, 0, 100) . '"';
        }
        if (array_key_exists('done', $in)) {
            $done = (bool) $in['done'];
            if ($done && $s['done_at'] === null) { $set[] = 'done_at = UTC_TIMESTAMP()'; $set[] = 'done_by = ?'; $vals[] = mb_substr($who, 0, 80); $set[] = 'tz = ?'; $vals[] = self::tz($tz); $log[] = 'confirmed done'; }
            if (!$done && $s['done_at'] !== null) { $set[] = 'done_at = NULL'; $set[] = "done_by = ''"; $log[] = 'corrected: not done after all (it was confirmed by ' . $s['done_by'] . ')'; }
        }
        if (!$set) return 'Nothing changed.';
        $vals[] = $sid; $pdo->prepare('UPDATE control_gauge_task_steps SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals);
        ControlLog::add($pdo, 'control', '', 'Task #' . $s['task_id'] . ' step ' . $s['pos'] . ' edited: ' . implode('; ', $log), $who, '', $tz);
        return in_array('confirmed done', $log, true) && count($log) === 1 ? 'Confirmed: step ' . $s['pos'] . ' is done.' : 'Saved. The old words are in its History.';
    }

    /**
     * The decisions (ADRs) a task rests on (Jason, 2026-11-24: "need task to show what ADR is attached to it or have the ability to
     * look and assign adrs"): each from the admin's own list of decisions (DocsRepo::all(), System Configuration → Decisions),
     * never a second list. Attached and detached through Edit, each change in the task's History.
     */
    public static function adrs(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT adr, at, who FROM control_gauge_task_adrs WHERE task_id = ? AND removed_at IS NULL ORDER BY adr'); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Every decision the admin knows: num => [num, title, file, status, replaced_by] (the Decisions page's own list). */
    public static function decisions(): array
    {
        $f = __DIR__ . '/DocsRepo.php';
        $clean = function (array $all): array { foreach ($all as $n => &$d) $d['title'] = preg_replace('/^' . preg_quote((string) $n, '/') . '\s*[:·.\-–]\s*/u', '', (string) $d['title']); unset($d); return $all; };   // the register's titles start with their number; the number is shown once
        if (is_file($f)) { try { require_once $f; return $clean(DocsRepo::all()); } catch (Throwable $x) {} }
        $out = []; $d = __DIR__ . '/../data/decisions-index.php';
        if (is_file($d)) foreach ((array) require $d as $r) if (($r[4] ?? '') !== 'note') $out[$r[0]] = ['num' => $r[0], 'title' => $r[1], 'file' => $r[3], 'status' => '', 'replaced_by' => ''];
        return $clean($out);
    }

    /** Attach a decision to a task (once: attached again, it stands). */
    public static function adrAttach(PDO $pdo, int $id, string $adr, string $who, string $tz = ''): string
    {
        self::open($pdo, $id);
        $adr = str_pad(preg_replace('/\D/', '', $adr), 4, '0', STR_PAD_LEFT);
        $all = self::decisions(); if (!isset($all[$adr])) throw new RuntimeException('There\'s no decision ' . $adr . ' in System Configuration → Decisions.');
        foreach (self::adrs($pdo, $id) as $a) if ($a['adr'] === $adr) return $adr . ' is already attached.';
        $pdo->prepare('INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (?, ?, UTC_TIMESTAMP(), ?)')->execute([$id, $adr, mb_substr($who, 0, 80)]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' decision ' . $adr . ' attached: ' . $all[$adr]['title'], $who, '', $tz);
        if ($t = self::task($pdo, $id)) self::regate($pdo, $t, $who, $tz);
        return 'Attached: ' . $adr . ', ' . $all[$adr]['title'] . '.';
    }

    /** Edit the attached decisions: keep only $keep (the others detached, each logged; kept in the table for the record). */
    public static function adrKeep(PDO $pdo, int $id, array $keep, string $who, string $tz = ''): string
    {
        self::open($pdo, $id);
        $keep = array_map(fn ($a) => (string) $a === 'none' ? 'none' : str_pad(preg_replace('/\D/', '', (string) $a), 4, '0', STR_PAD_LEFT), $keep); $gone = [];
        foreach (self::adrs($pdo, $id) as $a) {
            if (in_array($a['adr'], $keep, true)) continue;
            $pdo->prepare('UPDATE control_gauge_task_adrs SET removed_at = UTC_TIMESTAMP(), removed_by = ? WHERE task_id = ? AND adr = ? AND removed_at IS NULL')->execute([mb_substr($who, 0, 80), $id, $a['adr']]);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' decision ' . $a['adr'] . ' detached', $who, '', $tz); $gone[] = $a['adr'];
        }
        return $gone ? 'Saved: ' . implode(', ', $gone) . ' detached. It\'s in the task\'s History.' : 'Nothing changed.';
    }

    /** A task's History: every line the logbook keeps for it (added, edited with the old words, taken, moved, its release, done, withdrawn), oldest first. */
    public static function history(PDO $pdo, int $id): array
    {
        try { ControlLog::ensure($pdo);
            $st = $pdo->prepare("SELECT at, tz, what, who FROM control_log WHERE what LIKE ? ORDER BY id"); $st->execute(['Task #' . $id . ' %']);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) $r['kind'] = 'log';   // a History line; TaskThread adds its staff posts beside these
            unset($r);
            return $rows;
        } catch (Throwable $x) { return []; }
    }

    /** The queue's counts for its gauge: open, working, waiting, on hold, fixing, done (7 days), withdrawn (7 days); late, stalled and Jason's. */
    public static function counts(array $queue): array
    {
        // states, and the flags and Jason's share counted beside them (#609): late and stalled are flags, not states
        $c = ['open' => 0, 'working' => 0, 'waiting' => 0, 'review' => 0, 'hold' => 0, 'fixing' => 0, 'done' => 0, 'withdrawn' => 0, 'late' => 0, 'stalled' => 0, 'founder' => 0];
        foreach ($queue as $t) { $c[$t['state']] = ($c[$t['state']] ?? 0) + 1;
            if (($t['flags']['late'] ?? '') !== '') $c['late']++; if (($t['flags']['stalled'] ?? '') !== '') $c['stalled']++;
            if (($t['waiting_on'][0] ?? '') === 'jason') $c['founder']++; }
        return $c;
    }

    /**
     * Request a fix on one item: the request kept, and logged. $bucket: where the item stood (fail|build|check), so it clears when
     * it no longer stands there. $build: the gauge's name for the line ("Discovery"). Returns the new row's id.
     */
    public static function fix(PDO $pdo, string $gauge, string $item, string $bucket, string $what, string $build, string $who, int $uid, string $tz = ''): int
    {
        self::ensure($pdo);
        if (!self::gaugeOk($gauge)) throw new RuntimeException('Which gauge?');
        $item = trim($item); if ($item === '') throw new RuntimeException('Which item?');
        if (!in_array($bucket, ['fail', 'build', 'check'], true)) throw new RuntimeException('That item has nothing to fix.');
        if ($who === '') throw new RuntimeException('Only a staff member can send a fix.');
        $open = self::openFor($pdo, $gauge, $item);
        if ($open) return (int) $open['id'];   // pressed twice: the one request stands
        $pdo->prepare('INSERT INTO control_gauge_tasks (at, tz, gauge, item, kind, what, bucket, value, who, uid) VALUES (UTC_TIMESTAMP(), ?, ?, ?, \'fix\', ?, ?, ?, ?, ?)')
            ->execute([self::tz($tz), $gauge, mb_substr($item, 0, 255), mb_substr(trim($what), 0, 400), $bucket, mb_substr($build, 0, 255), mb_substr($who, 0, 80), $uid]);
        $id = (int) $pdo->lastInsertId();
        ControlLog::add($pdo, 'control', '', 'Fix requested: ' . $item . ': ' . trim($what) . ', for the ' . $build . ' build', $who, '', $tz);
        return $id;
    }

    /** Approve the scope (dev) or the target (rt, with its value): Jason's decision, kept and logged. Returns the row's id. */
    public static function approve(PDO $pdo, string $gauge, string $kind, string $value, string $title, string $who, int $uid, string $tz = ''): int
    {
        self::ensure($pdo);
        if (!self::gaugeOk($gauge) || !in_array($kind, ['scope', 'target', 'batch'], true)) throw new RuntimeException('Which gauge?');
        if ($kind === 'batch' && !preg_match('/^area:batch-\d{4}-\d{2}-\d{2}$/', $gauge)) throw new RuntimeException('Which day\'s batch?');   // the daily batch (decisions/0179 rule 1; Piece 2, P2-5): one approval a day
        if ($kind === 'scope' && !str_starts_with($gauge, 'dev:')) throw new RuntimeException('A scope is approved on a development gauge.');
        if ($kind === 'target' && (!str_starts_with($gauge, 'rt:') || trim($value) === '')) throw new RuntimeException('Which target?');
        if ($who === '') throw new RuntimeException('Only a staff member can approve.');
        $have = self::approvals($pdo)[$gauge][$kind] ?? null;
        if ($have) return (int) $have['id'];
        $pdo->prepare('INSERT INTO control_gauge_tasks (at, tz, gauge, item, kind, what, value, who, uid) VALUES (UTC_TIMESTAMP(), ?, ?, \'\', ?, ?, ?, ?, ?)')
            ->execute([self::tz($tz), $gauge, $kind, mb_substr($title, 0, 400), mb_substr(trim($value), 0, 255), mb_substr($who, 0, 80), $uid]);
        $id = (int) $pdo->lastInsertId();
        ControlLog::add($pdo, 'control', '', ($kind === 'batch' ? 'Approved the daily batch of ' . substr($gauge, 11) . ': ' . trim($value) : ($kind === 'scope' ? 'Approved the scope of ' : 'Approved the target of ') . $title . ($kind === 'target' ? ': ' . trim($value) : '')), $who, '', $tz);
        return $id;
    }

    /** Undo (an open request at any age, an approval within a day): the row is marked undone (kept for the record), and logged. */
    public static function undo(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['undone_at'] !== null) throw new RuntimeException('It was already undone, or it isn\'t here any more.');
        if ($r['cleared_at'] !== null) throw new RuntimeException('It has already cleared: its check passed, so there\'s nothing to undo.');
        // an open request can be withdrawn at any age (nothing was done yet; past a day it's waiting, never stuck); an approval for a day
        if ($r['kind'] !== 'fix' && strtotime($r['at'] . ' UTC') < time() - self::UNDO_HOURS * 3600) throw new RuntimeException('Undo is offered for a day; this one is older. It\'s in the logbook.');
        $pdo->prepare('UPDATE control_gauge_tasks SET undone_at = UTC_TIMESTAMP() WHERE id = ? AND undone_at IS NULL')->execute([$id]);
        $what = $r['kind'] === 'fix' ? 'the fix for ' . $r['item'] : ($r['kind'] === 'scope' ? 'the scope approval of ' . $r['what'] : 'the target approval of ' . $r['what']);
        ControlLog::add($pdo, 'control', '', 'Undid ' . $what, $who, '', $tz);
        return $r['kind'] === 'fix' ? 'Undone: the fix request is withdrawn.' : 'Undone: the approval is taken back.';
    }

    /** The open fix request for one item, or null. */
    public static function openFor(PDO $pdo, string $gauge, string $item): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE gauge = ? AND item = ? AND kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL ORDER BY id DESC LIMIT 1");
        $st->execute([$gauge, mb_substr($item, 0, 255)]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * One gauge's fix rows, by item: open ones, and those cleared in the last day (the row says "Cleared: its check passed").
     * $now: item name => where it stands now (fail|build|check|ok). An open request whose item no longer stands where it was
     * sent from is cleared here, at once (Jason: "once fixed it should clear the issue"), and logged.
     */
    public static function forGauge(PDO $pdo, string $gauge, array $now = []): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE gauge = ? AND kind = 'fix' AND bucket <> 'task' AND undone_at IS NULL AND (cleared_at IS NULL OR cleared_at > UTC_TIMESTAMP() - INTERVAL 1 DAY) ORDER BY id");
        $st->execute([$gauge]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($r['cleared_at'] === null && isset($now[$r['item']]) && $now[$r['item']] !== $r['bucket']) {
                $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ? AND cleared_at IS NULL')->execute([(int) $r['id']]);
                $r['cleared_at'] = gmdate('Y-m-d H:i:s');
                ControlLog::add($pdo, 'clear', '', 'Cleared: ' . $r['item'] . ' (its check passed)', 'the system');
            }
            $out[$r['item']] = $r;
        }
        return $out;
    }

    /** Approvals in force: gauge => kind => [id, at, who, value, tz]. Never throws (a board that can't read them shows the file's). */
    public static function approvals(PDO $pdo): array
    {
        try {
            self::ensure($pdo);
            $out = [];
            foreach ($pdo->query("SELECT id, at, tz, gauge, kind, value, who FROM control_gauge_tasks WHERE kind IN ('scope','target','batch') AND undone_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r)
                $out[$r['gauge']][$r['kind']] = ['id' => (int) $r['id'], 'at' => (string) $r['at'], 'tz' => (string) $r['tz'], 'who' => (string) $r['who'], 'value' => (string) $r['value']];
            return $out;
        } catch (Throwable $x) { error_log('gauge tasks: ' . $x->getMessage()); return []; }
    }

    /** For health.php: open fix requests (the build queue) and approvals in force. Items, words and times: no person's name (0145 §1). */
    public static function report(PDO $pdo): array
    {
        try {
            self::ensure($pdo);
            $req = [];
            // claims returned for silence in the last day (#200 r2): the session manager sees which tickets lost their session
            $ret = []; $help = []; if (is_file(__DIR__ . '/QueueDispatch.php')) { try { require_once __DIR__ . '/QueueDispatch.php'; $ret = QueueDispatch::returns($pdo); $help = QueueDispatch::openHelp($pdo); } catch (Throwable $x) {} }
            // the Work queue's tasks travel the same way (why, source, owner, release: words and session names, no member's)
            foreach ($pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r)
                $req[] = ['id' => (int) $r['id'], 'at_utc' => str_replace(' ', 'T', (string) $r['at']) . 'Z', 'gauge' => $r['gauge'], 'build' => $r['value'], 'item' => $r['item'], 'what' => $r['what'], 'was' => $r['bucket'],
                    'why' => (string) $r['why'], 'source' => (string) $r['source'],
                    // a session's name as it is, and a Team role's ("system · Project Manager", a role, not a person); a person's never (0145 §1): "a staff member"
                    'owner' => $r['owner'] === '' ? '' : (stripos((string) $r['owner'], 'session') !== false || str_starts_with((string) $r['owner'], 'system · ') ? (string) $r['owner'] : 'a staff member'), 'release' => (string) $r['rel'],
                    'ticket' => (string) ($r['ticket'] ?? 'work'), 'stage' => (string) ($r['stage'] ?? ''), 'tier' => isset($r['tier']) ? (int) $r['tier'] : null,
                    'build_brief' => (string) ($r['build_brief'] ?? ''),   // the System Architect's brief for the session manager (Piece 2, P2-3)
                    // Ready to Run, and a hold's reason (QueueDispatch; Jason, 2026-12-03 §1): the session manager picks a Ready to Run
                    // ticket up from build-requests.json's ready_to_run, since the site can't start a session itself
                    'session' => (string) ($r['session'] ?? ''), 'returned' => $ret[(int) $r['id']] ?? '', 'help' => $help[(int) $r['id']] ?? [] /* the PM's open help requests (an agent's ask, a failed task call; decisions/0182 release 0) */, 'lane' => (string) ($r['lane'] ?? ''), 'ready' => self::readyToRun($r), 'priority' => isset($r['priority']) ? (int) $r['priority'] : null, 'expedited_utc' => !empty($r['expedited_at']) ? str_replace(' ', 'T', (string) $r['expedited_at']) . 'Z' : '' /* #1136: taken next, ahead of priority; '' when not */, 'expedited_why' => (string) ($r['expedited_why'] ?? ''), 'hold' => (string) ($r['hold'] ?? ''), 'design_due' => (function () use ($pdo, $r) { try { require_once __DIR__ . '/DesignGate.php'; return DesignGate::due($pdo, $r); } catch (Throwable $x) { return []; } })(), 'offered_utc' => !empty($r['offered_at']) ? str_replace(' ', 'T', (string) $r['offered_at']) . 'Z' : ''];
            // where the System Architect's briefs go (Jason, 2026-11-25): a build session takes them itself from Implementation on
            // … behind the fence (P3-6): "founder" for a brief whose change reaches a public page while Implementation reaches Backend only
            try {
                require_once __DIR__ . '/TeamRunner.php'; $reach = TeamRunner::reach($pdo);
                foreach ($req as $i => $q) if ($q['build_brief'] !== '') { $t = self::task($pdo, (int) $q['id']); $req[$i]['brief_to'] = $t ? TeamRunner::briefFor($pdo, $t) : 'session manager'; $req[$i]['fence'] = $reach; }
            } catch (Throwable $x) { foreach ($req as $i => $q) if ($q['build_brief'] !== '') $req[$i]['brief_to'] = 'session manager'; }
            $ap = [];
            foreach (self::approvals($pdo) as $g => $ks) foreach ($ks as $k => $a) $ap[] = ['gauge' => $g, 'kind' => $k, 'value' => $a['value'], 'at_utc' => str_replace(' ', 'T', $a['at']) . 'Z'];
            // the corrections' tally and trend, and the logic each pattern points to: the PM's status report as the gauge (item 9 (6), #612)
            $cor = []; if (is_file(__DIR__ . '/Corrections.php')) { try { require_once __DIR__ . '/Corrections.php'; $cor = Corrections::report($pdo); } catch (Throwable $x) { $cor = ['error' => mb_substr($x->getMessage(), 0, 160)]; } }
            // who did each step (#628 release 1; Jason's ruling of 2026-12-10, move 1991): (a) its role's agent, (b) a session on an open help
            // request, (c) a session in an agent's place, per day and per role, from the site's own records
            $steps = []; if (is_file(__DIR__ . '/StepLedger.php')) { try { require_once __DIR__ . '/StepLedger.php'; $steps = StepLedger::report($pdo); } catch (Throwable $x) { $steps = ['error' => mb_substr($x->getMessage(), 0, 160)]; } }
            return ['requests' => $req, 'approvals' => $ap, 'corrections' => $cor, 'steps' => $steps];
        } catch (Throwable $x) { return ['requests' => [], 'approvals' => [], 'error' => $x->getMessage()]; }
    }

    /** Ready to Run (QueueDispatch::ready): Building, no release named, held by a role. False where the dispatch isn't there. */
    private static function readyToRun(array $r): bool
    {
        if (!class_exists('QueueDispatch') && is_file(__DIR__ . '/QueueDispatch.php')) require_once __DIR__ . '/QueueDispatch.php';
        return class_exists('QueueDispatch') && QueueDispatch::ready($r);
    }

    // ---- tickets: types and stages (decisions/0179's Piece 2; handoffs/piece2-team.md §3.1, §8; approved by Jason 2026-11-25) ----
    /** The three ticket types (Jason's requirement 1): key => [name, what it is]. */
    public const TICKETS = [
        'work' => ['Work', 'Something to build or change: Planning, Building, Implementation, Confirmation'],
        'audit' => ['Audit', 'A finding from the daily health and drift audit: checked twice before it reaches anyone'],
        'resolution' => ['Resolution', 'A Founder ruling (Tier 5): only the Founder decides it, as a 4-part Decision Brief'],
    ];
    /** Each type's stages in order: key => [name, what moves it on]. */
    public const STAGES = [
        'work' => ['planning' => ['Planning', 'its goal and Done when, a decision attached (or none applies), and someone has it'],
                   'building' => ['Building', 'its release named'], 'implementation' => ['Implementation', 'its release live'],
                   'confirmation' => ['Confirmation', 'every step confirmed']],
        'audit' => ['found' => ['Found', 'its second look'], 'diagnosing' => ['Diagnosing', 'its check again'], 'confirmed' => ['Confirmed', 'the ticket it opens']],
        'resolution' => ['brief' => ['Brief', 'the decision, why it needs you, options A and B and the impact if delayed'], 'waiting' => ['Waiting for you', 'the Founder\'s answer'],
                         'decided' => ['Decided', 'its precedent recorded']],
    ];
    /** The high-risk territories (decisions/0180 §4; TeamRunner::TERRITORIES finds them in the code): key => words. */
    public const BOUNDARIES = ['money' => 'Money, billing, refunds above the threshold, contracts', 'data' => 'Deleting or reshaping major data', 'address' => 'Changing public addresses',
        'nations' => 'Tribal nations\' land and sensitive sites (0066)', 'privacy' => 'Privacy', 'mission' => 'The mission\'s boundaries', 'deadlock' => 'A real deadlock between valid priorities'];
    /** A brief's fields: key => [label, required to send]. */
    public const BRIEF = ['decision' => ['The Decision', true], 'why_you' => ['Why it needs you', true], 'boundary' => ['Its high-risk territory', true],
        'a_text' => ['Option A', true], 'a_pros' => ['A: pros', true], 'a_cons' => ['A: cons', true], 'b_text' => ['Option B', true], 'b_pros' => ['B: pros', true], 'b_cons' => ['B: cons', true],
        'recommend' => ['Recommended', true], 'delay_impact' => ['Impact if delayed', true], 'cost' => ['Cost', false]];

    public static function stagesOf(string $ticket): array { return self::STAGES[$ticket] ?? self::STAGES['work']; }

    /**
     * On hold (#201; Jason's holds of #124 and #127, 2026-12-03, queue moves 134 and 139: "pulled", parked, not withdrawn): a
     * stage outside each type's order, any type. Parked with its reason; the stage it came from is in its moves (History), and
     * unhold returns it there. On hold it is never in Needs Founder and never dispatched (the drain takes Planning only).
     */
    public const HOLD = 'hold';
    public const HOLD_NAME = 'On hold';

    /** A stage's name, On hold included. */
    public static function stageName(string $ticket, string $stage): string { return $stage === self::HOLD ? self::HOLD_NAME : (self::stagesOf($ticket)[$stage][0] ?? ''); }

    /** Park a ticket with its reason (a move in its History). */
    public static function park(PDO $pdo, int $id, string $why, string $who, string $tz = ''): string
    {
        $r = self::open($pdo, $id); $why = trim(str_replace("\r", '', $why));
        if ($why === '') throw new RuntimeException('Say why it goes on hold: it shows on its row and stays in its History.');
        if ((string) $r['stage'] === self::HOLD) return 'It\'s on hold already: ' . self::holdWhy($pdo, $id) . '.';
        self::setStage($pdo, $r, self::HOLD, $who, 'On hold: ' . $why, $tz);
        return 'On hold: ' . $why . '. Unhold returns it to ' . (self::stageName((string) ($r['ticket'] ?: 'work'), (string) $r['stage']) ?: 'its first stage') . '.';
    }

    /** The move that parked it: [the stage it came from, its reason], or ['', '']. */
    public static function holdOf(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT from_stage, why FROM control_gauge_task_moves WHERE task_id = ? AND to_stage = ? ORDER BY id DESC LIMIT 1"); $st->execute([$id, self::HOLD]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        return $m ? [(string) $m['from_stage'], (string) preg_replace('/^On hold: /', '', (string) $m['why'])] : ['', ''];
    }
    public static function holdWhy(PDO $pdo, int $id): string { return self::holdOf($pdo, $id)[1]; }

    /** Unhold: back to the stage it was parked from (its type's first stage if that isn't known), its scope gate run at once (R38). */
    public static function unpark(PDO $pdo, int $id, string $who, string $why = '', string $tz = ''): string
    {
        $r = self::open($pdo, $id); $tk = (string) ($r['ticket'] ?: 'work');
        if ((string) $r['stage'] !== self::HOLD) return 'It isn\'t on hold.';
        $to = self::holdOf($pdo, $id)[0]; if (!isset(self::stagesOf($tk)[$to])) $to = (string) array_key_first(self::stagesOf($tk));
        self::setStage($pdo, $r, $to, $who, 'Off hold' . (trim($why) !== '' ? ': ' . trim($why) : ''), $tz);
        if ($tk === 'work' && $to === 'planning') { try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::dispatch($pdo, $id, $who, $tz, false); } catch (Throwable $x) { error_log('unhold #' . $id . ': ' . $x->getMessage()); } }
        return 'Off hold: back to ' . self::stageName($tk, $to) . '.';
    }

    /**
     * What a ticket needs before it may leave its stage: [] when nothing, else the missing things in words. Only the stages a
     * person moves (Planning, Brief) are pressed; the rest move by their own check (advance()).
     */
    public static function gate(PDO $pdo, array $r): array
    {
        $tk = (string) ($r['ticket'] ?? 'work'); $sg = (string) ($r['stage'] ?? ''); $miss = [];
        if ($tk === 'work' && $sg === 'planning') {
            if (trim((string) $r['goal']) === '') $miss[] = 'a goal';
            if (trim((string) $r['done_when']) === '') $miss[] = 'Done when';
            elseif (($dj = self::doneWhenJob((string) $r['done_when'])) !== '') $miss[] = $dj;   // #1126 r6 (#1200's step 4)
            if (!self::adrs($pdo, (int) $r['id'])) $miss[] = 'a decision attached (or "No decision applies")';
            if (trim((string) $r['owner']) === '') $miss[] = 'someone to have it (Take it)';
            // design before build, with the specialists (#189; R7, 0180 §8): a ticket that changes a page needs its mockup, its named
            // specialists' reviews and the Project Manager's approval first (DesignGate; a person's move and the dispatch alike)
            try { require_once __DIR__ . '/DesignGate.php'; foreach (DesignGate::missing($pdo, $r) as $d) $miss[] = $d; if ($miss) DesignGate::askOnce($pdo, $r); } catch (Throwable $x) { error_log('design gate: ' . $x->getMessage()); }
        } elseif ($tk === 'work' && $sg === 'building') { if (trim((string) $r['rel']) === '') $miss[] = 'its release named';
        } elseif ($tk === 'work' && $sg === 'implementation') { $miss[] = 'its release is live (it moves by itself)';
        } elseif ($tk === 'work' && $sg === 'confirmation') { $miss[] = 'every step is confirmed (it moves by itself)';
        } elseif ($tk === 'resolution' && $sg === 'brief') {
            $b = self::brief($pdo, (int) $r['id']) ?? [];
            foreach (self::BRIEF as $k => [$lb, $req]) if ($req && trim((string) ($b[$k] ?? '')) === '') $miss[] = strtolower($lb);
        } elseif ($tk === 'resolution' && $sg === 'waiting') { $miss[] = 'the Founder answers';
        } elseif ($tk === 'resolution' && $sg === 'decided') { $miss[] = 'its precedent is recorded (it moves by itself)';
        } elseif ($tk === 'audit') { $miss[] = 'its second look is done (the audit, on staging)'; }
        if ($sg === self::HOLD) $miss = ['its hold is lifted (Unhold; on hold: ' . self::holdWhy($pdo, (int) $r['id']) . ')'];
        return $miss;
    }

    /**
     * #1126 r6 (#1200's step 4, the CEO's move 10459; decisions/0183's note item 6, "Confirm never waits on a schedule"): '' when a Done
     * when lets Confirm see it at once, else what the plan gate misses: a Done when that names a recurring run (every hour, daily, weekly:
     * TaskCall::recurringWait) names the job by its key (Scheduler::JOBS, TaskCall::jobsNamed), so Confirm runs that job at once and
     * waits only on its record (TaskCall::jobWait), never the job's whole period. #1200's "Lead scores runs every hour" named none, so
     * its verify waited 70 minutes after Live. Pure.
     */
    public static function doneWhenJob(string $doneWhen): string
    {
        if (trim($doneWhen) === '') return '';
        require_once __DIR__ . '/TaskCall.php';
        if (TaskCall::recurringWait($doneWhen) === 0 || TaskCall::jobsNamed($doneWhen) !== []) return '';
        return 'a Done when that names a recurring run names its job by its key (Scheduler::JOBS, e.g. sales_tick), so Confirm runs it at once (decisions/0183\'s note item 6)';
    }

    /** The stage after this one, or '' at the last. */
    public static function nextStage(string $ticket, string $stage): string
    {
        $k = array_keys(self::stagesOf($ticket)); $i = array_search($stage, $k, true);
        return $i === false || $i + 1 >= count($k) ? '' : $k[$i + 1];
    }

    /** Record a stage move (the ticket's History and the moves table) and set it. */
    private static function setStage(PDO $pdo, array $r, string $to, string $who, string $why, string $tz = '', ?int $run = null): void
    {
        $pdo->prepare('UPDATE control_gauge_tasks SET stage = ?, stage_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$to, (int) $r['id']]);
        $pdo->prepare('INSERT INTO control_gauge_task_moves (task_id, at, tz, from_stage, to_stage, who, why, run_id) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?)')
            ->execute([(int) $r['id'], self::tz($tz), (string) $r['stage'], $to, mb_substr($who, 0, 80), mb_substr($why, 0, 400), $run]);
        $nm = self::stagesOf((string) $r['ticket']);
        ControlLog::add($pdo, 'control', '', 'Task #' . $r['id'] . ' moved: ' . ($nm[$r['stage']][0] ?? ($r['stage'] ?: 'no stage')) . ' → ' . ($nm[$to][0] ?? $to) . ($why !== '' ? ' (' . $why . ')' : ''), $who, '', $tz);
        self::pmEvent($pdo, (int) $r['id']);
        self::exportNow((int) $r['id'], 'moved to ' . $to);
    }

    /** Test seam: fn(int $id, string $why) in place of asking GitHub to rewrite the queue's export (exportNow). */
    public static $exportFn = null;
    private static $exportAt = 0.0;

    /**
     * #1136 r10 (R38: on the event, not a timer): a ticket's stage moved or it went Done, so main's export of the queue
     * (site-audit/results/build-requests.json, gauge-requests.yml) is asked to be written now. It was asked for only by the hourly clock
     * and a ticket newly offered (QueueDispatch), so #224, Done on live at 02:40 UTC on 2026-12-12, still read Implementation on main at
     * 02:48. A run reads the site when it starts and GitHub keeps one waiting run, so the newest state always lands; asks from one request
     * within 5 seconds are one (a run started by the first reads them all). Never throws.
     */
    private static function exportNow(int $id, string $why): void
    {
        if (self::$exportFn) { (self::$exportFn)($id, $why); return; }
        if (microtime(true) - self::$exportAt < 5) return;
        self::$exportAt = microtime(true);
        try { require_once __DIR__ . '/AuditClock.php'; $w = AuditClock::dispatch('gauge-requests', 'move'); if ($w !== '') error_log('queue export #' . $id . ' (' . $why . '): ' . $w); }
        catch (Throwable $x) { error_log('queue export #' . $id . ': ' . $x->getMessage()); }
    }

    /**
     * A person's move: forward one stage when its gate passes, or back to an earlier stage with a reason (CLAUDE.md "More than
     * one way forward": ✎ corrects what happened). Never past a stage the system moves by its own check.
     */
    public static function move(PDO $pdo, int $id, string $to, string $who, string $why = '', string $tz = '', ?int $run = null): string
    {
        $r = self::task($pdo, $id);
        if (!$r || $r['undone_at'] !== null || $r['cleared_at'] !== null) throw new RuntimeException('That task is done or withdrawn.');
        $tk = (string) ($r['ticket'] ?: 'work'); $st = self::stagesOf($tk); $keys = array_keys($st);
        if ((string) $r['stage'] === self::HOLD) throw new RuntimeException('It\'s on hold (' . self::holdWhy($pdo, $id) . '): unhold it first.');
        if (!isset($st[$to])) throw new RuntimeException('That isn\'t one of a ' . strtolower(self::TICKETS[$tk][0]) . ' ticket\'s stages.');
        $from = array_search((string) $r['stage'], $keys, true); $dest = array_search($to, $keys, true);
        if ($from === $dest) return 'It\'s already at ' . $st[$to][0] . '.';
        if ($from !== false && $dest < $from) {
            if (trim($why) === '') throw new RuntimeException('Say why it goes back: it\'s kept in its History.');
            self::setStage($pdo, $r, $to, $who, trim($why), $tz, $run);
            return 'Back to ' . $st[$to][0] . '. Your reason is in its History.';
        }
        if ($from === false || $dest !== $from + 1) throw new RuntimeException('It moves one stage at a time.');
        if ($tk === 'resolution' && $to === 'decided') throw new RuntimeException('Only the Founder\'s answer decides it.');
        if (($tk === 'work' && in_array($to, ['confirmation'], true)) || $tk === 'audit') throw new RuntimeException('It moves there by itself when its check passes.');
        if ($m = self::gate($pdo, $r)) throw new RuntimeException('It needs ' . implode(', ', $m) . ' first.');
        self::setStage($pdo, $r, $to, $who, trim($why), $tz, $run);
        return 'Moved to ' . $st[$to][0] . '.';
    }

    /**
     * The moves the system makes by their own checks (piece2-team.md §8; Jason's Q2 A, 2026-11-25): Building → Implementation
     * once its release is named; Implementation → Confirmation once that release is live; Confirmation → Done once every step
     * is confirmed (a task with no steps is Done at once, as before). A Resolution closes once its precedent ticket is done.
     * A task from before the stages (stage empty) is done when its release is live, as #281 said.
     * #1136 (handoffs/pipeline-map-2026-12-11.md): a ticket whose own named release was withdrawn goes back to Building, its release
     * cleared, with which release and why (S8, order 13: #149 and #169 sat at Implementation since Dec 2–3); when a fixed build replaced
     * the withdrawn one, the ticket names that build instead. A tools-only ticket (its plan names repository tooling and no site file:
     * S14, order 4; decisions/0182 §2.1–2.2, note of 2026-12-11) has no release to name: its evidence is its change on main, recorded
     * by the Project Manager ("Landed on main: <commit>"); with it the ticket leaves Building, and it is Done once every step is
     * confirmed or, with no steps, its verify call passed (decisions/0182 Settled 7: a stage moves only on evidence).
     */
    private static function advance(PDO $pdo, array $r, string $rel, bool $live): array
    {
        $tk = (string) ($r['ticket'] ?? 'work'); $sg = (string) ($r['stage'] ?? '');
        // its own named release withdrawn (never a pickup's, which isn't the ticket's to clear): back to Building, or on to the build that replaced it
        if ($tk === 'work' && in_array($sg, ['building', 'implementation'], true) && $rel !== '' && !$live && (string) $r['rel'] === $rel && ($w = self::relWithdrawn($pdo, $rel)) !== null) {
            $r = self::relGone($pdo, $r, $w); $rel = (string) $r['rel']; $sg = (string) $r['stage']; $live = $rel !== '' && $w['live'];
        }
        $landed = $tk === 'work' && $rel === '' && in_array($sg, ['building', 'confirmation'], true) ? self::landedOnMain($pdo, $r) : '';   // a tools-only ticket's evidence
        // a landing GitHub didn't confirm when its call ended: asked again here, at most once a backstop (TaskCall::confirmLanding)
        if ($landed === '' && $tk === 'work' && $sg === 'building' && $rel === '' && self::namesTooling((string) ($r['in_scope'] ?? ''))) {
            try { require_once __DIR__ . '/TaskCall.php'; if (TaskCall::confirmLanding($pdo, (int) $r['id'])) { $r = self::task($pdo, (int) $r['id']) ?? $r; $sg = (string) ($r['stage'] ?? ''); $landed = self::landedOnMain($pdo, $r); } } catch (Throwable $x) { error_log('confirm landing #' . $r['id'] . ': ' . $x->getMessage()); }
        }
        $done = function (string $how) use ($pdo, &$r) {
            $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ? AND cleared_at IS NULL')->execute([mb_substr($how, 0, 255), (int) $r['id']]);
            $r['cleared_at'] = gmdate('Y-m-d H:i:s'); $r['done_how'] = $how;
            ControlLog::add($pdo, 'clear', '', 'Task #' . $r['id'] . ' done: ' . preg_replace('/^Done: /', '', $how) . ' (' . $r['what'] . ')', 'the system');
            self::exportNow((int) $r['id'], 'done');   // #1136 r10: main's export says Done on the event
        };
        if ($tk === 'work') {
            if ($sg === '') { if ($live) $done('Done: ' . $rel . ' is live'); return $r; }
            // #1126 r5: a part of a multi-release ticket (its release.json's "more": what its later releases still build) going live is that
            // part done, not the ticket: it stays at (or goes back to) Building with no release named and no verify call. r3 (#577) and r4b
            // (#580) of #1126 each moved it to Confirmation, where its verify judged the parts still to come (moves 10414, 10417)
            $more = $rel !== '' && $live ? self::moreAfter($pdo, $rel) : '';
            if ($more !== '' && in_array($sg, ['building', 'implementation'], true)) {
                $u = $pdo->prepare("UPDATE control_gauge_tasks SET rel = '' WHERE id = ? AND rel = ?"); $u->execute([(int) $r['id'], $rel]);
                if ($sg === 'implementation') { self::setStage($pdo, $r, 'building', 'the system', mb_substr($rel . ' is live, one part of this ticket; more to come: ' . $more, 0, 400)); $r['stage'] = $sg = 'building'; $r['stage_at'] = gmdate('Y-m-d H:i:s'); }
                $said = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ?"); $said->execute([(int) $r['id'], self::PART_LIVE . $rel . '.%']);
                if ((int) $said->fetchColumn() === 0) {   // once per part, whether the ticket or its claim (a pickup) named it
                    try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, (int) $r['id'], 'system · Project Manager', 'decision', self::PART_LIVE . $rel . '. Its release.json says more is to come (' . mb_substr($more, 0, 300) . '), so the ticket stays at Building with no release named and no verify call; its last part, sent without "more", takes it to Confirmation (#1126 r5).', 'project-manager'); } catch (Throwable $x) { error_log('part live #' . $r['id'] . ': ' . $x->getMessage()); }
                }
                $r['rel'] = ''; return $r;
            }
            if ($sg === 'building' && $rel !== '') { self::setStage($pdo, $r, 'implementation', 'the system', 'its release is named: ' . $rel); $r['stage'] = $sg = 'implementation'; }
            // a record's own event may have read the queue and moved it already: its stage is read again before this move
            if ($sg === 'building' && $rel === '' && $landed !== '' && ($now = self::task($pdo, (int) $r['id'])) && (string) $now['stage'] !== 'building') { $r = $now; $sg = (string) $r['stage']; }
            if ($sg === 'building' && $rel === '' && $landed !== '') {   // #1136: no site release to name or to go live; on main is its Live
                self::setStage($pdo, $r, 'implementation', 'the system', 'its change is on main (' . $landed . '): repository tooling only, no site release to name'); $r['stage'] = 'implementation';
                self::setStage($pdo, $r, 'confirmation', 'the system', 'on main (' . $landed . ') is where repository tooling runs: nothing waits on a release going live'); $r['stage'] = $sg = 'confirmation'; $r['stage_at'] = gmdate('Y-m-d H:i:s');
                try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onLive($pdo, (int) $r['id']); } catch (Throwable $x) { error_log('verify on landed #' . $r['id'] . ': ' . $x->getMessage()); }
            }
            if ($sg === 'implementation' && $live) {
                self::setStage($pdo, $r, 'confirmation', 'the system', $rel . ' is live'); $r['stage'] = $sg = 'confirmation';
                try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onLive($pdo, (int) $r['id']); } catch (Throwable $x) { error_log('verify on live #' . $r['id'] . ': ' . $x->getMessage()); }   // #628 item 1: Live → the verify call at once
            }
            if ($sg === 'confirmation') {
                $steps = self::steps($pdo, (int) $r['id']); $open = count(array_filter($steps, fn ($s) => $s['done_at'] === null));
                // Done only on evidence (decisions/0182 Settled 7): a named release also needs its byte-check recorded; a tools-only
                // ticket (no release; its change landed on main) its steps confirmed by a person or, with none, its verify call's pass
                $evid = $rel !== '' ? self::pmByteChecked($pdo, (int) $r['id']) : ($landed === '' || $steps || self::verifyPassed($pdo, $r));
                // #1136 r5: a Done when with no steps is confirmed only by its verify call's pass, a named release's byte-check too: #367
                // (release #469 Live and byte-checked) closed while its verify call 367-261211214505 failed on that very Done when
                if ($evid && $rel !== '' && !$steps && trim((string) ($r['done_when'] ?? '')) !== '' && !self::verifyPassed($pdo, $r)) $evid = false;
                // #1136 r13 (the CEO, 2026-12-12): Done never closes a ticket whose latest verify call failed: #13 closed at 05:44 UTC on its
                // byte check and confirmed steps while verify 13-261212053858 had failed a minute before. A verify that passes closes it.
                // #1136 r14: nor while a task call works it (its verify running): #13 closed on its confirmed steps while verify 13-261212053858
                // was out, and the failure that came back could only reopen it. The call's outcome frees the ticket and reads it again
                if ($evid && str_starts_with(trim((string) ($r['session'] ?? '')), 'PM task call (')) $evid = false;
                if ($evid) { try { require_once __DIR__ . '/TaskCall.php'; if (method_exists('TaskCall', 'lastVerifyFailed') && TaskCall::lastVerifyFailed($pdo, (int) $r['id'], (string) ($r['stage_at'] ?? '')) !== '') $evid = false; } catch (Throwable $x) { error_log('verify failed #' . $r['id'] . ': ' . $x->getMessage()); } }
                // not done yet and no verify call since it reached Confirmation (its Live event passed before it could start one, as #367's
                // did when its release was named after the publish): the verify call starts now, once per Confirmation (R38: on the event, not a timer);
                // a verify call that was lost (no outcome: TaskCall::onLost, #1136) doesn't count as that one (TaskCall::verifyCalledSince)
                if (!($open === 0 && $evid)) {
                    try {
                        require_once __DIR__ . '/TaskCall.php';
                        if (!TaskCall::verifyCalledSince($pdo, (int) $r['id'], (string) ($r['stage_at'] ?? '1970-01-01 00:00:00'))) TaskCall::onLive($pdo, (int) $r['id']);
                    } catch (Throwable $x) { error_log('verify at confirmation #' . $r['id'] . ': ' . $x->getMessage()); }
                }
                if ($open === 0 && $evid) $done($steps ? 'Done: ' . ($rel !== '' ? $rel . ' is live, byte-checked, and ' : ($landed !== '' ? 'its change is on main (' . $landed . '), and ' : '')) . 'every step is confirmed'
                    : 'Done: ' . ($rel !== '' ? $rel . ' is live and byte-checked' . (trim((string) ($r['done_when'] ?? '')) !== '' ? ', and its verify call passed' : '') : ($landed !== '' ? 'its change is on main (' . $landed . ') and its verify call passed' : 'confirmed')));
            }
        } elseif ($tk === 'audit' && $sg === 'confirmed') {
            $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE parent_id = ? AND cleared_at IS NOT NULL AND undone_at IS NULL LIMIT 1"); $st->execute([(int) $r['id']]);
            if ($c = $st->fetchColumn()) $done('Done: the ticket it opened is done (task #' . $c . ')');
        } elseif ($tk === 'resolution' && $sg === 'decided') {
            $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE parent_id = ? AND ticket = 'work' AND cleared_at IS NOT NULL AND undone_at IS NULL LIMIT 1"); $st->execute([(int) $r['id']]);
            if ($c = $st->fetchColumn()) $done('Done: its precedent is recorded (task #' . $c . ')');
        }
        return $r;
    }

    // ---- #1136: a withdrawn release, and a tools-only ticket's evidence (pipeline map 2026-12-11: S8/order 13, S14/order 4) -------------

    /**
     * Was the release a ticket names withdrawn? The newest release by that zip name decides (a resend under the same name is a release
     * in flight: null). ['id', 'zip', 'why' (its record's last line), 'next' (the zip of the fixed build that replaced it: "replaces" in
     * its release.json, Releases::replaceEarlier, followed while that one was replaced too; '' when none stands), 'next_id', 'live'
     * (that build is live)], or null when it wasn't withdrawn or the releases can't be read.
     */
    public static function relWithdrawn(PDO $pdo, string $rel): ?array
    {
        if ($rel === '') return null;
        try {
            $st = $pdo->prepare('SELECT id, zip_name, state, log FROM site_releases WHERE zip_name = ? ORDER BY id DESC LIMIT 1'); $st->execute([$rel]);
            $x = $st->fetch(PDO::FETCH_ASSOC);
            if (!$x || (string) $x['state'] !== 'withdrawn') return null;
            $last = function (array $row): string { $l = json_decode((string) ($row['log'] ?? ''), true); $e = is_array($l) && $l ? end($l) : null; return is_array($e) ? trim((string) ($e['msg'] ?? '')) : ''; };
            $out = ['id' => (int) $x['id'], 'zip' => (string) $x['zip_name'], 'why' => $last($x), 'next' => '', 'next_id' => 0, 'live' => false];
            $by = $pdo->prepare('SELECT id, zip_name, state, log FROM site_releases WHERE id = ?'); $cur = $x;
            for ($i = 0; $i < 5 && preg_match('/^Replaced by release #(\d+)\b/', $last($cur), $m); $i++) {   // at most 5 fixed builds in a row are followed: decisions/0182 Settled 7 (reconcile against the releases' own records); a longer chain is left as withdrawn, never guessed
                $by->execute([(int) $m[1]]); $n = $by->fetch(PDO::FETCH_ASSOC); if (!$n) break;
                if ((string) $n['state'] !== 'withdrawn') { $out['next'] = (string) $n['zip_name']; $out['next_id'] = (int) $n['id']; $out['live'] = (string) $n['state'] === 'live'; break; }
                $cur = $n;
            }
            if ($out['next'] === $out['zip']) return null;   // the fixed build carries the same name: the ticket already names it
            return $out;
        } catch (Throwable $x) { return null; }
    }

    /**
     * A ticket whose own named release was withdrawn ($w: relWithdrawn): it names the fixed build that replaced it, or goes back to
     * Building with its release cleared; either way its History and its record say which release and why. The way back: name a release
     * again (queue.py release <id> <zip>). Returns the row as it is now. Never throws.
     */
    /** #1126 r5: the record a multi-release ticket's part going live leaves on it (advance). */
    public const PART_LIVE = 'One part is live: ';

    /**
     * #1126 r5: what release $zip's release.json says its ticket's later releases still build ("more"), kept when the site took it
     * (site_release_settings 'more:<release>', Releases::take); '' for a ticket's last (or only) release.
     */
    public static function moreAfter(PDO $pdo, string $zip): string
    {
        try {
            $st = $pdo->prepare("SELECT s.v FROM site_release_settings s JOIN site_releases r ON s.k = CONCAT('more:', r.id) WHERE r.zip_name = ? ORDER BY r.id DESC LIMIT 1");
            $st->execute([$zip]); return trim((string) $st->fetchColumn());
        } catch (Throwable $x) { return ''; }
    }

    private static function relGone(PDO $pdo, array $r, array $w): array
    {
        $id = (int) $r['id']; $zip = (string) $w['zip']; $what = $zip . ' (release #' . (int) $w['id'] . ')'; $why = $w['why'] !== '' ? mb_strimwidth((string) $w['why'], 0, 220, '…') : 'no reason in its record';
        try {
            $u = $pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ? AND rel = ? AND cleared_at IS NULL AND undone_at IS NULL'); $u->execute([(string) $w['next'], $id, $zip]);
            if ($u->rowCount() !== 1) return $r;   // named anew meanwhile, or closed: nothing to do
            $r['rel'] = (string) $w['next'];
            if ($w['next'] !== '') {
                $line = 'its release ' . $what . ' was withdrawn: replaced by release #' . (int) $w['next_id'] . ' (' . $w['next'] . '), a fixed build. The ticket names ' . $w['next'] . ' now';
                ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' being fixed in ' . $w['next'] . ': ' . $line, 'the system');
            } else {
                $line = 'its release ' . $what . ' was withdrawn: ' . $why;
                if ((string) $r['stage'] === 'implementation') { self::setStage($pdo, $r, 'building', 'the system', mb_substr($line, 0, 400)); $r['stage'] = 'building'; $r['stage_at'] = gmdate('Y-m-d H:i:s'); }
                else ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' release cleared: ' . mb_substr($line, 0, 340), 'the system');
                $line .= '. Back at Building with no release named: a fixed build, named on the ticket, moves it on. To put it back: queue.py release ' . $id . ' ' . $zip;
            }
            if (is_file(__DIR__ . '/QueueDispatch.php')) { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', mb_substr('Release withdrawn: ' . $line . ' (#1136; a withdrawn release never holds a ticket at Implementation).', 0, 1200), 'project-manager'); }
        } catch (Throwable $x) { error_log('withdrawn release #' . $id . ': ' . $x->getMessage()); }
        return $r;
    }

    /**
     * The withdrawal's own event (Releases::withdrawAs, R38): every open ticket at Building or Implementation that names this zip is
     * read at once (the queue's read is the catch-up for any the event missed, as #149 and #169). Returns how many changed. Never throws.
     */
    public static function onReleaseWithdrawn(PDO $pdo, string $zip): int
    {
        $n = 0;
        try {
            if ($zip === '' || ($w = self::relWithdrawn($pdo, $zip)) === null) return 0;
            self::ensure($pdo);
            $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND rel = ? AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage IN ('building', 'implementation') ORDER BY id");
            $st->execute([$zip]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { self::relGone($pdo, $r, $w); $a = self::task($pdo, (int) $r['id']); if ($a && (string) $a['rel'] !== $zip) $n++; }   // read again: a move's own event may have read the queue and moved the next one already
        } catch (Throwable $x) { error_log('release withdrawn (' . $zip . '): ' . $x->getMessage()); }
        return $n;
    }

    /**
     * A tools-only ticket's evidence (decisions/0182 Settled 7; §2.1–2.2 note of 2026-12-11): the commit of the Project Manager's "Landed
     * on main: <commit>" record (a system role's, never a session's or a call's own: TaskCall::landed writes it once the site itself saw the commit in main), made since the ticket last
     * came to Building. '' when none. A ticket that names a release never reads it.
     */
    public static function landedOnMain(PDO $pdo, array $r): string
    {
        try {
            $plan = (string) ($r['in_scope'] ?? '') . "\n" . (string) ($r['build_brief'] ?? '');
            if (!self::namesTooling($plan) || !is_file(__DIR__ . '/DraftCheck.php')) return '';   // no tooling named: no read (the queue's read asks this of every ticket)
            require_once __DIR__ . '/DraftCheck.php';
            $st = $pdo->prepare("SELECT s.body FROM control_ticket_sessions s WHERE s.task_id = ? AND s.kind = 'release' AND s.session LIKE 'system · %' AND s.body LIKE ?
                AND s.at >= COALESCE((SELECT MAX(m.at) FROM control_gauge_task_moves m WHERE m.task_id = s.task_id AND m.to_stage = 'building'), '1970-01-01') ORDER BY s.id DESC LIMIT 1");
            $st->execute([(int) $r['id'], DraftCheck::ON_MAIN . '%']);
            return preg_match('/^' . preg_quote(DraftCheck::ON_MAIN, '/') . '([0-9a-f]{7,40})\b/', (string) $st->fetchColumn(), $m) ? $m[1] : '';
        } catch (Throwable $x) { return ''; }
    }

    /** The repository's own tooling a tools-only ticket may name: DraftCheck::TOOLING's (land.py's TOOLING), workers/ among them since #1136 r4. */
    public const TOOLING_NAMED = ['tools/', '.github/', 'workers/'];

    /**
     * Pure (#1136 r14): the words name the repository's own tooling (TOOLING_NAMED). #10's plan names only workers/crawler/: its change
     * landed on main at 04:57 UTC and the site recorded "Landed on main: 13e9dd0", but this read looked for tools/ and .github/ only, so
     * the landing was never its evidence and #10 sat at Building with its brief's one apply call spent.
     */
    public static function namesTooling(string $text): bool
    {
        foreach (self::TOOLING_NAMED as $d) if (str_contains($text, $d)) return true;
        return false;
    }

    /** A verify call made since the ticket reached Confirmation ended "done" (its outcome, posted by the job). Unreadable: no. */
    private static function verifyPassed(PDO $pdo, array $r): bool
    {
        try {
            $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Called a task session (verify, call %' AND at >= ? ORDER BY id DESC");
            $st->execute([(int) $r['id'], (string) (($r['stage_at'] ?? '') ?: '1970-01-01 00:00:00')]);
            $o = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' AND session = ? AND body LIKE ?");
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $b) {
                if (!preg_match('/^Called a task session \(verify, call ([0-9-]+)\)/', (string) $b, $m)) continue;
                $o->execute([(int) $r['id'], 'PM task call (' . $m[1] . ')', 'Task call ' . $m[1] . ': done%']);
                if ((int) $o->fetchColumn() > 0) return true;
            }
        } catch (Throwable $x) {}
        return false;
    }

    /** One ticket's own moves read now, on its event (a landing recorded, R38), as the queue's read does for every ticket. Never throws. */
    public static function advanceOne(PDO $pdo, int $id): void
    {
        try {
            $r = self::task($pdo, $id); if (!$r || $r['cleared_at'] !== null || $r['undone_at'] !== null) return;
            $rel = (string) $r['rel']; $live = false;
            if ($rel !== '') { try { $st = $pdo->prepare("SELECT 1 FROM site_releases WHERE state = 'live' AND zip_name = ? LIMIT 1"); $st->execute([$rel]); $live = (bool) $st->fetchColumn(); } catch (Throwable $x) {} }
            self::advance($pdo, $r, $rel, $live);
        } catch (Throwable $x) { error_log('advance #' . $id . ': ' . $x->getMessage()); }
    }

    /** "No decision applies" (the Planning gate's other answer): kept as a decision row 'none', detached with ✎ like any other. */
    public static function noDecision(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        self::open($pdo, $id);
        foreach (self::adrs($pdo, $id) as $a) if ($a['adr'] === 'none') return 'It already says no decision applies.';
        $pdo->prepare('INSERT INTO control_gauge_task_adrs (task_id, adr, at, who) VALUES (?, ?, UTC_TIMESTAMP(), ?)')->execute([$id, 'none', mb_substr($who, 0, 80)]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' decision none attached: no decision applies', $who, '', $tz);
        if ($t = self::task($pdo, $id)) self::regate($pdo, $t, $who, $tz);
        return 'Saved: no decision applies. ✎ takes it off.';
    }

    /** A Resolution ticket's brief, or null. */
    public static function brief(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM control_gauge_task_briefs WHERE task_id = ?'); $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Edit a brief's field (CLAUDE.md "Edit or Undo"): the old words in its History. Only while it's a draft (Brief). */
    public static function briefEdit(PDO $pdo, int $id, string $field, string $value, string $who, string $tz = ''): string
    {
        $r = self::open($pdo, $id);
        if (($r['ticket'] ?? '') !== 'resolution') throw new RuntimeException('Only a Resolution ticket has a brief.');
        if (!isset(self::BRIEF[$field])) throw new RuntimeException('That isn\'t part of a brief.');
        if ((string) $r['stage'] !== 'brief') throw new RuntimeException('It\'s with the Founder: move it back to Brief (✎) to change the brief.');
        $v = trim(str_replace("\r", '', $value));
        if ($field === 'boundary' && $v !== '' && !isset(self::BOUNDARIES[$v])) throw new RuntimeException('Choose one of the high-risk territories (decisions/0180 §4).');
        if ($field === 'recommend' && $v !== '' && !in_array($v, ['a', 'b'], true)) throw new RuntimeException('Recommend A or B.');
        $b = self::brief($pdo, $id);
        if (!$b) { $pdo->prepare('INSERT INTO control_gauge_task_briefs (task_id) VALUES (?)')->execute([$id]); $b = self::brief($pdo, $id); }
        if ($v === (string) ($b[$field] ?? '')) return 'Nothing changed.';
        $pdo->prepare('UPDATE control_gauge_task_briefs SET ' . $field . ' = ? WHERE task_id = ?')->execute([mb_substr($v, 0, $field === 'cost' ? 255 : 4000), $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' brief edited: ' . strtolower(self::BRIEF[$field][0]) . ' "' . mb_substr((string) ($b[$field] ?? ''), 0, 120) . '" → "' . mb_substr($v, 0, 120) . '"', $who, '', $tz);
        return 'Saved. The old words are in its History.';
    }

    /** Send the brief to the Founder: Brief → Waiting for you, once its four parts and both options are filled. */
    public static function sendBrief(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        $r = self::open($pdo, $id);
        if (($r['ticket'] ?? '') !== 'resolution') throw new RuntimeException('Only a Resolution ticket has a brief.');
        $msg = self::move($pdo, $id, 'waiting', $who, 'the brief is ready', $tz);
        if (str_starts_with($msg, 'Moved')) { try { require_once __DIR__ . '/FounderMail.php'; FounderMail::decision($pdo, $id); } catch (Throwable $x) { error_log('FounderMail decision: ' . $x->getMessage()); } }   // the site emails the Founder (2026-11-25)
        return str_starts_with($msg, 'Moved') ? 'Sent: it waits for the Founder\'s answer, in the daily summary and here.' : $msg;
    }

    /**
     * The Founder's answer (Jason's Q3 A, 2026-11-25): A, B or their own words, on the page, or relayed by the session manager
     * from the daily summary's email. Decided; a Work ticket opens to record it as precedent (a note in the decision it
     * touches and a CLAUDE.md line; 0179 rule 4), and the Resolution closes when that one is done. Corrected with ✎ (kept in
     * History) while the precedent isn't recorded yet.
     */
    public static function answer(PDO $pdo, int $id, string $ans, string $words, string $who, string $tz = ''): string
    {
        $r = self::open($pdo, $id);
        if (($r['ticket'] ?? '') !== 'resolution') throw new RuntimeException('Only a Resolution ticket takes an answer.');
        if (!in_array($ans, ['a', 'b', 'o'], true)) throw new RuntimeException('Choose A, B, or answer in your words.');
        $words = trim(str_replace("\r", '', $words)); if ($ans === 'o' && $words === '') throw new RuntimeException('Say your answer: it becomes the precedent.');
        $sg = (string) $r['stage'];
        if ($sg === 'brief') throw new RuntimeException('The brief isn\'t sent yet: send it first.');
        $b = self::brief($pdo, $id) ?? [];
        $was = (string) ($b['answer'] ?? '');
        $pdo->prepare('UPDATE control_gauge_task_briefs SET answer = ?, answer_words = ?, answered_by = ?, answered_at = UTC_TIMESTAMP(), answer_tz = ? WHERE task_id = ?')
            ->execute([$ans, mb_substr($words, 0, 4000), mb_substr($who, 0, 80), self::tz($tz), $id]);
        $say = ['a' => 'A' . (($b['a_text'] ?? '') !== '' ? ': ' . $b['a_text'] : ''), 'b' => 'B' . (($b['b_text'] ?? '') !== '' ? ': ' . $b['b_text'] : ''), 'o' => 'in their words: ' . $words][$ans];
        if ($sg === 'decided') {   // a correction, before its precedent is recorded
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' answer corrected: ' . ($was !== '' ? strtoupper($was) : 'none') . ' → ' . mb_substr($say, 0, 200), $who, '', $tz);
            return 'Saved. The answer before is in its History.';
        }
        self::setStage($pdo, $r, 'decided', $who, 'answered ' . mb_substr($say, 0, 200), $tz);
        $pid = self::add($pdo, (string) $r['gauge'], 'Record the precedent of task #' . $id . ': ' . mb_substr((string) $r['what'], 0, 300),
            'The Founder decided ' . mb_substr($say, 0, 300) . '. A Founder ruling becomes standing precedent: a note in the decision it touches (or a new one) and a CLAUDE.md line where it changes how sessions work (decisions/0179 rule 4).',
            'Task #' . $id . ' (Resolution)', $who, 0, $tz, 'work', $id);
        try { QueueTruth::set($pdo, $pid, 'urgent', $who, 'a Founder ruling\'s precedent is recorded today', $tz); } catch (Throwable $x) { error_log('precedent #' . $pid . ': ' . $x->getMessage()); }
        return 'Decided: ' . $say . '. Task #' . $pid . ' records it as precedent; this one closes when that\'s done.';
    }

    /**
     * The audit's own writes (Piece 2, P2-4; handoffs/piece2-team.md §6), on Audit tickets only: one finding, one ticket (by its
     * audit_key); its second look confirms it (and opens the Work or Resolution ticket it calls for) or clears it as noise.
     */
    public static function auditOpen(PDO $pdo, string $key, string $what, string $why, int $tier, string $owner, string $tz = '', string $flag = ''): int
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE ticket = 'audit' AND audit_key = ? AND undone_at IS NULL AND cleared_at IS NULL LIMIT 1"); $st->execute([$key]);
        if ($id = (int) $st->fetchColumn()) return $id;
        $id = self::add($pdo, 'area:audit', $what, $why, 'the daily audit (' . $key . ')', $owner, 0, $tz, 'audit');
        $pdo->prepare('UPDATE control_gauge_tasks SET audit_key = ?, tier = ?, owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ?')->execute([mb_substr($key, 0, 120), $tier, mb_substr($owner, 0, 80), $id]);
        if ($flag !== '') self::flag($pdo, $id, $flag);
        return $id;
    }

    /** Its second look found it still there: Found → Confirmed, and the Work (Tier 1–2) or Resolution (Tier 5 · Founder ruling) ticket it calls for. */
    public static function auditConfirm(PDO $pdo, int $id, string $who, string $tz = ''): int
    {
        $r = self::open($pdo, $id); if (($r['ticket'] ?? '') !== 'audit') throw new RuntimeException('Only an Audit ticket is confirmed by the audit.');
        self::setStage($pdo, $r, 'confirmed', $who, 'still there on its second look', $tz);
        $tier = (int) ($r['tier'] ?? 2);
        $child = self::add($pdo, (string) $r['gauge'], ($tier === 5 ? 'Decide: ' : 'Fix: ') . (string) $r['what'], 'Confirmed by the daily audit (task #' . $id . ', Tier ' . $tier . '): ' . (string) $r['why'], 'task #' . $id . ' (Audit)', $who, 0, $tz, $tier === 5 ? 'resolution' : 'work', $id);
        $pdo->prepare('UPDATE control_gauge_tasks SET tier = ? WHERE id = ?')->execute([$tier, $child]);
        if ((string) ($r['flag'] ?? '') !== '') self::flag($pdo, $child, (string) $r['flag']);   // the flag goes with it, for a person to check
        return $child;
    }

    /**
     * Words suggest a high-risk territory (TeamRunner::tier, P2-4): its key on the ticket, so its row says "a person checks"
     * and the filter counts it. A person settles it by its tier: a ticket they raise to a Founder ruling (Tier 5) or keep at 2. The column is added by
     * 2026-11-25_team_flag.sql; before it's there, nothing is written.
     */
    public static function flag(PDO $pdo, int $id, string $area): void
    {
        if (!isset(self::BOUNDARIES[$area])) return;
        try { $pdo->prepare('UPDATE control_gauge_tasks SET flag = ? WHERE id = ?')->execute([$area, $id]); } catch (Throwable $x) {}
    }

    /**
     * A person checks the flag (P2-4): "It's Tier 2" clears it, the ticket as it was; "It's a Founder ruling" makes it Tier 5, so an Audit
     * still at Found opens a Resolution when it's confirmed, and a Work ticket opens its Resolution now ("Decide: …", its
     * child), the Work ticket waiting on it. Each is a History line; a flag that's gone says so.
     */
    public static function settleFlag(PDO $pdo, int $id, bool $tier5, string $who, string $tz = ''): string
    {
        $r = self::open($pdo, $id); $fl = (string) ($r['flag'] ?? '');
        if ($fl === '') return 'Already checked: task #' . $id . ' has no flag.';
        $area = self::BOUNDARIES[$fl] ?? $fl;
        $pdo->prepare("UPDATE control_gauge_tasks SET flag = '', tier = ? WHERE id = ?")->execute([$tier5 ? 5 : (int) ($r['tier'] ?? 2), $id]);
        if (!$tier5) { ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' checked: Tier ' . (int) ($r['tier'] ?? 2) . ', not ' . $area . ' (the words only suggested it)', $who, '', $tz); return 'Checked: it stays Tier ' . (int) ($r['tier'] ?? 2) . '.'; }
        $msg = 'Checked: a Founder ruling, Tier 5 (' . $area . ').';
        if (($r['ticket'] ?? 'work') === 'work') {
            $c = self::add($pdo, (string) $r['gauge'], 'Decide: ' . (string) $r['what'], 'Tier 5 · Founder ruling (' . $area . '), checked by ' . $who . ' on task #' . $id . ': ' . (string) $r['why'], 'task #' . $id . ' (Work)', $who, 0, $tz, 'resolution', $id);
            $pdo->prepare('UPDATE control_gauge_tasks SET tier = 5 WHERE id = ?')->execute([$c]);
            $msg .= ' Its Resolution is task #' . $c . ', for the Founder.';
        }
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' checked: Tier 5 · Founder ruling, ' . $area . ($msg !== '' ? ' · ' . $msg : ''), $who, '', $tz);
        return $msg;
    }

    /** Its second look found it gone: cleared by its own check (noise), never by a press (CLAUDE.md four steps). */
    public static function auditClear(PDO $pdo, int $id, string $who): void
    {
        $r = self::open($pdo, $id); if (($r['ticket'] ?? '') !== 'audit') return;
        $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ? AND cleared_at IS NULL')->execute(['Done: cleared by its own check (it no longer shows on its second look)', $id]);
        ControlLog::add($pdo, 'clear', '', 'Task #' . $id . ' done: cleared by its own check, it no longer shows (' . $r['what'] . ')', $who);
    }

    /**
     * The Founder's answers relayed by the session manager from the daily summary's email (Jason's Q3 A, 2026-11-25; P2-5):
     * [{id, ans: a|b|o, words, at}] from gauges.json. Each applied once, only to a Resolution still waiting for an answer, as the
     * Founder's own answer recorded by the session manager (History kept); anything else is left alone. Returns how many applied.
     */
    public static function applyAnswers(PDO $pdo, array $answers): int
    {
        $n = 0;
        foreach ($answers as $a) {
            if (!is_array($a)) continue; $id = (int) ($a['id'] ?? 0); $ans = (string) ($a['ans'] ?? '');
            $r = $id ? self::task($pdo, $id) : null;
            if (!$r || ($r['ticket'] ?? '') !== 'resolution' || ($r['stage'] ?? '') !== 'waiting' || $r['cleared_at'] !== null || $r['undone_at'] !== null || !in_array($ans, ['a', 'b', 'o'], true)) continue;
            try { self::answer($pdo, $id, $ans, mb_substr((string) ($a['words'] ?? ''), 0, 4000), 'Jason (by email, recorded by the session manager)'); $n++; } catch (Throwable $x) { error_log('answers: ' . $x->getMessage()); }
        }
        return $n;
    }

    /** A ticket's stage moves, oldest first. */
    public static function moves(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM control_gauge_task_moves WHERE task_id = ? ORDER BY id'); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ---- the sessions' moves from git (the CEO's ticket "The Work queue shows what each session is doing, within a minute") -
    /**
     * The queue shows what each session is doing (Jason, 2026-12-02 ~14:35 UTC: "the work queue is our list of things to do
     * right, so why does it not reflect what the sessions are working on right now?"). A session writes its move to
     * releases/queue-moves.json on main (tools/page-audit/queue.py: a ticket made, taken, its release named, a stage, given
     * back); git's push pings /api/queue-pull.php (queue-ping.yml), which reads the file from main and applies each move not
     * applied yet, once, in order, through this class's own steps (add, assign, release, move), so every move is in the
     * ticket's History and a stage still moves only when its gate passes. A refused move is kept with its reason (its line on
     * the Releases log and the result here), never applied in part. Returns one line per move applied or refused.
     */
    public const MOVES_FILE = 'releases/queue-moves.json';

    public static function fromGit(PDO $pdo, ?string $json = null): array
    {
        self::ensure($pdo);
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_git (n INT UNSIGNED NOT NULL PRIMARY KEY, at DATETIME NOT NULL, task_id INT UNSIGNED NULL,
            session VARCHAR(80) NOT NULL DEFAULT '', result VARCHAR(400) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if ($json === null) { require_once __DIR__ . '/DocsRepo.php'; $json = DocsRepo::now(self::MOVES_FILE); }
        $d = $json !== null ? json_decode($json, true) : null;
        if (!is_array($d) || !is_array($d['moves'] ?? null)) return [];
        $done = array_flip(array_map('intval', $pdo->query('SELECT n FROM control_gauge_task_git')->fetchAll(PDO::FETCH_COLUMN)));
        $moves = array_filter($d['moves'], fn ($m) => is_array($m) && (int) ($m['n'] ?? 0) > 0 && !isset($done[(int) $m['n']]));
        self::lostMoves($pdo, $d['moves'], $done);
        usort($moves, fn ($a, $b) => (int) $a['n'] <=> (int) $b['n']);
        $out = [];
        foreach (array_slice($moves, 0, 50) as $m) {
            $n = (int) $m['n']; $who = mb_substr(trim((string) ($m['session'] ?? '')), 0, 80); $id = null; $res = [];
            // claim the number first: a second reader (the ping and the next one) never applies it twice
            try { $pdo->prepare('INSERT INTO control_gauge_task_git (n, at, session) VALUES (?, UTC_TIMESTAMP(), ?)')->execute([$n, $who]); } catch (Throwable $x) { continue; }
            try {
                if ($who === '') throw new RuntimeException('no session named');
                // a task call only records and names its release; it never moves or changes the ticket (decisions/0182 §2.5; R0)
                // #628 R3: the ticket's running scope call fills its gate's goal, Done when and decisions (TaskCall::mayGate), nothing else; an
                // approval is never a move of a call's: an approve call's verdict record is acted on by the site (TaskCall::verdict)
                $gateKeys = ['adrs', 'goal', 'done_when'];
                $callGate = str_starts_with($who, 'PM task call (') && array_intersect(array_keys($m), $gateKeys) && is_file(__DIR__ . '/TaskCall.php') && (require_once __DIR__ . '/TaskCall.php') && TaskCall::mayGate($pdo, (int) ($m['id'] ?? 0), $who);
                // #628 R4: the running mockup call records the ticket's mockup, the running design-review call its reviews (TaskCall::mayDesign), nothing else
                $callDesign = str_starts_with($who, 'PM task call (') && is_array($m['design'] ?? null) && is_file(__DIR__ . '/TaskCall.php') && (require_once __DIR__ . '/TaskCall.php') && TaskCall::mayDesign($pdo, (int) ($m['id'] ?? 0), $who, (string) ($m['design']['kind'] ?? ''));
                if (str_starts_with($who, 'PM task call (') && array_intersect(array_diff(array_keys($m), $callGate ? $gateKeys : [], $callDesign ? ['design'] : []), ['new', 'stage', 'take', 'free', 'withdraw', 'lane', 'hold', 'unhold', 'brief', 'design', 'adrs', 'goal', 'done_when', 'due', 'level', 'asked_by', 'expedite', 'review', 'unreview', 'consolidate', 'unconsolidate', 'unretire', 'replaces', 'apply_review', 'undo_review', 'approve']))
                    throw new RuntimeException('a task call never moves stages or changes the ticket (decisions/0182 §2.5, R0): it records and sends its release only; its running scope call fills only its gate\'s goal, Done when and decisions, its design calls only their mockup or reviews');
                // #618 release 2: the reviewed apply (its plan read from main, applied only as reviewed: its sha1) and its Undo
                if (is_array($m['apply_review'] ?? null)) { $id = (int) ($m['id'] ?? 0); $res[] = self::applyReview($pdo, (array) $m['apply_review'], $who); $line = 'Move ' . $n . ' (' . $who . ')' . ($id ? ', task #' . $id : '') . ': ' . implode(' ', $res);
                    $pdo->prepare('UPDATE control_gauge_task_git SET task_id = ?, result = ? WHERE n = ?')->execute([$id ?: null, mb_substr($line, 0, 400), $n]); $out[] = $line; continue; }
                // #1126 r2 (g): the switch, one move with one Undo (queue.py switch 1126 open|undo|front-off|front-on; the CEO flips it, never a task call)
                if (trim((string) ($m['flow_switch'] ?? '')) !== '') { if (str_starts_with($who, 'PM task call (')) throw new RuntimeException('a task call never flips the switch (#1126): the CEO does');
                    $res[] = QueueReview::flowSwitch($pdo, trim((string) $m['flow_switch']), $who, (array) ($m['set'] ?? [])); $line = 'Move ' . $n . ' (' . $who . '), task #' . QueueReview::SWITCH_TICKET . ': ' . implode(' ', $res);
                    $pdo->prepare('UPDATE control_gauge_task_git SET task_id = ?, result = ? WHERE n = ?')->execute([QueueReview::SWITCH_TICKET, mb_substr($line, 0, 400), $n]); $out[] = $line; continue; }
                if (trim((string) ($m['undo_review'] ?? '')) !== '') { $id = (int) ($m['id'] ?? 0); $res[] = QueueReview::undoApply($pdo, trim((string) $m['undo_review']), $who); $line = 'Move ' . $n . ' (' . $who . ')' . ($id ? ', task #' . $id : '') . ': ' . implode(' ', $res);
                    $pdo->prepare('UPDATE control_gauge_task_git SET task_id = ?, result = ? WHERE n = ?')->execute([$id ?: null, mb_substr($line, 0, 400), $n]); $out[] = $line; continue; }
                if (is_array($m['new'] ?? null)) {   // new work is a ticket first
                    $x = $m['new']; $parent = null;
                    // item 10 (5) (Jason, 2026-12-09; #618): a new ticket names its goal and passes the duplicate check (R3/R20); the
                    // session way's goal is its intake plan's (TicketIntake, its Planning gate), so only a plain move must name one
                    if (trim((string) ($x['type'] ?? '')) === '' && trim((string) ($x['goal'] ?? '')) === '' && trim((string) ($x['goal_words'] ?? '')) === '') throw new RuntimeException('a new ticket names its goal (item 10 (5), #618): its Launch Checklist item, a live harm, the revenue goal or the money it protects');
                    if (trim((string) ($x['goal'] ?? '')) !== '') { $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND gauge = 'area:goals' AND item = ? ORDER BY id LIMIT 1"); $st->execute([trim((string) $x['goal'])]); $parent = ($p = $st->fetchColumn()) ? (int) $p : null; }
                    // a ticket already open with its title (a seed in a release made it while the move waited, 2026-12-03): that
                    // one, never a second
                    $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND item = ? AND cleared_at IS NULL AND undone_at IS NULL ORDER BY id LIMIT 1"); $st->execute([trim(preg_replace('/\s+/', ' ', (string) ($x['what'] ?? '')))]);
                    if ($id = (int) $st->fetchColumn()) $res[] = 'already task #' . $id . ' (not made twice)';
                    elseif ($dup = QueueReview::duplicates($pdo, (string) ($x['what'] ?? ''))) { $id = $dup[0][0]; $res[] = 'already task #' . $id . ' (the same title: the duplicate check, not made twice)'; }
                    elseif (trim((string) ($x['type'] ?? '')) !== '' && is_file(__DIR__ . '/TicketIntake.php')) {
                        // the session way (Jason, 2026-12-03: "a two setup, system way, and session way but they reach the same
                        // conclusion"): the intake's fields (title, type, words, references) through the SAME path as Create new
                        // ticket: its plan, tier and conflicts; Tier 1–4 is queued and dispatched, its conflicts and territory recorded
                        // on it for its tier's own check (0180 §1, §4); only Tier 5 waits under New tickets for the Founder (Needs
                        // Founder), never skipping him (Jason, 2026-12-11, #1136 move 7899; 0180's note of 2026-12-03 (7))
                        require_once __DIR__ . '/TicketIntake.php';
                        [$id, $said] = TicketIntake::fromSession($pdo, $x, $who);
                        $res[] = $said;
                    } else {
                        $id = self::add($pdo, (string) ($x['gauge'] ?? ''), (string) ($x['what'] ?? ''), (string) ($x['why'] ?? ''), (string) ($x['source'] ?? ''), $who, 0, '', 'work', $parent);
                        $ed = array_intersect_key($x, array_flip(['goal_words', 'done_when', 'due_on', 'level', 'asked_by'])); if (isset($ed['goal_words'])) { $ed['goal'] = $ed['goal_words']; unset($ed['goal_words']); }
                        if (!isset($ed['level']) && isset($x['priority'])) $ed['level'] = QueueTruth::fromPriority($x['priority'], $x['due_on'] ?? '');   // a move's old number 1–3, read by the mapping (#609)
                        $ed = array_map('strval', $ed); if ($ed) self::edit($pdo, $id, $ed, $who);
                        $res[] = 'made task #' . $id;
                    }
                } else {
                    $id = (int) ($m['id'] ?? 0);
                    if ($id <= 0 && trim((string) ($m['what'] ?? '')) !== '') { $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE kind = 'fix' AND item = ? AND cleared_at IS NULL AND undone_at IS NULL ORDER BY id LIMIT 1"); $st->execute([trim((string) $m['what'])]); $id = (int) $st->fetchColumn(); }
                    if ($id <= 0 || !self::task($pdo, $id)) throw new RuntimeException('no open ticket by that id or title');
                }
                if (!$id) { $line = 'Move ' . $n . ' (' . $who . '): ' . implode(' ', $res);   // the session way's Tier 5 ticket waits for the Founder (the only one that does, #1136): nothing else applies yet
                    $pdo->prepare('UPDATE control_gauge_task_git SET result = ? WHERE n = ?')->execute([mb_substr($line, 0, 400), $n]); $out[] = $line; continue; }
                // the plan step (CEO move 1190): a ticket's scope and build brief; a task call only while it is the ticket's collect call
                $plan = array_key_exists('scope', $m) || array_key_exists('build_brief', $m);
                if ($plan) { require_once __DIR__ . '/DraftCheck.php'; if (!DraftCheck::mayPlan($pdo, $id, $who)) throw new RuntimeException('a task call sets a ticket\'s scope and brief only as its running collect call (decisions/0182 §2.5, R0)'); }
                if (is_file(__DIR__ . '/QueueDispatch.php')) require_once __DIR__ . '/QueueDispatch.php';
                $qd = class_exists('QueueDispatch');
                // a session takes it: the Project Manager stays its owner, the session is recorded as working it (Jason, 2026-12-03)
                if (!empty($m['take'])) $res[] = $qd ? QueueDispatch::takeBySession($pdo, $id, $who) : self::assign($pdo, $id, $who, $who);
                if ($qd && trim((string) ($m['lane'] ?? '')) !== '') $res[] = QueueDispatch::setLane($pdo, $id, trim((string) $m['lane']), $who);   // its area role
                if (array_key_exists('asked_by', $m)) $res[] = QueueTruth::ask($pdo, $id, (string) $m['asked_by'], $who);   // a special request's tag (#609)
                if (array_key_exists('expedite', $m)) $res[] = QueueTruth::expedite($pdo, $id, (string) $m['expedite'], $who);   // #1136: taken next, on the Founder's recorded direction (cited); '' clears it
                if (trim((string) ($m['level'] ?? '')) !== '') { $lv = QueueTruth::parse((string) $m['level']); if ($lv === '') throw new RuntimeException('a priority is critical, urgent, due or routine'); $res[] = QueueTruth::set($pdo, $id, $lv, $who); }   // its priority (#262, #609)
                if ($qd && is_array($m['record'] ?? null)) { QueueDispatch::record($pdo, $id, $who, (string) ($m['record']['kind'] ?? ''), (string) ($m['record']['body'] ?? ''), (string) ($m['record']['role'] ?? ''), array_intersect_key($m['record'], ['context_k' => 1, 'cost_usd' => 1]) + array_intersect_key($m['record'], ['etype' => 1, 'eby' => 1])); $res[] = 'recorded (' . (string) ($m['record']['kind'] ?? '') . (trim((string) ($m['record']['etype'] ?? '')) !== '' ? ', ' . trim((string) $m['record']['etype']) : '') . ')'; }
                // a correction already recorded, typed (item 9, #612): {"correct": {"match": "<words in it>", "type": "<Corrections::TYPES>", "by": "<role or step>"}}
                if (is_array($m['correct'] ?? null)) { require_once __DIR__ . '/Corrections.php'; $res[] = Corrections::typeExisting($pdo, $id, (string) ($m['correct']['match'] ?? ''), (string) ($m['correct']['type'] ?? ''), (string) ($m['correct']['by'] ?? ''), $who); }
                if (is_array($m['design'] ?? null)) { require_once __DIR__ . '/DesignGate.php'; $res[] = DesignGate::fromMove($pdo, $id, $m['design'], $who); }   // a step of its design review (#189)
                if ($qd && trim((string) ($m['ask'] ?? '')) !== '') { QueueDispatch::record($pdo, $id, $who, 'question', (string) $m['ask']); $res[] = 'asked on the ticket'; }   // a question goes to the ticket (Jason, 2026-12-03)
                // a call's spend, counted on its ticket or refused past its limit; an approval at Tier 3–4 (decisions/0182 Settled 2, 3)
                if ($qd && is_array($m['spend'] ?? null)) { require_once __DIR__ . '/PmCommand.php'; [, $said] = PmCommand::spend($pdo, $id, (string) ($m['spend']['channel'] ?? ''), (float) ($m['spend']['usd'] ?? 0), $who, (string) ($m['spend']['note'] ?? ''), (float) ($m['spend']['cap'] ?? 0)); $res[] = $said; }
                if (trim((string) ($m['approve'] ?? '')) !== '') { require_once __DIR__ . '/PmCommand.php'; $res[] = PmCommand::approve($pdo, $id, $who, (string) $m['approve']); }
                if (!empty($m['free']) && $qd) { $r = self::task($pdo, $id);   // given back: the session stops working it; the PM keeps it
                    if ($r && (string) ($r['session'] ?? '') !== '') { $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ?")->execute([$id]);
                        QueueDispatch::record($pdo, $id, $who, 'end', 'gave it back to the queue' . (trim((string) ($m['note'] ?? '')) !== '' ? ': ' . mb_substr(trim((string) $m['note']), 0, 200) : '')); $res[] = 'given back'; }
                    $m['free'] = false; }
                if (!empty($m['free'])) { $r = self::task($pdo, $id);
                    if ($r && $r['owner'] !== '') { $pdo->prepare("UPDATE control_gauge_tasks SET owner = '', owner_at = NULL WHERE id = ?")->execute([$id]);
                        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' given back to the queue by ' . $who . (trim((string) ($m['note'] ?? '')) !== '' ? ': ' . mb_substr(trim((string) $m['note']), 0, 200) : ''), $who); $res[] = 'given back'; } }
                // #618: the queue review's moves (from the CEO's recorded review): Under review, back from it, Consolidated into #N, and their Undo
                if (trim((string) ($m['review'] ?? '')) !== '') { $p = QueueReview::pause($pdo, [$id], (string) $m['review'], $who); $res[] = $p['paused'] ? 'under review' : 'not paused: ' . (string) (current($p['exempt']) ?: current($p['skipped'])); }
                if (array_key_exists('unreview', $m)) $res[] = QueueReview::resume($pdo, $id, $who, (string) $m['unreview']);
                if (array_key_exists('unretire', $m)) $res[] = QueueReview::unretire($pdo, $id, $who);
                if (array_key_exists('unconsolidate', $m)) $res[] = QueueReview::unconsolidate($pdo, $id, $who);
                if ((int) ($m['consolidate'] ?? 0) > 0) { $res[] = QueueReview::consolidate($pdo, $id, (int) $m['consolidate'], $who); $line = 'Move ' . $n . ' (' . $who . '), task #' . $id . ': ' . implode(' ', $res);
                    $pdo->prepare('UPDATE control_gauge_task_git SET task_id = ?, result = ? WHERE n = ?')->execute([$id, mb_substr($line, 0, 400), $n]); $out[] = $line; continue; }   // closed into its new ticket: nothing after it
                if (trim((string) ($m['withdraw'] ?? '')) !== '') { $res[] = self::withdraw($pdo, $id, (string) $m['withdraw'], $who); $line = 'Move ' . $n . ' (' . $who . '), task #' . $id . ': ' . implode(' ', $res);
                    $pdo->prepare('UPDATE control_gauge_task_git SET task_id = ?, result = ? WHERE n = ?')->execute([$id, mb_substr($line, 0, 400), $n]); $out[] = $line; continue; }   // withdrawn, with its reason: nothing after it
                if ($plan) $res[] = DraftCheck::setPlan($pdo, $id, array_key_exists('scope', $m) ? (string) $m['scope'] : null, array_key_exists('build_brief', $m) ? (string) $m['build_brief'] : null, $who);
                if (trim((string) ($m['goal'] ?? '')) !== '') $res[] = self::edit($pdo, $id, ['goal' => mb_substr(trim((string) $m['goal']), 0, 400)], $who);   // its goal, from git (#185; #194)
                if (trim((string) ($m['done_when'] ?? '')) !== '') {   // its Done when, from git (#628 R3: the scope call's); the plan gate's job rule (#1126 r6)
                    if (($dj = self::doneWhenJob((string) $m['done_when'])) !== '') throw new RuntimeException('the plan gate refuses this Done when: ' . $dj . '. Name the job (e.g. "sales_tick runs every hour") and send it again.');
                    $res[] = self::edit($pdo, $id, ['done_when' => mb_substr(trim((string) $m['done_when']), 0, 2000)], $who); }
                if (array_key_exists('due', $m)) $res[] = self::edit($pdo, $id, ['due_on' => (string) $m['due']], $who);   // its due date (a day, or '' for none)
                foreach ((array) ($m['adrs'] ?? []) as $a) { $a = (string) $a; $res[] = $a === 'none' ? self::noDecision($pdo, $id, $who) : self::adrAttach($pdo, $id, $a, $who); }   // the decisions it rests on
                if (trim((string) ($m['release'] ?? '')) !== '') $res[] = self::release($pdo, $id, (string) $m['release'], $who);
                if (trim((string) ($m['stage'] ?? '')) !== '') $res[] = self::move($pdo, $id, (string) $m['stage'], $who, (string) ($m['note'] ?? ''));
                // #201: a brief written by a session (its fields, then send: the gate refuses an incomplete one), and a hold
                if (is_array($m['brief'] ?? null)) { foreach ((array) ($m['brief']['fields'] ?? []) as $k => $v) $res[] = 'brief ' . $k . ': ' . self::briefEdit($pdo, $id, (string) $k, (string) $v, $who);
                    if (!empty($m['brief']['send'])) $res[] = self::sendBrief($pdo, $id, $who); }
                if (trim((string) ($m['hold'] ?? '')) !== '') $res[] = self::park($pdo, $id, (string) $m['hold'], $who);
                if (array_key_exists('unhold', $m)) $res[] = self::unpark($pdo, $id, $who, (string) $m['unhold']);
                if (is_array($m['new'] ?? null) && is_array($m['new']['replaces'] ?? null) && $m['new']['replaces']) $res[] = 'replaces: ' . implode('; ', QueueReview::replaceInto($pdo, $id, (array) $m['new']['replaces'], $who));   // #618: a new ticket with the tickets it replaces, in the same move
                if ($qd && is_array($m['new'] ?? null) && trim((string) ($m['new']['type'] ?? '')) === '') { $d = QueueDispatch::dispatch($pdo, $id, $who); if ($d['message'] !== '') $res[] = $d['message']; }   // dispatched, as the system way's Approve is
                $line = 'Move ' . $n . ' (' . $who . '), task #' . $id . ': ' . implode(' ', $res);
            } catch (Throwable $x) { $line = 'Move ' . $n . ' (' . ($who ?: 'no session') . ')' . ($id ? ', task #' . $id : '') . ' refused: ' . $x->getMessage(); }
            $pdo->prepare('UPDATE control_gauge_task_git SET task_id = ?, result = ? WHERE n = ?')->execute([$id ?: null, mb_substr($line, 0, 400), $n]);
            $out[] = $line;
        }
        return $out;
    }

    /**
     * Moves numbered after the last one the site read but already gone from the file when it read it (#1136 release 3): queue.py
     * trimmed them before the site took them. The CEO's 548-move proving batch (move 8618, 2026-12-11) was cut to its last 400 as it
     * was written, so 148 review moves never reached the site and their tickets' calls ran on, with nothing to say so. Each lost
     * number is kept as a refused move ("lost: …", on the Releases log and the ticket's History search) and said in the log once, so a
     * gap is seen and its moves sent again; never applied, never guessed. Returns how many. Never throws.
     */
    public static function lostMoves(PDO $pdo, array $moves, array $done): int
    {
        try {
            if (!$done) return 0;   // the first read: nothing to compare with
            $ns = array_filter(array_map(fn ($m) => is_array($m) ? (int) ($m['n'] ?? 0) : 0, $moves)); if (!$ns) return 0;
            $last = max(array_keys($done)); $first = min($ns);
            if ($first <= $last + 1) return 0;
            $from = $last + 1; $to = $first - 1; $k = 0;
            $why = 'lost: trimmed from ' . self::MOVES_FILE . ' before the site read it (moves ' . $from . '–' . $to . '); its session sends it again';
            $ins = $pdo->prepare('INSERT IGNORE INTO control_gauge_task_git (n, at, session, result) VALUES (?, UTC_TIMESTAMP(), ?, ?)');
            for ($n = $from; $n <= $to && $k < 5000; $n++, $k++) $ins->execute([$n, 'system · the queue pull', 'Move ' . $n . ' refused: ' . $why]);
            ControlLog::add($pdo, 'control', '', 'Queue moves ' . $from . '–' . $to . ' were lost: trimmed from git before the site read them (' . ($to - $from + 1) . ' moves). The sessions that wrote them send them again.', 'system · the queue pull');
            error_log('queue pull: moves ' . $from . '-' . $to . ' lost before read');
            return $to - $from + 1;
        } catch (Throwable $x) { error_log('queue pull lost moves: ' . $x->getMessage()); return 0; }
    }

    /**
     * The reviewed apply's move (#618 release 2): {"path": its plan on main (research/ai-results/…/apply*.json), "sha1": the
     * reviewed file's}. Applied only when the file on main is that one, so what runs is what was reviewed; safe twice.
     */
    public const APPLY_PATH = '~^research/ai-results/[a-z0-9-]+/apply[a-z0-9-]*\.json$~';

    private static function applyReview(PDO $pdo, array $a, string $who): string
    {
        $path = (string) ($a['path'] ?? ''); $sha = strtolower(trim((string) ($a['sha1'] ?? '')));
        if (!preg_match(self::APPLY_PATH, $path) || !preg_match('/^[0-9a-f]{40}$/', $sha)) throw new RuntimeException('an apply names its plan on main (research/ai-results/…/apply.json) and its sha1');
        require_once __DIR__ . '/DocsRepo.php'; $json = DocsRepo::now($path);
        if ($json === null) throw new RuntimeException('its plan couldn\'t be read from main: tried again with the next move');
        if (sha1($json) !== $sha) throw new RuntimeException('the plan on main isn\'t the reviewed one (its sha1 differs): nothing applied');
        $p = json_decode($json, true); if (!is_array($p)) throw new RuntimeException('its plan isn\'t JSON');
        $r = QueueReview::apply($pdo, $p, $who);
        return 'the queue review applied: ' . QueueReview::words($r['counts']);
    }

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
}
