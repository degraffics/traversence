<?php
// tools/order-tests/qb-probe.php <root>: QuickBooks' sandbox check (#2415; decisions/0173's note of 2026-12-25), run against a local stand-in for
// Intuit (qb-probe-standin.php, QB_TEST_API=http://127.0.0.1:<port>) on its own MariaDB database (it drops and remakes it). <root> holds app/.
// Database: DB_HOST (127.0.0.1), DB_USERNAME (tv), DB_PASSWORD (tv); the database is qbprobe_test.
// Shows: capture:false and a Request-Id in every hold; each item's result shape; refusals in production, in mock mode (QB_ENV=mock), at a host that
// isn't the sandbox's, without the sandbox keys, without the sandbox connection or its payments scope, and while QuickBooks is held; no call
// to api.intuit.com (every request reached the stand-in, and the QuickBooks log names no other host); one run per asking record (a second is
// refused and sends nothing); the mode put back after; no order, ledger or wallet table written; the job's Scheduler and Dispatcher entries.
// Why not QB_ENV=mock for the run: in mock mode QuickBooksPay never calls out (env() is 'mock'), so a payload can't be seen, and guardSandbox
// refuses it by design (tested below). The run is sandbox mode against the stand-in, which reaches nobody.
declare(strict_types=1);
$root = rtrim((string) ($argv[1] ?? ''), '/'); if (str_ends_with($root, '/app')) $root = substr($root, 0, -4);
if (!is_file($root . '/app/lib/QbProbe.php')) { fwrite(STDERR, "usage: php qb-probe.php <root>\n"); exit(2); }
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' - ' . mb_substr(is_string($got) ? $got : json_encode($got), 0, 400) : '') . "\n"; } };

// ---- the stand-in and the database ----------------------------------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/qbprobe-' . getmypid(); @mkdir($tmp);
$log = $tmp . '/requests.log'; $stateF = $tmp . '/state.json'; @unlink($log); @unlink($stateF); touch($log);
$port = 18000 + getmypid() % 1000;
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/qb-probe-standin.php'], [1 => ['file', $tmp . '/server.out', 'a'], 2 => ['file', $tmp . '/server.out', 'a']], $pipes, null, ['QBP_LOG' => $log, 'QBP_STATE' => $stateF]);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
register_shutdown_function(function () use ($proc) { proc_terminate($proc); });
$reqs = fn () => array_values(array_filter(array_map(fn ($l) => json_decode($l, true), file($log, FILE_IGNORE_NEW_LINES) ?: [])));

