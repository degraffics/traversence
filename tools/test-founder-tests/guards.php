<?php
// The test Founder login (#2263 move 20671; Jason, 2026-12-24: "If no founder test account exists then we must have one"): it is
// an owner and is_test with a two-step key, made by TestAccounts like the other staff test logins; it reads the Founder's pages as
// the Founder (a GET), and is refused, with the reason, every Founder ruling, Tier V answer, approval, Founder-only setting and
// money action (a POST, and the money and Founder-only rows of the approval matrix even on a GET); it moves no money (guardReal);
// it is never an Owner the site mails, never the "only owner", and never counts for Jason's login. Jason's own login is unchanged.
// On MariaDB or MySQL (it resets lv_main). Run: php guards.php <the release's app/> (the live mirror with the zip over it)
declare(strict_types=1);
$app = rtrim($argv[1] ?? (getenv('TV_APP') ?: ''), '/');
if (!is_file($app . '/lib/TestAccounts.php')) { fwrite(STDERR, "usage: php guards.php <root>/app\n"); exit(2); }
foreach (['DB_HOST' => '127.0.0.1', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv', 'DB_DATABASE' => 'lv_main'] as $k => $v) if (getenv($k) === false || getenv($k) === '') putenv("$k=$v");
require_once $app . '/lib/Database.php';
$pdo = new PDO('mysql:host=' . getenv('DB_HOST'), (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main CHARACTER SET utf8mb4'); $pdo->exec('USE lv_main');
$pdo->exec("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190), display_name VARCHAR(100), password_hash VARCHAR(255), email_verified_at DATETIME NULL, is_admin TINYINT DEFAULT 0, is_test TINYINT DEFAULT 0, is_suspended TINYINT DEFAULT 0, session_version INT DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, staff_id VARCHAR(12), name VARCHAR(100), role VARCHAR(20), user_id INT, email VARCHAR(190), created_by INT NULL, level VARCHAR(12) DEFAULT '', department VARCHAR(8) DEFAULT '', assists INT NULL, status VARCHAR(12) DEFAULT 'active', password_hash VARCHAR(255) DEFAULT '', totp_secret TEXT, totp_last_step BIGINT DEFAULT 0, setup_hash VARCHAR(64) NULL, setup_until DATETIME NULL, failed INT DEFAULT 0, locked_until DATETIME NULL, member_user_id INT NULL, ended_at DATETIME NULL, ended_by INT NULL)");
$pdo->exec("CREATE TABLE staff_log (id INT AUTO_INCREMENT PRIMARY KEY, staff_account_id INT, event VARCHAR(30), note VARCHAR(300), actor_staff_id INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE test_records (kind VARCHAR(20), ref_id INT, label VARCHAR(120), created_at DATETIME, PRIMARY KEY (kind, label))");
$pdo->exec("CREATE TABLE admin_access (user_id INT, tier VARCHAR(20))");
// Jason's own Founder login, and a real member (the order's payer)
$pdo->exec("INSERT INTO users (id, email, display_name, is_admin) VALUES (1, 'trv-0001@staff.traversence.invalid', 'Jason (TRV-0001)', 1), (900, 'customer@example.com', 'A customer', 0)");
$pdo->exec("INSERT INTO staff_accounts (staff_id, name, role, user_id, email, level, status) VALUES ('TRV-0001', 'Jason', 'owner', 1, 'owner.one@trvgo.com', 'founder', 'active')");
$jason = (int) $pdo->lastInsertId();

$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "PASS  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_SLASHES) : '') . "\n"; } };
$run = fn (string $case, string $method, int $sid) => json_decode((string) shell_exec('php ' . escapeshellarg(__DIR__ . '/case.php') . ' ' . escapeshellarg($app) . ' ' . $case . ' ' . $method . ' ' . $sid . ' 2>&1'), true) ?? [];

// 1. made like the staff test logins: an owner, is_test, a password and a two-step key
require_once $app . '/lib/StaffLogin.php'; require_once $app . '/lib/TestAccounts.php';
$t('TestAccounts::STAFF names the test Founder at the founder level', (TestAccounts::STAFF['founder'][1] ?? '') === 'founder', TestAccounts::STAFF['founder'] ?? null);
$s = StaffLogin::makeTest($pdo, 'Test Founder', 'founder', '', 'check+staff-founder@traversence.com');
$frow = StaffLogin::get($pdo, (int) $s["sid"]);
$u = $pdo->query('SELECT is_test, is_admin FROM users WHERE id = ' . (int) $frow["user_id"])->fetch(PDO::FETCH_ASSOC);
$t('made: an owner at the founder level, active', $frow["role"] === "owner" && $frow["level"] === "founder" && $frow["status"] === "active", $frow);
$t('made: its users row is a test (is_test = 1)', (int) $u['is_test'] === 1, $u);
$t('made: a password and a two-step key, shown once', strlen((string) $s['password']) >= 12 && preg_match('/^[A-Z2-7]{32}$/', (string) $s['totp']) === 1, array_keys($s));
$t('made: its key is kept sealed, never readable', (string) $frow["totp_secret"] !== "" && $frow["totp_secret"] !== $s['totp']);
$r2 = StaffLogin::resetTest($pdo, (int) $s['sid']);
$t('Replace sign-ins gives it a new password and key', $r2['password'] !== $s['password'] && $r2['totp'] !== $s['totp']);
try { StaffLogin::makeTest($pdo, 'Someone', 'founder', '', 'someone.else@trvgo.com'); $t('a test Founder needs its check+staff address', false); }
catch (RuntimeException $x) { $t('a test Founder needs its check+staff address', str_contains($x->getMessage(), 'check+staff')); }
$tf = (int) $s['sid'];

// 2. reading: the Founder, on a GET
$g = $run('access', 'GET', $tf);
$t('GET: Access::isFounder() is true for the test Founder (it reads the Founder\'s pages)', ($g['isFounder'] ?? null) === true, $g);
$t('GET: who() is the Founder, and every workspace opens', ($g['who'][0] ?? '') === 'founder' && ($g['opens'] ?? 0) > 5, $g['who'] ?? $g);
$t('GET: a Founder-only page\'s permission (min founder) reads as allowed', ($g['can_founder_min'][0] ?? null) === true, $g['can_founder_min'] ?? null);
$t('GET: the matrix still refuses it a refund (money is never the test Founder\'s, even reading)', ($g['matrix']['money.refund'][0] ?? null) === false && str_contains((string) ($g['matrix']['money.refund'][1] ?? ''), 'test Founder'), $g['matrix']['money.refund'] ?? null);
$t('GET: the matrix refuses it a Founder ruling row (rule.adr) with the reason', ($g['matrix']['rule.adr'][0] ?? null) === false && str_contains((string) ($g['matrix']['rule.adr'][1] ?? ''), 'never gives a ruling'), $g['matrix']['rule.adr'] ?? null);

// 3. acting: never the Founder, refused with the reason
$p = $run('access', 'POST', $tf);
$t('POST: Access::isFounder() is false (a ruling, a Tier V answer, the batch, Direct upload, a switch all refuse)', ($p['isFounder'] ?? null) === false && ($p['isTestFounder'] ?? null) === true, $p);
$t('POST: who() is an Executive, never the Founder', ($p['who'][0] ?? '') === 'executive', $p['who'] ?? null);
$t('POST: its role reads general, so no owner\'s powers (staff logins, levels, test accounts, staging)', ($p['role'] ?? '') === 'general', $p['role'] ?? null);
$t('POST: a Founder-only permission is refused with a clear reason (is_test, Jason\'s own)', ($p['can_founder_min'][0] ?? null) === false && str_contains((string) $p['can_founder_min'][1], 'test Founder login only reads') && str_contains((string) $p['can_founder_min'][1], 'never recorded') === false && str_contains((string) $p['can_founder_min'][1], 'recorded as his'), $p['can_founder_min'] ?? null);
$t('POST: the approval matrix\'s Founder-only row (permissions) is refused with that reason', ($p['can_permissions'][0] ?? null) === false && str_contains((string) $p['can_permissions'][1], 'test Founder'), $p['can_permissions'] ?? null);
foreach (['money.refund', 'money.credit', 'money.charge', 'rule.adr', 'setting.fences'] as $row) $t("POST: the matrix refuses $row", ($p['matrix'][$row][0] ?? null) === false, $p['matrix'][$row] ?? null);
$t('POST: a Tier 5 plan (ticket.plan, Tier V) is not the test Founder\'s', ($p['matrix']['ticket.plan'][0] ?? null) === false, $p['matrix']['ticket.plan'] ?? null);
$t('POST: ordinary staff work still passes (it is an Executive, like the test Executive)', ($p['can_staff_min'][0] ?? null) === true, $p['can_staff_min'] ?? null);

// 4. Jason's own login: unchanged
$jg = $run('access', 'POST', $jason);
$t('Jason, POST: isFounder() is true and who() is the Founder', ($jg['isFounder'] ?? null) === true && ($jg['who'][0] ?? '') === 'founder', $jg);
$t('Jason, POST: the matrix lets him authorize a refund and an ADR ruling', ($jg['matrix']['money.refund'][0] ?? null) === true && ($jg['matrix']['rule.adr'][0] ?? null) === true, $jg['matrix'] ?? null);
$t('Jason, POST: his role is still owner', ($jg['role'] ?? '') === 'owner');

// 5. money: guardReal blocks it, whoever's order
$m = $run('money', 'POST', $tf);
$t('money: guardReal refuses the test Founder on a real member\'s order, payments live', str_starts_with((string) ($m['guardReal'] ?? ''), 'refused:') && str_contains((string) $m['guardReal'], 'test Founder'), $m['guardReal'] ?? $m);
$t('money: refunds and saved-card charges refuse it too (guardActor)', str_starts_with((string) ($m['refundCharge'] ?? ''), 'refused:') && str_starts_with((string) ($m['chargeSaved'] ?? ''), 'refused:'), $m);
$mj = $run('money', 'POST', $jason);
$t('money: Jason\'s own login passes the guard on the same order', ($mj['guardReal'] ?? '') === 'passed' && ($mj['refundCharge'] ?? '') === 'passed the guard', $mj);

// 6. counts and mail: never an Owner mailed, never "the only owner", never Jason's stand-in
require_once $app . '/lib/Workspaces.php';
$t('a list\'s test Founder row reads as an Executive (Pulse\'s and CommsSetup\'s founder lists skip it)', Workspaces::levelOf(StaffLogin::get($pdo, $tf))[0] === 'executive');
$t('Jason\'s row still reads as the Founder', Workspaces::levelOf(StaffLogin::get($pdo, $jason))[0] === 'founder');
$own = (function () use ($pdo, $app) { require_once $app . '/lib/DailyReport.php'; return DailyReport::owners($pdo); })();
$t('DailyReport::owners (the Owners the site emails) leaves out the test Founder', !isset($own[(int) $frow["user_id"]]) && !array_filter($own, fn ($x) => stripos($x[0], 'check+') === 0), $own);
$rel = file_get_contents($app . '/lib/Releases.php');
$t('Releases\' review mail to the owners leaves out the test logins', str_contains($rel, "s.role = 'owner' AND s.status = 'active' AND COALESCE(s.email, '') NOT LIKE 'check+staff-%@traversence.com'"));
$pdo->exec("UPDATE staff_accounts SET status = 'ended' WHERE id = $jason");
$t('StaffLogin::enforced() doesn\'t count the test Founder as an owner\'s login', StaffLogin::enforced($pdo) === false);
$pdo->exec("UPDATE staff_accounts SET status = 'active' WHERE id = $jason");
try { StaffLogin::end($pdo, $jason, $jason); $t('ending Jason\'s login is refused while he is the only real owner (the test Founder isn\'t another)', false); }
catch (RuntimeException $x) { $t('ending Jason\'s login is refused while he is the only real owner (the test Founder isn\'t another)', str_contains($x->getMessage(), 'only owner'), $x->getMessage()); }
try { StaffLogin::setEmail($pdo, $tf, 'jason.two@trvgo.com', $jason); $t('a test login\'s address can\'t be changed to a person\'s', false); }
catch (RuntimeException $x) { $t('a test login\'s address can\'t be changed to a person\'s', str_contains($x->getMessage(), 'check+staff'), $x->getMessage()); }
require_once $app . '/lib/Mailer.php';
$t('its address is a test address: the live site sends it nothing', TestAccounts::isTestEmail('check+staff-founder@traversence.com'));

$pdo->exec('DROP DATABASE IF EXISTS lv_main'); $pdo->exec('CREATE DATABASE lv_main');
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
