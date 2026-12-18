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
    public const SESSION_ACTIONS = ['plan', 'build', 'verify', 'diagnose', 'task'];
    /** Hours a runner ticket is given (words only, shown on the No-go line). */
    public const NEXT_TIME = '24 hours';
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;

    private static function now(): string { return gmdate('Y-m-d H:i:s'); }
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
        if ((string) $task['action'] !== 'diagnose' || stripos((string) $task['task'], 'needs mapping') !== false) return '';
        $cat = (string) $ticket['category']; $area = (string) $ticket['area'];
        if (!in_array($cat, SupportQueue::CATEGORIES, true) || !in_array($area, SupportQueue::areas(), true)) return '';
        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND kind IN ('import','intake') ORDER BY id LIMIT 1"); $q->execute([(int) $ticket['id']]);
        $first = (string) $q->fetchColumn();
        $rule = preg_match('/Mapped by rule: ([^\n]+)/', $first, $m) ? mb_substr(trim($m[1]), 0, 300) : 'the values were set when the ticket was opened';
        return 'Checked by code: category ' . $cat . ' is one of the ' . count(SupportQueue::CATEGORIES) . ' categories; area ' . $area . ' is a manifest section; no field needs mapping. Rule: ' . $rule;
    }

    /** The event: a task was created. Returns what happened in words. Never throws: a failure becomes a Blocked task with its No-go. */
    public static function onTask(PDO $pdo, int $taskId, string $tz = ''): string
    {
        $t = self::task($pdo, $taskId);
        if (!$t) return 'no such task';
        if ((string) $t['status'] !== 'Open') return 'already ' . $t['status'];
        $ticket = SupportQueue::ticket($pdo, (int) $t['ticket_id']);
        if (!$ticket) return 'no ticket';
        try {
            require_once __DIR__ . '/TeamRunner.php';
            $action = (string) $t['action'];
            $evidence = self::runCode($pdo, $t, $ticket);
            $route = TeamRunner::route('', $evidence !== '', 'support-task');
            if ($route === 'code') {
                self::ran($pdo, $ticket);
                SupportQueue::taskDone($pdo, $taskId, $evidence, 'the system (' . $t['agent'] . ')', $tz);
                return 'done by code';
            }
            // code settles what it can; the rest of these go to a session (TeamRunner::route's batch rung has no support-task lane)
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
        $brief = 'You are the ' . $t['agent'] . ' on support ticket ' . $ticket['ticket_no'] . ' (' . $ticket['subject'] . '). Task #' . (int) $t['id'] . ': ' . $t['task'] . ' (action ' . $t['action'] . '). '
            . 'Act exactly as that role (R0). Read the ticket\'s request and thread first. When the task is done, record it with: python3 tools/page-audit/support_move.py ' . (int) $t['id']
            . ' --ticket ' . (int) $ticket['id'] . ' --evidence "<what you checked and the proof>" --session "' . $call . '" and push. A task is never done without evidence. '
            . 'If you cannot do it, say why in one line and stop: do not record it.';
        $payload = ['ticket' => (int) $ticket['id'], 'task' => (int) $t['id'], 'kind' => 'support-task', 'call' => $call, 'as' => (string) $t['agent'], 'brief' => $brief, 'max_turns' => 20, 'minutes' => 20];
        if (self::$sender !== null) $why = (string) (self::$sender)('support-task', $payload);
        else { require_once __DIR__ . '/AuditClock.php'; $why = (string) AuditClock::askGitHub('support-task', $payload); }
        if ($why !== '') return self::block($pdo, $t, $ticket, 'the call to ' . $t['agent'] . '\'s session did not start (' . mb_substr($why, 0, 120) . ')', 'the Project Manager starts it again, the Project Manager, ' . self::NEXT_TIME, $tz);
        $pdo->prepare("UPDATE support_tasks SET status = 'Working', call_id = ?, next_step = '' WHERE id = ?")->execute([$call, (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', 'Running: ' . $t['task'] . ' (' . $t['agent'] . ', call ' . $call . ').', '', '', $tz);
        self::ran($pdo, $ticket);
        return 'running ' . $call;
    }

    private static function waiting(PDO $pdo, array $t, array $ticket, string $for, string $tz): string
    {
        $pdo->prepare("UPDATE support_tasks SET status = 'Working', next_step = ? WHERE id = ?")->execute([mb_substr('waiting for ' . $for, 0, 400), (int) $t['id']]);
        self::ran($pdo, $ticket);
        return 'waiting';
    }

    private static function block(PDO $pdo, array $t, array $ticket, string $why, string $next, string $tz): string
    {
        $line = 'No-go: ' . $why . ' · Next: ' . $next;
        $pdo->prepare("UPDATE support_tasks SET status = 'Blocked', next_step = ? WHERE id = ?")->execute([mb_substr($line, 0, 400), (int) $t['id']]);
        SupportQueue::line($pdo, (int) $ticket['id'], 'action', 'the system', mb_substr($line, 0, 400) . ' (task: ' . $t['task'] . ')', '', '', $tz);
        return 'blocked';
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
        return 'no runner';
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
        SupportQueue::ensure($pdo);
        $ids = $pdo->query("SELECT t.id FROM support_tasks t JOIN support_tickets k ON k.id = t.ticket_id WHERE t.status = 'Open' AND k.status <> 'Closed' AND k.merged_into IS NULL ORDER BY t.id LIMIT " . (int) $limit)->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) self::onTask($pdo, (int) $id);
        return count($ids);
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

    /** releases/support-moves.json (written by tools/page-audit/support_move.py) applied on the push's ping. Returns one line per move applied or refused. */
    public static function fromGit(PDO $pdo, ?string $json = null): array
    {
        SupportQueue::ensure($pdo);
        if ($json === null) { require_once __DIR__ . '/DocsRepo.php'; $json = DocsRepo::now(self::MOVES_FILE); }
        $d = $json !== null ? json_decode($json, true) : null;
        if (!is_array($d) || !is_array($d['moves'] ?? null)) return [];
        $done = array_flip(array_map('intval', $pdo->query('SELECT n FROM support_moves_applied')->fetchAll(PDO::FETCH_COLUMN)));
        $moves = array_filter($d['moves'], fn ($m) => is_array($m) && (int) ($m['n'] ?? 0) > 0 && !isset($done[(int) $m['n']]));
        usort($moves, fn ($a, $b) => (int) $a['n'] <=> (int) $b['n']);
        $out = [];
        foreach (array_slice($moves, 0, 50) as $m) {
            $n = (int) $m['n']; $tid = (int) ($m['task'] ?? 0); $who = mb_substr(self::one((string) ($m['session'] ?? '')), 0, 80);
            try { $pdo->prepare('INSERT INTO support_moves_applied (n, at, task_id) VALUES (?, ?, ?)')->execute([$n, self::now(), $tid ?: null]); } catch (Throwable $x) { continue; }   // claimed first
            try {
                if ((string) ($m['event'] ?? '') !== 'task_done') throw new RuntimeException('unknown event "' . (string) ($m['event'] ?? '') . '"');
                if ($who === '') throw new RuntimeException('no session named');
                if (trim((string) ($m['evidence'] ?? '')) === '') throw new RuntimeException('no evidence: a task is done with its evidence');
                $task = self::task($pdo, $tid); if (!$task) throw new RuntimeException('no such task #' . $tid);
                SupportQueue::taskDone($pdo, $tid, (string) $m['evidence'], $who, '', (int) ($m['ticket'] ?? 0));
                $res = 'applied: task #' . $tid . ' Done';
            } catch (Throwable $x) { $res = 'refused: ' . mb_substr($x->getMessage(), 0, 200); }
            $line = 'Support move ' . $n . ' (' . $who . '): ' . $res;
            $pdo->prepare('UPDATE support_moves_applied SET result = ? WHERE n = ?')->execute([mb_substr($line, 0, 400), $n]);
            $out[] = $line;
        }
        return $out;
    }
}
