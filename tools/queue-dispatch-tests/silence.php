<?php
// tools/queue-dispatch-tests/silence.php: #200 release 2 (handoffs/session-jobs/plan-200-r2.md) on a real MariaDB, with the live
// app (lib, admin, ui, data) and this build's files over it. No GitHub, no AI, no email leaves (no Founder login on the bench).
//   php silence.php <live sync-app> <this build's folder>    (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; database sr_test)
// Session silence returns a claim once (not under the threshold, not with a release named, not after a newer record, not twice);
// a hand-off records its spend and the ticket totals it; an incident is one record with its rule, who and evidence, counted per
// rule and per who; ReleaseWatch's incidents are the incident kind; the drain runs the silence check; DesignGate's own approval
// waits for the ADR check and the tests, and comes on their events; Preflight's GitHub tokens: amber within 30 days (one
// constant), red when expired or refused, green beyond; queue.py takes "incident" and the hand-off's spend; live-read has preflight.
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php silence.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/GaugeTasks.php") || !is_file("$build/app/lib/QueueDispatch.php")) { fwrite(STDERR, "usage: php silence.php <live sync-app> <build folder>\n"); exit(2); }
$S = sys_get_temp_dir() . '/sr-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) if (is_dir("$app/$d")) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS sr_test'); $root->exec('CREATE DATABASE sr_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=sr_test'); putenv('STAGING=');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$pdo = Database::connection();
foreach (['GaugeTasks', 'QueueDispatch', 'DesignGate', 'AdrCheck', 'ReleaseWatch', 'Preflight', 'FounderMail'] as $c) require_once "$S/app/lib/$c.php";
GaugeTasks::ensure($pdo); try { GaugeTasks::fromGit($pdo, '[]'); } catch (Throwable $x) {} QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); DesignGate::ensure($pdo);
foreach (['ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL', "ALTER TABLE control_gauge_tasks ADD COLUMN handoff VARCHAR(400) NOT NULL DEFAULT ''", "ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL"] as $q) { try { $pdo->exec($q); } catch (Throwable $x) {} }
$new = function (string $what, string $stage = 'building', string $session = 'Builder (session_A)', int $ageMin = 0, string $done = '') use ($pdo): int {
    $id = GaugeTasks::add($pdo, 'area:records', $what, 'a test', 'silence.php', 'test', 0, '', 'work');
    $pdo->prepare("UPDATE control_gauge_tasks SET stage = ?, owner = 'system · Project Manager', session = ?, session_at = UTC_TIMESTAMP() - INTERVAL ? MINUTE, done_when = ? WHERE id = ?")->execute([$stage, $session, $ageMin, $done, $id]);
    return $id;
};
$row = fn (int $id) => GaugeTasks::task($pdo, $id);
$recs = fn (int $id, string $kind) => array_values(array_filter(QueueDispatch::records($pdo, $id), fn ($x) => $x['kind'] === $kind));

// 1. the record kinds and their columns
$t('incident is a record kind', isset(QueueDispatch::RECORD_KINDS['incident']));
$cols = array_column($pdo->query('SHOW COLUMNS FROM control_ticket_sessions')->fetchAll(PDO::FETCH_ASSOC), 'Field');
$t('the records keep context_k, cost_usd, rule and who_ref', !array_diff(['context_k', 'cost_usd', 'rule', 'who_ref'], $cols));
QueueDispatch::ensureRecords($pdo); $t('ensureRecords runs twice', true);

