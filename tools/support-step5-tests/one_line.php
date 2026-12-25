<?php
// #2527 (support queue release 3a; design #2487 v5, move 22429; plan handoffs/2527-plan.md r2): the one true line. SupportQueue::standing() says where a
// ticket stands, the same on the list's row (tv_support_line, placed by release 2) and at the top of the ticket (tv_support_top_line): the line, the task
// count (taskCounts, move 22183 (8)) and the lateness (lateness(), moves 22223, 22354), read from the words a person sees (build-notes); the progress wheel
// only while a task's call is live (#2333; ADR C, move 22470); the line names who holds the answer task (the CTO's Tier IV ruling on #2527); the read-only
// {act: standing} of /api/support.php. Real classes on MariaDB. "support-one-line-test" is this file passing.
//   php one_line.php <site root>/app <site root>/website [<out dir>]      (OL_TZ=UTC runs it in UTC; America/Phoenix, live's zone, by default)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $web = rtrim($argv[2] ?? '', '/'); $out = rtrim($argv[3] ?? '', '/') ?: sys_get_temp_dir() . '/ol-' . bin2hex(random_bytes(3));
if (!is_file($app . '/admin/support-ticket-console.php') || !is_file($web . '/api/support.php')) { fwrite(STDERR, "usage: php one_line.php <site root>/app <site root>/website [<out dir>]\n"); exit(2); }
date_default_timezone_set(getenv('OL_TZ') ?: 'America/Phoenix');   // #2456's lesson: run in live's zone
require_once __DIR__ . '/../test-db.php';
$dsn = getenv('MYSQL_TEST_DSN') ?: ''; if ($dsn === '') { fwrite(STDERR, "set MYSQL_TEST_DSN\n"); exit(2); }
putenv('TV_TEST=1'); @mkdir($out, 0777, true);
require_once $app . '/admin/widgets.php'; require_once $app . '/admin/support-ticket-console.php';
$pdo = new PDO($dsn, getenv('MYSQL_TEST_USER') ?: 'root', getenv('MYSQL_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (['support_tickets', 'support_ticket_seq', 'support_tasks', 'support_thread', 'support_ticket_links'] as $t) $pdo->exec('DROP TABLE IF EXISTS ' . $t);
$S = 'SupportQueue'; $S::reset(); $S::$follow = false;
SupportRun::$staging = false; SupportRun::$sender = fn () => '';   // nothing is sent anywhere
@mkdir($app . '/data', 0777, true); $pf = $app . '/data/support-paused.json'; $kept = is_file($pf) ? (string) file_get_contents($pf) : null;
file_put_contents($pf, '{"why":"one_line test: no runner starts"}');   // tasks stay Queued: this test reads the line, not the runners
register_shutdown_function(function () use ($pf, $kept) { if ($kept === null) @unlink($pf); else file_put_contents($pf, $kept); });
if (!method_exists($S, 'standing') || !method_exists($S, 'lateness')) { echo "FAIL SupportQueue::standing / lateness are missing\n"; exit(1); }
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$words = fn (string $h) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES)));
$day = fn (int $d) => gmdate('Y-m-d H:i:s', time() + $d * 86400);
$mk = function (string $subject, int $prio = 3, int $tier = 1) use ($pdo, $S): int { return $S::open($pdo, ['channel' => 'Agent', 'category' => 'Issue', 'area' => 'local/listings', 'subject' => $subject, 'request' => $subject . '.', 'sent_by' => 'Session', 'priority' => $prio, 'tier' => $tier], 'Code'); };
$set = function (int $id, array $f) use ($pdo) { $q = $pdo->prepare('UPDATE support_tickets SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?'); $q->execute(array_merge(array_values($f), [$id])); };
$task = function (int $id, string $what, string $agent, string $status = 'Queued', string $call = '', string $next = '') use ($pdo): int {
    $pdo->prepare('INSERT INTO support_tasks (ticket_id, at, task, action, agent, status, call_id, next_step, done_at) VALUES (?, UTC_TIMESTAMP(), ?, \'build\', ?, ?, ?, ?, ?)')->execute([$id, $what, $agent, $status, $call, $next, $status === 'Done' ? gmdate('Y-m-d H:i:s') : null]);
    return (int) $pdo->lastInsertId();
};
$live = fn () => 'st-1-' . gmdate('ymdHis');   // a call sent just now, inside SupportRun::LOST_CALL_MIN
$stale = fn () => 'st-1-' . gmdate('ymdHis', time() - (SupportRun::LOST_CALL_MIN + 5) * 60);
$T = fn (int $id) => $S::ticket($pdo, $id);
$top = function (int $id) use ($pdo, $T): string { $h = tv_support_ticket_page($pdo, $T($id)); return explode('</div>', explode('data-sq-id="' . $id . '"', $h, 2)[1] ?? '', 3)[0] . '</div>' . (explode('</div>', explode('data-sq-id="' . $id . '"', $h, 2)[1] ?? '', 3)[1] ?? ''); };
$page = fn (int $id) => tv_support_ticket_page($pdo, $T($id));
$row = function (int $id) use ($pdo, $T, $S): string { $s = $S::standing($pdo, $T($id)); return tv_support_line($s, $id) . tv_support_late($s, $id) . tv_support_count($s, $id) . tv_support_wheel($s, $id); };   // the row's parts, as release 2 places them
$txt = fn (string $h, string $attr, int $id) => preg_match('/' . $attr . '="' . $id . '"[^>]*>([^<]*)</', $h, $m) ? html_entity_decode($m[1], ENT_QUOTES) : null;

