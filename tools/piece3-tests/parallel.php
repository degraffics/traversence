<?php
// Releases in parallel (Jason, 2026-12-02; decisions/0179's note of that day, order 1), on a real MySQL or MariaDB and a live
// root of its own. Several releases are in the pipeline at once and publish in order: one built on another ("built_on" in
// release.json) waits for it, then takes the file that moved on live with it as its starting copy ("rebased"); any other move
// on live, or a built-on release that was withdrawn, refuses it loudly (its record, a Work queue ticket for the IT Manager),
// never silently (#351, #353, #355). Nothing here touches lv_main: it makes and drops its own database (lv_parallel).
// Run: php parallel.php <a copy of app/ in a folder of its own>   (it writes test files into that copy's lib/)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_dir($app . '/lib') || is_link($app) || str_contains((string) realpath($app), 'sync-app')) { fwrite(STDERR, "usage: php parallel.php <a copy of app/ in a folder of its own, never the mirror>\n"); exit(2); }
$h = getenv('DB_HOST') ?: 'localhost'; $u = getenv('DB_USERNAME') ?: 't'; $pw = getenv('DB_PASSWORD') ?: 't';
$root = new PDO("mysql:host=$h;charset=utf8mb4", $u, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS lv_parallel'); $root->exec('CREATE DATABASE lv_parallel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
putenv('DB_DATABASE=lv_parallel'); $_ENV['DB_DATABASE'] = 'lv_parallel'; putenv('STAGING=0'); putenv('TV_TEST=1');
require_once $app . '/lib/Database.php'; require_once $app . '/lib/DbUpdates.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'lv_parallel') { fwrite(STDERR, "not on lv_parallel: stopping before anything is written\n"); exit(2); }
$run = function (string $f) use ($pdo) { foreach (DbUpdates::statements((string) file_get_contents($f)) as $s) { $st = $pdo->query($s); if ($st) $st->closeCursor(); } };
$H = dirname(__DIR__, 2) . '/handoffs/';
$run(dirname(__DIR__) . '/team-tests/before-schema.sql');
foreach ([$H . 'task-scope/build/app/migrations/2026-11-24_task_scope.sql', $H . 'task-adrs/build/app/migrations/2026-11-24_task_adrs.sql', $H . 'piece2-build/team-tickets/build/app/migrations/2026-11-25_tickets.sql'] as $f) $run($f);
$pdo->exec("CREATE TABLE feature_switches (switch_key VARCHAR(60) PRIMARY KEY, state VARCHAR(10), share_pct INT DEFAULT 0, killed TINYINT DEFAULT 0, note VARCHAR(255), updated_by INT NULL, updated_at DATETIME)");
$pdo->exec("CREATE TABLE IF NOT EXISTS staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, email VARCHAR(190) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'active')");
require_once $app . '/lib/Staging.php'; require_once $app . '/lib/Switches.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/BeforeAfter.php'; require_once $app . '/lib/GaugeTasks.php';
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$auto = new ReflectionMethod(Releases::class, 'autoPublish'); $auto->setAccessible(true);
$made = [];
// a release as git's builds are: taken, on staging, its checks passed (the looks are pipeline.php's; this is what happens after)
$mk = function (string $name, array $files, array $on = []) use ($pdo, &$made) {
    $z = new ZipArchive(); $tmp = tempnam(sys_get_temp_dir(), 'par') . '.zip'; $z->open($tmp, ZipArchive::CREATE);
    $z->addFromString('release.json', json_encode(['title' => $name] + ($on ? ['built_on' => $on] : []))); foreach ($files as $p => $c) { $z->addFromString($p, $c); $made[$p] = 1; } $z->close();
    $id = (int) Releases::fromUpload($pdo, 0, $tmp, $name, '')['id']; @unlink($tmp);
    Releases::noteFromCheck($pdo, $id, 'Came from git: releases/inbox/' . $name . ' (git 0123456789).');
    if ($on) $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['on:' . $id, json_encode(array_map(fn ($x) => preg_replace('/\.zip$/', '', $x), $on))]);   // as fromGit keeps it
    $pdo->prepare("UPDATE site_releases SET state = 'staged', checks_ok = 1, checks = ? WHERE id = ?")->execute([json_encode(['ok' => true, 'items' => [['PHP files parse', true, '1 checked'], [BeforeAfter::ITEM, true, '12 views']], 'first_fail' => '']), $id]);
    return $id; };
