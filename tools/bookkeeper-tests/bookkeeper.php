<?php
// tools/bookkeeper-tests/bookkeeper.php: the standalone Bookkeeper (Work-queue #184) on a real MariaDB, with the live app
// (lib, admin, ui) and this build's files over it. No connector is configured (no QuickBooks keys, no provider feed).
//   php bookkeeper.php <live sync-app> <this build's folder> [<out folder for the rendered page>]
//   (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; it makes database bk_test)
// The migration runs twice and changes no rows; spend by month and company from crawl_costs and ai_jobs; money in as the
// Money reports bridge counted it; flags: a provider's figure against our count (the ~$9.60 drawdown as an unattributed
// item), spend no card claims, calls with no cost; statuses need a note and keep who, when and history, in the action log
// too; nothing in order_ledger, ai_jobs, crawl_costs or the register is changed; a role outside Finance is refused; the
// page renders in order (standalone line, this month's spend, money in and out, flags).
declare(strict_types=1);
[$app, $build, $outDir] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/'), rtrim($argv[3] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php bookkeeper.php <live sync-app> <build root>', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/Orders.php") || !is_file("$build/app/lib/Bookkeeper.php")) { fwrite(STDERR, "usage: php bookkeeper.php <live sync-app> <build folder> [out]\n"); exit(2); }
$S = sys_get_temp_dir() . '/bk-' . getmypid(); @mkdir("$S/app/storage", 0775, true);
foreach (['lib', 'admin', 'ui', 'data'] as $d) if (is_dir("$app/$d")) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS bk_test'); $root->exec('CREATE DATABASE bk_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=bk_test'); putenv('QB_ENV=production');
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// the tables it reads, as live has them (the columns it uses)
$m0 = date('Y-m'); $m1 = date('Y-m', strtotime(date('Y-m-01') . ' -1 month')); $d0 = date('Y-m-01 10:00:00'); $d1 = $m1 . '-15 10:00:00';
foreach ([
    "CREATE TABLE crawl_costs (id INT AUTO_INCREMENT PRIMARY KEY, at DATETIME, service VARCHAR(40), wf VARCHAR(8), task VARCHAR(40), units INT, usd_micros BIGINT, ok TINYINT, run_id INT NULL, note VARCHAR(255))",
    "CREATE TABLE ai_jobs (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40), ref_id INT NULL, provider VARCHAR(20) DEFAULT '', model VARCHAR(60) DEFAULT '', status VARCHAR(12) DEFAULT 'done', attempts INT DEFAULT 1, result TEXT NULL, error TEXT NULL, tokens_in INT DEFAULT 0, tokens_out INT DEFAULT 0, cost_micros BIGINT DEFAULT 0, charged_to VARCHAR(40) DEFAULT '', created_by INT NULL, created_at DATETIME, started_at DATETIME NULL, done_at DATETIME NULL)",
    "CREATE TABLE crawl_service_calls (id INT AUTO_INCREMENT PRIMARY KEY, run_id INT, at DATETIME, task VARCHAR(40), host VARCHAR(190), service VARCHAR(40), calls INT, fails INT, last_error VARCHAR(255) NULL)",
    "CREATE TABLE control_ledger (id INT AUTO_INCREMENT PRIMARY KEY, at DATETIME, endpoint VARCHAR(80), method VARCHAR(8), code INT, ms INT, run_id INT NULL, n_sent INT DEFAULT 0, n_received INT DEFAULT 0, n_stored INT DEFAULT 0, n_updated INT DEFAULT 0, n_review INT DEFAULT 0, n_refused INT DEFAULT 0, reasons TEXT NULL, records INT DEFAULT 0)",
    "CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, status VARCHAR(20), total_cents INT DEFAULT 0, tax_cents INT DEFAULT 0, paid_at DATETIME NULL, qb_env VARCHAR(12) DEFAULT 'production', user_id INT NULL, bill_email VARCHAR(200) DEFAULT '')",
    "CREATE TABLE order_ledger (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, kind VARCHAR(24), amount_cents INT, method VARCHAR(20) DEFAULT '', qb_ref VARCHAR(64) DEFAULT '', note VARCHAR(255) DEFAULT '', actor_user_id INT NULL, request_key VARCHAR(80) NULL, created_at DATETIME)",
    "CREATE TABLE audit_log (id INT AUTO_INCREMENT PRIMARY KEY, actor_user INT NULL, actor_staff INT NULL, listing_id INT NULL, route VARCHAR(20), action VARCHAR(64), detail VARCHAR(500), at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
    "CREATE TABLE users (id INT PRIMARY KEY, display_name VARCHAR(80))",
] as $q) $pdo->exec($q);
$pdo->exec("INSERT INTO users VALUES (7, 'Avery Ledger')");
// this month: Claude $12.40 (ai_jobs), Places $3.20 (crawl ledger), a run's spend under a name no card claims $0.75; Tavily called with no cost
$pdo->exec("INSERT INTO ai_jobs (kind, provider, cost_micros, created_at) VALUES ('place_about', 'anthropic', 7400000, '$d0'), ('ticket_pm', 'anthropic', 5000000, '$d0'), ('guide_research', 'tavily', 400000, '$d1')");
$pdo->exec("INSERT INTO crawl_costs (at, service, wf, task, units, usd_micros, ok) VALUES ('$d0', 'google_places', 'W1', 'places', 100, 3200000, 1), ('$d0', 'mystery_api', 'W3', 'x', 5, 750000, 1), ('$d1', 'google_places', 'W1', 'places', 50, 1600000, 1)");
$pdo->exec("INSERT INTO crawl_service_calls (run_id, at, task, host, service, calls, fails) VALUES (1, '$d0', 'search', 'api.tavily.com', 'tavily', 40, 2), (1, '$d0', 'places', 'places.googleapis.com', 'google', 100, 0)");
$pdo->exec("INSERT INTO control_ledger (at, endpoint, method, code, ms, n_stored, n_updated, n_review, n_refused) VALUES ('$d0', 'crawl/ingest', 'POST', 200, 50, 12, 3, 2, 1), ('$d0', 'crawl/ingest', 'POST', 500, 50, 0, 0, 0, 0)");
$pdo->exec("INSERT INTO orders (id, status, total_cents, tax_cents, paid_at, qb_env) VALUES (1, 'paid', 10800, 800, '$d0', 'production'), (2, 'paid', 5000, 0, '$d0', 'sandbox'), (3, 'part_refunded', 2000, 0, '$d1', 'production')");
$pdo->exec("INSERT INTO order_ledger (order_id, kind, amount_cents, qb_ref, created_at) VALUES (1, 'charge', 10800, '', '$d0'), (2, 'charge', 5000, '', '$d0'), (3, 'charge', 2000, 'QB-9', '$d1'), (3, 'refund', 500, 'QB-10', '$d1')");
$snap = fn () => md5(json_encode([$pdo->query('SELECT * FROM order_ledger ORDER BY id')->fetchAll(), $pdo->query('SELECT * FROM ai_jobs ORDER BY id')->fetchAll(), $pdo->query('SELECT * FROM crawl_costs ORDER BY id')->fetchAll(), $pdo->query('SELECT * FROM orders ORDER BY id')->fetchAll()]));
$before = $snap();