// (1) lateness, from the ticket's own due date, in words
$L = fn (string $due, string $st = 'Resolving') => $S::lateness(['status' => $st, 'due_at' => $due]);
$ok('lateness: due yesterday reads "Late by 1 day"', $L($day(-1)) === 'Late by 1 day', $L($day(-1)));
$ok('lateness: due 6 days ago reads "Late by 6 days"', $L($day(-6)) === 'Late by 6 days', $L($day(-6)));
$ok('lateness: due today reads "Due today" (due by the end of that day, UTC)', $L(gmdate('Y-m-d 23:59:59')) === 'Due today' && $L(gmdate('Y-m-d 00:00:01')) === 'Due today');
$ok('lateness: due in 3 days reads "in 3 days", in 1 day "in 1 day"', $L($day(3)) === 'in 3 days' && $L($day(1)) === 'in 1 day');
$ok('lateness: Resolved, Closed, merged and no due date say nothing', $L($day(-6), 'Resolved') === '' && $L($day(-6), 'Closed') === '' && $S::lateness(['status' => 'Resolving', 'due_at' => '']) === '' && $S::lateness(['status' => 'Resolving', 'due_at' => $day(-2), 'merged_into' => 4]) === '');
$ok('lateness: the day is the UTC day, whatever the server\'s zone (' . date_default_timezone_get() . ')', $S::lateness(['status' => 'Incoming', 'due_at' => '2026-12-20 23:30:00'], '2026-12-21 00:10:00') === 'Late by 1 day' && $S::lateness(['status' => 'Incoming', 'due_at' => '2026-12-21 00:10:00'], '2026-12-20 23:30:00') === 'in 1 day');

