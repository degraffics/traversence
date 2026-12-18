<?php
// The release watch (ReleaseWatch, Work-queue #200 release 1; handoffs/session-jobs/plan-2026-12-03.md "Releases" 1, O1 and
// "Incidents"), against a fake GitHub (ReleaseWatch::$fake, cli with TV_TEST only). The plan's cases: a stuck release opens
// one ticket; a Live event dispatches once; no token → the ticket, never silence. And: the probe reads 422 as "may" and
// 403 as "may not"; a queued run covers the publish (one run at a time, R10); the byte check says "Live, byte-checked" when
// the sync's commit matches live, asks for one more sync on a mismatch, then opens a ticket with an incident; no sync in
// LATE_MINUTES opens a ticket with an incident; a release waiting on purpose isn't stuck; a self-withdrawn one is ticketed,
// a person's withdrawal isn't; staging does nothing.
// On the bench's MySQL or MariaDB (it makes the tables it needs; its rows use ids 9401+ and are removed first).
//   php tools/release-watch-tests/watch.php <app folder>
$app = rtrim($argv[1] ?? '', '/');
putenv('TV_TEST=1'); putenv('GITHUB_SYNC_TOKEN=test-token-not-real'); putenv('STAGING=0');
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Releases.php'; require_once $app . '/lib/ReleaseWatch.php';
require_once $app . '/lib/GaugeTasks.php'; require_once $app . '/lib/QueueDispatch.php';
require_once $app . '/lib/DocsRepo.php'; DocsRepo::$fake = fn ($m, $u, $j) => [404, '{}'];   // #708: no delivery record to mark here (mark.php tests that)
$pdo = Database::connection(); Releases::ensure($pdo); GaugeTasks::ensure($pdo); QueueDispatch::ensure($pdo);
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }

// clean slate
$pdo->exec("DELETE FROM site_releases WHERE id >= 9401 AND id < 9500");
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'sw:%' OR k LIKE 'ba:94%' OR k LIKE 'rv:94%' OR k LIKE 'brief:94%'");
$pdo->exec("DELETE FROM control_gauge_tasks WHERE gauge = 'area:releases'");

// the fake GitHub
$calls = []; $probeCode = 422; $dispatchCode = 204; $queued = []; $commits = []; $blobs = []; $runsSince = null;
ReleaseWatch::$fake = function ($m, $url, $json) use (&$calls, &$probeCode, &$dispatchCode, &$queued, &$commits, &$blobs, &$runsSince) {
    $calls[] = [$m, $url, $json];
    if ($m === 'POST' && str_contains($url, '/dispatches')) {
        if (str_starts_with((string) ($json['ref'] ?? ''), 'tv-probe-')) return [$probeCode, $probeCode === 422 ? '{"message":"No ref found for: tv-probe"}' : '{"message":"Resource not accessible by personal access token"}'];
        return [$dispatchCode, $dispatchCode === 204 ? '' : '{"message":"Resource not accessible by personal access token"}'];
    }
    if ($m === 'GET' && preg_match('#/runs\?status=(\w+)#', $url, $x)) return [200, json_encode(['workflow_runs' => array_values(array_filter($queued, fn ($r) => $r['status'] === $x[1]))])];
    if ($m === 'GET' && str_contains($url, '/runs?per_page=5&created=')) return [200, json_encode(['workflow_runs' => $runsSince ? [$runsSince] : []])];
    if ($m === 'GET' && str_contains($url, '/commits?')) return [200, json_encode($commits)];
    if ($m === 'GET' && preg_match('#/contents/(.+)\?ref=(\w+)#', $url, $x)) { $p = rawurldecode($x[1]); return isset($blobs[$x[2]][$p]) ? [200, json_encode(['sha' => $blobs[$x[2]][$p]])] : [404, '{"message":"Not Found"}']; }
    return [500, '{"message":"unexpected ' . $m . ' ' . $url . '"}'];
};
$dispatches = function () use (&$calls) { return count(array_filter($calls, fn ($c) => $c[0] === 'POST' && ($c[2]['ref'] ?? '') === 'main')); };
$now = time(); ReleaseWatch::$now = $now;

