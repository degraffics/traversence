<?php
// app/lib/TaskCall.php — the Project Manager calls a session for one task (decisions/0182 §2 and Settled 4; release 2, queue
// move 923). A Work ticket that is Ready to run and has a fetched batch answer on its record (batch.py fetch's "result": "Batch
// <id> ended …") gets a task call at once, on the event (R38): TeamRunner::route() picks code → batch → a session task, and a
// session task is only apply, verify or collect. The Task Brief is built here in code ($0), in §2.2's fixed format. The PM sends
// a repository_dispatch 'pm-task' with it (AuditClock::askGitHub, the same request as AuditClock::dispatch), and records the call
// on the ticket. The ticket's session column names the call while it runs ("PM task call (<call>)"), so the ticket is never
// called twice at once.
// .github/workflows/pm-task.yml runs claude-code-action on the Max token and posts its outcome back as a queue record ("outcome":
// "Task call <call>: done|timeout|refused|failed · …"). Outcomes are handled as follows:
//   - done: the call is cleared. ReleaseWatch and the before-and-after check judge the release, and the PM moves the ticket.
//   - timeout, refused or failed: an incident (rule 0182) plus the PM's help request. It is never retried in a loop: an answer
//     to the help request lets the PM make one fresh call.
//   - two failed calls on one ticket: the help request goes to the escalation flow (0180's note of 2026-12-02), and the PM calls
//     no more sessions on that ticket.
// A task call never moves stages (R0; GaugeTasks::fromGit refuses it). No AI is called here; the call itself runs inside the
// Claude Max limits (0182 Settled 2).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/GaugeTasks.php';
require_once __DIR__ . '/QueueDispatch.php';
require_once __DIR__ . '/TeamRunner.php';

final class TaskCall
{
    public const EVENT = 'pm-task';
    /** A task call's name on its records and in the ticket's session column. */
    public const AS_PREFIX = 'PM task call (';
    /** Off only by the switch (System Configuration → Switches); it runs unless turned off or killed, as audit_clock does. */
    public const SWITCH = 'pm_task_calls';
    /** The rule a failed call's incident is filed under (QueueDispatch::incident takes a decision's number). */
    public const RULE = '0182';
    /** Two failed calls on one ticket send it to the escalation flow (0182 §2.4). */
    public const MAX_FAILS = 2;
    public const BRIEF_MAX = 12000;
    /**
     * The limits per task kind: [max turns, minutes, dollars, what it does]. 0182 §2.2 says "set per task kind" without
     * figures. The dollars follow R6's "about $10 an hour per session" over the minutes.
     */
    public const KINDS = [
        'apply' => [40, 45, 7.50, 'Apply the fetched batch answer onto the live mirror, run its tests, and send it with send.py'],
        'verify' => [15, 15, 2.50, 'Check the live result after Live and report what you saw; change nothing'],
        'collect' => [20, 20, 3.50, 'Gather the logs and files the ticket needs into one batch prompt file; draft nothing'],
    ];
    /**
     * The rules a brief carries, only these: [id, words, source, kinds ('*' all)]. Release 4 replaces this list with
     * rules.json, scoped (0182 §3).
     */
    public const RULES = [
        ['R0', 'You never move the ticket\'s stage, take it, give it back, set its lane, park it or withdraw it: the Project Manager moves it on evidence (tests, Live, byte-check). The site refuses such a move from a task call.', 'decisions/0182 §2.5; the 2026-12-03 ruling that machinery sessions never lane or route', ['*']],
        ['0182 §2.2', 'Touch only the paths in your scope.', 'decisions/0182 §2.2', ['*']],
        ['0182 §2.4', 'A timeout, refusal or failed check is recorded and ends the call, never a retry loop: the Project Manager raises the help request.', 'decisions/0182 §2.4', ['*']],
        ['0182 §2.1', 'Drafting is never a session task: apply the fetched answer as written. Where it is wrong or incomplete, record a question and end with RESULT: fail.', 'decisions/0182 §2.1', ['apply']],
        ['R11', 'Migration rule: a migration has no DELIMITER, guards each ALTER through information_schema, and is safe to run twice.', 'CLAUDE.md R11', ['apply']],
        ['R29', 'Real money is a person\'s check: nothing you do charges, refunds or pays out.', 'CLAUDE.md R29; decisions/0180 §4.1', ['*']],
        ['0164', 'Public data and repository files only: never a member\'s or owner\'s private data in a prompt.', 'decisions/0164', ['collect']],
    ];
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;