$go = fn (int $id) => (string) $auto->invoke(null, $pdo, $id, 0, false);
$rel = fn (int $id) => Releases::get($pdo, $id);
$log = fn (int $id) => implode(' | ', array_column((array) $rel($id)['log'], 'msg'));
$live = fn (string $p) => is_file(dirname($app) . '/' . $p) ? (string) file_get_contents(dirname($app) . '/' . $p) : null;
$ticket = fn (int $id) => $pdo->query("SELECT * FROM control_gauge_tasks WHERE audit_key = 'rel-refused:$id'")->fetch(PDO::FETCH_ASSOC) ?: null;
$X = 'app/lib/ParTestX.php'; $Y = 'app/lib/ParTestY.php'; $Z = 'app/lib/ParTestZ.php';
$v = fn (string $s) => "<?php\n// parallel.php's test file: $s\n";

// 1. as before: one release alone, nothing moved
$a0 = $mk('par-alone.zip', [$Z => $v('alone')]);
$l = $go($a0);
$t('one release alone publishes as before', $rel($a0)['state'] === 'live' && $live($Z) === $v('alone') && str_contains($l, 'Published'), $l);

// 2. two in the pipeline at once, the second built on the first: in order, then rebased
$a = $mk('par-a.zip', [$X => $v('a')]);
$b = $mk('par-b.zip', [$X => $v('a+b')], ['par-a.zip']);
$t('built_on is read by zip name, with or without .zip', Releases::builtOn($pdo, $b) === ['par-a'] && Releases::builtOnStanding($pdo, $b)[0] === ['release #' . $a . ' (par-a)']);
$l = $go($b);
$t('the later one passes first: it waits for the one it is built on, unpublished, and says so on its record', $rel($b)['state'] === 'staged' && $live($X) === null && str_contains($l, 'waits for release #' . $a) && str_contains($log($b), 'It waits for release #' . $a . ' (par-a) to go live first'), $l);
$n = count($rel($b)['log']); $go($b); Releases::waiting($pdo);
$t('… said once, however often it is looked at', count($rel($b)['log']) === $n && $rel($b)['state'] === 'staged');
$l = $go($a);
$t('the first goes live, and the one that waited goes right after it, in the same step', $rel($a)['state'] === 'live' && $rel($b)['state'] === 'live' && $live($X) === $v('a+b') && str_contains($l, 'Release #' . $b), $l);
$t('… rebased: the file that moved on live with the first is its starting copy, said on its record', str_contains($log($b), 'Rebased on release #' . $a . ', which it is built on and which went live meanwhile: ' . $X), $log($b));
$t('… its rollback copy is the first release\'s file', (string) @file_get_contents(Releases::dir($b) . '/old/' . $X) === $v('a'));
$t('… nothing left waiting, no ticket', (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k LIKE 'waits:%'")->fetchColumn() === 0 && !$ticket($b) && !$ticket($a));

// 3. the first goes live some other way (a person's Publish): the 10-minute job publishes the one that waited
$c = $mk('par-c.zip', [$Y => $v('c')]);
$d = $mk('par-d.zip', [$Y => $v('c+d')], ['par-c']);
$go($d);
$pdo->prepare("UPDATE site_releases SET state = 'vetted' WHERE id = ?")->execute([$c]); $pub = new ReflectionMethod(Releases::class, 'publish'); $pub->setAccessible(true); $pub->invoke(null, $pdo, $rel($c), 0, '');   // Publish, after a person's look
$t('a person publishes the first: the later one still waits', $rel($c)['state'] === 'live' && $rel($d)['state'] === 'staged' && $live($Y) === $v('c'));
$out = Releases::tick($pdo);
$t('… the 10-minute job publishes it, rebased', $rel($d)['state'] === 'live' && $live($Y) === $v('c+d') && str_contains($log($d), 'Rebased on release #' . $c), $out);

// 4. a move on live it is NOT built on: refused loudly, nothing written over
$e = $mk('par-e.zip', [$X => $v('e, built on a+b')]);            // taken while X is a+b
$f = $mk('par-f.zip', [$X => $v('f, also built on a+b')]);      // another session's, taken at the same time: no built_on
$go($e);
$l = $go($f);
$t('two that change the same file, neither built on the other: the first goes live', $rel($e)['state'] === 'live' && $live($X) === $v('e, built on a+b'));
$t('… the second is refused: nothing written over', $rel($f)['state'] !== 'live' && $live($X) === $v('e, built on a+b') && str_contains($l, 'didn\'t go live') && str_contains($l, 'Changed on the live site since this release was built: ' . $X), $l);
$t('… loudly: on its record', str_contains($log($f), 'Passed on staging but didn\'t go live: Changed on the live site since this release was built: ' . $X), $log($f));
$tk = $ticket($f);
$t('… and a ticket for the IT Manager in the Work queue, once', $tk && $tk['ticket'] === 'audit' && str_contains($tk['what'], 'Release #' . $f . ' passed on staging but didn\'t go live') && str_contains($tk['why'], 'For the IT Manager') && mb_strlen($tk['why']) <= 400 && str_contains($l, 'Task #' . $tk['id']), $tk);
$n = count($rel($f)['log']); Releases::tick($pdo);
$t('… the job doesn\'t try it again or say it twice', count($rel($f)['log']) === $n && (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks WHERE audit_key = 'rel-refused:$f'")->fetchColumn() === 1);

// 5. built on a release that named another file's move: only the built-on release's very copy counts
$g = $mk('par-g.zip', [$Z => $v('g')]);
$hh = $mk('par-h.zip', [$Z => $v('g+h'), $X => $v('h on e')], ['par-g']);
$go($g);
file_put_contents(dirname($app) . '/' . $X, $v('someone else moved X'));   // an upload: not release g's
$l = $go($hh);
$t('built on one release, but another file moved some other way: refused, both files as they were', $rel($hh)['state'] !== 'live' && $live($Z) === $v('g') && $live($X) === $v('someone else moved X') && str_contains($l, $X) && !str_contains($l, $Z . ','), $l);

// 6. the one it is built on is withdrawn: refused loudly, never published on a copy that isn't live
$i = $mk('par-i.zip', [$Y => $v('i')]);
$j = $mk('par-j.zip', [$Y => $v('i+j')], ['par-i']);
$go($j);
$pdo->prepare("UPDATE site_releases SET state = 'withdrawn' WHERE id = ?")->execute([$i]);
$out = Releases::tick($pdo); $l = $go($j);
$t('the one it is built on was withdrawn: it stays unpublished', $rel($j)['state'] === 'staged' && $live($Y) === $v('c+d'));
$t('… refused loudly: its record and a ticket name the release that didn\'t go live', str_contains($log($j), 'Passed on staging but didn\'t go live: it is built on release #' . $i . ' (par-i), which didn\'t go live') && $ticket($j) && str_contains($l, 'Task #'), [$l, $log($j)]);
$t('… and it waits for nothing any more', (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k = 'waits:$j'")->fetchColumn() === 0);

// 7. built on a name the site never took (it went live before this site's records, or a typo): nothing to wait for
$k = $mk('par-k.zip', [$Z => $v('k on g')], ['never-seen']);
$l = $go($k);
$t('built on a zip the site never took: no wait, published on what is live', $rel($k)['state'] === 'live' && $live($Z) === $v('k on g'), $l);

foreach (array_keys($made) as $p) @unlink(dirname($app) . '/' . $p);
foreach ($pdo->query('SELECT id FROM site_releases')->fetchAll(PDO::FETCH_COLUMN) as $id) { $dd = Releases::dir((int) $id); if (is_dir($dd)) exec('rm -rf ' . escapeshellarg($dd)); }
$root->exec('DROP DATABASE IF EXISTS lv_parallel');
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
