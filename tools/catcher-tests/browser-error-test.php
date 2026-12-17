<?php
// #2125 blueprint stage B: errors in visitors' browsers reach the catcher (#2109: "none are reported today").
//   1. a report keeps the page's path (no query, ids as #) and a scrubbed message, nothing else;
//   2. 1 or 2 reports of a cause are kept, no ticket; the 3rd in an hour opens ONE ticket; the 4th is said on it;
//   3. another message is its own cause; 4. a closed ticket isn't reopened by what was read; 5. a runaway page is capped per minute;
//   6. api/client-error.php: POST only, 204 always, and a report reaches the table (run through PHP's server when the root is given);
//   7. js/tv-error-report.js: sends a script error once, 5 a page view at most, ignores a foreign "Script error." and a missing image.
require __DIR__ . '/_boot.php';
ControlSensor::$searchProbe = fn () => [true, 'ok']; ControlSensor::$signinProbe = fn () => [true, 'ok']; ControlSensor::$payProbe = fn () => ['na', ''];
ControlSensor::ensure($pdo);
$brw = fn () => $tasks('Browser error%');
$ok('1. a report is kept', ControlSensor::browser($pdo, '/guides/show-low/42?utm=x&email=a@b.com', 'x is undefined for joe@x.com 123456789 (app.js:10)'));
$r = $pdo->query('SELECT page, what FROM control_browser_errors')->fetch(PDO::FETCH_ASSOC);
$ok('1. … the page is its path with ids as #, no query', $r['page'] === '/guides/show-low/#', $r);
$ok('1. … the message has no email and no long number', $r['what'] === 'x is undefined for [email] # (app.js:10)', $r);
ControlSensor::browser($pdo, '/guides/show-low/42', 'x is undefined for joe@x.com 123456789 (app.js:10)');
ControlSensor::watch($pdo);
$ok('2. two reports of a cause open no ticket', !$brw(), $brw());
ControlSensor::browser($pdo, '/guides/show-low/43', 'x is undefined for jane@y.org 987654321 (app.js:10)');   // the same cause: names and numbers don't make a new one
$w = ControlSensor::watch($pdo);
$t = $brw();
$ok('2. the 3rd opens ONE ticket', count($t) === 1 && str_contains($t[0]['what'], 'x is undefined'), $t);
$ok('2. … the watch says so', str_contains($w, 'browser error'), $w);
ControlSensor::browser($pdo, '/guides/show-low/44', 'x is undefined for a@b.org 111111111 (app.js:10)');
ControlSensor::watch($pdo);
$ok('2. the 4th is said on it, no second ticket', count($brw()) === 1 && $recs((int) $t[0]['id'], 'Seen again%') >= 1);
ControlSensor::browser($pdo, '/', 'y is not a function (b.js:3)');
ControlSensor::watch($pdo);
$ok('3. another message is its own cause (alone, under 3: no ticket)', count($brw()) === 1);
$pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$t[0]['id']]);
ControlSensor::watch($pdo);
$ok('4. a closed ticket is not reopened by reports already read', count($brw()) === 1);
$pdo->exec('DELETE FROM control_browser_errors'); $x = 0;
for ($i = 0; $i < 80; $i++) if (ControlSensor::browser($pdo, '/', 'loop ' . $i . 'a')) $x++;
$ok('5. a runaway page is capped per minute (' . ControlSensor::BROWSER_PER_MIN . ')', $x === ControlSensor::BROWSER_PER_MIN, $x);
$ok('5. … an empty report is dropped', ControlSensor::browser($pdo, '/', '   ') === false);

