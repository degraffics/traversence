<?php
// Email revert forces a password reset (#222 / S02). Runs the live endpoint against an in-memory SQLite with stubs.
// Usage: php tools/auth-tests/email-revert-forced-reset.php [path/to/sync-storage/api/auth/email/revert.php]
declare(strict_types=1);

$target = $argv[1] ?? __DIR__ . '/../../traverse-3way-sync/sync-storage/api/auth/email/revert.php';
$fails = 0;
function check(string $n, bool $ok): void { global $fails; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $n . PHP_EOL; if (!$ok) { $fails++; } }
if (!is_file($target)) { echo "FAIL: no target\n"; exit(1); }

$tmp = sys_get_temp_dir() . '/revert-test-' . bin2hex(random_bytes(4));
mkdir($tmp . '/website/api/auth/email', 0777, true);
mkdir($tmp . '/app', 0777, true);
// SQLite has no row locks: only that clause is removed from the copy under test.
file_put_contents($tmp . '/website/api/auth/email/revert.php', str_replace(' FOR UPDATE', '', (string) file_get_contents($target)));
file_put_contents($tmp . '/app/bootstrap.php', <<<'PHP'
<?php
class StopEx extends Exception { public $status; public $data; }
class Response {
    public static $body = [];
    public static function requireMethod($m) {}
    public static function jsonBody() { return self::$body; }
    public static function error($msg, $status = 400, $code = '') { $e = new StopEx($code); $e->status = $status; throw $e; }
    public static function success($d) { $e = new StopEx('ok'); $e->status = 200; $e->data = $d; throw $e; }
}
class Database {
    public static $pdo;
    public static function connection() { return self::$pdo; }
    public static function transaction(callable $f) {
        self::$pdo->beginTransaction();
        try { $r = $f(self::$pdo); self::$pdo->commit(); return $r; }
        catch (Throwable $t) { self::$pdo->rollBack(); throw $t; }
    }
}
class Auth {
    public static function bumpSessionVersion($pdo, $id) { $pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = :id')->execute(['id' => $id]); }
}
PHP);

function fresh(bool $conflict): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->sqliteCreateFunction('NOW', fn() => date('Y-m-d H:i:s'));
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, password_hash TEXT, session_version INTEGER DEFAULT 0, updated_at TEXT)');
    $pdo->exec('CREATE TABLE email_confirmations (id INTEGER PRIMARY KEY, user_id INT, token TEXT, action_type TEXT, metadata TEXT, expires_at TEXT, confirmed_at TEXT)');
    $pdo->prepare('INSERT INTO users (id,email,password_hash) VALUES (1,"attacker@x.test",:h)')->execute(['h' => password_hash('OldPass!234', PASSWORD_BCRYPT)]);
    if ($conflict) { $pdo->exec('INSERT INTO users (id,email,password_hash) VALUES (2,"owner@x.test","zz")'); }
    $pdo->prepare('INSERT INTO email_confirmations (id,user_id,token,action_type,metadata,expires_at) VALUES (1,1,"tok","email_revert",:m,:e)')
        ->execute(['m' => json_encode(['revert_to_email' => 'owner@x.test']), 'e' => date('Y-m-d H:i:s', time() + 3600)]);
    return $pdo;
}
function run(string $tmp, PDO $pdo): StopEx {
    Database::$pdo = $pdo;
    Response::$body = ['token' => 'tok', 'confirm_email' => 'owner@x.test'];
    try { include $tmp . '/website/api/auth/email/revert.php'; } catch (StopEx $e) { return $e; }
    return new StopEx('none');
}
require $tmp . '/app/bootstrap.php';

$pdo = fresh(false);
$before = $pdo->query('SELECT password_hash FROM users WHERE id=1')->fetchColumn();
$r = run($tmp, $pdo);
$u = $pdo->query('SELECT * FROM users WHERE id=1')->fetch();
check('revert succeeds', $r->status === 200);
check('email restored', $u['email'] === 'owner@x.test');
check('password_hash changed', $u['password_hash'] !== $before);
check('old password no longer verifies', !password_verify('OldPass!234', $u['password_hash']));
check('new hash is a well-formed hash', password_get_info($u['password_hash'])['algo'] !== null);
check('session version bumped', (int) $u['session_version'] === 1);
check('token consumed', $pdo->query('SELECT confirmed_at FROM email_confirmations WHERE id=1')->fetchColumn() !== null);
check('message points to Forgot password', str_contains((string) ($r->data['message'] ?? ''), 'Forgot password'));

$pdo = fresh(true);
$before = $pdo->query('SELECT password_hash FROM users WHERE id=1')->fetchColumn();
$r = run($tmp, $pdo);
$u = $pdo->query('SELECT * FROM users WHERE id=1')->fetch();
check('conflict refused (409)', $r->status === 409);
check('conflict leaves hash untouched', $u['password_hash'] === $before);
check('conflict leaves email, session and token untouched', $u['email'] === 'attacker@x.test' && (int) $u['session_version'] === 0
    && $pdo->query('SELECT confirmed_at FROM email_confirmations WHERE id=1')->fetchColumn() === null);

echo $fails === 0 ? "ALL PASS\n" : "$fails FAIL(S)\n";
exit($fails === 0 ? 1 - 1 : 1);
