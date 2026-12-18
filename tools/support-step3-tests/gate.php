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
$deliveries = []; $said = []; $isFounder = true; $open = [2171 => ['id' => 2171, 'cleared_at' => null, 'undone_at' => null], 2172 => ['id' => 2172, 'cleared_at' => '2026-12-18', 'undone_at' => null]];
DirectUpload::$deliveryFn = function (string $p, string $j, string $m) use (&$deliveries) { $deliveries[$p] = json_decode($j, true); return ['ok' => true, 'url' => 'x']; };
DirectUpload::$ticketFn = function ($pdo, int $t, array $x) use (&$said) { $said[] = [$t, $x]; };
DirectUpload::$founderFn = function () use (&$isFounder) { if (!$isFounder) throw new InvalidArgumentException('Only the Founder, signed in with their own staff login, can upload straight onto the live site.'); };
DirectUpload::$taskFn = fn (int $id) => $open[$id] ?? null; DirectUpload::$verifyFn = fn ($p, $u, $t, $c) => $c === '123456';
$pdo2 = new PDO('sqlite::memory:');
$try = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$live1 = "<?php // the live copy\n";
$good = $mkzip(['app/lib/TaskCall.php' => "<?php // the hand fix\n", 'app/lib/NewThing.php' => "<?php // new\n", 'release.json' => '{}']);
$isFounder = false; $w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 2171, 'the sync reverted a hand upload', '123456'));
$ok('direct: anyone but the Founder is refused, nothing written', str_contains($w, 'Only the Founder') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $live1 && !$deliveries, $w);
$isFounder = true;
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 0, 'the sync reverted a hand upload', '123456')); $ok('direct: no ticket named is refused', str_contains($w, 'Name the Work-queue ticket'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 2172, 'the sync reverted a hand upload', '123456')); $ok('direct: a closed ticket is refused', str_contains($w, 'is closed'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 9999, 'the sync reverted a hand upload', '123456')); $ok('direct: a ticket that isn\'t there is refused', str_contains($w, 'isn\'t in the Work queue'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 2171, 'short', '123456')); $ok('direct: a reason under a sentence is refused', str_contains($w, 'Say why'), $w);
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $good, 2171, 'the sync reverted a hand upload', '000000'));
$ok('direct: a wrong step-up code is refused and nothing is written', str_contains($w, 'code') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $live1 && !is_file($tmp . '/site/app/lib/NewThing.php'), $w);
foreach ([['app/migrations/2026-12-18_x.sql', 'ALTER TABLE t ADD c INT;', 'a migration'], ['../etc/x.php', 'x', 'a path out'], ['app/storage/x.php', 'x', 'app/storage'], ['website/.htaccess', 'x', 'a dotfile'], ['app/lib/bootstrap-super-admin.php', 'x', 'the never list'], ['notes/x.md', 'x', 'a path outside app, website and trvgo']] as [$k, $v, $what]) {
    $w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip([$k => $v]), 2171, 'the sync reverted a hand upload', '123456'));
    $ok('direct: ' . $what . ' is refused, nothing written', str_starts_with($w, 'Not applied, nothing changed') && !is_file($tmp . '/site/' . $k), $w);
}
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $tmp . '/missing.zip', 2171, 'the sync reverted a hand upload', '123456')); $ok('direct: something that is not a zip is refused', str_contains($w, 'zip'), $w);
$res = DirectUpload::apply($pdo2, 1, $good, 2171, 'the sync reverted a hand upload of TaskCall.php', '123456');
$id = $res['id'];
$ok('direct: the files are on the live site', file_get_contents($tmp . '/site/app/lib/TaskCall.php') === "<?php // the hand fix\n" && file_get_contents($tmp . '/site/app/lib/NewThing.php') === "<?php // new\n" && !is_file($tmp . '/site/release.json'));
$ok('direct: the previous copy is kept for Undo', file_get_contents($storeBase . '/direct-uploads/' . $id . '/old/app/lib/TaskCall.php') === $live1);
$d = $deliveries['deliveries/' . $id . '.json'] ?? [];
$ok('direct: a delivery is logged with each file\'s hash, live, so the sync keeps them', ($d['files']['app/lib/TaskCall.php']['sha256'] ?? '') === hash('sha256', "<?php // the hand fix\n") && ($d['files']['app/lib/NewThing.php']['live'] ?? false) === true && ($d['status'] ?? '') === 'live', $d);
$ok('direct: it is said on the named ticket, with its reason and its Undo, and no new ticket', count($said) === 1 && $said[0][0] === 2171 && str_contains($said[0][1]['body'], 'the sync reverted') && str_contains($said[0][1]['body'], 'Undo'), $said);
$ok('direct: history lists it', (DirectUpload::history()[0]['id'] ?? '') === $id && DirectUpload::history()[0]['ticket'] === 2171);
$w = $try(fn () => DirectUpload::undo($pdo2, 1, $id));
$ok('direct undo: the previous copy is back and the new file is gone', $w === '' && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $live1 && !is_file($tmp . '/site/app/lib/NewThing.php'), $w);
$du = $deliveries['deliveries/' . $id . '-undo.json'] ?? [];
$ok('direct undo: the old bytes are logged as a delivery too, so the sync keeps them', ($du['files']['app/lib/TaskCall.php']['sha256'] ?? '') === hash('sha256', $live1), $du);
$ok('direct undo: said on the ticket', count($said) === 2 && str_contains($said[1][1]['body'], 'Undo of direct upload'));
$w = $try(fn () => DirectUpload::undo($pdo2, 1, $id)); $ok('direct undo: twice is refused', str_contains($w, 'undone already'), $w);
$w = $try(fn () => DirectUpload::undo($pdo2, 1, '../../etc')); $ok('direct undo: only a direct upload\'s id is taken', str_contains($w, 'isn\'t a direct upload'), $w);
$isFounder = false; $w = $try(fn () => DirectUpload::undo($pdo2, 1, $id)); $ok('direct undo: Founder only', str_contains($w, 'Only the Founder'), $w); $isFounder = true;
DirectUpload::$deliveryFn = fn () => ['ok' => false, 'error' => 'No GITHUB_DOCS_TOKEN'];
$w = $try(fn () => DirectUpload::apply($pdo2, 1, $mkzip(['app/lib/TaskCall.php' => "<?php // again\n", 'website/api/new2.php' => "<?php\n"]), 2171, 'the sync reverted a hand upload again', '123456'));
$ok('direct: a delivery that can\'t be logged puts every file back and says why', str_contains($w, 'Put back') && str_contains($w, 'No GITHUB_DOCS_TOKEN') && file_get_contents($tmp . '/site/app/lib/TaskCall.php') === $live1 && !is_file($tmp . '/site/website/api/new2.php'), $w);
$ep = (string) @file_get_contents($app . '/../website/api/direct-upload.php');
$ok('direct: R31/R24 wiring — the uploader target and the Founder-only endpoint exist, with no browser dialog in them', $ep !== '' && str_contains((string) file_get_contents($app . '/lib/upload-targets.php'), "Uploads::target('site_zip_direct'") && !preg_match('/\b(alert|confirm|prompt)\(/', $ep) && str_contains($ep, 'DirectUpload::needFounder()') && str_contains($ep, 'Response::requireCsrf()'));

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