function mk(PDO $pdo, int $id, string $state, int $agoMin, array $files = [], array $log = [], ?int $liveAgoMin = null): array
{
    $log = $log ?: [['at' => gmdate('Y-m-d H:i:s'), 'by' => 0, 'msg' => 'Came from git: test-' . $id . '.zip']];
    $pdo->prepare("INSERT INTO site_releases (id, title, state, step, files, log, zip_name, created_at, updated_at, live_at) VALUES (?, ?, ?, 3, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP() - INTERVAL ? MINUTE, ?)")
        ->execute([$id, 'Test ' . $id, $state, json_encode($files), json_encode($log), 'test-' . $id . '.zip', $agoMin, $liveAgoMin === null ? null : gmdate('Y-m-d H:i:s', time() - $liveAgoMin * 60)]);
    // the session clock and MySQL's must agree for "minutes ago": both are UTC here
    return Releases::get($pdo, $id);
}
$tickets = function () use ($pdo) { return $pdo->query("SELECT id, what, owner, lane FROM control_gauge_tasks WHERE gauge = 'area:releases' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); };
$records = function (int $task) use ($pdo) { $st = $pdo->prepare('SELECT kind, body, rule FROM control_ticket_sessions WHERE task_id = ? ORDER BY id'); $st->execute([$task]); return $st->fetchAll(PDO::FETCH_ASSOC); };

// 1. O1: the probe
$p = ReleaseWatch::probe($pdo, true);
ok($p['may'] === true && $p['code'] === 422, 'the probe reads 422 (no such ref) as "the token may start the sync"');
$probeCode = 403; $p = ReleaseWatch::probe($pdo, true);
ok($p['may'] === false && str_contains($p['why'], 'Actions: read and write'), 'and 403 as "may not", naming what the key needs');
$probeCode = 422; ReleaseWatch::probe($pdo, true); $calls = [];
ReleaseWatch::probe($pdo); ok($calls === [], 'a "may" is kept (no probe again within ' . ReleaseWatch::PROBE_HOURS . ' hours)');

// 2. a Live event dispatches once
$r = mk($pdo, 9401, 'live', 0, [], [], 0); $calls = [];
$l = ReleaseWatch::onLive($pdo, $r);
ok($dispatches() === 1 && str_contains($l, 'asked GitHub for the 3-way sync'), 'a Live event asks GitHub for the sync: ' . $l);
$calls = []; $l2 = ReleaseWatch::onLive($pdo, $r);
ok($dispatches() === 0 && $l2 === '', 'the same release live again asks nothing more (once per release)');
$r2 = mk($pdo, 9402, 'live', 0, [], [], 0); $calls = [];
$l = ReleaseWatch::onLive($pdo, $r2);
ok($dispatches() === 0 && str_contains($l, 'covers it'), 'a second release in the same publish is covered by the request just made: ' . $l);

// 3. a queued run covers the publish (one run at a time, R10)
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'sw:asked'");
$queued = [['id' => 77, 'status' => 'queued', 'created_at' => gmdate('c', $now - 600)]];
$r3 = mk($pdo, 9403, 'live', 0, [], [], 0); $calls = [];
$l = ReleaseWatch::onLive($pdo, $r3);
ok($dispatches() === 0 && str_contains($l, 'run 77'), 'a run already waiting covers it, and nothing is asked (no pile-up): ' . $l);
$queued = [['id' => 78, 'status' => 'in_progress', 'created_at' => gmdate('c', $now - 600)]];
$r4 = mk($pdo, 9404, 'live', 0, [], [], 0); $calls = [];
$l = ReleaseWatch::onLive($pdo, $r4);
ok($dispatches() === 1, 'a run that started before the publish doesn\'t cover it: one is asked (it waits behind, by the concurrency group)');
$queued = [];

// 4. no token: the ticket, never silence
putenv('GITHUB_SYNC_TOKEN='); $pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$r5 = mk($pdo, 9405, 'live', 0, [], [], 0); $calls = [];
$l = ReleaseWatch::onLive($pdo, $r5);
$t = $tickets(); $mine = array_values(array_filter($t, fn ($x) => str_contains($x['what'], '#9405')));
ok($dispatches() === 0 && count($mine) === 1 && str_contains($l, 'Work queue'), 'no GITHUB_SYNC_TOKEN: nothing asked, a ticket for the session manager, and the record says so: ' . $l);
ok(($mine[0]['owner'] ?? '') === 'Session manager', 'the ticket is the session manager\'s');
putenv('GITHUB_SYNC_TOKEN=test-token-not-real');
$probeCode = 403; ReleaseWatch::probe($pdo, true); $pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')"); $r6 = mk($pdo, 9406, 'live', 0, [], [], 0); $calls = [];
$l = ReleaseWatch::onLive($pdo, $r6);
ok($dispatches() === 0 && str_contains($l, 'may not start'), 'a token that may not (403 on the probe): no dispatch, the ticket: ' . $l);
$probeCode = 422; $dispatchCode = 403; $pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$r7 = mk($pdo, 9407, 'live', 0, [], [], 0);
$l = ReleaseWatch::onLive($pdo, $r7);
ok(str_contains($l, 'couldn\'t start') && count(array_filter($tickets(), fn ($x) => str_contains($x['what'], '#9407'))) === 1, 'GitHub refusing the dispatch: the ticket, never silence: ' . $l);
ok(ReleaseWatch::get($pdo, 'probe')['may'] === true, 'and the key is probed again at once (here it still may: the probe and the dispatch differ only in the fake)');
$dispatchCode = 204;

// 5. the byte check
$root = sys_get_temp_dir() . '/rw-live-' . getmypid(); @mkdir($root . '/app/lib', 0777, true); @mkdir($root . '/website', 0777, true);
file_put_contents($root . '/app/lib/X.php', "<?php // x\n"); file_put_contents($root . '/website/y.php', "<?php // y\n");
$files = ['app/lib/X.php' => ['sha' => 'a'], 'website/y.php' => ['sha' => 'b'], 'app/migrations/2026_x.sql' => ['sha' => 'c'], 'website/.htaccess' => ['sha' => 'd']];
$pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$r8 = mk($pdo, 9408, 'live', 0, $files, [], 2); ReleaseWatch::onLive($pdo, $r8); $r8 = Releases::get($pdo, 9408);
$commits = [];
ok(ReleaseWatch::check($pdo, $r8, $root) === '', 'no sync commit yet, inside the hour: it waits, saying nothing');
$commits = [['sha' => 'aaa1111', 'commit' => ['message' => "Sync: 2026-12-03 16:00 UTC\n\nfiles"], 'html_url' => 'https://github.com/x/commit/aaa1111']];
$blobs['aaa1111'] = ['sync-app/lib/X.php' => ReleaseWatch::blob("<?php // x\n"), 'sync-storage/y.php' => ReleaseWatch::blob("<?php // y\n")];
$calls = []; $l = ReleaseWatch::check($pdo, $r8, $root);
$asked = array_map(fn ($c) => $c[1], array_filter($calls, fn ($c) => str_contains($c[1], '/contents/')));
ok(str_contains($l, 'Live, byte-checked: 2 files') && count($asked) === 2, 'the sync\'s commit matches live: "Live, byte-checked" (2 files; the migration and the dotfile aren\'t mirrored): ' . $l);
$log = Releases::get($pdo, 9408)['log']; ok(str_contains((string) end($log)['msg'], 'Live, byte-checked'), 'and the release\'s record says it');
$calls = []; ok(ReleaseWatch::check($pdo, Releases::get($pdo, 9408), $root) === '' && $calls === [], 'a checked release isn\'t read again');

$pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$r9 = mk($pdo, 9409, 'live', 0, $files, [], 5); ReleaseWatch::onLive($pdo, $r9); $r9 = Releases::get($pdo, 9409);
$blobs['aaa1111']['sync-storage/y.php'] = ReleaseWatch::blob("<?php // old y\n"); $pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$calls = []; $l = ReleaseWatch::check($pdo, $r9, $root);
ok(str_contains($l, 'differs from live (website/y.php)') && $dispatches() === 1, 'a mismatch asks for one more sync first (the system fixes first): ' . $l);
ok(count(array_filter($tickets(), fn ($x) => str_contains($x['what'], '#9409'))) === 0, 'and opens no ticket yet');
ok(ReleaseWatch::check($pdo, $r9, $root) === '', 'the same commit again, inside the hour: it waits for the sync it asked for');
$commits = array_merge([['sha' => 'bbb2222', 'commit' => ['message' => 'Sync: 2026-12-03 16:10 UTC'], 'html_url' => 'https://github.com/x/commit/bbb2222']], $commits);
$blobs['bbb2222'] = $blobs['aaa1111'];
$l = ReleaseWatch::check($pdo, $r9, $root);
$tk = array_values(array_filter($tickets(), fn ($x) => str_contains($x['what'], '#9409')));
ok(count($tk) === 1 && ($tk[0]['owner'] ?? '') === ReleaseWatch::OWNER && ($tk[0]['lane'] ?? '') === ReleaseWatch::LANE, 'still mismatched on the next sync: one ticket, for the Release & QA Engineering Lead (release-qa-lead; help plan G26: the owner GaugeTasks::add fills first counts as none)');
$rec = $records((int) ($tk[0]['id'] ?? 0));
ok(count($rec) === 1 && $rec[0]['kind'] === 'incident' && $rec[0]['rule'] === 'R10' && str_starts_with($rec[0]['body'], 'R10') && str_contains($rec[0]['body'], 'evidence: https://github.com/x/commit/bbb2222') && str_contains($rec[0]['body'], ' UTC · '), 'and an incident on it: rule, release, ticket, time, evidence, action: ' . mb_substr($rec[0]['body'] ?? '', 0, 160));
ReleaseWatch::check($pdo, $r9, $root);
ok(count($records((int) $tk[0]['id'])) === 1, 'a later tick records no second incident');

// 6. no sync within the hour: a ticket and an incident; a dropped dispatch asked again once first
$pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')"); $commits = [];
$r10 = mk($pdo, 9410, 'live', 0, $files, [], 10); ReleaseWatch::$now = $now - 600; ReleaseWatch::onLive($pdo, $r10); ReleaseWatch::$now = $now; $r10 = Releases::get($pdo, 9410);
$pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$calls = []; $l = ReleaseWatch::check($pdo, $r10, $root);
ok($dispatches() === 1 && str_contains($l, 'no sync run had started'), 'asked, and no run started after ' . ReleaseWatch::NOSTART_MINUTES . ' minutes: asked once more: ' . $l);
$calls = []; ReleaseWatch::$now = $now + 3600; $l = ReleaseWatch::check($pdo, $r10, $root);
$tk = array_values(array_filter($tickets(), fn ($x) => str_contains($x['what'], '#9410')));
ok($dispatches() === 0 && count($tk) === 1 && str_contains($tk[0]['what'], 'no 3-way sync'), 'no sync commit an hour after the publish: a ticket (and no third request): ' . $l);
$rec = $records((int) ($tk[0]['id'] ?? 0));
ok(count($rec) === 1 && str_starts_with($rec[0]['body'], 'R10 (the sync after each publish)'), 'with its incident');
ReleaseWatch::$now = $now;

// 7. stuck and withdrawn
$s1 = mk($pdo, 9411, 'staged', 25);
$s2 = mk($pdo, 9412, 'staged', 25); $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba:9412', json_encode(['phase' => 'before', 'asked_at' => time()])]);
$s3 = mk($pdo, 9413, 'approved', 5);
$s4 = mk($pdo, 9414, 'withdrawn', 1, [], [['msg' => 'Came from git: x.zip'], ['msg' => 'Withdrawn by itself: its checks on staging failed (php -l). Nothing on the live site changed']]);
$s5 = mk($pdo, 9415, 'withdrawn', 1, [], [['msg' => 'Came from git: y.zip'], ['msg' => 'Withdrawn before it went live.']]);
$s6 = mk($pdo, 9416, 'staged', 25, [], [['msg' => 'Uploaded by a person']]);
$out = ReleaseWatch::stuck($pdo);
$names = array_column($tickets(), 'what');
ok(count(array_filter($names, fn ($w) => str_contains($w, '#9411') && str_contains($w, 'stuck at On staging'))) === 1, 'a build from git on staging 25 minutes with nothing to explain it: one ticket');
ok(!array_filter($names, fn ($w) => str_contains($w, '#9412')), 'one whose before-and-after look is running isn\'t stuck');
ok(!array_filter($names, fn ($w) => str_contains($w, '#9413')), 'one that moved 5 minutes ago isn\'t stuck');
ok(count(array_filter($names, fn ($w) => str_contains($w, '#9414') && str_contains($w, 'withdrew itself'))) === 1, 'a release withdrawn by itself: one ticket to send its fixed build');
ok(!array_filter($names, fn ($w) => str_contains($w, '#9415')), 'a person\'s withdrawal: none');
ok(!array_filter($names, fn ($w) => str_contains($w, '#9416')), 'a person\'s own upload waiting: none (it waits for them)');
$before = count($tickets()); ReleaseWatch::stuck($pdo);
ok(count($tickets()) === $before, 'the next tick opens no second ticket for the same release and state');

// 8. tick: a Live event that didn't ask is caught; an old one is left as before the watch; staging does nothing
$pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$t1 = mk($pdo, 9417, 'live', 0, [], [], 3); $t2 = mk($pdo, 9418, 'live', 0, [], [], 300);
$calls = []; $out = ReleaseWatch::tick($pdo);
ok((bool) array_filter($out, fn ($l) => str_starts_with($l, 'Release #9417: Live:')) && ReleaseWatch::get($pdo, '9418')['state'] === 'before', 'tick: a Live release that never asked is asked now; one live 5 hours is left (before the watch)');
putenv('STAGING=1'); $calls = [];
ok(ReleaseWatch::tick($pdo) === [] && ReleaseWatch::onLive($pdo, mk($pdo, 9419, 'live', 0, [], [], 0)) === '' && $calls === [], 'staging: nothing asked, nothing read');
putenv('STAGING=0');

// 9. releases_tick keeps its every-minute pace while a sync waits to be byte-checked
require_once $app . '/lib/BeforeAfter.php';
$pdo->exec("UPDATE site_releases SET state = 'withdrawn' WHERE id >= 9401 AND id < 9500 AND id <> 9417");
ok(BeforeAfter::inFlight($pdo), 'a live release whose sync waits for its byte check keeps releases_tick in flight (every minute, R38)');

// 10. the cron script runs the watch on every run, before its early exit (release #403 went live at 16:07 UTC and the watch never
// ran: releases_tick.php exits "Nothing scheduled or stepping on." before Releases::tick)
$src = (string) file_get_contents($app . '/scripts/releases_tick.php');
$w = strpos($src, 'ReleaseWatch::tick('); $x = strpos($src, 'Nothing scheduled or stepping on');
ok($w !== false && $x !== false && $w < $x, 'releases_tick.php runs ReleaseWatch::tick before its early exit');
ok(!str_contains((string) file_get_contents($app . '/lib/Releases.php'), 'ReleaseWatch::tick('), 'and Releases::tick doesn\'t run it a second time');

// 11. G21b (#628, #42): the 41st live release of two days is still byte-checked (tick read the 40 oldest, checked or not, so from
// #483 none was); its byte check is recorded on the tickets it carries out (PmCommand::byteChecked reads the ticket, not the
// release log); a first mismatch found hours after the publish asks one more sync before any ticket
$pdo->exec("DELETE FROM site_releases WHERE id >= 9401 AND id < 9500");
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'sw:%' OR k LIKE 'wqticket:94%'");
for ($i = 9420; $i <= 9462; $i++) { mk($pdo, $i, 'live', 0, $files, [], 600 - ($i - 9420)); ReleaseWatch::get($pdo, (string) $i) ?? $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['sw:' . $i, json_encode(['state' => 'checked'])]); }
$r63 = mk($pdo, 9463, 'live', 0, $files, [], 30);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['sw:9463', json_encode(['state' => 'asked', 'since' => $now - 1800, 'asked_at' => $now - 1800, 'tries' => 1])]);
$own = GaugeTasks::add($pdo, 'area:releases', 'G21b test: the ticket naming test-9463.zip', 'test', 'test', 'test', 0);
$pdo->prepare('UPDATE control_gauge_tasks SET rel = ? WHERE id = ?')->execute(['test-9463.zip', $own]);
$named = GaugeTasks::add($pdo, 'area:releases', 'G21b test: release.json names this ticket', 'test', 'test', 'test', 0);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:9463', (string) $named]);
$commits = [['sha' => 'ccc3333', 'commit' => ['message' => 'Sync: 2026-12-10 20:30 UTC'], 'html_url' => 'https://github.com/x/commit/ccc3333']];
$blobs['ccc3333'] = ['sync-app/lib/X.php' => ReleaseWatch::blob("<?php // x\n"), 'sync-storage/y.php' => ReleaseWatch::blob("<?php // y\n")];
$out = ReleaseWatch::tick($pdo, $root);
ok(ReleaseWatch::get($pdo, '9463')['state'] === 'checked' && (bool) array_filter($out, fn ($l) => str_starts_with($l, 'Release #9463: Live, byte-checked')), '43 checked live releases of two days don\'t crowd out the 44th: it is byte-checked: ' . implode(' | ', $out));
require_once $app . '/lib/PmCommand.php';
$said = fn (int $t) => array_values(array_filter($records($t), fn ($x) => $x['kind'] === 'outcome' && str_contains($x['body'], 'Release #9463 (test-9463.zip) synced and byte-checked')));
ok(count($said($own)) === 1 && PmCommand::byteChecked($pdo, $own), 'the ticket whose release is its zip gets the byte check as an outcome, and PmCommand::byteChecked sees it');
ok(count($said($named)) === 1 && PmCommand::byteChecked($pdo, $named), 'and so does the ticket its release.json names');
$calls = []; ReleaseWatch::tick($pdo, $root);
ok(count($said($own)) === 1 && !array_filter($calls, fn ($c) => str_contains($c[1], '/contents/')), 'the next run reads nothing for a checked release and records nothing twice');
$r64 = mk($pdo, 9464, 'live', 0, $files, [], 300);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['sw:9464', json_encode(['state' => 'asked', 'since' => $now - 18000, 'asked_at' => $now - 18000, 'tries' => 1])]);
$blobs['ccc3333']['sync-storage/y.php'] = ReleaseWatch::blob("<?php // a later y\n"); $pdo->exec("DELETE FROM site_release_settings WHERE k IN ('sw:asked')");
$tb = count($tickets()); $calls = []; $l = ReleaseWatch::check($pdo, Releases::get($pdo, 9464), $root);
ok(str_contains($l, 'differs from live (website/y.php)') && $dispatches() === 1 && count($tickets()) === $tb, 'first compared 5 hours after it went live and mismatched: one more sync is asked, no ticket yet: ' . $l);
ok(ReleaseWatch::check($pdo, Releases::get($pdo, 9464), $root) === '' && count($tickets()) === $tb, 'and it waits an hour from the mismatch for that sync');
$blobs['ddd4444'] = ['sync-app/lib/X.php' => ReleaseWatch::blob("<?php // x\n"), 'sync-storage/y.php' => ReleaseWatch::blob("<?php // y\n")];
$commits = array_merge([['sha' => 'ddd4444', 'commit' => ['message' => 'Sync: 2026-12-10 20:40 UTC'], 'html_url' => 'https://github.com/x/commit/ddd4444']], $commits);
ok(str_contains(ReleaseWatch::check($pdo, Releases::get($pdo, 9464), $root), 'Live, byte-checked'), 'the next sync matches: byte-checked');
$pdo->prepare('DELETE FROM control_ticket_sessions WHERE task_id IN (?, ?)')->execute([$own, $named]);
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'wqticket:94%'");

