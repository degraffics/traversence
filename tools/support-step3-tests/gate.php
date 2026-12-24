<?php
// The support queue's step 3 (2026-12-18), the site's side: the environment pre-check (ReleaseEnv), alerts that escalate the ticket they
// affect (AlertEscalate), the checks that stand in for the retired before-and-after look (ReleaseGate), and the Founder's direct upload
// (DirectUpload). Real classes, seams for the database and the network; no MariaDB needed (sqlite for the two settings tables).
//   php tools/release-gate-tests/gate.php <site root>/app        (the live mirror's app/ with this build laid over it)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/ReleaseGate.php')) { fwrite(STDERR, "usage: php gate.php <site root>/app\n"); exit(2); }
putenv('TV_TEST=1');
foreach (['ReleaseGate', 'ReleaseEnv', 'AlertEscalate', 'DirectUpload', 'Releases'] as $c) require_once $app . '/lib/' . $c . '.php';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };

// ---- 1. the smoke check, the access check and the held-names check (ReleaseGate) ----------------------------------------------------------
$ok('smoke fails when Pages answer is false', ReleaseGate::smokeFailed(['items' => [['PHP files parse', true, ''], ['Pages answer', false, 'Server errors: /x (500)']]]));
$ok('smoke fails on a new fatal in the logs', ReleaseGate::smokeFailed(['items' => [['No new fatal errors in the logs', false, 'x']]]));
$ok('smoke is not failed by "couldn\'t ask" (null)', !ReleaseGate::smokeFailed(['items' => [['Pages answer', null, 'couldn\'t reach']]]));
$ok('smoke is not failed by another item failing', !ReleaseGate::smokeFailed(['items' => [['Migrations ran on staging', false, 'x'], ['Pages answer', true, '3 pages']]]));
$live = ['website/api/a.php' => "<?php\nAuth::currentUser();\nResponse::requireCsrf();\nAccess::can('x');\n", 'app/admin/b.php' => "<?php\nAccess::isFounder();\n"];
$liveFn = fn (string $p) => $live[$p] ?? null;
[$a1] = ReleaseGate::access(['website/api/a.php' => "<?php\nAuth::currentUser();\nResponse::requireCsrf();\nAccess::can('x');\n// more\n"], $liveFn);
$ok('access: the same guards pass', $a1);
[$a2, $d2] = ReleaseGate::access(['website/api/a.php' => "<?php\nAuth::currentUser();\nResponse::requireCsrf();\n"], $liveFn);
$ok('access: a dropped Access::can blocks, naming the file and the count', !$a2 && str_contains($d2, 'website/api/a.php') && str_contains($d2, 'Access::can 1 → 0'), $d2);
[$a3] = ReleaseGate::access(['website/api/a.php' => "<?php\nAuth::currentUser();\nResponse::requireCsrf();\nAccess::can('x');\nAccess::can('y');\n"], $liveFn);
$ok('access: more guards pass', $a3);
[$a4] = ReleaseGate::access(['website/api/new.php' => "<?php\necho 1;\n", 'app/lib/X.php' => "<?php\n"], $liveFn);
$ok('access: a new endpoint, and a lib file, have nothing to compare', $a4);
[$a5] = ReleaseGate::access(['app/admin/b.php' => "<?php\n"], $liveFn);
$ok('access: an admin file that lost its Founder check blocks', !$a5);
$key = 'k-test';
$norm = fn (string $s): string => trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($s)));
$h = fn (string $name): string => substr(hash_hmac('sha256', $norm($name), $key), 0, 24);
$held = [$h('Sacred Hollow Spring') => true];
$lv = fn (string $p) => $p === 'website/old.php' ? "<?php // Sacred Hollow Spring is mentioned here already\n" : null;
[$h1, $hd1] = ReleaseGate::heldNames(['app/lib/N.php' => "<?php // the Sacred Hollow Spring trail\n"], $lv, $held, $key);
$ok('held names: a held name added in a new file blocks, naming the file and never the name', !$h1 && str_contains($hd1, 'app/lib/N.php') && !str_contains($hd1, 'Sacred'), $hd1);
[$h2] = ReleaseGate::heldNames(['website/old.php' => "<?php // Sacred Hollow Spring is mentioned here already, and more\n"], $lv, $held, $key);
$ok('held names: one the live copy already showed passes', $h2);
[$h3, $hd3] = ReleaseGate::heldNames(['app/lib/N.php' => "<?php // a Hollow Spring and a sacred place\n"], $lv, $held, $key);
$ok('held names: part of a name is not the name', $h3, $hd3);
[$h4] = ReleaseGate::heldNames(['app/lib/N.php' => "x Sacred Hollow Spring"], $lv, [], $key);
$ok('held names: nothing held, nothing to block', $h4);
[$h5] = ReleaseGate::heldNames(['image.png' => 'Sacred Hollow Spring', 'app/lib/Big.php' => str_repeat('a ', 250000) . 'Sacred Hollow Spring'], $lv, $held, $key);
$ok('held names: binary and oversize files are not read', $h5);
[$h6] = ReleaseGate::heldNames(['app/lib/N.php' => "<?php // SACRED Hollow-Spring\n"], $lv, $held, $key);
$ok('held names: case and punctuation reduce to the same name and block', !$h6);

