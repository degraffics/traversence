<?php
// tools/identity-tests/journeys-remove-564-db.php: #564 (sm-journeys-card-390, move 3463: the CTO's advisory from Go 3460, key sm-staffcan-pages).
// Journeys::remove asked no permission of its own for staff: it trusted a staffChecked flag from its caller (the admin's Delete). Now it asks
// Access itself (the Journey workflow's Publish, Journeys::canMove → Workflow::canMove → Access::can) and takes no flag:
//   (1) the test Executive and an Editor in Content delete a Traversence piece, its photos' rows, likes, comments and views with it;
//   (2) Staff in Content, a Manager in Operations and a member with no staff login are refused, and nothing is deleted;
//   (3) the old flag passed by an older caller grants nothing (PHP drops the extra argument): Staff in Content with `true` is still refused;
//   (4) nobody on the staff side deletes a contributor's journey (hide it instead); its writer still deletes their own;
//   (5) a journey that's gone says so.
//   php journeys-remove-564-db.php <app dir>   (DB_HOST, DB_DATABASE=lv_main, DB_USERNAME, DB_PASSWORD on a loopback test database)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/admin/Workflow.php")) { fwrite(STDERR, "usage: php journeys-remove-564-db.php <app dir>\n"); exit(2); }
if ((getenv('DB_DATABASE') ?: 'lv_main') !== 'lv_main' || !in_array((string) (getenv('DB_HOST') ?: 'localhost'), ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "a loopback lv_main test database only\n"); exit(2); }
require "$app/lib/Database.php";
require_once "$app/admin/Access.php";
require_once "$app/admin/Workflow.php";
require_once "$app/lib/Journeys.php";
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (['staff_accounts', 'journeys', 'journey_media', 'journey_likes', 'journey_comments', 'journey_views', 'admin_permissions', 'wf_workflows', 'wf_versions'] as $tb) $pdo->exec("DROP TABLE IF EXISTS $tb");
$pdo->exec("CREATE TABLE staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, staff_id VARCHAR(12) NULL, name VARCHAR(100) NOT NULL DEFAULT '', role VARCHAR(20) NOT NULL DEFAULT '', level VARCHAR(20) NULL, department VARCHAR(8) NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', email VARCHAR(190) NOT NULL DEFAULT '', user_id INT NULL, assists INT NULL)");
$pdo->exec("CREATE TABLE journeys (id INT AUTO_INCREMENT PRIMARY KEY, author_id INT NULL, voice VARCHAR(20), status VARCHAR(20), title VARCHAR(200), body TEXT, published_at DATETIME NULL, updated_at DATETIME NULL)");
$pdo->exec("CREATE TABLE journey_media (id INT AUTO_INCREMENT PRIMARY KEY, journey_id INT, sort INT NOT NULL DEFAULT 0, path VARCHAR(255) NOT NULL DEFAULT '', card_path VARCHAR(255) NOT NULL DEFAULT '')");
foreach (['journey_likes', 'journey_comments', 'journey_views'] as $tb) $pdo->exec("CREATE TABLE $tb (id INT AUTO_INCREMENT PRIMARY KEY, journey_id INT)");
$pass = 0; $fail = 0;
$t = function (string $name, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FAIL  $name" . ($got !== null ? ' — got ' . json_encode($got) : '') . "\n"; } };
$acct = function (string $name, string $level, string $dep, string $email = '') use ($pdo): int {
    $pdo->prepare('INSERT INTO staff_accounts (name, role, level, department, status, email) VALUES (?, ?, ?, ?, ?, ?)')->execute([$name, 'general', $level, $dep, 'active', $email ?: strtolower(str_replace(' ', '.', $name)) . '@traversence.com']);
    return (int) $pdo->lastInsertId(); };
$tEx = $acct('Test Executive', 'executive', '', 'check+staff-executive@traversence.com');
$ed = $acct('Ed Itor', 'editor', 'con'); $stf = $acct('Sam Staff', 'staff', 'con'); $ops = $acct('Omar Ops', 'manager', 'ops');
$row = fn (int $id): array => $pdo->query("SELECT * FROM staff_accounts WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$as = function (?array $s) { $r = new ReflectionClass('Access'); foreach (['staff' => $s, 'loaded' => true, 'failed' => false, 'rules' => null] as $k => $v) { $p = $r->getProperty($k); $p->setAccessible(true); $p->setValue(null, $v); } };
Access::actAs(null); Access::$cliTest = false; $_SERVER['REQUEST_METHOD'] = 'GET';
$piece = function (string $voice, int $author = 0) use ($pdo): int {
    $pdo->prepare('INSERT INTO journeys (author_id, voice, status, title, body) VALUES (?, ?, ?, ?, ?)')->execute([$author ?: null, $voice, 'draft', 'A piece', 'x']);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO journey_media (journey_id) VALUES (?)')->execute([$id]);   // no file paths: deleteFiles touches nothing on disk
    foreach (['journey_likes', 'journey_comments', 'journey_views'] as $tb) $pdo->prepare("INSERT INTO $tb (journey_id) VALUES (?)")->execute([$id]);
    return $id; };
$left = function (int $id) use ($pdo): int { $n = 0; foreach (['journeys' => 'id', 'journey_media' => 'journey_id', 'journey_likes' => 'journey_id', 'journey_comments' => 'journey_id', 'journey_views' => 'journey_id'] as $tb => $c) $n += (int) $pdo->query("SELECT COUNT(*) FROM $tb WHERE $c = $id")->fetchColumn(); return $n; };
$try = function (int $uid, int $id, ...$more) use ($pdo): string { try { Journeys::remove($pdo, $uid, $id, ...$more); return ''; } catch (Throwable $x) { return $x->getMessage(); } };
$t('remove() takes no caller flag any more', (new ReflectionMethod('Journeys', 'remove'))->getNumberOfParameters() === 3);

echo "(1) whoever Access lets publish deletes a Traversence piece, and all that hangs on it\n";
foreach (['the test Executive' => $row($tEx) + ['tv_test' => true], 'an Editor in Content' => $row($ed)] as $label => $s) {
    $as($s); $id = $piece('traversence'); $e = $try(900001, $id);
    $t("$label deletes it", $e === '' && $left($id) === 0, [$e, $left($id)]);
}

echo "(2) a staff login Access doesn't let publish is refused, and nothing goes\n";
foreach (['Staff in Content' => $row($stf), 'a Manager in Operations' => $row($ops), 'a member with no staff login' => null] as $label => $s) {
    $as($s); $id = $piece('traversence'); $e = $try(900002, $id);
    $t("$label is refused", $e === 'That journey isn\'t yours.' && $left($id) === 5, [$e, $left($id)]);
}

echo "(3) the old flag grants nothing\n";
$as($row($stf)); $id = $piece('traversence'); $e = $try(900002, $id, true);
$t('Staff in Content passing the old staffChecked=true is still refused', $e === 'That journey isn\'t yours.' && $left($id) === 5, [$e, $left($id)]);

echo "(4) a contributor's journey: never the staff's to delete; its writer's own\n";
$as($row($tEx) + ['tv_test' => true]); $id = $piece('contributor', 700001); $e = $try(900001, $id);
$t('the test Executive can\'t delete a contributor\'s journey (hide it instead)', $e === 'That journey isn\'t yours.' && $left($id) === 5, [$e, $left($id)]);
$as(null); $e = $try(700001, $id);
$t('… its writer, with no staff login, deletes their own', $e === '' && $left($id) === 0, [$e, $left($id)]);

echo "(5) a journey that's gone\n";
$as($row($tEx) + ['tv_test' => true]);
$t('says it\'s gone', $try(900001, 999999) === 'That journey is gone.');
$as(null); Access::$cliTest = null;

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
