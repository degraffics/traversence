<?php
// tools/money-review-tests/tier4.php: a release that touches a high-risk territory waits for its Tier 4 executive's review
// (decisions/0180 §3-§4; the CEO's ticket #188), recorded on its Work ticket as a session record, kind decision. On the
// dispatch bench (run tools/queue-dispatch-tests/dispatch.php first: database qd_test, root /tmp/qd-<pid>) with this build over it.
//   php tier4.php <bench root> <build folder>
declare(strict_types=1);
[$S, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
if (!is_file("$S/app/lib/QueueDispatch.php") || !is_file("$build/app/lib/Releases.php")) { fwrite(STDERR, "usage: php tier4.php <bench root> <build>\n"); exit(2); }
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require "$S/app/lib/Database.php"; require "$S/app/lib/Releases.php"; require "$S/app/lib/QueueDispatch.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$pdo = Database::connection(); Releases::ensure($pdo); QueueDispatch::ensureRecords($pdo);
$tid = GaugeTasks::add($pdo, 'area:issues', 'Bookkeeper totals fix', 'money view', 'test', 'Jason', 7);
$rid = random_int(100000, 999999); $r = ['id' => $rid, 'zip_name' => 'x.zip', 'title' => 'x'];
$t('no Work ticket on the release: held, saying to name one', str_contains(Releases::tier4Gate($pdo, $r, 'money'), 'names no Work ticket'));
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $rid, (string) $tid]);
$w = Releases::tier4Gate($pdo, $r, 'money');
$t('no review yet: Held, naming the CFO, the ticket and exactly how to record it', str_starts_with($w, 'Held:') && str_contains($w, 'CFO') && str_contains($w, 'ticket #' . $tid) && str_contains($w, 'queue.py record ' . $tid . ' decision'));
QueueDispatch::record($pdo, $tid, 'Builder (session_X)', 'decision', 'Tier 4 review of release #' . $rid . ': pass. Looks fine.');
$t('a pass from someone not the executive doesn\'t count', str_starts_with(Releases::tier4Gate($pdo, $r, 'money'), 'Held:'));
QueueDispatch::record($pdo, $tid, 'CFO (session_F)', 'decision', 'Tier 4 review of release #' . $rid . ': hold. Totals must match QuickBooks first.');
$w = Releases::tier4Gate($pdo, $r, 'money');
$t('the CFO\'s hold: held with the CFO\'s words', str_starts_with($w, 'Held by the CFO') && str_contains($w, 'match QuickBooks'));
QueueDispatch::record($pdo, $tid, 'CFO (session_F)', 'decision', 'Tier 4 review of release #' . $rid . ': pass. Prior Ruling Check: 0178, 0180 §4.1 (no money moves).');
$t('the CFO\'s pass: it goes on to publish on its checks', Releases::tier4Gate($pdo, $r, 'money') === '');
$t('a review for another release doesn\'t count', str_starts_with(Releases::tier4Gate($pdo, ['id' => $rid + 1] + $r, 'money'), 'it touches') || str_contains(Releases::tier4Gate($pdo, ['id' => $rid + 1] + $r, 'money'), 'names no Work ticket'));
$t('data and privacy go to the CIO; public addresses to the CTO; mission to the CMO', Releases::TIER4_EXEC['data'] === 'CIO' && Releases::TIER4_EXEC['privacy'] === 'CIO' && Releases::TIER4_EXEC['address'] === 'CTO' && Releases::TIER4_EXEC['mission'] === 'CMO');
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . ($rid + 2), (string) $tid]);
QueueDispatch::record($pdo, $tid, 'CIO (session_I)', 'decision', 'Tier 4 review of release #' . ($rid + 2) . ': ruling. It reshapes members\' data beyond settled rules.');
$src = (string) file_get_contents("$S/app/lib/Releases.php");
$t('a ruling opens the Founder\'s Decision Brief (briefFor), never a straight Tier 5 for every territory', str_contains($src, "if (\$rv['verdict'] === 'ruling') { self::briefFor(") && !str_contains($src, "if (\$t3 !== '') { self::briefFor("));
$t('git releases remember their Work ticket (wqticket)', str_contains($src, "'wqticket:' . \$id"));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
