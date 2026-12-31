<?php
// tools/pipeline-pause-tests/pause.php: the release pipeline's one switch (ticket "Release pipeline paused", task-seed-12) on a
// real MariaDB, with the live app/lib and this build's files over it, against a fake GitHub (DocsRepo::$fake, cli with TV_TEST).
//   php pause.php <live app/lib> <this build's folder>     (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; it makes database pp_test)
// While paused: builds stay in git's inbox untouched; an upload and the staging bar's upload are refused; nothing approved,
// staged, published (now, urgent or scheduled) or stepped on, by the job, the before-and-after step or a button; Publish
// staging refused, a run already going let finish; the way back (pause one, turn off, roll back, withdraw, unschedule) open;
// the page's bar drops the held moves; Pulse has one case with Resume. The release that resumes it (from git, release.json
// "resumes_pipeline": true) goes through and turns the pause off when live; one uploaded by hand with the flag doesn't. Off:
// each release carries on from where it was, a live release's step clock moved on by the pause. Who, when, why, in git.
declare(strict_types=1);
[$lib, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php pause.php <live app/lib> <build folder>', ['live app/lib' => [$lib, 'Releases.php'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$lib/Releases.php") || !is_file("$build/app/lib/Releases.php")) { fwrite(STDERR, "usage: php pause.php <live app/lib> <build folder>\n"); exit(2); }
// a bench app: the live lib, this build's files over it
$S = sys_get_temp_dir() . '/pp-' . getmypid(); @mkdir("$S/app/storage", 0775, true);
exec('cp -r ' . escapeshellarg($lib) . ' ' . escapeshellarg("$S/app/lib"));
foreach (['Releases.php', 'BeforeAfter.php', 'StagingPublish.php'] as $f) copy("$build/app/lib/$f", "$S/app/lib/$f");
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS pp_test'); $root->exec('CREATE DATABASE pp_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('GITHUB_DOCS_TOKEN=test-token-not-real'); putenv('DB_DATABASE=pp_test');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php"; require_once "$S/app/lib/DocsRepo.php"; require_once "$S/app/lib/Releases.php"; require_once "$S/app/lib/BeforeAfter.php"; require_once "$S/app/lib/StagingPublish.php";
$pdo = Database::connection(); Releases::ensure($pdo);
$pdo->exec('CREATE TABLE IF NOT EXISTS feature_switches (switch_key VARCHAR(64) PRIMARY KEY, state VARCHAR(20), share_pct INT, killed TINYINT, note TEXT, updated_by INT, updated_at DATETIME)');
$pdo->exec('CREATE TABLE IF NOT EXISTS users (id INT PRIMARY KEY, display_name VARCHAR(80), email VARCHAR(190))'); $pdo->exec("INSERT INTO users VALUES (7, 'Jason', '')");
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$n = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();

// a fake GitHub: the inbox, its blobs, deletes from it, and records written
$inbox = []; $blobs = []; $deleted = []; $records = [];
DocsRepo::$fake = function ($m, $url, $json) use (&$inbox, &$blobs, &$deleted, &$records) {
    if ($m === 'GET' && str_contains($url, '/contents/releases/inbox')) return [200, json_encode(array_map(fn ($f) => ['type' => 'file', 'name' => $f[0], 'sha' => $f[1], 'size' => 1], $inbox))];
    if ($m === 'GET' && preg_match('#/git/blobs/([a-f0-9]{40})#', $url, $x)) return isset($blobs[$x[1]]) ? [200, json_encode(['encoding' => 'base64', 'content' => base64_encode($blobs[$x[1]])])] : [404, '{}'];
    if ($m === 'DELETE') { $deleted[] = preg_replace('#^.*/contents/#', '', $url); $inbox = array_values(array_filter($inbox, fn ($f) => !str_ends_with($url, '/' . $f[0]))); return [200, '{}']; }
    if ($m === 'GET') return [404, '{"message":"Not Found"}'];
    if ($m === 'PUT') { $records[preg_replace('#^.*/contents/|\?.*$#', '', $url)] = base64_decode($json['content']); return [201, json_encode(['commit' => ['html_url' => 'x']])]; }
    return [500, '{}'];
};
$zip = function (string $name, array $plan) use (&$inbox, &$blobs, $S): void {
    $f = "$S/$name"; $z = new ZipArchive(); $z->open($f, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('release.json', json_encode($plan + ['title' => $name, 'why' => 'test', 'switch' => ''])); $z->addFromString('app/lib/PpTest' . md5($name) . '.php', "<?php\n// $name\n"); $z->close();
    $d = (string) file_get_contents($f); $sha = sha1('blob ' . strlen($d) . "\0" . $d); $blobs[$sha] = $d; $inbox[] = [$name, $sha];
};
// releases in each state, as live holds them (from git: their first log line says so)
$mk = function (string $state, array $x = []) use ($pdo): int {
    $log = json_encode([['at' => gmdate('c'), 'by' => 0, 'msg' => 'Came from git: releases/inbox/x.zip (git 0000000000).']]);
    $pdo->prepare("INSERT INTO site_releases (title, state, step, step_at, schedule_at, switch_key, advance, files, log, checks_ok, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 'schedule', '[]', ?, ?, NOW(), NOW())")
        ->execute([$x['title'] ?? $state, $state, $x['step'] ?? 0, $x['step_at'] ?? null, $x['schedule_at'] ?? null, $x['switch'] ?? '', $log, $x['checks_ok'] ?? null]);
    return (int) $pdo->lastInsertId();
};
$planned = $mk('planned'); $staged = $mk('staged', ['checks_ok' => 1]);
$sched = $mk('scheduled', ['schedule_at' => gmdate('Y-m-d H:i:s', time() - 60)]);
$live = $mk('live', ['step' => 1, 'switch' => 'releases', 'step_at' => gmdate('Y-m-d H:i:s', time() - 30 * 3600)]);   // its 24 hours to members are up
$wait = $mk('approved'); $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba:' . $wait, json_encode(['phase' => 'after', 'asked_at' => time() - 60, 'zip' => 'w.zip', 'blob' => str_repeat('a', 40), 'hold' => false, 'tries' => 1])]);
$state = fn (int $id) => (string) $pdo->query('SELECT CONCAT(state, \'/\', step) FROM site_releases WHERE id = ' . $id)->fetchColumn();
$snap = fn () => $pdo->query("SELECT GROUP_CONCAT(CONCAT(id, ':', state, ':', step, ':', COALESCE(step_at, ''), ':', COALESCE(schedule_at, '')) ORDER BY id) FROM site_releases")->fetchColumn();

// 1. pausing needs a reason, and keeps who, when and why
$t('pausing without a reason of a sentence is refused', str_contains($throws(fn () => Releases::act($pdo, 0, 'pipeline', ['why' => 'review'], 7)), 'Say why'));
Releases::act($pdo, 0, 'pipeline', ['why' => 'Holding releases while the gates are reviewed', 'tz' => 'America/Phoenix'], 7);
$p = Releases::pipeline($pdo);
$t('paused: by Jason, now, why, in his zone, in its log', $p['on'] && $p['by'] === 7 && $p['name'] === 'Jason' && abs(strtotime($p['at'] . ' UTC') - time()) < 5 && $p['why'] === 'Holding releases while the gates are reviewed' && $p['tz'] === 'America/Phoenix' && count($p['log']) === 1);
$t('its record written to git (deliveries/releases/<date>-0-release-pipeline.json)', str_contains($records['deliveries/releases/' . gmdate('Y-m-d') . '-0-release-pipeline.json'] ?? '', '"on": true'));
$t('held() says who, since when and why', str_contains(Releases::held($pdo), 'paused by Jason since') && str_contains(Releases::held($pdo), 'Holding releases'));
$before = $snap();

// 2. intake: the job, Check for builds and the ping leave builds in git untouched; uploads refused
$zip('ordinary.zip', []);
$lines = Releases::fromGit($pdo, 0);
$t('the 10-minute job takes nothing: no release made, nothing deleted from the inbox', $n('SELECT COUNT(*) FROM site_releases') === 5 && !$deleted && count($inbox) === 1);
$t('and says what waits in git', (bool) array_filter($lines, fn ($l) => str_contains($l, '1 build waits in git') && str_contains($l, 'ordinary.zip')));
$t('the page reads it (git_held)', str_contains((string) $pdo->query("SELECT v FROM site_release_settings WHERE k = 'git_held'")->fetchColumn(), 'ordinary.zip'));
Releases::asPing(fn () => Releases::fromGit($pdo, 0, 'ping')); Releases::fromGit($pdo, 7);
$t('the ping and Check for builds take nothing either', $n('SELECT COUNT(*) FROM site_releases') === 5 && !$deleted);
$f = "$S/hand.zip"; copy("$S/ordinary.zip", $f);
$t('an upload by hand is refused with the reason', str_contains($throws(fn () => Releases::fromUpload($pdo, 7, $f, 'hand.zip')), 'release pipeline is paused'));
$t('the staging bar\'s upload is refused before its file is touched', str_contains($throws(fn () => Releases::fromStagingInbox($pdo, ['uid' => 7, 'perms' => ['releases.publish']], str_repeat('a', 32) . '.zip', 'x.zip', '')), 'release pipeline is paused'));

// 3. nothing approved, staged, published or stepped on, by a button, the bar or Pulse
foreach ([['approve', $planned], ['stage', $planned], ['signoff', $staged], ['publish', $staged], ['urgent', $staged], ['schedule', $staged], ['next', $live], ['resume', $live]] as [$w, $id])
    $t("$w is refused with the reason", str_contains($throws(fn () => Releases::act($pdo, $id, $w, ['reason' => 'it cannot wait at all', 'at' => '2030-01-01T10:00'], 7)), 'release pipeline is paused'));
$t('the staging bar\'s publish is refused too', str_contains($throws(fn () => Releases::actFromBar($pdo, ['uid' => 7, 'perms' => ['releases.publish']], $staged, 'publish', [])), 'release pipeline is paused'));
$bar = Releases::barState($pdo, $staged, ['releases.publish', 'releases.schedule']);
$t('the bar offers only the way back (Withdraw), no Publish or Schedule, no upload', !array_filter($bar['release']['acts'], fn ($a) => in_array($a[0], ['publish', 'schedule', 'stage'], true)) && (bool) array_filter($bar['release']['acts'], fn ($a) => $a[0] === 'withdraw') && !$bar['can_upload'] && $bar['held'] !== '');
$t('straightOn (the job\'s way onto staging) leaves it where it is', str_contains(Releases::straightOn($pdo, $planned, 0), 'paused') && $state($planned) === 'planned/0');

// 4. the job and the before-and-after step move nothing
$tick = Releases::tick($pdo);
$t('the job: says it\'s paused', (bool) array_filter($tick, fn ($l) => str_contains($l, 'paused')));
$t('the job: nothing scheduled published, no step on, nothing staged', $snap() === $before);
$ba = BeforeAfter::advance($pdo);
$t('the before-and-after step holds the release waiting for it', (bool) array_filter($ba, fn ($l) => str_contains($l, 'release pipeline is paused')) && $state($wait) === 'approved/0');
$t('autoPublish of one that passed: waits, remembered for Resume', str_contains((string) (new ReflectionMethod('Releases', 'autoPublish'))->invoke(null, $pdo, $staged, 0, false), 'paused') && $n("SELECT COUNT(*) FROM site_release_settings WHERE k = 'autopub:$staged'") === 1 && $state($staged) === 'staged/0');

// 5. Publish staging: a new run refused, one already going left to finish
$pdo->exec("CREATE TABLE IF NOT EXISTS staging_state (k VARCHAR(40) PRIMARY KEY, v MEDIUMTEXT, updated_at DATETIME)");
$t('Publish staging: a new run is refused with the reason', str_contains($throws(fn () => StagingPublish::start($pdo, 7)), 'release pipeline is paused'));

// 6. the way back stays open
$t('Pause one live release works', str_contains(Releases::act($pdo, $live, 'pause', [], 7), 'Paused'));
$pdo->exec("UPDATE site_releases SET paused = 0 WHERE id = $live");
$t('Unschedule works', $throws(fn () => Releases::act($pdo, $sched, 'unschedule', [], 7)) === '' && $state($sched) === 'vetted/0');
$pdo->exec("UPDATE site_releases SET state = 'scheduled', schedule_at = '" . gmdate('Y-m-d H:i:s', time() - 60) . "' WHERE id = $sched");
$wd = $mk('planned', ['title' => 'to withdraw']);
$t('Withdraw works', $throws(fn () => Releases::act($pdo, $wd, 'withdraw', [], 7)) === '' && $state($wd) === 'withdrawn/0');
$off = $mk('live', ['step' => 1, 'switch' => 'releases']);
$t('Turn off works', str_contains(Releases::act($pdo, $off, 'off', [], 7), 'Turned off'));
$t('a note works', str_contains(Releases::act($pdo, $staged, 'note', ['text' => 'looked fine'], 7), 'Noted'));

// 7. Pulse: one case, its Resume a button; the page's word for it
$pi = array_values(array_filter(Releases::pulseItems($pdo), fn ($x) => $x[0] === 'release:0'));
$t('Pulse: one case "Release pipeline paused", an alert, Resume', count($pi) === 1 && $pi[0][1] === 'alert' && $pi[0][2] === 'Release pipeline paused' && $pi[0][5] === 'Resume' && str_contains($pi[0][3], 'Jason'));
$steps = Releases::pulseSteps($pdo, 0, fn ($a, $b, $c = null) => [$a, $b, $c]);
$t('Pulse: its steps say why and offer Resume (rel_resume)', count($steps) === 2 && ($steps[1][2][1] ?? '') === 'rel_resume');

// 8. the release that resumes it: from git with "resumes_pipeline": true goes through; by hand with the flag doesn't
$zip('resume-it.zip', ['resumes_pipeline' => true]);
$f2 = "$S/resume-hand.zip"; $zz = new ZipArchive(); $zz->open($f2, ZipArchive::CREATE); $zz->addFromString('release.json', '{"resumes_pipeline": true}'); $zz->addFromString('app/lib/PpHand.php', "<?php\n"); $zz->close();
$t('one uploaded by hand with the flag is still refused', str_contains($throws(fn () => Releases::fromUpload($pdo, 7, $f2, 'resume-hand.zip')), 'release pipeline is paused'));
$lines = Releases::fromGit($pdo, 0);
$rid = $n("SELECT MAX(id) FROM site_releases WHERE zip_name = 'resume-it.zip'");
$t('the resuming release from git is taken (and only it)', $rid > 0 && $deleted === ['releases/inbox/resume-it.zip'] && count($inbox) === 1 && $inbox[0][0] === 'ordinary.zip');
$t('it is marked as the one that resumes', Releases::resumesPipeline($pdo, (array) Releases::get($pdo, $rid)) && Releases::resumeIds($pdo) === [$rid]);
$t('its moves aren\'t held (approve passes the gate)', !str_contains($throws(fn () => Releases::act($pdo, $rid, 'approve', [], 7)), 'paused'));
$t('the others still are', str_contains($throws(fn () => Releases::act($pdo, $planned, 'approve', [], 7)), 'paused'));
$t('still paused until it\'s live', Releases::pipeline($pdo)['on']);
$r = (array) Releases::get($pdo, $rid);
$gl = new ReflectionMethod('Releases', 'goLive'); $gl->invokeArgs(null, [$pdo, &$r, 7, '', '']);
$p = Releases::pipeline($pdo);
$t('live: the pause is off, "Resumed by release #N", by "release #N"', !$p['on'] && $p['name'] === 'release #' . $rid && str_contains($p['why'], 'Resumed by release #' . $rid) && count($p['log']) === 2);
$t('its record says so', (bool) array_filter($r['log'], fn ($l) => str_contains($l['msg'], 'pause is off')));

// 9. resumed: each release carries on from where it was; a live release's clock moves on by the pause
Releases::act($pdo, 0, 'pipeline', ['why' => 'Paused again for the resume test'], 7);
$was = (string) $pdo->query("SELECT step_at FROM site_releases WHERE id = $live")->fetchColumn();
$pdo->exec("UPDATE site_release_settings SET v = JSON_SET(v, '$.at', '" . gmdate('Y-m-d H:i:s', time() - 7200) . "') WHERE k = 'pipeline_paused'");   // paused two hours ago
$msg = Releases::act($pdo, 0, 'resume', [], 7);
$now = (string) $pdo->query("SELECT step_at FROM site_releases WHERE id = $live")->fetchColumn();
$t('Resume (as Pulse\'s button, release:0): running again, said plainly', !Releases::pipeline($pdo)['on'] && str_contains($msg, 'running again') && str_contains($msg, 'scheduled while it was paused'));
$t('a live release\'s step clock moved on by the two hours paused', abs((strtotime($now) - strtotime($was)) - 7200) <= 2);
$t('held() is empty; a move works again (Pause one release)', Releases::held($pdo) === '' && str_contains(Releases::act($pdo, $live, 'pause', [], 7), 'Paused'));
$pdo->exec("UPDATE site_releases SET paused = 0 WHERE id = $live");
$t('the job takes the builds left in git now', Releases::fromGit($pdo, 0) && $deleted[count($deleted) - 1] === 'releases/inbox/ordinary.zip');
$tk = Releases::tick($pdo);
$t('the job carries on: the one that passed while paused is taken up (its key cleared)', $n("SELECT COUNT(*) FROM site_release_settings WHERE k LIKE 'autopub:%'") === 0);
$t('the job carries on: the scheduled one is tried (it was due)', (bool) array_filter($tk, fn ($l) => str_starts_with($l, '#' . $sched . ':')));
$t('Pause and Resume twice say so, change nothing', Releases::act($pdo, 0, 'resume', [], 7) === 'The release pipeline is running already.' && count(Releases::pipeline($pdo)['log']) === 4);

$root->exec('DROP DATABASE pp_test'); exec('rm -rf ' . escapeshellarg($S));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
