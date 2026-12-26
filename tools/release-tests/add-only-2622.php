<?php
// #2622: the site's "Migrations only add" check (Releases::addOnlyProblem) reads a migration without its comments, as MySQL
// runs it. Release #885 was withdrawn for a header comment saying "its change line" (moves 23257, 23258, 23261), though its SQL
// only added columns. A real CHANGE, MODIFY or unnamed drop is still refused, in a statement or inside the information_schema
// guard's string (R34), which runs through PREPARE. Usage: php add-only-2622.php <app folder> (sync-app/ of the live mirror).
// No database: addOnlyProblem only reads text. tools/release-tests/add-only-2622-test.py checks zipcheck.py's twin on the same cases.
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Releases.php")) { fwrite(STDERR, "Usage: php add-only-2622.php <app folder>\n"); exit(2); }
require_once "$app/lib/Releases.php";
if (!method_exists('Releases', 'addOnlyProblem')) { echo "  FAIL Releases::addOnlyProblem is not in this copy (the live files before #2622)\n1 failed\n"; exit(1); }
$f = 0; $ok = function (bool $c, string $w) use (&$f) { echo ($c ? '  ok  ' : '  FAIL') . " $w\n"; if (!$c) $f++; };
$cases = json_decode((string) file_get_contents(__DIR__ . '/add-only-2622-cases.json'), true);
foreach ($cases as $c) {
    [$why, $drops] = Releases::addOnlyProblem($c['sql'], $c['removes'] ?? [], $c['known'] ?? ($c['removes'] ?? []));
    $ok(($why === '') === $c['passes'], $c['name'] . ($why !== '' ? " (refused: $why)" : ' (passes)'));
}
echo $f ? "$f failed\n" : "All passed\n"; exit($f ? 1 : 0);