// ---- 2. the environment pre-check (ReleaseEnv) -------------------------------------------------------------------------------------------
$mem = fn () => new PDO('sqlite::memory:');
$slept = []; ReleaseEnv::$sleepFn = function (int $s) use (&$slept) { $slept[] = $s; };
ReleaseEnv::$dbFn = fn () => [true, '']; ReleaseEnv::$signinFn = fn () => [true, ''];
$r = ReleaseEnv::check($mem());
$ok('pre-check: database and sign-in fine → ok on the first ask, no waiting', $r['state'] === 'ok' && $r['tries'] === 1 && !$slept, $r);
$slept = []; $calls = 0; ReleaseEnv::$dbFn = function () use (&$calls) { return ++$calls < 3 ? [false, 'too many connections'] : [true, '']; };
$r = ReleaseEnv::check($mem());
$ok('pre-check: the database back on the 3rd ask → ok, waited with the back-off (3 then 9)', $r['state'] === 'ok' && $r['tries'] === 3 && $slept === [3, 9] && $r['waited'] === 12, [$r, $slept]);
$slept = []; ReleaseEnv::$dbFn = fn () => [false, 'the database refused the connection (too many connections)'];
$r = ReleaseEnv::check($mem());
$ok('pre-check: still down → "couldnt", never a failure, with its reason and its tries', $r['state'] === 'couldnt' && $r['tries'] === 3 && str_contains($r['why'], 'too many connections') && $slept === [3, 9], [$r, $slept]);
$ok('pre-check: the words say it isn\'t withdrawn and nothing is wrong with the release', str_contains(ReleaseEnv::words($r), 'isn\'t withdrawn') && str_contains(ReleaseEnv::words($r), 'Nothing is wrong'));
$sc = 0; ReleaseEnv::$dbFn = fn () => [true, '']; ReleaseEnv::$signinFn = function () use (&$sc) { $sc++; return [false, 'the test accounts couldn\'t be read (gone away)']; };
$r = ReleaseEnv::check($mem());
$ok('pre-check: the test accounts can\'t sign in → asked 3 times, then "couldnt" naming them', $r['state'] === 'couldnt' && $sc === 3 && str_contains($r['why'], 'test accounts'), $r);
$sc = 0; ReleaseEnv::$dbFn = fn () => [false, 'down']; $r = ReleaseEnv::check($mem());
$ok('pre-check: with the database down it never asks the sign-in (it would only add connections)', $sc === 0 && $r['state'] === 'couldnt');
ReleaseEnv::$limitFn = fn () => [20, 40]; $ok('slots: 40 allowed, 20 in use, 10 kept for the live site → room for 2 looks', ReleaseEnv::slots($mem()) === 2);
ReleaseEnv::$limitFn = fn () => [27, 40]; $ok('slots: 3 spare connections → 1 look', ReleaseEnv::slots($mem()) === 1);
ReleaseEnv::$limitFn = fn () => [39, 40]; $ok('slots: none spare → still 1 (never zero: one look at a time)', ReleaseEnv::slots($mem()) === 1);
ReleaseEnv::$limitFn = fn () => [1, 500]; $ok('slots: a big limit is capped at MAX_LOOKS', ReleaseEnv::slots($mem()) === ReleaseEnv::MAX_LOOKS);
ReleaseEnv::$limitFn = fn () => null; $ok('slots: a limit that can\'t be read → 1', ReleaseEnv::slots($mem()) === 1);
ReleaseEnv::$dbFn = ReleaseEnv::$signinFn = ReleaseEnv::$sleepFn = ReleaseEnv::$limitFn = null;

// ---- 3. alerts escalate the ticket they affect (AlertEscalate) ---------------------------------------------------------------------------------
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE site_release_settings (k TEXT PRIMARY KEY, v TEXT)'); $pdo->exec('CREATE TABLE site_releases (id INTEGER PRIMARY KEY, state TEXT)');
$pdo->exec("INSERT INTO site_releases VALUES (10, 'live'), (11, 'staged'), (12, 'staged')");
$pdo->exec("INSERT INTO site_release_settings VALUES ('wqticket:11', '2100'), ('wqticket:12', '2101'), ('wqticket:10', '2099')");
$tasks = [2099 => ['id' => 2099, 'cleared_at' => null, 'undone_at' => null, 'level' => 'routine'], 2100 => ['id' => 2100, 'cleared_at' => null, 'undone_at' => null, 'level' => 'routine'],
          2101 => ['id' => 2101, 'cleared_at' => '2026-12-18 00:00:00', 'undone_at' => null, 'level' => 'routine']];
