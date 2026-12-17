<?php
declare(strict_types=1);
require $argv[1] ?? __DIR__ . '/../../sync-app/lib/TaskCall.php';

$fail = 0;
function ok(bool $c, string $m): void { global $fail; if (!$c) $fail++; echo ($c ? 'ok: ' : 'FAIL: ') . $m . "\n"; }

class StubStmt { public function __construct(public $v) {} public function execute($a = null) { return true; } public function fetch($m = 0) { return $this->v; } public function fetchColumn($c = 0) { return $this->v; } public function fetchAll($m = 0) { return (array) $this->v; } }
class StubPDO extends PDO {
    public function __construct(public array $a) {}
    #[\ReturnTypeWillChange]
    public function prepare($sql, $o = []) {
        if (str_contains($sql, "OR kind = 'answer'")) return new StubStmt($this->a['records'] ?? []);   // resolvedAt (#628 R2)
        if (str_contains($sql, "i.kind = 'incident'")) return new StubStmt($this->a['fails']);   // failures(): apply and verify since the resolution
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

// #628: a verify call reads the pages its Done when is judged on, and its brief names them
TaskCall::$sender = function ($e, $p) use (&$got) { $got = [$e, $p]; return ''; };
$vb = TaskCall::briefFrom($t, 'verify', null, [], '923-1', 'PM task call (923-1)');
ok(TaskCall::send(923, 'verify', '923-1', 'PM task call (923-1)', $vb) === '' && $got[1]['read'] === 'verify', 'verify: the job reads live-read \'verify\', not \'queue\' alone');
ok($got[1]['read'] === 'verify' && TaskCall::send(923, 'apply', 'c', 'a', $b) === '' && ($got[1]['read'] ?? '') === '', 'verify: an apply reads nothing live');
ok(str_contains($vb, 'verify-alarms-') && str_contains($vb, 'verify-scheduler-') && str_contains($vb, 'verify-thresholds-') && str_contains($vb, '"not shown"'), 'verify brief: names the pages live-read/ holds, and says what a part it can\'t see is called');
// #628: the apply is applied by code, and a send that didn't happen returns its claims
ok(str_contains($b, 'tools/pm-task/apply_draft.py') && str_contains($b, 'never by hand') && str_contains($b, 'checkout.py release'), 'apply brief: apply_draft.py, and claims returned when nothing was sent');
ok(!str_contains($vb, 'apply_draft.py'), 'verify brief: no apply line');
// #628: an apply waits while another release holds a file of its scope (#22's call 22-261210081422)
$cl = [['path' => 'app/lib/GaugeTasks.php', 'why' => '#609 · queue truth', 'release' => 'queue-review-2.zip', 'session' => 'session_x', 'until' => 1765380000]];
$h = TaskCall::held(22, ['app/lib/TaskThread.php', 'app/lib/GaugeTasks.php'], $cl);
ok(str_starts_with($h, 'held: app/lib/GaugeTasks.php is claimed by release queue-review-2.zip until ') && str_contains($h, 'apply-send-blocked'), 'held: another release\'s claim on a scope file holds the apply, named');
ok(TaskCall::held(22, ['app/lib/TaskThread.php'], $cl) === '', 'held: a claim on another file doesn\'t');
ok(TaskCall::held(609, ['app/lib/GaugeTasks.php'], $cl) === '', 'held: the ticket\'s own claim ("#609 · …") doesn\'t');
ok(TaskCall::held(22, ['app/lib/GaugeTasks.php'], null) === '' && TaskCall::held(22, [], $cl) === '', 'held: unreadable claims or no scope hold nothing (send.py still checks)');
ok(str_contains(TaskCall::held(22, ['app/lib/GaugeTasks.php'], [['path' => 'app/lib/GaugeTasks.php', 'why' => 'x', 'release' => '', 'session' => 'session_y']]), 'session session_y'), 'held: a claim with no release names its session');
TaskCall::$claims = fn () => $cl;
ok(TaskCall::claims() === $cl, 'held: the claims seam');
TaskCall::$claims = null;

// failure
ok(TaskCall::parseOutcome('Task call 923-1: timeout · the job stopped · run: https://github.com/x') === ['923-1', 'timeout', 'the job stopped · run: https://github.com/x'], 'failure: outcome parsed');
ok(TaskCall::parseOutcome('started work') === null, 'failure: a non-outcome record is ignored');
ok(str_starts_with(TaskCall::helpWords(1, 'c', 'timeout'), 'Help request: ') && str_contains(TaskCall::helpWords(1, 'c', 'timeout'), 'not retried'), 'failure: first → help request, no retry');
ok(str_contains(TaskCall::helpWords(2, 'c', 'failed'), 'escalation flow'), 'failure: second → escalation');

// #628 R2 (CEO Tier 4 ruling G3, move 2088): counted since the last session resolution; the machinery's failures typed and not counted
$q = fn (int $i, string $b) => ['id' => $i, 'kind' => 'question', 'session' => 'system · Project Manager', 'body' => $b];
$a = fn (int $i, string $k, string $who, string $b) => ['id' => $i, 'kind' => $k, 'session' => $who, 'body' => $b];
ok(TaskCall::resolution([]) === 0, 'resolution: none on a new ticket');
ok(TaskCall::resolution([$q(1, TaskCall::helpWords(2, 'c', 'failed')), $a(2, 'result', 'Builder (session_x)', 'Escalation done: the mirror reads again')]) === 2, 'resolution: a session\'s "Escalation done" result');
ok(TaskCall::resolution([$q(1, TaskCall::helpWords(1, 'c', 'failed')), $a(3, 'answer', 'CEO (session_c)', 'Answered: the brief now names the mirror')]) === 3, 'resolution: a session\'s answer to a failure\'s help request');
ok(TaskCall::resolution([$q(1, 'Help request (the Project Manager, from run #41, for a session): idle'), $a(3, 'answer', 'CEO (session_c)', 'x')]) === 0, 'resolution: an answer to a stall\'s ask is not one');
ok(TaskCall::resolution([$q(1, TaskCall::helpWords(2, 'c', 'failed')), $a(2, 'answer', 'system · ADR manager', 'already set'), $a(3, 'result', 'PM task call (9-1)', 'Escalation done: x')]) === 0, 'resolution: neither the system\'s answer nor a task call\'s "Escalation done"');
ok(TaskCall::resolution([$q(1, TaskCall::helpWords(2, 'c', 'failed')), $a(4, 'answer', 'Builder (session_x)', 'a'), $a(5, 'answer', 'Builder (session_x)', 'b')]) === 4, 'resolution: a second answer with no help request open is not a new one');
ok(TaskCall::isSession('Session (session_01X)') && !TaskCall::isSession('PM task call (12-1)') && !TaskCall::isSession('system · Project Manager') && !TaskCall::isSession('Jason'), 'isSession: a session\'s name only');
ok(TaskCall::machinery('RESULT: refused — send.py refused: app/lib/GaugeTasks.php is held by release queue-review-2.zip') === 'apply-send-blocked', 'machinery: files held by another release');
ok(TaskCall::machinery('RESULT: fail — the live mirror is unreadable in this job') === 'mirror-unreadable', 'machinery: the mirror unreadable');
ok(TaskCall::machinery('RESULT: fail — Done when: "0162 has its note"; its last note is 2026-11-25') === '', 'machinery: a ticket\'s own failed check is not');
ok(str_contains(TaskCall::helpWords(2, 'c', 'failed'), TaskCall::DONE . ': <what it cleared>') && str_contains(TaskCall::helpWords(2, 'c', 'failed'), 'since its last resolution'), 'escalation words: how it returns to the agents');
$s0 = TaskCall::state(new StubPDO(['answer' => ['id' => 55, 'body' => $body], 'calls' => 0, 'fails_since' => 0, 'fails' => 0, 'help' => 0, 'records' => []]), 923);
ok(TaskCall::decide($s0, true, 'session', 'apply') === '' && TaskCall::decide($s0, true, 'session', 'verify') === '', 'after a resolution (no failures counted, no help open): apply and verify start again');

// #905 (help plan G17, G15, G20): a question is the next step, a stale apply redrafts, an unreachable site retries, a fenced ticket gets no build call
ok(TaskCall::endsOnQuestion('apply', 'asked') && TaskCall::endsOnQuestion('verify', 'asked') && TaskCall::endsOnQuestion('approve', 'asked'), 'question: any kind ending "asked" ends on its question');
ok(TaskCall::endsOnQuestion('scope', 'failed') && TaskCall::endsOnQuestion('collect', 'failed') && !TaskCall::endsOnQuestion('apply', 'failed') && !TaskCall::endsOnQuestion('verify', 'timeout'), 'question: an older brief\'s fail counts only for the kinds that ask');
ok(TaskCall::parseOutcome('Task call 905-261217: asked · which item?') === ['905-261217', 'asked', 'which item?'], 'question: the outcome parses as asked');
ok(TaskCall::machinery('the machinery: the live site could not be read by the job\'s live read (3 tries over about 4 minutes); no session was called') === 'site-unreachable', 'unreachable: the verify\'s site miss is the machinery\'s (retried)');
ok(TaskCall::fenceWhy('apply', 'a build reached a public page') !== '' && str_contains(TaskCall::fenceWhy('apply', 'x'), 'Founder'), 'fence: a Founder-held ticket gets no apply call');
ok(TaskCall::fenceWhy('apply', null) === '' && TaskCall::fenceWhy('verify', 'x') === '', 'fence: an unfenced ticket, and a verify, start');
ok(TaskCall::draftAside('the draft\'s check was stale, not a pass') && !TaskCall::draftAside('the draft was unchecked'), 'stale: a draft its check refused is set aside');
ok(DraftCheck::staleAtApply('Refused (stale): fingerprint mismatch') && !DraftCheck::staleAtApply('php -l failed'), 'stale: only a stale fingerprint is redrafted');

echo $fail ? "$fail failed\n" : "all passed\n"; exit($fail ? 1 : 0);
