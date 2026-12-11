<?php
// tools/queue-dispatch-tests/question-verdict.php — help plan G17, G15 and G20 (#628, 2026-12-10) on a real MariaDB, on TaskCall.php:
//   G17: a scope or collect call that records its one question ends "asked": no incident, no help request, not counted; the next call of
//        its step waits for the answer; an older brief's "failed" after a question reads the same; the data fix answers only the help
//        requests those calls raised on G17's tickets, backed up, safe twice, with its Undo.
//   G15: a verify whose live read couldn't reach the site (outcome.py MACHINERY_SITE) is typed site-unreachable, called again, not
//        counted, no help request, until MAX_FAILS since the last resolution. (The stale apply: tools/pm-task/stale-apply.php.)
//   G20: no call but a verify on a ticket the fence sent back to the Founder; no apply while briefFor says "founder"; the apply brief
//        passes --team-ticket.
//   php tools/queue-dispatch-tests/question-verdict.php <root>/app [migration.sql]   (it resets lv_main; MariaDB, DB_USERNAME/DB_PASSWORD or tv/tv)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php question-verdict.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE team_roster (id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60))");
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE ai_batches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ticket INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '', jobs_path VARCHAR(255) NOT NULL DEFAULT '',
    jobs TEXT NULL, batch_id VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'sending', est_micros BIGINT NOT NULL DEFAULT 0, max_micros BIGINT NOT NULL DEFAULT 0, cost_micros BIGINT NULL,
    by_who VARCHAR(80) NOT NULL DEFAULT '', tries INT NOT NULL DEFAULT 0, next_at DATETIME NULL, error VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, done_at DATETIME NULL)");