// 1. the migration: twice, no error, creates only
$sql = (string) file_get_contents("$build/app/migrations/2026-12-03_bookkeeper.sql");
foreach ([1, 2] as $run) { $e = ''; try { foreach (array_filter(array_map('trim', explode(";\n", preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q); } catch (Throwable $x) { $e = $x->getMessage(); } $t("the migration runs (run $run)" . ($e ? ": $e" : ''), $e === ''); }
$t('the migration changes no rows (no UPDATE, DELETE, DROP, ALTER … MODIFY)', !preg_match('/\b(UPDATE|DELETE|DROP|TRUNCATE|MODIFY|RENAME)\b/i', preg_replace('/^--.*$/m', '', $sql)));
require_once "$S/app/lib/Bookkeeper.php";
Bookkeeper::ensure($pdo);
$t('ensure() agrees with the migration', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'bk_test' AND TABLE_NAME IN ('money_review_items', 'money_review_log')")->fetchColumn() === 2);
require_once "$S/app/lib/staging-tables.php";
$st = new ReflectionClass('StagingTables'); $money = $st->getConstant('MONEY');
$t('staging-tables names both tables as money (never carried)', in_array('money_review_items', $money, true) && in_array('money_review_log', $money, true));

// 2. standalone, and the months
$con = Bookkeeper::connectors($pdo);
$t('with no QuickBooks connection it is standalone', $con['standalone'] === true && $con['quickbooks'] === false);
$ms = Bookkeeper::months(); $t('six months, newest first', count($ms) === 6 && $ms[0] === $m0 && $ms[1] === $m1);

// 3. money out by month and company
$sp = Bookkeeper::spendByMonth($pdo, $ms);
$t('this month: Claude $12.40 from ai_jobs', abs(($sp['spend'][$m0]['anthropic'] ?? 0) - 12.40) < 0.001);
$t('this month: Google Places $3.20 under the google card', abs(($sp['spend'][$m0]['google'] ?? 0) - 3.20) < 0.001);
$t('last month: Tavily page reads in ai_jobs count for Tavily ($0.40)', abs(($sp['spend'][$m1]['tavily'] ?? 0) - 0.40) < 0.001);
$t('spend no card claims is kept under its own name and marked', abs(($sp['unmapped'][$m0]['mystery_api'] ?? 0) - 0.75) < 0.001);

// 4. money in, as the bridge counted it
$k = Bookkeeper::period($pdo, $m0 . '-01 00:00:00', date('Y-m-01 00:00:00', strtotime($m0 . '-01 +1 month')));
$t('money in this month leaves the sandbox order out ($108.00 paid, $8.00 tax)', $k['charge']['c'] === 10800 && $k['charge']['n'] === 1 && $k['tax'] === 800 && $k['net'] === 10800);
$k1 = Bookkeeper::period($pdo, $m1 . '-01 00:00:00', $m0 . '-01 00:00:00');
$t('last month kept $15.00 after a $5.00 refund', $k1['net'] === 1500 && $k1['refund']['c'] === 500);

// 5. flags, found and never fixed
$flags = Bookkeeper::flags($pdo, $ms, $sp, ['rows' => [], 'total' => 16.35, 'revenue' => 100.0, 'covered' => true, 'community' => null, 'register' => false]);
$t('spend no card claims is flagged', isset($flags["unmapped:mystery_api:$m0"]));
$t('Tavily calls with no Tavily cost this month are flagged', isset($flags["nocost:tavily:$m0"]) && !isset($flags["nocost:google:$m0"]));
$t('no provider figure yet: no gap flag', !array_filter(array_keys($flags), fn ($x) => str_starts_with($x, 'gap:')));
$t('standalone: payments with no QuickBooks reference are not flagged', !array_filter(array_keys($flags), fn ($x) => str_starts_with($x, 'unmatched-qb:')));
$uncov = Bookkeeper::flags($pdo, $ms, $sp, ['rows' => [], 'total' => 50.0, 'revenue' => 10.0, 'covered' => false, 'community' => null, 'register' => false]);
$t('spend past revenue is flagged (R36)', isset($uncov["uncovered:$m0"]) && abs($uncov["uncovered:$m0"]['usd'] - 40.0) < 0.001);
$over = Bookkeeper::flags($pdo, $ms, $sp, ['rows' => ['anthropic' => ['usd' => 45.0, 'caps' => [['what' => 'Claude (AI)', 'used' => 45.0, 'cap' => 40.0, 'pct' => 112, 'unit' => 'dollars', 'money' => true]], 'source' => '']], 'total' => 45.0, 'revenue' => 100.0, 'covered' => true, 'community' => null, 'register' => true]);
$t('spend past a dollar cap is flagged ($5.00 over)', isset($over["overcap:anthropic:$m0"]) && abs($over["overcap:anthropic:$m0"]['usd'] - 5.0) < 0.001);

// 6. a person's entries: the provider's figure (the ~$9.60 drawdown) and a note
$t('an entry needs a signed-in person', str_contains($throws(fn () => Bookkeeper::addEntry($pdo, 'provider', 'anthropic', $m0, '22.00', '', 0, '')), 'Sign in'));
$t('a provider figure needs its service, month and amount', str_contains($throws(fn () => Bookkeeper::addEntry($pdo, 'provider', 'anthropic', '', '22.00', '', 7, 'Avery Ledger')), 'service, its month'));
$t('an amount that isn\'t dollars is refused', str_contains($throws(fn () => Bookkeeper::addEntry($pdo, 'provider', 'anthropic', $m0, 'ten', '', 7, 'Avery Ledger')), 'dollars'));
$msg = Bookkeeper::addEntry($pdo, 'provider', 'anthropic', $m0, '$22.00', 'Anthropic console: credit drawn this month', 7, 'Avery Ledger', 'America/Phoenix');
$t('the provider figure is saved with a word back', str_contains($msg, 'Saved'));
$flags = Bookkeeper::flags($pdo, $ms, $sp, ['rows' => [], 'total' => 16.35, 'revenue' => 100.0, 'covered' => true, 'community' => null, 'register' => false]);
$g = $flags["gap:anthropic:$m0"] ?? null;
$t('the ~$9.60 drawdown shows as a flagged, unattributed item', $g !== null && abs($g['usd'] - 9.60) < 0.001 && str_contains($g['what'], 'Unattributed: $9.60'));
$items = Bookkeeper::items($pdo, $flags);
$t('a new flag needs a look', ($items["gap:anthropic:$m0"]['status'] ?? '') === 'open');
$t('our count is left as it was (no adjustment)', abs((Bookkeeper::spendByMonth($pdo, [$m0])['spend'][$m0]['anthropic'] ?? 0) - 12.40) < 0.001);
Bookkeeper::addEntry($pdo, 'provider', 'anthropic', $m0, '12.40', 'Corrected: the console figure was last month\'s', 7, 'Avery Ledger', 'America/Phoenix');
$t('a second figure for the same month replaces the first; the flag clears when they agree', !isset(Bookkeeper::flags($pdo, $ms, $sp, ['rows' => [], 'total' => 0, 'revenue' => 0, 'covered' => true, 'community' => null, 'register' => false])["gap:anthropic:$m0"]));
$t('the replaced figure is in its history', (bool) array_filter(Bookkeeper::history($pdo, "provider:anthropic:$m0"), fn ($x) => $x['what'] === 'figure' && $x['before_v'] === '$22.00' && $x['after_v'] === '$12.40'));
Bookkeeper::addEntry($pdo, 'provider', 'anthropic', $m0, '22.00', 'Anthropic console, rechecked', 7, 'Avery Ledger', 'America/Phoenix');
$flags = Bookkeeper::flags($pdo, $ms, $sp, ['rows' => [], 'total' => 16.35, 'revenue' => 100.0, 'covered' => true, 'community' => null, 'register' => false]);
$t('a note needs words', str_contains($throws(fn () => Bookkeeper::addEntry($pdo, 'note', '', '', '', ' ', 7, 'Avery Ledger')), 'Write the note'));
Bookkeeper::addEntry($pdo, 'note', 'google', $m0, '', 'Places price checked against the November bill', 7, 'Avery Ledger', 'America/Phoenix');
$t('a note is kept with who and when', (bool) array_filter(Bookkeeper::entries($pdo, 'note'), fn ($x) => $x['who'] === 'Avery Ledger' && $x['tz'] === 'America/Phoenix' && $x['at'] !== ''));

// 7. a flag's status: a note to explain or accept, attribution, history, the action log
$key = "gap:anthropic:$m0";
$t('Explained needs a note', str_contains($throws(fn () => Bookkeeper::setStatus($pdo, $key, 'explained', '', 7, 'Avery Ledger', '', $flags)), 'Say why'));
$t('an unknown status is refused', str_contains($throws(fn () => Bookkeeper::setStatus($pdo, $key, 'fixed', 'x', 7, 'Avery Ledger', '', $flags)), 'Choose one of'));
$t('a flag that isn\'t raised can\'t be set', str_contains($throws(fn () => Bookkeeper::setStatus($pdo, 'gap:tavily:1999-01', 'accepted', 'x', 7, 'Avery Ledger', '', $flags)), 'isn\'t raised'));
$t('a flag can\'t be withdrawn (only an entry)', str_contains($throws(fn () => Bookkeeper::setStatus($pdo, $key, 'withdrawn', 'x', 7, 'Avery Ledger', '', $flags)), 'Only an entry'));
$msg = Bookkeeper::setStatus($pdo, $key, 'explained', 'Batch API jobs drew on the same credit', 7, 'Avery Ledger', 'America/Phoenix', $flags);
$it = Bookkeeper::items($pdo, $flags)[$key];
$t('the status shows who set it, when and the note', $it['status'] === 'explained' && $it['who'] === 'Avery Ledger' && $it['at'] !== '' && $it['note'] === 'Batch API jobs drew on the same credit' && str_contains($msg, 'Explained'));
$h = Bookkeeper::history($pdo, $key);
$t('its history has the change, before and after', count($h) === 1 && $h[0]['before_v'] === 'Needs a look' && $h[0]['after_v'] === 'Explained');
$t('the action log has it too', (int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'backoffice.money.review' AND detail LIKE 'gap:anthropic:%' AND actor_user = 7")->fetchColumn() === 1);
Bookkeeper::setStatus($pdo, $key, 'open', '', 7, 'Avery Ledger', '', $flags);
$t('the way back: set it back to Needs a look, the note kept', Bookkeeper::items($pdo, $flags)[$key]['status'] === 'open' && count(Bookkeeper::history($pdo, $key)) === 2);
$nk = (string) Bookkeeper::entries($pdo, 'note')[0]['item_key'];
Bookkeeper::setStatus($pdo, $nk, 'withdrawn', '', 7, 'Avery Ledger', '', $flags);
$t('an entry is withdrawn, never deleted', Bookkeeper::review($pdo, $nk)['status'] === 'withdrawn' && (int) $pdo->query('SELECT COUNT(*) FROM money_review_items')->fetchColumn() >= 3);

// 8. nothing it reads was changed
$t('order_ledger, orders, ai_jobs and crawl_costs are exactly as they were', $snap() === $before);

// 9. who: a role outside Finance is refused; Finance and the Founder pass
require_once "$S/app/admin/Access.php";
$who = function (?array $staff) { $r = new ReflectionClass('Access'); foreach (['staff' => $staff, 'loaded' => true, 'failed' => false, 'rules' => null] as $p => $v) { $q = $r->getProperty($p); $q->setAccessible(true); $q->setValue(null, $v); } };
$who(['id' => 3, 'level' => 'manager', 'department' => 'svc', 'status' => 'active', 'name' => 'Sam Service']);
[$c1, $w1] = Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1]);
$t('a Service manager is refused, with the reason', !$c1 && str_contains($w1, 'Finance'));
$who(['id' => 4, 'level' => 'staff', 'department' => 'fin', 'status' => 'active', 'name' => 'Fin Staff']);
$t('Finance staff see it but can\'t change it', Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1])[0] && !Access::can(Bookkeeper::REVIEW[0], Bookkeeper::REVIEW[1])[0]);
$who(['id' => 5, 'level' => 'manager', 'department' => 'fin', 'status' => 'active', 'name' => 'Avery Ledger']);
$t('a Finance manager (the Accounting Manager\'s lane) sees and reviews', Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1])[0] && Access::can(Bookkeeper::REVIEW[0], Bookkeeper::REVIEW[1])[0]);
$who(['id' => 1, 'level' => 'founder', 'department' => '', 'status' => 'active', 'name' => 'Founder']);
$t('the Founder sees and reviews', Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1])[0] && Access::can(Bookkeeper::REVIEW[0], Bookkeeper::REVIEW[1])[0]);