// (2) one ticket in each status: the list's parts and the page's top give the same line, count and lateness, read from the visible words
$cases = [];
$id = $mk('New and untouched'); $set($id, ['due_at' => $day(2)]); $cases['Incoming'] = [$id, 'new', 'New: waiting to be picked up'];
$id = $mk('Diagnosing with a running task'); $set($id, ['status' => 'Diagnosing', 'due_at' => $day(-6)]); $k = $task($id, 'Find the cause', 'Builder', 'Running', $live()); $task($id, 'Old step', 'Builder', 'Done');
$cases['Diagnosing'] = [$id, 'running', 'Running now: Builder, task #' . $k . ': Find the cause'];
$id = $mk('Evaluating queued'); $set($id, ['status' => 'Evaluating', 'due_at' => $day(0)]); $task($id, 'Weigh the options', 'Project Manager');
$cases['Evaluating'] = [$id, 'queued', 'Queued: held by the queue\'s pause'];
$id = $mk('Resolving stopped'); $set($id, ['status' => 'Resolving', 'due_at' => $day(-1)]); $k = $task($id, 'Make the fix', 'Builder', 'No-go', '', 'Stopped: the fix failed its test');
$cases['Resolving'] = [$id, 'stopped', 'Stopped: task #' . $k . ': Stopped: the fix failed its test'];
$id = $mk('Escalated with a question', 3, 3); $set($id, ['status' => 'Diagnosing']); $S::escalate($pdo, $id, 'How should a bounced reply be caught?', 'Code');
$fallback = $S::standing($pdo, $T($id))['line'];   // no answer task yet: the role at its tier (roleAt)
$q = $pdo->prepare("SELECT agent FROM support_tasks WHERE ticket_id = ? AND task LIKE 'Answer the escalation%' ORDER BY id DESC LIMIT 1"); $q->execute([$id]); $holder = (string) $q->fetchColumn();
if ($holder === '') { $holder = SupportRun::answerer((int) $T($id)['tier']); $task($id, 'Answer the escalation: read the ticket\'s open question', $holder); }   // as SupportRun gives it on live
$cases['Escalated'] = [$id, 'waiting', null];
$id = $mk('Pending on the requester'); $set($id, ['status' => 'Pending', 'pending_kind' => 'requester', 'pending_detail' => 'their screenshot of the error']);
$cases['Pending'] = [$id, 'waiting', 'Waiting for the requester: their screenshot of the error'];
$id = $mk('Verifying'); $set($id, ['status' => 'Verifying']); $task($id, 'Make the fix', 'Builder', 'Done'); $cases['Verifying'] = [$id, null, null];
$id = $mk('Resolved'); $set($id, ['status' => 'Resolved']); $cases['Resolved'] = [$id, 'done', 'Resolved: it closes when the requester confirms, or after 3 days'];
$id = $mk('Closed'); $set($id, ['status' => 'Closed']); $cases['Closed'] = [$id, 'done', 'Closed'];
foreach ($cases as $st => [$id, $kind, $line]) {
    $s = $S::standing($pdo, $T($id)); $h = $page($id); $r = $row($id);
    if ($kind !== null) $ok("$st: the kind is $kind", $s['kind'] === $kind, $s);
    if ($line !== null) $ok("$st: the line reads \"$line\"", $s['line'] === $line, $s['line']);
    foreach (['data-sq-line' => 'line', 'data-sq-late' => 'late', 'data-sq-count' => 'count'] as $attr => $what) {
        $a = $txt($r, $attr, $id); $b = $txt($h, $attr, $id);
        if ($what === 'late' && (string) $s['late'] === '') { $ok("$st: no lateness on the row or the page", ($a === null || $a === '') && strpos($h, 'data-sq-late="' . $id . '"') === false); continue; }
        $ok("$st: the list and the page show the same $what (\"$a\")", $a !== null && $a !== '' && $a === $b, [$a, $b]);
    }
    [$cn, $cd] = $S::taskCounts($pdo, $id);
    $ok("$st: the count is taskCounts ($cd of $cn), on the row and in the page's task panel", $txt($r, 'data-sq-count', $id) === tv_support_count_words([$cn, $cd]) && strpos($h, 'Resolution tasks (' . $cd . '/' . $cn . ' complete)') !== false);
    $ok("$st: the page's line sits at the top, before the tasks", strpos($h, 'data-sq-line="' . $id . '"') !== false && strpos($h, 'data-sq-line="' . $id . '"') < strpos($h, 'id="st-tasks"'));
}
[$eid] = $cases['Escalated']; $s = $S::standing($pdo, $T($eid));
$ok('Escalated: the line names who holds the answer task, as the task does (the CTO\'s Tier IV ruling on #2527)', $holder !== '' && strpos($s['line'], 'Waiting for the ' . $holder . ': How should a bounced reply be caught?') === 0 && $s['who'] === 'the ' . $holder, [$holder, $s['line']]);
$ok('Escalated: with no answer task yet, the line names the role at its tier (roleAt: Tier IV, the Tier IV executive; move 20666)', strpos($fallback, 'Waiting for the Tier IV executive: How should a bounced reply be caught?') === 0, $fallback);
$ok('Escalated: #st-wait is the line (B7), and Next says who answers', strpos($page($eid), 'id="st-wait" data-sq-id="' . $eid . '"') !== false && strpos($s['next'], 'answers it here') !== false);
$ok('Diagnosing: the lateness is "Late by 6 days" in words, on the page', $txt($page($cases['Diagnosing'][0]), 'data-sq-late', $cases['Diagnosing'][0]) === 'Late by 6 days');
$ok('a ticket that waits on nobody has no #st-wait (it keeps its #st-one)', strpos($page($cases['Diagnosing'][0]), 'id="st-wait"') === false && strpos($page($cases['Diagnosing'][0]), 'id="st-one"') !== false);

