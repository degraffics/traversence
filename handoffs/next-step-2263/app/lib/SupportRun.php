<?php
// app/lib/SupportRun.php — every support task is run by its agent on the event that creates it (support step 5, r5f, #2263; Jason, 2026-12-18:
// "expecting me to manually do a task is a complete failure"; R0: agents support the platform, code does the routine work).
// TeamRunner::route() picks the runner: code settles what it can (the evidence is the values and the rule); a session task goes out as a
// 'support-task' call (.github/workflows/support-task.yml) and returns through releases/support-moves.json (fromGit), refused without evidence;
// a role with no runner says so (No-go ... Next ...) and the runner is a ticket opened through intake. Nothing falls back to a person ticking a box.
declare(strict_types=1);

final class SupportRun
{
    public const MOVES_FILE = 'releases/support-moves.json';
    /** Actions a session runs (a plan, the build, the verify); 'diagnose' is code's when the ticket's own fields settle it. */
    public const SESSION_ACTIONS = ['plan', 'build', 'verify', 'diagnose', 'task', 'decide'];   // decide: a hand-off's owner rules on a stopped task (Jason, 2026-12-23: no dead ends)
    /** Hours a runner ticket is given (words only, shown on the No-go line). */
    public const NEXT_TIME = '24 hours';
    /**
     * #2263 Release A2 (decisions/0184 §5's note of 2026-12-23): a task's true state. Queued (with its reason: made, sent and not yet started,
     * waiting for an event, paused), Running (only once the run's start is confirmed: the session's own first step, support_move.py started; the
     * Batch API's accepted job), Done, No-go (stopped: a No-go or a timeout runs again once at most, then ONE question to a named owner, no new
     * task), Withdrawn. Rows written before A2 (Open, Working, Blocked) are moved once by SupportQueue::ensureTaskColumns.
     */
    public const RETRIES = 1;
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
    /** #2263 (ticket 2's stall): tests stand in for GitHub's workflow state: fn (string $file): ?string ('active', 'disabled_manually', null unknown). */
    public static $runnerState = null;
    /** The workflows a support dispatch starts: a task's session and a ticket's Verify by code. */
    public const TASK_RUNNER = 'support-task.yml';
    public const VERIFY_RUNNER = 'support-live-read.yml';

    /**
     * #2263 (2026-12-24, ticket 2's stall): '' when $file would start a run; else why not. GitHub answers 204 to a dispatch whatever the workflow's
     * state, so a call sent while support-task.yml was disabled (call st-181, 33 seconds before it was enabled) was taken and never ran. Unknown
     * state (no token, staging, a test with a sender and no state) sends as before.
     */
    public static function runnerOff(string $file): string
    {
        if (self::$runnerState !== null) $st = (self::$runnerState)($file);
        elseif (self::$sender !== null) $st = null;
        else { require_once __DIR__ . '/AuditClock.php'; $st = method_exists('AuditClock', 'workflowState') ? AuditClock::workflowState($file) : null; }
        return ($st === null || $st === 'active') ? '' : $file . ' is ' . str_replace('_', ' ', (string) $st) . ' on GitHub, so a dispatch would start no run';
    }

    private static function now(): string { return gmdate('Y-m-d H:i:s'); }

    /**
     * Jason, 2026-12-23 ~15:40 UTC: "We need all task activity to stop, so pause them." While app/data/support-paused.json is there no
     * support task is run (no session, Batch or build job is started), the sweep, the lost-call retries and the watchdog do nothing, and no
     * question is asked; results already sent are still applied, and new tasks wait Queued. Resume: a release that removes the file; the
     * clock's next sweep then runs every Queued task. Its reason shows on the ticket page's tasks as Queued with the pause's reason (agentLine).
     */
    public static function paused(int $ticket = 0): string
    {
        $d = self::pause();
        if ($d === null || ($ticket > 0 && in_array($ticket, $d['allow'], true))) return '';
        return 'paused: ' . mb_substr(trim((string) ($d['why'] ?? 'the support queue is paused')), 0, 200) . ($d['allow'] ? ' (only ticket ' . implode(', ', array_map(fn ($i) => '#' . $i, $d['allow'])) . ' runs)' : '');
    }

    /**
     * Jason, 2026-12-24 (#2263 move 20668): "try and unpause only one ticket to see it the system fixes it". The pause file's "allow": [ticket ids]
     * lets only those tickets' tasks run (the sweep, retries, lost calls and the watchdog included); every other ticket stays paused. Null when
     * there is no pause; else the file with 'allow' as a list of ticket ids.
     */
    public static function pause(): ?array
    {
        $f = dirname(__DIR__) . '/data/support-paused.json';
        if (!is_file($f)) return null;
        $d = json_decode((string) file_get_contents($f), true); $d = is_array($d) ? $d : [];
        $d['allow'] = array_values(array_unique(array_filter(array_map('intval', (array) ($d['allow'] ?? [])), fn ($i) => $i > 0)));
        return $d;
    }

    /** The SQL that keeps a sweep to the tickets allowed to run: '' with no pause, the allow list's ids while paused (none: nothing runs). $col: the ticket id column. */
    public static function pauseSql(string $col): string
    {
        $d = self::pause();
        if ($d === null) return '';
        return $d['allow'] ? ' AND ' . $col . ' IN (' . implode(',', $d['allow']) . ')' : ' AND 1 = 0';
    }
    private static function one(string $s): string { return trim((string) preg_replace('/\s+/', ' ', $s)); }

