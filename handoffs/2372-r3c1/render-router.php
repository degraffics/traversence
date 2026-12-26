<?php
// render server for #2372 R3c-1's states: the real /qr/cart.php on the test database, signed in by /__login
$root = getenv("RROOT"); $_SERVER["HTTP_USER_AGENT"] = "Mozilla/5.0 render";
$p = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
require_once $root . '/app/lib/CartMove.php';
CartHold::$testOn = true;
if ($p === "/__login") { require $root . '/app/bootstrap.php'; $_SESSION["user_id"] = (int) $_GET["uid"]; $_SESSION["session_version"] = 0; $_SESSION["tv_ctx"] = (string) ($_GET["ctx"] ?? "member"); echo json_encode(["ok" => 1]); exit; }
$f = $root . '/website' . $p;
if (is_dir($f)) $f = rtrim($f, '/') . '/index.php';
if (str_ends_with($f, '.php') && is_file($f)) { chdir(dirname($f)); require $f; exit; }
return false;