$rec = []; $lvl = []; $seen = []; $clock = 1000000;
AlertEscalate::$taskFn = function (int $id) use (&$tasks) { return $tasks[$id] ?? null; }; AlertEscalate::$recordFn = function (...$a) use (&$rec) { $rec[] = $a; };
AlertEscalate::$levelFn = function (int $id, string $l, string $w) use (&$lvl, &$tasks) { $lvl[] = [$id, $l]; $tasks[$id]['level'] = $l; };
AlertEscalate::$seenFn = function (string $k) use (&$seen) { return $seen[$k] ?? 0; }; AlertEscalate::$saveSeenFn = function (string $k, int $t) use (&$seen) { $seen[$k] = $t; }; AlertEscalate::$now = $clock;
$ok('next level: routine, due and none rise to urgent', AlertEscalate::nextLevel('routine', false) === 'urgent' && AlertEscalate::nextLevel('due', false) === 'urgent' && AlertEscalate::nextLevel('', true) === 'urgent');
$ok('next level: urgent rises to critical only for live harm; critical stays', AlertEscalate::nextLevel('urgent', true) === 'critical' && AlertEscalate::nextLevel('urgent', false) === 'urgent' && AlertEscalate::nextLevel('critical', false) === 'critical');
$ok('release ticket: its own open ticket', AlertEscalate::releaseTicket($pdo, 11) === 2100);
$ok('release ticket: a closed ticket is none', AlertEscalate::releaseTicket($pdo, 12) === 0 && AlertEscalate::releaseTicket($pdo, 99) === 0);
$ok('in flight: the newest staged release that has an open ticket (#12\'s is closed, so #11\'s)', AlertEscalate::inFlightTicket($pdo) === 2100);
$ok('release of: "Release #123 …" and "release #45 is live"', AlertEscalate::releaseOf('Release #123 (x) is stuck') === 123 && AlertEscalate::releaseOf('Run the 3-way sync: release #45 is live') === 45 && AlertEscalate::releaseOf('no number') === 0);
$ok('a pipeline alarm is one about releases, staging, the sync or the environment', AlertEscalate::pipelineAlarm('proc:releases_tick') && AlertEscalate::pipelineAlarm('x', 'Staging is down') && AlertEscalate::pipelineAlarm('env:precheck:5') && !AlertEscalate::pipelineAlarm('proc:search', 'Search index'));
$ok('for alarm: a pipeline alarm affects the in-flight ticket; another affects none (it keeps its own standing ticket)', AlertEscalate::forAlarm($pdo, 'proc:release_tick') === 2100 && AlertEscalate::forAlarm($pdo, 'proc:search', 'Search') === 0);
$t = AlertEscalate::onTicket($pdo, 2100, 'k1', 'Staging couldn\'t check #11', 'because', false);
$ok('on ticket: records on it once, says no new ticket, and raises routine → urgent', $t === 2100 && count($rec) === 1 && $rec[0][0] === 2100 && str_contains($rec[0][3], 'never on a new one') && $lvl === [[2100, 'urgent']], [$rec, $lvl]);
AlertEscalate::onTicket($pdo, 2100, 'k1', 'Staging couldn\'t check #11', 'because', false);
$ok('on ticket: the same alert in the same hour is not said twice (and not raised again)', count($rec) === 1 && count($lvl) === 1);
AlertEscalate::$now = $clock + 3601; AlertEscalate::onTicket($pdo, 2100, 'k1', 'Staging couldn\'t check #11', 'still', true);
$ok('on ticket: an hour later it is said again, and live harm raises urgent → critical', count($rec) === 2 && end($lvl) === [2100, 'critical'], [$rec, $lvl]);
$ok('on ticket: a closed or missing ticket gets nothing (0: the caller falls back to its one standing ticket)', AlertEscalate::onTicket($pdo, 2101, 'k2', 'x', 'y') === 0 && AlertEscalate::onTicket($pdo, 0, 'k2', 'x', 'y') === 0 && AlertEscalate::onTicket($pdo, 5555, 'k2', 'x', 'y') === 0);
$rec = []; $lvl = []; AlertEscalate::$now = $clock + 9000;
$e = AlertEscalate::envAlert($pdo, 11, ['tries' => 3, 'waited' => 12, 'why' => 'too many connections']);
$ok('env alert: said on the release\'s own ticket with the tries and the reason, as "couldn\'t check, not a failure"', $e === 2100 && str_contains($rec[0][3], 'too many connections') && str_contains($rec[0][3], 'not a failure'), $rec);
$rec = []; $e = AlertEscalate::envAlert($pdo, 12, ['tries' => 3, 'waited' => 12, 'why' => 'x']);
$ok('env alert: a release whose own ticket is closed falls to the ticket in flight, never a new one', $e === 2100);
AlertEscalate::$taskFn = AlertEscalate::$recordFn = AlertEscalate::$levelFn = AlertEscalate::$seenFn = AlertEscalate::$saveSeenFn = AlertEscalate::$now = null;

