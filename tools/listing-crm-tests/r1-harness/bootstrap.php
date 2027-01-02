<?php
// tools/listing-crm-tests/r1-harness/bootstrap.php — stands in for app/bootstrap.php in r1-render.mjs's copy of the tree: the test database
// (R1_DSN, R1_DB), a session with its CSRF token, a signed-in test member (id 7) for the portal; the real Response class.
declare(strict_types=1);
require_once __DIR__ . '/lib/Response.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(16));
final class Database {
    public static function connection(): PDO { static $p = null; return $p ??= new PDO(getenv('R1_DSN') . ';dbname=' . getenv('R1_DB'), getenv('R1_USER') ?: 'root', getenv('R1_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }
    public static function readEnv(): void {}
}
final class Auth {
    public static function currentUser(): ?array { return ['id' => 7, 'email' => 'check@traversence.com']; }
    public static function currentUserId(): ?int { return 7; }
}
final class Audit { public static function log(PDO $p, array $a): void {} }
header('Content-Type: application/json; charset=utf-8');
