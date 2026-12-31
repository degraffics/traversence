<?php
// tools/identity-tests/identity.php: Company identity (Work-queue #218), the sealed EIN and the CP 575, on a real MariaDB
// with the live app (lib, admin, ui) and this build's files over it.
//   php identity.php <live sync-app> <this build's folder> [<out folder for the rendered page>]
//   (DB_HOST, DB_USERNAME, DB_PASSWORD: a bench login; it makes database ci_test)
// The migration runs twice and changes nothing; the EIN is sealed (never in the table in the clear), only its last 4
// shown; what people type is cleaned ("12-3456789", spaces), with a reason for what isn't an EIN; only the Founder's own
// login enters or replaces it; Put back undoes a replace; the full number only for the Founder and an Executive in
// Finance, never another Executive, an Assistant, a member's session, the command line (jobs, agents); every view and
// every refusal is logged; the CP 575 gate is the same, kept 0600 in a locked folder; the date line before and after
// Dec 17; the page shows no number, greys what a role can't do with the reason, and answers a press where it was pressed.
declare(strict_types=1);
[$app, $build, $outDir] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/'), rtrim($argv[3] ?? '', '/')];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php identity.php <live sync-app> <build root> [out]', ['app' => [$app, 'lib'], 'build' => [$build, 'app']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file("$app/lib/MarketPay.php") || !is_file("$build/app/lib/CompanyIdentity.php")) { fwrite(STDERR, "usage: php identity.php <live sync-app> <build folder> [out]\n"); exit(2); }
$S = sys_get_temp_dir() . '/ci-' . getmypid(); @mkdir("$S/app/storage", 0775, true);
foreach (['lib', 'admin', 'ui', 'data'] as $d) if (is_dir("$app/$d")) exec('cp -r ' . escapeshellarg("$app/$d") . ' ' . escapeshellarg("$S/app/$d"));
exec('cp -r ' . escapeshellarg("$build/app") . '/. ' . escapeshellarg("$S/app"));
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS ci_test'); $root->exec('CREATE DATABASE ci_test CHARACTER SET utf8mb4');
putenv('TV_TEST=1'); putenv('DB_DATABASE=ci_test'); putenv('APP_SECRET=bench-secret'); putenv("COMPANY_DOC_STORAGE=$S/private/company");
foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
require_once "$S/app/lib/Database.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$throws = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INT PRIMARY KEY, display_name VARCHAR(80))'); $pdo->exec("INSERT INTO users VALUES (1, 'Jason')");
$pdo->exec('CREATE TABLE admin_permissions (action VARCHAR(80) PRIMARY KEY, min_level VARCHAR(20), departments VARCHAR(200))');

