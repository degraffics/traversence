<?php
// app/lib/Corrections.php — the system learns from corrections (item 9 of research/discussions/2026-12-09-batch-stall-and-
// scheduler.md, ticket #612; approved by Jason 2026-12-09: "add it as item 9 and ticket it. Also status report should be used
// a way to gauge what logic needs to be changed for the PM/agent to work better"). R0 (Jason, 2026-12-03): every finding ends
// as the system's knowledge, never only in a session's chat.
//   (1) A correction is a record on a ticket (control_ticket_sessions: a returned draft review, an incident, a failed call…)
//       carrying an error type from TYPES and the role or step that made it (etype, eby). queue.py's record --type/--by sets
//       them; its "correct" move types a record already made (QueueDispatch::record, GaugeTasks::fromGit).
//   (2) The Team's daily audit (team_audit_tick → audit()) tallies them by type and by role or step, one row a day
//       (correction_tallies), on the live site, where the queue is (it never ran before: its script stopped on live).
//   (3) The second correction of a type (REPEAT, item 9's own words) opens one Work ticket "Make this a check or rule: …" for
//       the type's owning role (its lane); the Project Manager reads its tier from its words, as every new ticket's.
//   (4) That ticket's Done when asks for the fix in code or rules (a check, a gate, a mapping fix, a charter line, a rule in
//       rules.json), never only a note.
//   (5) A correction of that type after its ticket is done reopens it (back to Planning, a History line saying why).
//   (6) report() is the PM's status report's gauge (GaugeTasks::report → build-requests.json): the tally and trend by type and
//       by role or step, the drafts returned and the checks that refused in the last day, records that look like corrections
//       but carry no type, and for each type the PM or agent logic it points to (LOGIC).
// No invented bounds: the only number is REPEAT (2, "the second correction of a type"); the trend compares the audit's own
// days. Never throws into its caller: a tally that can't be made must not break the job or the report.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class Corrections
{
    public const BY = 'system · the daily audit (corrections)';
    /** "The second correction of a type opens one ticket" (item 9 (3)). */
    public const REPEAT = 2;
    public const GAUGE = 'area:corrections';
    public const DEV = 'https://traversence.com/admin/config/control?tab=development#wq-';

    /**
     * The fixed list (item 9 (1); new types are added here as they appear): key => [label, the step that makes it, the owning
     * role (a TeamRoster::LANES lane), the logic it points to (the code or rule its check or rule belongs in)].
     */
    public const TYPES = [
        // the queue's own (item 9's list)
        'wrong-role' => ['A ticket given the wrong role', 'routing', 'project-manager', 'TeamRoster::areaLane and TeamRunner::setLanes: the area-to-role mapping'],
        'empty-brief' => ['A ticket with an empty Brief', 'intake', 'project-manager', 'QueueDispatch::scope (the Planning gate) and DraftCheck: no draft without a Brief'],
        'no-done-when' => ['A ticket with no Done when', 'intake', 'project-manager', 'QueueDispatch::scope (the Planning gate)'],
        'no-priority' => ['A ticket with no priority', 'intake', 'project-manager', 'QueueTruth::onNew (the PM sets a priority on every new ticket)'],
        'stale-claim' => ['A claim held with no work', 'dispatch', 'project-manager', 'QueueDispatch\'s claim sweep (silence returns a claim)'],
        'wrong-stage' => ['A ticket at the wrong stage', 'routing', 'project-manager', 'GaugeTasks::move and PmCommand::reconcile'],
        'bad-draft' => ['A draft sent back (other)', 'draft', 'project-manager', 'DraftCheck::RULES and the collect brief'],
        // seen in the CEO's corrections of 2026-12-10 (#628, #6, #8, #21, #22, #42, #367)
        'draft-data-shape' => ['A draft misreads a value\'s shape (a list read as a string, null read as empty)', 'draft', 'project-manager', 'DraftCheck (#628): collect carries each Class::member the ticket names as a read-only reference; check returns a draft assuming code not given'],
        'draft-guessed-api' => ['A draft guesses an API it couldn\'t see', 'draft', 'project-manager', 'DraftCheck (#628): check returns a draft whose Assumes name code it wasn\'t given, the redraft carrying its definition as a reference'],
        'draft-dead-code' => ['A draft adds what nothing reads', 'draft', 'project-manager', 'DraftCheck::RULES: R11 (dead code: nothing calls it on the live mirror)'],
        'draft-staging-tables' => ['A draft makes a table without classing it in staging-tables.php', 'draft', 'release-qa-lead', 'DraftCheck::RULES and the collect brief: a new table is classed in app/lib/staging-tables.php (decisions/0165; the zip check\'s R14 block)'],
        'draft-folder-scope' => ['A folder in a ticket\'s scope (the plan loops)', 'collect', 'project-manager', 'DraftCheck::scopeFor: files and functions only, never a folder; the same plan refused twice escalates'],
        'draft-stale-at-apply' => ['An apply found its draft stale (the live file changed since it was drafted)', 'apply', 'project-manager', 'DraftCheck::staleAtApply and onStaleApply: redrafted on the live copy, never a failure (#1136 r15)'],
        'apply-send-blocked' => ['An apply blocked at send (its files held by another release)', 'apply', 'release-qa-lead', 'TaskCall::start(\'apply\'): read the claims (releases/checkouts.json) before an apply call starts'],
        'site-unreachable' => ['A verify call\'s live read couldn\'t reach the site', 'verify', 'release-qa-lead', 'pm-task.yml tries the live read 3 times with waits; TaskCall::outcome calls the verify again (not counted, no help request) up to TaskCall::MAX_FAILS times (#628, help plan G15)'],
        'live-read-empty' => ['A task call\'s live read reached the site but its reader found no tickets', 'verify', 'release-qa-lead', 'live-read.mjs exits 2 for a read that reached the site and found nothing; pm-task.yml and outcome.py post it as its own type, never site-unreachable; TaskCall::onReaderFault opens one ticket for the Release & QA lead at once, no retry (help plan G25)'],
        'call-lost' => ['A task call came back with no outcome (the run never started, was cancelled, or its report job failed)', 'dispatch', 'release-qa-lead', 'QueueDispatch::lostCalls and TaskCall::onLost (#1136; pipeline map 2026-12-11 S4, order 11): past its kind\'s minutes plus QueueDispatch::CADENCE_MIN the call is marked, not counted against the ticket, and its kind started once more; a second in a row goes to a help request'],
        'usage-stopped' => ['A task call Claude\'s usage or rate limit stopped mid-call', 'dispatch', 'project-manager', 'TaskCall::onUsageStopped and UsageMeter::hold (#1126; Jason, 2026-12-12: "a call with no usage available halts that ticket\'s request and delays it until work can resume"): not counted, no help request, the ticket Delayed at its stage until capacity returns'],
        'mirror-unreadable' => ['A task call couldn\'t read the live mirror', 'collect', 'release-qa-lead', 'TaskCall::start and its workflow: the live mirror (degraffics/traverse-3way-sync) checked out before the call, or the call refused at once'],
        'review-sql-unrun' => ['A review approved SQL without running it', 'review', 'release-qa-lead', 'the review and apply steps: a draft that changes SQL runs against a test MariaDB before approval and before send'],
        'session-rule' => ['A session broke a working rule (its rule code on the incident)', 'session', 'project-manager', 'the rule\'s own check in the session manager\'s watch (R4 silence, R6 context and cost, R20 routing): a check, never a reminder'],
        'review-unverified-cause' => ['A cause named and fixed before it was verified', 'review', 'project-manager', 'R7 in the review and incident steps: a fix names the record that proves its cause'],
    ];

    /** Records that read as corrections (a returned review, a refused check, a failed call, an incident): typed or not. */
    private const LOOKS = "(kind = 'incident' OR (kind = 'decision' AND (body LIKE 'Draft review: returned%' OR (body LIKE 'Draft check: %' AND body NOT LIKE 'Draft check: pass%' AND body NOT LIKE 'Draft check: redraft%'))) OR (kind = 'outcome' AND body LIKE 'Task call % failed%'))";

    private static bool $ready = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        require_once __DIR__ . '/QueueDispatch.php';
        QueueDispatch::ensureRecords($pdo);
        // add-only, guarded (R34): a correction's type and the role or step that made it, on the record itself
        $have = array_flip(array_map('strtolower', array_column($pdo->query('SHOW COLUMNS FROM control_ticket_sessions')->fetchAll(PDO::FETCH_ASSOC), 'Field')));
        foreach (['etype' => "VARCHAR(40) NOT NULL DEFAULT ''", 'eby' => "VARCHAR(80) NOT NULL DEFAULT ''"] as $c => $def)
            if (!isset($have[$c])) { try { $pdo->exec("ALTER TABLE control_ticket_sessions ADD COLUMN $c $def"); } catch (Throwable $x) { error_log('corrections: ' . $x->getMessage()); } }
        if (!isset($have['etype'])) { try { $pdo->exec('ALTER TABLE control_ticket_sessions ADD KEY etype_at (etype, at)'); } catch (Throwable $x) {} }
        $pdo->exec("CREATE TABLE IF NOT EXISTS correction_tallies (day DATE NOT NULL, etype VARCHAR(40) NOT NULL, eby VARCHAR(80) NOT NULL DEFAULT '',
            n_day INT UNSIGNED NOT NULL DEFAULT 0, n_total INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (day, etype, eby)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS correction_patterns (etype VARCHAR(40) NOT NULL PRIMARY KEY, task_id INT UNSIGNED NULL, opened_at DATETIME NOT NULL,
            reopened INT UNSIGNED NOT NULL DEFAULT 0, last_reopen_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    /** A type from the list, or a refusal naming the list. */
    public static function check(string $type): string
    {
        $type = strtolower(trim($type));
        if (!isset(self::TYPES[$type])) throw new RuntimeException('An error type is one of: ' . implode(', ', array_keys(self::TYPES)) . ' (a new one is added to Corrections::TYPES as it appears).');
        return $type;
    }

    /** Type one record (its id), with the role or step that made the error. */
    public static function tag(PDO $pdo, int $rid, string $type, string $by): void
    {
        self::ensure($pdo); $type = self::check($type);
        $by = trim($by) !== '' ? trim($by) : self::TYPES[$type][1];
        $pdo->prepare('UPDATE control_ticket_sessions SET etype = ?, eby = ? WHERE id = ?')->execute([$type, mb_substr($by, 0, 80), $rid]);
    }

    /**
     * The "correct" move: types a record already on ticket $id, the newest that reads as a correction and contains $match
     * (a draft's name, a call's id, the incident's first words). Safe twice: the same type again changes nothing.
     */
    public static function typeExisting(PDO $pdo, int $id, string $match, string $type, string $by, string $who): string
    {
        self::ensure($pdo); $type = self::check($type); $match = trim($match);
        if (mb_strlen($match) < 4) throw new RuntimeException('Say which record: a few words it contains (its draft, call id or first words).');
        // a record that reads as a correction first (a system line quoting it, e.g. a help request, comes after it)
        $st = $pdo->prepare('SELECT id, etype, eby, kind FROM control_ticket_sessions WHERE task_id = ? AND INSTR(body, ?) > 0 ORDER BY ' . self::LOOKS . ' DESC, id DESC LIMIT 1');
        $st->execute([$id, $match]); $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new RuntimeException('No record on #' . $id . ' contains "' . mb_strimwidth($match, 0, 60, '…') . '".');
        $by = trim($by) !== '' ? trim($by) : self::TYPES[$type][1];
        if ((string) $r['etype'] === $type && (string) $r['eby'] === mb_substr($by, 0, 80)) return 'record ' . (int) $r['id'] . ' is typed ' . $type . ' already';
        self::tag($pdo, (int) $r['id'], $type, $by);
        require_once __DIR__ . '/ControlLog.php';
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' correction typed: ' . $type . ' (' . self::TYPES[$type][0] . '), made by ' . $by . ' (record ' . (int) $r['id'] . ')', $who);
        return 'typed record ' . (int) $r['id'] . ' ' . $type . ' (by ' . $by . ')';
    }

    // ---- the daily audit -------------------------------------------------------------------------------------------------

    /** The tally now: [type => [by => [n, first_at, last_at, [ticket ids]]]], typed records only. */
    public static function tally(PDO $pdo): array
    {
        self::ensure($pdo); $out = [];
        foreach ($pdo->query("SELECT etype, eby, COUNT(*) n, MIN(at) f, MAX(at) l, GROUP_CONCAT(DISTINCT task_id ORDER BY task_id) t FROM control_ticket_sessions WHERE etype <> '' GROUP BY etype, eby")->fetchAll(PDO::FETCH_ASSOC) as $r)
            $out[(string) $r['etype']][(string) $r['eby']] = [(int) $r['n'], (string) $r['f'], (string) $r['l'], array_map('intval', array_filter(explode(',', (string) $r['t'])))];
        return $out;
    }

    /**
     * The audit's run (team_audit_tick, daily; also safe to run again the same day): today's tally row per type and role or
     * step, a ticket for each type corrected REPEAT times or more, a done ticket reopened by a correction after it. Its line.
     */
    public static function audit(PDO $pdo): string
    {
        try {
            self::ensure($pdo);
            $day = gmdate('Y-m-d'); $tally = self::tally($pdo); $n = 0; $opened = []; $reopened = [];
            $ins = $pdo->prepare('INSERT INTO correction_tallies (day, etype, eby, n_day, n_total) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE n_day = VALUES(n_day), n_total = VALUES(n_total)');
            $today = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE etype = ? AND eby = ? AND at >= ? AND at < ? + INTERVAL 1 DAY");
            foreach ($tally as $type => $bys) foreach ($bys as $by => [$total]) {
                $today->execute([$type, $by, $day, $day]);
                $ins->execute([$day, $type, $by, (int) $today->fetchColumn(), $total]); $n += $total;
            }
            foreach ($tally as $type => $bys) {
                if (!isset(self::TYPES[$type])) continue;
                $total = array_sum(array_map(fn ($b) => $b[0], $bys));
                $p = self::pattern($pdo, $type);
                if (!$p && $total >= self::REPEAT) { $id = self::open($pdo, $type, $bys); if ($id) $opened[] = '#' . $id . ' ' . $type; continue; }
                if ($p && ($r = self::reopenIfReturned($pdo, $type, $p))) $reopened[] = $r;
            }
            return 'Corrections: ' . $n . ' typed (' . count($tally) . ' type' . (count($tally) === 1 ? '' : 's') . ')'
                . ($opened ? ' · opened ' . implode(', ', $opened) : '') . ($reopened ? ' · reopened ' . implode(', ', $reopened) : '')
                . ' · ' . self::untypedCount($pdo) . ' untyped in the last day';
        } catch (Throwable $x) { error_log('corrections audit: ' . $x->getMessage()); return 'Corrections: the tally couldn\'t be made (' . $x->getMessage() . ')'; }
    }

    private static function pattern(PDO $pdo, string $type): ?array
    {
        $st = $pdo->prepare('SELECT * FROM correction_patterns WHERE etype = ?'); $st->execute([$type]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** The one ticket for a type: "Make this a check or rule", for its owning role. Its id, or 0. */
    private static function open(PDO $pdo, string $type, array $bys): int
    {
        require_once __DIR__ . '/GaugeTasks.php'; require_once __DIR__ . '/ControlLog.php';
        [$label, $step, $lane, $logic] = self::TYPES[$type];
        $total = 0; $tickets = []; $who = [];
        foreach ($bys as $by => [$c, , , $t]) { $total += $c; $tickets = array_merge($tickets, $t); $who[] = ($by !== '' ? $by : $step) . ' ' . $c; }
        $tickets = array_values(array_unique($tickets)); sort($tickets);
        $what = 'Make this a check or rule: ' . $label;
        $why = 'Corrected ' . $total . ' times (on ' . implode(', ', array_map(fn ($t) => '#' . $t, $tickets)) . '; made by ' . implode(', ', $who) . '). '
             . 'Points to: ' . $logic . '. The fix goes into code or rules (a check, a gate, a mapping fix, a charter line, a rule in rules.json; a rule change follows its tier and the rules fingerprint), never only a note (item 9 (4)).';
        $id = GaugeTasks::add($pdo, self::GAUGE, $what, $why, 'The system: the daily audit\'s corrections tally (item 9, #612): ' . $type, self::BY, 0);
        if ($id <= 0) return 0;
        try { GaugeTasks::edit($pdo, $id, ['goal' => 'The system learns from corrections (item 9, #612): ' . $label . ' stops recurring.',
            'done_when' => 'A check or rule in code or rules.json stops this error, named on this ticket with its test; a correction of this type after it is done reopens this ticket.'], self::BY); } catch (Throwable $x) { error_log('corrections ticket #' . $id . ': ' . $x->getMessage()); }
        try { GaugeTasks::adrAttach($pdo, $id, '0182', self::BY); } catch (Throwable $x) {}
        try { require_once __DIR__ . '/QueueDispatch.php'; require_once __DIR__ . '/TeamRoster.php'; if (in_array($lane, TeamRoster::LANES, true)) QueueDispatch::setLane($pdo, $id, $lane, self::BY); } catch (Throwable $x) { error_log('corrections lane #' . $id . ': ' . $x->getMessage()); }
        $pdo->prepare('INSERT INTO correction_patterns (etype, task_id, opened_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE task_id = VALUES(task_id)')->execute([$type, $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' opened by the daily audit: ' . $type . ' corrected ' . $total . ' times', self::BY, mb_substr($why, 0, 300));
        return $id;
    }

    /** Its ticket is done and a correction of the type came after: back to Planning (item 9 (5)). A withdrawal is a person's call and stands. */
    private static function reopenIfReturned(PDO $pdo, string $type, array $p): string
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $t = (int) $p['task_id'] > 0 ? GaugeTasks::task($pdo, (int) $p['task_id']) : null;
        if (!$t || $t['cleared_at'] === null || $t['undone_at'] !== null) return '';
        $st = $pdo->prepare('SELECT id, task_id, at FROM control_ticket_sessions WHERE etype = ? AND at > ? ORDER BY id LIMIT 1'); $st->execute([$type, (string) $t['cleared_at']]);
        $c = $st->fetch(PDO::FETCH_ASSOC); if (!$c) return '';
        $id = (int) $t['id'];
        $how = 'Reopened by the daily audit: ' . $type . ' was corrected again on #' . (int) $c['task_id'] . ' (' . $c['at'] . ' UTC) after this was done (' . mb_strimwidth((string) $t['done_how'], 0, 80, '…') . ')';
        // back to Planning; the PM's dispatch then reads its gate at once, as for any ticket (R38)
        $up = $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = NULL, done_how = '', stage = 'planning', stage_at = UTC_TIMESTAMP() WHERE id = ? AND cleared_at IS NOT NULL AND undone_at IS NULL");
        $up->execute([$id]); if ($up->rowCount() < 1) return '';
        $pdo->prepare('UPDATE correction_patterns SET reopened = reopened + 1, last_reopen_at = UTC_TIMESTAMP() WHERE etype = ?')->execute([$type]);
        require_once __DIR__ . '/ControlLog.php';
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' ' . lcfirst($how), self::BY);
        try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::dispatch($pdo, $id, QueueDispatch::pm($pdo)); } catch (Throwable $x) { error_log('corrections reopen #' . $id . ': ' . $x->getMessage()); }
        return '#' . $id . ' ' . $type;
    }

    /** Records of the last day that read as corrections but carry no type (the PM types them; the audit's day is its unit). */
    private static function untypedCount(PDO $pdo): int
    {
        try { return (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE etype = '' AND at >= UTC_TIMESTAMP() - INTERVAL 1 DAY AND " . self::LOOKS)->fetchColumn(); } catch (Throwable $x) { return 0; }
    }

    // ---- the PM's status report (item 9 (6)) -----------------------------------------------------------------------------

    /** The gauge for GaugeTasks::report: by type and by role or step, with the trend, the logic each points to, and what's untyped. */
    public static function report(PDO $pdo): array
    {
        try {
            self::ensure($pdo);
            $days = array_map('strval', $pdo->query('SELECT DISTINCT day FROM correction_tallies ORDER BY day DESC LIMIT 2')->fetchAll(PDO::FETCH_COLUMN));
            $dayN = function (string $day) use ($pdo): array { $o = []; if ($day === '') return $o;
                $st = $pdo->prepare('SELECT etype, SUM(n_total) n FROM correction_tallies WHERE day = ? GROUP BY etype'); $st->execute([$day]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string) $r['etype']] = (int) $r['n']; return $o; };
            $last = $dayN($days[0] ?? ''); $prev = $dayN($days[1] ?? '');
            $types = []; $byStep = [];
            foreach (self::tally($pdo) as $type => $bys) {
                $total = 0; $by = [];
                foreach ($bys as $b => [$c]) { $total += $c; $k = $b !== '' ? $b : (self::TYPES[$type][1] ?? ''); $by[$k] = ($by[$k] ?? 0) + $c; $byStep[$k] = ($byStep[$k] ?? 0) + $c; }
                $was = $prev[$type] ?? null; $now = $last[$type] ?? $total;
                $p = self::pattern($pdo, $type); $tk = $p && (int) $p['task_id'] > 0 ? self::ticketState($pdo, (int) $p['task_id']) : null;
                $types[] = ['type' => $type, 'label' => self::TYPES[$type][0] ?? $type, 'step' => self::TYPES[$type][1] ?? '', 'role' => self::TYPES[$type][2] ?? '',
                    'total' => $total, 'new_since_last_audit' => $was === null ? $now : max(0, $now - $was), 'trend' => $was === null ? 'new' : ($now > $was ? 'up' : 'same'),
                    'by' => $by, 'logic' => self::TYPES[$type][3] ?? '', 'ticket' => $tk, 'reopened' => $p ? (int) $p['reopened'] : 0];
            }
            usort($types, fn ($a, $b) => [$b['total'], $a['type']] <=> [$a['total'], $b['type']]);
            arsort($byStep);
            $since = "at >= UTC_TIMESTAMP() - INTERVAL 1 DAY";
            $returned = array_map(fn ($r) => ['ticket' => (int) $r['task_id'], 'type' => (string) $r['etype'], 'why' => mb_strimwidth((string) $r['body'], 0, 200, '…')],
                $pdo->query("SELECT task_id, etype, body FROM control_ticket_sessions WHERE kind = 'decision' AND body LIKE 'Draft review: returned%' AND $since ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC));
            $checks = array_map(fn ($r) => ['ticket' => (int) $r['task_id'], 'type' => (string) $r['etype'], 'why' => mb_strimwidth((string) $r['body'], 0, 200, '…')],
                $pdo->query("SELECT task_id, etype, body FROM control_ticket_sessions WHERE kind = 'decision' AND body LIKE 'Draft check: %' AND body NOT LIKE 'Draft check: pass%' AND $since ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC));
            $untyped = array_map(fn ($r) => ['record' => (int) $r['id'], 'ticket' => (int) $r['task_id'], 'kind' => (string) $r['kind'], 'words' => mb_strimwidth((string) $r['body'], 0, 120, '…')],
                $pdo->query("SELECT id, task_id, kind, body FROM control_ticket_sessions WHERE etype = '' AND " . self::LOOKS . " AND $since ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC));
            $ran = ''; try { $ran = (string) ($pdo->query("SELECT started_at FROM " . Database::t('job_runs') . " WHERE job = 'team_audit_tick' ORDER BY id DESC LIMIT 1")->fetchColumn() ?: ''); } catch (Throwable $x) {}
            return ['audit_last_run' => $ran, 'audit_days' => $days, 'repeat_opens_ticket' => self::REPEAT,
                'types' => $types, 'by_role_or_step' => $byStep, 'drafts_returned_last_day' => $returned, 'checks_refused_last_day' => $checks,
                'untyped' => ['count' => self::untypedCount($pdo), 'last_day' => $untyped],
                'proposals' => array_values(array_map(fn ($t) => $t['type'] . ' (' . $t['total'] . '): ' . $t['logic'] . ($t['ticket'] ? ' · #' . $t['ticket']['id'] . ' ' . $t['ticket']['state'] : ' · no ticket yet'),
                    array_filter($types, fn ($t) => $t['total'] >= self::REPEAT)))];
        } catch (Throwable $x) { return ['error' => mb_substr($x->getMessage(), 0, 160)]; }
    }

    private static function ticketState(PDO $pdo, int $id): ?array
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $t = GaugeTasks::task($pdo, $id); if (!$t) return null;
        $state = $t['undone_at'] !== null ? 'withdrawn' : ($t['cleared_at'] !== null ? 'done' : (string) ($t['stage'] ?? 'open'));
        return ['id' => $id, 'state' => $state, 'url' => self::DEV . $id];
    }
}