// ---- 4. the Founder's direct upload (DirectUpload) ---------------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/du-' . bin2hex(random_bytes(4)); mkdir($tmp . '/site/app/lib', 0777, true); mkdir($tmp . '/site/website/api', 0777, true);
DirectUpload::$rootFn = fn () => $tmp . '/site';
file_put_contents($tmp . '/site/app/lib/TaskCall.php', "<?php // the live copy\n");
$storeBase = dirname(DirectUpload::store());
$mkzip = function (array $files) use ($tmp): string { $z = $tmp . '/z' . bin2hex(random_bytes(3)) . '.zip'; $o = new ZipArchive(); $o->open($z, ZipArchive::CREATE); foreach ($files as $k => $v) $o->addFromString($k, $v); $o->close(); return $z; };
$deliveries = []; $said = []; $isFounder = true; $open = [2171 => ['id' => 2171, 'cleared_at' => null, 'undone_at' => null, 'stage' => 'building', 'done_when' => 'a defined check', 'rel' => 'fix.zip'], 2172 => ['id' => 2172, 'cleared_at' => '2026-12-18', 'undone_at' => null, 'stage' => 'building', 'done_when' => 'x', 'rel' => ''], 2173 => ['id' => 2173, 'cleared_at' => null, 'undone_at' => null, 'stage' => 'planning', 'done_when' => '', 'rel' => '']];
$claims = [['path' => 'app/lib/TaskCall.php', 'kind' => 'change', 'why' => '#2171 · the fix', 'session' => 'Builder (session_x)', 'until' => time() + 3600], ['path' => 'app/lib/NewThing.php', 'kind' => 'add', 'why' => '#2171 · the fix', 'session' => 'Builder (session_x)', 'until' => time() + 3600], ['path' => 'website/api/new2.php', 'kind' => 'add', 'why' => '#2171 · the fix', 'session' => 'Builder (session_x)', 'until' => time() + 3600]];
$moved = []; $linkedT = [];
DirectUpload::$claimsFn = function () use (&$claims) { return $claims; };
DirectUpload::$moveFn = function ($pdo, int $t, string $to, string $who, string $why) use (&$moved) { $moved[] = [$t, $to, $why]; return 'ok'; };
DirectUpload::$linkFn = function ($pdo, array $x, string $who) use (&$linkedT) { $linkedT[] = $x; return [2999, 'made']; };
DirectUpload::$deliveryFn = function (string $p, string $j, string $m) use (&$deliveries) { $deliveries[$p] = json_decode($j, true); return ['ok' => true, 'url' => 'x']; };
DirectUpload::$ticketFn = function ($pdo, int $t, array $x) use (&$said) { $said[] = [$t, $x]; };
DirectUpload::$founderFn = function () use (&$isFounder) { if (!$isFounder) throw new InvalidArgumentException('Only Jason (the Founder), signed in on the Founder\'s own staff login, can upload straight onto the live site.'); };
DirectUpload::$taskFn = fn (int $id) => $open[$id] ?? null;
$pdo2 = new PDO('sqlite::memory:');
$try = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$live1 = "<?php // the live copy\n";
$good = $mkzip(['app/lib/TaskCall.php' => "<?php // the hand fix\n", 'app/lib/NewThing.php' => "<?php // new\n", 'release.json' => '{}']);
$isFounder = false; $w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 2171, 'the sync reverted a hand upload', 'staging'));
$ok('direct: anyone but the Founder is refused, nothing written', str_contains($w, 'Only Jason (the Founder)') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $live1 && !$deliveries, $w);
$isFounder = true;
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 0, 'the sync reverted a hand upload', 'staging')); $ok('direct: no ticket named is refused', str_contains($w, 'Name the Work-queue ticket'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 2172, 'the sync reverted a hand upload', 'staging')); $ok('direct: a closed ticket is refused', str_contains($w, 'is closed'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 9999, 'the sync reverted a hand upload', 'staging')); $ok('direct: a ticket that isn\'t there is refused', str_contains($w, 'isn\'t in the Work queue'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 2171, 'short', 'staging')); $ok('direct: a reason under a sentence is refused', str_contains($w, 'Say why'), $w);
foreach ([['app/migrations/2026-12-18_x.sql', 'ALTER TABLE t ADD c INT;', 'a migration'], ['../etc/x.php', 'x', 'a path out'], ['app/storage/x.php', 'x', 'app/storage'], ['website/.htaccess', 'x', 'a dotfile'], ['app/lib/bootstrap-super-admin.php', 'x', 'the never list'], ['notes/x.md', 'x', 'a path outside app, website and trvgo']] as [$k, $v, $what]) {
    $w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip([$k => $v]), 2171, 'the sync reverted a hand upload', 'staging'));
    $ok('direct: ' . $what . ' is refused, nothing written', str_starts_with($w, 'Not applied, nothing changed') && !is_file($tmp . '/site/' . $k), $w);
}
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $tmp . '/missing.zip', 2171, 'the sync reverted a hand upload', 'staging')); $ok('direct: something that is not a zip is refused', str_contains($w, 'zip'), $w);
$res = DirectUpload::apply($pdo2, 1, $good, 2171, 'the sync reverted a hand upload of TaskCall.php', 'staging');
$id = $res['id'];
$ok('direct: the files are on the live site', file_get_contents($tmp . '/site/app/lib/TaskCall.php') === "<?php // the hand fix\n" && file_get_contents($tmp . '/site/app/lib/NewThing.php') === "<?php // new\n" && !is_file($tmp . '/site/release.json'));
$ok('direct: the previous copy is kept for Undo', file_get_contents($storeBase . '/direct-uploads/' . $id . '/old/app/lib/TaskCall.php') === $live1);
$d = $deliveries['deliveries/' . $id . '.json'] ?? [];
$ok('direct: a delivery is logged with each file\'s hash, live, so the sync keeps them', ($d['files']['app/lib/TaskCall.php']['sha256'] ?? '') === hash('sha256', "<?php // the hand fix\n") && ($d['files']['app/lib/NewThing.php']['live'] ?? false) === true && ($d['status'] ?? '') === 'live', $d);
$ok('direct: it is said on the named ticket, with its reason and its Undo', count($said) === 1 && $said[0][0] === 2171 && str_contains($said[0][1]['body'], 'the sync reverted') && str_contains($said[0][1]['body'], 'Undo'), $said);
$ok('direct: linked ticket opened with the reason: one, through the intake (TicketIntake::fromSession), citing the reason and the ticket it came from (r4: the plan\'s item 5)', count($linkedT) === 1 && $linkedT[0]['type'] === 'issue' && str_contains($linkedT[0]['what'], 'direct upload on #2171') && str_contains($linkedT[0]['why'], 'the sync reverted a hand upload of TaskCall.php') && str_contains($linkedT[0]['words'], 'Reason: Staging is down') && $res['linked'] === 2999 && str_contains($res['message'], 'Linked ticket #2999 opened') && str_contains((string) file_get_contents($app . '/lib/DirectUpload.php'), 'TicketIntake::fromSession($pdo, $x, $who)'), $linkedT);
$ok('direct: history lists it', (DirectUpload::history()[0]['id'] ?? '') === $id && DirectUpload::history()[0]['ticket'] === 2171);
$w = $try(fn () => DirectUpload::undo($pdo2, 1, $id));
$ok('direct undo: the previous copy is back and the new file is gone', $w === '' && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $live1 && !is_file($tmp . '/site/app/lib/NewThing.php'), $w);
$du = $deliveries['deliveries/' . $id . '-undo.json'] ?? [];
$ok('direct undo: the old bytes are logged as a delivery too, so the sync keeps them', ($du['files']['app/lib/TaskCall.php']['sha256'] ?? '') === hash('sha256', $live1), $du);
$ok('direct undo: said on the ticket', count($said) === 2 && str_contains($said[1][1]['body'], 'Undo of direct upload'));
$w = $try(fn () => DirectUpload::undo($pdo2, 1, $id)); $ok('direct undo: twice is refused', str_contains($w, 'undone already'), $w);
$w = $try(fn () => DirectUpload::undo($pdo2, 1, '../../etc')); $ok('direct undo: only a direct upload\'s id is taken', str_contains($w, 'isn\'t a direct upload'), $w);
$isFounder = false; $w = $try(fn () => DirectUpload::undo($pdo2, 1, $id)); $ok('direct undo: Founder only', str_contains($w, 'Only Jason (the Founder)'), $w); $isFounder = true;
DirectUpload::$deliveryFn = fn () => ['ok' => false, 'error' => 'No GITHUB_DOCS_TOKEN'];
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // again\n", 'website/api/new2.php' => "<?php\n"]), 2171, 'the sync reverted a hand upload again', 'staging'));
$ok('direct: a delivery that can\'t be logged puts every file back and says why', str_contains($w, 'Put back') && str_contains($w, 'No GITHUB_DOCS_TOKEN') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $live1 && !is_file($tmp . '/site/website/api/new2.php'), $w);
$ep = (string) @file_get_contents($app . '/../website/api/direct-upload.php');
$ok('direct: R31/R24 wiring — the uploader target and the Founder-only endpoint exist, with no browser dialog and no emailed code in them', $ep !== '' && str_contains((string) file_get_contents($app . '/lib/upload-targets.php'), "Uploads::target('site_zip_direct'") && !preg_match('/\b(alert|confirm|prompt)\(/', $ep) && str_contains($ep, 'DirectUpload::needFounder()') && str_contains($ep, 'Response::requireCsrf()') && !str_contains($ep, "'code'") && !str_contains((string) file_get_contents($app . '/lib/DirectUpload.php'), 'StepUpAuth'));

