<?php
// tools/identity-tests/staffcan-pages-555-db.php: #555 (sm-staffcan-pages, move 3284; R14, R26, decisions/0109), after #548.
// The four admin places that gated on Journeys::staffCan (the member roles, Roles::can) ask Access now, with no new permission name:
// (1) Modules::pageAllowed (#548's Nations::pageAllowed made general): /admin/landmarks.php is Local → Landmarks, /admin/journeys.php
//     Journeys & Exploration → Journeys; the test Executive, the test Founder (on a read and off one) and the working role open each;
//     Staff in Sales and a member with no staff login don't, each with its reason in plain words.
// (2) Workflow::canMove: each action keeps its own permission, the workflow move's (landmark.move.approve for Landmarks' Approve and
//     suggestion.php's shown at once; journey.move.publish/unpublish/hide/restore), its default the move's 'who', a saved
//     Permissions row winning; reads only (no workflow table made).
// (3) Journeys::setEditorial publishes for the test Executive (the pipeline's and the page's Publish), still refuses Staff in Content;
//     Journeys::remove takes the admin page's own check for a Traversence piece only.
// (4) nations.php's Save: data.nations (Nations::UNDO_RULE) through Access: the test Executive, the test Founder, an Editor in Content;
//     not Staff in Content or a Manager in Operations.
//   php staffcan-pages-555-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD on a loopback test database)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/admin/Workflow.php")) { fwrite(STDERR, "usage: php staffcan-pages-555-db.php <app dir>\n"); exit(2); }
if ((getenv('DB_DATABASE') ?: 'lv_main') !== 'lv_main' || !in_array((string) (getenv('DB_HOST') ?: 'localhost'), ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "a loopback lv_main test database only\n"); exit(2); }
require "$app/lib/Database.php";
require_once "$app/admin/Access.php";
require_once "$app/admin/AdminModules.php";
require_once "$app/admin/Workflow.php";
require_once "$app/lib/Nations.php";
require_once "$app/lib/Journeys.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (['staff_accounts', 'journeys', 'admin_permissions', 'wf_workflows', 'wf_versions'] as $tb) $pdo->exec("DROP TABLE IF EXISTS $tb");
$pdo->exec("CREATE TABLE staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, staff_id VARCHAR(12) NULL, name VARCHAR(100) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', level VARCHAR(20) NULL, department VARCHAR(8) NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', email VARCHAR(190) NOT NULL DEFAULT '', user_id INT NULL, assists INT NULL)");
$pdo->exec("CREATE TABLE journeys (id INT AUTO_INCREMENT PRIMARY KEY, author_id INT NULL, voice VARCHAR(20), status VARCHAR(20), title VARCHAR(200), body TEXT, published_at DATETIME NULL, updated_at DATETIME NULL)");
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
$acct = function (string $name, string $level, string $dep, string $email = '') use ($pdo): int {
    $pdo->prepare('INSERT INTO staff_accounts (name, role, level, department, status, email) VALUES (?, ?, ?, ?, ?, ?)')->execute([$name, 'general', $level, $dep, 'active', $email ?: strtolower(str_replace(' ', '.', $name)) . '@traversence.com']);
    return (int) $pdo->lastInsertId(); };
