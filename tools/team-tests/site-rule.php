<?php
[$root, $mirror] = [$argv[1], $argv[2]];
require_once $root . '/app/lib/ReleaseKind.php';
foreach (array_slice($argv, 3) as $spec) { [$name, $dir] = explode('=', $spec);
  $files = [];
  $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir . '/app', FilesystemIterator::SKIP_DOTS));
  foreach ($it as $f) { $p = 'app/' . substr($f->getPathname(), strlen($dir . '/app/')); $old = @file_get_contents($mirror . '/sync-app/' . substr($p, 4)); $files[$p] = [file_get_contents($f->getPathname()), $old === false ? null : $old]; }
  echo $name, ': territory="', ReleaseKind::territory(array_keys($files), $files), '" changesRows=', var_export(ReleaseKind::changesRows($files), true), "\n";
}
