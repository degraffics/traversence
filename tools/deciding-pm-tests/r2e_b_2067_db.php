<?php
// tools/deciding-pm-tests/r2e_b_2067_db.php — #2067 r2e-b on a real MariaDB: the live app with this build's lib over it, in a scratch root.
//   php r2e_b_2067_db.php <sync-app> <build folder holding app/lib>   (DB_HOST, DB_USERNAME, DB_PASSWORD)
// (1) release.json's "more": true (or a list) is kept as text, so a part's Live never reads as the last part (#2061 closed at 04:05 UTC);
// (2) the rescue counter: #2061 (closed by r2d's Live, then replaced by #2067) is no delivery and its rescues count on #2067, never a reset;
//     `queue.py consolidate 2061 2067` links a closed ticket without reopening or closing anything;
// (3) the front-end hold lifted (Jason's Tier 5 "Lift A", #1126 move 14752; the CEO's record, move 14854): a release at Ready to publish
//     publishes on front-off and not on front-on; the releases tick catches one front-off missed, and releases_tick.php runs it before
//     its early exit (r2e-b2). (TaskCall's two are r2e_2061_db.php.)
declare(strict_types=1);
[$app, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php r2e_b_2067_db.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if ($build === '' && $app !== '') { $build = sys_get_temp_dir() . '/r2eb_empty_build_' . getmypid(); @mkdir($build . '/app/lib', 0777, true); }   // one argument (the staging gate's run): $app already holds the build, nothing to lay over it
if (!is_file("$app/lib/Releases.php") || !is_dir("$build/app/lib")) { fwrite(STDERR, "usage: php r2e_b_2067_db.php <sync-app> <build>\n"); exit(2); }
$S = sys_get_temp_dir() . '/r2eb-' . getmypid(); @mkdir("$S/app/storage", 0775, true); @mkdir("$S/website", 0775, true);
foreach (['lib', 'admin', 'ui', 'data', 'scripts'] as $d) if (is_dir("$app/$d")) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost'), getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS r2eb_test'); $root->exec('CREATE DATABASE r2eb_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=r2eb_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
foreach (['Database', 'ControlLog', 'Releases', 'GaugeTasks', 'QueueReview', 'Rescues'] as $c) require_once "$S/app/lib/$c.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Releases::ensure($pdo); GaugeTasks::ensure($pdo); QueueReview::ensure($pdo); ControlLog::ensure($pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) NOT NULL PRIMARY KEY, state VARCHAR(8) NOT NULL DEFAULT 'off', share_pct TINYINT UNSIGNED NOT NULL DEFAULT 0, killed TINYINT(1) NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', updated_at DATETIME NULL, updated_by INT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(190) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT NULL)");
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . $w . (!$p && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 400) : '') . "\n"; };

// (1) "more"
$t('"more": true is kept as more parts to come', str_starts_with(Releases::moreOf(true), 'more parts to come'));
$t('"more": "r3: …" is kept as written', Releases::moreOf(' r3: kicks; r4: result vs time ') === 'r3: kicks; r4: result vs time');
$t('"more": ["r3", "r4"] is kept as a list', Releases::moreOf(['r3', '', 'r4']) === 'r3; r4');
$t('false, null, "" and [] are the last part', Releases::moreOf(false) === '' && Releases::moreOf(null) === '' && Releases::moreOf('') === '' && Releases::moreOf([]) === '');