// ---- 4b. the fallback's rules (#2261): prerequisites, claims read in git, two ways to send, after the send --------------------------------------
DirectUpload::$deliveryFn = function (string $p, string $j, string $m) use (&$deliveries) { $deliveries[$p] = json_decode($j, true); return ['ok' => true, 'url' => 'x']; };
$ok('claims: a claim\'s ticket is read from its why, its task call or its #-session', DirectUpload::claimTicket(['why' => '#2171 · x']) === 2171 && DirectUpload::claimTicket(['session' => 'PM task call (698-261212052648)']) === 698 && DirectUpload::claimTicket(['session' => '#1126 r9']) === 1126 && DirectUpload::claimTicket(['why' => 'release a.zip', 'session' => 'Builder (s)']) === 0);
$many = ['app/lib/TaskCall.php', 'app/lib/NewThing.php'];
$h1 = DirectUpload::held(2171, $many); $ok('held: files the ticket reserves are mine', $h1[$many[0]]['state'] === 'mine' && $h1[$many[1]]['state'] === 'mine', $h1);
$claims = [['path' => 'app/lib/TaskCall.php', 'kind' => 'change', 'why' => '#2291 · other', 'session' => 'Builder (session_y)', 'until' => 1797600000], ['path' => 'app/lib/NewThing.php', 'kind' => 'add', 'why' => '#2291 · other', 'session' => 'Builder (session_y)', 'until' => 1797600000]];
$h2 = DirectUpload::held(2171, $many);
$ok('held: another ticket\'s change claim names its ticket and who; its add claim holds nothing against this one', $h2[$many[0]]['state'] === 'other' && $h2[$many[0]]['ticket'] === 2291 && $h2[$many[0]]['by'] === 'Builder (session_y)' && $h2[$many[1]]['state'] === 'none', $h2);
$pre = DirectUpload::prereqs($open[2171], 2171, null, '', $many);
$f = array_values(array_filter($pre['items'], fn ($x) => $x[0] === 'files'))[0];
$ok('prereqs: a held file is named with who and the way forward, and the reason is not judged when the page asks without one', !$pre['ok'] && str_contains($f[2], '#2291') && str_contains($f[2], 'Builder (session_y)') && str_contains($f[2], 'isn\'t reserved') && str_contains($f[3], 'Ask the holder') && !array_filter($pre['items'], fn ($x) => $x[0] === 'reason'), $pre);
$before = file_get_contents($tmp . '/site/app/lib/TaskCall.php'); $nd = count($deliveries);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // held\n"]), 2171, 'the sync reverted a hand upload', 'staging'));
$ok('apply: a file held by another ticket is refused on the server, naming it, nothing written, no delivery', str_starts_with($w, 'Not applied, nothing changed') && str_contains($w, '#2291') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $before && count($deliveries) === $nd, $w);
$claims = [];
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // none\n"]), 2171, 'the sync reverted a hand upload', 'staging'));
$ok('apply: a file nobody reserved for this ticket is refused with the way forward', str_contains($w, 'isn\'t reserved by this ticket') && str_contains($w, 'checkout.py claim'), $w);
DirectUpload::$claimsFn = fn () => null;
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // x\n"]), 2171, 'the sync reverted a hand upload', 'staging'));
$ok('apply: claims that can\'t be read stop it, saying so', str_contains($w, 'couldn\'t be read'), $w);
DirectUpload::$claimsFn = function () use (&$claims) { return $claims; };
$claims = [['path' => 'app/lib/TaskCall.php', 'kind' => 'change', 'why' => '#2171 · the fix', 'session' => 'Builder (session_x)', 'until' => time() + 3600], ['path' => 'app/lib/NewThing.php', 'kind' => 'add', 'why' => '#2171 · the fix', 'session' => 'Builder (session_x)', 'until' => time() + 3600], ['path' => 'website/api/new2.php', 'kind' => 'add', 'why' => '#2171 · the fix', 'session' => 'Builder (session_x)', 'until' => time() + 3600]];
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // x\n"]), 2173, 'the sync reverted a hand upload', 'staging'));
$ok('apply: a ticket still at planning, with no Done-when, is refused with the way forward', str_contains($w, 'still at planning') && str_contains($w, 'planning'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // x\n"]), 2171, 'the sync reverted a hand upload', ''));
$ok('apply: no reason chosen is refused', str_contains($w, 'No reason yet') && str_contains($w, 'four reasons'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // x\n"]), 2171, 'the sync reverted a hand upload', 'made-up'));
$ok('apply: a reason that is not one of the four is refused', str_contains($w, 'No reason yet'), $w);
// r4: the server refuses on the page's rule: while a file of the ticket's (its package's) is held by another ticket, no send goes, even one of only the files it holds
DirectUpload::$packageFn = fn ($pdo, array $t) => [$mkzip(['app/lib/TaskCall.php' => "<?php\n", 'app/lib/Other.php' => "<?php\n"]), 'fix.zip', ''];
$claims2 = $claims; $claims[] = ['path' => 'app/lib/Other.php', 'kind' => 'change', 'why' => '#2291 · other', 'session' => 'Builder (session_y)', 'until' => 1797600000];
$before = file_get_contents($tmp . '/site/app/lib/TaskCall.php');
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // only mine\n"]), 2171, 'the sync reverted a hand upload', 'staging'));
$ok('apply: a manual send of only the files the ticket holds is refused while another of its files is held by another ticket, naming it, nothing written', str_starts_with($w, 'Not applied, nothing changed') && str_contains($w, 'app/lib/Other.php is held by #2291') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $before, $w);
$claims = $claims2; DirectUpload::$packageFn = null;
$moved = []; $linkedT = []; $said = [];
$res = DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // fallback\n", 'release.json' => '{}']), 2171, 'Release #790 sits at "couldn\'t check"; staging has not answered.', 'staging');
$ok('after: the ticket moves to Confirmation (its Verifying), once, naming the upload', count($moved) === 1 && $moved[0][0] === 2171 && $moved[0][1] === 'confirmation' && $moved[0][2] === $res['id'], $moved);
$ok('after: one linked ticket opens through the intake, citing the reason, linked to this one', count($linkedT) === 1 && str_contains($linkedT[0]['what'], 'Fix: Staging is down') && str_contains($linkedT[0]['what'], 'direct upload on #2171') && str_contains($linkedT[0]['why'], 'staging has not answered') && $linkedT[0]['type'] === 'issue' && $res['linked'] === 2999, $linkedT);
$ok('after: the answer is a next step, never "Success"', str_starts_with($res['message'], 'Next: the byte check runs') && !str_contains($res['message'], 'Success') && str_contains($res['message'], '#2999'), $res['message']);
$ok('after: the linked ticket is kept in the history', (DirectUpload::history()[0]['linked'] ?? 0) === 2999);
$ok('claims: nothing was written to the claims (the only records written are deliveries)', !array_filter(array_keys($deliveries), fn ($k) => !str_starts_with($k, 'deliveries/direct-')), array_keys($deliveries));
DirectUpload::$moveFn = function () { throw new RuntimeException('It\'s already at Verifying.'); }; DirectUpload::$linkFn = function () { throw new RuntimeException('no database'); };
$res2 = DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // fallback 2\n"]), 2171, 'Staging has not answered since 15:20 UTC.', 'staging');
$ok('after: a move or a linked ticket that fails never undoes the upload, and the answer says what to do', str_contains($res2['message'], 'couldn\'t move to Verifying') && str_contains($res2['message'], 'wasn\'t opened') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === "<?php // fallback 2\n", $res2['message']);
DirectUpload::$moveFn = function ($pdo, int $t, string $to, string $who, string $why) use (&$moved) { $moved[] = [$t, $to, $why]; return 'ok'; }; DirectUpload::$linkFn = function ($pdo, array $x, string $who) use (&$linkedT) { $linkedT[] = $x; return [2999, 'made']; };
// the two ways to send
$pk = $mkzip(['app/lib/TaskCall.php' => "<?php // from the package\n", 'release.json' => '{}']);
DirectUpload::$packageFn = fn ($pdo, array $t) => [$pk, 'fix.zip', ''];
[$pp, $pn] = DirectUpload::package($pdo2, $open[2171]); $ok('package: the ticket\'s own release zip is found', $pp === $pk && $pn === 'fix.zip');
$r3 = DirectUpload::applyPackage($pdo2, 1, 2171, 'restore', 'Restoring the known-good TaskCall.php after the sync reverted it.');
$ok('package: sending it applies its files, no file chosen, with the chosen reason', file_get_contents($tmp . '/site/app/lib/TaskCall.php') === "<?php // from the package\n" && count($r3['files']) === 1 && str_contains(json_encode($linkedT[count($linkedT) - 1]), 'known-good file must be restored'), $r3);
DirectUpload::$packageFn = fn ($pdo, array $t) => [null, 'fix.zip', 'fix.zip isn\'t on the site as a release yet.'];
$w = $try(fn () => DirectUpload::applyPackage($pdo2, 1, 2171, 'restore', 'Restoring the known-good TaskCall.php again.'));
$ok('package: none to send says why and offers the manual way', str_contains($w, 'isn\'t on the site as a release yet') && str_contains($w, 'by hand'), $w);
DirectUpload::$packageFn = null;
$loose = $tmp . '/loose.php'; file_put_contents($loose, "<?php // one loose file\n");
$wz = DirectUpload::wrapLoose($loose, 'app/lib/TaskCall.php'); $zz = new ZipArchive(); $zz->open($wz);
$ok('manual: a loose file is wrapped as a zip at its site path', $zz->numFiles === 1 && $zz->getNameIndex(0) === 'app/lib/TaskCall.php' && $zz->getFromIndex(0) === "<?php // one loose file\n"); $zz->close();
$r4 = DirectUpload::apply($pdo2, 1, $wz, 2171, 'A single known-good file put back by hand.', 'restore');
$ok('manual: the wrapped file goes the same road and lands', file_get_contents($tmp . '/site/app/lib/TaskCall.php') === "<?php // one loose file\n" && $r4['files'] === ['app/lib/TaskCall.php'], $r4);
$wz2 = DirectUpload::wrapLoose($loose, 'app/storage/x.php');
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $wz2, 2171, 'A single known-good file put back by hand.', 'restore'));
$ok('manual: a loose file at a refused path is refused like a zip\'s', str_starts_with($w, 'Not applied, nothing changed'), $w);
$cs = fn (array $ctx, string $ext) => $try(fn () => DirectUpload::checkStart($pdo2, 1, $ctx + ['ticket' => 2171, 'reason' => 'A sentence long enough.', 'reason_key' => 'staging'], ['ext' => $ext]));
$ok('uploader check: a zip passes; a loose file needs its path; an exe is refused; a made-up reason is refused', $cs([], 'zip') === '' && $cs(['path' => 'app/lib/TaskCall.php'], 'php') === '' && str_contains($cs([], 'php'), 'where that file goes') && str_contains($cs([], 'exe'), 'site files') && str_contains($cs(['reason_key' => 'x'], 'zip'), 'four reasons'));
// the tickets that qualify (an in-memory table, the queue's own columns)
$sq = new PDO('sqlite::memory:'); $sq->exec("CREATE TABLE control_gauge_tasks (id INTEGER PRIMARY KEY, kind TEXT, ticket TEXT, what TEXT, stage TEXT, done_when TEXT, cleared_at TEXT, undone_at TEXT)");
foreach ([[10, 'building', 'dw', null], [11, 'planning', 'dw', null], [12, 'implementation', '', null], [13, 'confirmation', 'dw', null], [14, 'building', 'dw', '2026-12-18']] as [$i, $s2, $dw, $cl]) $sq->prepare("INSERT INTO control_gauge_tasks VALUES (?, 'fix', 'work', ?, ?, ?, ?, NULL)")->execute([$i, 'ticket ' . $i, $s2, $dw, $cl]);
require_once $app . '/lib/GaugeTasks.php'; $rp = new ReflectionProperty('GaugeTasks', 'ready'); $rp->setAccessible(true); $rp->setValue(null, true);
$qq = DirectUpload::qualifying($sq);
$ok('list: only open tickets past planning with a Done-when qualify, newest first', array_column($qq, 'id') === [13, 10], $qq);

// ---- 4c. the access check's own count, run here (release #786 was withdrawn: the console's only Access::can sat in a comment, and the rewrite dropped it) ----------
$gc = fn (string $rel) => ReleaseGate::guardCounts((string) file_get_contents($app . '/../' . $rel));
$minima = ['app/admin/direct-upload-console.php' => ['Access::can(' => 1], 'app/admin/control-console.php' => ['Access::can(' => 5, 'Access::isFounder(' => 4],
    'website/api/direct-upload.php' => ['Access::can(' => 1, 'Auth::currentUser(' => 1, 'requireCsrf(' => 1, 'requireMethod(' => 1]];
foreach ($minima as $rel => $min) { $c = $gc($rel); $bad = []; foreach ($min as $g => $k) if (($c[$g] ?? 0) < $k) $bad[] = $g . ' ' . $k . ' → ' . ($c[$g] ?? 0); $ok('guards: ' . $rel . ' keeps at least the live copy\'s guard counts', !$bad, $bad); }
$ok('guards: the console\'s Access::can is a real call, not only a comment', preg_match('/^\s*\[\$okA, \$whyA\] = Access::can\(DirectUpload::ACTION/m', (string) file_get_contents($app . '/admin/direct-upload-console.php')) === 1);
$lm = getenv('LIVE_MIRROR') ?: '';
if ($lm !== '' && is_dir($lm)) foreach (['app/admin/direct-upload-console.php' => 'sync-app/admin/direct-upload-console.php', 'app/admin/control-console.php' => 'sync-app/admin/control-console.php', 'website/api/direct-upload.php' => 'sync-storage/api/direct-upload.php'] as $mine => $theirs) {
    [$g] = ReleaseGate::access([$mine => (string) file_get_contents($app . '/../' . $mine)], fn (string $p) => is_file($lm . '/' . $theirs) ? (string) file_get_contents($lm . '/' . $theirs) : null); $ok('guards: ' . $mine . ' passes ReleaseGate::access against the live mirror', $g); }

// ---- 5. the wiring (the database-bound call sites, read as source: MariaDB runs them on staging) ---------------------------------------------
$src = fn (string $f) => (string) file_get_contents($app . '/lib/' . $f);
$rel = $src('Releases.php');
$ok('wiring: staging runs the pre-check before the checks, and a "couldn\'t check" leaves checks_ok null (never selfWithdraw) and alerts', preg_match('/ReleaseEnv::check\(\$pdo\).*checks_ok\'\] = null.*AlertEscalate::envAlert.*self::checks\(\$pdo, \$r, \'staging\'\)/s', $rel) === 1);
$ok('wiring: the staging checks carry the access and held-names items and the retired look\'s line (so an agent\'s gate still reads it)', str_contains($rel, 'ReleaseGate::items($pdo') && str_contains($rel, '[BeforeAfter::ITEM, $first !== \'\' ? false'));
$ok('wiring: a live smoke failure rolls the release back by itself', str_contains($rel, 'ReleaseGate::smokeFailed($c)') && str_contains($rel, 'autoRollBack($pdo, (int) $r[\'id\'])') && str_contains($rel, "self::\$grant = ['releases.publish', 'releases.rollback']"));
$ok('wiring: a Founder hold is said on the release\'s own ticket before a Decision Brief ticket is opened', preg_match('/AlertEscalate::releaseTicket\(\$pdo, \(int\) \$r\[\'id\'\]\).*GaugeTasks::add\(\$pdo, \'area:backlog\'/s', $rel) === 1);
$ok('wiring: the before-and-after look no longer gates (BeforeAfter::on is false)', preg_match('/public static function on\(PDO \$pdo\): bool\s*\{[^}]*return false;/s', $src('BeforeAfter.php')) === 1);
$st = $src('SystemTickets.php');
$ok('wiring: an alarm about the pipeline is said on the in-flight ticket (kind alarm_on), its words never overwritten, and closing it never closes that ticket', str_contains($st, 'AlertEscalate::forAlarm($pdo, $key, $what)') && str_contains($st, "'alarm_on'") && preg_match('/=== \'alarm_on\'\) return \'\';/', $st) === 1);
$ok('wiring: the release watch says a release\'s alerts on its own ticket first, and the ticket guard escalates the ticket that stands', str_contains($src('ReleaseWatch.php'), 'AlertEscalate::releaseOf($what)') && str_contains($src('TicketGuard.php'), 'self::escalate($pdo, $open, $what)'));

echo "\n" . ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exec('rm -rf ' . escapeshellarg($tmp) . ' ' . escapeshellarg($storeBase . '/direct-uploads'));
exit($fails ? 1 : 0);