$tEx = $acct('Test Executive', 'executive', '', 'check+staff-executive@traversence.com');
$tFo = $acct('Test Founder', 'founder', '', 'check+staff-founder@traversence.com'); $pdo->exec("UPDATE staff_accounts SET role = 'owner' WHERE id = $tFo");
$ed = $acct('Ed Itor', 'editor', 'con'); $stf = $acct('Sam Staff', 'staff', 'con'); $ops = $acct('Omar Ops', 'manager', 'ops'); $sal = $acct('Sal Sales', 'staff', 'sal');
$row = fn (int $id): array => $pdo->query("SELECT * FROM staff_accounts WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
// a staff session as StaffLogin::inSession gives it (asTest's marks for the test logins), set where Access reads it; rules re-read
$as = function (?array $s) { $r = new ReflectionClass('Access'); foreach (['staff' => $s, 'loaded' => true, 'failed' => false, 'rules' => null] as $k => $v) { $p = $r->getProperty($k); $p->setAccessible(true); $p->setValue(null, $v); } };
Access::actAs(null); Access::$cliTest = false; $_SERVER['REQUEST_METHOD'] = 'GET';
$who = [
    'the test Executive' => $row($tEx) + ['tv_test' => true],
    'the test Founder on a read' => array_merge($row($tFo), ['tv_test' => true, 'tv_test_founder' => true, 'tv_founder_reads' => true]),
    'the test Founder off a read' => array_merge($row($tFo), ['tv_test' => true, 'tv_test_founder' => true, 'role' => 'general']),
];
$mv = fn (string $wf, string $m) => Workflow::canMove($pdo, $wf, $m);

echo "(1) who opens Landmarks and Journeys (their manifest sections, through Access)\n";
foreach ($who as $label => $s) {
    $as($s);
    $t("$label opens Landmarks (live: Staff only, runs 53126710064, 53126711981)", Modules::pageAllowed('local', 'places') === [true, ''], Modules::pageAllowed('local', 'places'));
    $t("$label opens Journeys (live: Staff only)", Modules::pageAllowed('explore', 'journeys') === [true, ''], Modules::pageAllowed('explore', 'journeys'));
}
$as($row($ed));
$t('an Editor in Content (the working role) opens both', Modules::pageAllowed('local', 'places') === [true, ''] && Modules::pageAllowed('explore', 'journeys') === [true, '']);
$as($row($stf));
$t('Staff in Content open both', Modules::pageAllowed('local', 'places')[0] && Modules::pageAllowed('explore', 'journeys')[0]);
$as($row($sal));
[$ok1, $why1] = Modules::pageAllowed('local', 'places'); [$ok2, $why2] = Modules::pageAllowed('explore', 'journeys');
$t('Staff in Sales open neither, with the section\'s tool\'s reason in plain words', !$ok1 && !$ok2 && $why1 === 'Needs Staff in Content or Operations' && $why2 === 'Needs Staff in Content or Operations', [$why1, $why2]);
$as(null);
[$ok1, $why1] = Modules::pageAllowed('local', 'places'); [$ok2, $why2] = Modules::pageAllowed('explore', 'journeys');
$t('a member with no staff login opens neither (never read as every module): sign in with a staff login', !$ok1 && !$ok2 && $why1 === 'Sign in with your staff login first' && $why2 === $why1, [$why1, $why2]);
$t('… and Nations::pageAllowed (#548) says the same for Local → Nations', Nations::pageAllowed() === Modules::pageAllowed('local', 'nations'));
$t('a section with no tool (or none) is refused, not opened', Modules::pageAllowed('local', 'nosuch')[0] === false);

echo "(2) each action keeps its own permission: the workflow's move, through Access\n";
$t('no workflow table: the built-in\'s rule is read, and nothing is made', $pdo->query("SHOW TABLES LIKE 'wf_workflows'")->fetchColumn() === false);
foreach ($who as $label => $s) {
    $as($s);
    $t("$label may approve a landmark, and publish, unpublish, hide and restore a journey", $mv('landmark', 'approve')[0] && $mv('journey', 'publish')[0] && $mv('journey', 'unpublish')[0] && $mv('journey', 'hide')[0] && $mv('journey', 'restore')[0]);
    $t("… and Save a nation (data.nations)", Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE) === [true, '']);
    $t("… and Journeys::canMove agrees", Journeys::canMove($pdo, 'publish') === [true, '']);
}
$as($row($ed));
$t('an Editor in Content approves a landmark and publishes a journey', $mv('landmark', 'approve')[0] && $mv('journey', 'publish')[0] && $mv('journey', 'hide')[0]);
$as($row($stf));
$t('Staff in Content may not approve: greyed with its reason (a Manager or above in Content or Operations)', $mv('landmark', 'approve') === [false, 'Needs a Manager or above in Content or Operations'], $mv('landmark', 'approve'));
$t('… nor publish a journey (its own rule: Content)', $mv('journey', 'publish') === [false, 'Needs a Manager or above in Content'], $mv('journey', 'publish'));
$as($row($ops));
$t('a Manager in Operations approves a landmark and hides a journey, but doesn\'t publish one', $mv('landmark', 'approve')[0] && $mv('journey', 'hide')[0] && !$mv('journey', 'publish')[0]);
$t('an automatic move can\'t be made by hand, and an unknown one is refused', $mv('journey', 'posted')[0] === false && str_starts_with($mv('journey', 'posted')[1], 'Happens on its own') && $mv('journey', 'nosuch')[0] === false);
$pdo->exec("CREATE TABLE admin_permissions (action VARCHAR(120) PRIMARY KEY, min_level VARCHAR(20), departments VARCHAR(100))");
$pdo->exec("INSERT INTO admin_permissions VALUES ('landmark.move.approve', 'staff', 'con')");
$as($row($stf));
$t('a saved Permissions row wins over the default (Staff in Content may approve once it says so)', $mv('landmark', 'approve') === [true, '']);
$pdo->exec('DROP TABLE admin_permissions');
$pdo->exec("CREATE TABLE wf_workflows (wf_key VARCHAR(40) PRIMARY KEY, version INT)");
$pdo->exec("CREATE TABLE wf_versions (wf_key VARCHAR(40), version INT, def LONGTEXT)");
$pdo->exec("INSERT INTO wf_workflows VALUES ('landmark', 2)");
$pdo->prepare("INSERT INTO wf_versions VALUES ('landmark', 2, ?)")->execute([json_encode(['moves' => [['key' => 'approve', 'who' => ['min' => 'director', 'depts' => ['con']]]], 'any' => []])]);
$as($row($ed));
$t('the published version\'s rule is the default when there is one (a Director, in its words)', $mv('landmark', 'approve') === [false, 'Needs a Director or above in Content'], $mv('landmark', 'approve'));
$as($row($tEx) + ['tv_test' => true]);
$t('… the test Executive still may', $mv('landmark', 'approve') === [true, '']);
$pdo->exec('DROP TABLE wf_workflows'); $pdo->exec('DROP TABLE wf_versions');

