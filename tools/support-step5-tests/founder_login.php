<?php
// #2481: Jason's own account for a test (SAMPLE DATA): a users row and an active, non-test, Founder-level staff_accounts row, made when missing,
// so SupportRun::onFounderLogin() finds his account by its id. Returns the staff row as a signed-in session holds it. PHP 8.0 (R37).
declare(strict_types=1);
function tv_founder_account(PDO $pdo, int $uid = 900001): array
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (id INT PRIMARY KEY, email VARCHAR(190) NOT NULL DEFAULT '', display_name VARCHAR(120) NOT NULL DEFAULT '', is_suspended TINYINT NOT NULL DEFAULT 0, is_test TINYINT NOT NULL DEFAULT 0)");
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'is_test'")->fetch()) $pdo->exec('ALTER TABLE users ADD COLUMN is_test TINYINT NOT NULL DEFAULT 0');
    $pdo->exec("CREATE TABLE IF NOT EXISTS staff_accounts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, staff_id VARCHAR(20), name VARCHAR(80), email VARCHAR(255), role VARCHAR(20), level VARCHAR(20), department VARCHAR(10), status VARCHAR(10))");
    $pdo->prepare("INSERT IGNORE INTO users (id, email, display_name) VALUES (?, 'founder@sample.test', 'Sample Founder')")->execute([$uid]);
    $st = $pdo->prepare("SELECT * FROM staff_accounts WHERE user_id = ? AND status = 'active' AND level = 'founder' ORDER BY id LIMIT 1");
    $st->execute([$uid]); $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
        $pdo->prepare("INSERT INTO staff_accounts (user_id, staff_id, name, email, role, level, department, status) VALUES (?, 'SF1', 'Sample Founder', 'founder@sample.test', 'owner', 'founder', '', 'active')")->execute([$uid]);
        $st->execute([$uid]); $r = $st->fetch(PDO::FETCH_ASSOC);
    }
    return $r;
}

/** #2481: the test Founder as StaffLogin::asTest leaves its session on a $method request ('POST' or 'GET'): an owner at the Founder level, users.is_test. */
function tv_test_founder_login(PDO $pdo, string $app, string $method, int $uid = 900002): array
{
    if (!class_exists('StaffLogin')) require_once $app . '/lib/StaffLogin.php';
    tv_founder_account($pdo);   // the tables
    $pdo->prepare("INSERT IGNORE INTO users (id, email, display_name, is_test) VALUES (?, 'check+staff-founder@traversence.com', 'Test Founder', 1)")->execute([$uid]);
    $st = $pdo->prepare("SELECT * FROM staff_accounts WHERE user_id = ? ORDER BY id LIMIT 1"); $st->execute([$uid]); $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) { $pdo->prepare("INSERT INTO staff_accounts (user_id, staff_id, name, email, role, level, department, status) VALUES (?, 'ST1', 'Test Founder', 'check+staff-founder@traversence.com', 'owner', 'founder', '', 'active')")->execute([$uid]); $st->execute([$uid]); $r = $st->fetch(PDO::FETCH_ASSOC); }
    putenv('TV_TEST_WEB=1'); $_SERVER['REQUEST_METHOD'] = $method;
    try { return StaffLogin::asTest($pdo, $r); } finally { putenv('TV_TEST_WEB'); unset($_SERVER['REQUEST_METHOD']); }
}

/** Signs a staff row in: the real Access, given the row instead of a session (null: nobody). */
function tv_sign_in(?array $staff): void
{
    foreach (['loaded' => true, 'staff' => $staff] as $k => $v) { $p = new ReflectionProperty('Access', $k); $p->setAccessible(true); $p->setValue(null, $v); }
}