    public static function task(PDO $pdo, int $taskId): ?array
    {
        SupportQueue::ensure($pdo);
        $q = $pdo->prepare('SELECT * FROM support_tasks WHERE id = ?'); $q->execute([$taskId]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Code settles "Confirm category and area" when both are in their lists and nothing needs mapping. Returns the evidence, or '' when it can't. */
    public static function runCode(PDO $pdo, array $task, array $ticket): string
    {
        if ((string) $task['action'] !== 'diagnose' || (stripos((string) $task['task'], 'needs mapping') !== false && (int) ($ticket['legacy_task_id'] ?? 0) < 1) || stripos((string) $task['task'], 'confirm category') !== 0) return '';   // r5h: an imported ticket's flagged values were set by rule and stay provisional on the thread (the Project Manager changes them with the pencil); only a new ticket with flags goes to a session   // r5t: only this task is settled by these two checks; the others are not
        $cat = (string) $ticket['category']; $area = (string) $ticket['area'];
        if (!in_array($cat, SupportQueue::CATEGORIES, true) || !in_array($area, SupportQueue::areas(), true)) return '';
        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND kind IN ('import','intake') ORDER BY id LIMIT 1"); $q->execute([(int) $ticket['id']]);
        $first = (string) $q->fetchColumn();
        $rule = preg_match('/Mapped by rule: ([^\n]+)/', $first, $m) ? mb_substr(trim($m[1]), 0, 300) : 'the values were set when the ticket was opened';
        $prov = stripos((string) $task['task'], 'needs mapping') !== false ? ' Provisional, kept as mapped by that rule: ' . trim((string) preg_replace('/^.*needs mapping:\s*([^)]*)\).*$/i', '$1', (string) $task['task'])) . ' (edit them on the ticket if wrong).' : '';
        return 'Checked by code: category ' . $cat . ' is one of the ' . count(SupportQueue::CATEGORIES) . ' categories; area ' . $area . ' is a manifest section; ' . ($prov === '' ? 'no field needs mapping.' : 'both are in their lists.') . ' Rule: ' . rtrim($rule, '.') . '.' . $prov;
    }

    /** The event: a task was created. Returns what happened in words. Never throws: a failure becomes a No-go (the stop rule: once more, then one question). */
    public static function onTask(PDO $pdo, int $taskId, string $tz = ''): string
    {
        $t = self::task($pdo, $taskId);
        if (!$t) return 'no such task';
        if ((string) $t['status'] !== 'Queued') return 'already ' . $t['status'];
        if (($pz = self::paused((int) $t['ticket_id'])) !== '') { $pdo->prepare("UPDATE support_tasks SET next_step = ? WHERE id = ? AND status = 'Queued'")->execute([mb_substr('Queued: the support queue is ' . $pz, 0, 400), $taskId]); return $pz; }
        $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']);
        if (!$ticket) return 'no ticket';
        try {
            require_once __DIR__ . '/TeamRunner.php';
            $action = (string) $t['action'];
            $evidence = self::runCode($pdo, $t, $ticket);
            if ($evidence === '' && $action === 'diagnose' && preg_match('/^ADR (check|and duplicate check)/i', (string) $t['task'])) {   // r5t: the Diagnostic is code's (R0): its two lines are the evidence, a No-go is the owner's to decide
                $d = SupportQueue::diagnose($pdo, (int) $ticket['id'], 'the system (' . $t['agent'] . ')', $tz);
                if (!$d['go']) return self::block($pdo, $t, $ticket, 'the Diagnostic gave No-go: ' . mb_substr($d['adr'] . ' ' . $d['dup'], 0, 220), 'the Project Manager reads its two lines on the thread and closes it as already set, merges it, or runs it again, the Project Manager, ' . self::NEXT_TIME, $tz);
                $evidence = 'Checked by code (the Diagnostic): ' . $d['adr'] . ' ' . $d['dup'];
            }
            if ($evidence === '' && $action === 'reply' && SupportQueue::hasDeliveredReply($pdo, (int) $ticket['id'])) $evidence = 'Checked by code: a reply to the requester is on the thread and was delivered (their Pulse read back; the email sent or a stated hold).';   // r5t
            $route = TeamRunner::route('', $evidence !== '', 'support-task');
            if ($route === 'code') {
                self::ran($pdo, $ticket);
                $r = self::applyActions($pdo, (int) $ticket['id'], [['type' => 'task_done', 'task_id' => $taskId, 'evidence' => $evidence]], 'the system (' . $t['agent'] . ')', 'code', $tz);   // the one applier (#2263 Release A)
                if (!$r[0]['ok']) throw new RuntimeException($r[0]['line']);
                return 'done by code';
            }
            // code settles what it can; the rest of these go to a session (TeamRunner::route's batch rung has no support-task lane)
            if ($action === 'build') return self::toBuildJob($pdo, $t, $ticket, $tz);   // Jason, 2026-12-23: a 20-turn session can't build; the site's release job can
            if ($route !== 'code' && in_array($action, self::SESSION_ACTIONS, true)) return self::toSession($pdo, $t, $ticket, $tz);
            if ($action === 'release') return self::waiting($pdo, $t, $ticket, 'the release\'s byte-checked Live event (send.py, land.py)', $tz);
            if ($action === 'reply') return self::block($pdo, $t, $ticket, 'no reply text is written yet', 'the Customer Support Specialists draft it on the ticket, ' . $t['agent'] . ', ' . self::NEXT_TIME, $tz);
            return self::noRunner($pdo, $t, $ticket, $tz);
        } catch (Throwable $x) {
            try { return self::block($pdo, $t, $ticket, 'the run stopped: ' . mb_substr($x->getMessage(), 0, 160), 'the Project Manager reads the ticket thread, the Project Manager, ' . self::NEXT_TIME, $tz); }
            catch (Throwable $y) { error_log('support run: ' . $y->getMessage()); return 'failed'; }
        }
    }

    /** The first task's runner has run: an import's clock starts (0184 §2, 0183 §4.5). */
    private static function ran(PDO $pdo, array $ticket): void
    {
        if ((int) $ticket['capacity_wait'] === 1) {
            $pdo->prepare('UPDATE support_tickets SET capacity_wait = 0 WHERE id = ?')->execute([(int) $ticket['id']]);
            SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'A runner has run on this ticket: its time allowed starts now.');
        }
    }

    private static function toSession(PDO $pdo, array $t, array $ticket, string $tz): string
    {
        $call = 'st-' . (int) $t['id'] . '-' . gmdate('ymdHis');
        $pk = self::packet($pdo, $t);   // #2263 Release A: the runner gets the whole packet; a missing input refuses the start, never a blind run
        if (!$pk['ok']) return self::block($pdo, $t, $ticket, 'the start was refused: its packet lacks ' . implode('; ', $pk['missing']), 'the Project Manager supplies it on the ticket (a set_field or a task), the Project Manager, ' . self::NEXT_TIME, $tz);
        $brief = 'You are the ' . $t['agent'] . ' on support ticket ' . $ticket['ticket_no'] . ' (' . $ticket['subject'] . '). Task #' . (int) $t['id'] . ': ' . $t['task'] . ' (action ' . $t['action'] . '). '
            . 'Act exactly as that role (R0). Your packet is support-packet.json in the working folder (the ticket\'s request, current Done-when, tier, priority, its full thread, rulings and earlier results; the step\'s inputs, output, size, time allowed and completion test; the files it names and the tools): read it first, and only it and the files it names. '
            . self::returnWords((int) $t['id'], (int) $ticket['id'], $call)
            . (str_starts_with((string) $t['next_step'], 'after ') ? ' ' . mb_substr((string) $t['next_step'], 0, 1500) : '');
        $payload = ['ticket' => (int) $ticket['id'], 'task' => (int) $t['id'], 'kind' => 'support-task', 'call' => $call, 'as' => (string) $t['agent'], 'brief' => $brief, 'max_turns' => (int) (self::STEPS[(string) $t['action']][1] ?? 20) ?: 20, 'minutes' => (int) (self::STEPS[(string) $t['action']][2] ?? 20) ?: 20, 'packet' => self::packetJson($pk)];
        // Jason, 2026-12-19: while the Claude plan is out (UsageMeter::planOut, releases/plan-pool.json), the task goes by the site's Batch lane on the
        // API credit instead, never a key in GitHub; its answer is applied by onBatchAnswer. A task that needs a session's tools waits for the plan.
        $out = null; try { require_once __DIR__ . '/UsageMeter.php'; $out = UsageMeter::planOut($pdo); } catch (Throwable $x) { $out = null; }
        if ($out !== null) return self::toBatch($pdo, $t, $ticket, $call, $tz);
        if (($off = self::runnerOff(self::TASK_RUNNER)) !== '') {   // #2263: never a call no run takes; the sweep sends it once the workflow is active (no try spent)
            $ns = mb_substr('Queued: not sent: ' . $off . '; it is sent once the workflow is active (the sweep sends it)', 0, 400);
            if ((string) $t['next_step'] !== $ns) {
                $pdo->prepare("UPDATE support_tasks SET call_id = '', next_step = ? WHERE id = ?")->execute([$ns, (int) $t['id']]);
                SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Queued: ' . $t['task'] . ' is not sent to ' . $t['agent'] . '\'s session: ' . $off . '. It is sent once the workflow is active.', '', '', $tz);
            }
            return 'not sent: ' . $off;
        }
        if (self::$sender !== null) $why = (string) (self::$sender)('support-task', $payload);
        else { require_once __DIR__ . '/AuditClock.php'; $why = (string) AuditClock::askGitHub('support-task', $payload); }
        if ($why !== '') return self::block($pdo, $t, $ticket, 'the call to ' . $t['agent'] . '\'s session did not start (' . mb_substr($why, 0, 120) . ')', 'the Project Manager starts it again, the Project Manager, ' . self::NEXT_TIME, $tz);
        // #2263 A2: GitHub's 204 says the call was taken, not that a run started (19 Dec: runs that never started sat "Working"). The task stays
        // Queued with its call until the run's own first step confirms it (support_move.py started → onStarted): only then is it Running.
        $pdo->prepare("UPDATE support_tasks SET call_id = ?, next_step = ? WHERE id = ?")->execute([$call, mb_substr(self::SENT . ' (call ' . $call . '): Running once the run confirms its start', 0, 400), (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Queued: ' . $t['task'] . ' sent to ' . $t['agent'] . '\'s session (call ' . $call . '); it shows Running once the run confirms its start.', '', '', $tz);
        return 'sent ' . $call;
    }

    /** The words a sent task's reason starts with while its run's start is not confirmed. */
    public const SENT = 'Queued: sent to its session';

    /**
     * The run confirmed its start (support-task.yml's first step: support_move.py started, {task, ticket, call, run}): the task is Running.
     * Only the call the task holds starts it (an older call's start is refused). Returns words; throws when it does not apply.
     */
    public static function onStarted(PDO $pdo, array $m, string $who): string
    {
        $tid = (int) ($m['task'] ?? 0); $t = self::task($pdo, $tid); if (!$t) throw new RuntimeException('no such task #' . $tid);
        if ((int) ($m['ticket'] ?? 0) > 0 && (int) $m['ticket'] !== (int) $t['ticket_id']) throw new RuntimeException('task #' . $tid . ' is not on ticket ' . (int) $m['ticket']);
        $call = self::one((string) ($m['call'] ?? '')); if ($call === '') throw new RuntimeException('a start names its call');
        if ((string) $t['status'] === 'Running' && (string) $t['call_id'] === $call) return 'task #' . $tid . ' is already Running (call ' . $call . ')';
        if ((string) $t['status'] !== 'Queued' || (string) $t['call_id'] !== $call) throw new RuntimeException('task #' . $tid . ' is ' . $t['status'] . ' on call ' . ((string) $t['call_id'] !== '' ? $t['call_id'] : '(none)') . ', not waiting for call ' . $call . ' to start');
        $run = self::one((string) ($m['run'] ?? ''));
        $pdo->prepare("UPDATE support_tasks SET status = 'Running', next_step = ? WHERE id = ? AND status = 'Queued'")->execute([mb_substr('Running: its session started (call ' . $call . ($run !== '' ? ', run ' . $run : '') . ')', 0, 400), $tid]);
        $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']);
        SupportQueue::line($pdo, (int) $t['ticket_id'], 'action', $who !== '' ? $who : 'the system', 'Running: ' . $t['task'] . ' (' . $t['agent'] . ', call ' . $call . ($run !== '' ? ', run ' . $run : '') . '): its start is confirmed.');
        if ($ticket) { self::ran($pdo, $ticket); SupportQueue::derive($pdo, (int) $ticket['id'], 'the system'); }   // r5t: a task under way picks an Incoming ticket up
        return 'task #' . $tid . ' Running (call ' . $call . ')';
    }

    /** The Batch lane's answer format: the first line says DONE or CANNOT. */
    public const BATCH_ASK = "Answer in this form. First line: DONE: <the evidence: what you checked and what it showed> — or CANNOT: <why, in one line> when the task needs something you don't have (running code, reading the live site, files not given). Optionally a line ACTIONS: <a JSON list of typed actions: set_field (done_when or tier, with a cite), ruling, task_add, task_withdraw, task_done, move, reply, release>, each applied or refused on the ticket's thread. Then your work for the task (a diagnosis, an evaluation, a reply, a plan). Never claim a check you did not do.";

    /** The plan is out: the task as one Batch job on the API credit (BatchRun::submitSupportTask), the ticket's request and latest thread lines given in full. */
    private static function toBatch(PDO $pdo, array $t, array $ticket, string $call, string $tz): string
    {
        $pk = self::packet($pdo, $t);   // #2263 Release A: the Batch job gets the same packet as a session
        if (!$pk['ok']) return self::block($pdo, $t, $ticket, 'the start was refused: its packet lacks ' . implode('; ', $pk['missing']), 'the Project Manager supplies it on the ticket (a set_field or a task), the Project Manager, ' . self::NEXT_TIME, $tz);
        $prompt = 'You are the ' . $t['agent'] . ' on support ticket ' . $ticket['ticket_no'] . ': ' . $ticket['subject'] . ".\nTask #" . (int) $t['id'] . ': ' . $t['task'] . ' (action ' . $t['action'] . ").\n\n"
            . mb_substr(self::packetText($pk), 0, self::PACKET_MAX) . "\n\n" . self::BATCH_ASK;
        $job = ['id' => $call, 'ticket' => self::BATCH_TICKET, 'model' => 'claude-sonnet-5-5', 'max_tokens' => 6000, 'expect_tokens' => 2500,
            'system' => 'You act as one role of Traversence\'s support queue (decisions/0184), exactly as that role, with only the words given. Act exactly as that role (R0).', 'prompt' => $prompt];
        require_once __DIR__ . '/BatchRun.php';
        $why = BatchRun::submitSupportTask($pdo, self::BATCH_TICKET, $call, $job, 0.25);
        if ($why !== '') return self::block($pdo, $t, $ticket, 'the plan is out and the Batch lane did not take it (' . mb_substr($why, 0, 120) . ')', 'it starts again when the plan answers or the Batch lane takes it, the Project Manager, ' . self::NEXT_TIME, $tz);
        // #2263 A2: the Batch API accepted the job (send() returned no refusal): a batch is in progress from its creation, so this is its confirmed start
        $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, next_step = 'Running: by the Batch lane (the plan is out)' WHERE id = ?")->execute([$call, (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Running by the Batch lane while the plan is out: ' . $t['task'] . ' (' . $t['agent'] . ', call ' . $call . ').', '', '', $tz);
        self::ran($pdo, $ticket);
        SupportQueue::derive($pdo, (int) $ticket['id'], 'the system', $tz);
        return 'by batch ' . $call;
    }

    /** The Work ticket the Batch ledger records support-task batches on (the support queue's build ticket, #2263). */
    public const BATCH_TICKET = 2263;

    /** A Batch answer for a support task (BatchRun::finish, name site:stask-<call>): DONE marks the task done with its evidence; anything else blocks it with why. Never throws. */
    public static function onBatchAnswer(PDO $pdo, string $call, string $text): string
    {
        try {
            if (!class_exists('SupportQueue')) require_once __DIR__ . '/SupportQueue.php';
            if (!class_exists('BatchRun')) require_once __DIR__ . '/BatchRun.php';
            SupportQueue::ensure($pdo);
            $q = $pdo->prepare("SELECT * FROM support_tasks WHERE call_id = ? AND status = 'Running' ORDER BY id DESC LIMIT 1"); $q->execute([$call]);
            $t = $q->fetch(PDO::FETCH_ASSOC);
            if (!$t) return 'Batch answer ' . $call . ': no Running task holds this call (already done or taken back).';
            $ticket = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ?'); $ticket->execute([(int) $t['ticket_id']]); $tk = $ticket->fetch(PDO::FETCH_ASSOC) ?: ['id' => (int) $t['ticket_id'], 'ticket_no' => '#' . (int) $t['ticket_id']];
            $first = trim((string) strtok(ltrim($text), "\n"));
            $who = 'Batch (' . mb_substr((string) $t['agent'], 0, 60) . ', ' . $call . ')';
            if (preg_match('/^\**ACTIONS\**:\s*(\[.*\])\s*$/mu', $text, $am)) {   // #2263 Release A: its typed actions through the one applier
                $acts = json_decode($am[1], true);
                if (is_array($acts)) self::applyActions($pdo, (int) $t['ticket_id'], array_values(array_filter($acts, fn ($a) => is_array($a) && !(($a['type'] ?? '') === 'task_done' && (int) ($a['task_id'] ?? 0) === (int) $t['id']))), $who, 'batch');
                else SupportQueue::line($pdo, (int) $t['ticket_id'], 'action', $who, 'Refused (batch, ' . $who . '): its ACTIONS line is not a JSON list.');
            }
            if (preg_match('/^\**DONE\**:\s*(.{10,})$/u', $first, $m)) {
                $r = self::applyActions($pdo, (int) $t['ticket_id'], [['type' => 'task_done', 'task_id' => (int) $t['id'], 'evidence' => mb_substr(trim($m[1]) . ' — the answer: research/ai-results/' . preg_replace('/[^A-Za-z0-9._-]/', '-', BatchRun::STASK . $call) . '/', 0, 2000)]], $who, 'batch');   // the one applier (afterDone runs in it)
                if (!$r[0]['ok']) throw new RuntimeException($r[0]['line']);
                return 'Batch answer ' . $call . ': task #' . (int) $t['id'] . ' Done.';
            }
            $why = preg_match('/^\**CANNOT\**:\s*(.+)$/u', $first, $m) ? trim($m[1]) : 'the answer did not start with DONE or CANNOT';
            self::block($pdo, $t, $tk, 'the Batch lane could not do it: ' . mb_substr($why, 0, 200), 'it waits for the plan (a session\'s tools), the Project Manager, ' . self::NEXT_TIME, '');
            return 'Batch answer ' . $call . ': task #' . (int) $t['id'] . ' blocked: ' . $why;
        } catch (Throwable $x) {
            self::batchFailed($x->getMessage());
            return 'Batch answer ' . $call . ' was not applied: ' . $x->getMessage();
        }
    }

    /** A Batch answer that could not be applied is a ticket event (FAILURE-IS-A-TICKET). */
    private static function batchFailed(string $why): void
    {
        try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'support-batch-' . gmdate('Ymd'), 'what' => 'A support task\'s Batch answer was not applied', 'detail' => mb_substr($why, 0, 300) . '. Next: read the answer in research/ai-results/ and record the task by hand.', 'component' => 'support-queue']); }
        catch (Throwable $x) { self::$lastError = $x->getMessage(); }
    }
    public static string $lastError = '';

    private static function waiting(PDO $pdo, array $t, array $ticket, string $for, string $tz): string
    {
        $pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = ? WHERE id = ?")->execute([mb_substr('waiting for ' . $for, 0, 400), (int) $t['id']]);   // #2263 A2: nothing runs for it: Queued, with what it waits for
        self::ran($pdo, $ticket);
        SupportQueue::derive($pdo, (int) $ticket['id'], 'the system', $tz);
        return 'waiting';
    }

    /**
     * THE STOP RULE (#2263 A2; decisions/0184 §5's note of 2026-12-23): a No-go or a timeout runs the task again once at most (RETRIES), then
     * stops it with ONE question to a named owner through the one applier; no new task, no re-handing. Returns words. Never throws.
     */
    private static function block(PDO $pdo, array $t, array $ticket, string $why, string $next, string $tz): string
    {
        $now = self::task($pdo, (int) $t['id']) ?: $t; $tries = (int) ($now['tries'] ?? 0);
        $line = 'No-go: ' . $why;
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', mb_substr($line, 0, 400) . ' (task #' . (int) $t['id'] . ': ' . $t['task'] . ')', '', '', $tz);
        if ($tries < self::RETRIES && (string) $ticket['status'] !== 'Closed') {
            $pdo->prepare("UPDATE support_tasks SET status = 'Queued', tries = tries + 1, call_id = '', next_step = ? WHERE id = ?")->execute([mb_substr('Queued: retry ' . ($tries + 1) . ' of ' . self::RETRIES . ' after ' . $line, 0, 400), (int) $t['id']]);
            SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Retry ' . ($tries + 1) . ' of ' . self::RETRIES . ': task #' . (int) $t['id'] . ' runs once more (' . mb_substr($line, 0, 300) . ').', '', '', $tz);
            if (self::paused((int) $ticket['id']) !== '' || $pdo->inTransaction()) return 'queued for its one retry (the clock\'s sweep runs it)';
            return 'retried: ' . self::onTask($pdo, (int) $t['id'], $tz);
        }
        return 'stopped; ' . self::handOff($pdo, $t, $ticket, $why . ($next !== '' ? ' (suggested: ' . $next . ')' : ''), $tz);
    }

    /** A role with no runner: the task says so, and the runner is a ticket opened through intake (Jason, move 20484: never a stand-in, never the Senior CEO). */
    public static function noRunnerLine(string $role, string $runnerTicket = ''): string
    {
        return 'No-go: no runner for ' . $role . ' · Next: ' . ($runnerTicket !== '' ? 'runner ticket ' . $runnerTicket : 'a runner ticket is opened through intake')
            . ', the Project Manager, ' . self::NEXT_TIME;
    }

    private static function noRunner(PDO $pdo, array $t, array $ticket, string $tz): string
    {
        $no = '';
        try {   // the runner ticket enters through the one door; the 'system' source (r5e) is used when its map has it
            require_once __DIR__ . '/SupportIntake.php';
            if (isset((SupportIntake::map()['sources'] ?? [])['system'])) {
                $r = SupportIntake::receive('system', ['id' => 'runner-' . $t['agent'] . '-' . $t['action'], 'what' => 'No runner for ' . $t['agent'] . ' (' . $t['action'] . ')',
                    'detail' => 'Task "' . $t['task'] . '" on ' . $ticket['ticket_no'] . ' has no runner. Build one.', 'component' => 'support-run'], $pdo);
                $no = (string) ($r['ticket_no'] ?? '');
            }
        } catch (Throwable $x) { error_log('support run no-runner ticket: ' . $x->getMessage()); }
        $line = self::noRunnerLine((string) $t['agent'], $no);
        if ($no === '') { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::noGo($pdo, 'no runner for ' . $t['agent'] . ' (' . $t['action'] . ')', 'open its runner ticket through intake (the system source, r5e)'); }
        // #2263 A2: a run again finds no runner either: straight to its one question (the stop rule's retry would change nothing)
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', mb_substr($line, 0, 400) . ' (task #' . (int) $t['id'] . ': ' . $t['task'] . ')', '', '', $tz);
        return 'no runner; ' . self::handOff($pdo, $t, $ticket, 'no runner for ' . $t['agent'] . ' (' . $t['action'] . ')' . ($no !== '' ? ', runner ticket ' . $no : ''), $tz);
    }

    /** A No-go task run again (the Run button: its owner's answer to its question). It gets the stop rule's one retry afresh. */
    public static function rerun(PDO $pdo, int $taskId, int $ticket, string $tz = ''): string
    {
        $t = self::task($pdo, $taskId);
        if (!$t || ($ticket > 0 && (int) $t['ticket_id'] !== $ticket)) throw new RuntimeException('No such task on this ticket.');
        if ((string) $t['status'] !== 'No-go') throw new RuntimeException('Only a task that stopped (No-go) is run again.');
        $pdo->prepare("UPDATE support_tasks SET status = 'Queued', tries = 0, next_step = '', call_id = '' WHERE id = ?")->execute([$taskId]);
        return 'Run: ' . self::onTask($pdo, $taskId, $tz) . '.';
    }

    /** Catch-up: tasks still Queued and not sent (made before their runner existed, or a retry queued in a transaction) are run now. */
    public static function sweep(PDO $pdo, int $limit = 50): int
    {
        if (self::paused() !== '' && !self::pause()['allow']) return 0;
        SupportQueue::ensure($pdo);
        $ids = $pdo->query("SELECT t.id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Queued' AND t.call_id = '' AND t.next_step NOT LIKE 'waiting for %' AND k.status <> 'Closed' AND k.merged_into IS NULL" . self::pauseSql('k.id') . " ORDER BY t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) self::onTask($pdo, (int) $id);
        return count($ids) + self::reclaim($pdo) + self::lostCalls($pdo) + self::watchdog($pdo);
    }

    /**
     * r5h: a Diagnosing task that stopped or never came back is run again by code, once, when code can settle it now (the catch-up for tickets made before r5t and r5h):
     * 'Confirm category and area' sitting on a session call that never started or never returned, and a Diagnostic that gave No-go on its first run (the ADR check is read again;
     * a second No-go stays for the Project Manager). Returns how many were run.
     */
    // ---- No dead ends (Jason, 2026-12-23: "every task requires a response and zero dead-end"), the stop rule (#2263 A2) -----------------------
    // A stopped task runs again once at most (block), then stops with ONE question to its named owner (handOff), applied through the one applier
    // as a 'question' action: the task is No-go with the question as its next step, the thread says it, and no task is made (the "Resolve task
    // #N: …" chains end; ones made before A2 still run their parent again when done). The owner's answer is the Run button (rerun) or a typed
    // action. If the question cannot be applied, an alarm is raised on the Control board. The watchdog finds a No-go that asks no question and a
    // wait past WAIT_HOURS. tools/support-step5-tests/no_dead_ends.php and stop_rule.php check every state's exit.

    /** The named owner of a stopped task's one question: the Project Manager owns each ticket from start to Closed (0184 §5's note). */
    public const HAND_OFF = ['Project Manager'];
    /** A task waiting on an event (a release's Live) is handed off after this many hours with nothing heard. */
    public const WAIT_HOURS = 24;
    /** The words a stopped task's next step carries while a resolving task made before A2 runs. */
    public const WAITING = 'waiting on its resolving task';

    /** The resolving tasks made for a task before A2 (their text starts "Resolve task #<id>:"), oldest first. None is made now. */
    public static function resolvers(PDO $pdo, int $taskId): array
    {
        $q = $pdo->prepare('SELECT * FROM support_tasks WHERE task LIKE ? ORDER BY id'); $q->execute(['Resolve task #' . $taskId . ':%']);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** The task a resolving task is for, or 0. */
    public static function parentOf(array $t): int { return preg_match('/^Resolve task #(\d+):/', (string) $t['task'], $m) ? (int) $m[1] : 0; }

    /** The one question a stopped task asks (its why goes with it as the No-go's reason). */
    public static function questionFor(array $t): string
    {
        return 'task #' . (int) $t['id'] . ' (' . mb_substr(self::one((string) $t['task']), 0, 120) . ', ' . mb_substr(self::one((string) ($t['agent'] ?? '')), 0, 60) . ') stopped: run it again with what it needs, change it, or withdraw it?';
    }

    /**
     * A stopped task asks ONE question to its named owner (HAND_OFF[0]), through the one applier: the task is No-go with the question, no task is
     * made. If the question cannot be applied, an alarm. Returns what happened, in words. Never throws.
     */
    public static function handOff(PDO $pdo, array $t, array $ticket, string $why, string $tz = ''): string
    {
        $owner = self::HAND_OFF[0];
        try {
            $r = self::applyActions($pdo, (int) $ticket['id'], [['type' => 'question', 'task_id' => (int) $t['id'], 'to' => $owner, 'question' => self::questionFor($t), 'reason' => $why]], 'the system', 'code', $tz);
            if ($r[0]['ok']) return 'one question to the ' . $owner;
            return self::alarm($pdo, $t, $ticket, $why . '; its question was refused: ' . $r[0]['line']);
        } catch (Throwable $x) { return self::alarm($pdo, $t, $ticket, $why . '; its question failed: ' . $x->getMessage()); }
    }

    /** A stuck task is also a ticket through the intake door (FAILURE-IS-A-TICKET), when the door has its system source. Never throws. */
    private static function ticketEvent(PDO $pdo, array $t, string $what): void
    {
        try { require_once __DIR__ . '/SupportIntake.php'; if (isset((SupportIntake::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', ['id' => 'stuck-task-' . (int) $t['id'], 'what' => 'A support task is stuck', 'detail' => $what . '. Next: open the ticket and decide the task (run it again, change it or replace it); the watchdog raises it again in ' . self::WAIT_HOURS . ' hours.', 'component' => 'support-queue'], $pdo); }
        catch (Throwable $x) { self::$lastError = $x->getMessage(); }
    }

    /** A stopped task whose question could not be applied: an alarm on the Control board (its Pulse case), the ticket's thread says so. The watchdog asks again in a day. */
    private static function alarm(PDO $pdo, array $t, array $ticket, string $why): string
    {
        $what = 'Task #' . (int) $t['id'] . ' on ' . $ticket['ticket_no'] . ' stopped and its question to the ' . self::HAND_OFF[0] . ' could not be asked: ' . mb_substr(self::one($why), 0, 200);
        try {
            if (is_file(__DIR__ . '/ControlAlarms.php')) { require_once __DIR__ . '/ControlAlarms.php'; ControlAlarms::raise($pdo, 'support:task:' . (int) $t['id'], 'support queue', 'high', 'process', 'A support task is stuck', $what, 'Open the ticket and decide the task: run it again, change it or replace it', $ticket['ticket_no'], [], true, true, 'support-queue'); self::ticketEvent($pdo, $t, $what); }
            $pdo->prepare("UPDATE support_tasks SET status = 'No-go', next_step = ? WHERE id = ?")->execute([mb_substr('Alarm raised ' . gmdate('Y-m-d H:i') . ': ' . $what, 0, 400), (int) $t['id']]);
            SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Alarm raised: ' . $what . '. The question is asked again in ' . self::WAIT_HOURS . ' hours.', '', '', '');
        } catch (Throwable $x) { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::noGo($pdo, $what, 'the session manager reads the Control log; ' . $x->getMessage()); }
        return 'alarm raised';
    }

    /** A resolving task made before A2 is done: the stopped task runs again with its answer (the event; the watchdog catches a missed one). Returns the tasks rerun. */
    public static function afterResolved(PDO $pdo, int $doneId): int
    {
        $r = self::task($pdo, $doneId); if (!$r || (string) $r['status'] !== 'Done') return 0;
        $p = self::parentOf($r); $t = $p > 0 ? self::task($pdo, $p) : null;
        if (!$t || (string) $t['status'] !== 'No-go' || strpos((string) $t['next_step'], self::WAITING) === false) return 0;
        $pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = ? WHERE id = ?")->execute([mb_substr('after task #' . $doneId . ' (' . $r['agent'] . '): ' . self::one((string) $r['evidence']), 0, 400), $p]);
        SupportQueue::line($pdo, (int) $t['ticket_id'], 'action', 'the system', 'Task #' . $p . ' runs again after its resolving task #' . $doneId . ' (' . $r['agent'] . ').', '', '', '');
        self::onTask($pdo, $p); return 1;
    }

    /** A "cannot" (support_move.py cannot) or a result's nogo from a runner: the stop rule (once more, then one question). */
    public static function onCannot(PDO $pdo, int $taskId, string $why, string $who): string
    {
        $t = self::task($pdo, $taskId); if (!$t) throw new RuntimeException('no such task #' . $taskId);
        if (!in_array((string) $t['status'], ['Running', 'Queued'], true)) return 'task #' . $taskId . ' is ' . $t['status'] . ': nothing to stop';
        $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if (!$ticket) throw new RuntimeException('no ticket for task #' . $taskId);
        return 'task #' . $taskId . ' ' . self::block($pdo, $t, $ticket, $who . ' could not do it: ' . mb_substr(self::one($why), 0, 200), 'its next owner rules on it', '');
    }

    /**
     * The watchdog (each clock run): every state with nothing running for it starts its exit. A No-go task that asks no question asks its one
     * question (one made before A2 waiting on its resolving task runs again when that is done); a task waiting on an event past WAIT_HOURS is a
     * timeout (the stop rule); an Escalated ticket whose question no task is asking gets the CEO's task to answer it. A No-go that has asked its
     * question waits for its owner: nothing re-hands it. Returns the exits started.
     */
    public static function watchdog(PDO $pdo, int $limit = 30): int
    {
        $n = self::nextSteps($pdo, $limit); $day = gmdate('Y-m-d H:i:s', time() - self::WAIT_HOURS * 3600);
        $rows = $pdo->query("SELECT t.* FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'No-go' AND t.next_step NOT LIKE '%Question to %' AND k.status <> 'Closed' AND k.merged_into IS NULL" . self::pauseSql('k.id') . " ORDER BY t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $t) {
            $rs = self::resolvers($pdo, (int) $t['id']); $last = $rs ? end($rs) : null;   // a chain made before A2: its resolving task's answer runs it again
            if ($last && in_array((string) $last['status'], ['Queued', 'Running'], true)) continue;
            if ($last && (string) $last['status'] === 'Done' && strpos((string) $t['next_step'], self::WAITING) !== false) { $n += self::afterResolved($pdo, (int) $last['id']); continue; }
            if (preg_match('/Alarm raised (\d{4}-\d{2}-\d{2} \d{2}:\d{2})/', (string) $t['next_step'], $am) && $am[1] . ':00' > $day) continue;   // an alarm's question is asked again after WAIT_HOURS
            $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if (!$ticket) continue;
            self::handOff($pdo, $t, $ticket, (string) $t['next_step'] ?: 'it stopped with no reason kept'); $n++;
        }
        $q = $pdo->prepare("SELECT t.* FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Queued' AND t.call_id = '' AND t.next_step LIKE 'waiting for %' AND k.status <> 'Closed' AND k.status_at < ?" . self::pauseSql('k.id') . " ORDER BY t.id LIMIT " . (int) $limit); $q->execute([$day]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if (!$ticket) continue;
            self::block($pdo, $t, $ticket, 'timed out: nothing was heard in ' . self::WAIT_HOURS . ' hours (' . self::one((string) $t['next_step']) . ')', '', ''); $n++;
        }
        foreach ($pdo->query("SELECT * FROM support_tickets WHERE status = 'Escalated' AND merged_into IS NULL LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_ASSOC) as $k) {
            if (!SupportQueue::questionOpen($pdo, $k)) continue;
            $o = $pdo->prepare("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = ? AND task LIKE 'Answer the escalation%' AND status IN ('Queued', 'Running', 'No-go')"); $o->execute([(int) $k['id']]);   // a No-go one has asked its own question
            if ((int) $o->fetchColumn() > 0) continue;
            // Jason, 2026-12-24 (#2263 move 20666): the role at its tier answers it (Tiers I-II the Project Manager, III-IV the CEO); only Tier V goes to Jason, as a Decision Brief through the CEO
            SupportQueue::addTask($pdo, (int) $k['id'], 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier ' . SupportQueue::TIERS[max(1, min(5, (int) $k['tier']))] . ((int) $k['tier'] >= 5 ? ': a Founder ruling, sent to Jason as a Decision Brief' : ': decided here, never sent to Jason') . '), record the answer, and the work goes on.', 'decide', self::answerer((int) $k['tier']), 'the system'); $n++;
        }
        return $n;
    }

    /** Who answers an escalation at $tier (its "Answer the escalation" task's agent): the Project Manager at Tiers I-II, the CEO above (SupportQueue::roleAt names them). */
    public static function answerer(int $tier): string { return $tier <= 2 ? 'Project Manager' : 'CEO'; }

    /** A done "Answer the escalation" task answers the ticket's question: the work goes on (higher_tier_acted). */
    public static function afterAnswered(PDO $pdo, int $doneId): void
    {
        $r = self::task($pdo, $doneId); if (!$r || stripos((string) $r['task'], 'Answer the escalation') !== 0 || (string) $r['status'] !== 'Done') return;
        $k = SupportQueue::ticket($pdo, (int) $r['ticket_id']); if (!$k || (string) $k['status'] !== 'Escalated') return;
        SupportQueue::apply($pdo, (int) $k['id'], 'higher_tier_acted', ['reason' => 'The CEO answered it (task #' . $doneId . '): ' . mb_substr(self::one((string) $r['evidence']), 0, 200)], 'the CEO');
    }

    /** After any task is done: its parent runs again, or its escalation is answered. */
    public static function afterDone(PDO $pdo, int $doneId): void
    {
        try { self::afterResolved($pdo, $doneId); self::afterAnswered($pdo, $doneId); self::afterRead($pdo, $doneId); }
        catch (Throwable $x) { self::batchFailed('after task #' . $doneId . ' was done: ' . $x->getMessage()); }
    }

    /**
     * A build task by the site's own builder (no session): one Batch release job (tools/batch/release_job.py's form) carrying the ticket, its
     * plans (the done tasks' evidence and any handoffs/ plan they name) and the live files they name. ReleaseJob sends the answer as a release;
     * a refusal hands the task off. The ledger ticket is the support ticket's Work ticket (releases name it; its Live finishes the release task).
     */
    private static function toBuildJob(PDO $pdo, array $t, array $ticket, string $tz): string
    {
        if ($pdo->inTransaction()) return 'open: the sweep sends its build job at the clock\'s next run (a caller\'s transaction is open)';
        $work = (int) ($ticket['legacy_task_id'] ?? 0) ?: self::BATCH_TICKET;
        $plans = []; $paths = [];
        $q = $pdo->prepare("SELECT task, evidence FROM support_tasks WHERE ticket_id = ? AND status = 'Done' ORDER BY id"); $q->execute([(int) $ticket['id']]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $ev = (string) $d['evidence']; $plans[] = '- ' . $d['task'] . ': ' . mb_substr($ev, 0, 1500);
            if (preg_match_all('#handoffs/[A-Za-z0-9._/-]+\.md#', $ev, $m)) foreach ($m[0] as $h) { require_once __DIR__ . '/DocsRepo.php'; $txt = DocsRepo::now($h); if ($txt !== null) { $plans[] = "\n--- " . $h . " ---\n" . mb_substr($txt, 0, 12000); if (preg_match_all('#\b(?:app|website|trvgo)/[A-Za-z0-9._/-]+\.(?:php|js|css|json|html)\b#', $txt, $pm)) $paths = array_merge($paths, $pm[0]); } }
            if (preg_match_all('#\b(?:app|website|trvgo)/[A-Za-z0-9._/-]+\.(?:php|js|css|json|html)\b#', $ev, $pm)) $paths = array_merge($paths, $pm[0]);
        }
        $root = dirname(__DIR__, 2); $files = ''; $total = 0;
        foreach (array_unique($paths) as $p) {
            $f = $root . '/' . $p; if (!is_file($f)) continue; $txt = (string) file_get_contents($f);
            if ($total + strlen($txt) > 150000) { $files .= "\n(" . $p . ' is not given: the job is at its size limit; say CANNOT if you need it.)'; continue; }
            $files .= "\n--- live " . $p . " ---\n" . $txt; $total += strlen($txt);
        }
        $call = 'rel-st' . (int) $t['id'] . '-' . gmdate('ymdHis');
        $prompt = 'Support ticket ' . $ticket['ticket_no'] . ': ' . $ticket['subject'] . "\nThe request:\n" . mb_substr((string) ($ticket['request'] ?? ''), 0, 6000)
            . "\n\nThis build task: " . $t['task'] . "\n" . (str_starts_with((string) $t['next_step'], 'after ') ? $t['next_step'] . "\n" : '')
            . "\nThe plans so far:\n" . implode("\n", $plans) . "\n\nThe live files the plans name:" . ($files !== '' ? $files : ' (none named)')
            . "\n\nBuild the release. release.json's ticket is " . $work . '. If the plans are not enough to build it whole and safe (a file you need is not given, or the change is too big for one answer), answer only one line: CANNOT: <why and what it needs>.';
        require_once __DIR__ . '/BatchRun.php';
        $job = ['id' => $call, 'ticket' => $work, 'model' => 'claude-sonnet-5-5', 'max_tokens' => 32000, 'expect_tokens' => 16000, 'system' => self::buildSystem(), 'prompt' => $prompt];
        $why = BatchRun::submitBuildJob($pdo, $work, $call, $job, 2.0);
        if ($why !== '') return self::block($pdo, $t, $ticket, 'the build job was not sent (' . mb_substr($why, 0, 160) . ')', '', $tz);
        // #2263 A2: the Batch API accepted the job: its confirmed start
        $pdo->prepare("UPDATE support_tasks SET status = 'Running', call_id = ?, next_step = 'Running: built by the site\'s release job (Batch)' WHERE id = ?")->execute([$call, (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Building by the site\'s release job: ' . $t['task'] . ' (call ' . $call . ').', '', '', $tz);
        self::ran($pdo, $ticket);
        return 'build job ' . $call;
    }

    /** The release job's rules (tools/batch/release_job.py SYSTEM, kept in step by tools/support-step5-tests/no_dead_ends.php). */
    public static function buildSystem(): string
    {
        $f = dirname(__DIR__) . '/data/release-job-system.txt';
        return is_file($f) ? (string) file_get_contents($f) : 'You write one small, safe release for Traversence\'s live site (PHP 8.0). Output FILE <path> blocks with whole files, a test under tools/<area>-tests/, and RELEASE release.json with ticket, title, why, scope, tests, evidence. Or one line: CANNOT: <why>.';
    }

    /** A build job's answer was handled by ReleaseJob: sent (the task is done; its release task waits for Live) or not (handed off). */
    public static function onBuildAnswer(PDO $pdo, string $call, bool $sent, string $line): void
    {
        $q = $pdo->prepare("SELECT * FROM support_tasks WHERE call_id = ? AND status = 'Running' LIMIT 1"); $q->execute([$call]); $t = $q->fetch(PDO::FETCH_ASSOC);
        if (!$t) return;
        if ($sent) { self::applyActions($pdo, (int) $t['ticket_id'], [['type' => 'task_done', 'task_id' => (int) $t['id'], 'evidence' => 'Built by the site\'s release job: ' . mb_substr($line, 0, 600)]], 'the site (release job)', 'code'); return; }   // the one applier
        $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if ($ticket) self::block($pdo, $t, $ticket, 'the release job could not build it: ' . mb_substr($line, 0, 200), '', '');
    }

    /** A session or Batch call that never confirmed its start or never recorded its result is a timeout after this many minutes (its run's limit is 20). */
    public const LOST_CALL_MIN = 90;
    /** #2263 A2: a timeout is the stop rule's: run again once at most, then one question. */
    public const LOST_CALL_TRIES = self::RETRIES;

    /**
     * Jason, 2026-12-23 (nothing moved for 3.5 days): tasks 43-47 and 64 were sent to sessions on 19 Dec, the runs ended without recording a
     * result, and the tasks stayed Working with nothing to wake them. #2263 A2: a task on a call older than LOST_CALL_MIN that never confirmed
     * its start (Queued) or never recorded its result (Running) is a timeout: the stop rule runs it again once at most (a new call), then asks
     * its one question. Returns the timeouts found.
     */
    public static function lostCalls(PDO $pdo, int $limit = 20): int
    {
        $old = gmdate('Y-m-d H:i:s', time() - self::LOST_CALL_MIN * 60); $n = 0;
        $q = $pdo->prepare("SELECT t.id, t.ticket_id, t.call_id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status IN ('Queued', 'Running') AND t.call_id LIKE 'st-%' AND k.status <> 'Closed' AND k.merged_into IS NULL" . self::pauseSql('k.id') . " ORDER BY t.id LIMIT " . (int) $limit);
        $q->execute();
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $at = DateTime::createFromFormat('ymdHis', (string) substr((string) $r['call_id'], strrpos((string) $r['call_id'], '-') + 1), new DateTimeZone('UTC'));
            if (!$at || $at->format('Y-m-d H:i:s') > $old) continue;
            $task = self::task($pdo, (int) $r['id']); $tk = SupportQueue::ticket($pdo, (int) $r['ticket_id']);
            if (!$task || !$tk) continue;
            $what = (string) $task['status'] === 'Queued' ? 'its run never confirmed its start' : 'it returned no result';
            self::block($pdo, $task, $tk, 'timed out: call ' . $r['call_id'] . ' ' . $what . ' in ' . self::LOST_CALL_MIN . ' minutes', '', ''); $n++;
        }
        return $n;
    }

    public static function reclaim(PDO $pdo, int $limit = 50): int
    {
        $rows = $pdo->query("SELECT t.id, t.task, t.status, t.ticket_id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.action = 'diagnose' AND (t.status IN ('Running', 'No-go') OR (t.status = 'Queued' AND t.call_id <> '')) AND k.status = 'Diagnosing' AND k.merged_into IS NULL" . self::pauseSql('k.id') . " ORDER BY t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_ASSOC);
        $n = 0;
        foreach ($rows as $r) {
            $id = (int) $r['id']; $task = self::task($pdo, $id); $ticket = SupportQueue::ticket($pdo, (int) $r['ticket_id']);
            if (!$task || !$ticket) continue;
            if (stripos((string) $r['task'], 'confirm category') === 0 && $r['status'] !== 'No-go') { if (self::runCode($pdo, $task, $ticket) === '') continue; }   // Running, or sent and never started (#2263 A2)
            elseif (preg_match('/^ADR (check|and duplicate check)/i', (string) $r['task']) && $r['status'] === 'No-go' && strpos((string) $task['next_step'], 'the Diagnostic gave No-go') !== false) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE 'Diagnostic run %: ADR check%'"); $c->execute([(int) $r['ticket_id']]);
                if ((int) $c->fetchColumn() >= 2) continue;
            } else continue;
            $pdo->prepare("UPDATE support_tasks SET status = 'Queued', next_step = '', call_id = '' WHERE id = ?")->execute([$id]);
            self::onTask($pdo, $id); $n++;
        }
        return $n;
    }

    /**
     * The Agent column's true state (never a bare role; #2263 A2): Queued with its reason (the pause's while paused), Running only once its start
     * is confirmed, Done with evidence, No-go with its question, Withdrawn with why.
     */
    public static function agentLine(array $k): string
    {
        $role = (string) $k['agent']; $st = (string) $k['status']; $nx = self::one((string) ($k['next_step'] ?? ''));
        if ($st === 'Done') return 'Done · ' . self::one((string) ($k['evidence'] ?? ''));
        if ($st === 'No-go') return $nx !== '' ? (str_starts_with($nx, 'No-go') ? $nx : 'No-go · ' . $nx) : 'No-go: not run · Next: the Project Manager reads the thread, the Project Manager, ' . self::NEXT_TIME;
        if ($st === 'Running') return $role . ' · Running' . ((string) ($k['call_id'] ?? '') !== '' ? ' (call ' . $k['call_id'] . ')' : '');
        if ($st === 'Withdrawn') return $nx !== '' ? $nx : 'Withdrawn';
        if (($pz = self::paused((int) ($k['ticket_id'] ?? 0))) !== '') return $role . ' · Queued: the support queue is ' . $pz;
        $why = preg_replace('/^Queued:\s*/', '', $nx);
        return $role . ' · Queued: ' . ($why !== '' ? $why : 'starting');
    }

    /**
     * r5t: a Work-queue ticket's release went live ('release_live') or its Verify read gave Go or No-go ('verify', go true or false). The support tickets
     * made from that Work ticket (legacy_task_id) follow: a live release finishes their release tasks, a Go finishes their verify tasks (the status then follows
     * by derive), a No-go sends a Verifying ticket back to Resolving through the engine, with its reason. Returns the words for the moves log.
     */
    public static function onWork(PDO $pdo, string $event, array $m, string $who): string
    {
        $w = (int) ($m['work'] ?? 0); if ($w < 1) throw new RuntimeException('no Work ticket named');
        $q = $pdo->prepare("SELECT id, ticket_no, status FROM support_tickets WHERE legacy_task_id = ? AND merged_into IS NULL AND status <> 'Closed'"); $q->execute([$w]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return 'applied: no open support ticket is linked to Work ticket #' . $w;
        $ev = trim((string) $m['evidence']); $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            if ($event === 'release_live') {
                $n = SupportQueue::finish($pdo, $id, 'release', $ev, $who); $out[] = $r['ticket_no'] . ': ' . $n . ' release task' . ($n === 1 ? '' : 's') . ' done';
                // #2263 B2: the release's Live starts the ticket's own Verify by code (its Done-when items), when it has one and none is under way
                try { $tk = SupportQueue::ticket($pdo, $id); if ($tk && self::verifyWhy($pdo, $tk) === '') { self::verifyNow($pdo, $id, $who, 'its release went live: ' . mb_substr($ev, 0, 160)); $out[count($out) - 1] .= ', Verify by code sent'; } }
                catch (Throwable $x) { $out[count($out) - 1] .= ', Verify by code not sent (' . mb_substr($x->getMessage(), 0, 120) . ')'; }
                continue;
            }
            if (trim((string) (SupportQueue::ticket($pdo, $id)['done_when'] ?? '')) !== '') {   // #2263 B2: a ticket with its own Done-when is decided by its own Verify by code; the release's read is kept as evidence
                SupportQueue::line($pdo, $id, 'action', $who, 'The release\'s own read gave ' . (!empty($m['go']) ? 'Go' : 'No-go') . ' (kept as evidence; this ticket\'s own Done-when decides, by its Verify by code): ' . mb_substr($ev, 0, 300), '', '', '', null, '', $ev);
                $out[] = $r['ticket_no'] . ': the release\'s read kept as evidence (its own Done-when decides)'; continue;
            }
            if (!empty($m['go'])) {
                $n = SupportQueue::finish($pdo, $id, 'verify', $ev, $who);
                if ($n === 0) SupportQueue::line($pdo, $id, 'action', $who, 'Verify Go (no verify task was waiting: ' . $r['status'] . '): ' . mb_substr($ev, 0, 300), '', '', '', null, '', $ev);
                $out[] = $r['ticket_no'] . ': Verify Go, ' . $n . ' verify task' . ($n === 1 ? '' : 's') . ' done';
            } elseif ((string) $r['status'] === 'Verifying') {
                // the verify tasks ran and gave a No-go: they end with that as their result (written directly, so the status does not follow a "done" into a pass)
                $pdo->prepare("UPDATE support_tasks SET status = 'Done', done_at = ?, evidence = ? WHERE ticket_id = ? AND action = 'verify' AND status <> 'Done'")->execute([gmdate('Y-m-d H:i:s'), mb_substr('No-go: ' . $ev, 0, 2000), $id]);
                SupportQueue::apply($pdo, $id, 'verify_fail', ['reason' => mb_substr($ev, 0, 400)], $who);
                $out[] = $r['ticket_no'] . ': Verify No-go, back to Resolving';
            } else {
                SupportQueue::line($pdo, $id, 'action', $who, 'Verify No-go (the ticket is ' . $r['status'] . ', not Verifying): ' . mb_substr($ev, 0, 300), '', '', '', null, '', $ev);
                $out[] = $r['ticket_no'] . ': Verify No-go recorded';
            }
        }
        return 'applied: ' . implode('; ', $out);
    }

    // ---- #2263 B2: Verify by code (decisions/0184 §5's note of 2026-12-23; Planning Go, move 20636) ------------------------------------------
    // "Verify now" on the ticket page, and a release's Live for its linked tickets, send the ticket's Done-when items to support-live-read
    // (.github/workflows/support-live-read.yml, tools/page-audit/support_verify.py ticket): each item's pages read as the Test Executive at 1280
    // and 390 (live-read-dw.mjs), the tests it names run; Go, No-go or Unread per item with its evidence comes back as one typed action, 'verify',
    // through the one applier (code only). Code moves the status: every item Go → Resolved; any No-go → back to Resolving, that item a task.
    // It runs by code, not as a support task, so the queue's pause (support-paused.json) does not hold it; the ticket says so when it is paused.

    /** The repository_dispatch event support-live-read.yml takes, and the minutes a sent verify is waited for before another may start. */
    public const VERIFY_EVENT = 'support-verify';
    public const VERIFY_WAIT_MIN = 60;
    public const VERIFY_VERDICTS = ['Go', 'No-go', 'Unread'];

    /** The Done-when's items, as B1's form keeps them: one a line (a leading "-", "*", "1." or "1)" is the list's, not the item's). At most 20. */
    public static function verifyItems(string $dw): array
    {
        $out = [];
        foreach (preg_split('/\R/', $dw) ?: [] as $l) {
            $l = trim((string) preg_replace('/^\s*(?:[-*•]|\d{1,2}[.)])\s+/u', '', (string) $l));
            if ($l !== '') $out[] = mb_substr($l, 0, 1000);
        }
        return array_slice($out, 0, 20);
    }

    /** The pages an item means that only the site can name: each support ticket number it writes (TRV-YYYYMMDD-NNNNN) is that ticket's page. */
    public static function verifyPages(PDO $pdo, string $item): array
    {
        $out = [];
        if (preg_match_all('/\bTRV-\d{8}-\d{5}\b/', $item, $m)) {
            $q = $pdo->prepare('SELECT id FROM support_tickets WHERE ticket_no = ?');
            foreach (array_unique($m[0]) as $no) { $q->execute([$no]); $tid = (int) $q->fetchColumn(); if ($tid > 0) $out[] = '/admin/dashboard/support/' . $tid; }
        }
        return array_slice($out, 0, 4);
    }

    /** The call of the newest verify sent for the ticket that has no result yet and is younger than VERIFY_WAIT_MIN, with when it was sent; null when none. */
    private static function verifyOpen(PDO $pdo, int $id): ?array
    {
        $q = $pdo->prepare("SELECT body, at FROM support_thread WHERE ticket_id = ? AND body LIKE 'Verify sent by code (call sv-%' ORDER BY id DESC LIMIT 1"); $q->execute([$id]);
        $r = $q->fetch(PDO::FETCH_ASSOC); if (!$r || !preg_match('/^Verify sent by code \(call (sv-[\w-]+)\)/', (string) $r['body'], $m)) return null;
        if (strtotime((string) $r['at'] . ' UTC') < time() - self::VERIFY_WAIT_MIN * 60) return null;
        $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND (body LIKE ? OR body LIKE ?)'); $q->execute([$id, '%Verify by code (call ' . $m[1] . ')%', 'Verify item % (call ' . $m[1] . '): %']);   // #2263: its item lines are its answer (the summary line comes after them)
        return (int) $q->fetchColumn() > 0 ? null : ['call' => $m[1], 'at' => (string) $r['at']];
    }

    /** '' when the ticket can be verified now; else the reason "Verify now" is greyed with (R14, R23). */
    public static function verifyWhy(PDO $pdo, array $t): string
    {
        if (($t['merged_into'] ?? null) !== null) return 'It is merged into another ticket: verify that one';
        if ((string) ($t['status'] ?? '') === 'Closed') return 'A Closed ticket is not verified: it is reopened first';
        [$dw] = self::doneWhenOf($pdo, $t);
        if (!self::verifyItems($dw)) return 'It has no Done-when to verify: set it first (Details, Done-when ✎)';
        $o = self::verifyOpen($pdo, (int) $t['id']);
        if ($o !== null) return 'A verify is under way (call ' . $o['call'] . '): its Go or No-go per item comes to the thread';
        return '';
    }

    /**
     * Send the ticket's Done-when items to support-live-read (the code's read). Returns the words for the page; throws with the reason when it
     * can't start (greyed reason, or GitHub's refusal, which is also an alert on the ticket). Never held by the pause: it is code, not a task.
     */
    public static function verifyNow(PDO $pdo, int $id, string $who, string $why = '', string $tz = ''): string
    {
        SupportQueue::ensure($pdo);
        $t = SupportQueue::ticket($pdo, $id); if (!$t) throw new RuntimeException('That ticket isn\'t here.');
        $no = self::verifyWhy($pdo, $t); if ($no !== '') throw new RuntimeException($no . '.');
        if (($off = self::runnerOff(self::VERIFY_RUNNER)) !== '') throw new RuntimeException('Verify could not start: ' . $off . '.');   // #2263: never a dispatch no run takes
        [$dw, $from] = self::doneWhenOf($pdo, $t); $items = self::verifyItems($dw);
        $call = 'sv-' . $id . '-' . gmdate('ymdHis');
        $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE ?'); $q->execute([$id, '%(call ' . $call . ')%']);
        if ((int) $q->fetchColumn() > 0) $call .= '-' . bin2hex(random_bytes(2));   // #2263: a second Verify in the same second (a Done-when change right after a result) gets its own call
        $send = array_map(fn ($x) => ['text' => $x, 'pages' => self::verifyPages($pdo, $x)], $items);   // the site knows which page a ticket number is
        $payload = ['ticket' => $id, 'no' => (string) $t['ticket_no'], 'call' => $call, 'items' => (string) json_encode($send, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'by' => mb_substr(self::one($who), 0, 80), 'why' => mb_substr(self::one($why), 0, 200)];
        if (self::$sender !== null) $sent = (string) (self::$sender)(self::VERIFY_EVENT, $payload);
        else { require_once __DIR__ . '/AuditClock.php'; $sent = (string) AuditClock::askGitHub(self::VERIFY_EVENT, $payload); }
        if ($sent !== '') {
            SupportQueue::line($pdo, $id, 'action', $who, mb_substr('Verify could not start (call ' . $call . '): ' . $sent . ' Next: press Verify now again; the alert below goes to the Project Manager.', 0, 1000), '', '', $tz);
            self::alertMove($pdo, $id, 'verify ' . $call, 'support-live-read was not started: ' . mb_substr($sent, 0, 200));
            throw new RuntimeException('Verify could not start: ' . $sent);
        }
        $pz = self::paused($id); $n = count($items);
        SupportQueue::line($pdo, $id, 'action', $who, mb_substr('Verify sent by code (call ' . $call . '): ' . $n . ' Done-when item' . ($n === 1 ? '' : 's') . ' (from ' . $from . '), each read as the Test Executive at 1280 and 390 and the tests it names run (support-live-read). The Go or No-go per item, with its evidence, comes back to this thread and the status follows.'
            . ($pz !== '' ? ' It runs while the support queue is ' . $pz . ': Verify runs by code, not as a task, so the pause does not hold it.' : '') . ($why !== '' ? ' (why: ' . mb_substr(self::one($why), 0, 300) . ')' : ''), 0, 2000), '', '', $tz);
        return 'Verify sent: ' . $n . ' item' . ($n === 1 ? '' : 's') . ' (call ' . $call . '). The results come to the thread within minutes.';
    }

    /** The repository whose support-live-read runs read a ticket's Done-when (a hand-run verify's run must be one of its runs). */
    public const VERIFY_REPO = 'degraffics/traversence';

    /**
     * A verify a session dispatched itself (repository_dispatch support-verify, not the page's Verify now): it is still the code's read, so it is
     * recorded when its run is a support-live-read run of VERIFY_REPO and the move is that run's own (its session names the same run). Returns
     * who dispatched it and the run, in words; '' when it is not one (then the result is refused as before).
     */
    public static function handVerify(array $a, string $who): string
    {
        $run = self::one((string) ($a['run'] ?? ''));
        if (!preg_match('#^https://github\.com/' . preg_quote(self::VERIFY_REPO, '#') . '/actions/runs/(\d{1,20})$#', $run, $m)) return '';
        if (!preg_match('/^support-live-read \(workflow run ' . $m[1] . '\)$/', self::one($who))) return '';
        $by = mb_substr(self::one((string) ($a['by'] ?? '')), 0, 80);
        return 'dispatched by ' . ($by !== '' ? $by : 'a session (not named in the move)') . ', run ' . $run;
    }

    /** The 'verify' action (code only): one line per item, then the status follows. Returns the words of its own applied line. */
    private static function applyVerify(PDO $pdo, int $id, array $a, string $who, string $source, string $tz): string
    {
        if ($source !== 'code') throw new RuntimeException('a Verify\'s results come only from its code read (support-live-read)');
        $call = (string) ($a['call'] ?? ''); if (!preg_match('/^sv-[\w-]{3,60}$/', $call)) throw new RuntimeException('name the verify\'s call (sv-…)');
        $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE ?'); $q->execute([$id, '%Verify by code (call ' . $call . ')%']);
        if ((int) $q->fetchColumn() > 0) throw new RuntimeException('verify ' . $call . '\'s results are already applied');
        $items = array_values(array_filter((array) ($a['items'] ?? []), 'is_array')); if (!$items) throw new RuntimeException('a verify carries its items, each Go, No-go or Unread with its evidence');
        foreach ($items as $i) {
            if (!in_array((string) ($i['verdict'] ?? ''), self::VERIFY_VERDICTS, true)) throw new RuntimeException('each item is Go, No-go or Unread');
            if (trim((string) ($i['evidence'] ?? '')) === '' || trim((string) ($i['item'] ?? '')) === '') throw new RuntimeException('each item carries its words and its evidence: a result without evidence is never a Go');
        }
        $q->execute([$id, 'Verify sent by code (call ' . $call . ')%']);
        if ((int) $q->fetchColumn() < 1) {   // Jason, 2026-12-24 (#2263 move 20666; move 239 was refused): a hand-run verify is recorded too
            $hand = self::handVerify($a, $who);
            if ($hand === '') throw new RuntimeException('no verify ' . $call . ' was sent for this ticket, and it is not a hand-run one (a support-live-read run of ' . self::VERIFY_REPO . ' naming its run and who dispatched it)');
            SupportQueue::line($pdo, $id, 'action', $who, mb_substr('Verify sent by hand (call ' . $call . '): ' . $hand . '; read by code like Verify now (support-live-read), so its results are recorded below and the status follows.', 0, 1000), '', '', $tz);
        }
        $run = mb_substr(self::one((string) ($a['run'] ?? '')), 0, 200); $N = count($items); $go = []; $nogo = []; $unread = [];
        foreach ($items as $k => $i) {
            $v = (string) $i['verdict']; $w = mb_substr(self::one((string) $i['item']), 0, 600); $ev = mb_substr(trim((string) $i['evidence']), 0, 1400);
            SupportQueue::line($pdo, $id, 'action', $who, 'Verify item ' . ($k + 1) . ' of ' . $N . ' (call ' . $call . '): ' . $v . ': ' . $w . ' · Evidence: ' . $ev, '', '', $tz, null, '', $ev);
            $row = ['n' => $k + 1, 'item' => $w, 'evidence' => $ev];
            if ($v === 'Go') $go[] = $row; elseif ($v === 'No-go') $nogo[] = $row; else $unread[] = $row;
        }
        $t = SupportQueue::ticket($pdo, $id); $st = (string) $t['status']; $by = 'Verify by code (call ' . $call . ')'; $moved = '';
        $try = function (string $ev, array $ctx, string $as = '') use ($pdo, $id, $who, $tz, &$moved): bool {   // $as: the move into Verifying is the system's, so the verifier is never "the one who did the work"
            try { $r = SupportQueue::apply($pdo, $id, $ev, $ctx, $as !== '' ? $as : $who, $tz); $moved .= ($moved !== '' ? ', ' : '') . $r['from'] . ' → ' . $r['to']; return true; }
            catch (RuntimeException $x) { $moved .= ($moved !== '' ? '; ' : '') . 'not moved (' . SupportQueue::EVENT_WORDS[$ev] . '): ' . mb_substr($x->getMessage(), 0, 200); return false; }
        };
        $closeVerify = function (string $ev) use ($pdo, $id) {   // the verify tasks this round loaded end with the code's result (written directly: the status follows the code, not a "done")
            $pdo->prepare("UPDATE support_tasks SET status = 'Done', done_at = ?, evidence = ? WHERE ticket_id = ? AND action = 'verify' AND status NOT IN ('Done', 'Withdrawn')")->execute([self::now(), mb_substr($ev, 0, 2000), $id]);
        };
        $sum = count($go) . ' Go, ' . count($nogo) . ' No-go, ' . count($unread) . ' Unread';
        if (self::doneWhenNewer($pdo, $t)) {   // #2263 (ticket 2): the Done-when changed after this call was sent: its items are kept, the status waits for the new one's read
            $moved = 'the status stays ' . $st . ': the Done-when changed after this call was sent, so these results are kept as evidence only; ' . (self::nextVerify($pdo, $id, 'the system (Verify by code)', 'its Done-when changed while call ' . $call . ' read the old one', $tz) ?: 'the next Verify reads the new one');
        } elseif ($nogo) {
            $why = $by . ': ' . implode('; ', array_map(fn ($x) => 'item ' . $x['n'] . ' No-go: ' . mb_substr($x['evidence'], 0, 160), $nogo));
            if ($st === 'Verifying') { $closeVerify('No-go: ' . $why); $try('verify_fail', ['reason' => mb_substr($why, 0, 400)]); }
            elseif ($st !== 'Resolving') $moved = 'the status stays ' . $st . ' (the engine takes a ticket back to Resolving only from Verifying)';
            $t = SupportQueue::ticket($pdo, $id);
            if (!in_array((string) $t['status'], ['Resolved', 'Closed'], true)) foreach ($nogo as $x)
                self::applyActions($pdo, $id, [['type' => 'task_add', 'task' => mb_substr('Done-when item ' . $x['n'] . ' (Verify No-go, call ' . $call . '): ' . $x['item'], 0, 300), 'action' => 'task', 'agent' => 'Project Manager']], $who, 'code', $tz);
        } elseif (!$unread) {
            $moved = self::passVerify($pdo, $id, $by, array_map(fn ($x) => ['item' => $x['item'], 'go' => true, 'evidence' => $x['evidence']], $go), $by . ': every Done-when item Go (' . $N . ' of ' . $N . ')', $who, $tz);
        } else {   // #2263 (ticket 2's stall: Unread left no task and no owner): each Unread item is one task to the role that reads it as a person (#2162)
            $moved = 'the status stays ' . $st . '; code couldn\'t read item ' . implode(', ', array_column($unread, 'n')) . ': ' . self::unreadTasks($pdo, $id, $who, $tz);
        }
        $pz = self::paused($id);
        return $by . ($run !== '' ? ', run ' . $run : '') . ': ' . $sum . '; ' . $moved . ($pz !== '' ? '. It ran while the support queue is ' . $pz . ' (Verify runs by code, not as a task)' : '');
    }

    // ---- #2263, ticket 2's stall (2026-12-24): every ticket state has its next step queued by code --------------------------------------------
    // Move 240's Verify gave items 1-4, 7 and 9 Unread and left no task and no owner; move 243 changed the Done-when and nothing verified it again.
    // Now: a Done-when change on a ticket past Building queues its Verify (sent at once, or when the ticket is back in Resolving or Verifying, or
    // when the call under way returns); each Unread item is one task to the role that reads it as a person (#2162: the audit team member, the
    // playbook's verify owner); a reader's Done finishes the round; the stop rule holds throughout (once more, then one question to the Project
    // Manager). The watchdog's catch-up (the clock) re-finds any state whose event was missed, as it does for tasks (R38: the event first).

    /** The words a reader task starts with: 'Read Done-when item <n> (Verify Unread, call <sv-…>): <item> · Unread: <why>'. */
    public const READ_TASK = 'Read Done-when item ';

    /** The last thread line id that changed the Done-when (a set_field or its Undo), or 0. */
    private static function doneWhenChange(PDO $pdo, int $id): int
    {
        $q = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM support_thread WHERE ticket_id = ? AND (body LIKE 'Applied (%): set_field: set done_when:%' OR body LIKE 'Applied (%): undo: line #%: Done-when back to%')"); $q->execute([$id]);
        return (int) $q->fetchColumn();
    }

    /** The last thread line id that sent a Verify (by code or by hand), or 0. */
    private static function verifySent(PDO $pdo, int $id): int
    {
        $q = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM support_thread WHERE ticket_id = ? AND (body LIKE 'Verify sent by code (call sv-%' OR body LIKE 'Verify sent by hand (call sv-%')"); $q->execute([$id]);
        return (int) $q->fetchColumn();
    }

    /** True when the ticket's Done-when changed after its last Verify was sent (or, in Verifying, when none was ever sent). */
    public static function doneWhenNewer(PDO $pdo, array $t): bool
    {
        $c = self::doneWhenChange($pdo, (int) $t['id']); if ($c < 1) return false;
        $v = self::verifySent($pdo, (int) $t['id']);
        return $c > $v && ($v > 0 || (string) $t['status'] === 'Verifying');
    }

    /** Past Building: in Verifying; or in Resolving with no build or release task open and its release done or a Verify already sent. */
    public static function pastBuilding(PDO $pdo, array $t): bool
    {
        $st = (string) $t['status']; if ($st === 'Verifying') return true; if ($st !== 'Resolving') return false;
        $q = $pdo->prepare("SELECT SUM(action IN ('build', 'release', 'direct-upload') AND status NOT IN ('Done', 'Withdrawn')), SUM(action = 'release' AND status = 'Done') FROM support_tasks WHERE ticket_id = ?"); $q->execute([(int) $t['id']]);
        [$open, $live] = array_map('intval', $q->fetch(PDO::FETCH_NUM) ?: [0, 0]);
        return $open === 0 && ($live > 0 || self::verifySent($pdo, (int) $t['id']) > 0);
    }

    /** A thread line said once for this Done-when change ($key names the wait). */
    private static function noteNext(PDO $pdo, int $id, int $change, string $key, string $body, string $tz): void
    {
        $ev = (string) json_encode(['next' => $key, 'after' => $change]);
        $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND evidence = ?'); $q->execute([$id, $ev]);
        if ((int) $q->fetchColumn() === 0) SupportQueue::line($pdo, $id, 'action', 'the system', mb_substr($body, 0, 1000), '', '', $tz, null, '', $ev);
    }

    /**
     * The ticket's next Verify, when its Done-when changed after the last one was sent: sent now when it is past Building in Resolving or Verifying,
     * else queued with what it waits for (said once). A dispatch that fails runs once more, then ONE question to the Project Manager (an alert on the
     * ticket). Returns words ('' when nothing is due). Never throws.
     */
    public static function nextVerify(PDO $pdo, int $id, string $who, string $why, string $tz = ''): string
    {
        try {
            $t = SupportQueue::ticket($pdo, $id);
            if (!$t || $t['merged_into'] !== null || in_array((string) $t['status'], ['Resolved', 'Closed'], true) || !self::doneWhenNewer($pdo, $t)) return '';
            [$dw] = self::doneWhenOf($pdo, $t); if (!self::verifyItems($dw)) return '';
            $c = self::doneWhenChange($pdo, $id); $st = (string) $t['status'];
            if (!in_array($st, ['Resolving', 'Verifying'], true) || !self::pastBuilding($pdo, $t)) {
                self::noteNext($pdo, $id, $c, 'status', 'Verify queued: the Done-when changed (line #' . $c . '); it is sent when the ticket is back in Resolving or Verifying with its build done (it is ' . $st . ' now).', $tz);
                return 'Verify queued: it is sent when the ticket is back in Resolving or Verifying (now ' . $st . ')';
            }
            if (($o = self::verifyOpen($pdo, $id)) !== null) {
                self::noteNext($pdo, $id, $c, 'open ' . $o['call'], 'Verify queued: the Done-when changed (line #' . $c . ') while call ' . $o['call'] . ' was reading the old one; it is sent when that call\'s results come.', $tz);
                return 'Verify queued: it is sent when call ' . $o['call'] . '\'s results come';
            }
            if (($off = self::runnerOff(self::VERIFY_RUNNER)) !== '') {
                self::noteNext($pdo, $id, $c, 'runner', 'Verify queued: the Done-when changed (line #' . $c . '), but ' . $off . '; it is sent once the workflow is active (the clock\'s catch-up sends it).', $tz);
                return 'Verify queued: ' . $off;
            }
            $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND id > ? AND body LIKE 'Verify could not start (call sv-%'"); $q->execute([$id, $c]);
            if ((int) $q->fetchColumn() > self::RETRIES) {   // the stop rule: once more, then one question
                $qu = 'Verify by code could not start ' . (self::RETRIES + 1) . ' times for the Done-when of line #' . $c . ' (see the lines above): press Verify now once its cause is fixed, or change the Done-when?';
                self::noteNext($pdo, $id, $c, 'question', 'Question to the Project Manager: ' . $qu, $tz);
                self::alertMove($pdo, $id, 'verify after line #' . $c, 'Verify by code could not start ' . (self::RETRIES + 1) . ' times');
                return 'stopped: one question to the Project Manager';
            }
            return self::verifyNow($pdo, $id, $who, $why, $tz);
        } catch (Throwable $x) { return 'Verify not sent: ' . mb_substr($x->getMessage(), 0, 200); }
    }

    /** The role that reads a Done-when item as a person (#2162: the audit team member): the ticket's playbook's verify owner, else Operations & Reconciliation. */
    public static function reader(array $t): string
    {
        try {
            require_once __DIR__ . '/SupportIntake.php';
            foreach (SupportIntake::stepsFor((string) ($t['category'] ?? '')) as $s) if ($s['status'] === 'Verifying' && $s['action'] === 'verify' && trim($s['agent']) !== '') return $s['agent'];
        } catch (Throwable $x) { self::$lastError = $x->getMessage(); }
        return 'Operations & Reconciliation Manager';
    }

    /** The newest Verify's per-item results from its thread lines: ['call', 'items' => [n => ['v', 'item', 'ev']]], or null. */
    public static function lastVerify(PDO $pdo, int $id): ?array
    {
        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND body LIKE 'Verify item % of % (call sv-%' ORDER BY id DESC LIMIT 1"); $q->execute([$id]);
        if (!preg_match('/^Verify item \d+ of \d+ \(call (sv-[\w-]+)\)/', (string) $q->fetchColumn(), $m)) return null;
        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND body LIKE ? ORDER BY id"); $q->execute([$id, 'Verify item % (call ' . $m[1] . '): %']);
        $items = [];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $b) if (preg_match('/^Verify item (\d+) of \d+ \(call [\w-]+\): (Go|No-go|Unread): (.*?) · Evidence: (.*)$/su', (string) $b, $x)) $items[(int) $x[1]] = ['v' => $x[2], 'item' => $x[3], 'ev' => $x[4]];
        return $items ? ['call' => $m[1], 'items' => $items] : null;
    }

    /** The reader tasks of item $n whose words carry the item (newest last). */
    private static function readTasks(PDO $pdo, int $id, int $n, string $item): array
    {
        $q = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND task LIKE ? ORDER BY id"); $q->execute([$id, self::READ_TASK . $n . ' (%']);
        $key = mb_substr(self::one($item), 0, 60);
        return array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC), fn ($k) => $key === '' || mb_strpos((string) $k['task'], $key) !== false));
    }

    /**
     * Each Unread item of the newest Verify (with no No-go) is ONE task to the reader (action verify: a session reads it as that role and returns
     * Go with its evidence, or a No-go: the stop rule). An open task for the same item is kept; an open one whose item is no longer Unread ends
     * (Done when code now reads it Go, else Withdrawn). Returns the words. Never throws.
     */
    public static function unreadTasks(PDO $pdo, int $id, string $who = 'the system', string $tz = ''): string
    {
        try {
            $t = SupportQueue::ticket($pdo, $id); $r = self::lastVerify($pdo, $id);
            if (!$t || !$r || $t['merged_into'] !== null || in_array((string) $t['status'], ['Resolved', 'Closed'], true) || self::doneWhenNewer($pdo, $t)) return '';
            $vs = array_column($r['items'], 'v'); if (in_array('No-go', $vs, true) || !in_array('Unread', $vs, true)) return '';
            $call = $r['call']; $reader = self::reader($t); $keep = []; $made = []; $have = [];
            foreach ($r['items'] as $n => $i) {
                if ($i['v'] !== 'Unread') continue;
                $ks = self::readTasks($pdo, $id, $n, $i['item']); $open = array_filter($ks, fn ($k) => !in_array((string) $k['status'], ['Done', 'Withdrawn'], true));
                $mine = array_filter($ks, fn ($k) => strpos((string) $k['task'], '(Verify Unread, call ' . $call . ')') !== false);
                foreach ($ks as $k) $keep[(int) $k['id']] = true;
                if ($open) { $have[] = '#' . (int) end($open)['id']; continue; }
                if ($mine) continue;   // this round's task was already made (and is done)
                $words = self::READ_TASK . $n . ' (Verify Unread, call ' . $call . '): ' . mb_substr(self::one($i['item']), 0, 200) . ' · Unread: ' . mb_substr(self::one($i['ev']), 0, 120);
                $a = self::applyActions($pdo, $id, [['type' => 'task_add', 'task' => $words, 'action' => 'verify', 'agent' => $reader]], $who, 'code', $tz);
                if ($a[0]['ok']) { $made[] = '#' . (int) ($a[0]['task'] ?? 0); $keep[(int) ($a[0]['task'] ?? 0)] = true; }
            }
            $q = $pdo->prepare("SELECT * FROM support_tasks WHERE ticket_id = ? AND task LIKE ? AND status NOT IN ('Done', 'Withdrawn')"); $q->execute([$id, self::READ_TASK . '%']);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $k) {
                if (isset($keep[(int) $k['id']])) continue;
                $n = preg_match('/^Read Done-when item (\d+) /', (string) $k['task'], $m) ? (int) $m[1] : 0; $go = ($r['items'][$n]['v'] ?? '') === 'Go';
                $pdo->prepare('UPDATE support_tasks SET status = ?, done_at = ?, call_id = \'\', evidence = ?, next_step = ? WHERE id = ?')->execute([$go ? 'Done' : 'Withdrawn', self::now(), $go ? 'Read Go by Verify by code (call ' . $call . ')' : '', $go ? '' : 'Withdrawn: item ' . $n . ' is no longer an Unread item (Verify by code, call ' . $call . ')', (int) $k['id']]);
            }
            if (!$made && !$have) return 'each Unread item has its reader\'s answer';
            return ($made ? 'task ' . implode(', ', $made) . ' to the ' . $reader . ' (one per Unread item: read it as a person and return Go or No-go with the evidence)' : '') . ($made && $have ? '; ' : '') . ($have ? 'still with the reader: task ' . implode(', ', $have) : '') . '. Next: the ' . $reader;
        } catch (Throwable $x) { self::alertMove($pdo, $id, 'unread tasks', 'the Unread items\' tasks were not made: ' . mb_substr($x->getMessage(), 0, 200)); return 'its Unread items\' tasks were not made (an alert went to the Project Manager)'; }
    }

    /**
     * The round passes: every Done-when item Go (by code, or by its reader). From Resolving the move into Verifying is the system's (so the verifier
     * is never "the one who did the work"); the round's verify tasks end with the result; then verify_pass. Returns what moved, in words.
     */
    private static function passVerify(PDO $pdo, int $id, string $by, array $ctxItems, string $result, string $who, string $tz): string
    {
        $moved = '';
        $try = function (string $ev, array $ctx, string $as = '') use ($pdo, $id, $who, $tz, &$moved): bool {
            try { $r = SupportQueue::apply($pdo, $id, $ev, $ctx, $as !== '' ? $as : $who, $tz); $moved .= ($moved !== '' ? ', ' : '') . $r['from'] . ' → ' . $r['to']; return true; }
            catch (RuntimeException $x) { $moved .= ($moved !== '' ? '; ' : '') . 'not moved (' . SupportQueue::EVENT_WORDS[$ev] . '): ' . mb_substr($x->getMessage(), 0, 200); return false; }
        };
        $st = (string) SupportQueue::ticket($pdo, $id)['status'];
        if ($st === 'Resolving') { $f = SupportQueue::$follow; SupportQueue::$follow = false; try { $try('all_tasks_done', ['reason' => $by . ': every Done-when item Go'], 'the system (Verify by code)'); } finally { SupportQueue::$follow = $f; } $st = (string) SupportQueue::ticket($pdo, $id)['status']; }
        if ($st === 'Verifying') {
            $pdo->prepare("UPDATE support_tasks SET status = 'Done', done_at = ?, evidence = ? WHERE ticket_id = ? AND action = 'verify' AND status NOT IN ('Done', 'Withdrawn')")->execute([self::now(), mb_substr($result, 0, 2000), $id]);
            $try('verify_pass', ['items' => $ctxItems, 'reason' => $by . ': every Done-when item Go']);
        } elseif ($moved === '') $moved = 'the status stays ' . $st . ' (Verify moves a ticket in Resolving or Verifying)';
        return $moved;
    }

    /** A reader task is done: when every Unread item of the newest Verify has its reader's Go (and no item is No-go), the round passes. Returns words. */
    public static function afterRead(PDO $pdo, int $doneId): string
    {
        $k = self::task($pdo, $doneId); if (!$k || (string) $k['status'] !== 'Done' || strpos((string) $k['task'], self::READ_TASK) !== 0) return '';
        $id = (int) $k['ticket_id']; $t = SupportQueue::ticket($pdo, $id); $r = self::lastVerify($pdo, $id);
        if (!$t || !$r || in_array((string) $t['status'], ['Resolved', 'Closed'], true) || self::doneWhenNewer($pdo, $t)) return '';
        $items = []; $N = count($r['items']);
        foreach ($r['items'] as $n => $i) {
            if ($i['v'] === 'No-go') return '';
            if ($i['v'] === 'Go') { $items[] = ['item' => $i['item'], 'go' => true, 'evidence' => $i['ev']]; continue; }
            $ks = self::readTasks($pdo, $id, $n, $i['item']); $last = $ks ? end($ks) : null;
            if (!$last || (string) $last['status'] !== 'Done') return 'waiting for item ' . $n . '\'s reader';
            $items[] = ['item' => $i['item'], 'go' => true, 'evidence' => 'Read by the ' . $last['agent'] . ' (task #' . (int) $last['id'] . '): ' . mb_substr(self::one((string) $last['evidence']), 0, 600)];
        }
        $by = 'Verify by code (call ' . $r['call'] . ') and its readers';
        $moved = self::passVerify($pdo, $id, $by, $items, $by . ': every Done-when item Go (' . $N . ' of ' . $N . ', ' . count(array_filter($r['items'], fn ($i) => $i['v'] === 'Unread')) . ' read as a person)', 'the system (' . $by . ')', '');
        SupportQueue::line($pdo, $id, 'action', 'the system', mb_substr($by . ': every Done-when item is Go (the Unread ones by their reader); ' . $moved . '.', 0, 1000));
        return $moved;
    }

    /** The watchdog's catch-up for the two waits above (an event missed or made before this release): the Verify a Done-when change queued, and the Unread items' tasks. */
    public static function nextSteps(PDO $pdo, int $limit = 30): int
    {
        $n = 0;
        foreach ($pdo->query("SELECT id FROM support_tickets k WHERE status NOT IN ('Resolved', 'Closed') AND merged_into IS NULL" . self::pauseSql('k.id') . " ORDER BY id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $v = self::nextVerify($pdo, (int) $id, 'the system (watchdog)', 'its Done-when changed after its last Verify (the catch-up)');
            if (str_starts_with($v, 'Verify sent')) $n++;
            $u = self::unreadTasks($pdo, (int) $id, 'the system (watchdog)');
            if (str_starts_with($u, 'task #')) $n++;
        }
        return $n;
    }

    // ---- The task contract (#2263 Release A; decisions/0184 §5, note of 2026-12-23: Receive, Process, Deliver, Reflect) --------------------------
    // A runner gets the whole packet (packet()); it returns {task, outcome: done|nogo|question, evidence, actions: [...]} (support_move.py result);
    // every typed action from a person (api/support.php), code or an agent goes through applyActions(), each applied or refused with a thread line.

    /** The typed actions the one applier takes. */
    public const ACTION_TYPES = ['set_field', 'ruling', 'task_add', 'task_withdraw', 'task_done', 'move', 'reply', 'release', 'question', 'undo', 'verify'];   // verify (#2263 B2): the code's per-item Go, No-go or Unread from support-live-read, code only; the status follows (applyVerify)
      // undo (#2263 B1): a person's set_field, ruling or task_withdraw reversed from its own thread line, which holds the old value   // question (#2263 A2): a task stops with ONE question to a named owner (the return contract's question outcome and the stop rule); no task is made
    /** A result's outcomes. */
    public const OUTCOMES = ['done', 'nogo', 'question'];
    /** The ticket fields a set_field action may set, each with a cite. */
    public const SET_FIELDS = ['done_when', 'tier'];
    /** #2263 B1: the actions a person on the ticket page takes only with a reason (kept on the thread), each line holding the old value and offering Undo. */
    public const PAGE_REASON = ['set_field', 'ruling', 'task_withdraw', 'undo'];

    /**
     * #2263 B1: who may set a ticket's tier from the page: the Project Manager and the Founder only (Access::can('support.tier'), with the
     * role on top: Executives and below are refused). '' when allowed, else the reason the control is greyed with (R14, R23).
     * The Project Manager's agent sets it through the same applier from its result (code), never through this door.
     */
    public static function tierWhy(): string
    {
        $no = 'Only the Project Manager or the Founder sets the tier';
        if (!class_exists('Access') || !method_exists('Access', 'can')) return $no;
        $role = false;
        if (method_exists('Access', 'isFounder') && Access::isFounder()) $role = true;
        elseif (method_exists('Access', 'staff') && ($st = Access::staff()) !== null) $role = (bool) preg_match('/project[ _-]?manager/i', (string) ($st['role'] ?? '') . ' ' . (string) ($st['title'] ?? ''));
        if (!$role) return $no;
        [$ok, $why] = Access::can('support.tier', ['min' => 'staff', 'depts' => []]);
        return $ok ? '' : (string) $why;
    }

    /** #2263 B1: the line's undo record, or null (support_thread.undo_data, JSON: the action, its old and new value, and 'undone' once reversed). */
    public static function undoOf(array $line): ?array
    {
        $u = json_decode((string) ($line['undo_data'] ?? ''), true);
        return is_array($u) && isset($u['type']) ? $u : null;
    }
    /** Each step's output form, size (turns), time allowed (minutes) and completion test, by action. */
    public const STEPS = [
        'plan'     => ['a plan: what changes, by file and function, and the tests that prove it', 20, 20, 'the plan names its files and its tests and is recorded as the evidence'],
        'build'    => ['one release (release.json naming its ticket) sent through send.py', 20, 20, 'its named tests pass and send.py takes it'],
        'verify'   => ['each Done-when item Go or No-go, each with its evidence', 20, 20, 'every Done-when item has a verdict with its evidence'],
        'diagnose' => ['the cause, or the ticket\'s fields confirmed, with what was read', 20, 20, 'the cause or the confirmation is recorded with its source'],
        'task'     => ['the task done, with what was checked and the proof', 20, 20, 'the evidence shows the task\'s words were met'],
        'decide'   => ['a ruling within the role\'s authority, or one question to a named owner', 20, 20, 'a ruling with its source, or one question naming its owner'],
        'reply'    => ['a reply to the requester, delivered', 10, 10, 'a delivered reply is on the thread'],
        'release'  => ['the release\'s byte-checked Live event', 0, 1440, 'the release is live and byte-checked'],
    ];
    /** The packet's size limits (bytes): its files together, one thread line, and the whole packet as sent. */
    public const PACKET_FILES_MAX = 30000;
    public const PACKET_LINE_MAX = 1500;
    public const PACKET_MAX = 50000;
    /** Tests stand in for the docs repository: fn (string $path): ?string. */
    public static $docsReader = null;
    /** Tests stand in for a reply's sending (SupportQueue::reply's $send). */
    public static $replySender = null;

    /** The paths a text names: the site's (app/, website/, trvgo/) and the docs repository's (decisions/, handoffs/, tools/, releases/, .github/). */
    public static function namedPaths(string $text): array
    {
        preg_match_all('#(?<![\w./-])((?:app|website|trvgo|decisions|handoffs|tools|releases|\.github)/[A-Za-z0-9._/-]+\.(?:php|js|mjs|css|json|html|md|py|yml|sql|txt))\b#', $text, $m);
        return array_values(array_unique($m[1] ?? []));
    }

    /** One file's text for the packet: a site file from this site's own copy, a docs file from the repository. Null: not found. */
    private static function readNamed(string $p): ?string
    {
        if (preg_match('#^(app|website|trvgo)/#', $p)) { $f = dirname(__DIR__, 2) . '/' . $p; return (is_file($f) && strpos($p, '..') === false) ? (string) file_get_contents($f) : null; }
        if (self::$docsReader !== null) return (self::$docsReader)($p);
        try { require_once __DIR__ . '/DocsRepo.php'; return DocsRepo::now($p); } catch (Throwable $x) { return null; }
    }

    /** The ticket's current Done-when: its own (a cited set_field, or taken at intake), else its Work ticket's now, else the request's "Done when:" words. */
    public static function doneWhenOf(PDO $pdo, array $ticket): array
    {
        $own = trim((string) ($ticket['done_when'] ?? ''));
        if ($own !== '') return [$own, 'the ticket'];
        $w = (int) ($ticket['legacy_task_id'] ?? 0);
        if ($w > 0) { try { $q = $pdo->prepare('SELECT done_when FROM control_gauge_tasks WHERE id = ?'); $q->execute([$w]); $d = trim((string) $q->fetchColumn()); if ($d !== '') return [$d, 'Work-queue ticket #' . $w . ' (now)']; } catch (Throwable $x) {} }
        if (preg_match('/Done when:\s*(.+)$/si', (string) ($ticket['request'] ?? ''), $m)) return [trim($m[1]), 'the request'];
        return ['', ''];
    }

    /**
     * The packet a task's runner receives (Receive): the ticket (request, current Done-when, tier, priority, the full thread, rulings, earlier
     * task results), the step (action, owner, inputs, output form, size, time allowed, completion test), the files it names and the tools.
     * 'missing' lists the inputs it lacks: a task with any is never started (the start is refused with that reason).
     */
    public static function packet(PDO $pdo, array $t): array
    {
        $q = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ?'); $q->execute([(int) $t['ticket_id']]); $ticket = $q->fetch(PDO::FETCH_ASSOC);   // read here, not through SupportQueue: the packet needs only the rows
        if (!$ticket) return ['ok' => false, 'missing' => ['its ticket (#' . (int) $t['ticket_id'] . ' is not here)']];
        $action = (string) $t['action']; $step = self::STEPS[$action] ?? self::STEPS['task'];
        [$dw, $dwFrom] = self::doneWhenOf($pdo, $ticket);
        $thread = []; $rulings = [];
        $q = $pdo->prepare('SELECT * FROM support_thread WHERE ticket_id = ? ORDER BY id'); $q->execute([(int) $ticket['id']]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $b = (string) $l['body'];
            $thread[] = ['at' => (string) ($l['at'] ?? ''), 'kind' => (string) ($l['kind'] ?? ''), 'by' => (string) ($l['agent'] ?? ''), 'body' => mb_substr($b, 0, self::PACKET_LINE_MAX)];
            $un = self::undoOf($l); if ($un !== null && !empty($un['undone'])) continue;   // B1: an undone ruling (or change) is not the ticket's any more; its Undo line says so
            if (stripos($b, 'Ruling') === 0 || (stripos($b, 'Applied (') === 0 && strpos($b, '): ruling: ') !== false)) $rulings[] = mb_substr($b, 0, self::PACKET_LINE_MAX);
        }
        $results = [];
        $q = $pdo->prepare('SELECT * FROM support_tasks WHERE ticket_id = ? AND id <> ? ORDER BY id'); $q->execute([(int) $ticket['id'], (int) $t['id']]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $results[] = ['task' => (int) $r['id'], 'what' => (string) $r['task'], 'owner' => (string) $r['agent'], 'status' => (string) $r['status'], 'result' => mb_substr((string) ($r['status'] === 'Done' ? ($r['evidence'] ?? '') : ($r['next_step'] ?? '')), 0, self::PACKET_LINE_MAX)];
            if ((string) $r['action'] === 'decide' && (string) $r['status'] === 'Done') $rulings[] = 'Task #' . (int) $r['id'] . ' (' . $r['agent'] . '): ' . mb_substr((string) ($r['evidence'] ?? ''), 0, self::PACKET_LINE_MAX);
        }
        $words = (string) $t['task'] . "\n" . (string) $t['next_step'] . "\n" . $dw . "\n" . (string) ($ticket['request'] ?? '') . "\n" . implode("\n", array_column($thread, 'body'));
        $files = []; $notFound = []; $total = 0;
        foreach (self::namedPaths($words) as $p) {
            $txt = self::readNamed($p);
            if ($txt === null) { $notFound[] = $p; continue; }
            $room = self::PACKET_FILES_MAX - $total;
            if ($room < 2000) { $files[$p] = '(not carried: the packet is at its size limit; read it from the mirror)'; continue; }
            if (strlen($txt) > $room) $txt = mb_strcut($txt, 0, $room) . "\n(cut at " . $room . ' bytes of ' . strlen($txt) . ': read the rest from the mirror)';
            $files[$p] = $txt; $total += strlen($txt);
        }
        $tools = [];
        foreach (self::namedPaths($words) as $p) if (preg_match('#^tools/[A-Za-z0-9._/-]*(?:-tests/|test_)#', $p)) $tools[] = 'test: ' . $p;
        if (in_array($action, ['verify', 'diagnose'], true)) $tools[] = 'live-read: .github/workflows/live-read.yml (signs in as the test Executive and reads named admin pages)';
        $missing = [];
        if (trim((string) $t['task']) === '') $missing[] = 'the task\'s words';
        if (trim((string) ($ticket['request'] ?? '')) === '' && $dw === '') $missing[] = 'the ticket\'s request or Done-when';
        if ($action === 'verify' && $dw === '') $missing[] = 'the Done-when the verify reads';
        if ($action === 'build' && !$files) $missing[] = 'a file the build changes (no named file is found)';
        $inputs = ['the request', 'the Done-when (' . ($dwFrom !== '' ? $dwFrom : 'none') . ')', 'the thread (' . count($thread) . ' lines)', count($results) . ' earlier task result' . (count($results) === 1 ? '' : 's'), count($files) . ' named file' . (count($files) === 1 ? '' : 's')];
        return ['ok' => !$missing, 'missing' => $missing,
            'ticket' => ['id' => (int) $ticket['id'], 'no' => (string) $ticket['ticket_no'], 'subject' => (string) $ticket['subject'], 'request' => (string) ($ticket['request'] ?? ''),
                'done_when' => $dw, 'done_when_from' => $dwFrom, 'tier' => (int) ($ticket['tier'] ?? 1), 'priority' => (int) ($ticket['priority'] ?? 4), 'status' => (string) $ticket['status'],
                'work' => (int) ($ticket['legacy_task_id'] ?? 0), 'thread' => $thread, 'rulings' => $rulings, 'results' => $results],
            'step' => ['task' => (int) $t['id'], 'words' => (string) $t['task'], 'action' => $action, 'owner' => (string) $t['agent'], 'inputs' => $inputs, 'output' => $step[0],
                'size' => $step[1] . ' turns', 'minutes' => $step[2], 'test' => $step[3], 'after' => str_starts_with((string) $t['next_step'], 'after ') ? (string) $t['next_step'] : ''],
            'files' => $files, 'not_found' => $notFound, 'tools' => array_values(array_unique($tools)),
            'return' => ['form' => '{task, outcome: done|nogo|question, evidence, actions: [...]}', 'actions' => self::ACTION_TYPES]];
    }

    /** The packet as JSON within PACKET_MAX: file texts are dropped first (named, read from the mirror), then old thread lines shortened. */
    public static function packetJson(array $p): string
    {
        $j = (string) json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        foreach (array_keys(array_reverse($p['files'] ?? [], true)) as $f) { if (strlen($j) <= self::PACKET_MAX) break; $p['files'][$f] = '(not carried: the packet is at its size limit; read it from the mirror)'; $j = (string) json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR); }
        for ($i = 0; strlen($j) > self::PACKET_MAX && $i < count($p['ticket']['thread'] ?? []); $i++) { $p['ticket']['thread'][$i]['body'] = mb_substr($p['ticket']['thread'][$i]['body'], 0, 160); $j = (string) json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR); }
        return $j;
    }

    /** The packet in words, for a Batch prompt or a brief. */
    public static function packetText(array $p): string
    {
        $k = $p['ticket']; $s = $p['step'];
        $tiers = ['', 'I', 'II', 'III', 'IV', 'V']; $pris = ['', 'Critical', 'Urgent', 'Due', 'Routine'];   // SupportQueue::TIERS and PRIORITIES, as words
        $L = ['THE TICKET ' . $k['no'] . ': ' . $k['subject'], 'Tier ' . ($tiers[$k['tier']] ?? $k['tier']) . ', priority ' . ($pris[$k['priority']] ?? $k['priority']) . ', status ' . $k['status'] . ($k['work'] ? ', Work-queue ticket #' . $k['work'] : ''),
            'The request:', mb_substr($k['request'], 0, 6000), 'Done when (' . ($k['done_when_from'] ?: 'none') . '): ' . ($k['done_when'] !== '' ? $k['done_when'] : 'none written'), '', 'Rulings:'];
        foreach ($k['rulings'] ?: ['none'] as $r) $L[] = '- ' . $r;
        $L[] = ''; $L[] = 'Earlier task results:';
        foreach ($k['results'] ?: [] as $r) $L[] = '- #' . $r['task'] . ' ' . $r['what'] . ' (' . $r['owner'] . ', ' . $r['status'] . '): ' . $r['result'];
        if (!$k['results']) $L[] = '- none';
        $L[] = ''; $L[] = 'The thread (all ' . count($k['thread']) . ' lines):';
        foreach ($k['thread'] as $l) $L[] = $l['at'] . ' ' . $l['kind'] . ' (' . $l['by'] . '): ' . $l['body'];
        $L[] = ''; $L[] = 'THE STEP: task #' . $s['task'] . ': ' . $s['words'] . ' · action ' . $s['action'] . ' · owner ' . $s['owner'];
        $L[] = 'Inputs: ' . implode('; ', $s['inputs']) . ' · Output: ' . $s['output'] . ' · Size: ' . $s['size'] . ' · Time allowed: ' . $s['minutes'] . ' minutes · Done when: ' . $s['test'];
        if ($s['after'] !== '') $L[] = $s['after'];
        $L[] = 'Tools: ' . ($p['tools'] ? implode('; ', $p['tools']) : 'none named');
        foreach ($p['files'] as $f => $txt) { $L[] = ''; $L[] = '--- ' . $f . ' ---'; $L[] = $txt; }
        if ($p['not_found']) $L[] = 'Named but not found: ' . implode(', ', $p['not_found']);
        return implode("\n", $L);
    }

    /** The return contract, said once for every runner. */
    public static function returnWords(int $task, int $ticket, string $call): string
    {
        return 'Return your result in one move: python3 tools/page-audit/support_move.py result ' . $task . ' --ticket ' . $ticket . ' --outcome done|nogo|question --evidence "<what you checked and the proof>"'
            . ' [--actions \'<JSON list of typed actions>\'] [--to "<owner>" --question "<the one question>"] --session "' . $call . '" (it commits to main). Actions: '
            . '{"type":"set_field","field":"done_when|tier","value":…,"cite":"<source>"}, {"type":"ruling","text":…,"cite":…}, {"type":"task_add","task":…,"action":…,"agent":…}, '
            . '{"type":"task_withdraw","task_id":…,"reason":…}, {"type":"task_done","task_id":…,"evidence":…}, {"type":"move","event":…,"reason":…}, {"type":"reply","body":…}, {"type":"release","zip":…}. '
            . 'Each is applied or refused on the ticket\'s thread. A nogo says why; a question names its one owner. Never end without a result.';
    }

    /** One thread line for an action, and the row returned. */
    private static function said(PDO $pdo, int $ticket, string $who, string $source, string $type, bool $ok, string $words, ?array $undo = null): array
    {
        $line = ($ok ? 'Applied (' : 'Refused (') . $source . ', ' . $who . '): ' . $type . ($words !== '' ? ': ' . $words : ''); $lid = 0;
        try { if ($ticket > 0) { $lid = SupportQueue::line($pdo, $ticket, 'action', $who, mb_substr($line, 0, 2000)); if ($ok && $undo !== null && $lid > 0) $pdo->prepare('UPDATE support_thread SET undo_data = ? WHERE id = ?')->execute([json_encode($undo, JSON_UNESCAPED_UNICODE), $lid]); } }
        catch (Throwable $x) { error_log('support applier line: ' . $x->getMessage()); try { require_once __DIR__ . '/SupportIntake.php'; if (isset((SupportIntake::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', self::failPayload('support-applier-line-' . gmdate('Ymd'), 'The support applier could not write a thread line', $x->getMessage() . ' (ticket #' . $ticket . ': ' . mb_substr($line, 0, 200) . '). Next: the Project Manager reads the server log and records the line by hand; the next action tries again.'), $pdo); } catch (Throwable $y) { self::$lastError = $y->getMessage(); } }
        return ['type' => $type, 'ok' => $ok, 'line' => $line] + ($lid > 0 ? ['line_id' => $lid] : []);
    }

    /**
     * THE ONE APPLIER (Deliver): every typed action, from a person's button, code or an agent's result, applied to the ticket or refused, with a
     * thread line either way. Returns one ['type', 'ok', 'line'] per action. Never throws.
     */
    public static function applyActions(PDO $pdo, int $ticketId, array $actions, string $who, string $source, string $tz = ''): array
    {
        $out = []; $who = mb_substr(self::one($who) ?: 'the system', 0, 80); $source = mb_substr(self::one($source) ?: 'code', 0, 40);
        try { SupportQueue::ensure($pdo); $tk = SupportQueue::ticket($pdo, $ticketId); } catch (Throwable $x) { $tk = null; }
        foreach ($actions as $a) {
            $type = is_array($a) ? (string) ($a['type'] ?? '') : '';
            if (!$tk) { $out[] = ['type' => $type, 'ok' => false, 'line' => 'Refused (' . $source . ', ' . $who . '): ' . $type . ': no ticket #' . $ticketId]; continue; }
            try {
                if (!is_array($a) || !in_array($type, self::ACTION_TYPES, true)) throw new RuntimeException('not an action this applier takes (' . implode(', ', self::ACTION_TYPES) . ')');
                $tk = SupportQueue::ticket($pdo, $ticketId);
                if ($tk['merged_into'] !== null) throw new RuntimeException($tk['ticket_no'] . ' is merged into another ticket: act on that one');
                $cite = self::one((string) ($a['cite'] ?? '')); $why = self::one((string) ($a['reason'] ?? ''));
                if ($source === 'page' && $why === '' && in_array($type, self::PAGE_REASON, true)) throw new RuntimeException('Say why: it is kept on the thread.');
                $because = $why !== '' ? ' (why: ' . mb_substr($why, 0, 400) . ')' : '';
                switch ($type) {
                    case 'set_field':
                        $f = (string) ($a['field'] ?? ''); $v = $a['value'] ?? '';
                        if (!in_array($f, self::SET_FIELDS, true)) throw new RuntimeException('the field is ' . implode(' or ', self::SET_FIELDS));
                        // B1: a Done-when carries its cite (the ruling or approval it carries out); a person's tier change rests on its reason when it names no cite
                        if ($cite === '' && !($f === 'tier' && $source === 'page' && $why !== '')) throw new RuntimeException($f === 'done_when' ? 'a field is set with its cite: a Done-when names the ruling or approval it carries out' : 'a field is set with its cite (the ruling, decision or record it rests on)');
                        if ($f === 'done_when') {
                            $v = mb_substr(trim((string) $v), 0, 2000); if ($v === '') throw new RuntimeException('say the Done-when');
                            $old = $tk['done_when'] ?? null; if ($old !== null && trim((string) $old) === $v) throw new RuntimeException('the Done-when is already that');
                            $pdo->prepare('UPDATE support_tickets SET done_when = ? WHERE id = ?')->execute([$v, $ticketId]);
                            $w = 'set done_when: ' . mb_substr($v, 0, 600) . ' (was: ' . (trim((string) $old) !== '' ? mb_substr((string) $old, 0, 600) : 'none set on the ticket') . ')'; $u = ['type' => 'set_field', 'field' => 'done_when', 'old' => $old, 'new' => $v];
                        } else {
                            $v = (int) $v; if (!isset(SupportQueue::TIERS[$v])) throw new RuntimeException('a tier is 1 to 5');
                            $old = (int) $tk['tier']; if ($old === $v) throw new RuntimeException('the tier is already ' . SupportQueue::TIERS[$v]);
                            $pdo->prepare('UPDATE support_tickets SET tier = ? WHERE id = ?')->execute([$v, $ticketId]);
                            $w = 'set tier ' . SupportQueue::TIERS[$old] . ' → ' . SupportQueue::TIERS[$v] . ' (was: ' . SupportQueue::TIERS[$old] . ')'; $u = ['type' => 'set_field', 'field' => 'tier', 'old' => $old, 'new' => $v];
                        }
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, $w . ($cite !== '' ? ' (cite: ' . mb_substr($cite, 0, 300) . ')' : '') . $because, $u);
                        if ($f === 'done_when') $out[count($out) - 1]['verify'] = self::nextVerify($pdo, $ticketId, 'the system', 'its Done-when changed (set by ' . $who . ')', $tz);   // #2263: a Done-when change past Building queues its Verify
                        break;
                    case 'ruling':
                        // B1: the quoted words, who said them and when (a person's ruling names both; code's may leave them out, as A1's did)
                        $txt = self::one((string) ($a['text'] ?? '')); if (mb_strlen($txt) < 4) throw new RuntimeException('say the ruling');
                        $by = mb_substr(self::one((string) ($a['by'] ?? '')), 0, 80); $at = trim((string) ($a['said_at'] ?? ''));
                        $ts = $at !== '' ? strtotime($at) : false; if ($at !== '' && $ts === false) throw new RuntimeException('when it was said is a date and time (2026-12-23 16:50)');
                        if ($source === 'page' && ($by === '' || $ts === false)) throw new RuntimeException('a ruling names who said it and when');
                        if ($ts !== false && $ts > time() + 300) throw new RuntimeException('a ruling is recorded once it was said, not ahead of time');
                        $head = ($by !== '' || $ts !== false) ? 'by ' . ($by !== '' ? $by : 'unnamed') . ($ts !== false ? ', ' . gmdate('Y-m-d\TH:i:s\Z', (int) $ts) : '') . ': ' : '';
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, $head . ($head !== '' ? '"' . mb_substr($txt, 0, 1500) . '"' : mb_substr($txt, 0, 1500)) . ($cite !== '' ? ' (cite: ' . mb_substr($cite, 0, 300) . ')' : '') . $because, ['type' => 'ruling']); break;
                    case 'task_add':
                        $words = self::one((string) ($a['task'] ?? '')); if ($words === '') throw new RuntimeException('Say what the task is.');
                        $ta = (string) ($a['action'] ?? 'task'); if (!isset(self::STEPS[$ta])) $ta = 'task';
                        $ag = self::one((string) ($a['agent'] ?? '')) ?: 'Project Manager';
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, mb_substr($words, 0, 300) . ' (' . $ta . ', ' . $ag . ')');
                        $nid = SupportQueue::addTask($pdo, $ticketId, $words, $ta, $ag, $who, $tz);
                        $out[count($out) - 1]['task'] = $nid; break;
                    case 'task_withdraw':
                        $tid = (int) ($a['task_id'] ?? 0);
                        $t = self::task($pdo, $tid); if (!$t || (int) $t['ticket_id'] !== $ticketId) throw new RuntimeException('That task isn\'t on this ticket.');
                        if ($why === '') throw new RuntimeException('say why it is withdrawn');
                        if (in_array((string) $t['status'], ['Done', 'Withdrawn'], true)) throw new RuntimeException('task #' . $tid . ' is already ' . $t['status']);
                        $pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn', done_at = ?, call_id = '', next_step = ? WHERE id = ?")->execute([self::now(), mb_substr('Withdrawn: ' . $why, 0, 400), $tid]);
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, 'task #' . $tid . ' (' . mb_substr((string) $t['task'], 0, 160) . '): ' . mb_substr($why, 0, 400) . ' (was: ' . $t['status'] . ')',
                            ['type' => 'task_withdraw', 'task_id' => $tid, 'old' => ['status' => (string) $t['status'], 'done_at' => $t['done_at'] ?? null, 'call_id' => (string) ($t['call_id'] ?? ''), 'next_step' => (string) ($t['next_step'] ?? '')]]);
                        SupportQueue::derive($pdo, $ticketId, $who, $tz); break;
                    case 'task_done':
                        $tid = (int) ($a['task_id'] ?? 0); $ev = trim((string) ($a['evidence'] ?? ''));
                        $t = self::task($pdo, $tid); if (!$t) throw new RuntimeException('No such task.');
                        if ((int) $t['ticket_id'] !== $ticketId) throw new RuntimeException('That task isn\'t on this ticket.');
                        if ((string) $t['status'] === 'Withdrawn') throw new RuntimeException('task #' . $tid . ' was withdrawn');
                        SupportQueue::taskDone($pdo, $tid, $ev, $who, $tz, $ticketId);
                        $after = self::task($pdo, $tid);
                        if ((string) ($after['status'] ?? '') !== 'Done') throw new RuntimeException('task #' . $tid . ' stayed ' . ($after['status'] ?? 'missing') . ' (not applied)');
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, 'task #' . $tid . ' Done');
                        self::afterDone($pdo, $tid); break;
                    case 'move':
                        $ev = (string) ($a['event'] ?? ''); $why = self::one((string) ($a['reason'] ?? ''));
                        if ($why === '') throw new RuntimeException('Say why: it is kept on the thread.');
                        $ctx = ['reason' => $why]; foreach (['owner', 'cite', 'kind', 'detail', 'until'] as $c) if (isset($a[$c])) $ctx[$c] = (string) $a[$c];
                        $r = SupportQueue::apply($pdo, $ticketId, $ev, $ctx, $who, $tz);
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, $ev . ': ' . $r['from'] . ' → ' . $r['to']); $out[count($out) - 1]['to'] = $r['to']; break;
                    case 'reply':
                        $body = trim((string) ($a['body'] ?? '')); if ($body === '') throw new RuntimeException('write the reply');
                        $r = SupportQueue::reply($pdo, $ticketId, $body, $who, $tz, self::$replySender);
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, (string) ($r['message'] ?? 'sent')); $out[count($out) - 1]['delivered'] = $r['delivered'] ?? null; break;
                    case 'release':
                        $zip = trim((string) ($a['zip'] ?? '')); if (!preg_match('/^[A-Za-z0-9._-]+\.zip$/', $zip)) throw new RuntimeException('name the release\'s zip');
                        $q = $pdo->prepare("SELECT id FROM support_tasks WHERE ticket_id = ? AND action = 'release' AND status IN ('Queued', 'Running')"); $q->execute([$ticketId]); $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
                        foreach ($ids as $rid) $pdo->prepare("UPDATE support_tasks SET status = 'Queued', call_id = '', next_step = ? WHERE id = ?")->execute([mb_substr('waiting for the byte-checked Live event of ' . $zip, 0, 400), $rid]);
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, $zip . ' sent; ' . ($ids ? 'release task #' . implode(', #', $ids) . ' waits for its Live event' : 'no release task waits on it')); break;
                    case 'question':
                        $tid = (int) ($a['task_id'] ?? 0); $t = self::task($pdo, $tid);
                        if (!$t || (int) $t['ticket_id'] !== $ticketId) throw new RuntimeException('That task isn\'t on this ticket.');
                        if (in_array((string) $t['status'], ['Done', 'Withdrawn'], true)) throw new RuntimeException('task #' . $tid . ' is already ' . $t['status']);
                        $to = mb_substr(self::one((string) ($a['to'] ?? '')), 0, 80); $qu = self::one((string) ($a['question'] ?? '')); $why = self::one((string) ($a['reason'] ?? ''));
                        if ($to === '' || $qu === '') throw new RuntimeException('a question names its one owner (to) and asks one question');
                        $ns = ($why !== '' ? 'No-go: ' . mb_substr($why, 0, 200) . ' · ' : '') . 'Question to ' . $to . ': ' . mb_substr($qu, 0, 300);
                        $pdo->prepare("UPDATE support_tasks SET status = 'No-go', call_id = '', next_step = ? WHERE id = ?")->execute([mb_substr($ns, 0, 400), $tid]);
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, 'task #' . $tid . ' stops: ' . mb_substr($ns, 0, 600) . '. No task is made: the answer is its Run, a change or its withdrawal.');
                        break;
                    case 'undo':
                        $out[] = self::undo($pdo, $ticketId, (int) ($a['line_id'] ?? 0), $why, $who, $source, $tz); break;
                    case 'verify':   // #2263 B2: the code's read of the ticket's Done-when (support_verify.py ticket), code only
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, self::applyVerify($pdo, $ticketId, $a, $who, $source, $tz)); break;
                }
            } catch (Throwable $x) { $out[] = self::said($pdo, $ticketId, $who, $source, $type !== '' ? $type : '(no type)', false, mb_substr($x->getMessage(), 0, 300)); }
        }
        return $out;
    }

    /**
     * #2263 B1: Undo (R23): one set_field, ruling or task_withdraw reversed from its own thread line, which holds the old value. Refused when the
     * line was already undone, or when the value has changed since (undo the later change first). The reversal is its own thread line.
     */
    private static function undo(PDO $pdo, int $ticketId, int $lineId, string $why, string $who, string $source, string $tz): array
    {
        $q = $pdo->prepare('SELECT * FROM support_thread WHERE id = ? AND ticket_id = ?'); $q->execute([$lineId, $ticketId]); $l = $q->fetch(PDO::FETCH_ASSOC);
        if (!$l) throw new RuntimeException('that line isn\'t on this ticket');
        $u = self::undoOf($l); if ($u === null) throw new RuntimeException('that line has nothing to undo');
        if (!empty($u['undone'])) throw new RuntimeException('line #' . $lineId . ' was already undone (line #' . (int) $u['undone'] . ')');
        $tk = SupportQueue::ticket($pdo, $ticketId);
        if ($u['type'] === 'set_field' && ($u['field'] ?? '') === 'done_when') {
            if (trim((string) ($tk['done_when'] ?? '')) !== trim((string) ($u['new'] ?? ''))) throw new RuntimeException('the Done-when has changed since: undo the later change first');
            $pdo->prepare('UPDATE support_tickets SET done_when = ? WHERE id = ?')->execute([$u['old'], $ticketId]);
            $w = 'Done-when back to ' . (trim((string) $u['old']) !== '' ? mb_substr((string) $u['old'], 0, 600) : 'none set on the ticket');
        } elseif ($u['type'] === 'set_field' && ($u['field'] ?? '') === 'tier') {
            if ((int) $tk['tier'] !== (int) $u['new']) throw new RuntimeException('the tier has changed since: undo the later change first');
            $pdo->prepare('UPDATE support_tickets SET tier = ? WHERE id = ?')->execute([(int) $u['old'], $ticketId]);
            $w = 'tier back to ' . SupportQueue::TIERS[(int) $u['old']] . ' (was: ' . SupportQueue::TIERS[(int) $u['new']] . ')';
        } elseif ($u['type'] === 'task_withdraw') {
            $t = self::task($pdo, (int) $u['task_id']); if (!$t || (string) $t['status'] !== 'Withdrawn') throw new RuntimeException('task #' . (int) $u['task_id'] . ' is no longer Withdrawn');
            $o = (array) ($u['old'] ?? []);
            $pdo->prepare('UPDATE support_tasks SET status = ?, done_at = ?, call_id = ?, next_step = ? WHERE id = ?')->execute([(string) ($o['status'] ?? 'Queued'), $o['done_at'] ?? null, (string) ($o['call_id'] ?? ''), (string) ($o['next_step'] ?? ''), (int) $u['task_id']]);
            $w = 'task #' . (int) $u['task_id'] . ' back to ' . ($o['status'] ?? 'Queued');
        } elseif ($u['type'] === 'ruling') {
            $w = 'the ruling is withdrawn (it no longer goes in the packet)';
        } else throw new RuntimeException('that line has nothing to undo');
        $r = self::said($pdo, $ticketId, $who, $source, 'undo', true, 'line #' . $lineId . ': ' . $w . ($why !== '' ? ' (why: ' . mb_substr($why, 0, 400) . ')' : ''));
        $u['undone'] = (int) ($r['line_id'] ?? 0) ?: -1; $u['undone_at'] = self::now();
        $pdo->prepare('UPDATE support_thread SET undo_data = ? WHERE id = ?')->execute([json_encode($u, JSON_UNESCAPED_UNICODE), $lineId]);
        if ($u['type'] === 'task_withdraw') SupportQueue::derive($pdo, $ticketId, $who, $tz);
        if ($u['type'] === 'set_field' && ($u['field'] ?? '') === 'done_when') $r['verify'] = self::nextVerify($pdo, $ticketId, 'the system', 'its Done-when changed back (undo by ' . $who . ')', $tz);   // #2263: so is its Undo
        return $r;
    }

    /**
     * A runner's result (the return contract): {task, ticket?, outcome: done|nogo|question, evidence, actions?, to?, question?}. The actions go
     * through applyActions; then done finishes the task (if an action did not), nogo is the stop rule (once more, then one question), and a
     * question stops it with ONE question to a named owner through the applier, no task made (#2263 A2). Returns words; throws on a malformed result.
     */
    public static function applyResult(PDO $pdo, array $m, string $who, string $source = 'agent'): string
    {
        $tid = (int) ($m['task'] ?? 0); $t = self::task($pdo, $tid); if (!$t) throw new RuntimeException('no such task #' . $tid);
        if ((int) ($m['ticket'] ?? 0) > 0 && (int) $m['ticket'] !== (int) $t['ticket_id']) throw new RuntimeException('task #' . $tid . ' is not on ticket ' . (int) $m['ticket']);
        $outcome = (string) ($m['outcome'] ?? ''); if (!in_array($outcome, self::OUTCOMES, true)) throw new RuntimeException('the outcome is done, nogo or question');
        $ev = trim((string) ($m['evidence'] ?? '')); if ($ev === '') throw new RuntimeException('no evidence: a result carries what was checked and the proof');
        $kid = (int) $t['ticket_id']; $acts = is_array($m['actions'] ?? null) ? array_values($m['actions']) : [];
        $res = self::applyActions($pdo, $kid, $acts, $who, $source);
        $n = count(array_filter($res, fn ($r) => $r['ok'])); $words = $acts ? $n . ' of ' . count($acts) . ' actions applied' : 'no actions';
        $t = self::task($pdo, $tid);
        if ($outcome === 'done') {
            if (!in_array((string) $t['status'], ['Done', 'Withdrawn'], true)) { $r = self::applyActions($pdo, $kid, [['type' => 'task_done', 'task_id' => $tid, 'evidence' => $ev]], $who, $source); if (!$r[0]['ok']) throw new RuntimeException('task #' . $tid . ' not done: ' . $r[0]['line']); }
            return 'task #' . $tid . ' Done; ' . $words;
        }
        $ticket = SupportQueue::ticket($pdo, $kid);
        if ($outcome === 'nogo') return 'task #' . $tid . ' ' . self::onCannot($pdo, $tid, $ev, $who) . '; ' . $words;
        $to = self::one((string) ($m['to'] ?? '')); $qu = self::one((string) ($m['question'] ?? ''));
        if ($to === '' || $qu === '') throw new RuntimeException('a question names its one owner (--to) and asks one question (--question)');
        SupportQueue::line($pdo, $kid, 'action', $who, 'Evidence for its question (task #' . $tid . ': ' . mb_substr((string) $t['task'], 0, 160) . '): ' . mb_substr($ev, 0, 600), '', '', '', null, '', $ev);
        $r = self::applyActions($pdo, $kid, [['type' => 'question', 'task_id' => $tid, 'to' => $to, 'question' => $qu]], $who, $source);   // the one applier; no task is made
        if (!$r[0]['ok']) throw new RuntimeException('task #' . $tid . '\'s question was not applied: ' . $r[0]['line']);
        return 'task #' . $tid . ' asks ' . $to . ' one question; ' . $words;
    }

    /** A failure's payload for the intake door (FAILURE-IS-A-TICKET); its callers send it in a try. */
    private static function failPayload(string $id, string $what, string $detail): array
    {
        require_once __DIR__ . '/SupportIntake.php';
        return ['id' => $id, 'what' => $what, 'detail' => mb_substr($detail, 0, 600), 'component' => 'support-queue'];
    }

    /** A move that was not applied is an alert on its ticket (once per move): a thread line and, where the Control board is, its alarm. */
    private static function alertMove(PDO $pdo, int $ticket, string $key, string $what): void
    {
        try {
            if ($ticket > 0 && SupportQueue::ticket($pdo, $ticket)) {
                $q = $pdo->prepare('SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE ?'); $q->execute([$ticket, 'Alert: ' . $key . ' %']);
                if ((int) $q->fetchColumn() > 0) return;
                SupportQueue::line($pdo, $ticket, 'action', 'the system', mb_substr('Alert: ' . $key . ' was not applied: ' . $what . '. Next: the Project Manager reads it and records the result again with support_move.py result.', 0, 1000));
                $tk = SupportQueue::ticket($pdo, $ticket);
                if (is_file(__DIR__ . '/ControlAlarms.php')) { require_once __DIR__ . '/ControlAlarms.php'; ControlAlarms::raise($pdo, 'support:move:' . $key, 'support queue', 'high', 'process', 'A support move was not applied', mb_substr($key . ': ' . $what, 0, 400), 'Open the ticket and record the result again', (string) ($tk['ticket_no'] ?? ''), [], true, true, 'support-queue'); require_once __DIR__ . '/SupportIntake.php'; if (isset((SupportIntake::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', self::failPayload('support-move-' . substr(md5($key), 0, 12), 'A support move was not applied', $key . ' on ' . ($tk['ticket_no'] ?? '#' . $ticket) . ': ' . mb_substr($what, 0, 200) . '. Next: the Project Manager reads the ticket and records the result again with support_move.py result.'), $pdo); }
                return;
            }
            require_once __DIR__ . '/SupportIntake.php'; SupportIntake::noGo($pdo, $key . ' was not applied: ' . mb_substr($what, 0, 200), 'fix the move in releases/support-moves.json (give it a new n) and push');
        } catch (Throwable $x) { self::$lastError = $x->getMessage(); }
    }

    /** releases/support-moves.json (written by tools/page-audit/support_move.py) applied on the push's ping. Returns one line per move applied or refused. */
    public static function fromGit(PDO $pdo, ?string $json = null): array
    {
        require_once __DIR__ . '/SupportQueue.php';   // queue-pull.php loads only this file: without it every support move stopped here ("Class SupportQueue not found", queue-ping 2026-12-19 03:47 UTC, move 20598)
        SupportQueue::ensure($pdo);
        if ($json === null) { require_once __DIR__ . '/DocsRepo.php'; $json = DocsRepo::now(self::MOVES_FILE); }
        $d = $json !== null ? json_decode($json, true) : null;
        if (!is_array($d) || !is_array($d['moves'] ?? null)) return [];
        $done = []; foreach ($pdo->query('SELECT n, task_id FROM support_moves_applied')->fetchAll(PDO::FETCH_NUM) as [$an, $at]) $done[(int) $an] = (int) $at;
        // #2263 Release A: a move is never lost in silence. One with no n, or an n another move in the file also holds, or an n already applied
        // for a different task, is an alert on its ticket (each once); the moves are written by support_move.py on main now, so n is never reused.
        $seen = [];
        foreach ($d['moves'] as $m) {
            if (!is_array($m)) continue;
            $mt = (int) ($m['task'] ?? 0); $mk = (int) ($m['ticket'] ?? 0); $mn = (int) ($m['n'] ?? 0);
            if ($mn < 1) { self::alertMove($pdo, $mk, 'support move (task #' . $mt . ', no n)', 'it has no n, so it is never applied'); continue; }
            if (isset($seen[$mn]) && $seen[$mn] !== $mt) self::alertMove($pdo, $mk, 'support move ' . $mn . ' (task #' . $mt . ')', 'another move in the file holds n ' . $mn);
            elseif (isset($done[$mn]) && $done[$mn] > 0 && $mt > 0 && $done[$mn] !== $mt) self::alertMove($pdo, $mk, 'support move ' . $mn . ' (task #' . $mt . ')', 'n ' . $mn . ' was already applied for task #' . $done[$mn]);
            $seen[$mn] = $mt;
        }
        $moves = array_filter($d['moves'], fn ($m) => is_array($m) && (int) ($m['n'] ?? 0) > 0 && !isset($done[(int) $m['n']]));
        usort($moves, fn ($a, $b) => (int) $a['n'] <=> (int) $b['n']);
        $out = [];
        foreach (array_slice($moves, 0, 50) as $m) {
            $n = (int) $m['n']; $tid = (int) ($m['task'] ?? 0); $who = mb_substr(self::one((string) ($m['session'] ?? '')), 0, 80);
            try { $pdo->prepare('INSERT INTO support_moves_applied (n, at, task_id) VALUES (?, ?, ?)')->execute([$n, self::now(), $tid ?: null]); } catch (Throwable $x) { continue; }   // claimed first
            try {
                $event = (string) ($m['event'] ?? '');
                if ($who === '') throw new RuntimeException('no session named');
                if (trim((string) ($m['evidence'] ?? $m['why'] ?? '')) === '') throw new RuntimeException('no evidence: a task is done with its evidence (a cannot, with its why; a start, with its run)');
                if ($event === 'release_live' || $event === 'verify') $res = self::onWork($pdo, $event, $m, $who);   // r5t: a release went live, or its Verify gave Go or No-go
                elseif ($event === 'cannot') $res = 'applied: ' . self::onCannot($pdo, $tid, (string) ($m['why'] ?? $m['evidence'] ?? ''), $who);
                elseif ($event === 'result') $res = 'applied: ' . self::applyResult($pdo, $m, $who, 'agent');   // #2263 Release A: the return contract
                elseif ($event === 'started') $res = 'applied: ' . self::onStarted($pdo, $m, $who);
                elseif ($event === 'verify_ticket') {   // #2263 B2: support_verify.py ticket's per-item results, through the one applier (code)
                    $r = self::applyActions($pdo, (int) ($m['ticket'] ?? 0), [['type' => 'verify', 'call' => (string) ($m['call'] ?? ''), 'run' => (string) ($m['run'] ?? ''), 'by' => (string) ($m['by'] ?? ''), 'items' => (array) ($m['items'] ?? [])]], $who, 'code');
                    if (!$r[0]['ok']) throw new RuntimeException(preg_replace('/^Refused \(.*?\): verify: /', '', $r[0]['line']));
                    $res = 'applied: ' . preg_replace('/^Applied \(.*?\): verify: /', '', $r[0]['line']);
                }   // #2263 A2: the run's own start (support-task.yml's first step)
                elseif ($event !== 'task_done') throw new RuntimeException('unknown event "' . $event . '"');
                else {   // the old form, through the one applier
                    $task = self::task($pdo, $tid); if (!$task) throw new RuntimeException('no such task #' . $tid);
                    if ((int) ($m['ticket'] ?? 0) > 0 && (int) $m['ticket'] !== (int) $task['ticket_id']) throw new RuntimeException('That task isn\'t on this ticket.');
                    $r = self::applyActions($pdo, (int) $task['ticket_id'], [['type' => 'task_done', 'task_id' => $tid, 'evidence' => (string) $m['evidence']]], $who, 'agent');
                    if (!$r[0]['ok']) throw new RuntimeException(preg_replace('/^Refused \([^)]*\): task_done: /', '', $r[0]['line']));
                    $res = 'applied: task #' . $tid . ' Done';
                }
            } catch (Throwable $x) {
                $res = 'refused: ' . mb_substr($x->getMessage(), 0, 200);
                $tk = (int) ($m['ticket'] ?? 0); if ($tk < 1 && $tid > 0) { $tt = self::task($pdo, $tid); $tk = (int) ($tt['ticket_id'] ?? 0); }
                self::alertMove($pdo, $tk, 'support move ' . $n . ' (task #' . $tid . ')', $res);
            }
            $line = 'Support move ' . $n . ' (' . $who . '): ' . $res;
            $pdo->prepare('UPDATE support_moves_applied SET result = ? WHERE n = ?')->execute([mb_substr($line, 0, 400), $n]);
            $out[] = $line;
        }
        return $out;
    }
}
