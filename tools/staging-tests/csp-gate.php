<?php
// #237 (S25): staging's CSP report endpoint (website/api/stg-csp.php) writes the held ledger only for a request that passed
// staging's viewing password (Staging::viewing(), the same checks as the guard's viewer()). Each case runs the endpoint in
// its own PHP process with STAGING=1 and an empty report (so nothing is written: no database needed). Never live.
//   php tools/staging-tests/csp-gate.php <folder holding app/ and website/>   (e.g. a copy of the mirror with the build over it)
$root = rtrim($argv[1] ?? '', '/');
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('php csp-gate.php <folder with app/ and website/>', ['root' => [$root, '']]);   // ticket 405: refuse an empty or unsafe path before any copy
if ($root !== '' && is_file("$root/lib/Staging.php")) $root = dirname($root);   // the release check passes the app folder (donewhen.py run_tests)
if ($root === '' || !is_file("$root/website/api/stg-csp.php") || !is_file("$root/app/lib/Staging.php")) { fwrite(STDERR, "usage: csp-gate.php <folder with app/ and website/>\n"); exit(2); }
// Staging::home() is four levels above app/lib: build a throwaway tree so its .htpasswd is ours
$tmp = sys_get_temp_dir() . '/csp-gate-' . getmypid(); $site = "$tmp/h/s/site";
@mkdir("$site/app", 0777, true);
exec('cp -r ' . escapeshellarg("$root/app/lib") . ' ' . escapeshellarg("$site/app/") . ' && cp -r ' . escapeshellarg("$root/website") . ' ' . escapeshellarg("$site/"), $o, $rc);
if ($rc) { fwrite(STDERR, "copy failed\n"); exit(2); }
file_put_contents("$tmp/h/.htpasswd", 'viewer:' . password_hash('right-pass', PASSWORD_BCRYPT) . "\n");
file_put_contents("$tmp/h/.env", "STAGING=1\n");
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }
$run = function (array $server) use ($site): string {
    $code = '$_SERVER = array_merge($_SERVER, ' . var_export($server, true) . '); register_shutdown_function(function () { echo "CODE:" . (int) http_response_code(); }); require ' . var_export("$site/website/api/stg-csp.php", true) . ';';
    $out = (string) shell_exec('STAGING=1 php -r ' . escapeshellarg($code) . ' </dev/null 2>&1');
    return preg_match('/CODE:(\d+)/', $out, $m) ? $m[1] : 'none: ' . trim($out);
};
$post = ['REQUEST_METHOD' => 'POST'];
ok($run(['REQUEST_METHOD' => 'GET']) === '404', 'a GET is 404, as before');
ok($run($post) === '401', 'a POST with no viewing password is 401 (nothing written to Held)');
ok($run($post + ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('viewer:wrong')]) === '401', 'a POST with the wrong password is 401');
ok($run($post + ['PHP_AUTH_USER' => 'viewer', 'PHP_AUTH_PW' => 'wrong']) === '401', 'a POST with the wrong PHP_AUTH password is 401');
ok($run($post + ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('viewer:right-pass')]) === '204', 'a POST with the viewing password goes through (204)');
ok($run($post + ['REMOTE_USER' => 'viewer']) === '204', 'a POST Apache already checked (REMOTE_USER) goes through (204)');
ok(str_contains((string) file_get_contents("$site/website/api/stg-csp.php"), 'Staging::viewing()'), 'the endpoint asks Staging::viewing() before reading the report');
require_once "$site/app/lib/Staging.php";
$rf = new ReflectionMethod('Staging', 'viewing');
ok($rf->isPublic() && $rf->isStatic(), 'Staging::viewing() is public and static');
$rv = new ReflectionMethod('Staging', 'viewer');
ok($rv->isPrivate(), "the guard's viewer() is still there, private (nothing dropped)");
exec('rm -rf ' . escapeshellarg($tmp));
echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
