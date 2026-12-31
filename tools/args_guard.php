<?php
// tools/args_guard.php — the path-argument guard for tools that copy trees (support ticket 405, sm-test-copies-root, support move 1504).
// What happened: tools/pause-tests/identity.php run without its second argument built `cp -r ''/. /tmp/pid-*`, copied / into
// /tmp and filled the disk. Every tool whose recursive copy takes a path from an argument calls tv_args_guard() BEFORE any copy:
// it prints one usage line and exits 2 when a path is missing or empty, resolves to '/', $HOME or a folder above $HOME, sits
// one level under '/' (/tmp, /usr, /home…), or (a source) is not the expected tree (its marker file or folder is missing).
// Proved by tools/pause-tests/test_args_guard.py.
//   tv_args_guard('php x.php <build root> <sync-app/lib>', ['build root' => [$root, 'app/lib'], 'sync-app/lib' => [$live, 'Database.php']], ['out' => $out]);
declare(strict_types=1);

function tv_args_guard(string $usage, array $src, array $dst = []): void
{
    $why = null;
    foreach ($src as $label => $spec) {
        [$p, $mark] = is_array($spec) ? [$spec[0] ?? '', $spec[1] ?? ''] : [$spec, ''];
        if (($why = tv_args_bad((string) $p, true, (string) $mark)) !== null) { $why = "$label $why"; break; }
    }
    if ($why === null) foreach ($dst as $label => $p) {
        if (($why = tv_args_bad((string) $p, false, '')) !== null) { $why = "$label $why"; break; }
    }
    if ($why !== null) { fwrite(STDERR, "usage: $usage   (refused before any copy: $why)\n"); exit(2); }
}

function tv_args_bad(string $p, bool $source, string $mark): ?string
{
    if (trim($p) === '') return 'is missing or empty';
    $r = realpath($p);
    if ($r === false) {
        if ($source) return "is not found ($p)";
        $parent = realpath(dirname($p));
        if ($parent === false) return "has no parent folder ($p)";
        $r = rtrim($parent, '/') . '/' . basename($p);
    }
    if ($source && !is_dir($r)) return "is not a folder ($p)";
    $r = rtrim($r, '/');
    if ($r === '') return "resolves to / ($p)";
    $homes = [getenv('HOME') ?: ''];
    if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) $homes[] = (string) (posix_getpwuid(posix_geteuid())['dir'] ?? '');
    foreach ($homes as $h) {
        $h = rtrim((string) (realpath($h) ?: $h), '/');
        if ($h !== '' && ($r === $h || str_starts_with($h . '/', $r . '/'))) return "resolves to \$HOME or a folder above it ($r)";
    }
    if (count(array_filter(explode('/', $r), 'strlen')) < 2) return "is too near / ($r)";
    if ($mark !== '' && !file_exists("$r/$mark")) return "is not the expected tree (no $mark in $r)";
    return null;
}
