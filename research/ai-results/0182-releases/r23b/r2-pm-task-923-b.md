# 0182 release 2 (move 923): the PM calls a session for one task

## app/lib/TaskCall.php (new)

```php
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
```

## app/lib/TeamRunner.php

OLD:
```php
    public const AGENTS_API_LIVE = false;
```
NEW:
```php
    public const AGENTS_API_LIVE = false;
    /** The only task kinds a session is called for (decisions/0182 §2.1): the decision's list, not a tunable, so not in ruleData. */
    public const SESSION_TASKS = ['apply', 'verify', 'collect'];
```

OLD:
```php
    public static function route(string $step, bool $codeSettles): string
    {
        $order = self::STEP_AI[$step] ?? ['code'];
        if ($codeSettles && in_array('code', $order, true)) return 'code';
        foreach ($order as $rung) {
            if ($rung === 'api' && self::AGENTS_API_LIVE) return 'api';
            if ($rung === 'session') return 'session';
        }
        return 'none';
    }
```
NEW:
```php
    public static function route(string $step, bool $codeSettles, string $task = ''): string
    {
        if ($task !== '') {   // a ticket's task (decisions/0182 §2.1): code, then batch, then a session only for apply, verify, collect
            if ($codeSettles) return 'code';
            return in_array($task, self::SESSION_TASKS, true) ? 'session' : 'batch';
        }
        $order = self::STEP_AI[$step] ?? ['code'];
        if ($codeSettles && in_array('code', $order, true)) return 'code';
        foreach ($order as $rung) {
            if ($rung === 'api' && self::AGENTS_API_LIVE) return 'api';
            if ($rung === 'batch') return 'batch';
            if ($rung === 'session') return 'session';
        }
        return 'none';
    }
```

## app/lib/QueueDispatch.php

OLD:
```php
// and a ticket newly ready asks GitHub to write that file at once (AuditClock::dispatch 'gauge-requests'). The site can't
// start a Claude session: the session manager picks the ticket up from there and starts a Builder with its id.
```
NEW:
```php
// and a ticket newly ready asks GitHub to write that file at once (AuditClock::dispatch 'gauge-requests'). A ready ticket
// with a fetched batch answer gets a task call: the PM starts a session itself (decisions/0182 §2, release 2, move 923;
// TaskCall). It builds the Task Brief in code, sends a repository_dispatch 'pm-task' to .github/workflows/pm-task.yml, and
// records the call on the ticket. A ready ticket with no answer yet is still offered through build-requests.json.
```

OLD:
```php
        foreach ($rows as $r) { if (!$r || !self::ready($r)) continue;
            $pdo->prepare('UPDATE control_gauge_tasks SET offered_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $r['id']]); $n++; }
```
NEW:
```php
        foreach ($rows as $r) { if (!$r || !self::ready($r)) continue;
            if (self::taskCall($pdo, $r)) { $n++; continue; }   // a fetched batch answer: the PM called a session for it now (0182 §2)
            $pdo->prepare('UPDATE control_gauge_tasks SET offered_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $r['id']]); $n++; }
```

OLD:
```php
    private static function setHold(PDO $pdo, int $id, string $h): void
```
NEW:
```php
    /** The PM's task call for a ready ticket (TaskCall::onReady): true when one started. */
    private static function taskCall(PDO $pdo, array $r): bool
    {
        try { require_once __DIR__ . '/TaskCall.php'; return TaskCall::onReady($pdo, $r) === ''; } catch (Throwable $x) { error_log('task call #' . (int) $r['id'] . ': ' . $x->getMessage()); return false; }
    }

    private static function setHold(PDO $pdo, int $id, string $h): void
```

OLD:
```php
        if ($kind === 'answer' && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') === 'planning') { try { self::dispatch($pdo, $id, $session, '', false); } catch (Throwable $x) {} }
        return $rid;
```
NEW:
```php
        if ($kind === 'answer' && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') === 'planning') { try { self::dispatch($pdo, $id, $session, '', false); } catch (Throwable $x) {} }
        // a task call's outcome, a fetched batch answer, an answered help request: the PM acts at once (decisions/0182 §2, R38)
        if (in_array($kind, ['outcome', 'result', 'answer'], true)) { try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onRecord($pdo, $id, $session, $kind, $body); } catch (Throwable $x) { error_log('task call #' . $id . ': ' . $x->getMessage()); } }
        return $rid;
```