    public static function on(PDO $pdo): bool
    {
        try { require_once __DIR__ . '/Switches.php'; if (!Switches::ready($pdo)) return true; $s = Switches::all($pdo)[self::SWITCH] ?? null; return !$s || (!$s['killed'] && $s['state'] !== 'off'); }
        catch (Throwable $x) { return true; }
    }

    /** A Ready to run ticket: an apply call when its fetched answer allows. Returns '' when a call started, else why not. */
    public static function onReady(PDO $pdo, array $r): string
    {
        if (!QueueDispatch::ready($r)) return 'not Ready to run';
        if (!self::on($pdo)) return 'task calls are switched off';
        return self::start($pdo, (int) $r['id'], 'apply');
    }

    /** Every record on a ticket passes here (QueueDispatch::record): a call's outcome, a fetched answer, an answered help request. */
    public static function onRecord(PDO $pdo, int $id, string $session, string $kind, string $body): void
    {
        if (str_starts_with($session, self::AS_PREFIX)) { if ($kind === 'outcome') self::outcome($pdo, $id, $session, $body); return; }
        if ($kind === 'result' && !preg_match('/^Batch \S+ ended/', ltrim($body))) return;
        if (!in_array($kind, ['result', 'answer'], true)) return;
        $t = GaugeTasks::task($pdo, $id); if ($t) self::onReady($pdo, $t);
    }