// 10. the page, rendered: refused for Service; in order for the Founder; a press answers where it was pressed
require_once "$S/app/admin/widgets.php";
if (!function_exists('tv_admin_fold')) { function tv_admin_fold(string $title, string $status, string $tone, string $actions, string $body, bool $open): string { return '<div class="ak-fold"><b>' . tv_w_e($title) . '</b><small class="' . $tone . '">' . tv_w_e($status) . '</small><div' . ($open ? '' : ' hidden') . '>' . $body . '</div></div>'; } }
if (!class_exists('Auth', false)) { class Auth { public static function currentUserId(): ?int { return 7; } } }
require_once "$S/app/admin/bookkeeper-console.php";
$who(['id' => 3, 'level' => 'manager', 'department' => 'svc', 'status' => 'active', 'name' => 'Sam Service']);
$deny = tv_admin_mod_money($pdo);
$t('the page refuses a Service manager, says why and who to ask (no dead end)', str_contains($deny, 'Finance') && str_contains($deny, 'Permissions') && !str_contains($deny, 'Unattributed'));
$who(['id' => 1, 'level' => 'founder', 'department' => '', 'status' => 'active', 'name' => 'Avery Ledger']);
$_SESSION['csrf_token'] = 'tok';
$page = tv_admin_mod_money($pdo);
$p = fn (string $s) => strpos($page, $s);
$t('the standalone line comes first', $p('Standalone:') !== false && $p('Standalone:') < $p('This month\'s spend by service'));
$t('then this month\'s spend, then money in and out, then the flags', $p('This month\'s spend by service') < $p('Money in and out by month') && $p('Money in and out by month') < $p('id="bk-flags"'));
$t('the ~$9.60 drawdown is on the page, flagged', str_contains($page, 'Unattributed: $9.60'));
$t('the bridge\'s figures are kept (this month and last: sales, tax, refunds, credits, disputes, kept)', str_contains($page, 'of it tax') && str_contains($page, 'given') && str_contains($page, 'card dispute') && str_contains($page, 'kept, after refunds and disputes'));
$t('the control ledger\'s counts are there', str_contains($page, 'The control ledger') && str_contains($page, 'To Review'));
$t('every state line is kept (data-tv-keep: no × drawn over the page, #392\'s withdrawal)', substr_count($page, 'data-tv-status=') === substr_count($page, 'data-tv-keep data-tv-status='));
$t('no browser dialogs, every time labelled', !preg_match('/\b(alert|confirm|prompt)\(/', $page) && substr_count($page, 'data-tv-time') >= 3);
$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = ['csrf' => 'tok', 'bk_do' => 'status', 'key' => $key, 'status' => 'accepted', 'note' => 'Accepted: the batch spend is the API credit\'s', 'tz' => 'America/Phoenix'];
$page2 = tv_admin_mod_money($pdo);
$t('Save its status answers on the page, and the item shows it', str_contains($page2, 'data-tv-flash="ok"') && str_contains($page2, 'Accepted as it is') && Bookkeeper::review($pdo, $key)['status'] === 'accepted');
$_POST = ['csrf' => 'stale', 'bk_do' => 'status', 'key' => $key, 'status' => 'open', 'note' => ''];
$t('an expired page is refused, nothing changed', str_contains(tv_admin_mod_money($pdo), 'expired') && Bookkeeper::review($pdo, $key)['status'] === 'accepted');
$who(['id' => 4, 'level' => 'staff', 'department' => 'fin', 'status' => 'active', 'name' => 'Fin Staff']);
$_POST = ['csrf' => 'tok', 'bk_do' => 'status', 'key' => $key, 'status' => 'open', 'note' => ''];
$page3 = tv_admin_mod_money($pdo);
$t('Finance staff: the buttons are greyed with the reason, and a post is refused', str_contains($page3, 'disabled title="Needs a Manager') && Bookkeeper::review($pdo, $key)['status'] === 'accepted');
$_SERVER['REQUEST_METHOD'] = 'GET'; $_POST = [];
$t('nothing it reads was changed by the page', $snap() === $before);
if ($outDir !== '') {
    @mkdir($outDir, 0775, true);
    $who(['id' => 1, 'level' => 'founder', 'department' => '', 'status' => 'active', 'name' => 'Avery Ledger']);
    file_put_contents("$outDir/money.html", tv_admin_mod_money($pdo));
}
echo "\n$ok passed, $bad failed\n";
exec('rm -rf ' . escapeshellarg($S));
exit($bad ? 1 : 0);