// (3) the late step (moves 22223, 22274; ADR A): Escalated, no question open, and who restarts it
$id = $mk('A late step', 3, 2); $set($id, ['status' => 'Escalated', 'status_at' => gmdate('Y-m-d H:i:s', time() - 30 * 3600)]);
$s = $S::standing($pdo, $T($id));
$ok('late step: an Escalated ticket with no question open reads "Late step: no question is open. The Project Manager restarts it."', $s['kind'] === 'late_step' && $s['line'] === 'Late step: no question is open. The Project Manager restarts it.', $s);
$ok('late step: the Project Manager reads "You restart it."', $S::standing($pdo, $T($id), 'pm')['line'] === 'Late step: no question is open. You restart it.');
$ran = gmdate('Y-m-d\\TH:i:s\\Z', strtotime($T($id)['status_at'] . ' UTC') + ($S::ALLOWED['Escalated'][$S::windowPriority($pdo, $T($id))] ?? 0) * 60);
$ok('late step: "N hours over", and when its time ran out on the top line itself, in UTC for data-tv-time (R27)', (bool) preg_match('/^\d+ hours over$/', $s['over']) && strpos($top($id), 'Its time ran out <time datetime="' . $ran . '" data-tv-time data-tv-short>') !== false, [$s['over'], $ran]);
$ok('over: nothing where the status has no time allowed (Pending)', $S::standing($pdo, $T($cases['Pending'][0]))['over'] === '');

// (4) the wheel (#2333): only while a task's call is live
$id = $mk('Wheel'); $set($id, ['status' => 'Resolving']); $k = $task($id, 'Build it', 'Builder', 'Running', $live());
$ok('wheel: shown with a task whose call is live', $S::standing($pdo, $T($id))['running'] === true && strpos($page($id), 'data-sq-wheel="' . $id . '" role="img" aria-label="A task is running now" title="A task is running now">') !== false);
$pdo->exec("UPDATE support_tasks SET status = 'Done', done_at = UTC_TIMESTAMP() WHERE id = $k");
$ok('wheel: gone once the task is done', $S::standing($pdo, $T($id))['running'] === false && strpos($page($id), 'data-sq-wheel="' . $id . '" role="img" aria-label="A task is running now" title="A task is running now" hidden>') !== false);
$k2 = $task($id, 'Build it again', 'Builder', 'Running', $stale());
$ok('wheel: a call older than the lost-call window shows none (never decoration)', $S::standing($pdo, $T($id))['running'] === false);
$pdo->exec("UPDATE support_tasks SET status = 'Queued', call_id = '' WHERE id = $k2");
$ok('wheel: a Queued task with no call, held by the pause, shows none', $S::standing($pdo, $T($id))['running'] === false);
$ok('wheel: never a busy control: the span is no button and carries no tv-busy', strpos($row($id), '<span class="sq-wh"') !== false && strpos($row($id), 'tv-busy') === false);

// (5) counts: a withdrawn task and a resolver leave both numbers (move 22183 (8); B9)
$id = $mk('Counts'); $set($id, ['status' => 'Resolving']);
$task($id, 'A', 'Builder', 'Done'); $task($id, 'B', 'Builder'); $w = $task($id, 'C', 'Builder', 'Withdrawn'); $task($id, 'Resolve task #' . $w . ': run it again', 'Project Manager', 'Done');
$ok('counts: 1 of 2 on the row and on the page', $txt($row($id), 'data-sq-count', $id) === '1 of 2 tasks done' && strpos($page($id), 'Resolution tasks (1/2 complete)') !== false);
$id = $mk('No tasks'); $set($id, ['status' => 'Diagnosing']);
$ok('counts: none reads "No tasks yet"; the line says what to do', $txt($row($id), 'data-sq-count', $id) === 'No tasks yet' && $S::standing($pdo, $T($id))['line'] === 'No task is open: it has no tasks', $S::standing($pdo, $T($id)));