    /** Start one task call. '' when GitHub was asked and the call is recorded on the ticket, else why not. */
    public static function start(PDO $pdo, int $id, string $kind): string
    {
        if (!isset(self::KINDS[$kind])) return 'Not a task kind: ' . $kind . ' (apply, verify or collect).';
        QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        $open = $t['cleared_at'] === null && $t['undone_at'] === null && trim((string) ($t['session'] ?? '')) === '';
        $s = self::state($pdo, $id);
        $why = self::decide($s, $kind === 'apply' ? QueueDispatch::ready($t) : $open, TeamRunner::route('', false, $kind), $kind);
        if ($why !== '') return $why;
        $call = $id . '-' . gmdate('ymdHis'); $as = self::AS_PREFIX . $call . ')';
        $u = $pdo->prepare("UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = ? AND session = ''");
        $u->execute([$as, $id]); if ($u->rowCount() !== 1) return 'Taken meanwhile: another call or session has it.';
        $text = implode("\n", [(string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
        try { foreach (GaugeTasks::steps($pdo, $id) as $st) $text .= "\n" . $st['see'] . ' ' . $st['do_what']; } catch (Throwable $x) {}
        $brief = self::briefFrom($t, $kind, $s['answer'], self::scopeOf($text), $call, $as);
        $w = self::send($id, $kind, $call, $as, $brief);
        if ($w !== '') {
            $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $as]);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': the Project Manager couldn\'t call a task session (' . $kind . '): ' . $w, QueueDispatch::pm($pdo));
            return $w;
        }
        [$turns, $mins, $usd] = self::KINDS[$kind];
        QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task'
            . ($s['answer'] ? ' with batch ' . $s['answer']['batch'] . '\'s answer' : '') . '; limits ' . $turns . ' turns, ' . $mins . ' minutes, $' . number_format($usd, 2) . ' (decisions/0182 §2).', 'project-manager');
        return '';
    }

    /** Ask GitHub for the run (the seam tests replace). */
    public static function send(int $id, string $kind, string $call, string $as, string $brief): string
    {
        [$turns, $mins, $usd] = self::KINDS[$kind];
        $payload = ['ticket' => $id, 'kind' => $kind, 'call' => $call, 'as' => $as, 'brief' => $brief, 'max_turns' => $turns, 'minutes' => $mins, 'max_usd' => $usd];
        if (self::$sender !== null) return (string) (self::$sender)(self::EVENT, $payload);
        require_once __DIR__ . '/AuditClock.php';
        return AuditClock::askGitHub(self::EVENT, $payload);
    }

    /** Whether to call, without the database: '' to call, else why not. */
    public static function decide(array $s, bool $ready, string $route, string $kind): string
    {
        if (!$ready) return 'not Ready to run (or a session is working it)';
        if ($route !== 'session') return 'routed to ' . $route . ', not a session task';
        if ((int) $s['fails'] >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' task calls failed on it (decisions/0182 §2.4)';
        if ((int) $s['help'] > 0) return 'waiting on the Project Manager\'s help request';
        if ($kind === 'apply') {
            if (!$s['answer']) return 'no fetched batch answer to apply';
            if ((int) $s['calls'] > (int) $s['fails_since']) return 'this batch answer already had its task call';
        }
        return '';
    }

    /** The ticket's call state: its latest fetched answer, calls and failures since it, all failures, open help requests. */
    public static function state(PDO $pdo, int $id): array
    {
        $q = function (string $sql, array $a) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st; };
        $row = $q("SELECT id, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'result' AND body LIKE 'Batch % ended%' ORDER BY id DESC LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
        $ans = $row ? self::parseAnswer((int) $row['id'], (string) $row['body']) : null; $since = $ans ? $ans['record'] : 0;
        return ['answer' => $ans,
            'calls' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session%'", [$id, $since])->fetchColumn(),
            'fails_since' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "'", [$id, $since])->fetchColumn(),
            'fails' => self::failures($pdo, $id),
            'help' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%'", [$id])->fetchColumn()];
    }

    public static function failures(PDO $pdo, int $id): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'incident' AND rule = '" . self::RULE . "'"); $st->execute([$id]);
        return (int) $st->fetchColumn();
    }

    /** batch.py fetch's result record: ['record', 'batch', 'files', 'summary'], or null. */
    public static function parseAnswer(int $rid, string $body): ?array
    {
        if (!preg_match('/^Batch (\S+) ended/', ltrim($body), $m)) return null;
        $files = [];
        if (preg_match('/^Output: (.*)$/m', $body, $o) && trim($o[1]) !== 'none.') foreach (explode(', ', rtrim(trim($o[1]), '.')) as $f) if (trim($f) !== '') $files[] = trim($f);
        return ['record' => $rid, 'batch' => $m[1], 'files' => $files, 'summary' => mb_substr(trim($body), 0, 600)];
    }

    /** The paths a ticket's plan names (its scope). */
    public static function scopeOf(string $text): array
    {
        preg_match_all('#(?<![\w/])((?:app|website|workers|trvgo|tools|releases|\.github)/[\w./-]+)#', $text, $m);
        return array_slice(array_values(array_unique(array_map(fn ($p) => rtrim($p, '.'), $m[1]))), 0, 40);
    }

    /** The Task Brief (0182 §2.2), in its fixed format. */
    public static function briefFrom(array $t, string $kind, ?array $answer, array $paths, string $call, string $as): string
    {
        [$turns, $mins, $usd, $does] = self::KINDS[$kind]; $id = (int) $t['id'];
        $q = 'python3 tools/page-audit/queue.py record ' . $id; $by = ' --as "' . $as . '"';
        $or = fn ($v, $d) => trim((string) $v) !== '' ? trim((string) $v) : $d;
        $L = ['TASK BRIEF · decisions/0182 §2.2 · task #' . $id . ' · ' . $kind . ' · call ' . $call,
            'You are a task call, not a standing session: do this one task, record it on the ticket, and end. ' . $does . '.', '',
            '1. The ticket',
            '- Id: #' . $id . ' (' . trim((string) ($t['what'] ?? '')) . ')',
            '- Goal: ' . $or($t['goal'] ?? '', 'none written'),
            '- Done when: ' . $or($t['done_when'] ?? '', 'none written'), '',
            '2. Scope',
            '- Paths you may touch: ' . ($paths ? implode(', ', $paths) : 'none named in its plan: touch no file; record a question and end with RESULT: refused'),
            '- The batch answer to apply: ' . ($answer ? 'batch ' . $answer['batch'] . ' (ticket record #' . $answer['record'] . '); its files: ' . ($answer['files'] ? implode(', ', $answer['files']) : 'none saved') : 'none (a ' . $kind . ' task)'), '',
            '3. The rules that apply (only these, each with its source)'];
        foreach (self::RULES as [$rid, $words, $src, $kinds]) if (in_array('*', $kinds, true) || in_array($kind, $kinds, true)) $L[] = '- ' . $rid . ': ' . $words . ' (source: ' . $src . ')';
        $L[] = ''; $L[] = '4. Limits';
        $L[] = '- Max turns: ' . $turns . ' · minutes: ' . $mins . ' · dollars: $' . number_format($usd, 2) . ' (decisions/0182 Settled 2; R6: about $10 an hour on Claude Max). Stop at whichever comes first.';
        $L[] = ''; $L[] = '5. What you leave behind';
        $L[] = '- Records, each' . $by . ': first ' . $q . ' start --note "…"; ' . $q . ' files --note "<paths>"; ' . $q . ' release --note "<zip>" if you sent one; '
            . $q . ' result --note "<what the tests or the check showed>"; last ' . $q . ' end --cost <usd> --note "…".';
        $L[] = '- Release: ' . ['apply' => 'send it with send.py as its plan says, and record its zip', 'verify' => 'none: you check, you send nothing', 'collect' => 'none: write the batch prompt file and name it in your result record'][$kind] . '.';
        $L[] = '- Result line: the very last line of your answer is exactly "RESULT: pass — <one line>", "RESULT: fail — <one line>" or "RESULT: refused — <why>". A failed check is "fail": record it and end.';
        return mb_substr(implode("\n", $L), 0, self::BRIEF_MAX);
    }

    /** "Task call <call>: <status> · <detail>": [call, status, detail], or null. */
    public static function parseOutcome(string $body): ?array
    {
        return preg_match('/^Task call (\S+): (done|timeout|refused|failed)\b\s*(?:·\s*)?(.*)$/su', trim($body), $m) ? [$m[1], $m[2], trim($m[3])] : null;
    }

    /** The PM's help request after a failed call: the $n-th failure on the ticket. */
    public static function helpWords(int $n, string $call, string $status): string
    {
        if ($n >= self::MAX_FAILS) return 'Help request (escalation): ' . $n . ' task calls on this ticket failed, the latest ' . $call . ' (' . $status . '). By the escalation flow (decisions/0180, note of 2026-12-02) the COO approves by rule, then a session takes it and its release comes back on this ticket. The Project Manager calls no more sessions on it (decisions/0182 §2.4).';
        return 'Help request: task call ' . $call . ' ended (' . $status . ') and is not retried (decisions/0182 §2.4). An answer here lets the Project Manager start one fresh call; a second failure goes to the escalation flow.';
    }

    /** A call's outcome, posted back by pm-task.yml. Returns its status, or '' when the body isn't one. */
    public static function outcome(PDO $pdo, int $id, string $session, string $body): string
    {
        $o = self::parseOutcome($body); if (!$o) return '';
        [$call, $status, $detail] = $o;
        $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $session]);
        $pm = QueueDispatch::pm($pdo);
        if ($status === 'done') { ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': task call ' . $call . ' done; its release and checks are judged by ReleaseWatch, and the Project Manager moves it (decisions/0182 §2.5)', $pm); return 'done'; }
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout' => 'ran past its time limit', 'refused' => 'refused the task', 'failed' => 'its check failed or it gave no verdict'][$status] . ($detail !== '' ? ': ' . mb_substr($detail, 0, 300) : '');
        QueueDispatch::incident($pdo, $id, self::RULE, $session, $what, $url, 'not retried; the Project Manager\'s help request raised');
        QueueDispatch::record($pdo, $id, $pm, 'question', self::helpWords(self::failures($pdo, $id), $call, $status), 'project-manager');
        return $status;
    }
}