// 2. session silence
$m = QueueDispatch::SILENT_MINUTES;
$a = $new('Silent ticket', 'building', 'Builder (session_A)', $m + 5);
$b = $new('Fresh ticket', 'building', 'Builder (session_B)', 10);
$c = $new('Ticket with a release', 'building', 'Builder (session_C)', $m + 5); $pdo->prepare("UPDATE control_gauge_tasks SET rel = 'x.zip' WHERE id = ?")->execute([$c]);
$d = $new('Old claim, new record', 'planning', 'Builder (session_D)', $m + 30);
QueueDispatch::record($pdo, $d, 'Builder (session_D)', 'result', 'waiting on #201');
$f = $new('Confirmation ticket', 'confirmation', 'Builder (session_F)', $m + 5);
$g = $new('A move counts as a sign', 'building', 'Builder (session_G)', $m + 5);
$pdo->prepare('INSERT INTO control_gauge_task_git (n, at, session, task_id) VALUES (?, UTC_TIMESTAMP() - INTERVAL 5 MINUTE, ?, ?)')->execute([90001, 'Builder (session_G)', $g]);
$lines = QueueDispatch::silent($pdo);
$t('the silent claim goes back to the queue', (string) $row($a)['session'] === '' && (string) $row($a)['owner'] === 'system · Project Manager');
$t('its line names the session', (bool) array_filter($lines, fn ($l) => str_contains($l, 'Task #' . $a) && str_contains($l, 'session_A')));
$t('an end record says why', (bool) array_filter($recs($a, 'end'), fn ($x) => str_contains($x['body'], 'returned to the queue') && str_contains($x['body'], 'session_A')));
$ia = $recs($a, 'incident');
$t('one R6 incident, with who and the evidence link', count($ia) === 1 && $ia[0]['rule'] === 'R6' && $ia[0]['who_ref'] === 'Builder (session_A)' && str_contains($ia[0]['body'], '#wq-' . $a));
$t('not under the threshold', (string) $row($b)['session'] === 'Builder (session_B)');
$t('not with a release named', (string) $row($c)['session'] === 'Builder (session_C)');
$t('a newer record is a sign of work', (string) $row($d)['session'] === 'Builder (session_D)');
$t('a move on the ticket is a sign of work', (string) $row($g)['session'] === 'Builder (session_G)');
$t('not past Building', (string) $row($f)['session'] === 'Builder (session_F)');
$t('a second run returns nothing more', QueueDispatch::silent($pdo) === [] && count($recs($a, 'incident')) === 1);
$t('the session manager sees it (returns)', str_contains(QueueDispatch::returns($pdo)[$a] ?? '', 'session_A'));
$drain = QueueDispatch::drain($pdo); $h = $new('Silent at drain', 'building', 'Builder (session_H)', $m + 1);
$drain = QueueDispatch::drain($pdo);
$t('the drain runs the silence check', (bool) array_filter($drain, fn ($l) => str_contains($l, 'Task #' . $h . ': back to the queue')));
$rep = GaugeTasks::report($pdo); $one = array_values(array_filter((array) ($rep['requests'] ?? []), fn ($q) => (int) $q['id'] === $a))[0] ?? [];
$t('build-requests carries "returned"', str_contains((string) ($one['returned'] ?? ''), 'session_A'));

// 3. spend
QueueDispatch::record($pdo, $b, 'Builder (session_B)', 'end', 'hand-off at r1', '', ['context_k' => 150, 'cost_usd' => 4.25]);
QueueDispatch::record($pdo, $b, 'Builder (session_B2)', 'end', 'hand-off at r2', '', ['context_k' => 180, 'cost_usd' => '3.5']);
QueueDispatch::record($pdo, $b, 'Builder (session_B3)', 'result', 'not spend', '', ['context_k' => 999, 'cost_usd' => 99]);
$sp = QueueDispatch::spend($pdo, $b);
$t('spend totals the hand-offs only', $sp['n'] === 2 && abs($sp['usd'] - 7.75) < 0.001 && $sp['peak_k'] === 180);
$t('a ticket with none has none', QueueDispatch::spend($pdo, $c)['n'] === 0);
// a session's move carries it (GaugeTasks::fromGit's record → QueueDispatch::record with context_k, cost_usd)
$src = (string) file_get_contents("$S/app/lib/GaugeTasks.php");
$t('a record move passes its spend', str_contains($src, "array_intersect_key(\$m['record'], ['context_k' => 1, 'cost_usd' => 1])"));

