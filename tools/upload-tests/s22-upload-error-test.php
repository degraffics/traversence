<?php
// S22: the upload fatal-error JSON must not expose file names or line numbers.
// Static check: runs without a database. Exit 0 = pass, 1 = fail.
declare(strict_types=1);

$src = file_get_contents(__DIR__ . '/../../sync-storage/api/upload.php');
if ($src === false) { fwrite(STDERR, "cannot read upload.php\n"); exit(1); }

// Isolate the shutdown handler: from register_shutdown_function up to its closing "});".
$start = strpos($src, 'register_shutdown_function(');
$end = $start === false ? false : strpos($src, "\n});", $start);
if ($start === false || $end === false) { fwrite(STDERR, "shutdown handler not found\n"); exit(1); }
$handler = substr($src, $start, $end - $start);

// Isolate the echo line that builds the user-facing JSON.
$echoLine = '';
foreach (explode("\n", $handler) as $line) {
    if (strpos($line, 'echo json_encode') !== false) { $echoLine = $line; break; }
}

$failures = [];
if ($echoLine === '') $failures[] = 'no echo json_encode line in the shutdown handler';
if (strpos($echoLine, 'basename') !== false) $failures[] = 'user JSON includes basename()';
if (strpos($echoLine, "['line']") !== false || strpos($echoLine, '"line"') !== false) $failures[] = 'user JSON includes the line number';
if (strpos($echoLine, "['file']") !== false) $failures[] = 'user JSON includes the file name';
if (strpos($echoLine, "'code' => 'stopped'") === false) $failures[] = "code 'stopped' was removed (R3)";
if (strpos($echoLine, 'ran out of memory') === false) $failures[] = 'memory message was removed (R3)';
// Server-side log must keep the file and line.
if (strpos($handler, "error_log('upload stopped: '") === false) $failures[] = 'server-side error_log removed';

if ($failures) {
    foreach ($failures as $f) fwrite(STDERR, "FAIL: $f\n");
    exit(1);
}
echo "PASS: S22 upload fatal JSON hides file and line; server log kept.\n";
exit(0);