// #2263 (R38): a Live event of a release that touches Scheduler's JOBS/AUTO or app/scripts/ calls Scheduler::sync(now), once; one touching neither doesn't
$syncCalls = []; ReleaseWatch::$syncFake = function ($p, $nowFlag) use (&$syncCalls) { $syncCalls[] = $nowFlag; };
ok(ReleaseWatch::touchesScheduler(['files' => ['app/scripts/x_tick.php' => []]]) && ReleaseWatch::touchesScheduler(['files' => ['app/lib/Scheduler.php' => []]]) && !ReleaseWatch::touchesScheduler(['files' => ['app/lib/Notify.php' => [], 'website/index.php' => [], 'app/scripts_notes.txt' => []]]) && !ReleaseWatch::touchesScheduler([]), 'sync: touchesScheduler is true for Scheduler.php and anything in app/scripts/, false for other files and for no files');
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'sw:asked'");
$rs = mk($pdo, 9490, 'live', 0, ['app/scripts/x_tick.php' => ['sha' => 'a']], [], 0); $syncCalls = [];
ReleaseWatch::onLive($pdo, $rs);
ok($syncCalls === [true], 'sync: a release with app/scripts/x_tick.php goes live: Scheduler::sync is called once, with now = true');
ReleaseWatch::onLive($pdo, $rs);
ok($syncCalls === [true], 'sync: the same release live again does not call it again (once per release)');
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'sw:asked'"); $syncCalls = [];
$rs2 = mk($pdo, 9491, 'live', 0, ['app/lib/Scheduler.php' => ['sha' => 'b']], [], 0); ReleaseWatch::onLive($pdo, $rs2);
ok($syncCalls === [true], 'sync: a release with Scheduler.php (JOBS, AUTO, NOT_ON_STAGING) calls it');
$syncCalls = []; $rs3 = mk($pdo, 9492, 'live', 0, ['app/lib/Notify.php' => ['sha' => 'c'], 'website/index.php' => ['sha' => 'd']], [], 0); ReleaseWatch::onLive($pdo, $rs3);
ok($syncCalls === [], 'sync: a release touching neither does not call it');
$syncCalls = []; putenv('STAGING=1'); $rs4 = mk($pdo, 9493, 'live', 0, ['app/scripts/y_tick.php' => ['sha' => 'e']], [], 0); ReleaseWatch::onLive($pdo, $rs4); putenv('STAGING=0');
ok($syncCalls === [], 'sync: on staging (safe mode, NOT_ON_STAGING) the Live event does not call it');
ReleaseWatch::$syncFake = function () { throw new RuntimeException('cPanel down'); };
$rs5 = mk($pdo, 9494, 'live', 0, ['app/scripts/z_tick.php' => ['sha' => 'f']], [], 0); $pdo->exec("DELETE FROM site_release_settings WHERE k = 'sw:asked'");
$l5 = ReleaseWatch::onLive($pdo, $rs5);
ok(str_starts_with($l5, 'Live:'), 'sync: a failing Scheduler::sync is logged and never stops the Live event: ' . $l5);
ReleaseWatch::$syncFake = null;

// help plan G27: the sync's ping (releases-pull.php) and releases_tick can run the watch at once: one at a time, the second does nothing
$other = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost'), (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'));
$other->query("SELECT GET_LOCK('tv_release_watch', 0)");
ok(ReleaseWatch::tick($pdo) === [], 'G27: another caller holding the watch: this tick does nothing');
$other->query("SELECT RELEASE_LOCK('tv_release_watch')");
ReleaseWatch::tick($pdo);
ok((int) $pdo->query("SELECT IS_FREE_LOCK('tv_release_watch')")->fetchColumn() === 1, 'G27: … and a tick gives its lock back');

// clean up
$pdo->exec("DELETE FROM site_releases WHERE id >= 9401 AND id < 9500");
$pdo->exec("DELETE FROM site_release_settings WHERE k LIKE 'sw:%' OR k LIKE 'ba:94%'");
echo "\n" . ($n - $fails) . '/' . $n . " passed\n";
exit($fails ? 1 : 0);