$host = getenv('DB_HOST') ?: '127.0.0.1'; $user = getenv('DB_USERNAME') ?: 'tv'; $pw = getenv('DB_PASSWORD') ?: 'tv';
$adm = new PDO("mysql:host=$host", $user, $pw, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$adm->exec('DROP DATABASE IF EXISTS qbprobe_test'); $adm->exec('CREATE DATABASE qbprobe_test');
foreach (['DB_HOST' => $host, 'DB_DATABASE' => 'qbprobe_test', 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pw, 'APP_SECRET' => 'qb-probe-test', 'QB_ENV' => '',
    'QB_SANDBOX_CLIENT_ID' => 'sandbox-id', 'QB_SANDBOX_CLIENT_SECRET' => 'sandbox-secret', 'QB_CLIENT_ID' => 'prod-id', 'QB_CLIENT_SECRET' => 'prod-secret',
    'QB_TEST_API' => 'http://127.0.0.1:' . $port] as $k => $v) putenv("$k=$v");
require_once $root . '/app/lib/Database.php';
require_once $root . '/app/lib/QbProbe.php';
require_once $root . '/app/lib/Scheduler.php';
$pdo = Database::connection();
$pdo->exec("CREATE TABLE qb_connection (id INT PRIMARY KEY, env VARCHAR(20) NOT NULL DEFAULT '', realm_id VARCHAR(255), access_token TEXT, refresh_token TEXT, access_until DATETIME, refresh_until DATETIME,
    connected_by INT NULL, company_name VARCHAR(255) NULL, item_id VARCHAR(40) NULL, scopes VARCHAR(255) NULL)");
$pdo->exec("CREATE TABLE qb_settings (name VARCHAR(40) PRIMARY KEY, value VARCHAR(255), updated_by INT NULL)");
$pdo->exec("CREATE TABLE service_issues (id INT AUTO_INCREMENT PRIMARY KEY, host VARCHAR(255), caller VARCHAR(20), state VARCHAR(10), kind VARCHAR(20), service VARCHAR(40) NULL, hold_until DATETIME NULL,
    probe_url VARCHAR(255) NULL, next_probe_at DATETIME NULL, probe_every_min INT NULL, probe_agent VARCHAR(20) NULL, first_at DATETIME NULL)");
$seal = Closure::bind(fn (string $s) => self::seal($s), null, QuickBooksPay::class);
$connect = function (string $scopes = 'com.intuit.quickbooks.accounting com.intuit.quickbooks.payment', string $refresh = '+90 days') use ($pdo, $seal) {
    $pdo->exec('DELETE FROM qb_connection');
    // row 1 production, row 2 the sandbox (QuickBooksPay::connId): the probe must only ever read row 2
    foreach ([[1, 'production', 'PROD-TOKEN'], [2, 'sandbox', 'SANDBOX-TOKEN']] as [$id, $env, $tok])
        $pdo->prepare('INSERT INTO qb_connection VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, NULL, ?)')->execute([$id, $env, '9130000000' . $id, $seal($tok), $seal('refresh-' . $tok),
            gmdate('Y-m-d H:i:s', time() + 3000), date('Y-m-d H:i:s', strtotime($refresh)), $env . ' company', $scopes]);
};
$connect();
$recs = [];
QbProbe::$recorder = function (PDO $p, int $ticket, string $session, string $kind, string $body, string $role) use (&$recs) { $recs[] = compact('ticket', 'session', 'kind', 'body', 'role'); return count($recs); };
$refuses = function (string $name, callable $f, string $words) use ($t, $reqs) {
    $n = count($reqs()); $msg = '';
    try { $f(); } catch (Throwable $e) { $msg = $e->getMessage(); }
    $t($name . ': refused ("' . $words . '"), nothing sent', $msg !== '' && stripos($msg, $words) !== false && count($reqs()) === $n, $msg);
    return $msg;
};
$guard = fn () => QuickBooksPay::withEnv('sandbox', fn () => QuickBooksPay::guardSandbox($pdo));

echo "Refusals (QuickBooksPay::guardSandbox)\n";
$refuses('production mode', fn () => QuickBooksPay::withEnv('production', fn () => QuickBooksPay::authorize($pdo, 1000, ['token' => 't'], 'x-prod')), 'production mode');
putenv('QB_ENV=mock'); $refuses('mock mode (QB_ENV=mock)', fn () => QuickBooksPay::withEnv('sandbox', fn () => QuickBooksPay::guardSandbox($pdo)), 'mock mode'); putenv('QB_ENV=');
putenv('QB_TEST_API=https://api.intuit.com'); $refuses('a host that isn\'t the sandbox\'s (api.intuit.com)', $guard, 'not sandbox.api.intuit.com'); putenv('QB_TEST_API=http://127.0.0.1:' . $port);
putenv('QB_SANDBOX_CLIENT_ID='); $m = $refuses('no QB_SANDBOX_CLIENT_ID (production\'s keys are there)', $guard, 'QB_SANDBOX_CLIENT_ID');
$t('  its next step is the card\'s Add its key, with the link (R21, R26)', str_contains($m, 'https://traversence.com/admin/config/register#svc-quickbooks'), $m);
putenv('QB_SANDBOX_CLIENT_ID=sandbox-id'); putenv('QB_SANDBOX_CLIENT_SECRET='); $refuses('no QB_SANDBOX_CLIENT_SECRET', $guard, 'QB_SANDBOX_CLIENT_SECRET'); putenv('QB_SANDBOX_CLIENT_SECRET=sandbox-secret');
$pdo->exec('DELETE FROM qb_connection WHERE id = 2'); $m = $refuses('no sandbox connection (production\'s row 1 is there)', $guard, 'isn\'t connected');
$t('  its next step is Back-Office → Payments, with the link', str_contains($m, 'https://traversence.com/admin/backoffice/payments'), $m);
$connect('com.intuit.quickbooks.accounting com.intuit.quickbooks.payment', '-1 day'); $refuses('a sandbox connection that needs reconnecting', $guard, 'needs reconnecting');
$connect('com.intuit.quickbooks.accounting'); $refuses('a sandbox connection without the payments scope', $guard, 'without QuickBooks Payments');
$connect();
$pdo->exec("INSERT INTO service_issues (host, caller, state, kind, first_at) VALUES ('sandbox.api.intuit.com', 'site', 'open', 'auth', UTC_TIMESTAMP())");
$refuses('QuickBooks held (ServiceHealth::allowed: an open issue on the sandbox host)', $guard, 'paused');
$pdo->exec('DELETE FROM service_issues');
$t('Automation::hostOff is asked too (quickbooks is NOT_PAUSABLE there, so it reads no pause: ServiceHealth carries the hold)', Automation::hostOff($pdo, 'sandbox.api.intuit.com') === null && str_contains((string) file_get_contents($root . '/app/lib/QuickBooksPay.php'), 'Automation::hostOff($pdo, self::SANDBOX_PAY_HOST)'));
$ok = true; try { $guard(); } catch (Throwable $e) { $ok = $e->getMessage(); }
$t('everything in place: guardSandbox passes', $ok === true, $ok);
$t('the mode is put back after withEnv (QuickBooksPay::forcedEnv null)', QuickBooksPay::forcedEnv() === null);
$oneRow = Closure::bind(function (bool $v) { self::$oneRow = $v; }, null, QuickBooksPay::class);
$oneRow(true); $refuses('the one-row fallback in use (row 1 would be read and refreshed)', $guard, 'production connection'); $oneRow(false);
$pdo->exec("UPDATE qb_connection SET env = 'production' WHERE id = 2"); $refuses('row 2 marked production', $guard, 'production connection'); $pdo->exec("UPDATE qb_connection SET env = 'sandbox' WHERE id = 2");

echo "The ask (QbProbe::onRecord, once per asking record)\n";
$t('a record without the words is no ask', QbProbe::onRecord($pdo, 2415, 500, 'decision', 'Planning Go', 'PM') === false && Dispatcher::standInAsked($pdo, QbProbe::JOB) === null);
$t('a result quoting the words is no ask', QbProbe::onRecord($pdo, 2415, 499, 'result', 'ran behaviour-check: quickbooks', 'x') === false);
$t('the probe\'s own record is no ask', QbProbe::onRecord($pdo, 2372, 498, 'question', 'behaviour-check: quickbooks', QbProbe::BY) === false);
$t('a quote mid-sentence is no ask (anchored)', QbProbe::onRecord($pdo, 2415, 497, 'question', 'Run the behaviour-check: quickbooks for #2372 please.', 'PM') === false);
$t('the words at the start of an answer, a start or an end record are no ask', !QbProbe::onRecord($pdo, 2415, 496, 'answer', 'behaviour-check: quickbooks', 'PM') && !QbProbe::onRecord($pdo, 2415, 495, 'start', 'behaviour-check: quickbooks', 'x') && !QbProbe::onRecord($pdo, 2415, 494, 'end', 'behaviour-check: quickbooks', 'x') && QbProbe::pending($pdo) === []);
$t('a question starting with the words and "for #2372" is kept, results to #2372', QbProbe::onRecord($pdo, 2415, 501, 'question', 'behaviour-check: quickbooks for #2372 (Planning, principle 11).', 'PM') === true
    && (QbProbe::pending($pdo)[0]['to'] ?? 0) === 2372 && (QbProbe::pending($pdo)[0]['record'] ?? 0) === 501, QbProbe::pending($pdo));
$t('the ask reuses Dispatcher::askStandIn: ask:qb_probe_tick set and the job woken (R38)', Dispatcher::standInAsked($pdo, QbProbe::JOB) !== null
    && $pdo->query("SELECT woken_at FROM " . Database::t('dispatch_state') . " WHERE job = 'qb_probe_tick'")->fetchColumn() !== null);
$t('asking again from the same record keeps one ask', QbProbe::onRecord($pdo, 2415, 501, 'question', 'behaviour-check: quickbooks for #2372', 'PM') === true && count(QbProbe::pending($pdo)) === 1);

echo "The run\n";
$before = count($reqs()); @unlink($root . '/app/storage/logs/quickbooks.log');
$line = QbProbe::run($pdo);
$sent = array_slice($reqs(), $before);
$t('run(): one ask taken, its line', is_string($line) && str_contains($line, 'Record 501') && str_contains($line, '#2372'), $line);
$t('the ask is answered (standInDone) and none waits', Dispatcher::standInAsked($pdo, QbProbe::JOB) === null && QbProbe::pending($pdo) === []);
$t('calls made to the stand-in (' . count($sent) . ')', count($sent) >= 25, count($sent));
$t('every request reached the local stand-in, none api.intuit.com', $sent && !array_filter($sent, fn ($r) => !str_starts_with((string) $r['host'], '127.0.0.1')));
$ql = (string) @file_get_contents($root . '/app/storage/logs/quickbooks.log');
$t('the QuickBooks log names only the stand-in, never api.intuit.com or production', $ql !== '' && !str_contains($ql, 'intuit.com') && !str_contains($ql, ' production '), mb_substr($ql, 0, 300));
$holds = array_values(array_filter($sent, fn ($r) => $r['m'] === 'POST' && preg_match('#/payments/charges$#', $r['path'])));
$t('every hold sent capture:false (' . count($holds) . ' holds)', count($holds) >= 9 && !array_filter($holds, fn ($r) => (json_decode($r['body'], true)['capture'] ?? null) !== false), array_column($holds, 'body'));
$t('no request carried capture:true', !array_filter($sent, fn ($r) => str_contains((string) $r['body'], '"capture":true')));
$t('every request carried a Request-Id and the bearer token', !array_filter($sent, fn ($r) => $r['rid'] === '' || !$r['auth']));
$t('each step has its own Request-Id, except step 5\'s deliberate resend of step 1\'s', count(array_unique(array_column($sent, 'rid'))) === count($sent) - 1 && count(array_keys(array_column($sent, 'rid'), 'qbp501-1')) === 2);
$t('holds on a card on file sent cardOnFile and no token', count(array_filter($holds, fn ($r) => isset(json_decode($r['body'], true)['cardOnFile']) && !isset(json_decode($r['body'], true)['token']))) === 2);
$t('the test card number went only to the tokens endpoint', !array_filter($sent, fn ($r) => str_contains((string) $r['body'], '4111111111111111') && !str_ends_with($r['path'], '/tokens')));
$t('the sandbox connection (row 2) is the one read: QuickBooksPay::withEnv(sandbox) connection is the sandbox company', QuickBooksPay::withEnv('sandbox', fn () => (string) (QuickBooksPay::connection($pdo)['company_name'] ?? '')) === 'sandbox company');
$e = QbProbe::runOf($pdo, 501);
$t('the run is kept as its own entry (qbprobe:run:501), state done', ($e['state'] ?? '') === 'done' && ($e['to'] ?? 0) === 2372, $e['state'] ?? $e);
$items = $e['items'] ?? [];
$shape = ['step', 'what', 'expected', 'code', 'status', 'id', 'intuit_tid', 'error', 'body', 'verdict'];
$t('each item has its shape: ' . implode(', ', $shape), $items && !array_filter($items, fn ($i) => array_diff($shape, array_keys($i))));
$steps = array_column($items, 'step');
foreach (['1', '2a', '2b', '3', '4a', '4b', '4c', '5a', '5b', '5v', '5w', 'a0', 'a1', 'a2', 'a3', 'a4', 'b1', 'b2', 'b3', 'b4', 'c1', 'c2', 'c3', 'c1v', 'c2v', 'c3v'] as $s) if (!in_array($s, $steps, true)) $t('step ' . $s . ' ran', false, $steps);
$t('steps 1-5, (a), (b) and (c) all ran (' . count($items) . ' items with the tokens)', count(array_intersect(['1', '2a', '2b', '3', '4a', '4b', '4c', '5a', '5b', '5v', '5w', 'a0', 'a1', 'a2', 'a3', 'a4', 'b1', 'b2', 'b3', 'b4', 'c1', 'c2', 'c3', 'c1v', 'c2v', 'c3v'], $steps)) === 26);
$by = []; foreach ($items as $i) $by[$i['step']] = $i;
$main = array_values(array_filter($recs, fn ($r) => $r['ticket'] === 2372));
$t('step 1: HTTP code, status AUTHORIZED, intuit_tid recorded', ($by['1']['status'] ?? '') === 'AUTHORIZED' && $by['1']['code'] === 201 && str_starts_with($by['1']['intuit_tid'], 'standin-'));
$t('step 3: the further capture refused with a business 4xx after 2a was captured: as expected, Intuit\'s error kept', ($by['3']['code'] ?? 0) === 400 && str_contains($by['3']['error'], 'PMT-4000') && $by['3']['verdict'] === QbProbe::AS_EXPECTED && $by['2a']['verdict'] === QbProbe::AS_EXPECTED);
$t('step 4c: read back VOIDED (neither AUTHORIZED nor CAPTURED): as expected', ($by['4c']['status'] ?? '') === 'VOIDED' && $by['4c']['verdict'] === QbProbe::AS_EXPECTED);
$t('step 2b, the voids and the reads read "measured", never "as expected"', !array_filter(['2b', '4b', '5b', '5v', 'a4', 'b4', 'c1v', 'c2v', 'c3v'], fn ($k) => ($by[$k]['verdict'] ?? '') !== QbProbe::MEASURED));
$t('the card Intuit held is recorded (the first of SANDBOX_TEST_CARDS here)', ($by['card']['body'] ?? '') === '••' . substr(QuickBooksPay::SANDBOX_TEST_CARDS[0], -4) && str_contains($main[0]['body'] ?? '', 'test card Intuit held: ••1111'));
$t('step 5a: the resent Request-Id gave the first hold back', ($by['5a']['id'] ?? '') === ($by['1']['id'] ?? '-') && $by['5a']['verdict'] === QbProbe::AS_EXPECTED);
$t('step 5v: a void tried after the partial capture, sent by step 1\'s Request-Id, reads "measured"', ($by['5v']['verdict'] ?? '') === QbProbe::MEASURED && (bool) array_filter($sent, fn ($r) => str_ends_with((string) $r['path'], '/txn-requests/qbp501-1/void')), $by['5v'] ?? null);
$t('step 5w: the read-back after it judges the capture (the stand-in voids it, so "NOT as expected": a cancelled capture is flagged)', ($by['5w']['status'] ?? '') === 'VOIDED' && ($by['5w']['verdict'] ?? '') === QbProbe::NOT_EXPECTED, $by['5w'] ?? null);
$t('no step NOT as expected or inconclusive against the stand-in, but 5w (what a void after a partial capture does is what the sandbox tells us; the stand-in voids it)', !array_filter($items, fn ($i) => $i['step'] !== '5w' && !in_array($i['verdict'], [QbProbe::AS_EXPECTED, QbProbe::MEASURED], true)), array_values(array_filter($items, fn ($i) => $i['step'] !== '5w' && !in_array($i['verdict'], [QbProbe::AS_EXPECTED, QbProbe::MEASURED], true))));
$docs = $e['docs'] ?? [];
$t('items 6 and 7 recorded "from Intuit docs, not observed", with URLs', count($docs) === 2 && !array_filter($docs, fn ($d) => $d['source'] !== 'from Intuit docs, not observed' || !$d['urls']));
$main = array_values(array_filter($recs, fn ($r) => $r['ticket'] === 2372));
$t('the result posted once to #2372 as a result record, by the probe', count($main) === 1 && $main[0]['kind'] === 'result' && $main[0]['session'] === QbProbe::BY);
$b = $main[0]['body'] ?? '';
$t('the record names each step with HTTP, status and intuit_tid', substr_count($b, 'intuit_tid ') >= 24 && str_contains($b, 'HTTP 400') && str_contains($b, 'from Intuit docs, not observed'));
$t('secrets redacted: no card number, token value or bearer in the record or the entry', !preg_match('/4111111111111111|tok\d+x{8}|SANDBOX-TOKEN|Bearer [^\[]/', $b . json_encode($e)), $b);
$t('the asking ticket #2415 gets one line pointing to #2372', count(array_filter($recs, fn ($r) => $r['ticket'] === 2415 && str_contains($r['body'], 'results are on #2372'))) === 1);
$t('the record fits a ticket record (8,000 characters)', mb_strlen($b) <= 8000, mb_strlen($b));
$t('the mode is put back after the run', QuickBooksPay::forcedEnv() === null);
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$t('no order, ledger or wallet table written', !preg_grep('/^(orders|order_ledger|wallet|wallets|qb_payments)$/', $tables), $tables);

echo "Once per asking record\n";
$n = count($reqs()); $recs = [];
$t('the same record asking again is not kept (it had its run)', QbProbe::onRecord($pdo, 2415, 501, 'question', 'behaviour-check: quickbooks for #2372', 'PM') === false && QbProbe::pending($pdo) === []);
$l2 = QbProbe::runOne($pdo, 501, 2415, 2372);
$t('a second run on the same ask is refused, says so on the ticket, and sends nothing', str_starts_with($l2, 'Not run') && count($reqs()) === $n && str_contains($recs[0]['body'] ?? '', 'already ran'), $l2);
$t('the first run\'s entry is unchanged (never overwritten)', (QbProbe::runOf($pdo, 501)['state'] ?? '') === 'done' && count(QbProbe::runOf($pdo, 501)['items'] ?? []) === count($items));
$t('with nothing asked, run() does nothing (QUIET: no run line)', QbProbe::run($pdo) === null && count($reqs()) === $n);

echo "A second ask, a second run in a row (record 43648: the card an earlier run kept)\n";
$recs = []; QbProbe::onRecord($pdo, 2415, 591, 'decision', 'behaviour-check: quickbooks for #2372', 'PM');
$l4 = QbProbe::run($pdo); $e4 = QbProbe::runOf($pdo, 591); $by4 = array_column($e4['items'] ?? [], null, 'step');
$t('the second run is done, not stopped at a0', ($e4['state'] ?? '') === 'done' && !str_contains((string) ($e4['stopped'] ?? ''), 'a0'), $e4['stopped'] ?? $l4);
$t('  a0: Intuit\'s 409 PMT-4009 names the kept card, judged as expected', ($by4['a0']['code'] ?? 0) === 409 && str_contains($by4['a0']['error'] ?? '', 'PMT-4009') && ($by4['a0']['verdict'] ?? '') === QbProbe::AS_EXPECTED, $by4['a0'] ?? null);
$t('  the hold on the card on file uses that card, and steps a, b and c all ran', ($by4['a1']['verdict'] ?? '') === QbProbe::AS_EXPECTED && isset($by4['b4'], $by4['c3v']), array_keys($by4));
$t('existingCard: only a 409 PMT-4009 with a card id gives one', QbProbe::existingCard([409, ['errors' => [['code' => 'PMT-4009', 'message' => 'Card already exists.', 'detail' => 'Existing Card id is 1011469697.']]]]) === '1011469697'
    && QbProbe::existingCard([409, ['errors' => [['code' => 'PMT-4000', 'message' => 'Existing Card id is 1011469697.']]]]) === '' && QbProbe::existingCard([201, ['id' => 'X']]) === '');
$n = count($reqs());

echo "A run refused before any call\n";
putenv('QB_SANDBOX_CLIENT_SECRET='); $recs = [];
QbProbe::onRecord($pdo, 2415, 502, 'decision', 'behaviour-check: quickbooks', 'CFO');
$l3 = QbProbe::run($pdo);
$e3 = QbProbe::runOf($pdo, 502);
$t('without the sandbox secret: the run is refused, its entry says why, nothing sent', ($e3['state'] ?? '') === 'refused' && str_contains((string) $e3['refused'], 'QB_SANDBOX_CLIENT_SECRET') && count($reqs()) === $n, $l3);
$t('  its result goes to the asking ticket (no "for #"), with the way forward', ($recs[0]['ticket'] ?? 0) === 2415 && str_contains($recs[0]['body'] ?? '', 'Refused before any call') && str_contains($recs[0]['body'], 'Add its key'), $recs);
putenv('QB_SANDBOX_CLIENT_SECRET=sandbox-secret');
putenv('QB_ENV=mock'); $recs = [];
QbProbe::onRecord($pdo, 2415, 503, 'question', 'behaviour-check: quickbooks', 'PM');
QbProbe::run($pdo); putenv('QB_ENV=');
$t('in mock mode (QB_ENV=mock) the run is refused, nothing sent', (QbProbe::runOf($pdo, 503)['state'] ?? '') === 'refused' && count($reqs()) === $n);

echo "Both test cards, stopping early, a stuck run, the lock\n";
$setState = function (array $x) use ($stateF) { $st = json_decode((string) @file_get_contents($stateF), true) ?: []; file_put_contents($stateF, json_encode(array_merge($st, $x))); };
$setState(['decline_card' => QuickBooksPay::SANDBOX_TEST_CARDS[0]]); $recs = []; $n = count($reqs());
QbProbe::onRecord($pdo, 2415, 504, 'decision', 'behaviour-check: quickbooks', 'CTO'); QbProbe::run($pdo);
$e4 = QbProbe::runOf($pdo, 504); $s4 = array_column($e4['items'] ?? [], 'verdict', 'step');
$by4 = []; foreach ($e4['items'] ?? [] as $i) $by4[$i['step']][] = $i;
$t('the first card declined: the second is tried and recorded as the one Intuit held', ($e4['state'] ?? '') === 'done' && ($by4['card'][0]['body'] ?? '') === '••' . substr(QuickBooksPay::SANDBOX_TEST_CARDS[1], -4) && count($by4['1'] ?? []) === 2 && $by4['1'][0]['verdict'] === QbProbe::NOT_EXPECTED, $e4['state'] ?? $e4);
$t('  the record names the card held (••4113)', str_contains($recs[0]['body'] ?? '', 'test card Intuit held: ••4113'));
$setState(['decline_card' => '', 'fail_tokens' => true]); $recs = []; $n = count($reqs());
QbProbe::onRecord($pdo, 2415, 505, 'decision', 'behaviour-check: quickbooks', 'CTO'); QbProbe::run($pdo);
$e5 = QbProbe::runOf($pdo, 505);
$t('tokens refused: the run stops at step 1 after trying each card, no hold sent, said on the ticket', ($e5['state'] ?? '') === 'stopped' && str_contains((string) $e5['stopped'], 'step 1') && count($reqs()) - $n === count(QuickBooksPay::SANDBOX_TEST_CARDS) && str_contains($recs[0]['body'] ?? '', 'Stopped early'), [$e5['state'] ?? '', count($reqs()) - $n]);
$setState(['fail_tokens' => false]);
$t('a failed hold stops the run too (step 4a and the other holds stop it; source)', substr_count((string) file_get_contents($root . '/app/lib/QbProbe.php'), "if (!\$last()) return 'step") >= 9);
$pdo->prepare('INSERT INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['qbprobe:run:506', json_encode(['record' => 506, 'ticket' => 2415, 'to' => 2372, 'started' => 'then', 'started_at' => time() - 3600, 'state' => 'running'])]);
$pdo->prepare('INSERT INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['qbprobe:run:507', json_encode(['record' => 507, 'ticket' => 2415, 'to' => 2372, 'started' => 'now', 'started_at' => time() - 30, 'state' => 'running'])]);
$recs = []; $sl = QbProbe::stuck($pdo);
$t('a run left running past STUCK_AFTER is marked stuck and said on its ticket once; a fresh one is left alone', count($sl) === 1 && (QbProbe::runOf($pdo, 506)['state'] ?? '') === 'stuck' && (QbProbe::runOf($pdo, 507)['state'] ?? '') === 'running' && str_contains($recs[0]['body'] ?? '', 'never finished') && QbProbe::stuck($pdo) === [], $sl);
$t('the stuck report is read every tick by the job script', str_contains((string) file_get_contents($root . '/app/scripts/qb_probe_tick.php'), 'QbProbe::stuck($pdo)'));
$src = (string) file_get_contents($root . '/app/lib/QbProbe.php');
$t('the waiting asks are read and written under GET_LOCK in onRecord and run', substr_count($src, 'self::locked($pdo, function') === 2 && str_contains($src, "GET_LOCK('"));
$t('run() writes the run key before it takes the ask off the list', strpos($src, '$claimed = self::claim(') < strpos($src, 'array_shift($asks);'));
$other = new PDO('mysql:host=' . $host . ';dbname=qbprobe_test', $user, $pw); $other->query("SELECT GET_LOCK('tv_qbprobe_asks', 0)");
$m = ''; try { QbProbe::onRecord($pdo, 2415, 508, 'question', 'behaviour-check: quickbooks', 'PM'); } catch (Throwable $e) { $m = $e->getMessage(); }
$t('while another holds the lock, an ask waits (refused, not lost or doubled)', str_contains($m, 'locked'), $m);
$other->query("SELECT RELEASE_LOCK('tv_qbprobe_asks')"); $other = null;
$sh = QbProbe::shape([400, ['errors' => [['code' => 'PMT-1', 'message' => 'Bad token tokABCDEFGH12 for card 4111111111111111']]], '', 't']);
$t('the error field is redacted too (token, card number)', !str_contains($sh['error'], 'tokABCDEFGH12') && !str_contains($sh['error'], '4111111111111111') && str_contains($sh['error'], 'PMT-1'), $sh['error']);

echo "The job, the registry and the hook\n";
$j = QbProbe::JOB;
$t('qb_probe_tick in Scheduler::JOBS, AUTO, OUTSIDE, QUIET and NOT_ON_STAGING', isset(Scheduler::JOBS[$j]) && in_array($j, Scheduler::AUTO, true) && isset(Scheduler::OUTSIDE[$j]) && in_array($j, Scheduler::QUIET, true) && in_array($j, Scheduler::NOT_ON_STAGING, true));
$t('an outside job (R38): its service, limit and pacing named; not in EVENTS', Scheduler::kind($j) === 'outside' && count(array_filter(Scheduler::OUTSIDE[$j], fn ($x) => trim($x) !== '')) === 3 && !isset(Scheduler::EVENTS[$j]));
$t('Dispatcher::CLASS_OF routine (so wake() starts it)', (Dispatcher::CLASS_OF[$j] ?? '') === 'routine');
$t('its script exists and stops on staging and when nothing is asked', is_file($root . '/app/scripts/qb_probe_tick.php') && str_contains((string) file_get_contents($root . '/app/scripts/qb_probe_tick.php'), 'if (Staging::here()) exit;'));
$defs = require $root . '/app/lib/service-defs.php';
$q = $defs['quickbooks'];
$t('service-defs quickbooks: behaviour_checks with its checks, not the probe key', count($q['behaviour_checks']['checks'] ?? []) === 10 && !isset($q['probe']));
$t('service-defs quickbooks: keys QB_SANDBOX_CLIENT_ID and QB_SANDBOX_CLIENT_SECRET, one-use "(…)" so the card\'s stage is unchanged', array_column($q['keys'] ?? [], 0) === ['QB_SANDBOX_CLIENT_ID', 'QB_SANDBOX_CLIENT_SECRET'] && !array_filter($q['keys'], fn ($k) => !str_contains($k[1], '(')));
$qd = (string) file_get_contents($root . '/app/lib/QueueDispatch.php');
$t('QueueDispatch::record hands a record naming the words to QbProbe::onRecord', str_contains($qd, 'QbProbe::onRecord($pdo, $id, $rid, $kind, $body, $session)'));
$qp = (string) file_get_contents($root . '/app/lib/QuickBooksPay.php');
$t('payCall is a wrapper of payCallRaw (one HTTP path: httpRetry, http, StagingGate::hold)', str_contains($qp, '= self::payCallRaw($pdo, $method, $path, $body, $requestId);') && substr_count($qp, 'curl_init(') === 1);
$t('only QbProbe calls the sandbox methods (probe-only until #2372\'s 0098 change)', (function () use ($root) {
    $files = [];
    foreach (['app', 'website'] as $top) { if (!is_dir($root . '/' . $top)) continue; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $top, FilesystemIterator::SKIP_DOTS)) as $fi) if ($fi->getExtension() === 'php') $files[] = $fi->getPathname(); }
    if (count($files) < 50 || !preg_grep('#/app/ui/#', $files) || !preg_grep('#/app/admin/#', $files)) return false;   // the scan reached app/ui and app/admin
    foreach ($files as $f) {
        if (in_array(basename($f), ['QbProbe.php', 'QuickBooksPay.php'], true)) continue;
        if (preg_match('/QuickBooksPay::(guardSandbox|sandboxToken|authorize|capture|void|chargeById|sandboxSaveCard)\(/', (string) file_get_contents($f))) return false;
    }
    return true;
})());
echo "The hook end to end (QueueDispatch::record)\n";
if (is_dir($root . '/app/admin')) {
    require_once $root . '/app/lib/GaugeTasks.php'; require_once $root . '/app/lib/QueueDispatch.php';
    QbProbe::$recorder = null;
    $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');   // the hook section stands on its own (CTO 21666)
    $pdo->exec("DELETE FROM site_release_settings WHERE k = 'qbprobe:ask'");
    ob_start(); $tid = 0; try { $tid = (int) GaugeTasks::add($pdo, 'area:records', 'Hook probe', 'a test', 'qb-probe', 'test', 0, '', 'work'); } catch (Throwable $e) { echo $e->getMessage(); } ob_end_clean();
    $askN = fn () => count(QbProbe::pending($pdo));
    $rec = function (string $kind, string $body) use ($pdo, &$tid) { ob_start(); $err = ''; try { QueueDispatch::record($pdo, $tid, 'some session', $kind, $body, 'PM'); } catch (Throwable $e) { $err = $e->getMessage(); } ob_end_clean(); return $err; };
    $t('a ticket to record on (GaugeTasks::add)', $tid > 0);
    foreach ([['decision', 'Build gate review: the ask is a record naming behaviour-check: quickbooks for #2372; reviewed.', 'a quote mid-sentence in a decision'],
              ['start', 'behaviour-check: quickbooks (the words at the start of a start record)', 'a start record'],
              ['answer', 'behaviour-check: quickbooks', 'an answer'],
              ['question', 'Mentions behaviour-check: stripe only.', 'another service\'s words']] as [$k, $b, $what]) {
        $before = $askN(); $err = $rec($k, $b);
        $t('record(): ' . $what . ' queues no run', $askN() === $before, $err);
    }
    $before = $askN(); $err = $rec('question', 'behaviour-check: quickbooks for #2372');
    $p = QbProbe::pending($pdo);
    $t('record(): a question starting with the ask words queues one run, results to #2372, and asks the job', $askN() === $before + 1 && (end($p)['to'] ?? 0) === 2372 && (end($p)['ticket'] ?? 0) === $tid && Dispatcher::standInAsked($pdo, QbProbe::JOB) !== null, $err ?: $p);
    $before = $askN(); $err = $rec('decision', 'Behaviour-Check: QuickBooks, as Release & QA asked');
    $t('record(): a decision starting with the ask words (any case) queues one run', $askN() === $before + 1, $err);
} else $t('the hook end to end needs app/admin in <root>', false);

$adm->exec('DROP DATABASE IF EXISTS qbprobe_test');
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