// (6) edges and failures
$id = $mk('Long'); $set($id, ['status' => 'Pending', 'pending_kind' => 'service', 'pending_detail' => str_repeat('a very long word list ', 11)]);
$s = $S::standing($pdo, $T($id)); $ok('a long wait is cut with "…", never past 250 characters', mb_strlen($s['line']) <= 250 && mb_substr($s['line'], -1) === '…', mb_strlen($s['line']));
$a = $mk('Kept'); $b = $mk('Merged away'); $set($b, ['merged_into' => $a]);
$ok('a merged ticket names its keeper', $S::standing($pdo, $T($b))['line'] === 'Merged into ' . $T($a)['ticket_no'] . ': its work goes on there');
$id = $mk('No agent'); $set($id, ['status' => 'Resolving']); $k = $task($id, 'Run it', '', 'Running', $live());
$ok('a running task with no agent still reads true', $S::standing($pdo, $T($id))['line'] === 'Running now: task #' . $k . ': Run it');
$ok('words are escaped on the row and the page', (function () use ($mk, $set, $task, $row, $page) { $i = $mk('Esc'); $set($i, ['status' => 'Resolving']); $task($i, '<b>bold</b> & "q"', 'Builder', 'Running', 'st-1-' . gmdate('ymdHis')); return strpos($row($i), '<b>bold</b>') === false && strpos($page($i), '&lt;b&gt;bold&lt;/b&gt;') !== false; })());
$bad = new class('sqlite::memory:') extends PDO { public function prepare($q, $o = []): PDOStatement|false { throw new PDOException('the database is away'); } public function query($q, $m = null, ...$a): PDOStatement|false { throw new PDOException('the database is away'); } public function exec($q): int|false { throw new PDOException('the database is away'); } };
$s = $S::standing($bad, $T($cases['Resolving'][0]));
$ok('a failed read says so, never a wrong line, and never throws', $s['kind'] === 'unknown' && $s['line'] === 'Its state couldn\'t be read just now. Reload in a minute.', $s);
$ok('Jason on his own login reads "Waiting for you" where it waits for Jason; others read his name', (function () use ($S, $pdo, $mk, $set, $T) { $i = $mk('For Jason', 3, 5); $set($i, ['status' => 'Pending', 'pending_kind' => 'founder', 'pending_detail' => 'approve the playbooks draft']); $a = $S::standing($pdo, $T($i), 'founder')['line']; $b = $S::standing($pdo, $T($i))['line']; return strpos($a, 'Waiting for you') === 0 && strpos($b, 'Waiting for Jason') === 0; })());

// (7) release 1's guard: staff outside a restricted ticket get its status and owner only (#2525's access(), when it exists). A child process with a
// stand-in access() proves the mask (Release & QA 1, 5): no words, no lateness, no since, no count; the wheel stays (it carries no words: #2525).
if (method_exists($S, 'access')) $ok('release 1 guard: access() is live: its own test covers the mask', true);
else {
    $ok('release 1 guard: while access() is missing, nothing is masked', $S::standing($pdo, $T($cases['Pending'][0]))['kind'] === 'waiting');
    $src = (string) file_get_contents($app . '/lib/SupportQueue.php'); $stub = sys_get_temp_dir() . '/ol-mask-' . bin2hex(random_bytes(3)); @mkdir($stub . '/lib', 0777, true);
    foreach (glob($app . '/lib/*.php') as $f) if (basename($f) !== 'SupportQueue.php') @symlink($f, $stub . '/lib/' . basename($f));
    @symlink($app . '/data', $stub . '/data'); @symlink($app . '/admin', $stub . '/admin');
    file_put_contents($stub . '/lib/SupportQueue.php', (string) preg_replace('/\n}\s*$/', "\n    public static function access(PDO \$p, array \$t, ?array \$v = null): string { return (string) (getenv('OL_ACCESS') ?: 'full'); }\n}\n", $src));
    $child = '<?php require ' . var_export(__DIR__ . '/../test-db.php', true) . '; require ' . var_export($stub . '/lib/SupportQueue.php', true) . '; $pdo = new PDO(getenv("MYSQL_TEST_DSN"), getenv("MYSQL_TEST_USER") ?: "root", getenv("MYSQL_TEST_PASS") ?: "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); echo json_encode(SupportQueue::standing($pdo, SupportQueue::ticket($pdo, (int) $argv[1])));';
    file_put_contents($stub . '/child.php', $child);
    $run = function (string $acc, int $id) use ($stub): array { $e = getenv(); $e['OL_ACCESS'] = $acc; $pp = proc_open([PHP_BINARY, $stub . '/child.php', (string) $id], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $e); $o = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($pp); return json_decode($o, true) ?: ['raw' => $o]; };
    [$did] = $cases['Diagnosing']; $m = $run('outside', $did); $t0 = $T($did);
    $ok('release 1 guard: outside staff get only "<status> · <owner>", no lateness, since, count, who, next or over; the wheel stays', ($m['kind'] ?? '') === 'private' && $m['line'] === $t0['status'] . ' · ' . ($t0['assigned'] !== '' ? $t0['assigned'] : 'Unassigned') && $m['late'] === '' && $m['since'] === '' && $m['tasks'] === [0, 0] && $m['who'] === '' && $m['next'] === '' && $m['over'] === '' && $m['running'] === true, $m);
    $ok('release 1 guard: the maker is masked the same way; a full reader is not', ($run('maker', $did)['kind'] ?? '') === 'private' && ($run('full', $did)['kind'] ?? '') === 'running');
    exec('rm -rf ' . escapeshellarg($stub));
}

