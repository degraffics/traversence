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
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;

    private static function now(): string { return gmdate('Y-m-d H:i:s'); }

    /**
     * Jason, 2026-12-23 ~15:40 UTC: "We need all task activity to stop, so pause them." While app/data/support-paused.json is there no
     * support task is run (no session, Batch or build job is started), the sweep, the lost-call retries and the watchdog do nothing, and no
     * hand-off is made; results already sent are still applied, and new tasks wait Open. Resume: a release that removes the file; the
     * clock's next sweep then runs every Open task. Its reason shows on the ticket page's tasks as their next step.
     */
    public static function paused(): string
    {
        $f = dirname(__DIR__) . '/data/support-paused.json';
        if (!is_file($f)) return '';
        $d = json_decode((string) file_get_contents($f), true);
        return 'paused: ' . mb_substr(trim((string) ($d['why'] ?? 'the support queue is paused')), 0, 200);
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

    /** The event: a task was created. Returns what happened in words. Never throws: a failure becomes a Blocked task with its No-go. */
    public static function onTask(PDO $pdo, int $taskId, string $tz = ''): string
    {
        $t = self::task($pdo, $taskId);
        if (!$t) return 'no such task';
        if ((string) $t['status'] !== 'Open') return 'already ' . $t['status'];
        if (($pz = self::paused()) !== '') { $pdo->prepare("UPDATE support_tasks SET next_step = ? WHERE id = ? AND status = 'Open'")->execute([mb_substr('Waiting: the support queue is ' . $pz, 0, 400), $taskId]); return $pz; }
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
        if (self::$sender !== null) $why = (string) (self::$sender)('support-task', $payload);
        else { require_once __DIR__ . '/AuditClock.php'; $why = (string) AuditClock::askGitHub('support-task', $payload); }
        if ($why !== '') return self::block($pdo, $t, $ticket, 'the call to ' . $t['agent'] . '\'s session did not start (' . mb_substr($why, 0, 120) . ')', 'the Project Manager starts it again, the Project Manager, ' . self::NEXT_TIME, $tz);
        $pdo->prepare("UPDATE support_tasks SET status = 'Working', call_id = ?, next_step = '' WHERE id = ?")->execute([$call, (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Running: ' . $t['task'] . ' (' . $t['agent'] . ', call ' . $call . ').', '', '', $tz);
        self::ran($pdo, $ticket);
        SupportQueue::derive($pdo, (int) $ticket['id'], 'the system', $tz);   // r5t: a task under way picks an Incoming ticket up
        return 'running ' . $call;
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
        $pdo->prepare("UPDATE support_tasks SET status = 'Working', call_id = ?, next_step = 'by the Batch lane (the plan is out)' WHERE id = ?")->execute([$call, (int) $t['id']]);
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
            $q = $pdo->prepare("SELECT * FROM support_tasks WHERE call_id = ? AND status = 'Working' ORDER BY id DESC LIMIT 1"); $q->execute([$call]);
            $t = $q->fetch(PDO::FETCH_ASSOC);
            if (!$t) return 'Batch answer ' . $call . ': no Working task holds this call (already done or taken back).';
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
        $pdo->prepare("UPDATE support_tasks SET status = 'Working', next_step = ? WHERE id = ?")->execute([mb_substr('waiting for ' . $for, 0, 400), (int) $t['id']]);
        self::ran($pdo, $ticket);
        SupportQueue::derive($pdo, (int) $ticket['id'], 'the system', $tz);
        return 'waiting';
    }

    private static function block(PDO $pdo, array $t, array $ticket, string $why, string $next, string $tz): string
    {
        $line = 'No-go: ' . $why . ' · Next: ' . $next;
        $pdo->prepare("UPDATE support_tasks SET status = 'Blocked', next_step = ? WHERE id = ?")->execute([mb_substr($line, 0, 400), (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', mb_substr($line, 0, 400) . ' (task: ' . $t['task'] . ')', '', '', $tz);
        return 'blocked; ' . self::handOff($pdo, $t, $ticket, $why, $tz);   // Jason, 2026-12-23: a No-go is a hand-off, never a stop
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
        $pdo->prepare("UPDATE support_tasks SET status = 'Blocked', next_step = ? WHERE id = ?")->execute([mb_substr($line, 0, 400), (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', mb_substr($line, 0, 400) . ' (task: ' . $t['task'] . ')', '', '', $tz);
        if ($no === '') { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::noGo($pdo, 'no runner for ' . $t['agent'] . ' (' . $t['action'] . ')', 'open its runner ticket through intake (the system source, r5e)'); }
        return 'no runner; ' . self::handOff($pdo, $t, $ticket, 'no runner for ' . $t['agent'] . ' (' . $t['action'] . ')', $tz);
    }

    /** A Blocked task run again (the Run button). */
    public static function rerun(PDO $pdo, int $taskId, int $ticket, string $tz = ''): string
    {
        $t = self::task($pdo, $taskId);
        if (!$t || ($ticket > 0 && (int) $t['ticket_id'] !== $ticket)) throw new RuntimeException('No such task on this ticket.');
        if ((string) $t['status'] !== 'Blocked') throw new RuntimeException('Only a task that stopped (No-go) is run again.');
        $pdo->prepare("UPDATE support_tasks SET status = 'Open', next_step = '', call_id = '' WHERE id = ?")->execute([$taskId]);
        return 'Run: ' . self::onTask($pdo, $taskId, $tz) . '.';
    }

    /** Catch-up: tasks still Open (made before their runner existed) are run now. */
    public static function sweep(PDO $pdo, int $limit = 50): int
    {
        if (self::paused() !== '') return 0;
        SupportQueue::ensure($pdo);
        $ids = $pdo->query("SELECT t.id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Open' AND k.status <> 'Closed' AND k.merged_into IS NULL ORDER BY t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) self::onTask($pdo, (int) $id);
        return count($ids) + self::reclaim($pdo) + self::lostCalls($pdo) + self::watchdog($pdo);
    }

    /**
     * r5h: a Diagnosing task that stopped or never came back is run again by code, once, when code can settle it now (the catch-up for tickets made before r5t and r5h):
     * 'Confirm category and area' sitting Working on a session call that never returned, and a Diagnostic that gave No-go on its first run (the ADR check is read again;
     * a second No-go stays for the Project Manager). Returns how many were run.
     */
    // ---- No dead ends (Jason, 2026-12-23: "every task requires a response and zero dead-end") --------------------------------------------------
    // Every stopped task is handed to its next owner at once, as a task that runs (a session, or the Batch lane while the plan is out): the
    // Project Manager first, then the CEO; past them an alarm is raised on the Control board with the ticket opened through intake. When the
    // owner's task is done the stopped task runs again with that answer in its brief. The watchdog (each clock run) finds any task or ticket
    // left with nothing running for it and starts its exit. tools/support-step5-tests/no_dead_ends.php checks every state's exit.

    /** The owners a stopped task is handed to, in order; past the last, the alarm. */
    public const HAND_OFF = ['Project Manager', 'CEO'];
    /** A task waiting on an event (a release's Live) is handed off after this many hours with nothing heard. */
    public const WAIT_HOURS = 24;
    /** The words a stopped task's next step carries while its resolving task runs. */
    public const WAITING = 'waiting on its resolving task';

    /** The resolving tasks already made for a task (their text starts "Resolve task #<id>:"), oldest first. */
    public static function resolvers(PDO $pdo, int $taskId): array
    {
        $q = $pdo->prepare('SELECT * FROM support_tasks WHERE task LIKE ? ORDER BY id'); $q->execute(['Resolve task #' . $taskId . ':%']);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** The task a resolving task is for, or 0. */
    public static function parentOf(array $t): int { return preg_match('/^Resolve task #(\d+):/', (string) $t['task'], $m) ? (int) $m[1] : 0; }

    /** A stopped task goes to its next owner as a task that runs now. Returns what happened, in words. Never throws. */
    public static function handOff(PDO $pdo, array $t, array $ticket, string $why, string $tz = ''): string
    {
        if (($pz = self::paused()) !== '') return 'not handed off: the support queue is ' . $pz . '; the watchdog hands it off when it resumes';
        if ($pdo->inTransaction()) return 'the watchdog hands it off at the clock\'s next run (a caller\'s transaction is open)';   // starting a run inside it would end it (DDL commits)
        try {
            $root = $t; $guard = 0;   // a resolving task that stops is the same problem one level up: its owner is the next in HAND_OFF
            while (($p = self::parentOf($root)) > 0 && $guard++ < 5) { $up = self::task($pdo, $p); if (!$up) break; $root = $up; }
            $level = $guard > 0 ? $guard : count(self::resolvers($pdo, (int) $t['id']));
            foreach (self::resolvers($pdo, (int) $t['id']) as $r) if (in_array((string) $r['status'], ['Open', 'Working'], true)) return 'its resolving task #' . (int) $r['id'] . ' is already running';
            if ((string) $ticket['status'] === 'Closed') return 'the ticket is closed';
            if ($level >= count(self::HAND_OFF)) return self::alarm($pdo, $t, $ticket, $why);
            $owner = self::HAND_OFF[$level];
            $cur = (string) (self::task($pdo, (int) $t['id'])['next_step'] ?? '');
            $pdo->prepare('UPDATE support_tasks SET next_step = ? WHERE id = ?')->execute([mb_substr(($cur !== '' ? mb_substr($cur, 0, 280) . ' · ' : '') . self::WAITING . ' (' . $owner . ')', 0, 400), (int) $t['id']]);
            $rid = SupportQueue::addTask($pdo, (int) $ticket['id'], 'Resolve task #' . (int) $t['id'] . ': ' . mb_substr(self::one((string) $t['task']), 0, 120) . ' stopped (' . mb_substr(self::one($why), 0, 160) . '). Decide: run it again with what it needs, change it, or replace it with the right task.', 'decide', $owner, 'the system', $tz);
            return 'handed to the ' . $owner . ' (task #' . $rid . ')';
        } catch (Throwable $x) { return self::alarm($pdo, $t, $ticket, $why . '; the hand-off failed: ' . $x->getMessage()); }
    }

    /** A stuck task is also a ticket through the intake door (FAILURE-IS-A-TICKET), when the door has its system source. Never throws. */
    private static function ticketEvent(PDO $pdo, array $t, string $what): void
    {
        try { require_once __DIR__ . '/SupportIntake.php'; if (isset((SupportIntake::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', ['id' => 'stuck-task-' . (int) $t['id'], 'what' => 'A support task is stuck', 'detail' => $what . '. Next: open the ticket and decide the task (run it again, change it or replace it); the watchdog raises it again in ' . self::WAIT_HOURS . ' hours.', 'component' => 'support-queue'], $pdo); }
        catch (Throwable $x) { self::$lastError = $x->getMessage(); }
    }

    /** Past every owner: an alarm on the Control board (its Pulse case), the ticket's thread says so. The watchdog tries the hand-off again in a day. */
    private static function alarm(PDO $pdo, array $t, array $ticket, string $why): string
    {
        $what = 'Task #' . (int) $t['id'] . ' on ' . $ticket['ticket_no'] . ' stopped and neither the Project Manager nor the CEO resolved it: ' . mb_substr(self::one($why), 0, 200);
        try {
            if (is_file(__DIR__ . '/ControlAlarms.php')) { require_once __DIR__ . '/ControlAlarms.php'; ControlAlarms::raise($pdo, 'support:task:' . (int) $t['id'], 'support queue', 'high', 'process', 'A support task is stuck', $what, 'Open the ticket and decide the task: run it again, change it or replace it', $ticket['ticket_no'], [], true, true, 'support-queue'); self::ticketEvent($pdo, $t, $what); }
            $pdo->prepare('UPDATE support_tasks SET next_step = ? WHERE id = ?')->execute([mb_substr('Alarm raised ' . gmdate('Y-m-d H:i') . ': ' . $what, 0, 400), (int) $t['id']]);
            SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Alarm raised: ' . $what . '. The hand-off is tried again in ' . self::WAIT_HOURS . ' hours.', '', '', '');
        } catch (Throwable $x) { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::noGo($pdo, $what, 'the session manager reads the Control log; ' . $x->getMessage()); }
        return 'alarm raised';
    }

    /** A resolving task is done: the stopped task runs again with its answer (the event; the watchdog catches a missed one). Returns the tasks rerun. */
    public static function afterResolved(PDO $pdo, int $doneId): int
    {
        $r = self::task($pdo, $doneId); if (!$r || (string) $r['status'] !== 'Done') return 0;
        $p = self::parentOf($r); $t = $p > 0 ? self::task($pdo, $p) : null;
        if (!$t || (string) $t['status'] !== 'Blocked' || strpos((string) $t['next_step'], self::WAITING) === false) return 0;
        $pdo->prepare("UPDATE support_tasks SET status = 'Open', call_id = '', next_step = ? WHERE id = ?")->execute([mb_substr('after task #' . $doneId . ' (' . $r['agent'] . '): ' . self::one((string) $r['evidence']), 0, 400), $p]);
        SupportQueue::line($pdo, (int) $t['ticket_id'], 'action', 'the system', 'Task #' . $p . ' runs again after its resolving task #' . $doneId . ' (' . $r['agent'] . ').', '', '', '');
        self::onTask($pdo, $p); return 1;
    }

    /** A "cannot" from a session (support_move.py cannot): the task is stopped with its reason and handed off. */
    public static function onCannot(PDO $pdo, int $taskId, string $why, string $who): string
    {
        $t = self::task($pdo, $taskId); if (!$t) throw new RuntimeException('no such task #' . $taskId);
        if (!in_array((string) $t['status'], ['Working', 'Open'], true)) return 'task #' . $taskId . ' is ' . $t['status'] . ': nothing to hand off';
        $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if (!$ticket) throw new RuntimeException('no ticket for task #' . $taskId);
        return 'task #' . $taskId . ' ' . self::block($pdo, $t, $ticket, $who . ' could not do it: ' . mb_substr(self::one($why), 0, 200), 'its next owner rules on it', '');
    }

    /**
     * The watchdog (each clock run): every state with nothing running for it starts its exit. A Blocked task with no resolving task running is
     * handed off (or rerun when its resolver is done); a task waiting on an event past WAIT_HOURS is handed off; an Escalated ticket whose
     * question no task is asking gets the CEO's task to answer it. Returns the exits started.
     */
    public static function watchdog(PDO $pdo, int $limit = 30): int
    {
        $n = 0; $day = gmdate('Y-m-d H:i:s', time() - self::WAIT_HOURS * 3600);
        $rows = $pdo->query("SELECT t.* FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Blocked' AND k.status <> 'Closed' AND k.merged_into IS NULL ORDER BY t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $t) {
            $rs = self::resolvers($pdo, (int) $t['id']); $last = $rs ? end($rs) : null;
            if ($last && in_array((string) $last['status'], ['Open', 'Working'], true)) continue;
            if ($last && (string) $last['status'] === 'Done' && strpos((string) $t['next_step'], self::WAITING) !== false) { $n += self::afterResolved($pdo, (int) $last['id']); continue; }
            if (preg_match('/Alarm raised (\d{4}-\d{2}-\d{2} \d{2}:\d{2})/', (string) $t['next_step'], $am) && $am[1] . ':00' > $day) continue;   // an alarm is tried again after WAIT_HOURS
            $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if (!$ticket) continue;
            self::handOff($pdo, $t, $ticket, (string) $t['next_step'] ?: 'it stopped with no reason kept'); $n++;
        }
        $q = $pdo->prepare("SELECT t.* FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Working' AND t.call_id = '' AND t.next_step LIKE 'waiting for %' AND k.status <> 'Closed' AND k.status_at < ? ORDER BY t.id LIMIT " . (int) $limit); $q->execute([$day]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if (!$ticket) continue;
            self::block($pdo, $t, $ticket, 'nothing was heard in ' . self::WAIT_HOURS . ' hours (' . self::one((string) $t['next_step']) . ')', 'its next owner rules on it', ''); $n++;
        }
        foreach ($pdo->query("SELECT * FROM support_tickets WHERE status = 'Escalated' AND merged_into IS NULL LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_ASSOC) as $k) {
            if (!SupportQueue::questionOpen($pdo, $k)) continue;
            $o = $pdo->prepare("SELECT COUNT(*) FROM support_tasks WHERE ticket_id = ? AND task LIKE 'Answer the escalation%' AND status IN ('Open', 'Working', 'Blocked')"); $o->execute([(int) $k['id']]);   // a Blocked one has its own hand-off
            if ((int) $o->fetchColumn() > 0) continue;
            SupportQueue::addTask($pdo, (int) $k['id'], 'Answer the escalation: read the ticket\'s open question and its thread, decide it within your authority (Tier ' . (int) $k['tier'] . '; a Founder ruling goes to Jason as a Decision Brief through you), record the answer, and the work goes on.', 'decide', 'CEO', 'the system'); $n++;
        }
        return $n;
    }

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
        try { self::afterResolved($pdo, $doneId); self::afterAnswered($pdo, $doneId); }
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
        if ($why !== '') return self::block($pdo, $t, $ticket, 'the build job was not sent (' . mb_substr($why, 0, 160) . ')', 'its next owner rules on it', $tz);
        $pdo->prepare("UPDATE support_tasks SET status = 'Working', call_id = ?, next_step = 'built by the site\'s release job (Batch)' WHERE id = ?")->execute([$call, (int) $t['id']]);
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
        $q = $pdo->prepare("SELECT * FROM support_tasks WHERE call_id = ? AND status = 'Working' LIMIT 1"); $q->execute([$call]); $t = $q->fetch(PDO::FETCH_ASSOC);
        if (!$t) return;
        if ($sent) { self::applyActions($pdo, (int) $t['ticket_id'], [['type' => 'task_done', 'task_id' => (int) $t['id'], 'evidence' => 'Built by the site\'s release job: ' . mb_substr($line, 0, 600)]], 'the site (release job)', 'code'); return; }   // the one applier
        $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']); if ($ticket) self::block($pdo, $t, $ticket, 'the release job could not build it: ' . mb_substr($line, 0, 200), 'its next owner rules on it', '');
    }

    /** A session or Batch call that never recorded its result is tried again after this many minutes (its run's limit is 20). */
    public const LOST_CALL_MIN = 90;
    /** How many times a lost call is tried again before the task is handed to the Project Manager's own task. */
    public const LOST_CALL_TRIES = 2;

    /**
     * Jason, 2026-12-23 (nothing moved for 3.5 days): tasks 43-47 and 64 were sent to sessions on 19 Dec, the runs ended without recording a
     * result, and the tasks stayed Working with nothing to wake them. A task Working on a call older than LOST_CALL_MIN with no result is
     * sent again (a new call, by a session or the Batch lane), at most LOST_CALL_TRIES times, each said on the thread; then it is Open for
     * the Project Manager with why. Returns the tasks sent again.
     */
    public static function lostCalls(PDO $pdo, int $limit = 20): int
    {
        $old = gmdate('Y-m-d H:i:s', time() - self::LOST_CALL_MIN * 60); $n = 0;
        $q = $pdo->prepare("SELECT t.id, t.ticket_id, t.call_id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Working' AND t.call_id LIKE 'st-%' AND k.status <> 'Closed' AND k.merged_into IS NULL ORDER BY t.id LIMIT " . (int) $limit);
        $q->execute();
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $at = DateTime::createFromFormat('ymdHis', (string) substr((string) $r['call_id'], strrpos((string) $r['call_id'], '-') + 1), new DateTimeZone('UTC'));
            if (!$at || $at->format('Y-m-d H:i:s') > $old) continue;
            $c = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE ?"); $c->execute([(int) $r['ticket_id'], 'Sent again: task #' . (int) $r['id'] . ' %']);
            $tries = (int) $c->fetchColumn();
            if ($tries >= self::LOST_CALL_TRIES) {
                $task = self::task($pdo, (int) $r['id']); $tk = SupportQueue::ticket($pdo, (int) $r['ticket_id']);
                if ($task && $tk) self::block($pdo, $task, $tk, 'its call returned no result ' . ($tries + 1) . ' times', 'its next owner rules on it', '');
                continue;
            }
            SupportQueue::line($pdo, (int) $r['ticket_id'], 'action', 'the system', 'Sent again: task #' . (int) $r['id'] . ' (call ' . $r['call_id'] . ' returned no result in ' . self::LOST_CALL_MIN . ' minutes).', '', '', '');
            $pdo->prepare("UPDATE support_tasks SET status = 'Open', call_id = '', next_step = '' WHERE id = ?")->execute([(int) $r['id']]);
            self::onTask($pdo, (int) $r['id']); $n++;
        }
        return $n;
    }

    public static function reclaim(PDO $pdo, int $limit = 50): int
    {
        $rows = $pdo->query("SELECT t.id, t.task, t.status, t.ticket_id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.action = 'diagnose' AND t.status IN ('Working', 'Blocked') AND k.status = 'Diagnosing' AND k.merged_into IS NULL ORDER BY t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_ASSOC);
        $n = 0;
        foreach ($rows as $r) {
            $id = (int) $r['id']; $task = self::task($pdo, $id); $ticket = SupportQueue::ticket($pdo, (int) $r['ticket_id']);
            if (!$task || !$ticket) continue;
            if (stripos((string) $r['task'], 'confirm category') === 0 && $r['status'] === 'Working') { if (self::runCode($pdo, $task, $ticket) === '') continue; }
            elseif (preg_match('/^ADR (check|and duplicate check)/i', (string) $r['task']) && $r['status'] === 'Blocked' && strpos((string) $task['next_step'], 'the Diagnostic gave No-go') !== false) {
                $c = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE 'Diagnostic run %: ADR check%'"); $c->execute([(int) $r['ticket_id']]);
                if ((int) $c->fetchColumn() >= 2) continue;
            } else continue;
            $pdo->prepare("UPDATE support_tasks SET status = 'Open', next_step = '', call_id = '' WHERE id = ?")->execute([$id]);
            self::onTask($pdo, $id); $n++;
        }
        return $n;
    }

    /** The Agent column's true state (never a bare role): running, Done with evidence, or No-go with its next step. */
    public static function agentLine(array $k): string
    {
        $role = (string) $k['agent']; $st = (string) $k['status'];
        if ($st === 'Done') return 'Done · ' . self::one((string) ($k['evidence'] ?? ''));
        if ($st === 'Blocked') return (string) ($k['next_step'] ?? '') !== '' ? (string) $k['next_step'] : 'No-go: not run · Next: the Project Manager reads the thread, the Project Manager, ' . self::NEXT_TIME;
        if ($st === 'Working') return $role . ' · ' . ((string) ($k['call_id'] ?? '') !== '' ? 'running (call ' . $k['call_id'] . ')' : (string) ($k['next_step'] ?? 'running'));
        return $role . ' · starting';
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
            if ($event === 'release_live') { $n = SupportQueue::finish($pdo, $id, 'release', $ev, $who); $out[] = $r['ticket_no'] . ': ' . $n . ' release task' . ($n === 1 ? '' : 's') . ' done'; continue; }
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

    // ---- The task contract (#2263 Release A; decisions/0184 §5, note of 2026-12-23: Receive, Process, Deliver, Reflect) --------------------------
    // A runner gets the whole packet (packet()); it returns {task, outcome: done|nogo|question, evidence, actions: [...]} (support_move.py result);
    // every typed action from a person (api/support.php), code or an agent goes through applyActions(), each applied or refused with a thread line.

    /** The typed actions the one applier takes. */
    public const ACTION_TYPES = ['set_field', 'ruling', 'task_add', 'task_withdraw', 'task_done', 'move', 'reply', 'release'];
    /** A result's outcomes. */
    public const OUTCOMES = ['done', 'nogo', 'question'];
    /** The ticket fields a set_field action may set, each with a cite. */
    public const SET_FIELDS = ['done_when', 'tier'];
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
    private static function said(PDO $pdo, int $ticket, string $who, string $source, string $type, bool $ok, string $words): array
    {
        $line = ($ok ? 'Applied (' : 'Refused (') . $source . ', ' . $who . '): ' . $type . ($words !== '' ? ': ' . $words : '');
        try { if ($ticket > 0) SupportQueue::line($pdo, $ticket, 'action', $who, mb_substr($line, 0, 2000)); }
        catch (Throwable $x) { error_log('support applier line: ' . $x->getMessage()); try { require_once __DIR__ . '/SupportIntake.php'; if (isset((SupportIntake::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', self::failPayload('support-applier-line-' . gmdate('Ymd'), 'The support applier could not write a thread line', $x->getMessage() . ' (ticket #' . $ticket . ': ' . mb_substr($line, 0, 200) . '). Next: the Project Manager reads the server log and records the line by hand; the next action tries again.'), $pdo); } catch (Throwable $y) { self::$lastError = $y->getMessage(); } }
        return ['type' => $type, 'ok' => $ok, 'line' => $line];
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
                $cite = self::one((string) ($a['cite'] ?? ''));
                switch ($type) {
                    case 'set_field':
                        $f = (string) ($a['field'] ?? ''); $v = $a['value'] ?? '';
                        if (!in_array($f, self::SET_FIELDS, true)) throw new RuntimeException('the field is ' . implode(' or ', self::SET_FIELDS));
                        if ($cite === '') throw new RuntimeException('a field is set with its cite (the ruling, decision or record it rests on)');
                        if ($f === 'done_when') { $v = mb_substr(trim((string) $v), 0, 2000); if ($v === '') throw new RuntimeException('say the Done-when'); $pdo->prepare('UPDATE support_tickets SET done_when = ? WHERE id = ?')->execute([$v, $ticketId]); $w = 'set done_when: ' . mb_substr($v, 0, 600); }
                        else { $v = (int) $v; if (!isset(SupportQueue::TIERS[$v])) throw new RuntimeException('a tier is 1 to 5'); $pdo->prepare('UPDATE support_tickets SET tier = ? WHERE id = ?')->execute([$v, $ticketId]); $w = 'set tier ' . SupportQueue::TIERS[(int) $tk['tier']] . ' → ' . SupportQueue::TIERS[$v]; }
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, $w . ' (cite: ' . mb_substr($cite, 0, 300) . ')'); break;
                    case 'ruling':
                        $txt = self::one((string) ($a['text'] ?? '')); if (mb_strlen($txt) < 4) throw new RuntimeException('say the ruling');
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, mb_substr($txt, 0, 1500) . ($cite !== '' ? ' (cite: ' . mb_substr($cite, 0, 300) . ')' : '')); break;
                    case 'task_add':
                        $words = self::one((string) ($a['task'] ?? '')); if ($words === '') throw new RuntimeException('Say what the task is.');
                        $ta = (string) ($a['action'] ?? 'task'); if (!isset(self::STEPS[$ta])) $ta = 'task';
                        $ag = self::one((string) ($a['agent'] ?? '')) ?: 'Project Manager';
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, mb_substr($words, 0, 300) . ' (' . $ta . ', ' . $ag . ')');
                        $nid = SupportQueue::addTask($pdo, $ticketId, $words, $ta, $ag, $who, $tz);
                        $out[count($out) - 1]['task'] = $nid; break;
                    case 'task_withdraw':
                        $tid = (int) ($a['task_id'] ?? 0); $why = self::one((string) ($a['reason'] ?? ''));
                        $t = self::task($pdo, $tid); if (!$t || (int) $t['ticket_id'] !== $ticketId) throw new RuntimeException('That task isn\'t on this ticket.');
                        if ($why === '') throw new RuntimeException('say why it is withdrawn');
                        if (in_array((string) $t['status'], ['Done', 'Withdrawn'], true)) throw new RuntimeException('task #' . $tid . ' is already ' . $t['status']);
                        $pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn', done_at = ?, next_step = ? WHERE id = ?")->execute([self::now(), mb_substr('Withdrawn: ' . $why, 0, 400), $tid]);
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, 'task #' . $tid . ' (' . mb_substr((string) $t['task'], 0, 160) . '): ' . mb_substr($why, 0, 400));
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
                        $q = $pdo->prepare("SELECT id FROM support_tasks WHERE ticket_id = ? AND action = 'release' AND status IN ('Open', 'Working')"); $q->execute([$ticketId]); $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
                        foreach ($ids as $rid) $pdo->prepare("UPDATE support_tasks SET status = 'Working', next_step = ? WHERE id = ?")->execute([mb_substr('waiting for the byte-checked Live event of ' . $zip, 0, 400), $rid]);
                        $out[] = self::said($pdo, $ticketId, $who, $source, $type, true, $zip . ' sent; ' . ($ids ? 'release task #' . implode(', #', $ids) . ' waits for its Live event' : 'no release task waits on it')); break;
                }
            } catch (Throwable $x) { $out[] = self::said($pdo, $ticketId, $who, $source, $type !== '' ? $type : '(no type)', false, mb_substr($x->getMessage(), 0, 300)); }
        }
        return $out;
    }

    /**
     * A runner's result (the return contract): {task, ticket?, outcome: done|nogo|question, evidence, actions?, to?, question?}. The actions go
     * through applyActions; then done finishes the task (if an action did not), nogo stops it with its why, and a question stops it with ONE
     * question to a named owner (no hand-off: the owner's answer runs it again). Returns words; throws on a malformed result.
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
        $line = 'Question to ' . mb_substr($to, 0, 80) . ': ' . mb_substr($qu, 0, 300);
        $pdo->prepare("UPDATE support_tasks SET status = 'Blocked', next_step = ? WHERE id = ?")->execute([mb_substr($line . ' · ' . self::WAITING . ' (' . $to . ')', 0, 400), $tid]);
        SupportQueue::line($pdo, $kid, 'action', $who, $line . ' (task #' . $tid . ': ' . mb_substr((string) $t['task'], 0, 160) . '). ' . mb_substr($ev, 0, 600), '', '', '', null, '', $ev);
        $rid = 0;   // the one question is one task for its owner; its answer runs the asking task again (afterResolved)
        if ($ticket && (string) $ticket['status'] !== 'Closed') $rid = SupportQueue::addTask($pdo, $kid, 'Resolve task #' . $tid . ': answer ' . mb_substr((string) $t['agent'], 0, 60) . '\'s question: ' . mb_substr($qu, 0, 240), 'decide', mb_substr($to, 0, 80), $who);
        return 'task #' . $tid . ' asks ' . $to . ' one question' . ($rid ? ' (task #' . $rid . ')' : '') . '; ' . $words;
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
                if (trim((string) ($m['evidence'] ?? $m['why'] ?? '')) === '') throw new RuntimeException('no evidence: a task is done with its evidence (a cannot, with its why)');
                if ($event === 'release_live' || $event === 'verify') $res = self::onWork($pdo, $event, $m, $who);   // r5t: a release went live, or its Verify gave Go or No-go
                elseif ($event === 'cannot') $res = 'applied: ' . self::onCannot($pdo, $tid, (string) ($m['why'] ?? $m['evidence'] ?? ''), $who);
                elseif ($event === 'result') $res = 'applied: ' . self::applyResult($pdo, $m, $who, 'agent');   // #2263 Release A: the return contract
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