// (2) the rescue counter
GaugeTasks::fromGit($pdo, json_encode(['moves' => []]));   // its table (control_gauge_task_git), as the site makes it
$git = $pdo->prepare('INSERT INTO control_gauge_task_git (n, at, task_id, session, result) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?)');
$mkDone = function (string $what, string $how) use ($pdo): int { $id = GaugeTasks::add($pdo, 'area:test', $what, 'why', 'src', 'tester', 1);
    $pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', cleared_at = UTC_TIMESTAMP(), done_how = ? WHERE id = ?")->execute([$how, $id]); return $id; };
// #735: a rescue counts only on a ticket the deciding PM delivered, after its plan (DecidingPm::measures): each stand-in is the PM's delivery
require_once "$S/app/lib/QueueDispatch.php"; require_once "$S/app/lib/DecidingPm.php"; QueueDispatch::ensureRecords($pdo);
$plan = fn (int $id) => $pdo->prepare("INSERT INTO control_ticket_sessions (task_id, at, session, role, kind, body) VALUES (?, UTC_TIMESTAMP() - INTERVAL 1 HOUR, 'Project Manager (pm-run 1, plan 000)', 'project-manager', 'decision', ?)")->execute([$id, DecidingPm::DELIVER . 'pm-run 1']);
$a = $mkDone('A clean delivery', 'Done: release #1 is live.'); $plan($a); sleep(1);
$old = $mkDone('#2061 stand-in: closed early by a part\'s Live', 'Done: release #650 is live.'); $plan($old);
$n = 100; foreach ([1, 2, 3] as $i) $git->execute([++$n, $old, 'Builder (session_01AbCdEfGhIjKlMn)', 'Move ' . $n . ', task #' . $old . ': recorded.']);
$s0 = Rescues::streak($pdo);
$t('before: the early-closed ticket is the last rescued and the streak is 0', $s0['streak'] === 0 && (int) ($s0['last']['id'] ?? 0) === $old, $s0);
$new = GaugeTasks::add($pdo, 'area:test', '#2067 stand-in: continues #2061', 'why', 'src', 'tester', 1); $plan($new);
$git->execute([++$n, $new, 'Session (session_01AbCdEfGhIjKlMn)', 'Move ' . $n . ' (Session), task #' . $new . ': made task #' . $new . ' replaces: #' . $old . ' kept (Ticket #' . $old . ' is already done or withdrawn.)']);
$s1 = Rescues::streak($pdo);
$t('a replaced ticket (its new move\'s result) is no delivery: the streak reads past it', $s1['streak'] === 1 && $s1['last'] === null, $s1);
$t('… and its 3 rescues are the replacement\'s', (int) (Rescues::carry([$old => ['task_id' => $old, 'n' => 3, 'who' => 'x']], Rescues::replacedBy($pdo))[$new]['n'] ?? 0) === 3);
$pdo->exec('DELETE FROM control_gauge_task_git WHERE task_id = ' . $new);   // the result line cut at 400 characters: the link from consolidate instead
$t('without the link the early close counts again (the case the consolidate link covers)', Rescues::streak($pdo)['streak'] === 0);
$w = QueueReview::consolidate($pdo, $old, $new, 'Builder (session_test)');
$o = GaugeTasks::task($pdo, $old);
$t('consolidate on a closed ticket links it, closing nothing and reopening nothing', str_starts_with($w, 'closed already: linked to #' . $new) && $o['cleared_at'] !== null && $o['merged_into'] === null && $o['undone_at'] === null, [$w, $o['merged_into'], $o['undone_at']]);
$t('… safe twice (one link line)', str_starts_with(QueueReview::consolidate($pdo, $old, $new, 'x'), 'closed already') && (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #$new replaces #$old, closed%'")->fetchColumn() === 1);
$s2 = Rescues::streak($pdo);
$t('linked: the streak is not reset by the early close', $s2['streak'] === 1 && $s2['last'] === null, $s2);
$pdo->prepare("UPDATE control_gauge_tasks SET ticket = 'work', cleared_at = UTC_TIMESTAMP() + INTERVAL 5 SECOND, done_how = 'Done: release #700 is live.' WHERE id = ?")->execute([$new]);
$s3 = Rescues::streak($pdo);
$t('the replacement delivered: it carries #2061\'s 3 rescues (the count goes on, never starts over)', $s3['streak'] === 0 && (int) ($s3['last']['id'] ?? 0) === $new && (int) ($s3['last']['n'] ?? 0) === 3, $s3);
$t('pure: replacesIn reads each replaced ticket, not the numbers in its reasons', Rescues::replacesIn('Move 9, task #20: made task #20 replaces: #12 kept (Ticket #12 is already done or withdrawn.); #13 Consolidated into #20.') === [12, 13]);
$t('pure: carry follows a chain to the last replacement', (int) (Rescues::carry([1 => ['n' => 2, 'who' => 'a'], 2 => ['n' => 1, 'who' => 'b']], [1 => 2, 2 => 3])[3]['n'] ?? 0) === 3);

// (3) the front-end hold lifted: Ready to publish → published
$mkRel = function (string $zip) use ($pdo): int {
    $pdo->prepare("INSERT INTO site_releases (title, why, zip_name, state, created_at, updated_at) VALUES ('t', 'w', ?, 'staged', UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$zip]);
    $id = (int) $pdo->lastInsertId(); $p = 'app/lib/FrontHoldTest' . $id . '.php'; $body = "<?php\n// test $id\n";
    @mkdir(Releases::dir($id) . '/new/app/lib', 0775, true); file_put_contents(Releases::dir($id) . '/new/' . $p, $body);
    $chk = ['ok' => true, 'where' => 'staging', 'items' => [['PHP files parse', true, '1 checked'], ['Release check (before and after)', true, '57 views']]];
    $log = [['at' => gmdate('c'), 'by' => 0, 'msg' => 'Came from git: ' . $zip], ['at' => gmdate('c'), 'by' => 0, 'msg' => Releases::FRONT_HOLD . ' task #166\'s build changes what visitors see and passed its reviews (the Design reviewer and the COO); front-end releases wait at Ready to publish for Jason\'s Publish while the switch\'s front-end hold is on (#1126).']];
    $pdo->prepare("UPDATE site_releases SET state = 'vetted', vetted_at = UTC_TIMESTAMP(), checks = ?, checks_ok = 1, files = ?, log = ? WHERE id = ?")
        ->execute([json_encode($chk), json_encode([$p => ['sha' => hash('sha256', $body), 'live_was' => null, 'size' => strlen($body)]]), json_encode($log), $id]);
    return $id; };
$r1 = $mkRel('front-a.zip');
Releases::setFrontHold($pdo, true);
$on = QueueReview::flowSwitch($pdo, 'front-on', 'CEO (session_test)');
$t('front-on: a release at Ready to publish stays there', Releases::get($pdo, $r1)['state'] === 'vetted' && str_starts_with(Releases::lastWordFor(Releases::get($pdo, $r1)), Releases::FRONT_HOLD), [$on, Releases::get($pdo, $r1)['state']]);
$tk = Releases::tick($pdo);
$t('… and the tick leaves it while the hold is on', Releases::get($pdo, $r1)['state'] === 'vetted');
$off = QueueReview::flowSwitch($pdo, 'front-off', 'CEO (session_test)');
$x1 = Releases::get($pdo, $r1);
$t('front-off: it publishes at once (Live, its file on live)', $x1['state'] === 'live' && is_file("$S/app/lib/FrontHoldTest$r1.php") && str_contains($off, 'Release #' . $r1), [$off, $x1['state'], Releases::lastWordFor($x1)]);
$t('… its record says the hold was lifted', str_contains(json_encode($x1['log']), 'The front-end hold is lifted'));
$t('… and #1126\'s log says what the lift published', (int) $pdo->query("SELECT COUNT(*) FROM control_log WHERE what LIKE 'Task #1126: the front-end hold lifted: %'")->fetchColumn() === 1);
$r2 = $mkRel('front-b.zip');   // one that reached Ready to publish after the lift's moment, or that the switch's run missed
$tk = Releases::tick($pdo);
$t('the releases tick catches one front-off missed', Releases::get($pdo, $r2)['state'] === 'live', [$tk, Releases::get($pdo, $r2)['state']]);
$job = (string) @file_get_contents("$S/app/scripts/releases_tick.php"); $p1 = strpos($job, 'Releases::publishReady($pdo)'); $p2 = strpos($job, 'Nothing scheduled or stepping on.');
$t('releases_tick.php runs publishReady every run, before its early exit (r2e-b2: #647 stayed parked behind "Nothing scheduled or stepping on.")', $p1 !== false && $p2 !== false && $p1 < $p2);
$r3 = $mkRel('front-c.zip'); $pdo->exec("UPDATE site_releases SET paused = 1 WHERE id = $r3");
$r4 = $pdo->query("INSERT INTO site_releases (title, why, zip_name, state, created_at, updated_at, log) VALUES ('t', 'w', 'person.zip', 'vetted', UTC_TIMESTAMP(), UTC_TIMESTAMP(), '[{\"at\":\"x\",\"by\":7,\"msg\":\"Vetted by a person: publish on a schedule.\"}]')") ? (int) $pdo->lastInsertId() : 0;
Releases::tick($pdo);
$t('one its migrations paused, and a person\'s Vetted release, are left as they are', Releases::get($pdo, $r3)['state'] === 'vetted' && Releases::get($pdo, $r4)['state'] === 'vetted');

exec('rm -rf ' . escapeshellarg($S)); $root->exec('DROP DATABASE IF EXISTS r2eb_test');
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