// (7b) the edges Release & QA found: a zero or unreadable due date; "you" only for the one it waits for; a late step's time never in the future; a stale Running task; the CEO's reminder words
$ok('lateness: a zero or unreadable due date says nothing (MySQL 5.7 imports)', $S::lateness(['status' => 'Resolving', 'due_at' => '0000-00-00 00:00:00']) === '' && $S::lateness(['status' => 'Resolving', 'due_at' => 'soon']) === '');
$ok('"you" only for the one it waits for: the Project Manager and Jason read a requester wait as "Waiting for the requester"', strpos($S::standing($pdo, $T($cases['Pending'][0]), 'pm')['line'], 'Waiting for the requester') === 0 && strpos($S::standing($pdo, $T($cases['Pending'][0]), 'founder')['line'], 'Waiting for the requester') === 0);
$ok('"you": the CEO reads "Waiting for you" on the CEO\'s question; the Project Manager reads the CEO', ($holder === 'CEO') ? strpos($S::standing($pdo, $T($eid), 'ceo')['line'], 'Waiting for you: ') === 0 && strpos($S::standing($pdo, $T($eid), 'pm')['line'], 'Waiting for the CEO') === 0 : true, [$holder, $S::standing($pdo, $T($eid), 'ceo')['line']]);
$id = $mk('Late step just now', 3, 2); $set($id, ['status' => 'Escalated', 'status_at' => gmdate('Y-m-d H:i:s')]); $s = $S::standing($pdo, $T($id));
$ok('late step: its "time ran out" is never a time still to come', $s['kind'] !== 'late_step' || strtotime($s['since'] . ' UTC') <= time() + 1, $s);
$id = $mk('Stale running'); $set($id, ['status' => 'Resolving']); $k = $task($id, 'Build it', 'Builder', 'Running', $stale());
$s = $S::standing($pdo, $T($id)); $ok('a Running task on a stale call never reads "No task is open"', strpos($s['line'], 'No task is open') === false && $s['running'] === false && strpos($s['line'], 'task #' . $k) !== false, $s['line']);

// (8) the page's script: one request for every ticket on it, only while visible, faster while one runs, never a browser dialog (R24)
$h = $page($cases['Diagnosing'][0]);
$ok('script: asks /api/support.php {act: standing, ids} with the CSRF token, 15 s while running and 60 s otherwise, at once on visibilitychange', substr_count($h, 'window.TvLine={refresh:ask}') === 1 && strpos($h, 'act:"standing",ids:l') !== false && strpos($h, 'running()?15000:60000') !== false && strpos($h, '"visibilitychange"') !== false && strpos($h, 'X-CSRF-Token') !== false);
$ok('script and page: no alert, confirm or prompt in the line\'s parts', !preg_match('/\b(alert|confirm|prompt)\(/', tv_support_line_script() . tv_support_top_line($pdo, $T($cases['Diagnosing'][0]), $S::standing($pdo, $T($cases['Diagnosing'][0])))));
file_put_contents("$out/ticket-running.html", '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14">' . $h . '</body>');
file_put_contents("$out/ticket-late.html", '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14">' . $page($cases['Escalated'][0]) . '</body>');