## app/lib/GaugeTasks.php

OLD:
```php
                if ($who === '') throw new RuntimeException('no session named');
```
NEW:
```php
                if ($who === '') throw new RuntimeException('no session named');
                // a task call only records and names its release; it never moves or changes the ticket (decisions/0182 §2.5; R0)
                if (str_starts_with($who, 'PM task call (') && array_intersect(array_keys($m), ['new', 'stage', 'take', 'free', 'withdraw', 'lane', 'hold', 'unhold', 'brief', 'design', 'adrs', 'goal', 'due']))
                    throw new RuntimeException('a task call never moves stages or changes the ticket (decisions/0182 §2.5, R0): it records and sends its release only');
```

## .github/workflows/pm-task.yml (new)

```yaml
name: PM task call
# decisions/0182 §2.3–2.4 (release 2, move 923): the Project Manager calls a session for one task on one ticket.
on:
  repository_dispatch:
    types: [pm-task]
concurrency:
  group: pm-task-${{ github.event.client_payload.ticket }}
  cancel-in-progress: false
permissions: {}
jobs:
  task:
    runs-on: ubuntu-latest
    timeout-minutes: ${{ github.event.client_payload.minutes || 30 }}
    permissions:
      contents: write
      id-token: write
      actions: read
    outputs:
      status: ${{ steps.outcome.outputs.status }}
      line: ${{ steps.outcome.outputs.line }}
    env:
      TICKET: ${{ github.event.client_payload.ticket }}
      KIND: ${{ github.event.client_payload.kind }}
      CALL: ${{ github.event.client_payload.call }}
      AS: ${{ github.event.client_payload.as }}
      MAX_TURNS: ${{ github.event.client_payload.max_turns }}
      MINUTES: ${{ github.event.client_payload.minutes }}
      QUEUE_AS: ${{ github.event.client_payload.as }}
    steps:
      - uses: actions/checkout@v6
        with:
          fetch-depth: 0
      - name: Check the brief's payload
        run: python3 tools/pm-task/outcome.py check
      - uses: actions/checkout@v6
        with:
          repository: degraffics/traverse-3way-sync
          token: ${{ secrets.SYNC_REPO_TOKEN }}
          path: traverse-3way-sync
      - name: Git identity for the call's queue records
        run: |
          git config --global user.name "PM task call"
          git config --global user.email "41898282+github-actions[bot]@users.noreply.github.com"
      - id: claude
        uses: anthropics/claude-code-action@v1
        with:
          claude_code_oauth_token: ${{ secrets.CLAUDE_CODE_OAUTH_TOKEN }}
          prompt: ${{ github.event.client_payload.brief }}
          claude_args: --max-turns ${{ github.event.client_payload.max_turns }} --allowedTools "Bash,Read,Edit,Write,Glob,Grep"
      - id: outcome
        if: always()
        env:
          EXEC_FILE: ${{ steps.claude.outputs.execution_file }}
        run: python3 tools/pm-task/outcome.py read "$EXEC_FILE"
  report:
    needs: task
    if: always()
    runs-on: ubuntu-latest
    timeout-minutes: 5
    permissions:
      contents: write
    env:
      TICKET: ${{ github.event.client_payload.ticket }}
      CALL: ${{ github.event.client_payload.call }}
      AS: ${{ github.event.client_payload.as }}
      JOB_RESULT: ${{ needs.task.result }}
      STATUS: ${{ needs.task.outputs.status }}
      LINE: ${{ needs.task.outputs.line }}
      RUN_URL: ${{ github.server_url }}/${{ github.repository }}/actions/runs/${{ github.run_id }}
    steps:
      - uses: actions/checkout@v6
        with:
          fetch-depth: 0
      - run: |
          git config --global user.name "PM task call"
          git config --global user.email "41898282+github-actions[bot]@users.noreply.github.com"
      - name: Post the outcome to the ticket (a queue record)
        run: python3 tools/pm-task/outcome.py post
```

