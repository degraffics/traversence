<?php
// tools/deciding-pm-tests/claims_2067_db.php — #2067 r2e-c on a real MariaDB: the live app with this build's lib over it.
//   php claims_2067_db.php <app folder: the live sync-app with the build's app/ copied over it>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// The live case (the CEO, 05:30 and 05:40 UTC): pm-run 49979285494's group #905 was refused at send by session …Bao6's #2067 r2e claim
// on TaskCall::decide; the claim came back at 05:10, but #905 had a delivery, so it sat outside work(), the signature never changed and
// the spinning guard (#2068) held every PM run from 04:58. (a) a claim returned that a refused delivery named is progress: the guard's
// signature cleared, its cause ticket settled, the PM kicked; (b) a ticket whose scope another holder claims waits on that claim's end
// outside the Do set and the next group goes; (c) #2068 settles once runs flow.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/DecidingPm.php")) { fwrite(STDERR, "usage: php claims_2067_db.php <app folder>\n"); exit(2); }
foreach (['UsageMeter', 'AuditClock', 'Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'QueueReview', 'QueueDispatch', 'TeamRunner', 'Switches', 'TaskCall', 'DecidingPm', 'SearchIndex', 'DesignGate', 'FlowGuard', 'Dispatcher', 'PmCommand'] as $c) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };
$has = fn (string $m) => method_exists('DecidingPm', $m);

// ---- pure: the claims, read as the site's paths, and who holds a ticket's files
$now = time(); $iso = fn (int $t) => gmdate('Y-m-d\TH:i:s\Z', $t);
$claim = fn (string $path, array $fns, string $session, string $why, int $until, string $kind = 'change') => ['path' => $path, 'functions' => $fns, 'kind' => $kind, 'session' => $session, 'why' => $why, 'since' => $iso($now - 600), 'expires' => $iso($until), 'release' => '', 'callers' => []];
$S = 'session_01CXLi5iBao6s6GKf3Wf2qvN';
$json = fn (array $cs) => json_encode(['about' => 'test', 'claims' => $cs, 'lapsed' => []]);
$all = [
    $claim('sync-app/lib/TaskCall.php', ['decide'], $S, '#2067 · the system learns', $now + 3 * 3600),
    $claim('app/lib/QueueDispatch.php', [], 'session_01OTHERholder', '#2067 · the dispatch', $now + 3 * 3600),
    $claim('sync-app/lib/BatchRun.php', [], 'Builder (pm-run 49960837285, group 000)', '#151 · an ended run', $now + 3600),
    $claim('app/lib/Lapsed.php', [], 'session_x', '#1 · lapsed', $now - 60),
    $claim('app/lib/Shared.php', [], 'session_y', '#2 · an add', $now + 3600, 'add'),
];
if ($has('claimsOf')) {
    $cs = DecidingPm::claimsOf($json($all), $now);
    $ok(count($cs) === 3 && $cs[0]['path'] === 'app/lib/TaskCall.php' && $cs[0]['ticket'] === 2067 && $cs[0]['fns'] === ['decide'] && $cs[2]['ticket'] === 151, 'pure: the change claims in force, as the site\'s paths, each with its ticket (lapsed and add claims hold nothing)');
    $ok(DecidingPm::claimsOf('not json') === null, 'pure: an unreadable checkouts.json is null, never "nothing claimed"');
    $s905 = 'app/lib/TaskCall.php, app/lib/DraftCheck.php, tools/pm-task/task-call-test.php, tools/pm-task/test_outcome.py';
    $h = DecidingPm::held($cs, 905, $s905, []);
    $ok(str_starts_with($h, 'app/lib/TaskCall.php::decide held by ' . $S . ' for #2067 until '), 'pure: #905\'s scope (TaskCall.php) is held by the session\'s claim: ' . $h);
    $ok(DecidingPm::held($cs, 905, 'send.py refused: ' . $S . '\'s #2067 r2e claim on TaskCall::decide holds until 08:52Z', []) !== '', 'pure: a refusal that names only TaskCall::decide is read as that file');
    $ok(DecidingPm::held($cs, 905, 'TaskCall::onAsked', []) === '', 'pure: another function of a file claimed by function is free');
    $ok(DecidingPm::held($cs, 2067, $s905, []) === '', 'pure: a ticket\'s own claim never holds it');
    $ok(DecidingPm::held($cs, 7, 'app/lib/BatchRun.php', []) === '' && DecidingPm::held($cs, 7, 'app/lib/BatchRun.php', [49960837285]) !== '' && DecidingPm::held($cs, 7, 'app/lib/BatchRun.php', null) !== '', 'pure: an ended run\'s claim holds nothing; a going run\'s (or an unreadable list) holds');
    $ok(DecidingPm::held($cs, 7, 'website/api/other.php and decisions/0183', []) === '', 'pure: files no claim covers are free');
    $ok(preg_match(DecidingPm::SEND_HELD, 'PM delivery run 49979285494: question · send.py refused: ' . $S . '\'s #2067 r2e claim on TaskCall::decide holds until 2026-12-17T08:52Z; re-take #905 after it ends') === 1, 'pure: #905\'s result is read as a refusal on a held file (triage.py SEND_HELD, the same words)');
} else { $ok(false, 'pure: DecidingPm::claimsOf / held exist (the live copy has neither)'); }

// ---- the live case on a real database
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS c2067_test'); $pdo->exec('CREATE DATABASE c2067_test CHARACTER SET utf8mb4'); $pdo->exec('USE c2067_test');
GaugeTasks::ensure($pdo); ControlLog::ensure($pdo); DesignGate::ensure($pdo);
$have = array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('due_on', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN due_on DATE NULL');
if (!in_array('build_brief', $have, true)) $pdo->exec('ALTER TABLE control_gauge_tasks ADD COLUMN build_brief TEXT NULL');
QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo); QueueTruth::ensure($pdo); QueueReview::ensure($pdo); TeamRunner::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS ai_batches (id INT AUTO_INCREMENT PRIMARY KEY, ticket INT, status VARCHAR(12), created_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NULL)");
$pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$pdo->exec("CREATE TABLE IF NOT EXISTS site_releases (id INT NOT NULL PRIMARY KEY, state VARCHAR(20) NOT NULL DEFAULT 'staged', zip_name VARCHAR(190) NOT NULL DEFAULT '', live_at DATETIME NULL)");
$mk = fn (string $what, array $set = []) => (function () use ($pdo, $what, $set) { $id = GaugeTasks::add($pdo, 'area:records', $what, 'asked', '', 'tester', 1);
    $set += ['ticket' => 'work', 'stage' => 'building', 'session' => '', 'goal' => 'g', 'done_when' => 'd'];
    $k = array_keys($set); $pdo->prepare('UPDATE control_gauge_tasks SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $k)) . ' WHERE id = ?')->execute([...array_values($set), $id]); return $id; })();
$recs = function (int $id, string $like) use ($pdo): int { $st = $pdo->prepare('SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND body LIKE ?'); $st->execute([$id, $like]); return (int) $st->fetchColumn(); };
$asks = []; $runs = [];
AuditClock::$askFor = function (string $e, array $p) use (&$asks) { $asks[] = [$e, $p]; return ''; };
AuditClock::$runsFor = function (string $file) use (&$runs) { return $runs; };
TaskCall::$sender = fn (string $ev, array $p) => ''; TaskCall::$claims = fn () => [];
$pm = function () use (&$asks) { return array_values(array_filter($asks, fn ($a) => $a[0] === 'pm-run')); };

$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 905");
$t905 = $mk('TaskCall: a question is the next step, a stale apply redrafts', ['in_scope' => 'app/lib/TaskCall.php, app/lib/DraftCheck.php, tools/pm-task/task-call-test.php, tools/pm-task/test_outcome.py']);
$pdo->exec("ALTER TABLE control_gauge_tasks AUTO_INCREMENT = 2035"); $mk('The PM rebuilt as one deciding agent');
Switches::set($pdo, 'pm_task_calls', 'on', 0, false, 'on', 7);
GaugeTasks::fromGit($pdo, json_encode(['moves' => [['n' => 1, 'session' => 'Builder (session_test)', 'id' => 2035, 'deciding_pm' => 'on']]]));
if (defined('DecidingPm::PAR_STATE')) SearchIndex::setState($pdo, DecidingPm::PAR_STATE, '{"n":1}');   // #752: these are the one-run cases (N=1, the fallback); parallel_752_db.php covers N > 1
$ok(DecidingPm::on($pdo), 'setup: the deciding PM is on');
$PM = 'Project Manager (pm-run 49979285494)';
$do = fn (int $id, string $g) => QueueDispatch::record($pdo, $id, $PM, 'decision', DecidingPm::NOTE . 'Do — group "' . $g . '", P2, scope ok, done_when ok, team: builder, verifier', 'project-manager');
$deliver = fn (int $id, string $run) => QueueDispatch::record($pdo, $id, 'Project Manager (pm-run ' . $run . ')', 'decision', 'PM delivery (#2035): pm-run ' . $run . ' delivers it now, group "Task calls", P2', 'project-manager');
$do($t905, 'Task calls'); $deliver($t905, '49977307408');
QueueDispatch::record($pdo, $t905, 'Builder (pm-run 49977307408, group 000)', 'result', 'PM delivery run 49977307408: failed · no claim for #905: it cites no commit · cost $0.17', 'Builder');
$deliver($t905, '49979285494');
QueueDispatch::record($pdo, $t905, 'Builder (pm-run 49979285494, group 000)', 'result', 'PM delivery run 49979285494: question · send.py refused: ' . $S . '\'s #2067 r2e claim on TaskCall::decide holds until 2026-12-17T08:52Z; re-take #905 after it ends (the release is built and tested, no decision is missing). · cost $0.35 (the builder\'s call, for the group #905).', 'Builder');
QueueDispatch::record($pdo, $t905, 'PM task call (905-261217051504)', 'decision', 'Tier 1 answer: already set: wait for the claim then re-take', 'PM task call');
$pdo->prepare("UPDATE control_gauge_tasks SET session = '' WHERE id = ?")->execute([$t905]);   // its answer call ended (live: 05:17 UTC)
$tA = $mk('The queue behind it: a ticket nobody holds', ['in_scope' => 'app/lib/Other.php, app/lib/BatchRun.php']); $do($tA, 'Other');
$tB = $mk('A ticket whose scope a session claims', ['in_scope' => 'app/lib/QueueDispatch.php']); $do($tB, 'Dispatch');

if (!property_exists('DecidingPm', 'claimsJson')) { $ok(false, 'the live copy reads no claims: work() never sees a held file, and a claim\'s return is no event'); echo "FAILED $f of $n\n"; exit(1); }
// before: the claim on TaskCall::decide still held; the run that changed nothing has ended (04:58). (The setup's new tickets asked
// triage runs as they were made: those asks are the setup's, not the case's.)
$asks = [];
DecidingPm::$claimsJson = $json($all);
$w = DecidingPm::work($pdo);
$ok($w['mode'] === 'deliver' && $w['ids'] === [$tA], '(b) the Do set holds the queue behind #905 and leaves out the tickets whose files another holder claims: ' . json_encode($w['ids']));
$ok(isset($w['held'][$t905], $w['held'][$tB]) && str_contains((string) $w['held'][$t905], 'TaskCall.php') && str_contains((string) $w['held'][$tB], 'QueueDispatch.php'), '(b) each held ticket names the claim it waits on: ' . json_encode($w['held'] ?? null));
// the spin as it was live: the last run was asked for this very work and ended; its outcome kicks and trips the guard
$put = fn (array $s) => SearchIndex::setState($pdo, DecidingPm::RUN_STATE, json_encode($s));
$put(['at' => time() - 1500, 'why' => 'the outcome of pm-run 49978292131', 'mode' => 'deliver', 'sig' => $w['sig'], 'n' => 1, 'out_at' => time() - 1300, 'out_run' => 49979285494]);
$ok(DecidingPm::kick($pdo, 'the outcome of pm-run 49979285494') === '' && FlowGuard::get($pdo, DecidingPm::SPIN_KEY) !== null, 'the spin as it was: the same work after the run trips the guard (its cause ticket opened)');
$cause = (int) (FlowGuard::get($pdo, DecidingPm::SPIN_KEY)['cause'] ?? 0);
$ok($cause > 0 && count($pm()) === 0, 'nothing asked while the work is unchanged (#' . $cause . ' stands for #2068)');
// the first read of the claims (the release's first queue-pull) records them; the work is the same, so still nothing
if ($has('claimsChanged')) {
    DecidingPm::claimsChanged($pdo);
    $ok(count($pm()) === 0 && json_decode((string) SearchIndex::state($pdo, DecidingPm::CLAIMS_STATE), true) !== null, 'the first read of the claims is kept; the same work asks nothing');

    // (a) the session checks in: its claim on TaskCall::decide comes back
    DecidingPm::$claimsJson = $json(array_slice($all, 1));
    $line = DecidingPm::claimsChanged($pdo);
    $p = $pm();
    $ok(count($p) === 1 && $p[0][1]['mode'] === 'deliver', '(a) the claim\'s return kicks the PM: a deliver run asked at once (' . $line . ')');
    $ok($recs(2035, DecidingPm::CLAIM_BACK . 'app/lib/TaskCall.php::decide (' . $S . ')%#905%') === 1, '(a) said once on #2035: the claim a refused delivery named came back, progress');
    $ok(FlowGuard::get($pdo, DecidingPm::SPIN_KEY) === null && GaugeTasks::task($pdo, $cause)['cleared_at'] !== null, '(c) the guard settled: its cause ticket closed by itself');
    $ok($recs($cause, 'Settled (#2067 r2e-c): the claim that refused #905%') === 1, '(c) its cause ticket says why it settled');
    $s = DecidingPm::runState($pdo); $w = DecidingPm::work($pdo);
    $ok($w['ids'] === [$t905, $tA] && ($s['spin_sig'] ?? '') === '' && $s['sig'] === $w['sig'], '#905 is work again (its refusal\'s claim ended) with the queue behind it; the run was asked for exactly that: ' . json_encode($w['ids']));
    $ok(isset($w['held'][$tB]) && !isset($w['held'][$t905]), '(b) the session\'s other claim still holds only its own ticket');
    // the same return read again: nothing more (one run at a time; nothing returned since)
    $ok(DecidingPm::claimsChanged($pdo) === '' && count($pm()) === 1, 'read again with nothing returned since: nothing more');
    // (b) the other claim ends while a run is going: its ticket joins the set; the run's outcome asks the next for it
    $runs = [['id' => 49990000001, 'status' => 'in_progress']];
    DecidingPm::$claimsJson = $json(array_slice($all, 2));
    DecidingPm::claimsChanged($pdo);
    $ok(count($pm()) === 1 && DecidingPm::work($pdo)['ids'] === [$t905, $tA, $tB], '(b) the other claim back while a run goes: #' . $tB . ' joins the set, no second run');
    $runs = [];
    QueueDispatch::record($pdo, $t905, 'Builder (pm-run 49990000001, group 000)', 'release', 'Release: wq905.zip', 'Builder');
    $pdo->prepare("UPDATE control_gauge_tasks SET stage = 'confirmation' WHERE id = ?")->execute([$t905]);
    DecidingPm::outcome($pdo, 'PM run 49990000001 ended (#2035): mode deliver');
    $p = $pm();
    $ok(count($p) === 2 && DecidingPm::work($pdo)['ids'] === [$tA, $tB] && FlowGuard::get($pdo, DecidingPm::SPIN_KEY) === null, 'the queue moves: #905 delivered, the next run asked for the queue behind it, no guard');
} else { $ok(false, '(a) DecidingPm::claimsChanged exists (the live copy has none)'); }
// a ticket held by a claim, alone: the PM is never stopped (nothing waits that it could take; the claim's return is its event)
DecidingPm::$claimsJson = $json([$claim('app/lib/Other.php', [], 'session_z', '#3 · x', $now + 3600), $claim('app/lib/QueueDispatch.php', [], 'session_z', '#3 · y', $now + 3600)]);
$w = DecidingPm::work($pdo);
$ok($w['mode'] === '' && count($w['held'] ?? []) === 2, 'every waiting ticket held: no run, no trip; each waits on its claim (' . json_encode($w['held'] ?? null) . ')');
$ok(FlowGuard::get($pdo, DecidingPm::SPIN_KEY) === null, 'and no guard trips on held work');
DecidingPm::$claimsJson = null;
echo ($f ? "FAILED $f of $n" : "all $n passed") . "\n";
exit($f ? 1 : 0);
