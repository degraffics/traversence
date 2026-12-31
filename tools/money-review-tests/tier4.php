<?php
// tools/money-review-tests/tier4.php: a release that touches a high-risk territory waits for its Tier 4 executive's review
// (decisions/0180 §3-§4; the CEO's ticket #188), recorded on its Work ticket as a session record, kind decision. On the
// dispatch bench (run tools/queue-dispatch-tests/dispatch.php first: database qd_test, root /tmp/qd-<pid>) with this build over it.
//   php tier4.php <bench root> <build folder>
declare(strict_types=1);
[$S, $build] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php tier4.php <bench root> <build>', ['bench root' => [$S, 'app'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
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
// the Bookkeeper documents money, never handles it (Jason, 2026-12-03, on #184)
$f = fn ($src) => ['app/lib/Bookkeeper.php' => [$src, null]];
$t('a Bookkeeper read is fine', Releases::bookkeeperWrites($f("<?php \$pdo->query('SELECT * FROM order_ledger');")) === '');
$t('its own bookkeeping entries are allowed (\"we should be able to write in the ledger\")', Releases::bookkeeperWrites($f("<?php \$pdo->exec('INSERT INTO money_review_items (a) VALUES (1)'); \$pdo->exec('INSERT INTO bookkeeper_ledger (amount, who, why) VALUES (1, 2, 3)'); \$pdo->exec('UPDATE money_review_items SET note = 1');")) === '');
$t('a write to order_ledger\'s operational rows fails its checks', str_contains(Releases::bookkeeperWrites($f("<?php \$pdo->exec('INSERT INTO order_ledger (a) VALUES (1)');")), 'changes order_ledger'));
$t('changing an order\'s payment state fails', str_contains(Releases::bookkeeperWrites($f("<?php \$pdo->exec('UPDATE orders SET paid = 1');")), 'changes orders'));
$t('a refund, a wallet or a subscription change fails', str_contains(Releases::bookkeeperWrites($f("<?php \$pdo->exec('INSERT INTO order_refund_requests (a) VALUES (1)'); \$pdo->exec('UPDATE wallet_cards SET b = 1'); \$pdo->exec('UPDATE subscriptions SET s = 1');")), 'wallet_cards'));
$t('deleting an entry fails (reversed, never deleted)', str_contains(Releases::bookkeeperWrites($f("<?php \$pdo->exec('DELETE FROM money_review_items WHERE id = 1');")), 'never deleted'));
$t('a call to QuickBooks or a payment provider fails', str_contains(Releases::bookkeeperWrites($f("<?php QuickBooksPay::charge(1);")), 'QuickBooksPay::charge') && Releases::bookkeeperWrites($f("<?php QuickBooksPay::env(); QuickBooksPay::connection(\$pdo);")) === '' && str_contains(Releases::bookkeeperWrites($f("<?php \$u = 'https://api.stripe.com/v1/refunds';")), 'payment provider'));
$live = rtrim($argv[3] ?? '', '/');   // the live mirror's sync-app: today's Bookkeeper passes its own guard
if ($live !== '' && is_file("$live/lib/Bookkeeper.php")) { $lf = []; foreach (['app/lib/Bookkeeper.php' => 'lib/Bookkeeper.php', 'app/admin/bookkeeper-console.php' => 'admin/bookkeeper-console.php'] as $k => $v) if (is_file("$live/$v")) $lf[$k] = [(string) file_get_contents("$live/$v"), null];
    $t('the live Bookkeeper passes its guard (its entries are documentation)', Releases::bookkeeperWrites($lf) === ''); }
$t('another file\'s write is not the Bookkeeper\'s guard', Releases::bookkeeperWrites(['app/lib/Orders.php' => ["<?php \$pdo->exec('UPDATE orders SET a = 1');", null]]) === '');
$t('the Bookkeeper\'s files are known', Releases::touchesBookkeeper(['app/admin/bookkeeper-console.php']) && !Releases::touchesBookkeeper(['app/lib/Orders.php']));
$rb = $rid + 10; $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $rb, (string) $tid]);
$w = Releases::tier4Gate($pdo, ['id' => $rb] + $r, 'bookkeeper');
$t('its calculations wait for the Accounting Manager\'s review, not the CFO', str_contains($w, 'Accounting Manager') && !str_contains($w, 'CFO'));
QueueDispatch::record($pdo, $tid, 'Accounting Manager (session_A)', 'decision', 'Review of release #' . $rb . ': pass. Totals match the ledger report.');
$t('the Accounting Manager\'s pass lets it go on', Releases::tier4Gate($pdo, ['id' => $rb] + $r, 'bookkeeper') === '');
// #374: a Tier 3-4 ticket's release with no territory still waits for its Tier 4 verdict; a FAIL withdraws it once
$t4 = GaugeTasks::add($pdo, 'area:issues', 'Tier 4 ticket, no territory', 'x', 'test', 'Jason', 7);
$pdo->prepare('UPDATE control_gauge_tasks SET tier = 4 WHERE id = ?')->execute([$t4]);
$rt = $rid + 20; $rr = ['id' => $rt] + $r;
$t('ticketTier reads the ticket\'s tier (0 with none)', Releases::ticketTier($pdo, $rr) === 0);
$pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['wqticket:' . $rt, (string) $t4]);
$t('ticketTier reads the ticket\'s tier', Releases::ticketTier($pdo, $rr) === 4);
require_once "$S/app/lib/TeamRoster.php";
$row = $pdo->query('SELECT * FROM control_gauge_tasks WHERE id = ' . (int) $t4)->fetch(PDO::FETCH_ASSOC);
$ex = TeamRoster::laneName($pdo, TeamRoster::lane($pdo, $row));
$t('no verdict: held, naming its lane\'s executive', str_starts_with(Releases::tier4Gate($pdo, $rr, 'ticket-tier'), 'Held:'));
QueueDispatch::record($pdo, $t4, 'Builder (session_X)', 'decision', 'Tier 4 review of release #' . $rt . ': pass. nope');
$t('wrong role\'s pass does not count', str_starts_with(Releases::tier4Gate($pdo, $rr, 'ticket-tier'), 'Held:'));
QueueDispatch::record($pdo, $t4, $ex . ' (session_E)', 'decision', 'Tier 4 review of release #' . $rt . ': pass. Prior Ruling Check: none.');
$t('its executive\'s pass publishes', Releases::tier4Gate($pdo, $rr, 'ticket-tier') === '');
QueueDispatch::record($pdo, $t4, $ex . ' (session_E)', 'decision', 'Tier 4 review of release #' . $rt . ': fail. Breaks totals.');
$w = Releases::tier4Gate($pdo, $rr, 'ticket-tier');
$t('a fail withdraws, with its words', str_starts_with($w, 'Withdrawn:') && str_contains($w, 'Breaks totals'));
$fl = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $fl->execute(['tier4withdrawn:' . $rt]);
$t('the withdrawal is flagged once', $fl->fetchColumn() === '1' && str_starts_with(Releases::tier4Gate($pdo, $rr, 'ticket-tier'), 'Withdrawn:'));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