## tools/pm-task/outcome.py (new)

```python
#!/usr/bin/env python3
"""pm-task.yml's helper (decisions/0182 §2.3-2.4; release 2, move 923).

  outcome.py check             # the payload is sane (env TICKET, KIND, CALL, AS, MAX_TURNS, MINUTES): exit 1 if not
  outcome.py read <exec.json>  # the call's verdict from its RESULT line -> $GITHUB_OUTPUT status, line (always exit 0)
  outcome.py post              # one queue record on the ticket: "Task call <call>: done|timeout|refused|failed · …"

It never retries: a failure is posted once, and the site turns it into an incident and the PM's help request.
"""
import json, os, re, subprocess, sys

KINDS = ('apply', 'verify', 'collect')
RESULT = re.compile(r'^RESULT:\s*(pass|fail|refused)\b\s*[—:\-]*\s*(.*)$', re.M | re.I)
MAP = {'pass': 'done', 'fail': 'failed', 'refused': 'refused'}


def check(env):
    if not re.fullmatch(r'\d{1,9}', env.get('TICKET', '')):
        return 'no ticket id'
    if env.get('KIND') not in KINDS:
        return 'not a task kind (apply, verify, collect)'
    call = env.get('CALL', '')
    if not re.fullmatch(r'\d{1,9}-\d{12}', call) or env.get('AS') != 'PM task call (%s)' % call:
        return 'no call id or name'
    for k, hi in (('MAX_TURNS', 200), ('MINUTES', 120)):
        v = env.get(k, '')
        if not v.isdigit() or not 1 <= int(v) <= hi:
            return '%s out of range' % k
    return ''


def verdict(data):
    """-> (status, line) from claude-code-action's execution file (its messages; the last a 'result')."""
    msgs = data if isinstance(data, list) else [data]
    res = next((m for m in reversed(msgs) if isinstance(m, dict) and m.get('type') == 'result'), None)
    if res is None:
        return 'failed', 'no result from the session'
    cost = res.get('total_cost_usd')
    tail = ' (cost $%.2f)' % cost if isinstance(cost, (int, float)) else ''
    found = RESULT.findall(str(res.get('result') or ''))
    if found:
        v, line = found[-1]
        return MAP[v.lower()], (line.strip() or v)[:300] + tail
    if res.get('subtype') == 'error_max_turns':
        return 'failed', 'stopped at its max turns with no RESULT line' + tail
    return 'failed', 'no RESULT line in its answer' + tail


def final(job_result, status, line):
    if status in ('failed', 'refused'):
        return status, line
    if status == 'done':
        return ('done', line) if job_result == 'success' else ('failed', 'the job failed after the session said pass: ' + line)
    if job_result == 'cancelled':
        return 'timeout', 'the job stopped before the session gave its verdict'
    return 'failed', 'the job ended (%s) with no verdict' % (job_result or 'unknown')


def note(call, status, line, url):
    return ('Task call %s: %s · %s · run: %s' % (call, status, re.sub(r'\s+', ' ', line).strip(), url))[:4000]


def post_argv(env):
    status, line = final(env.get('JOB_RESULT', ''), env.get('STATUS', ''), env.get('LINE', ''))
    return ['python3', 'tools/page-audit/queue.py', 'record', env['TICKET'], 'outcome', '--as', env['AS'],
            '--note', note(env['CALL'], status, line, env.get('RUN_URL', ''))]


def main(argv):
    cmd = argv[0] if argv else ''
    if cmd == 'check':
        why = check(os.environ)
        if why:
            sys.exit('Refused: ' + why)
        return 0
    if cmd == 'read':
        try:
            data = json.load(open(argv[1])) if len(argv) > 1 and argv[1] else None
            status, line = verdict(data) if data is not None else ('failed', 'no execution file')
        except (OSError, ValueError) as e:
            status, line = 'failed', 'execution file unreadable: %s' % e
        out = os.environ.get('GITHUB_OUTPUT')
        text = 'status=%s\nline=%s\n' % (status, re.sub(r'[\r\n]+', ' ', line))
        if out:
            open(out, 'a').write(text)
        else:
            print(text, end='')
        return 0
    if cmd == 'post':
        if check(dict(os.environ, KIND='apply', MAX_TURNS='1', MINUTES='1')):
            sys.exit('Refused: no ticket or call to post to.')
        return subprocess.call(post_argv(os.environ))
    sys.exit(__doc__)


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
```

