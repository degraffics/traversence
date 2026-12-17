<?php
// tools/team-vet-tests/runall_stub.php — ticket #2110: TeamVet::runAll with stubs (no database).
//   php runall_stub.php <app folder: the live sync-app with the build's app/ copied over it>
// The founder is skipped, an advocate is "can't be tested", a role whose last test passed isn't run again, any other active role
// runs once (its failure counted as not passed). Only lib/TeamVet.php is read from the app folder; the rest are stubs/.
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/TeamVet.php")) { fwrite(STDERR, "usage: php runall_stub.php <app folder>\n"); exit(2); }
$d = sys_get_temp_dir() . '/teamvet-' . getmypid(); @mkdir($d);
copy("$app/lib/TeamVet.php", "$d/TeamVet.php");
foreach (glob(__DIR__ . '/stubs/*.php') as $s) copy($s, $d . '/' . basename($s));
$out = shell_exec('cd ' . escapeshellarg($d) . ' && php t.php 2>&1') ?? '';
echo $out;
$pass = str_contains($out, "0 passed now, 1 not passed, 1 passed before, 1 can't be tested") && !preg_match('/^F:/m', $out) && !preg_match('/^Ok:/m', $out);
echo $pass ? "PASS\n" : "FAIL\n"; exit($pass ? 0 : 1);