// (9) the API's read: before the one-ticket lookup, staff only, 1 to 100 ids, each ticket on its own
$tmp = sys_get_temp_dir() . '/ol-api-' . bin2hex(random_bytes(3)); @mkdir($tmp . '/website/api', 0777, true); @mkdir($tmp . '/app', 0777, true);
exec('cp -r ' . escapeshellarg($app . '/lib') . ' ' . escapeshellarg($tmp . '/app/lib') . ' && cp -r ' . escapeshellarg($app . '/admin') . ' ' . escapeshellarg($tmp . '/app/admin') . ' && mkdir -p ' . escapeshellarg($tmp . '/app/data') . ' && cp ' . escapeshellarg($pf) . ' ' . escapeshellarg($tmp . '/app/data/'));
copy($web . '/api/support.php', $tmp . '/website/api/support.php');
file_put_contents($tmp . '/app/lib/Database.php', '<?php final class Database { public static function connection(): PDO { return new PDO(' . var_export($dsn, true) . ', ' . var_export(getenv('MYSQL_TEST_USER') ?: 'root', true) . ', ' . var_export(getenv('MYSQL_TEST_PASS') ?: '', true) . ', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); } }');
file_put_contents($tmp . '/app/admin/Access.php', '<?php final class Access { public static function canOpen(string $m): bool { return getenv("T_CAN") === "1"; } }');
file_put_contents($tmp . '/app/lib/Workspaces.php', '<?php if (!class_exists("Workspaces")) { final class Workspaces {} }');
file_put_contents($tmp . '/app/bootstrap.php', '<?php require_once __DIR__ . "/lib/Database.php"; if (!function_exists("tv_w_e")) { function tv_w_e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES); } }
final class Auth { public static function currentUser(): ?array { return getenv("T_USER") === "-" ? null : ["id" => 7, "display_name" => getenv("T_USER")]; } }
final class Response { public static function requireMethod(string $m): void {} public static function requireCsrf(): void { if (getenv("T_CSRF") !== "1") self::error("Bad token", 403, "csrf"); }
  public static function jsonBody(): array { return json_decode((string) getenv("T_BODY"), true) ?: []; }
  public static function success($d = []) { echo json_encode(["ok" => true] + $d); exit; }
  public static function error(string $m, int $c = 400, string $k = "") { echo json_encode(["ok" => false, "error" => ["message" => $m, "code" => $k], "http" => $c]); exit; } }');
$call = function (array $body, array $env = []) use ($tmp) {
    $e = array_merge(['PATH' => getenv('PATH') ?: '/usr/bin', 'TV_TEST' => '1'], ['T_CAN' => '1', 'T_CSRF' => '1', 'T_USER' => 'Staff', 'T_BODY' => json_encode($body)], $env);
    $p = proc_open([PHP_BINARY, $tmp . '/website/api/support.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp, $e);
    $o = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); proc_close($p);
    return json_decode($o, true) ?: ['raw' => $o . $err];
};
$ids = array_map(fn ($c) => $c[0], $cases);
$r = $call(['act' => 'standing', 'ids' => array_merge($ids, [999999])]);
$same = true; foreach ($cases as $st => [$id]) { $s = $S::standing($pdo, $T($id)); $g = $r['standing'][(string) $id] ?? null; if (!$g || $g['line'] !== $s['line'] || $g['late'] !== $s['late'] || $g['running'] !== $s['running'] || $g['count'] !== tv_support_count_words($s['tasks'])) $same = false; }
$ok('API: {act: standing} gives each ticket the page\'s line, lateness, count and wheel, with no id', ($r['ok'] ?? false) === true && $same, $r);
$ok('API: a ticket that isn\'t here is left out, never an error for the rest', !isset($r['standing']['999999']) && count($r['standing'] ?? []) === count($cases));
$ok('API: more than 100 ids, or none, is refused with the reason', ($call(['act' => 'standing', 'ids' => range(1, 101)])['error']['code'] ?? '') === 'ids' && ($call(['act' => 'standing'])['error']['code'] ?? '') === 'ids');
$ok('API: refused signed out, without Back-Office, or without the CSRF token', ($call(['act' => 'standing', 'ids' => $ids], ['T_USER' => '-'])['error']['code'] ?? '') === 'unauthenticated' && ($call(['act' => 'standing', 'ids' => $ids], ['T_CAN' => '0'])['error']['code'] ?? '') === 'not_allowed' && ($call(['act' => 'standing', 'ids' => $ids], ['T_CSRF' => '0'])['error']['code'] ?? '') === 'csrf');
exec('rm -rf ' . escapeshellarg($tmp));

echo "\n$n checks, $fails failed" . ($fails ? '' : ' (support-one-line-test passes)') . "\n";
exit($fails ? 1 : 0);