## Tests

### tools/pm-task/test_outcome.py (new)

```python
import os, sys, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import outcome as o

GOOD = {'TICKET': '923', 'KIND': 'apply', 'CALL': '923-261204013500', 'AS': 'PM task call (923-261204013500)', 'MAX_TURNS': '40', 'MINUTES': '45'}


class Check(unittest.TestCase):
    def test_good(self):
        self.assertEqual(o.check(GOOD), '')

    def test_bad_kind_is_refused(self):
        self.assertIn('kind', o.check(dict(GOOD, KIND='draft')))

    def test_turns_injection_refused(self):
        self.assertIn('MAX_TURNS', o.check(dict(GOOD, MAX_TURNS='5 --dangerously')))

    def test_name_must_match_call(self):
        self.assertTrue(o.check(dict(GOOD, AS='Builder')))


class Verdict(unittest.TestCase):
    def test_pass(self):
        s, l = o.verdict([{'type': 'assistant'}, {'type': 'result', 'result': 'work\nRESULT: pass — tests green', 'total_cost_usd': 1.234}])
        self.assertEqual(s, 'done'); self.assertIn('tests green', l); self.assertIn('$1.23', l)

    def test_fail_and_refused(self):
        self.assertEqual(o.verdict([{'type': 'result', 'result': 'RESULT: fail — 2 tests red'}])[0], 'failed')
        self.assertEqual(o.verdict([{'type': 'result', 'result': 'RESULT: refused — no scope'}])[0], 'refused')

    def test_max_turns_and_none(self):
        self.assertIn('max turns', o.verdict([{'type': 'result', 'subtype': 'error_max_turns'}])[1])
        self.assertEqual(o.verdict([])[0], 'failed')


class Final(unittest.TestCase):
    def test_timeout(self):
        self.assertEqual(o.final('cancelled', '', '')[0], 'timeout')

    def test_done_needs_success(self):
        self.assertEqual(o.final('success', 'done', 'ok')[0], 'done')
        self.assertEqual(o.final('failure', 'done', 'ok')[0], 'failed')

    def test_failure_kept(self):
        self.assertEqual(o.final('failure', 'refused', 'x'), ('refused', 'x'))

    def test_post_once_as_outcome_record(self):
        a = o.post_argv(dict(GOOD, JOB_RESULT='cancelled', STATUS='', LINE='', RUN_URL='https://github.com/degraffics/traversence/actions/runs/1'))
        self.assertEqual(a[2:5], ['record', '923', 'outcome'])
        self.assertTrue(a[-1].startswith('Task call 923-261204013500: timeout · '))
        self.assertIn('actions/runs/1', a[-1])


if __name__ == '__main__':
    unittest.main()
```

### app/tests/task-call-test.php (new; `php app/tests/task-call-test.php` from the mirror's sync-app/..)