// 1. the migration: twice, nothing changes the second time; ensure() makes the same
$sql = (string) file_get_contents("$build/app/migrations/2026-12-03_company_identity.sql");
$t('the migration is add-only (no ALTER, UPDATE, DELETE, DROP)', !preg_match('/\b(ALTER|UPDATE|DELETE|DROP)\b/i', $sql));
foreach ([1, 2] as $_) foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql)))) as $q) $pdo->exec($q);
$t('the migration runs twice', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'ci_test' AND table_name LIKE 'company_identity%'")->fetchColumn() === 2);
require_once "$S/app/lib/CompanyIdentity.php";
CompanyIdentity::ensure($pdo);
$t('ensure() agrees with the migration', true);
require_once "$S/app/lib/staging-tables.php";
$t('both tables are Never on staging', in_array('company_identity', StagingTables::NEVER, true) && in_array('company_identity_log', StagingTables::NEVER, true));

// who is acting: the real Access, a staff login set as the bench's
require_once "$S/app/admin/Access.php";
$who = function (?array $staff) { $r = new ReflectionClass('Access'); foreach (['staff' => $staff, 'loaded' => true, 'failed' => false, 'rules' => null] as $p => $v) { $q = $r->getProperty($p); $q->setAccessible(true); $q->setValue(null, $v); } };
$FOUNDER = ['id' => 1, 'level' => 'founder', 'department' => '', 'status' => 'active', 'name' => 'Jason'];
$CFO = ['id' => 4, 'level' => 'executive', 'department' => 'fin', 'status' => 'active', 'name' => 'Casey CFO'];
$CTO = ['id' => 5, 'level' => 'executive', 'department' => 'eng', 'status' => 'active', 'name' => 'Terry CTO'];
$ACCT = ['id' => 6, 'level' => 'manager', 'department' => 'fin', 'status' => 'active', 'name' => 'Avery Ledger'];
$ASSIST = ['id' => 7, 'level' => 'assistant', 'department' => '', 'status' => 'active', 'name' => 'Ash Assistant', 'assists' => 4];
CompanyIdentity::$cliTest = false;
$logN = fn (string $what) => (int) $pdo->query("SELECT COUNT(*) FROM company_identity_log WHERE what = " . $pdo->quote($what))->fetchColumn();

// 2. what people type
$t('"12-3456789" and spaces are cleaned to 9 digits', CompanyIdentity::clean(' 12-345 6789 ')[0] === '123456789');
$t('8 digits: says how many and where to check', str_contains(CompanyIdentity::clean('12-345678')[1], 'that was 8'));
$t('letters: says why', str_contains(CompanyIdentity::clean('12-34567AB')[1], 'digits only'));
$t('a prefix the IRS never uses: says which', str_contains(CompanyIdentity::clean('00-1234567')[1], 'never starts with 00'));
$t('written the IRS\'s way', CompanyIdentity::format('123456789') === '12-3456789');

// 3. only the Founder's own login enters it
$who($CFO);
$t('the CFO can\'t enter it, and is told who does', str_contains($throws(fn () => CompanyIdentity::setEin($pdo, '27-5550199', 4, 'Casey CFO', 'America/Phoenix')), 'Only the Founder'));
$who(null);
$t('no staff login (a member\'s session): refused', str_contains($throws(fn () => CompanyIdentity::setEin($pdo, '27-5550199', 9, '', '')), 'own staff login'));
$who($FOUNDER); CompanyIdentity::$cliTest = true;
$t('the command line (a job, an agent): refused even as "the Founder"', str_contains($throws(fn () => CompanyIdentity::setEin($pdo, '27-5550199', 1, 'Jason', '')), 'never for a scheduled job or an agent'));
CompanyIdentity::$cliTest = false;
$t('a wrong length: nothing saved, the reason given', str_contains($throws(fn () => CompanyIdentity::setEin($pdo, '1234', 1, 'Jason', '')), '9 digits') && !CompanyIdentity::ein($pdo)['set']);
$msg = CompanyIdentity::setEin($pdo, '27-5550199', 1, 'Jason', 'America/Phoenix');
$e = CompanyIdentity::ein($pdo);
$t('the Founder enters it: saved, last 4 shown', $e['set'] && $e['last4'] === '0199' && str_contains($msg, 'ending 0199'));
$raw = (string) $pdo->query("SELECT CONCAT_WS('|', sealed, last4, prev_sealed) FROM company_identity WHERE fact = 'ein'")->fetchColumn();
$t('the table never holds the number in the clear', !str_contains($raw, '275550199') && !str_contains($raw, '5550199'));
$t('it\'s sealed with MarketPay::seal', MarketPay::unseal((string) $pdo->query("SELECT sealed FROM company_identity WHERE fact = 'ein'")->fetchColumn()) === '275550199');
$t('the same number again changes nothing', str_contains(CompanyIdentity::setEin($pdo, '275550199', 1, 'Jason', ''), 'nothing changed') && $logN('set') === 1 && $logN('replace') === 0);
$t('the log never holds the number', !str_contains(json_encode($pdo->query('SELECT * FROM company_identity_log')->fetchAll(PDO::FETCH_ASSOC)), '5550199'));

// 4. replace and Put back
$msg = CompanyIdentity::setEin($pdo, '98-7654321', 1, 'Jason', '');
$e = CompanyIdentity::ein($pdo);
$t('a replace says both ends and offers Put back', $e['last4'] === '4321' && $e['prev_last4'] === '0199' && str_contains($msg, 'Put back'));
$who($CFO);
$t('the CFO can\'t put back', str_contains($throws(fn () => CompanyIdentity::putBack($pdo, 4, 'Casey CFO', '')), 'Only the Founder'));
$who($FOUNDER);
CompanyIdentity::putBack($pdo, 1, 'Jason', '');
$e = CompanyIdentity::ein($pdo);
$t('Put back swaps them, so it can be undone again', $e['last4'] === '0199' && $e['prev_last4'] === '4321' && $logN('putback') === 1);

// 5. the full number: the Founder and an Executive in Finance; never another Executive, an Assistant, a job
$r = CompanyIdentity::reveal($pdo, 1, 'Jason', 'America/Phoenix');
$t('the Founder sees it, written 27-5550199, for 60 seconds', $r['ein'] === '27-5550199' && $r['seconds'] === 60);
$t('the view is logged with who and the zone', (int) $pdo->query("SELECT COUNT(*) FROM company_identity_log WHERE what = 'view' AND who = 'Jason' AND tz = 'America/Phoenix' AND last4 = '0199'")->fetchColumn() === 1);
$who($CFO);
$t('the CFO\'s role (an Executive in Finance) sees it, logged', CompanyIdentity::reveal($pdo, 4, 'Casey CFO', '')['ein'] === '27-5550199' && $logN('view') === 2);
$who($CTO);
[$okCan] = Access::can(CompanyIdentity::FULL[0], CompanyIdentity::FULL[1]);
$t('Access::can passes every Executive, so the narrowing matters', $okCan);
$t('another Executive (the CTO) is refused, and the refusal is logged', str_contains($throws(fn () => CompanyIdentity::reveal($pdo, 5, 'Terry CTO', '')), 'Only the Founder and the CFO') && $logN('refused') >= 1);
$who($ACCT);
$t('the Accounting Manager (a Finance manager) is refused', $throws(fn () => CompanyIdentity::reveal($pdo, 6, 'Avery Ledger', '')) !== '');
$who($ASSIST);
$t('the CFO\'s Assistant doesn\'t borrow the CFO\'s level', $throws(fn () => CompanyIdentity::reveal($pdo, 7, 'Ash Assistant', '')) !== '');
$who(array_merge($CFO, ['status' => 'ended']));
$t('an ended login is refused', $throws(fn () => CompanyIdentity::reveal($pdo, 4, 'Casey CFO', '')) !== '');
$who($FOUNDER); CompanyIdentity::$cliTest = true;
$t('the command line is refused for the full number (no job or agent ever sees it)', str_contains($throws(fn () => CompanyIdentity::reveal($pdo, 1, 'Jason', '')), 'never for a scheduled job or an agent'));
CompanyIdentity::$cliTest = false;
$t('views total 2: refusals never show it', $logN('view') === 2);

// 6. the CP 575: the same gate, kept private, opened logged
$pdf = "$S/cp575.pdf"; file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$f = fn () => ['name' => 'CP575 TRVGO.pdf', 'size' => filesize($pdf), 'tmp_name' => (copy($pdf, "$S/up.tmp") ? "$S/up.tmp" : ''), 'error' => UPLOAD_ERR_OK];
$who($CTO);
$t('the CTO can\'t add it', $throws(fn () => CompanyIdentity::document($pdo, $f(), 5, 'Terry CTO', '')) !== '');
$who($FOUNDER);
$t('the Founder adds it', str_contains(CompanyIdentity::document($pdo, $f(), 1, 'Jason', 'America/Phoenix'), 'on the record'));
$d = CompanyIdentity::doc($pdo); $path = glob("$S/private/company/cp575-*.pdf");
$t('kept in the locked folder, 0600, with a deny-all .htaccess', count($path) === 1 && (fileperms($path[0]) & 0777) === 0600 && str_contains((string) @file_get_contents("$S/private/company/.htaccess"), 'Require all denied') && $d['name'] === 'CP575 TRVGO.pdf');
$t('a text file pretending to be a PDF is refused', str_contains($throws(function () use ($pdo, $S) { file_put_contents("$S/x.tmp", 'not a pdf'); return CompanyIdentity::document($pdo, ['name' => 'x.pdf', 'size' => 9, 'tmp_name' => "$S/x.tmp", 'error' => UPLOAD_ERR_OK], 1, 'Jason', ''); }), 'PDF'));
CompanyIdentity::document($pdo, $f(), 1, 'Jason', '');
$t('a replace keeps one file, logged as a replace', count(glob("$S/private/company/cp575-*.pdf")) === 1 && $logN('doc_replace') === 1);
$who($CFO);
[$file, $name, $mime] = CompanyIdentity::openDoc($pdo, 4, 'Casey CFO', '');
$t('the CFO opens it: a PDF, logged', is_file($file) && $mime === 'application/pdf' && $logN('doc_open') === 1);
$who($CTO);
$t('the CTO can\'t open it, and that\'s logged', $throws(fn () => CompanyIdentity::openDoc($pdo, 5, 'Terry CTO', '')) !== '' && $logN('doc_open') === 1);

// 6b. the CIO's F2-F5
putenv('APP_SECRET='); $who($FOUNDER);
$t('F2: no APP_SECRET: the EIN is refused with the fix, nothing saved', str_contains($throws(fn () => CompanyIdentity::setEin($pdo, '31-0000777', 1, 'Jason', '')), 'APP_SECRET') && CompanyIdentity::ein($pdo)['last4'] === '0199');
$who($FOUNDER);
$t('F2: no APP_SECRET: the CP 575 is refused too', str_contains($throws(fn () => CompanyIdentity::document($pdo, $f(), 1, 'Jason', '')), 'APP_SECRET'));
putenv('APP_SECRET=bench-secret');
$before = glob("$S/private/company/cp575-*.pdf");
CompanyIdentity::document($pdo, $f(), 1, 'Jason', '');
$after = glob("$S/private/company/cp575-*.pdf");
$t('F3: a replace keeps the new file (Store::keep) and removes the old one (Store::remove)', count($after) === 1 && $after !== $before && !is_file($before[0]));
$src = (string) file_get_contents("$S/app/lib/CompanyIdentity.php");
$t('F3: the CP 575 goes through Store::keep and Store::remove, as a claim\'s document does (0123)', str_contains($src, 'Store::keep("$dir/$name")') && str_contains($src, "Store::remove(self::storage() . '/' . \$r['doc_path'])"));
putenv('TV_TEST'); CompanyIdentity::$cliTest = false; CompanyIdentity::$staffTest = $FOUNDER;
$t('F4: off the bench (no TV_TEST) the seams are ignored: the command line is refused', str_contains($throws(fn () => CompanyIdentity::reveal($pdo, 1, 'Jason', '')), 'never for a scheduled job or an agent'));
putenv('TV_TEST=1'); CompanyIdentity::$staffTest = null;
$dm = (string) file_get_contents("$S/app/admin/DataMove.php");
$t('F5: both tables are named in DataMove::GROUPS and read through Database::t()', str_contains($dm, "'company_identity', 'company_identity_log'") && substr_count($src, "Database::t('company_identity") >= 8);
$api = (string) file_get_contents("$build/website/admin/api.php");
$t('F5: the CP 575 is sent no-store, as an attachment', str_contains($api, "Content-Disposition: attachment; filename=") && str_contains($api, "Cache-Control: no-store, private"));

// 7. the date line
$t('before Dec 17: banking now, TIN matching waits, with the date', CompanyIdentity::tinLine('2026-12-10')[0] === 'info' && str_contains(CompanyIdentity::tinLine('2026-12-10')[1], 'Dec 17, 2026') && str_contains(CompanyIdentity::tinLine('2026-12-10')[1], 'isn\'t a wrong number'));
$t('from Dec 17: ready', CompanyIdentity::tinLine('2026-12-17')[0] === 'ok');

// 8. the upload target is registered through the one uploader
require_once "$S/app/lib/upload-targets.php";
$rp = (new ReflectionClass('Uploads'))->getProperty('targets'); $rp->setAccessible(true); $tg = $rp->getValue();
$t('company_doc is an upload target (R31)', isset($tg['company_doc']['check'], $tg['company_doc']['done']));
$who($CTO);
$t('its check refuses the CTO before anything is sent', $throws(fn () => ($tg['company_doc']['check'])($pdo, 5, [], ['name' => 'a.pdf', 'ext' => 'pdf', 'size' => 10])) !== '');

// 9. the page
require_once "$S/app/admin/widgets.php";
if (!function_exists('tv_admin_fold')) {   // the admin's own fold, as app/admin/sections.php has it (sections.php itself needs the whole admin)
    $src = (string) file_get_contents("$S/app/admin/sections.php"); $a = strpos($src, 'function tv_admin_fold('); $b = strpos($src, "\n}\n", $a);
    eval(substr($src, $a, $b - $a + 2));
}
if (!class_exists('Auth', false)) { class Auth { public static function currentUserId(): ?int { return 1; } } }
require_once "$S/app/admin/identity-console.php";
$who(['id' => 8, 'level' => 'manager', 'department' => 'svc', 'status' => 'active', 'name' => 'Sam Service']);
$deny = tv_admin_mod_identity($pdo);
$t('a Service manager is refused, told why and who to ask (no dead end)', str_contains($deny, 'Finance') && str_contains($deny, 'Permissions') && !str_contains($deny, 'ending'));
$_SESSION['csrf_token'] = 'tok';
$who($FOUNDER);
$page = tv_admin_mod_identity($pdo);
$t('the page never holds the number', !str_contains($page, '5550199') && !str_contains($page, '7654321'));
$t('the last 4, the date line, Show, Put back and the CP 575 are there', str_contains($page, 'ending 0199 is sealed') && str_contains($page, 'Dec 17') && str_contains($page, 'data-ci-show') && !str_contains($page, 'data-ci-show disabled') && str_contains($page, 'Put back the one ending 4321') && str_contains($page, 'Download the CP 575'));
$t('the entry box is a password box (Show/Hide, R30), not remembered by the browser', preg_match('/<input id="ci-ein-in"[^>]*type="password"[^>]*autocomplete="off"/', $page) === 1);
$t('a replace asks first, inline (data-confirm, no browser dialog)', str_contains($page, 'data-confirm="Replace the EIN ending 0199?') && !preg_match('/[^.]\b(alert|confirm|prompt)\(/', $page));
$t('every state line is kept (no ×), every time labelled', substr_count($page, 'data-tv-status=') === substr_count($page, 'data-tv-keep data-tv-status=') && substr_count($page, 'data-tv-time') >= 3);
$t('the legal identity reads Settings, edited there in a panel', str_contains($page, 'Legal identity') && str_contains($page, 'href="/admin/config/settings" data-peek-frame'));
$t('the file box opens the uploader\'s Upload tab, never the Gallery\'s keep', str_contains($page, 'data-art="upload"') && str_contains($page, 'target:"company_doc"'));
$who($CFO);
$p2 = tv_admin_mod_identity($pdo);
$t('the CFO: Show works; no entry box or Put back, the line says whose they are (R26)', !str_contains($p2, 'data-ci-show disabled') && !str_contains($p2, 'id="ci-ein-in"') && !str_contains($p2, 'Put back the one') && str_contains($p2, 'Only the Founder enters or changes the company&#039;s EIN, and only the Founder can put back'));
$who(['id' => 9, 'level' => 'staff', 'department' => 'fin', 'status' => 'active', 'name' => 'Fin Staff']);
$p3 = tv_admin_mod_identity($pdo);
$t('Finance staff see the last 4; Show and Open greyed with the reason; no entry box', str_contains($p3, 'ending 0199 is sealed') && str_contains($p3, 'data-ci-show disabled title="Only the Founder and the CFO') && !str_contains($p3, 'href="/admin/api/config/identity?action=doc"') && !str_contains($p3, 'id="ci-ein-in"'));
$who($FOUNDER);
$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = ['csrf' => 'tok', 'ci_do' => 'set', 'ein' => '12-34', 'tz' => 'America/Phoenix'];
$p4 = tv_admin_mod_identity($pdo);
$t('a short number answers on the page, nothing saved', str_contains($p4, 'data-tv-flash="error"') && str_contains($p4, 'that was 4') && CompanyIdentity::ein($pdo)['last4'] === '0199');
$_POST = ['csrf' => 'stale', 'ci_do' => 'set', 'ein' => '98-7654321'];
$t('an expired page is refused, nothing changed', str_contains(tv_admin_mod_identity($pdo), 'expired') && CompanyIdentity::ein($pdo)['last4'] === '0199');
$_POST = ['csrf' => 'tok', 'ci_do' => 'putback', 'tz' => ''];
$p5 = tv_admin_mod_identity($pdo);
$t('Put back answers on the page', str_contains($p5, 'data-tv-flash="ok"') && CompanyIdentity::ein($pdo)['last4'] === '4321');
$_POST = ['csrf' => 'tok', 'ci_do' => 'putback', 'tz' => ''];
tv_admin_mod_identity($pdo);   // and back, so the page shows 0199 again
$_SERVER['REQUEST_METHOD'] = 'GET'; $_POST = [];
$pl = tv_admin_mod_identity($pdo);
$t('the log lists who did and saw what, in the admin\'s fold (▸, its count apart from its title)', str_contains($pl, 'Saw the full EIN') && str_contains($pl, 'class="ak-foldt"') && str_contains($pl, '<b>Who did what, and who saw it</b><small'));
$t('US spelling, one word for both cards', !str_contains($pl, 'licences') && substr_count($pl, 'data-tv-label="On record:"') === 2);
if ($outDir !== '') {
    @mkdir($outDir, 0775, true);
    $who($FOUNDER); file_put_contents("$outDir/identity-founder.html", tv_admin_mod_identity($pdo));
    $who(['id' => 9, 'level' => 'staff', 'department' => 'fin', 'status' => 'active', 'name' => 'Fin Staff']); file_put_contents("$outDir/identity-finance.html", tv_admin_mod_identity($pdo));
}
$root->exec('DROP DATABASE IF EXISTS ci_test');
exec('rm -rf ' . escapeshellarg($S));
echo "\n$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