foreach (['GaugeTasks', 'QueueDispatch', 'TaskCall', 'TeamRunner', 'DraftCheck', 'BatchRun', 'Switches', 'Corrections'] as $c) require_once $app . '/lib/' . $c . '.php';
GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); TeamRunner::ensure($pdo); Corrections::ensure($pdo);
if (!$pdo->query("SHOW COLUMNS FROM control_gauge_tasks LIKE 'build_brief'")->fetch()) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$sw = function (string $k, string $state) use ($pdo) { $pdo->prepare("REPLACE INTO feature_switches (switch_key, state, killed, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())")->execute([$k, $state]); Switches::fresh($pdo, $k); };
$sw('pm_task_calls', 'on'); $sw('team_runner', 'on');
$sent = []; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { $sent[] = $p; return ''; }; TaskCall::$claims = fn () => [];
$add = function (int $id, array $x = []) use ($pdo) {
    $r = $x + ['stage' => 'confirmation', 'session' => ''];
    $pdo->prepare("INSERT INTO control_gauge_tasks (id, gauge, item, what, why, source, kind, ticket, stage, goal, done_when, build_brief, in_scope, owner, session, session_at, at)
        VALUES (?, 'area:records', ?, ?, 'why', '', 'fix', 'work', ?, 'g', 'the page shows it', 'Set A to 2.', 'app/lib/Foo.php', 'system · Project Manager', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())")
        ->execute([$id, 'w' . $id, 'Returns ticket ' . $id, $r['stage'], $r['session']]);
    // a step left to confirm keeps a Confirmation ticket open (the PM clears one with nothing left)
    $pdo->prepare("INSERT INTO control_gauge_task_steps (task_id, pos, see, do_what, confirm, at, who, tz) VALUES (?, 1, 'the page', 'look', 'it shows', UTC_TIMESTAMP(), 'pm', '')")->execute([$id]);
};
$pm = 'system · Project Manager';
// a call that ran and failed, as TaskCall::start and pm-task.yml leave it: "Called a task session (<kind>, call <call>)", then its outcome
$failCall = function (int $id, string $kind, string $call, string $line = 'RESULT: fail — its check failed') use ($pdo, $pm) {
    QueueDispatch::record($pdo, $id, $pm, 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task', 'project-manager');
    $as = TaskCall::AS_PREFIX . $call . ')'; $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute([$as, $id]);
    QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $call . ': failed · ' . $line . ' · run: https://github.com/degraffics/traversence/actions/runs/1', 'task call');
};
$openQ = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'question' AND answered_at IS NULL AND body LIKE " . $pdo->quote($like))->fetchColumn();
$rec = fn (int $id, string $like) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND body LIKE " . $pdo->quote($like))->fetchColumn();
$inc = fn (int $id) => (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = $id AND kind = 'incident'")->fetchColumn();
$call = function (int $id, string $kind, string $c) use ($pdo, $pm) {
    QueueDispatch::record($pdo, $id, $pm, 'decision', 'Called a task session (' . $kind . ', call ' . $c . '): repository_dispatch pm-task', 'project-manager');
    $as = TaskCall::AS_PREFIX . $c . ')'; $pdo->prepare('UPDATE control_gauge_tasks SET session = ? WHERE id = ?')->execute([$as, $id]); return $as;
};
$ask = fn (int $id, string $as, string $q) => QueueDispatch::record($pdo, $id, $as, 'question', $q, 'task call');
$out = fn (int $id, string $as, string $c, string $st, string $line) => QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $c . ': ' . $st . ' · ' . $line . ' · run: https://github.com/x/actions/runs/1', 'task call');
$sw('team_runner', 'off');

// ---- G17: the briefs
$brief = fn (string $k) => TaskCall::briefFrom(['id' => 84, 'what' => 'Layout shift', 'goal' => '', 'done_when' => ''], $k, null, [], '84-1', TaskCall::AS_PREFIX . '84-1)', "a goal\n");
$t('scope brief: its question ends "RESULT: question", never "RESULT: fail"', str_contains($brief('scope'), 'and end with RESULT: question') && !preg_match('/question[^\n]*end with RESULT: fail/', $brief('scope')));
$t('collect brief: the same, for its files question and the split question', substr_count($brief('collect'), 'end with RESULT: question') === 2 && !preg_match('/question[^\n]*end with RESULT: fail/', $brief('collect')));
$t('… the result line offers "question" to scope and collect only', str_contains($brief('scope'), '"RESULT: question — ') && !str_contains($brief('verify'), 'RESULT: question') && !str_contains($brief('approve'), 'RESULT: question'));
$t('parseOutcome reads "asked" and "stale"', TaskCall::parseOutcome('Task call 1-2: asked · x')[1] === 'asked' && TaskCall::parseOutcome('Task call 1-2: stale · x')[1] === 'stale');

// ---- G17: a scope call that asked
$add(84, ['stage' => 'planning']); $pdo->exec("UPDATE control_gauge_tasks SET goal = '', done_when = '' WHERE id = 84");
// #1136 (pipeline map 2026-12-11, order 9): a question is now answered at once (by code where it is set, else by an answer call:
// tools/pipeline-repairs-tests/questions.php). G17's own behaviour is checked here with the answer call unable to start (GitHub refusing
// it), so the question stays open as G17 leaves it; the R5 link question, which code answers, is questions.php's.
$keep = TaskCall::$sender; TaskCall::$sender = function (string $ev, array $p) use (&$sent) { if (($p['kind'] ?? '') === 'approve') return 'GitHub refused it (the bench)'; $sent[] = $p; return ''; };
$as = $call(84, 'scope', '84-261210174002'); $ask(84, $as, 'Which response time counts for it? Not set; the PM decides (Tier 2).');
$out(84, $as, '84-261210174002', 'asked', 'Which response time');
$t('a scope call that asked: no incident, no help request', $inc(84) === 0 && $openQ(84, 'Help request%') === 0);
$t('… said on the ticket as its result, the question left open for its decider', $rec(84, 'Task call 84-261210174002 (scope) ended on its question%') === 1 && $openQ(84, 'Which response time%') === 1);
$t('… the call is cleared and not counted', (string) $pdo->query('SELECT session FROM control_gauge_tasks WHERE id = 84')->fetchColumn() === '' && TaskCall::kindFailures($pdo, 84, 'scope') === 0);
$s84 = TaskCall::state($pdo, 84);
$t('… the next scope call waits for the answer', $s84['asked'] === 1 && str_contains(TaskCall::decide($s84, true, 'session', 'scope'), 'open question'));
QueueDispatch::record($pdo, 84, 'CEO (session_01X)', 'answer', 'The 0.1 CLS target: Launch Checklist item 4.', 'ceo');
$t('… and starts again once it is answered', TaskCall::decide(TaskCall::state($pdo, 84), true, 'session', 'scope') === '');
TaskCall::$sender = $keep;

// an older brief's call: the question recorded, then "failed"
$add(86, ['stage' => 'planning']);
$as = $call(86, 'scope', '86-261210172002'); $ask(86, $as, 'Which response time counts at 10,000 rows? The CTO decides.');
$out(86, $as, '86-261210172002', 'failed', 'one question recorded');
$t('an older brief\'s "failed" after its question reads as asked: no incident, no help request', $inc(86) === 0 && $openQ(86, 'Help request%') === 0 && $rec(86, '%ended on its question%') === 1);

// a collect call that asked (a ticket that touches no site file), twice: never escalated
$add(761, ['stage' => 'building']);
foreach (['761-261210172002', '761-261210172502'] as $c) { $as = $call(761, 'collect', $c); $ask(761, $as, 'It touches no site file: close by records (G8)?'); $out(761, $as, $c, 'asked', 'no site file'); }
$t('two collect calls that asked: no incident, no help request, not counted', $inc(761) === 0 && $openQ(761, 'Help request%') === 0 && TaskCall::collectFailures($pdo, 761) === 0);

// a real failure stays one; "asked" with no question recorded is a failure
$add(802, ['stage' => 'planning']);
$as = $call(802, 'scope', '802-261210165503'); $out(802, $as, '802-261210165503', 'failed', 'the mirror read timed out');
$t('a scope call that failed with no question: an incident and a help request, counted', $inc(802) === 1 && $openQ(802, 'Help request: task call 802-%') === 1 && TaskCall::kindFailures($pdo, 802, 'scope') === 1);
$add(803, ['stage' => 'planning']);
$as = $call(803, 'scope', '803-261210165503'); $out(803, $as, '803-261210165503', 'asked', 'x');
$t('"asked" with no question on the ticket is a failure', $inc(803) === 1 && $openQ(803, 'Help request%') === 1 && $rec(803, 'Task call 803-%') === 1);
$add(804, ['stage' => 'confirmation']);
$as = $call(804, 'verify', '804-261210165503'); $ask(804, $as, 'Which page shows it?'); $out(804, $as, '804-261210165503', 'failed', 'not shown');
$t('a verify that failed after a question is still a failure (asking is a scope or collect call\'s result)', $inc(804) === 1 && TaskCall::failures($pdo, 804) === 1);
$add(805, ['stage' => 'building']);
$as = $call(805, 'apply', '805-261210165503'); $ask(805, $as, 'The draft is wrong: which?');
$t('an apply\'s open question doesn\'t hold a collect call (only scope and collect questions do)', TaskCall::state($pdo, 805)['asked'] === 0);

// ---- G15: the live site unreachable
$add(21, ['stage' => 'confirmation']);
$site = "the machinery: the live site could not be read by the job's live read (3 tries over about 4 minutes); no session was called";
$t('machinery() types MACHINERY_SITE as site-unreachable', TaskCall::machinery($site) === 'site-unreachable' && in_array('site-unreachable', TaskCall::MACHINERY, true) && isset(Corrections::TYPES['site-unreachable']));
$sent = [];
$as = $call(21, 'verify', '21-261210172345'); $out(21, $as, '21-261210172345', 'failed', $site);
$t('the first: no help request, not counted, the verify called again at once', $openQ(21, 'Help request%') === 0 && TaskCall::failures($pdo, 21) === 0 && count($sent) === 1 && ($sent[0]['kind'] ?? '') === 'verify' && $rec(21, '%the live site couldn\'t be read by its job (1 of 2%') === 1);
$t('… its incident typed site-unreachable', (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 21 AND kind = 'incident' AND etype = 'site-unreachable'")->fetchColumn() === 1);
$c2 = (string) $pdo->query("SELECT session FROM control_gauge_tasks WHERE id = 21")->fetchColumn(); preg_match('/\((\S+)\)/', $c2, $mm);
$out(21, $c2, $mm[1] ?? 'x', 'failed', $site);
$t('the second since the last resolution: a help request (still not counted as the ticket\'s failure)', $openQ(21, 'Help request%') === 1 && TaskCall::failures($pdo, 21) === 0 && count($sent) === 1);

// ---- G25 (#925): a live-read reader fault is its own machinery type, never "the live site could not be read"
$add(370, ['stage' => 'confirmation']);
$reader = "the machinery: the job's live read reached the site but its reader found no tickets (live-read-empty; live-read.mjs exit 2); no session was called";
$t('G25: machinery() types MACHINERY_READER as live-read-empty, never site-unreachable', TaskCall::machinery($reader) === 'live-read-empty' && TaskCall::machinery($site) === 'site-unreachable' && in_array('live-read-empty', TaskCall::MACHINERY, true) && isset(Corrections::TYPES['live-read-empty']));
$sent = []; $as = $call(370, 'verify', '370-261210180200'); $out(370, $as, '370-261210180200', 'failed', $reader);
$t('… no retry, no help request, not counted, said on the ticket', !array_filter($sent, fn ($x) => (int) ($x['ticket'] ?? 0) === 370) && $openQ(370, 'Help request%') === 0 && TaskCall::failures($pdo, 370) === 0 && $rec(370, '%reader found no tickets: the machinery%live-read-empty%') === 1, [count($sent), $sent[0]['ticket'] ?? null, $sent[0]['kind'] ?? null, $openQ(370, 'Help request%'), TaskCall::failures($pdo, 370)]);
$t('… its incident typed live-read-empty', (int) $pdo->query("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = 370 AND kind = 'incident' AND etype = 'live-read-empty'")->fetchColumn() === 1);
$add(744, ['stage' => 'confirmation']); $as = $call(744, 'verify', '744-261210181500'); $out(744, $as, '744-261210181500', 'failed', $reader);
$rt = $pdo->query("SELECT id, owner FROM control_gauge_tasks WHERE what LIKE 'The task calls% live read reaches the site but its reader finds no tickets%' AND cleared_at IS NULL")->fetchAll(PDO::FETCH_ASSOC);
$t('… one ticket for the Release & QA Engineering Lead, the same one for the next call\'s fault', count($rt) === 1 && $rt[0]['owner'] === TaskCall::READER_OWNER && $rec(744, '%task #' . (int) ($rt[0]['id'] ?? 0) . '%') === 1, $rt);

// ---- G24 (#925): an apply whose zip never reached main: its release move doesn't count
$add(6, ['stage' => 'implementation']); $pdo->exec("UPDATE control_gauge_tasks SET rel = 'paid-ledger-6.zip' WHERE id = 6");
$as = $call(6, 'apply', '6-261210170503'); $out(6, $as, '6-261210170503', 'failed', 'RESULT: fail — PR create failed twice · paid-ledger-6.zip is not in releases/inbox on main (no PR merged)');
$r6 = $pdo->query("SELECT stage, rel FROM control_gauge_tasks WHERE id = 6")->fetch(PDO::FETCH_ASSOC);
$t('G24: back to Building, its release cleared, the reason on the ticket', $r6['stage'] === 'building' && $r6['rel'] === '' && $rec(6, '%release not in main: paid-ledger-6.zip never reached releases/inbox on main%') >= 1, $r6);
$t('… the apply\'s failure still goes the normal way (counted, its help request)', TaskCall::failures($pdo, 6) === 1 && $openQ(6, 'Help request%') === 1);
$add(66, ['stage' => 'implementation']); $pdo->exec("UPDATE control_gauge_tasks SET rel = 'other-66.zip' WHERE id = 66");
$as = $call(66, 'apply', '66-1'); $out(66, $as, '66-1', 'failed', 'RESULT: fail — tests failed');
$r66 = $pdo->query("SELECT stage, rel FROM control_gauge_tasks WHERE id = 66")->fetch(PDO::FETCH_ASSOC);
$t('… a failed apply whose zip is on main (nothing said) keeps its stage and release', $r66['stage'] === 'implementation' && $r66['rel'] === 'other-66.zip', $r66);
$t('… the apply brief says the zip counts only once on main', str_contains(TaskCall::briefFrom(['id' => 6, 'what' => 'x', 'goal' => '', 'done_when' => ''], 'apply', null, [], '6-1', TaskCall::AS_PREFIX . '6-1)', "a goal\n"), 'It counts only once the zip is on main'));
// ---- G23 (#372): the apply session updates an existing test that asserts what the draft replaces; it doesn't redraft for it
$ab = TaskCall::briefFrom(['id' => 372, 'what' => 'Staging collation', 'goal' => '', 'done_when' => ''], 'apply', null, ['app/lib/StagingSync.php'], '372-1', TaskCall::AS_PREFIX . '372-1)', "a goal\n");
$t('G23: the apply brief says an existing test under tools/ that asserts the replaced behaviour is updated by the apply session', str_contains($ab, 'an existing test under tools/ that asserts what the draft replaces') && str_contains($ab, 'never ask for a redraft for it'));
$t('… it ends fail only on the draft\'s own fault, and the brief still ends with its Result line', str_contains($ab, 'End RESULT: fail only when the draft\'s own behaviour is wrong') && str_contains($ab, '- Result line: the very last line'));
$t('… only the apply brief says it', !str_contains(TaskCall::briefFrom(['id' => 372, 'what' => 'x', 'goal' => '', 'done_when' => ''], 'verify', null, [], '372-2', TaskCall::AS_PREFIX . '372-2)'), 'Tests are yours'));

// ---- G20: the fence
$t('fenceWhy: the Founder\'s ticket gets no apply, scope, collect or approve call; a verify of what is live still runs', TaskCall::fenceWhy('apply', 'A build reached a public page', 'build') !== '' && TaskCall::fenceWhy('scope', 'x', '') !== '' && TaskCall::fenceWhy('collect', 'x', '') !== '' && TaskCall::fenceWhy('verify', 'x', '') === '');
$t('A7 (#1014 move 6005): with no front: hold, nothing waits at the fence: an apply whatever its reach (briefFor\'s word isn\'t read)', TaskCall::fenceWhy('apply', null, 'founder') === '' && TaskCall::fenceWhy('apply', null) === '' && TaskCall::fenceWhy('scope', null, 'founder') === '');
$add(220, ['stage' => 'building']); $draft = fn (int $id) => QueueDispatch::record($pdo, $id, $pm, 'result', "Batch msgbatch_$id ended.\nOutput: research/ai-results/site-draft-$id/draft-$id.md.", 'project-manager');
$pdo->exec("INSERT INTO team_settings (k, v, who, at) VALUES ('front:220', 'A build reached a public page: app/lib/Vectors.php reaches /search', 'the fence', UTC_TIMESTAMP())");
$sent = [];
$w = TaskCall::start($pdo, 220, 'apply');
$t('start() refuses an apply on #220 (fenced), sends nothing, and says why on the ticket once', str_starts_with($w, 'fenced:') && $sent === [] && $rec(220, 'Task call not started (the fence)%') === 1);
TaskCall::start($pdo, 220, 'collect');
$t('… a collect too, said once a day', $sent === [] && $rec(220, 'Task call not started (the fence)%') === 1);
$t('the apply brief passes --team-ticket and names team_ticket in release.json', str_contains(TaskCall::briefFrom(['id' => 220, 'what' => 'x'], 'apply', null, ['app/lib/Vectors.php'], '220-1', TaskCall::AS_PREFIX . '220-1)'), '--team-ticket 220, and put "team_ticket": 220 in its release.json'));

// ---- G17's data fix
$mig = $argv[2] ?? ($app . '/migrations/2026-12-10-help-g17-question-asks.sql');
if (!is_file($mig)) { echo "  --  the data fix's migration isn't here (run and cleared on the live site): its checks are skipped\n"; }
else {
    $pdo->exec('TRUNCATE control_ticket_sessions'); $add(864, ['stage' => 'confirmation']); $add(900, ['stage' => 'planning']);
    $r = function (int $id, string $kind, string $who, string $body) use ($pdo) { QueueDispatch::record($pdo, $id, $who, $kind, $body, 'x'); return (int) $pdo->lastInsertId() ?: (int) $pdo->query('SELECT MAX(id) FROM control_ticket_sessions')->fetchColumn(); };
    $mk = function (int $id, string $kind, string $c, bool $asked) use ($r, $pm) {
        $r($id, 'decision', $pm, 'Called a task session (' . $kind . ', call ' . $c . '): repository_dispatch pm-task');
        if ($asked) $r($id, 'question', TaskCall::AS_PREFIX . $c . ')', 'Which item? The PM decides.');
        return $r($id, 'question', $pm, TaskCall::helpWords(1, $c, 'failed'));
    };
    $h84 = $mk(84, 'scope', '84-261210174002', true); $h761a = $mk(761, 'collect', '761-261210172002', true); $h761b = $mk(761, 'collect', '761-261210172502', true);
    $real = $mk(802, 'scope', '802-261210165503', false);          // a real failure on a G17 ticket: left open
    $verify = $mk(864, 'verify', '864-261210103803', true);         // a verify's request on a G17 ticket: left open
    $other = $mk(900, 'scope', '900-261210174002', true);           // not a G17 ticket: left open
    $done = $mk(86, 'scope', '86-261210172002', true); $pdo->exec("UPDATE control_ticket_sessions SET answered_at = '2026-12-09 10:00:00' WHERE id = $done");
    $qOwn = (int) $pdo->query("SELECT id FROM control_ticket_sessions WHERE task_id = 84 AND session LIKE 'PM task call (%' AND kind = 'question'")->fetchColumn();
    $sql = (string) file_get_contents($mig);
    $runMig = function () use ($pdo, $sql) { foreach (preg_split('/;\s*\n/', preg_replace('/^--.*$/m', '', $sql)) as $q) if (trim($q) !== '') $pdo->exec($q); };
    $ans = fn (int $id) => $pdo->query("SELECT answered_at FROM control_ticket_sessions WHERE id = $id")->fetchColumn();
    $runMig();
    $t('data fix: the help requests of scope and collect calls that asked, on G17\'s tickets, are answered', $ans($h84) !== null && $ans($h761a) !== null && $ans($h761b) !== null);
    $t('… a real failure\'s, a verify\'s, another ticket\'s and the calls\' own questions are left open', $ans($real) === null && $ans($verify) === null && $ans($other) === null && $ans($qOwn) === null);
    $t('… one already answered keeps its time', $ans($done) === '2026-12-09 10:00:00');
    $bk = $pdo->query('SELECT id, was_answered_at FROM help_g17_answered ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $t('… backed up first: exactly the rows it answered, each with its answered_at before', array_map(fn ($x) => (int) $x['id'], $bk) === [$h84, $h761a, $h761b] && count(array_filter($bk, fn ($x) => $x['was_answered_at'] !== null)) === 0, $bk);
    $at1 = $ans($h84); sleep(1); $runMig();
    $t('… safe twice', (int) $pdo->query('SELECT COUNT(*) FROM help_g17_answered')->fetchColumn() === 3 && $ans($h84) === $at1 && $ans($real) === null);
    $t('… Bluehost-safe (R34)', !preg_match('/\bDELIMITER\b|\bPROCEDURE\b|ALTER TABLE[^;]*IF NOT EXISTS/i', preg_replace('/^--.*$/m', '', $sql)));
    preg_match('/^--\s+(UPDATE control_ticket_sessions s JOIN help_g17_answered.*;)\s*$/m', $sql, $u);
    $t('… its Undo is written in the file', isset($u[1]));
    if (isset($u[1])) { $pdo->exec(rtrim($u[1], ';'));
        $t('… and the Undo puts them back open, touching nothing else', $ans($h84) === null && $ans($h761a) === null && $ans($h761b) === null && $ans($done) === '2026-12-09 10:00:00'); }
}

echo "\nquestion-verdict: $pass passed, $fail failed\n"; exit($fail ? 1 : 0);