```php
<?php
declare(strict_types=1);
require __DIR__ . '/../lib/TaskCall.php';

$fail = 0;
function ok(bool $c, string $m): void { global $fail; if (!$c) $fail++; echo ($c ? 'ok: ' : 'FAIL: ') . $m . "\n"; }

class StubStmt { public function __construct(public $v) {} public function execute($a = null) { return true; } public function fetch($m = 0) { return $this->v; } public function fetchColumn($c = 0) { return $this->v; } }
class StubPDO extends PDO {
    public function __construct(public array $a) {}
    #[\ReturnTypeWillChange]
    public function prepare($sql, $o = []) {
        if (str_contains($sql, "kind = 'result'")) return new StubStmt($this->a['answer']);
        if (str_contains($sql, 'Called a task session')) return new StubStmt($this->a['calls']);
        if (str_contains($sql, "AND id > ? AND kind = 'incident'")) return new StubStmt($this->a['fails_since']);
        if (str_contains($sql, "kind = 'incident'")) return new StubStmt($this->a['fails']);
        if (str_contains($sql, 'Help request')) return new StubStmt($this->a['help']);
        throw new RuntimeException('unexpected SQL: ' . $sql);
    }
}

// route: code → batch → a session only for apply, verify, collect
ok(TeamRunner::route('', true, 'apply') === 'code', 'route: code first');
ok(TeamRunner::route('', false, 'apply') === 'session' && TeamRunner::route('', false, 'collect') === 'session', 'route: apply and collect are session tasks');
ok(TeamRunner::route('', false, 'draft') === 'batch', 'route: drafting goes to batch, never a session');
ok(TeamRunner::route('stall', false) === 'session', 'route: step routing unchanged');

// the fetched answer and the state
$body = "Batch msgbatch_01 ended 2026-12-04T02:00Z. Cost for this ticket's jobs: \$0.0100. BLANK: 0.\nOutput: research/ai-results/x/a.md, research/ai-results/x/b.md.\n[a] diff";
$s = TaskCall::state(new StubPDO(['answer' => ['id' => 55, 'body' => $body], 'calls' => 0, 'fails_since' => 0, 'fails' => 0, 'help' => 0]), 923);
ok($s['answer']['batch'] === 'msgbatch_01' && $s['answer']['files'] === ['research/ai-results/x/a.md', 'research/ai-results/x/b.md'], 'state: the fetched answer and its files');

// decide: Done when (a ready ticket with a fetched answer gets a call)
ok(TaskCall::decide($s, true, 'session', 'apply') === '', 'decide: ready + fetched answer → call');
ok(TaskCall::decide(['answer' => null] + $s, true, 'session', 'apply') !== '', 'decide: no answer, no call');
ok(TaskCall::decide($s, false, 'session', 'apply') !== '', 'decide: not ready, no call');
ok(str_contains(TaskCall::decide(['calls' => 1] + $s, true, 'session', 'apply'), 'already'), 'decide: one call per answer after a success');
ok(TaskCall::decide(['calls' => 1, 'fails_since' => 1] + $s, true, 'session', 'apply') === '', 'decide: a fresh call once the help request is answered');
ok(str_contains(TaskCall::decide(['help' => 1, 'fails' => 1] + $s, true, 'session', 'apply'), 'help request'), 'decide: no retry loop while the help request is open');
ok(str_contains(TaskCall::decide(['fails' => 2] + $s, true, 'session', 'apply'), 'escalated'), 'decide: two failures → escalation');

// the brief, in its fixed format
$t = ['id' => 923, 'what' => 'Fix the queue badge', 'goal' => 'Badge reads right', 'done_when' => 'Tests pass', 'in_scope' => 'app/lib/QueueDispatch.php; website/admin/x.php.'];
$b = TaskCall::briefFrom($t, 'apply', $s['answer'], TaskCall::scopeOf($t['in_scope']), '923-261204013500', 'PM task call (923-261204013500)');
$pos = array_map(fn ($h) => strpos($b, $h), ['1. The ticket', '2. Scope', '3. The rules that apply', '4. Limits', '5. What you leave behind']);
ok(!in_array(false, $pos, true) && $pos === array_values(array_unique($pos)) && $pos == array_values((function ($p) { sort($p); return $p; })($pos)), 'brief: the five sections in order');
ok(str_contains($b, '- Goal: Badge reads right') && str_contains($b, '- Done when: Tests pass'), 'brief: goal and Done when');
ok(str_contains($b, 'app/lib/QueueDispatch.php, website/admin/x.php') && str_contains($b, 'batch msgbatch_01'), 'brief: scope and its answer');
ok(str_contains($b, 'Max turns: 40 · minutes: 45 · dollars: $7.50'), 'brief: limits per kind');
ok(str_contains($b, 'R0:') && !str_contains($b, '0164:'), 'brief: only the rules in scope (apply carries no collect rule)');
ok(str_contains($b, 'RESULT: pass') && str_contains($b, '--as "PM task call (923-261204013500)"'), 'brief: what it leaves behind');

// the dispatch
$got = null; TaskCall::$sender = function ($e, $p) use (&$got) { $got = [$e, $p]; return ''; };
ok(TaskCall::send(923, 'apply', '923-261204013500', 'PM task call (923-261204013500)', $b) === '' && $got[0] === 'pm-task', 'dispatch: repository_dispatch pm-task');
ok($got[1]['ticket'] === 923 && $got[1]['max_turns'] === 40 && $got[1]['minutes'] === 45 && $got[1]['brief'] === $b && count($got[1]) <= 10, 'dispatch: payload carries the brief and its limits (≤ 10 keys)');
TaskCall::$sender = fn ($e, $p) => 'GitHub said 404.';
ok(TaskCall::send(923, 'apply', 'c', 'a', $b) === 'GitHub said 404.', 'dispatch: GitHub\'s refusal is returned, not hidden');

// failure
ok(TaskCall::parseOutcome('Task call 923-1: timeout · the job stopped · run: https://github.com/x') === ['923-1', 'timeout', 'the job stopped · run: https://github.com/x'], 'failure: outcome parsed');
ok(TaskCall::parseOutcome('started work') === null, 'failure: a non-outcome record is ignored');
ok(str_starts_with(TaskCall::helpWords(1, 'c', 'timeout'), 'Help request: ') && str_contains(TaskCall::helpWords(1, 'c', 'timeout'), 'not retried'), 'failure: first → help request, no retry');
ok(str_contains(TaskCall::helpWords(2, 'c', 'failed'), 'escalation flow'), 'failure: second → escalation');

echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
```