// 6. the endpoint through PHP's own server, when the website root is beside the app
$root = dirname($app);
if (is_file($root . '/website/api/client-error.php')) {
    $port = 18000 + getmypid() % 1000;
    $p = proc_open(['php', '-S', "127.0.0.1:$port", '-t', $root . '/website'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['DB_HOST' => '127.0.0.1', 'DB_USERNAME' => 'tv', 'DB_PASSWORD' => 'tv', 'DB_DATABASE' => $db, 'TV_TEST' => '1', 'PATH' => getenv('PATH')]);
    usleep(700000);
    $call = function (string $method, string $body) use ($port) { $c = stream_context_create(['http' => ['method' => $method, 'header' => "Content-Type: application/json\r\n", 'content' => $body, 'ignore_errors' => true]]); @file_get_contents("http://127.0.0.1:$port/api/client-error.php", false, $c); return (int) (preg_match('~ (\d{3}) ~', (string) ($http_response_header[0] ?? ''), $m) ? $m[1] : 0); };
    $n0 = (int) $pdo->query('SELECT COUNT(*) FROM control_browser_errors')->fetchColumn(); $pdo->exec('DELETE FROM control_browser_errors'); $n0 = 0;
    $ok('6. a POST answers 204', $call('POST', json_encode(['page' => '/x/1?a=b', 'what' => 'z broke (c.js:1)'])) === 204);
    $row = $pdo->query('SELECT page, what FROM control_browser_errors')->fetch(PDO::FETCH_ASSOC);
    $ok('6. … and reaches the table, scrubbed', $row && $row['page'] === '/x/#' && $row['what'] === 'z broke (c.js:1)', $row);
    $ok('6. a GET is refused (405)', $call('GET', '') === 405);
    $ok('6. junk answers 204 and keeps nothing', $call('POST', 'not json') === 204 && (int) $pdo->query('SELECT COUNT(*) FROM control_browser_errors')->fetchColumn() === 1);
    proc_terminate($p); proc_close($p);
} else echo "SKIP 6. no website root beside the app\n";

// 7. the script, with a stand-in window
$js = $root . '/website/js/tv-error-report.js';
if (is_file($js) && trim((string) shell_exec('command -v node'))) {
    $h = tempnam(sys_get_temp_dir(), 'tvj'); file_put_contents($h, <<<'JS'
const fs = require('fs'), vm = require('vm'); const sent = []; const L = {};
const win = { addEventListener: (t, f) => { L[t] = f; }, location: { pathname: '/guides/x' } };
win.window = win; win.navigator = { sendBeacon: (u, b) => { sent.push([u, b]); return true; } }; win.Blob = function (parts) { this.text = parts.join(''); }; win.location = win.location;
vm.createContext(win); vm.runInContext(fs.readFileSync(process.argv[2], 'utf8'), win);
L.error({ message: 'a broke', filename: 'https://x.com/js/app.js?v=3', lineno: 7, target: win });
L.error({ message: 'a broke', filename: 'https://x.com/js/app.js?v=3', lineno: 7, target: win });   // the same: once
L.error({ message: 'Script error.', filename: '', lineno: 0, target: win });                         // foreign: never
L.error({ message: '', target: { tagName: 'IMG' } });                                                // a missing image: never
for (let i = 0; i < 9; i++) L.error({ message: 'e' + i, filename: 'a.js', lineno: i, target: win });
L.unhandledrejection({ reason: { message: 'late' } });
console.log(JSON.stringify({ n: sent.length, first: JSON.parse(sent[0][1].text), url: sent[0][0] }));
JS);
    $o = json_decode((string) shell_exec('node ' . escapeshellarg($h) . ' ' . escapeshellarg($js) . ' 2>&1'), true); unlink($h);
    $ok('7. the script sends once per message, never a foreign or image error, 5 a page view at most', is_array($o) && $o['n'] === 5 && $o['url'] === '/api/client-error.php', $o);
    $ok('7. … it sends the path and the message with the file\'s name and line, no query', ($o['first']['page'] ?? '') === '/guides/x' && ($o['first']['what'] ?? '') === 'a broke (app.js:7)', $o);
} else echo "SKIP 7. no node or script\n";
$done();