echo "(3) Publish and Delete from the page: the library asks the same move\n";
$pdo->exec("INSERT INTO journeys (id, voice, status, title, body) VALUES (1, 'traversence', 'draft', 'Canyon morning', '" . str_repeat('A long enough story. ', 4) . "'), (2, 'contributor', 'published', 'Mine', 'x'), (3, 'traversence', 'draft', 'Old piece', 'x')");
$as($row($tEx) + ['tv_test' => true]);
$e = ''; try { Journeys::setEditorial($pdo, 900001, 1, true); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('the test Executive publishes a Traversence piece (live: Publishing needs an Editor)', $e === '' && $pdo->query('SELECT status FROM journeys WHERE id = 1')->fetchColumn() === 'published', $e);
$as($row($stf));
$e = ''; try { Journeys::setEditorial($pdo, 900002, 1, false); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('Staff in Content (no member role) still can\'t', $e === 'Publishing needs an Editor.' && $pdo->query('SELECT status FROM journeys WHERE id = 1')->fetchColumn() === 'published', $e);
$e = ''; try { Journeys::remove($pdo, 900001, 2, true); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('the admin\'s own check never deletes a contributor\'s journey', $e !== '' && (int) $pdo->query('SELECT COUNT(*) FROM journeys WHERE id = 2')->fetchColumn() === 1, $e);
$e = ''; try { Journeys::remove($pdo, 900001, 3); } catch (Throwable $x) { $e = $x->getMessage(); }
$t('… and without it a staff login with no member role is refused, as before', $e === 'That journey isn\'t yours.', $e);
$as(null);

echo "(4) nations.php's Save: data.nations through Access\n";
$as($row($ed)); $t('an Editor in Content saves a nation', Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE) === [true, '']);
$as($row($stf)); $t('Staff in Content: greyed, with its reason', Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE) === [false, 'Needs a Manager or above in Content'], Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE));
$as($row($ops)); $t('a Manager in Operations: greyed (data.nations is Content\'s)', !Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE)[0]);
$as(null); $t('no staff login: sign in first', Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE) === [false, 'Sign in with your staff login first']);
Access::$cliTest = null;

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