Run: `python3 -m unittest tools/pm-task/test_outcome.py` and `php app/tests/task-call-test.php`.

## FAQ

No entry: visitors never see this. It is admin and the queue only.

## Release note

**0182 release 2: the PM calls a session for one task (queue move 923).**

- **Trigger and routing:** A Ready to run Work ticket with a fetched batch answer now gets a task call the site starts by itself. The call starts on the fetched answer, on the ticket becoming ready, and at the hourly offer. `TeamRunner::route()` routes code → batch → session, and a session is called only for apply, verify or collect.
- **Brief and dispatch:** `TaskCall` builds the Task Brief in §2.2's fixed format. It sends a `repository_dispatch` `pm-task` through `AuditClock::askGitHub` and records the call on the ticket.
- **Workflow:** The new `.github/workflows/pm-task.yml` does the following:
  - runs `claude-code-action` headless on `CLAUDE_CODE_OAUTH_TOKEN`;
  - uses `--max-turns` and `timeout-minutes` from the brief, with one task per run and a concurrency group per ticket;
  - checks out this repo and `degraffics/traverse-3way-sync`;
  - posts the outcome back as a queue `outcome` record.
- **Failure handling:** A timeout, refusal or failed check becomes an `0182` incident plus the PM's help request, never a retry. Two failed calls send the ticket to the escalation flow.
- **R0:** The site refuses any stage, take, free, lane or withdraw move from a task call.
- **QueueDispatch:** Its header now says the site starts the session.
- **Kill switch:** `pm_task_calls` (on unless turned off).
- **No migration.**

**Needs before it runs live:** a repo secret `SYNC_REPO_TOKEN` with read access to `degraffics/traverse-3way-sync` (and write access if an apply pushes there). `claude.yml` shows no such secret, so Jason adds it.

**Not in this release:**
- Settled 1's 5-minute backstop arrives in release 3. Until then the hourly offer is the backstop.
- The `verify` and `collect` kinds can be called (`TaskCall::start`), but nothing triggers them yet. The trigger for verify comes with #667's Live event (release 5).

**Proposed decision changes:**
- Suggest a change to 0182 §2.2: set each task kind's limits in the decision. This release uses apply 40 turns, 45 min, $7.50; verify 15, 15, $2.50; collect 20, 20, $3.50. The dollars are R6's $10 an hour over the minutes.
- Suggest a change to 0182 §2.4: say how a dollar cap is enforced on Claude Max. `claude-code-action` caps turns and time only. The cost is reported on the call's `end` record and counted by `spend()`.
- Suggest a change to 0182 (build order 3): the PM's `stall` step still routes its lean question to `session` (`STEP_AI` code, api, session). Under §2.1 that question is diagnosis, so it should go to batch. Changing `STEP_AI` clears the decision tree's approval, so this belongs with the charter release.