// 4. incidents
$i1 = QueueDispatch::incident($pdo, $c, 'R7', 'Builder (session_C)', 'shipped untested', 'https://example.test/pr/1', 'ticket opened');
$i2 = QueueDispatch::incident($pdo, $c, 'R7', 'Builder (session_C)', 'again', 'https://example.test/pr/2', 'stopped');
$x2 = array_values(array_filter(QueueDispatch::records($pdo, $c), fn ($x) => (int) $x['id'] === $i2))[0];
$t('an incident counts what came before it, per rule and who', str_contains($x2['body'], "R7's 2nd incident") && str_contains($x2['body'], "this session's 2nd"));
$t('the history per rule', count(QueueDispatch::incidents($pdo, 'R7')) === 2 && count(QueueDispatch::incidents($pdo, 'R6')) === 2);
$t('the history per session', count(QueueDispatch::incidents($pdo, '', 'Builder (session_C)')) === 2);
QueueDispatch::record($pdo, $c, 'Session manager (s)', 'incident', 'R4: Builder (session_Z) · wrote to a page · evidence: x · action: told');
$z = QueueDispatch::incidents($pdo, 'R4');
$t('a session\'s incident move keeps its rule and who from its words', count($z) === 1 && $z[0]['who_ref'] === 'Builder (session_Z)');
$e = ''; try { QueueDispatch::record($pdo, $c, 'S', 'incident', 'no rule here'); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('an incident without its rule is refused', str_contains($e, 'rule'));
ReleaseWatch::incident($pdo, $c, 'R10', 404, 'no sync in 60 min', 'https://example.test/run', 'ticket for the session manager');
$rw = QueueDispatch::incidents($pdo, 'R10');
$t('ReleaseWatch\'s incident is the incident kind, per release', count($rw) === 1 && $rw[0]['who_ref'] === 'release #404' && str_contains($rw[0]['body'], "this release's 1st"));

// 5. DesignGate's own approval waits for the ADR check and the tests
$pageTicket = function (string $done = '') use ($pdo): int {
    static $k = 0; $k++;
    $id = GaugeTasks::add($pdo, 'area:records', 'Change the /admin/config/preflight page layout, part ' . $k, 'a test', 'silence.php', 'test', 0, '', 'work');
    $pdo->prepare("UPDATE control_gauge_tasks SET stage = 'planning', owner = 'system · Project Manager', done_when = ? WHERE id = ?")->execute([$done, $id]);
    return $id;
};
// #2376: Planning's ADR check comes before the mockup; the ADR manager's pass names the decision behind each behaviour
$check = fn (int $id) => QueueDispatch::record($pdo, $id, AdrCheck::BY, 'decision', 'ADR check (the site\'s code index): already set: 0180 §8.', 'ADR manager');
$review = fn (int $id, string $slug) => DesignGate::record($pdo, $id, 'review', $slug, 'role', 'pass', $slug === 'adr-manager' ? 'The page layout: 0058 §11' : '');
$passAll = function (int $id, bool $last = true) use ($pdo, $row, $check, $review) {
    if (!DesignGate::adrCheck($pdo, $id)['done']) $check($id);
    DesignGate::record($pdo, $id, 'mockup', '', 'designer', '', '', 'm-1280.png m-390.png');
    $named = array_keys(DesignGate::state($pdo, $row($id))['named']); if (!$last) array_pop($named);
    foreach ($named as $slug) $review($id, $slug);
};
$approved = fn (int $id) => (bool) DesignGate::state($pdo, $row($id))['approved'];
$p1 = $pageTicket(); $passAll($p1);
$t('no ADR question, no tests named: approved when the last role passes (#189 as before)', $approved($p1));
$p2 = $pageTicket(); $passAll($p2, false);
QueueDispatch::record($pdo, $p2, AdrCheck::BY, 'question', 'For the ADR manager: is it set?');
$named = array_keys(DesignGate::state($pdo, $row($p2))['named']); $review($p2, end($named));
$t('an open ADR question holds the approval', !$approved($p2));
$L = DesignGate::lines($pdo, $row($p2)); $adrLine = $L['steps'][0][0];
$t('its line says it waits for the ADR manager', str_contains($adrLine, 'ADR manager') && str_contains($adrLine, 'waits for the ADR manager to answer'));
QueueDispatch::record($pdo, $p2, 'ADR manager (s)', 'answer', 'already set: 0180 §8');
$t('the answer approves it at once', $approved($p2));
$p3 = $pageTicket('the tests pass on the bench'); $passAll($p3);
$t('tests named in Done when hold it', !$approved($p3));
$t('its line says it waits for its tests', str_contains(end(DesignGate::lines($pdo, $row($p3))['steps'])[0], 'tests'));
QueueDispatch::record($pdo, $p3, 'Builder (s)', 'result', 'Tests: 12/13, 1 failed');
$t('a failing tests result doesn\'t approve', !$approved($p3));
QueueDispatch::record($pdo, $p3, 'Builder (s)', 'result', 'Tests: 13/13 passed');
$t('a passing tests result approves it', $approved($p3));
$n = (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $p3 AND kind = 'approve'")->fetchColumn();
QueueDispatch::record($pdo, $p3, 'Builder (s)', 'result', 'Tests: passed again');
$t('approved once, not again', $n === 1 && (int) $pdo->query("SELECT COUNT(*) FROM control_design_reviews WHERE task_id = $p3 AND kind = 'approve'")->fetchColumn() === 1);

// 6. Preflight's GitHub tokens
$t('one constant, 30 days', Preflight::TOKEN_WARN_DAYS === 30);
putenv('GITHUB_DOCS_TOKEN=x'); putenv('GITHUB_SYNC_TOKEN=y');
$st = new ReflectionMethod('Preflight', 'serviceTest'); $st->setAccessible(true);
$gh = function (int $days, int $code = 200) use ($pdo, $st) {
    Preflight::$fake = fn ($m, $u) => [$code, '{}', '', 1, ['github-authentication-token-expiration' => gmdate('Y-m-d H:i:s', time() + $days * 86400) . ' UTC']];
    return $st->invoke(null, $pdo, 'github', fn ($n) => (string) getenv($n));
};
$r = $gh(31); $t('31 days: ready', $r[0] === 'ok');
$r = $gh(29); $t('29 days: a warning, naming the email', $r[0] === 'warn' && str_contains($r[1], 'the Founder is emailed') && $r[3]);
$r = $gh(15); $t('15 days (red before): a warning now', $r[0] === 'warn');
$r = $gh(-1); $t('expired: red', $r[0] === 'bad');
$r = $gh(100, 401); $t('refused: red', $r[0] === 'bad');
Preflight::$fake = null;
$t('the email has no Founder on the bench: nothing sent, nothing breaks', FounderMail::tokenExpiry($pdo, 'GITHUB_SYNC_TOKEN', 'degraffics/traverse-3way-sync', gmdate('Y-m-d', time() + 20 * 86400)) === '');
$fm = (string) file_get_contents("$S/app/lib/FounderMail.php");
$t('the email is once per token and expiry date, with the token page and its line', str_contains($fm, "'token:' . \$name . ':' . \$day") && str_contains($fm, 'https://github.com/settings/personal-access-tokens') && str_contains($fm, '#pf-svc-github'));

// 7. the console's ticket panel draws spend and the incident tag
$cc = (string) file_get_contents("$S/app/admin/control-console.php");
$t('Sessions on it shows the spend', str_contains($cc, 'QueueDispatch::spend($pdo, $id)') && str_contains($cc, 'largest context'));
$t('an incident shows its rule in plain words, the code in its title', str_contains($cc, 'QueueDispatch::RULE_WORDS') && QueueDispatch::RULE_WORDS['R6'] === 'Hand-off rule' && QueueDispatch::SILENT_MINUTES === 720);

// 8. queue.py and live-read (this repo)
$repo = dirname(__DIR__, 2);
$py = function (string $args) use ($repo): array { exec('cd ' . escapeshellarg($repo) . ' && QUEUE_AS="Builder (t)" python3 tools/page-audit/queue.py ' . $args . ' --local 2>&1', $o, $rc); exec('cd ' . escapeshellarg($repo) . ' && git checkout -q -- releases/queue-moves.json'); return [$rc, implode("\n", $o)]; };
[$rc] = $py('record 200 end --context 150 --cost 4.2 --note "hand-off"'); $t('queue.py: a hand-off with its spend', $rc === 0);
[$rc, $o] = $py('record 200 result --cost 4.2 --note "x"'); $t('queue.py: spend only on the hand-off', $rc !== 0 && str_contains($o, 'hand-off'));
[$rc] = $py('record 200 incident --note "R6: Builder (x) · silent · evidence: y · action: z"'); $t('queue.py: an incident', $rc === 0);
[$rc, $o] = $py('record 200 incident --note "no rule"'); $t('queue.py: an incident without its rule is refused', $rc !== 0);
$lr = (string) file_get_contents("$repo/tools/page-audit/live-read.mjs"); $wf = (string) file_get_contents("$repo/.github/workflows/live-read.yml");
$t('live-read reads Pre-flight, read-only', str_contains($lr, "preflight: () => ['/admin/config/preflight']") && str_contains($wf, ', preflight]'));

echo "\n$ok passed, $bad failed\n";
$root->exec('DROP DATABASE IF EXISTS sr_test'); exec('rm -rf ' . escapeshellarg($S));
exit($bad ? 1 : 0);
